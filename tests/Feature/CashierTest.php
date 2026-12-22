<?php

namespace EduLazaro\Lararex\Tests\Feature;

use EduLazaro\Lararex\Facades\Lararex;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Support\StripeInvoice;
use EduLazaro\Lararex\Tests\Fixtures\FakeStripe;
use EduLazaro\Lararex\Tests\TestCase;
use Laravel\Cashier\Events\WebhookReceived;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;

class CashierTest extends TestCase
{
    /** An invoice of 29 € plus 21 % VAT, in the shape Stripe sends since 2025. */
    private function invoice(array $over = []): array
    {
        return array_replace([
            'id' => 'in_1',
            'object' => 'invoice',
            'customer' => 'cus_1',
            'currency' => 'eur',
            'total' => 3509,
            'total_excluding_tax' => 2900,
            'amount_paid' => 3509,
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'status_transitions' => ['paid_at' => 1797000000],
            'lines' => ['data' => [[
                'amount' => 2900,
                'parent' => ['type' => 'subscription_item_details'],
                'pricing' => ['price_details' => ['price' => 'price_pro', 'product' => 'prod_pro']],
            ]]],
        ], $over);
    }

    private function webhook(string $type, array $object, bool $live = true): void
    {
        WebhookReceived::dispatch(['type' => $type, 'livemode' => $live, 'data' => ['object' => $object]]);
    }

    public function test_an_invoice_paid_is_reported_without_its_tax(): void
    {
        $organization = $this->brought();
        $this->webhook('invoice.payment_succeeded', $this->invoice());

        $this->assertSame([[
            'customer_id' => $organization->public_id,
            'payment_id' => 'in_1',
            'amount' => '29.00',
            'currency' => 'EUR',
            'subscription' => 'sub_1',
            'paid_at' => date(DATE_ATOM, 1797000000),
            'product' => 'prod_pro',
            'price' => 'price_pro',
        ]], $this->rex->sent('payments'));
    }

    public function test_the_application_names_what_it_sells(): void
    {
        $this->brought();
        Lararex::describeProductsUsing(fn (string $price, ?string $product) => $price === 'price_pro'
            ? ['product' => 'pro', 'product_name' => 'Pro', 'price' => 'pro_yearly', 'price_name' => null, 'extra' => 'left out']
            : null);

        $this->webhook('invoice.paid', $this->invoice());
        $this->webhook('invoice.paid', $this->invoice(['id' => 'in_2', 'lines' => ['data' => [['amount' => 5, 'pricing' => ['price_details' => ['price' => 'price_x', 'product' => 'prod_x']]]]]]));

        [$known, $unknown] = $this->rex->sent('payments');
        $this->assertSame(['pro', 'Pro', 'pro_yearly'], [$known['product'], $known['product_name'], $known['price']]);
        $this->assertArrayNotHasKey('price_name', $known);
        $this->assertSame(['prod_x', 'price_x'], [$unknown['product'], $unknown['price']]);
    }

    public function test_what_is_not_a_payment_for_an_affiliate(): void
    {
        $this->brought(Referral::REFUSED);
        $this->webhook('invoice.paid', $this->invoice());
        $this->webhook('invoice.paid', $this->invoice(['customer' => 'cus_unknown']));

        $this->brought(stripe: 'cus_2');
        $this->webhook('invoice.paid', $this->invoice(['customer' => 'cus_2', 'amount_paid' => 0]));
        $this->webhook('invoice.payment_failed', $this->invoice(['customer' => 'cus_2']));
        $this->webhook('customer.updated', ['id' => 'cus_2']);

        $this->assertSame([], $this->rex->calls);
    }

    public function test_stripes_test_mode_only_reaches_a_test_key(): void
    {
        $this->brought();
        $this->webhook('invoice.paid', $this->invoice(), live: false);
        $this->assertSame([], $this->rex->calls);

        config(['lararex.key' => 'arex_test_key']);
        $this->webhook('invoice.paid', $this->invoice(), live: false);
        $this->assertCount(1, $this->rex->sent('payments'));
    }

