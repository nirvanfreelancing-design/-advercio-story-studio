<?php
/**
 * Identifier helpers.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Support;

/**
 * Generates and validates identifiers.
 */
final class Ids {

	public const NODE_PATTERN        = '/^[A-Za-z0-9_-]{1,64}$/';
	public const PLACEHOLDER_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';
	public const TEMPLATE_PATTERN    = '/^[a-z0-9][a-z0-9._-]{2,99}$/';
	public const SLUG_PATTERN        = '/^[a-z0-9][a-z0-9-]{0,63}$/';

	/**
	 * Generate a short random node ID.
	 *
	 * @param string $prefix Prefix.
	 */
	public static function node( string $prefix = 'n' ): string {
		return $prefix . substr( bin2hex( random_bytes( 6 ) ), 0, 10 );
	}

	/**
	 * Convert arbitrary text into a template ID candidate.
	 *
	 * @param string $text Text.
	 */
	public static function slugify( string $text ): string {
		$text = strtolower( trim( $text ) );
		$text = (string) preg_replace( '/[^a-z0-9._-]+/', '-', $text );
		$text = trim( $text, '-._' );
		if ( strlen( $text ) < 3 ) {
			$text = 'template-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 );
		}
		return substr( $text, 0, 100 );
	}
}
