<?php

namespace EduLazaro\Lararex\Jobs;

use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Models\Referral;

class ReportPayment extends Report
{
    /** @param  array<string, mixed>  $options */
    public function __construct(
        public Referral $referral,
        public string $paymentId,
        public string $amount,
        public string $currency,
        public array $options = [],
    ) {
        $this->queued();

        // Now, and not when the queue gets to it.
        $this->options['paid_at'] ??= now()->toIso8601String();
    }

    protected function report(Lararex $lararex): void
    {
        // The signup is still on its way: without it AffiliateRex would not know this customer.
        if ($this->referral->pending()) {
            $this->release(120);

            return;
        }

        if ($this->referral->attributed()) {
            $lararex->client()->payment($this->referral->external_id, $this->paymentId, $this->amount, strtoupper($this->currency), $this->options);
        }
    }
}
