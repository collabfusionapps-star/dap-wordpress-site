<?php
/**
 * Exported package value object.
 *
 * @package TemplateFactory\ImportExport
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\ImportExport;

defined( 'ABSPATH' ) || exit;

/**
 * Data object returned by the exporter.
 *
 * @since 1.0.0
 */
class ExportedPackage {

	/**
	 * File path.
	 *
	 * @var string
	 */
	private string $file_path;

	/**
	 * SHA-256 checksum.
	 *
	 * @var string
	 */
	private string $checksum;

	/**
	 * Manifest summary of what was exported.
	 *
	 * @var array
	 */
	private array $manifest;

	/**
	 * File size in bytes.
	 *
	 * @var int
	 */
	private int $size_bytes;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string $file_path  Path to the export file.
	 * @param string $checksum   SHA-256 checksum.
	 * @param array  $manifest   Export manifest.
	 * @param int    $size_bytes File size.
	 */
	public function __construct( string $file_path, string $checksum, array $manifest, int $size_bytes ) {
		$this->file_path  = $file_path;
		$this->checksum   = $checksum;
		$this->manifest   = $manifest;
		$this->size_bytes = $size_bytes;
	}

	/** @return string */
	public function get_file_path(): string { return $this->file_path; }

	/** @return string */
	public function get_checksum(): string { return $this->checksum; }

	/** @return array */
	public function get_manifest(): array { return $this->manifest; }

	/** @return int */
	public function get_size_bytes(): int { return $this->size_bytes; }
}
