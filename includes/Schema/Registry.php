<?php
/**
 * Element and style registry loaded from the shared schema JSON files.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Schema;

/**
 * Read-only access to schema/elements.json and schema/styles.json.
 *
 * The same files are bundled into the React editor, so PHP and JavaScript
 * share one definition of every element, property and style key.
 */
final class Registry {

	/**
	 * Cached element registry.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $elements = null;

	/**
	 * Cached style registry.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $styles = null;

	/**
	 * Path to the schema directory.
	 */
	public static function dir(): string {
		return dirname( __DIR__, 2 ) . '/schema';
	}

	/**
	 * Full element registry.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		if ( null === self::$elements ) {
			self::$elements = self::load( 'elements.json' );
		}
		return self::$elements;
	}

	/**
	 * Full style registry.
	 *
	 * @return array<string, mixed>
	 */
	public static function styles(): array {
		if ( null === self::$styles ) {
			self::$styles = self::load( 'styles.json' );
		}
		return self::$styles;
	}

	/**
	 * Element definition or null.
	 *
	 * @param string $type Element type.
	 * @return array<string, mixed>|null
	 */
	public static function element( string $type ): ?array {
		$elements = self::data()['elements'];
		return isset( $elements[ $type ] ) && is_array( $elements[ $type ] ) ? $elements[ $type ] : null;
	}

	/**
	 * All element type names.
	 *
	 * @return string[]
	 */
	public static function element_types(): array {
		return array_keys( self::data()['elements'] );
	}

	/**
	 * Placeholder type definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function placeholder_types(): array {
		return self::data()['placeholderTypes'];
	}

	/**
	 * Breakpoint names in cascade order.
	 *
	 * @return string[]
	 */
	public static function breakpoints(): array {
		return array_keys( self::data()['breakpoints'] );
	}

	/**
	 * Breakpoint max width.
	 *
	 * @param string $name Breakpoint.
	 */
	public static function breakpoint_max( string $name ): ?int {
		$bp = self::data()['breakpoints'][ $name ] ?? null;
		return is_array( $bp ) && isset( $bp['maxWidth'] ) ? (int) $bp['maxWidth'] : null;
	}

	/**
	 * Style property definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function style_properties(): array {
		return self::styles()['properties'];
	}

	/**
	 * Load and decode a schema file.
	 *
	 * @param string $file File name.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the bundled schema file is corrupt.
	 */
	private static function load( string $file ): array {
		$path = self::dir() . '/' . $file;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file.
		$raw  = (string) file_get_contents( $path );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( 'Advercio Story Studio schema file is corrupt: ' . $file ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return $data;
	}
}
