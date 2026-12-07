<?php
/**
 * Story service: template assignment, content, overrides and migration.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Render\Renderer;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Templates\TemplateDiff;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * Coordinates stories. A story keeps a frozen snapshot of its template, so
 * editing the source template never changes a story until the user explicitly
 * migrates it.
 */
final class StoryService {

	/**
	 * Constructor.
	 *
	 * @param StoryStore      $stories Story store.
	 * @param TemplateService $templates Template service.
	 */
	public function __construct( private StoryStore $stories, private TemplateService $templates ) {}

	/**
	 * Get story.
	 *
	 * @param int $post_id Post.
	 * @return array<string, mixed>|null
	 */
	public function get( int $post_id ): ?array {
		return $this->stories->get( $post_id );
	}

	/**
	 * Attach a template to a post, creating story data with a frozen snapshot.
	 *
	 * @param int                  $post_id Post id.
	 * @param int                  $template_id Template record id.
	 * @param array<string, mixed> $values Initial values.
	 * @return array{ok: bool, story: array<string, mixed>|null, report: ValidationReport}
	 */
	public function assign_template( int $post_id, int $template_id, array $values = array() ): array {
		$report = new ValidationReport();
		$record = $this->templates->store()->find( $template_id );
		if ( null === $record ) {
			$report->error( 'template', 'Template not found.' );
			return array(
				'ok'     => false,
				'story'  => null,
				'report' => $report,
			);
		}
		$existing = $this->stories->get( $post_id );
		$snapshot = $record['doc'];
		$story    = array(
			'schemaVersion' => StoryData::SCHEMA_VERSION,
			'template'      => array(
				'postId'  => $template_id,
				'id'      => $record['uid'],
				'version' => $record['version'],
			),
			'snapshot'      => $snapshot,
			'assets'        => $record['assets'] ?? array(),
			'values'        => StoryData::sanitize_values( $snapshot, ! empty( $values ) ? $values : ( $existing['values'] ?? array() ), $report ),
			'overrides'     => array(
				'nodes'  => array(),
				'tokens' => array( 'colors' => array() ),
			),
			'orphans'       => $existing['orphans'] ?? array(),
			'previous'      => $existing ? self::rollback_point( $existing ) : null,
			'source'        => $existing['source'] ?? null,
			'updatedAt'     => gmdate( 'c' ),
		);
		$this->stories->put( $post_id, $story );
		$this->templates->touch_used( $template_id );
		return array(
			'ok'     => true,
			'story'  => $story,
			'report' => $report,
		);
	}

	/**
	 * Update content values, overrides and/or the source document.
	 *
	 * @param int                  $post_id Post.
	 * @param array<string, mixed> $changes values|overrides|source.
	 * @return array{ok: bool, story: array<string, mixed>|null, report: ValidationReport}
	 */
	public function update( int $post_id, array $changes ): array {
		$report = new ValidationReport();
		$story  = $this->stories->get( $post_id );
		if ( null === $story ) {
			$report->error( 'story', 'This post has no story data yet. Choose a template first.' );
			return array(
				'ok'     => false,
				'story'  => null,
				'report' => $report,
			);
		}
		if ( array_key_exists( 'values', $changes ) ) {
			$story['values'] = StoryData::sanitize_values( $story['snapshot'], $changes['values'], $report );
		}
		if ( array_key_exists( 'overrides', $changes ) ) {
			$story['overrides'] = StoryData::sanitize_overrides( $story['snapshot'], $changes['overrides'], $report );
		}
		if ( array_key_exists( 'source', $changes ) && ( is_array( $changes['source'] ) || null === $changes['source'] ) ) {
			$story['source'] = $changes['source'];
		}
		$story['updatedAt'] = gmdate( 'c' );
		$this->stories->put( $post_id, $story );
		return array(
			'ok'     => true,
			'story'  => $story,
			'report' => $report,
		);
	}

