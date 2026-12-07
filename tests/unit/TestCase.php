<?php
/**
 * Shared helpers.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Support\Json;

/**
 * Base test case.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase {

	public const PLUGIN_VERSION = '0.1.0';

	/**
	 * Load a starter template document.
	 *
	 * @param string $slug Slug.
	 * @return array<string, mixed>
	 */
	protected static function starter( string $slug ): array {
		$data = Json::decode( (string) file_get_contents( ASS_ROOT_DIR . '/templates/starter/' . $slug . '.json' ) );
		return $data['data'];
	}

	/**
	 * Read a fixture.
	 *
	 * @param string $path Relative path.
	 */
	protected static function fixture( string $path ): string {
		return (string) file_get_contents( ASS_TESTS_DIR . '/fixtures/' . $path );
	}

	/**
	 * A tiny valid PNG.
	 *
	 * @param int $w Width.
	 * @param int $h Height.
	 */
	protected static function png( int $w = 4, int $h = 3 ): string {
		$img = imagecreatetruecolor( $w, $h );
		imagefill( $img, 0, 0, imagecolorallocate( $img, 200, 120, 40 ) );
		ob_start();
		imagepng( $img );
		return (string) ob_get_clean();
	}

	/**
	 * Build a ZIP file from entries.
	 *
	 * @param array<string, string> $entries Name => contents.
	 * @return string Path.
	 */
	protected static function zip( array $entries ): string {
		$path = tempnam( sys_get_temp_dir(), 'atp' ) . '.zip';
		$zip  = new \ZipArchive();
		$zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		foreach ( $entries as $name => $contents ) {
			$zip->addFromString( $name, $contents );
		}
		$zip->close();
		return $path;
	}
}
