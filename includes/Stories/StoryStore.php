<?php
/**
 * Story storage contract.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

/**
 * Stories are stored on the WordPress post/page they belong to.
 */
interface StoryStore {

	/**
	 * Load story data for a post.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $post_id ): ?array;

	/**
	 * Save story data for a post.
	 *
	 * @param int                  $post_id Post id.
	 * @param array<string, mixed> $story Story.
	 */
	public function put( int $post_id, array $story ): void;

	/**
	 * Remove story data from a post (the post itself is kept).
	 *
	 * @param int $post_id Post id.
	 */
	public function remove( int $post_id ): void;
}
