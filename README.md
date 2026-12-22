![Lararex](art/banner.png)

# Lararex

<p align="center">
    <a href="https://github.com/edulazaro/lararex/actions/workflows/tests.yml"><img src="https://github.com/edulazaro/lararex/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
    <a href="https://packagist.org/packages/edulazaro/lararex"><img src="https://img.shields.io/packagist/v/edulazaro/lararex" alt="Latest Stable Version"></a>
    <a href="https://packagist.org/packages/edulazaro/lararex"><img src="https://img.shields.io/packagist/dt/edulazaro/lararex" alt="Total Downloads"></a>
    <a href="https://packagist.org/packages/edulazaro/lararex"><img src="https://img.shields.io/packagist/php-v/edulazaro/lararex" alt="PHP Version"></a>
    <a href="https://github.com/edulazaro/lararex/blob/main/LICENSE.md"><img src="https://img.shields.io/packagist/l/edulazaro/lararex" alt="License"></a>
</p>

Lararex connects a Laravel application to its [AffiliateRex](https://affiliaterex.com) program, so that whoever sends you a customer is paid for it.

- **One line where the account is created** says which affiliate brought the customer.
- **Cashier's payments report themselves**: the first one, the renewals and the refunds, without taxes.
- **Through your queue**, so no customer waits for AffiliateRex and nothing is lost if it cannot be reached.
- **A consent notice** that only visitors arriving from an affiliate's link see.

It needs PHP 8.2 and Laravel 12 or later (on PHP 8.6, Laravel 13). Cashier is optional.

## Installation

```bash
composer require edulazaro/lararex
php artisan vendor:publish --tag=lararex-migrations
php artisan migrate
```

Create an API key in your organization's settings on AffiliateRex, and take the program's slug from its address:

```dotenv
AFFILIATEREX_KEY=arex_…
AFFILIATEREX_PROGRAM=my-program
```

Without them Lararex keeps, shows and sends nothing, so it can be installed before the program exists.

## 1. Remember who brought the visitor

Put this before `</body>` in the layouts of your public pages, and in the one people sign up on:

```blade
<x-lararex-script />
```

It loads AffiliateRex's script, which keeps the affiliate's click in a cookie of yours called `arex`. In the EU that cookie needs consent, so by default a small notice asks for it, in English, Spanish, Catalan or Portuguese, and only to a visitor who arrives from an affiliate's link:

- **They accept:** the cookie remembers the affiliate until the attribution window ends.
- **They do not answer:** nothing is kept in the browser. The notice and the affiliate go with them from page to page, the affiliate in the page's address, so a signup in that visit still counts.
- **They decline:** the affiliate leaves the address and nothing counts.

The address travels as the referrer, so a `Referrer-Policy` of `no-referrer`, `origin` or `strict-origin` would lose it; the browsers' default is fine.

`consent` in `config/lararex.php` changes that:

| Value | What happens |
|---|---|
| `ask` | The notice asks. Link your cookie policy from it with `policy_url`, or with `<x-lararex-script :policy="route('cookies')" />` if its address depends on the language. |
| `required` | Your own banner asks, and calls `arex('consent', true)` when they accept. |
| `none` | Nobody is asked. Only where the law allows it. |

Name the cookie in your cookie policy, and let people change their mind there:

```html
<button type="button" data-lararex-consent="no">Delete the affiliate cookie</button>
```

The notice takes its colours from `--lararex-bg`, `--lararex-text`, `--lararex-muted`, `--lararex-border` and `--lararex-radius`. The component also takes a `nonce`.

## 2. Say when somebody signs up

Where a new account is created, once:

```php
use EduLazaro\Lararex\Facades\Lararex;

Lararex::signup($organization);
```

Pass whoever pays: the user, or the organization if that is your billable model. It finds out by itself who brought them and does nothing when no affiliate did. It never throws, so a signup cannot fail because of it.

If people can also sign in on another site, such as Google, call `Lararex::hold()` before sending them there. It keeps the affiliate of somebody who has not answered the notice in the session until they come back:

```php
Lararex::hold();

return Socialite::driver('google')->redirect();
```

If you ask new customers whether somebody recommended you, pass what they typed. An affiliate's coupon works, and so does the code of their link:

```php
Lararex::signup($organization, $request->input('coupon'));
```

Add the trait to that model to see who brought each customer, and to choose the id that AffiliateRex knows them by:

```php
use EduLazaro\Lararex\Concerns\HasReferral;

class Organization extends Model
{
    use Billable, HasReferral;

    public function affiliateId(): string
    {
        return $this->public_id; // its key, if you leave this out
    }
}

$organization->referral?->affiliate_code; // 'marta-blog'
```

## 3. Payments

### With Cashier

Nothing to write. Lararex listens to the webhooks that Cashier receives, and reports the invoices paid by customers an affiliate brought. Payments of everybody else never leave your application.

Stripe has to send these events to your webhook:

- `invoice.payment_succeeded`, or `invoice.paid`
- `refund.created` and `refund.updated`

The first is among Cashier's own, the refunds are not. This says whether the key, the program and the events are right:

```bash
php artisan lararex:check
```

AffiliateRex learns what you sell from Stripe's ids. To use your own names, so that a commission can be set for each plan and read easily, say so in a service provider:

```php
Lararex::describeProductsUsing(fn (string $price, ?string $product) => match ($price) {
    config('plans.pro.monthly') => ['product' => 'pro', 'product_name' => 'Pro', 'price' => 'pro_monthly', 'price_name' => 'Monthly'],
    config('plans.pro.yearly') => ['product' => 'pro', 'product_name' => 'Pro', 'price' => 'pro_yearly', 'price_name' => 'Yearly'],
    default => null, // Stripe's ids
});
```

One-off charges without an invoice (`$user->charge()`) are not reported: do it yourself, as below.

### With anything else

Redsys, Paddle, bank transfers: report each payment when you receive it, and its refunds.

```php
Lararex::payment($user, $order->id, 29.00, 'EUR', ['product' => 'course']);

Lararex::payment($user, $charge->id, 12.00, 'EUR', [
    'product' => 'pro',
    'subscription' => $subscription->id, // required for a subscription, the same in all its payments
]);

Lararex::refund($user, $order->id);                           // in full
Lararex::refund($user, $order->id, 10.00, $refund->id);       // in part
```

Amounts go without taxes, in the currency's main unit. Report every payment without checking first: the ones nobody brought are left out, and reporting one twice counts once.

If you use Cashier and prefer to do it by hand, set `cashier` to `false` in the configuration.

## The queue

Everything leaves from a job, on your default queue unless `queue.connection` and `queue.name` say otherwise, so a worker has to be running. If AffiliateRex cannot be reached, a job is tried again for three days, even if the worker runs with `--tries=1`. After that, or if the key is wrong, it goes to the failed jobs, where `php artisan queue:retry` sends it again.

## Trying it

A key that starts with `arex_test_` works like any other, and what it reports counts for nobody. Stripe's test payments only reach AffiliateRex with one of those, so your staging server cannot pay a real commission.

## Configuration

```bash
php artisan vendor:publish --tag=lararex-config
```

`lararex-views` publishes the notice and `lararex-lang` its texts.

## Tests

```
./vendor/bin/phpunit
```

## Contributing

Contributions are welcome! Please fork the repo, add tests, and submit a PR.

## Sponsors

Lararex is supported by the following sponsors. Thank you for keeping it growing:

<p>
  <a href="https://kenodo.com"><img src="art/logo-kenodo.png" width="24" alt="Kenodo"></a>&nbsp;<a href="https://kenodo.com">Kenodo</a>&nbsp;&nbsp;&nbsp;&nbsp;
  <a href="https://andorradev.com"><img src="art/logo-andorradev.png" width="24" alt="AndorraDev"></a>&nbsp;<a href="https://andorradev.com">AndorraDev</a>
</p>

## Author

Created by [Edu Lazaro](https://edulazaro.com)

## License

Lararex is open-sourced software licensed under the [MIT license](LICENSE.md).
