<?php

declare(strict_types=1);

namespace CodConfirmation\Tests;

use CodConfirmation\CodOrders;
use CodConfirmation\ConfirmationLink;
use CodConfirmation\Order;
use CodConfirmation\OrderRepository;
use CodConfirmation\ShippingRule;
use DateTimeImmutable;
use PDO;

/** Made-up orders in a real, empty SQLite database. */
trait OrderFixtures
{
    private OrderRepository $orders;

    protected function setUp(): void
    {
        $this->orders = new OrderRepository(new PDO('sqlite::memory:'));
        $this->orders->createTable();
    }

    private function place(
        string $number = 'A-1001',
        string $phone = '0300 0000000',
        string $country = 'PK',
        bool $cashOnDelivery = true,
        bool $paid = false,
        string $placedAt = '2026-01-10 09:00 UTC',
    ): Order {
        $order = new Order($number, $phone, $country, 'PKR 1,250', $cashOnDelivery, new DateTimeImmutable($placedAt), $paid);
        $this->orders->add($order);

        return $order;
    }

    private function codOrders(ShippingRule $rule = new ShippingRule(confirmationRequired: true)): CodOrders
    {
        return new CodOrders($this->orders, $rule);
    }

    private function link(string $key = 'only-for-tests-only-for-tests-only-for-tests'): ConfirmationLink
    {
        return new ConfirmationLink('https://shop.example/confirm', $key);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-01-10 12:00 UTC');
    }
}
