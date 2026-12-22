<?php

namespace EduLazaro\Lararex\View;

use EduLazaro\Lararex\Lararex;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** <x-lararex-script />: AffiliateRex's script and, when it has to ask, the consent notice. */
class Script extends Component
{
    /** @param  string|null  $policy  The cookie policy's address, when it depends on the page's language. */
    public function __construct(private readonly Lararex $lararex, private readonly ?string $policy = null)
    {
    }

    public function shouldRender(): bool
    {
        return $this->lararex->enabled();
    }

    public function render(): View
    {
        $policy = $this->policy ?? config('lararex.policy_url');

        return view('lararex::script', [
            'source' => rtrim((string) config('lararex.url'), '/').'/arex.js',
            // Anything that is not a clear 'none' asks first.
            'waits' => config('lararex.consent') !== 'none',
            'asks' => ! in_array(config('lararex.consent'), ['none', 'required'], true),
            'policy' => filled($policy) ? url($policy) : null,
        ]);
    }
}
