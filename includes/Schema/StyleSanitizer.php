<?php
/**
 * Validates design-control values so that generated CSS can never be abused.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Schema;

/**
 * Strict allow-list validation for every supported style property.
 *
 * Values are only ever accepted if they match a narrow grammar; there is no
 * attempt to "clean" a hostile value. Rejected values are reported.
 */
final class StyleSanitizer {

	private const UNIT   = '(?:px|rem|em|%|vh|vw|svh|dvh|ch|fr)';
	private const NUMBER = '-?(?:\d+(?:\.\d+)?|\.\d+)';

	/**
	 * Validate a single property value.
	 *
	 * @param string $key   Style key.
	 * @param mixed  $value Raw value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	public static function check( string $key, mixed $value ): array {
		$props = Registry::style_properties();
		if ( ! isset( $props[ $key ] ) ) {
			return self::fail( 'Unsupported style property.' );
		}
		$def = $props[ $key ];
		if ( is_int( $value ) || is_float( $value ) ) {
			if ( in_array( $def['type'], array( 'length', 'box' ), true ) ) {
				$value = 0 == $value ? '0px' : $value . 'px'; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			} elseif ( ! in_array( $def['type'], array( 'number', 'integer', 'lineHeight' ), true ) ) {
				$value = (string) $value;
			}
		}
		switch ( $def['type'] ) {
			case 'enum':
				return in_array( (string) $value, $def['options'], true ) ? self::ok( (string) $value ) : self::fail( 'Value must be one of: ' . implode( ', ', $def['options'] ) . '.' );
			case 'length':
				return self::length( $value, ! empty( $def['allowNegative'] ), ! empty( $def['allowAuto'] ) || in_array( $key, array( 'width', 'height', 'maxWidth', 'minHeight', 'maxHeight', 'minWidth' ), true ), ! empty( $def['allowClamp'] ) );
			case 'box':
				return self::box( $value, ! empty( $def['allowNegative'] ), ! empty( $def['allowAuto'] ) );
			case 'integer':
				if ( is_numeric( $value ) && (int) $value == $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
					$int = (int) $value;
					if ( $int >= $def['min'] && $int <= $def['max'] ) {
						return self::ok( $int );
					}
				}
				return self::fail( sprintf( 'Value must be an integer between %d and %d.', $def['min'], $def['max'] ) );
			case 'number':
				if ( is_numeric( $value ) ) {
					$num = (float) $value;
					if ( $num >= $def['min'] && $num <= $def['max'] ) {
						return self::ok( $num + 0 );
					}
				}
				return self::fail( sprintf( 'Value must be a number between %s and %s.', $def['min'], $def['max'] ) );
			case 'lineHeight':
				if ( is_numeric( $value ) && (float) $value > 0 && (float) $value <= 5 ) {
					return self::ok( (float) $value + 0 );
				}
				return self::length( $value, false, false, false );
			case 'color':
				return self::color( $value );
			case 'gradient':
				return self::gradient( $value );
			case 'fontFamily':
				return self::font_family( $value );
			case 'gridTemplate':
				return self::grid_template( $value );
			case 'gridSpan':
				if ( is_string( $value ) && preg_match( '/^(?:span [1-9]|span 1[0-2]|1 \/ -1|auto)$/', $value ) ) {
					return self::ok( $value );
				}
				return self::fail( 'Use "span N" (1-12), "1 / -1" or "auto".' );
			case 'position':
				if ( is_string( $value ) && preg_match( '/^(?:(?:left|center|right|top|bottom|\d{1,3}(?:\.\d+)?%)(?:\s+(?:left|center|right|top|bottom|\d{1,3}(?:\.\d+)?%))?)$/', $value ) ) {
					return self::ok( $value );
				}
				return self::fail( 'Use keywords (center, top, left…) or percentages, e.g. "50% 30%".' );
			case 'ratio':
				if ( is_string( $value ) && preg_match( '/^(?:auto|\d{1,2}(?:\.\d+)?\s*\/\s*\d{1,2}(?:\.\d+)?)$/', $value ) ) {
					return self::ok( $value );
				}
				return self::fail( 'Use a ratio such as "16/9" or "auto".' );
			case 'shadow':
				return self::shadow( $value );
		}
		return self::fail( 'Unknown style type.' );
	}

	/**
	 * Validate a responsive style object: { desktop: {...}, tablet: {...}, mobile: {...} }.
	 *
	 * @param mixed  $style Raw style.
	 * @param string $path  Report path.
	 * @param bool   $allow_absolute Whether absolute positioning is permitted.
	 * @return array{style: array<string, array<string, mixed>>, issues: array<int, array{level: string, path: string, message: string}>}
	 */
	public static function responsive( mixed $style, string $path, bool $allow_absolute = false ): array {
		$clean  = array();
		$issues = array();
		if ( null === $style || array() === $style ) {
			return array(
				'style'  => $clean,
				'issues' => $issues,
			);
		}
		if ( ! is_array( $style ) ) {
			$issues[] = self::issue( 'warning', $path, 'Style must be an object keyed by breakpoint; it was ignored.' );
			return array(
				'style'  => $clean,
				'issues' => $issues,
			);
		}
		$breakpoints = Registry::breakpoints();
		// Accept a flat style object as desktop styles for convenience.
		if ( array() === array_intersect( array_keys( $style ), $breakpoints ) && array() !== array_intersect( array_keys( $style ), array_keys( Registry::style_properties() ) ) ) {
			$style    = array( 'desktop' => $style );
			$issues[] = self::issue( 'warning', $path, 'Flat style object treated as desktop styles.' );
		}
		foreach ( $style as $bp => $values ) {
			if ( ! in_array( $bp, $breakpoints, true ) ) {
				$issues[] = self::issue( 'warning', $path . '.' . $bp, 'Unknown breakpoint "' . $bp . '" was not imported. Supported: ' . implode( ', ', $breakpoints ) . '.' );
				continue;
			}
			if ( ! is_array( $values ) ) {
				continue;
			}
			foreach ( $values as $key => $value ) {
				$result = self::check( (string) $key, $value );
				if ( ! $result['ok'] ) {
					$level    = self::looks_dangerous( $value ) ? 'error' : 'warning';
					$issues[] = self::issue( $level, $path . '.' . $bp . '.' . $key, ( 'error' === $level ? 'Unsafe style value rejected. ' : 'Style value not imported. ' ) . $result['reason'] );
					continue;
				}
				if ( 'position' === $key && 'absolute' === $result['value'] && ! $allow_absolute ) {
					$issues[]        = self::issue( 'warning', $path . '.' . $bp . '.' . $key, 'Absolute positioning is only available for decorative elements; using "relative".' );
					$result['value'] = 'relative';
				}
				$clean[ $bp ][ (string) $key ] = $result['value'];
			}
		}
		return array(
			'style'  => $clean,
			'issues' => $issues,
		);
	}

