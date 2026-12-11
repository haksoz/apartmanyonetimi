<span @class([
    'inline-flex rounded-full px-2.5 py-1 text-xs font-medium',
    'bg-emerald-50 text-emerald-800' => $row['count'] > 0,
    'bg-sky-50 text-sky-800' => $row['status'] === 'Zamanı bekleniyor',
    'bg-amber-50 text-amber-900' => $row['status'] === 'Seçim bekliyor',
    'bg-slate-100 text-slate-700' => $row['count'] === 0 && ! in_array($row['status'], ['Zamanı bekleniyor', 'Seçim bekliyor'], true),
])>{{ $row['status'] }}</span>
