<?php

namespace EduLazaro\Lararex;

use AffiliateRex\Visitor;
use EduLazaro\Lararex\Console\CheckCommand;
use EduLazaro\Lararex\Listeners\ReportStripeEvents;
use EduLazaro\Lararex\View\Script;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Events\WebhookReceived;

class LararexServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lararex.php', 'lararex');
        $this->app->singleton(Lararex::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'lararex');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lararex');
        Blade::component(Script::class, 'lararex-script');

        // The script writes this cookie in the browser, so Laravel would drop it as tampered with.
        EncryptCookies::except(Visitor::COOKIE);

        if (config('lararex.cashier') && class_exists(WebhookReceived::class)) {
            Event::listen(WebhookReceived::class, ReportStripeEvents::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CheckCommand::class]);

            $this->publishes([__DIR__.'/../config/lararex.php' => config_path('lararex.php')], 'lararex-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/lararex')], 'lararex-views');
            $this->publishes([__DIR__.'/../resources/lang' => lang_path('vendor/lararex')], 'lararex-lang');
            $this->publishes([
                __DIR__.'/../database/migrations/create_lararex_referrals_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_lararex_referrals_table.php'),
            ], 'lararex-migrations');
        }
    }
}
