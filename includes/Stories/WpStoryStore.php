<?php
/**
 * WordPress-backed story store.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Support\Json;

/**
 * Stores story data as JSON in post meta on the story's own post or page.
 * The meta key is registered with revisions enabled, so WordPress revisions
 * capture story data alongside post content.
 */
final class WpStoryStore implements StoryStore {

	public const META = '_ass_story';

	/**
	 * Register meta keys.
	 */
	public static function register(): void {
		foreach ( self::post_types() as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'revisions_enabled' => post_type_supports( $type, 'revisions' ),
					'auth_callback'     => static fn( $allowed, $key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
				)
			);
		}
	}

	/**
	 * Supported post types.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		/**
		 * Filters the post types that can hold Story Studio stories.
		 *
		 * @param string[] $types Post types.
		 */
		return (array) apply_filters( 'advercio_story_studio_post_types', array( 'post', 'page' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $post_id Post.
	 */
	public function get( int $post_id ): ?array {
		$raw = get_post_meta( $post_id, self::META, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$r = Json::decode( $raw );
		return is_array( $r['data'] ) ? $r['data'] : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $post_id Post.
	 * @param array<string, mixed> $story Story.
	 */
	public function put( int $post_id, array $story ): void {
		update_post_meta( $post_id, self::META, wp_slash( Json::encode( $story ) ) );
		update_post_meta( $post_id, '_ass_template_id', (string) (int) ( $story['template']['postId'] ?? 0 ) );
		update_post_meta( $post_id, '_ass_template_uid', wp_slash( (string) ( $story['template']['id'] ?? '' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $post_id Post.
	 */
	public function remove( int $post_id ): void {
		delete_post_meta( $post_id, self::META );
		delete_post_meta( $post_id, '_ass_template_id' );
		delete_post_meta( $post_id, '_ass_template_uid' );
	}
}
