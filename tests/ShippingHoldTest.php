<?php

declare(strict_types=1);

namespace CodConfirmation\Tests;

use CodConfirmation\Answer;
use CodConfirmation\CodOrders;
use CodConfirmation\Order;
use CodConfirmation\OrderRefused;
use CodConfirmation\OrderRepository;
use CodConfirmation\OrderStatus;
use CodConfirmation\ShippingRule;
use DateTimeImmutable;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShippingHoldTest extends TestCase
{
    use OrderFixtures;

    public function test_a_cash_on_delivery_order_ships_only_after_the_buyer_says_yes(): void
    {
        $this->place();
        $this->assertCannotShip($this->codOrders(), 'Confirm this order with the buyer');

        $this->codOrders()->answer('A-1001', Answer::Yes, $this->now());
        $this->codOrders()->ship('A-1001');

        $saved = $this->orders->get('A-1001');
        self::assertSame(OrderStatus::Shipped, $saved->status);
        self::assertEquals($this->now(), $saved->confirmation?->at);
    }

    public function test_no_cancels_the_order_and_it_can_never_ship(): void
    {
        $this->place();
        $this->codOrders()->answer('A-1001', Answer::No, $this->now());

        self::assertSame(OrderStatus::Cancelled, $this->orders->get('A-1001')->status);
        $this->assertCannotShip($this->codOrders(), 'Only an open order');
    }

    public function test_only_the_first_answer_counts(): void
    {
        $this->place();
        $this->codOrders()->answer('A-1001', Answer::Yes, $this->now());
        $this->codOrders()->answer('A-1001', Answer::No, $this->now()->modify('+1 hour'));
        $this->codOrders()->answer('A-1001', Answer::Yes, $this->now()->modify('+2 hours'));

        $saved = $this->orders->get('A-1001');
        self::assertSame(OrderStatus::Pending, $saved->status);
        self::assertEquals($this->now(), $saved->confirmation?->at);
    }

    public function test_a_no_that_arrives_after_shipping_changes_nothing(): void
    {
        $this->place();
        $this->codOrders(new ShippingRule(confirmationRequired: false))->ship('A-1001');
        $this->codOrders()->answer('A-1001', Answer::No, $this->now());

        self::assertSame(OrderStatus::Shipped, $this->orders->get('A-1001')->status);
    }

    public function test_a_recorded_phone_call_releases_the_order_and_names_the_caller(): void
    {
        $this->place();
        $this->codOrders()->confirmByPhone('A-1001', 'Order desk', ' Buyer said yes ', $this->now());

        $confirmation = $this->orders->get('A-1001')->confirmation;
        self::assertSame(['Order desk', 'Buyer said yes'], [$confirmation?->calledBy, $confirmation?->note]);
        self::assertSame(OrderStatus::Shipped, $this->codOrders()->ship('A-1001')->status);
    }

    #[TestWith(['', 'Buyer said yes'])]
    #[TestWith(['Order desk', '  '])]
    public function test_a_phone_call_without_a_name_or_a_note_does_not_count(string $calledBy, string $note): void
    {
        $this->place();

        try {
            $this->codOrders()->confirmByPhone('A-1001', $calledBy, $note, $this->now());
            self::fail('The call was accepted.');
        } catch (OrderRefused) {
            $this->assertCannotShip($this->codOrders(), 'Confirm this order with the buyer');
        }
    }

    public function test_a_phone_call_cannot_revive_a_cancelled_order(): void
    {
        $this->place();
        $this->codOrders()->answer('A-1001', Answer::No, $this->now());

        $this->expectException(OrderRefused::class);
        $this->codOrders()->confirmByPhone('A-1001', 'Order desk', 'Buyer said yes', $this->now());
    }

    public function test_a_paid_order_is_not_held_and_an_unpaid_online_order_never_ships(): void
    {
        $this->place('PAID', cashOnDelivery: false, paid: true);
        $this->place('COD-PAID-EARLY', paid: true);
        $this->place('UNPAID', cashOnDelivery: false);

        self::assertSame(OrderStatus::Shipped, $this->codOrders()->ship('PAID')->status);
        self::assertSame(OrderStatus::Shipped, $this->codOrders()->ship('COD-PAID-EARLY')->status);
        $this->assertCannotShip($this->codOrders(), 'Only an open order', 'UNPAID');
    }

    public function test_switching_the_setting_off_frees_waiting_orders_at_once(): void
    {
        $this->place();
        $this->assertCannotShip($this->codOrders(), 'Confirm this order with the buyer');

        $off = new ShippingRule(confirmationRequired: false);
        self::assertSame(OrderStatus::Shipped, $this->codOrders($off)->ship('A-1001')->status);
    }

    public function test_orders_placed_before_the_rule_started_keep_moving(): void
    {
        $this->place('BEFORE', placedAt: '2026-01-10 09:59:59 UTC');
        $this->place('AFTER', placedAt: '2026-01-10 10:00:00 UTC');
        $orders = $this->codOrders(new ShippingRule(true, from: new DateTimeImmutable('2026-01-10 10:00:00 UTC')));

        self::assertSame(OrderStatus::Shipped, $orders->ship('BEFORE')->status);
        $this->assertCannotShip($orders, 'Confirm this order with the buyer', 'AFTER');
    }

    /** Two real connections to one database file: the seller acts while the buyer's answer is being saved. */
    public function test_nobody_decides_on_an_order_while_another_change_is_being_saved(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'orders');

        try {
            $buyer = new OrderRepository(new PDO('sqlite:'.$file));
            $buyer->createTable();
            $buyer->add($this->place());
            $seller = new OrderRepository(new PDO('sqlite:'.$file, options: [PDO::ATTR_TIMEOUT => 0]));

            $buyer->change('A-1001', function (Order $order) use ($seller): Order {
                try {
                    $seller->change('A-1001', fn (Order $stale): Order => self::fail('The seller read an order that was being changed.'));
                } catch (PDOException $locked) {
                    self::assertStringContainsString('locked', $locked->getMessage());
                }

                return $order->withStatus(OrderStatus::Cancelled);
            });

            $this->assertCannotShip(new CodOrders($seller, new ShippingRule(confirmationRequired: false)), 'Only an open order');
        } finally {
            unlink($file);
        }
    }

    public function test_a_refused_step_leaves_no_lock_behind(): void
    {
        $this->place();
        $this->assertCannotShip($this->codOrders(), 'Confirm this order with the buyer');
        $this->assertCannotShip($this->codOrders(), 'Confirm this order with the buyer');
    }

    private function assertCannotShip(CodOrders $orders, string $reason, string $number = 'A-1001'): void
    {
        try {
            $orders->ship($number);
        } catch (OrderRefused $refused) {
            self::assertStringContainsString($reason, $refused->getMessage());

            return;
        }
        self::fail("Order {$number} was shipped.");
    }
}
