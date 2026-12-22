<?php

namespace EduLazaro\Lararex\Jobs;

use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Models\Referral;

class ReportRefund extends Report
{
    /** Until when to look for a payment that AffiliateRex does not have yet. */
    public int $lookUntil;

    public function __construct(
        public ?Referral $referral,
        public string $paymentId,
        public ?string $amount = null,
        public ?string $refundId = null,
    ) {
        $this->queued();
        $this->lookUntil = now()->addDays(2)->getTimestamp();
    }

    protected function report(Lararex $lararex): void
    {
        if ($this->referral !== null) {
            $this->refund($lararex, $this->referral, $this->paymentId, $this->amount, $this->refundId);
        }
    }

    protected function refund(Lararex $lararex, Referral $referral, string $paymentId, ?string $amount, ?string $refundId): void
    {
        if ($referral->pending()) {
            $this->release(120);

            return;
        }

        if (! $referral->attributed()) {
            return;
        }

        $answer = $lararex->client()->refund($paymentId, $amount, $refundId);

        // Either that payment earned nothing, or its own job is still waiting for its turn. Keep
        // looking for a while, or a commission recorded late would never be taken back.
        if ($answer->status() === 'not_found' && now()->getTimestamp() < $this->lookUntil) {
            $this->release(6 * 3600);
        }
    }
}
