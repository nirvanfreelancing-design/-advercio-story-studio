<?php
/**
 * Template export download (admin-post).
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Admin;

use Advercio\StoryStudio\Capabilities;
use Advercio\StoryStudio\Packages\PackageWriter;
use Advercio\StoryStudio\Packages\WpAssetSink;
use Advercio\StoryStudio\Plugin;

/**
 * Streams an ATP package (ZIP, or JSON when ZipArchive is unavailable).
 */
final class Export {

	public const ACTION = 'advercio_story_studio_export';

	/**
	 * Hook.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Signed download URL for a template.
	 *
	 * @param int    $id Template post id.
	 * @param string $format zip|json.
	 */
	public static function url( int $id, string $format = 'zip' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'id'     => $id,
					'format' => $format,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $id
		);
	}

	/**
	 * Handle the download.
	 */
	public static function handle(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		check_admin_referer( self::ACTION . '_' . $id );
		if ( ! current_user_can( Capabilities::VIEW ) ) {
			wp_die( esc_html__( 'You are not allowed to export templates.', 'advercio-story-studio' ), '', array( 'response' => 403 ) );
		}
		$record = Plugin::templates()->store()->find( $id );
		if ( null === $record ) {
			wp_die( esc_html__( 'Template not found.', 'advercio-story-studio' ), '', array( 'response' => 404 ) );
		}
		$format = isset( $_GET['format'] ) && 'json' === $_GET['format'] ? 'json' : 'zip';
		$writer = new PackageWriter( new WpAssetSink(), ADVERCIO_SS_VERSION );
		$base   = sanitize_file_name( $record['uid'] . '-' . $record['version'] );

		if ( 'zip' === $format && class_exists( \ZipArchive::class ) ) {
			$tmp = wp_tempnam( $base . '.zip' );
			$out = $writer->to_zip( $record['doc'], $record['assets'], $tmp );
			if ( $out['ok'] ) {
				nocache_headers();
				header( 'Content-Type: application/zip' );
				header( 'Content-Disposition: attachment; filename="' . $base . '.atp.zip"' );
				header( 'Content-Length: ' . (string) filesize( $tmp ) );
				readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
				wp_delete_file( $tmp );
				exit;
			}
			wp_delete_file( $tmp );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $base . '.atp.json"' );
		echo $writer->to_json( $record['doc'], $record['assets'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}
}
