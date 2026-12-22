<?php

namespace EduLazaro\Lararex\Tests\Feature;

use EduLazaro\Lararex\Tests\TestCase;
use Laravel\Cashier\Events\WebhookReceived;

class ManualChargesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('lararex.cashier', false);
    }

    public function test_cashier_can_be_left_out(): void
    {
        $this->brought();
        WebhookReceived::dispatch(['type' => 'invoice.paid', 'livemode' => true, 'data' => ['object' => ['id' => 'in_1', 'customer' => 'cus_1', 'currency' => 'eur', 'total' => 100, 'amount_paid' => 100]]]);

        $this->assertSame([], $this->rex->calls);
    }
}
