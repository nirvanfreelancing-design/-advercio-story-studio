<?php
/**
 * Media Library asset sink.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

/**
 * Stores imported template images as regular WordPress attachments.
 */
final class WpAssetSink implements AssetSink {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $filename File name.
	 * @param string $bytes Validated bytes.
	 * @param string $title Title.
	 */
	public function store( string $filename, string $bytes, string $title ): ?array {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$filename = sanitize_file_name( 'ass-' . $filename );
		$check    = wp_check_filetype( $filename );
		if ( empty( $check['type'] ) || ! str_starts_with( (string) $check['type'], 'image/' ) ) {
			return null;
		}
		$upload = wp_upload_bits( $filename, null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			return null;
		}
		// Re-verify the stored file's real type (defence in depth).
		$real = wp_check_filetype_and_ext( $upload['file'], $filename );
		if ( empty( $real['type'] ) || ! str_starts_with( (string) $real['type'], 'image/' ) ) {
			wp_delete_file( $upload['file'] );
			return null;
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $real['type'],
				'post_title'     => sanitize_text_field( $title ),
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $upload['file'] );
			return null;
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $title ) );
		update_post_meta( $id, '_ass_template_asset', '1' );
		return array(
			'id'  => (int) $id,
			'url' => (string) wp_get_attachment_url( $id ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attachment id.
	 */
	public function read( int $id ): ?array {
		$file = get_attached_file( $id );
		if ( ! $file || ! is_readable( $file ) || filesize( $file ) > PackageReader::MAX_FILE_BYTES ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment file.
		$bytes = (string) file_get_contents( $file );
		return array(
			'filename' => basename( $file ),
			'bytes'    => $bytes,
		);
	}
}
