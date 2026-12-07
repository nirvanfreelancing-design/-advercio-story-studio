<?php
/**
 * WordPress-backed template store.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

use Advercio\StoryStudio\Support\Json;

/**
 * Templates are stored as a private custom post type ("ass_template") and each
 * version snapshot as a child post ("ass_template_ver"). No custom tables are
 * needed: the volume is small and the post APIs give us capabilities, export
 * and backups for free.
 */
final class WpTemplateStore implements TemplateStore {

	public const POST_TYPE    = 'ass_template';
	public const VERSION_TYPE = 'ass_template_ver';

	/**
	 * Register post types.
	 */
	public static function register(): void {
		$common = array(
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'rewrite'             => false,
			'query_var'           => false,
			'can_export'          => true,
			'supports'            => array( 'title', 'author' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		);
		register_post_type( self::POST_TYPE, $common + array( 'label' => __( 'Story templates', 'advercio-story-studio' ) ) );
		register_post_type( self::VERSION_TYPE, $common + array( 'label' => __( 'Story template versions', 'advercio-story-studio' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		return $this->record( $post );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $uid Uid.
	 */
	public function find_by_uid( string $uid ): ?array {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'meta_key'         => '_ass_uid', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => true,
			)
		);
		return $ids ? $this->find( (int) $ids[0] ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'any',
				'posts_per_page'   => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded list; template libraries are small.
				'orderby'          => 'modified',
				'suppress_filters' => true,
			)
		);
		return array_values( array_filter( array_map( array( $this, 'record' ), $posts ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $record Record.
	 * @throws \RuntimeException When WordPress cannot create the post.
	 */
	public function insert( array $record ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => wp_slash( (string) $record['name'] ),
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $id->get_error_message() ) );
		}
		$this->write_meta( (int) $id, $record );
		return (int) $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $record Record.
	 */
	public function update( int $id, array $record ): void {
		if ( isset( $record['name'] ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => wp_slash( (string) $record['name'] ),
				)
			);
		} else {
			// Bump modified date.
			wp_update_post( array( 'ID' => $id ) );
		}
		$this->write_meta( $id, $record );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): void {
		$versions = get_posts(
			array(
				'post_type'      => self::VERSION_TYPE,
				'post_parent'    => $id,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $versions as $vid ) {
			wp_delete_post( (int) $vid, true );
		}
		wp_delete_post( $id, true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id Id.
	 * @param string               $version Version.
	 * @param array<string, mixed> $doc Doc.
	 * @param string               $note Note.
	 */
	public function add_version( int $id, string $version, array $doc, string $note ): void {
		$vid = wp_insert_post(
			array(
				'post_type'    => self::VERSION_TYPE,
				'post_status'  => 'publish',
				'post_parent'  => $id,
				'post_title'   => $version,
				'post_excerpt' => wp_slash( $note ),
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( ! is_wp_error( $vid ) ) {
			update_post_meta( (int) $vid, '_ass_doc', wp_slash( Json::encode( $doc ) ) );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function versions( int $id ): array {
		$posts = get_posts(
			array(
				'post_type'      => self::VERSION_TYPE,
				'post_parent'    => $id,
				'post_status'    => 'any',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded version history.
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		return array_map(
			static fn( \WP_Post $p ) => array(
				'version' => $p->post_title,
				'created' => mysql_to_rfc3339( $p->post_date_gmt ),
				'note'    => $p->post_excerpt,
			),
			$posts
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $id Id.
	 * @param string $version Version.
	 */
	public function get_version( int $id, string $version ): ?array {
		$posts = get_posts(
			array(
				'post_type'      => self::VERSION_TYPE,
				'post_parent'    => $id,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'title'          => $version,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		if ( ! $posts ) {
			return null;
		}
		$doc = Json::decode( (string) get_post_meta( $posts[0]->ID, '_ass_doc', true ) );
		return is_array( $doc['data'] ) ? $doc['data'] : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function usage_count( int $id ): int {
		$q = new \WP_Query(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_ass_template_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * String post meta with a default for empty values.
	 *
	 * @param int    $id Post id.
	 * @param string $key Meta key.
	 * @param string $fallback Default.
	 */
	private static function meta_or( int $id, string $key, string $fallback ): string {
		$value = (string) get_post_meta( $id, $key, true );
		return '' !== $value ? $value : $fallback;
	}

	/**
	 * Build a record from a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>|null
	 */
	private function record( \WP_Post $post ): ?array {
		$doc = Json::decode( (string) get_post_meta( $post->ID, '_ass_doc', true ) );
		if ( ! is_array( $doc['data'] ) ) {
			return null;
		}
		$assets = Json::decode( (string) get_post_meta( $post->ID, '_ass_assets', true ) );
		return array(
			'id'        => $post->ID,
			'uid'       => (string) get_post_meta( $post->ID, '_ass_uid', true ),
			'name'      => $post->post_title,
			'category'  => (string) get_post_meta( $post->ID, '_ass_category', true ),
			'source'    => (string) get_post_meta( $post->ID, '_ass_source', true ),
			'status'    => self::meta_or( $post->ID, '_ass_status', 'active' ),
			'favorite'  => (bool) get_post_meta( $post->ID, '_ass_favorite', true ),
			'version'   => (string) get_post_meta( $post->ID, '_ass_version', true ),
			'doc'       => $doc['data'],
			'created'   => mysql_to_rfc3339( $post->post_date_gmt ),
			'modified'  => mysql_to_rfc3339( $post->post_modified_gmt ),
			'last_used' => (string) get_post_meta( $post->ID, '_ass_last_used', true ),
			'assets'    => is_array( $assets['data'] ) ? $assets['data'] : array(),
			'thumbnail' => (string) get_post_meta( $post->ID, '_ass_thumbnail', true ),
			'author_id' => (int) $post->post_author,
		);
	}

	/**
	 * Write record fields to post meta.
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $record Record.
	 */
	private function write_meta( int $id, array $record ): void {
		$map = array(
			'uid'       => '_ass_uid',
			'category'  => '_ass_category',
			'source'    => '_ass_source',
			'status'    => '_ass_status',
			'version'   => '_ass_version',
			'last_used' => '_ass_last_used',
			'thumbnail' => '_ass_thumbnail',
		);
		foreach ( $map as $key => $meta ) {
			if ( array_key_exists( $key, $record ) ) {
				update_post_meta( $id, $meta, wp_slash( (string) $record[ $key ] ) );
			}
		}
		if ( array_key_exists( 'favorite', $record ) ) {
			update_post_meta( $id, '_ass_favorite', $record['favorite'] ? '1' : '' );
		}
		if ( array_key_exists( 'doc', $record ) ) {
			update_post_meta( $id, '_ass_doc', wp_slash( Json::encode( $record['doc'] ) ) );
		}
		if ( array_key_exists( 'assets', $record ) ) {
			update_post_meta( $id, '_ass_assets', wp_slash( Json::encode( (object) $record['assets'] ) ) );
		}
	}
}
