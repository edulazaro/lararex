<?php

namespace EduLazaro\Lararex\Support;

/**
 * What a commission needs from a Stripe invoice, in the shape of today's API versions and in the
 * one they had before 2025 (basil): each webhook endpoint keeps the version it was created with.
 */
class StripeInvoice
{
    /** https://docs.stripe.com/currencies: the krona and the shilling have none and are sent with two. */
    private const WITHOUT_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE_DECIMALS = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /** @param  array<string, mixed>  $invoice */
    public function __construct(private readonly array $invoice)
    {
    }

    public function id(): string
    {
        return (string) $this->invoice['id'];
    }

    /** The Stripe customer. */
    public function customer(): ?string
    {
        return $this->reference($this->invoice['customer'] ?? null);
    }

    public function subscription(): ?string
    {
        return $this->reference($this->invoice['parent']['subscription_details']['subscription'] ?? $this->invoice['subscription'] ?? null);
    }

    public function currency(): string
    {
        return strtoupper((string) $this->invoice['currency']);
    }

    /** What was paid with money, taxes included, in the currency's smallest unit. Credit does not count. */
    public function paid(): int
    {
        return max(0, min((int) ($this->invoice['amount_paid'] ?? 0), (int) ($this->invoice['total'] ?? 0)));
    }

    /**
     * An amount of this invoice without its taxes, in the currency's main unit: '24.17'.
     *
     * @param  int|null  $cents  Part of what was paid, taxes included; all of it when null.
     */
    public function net(?int $cents = null): string
    {
        $cents = min($cents ?? $this->paid(), $this->paid());
        $total = (int) ($this->invoice['total'] ?? 0);
        $untaxed = (int) ($this->invoice['total_excluding_tax'] ?? $total - (int) ($this->invoice['tax'] ?? 0));
        $net = $total > 0 ? (int) round($cents * $untaxed / $total) : 0;

        $decimals = match (true) {
            in_array($this->currency(), self::WITHOUT_DECIMALS, true) => 0,
            in_array($this->currency(), self::THREE_DECIMALS, true) => 3,
            default => 2,
        };

        return number_format($net / 10 ** $decimals, $decimals, '.', '');
    }

    public function paidAt(): ?int
    {
        return $this->invoice['status_transitions']['paid_at'] ?? null;
    }

    /**
     * What was sold: the subscription's line, or else the largest. On a change of plan that is
     * the new plan, since the old one comes back as a negative line.
     *
     * @return array{price: string, product: string|null}|null
     */
    public function sold(): ?array
    {
        $lines = collect($this->invoice['lines']['data'] ?? [])
            ->map(fn (array $line) => [
                'price' => $this->reference($line['pricing']['price_details']['price'] ?? $line['price'] ?? null),
                'product' => $this->reference($line['pricing']['price_details']['product'] ?? $line['price']['product'] ?? null),
                'plan' => ($line['parent']['type'] ?? null) === 'subscription_item_details' || ($line['type'] ?? null) === 'subscription',
                'amount' => (int) ($line['amount'] ?? 0),
            ])
            ->filter(fn (array $line) => $line['price'] !== null && $line['amount'] > 0)
            ->sortByDesc(fn (array $line) => [$line['plan'], $line['amount']]);

        $line = $lines->first();

        return $line === null ? null : ['price' => $line['price'], 'product' => $line['product']];
    }

    /** An id, given as such or inside the whole object. */
    private function reference(mixed $value): ?string
    {
        $id = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
