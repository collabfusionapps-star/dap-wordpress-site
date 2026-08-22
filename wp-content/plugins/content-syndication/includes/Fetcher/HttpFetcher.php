<?php
/**
 * HTTP fetcher with retry and SSRF protection.
 *
 * @package ContentSyndication\Fetcher
 */

namespace ContentSyndication\Fetcher;

use ContentSyndication\Contracts\FetcherInterface;
use ContentSyndication\Exceptions\FetchException;

defined( 'ABSPATH' ) || exit;

/**
 * Class HttpFetcher
 *
 * Fetches content from external APIs via wp_remote_get/wp_remote_post.
 * Includes retry with exponential backoff and SSRF protection.
 *
 * @since 1.0.0
 */
class HttpFetcher implements FetcherInterface {

	/**
	 * Default request timeout in seconds.
	 *
	 * @var int
	 */
	private int $default_timeout;

	/**
	 * Maximum retry attempts.
	 *
	 * @var int
	 */
	private int $max_retries;

	/**
	 * Private IP ranges to block (SSRF protection).
	 *
	 * @var array<string, string>
	 */
	private const BLOCKED_RANGES = array(
		'127.0.0.0/8',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'169.254.0.0/16',
		'::1/128',
		'fc00::/7',
		'fe80::/10',
	);

