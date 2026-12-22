<?php

namespace EduLazaro\Lararex\Jobs;

use AffiliateRex\Exception\ApiError;
use AffiliateRex\Exception\RateLimited;
use DateTimeInterface;
use EduLazaro\Lararex\Lararex;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Something to tell AffiliateRex. It is tried for three days, whatever the worker's --tries, and
 * then goes to the failed jobs: `queue:retry` sends it again, and repeating a call is safe.
 */
abstract class Report implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $timeout = 60;

    abstract protected function report(Lararex $lararex): void;

    public function handle(Lararex $lararex): void
    {
        try {
            $this->report($lararex);
        } catch (ApiError $e) {
            // Trying again would change nothing when the key, the program or the data is wrong, and
            // the sync queue never does: there, throwing would only break the customer's request.
            if (! $e->isRetryable() || $this->job instanceof SyncJob) {
                $this->fail($e);

                return;
            }

            if ($e instanceof RateLimited) {
                $this->release(max(60, $e->retryAfter()));

                return;
            }

            throw $e;
        }
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(3);
    }

    /** On the queue the configuration names, and never before the transaction that created the customer ends. */
    protected function queued(): void
    {
        $this->onConnection(config('lararex.queue.connection'));
        $this->onQueue(config('lararex.queue.name'));
        $this->afterCommit();
    }
}
