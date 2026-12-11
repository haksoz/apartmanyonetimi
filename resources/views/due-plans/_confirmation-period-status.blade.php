<span @class([
    'inline-flex rounded-full px-2.5 py-1 text-xs font-medium',
    'bg-emerald-50 text-emerald-800' => $row['count'] > 0,
    'bg-sky-50 text-sky-800' => $row['scheduled_for'] !== null,
    'bg-slate-100 text-slate-700' => $row['count'] === 0 && $row['scheduled_for'] === null,
])>{{ $row['status'] }}</span>
