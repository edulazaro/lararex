<?php

namespace EduLazaro\Lararex\Tests\Fixtures;

use EduLazaro\Lararex\Concerns\HasReferral;
use Illuminate\Database\Eloquent\Model;
use Laravel\Cashier\Billable;

class Organization extends Model
{
    use Billable, HasReferral;

    protected $guarded = [];

    public $timestamps = false;

    public function affiliateId(): string
    {
        return $this->public_id;
    }
}
