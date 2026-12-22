<?php

namespace EduLazaro\Lararex\Listeners;

use EduLazaro\Lararex\Jobs\ReportPayment;
use EduLazaro\Lararex\Jobs\ReportStripeRefund;
use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Support\StripeInvoice;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Stripe's webhooks, once Cashier has checked who sends them. Whatever goes wrong here is
 * reported and left behind: Cashier still has to create the customer's subscription.
 */
class ReportStripeEvents
{
    /** Any one of the first two is enough. */
    public const PAYMENTS = ['invoice.payment_succeeded', 'invoice.paid'];

    /** Both: a refund may be created before it goes through. */
    public const REFUNDS = ['refund.created', 'refund.updated'];

    public function __construct(private readonly Lararex $lararex)
    {
    }

    public function handle(WebhookReceived $event): void
    {
        rescue(function () use ($event) {
            $type = $event->payload['type'] ?? null;
            $object = $event->payload['data']['object'] ?? null;

            // Stripe's test payments never earn a real commission.
            $pretend = ($event->payload['livemode'] ?? true) === false && ! $this->lararex->testing();

            if (! is_array($object) || $pretend || ! $this->lararex->enabled()) {
                return;
            }

            match (true) {
                in_array($type, self::PAYMENTS, true) => $this->paid(new StripeInvoice($object)),
                in_array($type, self::REFUNDS, true) => $this->refunded($object),
                default => null,
            };
        });
    }

    private function paid(StripeInvoice $invoice): void
    {
        // A trial, or an invoice paid with credit.
        if ($invoice->paid() === 0 || $invoice->customer() === null) {
            return;
        }

        $customer = Cashier::findBillable($invoice->customer());
        $referral = $customer === null ? null : $this->lararex->reportable($customer);

        if ($referral === null) {
            return;
        }

        $sold = $invoice->sold();

        $this->lararex->dispatch(new ReportPayment($referral, $invoice->id(), $invoice->net(), $invoice->currency(), array_filter([
            'subscription' => $invoice->subscription(),
            'paid_at' => $invoice->paidAt() === null ? null : date(DATE_ATOM, $invoice->paidAt()),
            ...($sold === null ? [] : $this->lararex->describeProduct($sold['price'], $sold['product'])),
        ])));
    }

    /** @param  array<string, mixed>  $refund */
    private function refunded(array $refund): void
    {
        if (($refund['status'] ?? null) !== 'succeeded' || ! is_string($refund['payment_intent'] ?? null)) {
            return;
        }

        if (Referral::query()->where('status', '!=', Referral::REFUSED)->exists()) {
            $this->lararex->dispatch(new ReportStripeRefund($refund['id'], $refund['payment_intent'], (int) $refund['amount']));
        }
    }
}
