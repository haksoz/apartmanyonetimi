@include('financial-plans._schedule-status', [
    'scheduleStatus' => match ($p['status']) {
        'complete' => 'Tamamlandı',
        'incomplete' => 'Eksik',
        'skipped' => 'Atlandı',
        'stopped' => 'Durduruldu',
        default => $p['scheduled_for'] ? 'Planlandı' : 'Oluşturulmadı',
    },
])
