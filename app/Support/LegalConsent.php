<?php

namespace App\Support;

use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LegalConsent
{
    public const MEMBERSHIP = 'membership';

    public const DISTANCE_SALES = 'distance_sales';

    public const PRE_INFORMATION = 'pre_information';

    public const RESIDENT_DATA = 'resident_data';

    public const PRIVACY = 'privacy';

    public const MEMBERSHIP_DOCUMENTS = [self::MEMBERSHIP, self::PRIVACY];

    public const VERSIONS = [
        self::MEMBERSHIP => '1',
        self::DISTANCE_SALES => '1',
        self::PRE_INFORMATION => '1',
        self::RESIDENT_DATA => '1',
        self::PRIVACY => '1',
    ];

    public const SALE_DOCUMENTS = [
        self::DISTANCE_SALES,
        self::PRE_INFORMATION,
    ];

    public static function keyForView(?string $view): ?string
    {
        return match ($view) {
            'legal.content.membership' => self::MEMBERSHIP,
            'legal.content.distance-sales' => self::DISTANCE_SALES,
            'legal.content.pre-information' => self::PRE_INFORMATION,
            'legal.content.resident-data' => self::RESIDENT_DATA,
            'legal.content.privacy' => self::PRIVACY,
            default => null,
        };
    }

    public static function label(string $key): string
    {
        return match ($key) {
            self::MEMBERSHIP => 'Üyelik sözleşmesi',
            self::DISTANCE_SALES => 'Mesafeli satış sözleşmesi',
            self::PRE_INFORMATION => 'Ön bilgilendirme formu',
            self::RESIDENT_DATA => 'Kat maliki ve kiracı verileri bildirimi',
            self::PRIVACY => 'Gizlilik ve KVKK aydınlatması',
            default => $key,
        };
    }

    public function saleRules(): array
    {
        return [
            'accept_sales' => ['accepted'],
        ];
    }

    public function saleMessages(): array
    {
        return [
            'accept_sales.accepted' => 'Ücretli abonelik için mesafeli satış sözleşmesini ve ön bilgilendirme formunu kabul edin.',
        ];
    }

    public function accepted(User $user, string $key): bool
    {
        return LegalAcceptance::query()
            ->where('user_id', $user->id)
            ->where('document_key', $key)
            ->whereNull('user_subscription_id')
            ->whereNull('apartment_id')
            ->exists();
    }

    public function needsPrivacy(User $user): bool
    {
        return ! $user->isAdminPanelUser() && ! $this->accepted($user, self::PRIVACY);
    }

    public function needsMembership(User $user): bool
    {
        return ! $user->isAdminPanelUser() && ! $this->accepted($user, self::MEMBERSHIP);
    }

    public function missingMembershipDocuments(?User $user): array
    {
        if ($user?->isAdminPanelUser()) {
            return [];
        }

        return array_values(array_filter(self::MEMBERSHIP_DOCUMENTS,
            fn (string $key) => ! $user || ! $this->accepted($user, $key)));
    }

    /** Capture once, and use the same version for both the displayed text and token. */
    public function membershipDocuments(Request $request, ?User $user = null): array
    {
        $context = $request->session()->get('membership_document_context');
        if (! is_string($context)) {
            $context = Str::random(40);
            $request->session()->put('membership_document_context', $context);
        }
        $documents = [];
        foreach ($this->missingMembershipDocuments($user) as $key) {
            $version = LegalDocumentVersion::current($key);
            $documents[$key] = [
                'version' => $version,
                'token' => Crypt::encryptString(json_encode([
                    'key' => $key, 'id' => $version?->id, 'hash' => $version?->content_sha256,
                    'context' => $context, 'user' => $user?->id,
                ], JSON_THROW_ON_ERROR)),
            ];
        }

        return $documents;
    }

    /** Validate only missing documents. Privacy records acknowledge information, not consent. */
    public function validateMembershipDocuments(Request $request, ?User $user = null): array
    {
        $missing = $this->missingMembershipDocuments($user);
        $rules = ['membership_documents' => ['sometimes', 'array']];
        foreach ($missing as $key) {
            $rules['accept_'.$key] = ['accepted'];
            $rules['membership_documents.'.$key] = ['nullable', 'string', 'max:10000'];
        }
        $request->validate($rules, [
            'accept_membership.accepted' => 'Devam etmek için üyelik sözleşmesini kabul edin.',
            'accept_privacy.accepted' => 'Devam etmek için Gizlilik ve KVKK Aydınlatma Metnini okuduğunuzu doğrulayın.',
        ]);
        $documents = [];
        foreach ($missing as $key) {
            $token = $request->input('membership_documents.'.$key);
            $invalid = fn () => ValidationException::withMessages([
                'membership_documents.'.$key => 'Belge doğrulanamadı. Sayfayı yenileyip metni tekrar inceleyin.',
            ]);
            if (! $token) {
                // Preserve the unpublished placeholder flow; never silently accept a published version.
                if (LegalDocumentVersion::current($key)) {
                    throw $invalid();
                }
                $documents[$key] = null;

                continue;
            }
            try {
                $snapshot = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException $e) {
                throw $invalid();
            }
            if (! is_array($snapshot) || ($snapshot['key'] ?? null) !== $key
                || ($snapshot['user'] ?? null) !== $user?->id
                || ! is_string($snapshot['context'] ?? null)
                || ! hash_equals((string) $request->session()->get('membership_document_context'), $snapshot['context'])) {
                throw $invalid();
            }
            $version = isset($snapshot['id'])
                ? LegalDocumentVersion::query()->where('document_key', $key)->find($snapshot['id']) : null;
            if (isset($snapshot['id']) ? (! $version || $version->content_sha256 !== ($snapshot['hash'] ?? null)) : LegalDocumentVersion::current($key) !== null) {
                throw $invalid();
            }
            $documents[$key] = $version;
        }

        return $documents;
    }

    public function recordMembershipDocuments(User $user, Request $request, array $documents): void
    {
        DB::transaction(function () use ($user, $request, $documents) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach ($documents as $key => $version) {
                if (in_array($key, self::MEMBERSHIP_DOCUMENTS, true) && ! $this->accepted($user, $key)) {
                    $this->record($user, $key, null, null, $request, document: $version, useDocument: true);
                }
            }
        });
    }

    public function recordMembership(User $user, Request $request): void
    {
        $this->record($user, self::MEMBERSHIP, null, null, $request);
    }

    public function recordPrivacy(User $user, Request $request): void
    {
        $this->record($user, self::PRIVACY, null, null, $request);
    }

    public function recordSale(User $user, UserSubscription $order, Request $request): void
    {
        $this->record($user, self::DISTANCE_SALES, $order->id, null, $request, $order);
        $this->record($user, self::PRE_INFORMATION, $order->id, null, $request, $order);
    }

    private function record(User $user, string $key, ?int $orderId, ?int $apartmentId, Request $request, ?UserSubscription $order = null, ?LegalDocumentVersion $document = null, bool $useDocument = false): void
    {
        $published = $useDocument ? $document : LegalDocumentVersion::current($key);
        $acceptedContent = null;

        if ($published) {
            $values = $order && in_array($key, self::SALE_DOCUMENTS, true)
                ? LegalPlaceholders::fromOrder($order)
                : [];
            $acceptedContent = LegalPlaceholders::render($published->body, $values);
        }

        LegalAcceptance::create([
            'user_id' => $user->id,
            'user_subscription_id' => $orderId,
            'apartment_id' => $apartmentId,
            'document_key' => $key,
            'document_version' => $published?->version ?? self::VERSIONS[$key],
            'legal_document_version_id' => $published?->id,
            'accepted_content' => $acceptedContent,
            'accepted_at' => now(),
            'ip_address' => $request->ip(),
        ]);
    }
}
