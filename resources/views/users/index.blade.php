@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-950">Kullanıcılar</h1>
        <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-700">Yeni AidatCep kullanıcısı, <span class="font-semibold">ilgili hesabın detayından</span> eklenir. Bu ekranda <span class="font-semibold">rol ve bina erişimi</span> yönetilir.</p>
    </div>

    <nav class="mb-4 flex gap-2" aria-label="Apartman kullanıcı durumu">
        <a href="{{ route('users.index') }}" @if($filter === 'aktif') aria-current="page" @endif class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl px-2 py-2 text-center text-sm font-semibold md:min-h-0 md:flex-none md:px-4 {{ $filter === 'aktif' ? 'bg-slate-950 text-white' : 'bg-white text-slate-700' }}">Aktif kullanıcılar</a>
        <a href="{{ route('users.index', ['durum' => 'eski']) }}" @if($filter === 'eski') aria-current="page" @endif class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl px-2 py-2 text-center text-sm font-semibold md:min-h-0 md:flex-none md:px-4 {{ $filter === 'eski' ? 'bg-slate-950 text-white' : 'bg-white text-slate-700' }}">Eski kullanıcılar</a>
    </nav>

    {{-- Desktop Table --}}
    <div class="hidden md:block overflow-hidden rounded-2xl bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left">
                <tr>
                    <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Daire</th>
                    <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Kullanıcı</th>
                    <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Hesap</th>
                    <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Rol</th>
                    <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500 text-right">İşlemler</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($users as $user)
                    @php
                        $role = $user->pivot->role;
                        $isActive = (bool) ($user->pivot->is_active ?? true);
                        $userAccounts = $linkedAccounts[$user->id] ?? collect();
                        $isCurrentUser = $user->id === auth()->id();
                    @endphp
                    <tr class="hover:bg-slate-50 transition-colors {{ ! $isActive ? 'opacity-60' : '' }}">
                        <td class="px-5 py-4">
                            @if ($userAccounts->isNotEmpty())
                                <div class="space-y-1">
                                    @foreach ($userAccounts->take(3) as $acc)
                                        @if ($acc->unit)
                                            <div class="font-semibold text-slate-900">{{ str_pad($acc->unit->unit_no, 2, '0', STR_PAD_LEFT) }} No</div>
                                        @endif
                                    @endforeach
                                    @if ($userAccounts->count() > 3)
                                        <div class="text-xs text-slate-400">+{{ $userAccounts->count() - 3 }} daha</div>
                                    @endif
                                </div>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            <div class="font-semibold text-slate-900">{{ $user->name }}</div>
                            @if ($userAccounts->contains(fn ($account) => $account->portalIsSuspended()))
                                <div class="mt-1 text-xs text-amber-700">Portal erişimi geçici durduruldu</div>
                            @endif
                            @if (! $user->isActivated())
                                <div class="mt-0.5 text-xs font-semibold text-amber-700">Davetli</div>
                            @endif
                            <div class="text-xs text-slate-500 mt-0.5">{{ $user->email }}</div>
                            @if ($user->phone)
                                <div class="text-xs text-slate-400 mt-0.5">{{ $user->phone }}</div>
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            @if ($userAccounts->isNotEmpty())
                                <div class="space-y-1">
                                    @foreach ($userAccounts->take(3) as $acc)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ $acc->residence_status_label }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">
                                    <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>Hesapsız
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            @if (! $isActive)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">
                                    <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>Erişim kapalı
                                </span>
                            @elseif (! $isCurrentUser)
                                <div class="space-y-1">
                                @if ($pendingManagerIds->contains($user->id))
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Kabul bekliyor
                                    </span>
                                @endif
                                <form method="POST" action="{{ route('users.role', $user) }}">
                                    @csrf
                                    @method('PATCH')
                                    <select name="role" onchange="changeManagementRole(this, @js(route('users.role', $user)), {{ $user->id }}, @js($user->name))"
                                        class="text-xs rounded-lg border px-2 py-1.5 focus:outline-none cursor-pointer {{ $role === 'owner' ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-blue-50 text-blue-700 border-blue-200' }}">
                                        <option value="member" {{ $role === 'member' ? 'selected' : '' }}>Üye</option>
                                        <option value="owner"    {{ $role === 'owner'    ? 'selected' : '' }}>Yönetici (devir)</option>
                                    </select>
                                </form>
                                </div>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $role === 'owner' ? 'bg-amber-50 text-amber-700' : 'bg-blue-50 text-blue-700' }}">
                                    {{ $role === 'owner' ? 'Yönetici' : 'Üye' }} (Siz)
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                @if (! $user->isActivated())
                                    <form method="POST" action="{{ route('users.invite', $user) }}" onsubmit="return confirm('Yeni davet bağlantısı üretilir. Daha önce verilen bağlantı geçersiz olur.')">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
                                            Davet bağlantısı
                                        </button>
                                    </form>
                                @endif
                                @if (! $isCurrentUser)
                                    <a href="{{ route('users.show', $user) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700">Erişimi yönet</a>
                                @endif
                                <a href="{{ route('users.show', $user) }}"
                                    class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
                                    Detay
                                </a>
                            </div>
                        </td>
                    </tr>
                    @if (session('invite_url') && (int) session('invite_user_id') === $user->id)
                        <tr class="bg-slate-50">
                            <td colspan="5" class="px-5 py-3">
                                @include('users._invite_link')
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-12 text-center text-slate-400">Bu grupta kullanıcı bulunmuyor.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Mobile Card View --}}
    <div class="md:hidden space-y-3">
        @forelse ($users as $user)
            @php
                $role = $user->pivot->role;
                $isActive = (bool) ($user->pivot->is_active ?? true);
                $userAccounts = $linkedAccounts[$user->id] ?? collect();
                $isCurrentUser = $user->id === auth()->id();
            @endphp
            <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 {{ ! $isActive ? 'opacity-60' : '' }}">
                <div class="flex items-start justify-between gap-2 mb-3">
                    <div class="min-w-0 break-words">
                        <div class="font-bold text-slate-900">{{ $user->name }}</div>
                        @if ($userAccounts->contains(fn ($account) => $account->portalIsSuspended()))
                            <div class="mt-1 text-xs text-amber-700">Portal erişimi geçici durduruldu</div>
                        @endif
                        @if (! $user->isActivated())
                            <div class="text-xs font-semibold text-amber-700">Davetli</div>
                        @endif
                        <div class="text-sm text-slate-500">{{ $user->email }}</div>
                        @if ($user->phone)
                            <div class="text-sm text-slate-400">{{ $user->phone }}</div>
                        @endif
                    </div>
                    <div>
                        @if (! $isActive)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>Erişim kapalı
                            </span>
                        @elseif ($pendingManagerIds->contains($user->id))
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Kabul bekliyor
                            </span>
                        @elseif ($role === 'owner')
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Yönetici
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-blue-500"></span>Üye
                            </span>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 mb-3 text-sm">
                    <div>
                        <div class="text-xs text-slate-500 mb-1">Daire</div>
                        @if ($userAccounts->isNotEmpty())
                            @foreach ($userAccounts->take(3) as $acc)
                                <div class="font-medium text-slate-900">{{ $acc->unit ? str_pad($acc->unit->unit_no, 2, '0', STR_PAD_LEFT).' No' : '—' }}</div>
                            @endforeach
                            @if ($userAccounts->count() > 3)
                                <div class="text-xs text-slate-400">+{{ $userAccounts->count() - 3 }} daha</div>
                            @endif
                        @else
                            <div class="font-medium text-slate-900">—</div>
                        @endif
                    </div>
                    <div>
                        <div class="text-xs text-slate-500 mb-1">Hesap</div>
                        @if ($userAccounts->isNotEmpty())
                            @foreach ($userAccounts->take(3) as $acc)
                                <div class="font-medium text-slate-900">{{ $acc->residence_status_label }}</div>
                            @endforeach
                        @else
                            <div class="font-medium text-slate-900">Hesapsız</div>
                        @endif
                    </div>
                </div>

                @if ($isActive && ! $isCurrentUser && $role !== 'owner')
                    <button type="button" onclick="openManagementTransfer(@js(route('users.role', $user)), {{ $user->id }}, @js($user->name))" class="mb-3 min-h-11 w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Yöneticiliği devret</button>
                @endif
                <div class="grid gap-2">
                    @if (! $user->isActivated())
                        <form method="POST" action="{{ route('users.invite', $user) }}" class="flex-1" onsubmit="return confirm('Yeni davet bağlantısı üretilir. Daha önce verilen bağlantı geçersiz olur.')">
                            @csrf
                            <button type="submit" class="min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Davet bağlantısı
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('users.show', $user) }}"
                       class="flex min-h-11 items-center justify-center rounded-lg border border-slate-300 px-3 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        {{ $isCurrentUser ? 'Detay' : 'Erişimi yönet' }}
                    </a>
                </div>
                @if (session('invite_url') && (int) session('invite_user_id') === $user->id)
                    <div class="mt-3 border-t border-slate-100 pt-3">
                        @include('users._invite_link')
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-xl bg-white p-8 text-center text-slate-500 shadow-sm">
                Bu grupta kullanıcı bulunmuyor.
            </div>
        @endforelse
    </div>

    @include('users._management-transfer')
@endsection
