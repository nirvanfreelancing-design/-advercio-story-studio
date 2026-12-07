<?php
/**
 * Value sanitizers shared by template properties and story content.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Schema;

/**
 * Typed value normalisation. Each method returns a clean value, or null when
 * the input cannot be represented safely.
 */
final class Values {

	/**
	 * Plain text: strips control characters and truncates.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Max length.
	 */
	public static function text( mixed $value, int $max = 5000 ): ?string {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}
		return $value;
	}

	/**
	 * URL: only http(s) and protocol-relative are allowed.
	 *
	 * @param mixed $value Value.
	 */
	public static function url( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( strlen( $value ) > 2048 || preg_match( '/[\s<>"\'`\\\\]/', $value ) ) {
			return null;
		}
		if ( ! preg_match( '#^https?://[^/]+#i', $value ) ) {
			return null;
		}
		$parts = parse_url( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure PHP context.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Does an HTML fragment contain obviously active content?
	 *
	 * @param string $html HTML.
	 */
	public static function html_is_dangerous( string $html ): bool {
		return 1 === preg_match( '/<\s*(?:script|iframe|object|embed|style|link|meta|base|form|svg|math)\b|\bon[a-z]+\s*=|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|srcdoc\s*=/i', $html );
	}

	/**
	 * HTML: stored as-is when safe, filtered with wp_kses on output.
	 *
	 * @param mixed $value Value.
	 */
	public static function html( mixed $value ): ?string {
		$value = self::text( $value, 200000 );
		if ( null === $value ) {
			return null;
		}
		if ( function_exists( 'wp_kses' ) ) {
			return wp_kses( $value, self::allowed_html() );
		}
		return $value;
	}

	/**
	 * Allowed HTML for rich text.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		$common = array(
			'class' => true,
			'lang'  => true,
			'dir'   => true,
		);
		return array(
			'p'          => $common,
			'br'         => array(),
			'strong'     => $common,
			'b'          => $common,
			'em'         => $common,
			'i'          => $common,
			'u'          => $common,
			's'          => $common,
			'sup'        => $common,
			'sub'        => $common,
			'mark'       => $common,
			'small'      => $common,
			'span'       => $common,
			'abbr'       => $common + array( 'title' => true ),
			'cite'       => $common,
			'code'       => $common,
			'blockquote' => $common + array( 'cite' => true ),
			'q'          => $common,
			'ul'         => $common,
			'ol'         => $common + array(
				'start'    => true,
				'reversed' => true,
			),
			'li'         => $common,
			'h2'         => $common + array( 'id' => true ),
			'h3'         => $common + array( 'id' => true ),
			'h4'         => $common + array( 'id' => true ),
			'h5'         => $common,
			'h6'         => $common,
			'a'          => $common + array(
				'href'   => true,
				'title'  => true,
				'rel'    => true,
				'target' => true,
			),
			'hr'         => array(),
		);
	}

	/**
	 * Integer within bounds.
	 *
	 * @param mixed $value Value.
	 * @param int   $min Min.
	 * @param int   $max Max.
	 */
	public static function integer( mixed $value, int $min, int $max ): ?int {
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$int = (int) $value;
		return ( $int >= $min && $int <= $max ) ? $int : null;
	}

	/**
	 * Image reference.
	 *
	 * @param mixed $value Value.
	 * @return array<string, mixed>|null
	 */
	public static function image( mixed $value ): ?array {
		if ( is_string( $value ) ) {
			if ( str_starts_with( $value, 'asset:' ) ) {
				$value = array( 'asset' => substr( $value, 6 ) );
			} else {
				$value = array( 'url' => $value );
			}
		}
		if ( is_int( $value ) ) {
			$value = array( 'id' => $value );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$out = array();
		if ( isset( $value['id'] ) && is_numeric( $value['id'] ) && (int) $value['id'] > 0 ) {
			$out['id'] = (int) $value['id'];
		}
		if ( isset( $value['url'] ) && '' !== $value['url'] ) {
			$url = self::url( $value['url'] );
			if ( null === $url ) {
				return null;
			}
			$out['url'] = $url;
		}
		if ( isset( $value['asset'] ) ) {
			if ( ! is_string( $value['asset'] ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/i', $value['asset'] ) ) {
				return null;
			}
			$out['asset'] = $value['asset'];
		}
		foreach ( array( 'alt', 'caption', 'credit', 'source' ) as $key ) {
			if ( isset( $value[ $key ] ) ) {
				$text = self::text( $value[ $key ], 1000 );
				if ( null !== $text && '' !== $text ) {
					$out[ $key ] = $text;
				}
			}
		}
		foreach ( array( 'focalX', 'focalY' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_numeric( $value[ $key ] ) ) {
				$out[ $key ] = max( 0, min( 100, round( (float) $value[ $key ], 2 ) ) );
			}
		}
		foreach ( array( 'width', 'height' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_numeric( $value[ $key ] ) && (int) $value[ $key ] > 0 ) {
				$out[ $key ] = min( 20000, (int) $value[ $key ] );
			}
		}
		if ( isset( $value['crop'] ) && is_string( $value['crop'] ) && in_array( $value['crop'], array( 'auto', '16/9', '4/3', '3/2', '1/1', '3/4', '2/3', '21/9' ), true ) ) {
			$out['crop'] = $value['crop'];
		}
		return $out;
	}

	/**
	 * Generic typed value used by element props and placeholders.
	 *
	 * @param string               $type Type name.
	 * @param mixed                $value Value.
	 * @param array<string, mixed> $def Definition (maxLength, min, max, options).
	 * @return array{ok: bool, value: mixed}
	 */
	public static function typed( string $type, mixed $value, array $def = array() ): array {
		$fail = array(
			'ok'    => false,
			'value' => null,
		);
		$ok   = static fn( $v ) => array(
			'ok'    => true,
			'value' => $v,
		);
		switch ( $type ) {
			case 'string':
			case 'text':
			case 'date':
			case 'author':
				$v = self::text( $value, (int) ( $def['maxLength'] ?? 5000 ) );
				return null === $v ? $fail : $ok( $v );
			case 'html':
			case 'richtext':
				if ( ! is_string( $value ) ) {
					return $fail;
				}
				if ( self::html_is_dangerous( $value ) ) {
					return $fail;
				}
				return $ok( self::html( $value ) );
			case 'boolean':
				return is_bool( $value ) ? $ok( $value ) : ( in_array( $value, array( 0, 1, '0', '1', 'true', 'false' ), true ) ? $ok( in_array( $value, array( 1, '1', 'true' ), true ) ) : $fail );
			case 'integer':
				$v = self::integer( $value, (int) ( $def['min'] ?? PHP_INT_MIN ), (int) ( $def['max'] ?? PHP_INT_MAX ) );
				return null === $v ? $fail : $ok( $v );
			case 'number':
				if ( ! is_numeric( $value ) ) {
					return $fail;
				}
				$n = (float) $value + 0;
				if ( ( isset( $def['min'] ) && $n < $def['min'] ) || ( isset( $def['max'] ) && $n > $def['max'] ) ) {
					return $fail;
				}
				return $ok( $n );
			case 'enum':
				return in_array( $value, $def['options'] ?? array(), true ) ? $ok( $value ) : $fail;
			case 'slug':
				return ( is_string( $value ) && ( '' === $value || preg_match( '/^[a-z0-9][a-z0-9-]{0,63}$/', $value ) ) ) ? $ok( $value ) : $fail;
			case 'length':
				$r = StyleSanitizer::check( 'maxWidth', $value );
				return $r['ok'] ? $ok( $r['value'] ) : $fail;
			case 'color':
				if ( '' === $value ) {
					return $ok( '' );
				}
				$r = StyleSanitizer::color( $value );
				return $r['ok'] ? $ok( $r['value'] ) : $fail;
			case 'url':
			case 'video':
			case 'audio':
			case 'map':
				$v = self::url( $value );
				return null === $v ? $fail : $ok( $v );
			case 'image':
				if ( null === $value ) {
					return $ok( null );
				}
				$v = self::image( $value );
				return null === $v ? $fail : $ok( $v );
			case 'imageList':
			case 'gallery':
				if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
					return $fail;
				}
				$out = array();
				foreach ( array_slice( $value, 0, 200 ) as $item ) {
					$img = self::image( $item );
					if ( null === $img ) {
						return $fail;
					}
					$out[] = $img;
				}
				return $ok( $out );
			case 'stringList':
			case 'list':
			case 'facts':
				if ( ! is_array( $value ) ) {
					return $fail;
				}
				$out = array();
				foreach ( array_slice( array_values( $value ), 0, 200 ) as $item ) {
					$t = self::text( $item, 2000 );
					if ( null === $t ) {
						return $fail;
					}
					$out[] = $t;
				}
				return $ok( $out );
			case 'timeline':
				return self::records( $value, array( 'date' => 100, 'title' => 300, 'text' => 3000 ), array() );
			case 'stats':
				return self::records( $value, array( 'value' => 60, 'label' => 300, 'note' => 500 ), array() );
			case 'sources':
				return self::records( $value, array( 'text' => 1000 ), array( 'url' ) );
			case 'quote':
				if ( is_string( $value ) ) {
					$value = array( 'text' => $value );
				}
				if ( ! is_array( $value ) ) {
					return $fail;
				}
				return $ok(
					array(
						'text' => (string) self::text( $value['text'] ?? '', 3000 ),
						'cite' => (string) self::text( $value['cite'] ?? '', 300 ),
					)
				);
			case 'chart':
				if ( ! is_array( $value ) ) {
					return $fail;
				}
				$items = array();
				foreach ( array_slice( (array) ( $value['items'] ?? array() ), 0, 50 ) as $item ) {
					if ( ! is_array( $item ) || ! isset( $item['value'] ) || ! is_numeric( $item['value'] ) ) {
						return $fail;
					}
					$items[] = array(
						'label' => (string) self::text( $item['label'] ?? '', 200 ),
						'value' => (float) $item['value'] + 0,
					);
				}
				$kind = in_array( $value['kind'] ?? 'bar', array( 'bar', 'column' ), true ) ? ( $value['kind'] ?? 'bar' ) : 'bar';
				return $ok(
					array(
						'kind'  => $kind,
						'unit'  => (string) self::text( $value['unit'] ?? '', 20 ),
						'items' => $items,
					)
				);
			case 'style':
				if ( null === $value ) {
					return $ok( null );
				}
				$r = StyleSanitizer::responsive( $value, 'style' );
				foreach ( $r['issues'] as $issue ) {
					if ( 'error' === $issue['level'] ) {
						return $fail;
					}
				}
				return $ok( $r['style'] );
			case 'placeholderRef':
			case 'textStyleRef':
				return ( is_string( $value ) && ( '' === $value || preg_match( '/^[a-z][a-z0-9_-]{0,63}$/', $value ) ) ) ? $ok( $value ) : $fail;
		}
		return $fail;
	}

	/**
	 * List of records with text and URL fields.
	 *
	 * @param mixed                $value Value.
	 * @param array<string, int>   $text_fields Field => max length.
	 * @param string[]             $url_fields URL fields.
	 * @return array{ok: bool, value: mixed}
	 */
	private static function records( mixed $value, array $text_fields, array $url_fields ): array {
		if ( ! is_array( $value ) ) {
			return array(
				'ok'    => false,
				'value' => null,
			);
		}
		$out = array();
		foreach ( array_slice( array_values( $value ), 0, 200 ) as $item ) {
			if ( is_string( $item ) ) {
				$first = array_key_first( $text_fields );
				$item  = array( $first => $item );
			}
			if ( ! is_array( $item ) ) {
				return array(
					'ok'    => false,
					'value' => null,
				);
			}
			$row = array();
			foreach ( $text_fields as $field => $max ) {
				$row[ $field ] = (string) self::text( $item[ $field ] ?? '', $max );
			}
			foreach ( $url_fields as $field ) {
				$url           = self::url( $item[ $field ] ?? '' );
				$row[ $field ] = $url ?? '';
			}
			$out[] = $row;
		}
		return array(
			'ok'    => true,
			'value' => $out,
		);
	}
}
