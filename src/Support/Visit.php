<?php

namespace EduLazaro\Lararex\Support;

use AffiliateRex\Visitor;
use Illuminate\Http\Request;

/**
 * Who brought the visitor of this request: a click, or only the code of a link that nobody
 * recorded a click for.
 */
final class Visit
{
    private const HELD = 'lararex.visit';

    private function __construct(public readonly ?string $click, public readonly ?string $code)
    {
    }

    /**
     * From the cookie of whoever accepted it. Before they answer the notice nothing is kept in the
     * browser, and it is in the address of the page they are on.
     */
    public static function of(Request $request): ?self
    {
        $cookie = Visitor::fromCookies([Visitor::COOKIE => $request->cookies->all()[Visitor::COOKIE] ?? null]);

        if ($cookie !== null) {
            return new self($cookie->click, $cookie->code);
        }

        // The site's own banner decides, and this package does not know what it was told.
        if (config('lararex.consent') === 'required') {
            return null;
        }

        return self::fromQuery(self::page($request) ?? self::held($request));
    }

    /** Keeps it in the session while the visitor is away on another site, such as Google's sign-in. */
    public static function hold(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::HELD, self::page($request) ?? []);
        }
    }

    /**
     * What the address of the page they are on says, which arrives as the referrer.
     *
     * @return array<string, mixed>|null Null when they do not come from a page of this site.
     */
    private static function page(Request $request): ?array
    {
        $page = parse_url((string) $request->headers->get('referer'));

        if (! is_array($page) || ($page['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        parse_str($page['query'] ?? '', $query);

        return $query;
    }

    /** @return array<string, mixed> */
    private static function held(Request $request): array
    {
        return $request->hasSession() ? (array) $request->session()->get(self::HELD, []) : [];
    }

    /** @param  array<string, mixed>  $query */
    private static function fromQuery(array $query): ?self
    {
        $click = $query['aff_click'] ?? null;
        $code = $query['aff'] ?? null;

        $click = is_string($click) && preg_match('/^clk_[A-Za-z0-9]{1,28}$/D', $click) === 1 ? $click : null;
        $code = is_string($code) && preg_match('/^[A-Za-z0-9-]{1,40}$/D', $code) === 1 ? $code : null;

        return $click === null && $code === null ? null : new self($click, $code);
    }
}
