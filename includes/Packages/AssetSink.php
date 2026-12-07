<?php
/**
 * Where imported package images are stored, and where exported ones come from.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

/**
 * Asset storage contract (WordPress Media Library in production).
 */
interface AssetSink {

	/**
	 * Store image bytes.
	 *
	 * @param string $filename File name.
	 * @param string $bytes Validated image bytes.
	 * @param string $title Title / alt text.
	 * @return array{id: int, url: string}|null
	 */
	public function store( string $filename, string $bytes, string $title ): ?array;

	/**
	 * Read an attachment's bytes for export.
	 *
	 * @param int $id Attachment id.
	 * @return array{filename: string, bytes: string}|null
	 */
	public function read( int $id ): ?array;
}
