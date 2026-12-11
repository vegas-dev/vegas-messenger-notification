<?php

namespace Vegas\MessengerNotification\Transports;

use GuzzleHttp\Exception\RequestException;
use Illuminate\Notifications\Notification;
use RuntimeException;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Throwable;
use Vegas\MessengerNotification\Contracts\MessengerTransport;
use Vegas\MessengerNotification\Messages\MessengerMessage;
use Vegas\MessengerNotification\Support\ProxyConnection;

class VegasProxyTransport implements MessengerTransport
{
	public function send($channel, MessengerMessage $message, $notifiable, Notification $notification)
	{
		if (!config('messenger.channels.'.$channel.'.chat_id')) {
			throw new RuntimeException('A chat ID is required for the Vegas proxy.');
		}
		$key = $message->idempotencyKey ?: bin2hex(random_bytes(16));
		$proxy = new ProxyConnection($channel, $key);
		$transport = $channel === 'telegram' ? new TelegramDirectTransport($proxy) : new MaxDirectTransport($proxy);
		try {
			return $transport->send($channel, $message, $notifiable, $notification);
		} catch (Throwable $exception) {
			// SDK exceptions can contain the bot path or a temporary upload URL.
			throw $this->safeException($exception);
		}
	}

	private function safeException(Throwable $exception): RuntimeException
	{
		do {
			if ($exception instanceof TelegramResponseException) {
				return $this->responseException((int) $exception->getCode(), (int) ($exception->getResponseData()['parameters']['retry_after'] ?? 0));
			}
			if ($exception instanceof RequestException && $exception->hasResponse()) {
				$response = $exception->getResponse();
				return $this->responseException($response->getStatusCode(), (int) $response->getHeaderLine('Retry-After'));
			}
		} while ($exception = $exception->getPrevious());

		return new RuntimeException('Vegas proxy did not confirm the notification request.');
	}

	private function responseException(int $status, int $retryAfter): RuntimeException
	{
		$retry = $status === 429 && $retryAfter > 0 ? ' Retry after '.$retryAfter.' seconds.' : '';

		return new RuntimeException('Vegas proxy notification failed (HTTP '.$status.').'.$retry, $status);
	}
}
