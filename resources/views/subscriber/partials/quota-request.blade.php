                @if ($canRequestQuota)
                    <button type="button" aria-haspopup="dialog" aria-controls="apartment-quota-request-dialog" onclick="document.getElementById('apartment-quota-request-dialog').showModal()" class="mt-3 block text-sm font-semibold text-emerald-800 underline hover:text-emerald-900">Ek apartman hakkı talep edin</button>
                @endif
                @if ($latestQuotaRequest)
                    <p class="mt-3 text-sm text-slate-700">
                        <strong>Ek apartman hakkı talebiniz</strong> · {{ $latestQuotaRequest->resolved_at ? 'Sonuçlandırıldı' : 'İnceleniyor' }}
                    </p>
                @endif
                @if ($canRequestQuota)
                    @php
                        $draftApartmentCount = old('additional_apartments', 1);
                        $draftQuotaMessage = old('quota_message');
                    @endphp
                    <dialog id="apartment-quota-request-dialog" aria-labelledby="apartment-quota-request-title" class="m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/50 sm:p-6">
                        <h2 id="apartment-quota-request-title" class="text-lg font-semibold text-slate-950">Ek apartman hakkı talep edin</h2>
                        <form method="POST" action="{{ route('subscriber.apartment-quota-requests.store') }}" class="mt-4 space-y-3">
                            @csrf
                            <div>
                                <label for="additional-apartments" class="block text-sm font-medium text-slate-700">Ek apartman sayısı</label>
                                <input id="additional-apartments" name="additional_apartments" type="number" min="1" max="1000" value="{{ is_scalar($draftApartmentCount) ? $draftApartmentCount : '' }}" required class="mt-1 w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                @error('additional_apartments')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="quota-message" class="block text-sm font-medium text-slate-700">Mesajınız</label>
                                <textarea id="quota-message" name="quota_message" rows="3" maxlength="1000" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ is_string($draftQuotaMessage) ? $draftQuotaMessage : '' }}</textarea>
                                @error('quota_message')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Talebi gönder</button>
                            </div>
                        </form>
                    </dialog>
                    @if ($errors->hasAny(['additional_apartments', 'quota_message']))
                        <script>document.getElementById('apartment-quota-request-dialog').showModal();</script>
                    @endif
                @endif
