# Hadir Chat PHP SDK

Official PHP and Laravel SDK for the [Hadir Chat API v1](https://hadir.chat/en/developers): commerce (your own store or
system) and messaging (automation). It signs every request, retries writes safely with the same `Idempotency-Key`, and
verifies the callbacks and events Hadir sends you.

- Docs: <https://hadir.chat/en/developers> (Arabic: <https://hadir.chat/ar/developers>)
- Contract: `spec/hadir-v1.openapi.yaml` (the frozen `api-v1` contract; the methods are generated from it)

## Install

```bash
composer require hadirchat/hadirchat
```

PHP 8.1+. Laravel is optional (auto-discovered service provider and `HadirChat` facade).

## Use

```php
use HadirChat\HadirClient;

$hadir = new HadirClient(getenv('HADIR_KEY'), getenv('HADIR_SECRET'));

$hadir->commerce()->commercePing();

$hadir->commerce()->putOrder('A-1001', [
    'status' => 'processing',
    'payment' => ['method' => 'cod', 'status' => 'unpaid'],
    'customer' => ['name' => 'سارة العتيبي', 'phone' => '+966555000111'],
    'items' => [['name' => 'عطر عود ملكي 100 مل', 'quantity' => 1, 'price' => '100.00']],
], idempotencyKey: 'order-A-1001-v1');

$hadir->messaging()->sendMessage(['conversation_id' => 1842, 'text' => 'أهلًا سارة، طلبك خرج للتوصيل اليوم.']);
```

Laravel: set `HADIR_KEY` and `HADIR_SECRET` in `.env`, then `HadirChat::commerce()->getOrder('A-1001')` or inject
`HadirChat\HadirClient`.

## Automation key or signed key

```php
// An automation key («مفتاح الأتمتة», Settings → API keys): bearer only, nothing is signed.
$auto = new HadirClient(getenv('HADIR_KEY'));

// A messaging, commerce or accounting key with its signing secret: every call is signed.
$signed = new HadirClient(getenv('HADIR_KEY'), getenv('HADIR_SECRET'));
```

## Fallback send and transfer messages

```php
// When WhatsApp's 24-hour window is closed and there is no template, ask for another channel.
$hadir->messaging->sendMessage(['conversation_id' => 1842, 'text' => 'طلبك جاهز.', 'fallback' => true]);

// Bank-transfer messages read by Hadir (needs the transfer_messages permission on the key).
$page = $hadir->messaging->listTransferMessages(['limit' => 20]);
```

## Accounting

Read invoices, balances and payments from the accounting systems connected to Hadir (Odoo, ERPNext, Daftra, Qoyod, Zoho Books) with an **accounting** key, and record a payment on an invoice with a write key. **Writes work for Odoo and ERPNext only, for now.**

```php
$connections = $hadir->accounting()->listAccountingConnections()['connections'];
$odoo = array_values(array_filter($connections, fn ($c) => $c['system'] === 'odoo'))[0];
$customer = $hadir->accounting()->findAccountingCustomers($odoo['id'], ['phone' => '+966555000111'])['customers'][0];
$balance = $hadir->accounting()->getAccountingBalance($odoo['id'], $customer['id'])['balance'];

// Always pass your own idempotency key for a payment, and reuse it on a retry:
// a 503 system_unavailable means it may have been written.
$hadir->accounting()->recordAccountingPayment($odoo['id'], '881',
    ['amount_minor' => 35000, 'currency' => 'SAR', 'reference' => 'FT2612300001'], 'bank-FT2612300001');
```

A payment may be any part of the open amount: more than it is refused as `payment_refused` with `details.reason` `amount_exceeds_due` and the open amount in `details.amount_due`. The answer also carries the invoice after the payment (`status`, `amount_due`). A retry with the same key returns the first answer unchanged. Events: `after` to page on from where you stopped, or `latest` for the newest N. Odoo, Zoho Books, Qoyod and Daftra ids are digits; an ERPNext id is the document name.

Docs: <https://hadir.chat/en/developers/accounting>

## Laravel

```bash
composer require hadirchat/hadirchat
```

`.env`:

```dotenv
HADIR_KEY=hdr_test_xxxxxxxxxxxx
HADIR_SECRET=            # empty for an automation key («مفتاح الأتمتة»)
HADIR_WEBHOOK_SECRET=    # the secret that signs the callbacks and events you receive
```

```php
use HadirChat\Laravel\Hadir;

Hadir::messaging()->sendMessage(['conversation_id' => 1842, 'text' => 'أهلًا']);
```

Webhooks: one line in `routes/api.php`. The signature is checked before your controller runs; a bad one is answered 401.

```php
Route::hadirWebhook('/hadir/webhook', function (Illuminate\Http\Request $request) {
    $event = $request->attributes->get('hadir_event'); // ['id' => …, 'event' => 'order.created', 'data' => […]]
    return response()->noContent();
});
// or on your own route: ->middleware('hadir.webhook')
```

`php artisan vendor:publish --tag=hadir-config` copies `config/hadir.php` (base URL, retries).

## Errors

Refusals throw `HadirChat\HadirException`. Branch on `$e->errorCode` (`validation_failed`, `outside_window`,
`template_daily_cap`, …); `$e->details`, `$e->messageAr`, `$e->messageEn`, `$e->retryAfter` carry the rest. Every code is
listed at <https://hadir.chat/en/developers/errors>.

## Retries

Writes always carry an `Idempotency-Key` (yours, or one per call). Network errors, `409`, `429` and `5xx` are retried up to
3 times (`max_retries`), with growing waits and `Retry-After`, signed again each time with the same key, so nothing runs
twice.

## Webhooks

```php
use HadirChat\Webhook;

$event = Webhook::constructEvent(
    $request->getContent(),                       // the raw body, before any JSON parsing
    $request->header('X-Hadir-Timestamp'),
    $request->header('X-Hadir-Signature'),
    config('hadir.webhook_secret'),
);
// Drop repeats by $request->header('X-Hadir-Delivery').
```

## بالعربية

مكتبة رسمية لواجهة حاضر البرمجية (الإصدار الأول): التجارة (متجرك أو نظامك الخاص) والمراسلة (الأتمتة) والمحاسبة (الفواتير والأرصدة والدفعات؛ الكتابة حاليًا في Odoo وERPNext فقط). توقّع كل استدعاء،
وتعيد محاولة عمليات الكتابة بأمان بقيمة `Idempotency-Key` نفسها، وتتحقق من الإشعارات الراجعة والأحداث التي يرسلها حاضر.

- التوثيق بالعربية: <https://hadir.chat/ar/developers>
- كل رموز الأخطاء وطريقة حلها: <https://hadir.chat/ar/developers/errors>

## License

MIT