	/**
	 * Constructor.
	 *
	 * @param int $default_timeout Default timeout in seconds.
	 * @param int $max_retries     Max retry attempts.
	 */
	public function __construct( int $default_timeout = 30, int $max_retries = 3 ) {
		$this->default_timeout = $default_timeout;
		$this->max_retries     = $max_retries;
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch( string $url, array $headers = array(), array $body = array() ): string {
		$this->validate_url( $url );

		$args = $this->build_args( $headers, $body, $this->default_timeout );

		$attempts = 0;
		$max      = $this->max_retries + 1;

		while ( $attempts < $max ) {
			++$attempts;

			$response = empty( $body )
				? wp_remote_get( $url, $args )
				: wp_remote_post( $url, $args );

			if ( is_wp_error( $response ) ) {
				if ( $attempts < $max ) {
					$this->backoff( $attempts );
					continue;
				}
				throw new FetchException(
					esc_html( $response->get_error_message() ),
					(int) $response->get_error_code()
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body_raw    = wp_remote_retrieve_body( $response );

			if ( $status_code >= 200 && $status_code < 300 ) {
				return $body_raw;
			}

			// Retry on 5xx or 429 (rate limit).
			if ( $status_code >= 500 || 429 === $status_code ) {
				if ( $attempts < $max ) {
					$this->backoff( $attempts, $status_code );
					continue;
				}
			}

			// 4xx (except 429) are not retried.
			throw new FetchException(
				sprintf(
					/* translators: 1: HTTP status code, 2: URL */
					__( 'HTTP %1$d fetching %2$s', 'content-syndication' ),
					$status_code,
					$url
				),
				$status_code,
				null,
				$status_code
			);
		}

		throw new FetchException(
			sprintf(
				/* translators: 1: URL */
				__( 'Exhausted retries fetching %s', 'content-syndication' ),
				$url
			)
		);
	}

	/**
	 * Validate URL against blocked private ranges (SSRF protection).
	 *
	 * Resolves both IPv4 (A) and IPv6 (AAAA) records to prevent
	 * private IP bypass via IPv6-only hostnames.
	 *
	 * @param string $url URL to validate.
	 *
	 * @return void
	 *
	 * @throws FetchException If URL resolves to a private IP.
	 */
	public function validate_url( string $url ): void {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! $host ) {
			throw new FetchException( __( 'Invalid URL: no host found.', 'content-syndication' ) );
		}

		$ips = $this->resolve_ips( $host );

		if ( empty( $ips ) ) {
			return;
		}

		foreach ( $ips as $ip ) {
			$this->check_blocked_ip( $ip, $url );
		}
	}

	/**
	 * Resolve all IP addresses (IPv4 and IPv6) for a hostname.
	 *
	 * Uses gethostbyname for IPv4 and dns_get_record for IPv6
	 * to cover dual-stack resolutions.
	 *
	 * @param string $host Hostname to resolve.
	 *
	 * @return string[] List of IP addresses.
	 */
	private function resolve_ips( string $host ): array {
		$ips = array();

		// Already an IP literal — validate directly.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		// IPv4 resolution.
		$v4 = gethostbyname( $host );
		if ( $v4 !== $host ) {
			$ips[] = $v4;
		}

		// IPv6 resolution (AAAA records).
		$records = dns_get_record( $host, DNS_AAAA );
		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( ! empty( $record['ipv6'] ) && filter_var( $record['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		return $ips;
	}

	/**
	 * Check if an IP falls in a blocked range.
	 *
	 * @param string $ip  IP address.
	 * @param string $url Original URL for error message.
	 *
	 * @return void
	 *
	 * @throws FetchException If IP is private.
	 */
	private function check_blocked_ip( string $ip, string $url ): void {
		foreach ( self::BLOCKED_RANGES as $range ) {
			if ( $this->ip_in_range( $ip, $range ) ) {
				throw new FetchException(
					sprintf(
						/* translators: 1: URL, 2: IP range */
						__( 'SSRF blocked: %1$s resolves to private range %2$s.', 'content-syndication' ),
						$url,
						$range
					)
				);
			}
		}
	}

	/**
	 * Check if an IPv4 is in a CIDR range.
	 *
	 * @param string $ip    IP address.
	 * @param string $range CIDR notation range.
	 *
	 * @return bool
	 */
	private function ip_in_range( string $ip, string $range ): bool {
		if ( ! str_contains( $range, '/' ) ) {
			return $ip === $range;
		}

		list( $subnet, $bits ) = explode( '/', $range, 2 );
		$bits = (int) $bits;

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			// IPv6 range check (simplified: compare first $bits bits).
			return $this->ipv6_in_range( $ip, $subnet, $bits );
		}

		$ip_long    = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		$mask       = -1 << ( 32 - $bits );

		if ( false === $ip_long || false === $subnet_long ) {
			return false;
		}

		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}

	/**
	 * Simplified IPv6 CIDR check.
	 *
	 * @param string $ip     IPv6 address.
	 * @param string $subnet Subnet address.
	 * @param int    $bits   Prefix length.
	 *
	 * @return bool
	 */
	private function ipv6_in_range( string $ip, string $subnet, int $bits ): bool {
		$ip_bin    = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );

		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}

		$full_bytes = intdiv( $bits, 8 );
		$extra_bits = $bits % 8;

		for ( $i = 0; $i < $full_bytes; $i++ ) {
			if ( $ip_bin[ $i ] !== $subnet_bin[ $i ] ) {
				return false;
			}
		}

		if ( $extra_bits > 0 ) {
			$mask  = 0xff << ( 8 - $extra_bits );
			$ip_byte   = ord( $ip_bin[ $full_bytes ] ?? "\x00" );
			$sub_byte  = ord( $subnet_bin[ $full_bytes ] ?? "\x00" );

			return ( $ip_byte & $mask ) === ( $sub_byte & $mask );
		}

		return true;
	}

	/**
	 * Build request args array.
	 *
	 * @param array $headers  HTTP headers.
	 * @param array $body     POST body.
	 * @param int   $timeout  Request timeout.
	 *
	 * @return array
	 */
	private function build_args( array $headers, array $body, int $timeout ): array {
		$args = array(
			'timeout'             => $timeout,
			'redirection'         => 5,
			'httpversion'         => '1.1',
			'blocking'            => true,
			'limit_response_size' => 10 * MB_IN_BYTES,
			'headers'             => array_merge(
				array(
					'User-Agent' => 'ContentSyndication/1.0 (WordPress/' . get_bloginfo( 'version' ) . ')',
				),
				$headers
			),
		);

		if ( ! empty( $body ) ) {
			$args['body'] = $body;
		}

		return $args;
	}

	/**
	 * Exponential backoff sleep.
	 *
	 * @param int      $attempt     Current attempt number.
	 * @param int|null $status_code HTTP status code for contextual logging.
	 *
	 * @return void
	 */
	private function backoff( int $attempt, ?int $status_code = null ): void {
		$delay = min( 60, (int) ( 1000000 * pow( 2, $attempt - 1 ) * ( 0.5 + wp_rand( 0, 100 ) / 200 ) ) );
		usleep( $delay );
	}
}
