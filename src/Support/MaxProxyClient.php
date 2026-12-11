<?php

namespace Vegas\MessengerNotification\Support;

use Throwable;
use Vegas\MaxNotificationChannel\MaxBotClient;

class MaxProxyClient extends MaxBotClient
{
	public function __construct(ProxyConnection $proxy, string $defaultChatId)
	{
		parent::__construct($proxy->token(), $proxy->baseUrl(), $defaultChatId);
		$this->client = $proxy->http();
	}

	protected function resolveRecipientQuery($chatId): array
	{
		return ['chat_id' => $chatId];
	}

	public function reportAttachmentFailure(string $chatId, string $text): void
	{
		try {
			$this->client->request('POST', $this->baseUrl.'/attachment-failure', [
				'headers' => ['Authorization' => $this->token],
				'json' => ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4000)],
				'timeout' => 5,
			]);
		} catch (Throwable $exception) {
			// The original attachment failure is reported by the notification channel.
		}
	}
}
