<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;

/**
 * One order as it was when it was read. It cannot be edited: the with...() methods return a changed copy,
 * and only OrderRepository::change() saves one.
 */
final readonly class Order
{
    public function __construct(
        public string $number,
        public string $phone,
        public string $country,
        public string $total,
        public bool $cashOnDelivery,
        public DateTimeImmutable $placedAt,
        public bool $paid = false,
        public OrderStatus $status = OrderStatus::Pending,
        public ?Confirmation $confirmation = null,
    ) {}

    /** The buyer can still answer: nothing was paid, shipped, cancelled or confirmed yet. */
    public function canBeAnswered(): bool
    {
        return $this->cashOnDelivery && ! $this->paid
            && $this->status === OrderStatus::Pending && $this->confirmation === null;
    }

    public function withConfirmation(Confirmation $confirmation): self
    {
        return $this->copy($this->status, $confirmation);
    }

    public function withStatus(OrderStatus $status): self
    {
        return $this->copy($status, $this->confirmation);
    }

    private function copy(OrderStatus $status, ?Confirmation $confirmation): self
    {
        return new self($this->number, $this->phone, $this->country, $this->total, $this->cashOnDelivery, $this->placedAt,
            $this->paid, $status, $confirmation);
    }
}
