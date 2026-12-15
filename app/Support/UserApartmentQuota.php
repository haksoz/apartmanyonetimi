<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class UserApartmentQuota
{
    public const LIMIT_MESSAGE = 'Yeni apartman oluşturmak veya devralmak için süresi sona ermiş tüm apartmanlarınızın Plus aboneliğini yenileyin.';
    public const CONTACT_MESSAGE = self::LIMIT_MESSAGE;

    public function definedLimit(User $user): ?int { return null; }
    public function currentCount(User $user): int { return app(ManagementCapacity::class)->owned($user)->count(); }
    public function hasRoomForManagement(User $user): bool { return ! app(ManagementCapacity::class)->restricted($user); }
    public function canCreate(User $user): bool { return $this->hasRoomForManagement($user); }

    public function assertCanCreate(User $user): void
    {
        $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        app(ManagementCapacity::class)->owned($locked)->orderBy('apartments.id')->lockForUpdate()->get();
        if (! $this->canCreate($locked)) throw ValidationException::withMessages(['name' => self::LIMIT_MESSAGE]);
    }
}
