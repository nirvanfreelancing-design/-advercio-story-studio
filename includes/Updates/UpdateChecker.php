<?php
/**
 * GitHub Releases update checks.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Updates;

use Advercio\StoryStudio\Settings;

/**
 * Wraps YahnisElsts Plugin Update Checker.
 *
 * No credentials are bundled. For a private repository a site owner may
 * define ADVERCIO_SS_GITHUB_TOKEN in wp-config.php (never in this plugin).
 */
final class UpdateChecker {

	/**
	 * Start the update checker when enabled and available.
	 */
	public static function init(): void {
		if ( ! Settings::get( 'update_checks' ) ) {
			return;
		}
		$factory = '\\YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory';
		if ( ! class_exists( $factory ) ) {
			$loader = ADVERCIO_SS_DIR . 'vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';
			if ( ! is_readable( $loader ) ) {
				return;
			}
			require_once $loader;
		}
		if ( ! class_exists( $factory ) ) {
			return;
		}
		$repo = (string) Settings::get( 'update_repository' );
		if ( ! self::is_github_repo( $repo ) ) {
			return;
		}
		$checker = $factory::buildUpdateChecker( $repo, ADVERCIO_SS_FILE, 'advercio-story-studio' );
		$api     = $checker->getVcsApi();
		if ( method_exists( $api, 'enableReleaseAssets' ) ) {
			// Use the packaged ZIP attached to each release, not the source archive.
			$api->enableReleaseAssets( '/advercio-story-studio(-[0-9.]+)?\.zip$/i' );
		}
		if ( defined( 'ADVERCIO_SS_GITHUB_TOKEN' ) && '' !== (string) constant( 'ADVERCIO_SS_GITHUB_TOKEN' ) ) {
			$checker->setAuthentication( (string) constant( 'ADVERCIO_SS_GITHUB_TOKEN' ) );
		}
	}

	/**
	 * Only https://github.com/owner/repo URLs are accepted.
	 *
	 * @param string $url URL.
	 */
	public static function is_github_repo( string $url ): bool {
		return (bool) preg_match( '#^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/?$#', $url );
	}
}
