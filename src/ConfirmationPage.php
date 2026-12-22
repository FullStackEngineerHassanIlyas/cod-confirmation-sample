<?php

declare(strict_types=1);

namespace CodConfirmation;

use DateTimeImmutable;

/** What the buyer's link does. It returns an HTTP status and the name of the page to show, without a framework. */
final readonly class ConfirmationPage
{
    public function __construct(
        private ConfirmationLink $link,
        private OrderRepository $orders,
        private CodOrders $codOrders,
    ) {}

    /**
     * GET. WhatsApp opens the link by itself to draw a preview, so opening it only reads. An answer is always a POST.
     *
     * @return array{status: int, page: string}
     */
    public function show(string $number, string $signature): array
    {
        return $this->link->isValid($number, $signature)
            ? ['status' => 200, 'page' => $this->page($this->orders->get($number))]
            : ['status' => 403, 'page' => 'invalid-link'];
    }

    /**
     * POST.
     *
     * @return array{status: int, page: string}
     */
    public function submit(string $number, string $signature, string $answer, DateTimeImmutable $now): array
    {
        if (! $this->link->isValid($number, $signature)) {
            return ['status' => 403, 'page' => 'invalid-link'];
        }
        $answer = Answer::tryFrom($answer);
        if ($answer === null) {
            return ['status' => 422, 'page' => 'question'];
        }

        return ['status' => 200, 'page' => $this->page($this->codOrders->answer($number, $answer, $now))];
    }

    private function page(Order $order): string
    {
        return match (true) {
            $order->canBeAnswered() => 'question',
            $order->status === OrderStatus::Cancelled => 'cancelled',
            $order->status === OrderStatus::Shipped => 'shipped',
            default => 'confirmed',
        };
    }
}
