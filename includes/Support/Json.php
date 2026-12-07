<?php
/**
 * JSON helpers.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Support;

/**
 * Safe JSON encode/decode with depth limits.
 */
final class Json {

	public const MAX_DEPTH = 64;

	/**
	 * Decode a JSON string into an associative array.
	 *
	 * @param string $json Raw JSON.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function decode( string $json ): array {
		$json = self::strip_bom( $json );
		try {
			$data = json_decode( $json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING );
			return array(
				'ok'    => true,
				'data'  => $data,
				'error' => '',
			);
		} catch ( \JsonException $e ) {
			return array(
				'ok'    => false,
				'data'  => null,
				'error' => self::describe_error( $json, $e ),
			);
		}
	}

	/**
	 * Encode data as JSON.
	 *
	 * @param mixed $data   Data.
	 * @param bool  $pretty Pretty-print.
	 */
	public static function encode( mixed $data, bool $pretty = false ): string {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
		if ( $pretty ) {
			$flags |= JSON_PRETTY_PRINT;
		}
		return (string) json_encode( $data, $flags, self::MAX_DEPTH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Used outside WordPress too; flags and depth are set explicitly.
	}

	/**
	 * Remove a UTF-8 byte order mark.
	 *
	 * @param string $json Input.
	 */
	public static function strip_bom( string $json ): string {
		if ( str_starts_with( $json, "\xEF\xBB\xBF" ) ) {
			return substr( $json, 3 );
		}
		return $json;
	}

	/**
	 * Build a helpful error message with an approximate line number.
	 *
	 * @param string         $json Input.
	 * @param \JsonException $e    Exception.
	 */
	private static function describe_error( string $json, \JsonException $e ): string {
		$message = $e->getMessage();
		// PHP does not expose the byte offset; find the first failing prefix line by line.
		$lines = preg_split( '/\R/', $json );
		if ( is_array( $lines ) && count( $lines ) > 1 ) {
			$trimmed = trim( $json );
			if ( '' === $trimmed ) {
				return 'The JSON input is empty.';
			}
			if ( preg_match( '/,\s*[}\]]/', $json, $m, PREG_OFFSET_CAPTURE ) ) {
				$line = substr_count( substr( $json, 0, (int) $m[0][1] ), "\n" ) + 1;
				return sprintf( '%s (possible trailing comma near line %d).', $message, $line );
			}
		}
		if ( str_contains( $json, '```' ) ) {
			return $message . ' The input contains Markdown code fences (```); paste only the JSON.';
		}
		return $message . '.';
	}
}
