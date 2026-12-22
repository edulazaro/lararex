<?php

namespace EduLazaro\Lararex\Jobs;

use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Support\StripeInvoice;
use Laravel\Cashier\Cashier;

/**
 * A refund made in Stripe, which says the payment it returns but not the invoice, and the invoice
 * is what was reported. So Stripe is asked for it here, in the queue.
 */
class ReportStripeRefund extends ReportRefund
{
    public function __construct(public string $stripeRefund, public string $paymentIntent, public int $cents)
    {
        parent::__construct(null, '');
    }

    protected function report(Lararex $lararex): void
    {
        $stripe = Cashier::stripe();

        $payment = $stripe->invoicePayments->all([
            'payment' => ['type' => 'payment_intent', 'payment_intent' => $this->paymentIntent],
            'limit' => 1,
        ])->first();

        // Not an invoice's payment: the application charged it, and reports it, by itself.
        if ($payment === null) {
            return;
        }

        $invoice = new StripeInvoice($stripe->invoices->retrieve((string) $payment->invoice)->toArray());
        $customer = $invoice->customer() === null ? null : Cashier::findBillable($invoice->customer());
        $referral = $customer === null ? null : $lararex->reportable($customer);

        if ($referral !== null) {
            $this->refund($lararex, $referral, $invoice->id(), $this->cents >= $invoice->paid() ? null : $invoice->net($this->cents), $this->stripeRefund);
        }
    }
}
