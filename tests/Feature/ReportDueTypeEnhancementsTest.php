<?php

namespace Tests\Feature;

use App\Models\{Account, AccountTransaction, Apartment, Due, Expense, Payment, Unit, User};
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportDueTypeEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private Apartment $apartment;
    private Account $resident;
    private Account $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Rapor Apartmanı', 'unit_count' => 1]);
        $this->apartment->members()->attach($user->id, ['role' => 'owner']);
        $this->grantPaidFeatures($this->apartment);
        $unit = Unit::create(['apartment_id' => $this->apartment->id, 'unit_no' => '1']);
        $this->resident = Account::create(['apartment_id' => $this->apartment->id, 'unit_id' => $unit->id, 'type' => Account::TYPE_OWNER, 'name' => 'Ali Malik', 'is_active' => true]);
        $this->supplier = Account::create(['apartment_id' => $this->apartment->id, 'type' => Account::TYPE_SUPPLIER, 'name' => 'Tedarikçi', 'is_active' => true]);
        $unit->update(['owner_account_id' => $this->resident->id, 'occupant_account_id' => $this->resident->id]);
        $this->withSession([CurrentApartment::SESSION_KEY => $this->apartment->id])->actingAs($user);
    }

    private function due(string $type, float $amount, float $remaining, string $period = '2026-01'): Due
    {
        return Due::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'unit_id' => $this->resident->unit_id, 'due_type' => $type, 'period' => $period,
            'due_date' => $period.'-10', 'amount' => $amount, 'remaining_amount' => $remaining,
            'status' => $remaining <= 0 ? 'paid' : ($remaining < $amount ? 'partial' : 'unpaid')]);
    }

    public function test_collection_report_filters_due_type_and_combines_same_month_amounts(): void
    {
        $this->due('aidat', 100, 0);
        $this->due('aidat', 100, 100);
        $this->due('malik_payi', 300, 300);

        $aidat = $this->get(route('reports.due-collection', ['year' => 2026, 'due_type' => 'aidat']))->assertOk();
        $this->assertSame('partial', $aidat->viewData('matrix')[$this->resident->id][1]);
        $this->assertSame('Borç Tahsilat Raporu', $aidat->viewData('reportTitle'));
        $aidat->assertSeeText('Aidat ve Kullanım Borçları · 2026');

        $malik = $this->get(route('reports.due-collection', ['year' => 2026, 'due_type' => 'malik_payi']))->assertOk();
        $this->assertSame('overdue', $malik->viewData('matrix')[$this->resident->id][1]);
        $malik->assertSeeText('Kat Maliki Borçları · 2026');
        $pdf = view('reports.due-collection-pdf', $malik->original->getData())->render();
        $this->assertStringContainsString('<h2>Borç Tahsilat Raporu</h2>', $pdf);
        $this->assertStringContainsString('<h3>Kat Maliki Borçları · 2026</h3>', $pdf);
    }

    public function test_overdue_report_starts_after_the_due_day_and_labels_excel(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-01-10 22:30:00', 'UTC'));
        $this->grantPaidFeatures($this->apartment);
        $yesterday = $this->due('malik_payi', 100, 100);
        $today = $this->due('malik_payi', 200, 200);
        $today->update(['due_date' => '2026-01-11']);
        $this->due('aidat', 300, 300)->update(['due_date' => '2026-01-11']);

        $screen = $this->get(route('reports.overdue', ['due_type' => 'malik_payi']))->assertOk();
        $this->assertSame([$yesterday->id], $screen->viewData('dues')->modelKeys());
        $this->assertSame(1, $screen->viewData('dues')->first()->days_overdue);
        $empty = $this->get(route('reports.overdue', ['due_type' => 'aidat']))
            ->assertOk()->assertSeeText('Gecikmiş borç bulunamadı');
        $pdf = view('reports.overdue-pdf', $empty->original->getData())->render();
        $this->assertStringContainsString('Gecikmiş borç bulunamadı', $pdf);

        foreach (['malik_payi' => 'Kat Maliki Borçları', 'aidat' => 'Aidat ve Kullanım Borçları'] as $type => $label) {
            $response = $this->get(route('reports.overdue.export', ['type' => 'excel', 'due_type' => $type]))
                ->assertOk()->assertDownload();
            $path = tempnam(sys_get_temp_dir(), 'overdue-report-');
            ob_start();
            try {
                ($response->baseResponse->getCallback())();
                file_put_contents($path, ob_get_contents());
                $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $sheet = $book->getActiveSheet();
                $this->assertSame($label, $sheet->getCell('A2')->getValue());
                if ($type === 'malik_payi') {
                    $this->assertEquals(1, $sheet->getCell('F4')->getValue());
                    $this->assertEquals(100, $sheet->getCell('H4')->getValue());
                    $this->assertNull($sheet->getCell('F5')->getValue());
                } else {
                    $this->assertSame('Gecikmiş borç bulunamadı', $sheet->getCell('A4')->getValue());
                }
                $book->disconnectWorksheets();
            } finally {
                ob_end_clean();
                unlink($path);
            }
        }
    }

    public function test_overdue_and_annual_reports_filter_by_due_type(): void
    {
        $this->due('aidat', 100, 100);
        $this->due('malik_payi', 300, 300);
        Due::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'unit_id' => $this->resident->unit_id, 'due_type' => 'malik_payi', 'created_at_manual' => '2026-02-01',
            'due_date' => '2026-02-10', 'amount' => 50, 'remaining_amount' => 50, 'status' => 'unpaid']);

        $overdue = $this->get(route('reports.overdue', ['due_type' => 'aidat']))->assertOk();
        $this->assertSame(100.0, (float) $overdue->viewData('totalOverdue'));
        $this->assertCount(1, $overdue->viewData('dues'));

        $annual = $this->get(route('reports.annual-activity', ['year' => 2026, 'due_type' => 'malik_payi']))->assertOk();
        $this->assertSame(350.0, $annual->viewData('totalDues'));
        $this->assertSame('Kat Maliki Borcu', $annual->viewData('dueTypeLabel'));
        $this->assertSame(300.0, $annual->viewData('monthlyData')[1]['dues']);
        $this->assertSame(50.0, $annual->viewData('monthlyData')[2]['dues']);
        $this->assertSame(0.0, $annual->viewData('monthlyData')[10]['dues']);
    }

    public function test_annual_activity_reconciles_cash_and_reports_dated_partial_payments_in_all_formats(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-15 12:00:00'));
        $this->grantPaidFeatures($this->apartment);
        $cashBox = $this->apartment->cashBoxes()->create(['name' => 'Kasa']);
        $bank = $this->apartment->cashBoxes()->create(['name' => 'Banka', 'bank_name' => 'Test Bankası']);
        foreach ([
            [$cashBox, '2025-12-27', 'income', 500, 'Önceki giriş'],
            [$bank, '2025-12-29', 'expense', 80, 'Önceki çıkış'],
            [$bank, '2026-01-01', 'income', 100, 'Açılış bakiyesi'],
            [$cashBox, '2026-06-01', 'income', 50, 'Açılış bakiyesi'],
            [$bank, '2026-06-20', 'income', 160, 'Dönem girişi'],
            [$cashBox, '2026-12-31', 'expense', 190, 'Dönem çıkışı'],
            [$cashBox, '2027-01-02', 'income', 999, 'Sonraki dönem'],
        ] as [$box, $date, $type, $amount, $description]) {
            $box->transactions()->create(['apartment_id' => $this->apartment->id, 'transaction_date' => $date,
                'type' => $type, 'amount' => $amount, 'description' => $description, 'is_active' => true]);
        }

        $priorDue = $this->due('aidat', 200, 200, '2025-12');
        $due = $this->due('aidat', 200, 200);
        $expense = Expense::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'category' => 'Bakım', 'amount' => 400, 'remaining_amount' => 400, 'expense_date' => '2026-02-01']);
        Expense::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'category' => 'Bakım', 'amount' => 50, 'is_paid' => true, 'expense_date' => '2026-03-01']);
        $payment = fn (Account $account, string $date, int $amount) => Payment::create([
            'apartment_id' => $this->apartment->id, 'account_id' => $account->id, 'payment_date' => $date,
            'amount' => $amount, 'unallocated_amount' => $amount,
        ]);
        $payment($this->resident, '2026-02-15', 60)->allocateToDue($due, 60);
        $payment($this->resident, '2027-01-05', 30)->allocateToDue($due, 30);
        $payment($this->resident, '2026-02-16', 30)->allocateToDue($priorDue, 30);
        $payment($this->resident, '2026-02-17', 20);
        $payment($this->supplier, '2026-12-31', 100)->allocateToExpense($expense, 100);
        $payment($this->supplier, '2027-01-10', 50)->allocateToExpense($expense->fresh(), 50);

        $filters = ['year' => 2026];
        $screen = $this->get(route('reports.annual-activity', $filters))->assertOk();
        $summary = $screen->viewData('summarySections');
        $this->assertEquals([
            'Dönem başı devri' => 520, 'Dönem içi giriş' => 160, 'Dönem içi çıkış' => 190,
            'Dönem içinde kaydedilen açılış bakiyesi' => 50, 'Dönem sonu kasa/banka mevcudu' => 540,
        ], $summary['Kasa ve banka']);
        $this->assertEquals([
            'Dönem giderleri' => 450, 'Dönem giderlerinden ödenen' => 150, 'Dönem giderlerinden kalan' => 300,
        ], $summary['Giderler']);
        $this->assertEquals([
            'Dönem tahakkuku' => 200, 'Dönem tahakkukundan tahsil edilen ana para' => 60,
            'Dönem tahakkukundan kalan ana para' => 140, 'Dönemde alınan tahsilat' => 110,
        ], $summary['Borç ve tahsilat']);

        $filtered = $this->get(route('reports.annual-activity', $filters + ['due_type' => 'aidat']))->assertOk();
        $this->assertEquals(90, $filtered->viewData('monthlyData')[2]['payments']);
        $this->assertSame($summary['Kasa ve banka'], $filtered->viewData('summarySections')['Kasa ve banka']);
        $this->assertSame($summary['Giderler'], $filtered->viewData('summarySections')['Giderler']);
        $pdf = view('reports.annual-activity-pdf', $screen->original->getData())->render();

        $export = $this->get(route('reports.annual-activity.export', ['type' => 'excel'] + $filters))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'annual-report-');
        ob_start();
        try {
            ($export->baseResponse->getCallback())();
            file_put_contents($path, ob_get_contents());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $rows = collect($book->getActiveSheet()->toArray())->filter(fn ($row) => $row[0] !== null)->keyBy(0);
            foreach ($summary as $section) {
                foreach ($section as $label => $amount) {
                    $screen->assertSeeText($label);
                    $this->assertStringContainsString($label, $pdf);
                    $this->assertEquals($amount, $rows[$label][1]);
                }
            }
            $this->assertEquals(450, $rows['Bakım'][1]);
            $book->disconnectWorksheets();
        } finally {
            ob_end_clean();
            unlink($path);
        }
    }

    public function test_income_expense_includes_opening_balance_breakdown_and_expense_first(): void
    {
        Payment::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'amount' => 500, 'unallocated_amount' => 500, 'payment_date' => '2025-12-20']);
        Expense::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'category' => 'Eski', 'description' => 'Önceki gider', 'amount' => 100, 'expense_date' => '2025-12-21']);

        $aidat = $this->due('aidat', 100, 100, '2026-01');
        $malik = $this->due('malik_payi', 200, 200, '2026-01');
        $payment = Payment::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'amount' => 350, 'unallocated_amount' => 350, 'payment_date' => '2026-01-20']);
        $payment->allocateToDue($aidat, 100);
        $payment->allocateToDue($malik, 200);
        Expense::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'category' => 'Cari', 'description' => 'Dönem gideri', 'amount' => 70, 'expense_date' => '2026-01-22']);

        $response = $this->get(route('reports.income-expense', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
            ->assertOk()->assertSeeInOrder(['>Gider</th>', '>Gelir</th>'], false);
        $this->assertSame(400.0, $response->viewData('openingBalance'));
        $this->assertSame(680.0, $response->viewData('closingBalance'));
        $this->assertSame(100.0, $response->viewData('aidatIncome'));
        $this->assertSame(200.0, $response->viewData('ownerShareIncome'));
        $this->assertSame(50.0, $response->viewData('otherIncome'));
    }

    public function test_prior_years_are_descending_exclude_the_selection_and_reconcile_to_opening_balance(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-10'));
        foreach (['2022-12-31' => 100, '2024-01-01' => 200, '2026-08-31' => 300, '2026-09-01' => 400] as $date => $amount) {
            Payment::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
                'amount' => $amount, 'unallocated_amount' => $amount, 'payment_date' => $date]);
        }
        Expense::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'category' => 'Bakım', 'description' => 'Eski gider', 'amount' => 50, 'expense_date' => '2024-12-31']);
        Payment::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'amount' => 999, 'unallocated_amount' => 999, 'payment_date' => '2023-01-01']);
        $screen = $this->get(route('reports.income-expense', ['month' => '2026-09']))->assertOk()->assertSee('Geçmiş Dönemler');
        $history = $screen->viewData('historyRows');
        $this->assertSame([2026, 2025, 2024, 2023, 2022], $history->pluck('year')->all());
        $this->assertSame('01.01.2026 – 31.08.2026', $history->first()['period']);
        $this->assertEquals(600, $history->sum('income'));
        $this->assertEquals(50, $history->sum('expense'));
        $this->assertEquals(550, $history->sum('net'));
        $this->assertEquals($screen->viewData('openingBalance'), $history->sum('net'));
        $this->assertEquals(400, $screen->viewData('totalIncome'));
        $january = $this->get(route('reports.income-expense', ['month' => '2026-01']))->assertOk();
        $this->assertSame(2025, $january->viewData('historyRows')->first()['year']);
        $pdf = view('reports.income-expense-pdf', $screen->original->getData())->render();
        $this->assertStringContainsString('Geçmiş Dönemler', $pdf);
        $this->assertStringNotContainsString('Tahsilat', $pdf);
        $this->travelBack();
    }

    public function test_reports_index_contains_one_general_debt_list_card(): void
    {
        $html = $this->get(route('reports.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'href="'.route('reports.debt-list').'"'));
        $this->assertStringContainsString('Genel Borç Listesi', $html);
    }

    public function test_account_statement_shows_debt_opening_balance_on_the_debit_side(): void
    {
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'type' => 'debit', 'amount' => 1000, 'description' => 'Eski borç', 'transaction_date' => '2025-12-01']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'type' => 'credit', 'amount' => 400, 'description' => 'Eski ödeme', 'transaction_date' => '2025-12-15']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'type' => 'debit', 'amount' => 100, 'description' => 'Dönem borcu', 'transaction_date' => '2026-01-10']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->resident->id,
            'type' => 'credit', 'amount' => 50, 'description' => 'Dönem ödemesi', 'transaction_date' => '2026-01-20']);

        $response = $this->get(route('reports.account-statement', [
            'account_id' => $this->resident->id, 'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
        ]))->assertOk()->assertSee('600,00 ₺')->assertSee('>B</span>', false)
            ->assertDontSee('>Tür</th>', false);

        $this->assertSame(-600.0, $response->viewData('openingBalance'));
        $this->assertSame(700.0, $response->viewData('statementDebitTotal'));
        $this->assertSame(50.0, $response->viewData('statementCreditTotal'));
        $this->assertSame(-650.0, $response->viewData('runningBalance'));
        $this->assertStringContainsString('text-right text-red-500">600,00 ₺</td>', $response->getContent());
        $this->assertStringContainsString('text-right text-emerald-600"></td>', $response->getContent());

        $pdf = view('reports.account-statement-pdf', [
            'apartment' => $this->apartment, 'account' => $this->resident, 'transactions' => collect(),
            'dateFrom' => '2026-01-01', 'dateTo' => '2026-01-31', 'totalDebit' => 0, 'totalCredit' => 0,
            'statementDebitTotal' => 600, 'statementCreditTotal' => 0,
            'runningBalance' => -600, 'openingBalance' => -600, 'summaryText' => 'Hesabın toplam 600,00 TL borcu vardır.',
        ])->render();
        $this->assertStringContainsString('text-right text-red">600,00 TL</td>', $pdf);
        $this->assertStringContainsString('text-right text-green">—</td>', $pdf);
        $this->assertStringNotContainsString('<th>Tür</th>', $pdf);
    }

    public function test_supplier_statement_total_credit_card_includes_opening_credit(): void
    {
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'type' => 'credit', 'amount' => 1000, 'description' => 'Eski gider', 'transaction_date' => '2025-12-01']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'type' => 'debit', 'amount' => 400, 'description' => 'Eski ödeme', 'transaction_date' => '2025-12-15']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'type' => 'credit', 'amount' => 100, 'description' => 'Dönem gideri', 'transaction_date' => '2026-01-10']);
        AccountTransaction::create(['apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
            'type' => 'debit', 'amount' => 250, 'description' => 'Dönem ödemesi', 'transaction_date' => '2026-01-20']);

        $response = $this->get(route('reports.account-statement', [
            'account_id' => $this->supplier->id, 'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
        ]))->assertOk()->assertSee('700,00 ₺')->assertSee('250,00 ₺');

        $this->assertSame(250.0, $response->viewData('statementDebitTotal'));
        $this->assertSame(700.0, $response->viewData('statementCreditTotal'));
        $this->assertSame(450.0, $response->viewData('runningBalance'));
    }

    public function test_annual_expense_distribution_exports_actual_amounts_and_category_shares(): void
    {
        $category = \App\Models\Category::create([
            'apartment_id' => $this->apartment->id, 'name' => 'Bakım', 'allow_expense' => true,
        ]);
        foreach ([[$category->id, 300], [null, 100]] as [$categoryId, $amount]) {
            Expense::create([
                'apartment_id' => $this->apartment->id, 'account_id' => $this->supplier->id,
                'category_id' => $categoryId, 'amount' => $amount, 'expense_date' => '2026-04-05',
            ]);
        }
        $filters = ['year' => 2026];
        $screen = $this->get(route('reports.budget', $filters))->assertOk()->assertSeeText('Yıllık Gider Dağılımı');
        $this->assertEquals(400, $screen->viewData('totalActual'));
        $pdf = view('reports.budget-pdf', $screen->original->getData())->render();
        $this->assertStringContainsString('Yıllık Gider Dağılımı', $pdf);
        $this->assertStringContainsString('75.0%', $pdf);

        $export = $this->get(route('reports.budget.export', ['type' => 'excel'] + $filters))->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'annual-expense-distribution-');
        ob_start();
        try {
            ($export->baseResponse->getCallback())();
            file_put_contents($path, ob_get_contents());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame('Yıllık Gider Dağılımı', $sheet->getTitle());
            $this->assertSame([['Kategori', 'Gerçekleşen Gider', 'Pay %']], $sheet->rangeToArray('A3:C3'));
            $this->assertSame('C', $sheet->getHighestColumn());
            $this->assertEquals([['Bakım', 300, 0.75], ['Diğer / Kategorisiz', 100, 0.25], ['TOPLAM', 400, 1]],
                $sheet->rangeToArray('A4:C6', formatData: false));
            $book->disconnectWorksheets();
        } finally {
            ob_end_clean();
            unlink($path);
        }
    }

    public function test_updated_report_excel_exports_accept_the_same_filters(): void
    {
        $this->due('aidat', 100, 100);
        $this->due('malik_payi', 200, 200);

        $export = $this->get(route('reports.due-collection.export', ['type' => 'excel', 'year' => 2026, 'due_type' => 'malik_payi']))
            ->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'collection-report-');
        ob_start();
        try {
            ($export->baseResponse->getCallback())();
            file_put_contents($path, ob_get_contents());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame('Borç Tahsilat Raporu', $sheet->getCell('A1')->getValue());
            $this->assertSame('Kat Maliki Borçları · 2026 · Rapor Apartmanı', $sheet->getCell('A2')->getValue());
            $this->assertSame('Oca', $sheet->getCell('B3')->getValue());
            $book->disconnectWorksheets();
        } finally {
            ob_end_clean();
            unlink($path);
        }
        $this->get(route('reports.overdue.export', ['type' => 'excel', 'due_type' => 'aidat']))
            ->assertOk()->assertDownload();
        $this->get(route('reports.annual-activity.export', ['type' => 'excel', 'year' => 2026, 'due_type' => 'malik_payi']))
            ->assertOk()->assertDownload();
        $this->get(route('reports.income-expense.export', ['type' => 'excel', 'date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
            ->assertOk()->assertDownload();
    }
}