	/**
	 * Preview a migration to the template's latest (or a given) version.
	 *
	 * @param int         $post_id Post.
	 * @param string|null $version Target version (null: latest).
	 * @return array<string, mixed>
	 */
	public function migration_preview( int $post_id, ?string $version = null ): array {
		$story = $this->stories->get( $post_id );
		if ( null === $story ) {
			return array( 'ok' => false );
		}
		$target = $this->target_doc( $story, $version );
		if ( null === $target ) {
			return array(
				'ok'      => false,
				'message' => 'The source template or version no longer exists.',
			);
		}
		$diff                   = TemplateDiff::compare( $story['snapshot'], $target );
		$carry                  = $this->carry_over( $story, $target );
		$diff['ok']             = true;
		$diff['valuesKept']     = array_keys( $carry['values'] );
		$diff['valuesOrphaned'] = array_keys( $carry['orphans'] );
		$diff['overridesKept']  = array_keys( $carry['overrides']['nodes'] );
		$diff['overridesLost']  = array_values( array_diff( array_keys( $story['overrides']['nodes'] ?? array() ), array_keys( $carry['overrides']['nodes'] ) ) );
		$diff['upToDate']       = ( $story['template']['version'] ?? '' ) === ( $target['version'] ?? '' );
		return $diff;
	}

	/**
	 * Explicitly migrate a story to a newer template version.
	 *
	 * @param int         $post_id Post.
	 * @param string|null $version Target version.
	 * @return array{ok: bool, story: array<string, mixed>|null, report: ValidationReport}
	 */
	public function migrate( int $post_id, ?string $version = null ): array {
		$report = new ValidationReport();
		$story  = $this->stories->get( $post_id );
		$target = null === $story ? null : $this->target_doc( $story, $version );
		if ( null === $story || null === $target ) {
			$report->error( 'story', 'Story or target template version not found.' );
			return array(
				'ok'     => false,
				'story'  => null,
				'report' => $report,
			);
		}
		$carry                        = $this->carry_over( $story, $target );
		$record                       = $this->templates->store()->find( (int) $story['template']['postId'] );
		$previous                     = self::rollback_point( $story );
		$story['snapshot']            = $target;
		$story['template']['version'] = $target['version'];
		$story['values']              = $carry['values'];
		$story['overrides']           = $carry['overrides'];
		$story['orphans']             = array_merge( $story['orphans'] ?? array(), $carry['orphans'] );
		$story['assets']              = $record['assets'] ?? ( $story['assets'] ?? array() );
		$story['previous']            = $previous;
		$story['updatedAt']           = gmdate( 'c' );
		$this->stories->put( $post_id, $story );
		return array(
			'ok'     => true,
			'story'  => $story,
			'report' => $report,
		);
	}

	/**
	 * Roll back the last migration or template change.
	 *
	 * @param int $post_id Post.
	 * @return array{ok: bool, story: array<string, mixed>|null, report: ValidationReport}
	 */
	public function rollback( int $post_id ): array {
		$report = new ValidationReport();
		$story  = $this->stories->get( $post_id );
		if ( null === $story || empty( $story['previous'] ) ) {
			$report->error( 'story', 'There is nothing to roll back.' );
			return array(
				'ok'     => false,
				'story'  => $story,
				'report' => $report,
			);
		}
		$prev               = $story['previous'];
		$story['template']  = $prev['template'];
		$story['snapshot']  = $prev['snapshot'];
		$story['values']    = $prev['values'];
		$story['overrides'] = $prev['overrides'];
		$story['assets']    = $prev['assets'] ?? ( $story['assets'] ?? array() );
		$story['previous']  = null;
		$story['updatedAt'] = gmdate( 'c' );
		$this->stories->put( $post_id, $story );
		return array(
			'ok'     => true,
			'story'  => $story,
			'report' => $report,
		);
	}

	/**
	 * Render a story.
	 *
	 * @param int                  $post_id Post.
	 * @param array<string, mixed> $options Renderer options.
	 * @return array{html: string, css: string, webfonts: string[], script: bool}|null
	 */
	public function render( int $post_id, array $options = array() ): ?array {
		$story = $this->stories->get( $post_id );
		if ( null === $story ) {
			return null;
		}
		return self::render_story( $story, $options + array( 'key' => (string) $post_id ) );
	}

