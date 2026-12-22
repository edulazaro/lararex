<?php

namespace EduLazaro\Lararex\Tests\Fixtures;

use Stripe\HttpClient\ClientInterface;

/** Stripe's HTTP client, with canned objects by path and a record of the calls. */
class FakeStripe implements ClientInterface
{
    /** @var list<array{path: string, params: array<string, mixed>}> */
    public array $calls = [];

    /** @param  array<string, array<string, mixed>>  $objects */
    public function __construct(private readonly array $objects)
    {
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->calls[] = ['path' => $path, 'params' => $params];

        return isset($this->objects[$path])
            ? [json_encode($this->objects[$path]), 200, []]
            : [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => "Nothing at {$path}"]]), 404, []];
    }
}
