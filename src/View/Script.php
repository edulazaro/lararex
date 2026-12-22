<?php

namespace EduLazaro\Lararex\View;

use EduLazaro\Lararex\Lararex;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** <x-lararex-script />: AffiliateRex's script and, when it has to ask, the consent notice. */
class Script extends Component
{
    public function __construct(private readonly Lararex $lararex)
    {
    }

    public function shouldRender(): bool
    {
        return $this->lararex->enabled();
    }

    public function render(): View
    {
        return view('lararex::script', [
            'source' => rtrim((string) config('lararex.url'), '/').'/arex.js',
            // Anything that is not a clear 'none' asks first.
            'waits' => config('lararex.consent') !== 'none',
            'asks' => ! in_array(config('lararex.consent'), ['none', 'required'], true),
            'policy' => filled(config('lararex.policy_url')) ? url(config('lararex.policy_url')) : null,
        ]);
    }
}
