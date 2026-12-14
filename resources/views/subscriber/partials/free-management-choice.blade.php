@php($capacity = app(\App\Support\ManagementCapacity::class))
@if ($capacity->restricted(auth()->user()))
    <section class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-5">
        <h2 class="font-bold text-amber-900">Ücretsiz yönetim apartmanınız</h2>
        <p class="mt-2 text-sm text-amber-900">Çoklu Apartman Yönetimi döneminiz sona erdi. Yönetim kapasiteniz 1 apartmandır. Apartmanlarınız ve mali kayıtlarınız korunur. Tüm yönetim erişimini açmak için aboneliğinizi yenileyebilirsiniz.</p>
        @if ($selectedFree = $capacity->selected(auth()->user()))
            <p class="mt-3 text-sm font-semibold">Seçiminiz: {{ $capacity->owned(auth()->user())->find($selectedFree)?->name }}. Yöneticilik hakkınız sürdükçe bu seçim değiştirilemez.</p>
        @else
            <p class="mt-3 text-sm">Birden fazla apartmanınız varsa seçim tamamlanana kadar yönetim erişimi kapalıdır. Seçtiğiniz apartmanı yöneticiliğiniz devam ederken değiştiremezsiniz.</p>
            <form method="POST" action="{{ route('subscriber.free-management-apartment.store') }}" class="mt-3 flex flex-wrap gap-3">
                @csrf
                <select name="apartment_id" aria-label="Ücretsiz yönetilecek apartman" required class="rounded-lg border-amber-300">
                    <option value="">Apartman seçin</option>
                    @foreach ($capacity->owned(auth()->user())->where('apartments.is_active', true)->get() as $choice)
                        <option value="{{ $choice->id }}">{{ $choice->name }}</option>
                    @endforeach
                </select>
                <button class="rounded-lg bg-amber-900 px-4 py-2 text-sm font-semibold text-white">Seçimi kaydet</button>
            </form>
            @error('apartment_id')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        @endif
    </section>
@endif
