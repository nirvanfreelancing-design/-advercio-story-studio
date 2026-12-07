<?php
/**
 * Plugin Name:       Advercio Story Studio
 * Plugin URI:        https://github.com/nirvanfreelancing-design/-advercio-story-studio
 * Description:       Visual editorial storytelling: design reusable templates, import AI-generated template packages, compose documentary and magazine-style stories, and publish them as WordPress posts or pages.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Advercio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advercio-story-studio
 * Domain Path:       /languages
 *
 * @package Advercio\StoryStudio
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVERCIO_SS_VERSION', '0.1.0' );
define( 'ADVERCIO_SS_FILE', __FILE__ );
define( 'ADVERCIO_SS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVERCIO_SS_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Advercio Story Studio requires PHP 8.2 or newer.', 'advercio-story-studio' ) . '</p></div>';
		}
	);
	return;
}

if ( is_readable( ADVERCIO_SS_DIR . 'vendor/autoload.php' ) ) {
	require_once ADVERCIO_SS_DIR . 'vendor/autoload.php';
} else {
	// Fallback PSR-4 autoloader when Composer's autoloader is not present.
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'Advercio\\StoryStudio\\';
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				return;
			}
			$file = ADVERCIO_SS_DIR . 'includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \Advercio\StoryStudio\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Advercio\StoryStudio\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Advercio\StoryStudio\Plugin::class, 'boot' ) );
