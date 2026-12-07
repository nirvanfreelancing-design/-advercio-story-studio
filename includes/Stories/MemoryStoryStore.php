<?php
/**
 * In-memory story store (tests).
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Support\Json;

/**
 * Non-persistent StoryStore. Data is JSON round-tripped, like real storage.
 */
final class MemoryStoryStore implements StoryStore {

	/**
	 * Data.
	 *
	 * @var array<int, string>
	 */
	public array $data = array();

	/**
	 * {@inheritDoc}
	 *
	 * @param int $post_id Post.
	 */
	public function get( int $post_id ): ?array {
		if ( ! isset( $this->data[ $post_id ] ) ) {
			return null;
		}
		$r = Json::decode( $this->data[ $post_id ] );
		return is_array( $r['data'] ) ? $r['data'] : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $post_id Post.
	 * @param array<string, mixed> $story Story.
	 */
	public function put( int $post_id, array $story ): void {
		$this->data[ $post_id ] = Json::encode( $story );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $post_id Post.
	 */
	public function remove( int $post_id ): void {
		unset( $this->data[ $post_id ] );
	}
}