    public function test_cashier_goes_on_when_something_breaks_here(): void
    {
        $this->brought();
        Lararex::describeProductsUsing(fn () => throw new \RuntimeException('A bug in the application'));
        $this->webhook('invoice.paid', $this->invoice());
        $this->webhook('invoice.paid', ['id' => 'in_odd']);

        $this->assertSame([], $this->rex->calls);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function amounts(): array
    {
        return [
            'part paid with credit' => [['amount_paid' => 1755], '14.50'],
            'no tax' => [['total' => 2900, 'amount_paid' => 2900], '29.00'],
            'before 2025' => [['total_excluding_tax' => null, 'tax' => 609], '29.00'],
            'yen' => [['currency' => 'jpy', 'total' => 3300, 'total_excluding_tax' => 3000, 'amount_paid' => 3300], '3000'],
            'dinar' => [['currency' => 'kwd', 'total' => 1500, 'total_excluding_tax' => 1500, 'amount_paid' => 1500], '1.500'],
            'krona, sent with two decimals' => [['currency' => 'isk', 'total' => 50000, 'total_excluding_tax' => 50000, 'amount_paid' => 50000], '500.00'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_the_amount_an_affiliate_earns_from(array $invoice, string $net): void
    {
        $this->assertSame($net, (new StripeInvoice($this->invoice($invoice)))->net());
    }

    public function test_a_change_of_plan_sells_the_new_one(): void
    {
        $line = fn (string $price, int $amount, string $parent) => ['amount' => $amount, 'parent' => ['type' => $parent], 'pricing' => ['price_details' => ['price' => $price, 'product' => "prod_{$price}"]]];

        $invoice = new StripeInvoice($this->invoice(['lines' => ['data' => [
            $line('plus', -900, 'subscription_item_details'),
            $line('extra', 9900, 'invoice_item_details'),
            $line('max', 4900, 'subscription_item_details'),
        ]]]));
        $this->assertSame(['price' => 'max', 'product' => 'prod_max'], $invoice->sold());

        $old = new StripeInvoice($this->invoice(['parent' => null, 'subscription' => 'sub_old', 'lines' => ['data' => [
            ['amount' => 2900, 'type' => 'subscription', 'price' => ['id' => 'price_old', 'product' => 'prod_old']],
        ]]]));
        $this->assertSame(['price' => 'price_old', 'product' => 'prod_old'], $old->sold());
        $this->assertSame('sub_old', $old->subscription());
        $this->assertNull((new StripeInvoice($this->invoice(['lines' => ['data' => []]])))->sold());
    }

    private function stripe(array $payments = [['id' => 'inpay_1', 'object' => 'invoice_payment', 'invoice' => 'in_1']]): FakeStripe
    {
        ApiRequestor::setHttpClient($stripe = new FakeStripe([
            '/v1/invoice_payments' => ['object' => 'list', 'data' => $payments, 'has_more' => false, 'url' => '/v1/invoice_payments'],
            '/v1/invoices/in_1' => $this->invoice(),
        ]));

        return $stripe;
    }

    private function refund(array $over = []): array
    {
        return array_replace(['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'payment_intent' => 'pi_1', 'amount' => 3509], $over);
    }

    public function test_a_full_refund_takes_the_commission_back(): void
    {
        $this->brought();
        $stripe = $this->stripe();
        $this->webhook('refund.created', $this->refund());

        $this->assertSame([['payment_id' => 'in_1', 'refund_id' => 're_1']], $this->rex->sent('refunds'));
        $this->assertSame(['type' => 'payment_intent', 'payment_intent' => 'pi_1'], $stripe->calls[0]['params']['payment']);
    }

    public function test_a_partial_refund_is_sent_without_its_tax(): void
    {
        $this->brought();
        $this->stripe();
        $this->webhook('refund.updated', $this->refund(['amount' => 1210]));

        $this->assertSame([['payment_id' => 'in_1', 'refund_id' => 're_1', 'amount' => '10.00']], $this->rex->sent('refunds'));
    }

    public function test_refunds_that_are_not_ours_to_report(): void
    {
        $stripe = $this->stripe([]);
        $this->webhook('refund.created', $this->refund());
        $this->assertSame([], $stripe->calls, 'Without customers from affiliates Stripe is not even asked.');

        $this->brought();
        $this->webhook('refund.created', $this->refund(['status' => 'pending']));
        $this->webhook('refund.created', $this->refund(['payment_intent' => null]));
        $this->assertSame([], $stripe->calls);

        $this->webhook('refund.created', $this->refund());
        $this->assertCount(1, $stripe->calls);
        $this->assertSame([], $this->rex->calls);
    }
}
