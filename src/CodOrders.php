<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;

/** Everything that can happen to an order here. Each step decides on a locked, freshly read order. */
final readonly class CodOrders
{
    public function __construct(
        private OrderRepository $orders,
        private ShippingRule $rule,
    ) {}

    /** The buyer's answer. An order that no longer waits for one stays as it is, so a late or repeated tap is harmless. */
    public function answer(string $number, Answer $answer, DateTimeImmutable $now): Order
    {
        return $this->orders->change($number, fn (Order $order): Order => match (true) {
            ! $order->canBeAnswered() => $order,
            $answer === Answer::Yes => $order->withConfirmation(Confirmation::onLink($now)),
            $answer === Answer::No => $order->withStatus(OrderStatus::Cancelled),
        });
    }

    /** The way out for a buyer without WhatsApp: a person calls and is named in the record. */
    public function confirmByPhone(string $number, string $calledBy, string $note, DateTimeImmutable $now): Order
    {
        return $this->orders->change($number, fn (Order $order): Order => $order->canBeAnswered()
            ? $order->withConfirmation(Confirmation::byPhone($calledBy, $note, $now))
            : throw new OrderRefused('This order does not wait for an answer.'));
    }

    public function ship(string $number): Order
    {
        return $this->orders->change($number, fn (Order $order): Order => $this->rule->allows($order)
            ? $order->withStatus(OrderStatus::Shipped)
            : throw new OrderRefused($this->rule->waitsForBuyer($order)
                ? 'Confirm this order with the buyer before you ship it.'
                : 'Only an open order that is paid or cash on delivery can be shipped.'));
    }
}
