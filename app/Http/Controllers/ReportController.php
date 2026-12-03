<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Due;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Unit;
use App\Support\CurrentApartment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ReportController extends Controller
{
    // -------------------------------------------------------------------------
    // HELPERS
    // -------------------------------------------------------------------------

    private function compensationBalances(): \App\Services\LateCompensationBalances
    {
        return app(\App\Services\LateCompensationBalances::class);
    }

    private function addDueExportAmounts($sheet, iterable $dues, int $column): void
    {
        $dues = collect($dues);
        if (! $dues->contains(fn (Due $due) => $due->relationLoaded('lateCompensationBalance')
            && $due->getRelation('lateCompensationBalance')['remaining_compensation'] > 0)) {
            return;
        }
        $start = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column);
        $end = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column + 1);
        $sheet->fromArray(['Gecikme Tazminatı (TL)', 'Toplam Ödenecek (TL)'], null, $start.'3');
        $this->applyHeaderStyle($sheet, $start.'3:'.$end.'3');
        foreach ([$start, $end] as $col) {
            $sheet->getColumnDimension($col)->setWidth(24);
        }
        $totalCompensation = $totalPayable = 0;
        $row = 4;
        foreach ($dues as $due) {
            $data = $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : [];
            $compensation = ($data['remaining_compensation'] ?? 0) / 100;
            $payable = $data ? $data['total'] / 100 : (float) $due->remaining_amount;
            $sheet->fromArray([$compensation, $payable], null, $start.$row++);
            $totalCompensation += $compensation;
            $totalPayable += $payable;
        }
        $sheet->fromArray([$totalCompensation, $totalPayable], null, $start.$row);
        $this->applyHeaderStyle($sheet, $start.$row.':'.$end.$row);
    }

    private function getApartment(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        return $apartment;
    }

    private function applyHeaderStyle(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $range, string $bgColor = 'FF1a5276'): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $bgColor]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFB0BEC5']]],
        ]);
    }

    private function applyCellStyle(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $range, bool $center = false): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFE0E0E0']]],
            'alignment' => ['horizontal' => $center ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT],
        ]);
    }

    private function applyAccountFilter($query, string $filterAccount): void
    {
        match ($filterAccount) {
            'residents' => $query->whereNotNull('unit_id')->where(function ($q) {
                // Dairede aktif kiracı varsa, borç kaydı o kiracıya ait olmalı
                $q->whereExists(function ($sub) {
                    $sub->selectRaw(1)
                        ->from('tenant_assignments')
                        ->whereColumn('tenant_assignments.unit_id', 'dues.unit_id')
                        ->whereNull('tenant_assignments.move_out_date')
                        ->whereColumn('tenant_assignments.account_id', 'dues.account_id');
                })
                // Aktif kiracı yoksa, borç kaydı kat malikine ait olmalı
                ->orWhere(function ($sub) {
                    $sub->whereNotExists(function ($sub2) {
                        $sub2->selectRaw(1)
                            ->from('tenant_assignments')
                            ->whereColumn('tenant_assignments.unit_id', 'dues.unit_id')
                            ->whereNull('tenant_assignments.move_out_date');
                    })->whereHas('account', fn ($a) => $a->where('type', Account::TYPE_OWNER));
                });
            }),
            'owners' => $query->whereHas('account', fn ($q) => $q->where('type', Account::TYPE_OWNER)),
            'inactive' => $query->whereHas('account', fn ($q) => $q->where('is_active', false)),
            default => null,
        };
    }

    private function excelResponse(Spreadsheet $spreadsheet, string $filename): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $writer = new Xlsx($spreadsheet);
        $filename .= '-' . now()->format('Ymd-Hi');

        return response()->stream(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '.xlsx"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function pdfResponse(string $viewName, array $data, string $filename, bool $landscape = false): Response
    {
        return app(\App\Support\PdfDownload::class)->response($viewName, array_merge($data, ['pdfMode' => true]), $filename, $landscape);
    }

    // -------------------------------------------------------------------------
    // INDEX
    // -------------------------------------------------------------------------

    public function index(CurrentApartment $currentApartment)
    {
        $apartment = $this->getApartment($currentApartment);

        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        return view('reports.index', compact('apartment'));
    }

    // -------------------------------------------------------------------------
    // 1. GELİR-GİDER RAPORU
    // -------------------------------------------------------------------------

    public function incomeExpense(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        return view('reports.income-expense', array_merge(
            ['apartment' => $apartment],
            $this->incomeExpenseData($apartment, $request)
        ));
    }

    public function incomeExpenseExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $data = $this->incomeExpenseData($apartment, $request);

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.income-expense-pdf', array_merge($data, ['apartment' => $apartment]), 'gelir-gider-raporu');
        }

        // Excel
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Gelir-Gider');
        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', 'GELİR-GİDER RAPORU — ' . $apartment->name);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:D2');
        $sheet->setCellValue('A2', $data['rangeLabel']);
        $sheet->setCellValue('A3', 'Gider Türü: '.$data['expenseRelationLabel']);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A2')->getFont()->setBold(true);

        $sheet->fromArray(['Dönem', 'Gider (₺)', 'Gelir (₺)', 'Net (₺)'], null, 'A4');
        $this->applyHeaderStyle($sheet, 'A4:D4');

        $row = 5;
        foreach ($data['rows'] as $r) {
            $sheet->fromArray([$r['month'], $r['expense'], $r['income'], $r['net']], null, 'A' . $row);
            $row++;
        }
        $sheet->fromArray(['TOPLAM', $data['totalExpense'], $data['totalIncome'], $data['totalNet']], null, 'A' . $row);
        $this->applyHeaderStyle($sheet, "A{$row}:D{$row}", 'FF2e7d32');
        $row += 2;
        $sheet->setCellValue('A'.$row++, 'GEÇMİŞ DÖNEMLER');
        $sheet->fromArray(['Yıl / Dönem', 'Gider (₺)', 'Gelir (₺)', 'Net (₺)'], null, 'A'.$row);
        $this->applyHeaderStyle($sheet, 'A'.$row.':D'.$row);
        $row++;
        foreach ($data['historyRows'] as $history) {
            $sheet->fromArray([$history['period'], $history['expense'], $history['income'], $history['net']], null, 'A'.$row++);
        }
        $row += 2;
        $sheet->fromArray(['Devir Bakiyesi', $data['openingBalance']], null, 'A'.$row++);
        $sheet->fromArray(['Dönem Sonu Bakiyesi', $data['closingBalance']], null, 'A'.$row++);
        $sheet->fromArray(['Daire Sakini Borcu Geliri', $data['aidatIncome']], null, 'A'.$row++);
        $sheet->fromArray(['Kat Maliki Borcu Geliri', $data['ownerShareIncome']], null, 'A'.$row++);
        if ($data['compensationIncome'] > 0) {
            $sheet->fromArray(['Tahsil edilen Gecikme Tazminatı', $data['compensationIncome']], null, 'A'.$row++);
        }
        $sheet->fromArray(['Borca Bağlanmamış / Diğer Gelir', $data['otherIncome']], null, 'A'.$row);

        foreach (['A' => 28, 'B' => 18, 'C' => 18, 'D' => 18] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        return $this->excelResponse($spreadsheet, 'gelir-gider-raporu');
    }

    private function incomeExpenseData($apartment, Request $request): array
    {
        [$expenseRelation, $expenseRelationLabel] = $this->reportExpenseRelation($request);
        $periodRequest = clone $request;
        if (! $request->filled('month') && ! $request->filled('period_year') && ! $request->filled('period_from')) {
            $periodRequest->merge(['month' => $request->filled('date_from') ? substr($request->input('date_from'), 0, 7) : today()->startOfYear()->format('Y-m')]);
        }
        if (! $request->filled('month_end') && ! $request->filled('period_to')) {
            $periodRequest->merge(['month_end' => $request->filled('date_to') ? substr($request->input('date_to'), 0, 7)
                : ($request->hasAny(['month', 'period_year', 'period_from']) ? $periodRequest->input('month') : now()->format('Y-m'))]);
        }
        $periodData = $this->reportPeriodData($periodRequest);
        $dateFrom = $periodData['dateFrom'];
        $dateTo = $periodData['dateTo'];
        $id       = $apartment->id;

        $incomeQuery = Payment::withoutOpening()->where('payments.apartment_id', $id)
            ->whereHas('account', fn ($query) => $query->where('type', '!=', Account::TYPE_SUPPLIER));
        $incomeAmount = 'payments.amount';
        if ($expenseRelation !== 'all') {
            // Split a payment by its actual allocations, never by the payer's account type.
            $allocations = DB::table('payment_allocations')
                ->join('dues', 'dues.id', '=', 'payment_allocations.due_id')
                ->where('dues.apartment_id', $id)->whereNull('dues.deleted_at')
                ->whereIn('dues.due_type', ['aidat', 'malik_payi'])
                ->selectRaw('payment_allocations.payment_id, SUM(payment_allocations.amount) as known_amount')
                ->selectRaw("SUM(CASE WHEN dues.due_type = ? THEN payment_allocations.amount ELSE 0 END) as selected_amount", [$expenseRelation])
                ->groupBy('payment_allocations.payment_id');
            $incomeQuery->leftJoinSub($allocations, 'report_allocations', fn ($join) => $join->on('report_allocations.payment_id', '=', 'payments.id'));
            $incomeAmount = $expenseRelation === 'unassigned'
                ? 'CASE WHEN payments.amount > COALESCE(report_allocations.known_amount, 0) THEN payments.amount - COALESCE(report_allocations.known_amount, 0) ELSE 0 END'
                : 'COALESCE(report_allocations.selected_amount, 0)';
            $incomeQuery->whereRaw('('.$incomeAmount.') > 0');
        }
        $payments = (clone $incomeQuery)
            ->whereDate('payment_date', '>=', $dateFrom)->whereDate('payment_date', '<=', $dateTo)
            ->selectRaw('payments.payment_date, '.$incomeAmount.' as report_amount')->get()
            ->groupBy(fn ($payment) => $payment->payment_date->format('Y-m'))
            ->map(fn ($group) => $group->sum('report_amount'));

        $historicalIncome = (clone $incomeQuery)
            ->whereDate('payment_date', '<', $dateFrom)
            ->selectRaw('SUBSTR(payment_date, 1, 4) as year, SUM('.$incomeAmount.') as total')
            ->groupByRaw('SUBSTR(payment_date, 1, 4)')->pluck('total', 'year');
        $openingIncome = (float) $historicalIncome->sum();

        $expenses = Expense::withoutOpening()->where('apartment_id', $id)->forRelation($expenseRelation)
            ->whereDate('expense_date', '>=', $dateFrom)->whereDate('expense_date', '<=', $dateTo)
            ->get(['expense_date', 'amount'])
            ->groupBy(fn ($expense) => $expense->expense_date->format('Y-m'))
            ->map(fn ($group) => $group->sum('amount'));

        $historicalExpense = Expense::withoutOpening()->where('apartment_id', $id)->forRelation($expenseRelation)
            ->whereDate('expense_date', '<', $dateFrom)
            ->selectRaw('SUBSTR(expense_date, 1, 4) as year, SUM(amount) as total')
            ->groupByRaw('SUBSTR(expense_date, 1, 4)')->pluck('total', 'year');
        $openingExpense = (float) $historicalExpense->sum();

        $historyRows = collect();
        $historyYears = $historicalIncome->keys()->merge($historicalExpense->keys());
        if ($historyYears->isNotEmpty()) {
            $historyEnd = Carbon::parse($dateFrom)->subDay();
            for ($year = $historyEnd->year; $year >= (int) $historyYears->min(); $year--) {
                $income = (float) ($historicalIncome[$year] ?? 0);
                $expense = (float) ($historicalExpense[$year] ?? 0);
                $yearEnd = $year === $historyEnd->year ? $historyEnd : Carbon::create($year, 12, 31);
                $historyRows->push(['year' => $year, 'income' => $income, 'expense' => $expense,
                    'net' => $income - $expense,
                    'period' => '01.01.'.$year.' – '.$yearEnd->format('d.m.Y')]);
            }
        }

        $months = collect(array_keys($payments->toArray() + $expenses->toArray()))->sort()->values();
        $rows = $months->map(function ($month) use ($payments, $expenses) {
            $income  = (float)($payments[$month] ?? 0);
            $expense = (float)($expenses[$month] ?? 0);
            
            $carbonDate = Carbon::createFromFormat('!Y-m', $month);
            $turkishMonths = [
                'January' => 'Ocak', 'February' => 'Şubat', 'March' => 'Mart', 'April' => 'Nisan',
                'May' => 'Mayıs', 'June' => 'Haziran', 'July' => 'Temmuz', 'August' => 'Ağustos',
                'September' => 'Eylül', 'October' => 'Ekim', 'November' => 'Kasım', 'December' => 'Aralık'
            ];
            $monthName = $turkishMonths[$carbonDate->format('F')] ?? $carbonDate->format('F');
            
            return ['month' => $monthName . ' ' . $carbonDate->format('Y'), 'income' => $income, 'expense' => $expense, 'net' => $income - $expense];
        });

        $totalIncome  = $rows->sum('income');
        $totalExpense = $rows->sum('expense');
        $openingBalance = $openingIncome - $openingExpense;
        $closingBalance = $openingBalance + $totalIncome - $totalExpense;

        $allocatedByType = DB::table('payment_allocations')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')->where('payments.is_opening', false)
            ->join('accounts', 'accounts.id', '=', 'payments.account_id')
            ->join('dues', 'dues.id', '=', 'payment_allocations.due_id')
            ->where('payments.apartment_id', $id)
            ->where('accounts.type', '!=', Account::TYPE_SUPPLIER)
            ->whereNull('accounts.deleted_at')->whereNull('dues.deleted_at')
            ->where('dues.apartment_id', $id)
            ->when($expenseRelation !== 'all', fn ($query) => $query->where('dues.due_type', $expenseRelation))
            ->whereDate('payments.payment_date', '>=', $dateFrom)->whereDate('payments.payment_date', '<=', $dateTo)
            ->whereIn('dues.due_type', ['aidat', 'malik_payi'])
            ->whereNull('payment_allocations.expense_id')
            ->selectRaw('dues.due_type, SUM(COALESCE(payment_allocations.principal_amount, payment_allocations.amount)) as total, SUM(payment_allocations.late_compensation_amount) as compensation')
            ->groupBy('dues.due_type')
            ->get()->keyBy('due_type');
        $aidatIncome = (float) ($allocatedByType['aidat']->total ?? 0);
        $ownerShareIncome = (float) ($allocatedByType['malik_payi']->total ?? 0);
        $compensationIncome = (float) $allocatedByType->sum('compensation');
        $otherIncome = max(0, $totalIncome - $aidatIncome - $ownerShareIncome - $compensationIncome);
        return array_merge($periodData, [
            'expenseRelation' => $expenseRelation,
            'expenseRelationLabel' => $expenseRelationLabel,
            'rows' => $rows,
            'historyRows' => $historyRows,
            'totalIncome'  => $totalIncome,
            'totalExpense' => $totalExpense,
            'totalNet'     => $totalIncome - $totalExpense,
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
            'aidatIncome' => $aidatIncome,
            'ownerShareIncome' => $ownerShareIncome,
            'otherIncome' => $otherIncome,
            'compensationIncome' => $compensationIncome,
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: ?string, 3: ?string, 4: string}
     */
    private function resolveIncomeExpenseRange(Request $request): array
    {
        $periodFrom = $request->input('period_from');
        $periodTo   = $request->input('period_to');
        $periodFrom = is_string($periodFrom) && preg_match('/^\d{4}-\d{2}$/', $periodFrom) ? $periodFrom : null;
        $periodTo   = is_string($periodTo) && preg_match('/^\d{4}-\d{2}$/', $periodTo) ? $periodTo : null;

        if ($periodFrom || $periodTo) {
            $from = $periodFrom ?: $periodTo;
            $to   = $periodTo ?: $periodFrom;
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            $periodFrom = $from;
            $periodTo   = $to;
            $dateFrom = Carbon::createFromFormat('Y-m-d', $from . '-01')->startOfMonth()->toDateString();
            $dateTo   = Carbon::createFromFormat('Y-m-d', $to . '-01')->endOfMonth()->toDateString();
        } else {
            $dateFrom = $request->input('date_from', now()->startOfYear()->format('Y-m-d'));
            $dateTo   = $request->input('date_to', now()->format('Y-m-d'));
            try {
                $dateFrom = Carbon::parse($dateFrom)->toDateString();
                $dateTo   = Carbon::parse($dateTo)->toDateString();
            } catch (\Exception) {
                $dateFrom = now()->startOfYear()->toDateString();
                $dateTo   = now()->toDateString();
            }
            if ($dateFrom > $dateTo) {
                [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
            }
        }

        $rangeLabel = 'Tarih aralığı: '
            . Carbon::parse($dateFrom)->format('d.m.Y')
            . ' – '
            . Carbon::parse($dateTo)->format('d.m.Y');

        return [$dateFrom, $dateTo, $periodFrom, $periodTo, $rangeLabel];
    }

    // -------------------------------------------------------------------------
    // 2. BORÇ LİSTESİ
    // -------------------------------------------------------------------------

    public function debtList(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $filterUnit      = $request->input('unit_id');
        $filterStatus    = $request->input('status', 'unpaid'); // unpaid | overdue | all
        $filterStartDate = $request->input('start_date');
        $filterEndDate   = $request->input('end_date');

        $today = now()->startOfDay();

        $query = Due::with(['account', 'unit', 'category'])
            ->where('apartment_id', $apartment->id)
            ->where('remaining_amount', '>', 0)
            ->when($filterUnit, fn($q) => $q->where('unit_id', $filterUnit))
            ->when($filterStartDate || $filterEndDate, function ($q) use ($filterStartDate, $filterEndDate) {
                $column = 'DATE(due_date)';
                if ($filterStartDate && $filterEndDate) {
                    $q->whereRaw("{$column} BETWEEN ? AND ?", [$filterStartDate, $filterEndDate]);
                } elseif ($filterStartDate) {
                    $q->whereRaw("{$column} >= ?", [$filterStartDate]);
                } elseif ($filterEndDate) {
                    $q->whereRaw("{$column} <= ?", [$filterEndDate]);
                }
            })
            ->when($filterStatus === 'unpaid', fn($q) => $q->where('due_date', '>=', $today))
            ->when($filterStatus === 'overdue', fn($q) => $q->where('due_date', '<', $today))
            ->orderBy('due_date');

        $dues  = $query->get();
        $units = Unit::where('apartment_id', $apartment->id)->orderBy('unit_no')->get();
        $this->compensationBalances()->attach($apartment, $dues);
        $total = $dues->sum('remaining_amount');

        return view('reports.debt-list', compact('apartment', 'dues', 'units', 'total', 'filterUnit', 'filterStatus', 'filterStartDate', 'filterEndDate'));
    }

    public function debtListExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $today = now()->startOfDay();

        $dues  = Due::with(['account', 'unit', 'category'])
            ->where('apartment_id', $apartment->id)
            ->where('remaining_amount', '>', 0)
            ->when($request->input('unit_id'), fn($q) => $q->where('unit_id', $request->input('unit_id')))
            ->when($request->input('start_date') || $request->input('end_date'), function ($q) use ($request) {
                $start = $request->input('start_date');
                $end   = $request->input('end_date');
                $column = 'DATE(due_date)';
                if ($start && $end) {
                    $q->whereRaw("{$column} BETWEEN ? AND ?", [$start, $end]);
                } elseif ($start) {
                    $q->whereRaw("{$column} >= ?", [$start]);
                } elseif ($end) {
                    $q->whereRaw("{$column} <= ?", [$end]);
                }
            })
            ->when($request->input('status', 'unpaid') === 'unpaid', fn($q) => $q->where('due_date', '>=', $today))
            ->when($request->input('status') === 'overdue', fn($q) => $q->where('due_date', '<', $today))
            ->orderBy('due_date')->get();

        $this->compensationBalances()->attach($apartment, $dues);
        $total = $dues->sum('remaining_amount');

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.debt-list-items-pdf', ['apartment' => $apartment, 'dues' => $dues, 'total' => $total], 'borclar-listesi');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Borç Listesi');
        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'BORÇ LİSTESİ — ' . $apartment->name . ' — ' . now()->format('d.m.Y'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->fromArray(['Daire', 'Hesap Adı', 'Kategori', 'Dönem', 'Toplam (₺)', 'Kalan (₺)', 'Vade Tarihi'], null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:G3');

        $row = 4;
        foreach ($dues as $due) {
            $sheet->fromArray([
                $due->unit?->unit_no ?? '-',
                $due->account?->name ?? '-',
                $due->category?->name ?? '-',
                $due->period ?? '-',
                $due->amount,
                $due->remaining_amount,
                $due->due_date?->format('d.m.Y') ?? '-',
            ], null, 'A' . $row++);
        }
        $sheet->setCellValue('E' . $row, $dues->sum('amount'));
        $sheet->setCellValue('F' . $row, $total);
        $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", 'FFc62828');
        foreach (['A' => 10, 'B' => 22, 'C' => 18, 'D' => 12, 'E' => 14, 'F' => 14, 'G' => 14] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $this->addDueExportAmounts($sheet, $dues, 8);
        return $this->excelResponse($spreadsheet, 'borclar-listesi');
    }

    // -------------------------------------------------------------------------
    // 3. ALACAK LİSTESİ
    // -------------------------------------------------------------------------

    public function receivableList(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $filterAccountType = $request->validate(['account_type' => ['nullable', 'in:all,owner,tenant,supplier']])['account_type'] ?? 'all';

        $accounts = $this->receivableAccounts($apartment, $filterAccountType);

        return view('reports.receivable-list', compact('apartment', 'accounts', 'filterAccountType'));
    }

    private function receivableAccounts($apartment, string $accountType)
    {
        return Account::with('unit')
            ->where('apartment_id', $apartment->id)
            ->whereIn('type', [Account::TYPE_OWNER, Account::TYPE_TENANT, Account::TYPE_SUPPLIER])
            ->when($accountType !== 'all', fn ($query) => $query->where('type', $accountType))
            ->withSum(['transactions as report_debit' => fn ($query) => $query->where('type', 'debit')], 'amount')
            ->withSum(['transactions as report_credit' => fn ($query) => $query->where('type', 'credit')], 'amount')
            ->get()
            ->map(function ($account) {
                // A positive credit - debit balance is owed by the apartment to the account,
                // including resident overpayments and unpaid supplier expenses.
                $debitCents = (int) round((float) $account->report_debit * 100);
                $creditCents = (int) round((float) $account->report_credit * 100);
                $receivableCents = $creditCents - $debitCents;
                $account->total_receivable = $receivableCents / 100;

                return $account;
            })
            ->filter(fn ($account) => $account->total_receivable > 0);
    }

    public function receivableListExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $filterAccountType = $request->validate(['account_type' => ['nullable', 'in:all,owner,tenant,supplier']])['account_type'] ?? 'all';
        $accounts = $this->receivableAccounts($apartment, $filterAccountType);

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.receivable-list-pdf', ['apartment' => $apartment, 'accounts' => $accounts], 'alacak-listesi');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Alacak Listesi');
        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', 'ALACAK LİSTESİ — ' . $apartment->name);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->fromArray(['Daire', 'Hesap Adı', 'Tür', 'Alacak (₺)'], null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:D3');
        $row = 4;
        foreach ($accounts as $account) {
            $sheet->fromArray([$account->unit?->unit_no ?? '-', $account->name, $account->type_label, $account->total_receivable], null, 'A' . $row++);
        }
        foreach (['A' => 10, 'B' => 25, 'C' => 14, 'D' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        return $this->excelResponse($spreadsheet, 'alacak-listesi');
    }

    // -------------------------------------------------------------------------
    // 4. CARİ EKSTRELER
    // -------------------------------------------------------------------------

    private function statementAccounts($apartment)
    {
        $user = auth()->user();
        $query = Account::with('unit')
            ->where('accounts.apartment_id', $apartment->id);

        if (! $user->isAdmin() && ! $this->isOwnerOf($apartment)) {
            $query->where('accounts.user_id', $user->id)
                ->whereIn('accounts.type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
                ->where(fn ($q) => $q->whereNull('accounts.portal_suspended_until')->orWhere('accounts.portal_suspended_until', '<=', now()));
        } else {
            $query->where('accounts.is_active', true);
        }

        return $query
            ->leftJoin('units', 'units.id', '=', 'accounts.unit_id')
            ->orderByRaw("CASE WHEN accounts.type = 'supplier' THEN 1 ELSE 0 END")
            ->orderByRaw('LENGTH(units.unit_no), units.unit_no')
            ->orderBy('accounts.name')
            ->select('accounts.*')
            ->get();
    }

    private function statementTransactions(Account $account)
    {
        $query = AccountTransaction::where('account_id', $account->id);
        if (! $this->isOwnerOf($account->apartment)) {
            \App\Support\ResidentAccountVisibility::transactions($query, $account);
        }

        return $query;
    }

    public function accountStatement(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $accounts = $this->statementAccounts($apartment);
        $ownStatement = ! auth()->user()->isAdmin() && ! $this->isOwnerOf($apartment);
        $accountId = $request->input('account_id');
        $dateFrom  = $request->input('date_from', now()->startOfYear()->format('Y-m-d'));
        $dateTo    = $request->input('date_to', now()->format('Y-m-d'));

        $transactions = collect();
        $account = null;
        $runningBalance = 0;
        $openingBalance = 0;
        $totalDebit = 0;
        $totalCredit = 0;
        $statementDebitTotal = 0;
        $statementCreditTotal = 0;

        if ($accountId) {
            $account = $accounts->firstWhere('id', (int) $accountId);
            abort_unless($account, 403);

            $openingTxs = $this->statementTransactions($account)
                ->where('transaction_date', '<', $dateFrom)
                ->orderBy('transaction_date')->orderBy('id')
                ->get();
            foreach ($openingTxs as $t) {
                $openingBalance += $t->type === 'debit' ? -(float)$t->amount : (float)$t->amount;
            }

            $runningBalance = $openingBalance;
            $transactions = $this->statementTransactions($account)->with('transactionable')
                ->whereBetween('transaction_date', [$dateFrom, $dateTo])
                ->orderBy('transaction_date')
                ->orderBy('id')
                ->get()
                ->map(function ($tx) use (&$runningBalance) {
                    if ($tx->type === 'debit') {
                        $runningBalance -= (float)$tx->amount;
                    } else {
                        $runningBalance += (float)$tx->amount;
                    }
                    $tx->running_balance = $runningBalance;
                    return $tx;
                });

            $totalDebit  = $transactions->where('type', 'debit')->sum('amount');
            $totalCredit = $transactions->where('type', 'credit')->sum('amount');
            $statementDebitTotal = $totalDebit + max(0, -$openingBalance);
            $statementCreditTotal = $totalCredit + max(0, $openingBalance);
        }

        $statementCompensation = (float) $transactions->whereNotNull('late_compensation_allocation_id')->sum('amount');
        return view('reports.account-statement', compact('apartment', 'accounts', 'account', 'transactions', 'accountId', 'dateFrom', 'dateTo', 'totalDebit', 'totalCredit', 'statementDebitTotal', 'statementCreditTotal', 'runningBalance', 'openingBalance', 'ownStatement', 'statementCompensation'));
    }

    public function accountStatementExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $accounts = $this->statementAccounts($apartment);
        $accountId = $request->input('account_id');
        $dateFrom  = $request->input('date_from', now()->startOfYear()->format('Y-m-d'));
        $dateTo    = $request->input('date_to', now()->format('Y-m-d'));
        $account = $accounts->firstWhere('id', (int) $accountId);
        abort_unless($account, 403);

        $openingBalance = 0;
        $openingTxs = $this->statementTransactions($account)
            ->where('transaction_date', '<', $dateFrom)
            ->orderBy('transaction_date')->orderBy('id')
            ->get();
        foreach ($openingTxs as $t) {
            $openingBalance += $t->type === 'debit' ? -(float)$t->amount : (float)$t->amount;
        }

        $runningBalance = $openingBalance;
        $transactions = $this->statementTransactions($account)->with('transactionable')
            ->whereBetween('transaction_date', [$dateFrom, $dateTo])
            ->orderBy('transaction_date')->orderBy('id')
            ->get()
            ->map(function ($tx) use (&$runningBalance) {
                if ($tx->type === 'debit') $runningBalance -= (float)$tx->amount;
                else $runningBalance += (float)$tx->amount;
                $tx->running_balance = $runningBalance;
                return $tx;
            });

        $totalDebit  = $transactions->where('type', 'debit')->sum('amount');
        $totalCredit = $transactions->where('type', 'credit')->sum('amount');
        $statementDebitTotal = $totalDebit + max(0, -$openingBalance);
        $statementCreditTotal = $totalCredit + max(0, $openingBalance);
        $accounts    = collect();
        $pdfMode     = true;

        $summaryText = $runningBalance < 0
            ? 'Hesabın toplam ' . number_format(abs($runningBalance), 2, ',', '.') . ' TL borcu vardır.'
            : ($runningBalance > 0
                ? 'Hesabın toplam ' . number_format($runningBalance, 2, ',', '.') . ' TL alacağı vardır.'
                : 'Hesabın borcu yoktur.');
        $summaryColor = $runningBalance < 0 ? 'bg-red-50 border-red-200 text-red-700' : ($runningBalance > 0 ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-slate-50 border-slate-200 text-slate-600');

        if ($type === 'pdf') {
            $pdfSlug = $account ? preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(str_replace(
                ['ç','ğ','ı','ö','ş','ü','Ç','Ğ','İ','Ö','Ş','Ü'],
                ['c','g','i','o','s','u','c','g','i','o','s','u'],
                $account->name
            ))) : 'hesap';
            $statementCompensation = (float) $transactions->whereNotNull('late_compensation_allocation_id')->sum('amount');
            return $this->pdfResponse('reports.account-statement-pdf', compact('apartment', 'account', 'transactions', 'dateFrom', 'dateTo', 'totalDebit', 'totalCredit', 'statementDebitTotal', 'statementCreditTotal', 'runningBalance', 'openingBalance', 'summaryText', 'statementCompensation'), 'cari-ekstre-' . $pdfSlug);
        }

        $unitNo   = $account?->unit?->unit_no ? 'Daire ' . $account->unit->unit_no . ' — ' : '';
        $tlFormat = '#,##0.00 "TL"';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Cari Ekstre');
        $sheet->mergeCells('A1:E1');
        $sheet->setCellValue('A1', 'CARİ EKSTRE — ' . $unitNo . ($account?->name ?? '-') . ' — ' . $apartment->name);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->mergeCells('A2:E2');
        $sheet->setCellValue('A2', 'Dönem: ' . \Carbon\Carbon::parse($dateFrom)->format('d.m.Y') . ' – ' . \Carbon\Carbon::parse($dateTo)->format('d.m.Y'));
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $summaryText = $runningBalance < 0
            ? 'Hesabın toplam ' . number_format(abs($runningBalance), 2, ',', '.') . ' TL borcu vardır.'
            : ($runningBalance > 0
                ? 'Hesabın toplam ' . number_format($runningBalance, 2, ',', '.') . ' TL alacağı vardır.'
                : 'Hesabın borcu yoktur.');
        $sheet->mergeCells('A3:E3');
        $sheet->setCellValue('A3', $summaryText);
        $sheet->getStyle('A3')->getFont()->setBold(true);
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $summaryRgb = $runningBalance < 0 ? 'FEE2E2' : ($runningBalance > 0 ? 'D1FAE5' : 'F1F5F9');
        $sheet->getStyle('A3')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($summaryRgb);
        $sheet->fromArray(['Tarih', 'Açıklama', 'Borç (TL)', 'Alacak (TL)', 'Bakiye (TL)'], null, 'A4');
        $this->applyHeaderStyle($sheet, 'A4:E4');
        $row = 5;
        // Açılış bakiyesi satırı
        $sheet->fromArray([
            \Carbon\Carbon::parse($dateFrom)->format('d.m.Y'),
            'Dönem Açılış Bakiyesi',
            $openingBalance < 0 ? abs($openingBalance) : 0,
            $openingBalance > 0 ? $openingBalance : 0,
            $openingBalance,
        ], null, 'A' . $row);
        $sheet->getStyle('A' . $row . ':E' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
        $sheet->getStyle('C' . $row . ':E' . $row)->getNumberFormat()->setFormatCode($tlFormat);
        $row++;
        foreach ($transactions as $tx) {
            $description = $tx->description ?? '-';
            if ($tx->transactionable instanceof Due && $tx->transactionable->due_type) {
                $description .= ' · '.$tx->transactionable->due_type->label();
            }
            $sheet->fromArray([
                $tx->transaction_date?->format('d.m.Y'),
                $description,
                $tx->type === 'debit' ? $tx->amount : 0,
                $tx->type === 'credit' ? $tx->amount : 0,
                $tx->running_balance,
            ], null, 'A' . $row);
            $sheet->getStyle('C' . $row . ':E' . $row)->getNumberFormat()->setFormatCode($tlFormat);
            $row++;
        }
        // Dip toplam satırı
        $dataStartRow = 5; // açılış satırı dahil veri başlangıcı
        $dataEndRow   = $row - 1;
        $sheet->fromArray([
            '',
            'TOPLAM',
            $statementDebitTotal,
            $statementCreditTotal,
            $runningBalance,
        ], null, 'A' . $row);
        $sheet->getStyle('A' . $row . ':E' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':E' . $row)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F1F5F9');
        $sheet->getStyle('C' . $row . ':E' . $row)->getNumberFormat()->setFormatCode($tlFormat);
        $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

        foreach (['A' => 13, 'B' => 36, 'C' => 14, 'D' => 14, 'E' => 14] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $accountSlug = $account ? preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(str_replace(
            ['ç','ğ','ı','ö','ş','ü','Ç','Ğ','İ','Ö','Ş','Ü'],
            ['c','g','i','o','s','u','c','g','i','o','s','u'],
            $account->name
        ))) : 'hesap';

        $statementCompensation = (float) $transactions->whereNotNull('late_compensation_allocation_id')->sum('amount');
        if ($statementCompensation > 0) {
            $sheet->fromArray(['Tahsil edilen Gecikme Tazminatı', null, $statementCompensation], null, 'A'.($row + 2));
        }

        return $this->excelResponse($spreadsheet, 'cari-ekstre-' . $accountSlug);
    }

    // -------------------------------------------------------------------------
    // 5. AİDAT TAHSİLAT RAPORU
    // -------------------------------------------------------------------------

    public function dueCollection(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:aidat,malik_payi']]);
        $year     = (int)$request->input('year', now()->year);
        $filterDueType = $request->input('due_type', 'aidat');
        $reportTitle = $filterDueType === 'malik_payi' ? 'Kat Maliki Borçları Tahsilat Raporu' : 'Daire Sakini Borçları Tahsilat Raporu';
        $months   = range(1, 12);

        $accounts = Account::where('accounts.apartment_id', $apartment->id)
            ->whereIn('accounts.type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->with('unit')
            ->whereHas('unit')
            ->join('units', 'units.id', '=', 'accounts.unit_id')
            ->orderByRaw('LENGTH(units.unit_no), units.unit_no')
            ->orderByRaw("CASE WHEN accounts.type = 'owner' THEN 0 WHEN accounts.type = 'tenant' THEN 1 ELSE 2 END")
            ->select('accounts.*')
            ->get();

        $dues = Due::where('apartment_id', $apartment->id)
            ->where('due_type', $filterDueType)
            ->recordDatesBetween($year.'-01-01', $year.'-12-31')
            ->with(['unit', 'account'])
            ->get();

        // [account_id][month] = status
        $cutoff = min(now('Europe/Istanbul')->toDateString(), $year.'-12-31');
        $receipts = $this->compensationBalances()->hasHistory($apartment)
            ? $this->compensationBalances()->receipts($apartment->id, $year.'-01-01', $cutoff, $filterDueType) : null;
        $balances = $this->compensationBalances()->forDues($apartment, $dues, $cutoff, true);
        $matrix = $this->collectionStatusMatrix($dues, $balances, $cutoff);

        $monthNames = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

        $availableYears = range(now()->year, max(now()->year - 5, 2020), -1);

        return view('reports.due-collection', compact('apartment', 'accounts', 'months', 'matrix', 'monthNames', 'year', 'availableYears', 'filterDueType', 'reportTitle', 'receipts'));
    }

    public function dueCollectionExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:aidat,malik_payi']]);
        $year     = (int)$request->input('year', now()->year);
        $filterDueType = $request->input('due_type', 'aidat');
        $reportTitle = $filterDueType === 'malik_payi' ? 'Kat Maliki Borçları Tahsilat Raporu' : 'Daire Sakini Borçları Tahsilat Raporu';
        $months   = range(1, 12);

        $accounts = Account::where('accounts.apartment_id', $apartment->id)
            ->whereIn('accounts.type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->with('unit')
            ->whereHas('unit')
            ->join('units', 'units.id', '=', 'accounts.unit_id')
            ->orderByRaw('LENGTH(units.unit_no), units.unit_no')
            ->orderByRaw("CASE WHEN accounts.type = 'owner' THEN 0 WHEN accounts.type = 'tenant' THEN 1 ELSE 2 END")
            ->select('accounts.*')
            ->get();

        $dues = Due::where('apartment_id', $apartment->id)
            ->where('due_type', $filterDueType)
            ->recordDatesBetween($year.'-01-01', $year.'-12-31')
            ->with(['unit', 'account'])->get();

        $cutoff = min(now('Europe/Istanbul')->toDateString(), $year.'-12-31');
        $receipts = $this->compensationBalances()->hasHistory($apartment)
            ? $this->compensationBalances()->receipts($apartment->id, $year.'-01-01', $cutoff, $filterDueType) : null;
        $balances = $this->compensationBalances()->forDues($apartment, $dues, $cutoff, true);
        $matrix = $this->collectionStatusMatrix($dues, $balances, $cutoff);

        $monthNames = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.due-collection-pdf', compact('apartment', 'accounts', 'months', 'matrix', 'monthNames', 'year', 'filterDueType', 'reportTitle', 'receipts'), 'tahsilat-raporu-'.$filterDueType, true);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle($filterDueType === 'malik_payi' ? 'Kat Maliki Tahsilat' : 'Daire Sakini Tahsilat');
        $sheet->mergeCells('A1:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(13) . '1');
        $sheet->setCellValue('A1', mb_strtoupper($reportTitle, 'UTF-8') . ' — ' . $apartment->name . ' — ' . $year);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $header = ['Daire / Hesap'];
        foreach ($monthNames as $mn) $header[] = $mn;
        $sheet->fromArray($header, null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(13) . '3');

        $row = 4;
        foreach ($accounts as $account) {
            $rowData = [$account->unit?->unit_no . ' - ' . $account->name];
            foreach ($months as $m) {
                $status = $matrix[$account->id][$m] ?? '-';
                $labels = ['paid' => 'Ödendi', 'partial' => 'Kısmi', 'overdue' => 'Gecikmeli', 'pending' => 'Bekliyor', '-' => '-'];
                $rowData[] = $labels[$status] ?? $status;
            }
            $sheet->fromArray($rowData, null, 'A' . $row);
            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(30);
        for ($i = 2; $i <= 13; $i++) {
            $sheet->getColumnDimensionByColumn($i)->setWidth(9);
        }

        if (($receipts->compensation ?? 0) > 0) {
            $sheet->fromArray(['Ana para tahsilatı', $receipts->principal], null, 'A'.$row++);
            $sheet->fromArray(['Tahsil edilen Gecikme Tazminatı', $receipts->compensation], null, 'A'.$row);
        }

        return $this->excelResponse($spreadsheet, 'tahsilat-raporu-'.$filterDueType);
    }

    private function collectionStatusMatrix($dues, $balances, string $cutoff): array
    {
        $matrix = [];
        foreach ($dues->groupBy(function ($due) {
            $month = $due->record_date?->month;
            return $due->account_id.'-'.$month;
        }) as $group) {
            $first = $group->first();
            $month = $first->record_date?->month;
            if (! $first->account_id || ! $month) continue;
            $amount = (float) $group->sum('amount');
            $remaining = $group->sum(fn ($due) => isset($balances[$due->id]) ? $balances[$due->id]['remaining_principal'] / 100 : (float) $due->remaining_amount);
            $hasOverdue = $group->contains(fn ($due) => isset($balances[$due->id])
                ? $balances[$due->id]['remaining_principal'] > 0 && $due->due_date && $due->due_date->toDateString() < $cutoff
                : (float) $due->remaining_amount > 0 && $due->due_date?->isPast());
            $matrix[$first->account_id][$month] = $remaining <= 0
                ? 'paid'
                : ($remaining < $amount ? 'partial' : ($hasOverdue ? 'overdue' : 'pending'));
        }
        return $matrix;
    }

    // -------------------------------------------------------------------------
    // 6. GECİKME RAPORU
    // -------------------------------------------------------------------------

    public function overdue(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:all,aidat,malik_payi']]);
        $filterUnit = $request->input('unit_id');
        $filterAccount = $request->input('account_filter', 'all');
        $filterDueType = $request->input('due_type', 'all');
        $units = Unit::where('apartment_id', $apartment->id)->orderBy('unit_no')->get();

        $dues = Due::with(['account', 'unit', 'category'])
            ->where('apartment_id', $apartment->id)
            ->where('remaining_amount', '>', 0)
            ->where('due_date', '<', now())
            ->when($filterDueType !== 'all', fn ($q) => $q->where('due_type', $filterDueType))
            ->when($filterUnit, fn($q) => $q->where('unit_id', $filterUnit))
            ->tap(fn ($q) => $this->applyAccountFilter($q, $filterAccount))
            ->orderBy('due_date')
            ->get()
            ->map(function ($due) {
                $due->days_overdue = (int) now()->diffInDays($due->due_date, false) * -1;
                return $due;
            })
            ->sortBy(fn($due) => $due->unit?->unit_no, SORT_NATURAL, false)
            ->values();

        $this->compensationBalances()->attach($apartment, $dues);
        $totalOverdue = $dues->sum('remaining_amount');
        $avgDays      = $dues->count() ? round($dues->avg('days_overdue')) : 0;

        return view('reports.overdue', compact('apartment', 'dues', 'units', 'filterUnit', 'filterAccount', 'filterDueType', 'totalOverdue', 'avgDays'));
    }

    private function debtListReportData($apartment, Request $request): array
    {
        $request->validate([
            'unit_id' => ['sometimes', 'nullable', 'integer'],
            'due_type' => ['sometimes', 'in:all,aidat,malik_payi'],
            'show_inactive' => ['sometimes', 'boolean'],
            'hide_account_names' => ['sometimes', 'boolean'],
        ]);

        $filterUnit = $request->input('unit_id');
        $filterDueType = $request->input('due_type', 'all');
        $showInactive = $request->boolean('show_inactive');
        $hideAccountNames = $request->boolean('hide_account_names', true);
        $units = Unit::where('apartment_id', $apartment->id)->orderBy('unit_no')->get();

        $dues = Due::with([
                'account' => fn ($query) => $query->withTrashed(),
                'unit',
                'category',
            ])
            ->where('apartment_id', $apartment->id)
            ->where('remaining_amount', '>', 0)
            ->when($filterUnit, fn ($query) => $query->where('unit_id', $filterUnit))
            ->when($filterDueType !== 'all', fn ($query) => $query->where('due_type', $filterDueType))
            ->orderBy('due_date')
            ->get()
            ->filter(fn (Due $due) => $showInactive
                || ($due->account && ! $due->account->trashed() && ! $due->account->residenceHasEnded()))
            ->values();

        $this->compensationBalances()->attach($apartment, $dues);
        $groups = $dues
            ->groupBy(fn (Due $due) => $due->account_id)
            ->map(function ($accountDues) {
                $first = $accountDues->first();

                return (object) [
                    'account' => $first->account,
                    'unit' => $first->unit,
                    'dues' => $accountDues,
                    'total_remaining' => $accountDues->sum('remaining_amount'),
                    'remaining_compensation' => $accountDues->sum(fn (Due $due) => $due->relationLoaded('lateCompensationBalance')
                        ? $due->getRelation('lateCompensationBalance')['remaining_compensation'] : 0),
                ];
            })
            ->sortBy(fn ($group) => $group->unit?->unit_no, SORT_NATURAL, false)
            ->values();

        $dueTypeTitle = match ($filterDueType) {
            'aidat' => 'Daire Sakini Borç Listesi',
            'malik_payi' => 'Kat Maliki Borç Listesi',
            default => 'Genel Borç Listesi',
        };
        $tableTitle = $dueTypeTitle.($showInactive ? ' - Eski/Pasif Hesaplar Dahil' : '');
        $totalOverdue = $groups->sum('total_remaining');

        return compact('apartment', 'groups', 'units', 'filterUnit', 'filterDueType',
            'showInactive', 'hideAccountNames', 'tableTitle', 'totalOverdue');
    }

    public function overdue2(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        return view('reports.overdue2', $this->debtListReportData($apartment, $request));
    }

    public function overdueExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:all,aidat,malik_payi']]);
        $filterAccount = $request->input('account_filter', 'all');
        $filterDueType = $request->input('due_type', 'all');

        $dues = Due::with(['account', 'unit', 'category'])
            ->where('apartment_id', $apartment->id)
            ->where('remaining_amount', '>', 0)
            ->where('due_date', '<', now())
            ->when($filterDueType !== 'all', fn ($q) => $q->where('due_type', $filterDueType))
            ->when($request->input('unit_id'), fn($q) => $q->where('unit_id', $request->input('unit_id')))
            ->tap(fn ($q) => $this->applyAccountFilter($q, $filterAccount))
            ->orderBy('due_date')->get()
            ->map(function ($due) {
                $due->days_overdue = (int) now()->diffInDays($due->due_date, false) * -1;
                return $due;
            })
            ->sortBy(fn($due) => $due->unit?->unit_no, SORT_NATURAL, false)
            ->values();

        $this->compensationBalances()->attach($apartment, $dues);
        $totalOverdue = $dues->sum('remaining_amount');
        $avgDays      = $dues->count() ? round($dues->avg('days_overdue')) : 0;

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.overdue-pdf', ['apartment' => $apartment, 'dues' => $dues, 'totalOverdue' => $totalOverdue, 'avgDays' => $avgDays, 'filterDueType' => $filterDueType], 'gecikme-raporu');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Gecikme Raporu');
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', 'GECİKME RAPORU — ' . $apartment->name . ' — ' . now()->format('d.m.Y'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->fromArray(['Daire', 'Hesap Adı', 'Kategori', 'Açıklama', 'Vade Tarihi', 'Gecikme (Gün)', 'Toplam (₺)', 'Kalan (₺)'], null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:H3');
        $row = 4;
        foreach ($dues as $due) {
            $sheet->fromArray([
                $due->unit?->unit_no ?? '-',
                $due->account?->name ?? '-',
                $due->category?->name ?? '-',
                $due->description ?? '-',
                $due->due_date?->format('d.m.Y') ?? '-',
                $due->days_overdue,
                $due->amount,
                $due->remaining_amount,
            ], null, 'A' . $row++);
        }
        $sheet->setCellValue('H' . $row, $totalOverdue);
        $this->applyHeaderStyle($sheet, "A{$row}:H{$row}", 'FFb71c1c');
        foreach (['A' => 10, 'B' => 22, 'C' => 16, 'D' => 28, 'E' => 14, 'F' => 16, 'G' => 14, 'H' => 14] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getStyle('D4:D' . ($row - 1))->getAlignment()->setWrapText(true);

        $this->addDueExportAmounts($sheet, $dues, 9);
        return $this->excelResponse($spreadsheet, 'gecikme-raporu');
    }

    public function overdue2Export(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $data = $this->debtListReportData($apartment, $request);
        $groups = $data['groups'];
        $tableTitle = $data['tableTitle'];
        $totalOverdue = $data['totalOverdue'];
        $hideAccountNames = $data['hideAccountNames'];

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.debt-list-pdf', [
                'apartment' => $apartment,
                'groups' => $groups,
                'tableTitle' => $tableTitle,
                'totalOverdue' => $totalOverdue,
                'hideAccountNames' => $hideAccountNames,
            ], 'borclar-listesi');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Borç Listesi');
        $lastColumn = $hideAccountNames ? 'C' : 'D';
        $sheet->mergeCells('A1:'.$lastColumn.'1');
        $sheet->setCellValue('A1', $tableTitle . ' — ' . $apartment->name . ' — ' . now()->format('d.m.Y'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $headers = $hideAccountNames
            ? ['Daire', 'Detaylar', 'Toplam Borç (₺)']
            : ['Daire', 'Hesap Adı', 'Detaylar', 'Toplam Borç (₺)'];
        $outstanding = $groups->pluck('remaining_compensation');
        $showCompensation = $outstanding->sum() > 0;
        if ($showCompensation) {
            $headers = [...$headers, 'Gecikme Tazminatı (TL)', 'Toplam Ödenecek (TL)'];
            $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        }
        $sheet->fromArray($headers, null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:'.$lastColumn.'3');

        $row = 4;
        foreach ($groups as $groupIndex => $group) {
            $details = [];
            foreach ($group->dues as $due) {
                $details[] = sprintf(
                    '%s | %s ₺ | %s',
                    $due->created_at_manual?->format('d.m.Y') ?? $due->created_at?->format('d.m.Y') ?? '-',
                    number_format($due->remaining_amount, 2, ',', '.'),
                    $due->description ?? '-'
                );
            }

            $rowData = $hideAccountNames
                ? [$group->unit?->unit_no ?? '-', implode("\n", $details), $group->total_remaining]
                : [$group->unit?->unit_no ?? '-', $group->account?->name ?? '-', implode("\n", $details), $group->total_remaining];
            if ($showCompensation) {
                $rowData[] = $outstanding[$groupIndex] / 100;
                $rowData[] = $group->total_remaining + $outstanding[$groupIndex] / 100;
            }
            $sheet->fromArray($rowData, null, 'A' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
            $detailColumn = $hideAccountNames ? 'B' : 'C';
            $totalColumn = $hideAccountNames ? 'C' : 'D';
            if (! $hideAccountNames) {
                $sheet->getStyle('B' . $row)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            }
            $sheet->getStyle($detailColumn . $row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle($totalColumn . $row)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $row++;
        }

        $totalColumn = $hideAccountNames ? 'C' : 'D';
        $sheet->setCellValue($totalColumn . $row, $totalOverdue);
        if ($showCompensation) {
            $start = $hideAccountNames ? 'D' : 'E';
            $sheet->fromArray([$outstanding->sum() / 100, $totalOverdue + $outstanding->sum() / 100], null, $start.$row);
            foreach ([$start, $lastColumn] as $column) {
                $sheet->getColumnDimension($column)->setWidth(24);
            }
        }
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastColumn}{$row}", 'FFb71c1c');
        $sheet->getStyle("{$totalColumn}4:{$totalColumn}{$row}")->getNumberFormat()->setFormatCode('#,##0.00 "₺"');

        $widths = $hideAccountNames
            ? ['A' => 10, 'B' => 70, 'C' => 18]
            : ['A' => 10, 'B' => 22, 'C' => 70, 'D' => 18];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        return $this->excelResponse($spreadsheet, 'borclar-listesi');
    }

    // -------------------------------------------------------------------------
    // 7. YILLIK FAALİYET RAPORU
    // -------------------------------------------------------------------------

    private function annualDueQuery(int $apartmentId, int $year, string $dueType, ?int $month = null)
    {
        $period = $month ? sprintf('%04d-%02d', $year, $month) : (string) $year;
        $from = $month
            ? Carbon::create($year, $month, 1)->startOfMonth()->toDateString()
            : Carbon::create($year, 1, 1)->toDateString();
        $to = $month
            ? Carbon::create($year, $month, 1)->endOfMonth()->toDateString()
            : Carbon::create($year, 12, 31)->toDateString();

        return Due::withoutOpening()->where('apartment_id', $apartmentId)
            ->when($dueType !== 'all', fn ($query) => $query->where('due_type', $dueType))
            ->recordDatesBetween($from, $to);
    }

    public function annualActivity(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:all,aidat,malik_payi']]);
        $year = (int)$request->input('year', now()->year);
        $id   = $apartment->id;
        $filterDueType = $request->input('due_type', 'all');
        $dueTypeLabel = match ($filterDueType) {
            'aidat' => \App\Enums\DueType::Aidat->label(),
            'malik_payi' => \App\Enums\DueType::MalikPayi->label(),
            default => 'Tüm Borçlar',
        };
        $availableYears = range(now()->year, max(now()->year - 5, 2020), -1);

        $totalDues    = (float) $this->annualDueQuery($id, $year, $filterDueType)->sum('amount');
        $collectedDues= (float) $this->annualDueQuery($id, $year, $filterDueType)->sum(DB::raw('amount - remaining_amount'));
        $receipts = $this->compensationBalances()->hasHistory($apartment)
            ? $this->compensationBalances()->receipts($id, $year.'-01-01', min(now('Europe/Istanbul')->toDateString(), $year.'-12-31'), $filterDueType) : null;
        if ($receipts !== null) {
            $periodDues = $this->annualDueQuery($id, $year, $filterDueType)->get();
            $cutoff = min(now('Europe/Istanbul')->toDateString(), $year.'-12-31');
            $principalBalances = $this->compensationBalances()->forDues($apartment, $periodDues, $cutoff, true);
            $collectedDues = ($principalBalances->sum('initial_principal') - $principalBalances->sum('remaining_principal')) / 100;
        }
        $pendingDues  = $totalDues - $collectedDues;

        $totalExpenses = (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->sum('amount');
        $paidExpenses  = (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->where('is_paid', true)->sum('amount');
        $unpaidExpenses= $totalExpenses - $paidExpenses;

        $cashIn  = (float) CashTransaction::where('apartment_id', $id)->whereYear('transaction_date', $year)->where('type', 'income')->sum('amount');
        $cashOut = (float) CashTransaction::where('apartment_id', $id)->whereYear('transaction_date', $year)->where('type', 'expense')->sum('amount');

        // Aylık karşılaştırma
        $monthlyData = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyData[$m] = [
                'dues'     => (float) $this->annualDueQuery($id, $year, $filterDueType, $m)->sum('amount'),
                'payments' => $filterDueType === 'all'
                    ? (float) Payment::withoutOpening()->where('apartment_id', $id)->whereYear('payment_date', $year)->whereMonth('payment_date', $m)->sum('amount')
                    : (float) DB::table('payment_allocations')->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')->where('payments.is_opening', false)->join('dues', 'dues.id', '=', 'payment_allocations.due_id')->where('payments.apartment_id', $id)->where('dues.due_type', $filterDueType)->whereYear('payments.payment_date', $year)->whereMonth('payments.payment_date', $m)->whereNull('payment_allocations.expense_id')->sum(DB::raw('COALESCE(payment_allocations.principal_amount, payment_allocations.amount)')),
                'expenses' => (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->whereMonth('expense_date', $m)->sum('amount'),
            ];
        }

        $expenseByCategory = Expense::withoutOpening()->where('expenses.apartment_id', $id)
            ->whereYear('expense_date', $year)
            ->leftJoin('categories', fn($j) => $j->on('categories.id', '=', 'expenses.category_id')->whereNull('categories.deleted_at'))
            ->selectRaw("COALESCE(NULLIF(categories.name,''), NULLIF(expenses.category,''), 'Diğer') as cat, SUM(expenses.amount) as total")
            ->groupBy('cat')->orderByDesc('total')->pluck('total', 'cat');

        $monthNames = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

        return view('reports.annual-activity', compact(
            'apartment', 'year', 'availableYears',
            'totalDues', 'collectedDues', 'pendingDues',
            'totalExpenses', 'paidExpenses', 'unpaidExpenses',
            'cashIn', 'cashOut', 'filterDueType', 'dueTypeLabel',
            'monthlyData', 'monthNames', 'expenseByCategory', 'receipts'
        ));
    }

    public function annualActivityExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $request->validate(['due_type' => ['sometimes', 'in:all,aidat,malik_payi']]);
        $year = (int)$request->input('year', now()->year);
        $id   = $apartment->id;
        $filterDueType = $request->input('due_type', 'all');
        $dueTypeLabel = match ($filterDueType) {
            'aidat' => \App\Enums\DueType::Aidat->label(),
            'malik_payi' => \App\Enums\DueType::MalikPayi->label(),
            default => 'Tüm Borçlar',
        };
        $availableYears = [];

        $totalDues    = (float) $this->annualDueQuery($id, $year, $filterDueType)->sum('amount');
        $collectedDues= (float) $this->annualDueQuery($id, $year, $filterDueType)->sum(DB::raw('amount - remaining_amount'));
        $receipts = $this->compensationBalances()->hasHistory($apartment)
            ? $this->compensationBalances()->receipts($id, $year.'-01-01', min(now('Europe/Istanbul')->toDateString(), $year.'-12-31'), $filterDueType) : null;
        if ($receipts !== null) {
            $periodDues = $this->annualDueQuery($id, $year, $filterDueType)->get();
            $cutoff = min(now('Europe/Istanbul')->toDateString(), $year.'-12-31');
            $principalBalances = $this->compensationBalances()->forDues($apartment, $periodDues, $cutoff, true);
            $collectedDues = ($principalBalances->sum('initial_principal') - $principalBalances->sum('remaining_principal')) / 100;
        }
        $pendingDues  = $totalDues - $collectedDues;
        $totalExpenses = (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->sum('amount');
        $paidExpenses  = (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->where('is_paid', true)->sum('amount');
        $unpaidExpenses= $totalExpenses - $paidExpenses;
        $cashIn  = (float) CashTransaction::where('apartment_id', $id)->whereYear('transaction_date', $year)->where('type', 'income')->sum('amount');
        $cashOut = (float) CashTransaction::where('apartment_id', $id)->whereYear('transaction_date', $year)->where('type', 'expense')->sum('amount');
        $monthlyData = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyData[$m] = [
                'dues'     => (float) $this->annualDueQuery($id, $year, $filterDueType, $m)->sum('amount'),
                'payments' => $filterDueType === 'all'
                    ? (float) Payment::withoutOpening()->where('apartment_id', $id)->whereYear('payment_date', $year)->whereMonth('payment_date', $m)->sum('amount')
                    : (float) DB::table('payment_allocations')->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')->where('payments.is_opening', false)->join('dues', 'dues.id', '=', 'payment_allocations.due_id')->where('payments.apartment_id', $id)->where('dues.due_type', $filterDueType)->whereYear('payments.payment_date', $year)->whereMonth('payments.payment_date', $m)->whereNull('payment_allocations.expense_id')->sum(DB::raw('COALESCE(payment_allocations.principal_amount, payment_allocations.amount)')),
                'expenses' => (float) Expense::withoutOpening()->where('apartment_id', $id)->whereYear('expense_date', $year)->whereMonth('expense_date', $m)->sum('amount'),
            ];
        }
        $expenseByCategory = Expense::withoutOpening()->where('expenses.apartment_id', $id)
            ->whereYear('expense_date', $year)
            ->leftJoin('categories', fn($j) => $j->on('categories.id', '=', 'expenses.category_id')->whereNull('categories.deleted_at'))
            ->selectRaw("COALESCE(NULLIF(categories.name,''), NULLIF(expenses.category,''), 'Diğer') as cat, SUM(expenses.amount) as total")
            ->groupBy('cat')->orderByDesc('total')->pluck('total', 'cat');
        $monthNames = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.annual-activity-pdf', compact('apartment', 'year', 'totalDues', 'collectedDues', 'pendingDues', 'totalExpenses', 'paidExpenses', 'unpaidExpenses', 'cashIn', 'cashOut', 'monthlyData', 'monthNames', 'expenseByCategory', 'receipts', 'filterDueType', 'dueTypeLabel'), 'yillik-faaliyet-raporu');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Yıllık Faaliyet');
        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', 'YILLIK FAALİYET RAPORU — ' . $apartment->name . ' — ' . $year);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->fromArray(['Kalem', 'Tutar (₺)'], null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:B3');
        $summaryRows = [
            ['Toplam Tahakkuk - '.$dueTypeLabel, $totalDues],
            ['Tahsil Edilen - '.$dueTypeLabel, $collectedDues],
            ['Kalan - '.$dueTypeLabel, $pendingDues],
            ['Toplam Gider', $totalExpenses],
            ['Ödenen Gider', $paidExpenses],
            ['Ödenmemiş Gider', $unpaidExpenses],
            ['Kasa Geliri', $cashIn],
            ['Kasa Gideri', $cashOut],
            ['Kasa Bakiyesi', $cashIn - $cashOut],
        ];
        if (($receipts->compensation ?? 0) > 0) {
            $summaryRows[] = ['Tahsil edilen Gecikme Tazminatı', $receipts->compensation];
        }
        $row = 4;
        foreach ($summaryRows as $sr) {
            $sheet->fromArray($sr, null, 'A' . $row++);
        }

        $sheet->mergeCells('A' . ($row + 1) . ':D' . ($row + 1));
        $sheet->setCellValue('A' . ($row + 1), 'AYLIK DETAY');
        $this->applyHeaderStyle($sheet, 'A' . ($row + 1) . ':D' . ($row + 1));
        $row += 2;
        $sheet->fromArray(['Ay', 'Tahakkuk (₺)', 'Tahsilat (₺)', 'Gider (₺)'], null, 'A' . $row);
        $this->applyHeaderStyle($sheet, "A{$row}:D{$row}");
        $row++;
        foreach ($monthlyData as $m => $mData) {
            $sheet->fromArray([$monthNames[$m], $mData['dues'], $mData['payments'], $mData['expenses']], null, 'A' . $row++);
        }
        foreach (['A' => 30, 'B' => 18, 'C' => 18, 'D' => 18] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        return $this->excelResponse($spreadsheet, 'yillik-faaliyet-raporu');
    }

    // -------------------------------------------------------------------------
    // 8. BÜTÇE RAPORU
    // -------------------------------------------------------------------------

    public function budget(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $year = (int)$request->input('year', now()->year);
        $id   = $apartment->id;
        $availableYears = range(now()->year, max(now()->year - 5, 2020), -1);

        $categories = Category::withTrashed()->where('apartment_id', $id)
            ->where(fn ($query) => $query
                ->where(fn ($usable) => $usable->whereNull('deleted_at')->where('is_active', true)->where('allow_expense', true))
                ->orWhereHas('expenses'))
            ->get();

        $rows = $categories->map(function ($cat) use ($id, $year) {
            $actual = (float) Expense::withoutOpening()->where('apartment_id', $id)
                ->where('category_id', $cat->id)
                ->whereYear('expense_date', $year)
                ->sum('amount');
            return [
                'category'   => $cat->name,
                'budget'     => 0, // Bütçe sistemi eklenebilir; şimdilik 0
                'actual'     => $actual,
                'variance'   => 0 - $actual,
                'pct'        => 0,
            ];
        })->filter(fn($r) => $r['actual'] > 0);

        // Kategorisiz giderler
        $uncategorized = (float) Expense::withoutOpening()->where('apartment_id', $id)
            ->whereNull('category_id')
            ->whereYear('expense_date', $year)
            ->sum('amount');
        if ($uncategorized > 0) {
            $rows->push(['category' => 'Diğer / Kategorisiz', 'budget' => 0, 'actual' => $uncategorized, 'variance' => -$uncategorized, 'pct' => 0]);
        }

        $totalActual = $rows->sum('actual');

        return view('reports.budget', compact('apartment', 'year', 'availableYears', 'rows', 'totalActual'));
    }

    public function budgetExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $year = (int)$request->input('year', now()->year);
        $id   = $apartment->id;
        $availableYears = [];

        $categories = Category::withTrashed()->where('apartment_id', $id)
            ->where(fn ($query) => $query
                ->where(fn ($usable) => $usable->whereNull('deleted_at')->where('is_active', true)->where('allow_expense', true))
                ->orWhereHas('expenses'))
            ->get();
        $rows = $categories->map(function ($cat) use ($id, $year) {
            $actual = (float) Expense::withoutOpening()->where('apartment_id', $id)->where('category_id', $cat->id)->whereYear('expense_date', $year)->sum('amount');
            return ['category' => $cat->name, 'budget' => 0, 'actual' => $actual, 'variance' => -$actual, 'pct' => 0];
        })->filter(fn($r) => $r['actual'] > 0);
        $uncategorized = (float) Expense::withoutOpening()->where('apartment_id', $id)->whereNull('category_id')->whereYear('expense_date', $year)->sum('amount');
        if ($uncategorized > 0) $rows->push(['category' => 'Diğer / Kategorisiz', 'budget' => 0, 'actual' => $uncategorized, 'variance' => -$uncategorized, 'pct' => 0]);
        $totalActual = $rows->sum('actual');

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.budget-pdf', compact('apartment', 'year', 'rows', 'totalActual'), 'butce-raporu');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Bütçe Raporu');
        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', 'BÜTÇE RAPORU — ' . $apartment->name . ' — ' . $year);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->fromArray(['Kategori', 'Bütçe (₺)', 'Gerçekleşen (₺)', 'Fark (₺)'], null, 'A3');
        $this->applyHeaderStyle($sheet, 'A3:D3');
        $row = 4;
        foreach ($rows as $r) {
            $sheet->fromArray([$r['category'], $r['budget'], $r['actual'], $r['variance']], null, 'A' . $row++);
        }
        $sheet->fromArray(['TOPLAM', 0, $totalActual, -$totalActual], null, 'A' . $row);
        $this->applyHeaderStyle($sheet, "A{$row}:D{$row}", 'FF37474f');
        foreach (['A' => 28, 'B' => 16, 'C' => 18, 'D' => 14] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        return $this->excelResponse($spreadsheet, 'butce-raporu');
    }

    // -------------------------------------------------------------------------
    // 9. AYLIK AİDAT PANO TABLOSU
    // -------------------------------------------------------------------------

    private function accountsInReportMonth(\Illuminate\Support\Collection $accounts, Carbon $parsedMonth): \Illuminate\Support\Collection
    {
        return $accounts->filter(function (Account $account) use ($parsedMonth) {
            $monthStart = $parsedMonth->copy()->startOfMonth();
            $monthEnd = $parsedMonth->copy()->endOfMonth();

            if ($account->account_opening_date?->gt($monthEnd)
                || $account->account_end_date?->lt($monthStart)) {
                return false;
            }

            if ($account->type === Account::TYPE_TENANT) {
                $assignments = $account->tenantAssignments->where('unit_id', $account->unit_id);
                if ($assignments->isNotEmpty()) {
                    return $assignments->contains(fn ($assignment) =>
                        (! $assignment->move_in_date || $assignment->move_in_date->lte($monthEnd))
                        && (! $assignment->move_out_date || $assignment->move_out_date->gte($monthStart))
                    );
                }
            }

            return true;
        })->values();
    }

    private function monthlyBoardData($apartment, Request $request): array
    {
        $request->validate([
            'due_type' => ['sometimes', \Illuminate\Validation\Rule::in(\App\Enums\DueType::values())],
            'month' => ['sometimes', 'date_format:Y-m'],
            'month_end' => ['sometimes', 'date_format:Y-m'],
            'period_year' => ['required_with:period_month', 'integer', 'between:1,9999'],
            'period_month' => ['required_with:period_year', 'integer', 'between:1,12'],
            'period_step' => ['sometimes', 'in:previous,next,current'],
            'hide_account_type' => ['sometimes', 'boolean'],
            'hide_account_names' => ['sometimes', 'boolean'],
            'only_period_residents' => ['sometimes', 'boolean'],
        ]);
        $month = $request->input('month', now()->format('Y-m'));
        if ($request->filled('period_year') && $request->filled('period_month')) {
            $month = sprintf('%04d-%02d', $request->integer('period_year'), $request->integer('period_month'));
        }
        $parsedMonth = Carbon::createFromFormat('!Y-m', $month);
        $parsedMonth = match ($request->input('period_step')) {
            'previous' => $parsedMonth->copy()->subMonthNoOverflow(),
            'next' => $parsedMonth->copy()->addMonthNoOverflow(),
            'current' => today()->startOfMonth(),
            default => $parsedMonth,
        };
        $currentMonth = today()->startOfMonth();
        if ($parsedMonth->gt($currentMonth)) {
            $parsedMonth = $currentMonth;
        }
        abort_unless($parsedMonth->year >= 1 && $parsedMonth->year <= 9999, 422);
        $month = $parsedMonth->format('Y-m');
        $selectedMonthStr = $parsedMonth->format('Y-m');
        $endMonth = $request->filled('month_end')
            ? Carbon::createFromFormat('!Y-m', $request->input('month_end'))->min($currentMonth)
            : $parsedMonth->copy();
        abort_if($endMonth->lt($parsedMonth), 422, 'Bitiş ayı başlangıç ayından önce olamaz.');
        $monthEnd = $endMonth->format('Y-m');
        $reportMonths = [];
        for ($cursor = $parsedMonth->copy(); $cursor->lte($endMonth); $cursor->addMonth()) {
            $reportMonths[] = $cursor->format('Y-m');
        }
        $hideAccountType = $request->boolean('hide_account_type', false);
        $hideAccountNames = $request->boolean('hide_account_names', false);
        $balanceDate = today()->toDateString();
        if ($this->compensationBalances()->hasHistory($apartment)) {
            $balanceDate = min($balanceDate, $endMonth->copy()->endOfMonth()->toDateString());
        }
        $reportDueType = $request->input('due_type', 'aidat');
        $onlyPeriodResidents = $reportDueType === 'aidat' && $request->boolean('only_period_residents', true);
        $reportLabel = $reportDueType === 'malik_payi' ? 'Kat Maliki Borç Tablosu' : 'Daire Sakini Borç Tablosu';
        $id = $apartment->id;

        $accountsQuery = Account::withTrashed()->where('accounts.apartment_id', $id)
            ->whereIn('accounts.type', [Account::TYPE_OWNER, Account::TYPE_TENANT])
            ->with(['unit', 'tenantAssignments'])
            ->whereHas('unit')
            ->join('units', 'units.id', '=', 'accounts.unit_id')
            ->orderByRaw('LENGTH(units.unit_no), units.unit_no')
            ->orderByRaw("CASE WHEN accounts.type = 'owner' THEN 0 WHEN accounts.type = 'tenant' THEN 1 ELSE 2 END")
            ->select('accounts.*');

        $accounts = $accountsQuery->get();

        // Reconstruct balances using payment dates, including debts settled after the cutoff.
        $duesQuery = Due::where('apartment_id', $id)
            ->whereIn('account_id', $accounts->pluck('id'))
            ->beforeRecordDate($endMonth->copy()->addMonth()->toDateString());
        $duesQuery->withSum(['allocations as board_allocated_amount' => fn ($query) =>
            $query->whereNull('expense_id')->whereHas('payment', fn ($payment) => $payment->where('apartment_id', $id)->whereDate('payment_date', '<=', $balanceDate))
        ], DB::raw('COALESCE(payment_allocations.principal_amount, payment_allocations.amount)'));
        $boardDues = $duesQuery->get();
        $boardBalances = $this->compensationBalances()->attach($apartment, $boardDues, $balanceDate);
        $reportDues = $boardDues->each(function ($due) {
            $due->board_remaining_amount = max(0, round((float) $due->amount - (float) $due->board_allocated_amount, 2));
        })->filter(fn ($due) => $due->period >= $selectedMonthStr || $due->board_remaining_amount > 0);
        $unknownDuesCount = $reportDues->filter(fn ($due) => ! in_array($due->getRawOriginal('due_type'), \App\Enums\DueType::values(), true))->count();
        $allDues = $reportDues->filter(fn ($due) => $due->getRawOriginal('due_type') === $reportDueType);

        $activeAccounts = $accounts->filter(fn ($account) => $account->is_active && ! $account->trashed());
        $eligibleResidents = collect($reportMonths)->flatMap(fn ($value) =>
            $this->accountsInReportMonth($activeAccounts, Carbon::createFromFormat('!Y-m', $value))->pluck('id')
        )->flip();
        $relevantAccountIds = $allDues->pluck('account_id')->flip();
        $accounts = $accounts->groupBy('unit_id')->flatMap(function ($group) use ($relevantAccountIds, $reportDueType, $eligibleResidents) {
            // Keep every relevant account; selecting a single resident can hide debts.
            $relevant = $group->filter(fn ($account) => $relevantAccountIds->has($account->id));
            if ($relevant->isNotEmpty()) {
                return $relevant;
            }
            $group = $group->filter(fn ($account) => $eligibleResidents->has($account->id));
            if ($group->isEmpty()) {
                return collect();
            }
            $preferredType = $reportDueType === 'malik_payi' ? Account::TYPE_OWNER : Account::TYPE_TENANT;
            return collect([$group->firstWhere('type', $preferredType) ?? $group->first()]);
        })->values();

        $getDueMonth = fn ($due) => $due->period;
        $selectedByAccount = $allDues->filter(fn ($due) => ! $due->is_opening && $getDueMonth($due) >= $selectedMonthStr && $getDueMonth($due) <= $monthEnd)->groupBy('account_id');
        $pastByAccount = $allDues->filter(fn ($due) => $due->is_opening || $getDueMonth($due) < $selectedMonthStr)->groupBy('account_id');
        if ($onlyPeriodResidents) {
            $residentAccounts = collect();
            foreach ($reportMonths as $residentMonth) {
                $residentParsedMonth = Carbon::createFromFormat('!Y-m', $residentMonth);
                $monthResidents = $accounts->groupBy('unit_id')->flatMap(function ($group) use ($residentParsedMonth, $selectedByAccount) {
                    $parsedMonth = $residentParsedMonth;
                    $periodAccounts = $this->accountsInReportMonth($group, $parsedMonth);
                    $tenants = $periodAccounts->filter(function ($account) use ($parsedMonth) {
                        if ($account->type !== Account::TYPE_TENANT) {
                            return false;
                        }
                        $monthStart = $parsedMonth->copy()->startOfMonth();
                        $monthEnd = $parsedMonth->copy()->endOfMonth();
                        $assignments = $account->tenantAssignments->where('unit_id', $account->unit_id);
                        if ($assignments->isNotEmpty()) {
                            return $assignments->contains(fn ($assignment) =>
                                $assignment->move_in_date?->lte($monthEnd)
                                && (! $assignment->move_out_date || $assignment->move_out_date->gte($monthStart))
                            );
                        }
                        return (int) $account->unit?->occupant_account_id === (int) $account->id;
                    })->values();
                    if ($tenants->isNotEmpty()) {
                        return $tenants;
                    }
                    $selectedOwner = $periodAccounts->first(fn ($account) =>
                        $account->type === Account::TYPE_OWNER && $selectedByAccount->has($account->id));
                    $owner = $selectedOwner
                        ?? $periodAccounts->first(fn ($account) => $account->type === Account::TYPE_OWNER
                            && (int) $account->unit?->owner_account_id === (int) $account->id)
                        ?? $periodAccounts->firstWhere('type', Account::TYPE_OWNER);
                    return $owner ? collect([$owner]) : collect();
                })->values();
                $residentAccounts = $residentAccounts->concat($monthResidents);
            }
            $residentIds = $residentAccounts->pluck('id')->flip();
            $accounts = $accounts->filter(fn ($account) => $residentIds->has($account->id))->values();
        }
        $accountData = [];
        $monthlyData = [];
        foreach ($accounts as $account) {
            $selected = $selectedByAccount[$account->id] ?? collect();
            $past = $pastByAccount[$account->id] ?? collect();
            $pastRemaining = (float) $past->sum('board_remaining_amount');
            $monthly = [];
            foreach ($reportMonths as $key) {
                $dues = $selected->filter(fn ($due) => $getDueMonth($due) === $key);
                $amount = round((float) $dues->sum('amount'), 2);
                $remaining = round((float) $dues->sum('board_remaining_amount'), 2);
                $paid = round((float) $dues->sum('board_allocated_amount'), 2);
                $monthly[$key] = ['amount' => $amount, 'remaining' => $remaining, 'paid' => $paid,
                    'status' => $amount <= 0 ? '—' : ($remaining <= 0 ? '✓ Ödendi' : ($paid > 0 ? 'Kısmi ödendi' : '✗ Ödenmedi'))];
            }
            $monthlyData[$account->id] = $monthly;
            $outstandingCompensation = $past->concat($selected)->sum(fn (Due $due) => $boardBalances[$due->id]['remaining_compensation'] ?? 0) / 100;
            $accountData[$account->id] = [
                'compensation' => $outstandingCompensation,
                'pastRemaining' => $pastRemaining,
                'selectedAmount' => (float) $selected->sum('amount'),
                'paid' => (float) $selected->sum('board_allocated_amount'),
                'remaining' => (float) $past->sum('board_remaining_amount') + (float) $selected->sum('board_remaining_amount'),
            ];
        }

        $trMonths = [1=>'Ocak',2=>'Şubat',3=>'Mart',4=>'Nisan',5=>'Mayıs',6=>'Haziran',7=>'Temmuz',8=>'Ağustos',9=>'Eylül',10=>'Ekim',11=>'Kasım',12=>'Aralık'];
        $reportTitle = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $reportLabel), 'UTF-8');
        $periodLabel = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $trMonths[$parsedMonth->month]), 'UTF-8').' '.$parsedMonth->year;
        $rangeLabel = $trMonths[$parsedMonth->month].' '.$parsedMonth->year;
        if ($monthEnd !== $month) {
            $rangeLabel .= ' – '.$trMonths[$endMonth->month].' '.$endMonth->year;
            $periodLabel = mb_strtoupper($rangeLabel, 'UTF-8');
        }
        $subtitle = $periodLabel.' - '.$apartment->name;
        $title = $reportTitle.' - '.$subtitle;

        return compact('apartment', 'accounts', 'month', 'parsedMonth', 'selectedMonthStr', 'monthEnd', 'reportMonths', 'rangeLabel', 'monthlyData',
            'reportDueType', 'reportLabel', 'accountData', 'balanceDate',
            'unknownDuesCount', 'trMonths', 'title', 'subtitle',
            'hideAccountType', 'hideAccountNames', 'onlyPeriodResidents');
    }

    public function monthlyBoard(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        return view('reports.monthly-board', $this->monthlyBoardData($apartment, $request));
    }

    public function monthlyBoardExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $data = $this->monthlyBoardData($apartment, $request);
        $filename = 'aylik-borc-tablosu-'.$data['reportDueType'].'-'.$data['month'].($data['monthEnd'] !== $data['month'] ? '-'.$data['monthEnd'] : '');
        if ($type === 'pdf') {
            return $this->pdfResponse('reports.monthly-board-pdf', $data, $filename);
        }
        $accounts = $data['accounts'];
        $accountData = $data['accountData'];
        $trMonths = $data['trMonths'];
        $title = $data['title'];
        $hideAccountType = $data['hideAccountType'];
        $hideAccountNames = $data['hideAccountNames'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle($data['reportDueType'] === 'malik_payi' ? 'Kat Maliki Borç Tablosu' : 'Daire Sakini Borç Tablosu');
        $headers = ['Daire No'];
        if (! $hideAccountNames) $headers[] = 'Hesap Adı';
        $headers[] = 'Geçmiş Borç (₺)';
        foreach ($data['reportMonths'] as $key) {
            $headers[] = $trMonths[(int) substr($key, 5, 2)].' '.substr($key, 0, 4);
        }
        $headers[] = 'TOPLAM BORÇ';
        $showCompensation = array_sum(array_column($accountData, 'compensation')) > 0;
        if ($showCompensation) {
            $headers[] = 'Gecikme Tazminatı (TL)';
            $headers[] = 'Toplam Ödenecek (TL)';
        }
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->mergeCells('A1:'.$last.'1')->setCellValue('A1', $title);
        $sheet->setCellValue('A3', $data['unknownDuesCount'] > 0 ? $data['unknownDuesCount'].' adet borç türü belirlenmemiş borç bu tabloya dahil edilmedi.' : '');
        $sheet->fromArray($headers, null, 'A4');
        $this->applyHeaderStyle($sheet, 'A4:'.$last.'4');
        $row = 5;
        foreach ($accounts as $account) {
            $values = [$account->unit?->unit_no.($hideAccountType ? '' : ' ('.$account->type_label.')')];
            if (! $hideAccountNames) $values[] = $account->name;
            $item = $accountData[$account->id];
            $values[] = $item['pastRemaining'];
            foreach ($data['monthlyData'][$account->id] as $cell) {
                $values[] = $cell['amount'] > 0 ? number_format($cell['amount'], 2, ',', '.').' ₺ ('.$cell['status'].')' : '—';
            }
            $values[] = $item['remaining'];
            if ($showCompensation) {
                $values[] = $item['compensation'];
                $values[] = $item['remaining'] + $item['compensation'];
            }
            $sheet->fromArray($values, null, 'A'.$row++);
        }
        $values = ['TOPLAM'];
        if (! $hideAccountNames) $values[] = '';
        $values[] = array_sum(array_column($accountData, 'pastRemaining'));
        foreach ($data['reportMonths'] as $key) {
            $values[] = array_sum(array_map(fn ($item) => $item[$key]['amount'], $data['monthlyData']));
        }
        $values[] = array_sum(array_column($accountData, 'remaining'));
        if ($showCompensation) {
            $values[] = array_sum(array_column($accountData, 'compensation'));
            $values[] = $values[count($values) - 2] + $values[count($values) - 1];
        }
        $sheet->fromArray($values, null, 'A'.$row);
        $this->applyHeaderStyle($sheet, 'A'.$row.':'.$last.$row);
        for ($col = 1; $col <= count($headers); $col++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col))->setWidth($col === 1 ? 16 : ($col === 2 && ! $hideAccountNames ? 24 : 30));
        }
        return $this->excelResponse($spreadsheet, $filename);
    }

    // -------------------------------------------------------------------------
    // GİDER RAPORU
    // -------------------------------------------------------------------------

    public function expenses(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        return view('reports.expenses', $this->expenseReportData($apartment, $request));
    }

    public function expensesExport(CurrentApartment $currentApartment, Request $request, string $type)
    {
        $apartment = $this->getApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) return $apartment;

        $data = $this->expenseReportData($apartment, $request);

        if ($type === 'pdf') {
            return $this->pdfResponse('reports.expenses-pdf', $data, 'gider-raporu');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Gider Raporu');
        $lastCol = 'C';
        $sheet->mergeCells("A1:{$lastCol}1");
        $reportTitle = $data['basis'] === 'category' ? 'KATEGORİLİ GİDER RAPORU' : 'AÇIKLAMALI GİDER RAPORU';
        $sheet->setCellValue('A1', $reportTitle . ' — ' . $data['apartment']->name);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->setCellValue('A2', $data['rangeLabel']);
        $sheet->setCellValue('A3', 'Gider Türü: '.$data['expenseRelationLabel']);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        if ($data['basis'] === 'category') {
            $sheet->fromArray(['Kategori', 'Tutar (₺)', 'Pay %'], null, 'A4');
            $this->applyHeaderStyle($sheet, 'A4:C4');
            $row = 5;
            foreach ($data['categories'] as $item) {
                $share = $data['total'] > 0 ? round(($item['amount'] / $data['total']) * 100, 1) : 0;
                $sheet->fromArray([$item['category'], $item['amount'], $share], null, 'A' . $row);
                $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "₺"');
                $row++;
            }
            $sheet->fromArray(['TOPLAM', $data['total'], 100], null, 'A' . $row);
            $this->applyHeaderStyle($sheet, "A{$row}:C{$row}", 'FF7f1d1d');
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "₺"');
            foreach (['A' => 32, 'B' => 18, 'C' => 12] as $col => $width) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }
        } else {
            $sheet->fromArray(['Tarih', 'Açıklama', 'Tutar (₺)'], null, 'A4');
            $this->applyHeaderStyle($sheet, 'A4:C4');
            $row = 5;
            foreach ($data['rows'] as $item) {
                $sheet->fromArray([$item['date'], $item['description'], $item['amount']], null, 'A' . $row);
                $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "₺"');
                $row++;
            }
            $sheet->fromArray(['', 'TOPLAM', $data['total']], null, 'A' . $row);
            $this->applyHeaderStyle($sheet, "A{$row}:C{$row}", 'FF7f1d1d');
            $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "₺"');
            foreach (['A' => 14, 'B' => 48, 'C' => 16] as $col => $width) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }
        }

        return $this->excelResponse($spreadsheet, 'gider-raporu');
    }

    private function reportExpenseRelation(Request $request): array
    {
        $request->validate(['expense_relation' => ['sometimes', \Illuminate\Validation\Rule::in(['all', ...\App\Enums\ExpenseRelation::values()])]]);
        $relation = $request->input('expense_relation', 'all');
        $label = $relation === 'all' ? 'Tümü' : \App\Enums\ExpenseRelation::from($relation)->label();
        return [$relation, $label];
    }

    private function reportPeriodData(Request $request): array
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'month_end' => ['nullable', 'date_format:Y-m'],
            'period_year' => ['required_with:period_month', 'integer', 'between:1,9999'],
            'period_month' => ['required_with:period_year', 'integer', 'between:1,12'],
            'period_from' => ['nullable', 'date_format:Y-m'],
            'period_to' => ['nullable', 'date_format:Y-m'],
        ]);
        $trMonths = [1=>'Ocak',2=>'Şubat',3=>'Mart',4=>'Nisan',5=>'Mayıs',6=>'Haziran',7=>'Temmuz',8=>'Ağustos',9=>'Eylül',10=>'Ekim',11=>'Kasım',12=>'Aralık'];
        $month = $request->input('month') ?: $request->input('period_from') ?: $request->input('period_to') ?: now()->format('Y-m');
        if ($request->filled('period_year')) {
            $month = sprintf('%04d-%02d', $request->integer('period_year'), $request->integer('period_month'));
        }
        $parsedMonth = Carbon::createFromFormat('!Y-m', $month)->min(today()->startOfMonth());
        $endMonth = Carbon::createFromFormat('!Y-m', $request->input('month_end') ?: $request->input('period_to') ?: $parsedMonth->format('Y-m'))
            ->min(today()->startOfMonth());
        abort_if($endMonth->lt($parsedMonth), 422, 'Bitiş ayı başlangıç ayından önce olamaz.');
        $month = $parsedMonth->format('Y-m');
        $monthEnd = $endMonth->format('Y-m');
        $rangeRequest = new Request(['period_from' => $month, 'period_to' => $monthEnd]);
        [$dateFrom, $dateTo, $periodFrom, $periodTo, $rangeLabel] = $this->resolveIncomeExpenseRange($rangeRequest);
        $pickerLabel = $trMonths[$parsedMonth->month].' '.$parsedMonth->year;
        if ($monthEnd !== $parsedMonth->format('Y-m')) {
            $endMonth = Carbon::createFromFormat('!Y-m', $monthEnd);
            $pickerLabel .= ' – '.$trMonths[$endMonth->month].' '.$endMonth->year;
        }
        return compact('month', 'monthEnd', 'parsedMonth', 'trMonths', 'pickerLabel', 'dateFrom', 'dateTo', 'periodFrom', 'periodTo', 'rangeLabel');
    }

    private function expenseReportData($apartment, Request $request): array
    {
        [$expenseRelation, $expenseRelationLabel] = $this->reportExpenseRelation($request);
        $periodData = $this->reportPeriodData($request);
        $dateFrom = $periodData['dateFrom'];
        $dateTo = $periodData['dateTo'];
        $basis = $request->input('basis') === 'category' ? 'category' : 'description';

        $expenses = Expense::withoutOpening()->with('categoryRelation')->forRelation($expenseRelation)
            ->where('apartment_id', $apartment->id)
            ->whereDate('expense_date', '>=', $dateFrom)
            ->whereDate('expense_date', '<=', $dateTo)
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();

        $rows = $expenses->values()->map(function ($expense, $index) {
            return [
                'no' => $index + 1,
                'date' => $expense->expense_date?->format('d.m.Y') ?? '—',
                'description' => $expense->description ?: '—',
                'category' => $expense->categoryRelation?->name ?: ($expense->category ?: 'Diğer'),
                'amount' => (float) $expense->amount,
            ];
        });

        $categories = $rows->groupBy('category')->map(function ($items, $category) {
            return [
                'category' => $category,
                'count' => $items->count(),
                'amount' => (float) $items->sum('amount'),
            ];
        })->sortByDesc('amount')->values();

        return array_merge($periodData, [
            'apartment' => $apartment,
            'basis' => $basis,
            'expenseRelation' => $expenseRelation,
            'expenseRelationLabel' => $expenseRelationLabel,
            'rows' => $rows,
            'categories' => $categories,
            'total' => (float) $rows->sum('amount'),
        ]);
    }
}
