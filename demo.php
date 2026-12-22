<?php

declare(strict_types=1);

// php demo.php: one made-up order from checkout to the courier.

use CodConfirmation\CodOrders;
use CodConfirmation\ConfirmationLink;
use CodConfirmation\ConfirmationPage;
use CodConfirmation\Order;
use CodConfirmation\OrderRefused;
use CodConfirmation\OrderRepository;
use CodConfirmation\ShippingRule;
use CodConfirmation\WhatsAppRequest;

require __DIR__.'/vendor/autoload.php';

$orders = new OrderRepository(new PDO('sqlite::memory:'));
$orders->createTable();
$codOrders = new CodOrders($orders, new ShippingRule(confirmationRequired: true));
$link = new ConfirmationLink('https://shop.example/confirm', bin2hex(random_bytes(32)));
$page = new ConfirmationPage($link, $orders, $codOrders);
$order = new Order('A-1001', '0300 0000000', 'PK', 'PKR 1,250', cashOnDelivery: true, placedAt: new DateTimeImmutable);
$orders->add($order);

$ship = function () use ($codOrders): string {
    try {
        return $codOrders->ship('A-1001')->status->value;
    } catch (OrderRefused $refused) {
        return 'refused: '.$refused->getMessage();
    }
};

echo '1. The seller presses Ship.       ', $ship(), PHP_EOL;
echo '2. The seller asks on WhatsApp.   ', rawurldecode((string) (new WhatsAppRequest('Example Store', $link))->urlFor($order)), PHP_EOL;

parse_str((string) parse_url($link->for($order), PHP_URL_QUERY), $query);
echo '3. WhatsApp previews the link.    page: ', $page->show($query['order'], $query['signature'])['page'], PHP_EOL;
echo '4. The buyer taps Yes.            page: ', $page->submit($query['order'], $query['signature'], 'yes', new DateTimeImmutable)['page'], PHP_EOL;
echo '5. The seller presses Ship again. ', $ship(), PHP_EOL;
