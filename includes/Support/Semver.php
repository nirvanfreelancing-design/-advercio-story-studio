<?php
/**
 * Minimal semantic version helpers.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Support;

/**
 * Semantic versioning utilities.
 */
final class Semver {

	public const PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z.-]+))?$/';

	/**
	 * Is the value a valid semantic version?
	 *
	 * @param mixed $version Value.
	 */
	public static function is_valid( mixed $version ): bool {
		return is_string( $version ) && 1 === preg_match( self::PATTERN, $version );
	}

	/**
	 * Compare two versions.
	 *
	 * @param string $a Version A.
	 * @param string $b Version B.
	 * @return int -1, 0 or 1.
	 */
	public static function compare( string $a, string $b ): int {
		return version_compare( $a, $b );
	}

	/**
	 * Bump a version.
	 *
	 * @param string $version Current.
	 * @param string $part    major|minor|patch.
	 */
	public static function bump( string $version, string $part = 'patch' ): string {
		if ( ! self::is_valid( $version ) ) {
			return '1.0.0';
		}
		preg_match( self::PATTERN, $version, $m );
		$major = (int) $m[1];
		$minor = (int) $m[2];
		$patch = (int) $m[3];
		switch ( $part ) {
			case 'major':
				return ( $major + 1 ) . '.0.0';
			case 'minor':
				return $major . '.' . ( $minor + 1 ) . '.0';
			default:
				return $major . '.' . $minor . '.' . ( $patch + 1 );
		}
	}
}
