<?php

namespace EduLazaro\Lararex;

use AffiliateRex\AffiliateRexClient;
use AffiliateRex\Transport;
use Closure;
use EduLazaro\Lararex\Jobs\ReportPayment;
use EduLazaro\Lararex\Jobs\ReportRefund;
use EduLazaro\Lararex\Jobs\ReportSignup;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Support\Visit;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;

class Lararex
{
    private ?Closure $products = null;

    public function __construct(private readonly Container $app)
    {
    }

    /** Whether there is a program to report to. Without a key nothing is kept, shown or sent. */
    public function enabled(): bool
    {
        return filled(config('lararex.key')) && filled(config('lararex.program'));
    }

    /** Whether the key is a test one, whose data counts for nobody. */
    public function testing(): bool
    {
        return str_starts_with((string) config('lararex.key'), 'arex_test_');
    }

    /**
     * A customer has just signed up. Call it once, where the account is created: it reads who
     * brought them from the visitor's cookie, or from the page's address when they have not
     * answered the notice, and does nothing when nobody did.
     *
     * It never throws: a signup must not fail because of the affiliate program.
     *
     * @param  string|null  $coupon  A coupon or an affiliate's code the customer typed.
     */
    public function signup(Model $customer, ?string $coupon = null): ?Referral
    {
        return rescue(function () use ($customer, $coupon) {
            if (! $this->enabled()) {
                return null;
            }

            $visit = Visit::of($this->app->make('request'));
            $coupon = trim((string) $coupon);
            $coupon = $coupon === '' || mb_strlen($coupon) > 40 ? null : $coupon;

            // A direct link without a click: its code counts as one they typed.
            if ($visit !== null && $visit->click === null) {
                $coupon ??= $visit->code;
                $visit = null;
            }

            if ($visit === null && $coupon === null) {
                return null;
            }

            $referral = Referral::query()->createOrFirst([
                'customer_type' => $customer->getMorphClass(),
                'customer_id' => (string) $customer->getKey(),
            ], [
                'external_id' => method_exists($customer, 'affiliateId') ? $customer->affiliateId() : (string) $customer->getKey(),
                'click' => $visit?->click,
                'code' => $visit?->code,
                'coupon' => $coupon,
            ]);

            if ($referral->wasRecentlyCreated) {
                $this->dispatch(new ReportSignup($referral));
            }

            return $referral;
        });
    }

    /**
     * The visitor is about to leave for another site to sign in, as with Google: call it before
     * that redirect, so that signup() still knows who brought them when they come back.
     */
    public function hold(): void
    {
        rescue(fn () => Visit::hold($this->app->make('request')));
    }

    /**
     * A customer paid. Cashier's payments are reported by themselves: this is for any other way
     * of charging. Report them all; the ones nobody brought are left out here.
     *
     * @param  float|int|string  $amount  Without taxes, in the currency's main unit: 29.00 and not 2900.
     * @param  array<string, mixed>  $options  `subscription` (required for one), `product`, `product_name`,
     *                                         `price`, `price_name`, `paid_at`.
     */
    public function payment(Model $customer, string|int $paymentId, float|int|string $amount, string $currency, array $options = []): void
    {
        $referral = $this->reportable($customer);

        if ($referral !== null) {
            $this->dispatch(new ReportPayment($referral, (string) $paymentId, (string) $amount, $currency, $options));
        }
    }

    /**
     * A payment reported with payment() was returned.
     *
     * @param  float|int|string|null  $amount  What was returned, without taxes; null for all of it.
     * @param  string|int|null  $refundId  Your id for this refund. Required for a partial one.
     */
    public function refund(Model $customer, string|int $paymentId, float|int|string|null $amount = null, string|int|null $refundId = null): void
    {
        $referral = $this->reportable($customer);

        if ($referral !== null) {
            $this->dispatch(new ReportRefund(
                $referral,
                (string) $paymentId,
                $amount === null ? null : (string) $amount,
                $refundId === null ? null : (string) $refundId,
            ));
        }
    }

    public function referralOf(Model $customer): ?Referral
    {
        return Referral::query()
            ->where('customer_type', $customer->getMorphClass())
            ->where('customer_id', (string) $customer->getKey())
            ->first();
    }

    /** The customer's referral when their payments matter: an affiliate brought them, or may have. */
    public function reportable(Model $customer): ?Referral
    {
        $referral = $this->enabled() ? $this->referralOf($customer) : null;

        return $referral === null || $referral->refused() ? null : $referral;
    }

    /**
     * How AffiliateRex should know what was sold, instead of by Stripe's own ids. Call it from a
     * service provider; the callback takes Stripe's price id and product id and returns `product`,
     * `product_name`, `price` and `price_name`, all optional.
     */
    public function describeProductsUsing(?Closure $callback): void
    {
        $this->products = $callback;
    }

    /** @return array<string, string> */
    public function describeProduct(string $price, ?string $product): array
    {
        $described = $this->products !== null ? ($this->products)($price, $product) : null;

        return array_filter(
            array_intersect_key($described ?? ['product' => $product, 'price' => $price], array_flip(['product', 'product_name', 'price', 'price_name'])),
            fn ($value) => filled($value),
        );
    }

    /** The SDK, set up with this application's key and program. It asks once: the queue retries. */
    public function client(): AffiliateRexClient
    {
        return AffiliateRexClient::create(
            key: (string) config('lararex.key'),
            program: (string) config('lararex.program'),
            baseUrl: rtrim((string) config('lararex.url'), '/').'/api',
            retries: 0,
            transport: $this->app->bound(Transport::class) ? $this->app->make(Transport::class) : null,
        );
    }

    /** Never breaks what the application was doing, not even with the sync queue. */
    public function dispatch(object $job): void
    {
        rescue(fn () => $this->app->make(Dispatcher::class)->dispatch($job));
    }
}
