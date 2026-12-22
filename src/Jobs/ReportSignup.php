<?php

namespace EduLazaro\Lararex\Jobs;

use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Models\Referral;

class ReportSignup extends Report
{
    public function __construct(public Referral $referral)
    {
        $this->queued();
    }

    protected function report(Lararex $lararex): void
    {
        if (! $this->referral->pending()) {
            return;
        }

        $answer = $lararex->client()->referral(
            $this->referral->external_id,
            click: $this->referral->click,
            code: $this->referral->code,
            coupon: $this->referral->coupon,
        );

        $this->referral->update([
            'status' => $answer->attributed() ? Referral::ATTRIBUTED : Referral::REFUSED,
            'affiliate_code' => $answer->affiliateCode(),
            'reported_at' => now(),
        ]);
    }
}
