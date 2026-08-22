<?php
/**
 * Fetcher contract.
 *
 * @package ContentSyndication\Contracts
 */

namespace ContentSyndication\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface for HTTP data fetching.
 */
interface FetcherInterface {

	/**
	 * Fetch data from a URL.
	 *
	 * @param string $url     The URL to fetch.
	 * @param array  $headers Optional HTTP headers.
	 * @param array  $body    Optional POST body (associative array).
	 *
	 * @return string Raw response body.
	 *
	 * @throws \ContentSyndication\Exceptions\FetchException On failure.
	 */
	public function fetch( string $url, array $headers = array(), array $body = array() ): string;
}
