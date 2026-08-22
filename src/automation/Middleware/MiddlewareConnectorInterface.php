<?php
/**
 * Middleware Connector Interface
 *
 * Defines the contract for outbound CRM/analytics middleware connectors —
 * services that forward WordPress-side events (form submissions, purchases,
 * user signups, etc.) to a third-party system such as a CRM workflow
 * webhook or an analytics collection endpoint. Each connector wraps its own
 * transport details behind a single `send()` call so callers never need to
 * know whether the destination is a REST webhook, a Measurement Protocol
 * endpoint, or something else entirely.
 *
 * @package AgencyAutomation\Automation\Middleware
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Middleware;

/**
 * Interface for CRM/analytics middleware connectors.
 */
interface MiddlewareConnectorInterface {

	/**
	 * Forward an event and its payload to the destination system.
	 *
	 * Implementations must short-circuit (returning a structured failure
	 * without making any HTTP call) when isConfigured() is false.
	 *
	 * @param string               $event   Event name/identifier.
	 * @param array<string, mixed> $payload Event data.
	 * @return array{success: bool, status: int|null, data: array|null, error: string|null}
	 */
	public function send( string $event, array $payload ): array;

	/**
	 * Get a human-readable name for this connector.
	 *
	 * @return string
	 */
	public function getName(): string;

	/**
	 * Whether this connector has everything it needs to make requests.
	 *
	 * @return bool
	 */
	public function isConfigured(): bool;
}
