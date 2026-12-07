<?php
/**
 * REST API.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Rest;

use Advercio\StoryStudio\Admin\Export;
use Advercio\StoryStudio\Capabilities;
use Advercio\StoryStudio\Components\ComponentLibrary;
use Advercio\StoryStudio\Packages\PackageImporter;
use Advercio\StoryStudio\Packages\PackageReader;
use Advercio\StoryStudio\Packages\PackageWriter;
use Advercio\StoryStudio\Packages\WpAssetSink;
use Advercio\StoryStudio\Plugin;
use Advercio\StoryStudio\Render\Frontend;
use Advercio\StoryStudio\Render\Renderer;
use Advercio\StoryStudio\Schema\Registry;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Settings;
use Advercio\StoryStudio\Stories\ContentImporter;
use Advercio\StoryStudio\Stories\Mapper;
use Advercio\StoryStudio\Stories\Publisher;
use Advercio\StoryStudio\Stories\StoryData;
use Advercio\StoryStudio\Stories\StoryService;
use Advercio\StoryStudio\Stories\WpStoryStore;
use Advercio\StoryStudio\Support\Staging;
use Advercio\StoryStudio\Templates\TemplateService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers all routes under advercio-story-studio/v1.
 *
 * Every route has a server-side permission callback; the React app's UI
 * permissions are a convenience only.
 */
final class Routes {

	public const NS = 'advercio-story-studio/v1';

