<?php

namespace EduLazaro\Lararex\Tests\Fixtures;

use AffiliateRex\Transport;

/** AffiliateRex as the package sees it: what it was asked, and what it answers. */
class FakeAffiliateRex implements Transport
{
    /** @var list<array{event: string, url: string, key: string, body: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, list<array{0: int, 1: array<string, mixed>, 2?: array<string, string>}>> */
    private array $answers = [];

    /**
     * The next answer to an event; the last one repeats.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function answer(string $event, int $status, array $body = [], array $headers = []): static
    {
        $this->answers[$event][] = [$status, $body, $headers];

        return $this;
    }

    public function send(string $method, string $url, array $headers, ?string $body): array
    {
        $event = basename((string) parse_url($url, PHP_URL_PATH));
        $this->calls[] = ['event' => $event, 'url' => $url, 'key' => $headers['Authorization'] ?? '', 'body' => json_decode((string) $body, true)];

        $answers = $this->answers[$event] ?? [[200, match ($event) {
            'referrals' => ['status' => 'created', 'referral' => ['affiliate_code' => 'marta-blog', 'attributed_by' => 'click']],
            'payments' => ['status' => 'created', 'commission' => ['amount' => 5.0]],
            default => ['status' => 'reversed'],
        }]];

        [$status, $answer, $sent] = [...$answers[0], []];

        if (count($answers) > 1) {
            array_shift($this->answers[$event]);
        }

        return ['status' => $status, 'body' => json_encode($answer), 'headers' => $sent];
    }

    /** @return list<array<string, mixed>> */
    public function sent(string $event): array
    {
        return array_column(array_filter($this->calls, fn (array $call) => $call['event'] === $event), 'body');
    }
}
