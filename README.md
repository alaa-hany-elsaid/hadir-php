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

مكتبة رسمية لواجهة حاضر البرمجية (الإصدار الأول): التجارة (متجرك أو نظامك الخاص) والمراسلة (الأتمتة). توقّع كل استدعاء،
وتعيد محاولة عمليات الكتابة بأمان بقيمة `Idempotency-Key` نفسها، وتتحقق من الإشعارات الراجعة والأحداث التي يرسلها حاضر.

- التوثيق بالعربية: <https://hadir.chat/ar/developers>
- كل رموز الأخطاء وطريقة حلها: <https://hadir.chat/ar/developers/errors>

## License

MIT
