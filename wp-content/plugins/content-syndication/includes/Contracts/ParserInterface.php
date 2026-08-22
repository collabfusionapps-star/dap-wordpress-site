<?php
/**
 * Parser contract.
 *
 * @package ContentSyndication\Contracts
 */

namespace ContentSyndication\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface for parsing fetched data into WordPress post arrays.
 */
interface ParserInterface {

	/**
	 * Parse raw response data into an array of post data.
	 *
	 * Each item should contain: post_title, post_content, post_date, and optional
	 * meta_input, tax_input, featured_image_url.
	 *
	 * @param string $raw           Raw response body.
	 * @param array  $field_mapping Field mapping configuration (JSON-decoded).
	 *
	 * @return array<int, array> List of post data arrays.
	 *
	 * @throws \ContentSyndication\Exceptions\ParseException On malformed input.
	 */
	public function parse( string $raw, array $field_mapping ): array;
}
