{{--
    AffiliateRex's script and, with consent 'ask', a notice that only shows to a visitor who arrives
    from an affiliate's link and has not answered yet. The page is the same for everybody, so it can
    be cached. With Livewire's wire:navigate the notice stays (x-persist) until they answer.

    Any element with data-lararex-consent="no" withdraws the consent and deletes the cookie: put one
    in your cookie policy.
--}}
@if ($asks)
    <style {{ $attributes->only('nonce') }}>
        .lararex-notice { --_bg: var(--lararex-bg, #fff); --_text: var(--lararex-text, #111827); --_muted: var(--lararex-muted, #4b5563);
            --_border: var(--lararex-border, #e5e7eb); --_radius: var(--lararex-radius, .75rem);
            position: fixed; z-index: 70; left: 1rem; right: 1rem; bottom: 1rem; max-width: 26rem; padding: 1rem 1.125rem;
            background: var(--_bg); color: var(--_text); border: 1px solid var(--_border); border-radius: var(--_radius);
            box-shadow: 0 16px 40px -12px rgb(0 0 0 / .28); font-size: .875rem; line-height: 1.5; }
        .lararex-notice[hidden] { display: none; }
        .lararex-notice p { margin: 0; }
        .lararex-notice__actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .75rem; }
        /* Both the same: refusing has to be as easy as accepting. */
        .lararex-notice button { padding: .4375rem .875rem; font: inherit; font-weight: 600; color: var(--_text); background: transparent;
            border: 1px solid var(--_text); border-radius: calc(var(--_radius) * .66); cursor: pointer; }
        .lararex-notice button:hover { background: var(--_text); color: var(--_bg); }
        .lararex-notice a { margin-left: auto; color: var(--_muted); text-decoration: underline; }
    </style>
    <div id="lararex-notice" x-persist="lararex-notice" class="lararex-notice" role="region" aria-label="{{ __('lararex::lararex.title') }}" hidden>
        <p>{{ __('lararex::lararex.message') }}</p>
        <div class="lararex-notice__actions">
            <button type="button" data-lararex-consent="no">{{ __('lararex::lararex.decline') }}</button>
            <button type="button" data-lararex-consent="yes">{{ __('lararex::lararex.accept') }}</button>
            @if ($policy)
                <a href="{{ $policy }}">{{ __('lararex::lararex.policy') }}</a>
            @endif
        </div>
    </div>
    <script data-navigate-once {{ $attributes->only('nonce') }}>
        (function (window, document) {
            var KEY = 'lararex-consent';
            var answer = null;

            window.arex = window.arex || function () { (window.arex.q = window.arex.q || []).push(arguments); };

            try { answer = localStorage.getItem(KEY); } catch (e) {}

            document.addEventListener('click', function (event) {
                var button = event.target.closest && event.target.closest('[data-lararex-consent]');
                if (!button) return;

                event.preventDefault();
                answer = button.getAttribute('data-lararex-consent') === 'yes' ? 'yes' : 'no';
                try { localStorage.setItem(KEY, answer); } catch (e) {}
                window.arex('consent', answer === 'yes');

                var notice = document.getElementById('lararex-notice');
                if (notice) notice.hidden = true;
            });

            if (answer === 'yes') {
                window.arex('consent', true);
            } else if (answer !== 'no' && new URLSearchParams(location.search).get('aff')) {
                document.getElementById('lararex-notice').hidden = false;
            }
        })(window, document);
    </script>
@endif
<script src="{{ $source }}" defer data-navigate-once @if ($waits) data-consent="required" @endif {{ $attributes->only('nonce') }}></script>
