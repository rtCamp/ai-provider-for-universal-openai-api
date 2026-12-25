<?php
/**
 * Provider availability for OpenAI compatible provider.
 *
 * @since 1.0.0
 * @package rtCamp\AIProviderUniversalOpenAI
 */

declare( strict_types=1 );

namespace rtCamp\AIProviderUniversalOpenAI\Provider;

use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;

/**
 * Class OpenAiCompatibleProviderAvailability.
 */
class OpenAiCompatibleProviderAvailability implements ProviderAvailabilityInterface {

	/**
	 * {@inheritDoc}
	 */
	public function isConfigured(): bool {
		if ( ! class_exists( \WordPress\AiClient\AiClient::class ) ) {
			return false;
		}

		$registry = \WordPress\AiClient\AiClient::defaultRegistry();

		if ( ! $registry->hasProvider( 'openai_compatible' ) ) {
			return false;
		}

		$auth = $registry->getProviderRequestAuthentication( 'openai_compatible' );
		if ( null === $auth ) {
			return false;
		}

		if ( $auth instanceof ApiKeyRequestAuthentication ) {
			return '' !== $auth->getApiKey() || self::is_local_endpoint( OpenAiCompatibleProvider::url() );
		}

		return true;
	}

	/**
	 * Checks whether a URL's host is local by name or IP, without a DNS lookup.
	 *
	 * @since 1.2.5
	 *
	 * @param string $url URL to check.
	 * @return bool True for loopback, private, reserved and CGNAT IPs and local host names.
	 */
	private static function is_local_endpoint( string $url ): bool {
		$host = rtrim( strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) ), '.' );
		if ( '' === $host ) {
			return false;
		}

		// Check IPv4-mapped IPv6 (::ffff:a.b.c.d) by its IPv4 address.
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = (string) inet_pton( $host );
			if ( 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
				$host = (string) inet_ntop( substr( $packed, 12 ) );
			}
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE )
				|| ( ip2long( $host ) & 0xFFC00000 ) === 0x64400000; // 100.64.0.0/10 (CGNAT, e.g. Tailscale).
		}

		// Single-label names: localhost and Docker Compose services such as "ollama".
		if ( false === strpos( $host, '.' ) ) {
			return true;
		}

		foreach ( [ '.localhost', '.local', '.internal', '.lan', '.home.arpa' ] as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}

		return false;
	}
}
