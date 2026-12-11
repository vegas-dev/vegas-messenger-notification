<?php

namespace Vegas\MessengerNotification\Support;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

class ProxyConnection
{
	private $channel;
	private $token;
	private $baseUrl;
	private $idempotencyKey;

	public function __construct(string $channel, string $idempotencyKey)
	{
		$this->channel = $channel;
		$this->idempotencyKey = hash('sha256', $idempotencyKey);
		$this->token = (string) config('messenger.channels.'.$channel.'.vegas_token');
		if ($this->token === '') {
			throw new RuntimeException(strtoupper($channel).'_VEGAS_TOKEN is not configured.');
		}
		$services = rtrim((string) (config('messenger.vegas_services.url') ?: 'https://services.vegas-dev.com'), '/');
		$this->baseUrl = rtrim((string) (config('messenger.channels.'.$channel.'.base_url') ?: $services.'/api/v1/'.($channel === 'telegram' ? 'telegram/bot' : 'max')), '/');
	}

	public function token(): string
	{
		return $this->token;
	}

	public function baseUrl(): string
	{
		return $this->baseUrl;
	}

	public function http(): Client
	{
		$stack = HandlerStack::create();
		$stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
			$url = (string) $request->getUri()->withQuery('');
			$isSend = $this->channel === 'telegram'
				? strpos($url, $this->baseUrl.$this->token.'/') === 0
				: $url === $this->baseUrl.'/messages';

			return $isSend ? $request->withHeader('Idempotency-Key', $this->idempotencyKey) : $request;
		}));

		return new Client([
			'handler' => $stack,
			'connect_timeout' => (int) config('messenger.vegas_services.connect_timeout', 5),
			'timeout' => 60,
			'allow_redirects' => false,
			'proxy' => null,
		]);
	}
}
