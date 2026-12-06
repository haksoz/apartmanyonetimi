@php
    $installmentStatus = match (true) {
        $inst->status === 'generated' && $inst->has_missing_dues => $inst->live_due_count > 0 ? 'Eksik' : 'Oluşturulmadı',
        $inst->status === 'generated' => 'Tamamlandı',
        $inst->status === 'cancelled' => 'İptal',
        in_array($inst->period, $plan->skipped_periods ?? [], true) => 'Atlandı',
        ! $plan->is_active => 'Durduruldu',
        default => ($scheduledFor ?? null) ? 'Planlandı' : 'Oluşturulmadı',
    };
@endphp
@include('financial-plans._schedule-status', ['scheduleStatus' => $installmentStatus])