	/**
	 * Detect values that look like an injection attempt rather than a mistake.
	 *
	 * @param mixed $value Value.
	 */
	public static function looks_dangerous( mixed $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		return 1 === preg_match( '/(?:url\s*\(|expression\s*\(|javascript:|@import|<\/?style|<script|[{};\\\\]|behaviou?r\s*:|-moz-binding)/i', $value );
	}

	/**
	 * Length validator.
	 *
	 * @param mixed $value Value.
	 * @param bool  $negative Allow negative.
	 * @param bool  $auto Allow auto.
	 * @param bool  $clamp Allow clamp().
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function length( mixed $value, bool $negative, bool $auto, bool $clamp ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Length must be a string such as "24px".' );
		}
		$value = trim( $value );
		if ( $auto && in_array( $value, array( 'auto', 'none', 'fit-content', 'min-content', 'max-content' ), true ) ) {
			return self::ok( $value );
		}
		if ( '0' === $value ) {
			return self::ok( '0' );
		}
		$single = '/^' . ( $negative ? '' : '(?!-)' ) . self::NUMBER . self::UNIT . '$/';
		if ( preg_match( $single, $value ) ) {
			return self::ok( $value );
		}
		if ( $clamp && preg_match( '/^clamp\(\s*([^,()]+)\s*,\s*([^,()]+)\s*,\s*([^,()]+)\s*\)$/', $value, $m ) ) {
			$part = '/^\d+(?:\.\d+)?(?:px|rem|em|vw|vh)$/';
			$mid  = '/^\d+(?:\.\d+)?(?:px|rem|em|vw|vh)(?:\s*\+\s*\d+(?:\.\d+)?(?:px|rem|em|vw|vh))?$/';
			if ( preg_match( $part, trim( $m[1] ) ) && preg_match( $mid, trim( $m[2] ) ) && preg_match( $part, trim( $m[3] ) ) ) {
				return self::ok( 'clamp(' . trim( $m[1] ) . ', ' . trim( $m[2] ) . ', ' . trim( $m[3] ) . ')' );
			}
		}
		return self::fail( 'Use a CSS length such as 24px, 1.5rem, 50%, 80vh' . ( $clamp ? ' or clamp(2rem, 5vw, 4rem)' : '' ) . '.' );
	}

	/**
	 * Box shorthand (1–4 lengths).
	 *
	 * @param mixed $value Value.
	 * @param bool  $negative Allow negative.
	 * @param bool  $auto Allow auto.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function box( mixed $value, bool $negative, bool $auto ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Use 1–4 lengths, e.g. "24px 48px".' );
		}
		$parts = preg_split( '/\s+/', trim( $value ) );
		if ( ! is_array( $parts ) || count( $parts ) < 1 || count( $parts ) > 4 ) {
			return self::fail( 'Use 1–4 lengths, e.g. "24px 48px".' );
		}
		foreach ( $parts as $part ) {
			if ( $auto && 'auto' === $part ) {
				continue;
			}
			$r = self::length( $part, $negative, false, false );
			if ( ! $r['ok'] ) {
				return self::fail( 'Use 1–4 lengths, e.g. "24px 48px".' );
			}
		}
		return self::ok( implode( ' ', $parts ) );
	}

	/**
	 * Color validator: hex, rgb(a), hsl(a), transparent, currentColor or token:name.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	public static function color( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Color must be a string.' );
		}
		$value = trim( $value );
		$num   = '\s*\d{1,3}(?:\.\d+)?%?\s*';
		$alpha = '\s*(?:0|1|0?\.\d+|\d{1,3}%)\s*';
		$ok    = preg_match( '/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value )
			|| preg_match( '/^rgba?\(' . $num . ',' . $num . ',' . $num . '(?:,' . $alpha . ')?\)$/', $value )
			|| preg_match( '/^hsla?\(\s*\d{1,3}(?:\.\d+)?(?:deg)?\s*,' . $num . ',' . $num . '(?:,' . $alpha . ')?\)$/', $value )
			|| in_array( $value, array( 'transparent', 'currentColor', 'inherit' ), true )
			|| preg_match( '/^token:[a-z][a-z0-9-]{0,40}$/', $value );
		return $ok ? self::ok( $value ) : self::fail( 'Use #hex, rgb(), rgba(), hsl(), transparent or token:name.' );
	}

	/**
	 * Gradient validator.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function gradient( mixed $value ): array {
		if ( ! is_string( $value ) || strlen( $value ) > 400 ) {
			return self::fail( 'Gradient must be a string under 400 characters.' );
		}
		$value = trim( $value );
		if ( ! preg_match( '/^(?:repeating-)?(?:linear|radial)-gradient\(.*\)$/s', $value ) ) {
			return self::fail( 'Use linear-gradient(...) or radial-gradient(...).' );
		}
		if ( ! preg_match( '/^[a-z0-9#%.,()\s\/-]+$/i', $value ) || self::looks_dangerous( $value ) ) {
			return self::fail( 'Gradient contains unsupported characters.' );
		}
		// Only allow known function names.
		preg_match_all( '/([a-z-]+)\(/i', $value, $fns );
		foreach ( $fns[1] as $fn ) {
			if ( ! in_array( strtolower( $fn ), array( 'linear-gradient', 'radial-gradient', 'repeating-linear-gradient', 'repeating-radial-gradient', 'rgb', 'rgba', 'hsl', 'hsla' ), true ) ) {
				return self::fail( 'Gradient may only use rgb/hsl color functions.' );
			}
		}
		if ( substr_count( $value, '(' ) !== substr_count( $value, ')' ) ) {
			return self::fail( 'Unbalanced parentheses in gradient.' );
		}
		return self::ok( $value );
	}

	/**
	 * Font family validator.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function font_family( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Font family must be a string.' );
		}
		$value = trim( $value );
		if ( preg_match( '/^token:[a-z][a-z0-9-]{0,40}$/', $value ) ) {
			return self::ok( $value );
		}
		if ( strlen( $value ) <= 300 && preg_match( '/^[A-Za-z0-9 ,\'"-]+$/', $value ) ) {
			return self::ok( $value );
		}
		return self::fail( 'Use a font stack such as "Mukta", "Noto Sans Devanagari", sans-serif or token:body.' );
	}

	/**
	 * Grid template validator.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function grid_template( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Grid template must be a string.' );
		}
		$value = trim( (string) preg_replace( '/\s+/', ' ', $value ) );
		$track = '(?:\d+(?:\.\d+)?(?:fr|px|%|rem|em)|auto|minmax\(\s*\d+(?:\.\d+)?(?:px|rem|%)\s*,\s*\d+(?:\.\d+)?(?:fr|px|%|rem)\s*\))';
		if ( preg_match( '/^repeat\(\s*(?:[1-9]|1[0-2]|auto-fit|auto-fill)\s*,\s*' . $track . '\s*\)$/', $value ) ) {
			return self::ok( $value );
		}
		if ( preg_match( '/^' . $track . '(?: ' . $track . '){0,11}$/', $value ) ) {
			return self::ok( $value );
		}
		return self::fail( 'Use column tracks such as "1fr 1fr", "2fr 1fr" or "repeat(3, 1fr)".' );
	}

	/**
	 * Shadow validator.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function shadow( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return self::fail( 'Shadow must be a string.' );
		}
		$presets = Registry::styles()['shadowPresets'];
		if ( isset( $presets[ $value ] ) ) {
			return self::ok( $value );
		}
		if ( strlen( $value ) <= 200 && preg_match( '/^(?:inset\s+)?-?\d+(?:\.\d+)?px\s+-?\d+(?:\.\d+)?px(?:\s+\d+(?:\.\d+)?px){0,2}\s+(?:#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|hsla?\([\d\s.,%deg]+\))$/i', trim( $value ) ) ) {
			return self::ok( trim( $value ) );
		}
		return self::fail( 'Use a preset (sm, md, lg, xl) or "0px 8px 24px rgba(0,0,0,.2)".' );
	}

	/**
	 * Success result.
	 *
	 * @param mixed $value Value.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function ok( mixed $value ): array {
		return array(
			'ok'     => true,
			'value'  => $value,
			'reason' => '',
		);
	}

	/**
	 * Failure result.
	 *
	 * @param string $reason Reason.
	 * @return array{ok: bool, value: mixed, reason: string}
	 */
	private static function fail( string $reason ): array {
		return array(
			'ok'     => false,
			'value'  => null,
			'reason' => $reason,
		);
	}

	/**
	 * Build an issue array.
	 *
	 * @param string $level Level.
	 * @param string $path  Path.
	 * @param string $message Message.
	 * @return array{level: string, path: string, message: string}
	 */
	public static function issue( string $level, string $path, string $message ): array {
		return array(
			'level'   => $level,
			'path'    => $path,
			'message' => $message,
		);
	}
}
