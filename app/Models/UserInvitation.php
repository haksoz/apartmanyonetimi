<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserInvitation extends Model
{
    protected $fillable = [
        'user_id',
        'account_id',
        'email',
        'token_hash',
        'shareable_token',
        'expires_at',
        'accepted_at',
    ];

    protected $hidden = ['shareable_token'];

    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'shareable_token' => 'encrypted',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public static function issueForAccount(Account $account): string
    {
        $account->portalInvitations()->whereNull('accepted_at')->delete();
        $plain = Str::random(64);
        static::query()->create([
            'account_id' => $account->id,
            'email' => $account->email,
            'token_hash' => hash('sha256', $plain),
            'shareable_token' => $plain,
            'expires_at' => now()->addDays(7),
        ]);

        return $plain;
    }

    public static function issue(User $user): string
    {
        static::query()
            ->where('user_id', $user->id)
            ->whereNull('accepted_at')
            ->delete();

        $plain = Str::random(64);

        static::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(7),
        ]);

        return $plain;
    }

    public static function findValid(string $plain): ?self
    {
        $invitation = static::query()
            ->where('token_hash', hash('sha256', $plain))
            ->first();

        if (! $invitation?->isPending()) {
            return null;
        }

        if ($invitation->account_id && ! $invitation->matchesAccount($invitation->account)) {
            return null;
        }

        return $invitation;
    }

    public function shareableTokenFor(Account $account): ?string
    {
        if (! $this->isPending() || ! $this->matchesAccount($account)) {
            return null;
        }

        try {
            return $this->shareable_token;
        } catch (DecryptException) {
            return null;
        }
    }

    private function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    private function matchesAccount(?Account $account): bool
    {
        return $account
            && (int) $this->account_id === $account->id
            && ! $account->user_id
            && in_array($account->type, [Account::TYPE_OWNER, Account::TYPE_TENANT], true)
            && strcasecmp((string) $account->email, (string) $this->email) === 0;
    }
}
