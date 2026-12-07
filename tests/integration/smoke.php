<?php
/**
 * WordPress integration smoke test.
 *
 * Runs inside a real WordPress installation with the plugin active:
 *
 *   wp eval-file tests/integration/smoke.php
 *
 * It exercises the REST API through rest_do_request() as different users
 * (capabilities, imports, stories, publishing, migration, settings) and
 * prints one PASS/FAIL line per check. Exit code 1 on any failure.
 * It creates test users, templates and posts and expects a freshly installed
 * site: run it only on a throwaway site. bin/wp-smoke.sh creates one with
 * Docker, installs the packaged release ZIP and runs this file.
 *
 * @package Advercio\StoryStudio
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run with: wp eval-file tests/integration/smoke.php\n" );
	exit( 1 );
}

// wp eval-file runs this file inside a function, so shared state lives in $GLOBALS.
$GLOBALS['ass_failures'] = 0;
$ass_root                = dirname( __DIR__, 2 );

/**
 * Record a check.
 *
 * @param string $label Label.
 * @param bool   $ok Passed.
 * @param mixed  $detail Detail printed on failure.
 */
function ass_check( string $label, bool $ok, mixed $detail = null ): void {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $ok || null === $detail ? '' : ' — ' . substr( wp_json_encode( $detail, JSON_UNESCAPED_UNICODE ), 0, 400 ) ) . "\n";
	if ( ! $ok ) {
		++$GLOBALS['ass_failures'];
	}
}

/**
 * REST request as a user.
 *
 * @param int    $user User id.
 * @param string $method Method.
 * @param string $route Route below the plugin namespace.
 * @param array  $body JSON body.
 * @return array{status: int, data: mixed}
 */
function ass_rest( int $user, string $method, string $route, array $body = array() ): array {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, '/advercio-story-studio/v1' . $route );
	if ( $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	$response = rest_do_request( $request );
	$data     = rest_get_server()->response_to_data( $response, false );
	return array(
		'status' => $response->get_status(),
		'data'   => $data,
	);
}

/**
 * Create (or reuse) a user with a role.
 *
 * @param string $role Role.
 */
function ass_user( string $role ): int {
	$login    = 'smoke_' . $role;
	$existing = get_user_by( 'login', $login );
	if ( $existing ) {
		return $existing->ID;
	}
	return (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.invalid',
			'role'       => $role,
		)
	);
}

$admin    = (int) ( get_user_by( 'login', 'admin' )->ID ?? 1 );
$managing = ass_user( 'ass_managing_editor' );
$editor   = ass_user( 'editor' );
$reporter = ass_user( 'ass_reporter' );
$designer = ass_user( 'ass_designer' );

// --- Activation state ------------------------------------------------------
ass_check( 'Custom roles exist', null !== get_role( 'ass_designer' ) && null !== get_role( 'ass_reporter' ) && null !== get_role( 'ass_managing_editor' ) );
ass_check( 'Designer cannot publish posts', ! user_can( $designer, 'publish_posts' ) && ! user_can( $designer, 'ass_publish_stories' ) );
ass_check( 'Cleanup cron scheduled', (bool) wp_next_scheduled( 'advercio_story_studio_cleanup' ) );

// --- Read endpoints --------------------------------------------------------
$r = ass_rest( $admin, 'GET', '/templates' );
ass_check( 'GET /templates lists the six starters', 200 === $r['status'] && count( $r['data']['templates'] ?? $r['data'] ) >= 6, $r );
$templates = $r['data']['templates'] ?? $r['data'];
$by_uid    = array();
foreach ( $templates as $t ) {
	$by_uid[ $t['uid'] ] = $t;
}
$hd = $by_uid['advercio.historical-documentary']['id'] ?? 0;
ass_check( 'Historical documentary starter installed', $hd > 0 );

