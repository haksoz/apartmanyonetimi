<?php

use App\Models\Subscription;
use App\Models\UserSubscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('product_code', 40)->default('apartment_subscription');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['user_id', 'product_code'], 'subscriptions_account_product_unique');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('free_management_apartment_id')->nullable()->constrained('apartments')->nullOnDelete();
        });

        // Include cancelled and soft-deleted orders. Never rewrite their stored documents.
        DB::table('user_subscriptions')->where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT)
            ->select('user_id')->distinct()->orderBy('user_id')->get()->each(function ($row) {
                DB::transaction(function () use ($row) {
                    DB::table('users')->where('id', $row->user_id)->lockForUpdate()->first();
                    $orders = DB::table('user_subscriptions')->where('user_id', $row->user_id)
                        ->where('product_code', UserSubscription::PRODUCT_MULTI_APARTMENT);
                    $record = Subscription::firstOrCreate([
                        'user_id' => $row->user_id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT,
                    ], ['status' => Subscription::STATUS_ACTIVE, 'started_at' => (clone $orders)->min('created_at')]);
                    $ids = (clone $orders)->pluck('id');
                    $orders->update(['subscription_id' => $record->id]);
                    // Historical column name; this now links a period to either product's permanent record.
                    DB::table('subscription_items')->whereIn('subscription_id', $ids)
                        ->update(['apartment_subscription_id' => $record->id]);
                });
            });
    }

    public function down(): void
    {
        $ids = DB::table('subscriptions')->where('product_code', 'multi_apartment_management')->pluck('id');
        DB::table('subscription_items')->whereIn('apartment_subscription_id', $ids)->update(['apartment_subscription_id' => null]);
        DB::table('user_subscriptions')->whereIn('subscription_id', $ids)->update(['subscription_id' => null]);
        DB::table('subscriptions')->whereIn('id', $ids)->delete();
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('free_management_apartment_id'));
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique('subscriptions_account_product_unique');
            $table->dropColumn('user_id');
            $table->dropColumn('product_code');
        });
    }
};
