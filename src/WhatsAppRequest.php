<?php

declare(strict_types=1);

namespace CodConfirmation;

/** Opens the seller's own WhatsApp with the question written, so no messaging account is needed. */
final readonly class WhatsAppRequest
{
    public function __construct(
        private string $storeName,
        private ConfirmationLink $link,
    ) {}

    /** The address to open, or null when WhatsApp cannot reach the buyer and the seller has to call. */
    public function urlFor(Order $order): ?string
    {
        $number = self::number($order->phone, $order->country);
        if ($number === null || ! $order->canBeAnswered()) {
            return null;
        }
        $text = "Hello, this is {$this->storeName}. Thank you for your cash on delivery order {$order->number}"
            ." ({$order->total}). We send it once you confirm it here: {$this->link->for($order)}";

        return 'https://wa.me/'.ltrim($number, '+').'?text='.rawurlencode($text);
    }

    /**
     * The phone number in international form. A Pakistani mobile number typed the local way (0300 1234567) becomes +92
     * only for an order delivered in Pakistan. Any other local number names no country, so it is refused, not guessed.
     */
    public static function number(string $typed, string $country): ?string
    {
        $phone = (string) preg_replace('/[^0-9+]/', '', $typed);
        $phone = (string) preg_replace('/^00/', '+', $phone);
        if ($country === 'PK' && preg_match('/^(?:\+?92)?0?(3[0-9]{9})$/D', $phone, $local) === 1) {
            return '+92'.$local[1];
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone) === 1 ? $phone : null;
    }
}
