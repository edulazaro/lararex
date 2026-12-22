<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Your program
    |--------------------------------------------------------------------------
    |
    | An API key of your AffiliateRex organization and the program's slug, the last part of its
    | address. Without them Lararex does nothing. A key that starts with arex_test_ works the
    | same and counts for nobody.
    |
    */

    'key' => env('AFFILIATEREX_KEY'),

    'program' => env('AFFILIATEREX_PROGRAM'),

    'url' => env('AFFILIATEREX_URL', 'https://affiliaterex.com'),

    /*
    |--------------------------------------------------------------------------
    | Consent
    |--------------------------------------------------------------------------
    |
    | <x-lararex-script /> keeps a cookie with who brought the visitor. In the EU that needs their
    | consent, so this is how it is asked for:
    |
    | 'ask'       a small notice that only visitors arriving from an affiliate's link see
    | 'required'  your own banner asks, and calls arex('consent', true) when they accept
    | 'none'      nobody is asked: only where the law allows it
    |
    */

    'consent' => 'ask',

    // The address of your cookie policy, linked from the notice: a path or a full URL. When it
    // changes with the language, pass it in the page: <x-lararex-script :policy="route('cookies')" />
    'policy_url' => null,

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Everything is reported from a job, so a customer never waits for AffiliateRex. Null uses
    | the application's default connection and queue. It needs a worker running.
    |
    */

    'queue' => [
        'connection' => null,
        'name' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cashier
    |--------------------------------------------------------------------------
    |
    | Report payments and refunds from the Stripe webhooks that Cashier receives. Turn it off to
    | report them yourself with Lararex::payment() and Lararex::refund().
    |
    */

    'cashier' => true,

];