	/**
	 * Register routes.
	 */
	public static function register(): void {
		$r = static function ( string $route, string $methods, callable $callback, callable $permission, array $args = array() ): void {
			register_rest_route(
				self::NS,
				$route,
				array(
					'methods'             => $methods,
					'callback'            => $callback,
					'permission_callback' => $permission,
					'args'                => $args,
				)
			);
		};
		$id = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		// Dashboard & schema.
		$r( '/dashboard', WP_REST_Server::READABLE, array( self::class, 'dashboard' ), self::can( Capabilities::VIEW ) );
		$r( '/schema', WP_REST_Server::READABLE, array( self::class, 'schema' ), self::can( Capabilities::VIEW ) );

		// Templates.
		$r( '/templates', WP_REST_Server::READABLE, array( self::class, 'templates_list' ), self::can( Capabilities::VIEW ) );
		$r( '/templates', WP_REST_Server::CREATABLE, array( self::class, 'templates_create' ), self::can( Capabilities::DESIGN_TEMPLATES ) );
		$r( '/templates/(?P<id>\d+)', WP_REST_Server::READABLE, array( self::class, 'templates_get' ), self::can( Capabilities::VIEW ), $id );
		$r( '/templates/(?P<id>\d+)', WP_REST_Server::EDITABLE, array( self::class, 'templates_save' ), self::can( Capabilities::DESIGN_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)', WP_REST_Server::DELETABLE, array( self::class, 'templates_delete' ), self::can( Capabilities::MANAGE_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)/duplicate', WP_REST_Server::CREATABLE, array( self::class, 'templates_duplicate' ), self::can( Capabilities::DESIGN_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)/favorite', WP_REST_Server::CREATABLE, array( self::class, 'templates_favorite' ), self::can( Capabilities::VIEW ), $id );
		$r( '/templates/(?P<id>\d+)/archive', WP_REST_Server::CREATABLE, array( self::class, 'templates_archive' ), self::can( Capabilities::MANAGE_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)/rename', WP_REST_Server::CREATABLE, array( self::class, 'templates_rename' ), self::can( Capabilities::DESIGN_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)/versions/(?P<version>[0-9A-Za-z.+-]+)', WP_REST_Server::READABLE, array( self::class, 'templates_version' ), self::can( Capabilities::VIEW ), $id );
		$r( '/templates/(?P<id>\d+)/restore', WP_REST_Server::CREATABLE, array( self::class, 'templates_restore' ), self::can( Capabilities::DESIGN_TEMPLATES ), $id );
		$r( '/templates/(?P<id>\d+)/export', WP_REST_Server::READABLE, array( self::class, 'templates_export_json' ), self::can( Capabilities::VIEW ), $id );
		$r( '/templates/validate', WP_REST_Server::CREATABLE, array( self::class, 'templates_validate' ), self::can( Capabilities::DESIGN_TEMPLATES ) );
		$r( '/preview', WP_REST_Server::CREATABLE, array( self::class, 'preview' ), self::can( Capabilities::VIEW ) );

		// Import.
		$r( '/import/inspect', WP_REST_Server::CREATABLE, array( self::class, 'import_inspect' ), self::can( Capabilities::IMPORT_TEMPLATES ) );
		$r( '/import/install', WP_REST_Server::CREATABLE, array( self::class, 'import_install' ), self::can( Capabilities::IMPORT_TEMPLATES ) );

		// Content parsing.
		$r( '/content/parse', WP_REST_Server::CREATABLE, array( self::class, 'content_parse' ), self::can( Capabilities::CREATE_STORIES ) );

		// Stories.
		$r( '/stories', WP_REST_Server::READABLE, array( self::class, 'stories_list' ), self::can( Capabilities::CREATE_STORIES ) );
		$r( '/stories', WP_REST_Server::CREATABLE, array( self::class, 'stories_create' ), self::can( Capabilities::CREATE_STORIES ) );
		$r( '/stories/(?P<id>\d+)', WP_REST_Server::READABLE, array( self::class, 'stories_get' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)', WP_REST_Server::EDITABLE, array( self::class, 'stories_save' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)', WP_REST_Server::DELETABLE, array( self::class, 'stories_detach' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/template', WP_REST_Server::CREATABLE, array( self::class, 'stories_template' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/suggest', WP_REST_Server::CREATABLE, array( self::class, 'stories_suggest' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/render', WP_REST_Server::CREATABLE, array( self::class, 'stories_render' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/migration', WP_REST_Server::READABLE, array( self::class, 'stories_migration' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/migrate', WP_REST_Server::CREATABLE, array( self::class, 'stories_migrate' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/rollback', WP_REST_Server::CREATABLE, array( self::class, 'stories_rollback' ), self::can_edit_story(), $id );
		$r( '/stories/(?P<id>\d+)/publish', WP_REST_Server::CREATABLE, array( self::class, 'stories_publish' ), self::can_publish_story(), $id );

		// Reusable components.
		$r( '/components', WP_REST_Server::READABLE, array( self::class, 'components_list' ), self::can( Capabilities::VIEW ) );
		$r( '/components', WP_REST_Server::CREATABLE, array( self::class, 'components_save' ), self::can( Capabilities::DESIGN_TEMPLATES ) );
		$r( '/components/(?P<cid>[A-Za-z0-9_-]{1,64})', WP_REST_Server::DELETABLE, array( self::class, 'components_delete' ), self::can( Capabilities::MANAGE_TEMPLATES ) );

		// Settings.
		$r( '/settings', WP_REST_Server::READABLE, array( self::class, 'settings_get' ), self::can( Capabilities::MANAGE_SETTINGS ) );
		$r( '/settings', WP_REST_Server::EDITABLE, array( self::class, 'settings_save' ), self::can( Capabilities::MANAGE_SETTINGS ) );
	}

	/* ---------------------------------------------------------------- */
	/* Permissions                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Capability check factory.
	 *
	 * @param string $cap Capability.
	 */
	public static function can( string $cap ): callable {
		return static fn() => current_user_can( $cap );
	}

	/**
	 * Story edit check: plugin capability and edit_post on that post.
	 */
	public static function can_edit_story(): callable {
		return static function ( WP_REST_Request $request ): bool {
			$post_id = (int) $request['id'];
			return current_user_can( Capabilities::CREATE_STORIES ) && $post_id > 0 && current_user_can( 'edit_post', $post_id );
		};
	}

	/**
	 * Publish check: plugin capability and the post type's publish capability.
	 */
	public static function can_publish_story(): callable {
		return static function ( WP_REST_Request $request ): bool {
			$post_id = (int) $request['id'];
			$post    = get_post( $post_id );
			if ( ! $post || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( Capabilities::CREATE_STORIES ) ) {
				return false;
			}
			$status = (string) ( $request['status'] ?? 'publish' );
			if ( in_array( $status, array( 'draft', 'pending' ), true ) ) {
				return true;
			}
			$pto = get_post_type_object( $post->post_type );
			return current_user_can( Capabilities::PUBLISH_STORIES ) && $pto && current_user_can( $pto->cap->publish_posts );
		};
	}

	/* ---------------------------------------------------------------- */
	/* Dashboard & schema                                                */
	/* ---------------------------------------------------------------- */

	/**
	 * Dashboard data.
	 */
	public static function dashboard(): WP_REST_Response {
		$templates = Plugin::templates();
		$all       = $templates->list( 'all' );
		$stories   = self::story_posts( array( 'publish', 'draft', 'pending', 'future', 'private' ), 200 );
		$counts    = array(
			'total'     => count( $stories ),
			'draft'     => count( array_filter( $stories, static fn( $p ) => in_array( $p->post_status, array( 'draft', 'pending' ), true ) ) ),
			'published' => count( array_filter( $stories, static fn( $p ) => 'publish' === $p->post_status ) ),
		);
		return new WP_REST_Response(
			array(
				'stories'         => $counts,
				'templates'       => array(
					'installed' => count( $all ),
					'custom'    => count( array_filter( $all, static fn( $t ) => in_array( $t['source'], array( 'custom', 'duplicated' ), true ) ) ),
					'imported'  => count( array_filter( $all, static fn( $t ) => 'imported' === $t['source'] ) ),
					'starter'   => count( array_filter( $all, static fn( $t ) => 'starter' === $t['source'] ) ),
				),
				'recentStories'   => array_map( array( self::class, 'story_summary' ), array_slice( $stories, 0, 6 ) ),
				'recentTemplates' => array_slice( $templates->list( 'recent' ), 0, 6 ),
				'can'             => self::user_caps(),
			)
		);
	}

	/**
	 * Current user's Story Studio capabilities.
	 *
	 * @return array<string, bool>
	 */
	public static function user_caps(): array {
		return array(
			'design'   => current_user_can( Capabilities::DESIGN_TEMPLATES ),
			'manage'   => current_user_can( Capabilities::MANAGE_TEMPLATES ),
			'import'   => current_user_can( Capabilities::IMPORT_TEMPLATES ),
			'create'   => current_user_can( Capabilities::CREATE_STORIES ),
			'publish'  => current_user_can( Capabilities::PUBLISH_STORIES ),
			'settings' => current_user_can( Capabilities::MANAGE_SETTINGS ),
		);
	}

	/**
	 * Element registry for the editor.
	 */
	public static function schema(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'elements' => Registry::data(),
				'styles'   => Registry::styles(),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Templates                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * List templates.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_list( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			Plugin::templates()->list(
				sanitize_key( (string) ( $request['filter'] ?? 'all' ) ),
				sanitize_key( (string) ( $request['category'] ?? '' ) ),
				sanitize_text_field( (string) ( $request['search'] ?? '' ) )
			)
		);
	}

	/**
	 * Create a template (blank or from a document).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$doc = $request['doc'];
		if ( ! is_array( $doc ) ) {
			$user = wp_get_current_user();
			$doc  = TemplateService::blank( sanitize_text_field( (string) ( $request['name'] ?? __( 'Untitled template', 'advercio-story-studio' ) ) ), $user->display_name );
			if ( ! empty( $request['category'] ) ) {
				$doc['category'] = sanitize_key( (string) $request['category'] );
			}
		}
		$result = Plugin::templates()->create( $doc, 'custom' );
		return self::result( $result['ok'], $result['report'], array( 'id' => $result['id'] ) );
	}

	/**
	 * Get a template with versions.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$record = Plugin::templates()->store()->find( (int) $request['id'] );
		if ( null === $record ) {
			return new WP_Error( 'ass_not_found', __( 'Template not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		$usage = Plugin::templates()->store()->usage_count( (int) $request['id'] );
		return new WP_REST_Response(
			array(
				'summary'  => TemplateService::summary( $record, $usage ),
				'doc'      => $record['doc'],
				'assets'   => (object) $record['assets'],
				'versions' => Plugin::templates()->store()->versions( (int) $request['id'] ),
				'export'   => array(
					'zip'  => Export::url( (int) $request['id'], 'zip' ),
					'json' => Export::url( (int) $request['id'], 'json' ),
				),
			)
		);
	}

	/**
	 * Save a template.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = Plugin::templates()->save(
			(int) $request['id'],
			$request['doc'],
			sanitize_key( (string) ( $request['bump'] ?? 'patch' ) ),
			sanitize_text_field( (string) ( $request['note'] ?? '' ) )
		);
		return self::result(
			$result['ok'],
			$result['report'],
			array(
				'changed'  => $result['changed'],
				'doc'      => $result['template'],
				'versions' => Plugin::templates()->store()->versions( (int) $request['id'] ),
			)
		);
	}

	/**
	 * Delete (with dependency check).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = Plugin::templates()->delete( (int) $request['id'] );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'ass_in_use', $r['message'], array( 'status' => 409, 'usage' => $r['usage'] ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Duplicate.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = Plugin::templates()->duplicate( (int) $request['id'], sanitize_text_field( (string) ( $request['name'] ?? '' ) ) );
		return self::result( $r['ok'], $r['report'], array( 'id' => $r['id'] ) );
	}

	/**
	 * Favourite toggle.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_favorite( WP_REST_Request $request ): WP_REST_Response {
		Plugin::templates()->set_favorite( (int) $request['id'], (bool) $request['favorite'] );
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Archive / restore.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_archive( WP_REST_Request $request ): WP_REST_Response {
		Plugin::templates()->set_archived( (int) $request['id'], (bool) $request['archived'] );
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Rename.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_rename( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = Plugin::templates()->rename( (int) $request['id'], sanitize_text_field( (string) $request['name'] ) );
		return self::result( $r['ok'], $r['report'], array() );
	}

	/**
	 * A specific version.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_version( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$doc = Plugin::templates()->store()->get_version( (int) $request['id'], (string) $request['version'] );
		if ( null === $doc ) {
			return new WP_Error( 'ass_not_found', __( 'Version not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'doc' => $doc ) );
	}

	/**
	 * Restore a version.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_restore( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = Plugin::templates()->restore_version( (int) $request['id'], sanitize_text_field( (string) $request['version'] ) );
		return self::result( $r['ok'], $r['report'], array( 'doc' => $r['template'] ) );
	}

	/**
	 * Export JSON package.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_export_json( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$record = Plugin::templates()->store()->find( (int) $request['id'] );
		if ( null === $record ) {
			return new WP_Error( 'ass_not_found', __( 'Template not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		$writer = new PackageWriter( new WpAssetSink(), ADVERCIO_SS_VERSION );
		return new WP_REST_Response(
			array(
				'filename' => sanitize_file_name( $record['uid'] . '-' . $record['version'] . '.atp.json' ),
				'json'     => $writer->to_json( $record['doc'], $record['assets'] ),
			)
		);
	}

	/**
	 * Validate an unsaved document.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function templates_validate( WP_REST_Request $request ): WP_REST_Response {
		$r = Plugin::templates()->validate( $request['doc'] );
		return new WP_REST_Response( $r['report']->to_array() + array( 'doc' => $r['template'] ) );
	}

	/**
	 * Render a document (template mode or with sample values).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$doc = $request['doc'];
		if ( ! is_array( $doc ) && ! empty( $request['templateId'] ) ) {
			$record = Plugin::templates()->store()->find( (int) $request['templateId'] );
			$doc    = $record['doc'] ?? null;
			$assets = $record['assets'] ?? array();
		}
		$r = Plugin::templates()->validate( $doc );
		if ( null === $r['template'] ) {
			return new WP_Error( 'ass_invalid', __( 'The template is not valid.', 'advercio-story-studio' ), array( 'status' => 400, 'validation' => $r['report']->to_array() ) );
		}
		$values = StoryData::sanitize_values( $r['template'], $request['values'] ?? array(), new ValidationReport() );
		$out    = ( new Renderer() )->render(
			$r['template'],
			$values,
			array(
				'mode'   => $values ? 'story' : 'template',
				'key'    => 'preview',
				'images' => array( Frontend::class, 'image' ),
				'credits' => array( Frontend::class, 'credits' ),
				'assets' => $assets ?? self::assets_param( $request['assets'] ?? array() ),
			)
		);
		return new WP_REST_Response( $out + array( 'fontsUrl' => Frontend::google_fonts_url( $out['webfonts'] ) ) );
	}

	/**
	 * Sanitise an asset map sent by the designer.
	 *
	 * @param mixed $assets Raw.
	 * @return array<string, array{id: int, url: string}>
	 */
	private static function assets_param( mixed $assets ): array {
		$out = array();
		foreach ( (array) $assets as $key => $asset ) {
			if ( is_string( $key ) && is_array( $asset ) ) {
				$out[ $key ] = array(
					'id'  => (int) ( $asset['id'] ?? 0 ),
					'url' => esc_url_raw( (string) ( $asset['url'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------- */
	/* Import                                                            */
	/* ---------------------------------------------------------------- */

	/**
	 * Inspect an uploaded/pasted package.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function import_inspect( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$files = $request->get_file_params();
		if ( ! empty( $files['file'] ) ) {
			$file = $files['file'];
			if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
				return new WP_Error( 'ass_upload', __( 'The upload failed.', 'advercio-story-studio' ), array( 'status' => 400 ) );
			}
			$name = strtolower( (string) $file['name'] );
			if ( str_ends_with( $name, '.zip' ) ) {
				$read = PackageReader::from_zip( $file['tmp_name'] );
			} elseif ( str_ends_with( $name, '.json' ) ) {
				if ( filesize( $file['tmp_name'] ) > PackageReader::MAX_JSON_BYTES ) {
					return new WP_Error( 'ass_upload', __( 'JSON files must be smaller than 2 MB.', 'advercio-story-studio' ), array( 'status' => 400 ) );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Uploaded temp file.
				$read = PackageReader::from_json( (string) file_get_contents( $file['tmp_name'] ) );
			} else {
				return new WP_Error( 'ass_upload', __( 'Upload a .zip or .json template package.', 'advercio-story-studio' ), array( 'status' => 400 ) );
			}
		} else {
			$read = PackageReader::from_json( (string) $request['json'] );
		}
		$importer = new PackageImporter( Plugin::templates(), new WpAssetSink() );
		$info     = $importer->inspect( $read['package'], $read['report'] );
		if ( ! empty( $info['installable'] ) && null !== $read['package'] ) {
			$info['token'] = Staging::put( $read['package'] );
		}
		$info['fontsUrl'] = isset( $info['preview'] ) ? Frontend::google_fonts_url( $info['preview']['webfonts'] ) : '';
		return new WP_REST_Response( $info );
	}

	/**
	 * Install a staged package after explicit confirmation.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function import_install( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$token   = (string) $request['token'];
		$package = Staging::get( $token );
		if ( null === $package ) {
			return new WP_Error( 'ass_expired', __( 'The inspected package has expired. Please upload it again.', 'advercio-story-studio' ), array( 'status' => 410 ) );
		}
		if ( true !== (bool) $request['confirm'] ) {
			return new WP_Error( 'ass_confirm', __( 'Installation must be confirmed.', 'advercio-story-studio' ), array( 'status' => 400 ) );
		}
		$mode = in_array( $request['mode'], array( 'new', 'copy', 'update' ), true ) ? (string) $request['mode'] : 'new';
		if ( 'update' === $mode && ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			return new WP_Error( 'ass_forbidden', __( 'Updating an existing template requires template management permission.', 'advercio-story-studio' ), array( 'status' => 403 ) );
		}
		$importer = new PackageImporter( Plugin::templates(), new WpAssetSink() );
		$result   = $importer->install( $package, $mode );
		if ( $result['ok'] ) {
			Staging::delete( $token );
		}
		return self::result( $result['ok'], $result['report'], array( 'id' => $result['id'], 'mode' => $result['mode'] ) );
	}

	/* ---------------------------------------------------------------- */
	/* Content                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Parse TXT / Markdown / DOCX into a content document.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function content_parse( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$files = $request->get_file_params();
		if ( ! empty( $files['file'] ) ) {
			$file = $files['file'];
			if ( ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > 10 * MB_IN_BYTES ) {
				return new WP_Error( 'ass_upload', __( 'The upload failed or the file is larger than 10 MB.', 'advercio-story-studio' ), array( 'status' => 400 ) );
			}
			$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'txt', 'md', 'markdown', 'docx' ), true ) ) {
				return new WP_Error( 'ass_upload', __( 'Supported files: .txt, .md and .docx.', 'advercio-story-studio' ), array( 'status' => 400 ) );
			}
			if ( 'docx' === $ext ) {
				$result = ContentImporter::docx( $file['tmp_name'] );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Uploaded temp file.
				$result = ContentImporter::parse( $ext, (string) file_get_contents( $file['tmp_name'] ) );
			}
		} else {
			$format = in_array( $request['format'], array( 'txt', 'md' ), true ) ? (string) $request['format'] : 'md';
			$result = ContentImporter::parse( $format, (string) $request['text'] );
		}
		return new WP_REST_Response( $result );
	}

	/* ---------------------------------------------------------------- */
	/* Stories                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Story posts.
	 *
	 * @param string[] $statuses Statuses.
	 * @param int      $limit Limit.
	 * @return \WP_Post[]
	 */
	private static function story_posts( array $statuses, int $limit ): array {
		return get_posts(
			array(
				'post_type'      => WpStoryStore::post_types(),
				'post_status'    => $statuses,
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'meta_key'       => WpStoryStore::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
	}

	/**
	 * Story list item.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	public static function story_summary( \WP_Post $post ): array {
		$tid    = (int) get_post_meta( $post->ID, '_ass_template_id', true );
		$record = $tid ? Plugin::templates()->store()->find( $tid ) : null;
		$story  = Plugin::stories()->get( $post->ID );
		return array(
			'id'              => $post->ID,
			'title'           => get_the_title( $post ),
			'status'          => $post->post_status,
			'type'            => $post->post_type,
			'modified'        => mysql_to_rfc3339( $post->post_modified_gmt ),
			'author'          => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'templateId'      => $tid,
			'templateName'    => $record['name'] ?? ( $story['snapshot']['name'] ?? '' ),
			'templateVersion' => $story['template']['version'] ?? '',
			'latestVersion'   => $record['version'] ?? '',
			'editLink'        => get_edit_post_link( $post->ID, 'raw' ),
			'viewLink'        => get_permalink( $post ),
			'canEdit'         => current_user_can( 'edit_post', $post->ID ),
		);
	}

	/**
	 * List stories.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_list( WP_REST_Request $request ): WP_REST_Response {
		$status = sanitize_key( (string) ( $request['status'] ?? '' ) );
		$list   = in_array( $status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ? array( $status ) : array( 'publish', 'draft', 'pending', 'future', 'private' );
		$posts  = array_filter( self::story_posts( $list, 200 ), static fn( $p ) => current_user_can( 'edit_post', $p->ID ) );
		return new WP_REST_Response( array_values( array_map( array( self::class, 'story_summary' ), $posts ) ) );
	}

	/**
	 * Create a story (new post/page, or attach to an existing one).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['postId'];
		if ( $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) || ! in_array( get_post_type( $post_id ), WpStoryStore::post_types(), true ) ) {
				return new WP_Error( 'ass_forbidden', __( 'You cannot edit that post.', 'advercio-story-studio' ), array( 'status' => 403 ) );
			}
		} else {
			$type    = in_array( $request['postType'], array( 'post', 'page' ), true ) ? (string) $request['postType'] : (string) Settings::get( 'default_post_type' );
			$created = Publisher::create( $type, (string) ( $request['title'] ?? __( 'Untitled story', 'advercio-story-studio' ) ) );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$post_id = $created;
		}
		if ( ! empty( $request['language'] ) ) {
			update_post_meta( $post_id, '_ass_language', sanitize_key( (string) $request['language'] ) );
		}
		$template_id = (int) $request['templateId'];
		if ( $template_id ) {
			$values = array( 'title' => get_the_title( $post_id ) );
			$r      = Plugin::stories()->assign_template( $post_id, $template_id, $values );
			if ( ! $r['ok'] ) {
				return self::result( false, $r['report'], array() );
			}
		}
		return new WP_REST_Response( array( 'id' => $post_id ), 201 );
	}

	/**
	 * Full story state for the composer.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'ass_not_found', __( 'Post not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		$story  = Plugin::stories()->get( $post_id );
		$record = null !== $story ? Plugin::templates()->store()->find( (int) $story['template']['postId'] ) : null;
		$pto    = get_post_type_object( $post->post_type );
		return new WP_REST_Response(
			array(
				'post'          => array(
					'id'             => $post_id,
					'type'           => $post->post_type,
					'title'          => $post->post_title,
					'excerpt'        => $post->post_excerpt,
					'status'         => $post->post_status,
					'slug'           => $post->post_name,
					'date'           => mysql_to_rfc3339( $post->post_date ),
					'author'         => (int) $post->post_author,
					'categories'     => 'post' === $post->post_type ? wp_get_post_categories( $post_id ) : array(),
					'tags'           => 'post' === $post->post_type ? wp_get_post_tags( $post_id, array( 'fields' => 'names' ) ) : array(),
					'featuredImage'  => (int) get_post_thumbnail_id( $post_id ),
					'language'       => (string) get_post_meta( $post_id, '_ass_language', true ),
					'displayMode'    => (string) get_post_meta( $post_id, '_ass_display_mode', true ),
					'seoTitle'       => (string) get_post_meta( $post_id, '_ass_seo_title', true ),
					'seoDescription' => (string) get_post_meta( $post_id, '_ass_seo_description', true ),
					'link'           => get_permalink( $post ),
					'previewLink'    => get_preview_post_link( $post ),
					'editLink'       => get_edit_post_link( $post_id, 'raw' ),
					'canPublish'     => current_user_can( Capabilities::PUBLISH_STORIES ) && $pto && current_user_can( $pto->cap->publish_posts ),
				),
				'story'         => $story,
				'status'        => null !== $story ? StoryService::status( $story ) : null,
				'latestVersion' => $record['version'] ?? null,
				'templateName'  => $record['name'] ?? null,
			)
		);
	}

	/**
	 * Save story values/overrides/source and post fields (autosave and manual save).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$changes = array();
		foreach ( array( 'values', 'overrides', 'source' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request[ $key ];
			}
		}
		$r = Plugin::stories()->update( $post_id, $changes );
		if ( ! $r['ok'] ) {
			return self::result( false, $r['report'], array() );
		}
		$fields = is_array( $request['post'] ) ? $request['post'] : array();
		if ( isset( $fields['displayMode'] ) && in_array( $fields['displayMode'], array( '', 'content', 'canvas' ), true ) ) {
			update_post_meta( $post_id, '_ass_display_mode', $fields['displayMode'] );
		}
		$synced = Publisher::sync( $post_id, $r['story'], $fields );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
		return self::result(
			true,
			$r['report'],
			array(
				'story'  => $r['story'],
				'status' => StoryService::status( $r['story'] ),
				'saved'  => gmdate( 'c' ),
			)
		);
	}

	/**
	 * Remove story data (the post remains).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_detach( WP_REST_Request $request ): WP_REST_Response {
		( new WpStoryStore() )->remove( (int) $request['id'] );
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Assign or change the template.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$values  = is_array( $request['values'] ) ? $request['values'] : array();
		$r       = Plugin::stories()->assign_template( $post_id, (int) $request['templateId'], $values );
		return self::result( $r['ok'], $r['report'], array( 'story' => $r['story'] ) );
	}

	/**
	 * Suggest a content mapping.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_suggest( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$story = Plugin::stories()->get( (int) $request['id'] );
		if ( null === $story ) {
			return new WP_Error( 'ass_no_story', __( 'Choose a template first.', 'advercio-story-studio' ), array( 'status' => 400 ) );
		}
		$doc = is_array( $request['source'] ) ? $request['source'] : ( $story['source'] ?? array() );
		$map = Mapper::suggest( $story['snapshot'], $doc );
		$clean = StoryData::sanitize_values( $story['snapshot'], $map['values'], new ValidationReport() );
		return new WP_REST_Response(
			$map + array(
				'values' => $clean,
				'status' => StoryData::completeness( $story['snapshot'], $clean ),
			)
		);
	}

	/**
	 * Render a story preview with (possibly unsaved) values and overrides.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_render( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$story   = Plugin::stories()->get( $post_id );
		if ( null === $story ) {
			return new WP_Error( 'ass_no_story', __( 'Choose a template first.', 'advercio-story-studio' ), array( 'status' => 400 ) );
		}
		$report = new ValidationReport();
		if ( $request->has_param( 'values' ) ) {
			$story['values'] = StoryData::sanitize_values( $story['snapshot'], $request['values'], $report );
		}
		if ( $request->has_param( 'overrides' ) ) {
			$story['overrides'] = StoryData::sanitize_overrides( $story['snapshot'], $request['overrides'], $report );
		}
		$out = StoryService::render_story(
			$story,
			array(
				'key'      => (string) $post_id,
				'lang'     => (string) get_post_meta( $post_id, '_ass_language', true ),
				'annotate' => true,
				'images'   => array( Frontend::class, 'image' ),
				'credits'  => array( Frontend::class, 'credits' ),
				'related'  => static fn( array $props ) => Frontend::related( $post_id, $props ),
			)
		);
		return new WP_REST_Response(
			$out + array(
				'fontsUrl' => Frontend::google_fonts_url( $out['webfonts'] ),
				'status'   => StoryData::completeness( $story['snapshot'], $story['values'] ),
				'issues'   => $report->to_array(),
			)
		);
	}

	/**
	 * Migration preview.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_migration( WP_REST_Request $request ): WP_REST_Response {
		$version = $request['version'] ? sanitize_text_field( (string) $request['version'] ) : null;
		return new WP_REST_Response( Plugin::stories()->migration_preview( (int) $request['id'], $version ) );
	}

	/**
	 * Apply a migration.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_migrate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$version = $request['version'] ? sanitize_text_field( (string) $request['version'] ) : null;
		$r       = Plugin::stories()->migrate( (int) $request['id'], $version );
		if ( $r['ok'] ) {
			Publisher::sync( (int) $request['id'], $r['story'], array() );
		}
		return self::result( $r['ok'], $r['report'], array( 'story' => $r['story'] ) );
	}

	/**
	 * Roll back.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_rollback( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = Plugin::stories()->rollback( (int) $request['id'] );
		if ( $r['ok'] ) {
			Publisher::sync( (int) $request['id'], $r['story'], array() );
		}
		return self::result( $r['ok'], $r['report'], array( 'story' => $r['story'] ) );
	}

	/**
	 * Publish / change status.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function stories_publish( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request['id'];
		$story   = Plugin::stories()->get( $post_id );
		if ( null === $story ) {
			return new WP_Error( 'ass_no_story', __( 'Choose a template first.', 'advercio-story-studio' ), array( 'status' => 400 ) );
		}
		$status = in_array( $request['status'], array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ? (string) $request['status'] : 'publish';
		if ( 'publish' === $status || 'future' === $status ) {
			$state = StoryData::completeness( $story['snapshot'], $story['values'] ?? array() );
			if ( $state['missingRequired'] && ! $request['force'] ) {
				return new WP_Error(
					'ass_incomplete',
					__( 'Some required fields are empty.', 'advercio-story-studio' ),
					array(
						'status'  => 422,
						'missing' => $state['missingRequired'],
					)
				);
			}
		}
		$fields = is_array( $request['post'] ) ? $request['post'] : array();
		$synced = Publisher::sync( $post_id, $story, $fields, $status );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
		$post = get_post( $post_id );
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'status' => $post ? $post->post_status : $status,
				'link'   => get_permalink( $post_id ),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Components                                                        */
	/* ---------------------------------------------------------------- */

	/**
	 * Component library.
	 */
	public static function components_list(): WP_REST_Response {
		return new WP_REST_Response( ComponentLibrary::all() );
	}

	/**
	 * Save a component.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function components_save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$r = ComponentLibrary::save( $request['component'] );
		return self::result( $r['ok'], $r['report'], array( 'component' => $r['component'] ) );
	}

	/**
	 * Delete a component.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function components_delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! ComponentLibrary::delete( (string) $request['cid'] ) ) {
			return new WP_Error( 'ass_not_found', __( 'Component not found.', 'advercio-story-studio' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/* ---------------------------------------------------------------- */
	/* Settings                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * Settings.
	 */
	public static function settings_get(): WP_REST_Response {
		return new WP_REST_Response( Settings::all() );
	}

	/**
	 * Save settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function settings_save( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Settings::save( (array) $request->get_json_params() ) );
	}

	/* ---------------------------------------------------------------- */
	/* Helpers                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Standard result with validation report.
	 *
	 * @param bool                 $ok Success.
	 * @param ValidationReport     $report Report.
	 * @param array<string, mixed> $data Extra data.
	 */
	private static function result( bool $ok, ValidationReport $report, array $data ): WP_REST_Response|WP_Error {
		if ( ! $ok ) {
			$errors = $report->issues( 'error' );
			return new WP_Error(
				'ass_validation',
				$errors ? $errors[0]['message'] : __( 'The request could not be completed.', 'advercio-story-studio' ),
				array(
					'status'     => 400,
					'validation' => $report->to_array(),
				)
			);
		}
		return new WP_REST_Response( $data + array( 'validation' => $report->to_array() ) );
	}
}
