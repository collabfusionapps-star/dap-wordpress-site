<?php
/**
 * Provider contract — for third-party integrations.
 *
 * @package TemplateFactory\Contracts
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Third-party provider integration (AI, translation, etc.).
 *
 * @since 1.0.0
 */
interface ProviderInterface {

	/**
	 * Unique identifier for the provider.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Whether this provider is properly configured and available.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function is_available(): bool;
}
