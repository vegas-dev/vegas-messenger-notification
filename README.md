# Vegas Messenger Notification

Send Laravel notifications to Telegram and MAX. Each channel can use its own bot (`direct`), a site token from Vegas Services (`vegas-proxy`), or be disabled (`off` or empty, the default).

## Installation

```bash
composer require vegas/messenger-notification
php artisan vendor:publish --tag=messenger-config
```

## Configuration

### Vegas Services

In the site's settings in Vegas Services, enable each channel you need, issue its token and allow the destination chat. Put each token and chat ID in the application's `.env` file. Leave unused channels disabled.

```dotenv
TELEGRAM_NOTIFICATION_DRIVER=vegas-proxy
TELEGRAM_VEGAS_TOKEN=
TELEGRAM_CHANNEL_DEFAULT_ID=

MAX_NOTIFICATION_DRIVER=vegas-proxy
MAX_VEGAS_TOKEN=
MAX_CHANNEL_DEFAULT_ID=
```

The proxy supports text, buttons and documents. It sends an idempotency key with the send request and returns the messenger's response. For MAX, the client uploads the attachment before sending and reports upload failures to Services.

The package selects the channel URL under `https://services.vegas-dev.com`. Override the root with `VEGAS_SERVICES_URL` or the connection timeout with `VEGAS_SERVICES_CONNECT_TIMEOUT` (default 5 seconds). Channel overrides `TELEGRAM_BOT_API_URL` and `MAX_BOT_API_URL` take priority. For Telegram the URL must end in `/bot` so the SDK can append the token and method.

### Direct delivery

Use the bot token for each direct channel. You can also use direct delivery on one channel and the proxy on the other.

```dotenv
TELEGRAM_NOTIFICATION_DRIVER=direct
TELEGRAM_BOT_TOKEN=
TELEGRAM_CHANNEL_DEFAULT_ID=
TELEGRAM_PROXY=

MAX_NOTIFICATION_DRIVER=direct
MAX_BOT_TOKEN=
MAX_CHANNEL_DEFAULT_ID=
```

### Upgrading to 1.3

Version 1.3 removes the `vegas-services` driver. Before updating, switch affected channels to `vegas-proxy` and configure the site tokens and allowed chats shown above. The old driver name now raises an unsupported driver error.

If you published the config, compare it with [the package defaults](config/messenger.php). Keep your channel settings, add any missing `vegas_token` entries and remove `project`, `signing_key` and `timeout` from `vegas_services`. Clear cached configuration with `php artisan config:clear` after updating.

## Laravel notifications

```php
use Vegas\MessengerNotification\Channels\MaxChannel;
use Vegas\MessengerNotification\Channels\TelegramChannel;
use Vegas\MessengerNotification\Messages\MessengerMessage;

public function via($notifiable)
{
    return [TelegramChannel::class, MaxChannel::class];
}

public function toMessenger($notifiable)
{
    return MessengerMessage::create('*New order*')
        ->idempotencyKey('order-created:' . $notifiable->id)
        ->button('Open', route('orders.show', $notifiable));
}
```

## Link previews

Each notification can override link previews for both Telegram and MAX.

```php
return MessengerMessage::create($text)
    ->linkPreview(false); // true allows previews, null restores the channel default
```

Set `channels.max.link_preview` or `channels.telegram.link_preview` in `config/messenger.php` to `true`, `false`, or `null`. The message setting takes priority over the channel default. A `null` default preserves the messenger's standard behavior. Existing notifications keep their behavior until a setting is supplied.

Both drivers apply the same preview settings. Telegram document captions have no preview option. MAX applies the setting when sending a new message. Editing a message leaves any existing preview in place.

## Documents

```php
use Vegas\MessengerNotification\Messages\MessengerMessage;
use Vegas\MessengerNotification\MessengerNotifier;

app(MessengerNotifier::class)->send(
    MessengerMessage::create('Competitor prices changed.')
        ->idempotencyKey('competitor-prices:' . hash_file('sha256', $path))
        ->document($path, 'prices.xls', 'application/vnd.ms-excel')
);
```

## Diagnostics

These commands send real test notifications to the configured chats. Disabled channels are skipped.

```bash
php artisan messenger:test telegram
php artisan messenger:test max
php artisan messenger:test all
```
