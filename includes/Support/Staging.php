<?php
/**
 * Temporary storage for packages between "inspect" and "install".
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Support;

/**
 * Stores inspected packages in a protected uploads sub-directory, keyed by a
 * random token and bound to the user who uploaded them. Files expire after
 * one hour.
 */
final class Staging {

	public const TTL = HOUR_IN_SECONDS;

	/**
	 * Staging directory (created and protected on demand).
	 */
	public static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'advercio-story-studio/staging';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$guards = array(
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\"?><configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $contents ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				file_put_contents( $dir . '/' . $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/**
	 * Save a package and return its token.
	 *
	 * @param array<string, mixed> $package Package (manifest, template, files).
	 */
	public static function put( array $package ): string {
		self::cleanup();
		$token = bin2hex( random_bytes( 16 ) );
		$files = array();
		foreach ( $package['files'] as $path => $bytes ) {
			$files[ $path ] = base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe JSON storage.
		}
		$payload = array(
			'user'     => get_current_user_id(),
			'created'  => time(),
			'manifest' => $package['manifest'],
			'template' => $package['template'],
			'files'    => $files,
		);
		file_put_contents( self::dir() . '/' . $token . '.json', Json::encode( $payload ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $token;
	}

	/**
	 * Load a staged package for the current user.
	 *
	 * @param string $token Token.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$file = self::dir() . '/' . $token . '.json';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = Json::decode( (string) file_get_contents( $file ) );
		$data = $data['data'];
		if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user'] || time() - (int) $data['created'] > self::TTL ) {
			return null;
		}
		$files = array();
		foreach ( (array) $data['files'] as $path => $b64 ) {
			$files[ $path ] = (string) base64_decode( (string) $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}
		return array(
			'manifest' => $data['manifest'],
			'template' => $data['template'],
			'files'    => $files,
		);
	}

	/**
	 * Delete a staged package.
	 *
	 * @param string $token Token.
	 */
	public static function delete( string $token ): void {
		if ( preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			wp_delete_file( self::dir() . '/' . $token . '.json' );
		}
	}

	/**
	 * Remove expired files.
	 */
	public static function cleanup(): void {
		$files = glob( self::dir() . '/*.json' );
		foreach ( false === $files ? array() : $files as $file ) {
			if ( filemtime( $file ) < time() - self::TTL ) {
				wp_delete_file( $file );
			}
		}
	}
}
