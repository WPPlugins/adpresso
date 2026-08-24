<?php

namespace AdPresso\Core\Tools\Exporters;

use JetBrains\PhpStorm\NoReturn;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base class for all exporters.
 * Defines the contract and provides shared functionality for generating and downloading export files.
 */
abstract class AbstractExporter {

	/**
	 * The content types selected by the user for export (e.g., ['ads', 'groups', 'settings']).
	 * @var array
	 */
	protected array $content_to_export = [];

	/**
	 * A unique identifier for this exporter (e.g., 'json', 'csv').
	 * @return string
	 */
	abstract public function get_id(): string;

	/**
	 * The display title of the exporter in the UI.
	 * @return string
	 */
	abstract public function get_title(): string;

	/**
	 * Generates the export data as a string.
	 * Must be implemented by child classes.
	 * @return string The formatted export data (e.g., a JSON or CSV string).
	 */
	abstract protected function generate_export_data(): string;

	/**
	 * Gets the appropriate file extension for the export file.
	 * @return string
	 */
	abstract protected function get_file_extension(): string;

	/**
	 * Gets the MIME type for the HTTP header.
	 * @return string
	 */
	abstract protected function get_mime_type(): string;


	/**
	 * Sets the content types to be exported.
	 * @param array $content An array of strings representing content types (e.g., 'ads', 'groups').
	 */
	public function set_content_to_export( array $content ): void {
		$this->content_to_export = $content;
	}

	/**
	 * Generates a standardized filename for the export file.
	 * @return string
	 */
	protected function get_filename(): string {
		$site_name = sanitize_title( get_bloginfo( 'name' ) );
		$date      = gmdate( 'Y-m-d' );
		return sprintf( '%s-adpresso-export-%s.%s', $site_name, $date, $this->get_file_extension() );
	}

	/**
	 * Processes the export and triggers the file download.
	 * This is the main public method to be called by the manager.
	 */
	#[NoReturn] public function download_export_file(): void {
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- @-suppressed: no-op on hosts where it's disabled, otherwise avoids timing out on a large export.
		@set_time_limit( 0 );

		$file_content = $this->generate_export_data();
		$filename     = $this->get_filename();

		// Set HTTP headers for file download
		header( 'Content-Description: File Transfer' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Content-Type: ' . $this->get_mime_type() . '; charset=' . get_option( 'blog_charset' ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is handled by generate_export_data
		echo $file_content;

		exit;
	}
}
