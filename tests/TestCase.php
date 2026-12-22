<?php

namespace EduLazaro\Lararex\Tests;

use AffiliateRex\Transport;
use EduLazaro\Lararex\Facades\Lararex;
use EduLazaro\Lararex\LararexServiceProvider;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Tests\Fixtures\FakeAffiliateRex;
use EduLazaro\Lararex\Tests\Fixtures\Organization;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\CashierServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Stripe\ApiRequestor;

abstract class TestCase extends Orchestra
{
    protected FakeAffiliateRex $rex;

    protected function getPackageProviders($app): array
    {
        return [CashierServiceProvider::class, LararexServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.url', 'https://shop.test');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cashier.secret', 'sk_test_fake');
        $app['config']->set('lararex.key', 'arex_live_key');
        $app['config']->set('lararex.program', 'translator');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('public_id');
            $table->string('stripe_id')->nullable();
        });

        (require __DIR__.'/../database/migrations/create_lararex_referrals_table.php.stub')->up();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cashier::useCustomerModel(Organization::class);
        $this->app->instance(Transport::class, $this->rex = new FakeAffiliateRex);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        Lararex::clearResolvedInstances();

        parent::tearDown();
    }

    protected function organization(?string $stripe = 'cus_1'): Organization
    {
        return Organization::create(['public_id' => 'org_'.fake()->unique()->lexify('????????'), 'stripe_id' => $stripe]);
    }

    /** An organization that an affiliate brought, its signup already reported. */
    protected function brought(string $status = Referral::ATTRIBUTED, string $stripe = 'cus_1'): Organization
    {
        $organization = $this->organization($stripe);
        $organization->referral()->create(['external_id' => $organization->public_id, 'click' => 'clk_01', 'status' => $status]);

        return $organization;
    }

    /** The visitor's cookie, as arex.js writes it. */
    protected function arexCookie(string $click = 'clk_01JABC', string $expires = '+30 days'): string
    {
        return json_encode(['aff' => 'marta-blog', 'aff_click' => $click, 'expires_at' => date(DATE_ATOM, strtotime($expires))]);
    }
}
