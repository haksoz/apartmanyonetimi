<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ManagementCapacity
{
    public function owned(User $user)
    {
        return $user->apartments()->wherePivot('role', 'owner')->wherePivot('is_active', true)->where('apartments.is_active', true);
    }

    public function restricted(User $user): bool
    {
        if ($user->isAdminPanelUser()) return false;
        $owned = $this->owned($user)->get();
        return $owned->count() > 1 && $owned->contains(fn ($apartment) => ! app(ApartmentPlus::class)->current($apartment));
    }

    public function allows(User $user, Apartment $apartment): bool
    {
        if ($user->isAdminPanelUser()) return true;
        $owned = $this->owned($user);
        if (! (clone $owned)->whereKey($apartment->id)->exists() || $owned->count() <= 1) return true;
        return app(ApartmentPlus::class)->current($apartment) !== null;
    }

    public function selected(User $user): ?int { return null; }

    public function choose(User $user, int $id): void
    {
        throw ValidationException::withMessages(['apartment_id' => 'Birden fazla apartman bulunan hesapta ücretsiz apartman seçilemez.']);
    }
}
