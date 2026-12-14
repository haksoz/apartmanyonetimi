<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManagementCapacity
{
    public function restricted(User $user): bool
    {
        return ! $user->isAdminPanelUser()
            && MultiApartmentManagement::orders($user)->where('status', UserSubscription::STATUS_ACTIVE)->exists()
            && ! MultiApartmentManagement::orders($user)->covering()->exists();
    }

    public function owned(User $user)
    {
        return $user->apartments()->wherePivot('role', 'owner')->wherePivot('is_active', true);
    }

    public function selected(User $user): ?int
    {
        $id = $user->free_management_apartment_id;
        return $id && $this->owned($user)->where('apartments.id', $id)->exists() ? (int) $id : null;
    }

    public function allows(User $user, Apartment $apartment): bool
    {
        if (! $this->restricted($user) || ! $this->owned($user)->where('apartments.id', $apartment->id)->exists()) {
            return true;
        }
        $selected = $this->selected($user);
        return $selected ? $selected === $apartment->id : $this->owned($user)->count() <= 1;
    }

    public function choose(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $this->restricted($locked) || ! $this->owned($locked)->where('apartments.id', $id)->where('apartments.is_active', true)->exists()) {
                throw ValidationException::withMessages(['apartment_id' => 'Bu apartman ücretsiz yönetim için seçilemez.']);
            }
            if (($selected = $this->selected($locked)) && $selected !== $id) {
                throw ValidationException::withMessages(['apartment_id' => 'Yöneticilik hakkınız sürerken seçtiğiniz apartmanı değiştiremezsiniz.']);
            }
            $locked->forceFill(['free_management_apartment_id' => $id])->save();
        });
    }
}
