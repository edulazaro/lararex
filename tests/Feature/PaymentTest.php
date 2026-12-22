<?php

namespace EduLazaro\Lararex\Tests\Feature;

use EduLazaro\Lararex\Facades\Lararex;
use EduLazaro\Lararex\Jobs\ReportPayment;
use EduLazaro\Lararex\Jobs\ReportRefund;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Tests\TestCase;
use Illuminate\Support\Facades\Queue;

class PaymentTest extends TestCase
{
    public function test_a_payment_of_a_customer_an_affiliate_brought(): void
    {
        $this->freezeSecond();
        $organization = $this->brought();
        Lararex::payment($organization, 1042, 29.5, 'eur', ['product' => 'course']);

        $this->assertSame([[
            'customer_id' => $organization->public_id,
            'payment_id' => '1042',
            'amount' => '29.5',
            'currency' => 'EUR',
            'product' => 'course',
            'paid_at' => now()->toIso8601String(),
        ]], $this->rex->sent('payments'));
    }

    public function test_payments_of_customers_nobody_brought_stay_here(): void
    {
        Lararex::payment($this->organization(), 'inv_1', 29, 'EUR');
        Lararex::payment($this->brought(Referral::REFUSED, 'cus_2'), 'inv_2', 29, 'EUR');
        Lararex::refund($this->organization(), 'inv_1');

        $this->assertSame([], $this->rex->calls);
    }

    public function test_a_payment_waits_for_its_signup(): void
    {
        Queue::fake();
        $referral = $this->brought(Referral::PENDING)->referral;
        $job = (new ReportPayment($referral, 'inv_1', '29.00', 'EUR'))->withFakeQueueInteractions();
        $job->handle(app(\EduLazaro\Lararex\Lararex::class));

        $job->assertReleased(120);
        $this->assertSame([], $this->rex->calls);
    }

    public function test_refunds_in_full_and_in_part(): void
    {
        $organization = $this->brought();
        Lararex::refund($organization, 'inv_1');
        Lararex::refund($organization, 'inv_2', 5, 'ref_9');

        $this->assertSame([
            ['payment_id' => 'inv_1'],
            ['payment_id' => 'inv_2', 'refund_id' => 'ref_9', 'amount' => '5'],
        ], $this->rex->sent('refunds'));
    }

    public function test_a_refund_looks_for_a_payment_that_is_late_and_then_gives_up(): void
    {
        Queue::fake();
        $this->rex->answer('refunds', 200, ['status' => 'not_found']);
        $job = (new ReportRefund($this->brought()->referral, 'inv_1'))->withFakeQueueInteractions();
        $job->handle(app(\EduLazaro\Lararex\Lararex::class));
        $job->assertReleased(6 * 3600);

        $late = (new ReportRefund($job->referral, 'inv_1'))->withFakeQueueInteractions();
        $this->travel(49)->hours();
        $late->handle(app(\EduLazaro\Lararex\Lararex::class));
        $late->assertNotReleased();
    }
}
