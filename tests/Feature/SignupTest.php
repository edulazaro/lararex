<?php

namespace EduLazaro\Lararex\Tests\Feature;

use AffiliateRex\Exception\ServerError;
use EduLazaro\Lararex\Facades\Lararex;
use EduLazaro\Lararex\Jobs\ReportSignup;
use EduLazaro\Lararex\Models\Referral;
use EduLazaro\Lararex\Tests\Fixtures\Organization;
use EduLazaro\Lararex\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class SignupTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        // The web group, so that Laravel's cookie encryption is in the way as in a real application.
        $router->middleware('web')->post('signup', function () {
            $organization = Organization::create(['public_id' => 'org_new']);
            Lararex::signup($organization, request('coupon'));

            return 'welcome';
        });

        // As a sign-in with Google: out from our page, and back from theirs.
        $router->middleware('web')->get('auth/google', function () {
            Lararex::hold();

            return redirect('https://accounts.google.com/o/oauth2/auth');
        });
        $router->middleware('web')->get('auth/google/callback', function () {
            Lararex::signup(Organization::create(['public_id' => 'org_new']));

            return 'welcome';
        });
    }

    public function test_the_cookie_of_the_script_says_who_brought_the_customer(): void
    {
        $this->withUnencryptedCookie('arex', $this->arexCookie())->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post('signup')->assertOk()->assertSee('welcome');

        $this->assertSame([['customer_id' => 'org_new', 'aff_click' => 'clk_01JABC', 'aff' => 'marta-blog']], $this->rex->sent('referrals'));
        $this->assertSame('https://affiliaterex.com/api/v1/programs/translator/referrals', $this->rex->calls[0]['url']);
        $this->assertSame('Bearer arex_live_key', $this->rex->calls[0]['key']);

        $referral = Organization::first()->referral;
        $this->assertTrue($referral->attributed());
        $this->assertSame('marta-blog', $referral->affiliate_code);
        $this->assertNotNull($referral->reported_at);
        $this->assertTrue($referral->customer->is(Organization::first()));
    }

    public function test_nobody_brought_them(): void
    {
        $this->post('signup')->assertOk();
        $this->withUnencryptedCookie('arex', $this->arexCookie(expires: '-1 day'))->post('signup')->assertOk();
        $this->withUnencryptedCookie('arex', 'made up')->post('signup')->assertOk();

        $this->assertSame([], $this->rex->calls);
        $this->assertSame(0, Referral::count());
    }

    public function test_before_they_answer_the_notice_the_address_of_the_page_says_it(): void
    {
        $this->from('http://localhost/login?aff=marta-blog&aff_click=clk_01JABC&utm_source=x')->post('signup')->assertOk();

        $this->assertSame([['customer_id' => 'org_new', 'aff_click' => 'clk_01JABC', 'aff' => 'marta-blog']], $this->rex->sent('referrals'));
    }

    public function test_a_direct_link_without_a_click_counts_by_its_code(): void
    {
        $this->from('http://localhost/login?aff=marta-blog')->post('signup')->assertOk();

        $this->assertSame([['customer_id' => 'org_new', 'coupon' => 'marta-blog']], $this->rex->sent('referrals'));
    }

    public function test_the_cookie_and_a_typed_code_go_before_the_address(): void
    {
        $this->withUnencryptedCookie('arex', $this->arexCookie())->from('http://localhost/login?aff=other&aff_click=clk_OTHER')->post('signup');
        $this->assertSame('clk_01JABC', $this->rex->sent('referrals')[0]['aff_click']);

        $this->flushHeaders()->from('http://localhost/login?aff=other')->withUnencryptedCookie('arex', 'none')->post('signup', ['coupon' => 'MARTA10']);
        $this->assertSame('MARTA10', $this->rex->sent('referrals')[1]['coupon']);
    }

    public function test_the_address_of_another_site_or_one_made_up_says_nothing(): void
    {
        $this->from('https://blog.example.com/login?aff=marta-blog&aff_click=clk_01JABC')->post('signup')->assertOk();
        $this->from('http://localhost/login?aff[]=x&aff_click=nothing')->post('signup')->assertOk();
        $this->from('not an address')->post('signup')->assertOk();

        // With the site's own banner, only what it accepted counts.
        config(['lararex.consent' => 'required']);
        $this->from('http://localhost/login?aff=marta-blog&aff_click=clk_01JABC')->post('signup')->assertOk();

        $this->assertSame([], $this->rex->calls);
    }

    public function test_it_is_held_while_they_sign_in_on_another_site(): void
    {
        $this->from('http://localhost/login?aff=marta-blog&aff_click=clk_01JABC')->get('auth/google')->assertRedirect();
        $this->flushHeaders()->from('https://accounts.google.com/')->get('auth/google/callback')->assertOk();

        $this->assertSame([['customer_id' => 'org_new', 'aff_click' => 'clk_01JABC', 'aff' => 'marta-blog']], $this->rex->sent('referrals'));
    }

    public function test_what_was_held_is_forgotten_when_they_decline_afterwards(): void
    {
        $this->from('http://localhost/login?aff=marta-blog&aff_click=clk_01JABC')->get('auth/google');

        // Declining takes it out of the address.
        $this->flushHeaders()->from('http://localhost/login')->post('signup')->assertOk();
        $this->from('http://localhost/login')->get('auth/google');
        $this->flushHeaders()->get('auth/google/callback')->assertOk();

        $this->assertSame([], $this->rex->calls);
    }

    public function test_a_typed_code_is_enough_and_one_too_long_is_none(): void
    {
        $this->post('signup', ['coupon' => '  MARTA10 '])->assertOk();
        $this->assertSame([['customer_id' => 'org_new', 'coupon' => 'MARTA10']], $this->rex->sent('referrals'));

        $this->assertNull(Lararex::signup($this->organization(), str_repeat('a', 41)));
    }

    public function test_an_answer_that_attributes_nobody_ends_there(): void
    {
        $this->rex->answer('referrals', 200, ['status' => 'expired']);
        $organization = $this->organization();
        Lararex::signup($organization, 'OLD');

        $this->assertTrue($organization->referral()->first()->refused());

        Lararex::payment($organization, 'inv_1', 29, 'EUR');
        $this->assertSame([], $this->rex->sent('payments'));
    }

    public function test_the_same_customer_is_reported_once(): void
    {
        $organization = $this->organization();
        Lararex::signup($organization, 'MARTA10');
        Lararex::signup($organization, 'OTHER');

        $this->assertCount(1, $this->rex->sent('referrals'));
        $this->assertSame('MARTA10', Referral::sole()->coupon);
    }

    public function test_without_a_program_nothing_happens(): void
    {
        config(['lararex.key' => null]);

        $this->assertFalse(Lararex::enabled());
        $this->assertNull(Lararex::signup($this->organization(), 'MARTA10'));
        $this->assertSame(0, Referral::count());
    }

    public function test_a_signup_never_fails_because_of_the_program(): void
    {
        $this->rex->answer('referrals', 503, ['message' => 'Down']);
        $this->post('signup', ['coupon' => 'MARTA10'])->assertOk();
        $this->assertTrue(Referral::sole()->pending());

        // Not even inside a transaction, where the job leaves on commit.
        DB::transaction(fn () => Lararex::signup($this->organization(), 'MARTA10'));

        \Illuminate\Support\Facades\Schema::drop('lararex_referrals');
        $this->assertNull(Lararex::signup($this->organization(), 'MARTA10'));
    }

    public function test_nothing_leaves_when_the_signup_is_rolled_back(): void
    {
        try {
            DB::transaction(function () {
                Lararex::signup($this->organization(), 'MARTA10');

                throw new \RuntimeException('Changed their mind');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->rex->calls);
        $this->assertSame(0, Referral::count());
    }

    public function test_the_job_goes_to_the_queue_of_the_configuration_and_keeps_trying(): void
    {
        Queue::fake();
        config(['lararex.queue' => ['connection' => 'redis', 'name' => 'affiliates']]);
        Lararex::signup($this->organization(), 'MARTA10');

        Queue::assertPushedOn('affiliates', ReportSignup::class, function (ReportSignup $job) {
            $this->assertSame('redis', $job->connection);
            $this->assertTrue($job->afterCommit);
            $this->assertEqualsWithDelta(now()->addDays(3)->getTimestamp(), $job->retryUntil()->getTimestamp(), 5);

            return true;
        });
    }

    public function test_a_worker_tries_again_what_may_work_later_and_nothing_else(): void
    {
        Queue::fake();
        $referral = $this->brought(Referral::PENDING)->referral;

        $down = (new ReportSignup($referral))->withFakeQueueInteractions();
        $this->rex->answer('referrals', 500)->answer('referrals', 429, [], ['Retry-After' => '90'])->answer('referrals', 401)->answer('referrals', 200, ['status' => 'created']);

        try {
            $down->handle(app(\EduLazaro\Lararex\Lararex::class));
            $this->fail('A worker has to see the exception to try again.');
        } catch (ServerError) {
            $down->assertNotFailed();
        }

        $busy = (new ReportSignup($referral))->withFakeQueueInteractions();
        $busy->handle(app(\EduLazaro\Lararex\Lararex::class));
        $busy->assertReleased(90);

        $refused = (new ReportSignup($referral))->withFakeQueueInteractions();
        $refused->handle(app(\EduLazaro\Lararex\Lararex::class));
        $refused->assertFailed();

        $this->assertTrue($referral->fresh()->pending());
        (new ReportSignup($referral))->handle(app(\EduLazaro\Lararex\Lararex::class));
        $this->assertTrue($referral->fresh()->attributed());
    }
}
