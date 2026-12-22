<?php

namespace EduLazaro\Lararex\Tests\Feature;

use EduLazaro\Lararex\Tests\Fixtures\FakeStripe;
use EduLazaro\Lararex\Tests\TestCase;
use Stripe\ApiRequestor;

class CheckCommandTest extends TestCase
{
    private function endpoint(array $events, string $url = 'https://shop.test/webhooks/stripe'): void
    {
        ApiRequestor::setHttpClient(new FakeStripe(['/v1/webhook_endpoints' => [
            'object' => 'list', 'has_more' => false, 'url' => '/v1/webhook_endpoints',
            'data' => [['id' => 'we_1', 'object' => 'webhook_endpoint', 'status' => 'enabled', 'url' => $url, 'enabled_events' => $events]],
        ]]));
    }

    public function test_everything_in_place(): void
    {
        $this->endpoint(['invoice.payment_succeeded', 'refund.created', 'refund.updated']);
        $this->rex->answer('refunds', 200, ['status' => 'not_found']);

        $this->artisan('lararex:check')->expectsOutputToContain('Connected to "translator"')->expectsOutputToContain('Stripe sends the payments')->assertSuccessful();
    }

    public function test_it_says_which_events_are_missing(): void
    {
        $this->endpoint(['invoice.paid', 'refund.created']);
        $this->artisan('lararex:check')->expectsOutputToContain('refund.updated')->assertFailed();

        $this->endpoint(['*'], 'https://another.test/stripe');
        $this->artisan('lararex:check')->expectsOutputToContain('invoice.payment_succeeded, refund.created, refund.updated')->assertFailed();
    }

    public function test_a_wrong_key_or_program(): void
    {
        $this->endpoint(['*']);
        $this->rex->answer('refunds', 401)->answer('refunds', 404)->answer('refunds', 200, ['status' => 'not_found']);

        $this->artisan('lararex:check')->expectsOutputToContain('refuses this key')->assertFailed();
        $this->artisan('lararex:check')->expectsOutputToContain('is not in this key')->assertFailed();

        config(['lararex.key' => '']);
        $this->artisan('lararex:check')->expectsOutputToContain('AFFILIATEREX_KEY')->assertFailed();
    }
}
