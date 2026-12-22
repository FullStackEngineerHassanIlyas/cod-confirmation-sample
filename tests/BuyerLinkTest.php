<?php

declare(strict_types=1);

namespace CodConfirmation\Tests;

use CodConfirmation\ConfirmationLink;
use CodConfirmation\ConfirmationPage;
use CodConfirmation\OrderStatus;
use CodConfirmation\WhatsAppRequest;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BuyerLinkTest extends TestCase
{
    use OrderFixtures;

    public function test_the_buyer_opens_the_link_from_the_whatsapp_message_and_confirms(): void
    {
        $url = (string) (new WhatsAppRequest('Example Store', $this->link()))->urlFor($this->place());
        self::assertStringStartsWith('https://wa.me/923000000000?text=', $url);
        $message = rawurldecode($url);
        self::assertStringContainsString('Example Store', $message);
        self::assertStringContainsString('A-1001 (PKR 1,250)', $message);

        self::assertSame(1, preg_match('#https://shop\.example/confirm\?(\S+)$#', $message, $link));
        parse_str($link[1], $query);

        // WhatsApp fetches the link for its preview. That must not answer for the buyer.
        self::assertSame(['status' => 200, 'page' => 'question'], $this->page()->show($query['order'], $query['signature']));
        self::assertNull($this->orders->get('A-1001')->confirmation);

        self::assertSame(['status' => 200, 'page' => 'confirmed'], $this->page()->submit($query['order'], $query['signature'], 'yes', $this->now()));
        self::assertSame(OrderStatus::Shipped, $this->codOrders()->ship('A-1001')->status);
        self::assertSame('shipped', $this->page()->show($query['order'], $query['signature'])['page']);
    }

    public function test_the_buyer_cancels_on_the_link(): void
    {
        $order = $this->place();

        self::assertSame(['status' => 200, 'page' => 'cancelled'], $this->page()->submit('A-1001', $this->signature($order->number), 'no', $this->now()));
        self::assertSame(OrderStatus::Cancelled, $this->orders->get('A-1001')->status);
    }

    public function test_a_signature_opens_only_its_own_order_and_only_with_our_key(): void
    {
        $this->place('A-1001');
        $this->place('A-1002');
        $foreignKey = $this->signature('A-1002', $this->link('somebody-else-somebody-else-somebody-else'));

        foreach ([$this->signature('A-1001'), $foreignKey, ''] as $signature) {
            self::assertSame(403, $this->page()->show('A-1002', $signature)['status']);
            self::assertSame(403, $this->page()->submit('A-1002', $signature, 'no', $this->now())['status']);
        }
        self::assertTrue($this->orders->get('A-1002')->canBeAnswered());
    }

    public function test_anything_but_yes_or_no_is_not_an_answer(): void
    {
        $this->place();

        self::assertSame(422, $this->page()->submit('A-1001', $this->signature('A-1001'), 'maybe', $this->now())['status']);
        self::assertTrue($this->orders->get('A-1001')->canBeAnswered());
    }

    public function test_a_short_signing_key_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ConfirmationLink('https://shop.example/confirm', 'short');
    }

    public function test_there_is_no_message_for_an_order_that_does_not_wait_or_a_number_that_cannot_be_reached(): void
    {
        $request = new WhatsAppRequest('Example Store', $this->link());

        self::assertNull($request->urlFor($this->place('PAID', cashOnDelivery: false, paid: true)));
        self::assertNull($request->urlFor($this->place('LANDLINE', phone: '042 00000000')));
    }

    #[DataProvider('phoneNumbers')]
    public function test_it_reads_a_pakistani_number_in_any_usual_form_and_never_guesses_a_country(string $typed, string $country, ?string $expected): void
    {
        self::assertSame($expected, WhatsAppRequest::number($typed, $country));
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function phoneNumbers(): iterable
    {
        yield 'local' => ['0300-0000000', 'PK', '+923000000000'];
        yield 'without the zero' => ['300 0000000', 'PK', '+923000000000'];
        yield 'international' => ['+92 300 0000000', 'PK', '+923000000000'];
        yield 'plus and zero' => ['+92 (0)300 0000000', 'PK', '+923000000000'];
        yield 'double zero' => ['0092 300 0000000', 'PK', '+923000000000'];
        yield 'one digit too many' => ['0300 00000000', 'PK', null];
        yield 'landline' => ['042 00000000', 'PK', null];
        yield 'abroad, international' => ['+44 7700 900123', 'GB', '+447700900123'];
        yield 'abroad, local' => ['07700 900123', 'GB', null];
        yield 'Pakistani local number, delivered abroad' => ['0300 0000000', 'AE', null];
    }

    private function page(): ConfirmationPage
    {
        return new ConfirmationPage($this->link(), $this->orders, $this->codOrders());
    }

    private function signature(string $number, ?ConfirmationLink $link = null): string
    {
        $order = $this->orders->get($number);
        parse_str((string) parse_url(($link ?? $this->link())->for($order), PHP_URL_QUERY), $query);

        return $query['signature'];
    }
}
