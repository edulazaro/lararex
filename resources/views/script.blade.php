{{--
    AffiliateRex's script and, with consent 'ask', a notice that only shows to a visitor who arrives
    from an affiliate's link and has not answered yet. The page is the same for everybody, so it can
    be cached. The notice stays from page to page until they answer (x-persist with Livewire's
    wire:navigate), and so does the affiliate, in the address of each page: nothing is kept in the
    browser before they accept. Lararex::signup() reads it there too.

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
            var NAMES = ['aff', 'aff_click', 'sub'];
            var answer = null;

            // The affiliate in an address of this site, or null.
            function affiliateIn(address) {
                try { var url = new URL(address); } catch (e) { return null; }
                if (url.origin !== location.origin || !url.searchParams.get('aff')) return null;

                return NAMES.filter(function (name) { return url.searchParams.get(name); })
                    .map(function (name) { return [name, url.searchParams.get(name)]; });
            }

            // Writes the affiliate in this page's address, or takes it out with null.
            function address(affiliate) {
                var url = new URL(location.href);
                if (!affiliate === !url.searchParams.get('aff')) return;

                if (affiliate) affiliate.forEach(function (pair) { url.searchParams.set(pair[0], pair[1]); });
                else NAMES.forEach(function (name) { url.searchParams.delete(name); });

                history.replaceState(history.state, '', url);
            }

            window.arex = window.arex || function () { (window.arex.q = window.arex.q || []).push(arguments); };

            try { answer = localStorage.getItem(KEY); } catch (e) {}

            document.addEventListener('click', function (event) {
                var button = event.target.closest && event.target.closest('[data-lararex-consent]');
                if (!button) return;

                event.preventDefault();
                answer = button.getAttribute('data-lararex-consent') === 'yes' ? 'yes' : 'no';
                try { localStorage.setItem(KEY, answer); } catch (e) {}
                window.arex('consent', answer === 'yes');
                if (answer === 'no') address(null);

                var notice = document.getElementById('lararex-notice');
                if (notice) notice.hidden = true;
            });

            // The page they come from has it in its address, also after a redirect.
            var affiliate = affiliateIn(location.href) || affiliateIn(document.referrer);

            if (answer === 'yes') {
                window.arex('consent', true);
            } else if (answer === 'no') {
                address(null);
            } else if (affiliate) {
                address(affiliate);
                document.getElementById('lararex-notice').hidden = false;
                document.addEventListener('livewire:navigated', function () { if (!answer) address(affiliate); });
            }
        })(window, document);
    </script>
@endif
<script src="{{ $source }}" defer data-navigate-once @if ($waits) data-consent="required" @endif {{ $attributes->only('nonce') }}></script>