ass_check( 'GET /dashboard', 200 === ass_rest( $reporter, 'GET', '/dashboard' )['status'] );
$r = ass_rest( $designer, 'GET', '/schema' );
ass_check( 'GET /schema returns registry', 200 === $r['status'] && isset( $r['data']['elements']['elements']['heading'] ), array_keys( (array) $r['data'] ) );
ass_check( 'Subscriber cannot use the API', 403 === ass_rest( ass_user( 'subscriber' ), 'GET', '/templates' )['status'] );
ass_check( 'Anonymous cannot use the API', in_array( ass_rest( 0, 'GET', '/templates' )['status'], array( 401, 403 ), true ) );

$r = ass_rest( $admin, 'GET', '/templates/' . $hd );
ass_check( 'GET /templates/{id} includes doc and export URLs', 200 === $r['status'] && isset( $r['data']['doc']['sections'], $r['data']['export']['zip'] ), array_keys( (array) $r['data'] ) );

// --- Capabilities on template writes ----------------------------------------
ass_check( 'Reporter cannot create templates', 403 === ass_rest( $reporter, 'POST', '/templates', array( 'name' => 'Nope' ) )['status'] );
$r = ass_rest( $designer, 'POST', '/templates', array( 'name' => 'Smoke blank' ) );
ass_check( 'Designer creates a blank template', in_array( $r['status'], array( 200, 201 ), true ) && ! empty( $r['data']['id'] ), $r );
$blank = (int) ( $r['data']['id'] ?? 0 );
ass_check( 'Designer cannot delete templates', 403 === ass_rest( $designer, 'DELETE', '/templates/' . $blank )['status'] );

// --- Import ------------------------------------------------------------------
$example = (string) file_get_contents( $ass_root . '/docs/template-format/examples/photo-essay.atp.json' );
$r       = ass_rest( $designer, 'POST', '/import/inspect', array( 'json' => $example ) );
ass_check( 'Inspect example package', 200 === $r['status'] && ! empty( $r['data']['token'] ) && empty( $r['data']['validation']['errors'] ), $r['data']['validation'] ?? $r );
$token = (string) ( $r['data']['token'] ?? '' );
ass_check( 'Install requires confirmation', 400 === ass_rest( $designer, 'POST', '/import/install', array( 'token' => $token ) )['status'] );
ass_check( 'Another user cannot use the staged token', 410 === ass_rest( $managing, 'POST', '/import/install', array( 'token' => $token, 'confirm' => true ) )['status'] );
$r = ass_rest( $designer, 'POST', '/import/install', array( 'token' => $token, 'confirm' => true ) );
ass_check( 'Install example package', 200 === $r['status'] && ! empty( $r['data']['id'] ), $r );
$imported = (int) ( $r['data']['id'] ?? 0 );

$r = ass_rest( $designer, 'POST', '/import/inspect', array( 'json' => $example ) );
ass_check( 'Re-import reports a conflict', ! empty( $r['data']['conflict'] ), $r['data'] ?? $r );
$r2 = ass_rest( $designer, 'POST', '/import/install', array( 'token' => $r['data']['token'] ?? '', 'confirm' => true, 'mode' => 'new' ) );
ass_check( 'Conflict without an explicit choice is refused', 200 !== $r2['status'], $r2 );
$r  = ass_rest( $designer, 'POST', '/import/inspect', array( 'json' => $example ) );
$r2 = ass_rest( $designer, 'POST', '/import/install', array( 'token' => $r['data']['token'] ?? '', 'confirm' => true, 'mode' => 'copy' ) );
ass_check( 'Install as a copy', 200 === $r2['status'] && (int) ( $r2['data']['id'] ?? 0 ) !== $imported, $r2 );

$unsafe = (string) file_get_contents( $ass_root . '/tests/fixtures/packages/invalid-unsafe.atp.json' );
$r      = ass_rest( $designer, 'POST', '/import/inspect', array( 'json' => $unsafe ) );
ass_check( 'Unsafe package is rejected with errors and no token', ! empty( $r['data']['validation']['errors'] ) && empty( $r['data']['token'] ) && false === ( $r['data']['installable'] ?? null ), $r['data'] ?? $r );

