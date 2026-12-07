<?php
/**
 * In-memory asset sink (tests).
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

/**
 * Keeps imported assets in memory.
 */
final class MemoryAssetSink implements AssetSink {

	/**
	 * Files.
	 *
	 * @var array<int, array{filename: string, bytes: string}>
	 */
	public array $files = array();

	/**
	 * {@inheritDoc}
	 *
	 * @param string $filename File name.
	 * @param string $bytes Bytes.
	 * @param string $title Title.
	 */
	public function store( string $filename, string $bytes, string $title ): ?array {
		$id                 = count( $this->files ) + 100;
		$this->files[ $id ] = array(
			'filename' => $filename,
			'bytes'    => $bytes,
		);
		return array(
			'id'  => $id,
			'url' => 'https://example.test/uploads/' . $filename,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function read( int $id ): ?array {
		return $this->files[ $id ] ?? null;
	}
}
