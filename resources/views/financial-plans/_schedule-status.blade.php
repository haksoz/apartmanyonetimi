<span @class([
    'inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium',
    'bg-emerald-50 text-emerald-800' => $scheduleStatus === 'Tamamlandı',
    'bg-amber-50 text-amber-800' => $scheduleStatus === 'Eksik',
    'bg-sky-50 text-sky-800' => $scheduleStatus === 'Planlandı',
    'bg-red-50 text-red-700' => $scheduleStatus === 'İptal',
    'bg-slate-100 text-slate-700' => ! in_array($scheduleStatus, ['Tamamlandı', 'Eksik', 'Planlandı', 'İptal'], true),
])>{{ $scheduleStatus }}</span>
