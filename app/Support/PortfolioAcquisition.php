<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class PortfolioAcquisition
{
    public function preview(User $user, array $draft, ?Apartment $incoming = null): array
    {
        $existing = app(ManagementCapacity::class)->owned($user)->orderBy('apartments.id')->get();
        $multi = ! $user->isAdminPanelUser() && $existing->isNotEmpty();
        $rows = [];
        if ($multi) {
            foreach ($existing as $apartment) $rows[] = $this->row($apartment, $existing->count() === 1, false);
            $rows[] = $this->row($incoming ?? new Apartment($draft), false, true);
        }
        return ['multi' => $multi, 'rows' => $rows, 'existing_ids' => $existing->modelKeys(), 'incoming_id' => $incoming?->id,
            'user_id' => $user->id, 'draft' => $draft, 'date' => now()->toDateString()];
    }

    private function row(Apartment $apartment, bool $transition, bool $incoming): array
    {
        $plus = app(ApartmentPlus::class);
        $current = $apartment->exists ? $plus->current($apartment) : null;
        $used = $apartment->exists && $plus->hasUsed($apartment);
        $grant = $current ? null : (! $used ? SubscriptionItem::PLAN_TRIAL : ($transition ? SubscriptionItem::PLAN_TRANSITION : null));
        $end = $current?->expires_at;
        // Include already purchased continuous extensions in the disclosed payment date.
        if ($current && $end) {
            foreach ($apartment->subscriptionItems()->plusPeriod()->whereNotNull('expires_at')->orderBy('started_at')->get() as $period) {
                if ($period->started_at && $period->started_at->lte($end) && $period->expires_at->gt($end)) $end = $period->expires_at;
            }
        }
        if ($grant) {
            $localStart = now('Europe/Istanbul');
            $end = SubscriptionPeriod::endOfDay($grant === SubscriptionItem::PLAN_TRIAL ? $localStart->addMonth() : $localStart->addDays(3));
        }
        $prices = app(PriceQuote::class);
        return ['id' => $apartment->id, 'name' => $apartment->name, 'units' => $apartment->unit_count, 'incoming' => $incoming,
            'current_id' => $current?->id, 'current_end' => $current?->expires_at?->toIso8601String(), 'used' => $used, 'grant' => $grant,
            'label' => $current?->usageLabel() ?? match ($grant) { 'trial' => '1 aylık ücretsiz Plus deneme', 'transition' => '3 günlük ücretsiz Plus geçiş süresi', default => 'Geçerli Plus hakkı yok' },
            'start' => $current?->started_at?->toDateString() ?? ($grant ? now()->toDateString() : null),
            'end' => $end?->toDateString(),
            'monthly' => $prices->forUnits((int) $apartment->unit_count, 'monthly', $apartment->exists ? $apartment : null),
            'yearly' => $prices->forUnits((int) $apartment->unit_count, 'yearly', $apartment->exists ? $apartment : null)];
    }

    public function creationAlreadyCovered(array $preview): bool
    {
        // Only the second newly created apartment can skip the separate disclosure.
        // Re-evaluate the server-generated preview after acquiring the portfolio locks.
        return $preview['incoming_id'] === null
            && count($preview['existing_ids']) === 1
            && ! empty($preview['rows'][0]['current_id'])
            && $preview['rows'][0]['grant'] === null;
    }

    public function token(array $preview): string
    {
        return Crypt::encryptString(json_encode(['hash' => $this->hash($preview), 'expires' => now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR));
    }

    private function hash(array $preview): string { return hash('sha256', json_encode($preview, JSON_THROW_ON_ERROR)); }

    public function confirmed(Request $request, array $preview): bool
    {
        if (! $preview['multi']) return true;
        if (! $request->boolean('commercial_confirmed') || ! $request->filled('commercial_terms_token')) return false;
        try {
            $data = json_decode(Crypt::decryptString($request->string('commercial_terms_token')->toString()), true, 512, JSON_THROW_ON_ERROR);
            return ($data['expires'] ?? 0) >= now()->timestamp && hash_equals($this->hash($preview), $data['hash'] ?? '');
        } catch (\Throwable) { return false; }
    }

    public function response(Request $request, array $preview, array $draft, ?\App\Models\ManagementOffer $offer = null)
    {
        if ($this->confirmed($request, $preview)) return null;
        return response()->view('subscriber.acquisition-confirmation', ['preview' => $preview,
            'termsToken' => $this->token($preview), 'draft' => $draft, 'offer' => $offer,
            'action' => $request->url(), 'changed' => $request->filled('commercial_terms_token')]);
    }

    public function assertConfirmed(Request $request, array $preview): void
    {
        if (! $this->confirmed($request, $preview)) throw ValidationException::withMessages(['commercial_confirmed' => 'Kullanım koşulları veya fiyatlar değişti. İşlemi yeniden inceleyip onaylayın.']);
    }

    public function apply(User $user, Apartment $target, array $preview): void
    {
        if (! $preview['multi']) return;
        foreach ($preview['rows'] as $row) {
            if (! $row['grant']) continue;
            $apartment = $row['incoming'] ? $target : Apartment::findOrFail($row['id']);
            app(ApartmentPlus::class)->grant($apartment, $row['grant']);
        }
    }
}
