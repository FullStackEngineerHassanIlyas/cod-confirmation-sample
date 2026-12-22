<?php

declare(strict_types=1);

namespace CodConfirmation;

use InvalidArgumentException;

/**
 * The buyer's private address for one order. Most buyers are guests without an account, so the signature is the only
 * key, and it opens only the order it was made for.
 */
final readonly class ConfirmationLink
{
    public function __construct(
        private string $baseUrl,
        #[\SensitiveParameter] private string $key,
    ) {
        if (strlen($key) < 32) {
            throw new InvalidArgumentException('The signing key needs at least 32 characters.');
        }
    }

    public function for(Order $order): string
    {
        return $this->baseUrl.'?'.http_build_query(['order' => $order->number, 'signature' => $this->signature($order->number)]);
    }

    public function isValid(string $number, string $signature): bool
    {
        return hash_equals($this->signature($number), $signature);
    }

    private function signature(string $number): string
    {
        return hash_hmac('sha256', 'cod-confirmation|'.$number, $this->key);
    }
}
