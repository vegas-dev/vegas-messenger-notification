<?php

namespace Vegas\MessengerNotification\Tests;

use InvalidArgumentException;
use Vegas\MessengerNotification\Messages\MessengerMessage;
use Vegas\MessengerNotification\MessengerNotifier;
use Vegas\MessengerNotification\MessengerTransportResolver;
use Vegas\MessengerNotification\Transports\MaxDirectTransport;
use Vegas\MessengerNotification\Transports\NullTransport;
use Vegas\MessengerNotification\Transports\TelegramDirectTransport;

class MessengerTransportResolverTest extends TestCase
{
	public function test_rejects_removed_driver(): void
	{
		config(['messenger.channels.telegram.driver' => 'vegas-services']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unsupported telegram notification driver: vegas-services');

		app(MessengerTransportResolver::class)->resolve('telegram');
	}

	public function test_direct_driver_resolves_each_channel(): void
	{
		config([
			'messenger.channels.telegram.driver' => 'direct',
			'messenger.channels.max.driver' => 'direct',
		]);

		$resolver = app(MessengerTransportResolver::class);

		$this->assertInstanceOf(TelegramDirectTransport::class, $resolver->resolve('telegram'));
		$this->assertInstanceOf(MaxDirectTransport::class, $resolver->resolve('max'));
	}

	public function test_off_driver_disables_channel(): void
	{
		config(['messenger.channels.max.driver' => 'off']);

		$resolver = app(MessengerTransportResolver::class);

		$this->assertTrue($resolver->isDisabled('max'));
		$this->assertInstanceOf(NullTransport::class, $resolver->resolve('max'));
	}

	public function test_empty_driver_disables_channel()
	{
		config(['messenger.channels.telegram.driver' => '']);

		$resolver = app(MessengerTransportResolver::class);

		$this->assertTrue($resolver->isDisabled('telegram'));
		$this->assertInstanceOf(NullTransport::class, $resolver->resolve('telegram'));
	}

	public function test_missing_driver_disables_channel()
	{
		config(['messenger.channels.telegram.driver' => null]);

		$resolver = app(MessengerTransportResolver::class);

		$this->assertTrue($resolver->isDisabled('telegram'));
		$this->assertInstanceOf(NullTransport::class, $resolver->resolve('telegram'));
	}

	public function test_notifier_skips_channel_with_empty_driver()
	{
		config(['messenger.channels.telegram.driver' => '']);

		$result = app(MessengerNotifier::class)->send(
			MessengerMessage::create('Disabled channel'),
			['telegram']
		);

		$this->assertSame([], $result);
	}
}
