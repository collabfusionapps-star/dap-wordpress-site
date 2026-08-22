<?php
/**
 * Exporter contract — for export/import format handlers.
 *
 * @package TemplateFactory\Contracts
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Export/import format handler.
 *
 * @since 1.0.0
 */
interface ExporterInterface {

	/**
	 * Get the format identifier (e.g., 'json', 'yaml').
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_format(): string;

	/**
	 * Export a template and all its dependencies to the given format.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Registry ID.
	 * @param array $options     Export options (include_assets, include_versions, etc.).
	 * @return \WPAgency\TemplateFactory\ImportExport\ExportedPackage|array Package data.
	 * @throws \WPAgency\TemplateFactory\Exceptions\TemplateException On failure.
	 */
	public function export( int $template_id, array $options = array() );

	/**
	 * Import a template from the given file.
	 *
	 * @since 1.0.0
	 * @param string $file_path Absolute path to the import file.
	 * @param array  $options   Import options (overwrite, dry_run, etc.).
	 * @return int New template registry ID.
	 * @throws \WPAgency\TemplateFactory\Exceptions\TemplateException On failure.
	 */
	public function import( string $file_path, array $options = array() ): int;
}