// --- Stories ----------------------------------------------------------------
$r = ass_rest( $reporter, 'POST', '/stories', array( 'templateId' => $hd, 'postType' => 'post', 'title' => 'स्मोक टेस्ट कहानी', 'language' => 'hi' ) );
ass_check( 'Reporter creates a story', 201 === $r['status'] && ! empty( $r['data']['id'] ), $r );
$story = (int) ( $r['data']['id'] ?? 0 );

$markdown = (string) file_get_contents( $ass_root . '/tests/fixtures/stories/hindi-story.md' );
$r        = ass_rest( $reporter, 'POST', '/content/parse', array( 'text' => $markdown, 'format' => 'md' ) );
ass_check( 'Parse Hindi Markdown', 200 === $r['status'] && ! empty( $r['data']['doc']['blocks'] ), array_keys( (array) $r['data'] ) );
$parsed = $r['data']['doc'] ?? array();

$r = ass_rest( $reporter, 'POST', '/stories/' . $story . '/suggest', array( 'source' => $parsed ) );
ass_check( 'Suggest a mapping', 200 === $r['status'] && ! empty( $r['data']['values'] ), array_keys( (array) $r['data'] ) );
$values = $r['data']['values'] ?? array();

$r = ass_rest( $reporter, 'PUT', '/stories/' . $story, array( 'values' => $values, 'source' => $parsed, 'post' => array( 'seoTitle' => 'Smoke SEO title', 'seoDescription' => 'Smoke description.' ) ) );
ass_check( 'Save story values', 200 === $r['status'], $r );

$r = ass_rest( $reporter, 'POST', '/stories/' . $story . '/render', array() );
ass_check( 'Render story preview', 200 === $r['status'] && str_contains( (string) ( $r['data']['html'] ?? '' ), 'ass-story' ) && str_contains( (string) $r['data']['html'], 'data-ass-node' ), substr( (string) wp_json_encode( $r['data'] ), 0, 300 ) );

ass_check( 'Reporter cannot publish', 403 === ass_rest( $reporter, 'POST', '/stories/' . $story . '/publish', array( 'status' => 'publish' ) )['status'] );
$r = ass_rest( $reporter, 'POST', '/stories/' . $story . '/publish', array( 'status' => 'pending' ) );
ass_check( 'Reporter submits for review', 200 === $r['status'] && 'pending' === ( $r['data']['status'] ?? '' ), $r );
ass_check( 'Designer cannot edit the reporter\'s story', 403 === ass_rest( $designer, 'GET', '/stories/' . $story )['status'] );

$r = ass_rest( $editor, 'POST', '/stories/' . $story . '/publish', array( 'status' => 'publish' ) );
ass_check( 'Editor publishes', 200 === $r['status'] && 'publish' === ( $r['data']['status'] ?? '' ), $r );
$post = get_post( $story );
ass_check( 'Fallback HTML saved in post_content', $post && str_contains( $post->post_content, 'गोमती' ), $post ? substr( $post->post_content, 0, 200 ) : null );

// --- Front end --------------------------------------------------------------
wp_set_current_user( 0 );
// ASS_SMOKE_BASE_URL lets a WP-CLI container reach the web server by its own host name.
$base  = getenv( 'ASS_SMOKE_BASE_URL' ) ? rtrim( (string) getenv( 'ASS_SMOKE_BASE_URL' ), '/' ) : untrailingslashit( home_url() );
$home  = wp_parse_url( home_url() );
$front = wp_remote_get(
	$base . '/?p=' . $story,
	array(
		'timeout'     => 20,
		'redirection' => 0,
		// Present the site's own host so WordPress does not redirect to it.
		'headers'     => array( 'Host' => $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) ),
	)
);
$html  = is_wp_error( $front ) ? '' : (string) wp_remote_retrieve_body( $front );
ass_check( 'Front end renders the designed story', str_contains( $html, 'class="ass-story' ) && str_contains( $html, 'id="ass-css-' . $story . '"' ), is_wp_error( $front ) ? $front->get_error_message() : substr( $html, 0, 200 ) );
ass_check( 'Front end uses the SEO title', str_contains( $html, '<title>Smoke SEO title' ), null );
ass_check( 'Front end outputs the meta description', str_contains( $html, '<meta name="description" content="Smoke description." />' ), null );
ass_check( 'Front end sets the story language', (bool) preg_match( '/class="ass-story[^"]*"[^>]*lang="hi"|lang="hi"[^>]*class="ass-story/', $html ), null );