	/**
	 * Render story data.
	 *
	 * @param array<string, mixed> $story Story.
	 * @param array<string, mixed> $options Options.
	 * @return array{html: string, css: string, webfonts: string[], script: bool}
	 */
	public static function render_story( array $story, array $options = array() ): array {
		$template = StoryData::apply_overrides( $story['snapshot'], $story['overrides'] ?? array() );
		$values   = $story['values'] ?? array();
		foreach ( $template['placeholders'] ?? array() as $p ) {
			if ( isset( $p['editable'] ) && false === $p['editable'] ) {
				unset( $values[ $p['id'] ] );
			}
		}
		$assets = array();
		foreach ( $story['assets'] ?? array() as $asset_id => $asset ) {
			$assets[ $asset_id ] = $asset;
		}
		return ( new Renderer() )->render( $template, $values, $options + array( 'assets' => $assets ) );
	}

	/**
	 * Completeness report for the composer.
	 *
	 * @param array<string, mixed> $story Story.
	 * @return array<string, mixed>
	 */
	public static function status( array $story ): array {
		$status               = StoryData::completeness( $story['snapshot'], $story['values'] ?? array() );
		$status['unassigned'] = array();
		if ( ! empty( $story['source']['blocks'] ) ) {
			$suggested            = Mapper::suggest( $story['snapshot'], $story['source'] );
			$status['unassigned'] = $suggested['unassigned'];
		}
		return $status;
	}

	/**
	 * Target document for a migration.
	 *
	 * @param array<string, mixed> $story Story.
	 * @param string|null          $version Version.
	 * @return array<string, mixed>|null
	 */
	private function target_doc( array $story, ?string $version ): ?array {
		$id     = (int) ( $story['template']['postId'] ?? 0 );
		$record = $this->templates->store()->find( $id );
		if ( null === $record ) {
			return null;
		}
		if ( null === $version || $version === $record['version'] ) {
			return $record['doc'];
		}
		return $this->templates->store()->get_version( $id, $version );
	}

	/**
	 * Values and overrides that survive a migration.
	 *
	 * @param array<string, mixed> $story Story.
	 * @param array<string, mixed> $target Target doc.
	 * @return array{values: array<string, mixed>, overrides: array<string, mixed>, orphans: array<string, mixed>}
	 */
	private function carry_over( array $story, array $target ): array {
		$report  = new ValidationReport();
		$values  = StoryData::sanitize_values( $target, $story['values'] ?? array(), $report );
		$orphans = array();
		foreach ( $story['values'] ?? array() as $key => $value ) {
			if ( ! array_key_exists( $key, $values ) ) {
				$orphans[ $key ] = $value;
			}
		}
		// Repeater items: keep fields that no longer exist as orphans too.
		foreach ( $target['placeholders'] ?? array() as $p ) {
			if ( 'repeater' !== $p['type'] || ! isset( $story['values'][ $p['id'] ] ) ) {
				continue;
			}
			foreach ( (array) $story['values'][ $p['id'] ] as $i => $item ) {
				foreach ( (array) $item as $field => $value ) {
					if ( '_key' !== $field && ! isset( $values[ $p['id'] ][ $i ][ $field ] ) ) {
						$orphans[ $p['id'] . '[' . $i . '].' . $field ] = $value;
					}
				}
			}
		}
		$overrides = StoryData::sanitize_overrides( $target, $story['overrides'] ?? array(), $report );
		return array(
			'values'    => $values,
			'overrides' => $overrides,
			'orphans'   => $orphans,
		);
	}

	/**
	 * Rollback snapshot of a story.
	 *
	 * @param array<string, mixed> $story Story.
	 * @return array<string, mixed>
	 */
	private static function rollback_point( array $story ): array {
		return array(
			'template'  => $story['template'],
			'snapshot'  => $story['snapshot'],
			'values'    => $story['values'] ?? array(),
			'overrides' => $story['overrides'] ?? array(),
			'assets'    => $story['assets'] ?? array(),
		);
	}
}
