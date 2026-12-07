<?php
/**
 * Plugin bootstrap.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio;

use Advercio\StoryStudio\Admin\Admin;
use Advercio\StoryStudio\Admin\Export;
use Advercio\StoryStudio\Render\Frontend;
use Advercio\StoryStudio\Rest\Routes;
use Advercio\StoryStudio\Stories\StoryService;
use Advercio\StoryStudio\Stories\WpStoryStore;
use Advercio\StoryStudio\Support\Staging;
use Advercio\StoryStudio\Templates\StarterTemplates;
use Advercio\StoryStudio\Templates\TemplateService;
use Advercio\StoryStudio\Templates\WpTemplateStore;
use Advercio\StoryStudio\Updates\UpdateChecker;

/**
 * Wires services into WordPress.
 */
final class Plugin {

	public const DB_VERSION        = 1;
	public const DB_VERSION_OPTION = 'advercio_story_studio_db_version';
	public const CRON_HOOK         = 'advercio_story_studio_cleanup';

	/**
	 * Template service singleton.
	 *
	 * @var TemplateService|null
	 */
	private static ?TemplateService $templates = null;

	/**
	 * Story service singleton.
	 *
	 * @var StoryService|null
	 */
	private static ?StoryService $stories = null;

	/**
	 * Template service.
	 */
	public static function templates(): TemplateService {
		if ( null === self::$templates ) {
			self::$templates = new TemplateService( new WpTemplateStore(), ADVERCIO_SS_VERSION );
		}
		return self::$templates;
	}

	/**
	 * Story service.
	 */
	public static function stories(): StoryService {
		if ( null === self::$stories ) {
			self::$stories = new StoryService( new WpStoryStore(), self::templates() );
		}
		return self::$stories;
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ), 0 );
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 20 );
		add_action( 'rest_api_init', array( Routes::class, 'register' ) );
		add_action( self::CRON_HOOK, array( Staging::class, 'cleanup' ) );
		Frontend::init();
		if ( is_admin() ) {
			Admin::init();
			Export::init();
		}
		UpdateChecker::init();
	}

	/**
	 * Translations bundled in languages/ (WordPress.org language packs in
	 * wp-content/languages take precedence when present).
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'advercio-story-studio', false, dirname( plugin_basename( ADVERCIO_SS_FILE ) ) . '/languages' );
	}

	/**
	 * Register post types and meta.
	 */
	public static function register(): void {
		WpTemplateStore::register();
		WpStoryStore::register();
		foreach ( WpStoryStore::post_types() as $type ) {
			foreach ( array( '_ass_language', '_ass_display_mode', '_ass_seo_title', '_ass_seo_description' ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => false,
						'sanitize_callback' => 'sanitize_text_field',
						'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
					)
				);
			}
		}
		// Media credit/source shown in captions; editable via the media REST API.
		foreach ( array( '_ass_credit', '_ass_source' ) as $key ) {
			register_post_meta(
				'attachment',
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
				)
			);
		}
	}

	/**
	 * Activation: capabilities, roles, starter templates. Never deletes anything.
	 */
	public static function activate(): void {
		Capabilities::install();
		self::register();
		StarterTemplates::install( self::templates() );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: only unschedules cron. Content, templates, roles and settings stay.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Re-run idempotent installation after updates.
	 */
	public static function maybe_upgrade(): void {
		$stored = (int) get_option( self::DB_VERSION_OPTION, 0 );
		$plugin = (string) get_option( 'advercio_story_studio_plugin_version', '' );
		if ( $stored >= self::DB_VERSION && ADVERCIO_SS_VERSION === $plugin ) {
			return;
		}
		Capabilities::install();
		StarterTemplates::install( self::templates() );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		update_option( 'advercio_story_studio_plugin_version', ADVERCIO_SS_VERSION, false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}
}
