<?php
/**
 * Admin menu and React app loader.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Admin;

use Advercio\StoryStudio\Capabilities;
use Advercio\StoryStudio\Rest\Routes;
use Advercio\StoryStudio\Schema\Registry;
use Advercio\StoryStudio\Settings;
use Advercio\StoryStudio\Stories\WpStoryStore;

/**
 * Registers the Story Studio menu. Every page renders the same React app,
 * which picks its view from the page slug.
 */
final class Admin {

	public const SLUG = 'advercio-story-studio';

	/**
	 * Pages: slug suffix => [title, capability, view].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function pages(): array {
		return array(
			''            => array( __( 'Dashboard', 'advercio-story-studio' ), Capabilities::VIEW, 'dashboard' ),
			'-stories'    => array( __( 'Stories', 'advercio-story-studio' ), Capabilities::CREATE_STORIES, 'stories' ),
			'-compose'    => array( __( 'New Story', 'advercio-story-studio' ), Capabilities::CREATE_STORIES, 'compose' ),
			'-library'    => array( __( 'Template Library', 'advercio-story-studio' ), Capabilities::VIEW, 'library' ),
			'-studio'     => array( __( 'Template Studio', 'advercio-story-studio' ), Capabilities::DESIGN_TEMPLATES, 'studio' ),
			'-import'     => array( __( 'Import Templates', 'advercio-story-studio' ), Capabilities::IMPORT_TEMPLATES, 'import' ),
			'-components' => array( __( 'Components', 'advercio-story-studio' ), Capabilities::VIEW, 'components' ),
			'-media'      => array( __( 'Media', 'advercio-story-studio' ), Capabilities::CREATE_STORIES, 'media' ),
			'-settings'   => array( __( 'Settings', 'advercio-story-studio' ), Capabilities::MANAGE_SETTINGS, 'settings' ),
			'-docs'       => array( __( 'Documentation', 'advercio-story-studio' ), Capabilities::VIEW, 'docs' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
	}

	/**
	 * Admin menu.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'Story Studio', 'advercio-story-studio' ),
			__( 'Story Studio', 'advercio-story-studio' ),
			Capabilities::VIEW,
			self::SLUG,
			array( self::class, 'render' ),
			'dashicons-book-alt',
			26
		);
		foreach ( self::pages() as $suffix => $page ) {
			add_submenu_page( self::SLUG, $page[0] . ' ‹ ' . __( 'Story Studio', 'advercio-story-studio' ), $page[0], $page[1], self::SLUG . $suffix, array( self::class, 'render' ) );
		}
	}

	/**
	 * View for the current admin page, or null if it is not ours.
	 */
	public static function current_view(): ?string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		foreach ( self::pages() as $suffix => $def ) {
			if ( self::SLUG . $suffix === $page ) {
				return $def[2];
			}
		}
		return null;
	}

	/**
	 * Page container.
	 */
	public static function render(): void {
		echo '<div class="wrap ass-wrap"><div id="ass-admin-root" class="ass-admin" data-view="' . esc_attr( (string) self::current_view() ) . '">';
		echo '<p class="ass-loading">' . esc_html__( 'Loading Story Studio…', 'advercio-story-studio' ) . '</p>';
		echo '<noscript>' . esc_html__( 'Story Studio needs JavaScript.', 'advercio-story-studio' ) . '</noscript>';
		echo '</div></div>';
	}

	/**
	 * Load the React app only on Story Studio pages.
	 */
	public static function enqueue(): void {
		$view = self::current_view();
		if ( null === $view ) {
			return;
		}
		$asset_file = ADVERCIO_SS_DIR . 'build/admin.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Story Studio admin assets are missing. Run "npm run build" or install a packaged release.', 'advercio-story-studio' ) . '</p></div>';
				}
			);
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_media();
		wp_enqueue_script( 'advercio-story-studio-admin', ADVERCIO_SS_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'advercio-story-studio-admin', 'advercio-story-studio', ADVERCIO_SS_DIR . 'languages' );
		if ( is_readable( ADVERCIO_SS_DIR . 'build/style-admin.css' ) ) {
			wp_enqueue_style( 'advercio-story-studio-admin', ADVERCIO_SS_URL . 'build/style-admin.css', array( 'wp-components' ), $asset['version'] );
			wp_style_add_data( 'advercio-story-studio-admin', 'rtl', 'replace' );
		}
		wp_enqueue_style( 'advercio-story-studio-story', ADVERCIO_SS_URL . 'assets/css/story.css', array(), ADVERCIO_SS_VERSION );

		$user = wp_get_current_user();
		wp_add_inline_script(
			'advercio-story-studio-admin',
			'window.advercioStoryStudio = ' . wp_json_encode(
				array(
					'view'        => $view,
					'version'     => ADVERCIO_SS_VERSION,
					'namespace'   => Routes::NS,
					'adminUrl'    => admin_url( 'admin.php' ),
					'pluginUrl'   => ADVERCIO_SS_URL,
					'storyCss'    => ADVERCIO_SS_URL . 'assets/css/story.css',
					'storyJs'     => ADVERCIO_SS_URL . 'assets/js/story.js',
					'can'         => Routes::user_caps(),
					'user'        => array(
						'id'   => $user->ID,
						'name' => $user->display_name,
					),
					'breakpoints' => Registry::data()['breakpoints'],
					'postTypes'   => array_values( WpStoryStore::post_types() ),
					'settings'    => array(
						'defaultLanguage' => Settings::get( 'default_language' ),
						'defaultPostType' => Settings::get( 'default_post_type' ),
						'webFonts'        => Settings::get( 'web_fonts' ),
					),
					'locale'      => get_user_locale(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * "Edit in Story Studio" row action.
	 *
	 * @param array<string, string> $actions Actions.
	 * @param \WP_Post              $post Post.
	 * @return array<string, string>
	 */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( ! in_array( $post->post_type, WpStoryStore::post_types(), true ) || ! current_user_can( Capabilities::CREATE_STORIES ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$url                 = add_query_arg(
			array(
				'page' => self::SLUG . '-compose',
				'post' => $post->ID,
			),
			admin_url( 'admin.php' )
		);
		$label               = metadata_exists( 'post', $post->ID, WpStoryStore::META ) ? __( 'Edit in Story Studio', 'advercio-story-studio' ) : __( 'Make visual story', 'advercio-story-studio' );
		$actions['ass_edit'] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		return $actions;
	}

	/**
	 * "Visual story" post state in list tables.
	 *
	 * @param array<string, string> $states States.
	 * @param \WP_Post              $post Post.
	 * @return array<string, string>
	 */
	public static function post_states( array $states, \WP_Post $post ): array {
		if ( metadata_exists( 'post', $post->ID, WpStoryStore::META ) ) {
			$states['ass_story'] = __( 'Visual story', 'advercio-story-studio' );
		}
		return $states;
	}
}
