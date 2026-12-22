<?php

namespace EduLazaro\Lararex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A customer who signed up with an affiliate's click or code. Only they have a row, so only
 * their payments are ever reported.
 *
 * @property string $external_id
 * @property string|null $click
 * @property string|null $code
 * @property string|null $coupon
 * @property string $status
 * @property string|null $affiliate_code
 */
class Referral extends Model
{
    /** AffiliateRex has not answered yet. */
    public const PENDING = 'pending';

    /** An affiliate brought them: their payments are reported. */
    public const ATTRIBUTED = 'attributed';

    /** No affiliate did, or the click had expired. */
    public const REFUSED = 'refused';

    protected $table = 'lararex_referrals';

    protected $guarded = [];

    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return ['reported_at' => 'datetime'];
    }

    public function customer(): MorphTo
    {
        return $this->morphTo();
    }

    public function pending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function attributed(): bool
    {
        return $this->status === self::ATTRIBUTED;
    }

    public function refused(): bool
    {
        return $this->status === self::REFUSED;
    }
}
