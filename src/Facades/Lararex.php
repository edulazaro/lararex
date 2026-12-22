<?php

namespace EduLazaro\Lararex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool enabled()
 * @method static bool testing()
 * @method static \EduLazaro\Lararex\Models\Referral|null signup(\Illuminate\Database\Eloquent\Model $customer, ?string $coupon = null)
 * @method static void hold()
 * @method static void payment(\Illuminate\Database\Eloquent\Model $customer, string|int $paymentId, float|int|string $amount, string $currency, array $options = [])
 * @method static void refund(\Illuminate\Database\Eloquent\Model $customer, string|int $paymentId, float|int|string|null $amount = null, string|int|null $refundId = null)
 * @method static \EduLazaro\Lararex\Models\Referral|null referralOf(\Illuminate\Database\Eloquent\Model $customer)
 * @method static void describeProductsUsing(?\Closure $callback)
 * @method static \AffiliateRex\AffiliateRexClient client()
 *
 * @see \EduLazaro\Lararex\Lararex
 */
class Lararex extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \EduLazaro\Lararex\Lararex::class;
    }
}
