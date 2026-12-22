<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;

/**
 * The rule of this sample. The hold is worked out from the order each time and never stored as a status, so it
 * cannot go out of date: when the store switches the setting off, its waiting orders are free at once.
 */
final readonly class ShippingRule
{
    /**
     * @param  bool  $confirmationRequired  the store's own setting
     * @param  DateTimeImmutable|null  $from  set when a release switched the setting on for an existing store: orders
     *                                        placed before it keep moving
     */
    public function __construct(
        private bool $confirmationRequired,
        private ?DateTimeImmutable $from = null,
    ) {}

    public function waitsForBuyer(Order $order): bool
    {
        return $this->confirmationRequired
            && $order->canBeAnswered()
            && ($this->from === null || $order->placedAt >= $this->from);
    }

    /** Cash is collected at the door; every other order must be paid before it leaves. */
    public function allows(Order $order): bool
    {
        return $order->status === OrderStatus::Pending
            && ($order->cashOnDelivery || $order->paid)
            && ! $this->waitsForBuyer($order);
    }
}