// --- Template versions and migration ------------------------------------------
$r   = ass_rest( $designer, 'GET', '/templates/' . $hd );
$doc = $r['data']['doc'] ?? array();
$doc['tokens']['colors']['accent'] = sprintf( '#%06x', wp_rand( 0, 0xffffff ) );
$r = ass_rest( $designer, 'PUT', '/templates/' . $hd, array( 'doc' => $doc, 'bump' => 'minor', 'note' => 'Smoke accent' ) );
ass_check( 'Designer saves a new template version', 200 === $r['status'], $r );
$r = ass_rest( $editor, 'GET', '/stories/' . $story . '/migration' );
ass_check( 'Story reports a migration to the new version keeping all values', 200 === $r['status'] && false === ( $r['data']['identical'] ?? null ) && ( $r['data']['toVersion'] ?? '' ) !== ( $r['data']['fromVersion'] ?? '' ) && array() === ( $r['data']['valuesOrphaned'] ?? null ), $r['data'] ?? $r );
$r = ass_rest( $editor, 'POST', '/stories/' . $story . '/migrate', array() );
ass_check( 'Migrate story', 200 === $r['status'], $r );
$r = ass_rest( $editor, 'POST', '/stories/' . $story . '/rollback', array() );
ass_check( 'Roll back story', 200 === $r['status'], $r );

$r = ass_rest( $managing, 'DELETE', '/templates/' . $hd );
ass_check( 'Deleting a template in use is refused (409)', 409 === $r['status'], $r );
$r = ass_rest( $managing, 'DELETE', '/templates/' . $blank );
ass_check( 'Deleting an unused template works', 200 === $r['status'], $r );

// --- Components and settings ---------------------------------------------------
$r = ass_rest(
	$designer,
	'POST',
	'/components',
	array(
		'component' => array(
			'name' => 'Smoke card',
			'node' => array(
				'type'     => 'container',
				'children' => array( array( 'type' => 'heading', 'props' => array( 'text' => 'Card' ) ) ),
			),
		),
	)
);
ass_check( 'Save a component', 200 === $r['status'] && ! empty( $r['data']['component']['id'] ), $r );
$cid = (string) ( $r['data']['component']['id'] ?? '' );
ass_check( 'Designer cannot delete components', 403 === ass_rest( $designer, 'DELETE', '/components/' . $cid )['status'] );
ass_check( 'Managing editor deletes the component', 200 === ass_rest( $managing, 'DELETE', '/components/' . $cid )['status'] );
ass_check( 'Editor cannot read settings', 403 === ass_rest( $editor, 'GET', '/settings' )['status'] );
$r = ass_rest( $admin, 'PUT', '/settings', array( 'default_language' => 'hi', 'update_repository' => 'https://evil.example.com/x' ) );
ass_check( 'Settings reject a non-GitHub update repository', 200 === $r['status'] && str_starts_with( (string) ( $r['data']['update_repository'] ?? '' ), 'https://github.com/' ), $r['data'] ?? $r );

echo "\n" . ( $GLOBALS['ass_failures'] ? $GLOBALS['ass_failures'] . " check(s) FAILED\n" : "All checks passed\n" );
if ( $GLOBALS['ass_failures'] ) {
	exit( 1 );
}
