<?php
/**
 * Plugin settings.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio;

/**
 * Settings stored in a single option.
 */
final class Settings {

	public const OPTION = 'advercio_story_studio_settings';

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'display_mode'        => 'canvas',   // canvas | content.
			'web_fonts'           => 'none',     // none | google.
			'default_post_type'   => 'post',
			'default_language'    => 'hi',
			'enable_effects'      => true,
			'update_checks'       => true,
			'update_repository'   => 'https://github.com/nirvanfreelancing-design/-advercio-story-studio/',
			'delete_on_uninstall' => false,
		);
	}

	/**
	 * All settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 */
	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Sanitise and save settings.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function save( array $input ): array {
		$current = self::all();
		$clean   = $current;
		if ( isset( $input['display_mode'] ) && in_array( $input['display_mode'], array( 'content', 'canvas' ), true ) ) {
			$clean['display_mode'] = $input['display_mode'];
		}
		if ( isset( $input['web_fonts'] ) && in_array( $input['web_fonts'], array( 'none', 'google' ), true ) ) {
			$clean['web_fonts'] = $input['web_fonts'];
		}
		if ( isset( $input['default_post_type'] ) && in_array( $input['default_post_type'], array( 'post', 'page' ), true ) ) {
			$clean['default_post_type'] = $input['default_post_type'];
		}
		if ( isset( $input['default_language'] ) && is_string( $input['default_language'] ) && preg_match( '/^[a-z]{2,3}(?:-[A-Za-z]{2,4})?$/', $input['default_language'] ) ) {
			$clean['default_language'] = $input['default_language'];
		}
		foreach ( array( 'enable_effects', 'update_checks', 'delete_on_uninstall' ) as $bool ) {
			if ( isset( $input[ $bool ] ) ) {
				$clean[ $bool ] = (bool) $input[ $bool ];
			}
		}
		if ( isset( $input['update_repository'] ) ) {
			$url = esc_url_raw( (string) $input['update_repository'], array( 'https' ) );
			if ( '' === $url || preg_match( '#^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/?$#', $url ) ) {
				$clean['update_repository'] = $url;
			}
		}
		update_option( self::OPTION, $clean, false );
		return $clean;
	}
}
