<?php
/**
 * Uninstall. Data is removed only if the site owner enabled
 * "Delete all Story Studio data on uninstall" in Settings.
 *
 * Stories are regular posts/pages and are never deleted; only Story Studio's
 * meta is removed, and the fallback HTML in post_content stays readable.
 *
 * @package Advercio\StoryStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$advercio_ss_settings = get_option( 'advercio_story_studio_settings', array() );

// Roles and capabilities are always removed: they grant nothing without the plugin.
require_once __DIR__ . '/includes/Capabilities.php';
\Advercio\StoryStudio\Capabilities::uninstall();
wp_clear_scheduled_hook( 'advercio_story_studio_cleanup' );

if ( empty( $advercio_ss_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Templates and their versions (private CPTs owned by this plugin).
foreach ( array( 'ass_template', 'ass_template_ver' ) as $advercio_ss_type ) {
	$advercio_ss_ids = get_posts(
		array(
			'post_type'      => $advercio_ss_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $advercio_ss_ids as $advercio_ss_id ) {
		wp_delete_post( (int) $advercio_ss_id, true );
	}
}

// Story meta on posts (the posts themselves are kept).
foreach ( array( '_ass_story', '_ass_template_id', '_ass_template_uid', '_ass_language', '_ass_display_mode', '_ass_seo_title', '_ass_seo_description' ) as $advercio_ss_key ) {
	delete_post_meta_by_key( $advercio_ss_key );
}

foreach ( array( 'advercio_story_studio_settings', 'advercio_story_studio_components', 'advercio_story_studio_db_version', 'advercio_story_studio_plugin_version' ) as $advercio_ss_option ) {
	delete_option( $advercio_ss_option );
}

// Staging directory (temporary import files only; imported media stay in the library).
$advercio_ss_uploads = wp_upload_dir( null, false );
$advercio_ss_dir     = trailingslashit( $advercio_ss_uploads['basedir'] ) . 'advercio-story-studio/staging';
if ( is_dir( $advercio_ss_dir ) ) {
	foreach ( (array) glob( $advercio_ss_dir . '/{,.}*', GLOB_BRACE ) as $advercio_ss_file ) {
		if ( is_file( $advercio_ss_file ) ) {
			wp_delete_file( $advercio_ss_file );
		}
	}
	rmdir( $advercio_ss_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
