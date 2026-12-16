# CakePHP LINE Messaging

Build and send [LINE Flex Messages](https://developers.line.biz/en/docs/messaging-api/using-flex-messages/) from CakePHP 5.

- **`FlexBuilder`**: fluent builder for bubbles and carousels, with helpers for title cards, key/value rows, buttons and notices (no CakePHP dependency).
- **`FlexMessage`**: send now, or queue for delivery in batches (merged into carousels to save push quota).
- **Templates**: keep messages in `templates/linemessage/`, with a `$this->Line->url()` helper for absolute links.
- **`LineApiClient`**: push, profiles, message content download, rich menus and LIFF id-token verification.
- **Reliable queue**: per-batch delivery tracking and LINE retry keys, so failures do not cause duplicate sends.

Requires PHP 8.2+ and CakePHP 5. No LINE SDK needed; everything goes through Cake's HTTP client and .

## Installation

```bash
composer require simonopsomer/cakephp-line-messaging
bin/cake plugin load LineMessaging
bin/cake migrations migrate -p LineMessaging     # only needed for queue(); requires cakephp/migrations
```

Set the token, either as an environment variable or in `config/app_local.php`:

```php
'LineMessaging' => [
    'channelAccessToken' => env('LINE_CHANNEL_ACCESS_TOKEN'),
    'loginChannelId' => env('LINE_LOGIN_CHANNEL_ID'),   // only for verifyIdToken()
],
```

The legacy `Line.channelAccessToken` key is still read as a fallback. See `config/line_flex.php` for all options.

## Sending a message

### 1. With a template

```php
use LineMessaging\Message\FlexMessage;

(new FlexMessage($groupId))
    ->setAltText('Employee absence')
    ->setTemplate('absence')                 // templates/linemessage/absence.php
    ->setData(['employee' => $employee, 'absence' => $absence])
    ->send();                                // or ->queue()
```

```php
<?php
// templates/linemessage/absence.php
$builder = $this->Line->builder(['headerColor' => '#810B1E']);

$builder->addBubble()
    ->addHeader([
        $builder->text($employee->nickname . ' on leave', 'lg', null, 'bold'),
        $builder->text($employee->position->name, 'sm', '#ffffff'),
    ])
    ->addBodyText($absence->period, weight: 'bold')
    ->addFooter([
        $builder->uriButton('Open', $this->Line->url(['controller' => 'Absences', 'action' => 'view', $absence->id])),
    ])
    ->applyColorScheme('attention');

echo $builder->toJson();    // a single bubble, or a carousel when you added several
```

Templates are looked up in your app first. Built-in ones (`default`, `default_error`) are used as a fallback, and
you can override them by creating a file with the same name in your app. Use `Plugin.name` to pick another
plugin's template. `setLocale('th')` renders the template in another locale and restores the old one afterwards.

### 2. With a message class (no template)

```php
namespace App\Message;

use LineMessaging\Builder\FlexBuilder;
use LineMessaging\Message\FlexMessage;

class AbsenceMessage extends FlexMessage
{
    public function __construct(string $to, Employee $employee, Absence $absence)
    {
        parent::__construct($to);

        $b = new FlexBuilder(['headerColor' => '#810B1E']);
        $b->addBubble()
            ->addHeader([$b->text($employee->nickname . ' on leave', 'lg', '#ffffff', 'bold')])
            ->addBodyText($absence->period);

        $this->setAltText('Employee absence')->setContents($b);
    }
}

(new AbsenceMessage($groupId, $employee, $absence))->queue();
```

### 3. Plain text

```php
(new FlexMessage($userId))->sendTextMessage('Hello');
(new FlexMessage($userId))->sendQuotedTextMessage($quoteToken, 'Replying to you');
```

## Layout helpers

Shortcuts for patterns that come up in most messages. They all work on the current bubble.

| Method | Does |
| --- | --- |
| `addTitleCard($title, $subtitle = null, $scheme = null)` | Header with title, optional subtitle and a colour scheme (`error`, `warning`, `info`, `success`, `attention`, `basic`) |
| `addKeyValue($label, $value)` / `keyValue(...)` | One row: label on the left, value on the right (`keyValue` returns the component for use inside your own `box()`) |
| `addKeyValues([...])` | Several rows at once: `['Qty' => '10 kg']` or `[['Item', 'A'], ['Item', 'B']]`; rows with a `null` value are skipped |
| `addButtons([...])` | Stacked footer buttons; first is primary, the rest secondary unless you set `style` |
| `addNotice($text, $scheme = 'warning')` | Coloured callout line in the body |

An invoice message that took about 25 lines as hand-built boxes:

```php
$b = $this->Line->builder();

$b->addBubble()
    ->addTitleCard('Invoice', $invoice->period)
    ->addKeyValues([
        'Quantity' => Number::format($invoice->quantity) . ' kg',
        'Noodle' => Number::format($invoice->cost) . ' THB',
    ])
    ->addSeparator('lg')
    ->addKeyValue($invoice->summary < 0 ? 'To receive' : 'To pay', Number::format($invoice->summary) . ' THB', valueWeight: 'bold')
    ->addButtons([
        ['label' => 'Details', 'uri' => $this->Line->url(['controller' => 'Invoices', 'action' => 'view', $invoice->id])],
    ]);

echo $b->toJson();
```

A notification with a callout and several actions:

```php
$b->addBubble()
    ->addTitleCard('Transfer slip', $slip['statusLabel'], 'attention')
    ->addKeyValues(['Sender' => $slip['senderName'], 'Amount' => $slip['amount'] . ' THB'])
    ->addNotice('FYI only, no action needed', 'success')
    ->addButtons([
        ['label' => 'Approve', 'uri' => $approveUrl],
        ['label' => 'View', 'uri' => $viewUrl],
    ]);
```

Default label and value colours come from the `labelColor` / `valueColor` builder options.

## Queueing

`->queue()` stores the message. Queued messages for the same recipient are delivered together, up to 12 bubbles
per carousel, so ten small notifications cost one push instead of ten.

Delivery runs in one of two ways:

- **With [dereuromark/cakephp-queue](https://github.com/dereuromark/cakephp-queue)**: a `LineMessaging.SendQueuedLineMessages`
  job is scheduled automatically (after `LineMessaging.queue.delay`, default `+10 minutes`). Keep your normal
  `bin/cake queue run` cron.
- **Without it**: run `bin/cake line_flex send_queued` from cron every ten minutes.

Behaviour worth knowing:

- Rows are marked as sent per delivered batch. A failure halfway leaves only the undelivered batches waiting.
- Each batch carries an `X-Line-Retry-Key` derived from its row ids, so retrying a batch whose response got lost is
  safe. LINE answers `409`, which counts as success.
- After a failed batch, later messages for that recipient wait, so order is kept. Other recipients are unaffected.
- Delivered rows older than `LineMessaging.queue.keepSentDays` (30) are deleted by the job / command.

## LINE API client

```php
use LineMessaging\Client\LineApiClient;

$line = LineApiClient::fromConfig();       // or inject it: the plugin registers it in the DI container

$line->getProfile($userId);
$line->downloadMessageContentWithMetadata($messageId);
$line->createRichMenu($payload);
$line->uploadRichMenuImage($richMenuId, $path, 'image/png');
$line->linkRichMenuToUsers($richMenuId, $userIds);     // batches of 500
$line->verifyIdToken($liffIdToken);
$line->getLastError();                     // reason for the last false/null result
```

In tests, use Cake's `Client::addMockResponse()`, or implement `LineClientInterface` and pass it to
`new FlexMessage($to, $fakeClient)`.

## Development

```bash
composer install
composer test
composer cs-check
```

The tests for the builder, payload helpers and API client need no database. Tests for `MessageQueue` and template
rendering need a CakePHP test app (a `tests/bootstrap.php` with a datasource); they are not included yet.

## License

MIT
