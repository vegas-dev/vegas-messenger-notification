<?php

namespace Vegas\MessengerNotification\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use RuntimeException;
use Vegas\MessengerNotification\MessengerTransportResolver;
use Vegas\MessengerNotification\Support\MaxProxyClient;
use Vegas\MessengerNotification\Support\ProxyConnection;
use Vegas\MessengerNotification\Transports\VegasProxyTransport;

class VegasProxyTransportTest extends TestCase
{
	public function test_the_driver_uses_the_services_address_and_honors_an_explicit_override()
	{
		config([
			'messenger.channels.telegram.driver' => 'vegas-proxy',
			'messenger.channels.telegram.vegas_token' => 'services-key',
			'messenger.channels.max.vegas_token' => 'services-key',
		]);

		$this->assertInstanceOf(VegasProxyTransport::class, app(MessengerTransportResolver::class)->resolve('telegram'));
		$this->assertSame('https://services.vegas-dev.com/api/v1/telegram/bot', (new ProxyConnection('telegram', 'event'))->baseUrl());
		config(['messenger.channels.max.base_url' => 'https://proxy.example.test/max/']);
		$this->assertSame('https://proxy.example.test/max', (new ProxyConnection('max', 'event'))->baseUrl());
	}

	public function test_proxy_requires_its_own_channel_token(): void
	{
		config([
			'messenger.channels.telegram.vegas_token' => null,
			'messenger.channels.telegram.token' => 'direct-bot-token',
			'messenger.channels.max.vegas_token' => 'max-services-key',
		]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('TELEGRAM_VEGAS_TOKEN is not configured.');

		new ProxyConnection('telegram', 'event');
	}

	public function test_max_uses_chat_id_and_passes_idempotency_only_to_the_send_endpoint()
	{
		config(['messenger.channels.max.vegas_token' => 'max-services-key']);
		$history = [];
		$proxy = new class('max', 'event') extends ProxyConnection
		{
			public $client;

			public function http(): \GuzzleHttp\Client
			{
				return $this->client ?: parent::http();
			}
		};
		$proxy->client = $proxy->http();
		$handler = $proxy->client->getConfig('handler');
		$handler->setHandler(new MockHandler([
			new Response(200, [], '{"url":"https://upload.example.test/file"}'),
			new Response(200, [], '{"token":"file-token"}'),
			new Response(200, [], '{"message":{"body":{"mid":"message-12"}}}'),
		]));
		$handler->push(Middleware::history($history));
		$client = new MaxProxyClient($proxy, '123456');
		$attachment = $client->uploadAttachmentFile('file', __FILE__, 'sample.txt', 'text/plain');
		$result = $client->sendMessage('Test', '123456', ['attachments' => [$attachment]]);

		$this->assertSame('message-12', $result['message']['body']['mid']);
		$this->assertFalse($history[0]['request']->hasHeader('Idempotency-Key'));
		$this->assertSame('https://upload.example.test/file', (string) $history[1]['request']->getUri());
		$this->assertFalse($history[1]['request']->hasHeader('Authorization'));
		$this->assertSame('chat_id=123456', $history[2]['request']->getUri()->getQuery());
		$this->assertSame(hash('sha256', 'event'), $history[2]['request']->getHeaderLine('Idempotency-Key'));
	}
}
