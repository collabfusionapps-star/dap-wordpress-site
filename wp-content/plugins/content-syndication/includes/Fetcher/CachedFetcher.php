<?php
/**
 * Cached fetcher decorator.
 *
 * @package ContentSyndication\Fetcher
 */

namespace ContentSyndication\Fetcher;

use ContentSyndication\Contracts\FetcherInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Decorator that adds transient-based caching to any FetcherInterface.
 *
 * @since 1.0.0
 */
class CachedFetcher implements FetcherInterface {

	/**
	 * Inner fetcher.
	 *
	 * @var FetcherInterface
	 */
	private FetcherInterface $inner;

	/**
	 * Cache TTL in seconds.
	 *
	 * @var int
	 */
	private int $ttl;

	/**
	 * Cache group key prefix.
	 *
	 * @var string
	 */
	private string $cache_prefix;

	/**
	 * Constructor.
	 *
	 * @param FetcherInterface $inner         The actual fetcher to wrap.
	 * @param int              $ttl           Cache lifetime in seconds (default 5 minutes).
	 * @param string           $cache_prefix  Cache key prefix.
	 */
	public function __construct( FetcherInterface $inner, int $ttl = 300, string $cache_prefix = 'csynd_feed_' ) {
		$this->inner        = $inner;
		$this->ttl          = $ttl;
		$this->cache_prefix = $cache_prefix;
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch( string $url, array $headers = array(), array $body = array() ): string {
		$cache_key = $this->cache_prefix . 'url_' . md5( $url . serialize( $headers ) . serialize( $body ) );

		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$data = $this->inner->fetch( $url, $headers, $body );

		set_transient( $cache_key, $data, $this->ttl );

		return $data;
	}
}
