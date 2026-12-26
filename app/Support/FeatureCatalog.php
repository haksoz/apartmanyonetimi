<?php

namespace App\Support;

use App\Models\Feature;
use Illuminate\Support\Collection;

class FeatureCatalog
{
    public const DEFINITIONS = [
        'auto_dues' => ['Otomasyon ve planlama', 'Otomatik aidat oluşturma', 'Aidat planı tanımlama ve dönemlik aidat üretimi.', 'paid'],
        'expense_plans' => ['Otomasyon ve planlama', 'Gider planlama', 'Düzenli gider planı ve dönemlik gider üretimi.', 'paid'],
        'assessment_plans' => ['Otomasyon ve planlama', 'Taksitli borç planlama', 'Ek borçlandırmayı taksitler hâlinde planlama.', 'paid'],
        'expense_distribution' => ['Borçlandırma ve dağıtım', 'Gideri dairelere dağıtma', 'Giderlerden daire borçları oluşturma.', 'paid'],
        'distribution_advanced' => ['Borçlandırma ve dağıtım', 'Metrekare ve paya göre dağıtım', 'Borçlandırmada metrekare ve pay katsayısı kullanımı.', 'paid'],
        'report_monthly_board' => ['Raporlar', 'Aylık aidat panosu', 'Aylık borç tablosunu ekranda görüntüleme.', 'free'],
        'report_due_matrix' => ['Raporlar', 'Aidat tahsilat matrisi', 'Tahakkuk ve tahsilat matrisini ekranda görüntüleme.', 'free'],
        'report_overdue' => ['Raporlar', 'Gecikme raporu', 'Gecikmiş borçları ekranda görüntüleme.', 'free'],
        'report_annual' => ['Raporlar', 'Yıllık faaliyet raporu', 'Yıllık faaliyet raporunu ekranda görüntüleme.', 'free'],
        'report_budget' => ['Raporlar', 'Yıllık Gider Dağılımı', 'Yıllık gider dağılımını ekranda görüntüleme.', 'free'],
        'report_pdf' => ['Raporlar', 'PDF dışa aktarma', 'Erişilebilir raporların PDF çıktısını alma.', 'paid'],
        'report_excel' => ['Raporlar', 'Excel dışa aktarma', 'Erişilebilir raporların Excel çıktısını alma.', 'paid'],
        'documents' => ['Belge işlemleri', 'Gider belgesi yükleme', 'Giderlere fatura ve belge ekleme. Önceden eklenen belgeler görüntülenebilir.', 'paid'],
    ];

    public static function configurable(string $key): bool
    {
        return isset(self::DEFINITIONS[$key]);
    }

    public static function groups(Collection $features): Collection
    {
        return collect(self::DEFINITIONS)->map(function ($definition, $key) use ($features) {
            $feature = $features->firstWhere('key', $key);
            return $feature ? ['feature' => $feature, 'title' => $definition[1], 'description' => $definition[2], 'group' => $definition[0]] : null;
        })->filter()->groupBy('group');
    }

    public static function paidFeatures(): Collection
    {
        return Feature::query()->whereIn('key', array_keys(self::DEFINITIONS))->where('access', Feature::ACCESS_PAID)->get();
    }

    public static function title(Feature $feature): string
    {
        return self::DEFINITIONS[$feature->key][1] ?? $feature->name;
    }
}
