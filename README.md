# Cash on delivery: ship only after the buyer says yes

When a cash-on-delivery order is refused at the door, the seller pays for the courier and gets nothing. This code holds
such an order until the buyer confirms it. The seller opens WhatsApp with a ready-made message, the buyer opens the link
in it and answers yes or no, and only a yes lets the order ship.

It is a small, standalone version of a feature from Mercatova, a multi-store e-commerce platform built on Laravel. It
needs no framework. Every name, phone number, address and key in it is made up.

## How much of this is AI

All of the code was written by AI.

- **This sample:** the source, the tests and this README were written by Claude (Anthropic), working from the original
  feature.
- **The original feature:** also written by AI coding agents. OpenAI's Codex built the first version of the hold. Claude
  added the WhatsApp request, the buyer's link and the start date.
- **The human part:** Hassan Ilyas, who owns Mercatova, asked for the feature and set its rules: the buyer confirms before
  dispatch, the rule applies to stores in Pakistan, and each store messages its buyers from its own account.

## Run it

You need PHP 8.3 with SQLite, and Composer.

```
composer install
composer test     # 29 tests
composer demo     # one order, step by step
```

## Where things are

| File | What it does |
| --- | --- |
| `src/ShippingRule.php` | The rule: does this order wait for its buyer, and may it ship? |
| `src/CodOrders.php` | The three steps: the buyer answers, the seller records a phone call, the seller ships. |
| `src/OrderRepository.php` | Reads and saves orders. `change()` does both under one lock. |
| `src/ConfirmationLink.php` | Signs the buyer's link and checks the signature. |
| `src/ConfirmationPage.php` | What the link does on GET and on POST. |
| `src/WhatsAppRequest.php` | Writes the message and puts the phone number in international form. |
| `src/Order.php`, `Confirmation.php` | The data. Both are read-only objects. |

## Decisions worth a look

- **The hold is calculated, not stored.** There is no "on hold" status that could go out of date. If the store switches the
  setting off, its waiting orders can ship at once.
- **Every step reads the order again under a lock.** If the buyer cancels while the seller presses "Ship", one of them goes
  first and the other sees the result.
- **Opening the link changes nothing.** WhatsApp fetches links to draw a preview. If a GET could confirm an order, WhatsApp
  would confirm it before the buyer saw it. Only a POST counts as an answer.
- **The signature is the only key.** Most buyers are guests without an account. Each signature opens one order.
- **The first answer counts.** A second tap, or a tap after shipping, changes nothing.
- **Phone numbers are not guessed.** A local number becomes +92 only if it is a Pakistani mobile number and the order is
  delivered in Pakistan. For other local numbers there is no WhatsApp message, and the seller calls instead.

## Limits

- The link does not expire. It stops working as an answer once the order is confirmed, cancelled, paid or shipped.
- The app cannot see whether the seller pressed "Send" in WhatsApp.
- SQLite keeps the sample easy to run. The original uses MySQL and locks the row with `SELECT ... FOR UPDATE`.
- Left out of the sample: separate data for each store, staff permissions, stock, refunds, translations, automatic
  messages through Meta's API, typed "YES" replies, and the reminder after 24 hours.
