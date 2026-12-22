<?php

namespace EduLazaro\Lararex\Concerns;

use EduLazaro\Lararex\Models\Referral;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * For the model that pays: the user, or the organization.
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasReferral
{
    /** Who brought them, when an affiliate may have. */
    public function referral(): MorphOne
    {
        return $this->morphOne(Referral::class, 'customer');
    }

    /** What AffiliateRex knows this customer by. Override it to send a public id instead of the key. */
    public function affiliateId(): string
    {
        return (string) $this->getKey();
    }
}
