<?php
/**
 * WordPress publishing integration.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

/**
 * Creates and updates the WordPress post/page that carries a story, using
 * core APIs only (wp_insert_post / wp_update_post), so revisions, permalinks,
 * authors, taxonomies, featured images and SEO plugins keep working.
 */
final class Publisher {

	/**
	 * Create a draft post or page.
	 *
	 * @param string $post_type post|page.
	 * @param string $title Title.
	 * @return int|\WP_Error
	 */
	public static function create( string $post_type, string $title ): int|\WP_Error {
		if ( ! in_array( $post_type, WpStoryStore::post_types(), true ) ) {
			return new \WP_Error( 'ass_bad_type', __( 'Unsupported post type.', 'advercio-story-studio' ) );
		}
		$pto = get_post_type_object( $post_type );
		if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
			return new \WP_Error( 'ass_forbidden', __( 'You cannot create this kind of content.', 'advercio-story-studio' ), array( 'status' => 403 ) );
		}
		return wp_insert_post(
			array(
				'post_type'    => $post_type,
				'post_status'  => 'draft',
				'post_title'   => wp_slash( sanitize_text_field( $title ) ),
				'post_content' => '',
				'post_author'  => get_current_user_id(),
			),
			true
		);
	}

	/**
	 * Synchronise post fields and fallback content.
	 *
	 * @param int                  $post_id Post id.
	 * @param array<string, mixed> $story Story data.
	 * @param array<string, mixed> $fields title, excerpt, slug, date, author, categories, tags, featuredImage.
	 * @param string|null          $status New status or null to keep.
	 * @return int|\WP_Error
	 */
	public static function sync( int $post_id, array $story, array $fields, ?string $status = null ): int|\WP_Error {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'ass_not_found', __( 'Post not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		$values = $story['values'] ?? array();
		$update = array(
			'ID'           => $post_id,
			'post_content' => wp_slash( Fallback::html( $story ) ),
		);
		$title  = $fields['title'] ?? ( is_string( $values['title'] ?? null ) ? $values['title'] : null );
		if ( is_string( $title ) && '' !== trim( $title ) ) {
			$update['post_title'] = wp_slash( sanitize_text_field( $title ) );
		}
		$excerpt = $fields['excerpt'] ?? ( is_string( $values['subtitle'] ?? null ) ? $values['subtitle'] : null );
		if ( is_string( $excerpt ) ) {
			$update['post_excerpt'] = wp_slash( sanitize_textarea_field( $excerpt ) );
		}
		if ( ! empty( $fields['slug'] ) ) {
			$update['post_name'] = sanitize_title( (string) $fields['slug'] );
		}
		// The composer sends the site's local time ("2026-08-15T09:30"); keep it as local post_date.
		$local = ! empty( $fields['date'] ) ? date_create_immutable( substr( (string) $fields['date'], 0, 19 ), new \DateTimeZone( 'UTC' ) ) : false;
		if ( false !== $local ) {
			$update['post_date']     = $local->format( 'Y-m-d H:i:s' );
			$update['post_date_gmt'] = get_gmt_from_date( $update['post_date'] );
			$update['edit_date']     = true;
		}
		if ( ! empty( $fields['author'] ) && (int) $fields['author'] !== (int) $post->post_author ) {
			$pto = get_post_type_object( $post->post_type );
			if ( $pto && current_user_can( $pto->cap->edit_others_posts ) && get_userdata( (int) $fields['author'] ) ) {
				$update['post_author'] = (int) $fields['author'];
			}
		}
		if ( null !== $status ) {
			$update['post_status'] = $status;
		}
		$result = wp_update_post( $update, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'post' === $post->post_type ) {
			if ( isset( $fields['categories'] ) && is_array( $fields['categories'] ) && current_user_can( 'assign_categories' ) ) {
				wp_set_post_categories( $post_id, array_map( 'intval', $fields['categories'] ) );
			}
			if ( isset( $fields['tags'] ) && is_array( $fields['tags'] ) && current_user_can( 'assign_post_tags' ) ) {
				wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $fields['tags'] ) );
			}
		}
		$featured = (int) ( $fields['featuredImage'] ?? 0 );
		if ( ! $featured ) {
			foreach ( $story['snapshot']['placeholders'] ?? array() as $p ) {
				if ( 'image' === $p['type'] && ( 'hero' === ( $p['role'] ?? '' ) || 'hero_image' === $p['id'] ) && ! empty( $values[ $p['id'] ]['id'] ) ) {
					$featured = (int) $values[ $p['id'] ]['id'];
					break;
				}
			}
		}
		if ( $featured && wp_attachment_is_image( $featured ) && ! has_post_thumbnail( $post_id ) ) {
			set_post_thumbnail( $post_id, $featured );
		} elseif ( ! empty( $fields['featuredImage'] ) && wp_attachment_is_image( $featured ) ) {
			set_post_thumbnail( $post_id, $featured );
		}
		if ( ! empty( $fields['language'] ) && is_string( $fields['language'] ) && preg_match( '/^[a-z]{2,3}(?:-[A-Za-z]{2,4})?$/', $fields['language'] ) ) {
			update_post_meta( $post_id, '_ass_language', $fields['language'] );
		}
		if ( isset( $fields['seoTitle'] ) || isset( $fields['seoDescription'] ) ) {
			self::seo( $post_id, (string) ( $fields['seoTitle'] ?? '' ), (string) ( $fields['seoDescription'] ?? '' ) );
		}
		return $post_id;
	}

	/**
	 * Whether a dedicated SEO plugin manages titles and meta descriptions.
	 */
	public static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
	}

	/**
	 * Write SEO fields for common SEO plugins when they are active.
	 *
	 * @param int    $post_id Post.
	 * @param string $title SEO title.
	 * @param string $description Meta description.
	 */
	private static function seo( int $post_id, string $title, string $description ): void {
		$title       = sanitize_text_field( $title );
		$description = sanitize_textarea_field( $description );
		update_post_meta( $post_id, '_ass_seo_title', $title );
		update_post_meta( $post_id, '_ass_seo_description', $description );
		// Only pass on values that were filled in, so an empty field here never
		// wipes what an editor set in the SEO plugin's own panel.
		$targets = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$targets[] = array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' );
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$targets[] = array( 'rank_math_title', 'rank_math_description' );
		}
		foreach ( $targets as [ $title_key, $description_key ] ) {
			if ( '' !== $title ) {
				update_post_meta( $post_id, $title_key, $title );
			}
			if ( '' !== $description ) {
				update_post_meta( $post_id, $description_key, $description );
			}
		}
	}
}
