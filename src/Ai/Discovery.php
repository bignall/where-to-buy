<?php
/**
 * Tells the Anthropic SDK's HTTP discovery to use WordPress for requests and nyholm/psr7 for
 * messages. The SDK looks these up when a client is made, before it reads its options.
 *
 * @package WhereToBuy
 */

declare(strict_types=1);

namespace WhereToBuy\Ai;

use WhereToBuy\Vendor\Http\Discovery\ClassDiscovery;
use WhereToBuy\Vendor\Http\Discovery\Strategy\DiscoveryStrategy;
use WhereToBuy\Vendor\Nyholm\Psr7\Factory\Psr17Factory;
use WhereToBuy\Vendor\Psr\Http\Client\ClientInterface;
use WhereToBuy\Vendor\Psr\Http\Message\RequestFactoryInterface;
use WhereToBuy\Vendor\Psr\Http\Message\ResponseFactoryInterface;
use WhereToBuy\Vendor\Psr\Http\Message\ServerRequestFactoryInterface;
use WhereToBuy\Vendor\Psr\Http\Message\StreamFactoryInterface;
use WhereToBuy\Vendor\Psr\Http\Message\UploadedFileFactoryInterface;
use WhereToBuy\Vendor\Psr\Http\Message\UriFactoryInterface;

final class Discovery implements DiscoveryStrategy {

	private static bool $registered = false;

	public static function register(): void {
		if ( ! self::$registered ) {
			ClassDiscovery::prependStrategy( self::class );
			self::$registered = true;
		}
	}

	/**
	 * @param string $type Interface being looked for.
	 * @return list<array{class: class-string, condition: class-string}>
	 */
	public static function getCandidates( $type ) {
		if ( ClientInterface::class === $type ) {
			return array(
				array(
					'class'     => WpHttpClient::class,
					'condition' => WpHttpClient::class,
				),
			);
		}
		$factories = array( RequestFactoryInterface::class, ResponseFactoryInterface::class, StreamFactoryInterface::class, UriFactoryInterface::class, ServerRequestFactoryInterface::class, UploadedFileFactoryInterface::class );
		if ( in_array( $type, $factories, true ) ) {
			return array(
				array(
					'class'     => Psr17Factory::class,
					'condition' => Psr17Factory::class,
				),
			);
		}
		return array();
	}
}
