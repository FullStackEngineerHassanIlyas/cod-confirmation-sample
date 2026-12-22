<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;
use OutOfBoundsException;
use PDO;
use Throwable;

final readonly class OrderRepository
{
    public function __construct(private PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function createTable(): void
    {
        $this->pdo->exec('CREATE TABLE orders (
            number TEXT PRIMARY KEY, phone TEXT NOT NULL, country TEXT NOT NULL, total TEXT NOT NULL,
            cash_on_delivery INTEGER NOT NULL, placed_at TEXT NOT NULL, paid INTEGER NOT NULL,
            status TEXT NOT NULL, confirmation TEXT
        )');
    }

    public function add(Order $order): void
    {
        $this->pdo->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $order->number, $order->phone, $order->country, $order->total, (int) $order->cashOnDelivery,
            $order->placedAt->format(DATE_ATOM), (int) $order->paid, $order->status->value, self::json($order->confirmation),
        ]);
    }

    public function get(string $number): Order
    {
        $query = $this->pdo->prepare('SELECT * FROM orders WHERE number = ?');
        $query->execute([$number]);
        $row = $query->fetch(PDO::FETCH_ASSOC) ?: throw new OutOfBoundsException("There is no order {$number}.");

        return new Order(
            $row['number'], $row['phone'], $row['country'], $row['total'], (bool) $row['cash_on_delivery'],
            new DateTimeImmutable($row['placed_at']), (bool) $row['paid'], OrderStatus::from($row['status']),
            $row['confirmation'] === null ? null : Confirmation::fromArray(json_decode($row['confirmation'], true, flags: JSON_THROW_ON_ERROR)),
        );
    }

    /**
     * Read the order again under a lock, let $change decide on that fresh copy, and save what it returns. A buyer who
     * cancels while the seller presses "Ship" is served one after the other, so the second one sees what the first did.
     *
     * BEGIN IMMEDIATE is SQLite's write lock. On MySQL this is a transaction with SELECT ... FOR UPDATE.
     *
     * @param  callable(Order): Order  $change
     */
    public function change(string $number, callable $change): Order
    {
        $this->pdo->exec('BEGIN IMMEDIATE');

        try {
            $order = $change($this->get($number));
            $this->pdo->prepare('UPDATE orders SET status = ?, confirmation = ? WHERE number = ?')
                ->execute([$order->status->value, self::json($order->confirmation), $number]);
            $this->pdo->exec('COMMIT');

            return $order;
        } catch (Throwable $error) {
            $this->pdo->exec('ROLLBACK');

            throw $error;
        }
    }

    private static function json(?Confirmation $confirmation): ?string
    {
        return $confirmation === null ? null : json_encode($confirmation->toArray(), JSON_THROW_ON_ERROR);
    }
}
