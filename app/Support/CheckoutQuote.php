<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\User;

class CheckoutQuote
{
    public function __construct(private PriceQuote $prices) {}

    public function signature(User $user, ?Apartment $apartment): string
    {
        $values = [$user->id, $apartment?->id ?? \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT, $apartment?->unit_count, 'TRY'];
        $product = LegalPlaceholders::preview([
            'product_code' => $apartment ? \App\Models\UserSubscription::PRODUCT_APARTMENT : \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT,
            'apartment_name' => $apartment?->name, 'unit_count' => $apartment?->unit_count,
        ]);
        $values[] = array_intersect_key($product, array_flip(['product_name', 'service_scope', 'service_details']));
        foreach (['monthly', 'yearly'] as $period) {
            $quote = $apartment
                ? $this->prices->forUnits((int) $apartment->unit_count, $period, $apartment)
                : MultiApartmentManagement::quote($period);
            $values[] = [$quote['amount'], $quote['net_amount'], $quote['tax_amount'], $quote['tax_rate'], $quote['campaign_name'] ?? null];
        }
        foreach (LegalConsent::SALE_DOCUMENTS as $key) {
            $document = \App\Models\LegalDocumentVersion::current($key);
            $values[] = [$key, $document?->id, $document?->version, $document ? hash('sha256', $document->body) : null];
        }

        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
