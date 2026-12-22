<?php

namespace EduLazaro\Lararex\Console;

use AffiliateRex\Exception\ApiError;
use AffiliateRex\Exception\AuthenticationError;
use AffiliateRex\Exception\NotFound;
use EduLazaro\Lararex\Lararex;
use EduLazaro\Lararex\Listeners\ReportStripeEvents;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

class CheckCommand extends Command
{
    protected $signature = 'lararex:check';

    protected $description = 'Check the AffiliateRex key and program, and the events Stripe sends';

    public function handle(Lararex $lararex): int
    {
        if (! $lararex->enabled()) {
            $this->components->error('Set AFFILIATEREX_KEY and AFFILIATEREX_PROGRAM, and cache the configuration again.');

            return self::FAILURE;
        }

        $program = $this->program($lararex);
        $stripe = ! config('lararex.cashier') || ! class_exists(Cashier::class) || $this->stripe();

        return $program && $stripe ? self::SUCCESS : self::FAILURE;
    }

    private function program(Lararex $lararex): bool
    {
        $program = config('lararex.program');

        try {
            // A refund of a payment that does not exist: it is answered like any other, and changes nothing.
            $lararex->client()->refund('lararex-check');
        } catch (AuthenticationError) {
            $this->components->error('AffiliateRex refuses this key.');

            return false;
        } catch (NotFound) {
            $this->components->error("The program \"{$program}\" is not in this key's organization.");

            return false;
        } catch (ApiError $e) {
            $this->components->error('AffiliateRex could not be asked: '.$e->getMessage());

            return false;
        }

        $this->components->info("Connected to \"{$program}\"".($lararex->testing() ? ' with a test key: nothing counts.' : '.'));

        return true;
    }

    private function stripe(): bool
    {
        if (blank(config('cashier.secret'))) {
            $this->components->warn('Stripe has no secret key, so its events were not checked.');

            return true;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        try {
            $events = collect(Cashier::stripe()->webhookEndpoints->all(['limit' => 100])->data)
                ->filter(fn ($endpoint) => $endpoint->status === 'enabled' && parse_url($endpoint->url, PHP_URL_HOST) === $host)
                ->flatMap(fn ($endpoint) => $endpoint->enabled_events);
        } catch (ApiErrorException $e) {
            $this->components->error('Stripe could not be asked: '.$e->getMessage());

            return false;
        }

        $missing = $events->contains('*') ? [] : [
            ...($events->intersect(ReportStripeEvents::PAYMENTS)->isEmpty() ? [ReportStripeEvents::PAYMENTS[0]] : []),
            ...collect(ReportStripeEvents::REFUNDS)->diff($events),
        ];

        if ($missing !== []) {
            $this->components->error("Stripe does not send {$host} these events: ".implode(', ', $missing).'. Add them to its webhook.');

            return false;
        }

        $this->components->info('Stripe sends the payments and the refunds.');

        return true;
    }
}
