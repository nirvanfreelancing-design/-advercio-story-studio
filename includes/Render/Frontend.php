<?php
/**
 * Front-end integration.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Render;

use Advercio\StoryStudio\Plugin;
use Advercio\StoryStudio\Settings;
use Advercio\StoryStudio\Stories\StoryService;
use Advercio\StoryStudio\Stories\Publisher;
use Advercio\StoryStudio\Stories\WpStoryStore;

/**
 * Replaces the content of story posts with the designed story, loads assets
 * only on those posts, and offers an optional full-width canvas template.
 */
final class Frontend {

	/**
	 * Rendered output cache for the request.
	 *
	 * @var array<int, array{html: string, css: string, webfonts: string[], script: bool}>
	 */
	private static array $cache = array();

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'filter_content' ), 999 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'template_include', array( self::class, 'canvas_template' ), 99 );
		add_filter( 'body_class', array( self::class, 'body_class' ) );
		add_filter( 'wp_resource_hints', array( self::class, 'resource_hints' ), 10, 2 );
		add_filter( 'pre_get_document_title', array( self::class, 'document_title' ), 20 );
		add_action( 'wp_head', array( self::class, 'meta_description' ), 2 );
	}

	/**
	 * The story's SEO post id, when Story Studio (not an SEO plugin) should output SEO tags.
	 */
	private static function seo_post_id(): int {
		if ( ! is_singular() || Publisher::seo_plugin_active() ) {
			return 0;
		}
		$post_id = (int) get_queried_object_id();
		return self::is_story( $post_id ) ? $post_id : 0;
	}

	/**
	 * Use the story's SEO title for the document title.
	 *
	 * @param string $title Title from other filters.
	 */
	public static function document_title( string $title ): string {
		$post_id = self::seo_post_id();
		$seo     = $post_id ? trim( (string) get_post_meta( $post_id, '_ass_seo_title', true ) ) : '';
		return '' !== $seo ? $seo : $title;
	}

	/**
	 * Output the story's meta description.
	 */
	public static function meta_description(): void {
		$post_id     = self::seo_post_id();
		$description = $post_id ? trim( (string) get_post_meta( $post_id, '_ass_seo_description', true ) ) : '';
		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
	}

	/**
	 * Is a post a story?
	 *
	 * @param int $post_id Post.
	 */
	public static function is_story( int $post_id ): bool {
		return $post_id > 0 && '' !== (string) get_post_meta( $post_id, WpStoryStore::META, true );
	}

	/**
	 * Render (cached per request).
	 *
	 * @param int $post_id Post.
	 * @return array{html: string, css: string, webfonts: string[], script: bool}|null
	 */
	public static function render( int $post_id ): ?array {
		if ( isset( self::$cache[ $post_id ] ) ) {
			return self::$cache[ $post_id ];
		}
		$story = Plugin::stories()->get( $post_id );
		if ( null === $story || empty( $story['snapshot'] ) ) {
			return null;
		}
		$lang = (string) get_post_meta( $post_id, '_ass_language', true );
		$out  = StoryService::render_story(
			$story,
			array(
				'key'     => (string) $post_id,
				'lang'    => $lang,
				'images'  => array( self::class, 'image' ),
				'credits' => array( self::class, 'credits' ),
				'related' => static fn( array $props ) => self::related( $post_id, $props ),
			)
		);
		/**
		 * Filters rendered story output.
		 *
		 * @param array $out     html, css, webfonts, script.
		 * @param int   $post_id Post id.
		 */
		self::$cache[ $post_id ] = apply_filters( 'advercio_story_studio_render', $out, $post_id );
		return self::$cache[ $post_id ];
	}

	/**
	 * Replace post content with the story.
	 *
	 * @param string $content Content.
	 */
	public static function filter_content( string $content ): string {
		$post_id = (int) get_the_ID();
		if ( ! $post_id || ! self::is_story( $post_id ) || post_password_required( $post_id ) ) {
			return $content;
		}
		// Only replace inside the main loop / singular display, not in excerpts or feeds.
		if ( is_feed() || ! in_the_loop() ) {
			return $content;
		}
		$out = self::render( $post_id );
		if ( null === $out ) {
			return $content;
		}
		if ( ! wp_style_is( 'advercio-story', 'done' ) ) {
			self::enqueue_assets( $out );
		}
		$effects = Settings::get( 'enable_effects' ) ? '' : ' data-ass-no-effects';
		return '<style id="ass-css-' . $post_id . '">' . $out['css'] . '</style>' . ( $effects ? str_replace( '<div class="ass-story', '<div' . $effects . ' class="ass-story', $out['html'] ) : $out['html'] );
	}

	/**
	 * Enqueue base assets on singular stories.
	 */
	public static function enqueue(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! self::is_story( $post_id ) ) {
			return;
		}
		$out = self::render( $post_id );
		if ( null !== $out ) {
			self::enqueue_assets( $out );
		}
	}

	/**
	 * Enqueue stylesheet, optional fonts and the small enhancement script.
	 *
	 * @param array{html: string, css: string, webfonts: string[], script: bool} $out Output.
	 */
	private static function enqueue_assets( array $out ): void {
		wp_enqueue_style( 'advercio-story', ADVERCIO_SS_URL . 'assets/css/story.css', array(), ADVERCIO_SS_VERSION );
		if ( $out['script'] ) {
			wp_enqueue_script(
				'advercio-story',
				ADVERCIO_SS_URL . 'assets/js/story.js',
				array(),
				ADVERCIO_SS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		$fonts = self::google_fonts_url( $out['webfonts'] );
		if ( '' !== $fonts ) {
			wp_enqueue_style( 'advercio-story-fonts', $fonts, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/**
	 * Google Fonts URL when the site opted in.
	 *
	 * @param string[] $webfonts Font specs, e.g. "Mukta:wght@400;700".
	 */
	public static function google_fonts_url( array $webfonts ): string {
		if ( 'google' !== Settings::get( 'web_fonts' ) || ! $webfonts ) {
			return '';
		}
		$families = array();
		foreach ( $webfonts as $spec ) {
			if ( ! preg_match( '/^([A-Za-z0-9 ]{2,60})(?::([0-9;,.ital@wght]{1,60}))?$/', $spec, $m ) ) {
				continue;
			}
			$families[] = 'family=' . str_replace( ' ', '+', trim( $m[1] ) ) . ( isset( $m[2] ) ? ':' . $m[2] : '' );
		}
		return $families ? 'https://fonts.googleapis.com/css2?' . implode( '&', $families ) . '&display=swap' : '';
	}

	/**
	 * Preconnect to Google Fonts when used.
	 *
	 * @param array<int, mixed> $urls URLs.
	 * @param string            $relation Relation.
	 * @return array<int, mixed>
	 */
	public static function resource_hints( array $urls, string $relation ): array {
		if ( 'preconnect' === $relation && wp_style_is( 'advercio-story-fonts', 'enqueued' ) ) {
			$urls[] = array(
				'href'        => 'https://fonts.gstatic.com',
				'crossorigin' => 'anonymous',
			);
		}
		return $urls;
	}

	/**
	 * Image attributes from an image value (attachments get srcset/sizes).
	 *
	 * @param array<string, mixed> $image Image value.
	 * @param string               $size Size.
	 * @return array<string, mixed>|null
	 */
	public static function image( array $image, string $size ): ?array {
		$id = (int) ( $image['id'] ?? 0 );
		if ( $id && wp_attachment_is_image( $id ) ) {
			$src = wp_get_attachment_image_src( $id, $size );
			if ( ! $src ) {
				return null;
			}
			$alt    = isset( $image['alt'] ) ? (string) $image['alt'] : (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			$attrs  = array(
				'src'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => $alt,
			);
			$srcset = wp_get_attachment_image_srcset( $id, $size );
			if ( $srcset ) {
				$attrs['srcset'] = $srcset;
				$attrs['sizes']  = 'full' === $size ? '100vw' : '(max-width: 1200px) 100vw, 1200px';
			}
			return $attrs;
		}
		return null;
	}

	/**
	 * Credit and source stored on an attachment (Story Studio media fields).
	 *
	 * @param int $id Attachment id.
	 * @return array{credit: string, source: string}
	 */
	public static function credits( int $id ): array {
		return array(
			'credit' => (string) get_post_meta( $id, '_ass_credit', true ),
			'source' => (string) get_post_meta( $id, '_ass_source', true ),
		);
	}

	/**
	 * Related stories for the related-stories element.
	 *
	 * @param int                  $post_id Current post.
	 * @param array<string, mixed> $props Element props.
	 * @return array<int, array<string, mixed>>
	 */
	public static function related( int $post_id, array $props ): array {
		$args = array(
			'post_type'           => get_post_type( $post_id ),
			'posts_per_page'      => max( 1, min( 12, (int) ( $props['count'] ?? 3 ) ) ),
			'post__not_in'        => array( $post_id ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'post_status'         => 'publish',
		);
		$mode = $props['mode'] ?? 'category';
		if ( 'category' === $mode ) {
			$cats = wp_get_post_categories( $post_id );
			if ( $cats ) {
				$args['category__in'] = $cats;
			}
		} elseif ( 'tag' === $mode ) {
			$tags = wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) );
			if ( $tags ) {
				$args['tag__in'] = $tags;
			}
		}
		if ( ! empty( $props['storiesOnly'] ) ) {
			$args['meta_key'] = WpStoryStore::META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		$cards = array();
		foreach ( get_posts( $args ) as $p ) {
			$card  = array(
				'title' => get_the_title( $p ),
				'url'   => (string) get_permalink( $p ),
			);
			$thumb = (int) get_post_thumbnail_id( $p );
			if ( $thumb ) {
				$card['image'] = array( 'id' => $thumb );
			}
			$cards[] = $card;
		}
		return $cards;
	}

	/**
	 * Optional full-width canvas template.
	 *
	 * @param string $template Template path.
	 */
	public static function canvas_template( string $template ): string {
		if ( ! is_singular() ) {
			return $template;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! self::is_story( $post_id ) ) {
			return $template;
		}
		$mode  = Settings::get( 'display_mode' );
		$story = Plugin::stories()->get( $post_id );
		$tmode = $story['snapshot']['settings']['displayMode'] ?? 'inherit';
		if ( 'inherit' !== $tmode ) {
			$mode = $tmode;
		}
		$override = (string) get_post_meta( $post_id, '_ass_display_mode', true );
		if ( in_array( $override, array( 'content', 'canvas' ), true ) ) {
			$mode = $override;
		}
		return 'canvas' === $mode ? ADVERCIO_SS_DIR . 'frontend/canvas.php' : $template;
	}

	/**
	 * Body class for story posts.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( array $classes ): array {
		if ( is_singular() && self::is_story( (int) get_queried_object_id() ) ) {
			$classes[] = 'ass-story-page';
		}
		return $classes;
	}
}
