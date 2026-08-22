<?php
/**
 * Provisioner Interface
 *
 * Defines the contract for server provisioning services. Each provisioner
 * handles a specific domain of server setup: CloudPanel API, SSL certs,
 * database creation, firewall rules, and system configuration.
 *
 * @package AgencyAutomation\Automation\Provisioner
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Provisioner;

/**
 * Interface for server provisioners.
 */
interface ProvisionerInterface {

	/**
	 * Validate that the provisioner has everything it needs to run.
	 *
	 * @return array{success: bool, errors: array<int, string>}
	 */
	public function validate(): array;

	/**
	 * Run the provisioning process.
	 *
	 * @param array<string, mixed> $config Configuration for this provisioner.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	public function provision( array $config = [] ): array;

	/**
	 * Rollback any changes made during provisioning.
	 *
	 * @param array<string, mixed> $config The same config passed to provision().
	 * @return array{success: bool, messages: array<int, string>}
	 */
	public function rollback( array $config = [] ): array;

	/**
	 * Get a human-readable name for this provisioner.
	 *
	 * @return string
	 */
	public function getName(): string;

	/**
	 * Get a description of what this provisioner does.
	 *
	 * @return string
	 */
	public function getDescription(): string;
}
