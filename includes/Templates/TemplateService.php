<?php
/**
 * Template library service.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

use Advercio\StoryStudio\Schema\TemplateValidator;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Support\Ids;
use Advercio\StoryStudio\Support\Json;
use Advercio\StoryStudio\Support\Semver;

/**
 * Create, edit, version, duplicate, archive and delete templates.
 *
 * Every saved change produces an immutable version snapshot. Stories store
 * their own snapshot, so editing a template never changes existing stories.
 */
final class TemplateService {

	public const SOURCES = array( 'starter', 'custom', 'imported', 'duplicated' );

	/**
	 * Constructor.
	 *
	 * @param TemplateStore $store Store.
	 * @param string        $plugin_version Plugin version.
	 */
	public function __construct( private TemplateStore $store, private string $plugin_version ) {}

	/**
	 * Store accessor.
	 */
	public function store(): TemplateStore {
		return $this->store;
	}

	/**
	 * Validate a document.
	 *
	 * @param mixed $doc Doc.
	 * @return array{template: array<string, mixed>|null, report: ValidationReport, elements: string[]}
	 */
	public function validate( mixed $doc ): array {
		return ( new TemplateValidator( $this->plugin_version ) )->validate( $doc );
	}

	/**
	 * A new blank template document.
	 *
	 * @param string $name Name.
	 * @param string $author Author.
	 * @return array<string, mixed>
	 */
	public static function blank( string $name, string $author = '' ): array {
		return array(
			'schemaVersion' => '1.0',
			'id'            => 'custom.' . Ids::slugify( $name ) . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 ),
			'name'          => $name,
			'description'   => '',
			'author'        => $author,
			'version'       => '1.0.0',
			'category'      => 'general',
			'tokens'        => array(
				'colors'     => array(
					'text'       => '#1a1a1a',
					'background' => '#ffffff',
					'accent'     => '#b5442c',
					'muted'      => '#6b6b6b',
				),
				'fonts'      => array(
					'heading' => array(
						'family'     => 'Georgia, "Times New Roman", serif',
						'devanagari' => '"Noto Serif Devanagari", "Tiro Devanagari Hindi", serif',
					),
					'body'    => array(
						'family'     => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
						'devanagari' => '"Noto Sans Devanagari", Mukta, "Hind", sans-serif',
					),
				),
				'textStyles' => array(),
			),
			'settings'      => array(),
			'placeholders'  => array(),
			'sections'      => array(
				array(
					'id'       => Ids::node( 's' ),
					'type'     => 'section',
					'props'    => array( 'fullBleed' => true ),
					'style'    => array(
						'desktop' => array( 'padding' => '96px 24px' ),
						'mobile'  => array( 'padding' => '48px 16px' ),
					),
					'children' => array(),
				),
			),
		);
	}

	/**
	 * Create a template.
	 *
	 * @param mixed                $doc Document.
	 * @param string               $source Source.
	 * @param array<string, mixed> $extra Extra record fields (assets, thumbnail).
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null}
	 */
	public function create( mixed $doc, string $source = 'custom', array $extra = array() ): array {
		$result = $this->validate( $doc );
		if ( $result['report']->has_errors() || null === $result['template'] ) {
			return array(
				'ok'       => false,
				'id'       => 0,
				'report'   => $result['report'],
				'template' => null,
			);
		}
		$template = $result['template'];
		if ( null !== $this->store->find_by_uid( $template['id'] ) ) {
			$result['report']->error( '$.id', 'A template with id "' . $template['id'] . '" already exists. Import it as a separate copy or as an update.' );
			return array(
				'ok'       => false,
				'id'       => 0,
				'report'   => $result['report'],
				'template' => $template,
			);
		}
		$now = gmdate( 'c' );
		$id  = $this->store->insert(
			array_merge(
				array(
					'uid'       => $template['id'],
					'name'      => $template['name'],
					'category'  => $template['category'],
					'source'    => in_array( $source, self::SOURCES, true ) ? $source : 'custom',
					'status'    => 'active',
					'favorite'  => false,
					'version'   => $template['version'],
					'doc'       => $template,
					'created'   => $now,
					'modified'  => $now,
					'last_used' => '',
					'assets'    => array(),
				),
				$extra
			)
		);
		$this->store->add_version( $id, $template['version'], $template, 'Created' );
		return array(
			'ok'       => true,
			'id'       => $id,
			'report'   => $result['report'],
			'template' => $template,
		);
	}

	/**
	 * Save changes to a template, creating a new version when the design changed.
	 *
	 * @param int    $id Id.
	 * @param mixed  $doc Document.
	 * @param string $bump patch|minor|major.
	 * @param string $note Change note.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null, changed: bool}
	 */
	public function save( int $id, mixed $doc, string $bump = 'patch', string $note = '' ): array {
		$record = $this->store->find( $id );
		$report = new ValidationReport();
		if ( null === $record ) {
			$report->error( '$', 'Template not found.' );
			return array(
				'ok'       => false,
				'id'       => $id,
				'report'   => $report,
				'template' => null,
				'changed'  => false,
			);
		}
		if ( is_array( $doc ) ) {
			$doc['id'] = $record['uid']; // Identity is immutable.
		}
		$result = $this->validate( $doc );
		if ( $result['report']->has_errors() || null === $result['template'] ) {
			return array(
				'ok'       => false,
				'id'       => $id,
				'report'   => $result['report'],
				'template' => null,
				'changed'  => false,
			);
		}
		$template = $result['template'];
		$current  = (string) $record['version'];
		if ( self::fingerprint( $template ) === self::fingerprint( $record['doc'] ) ) {
			return array(
				'ok'       => true,
				'id'       => $id,
				'report'   => $result['report'],
				'template' => $record['doc'],
				'changed'  => false,
			);
		}
		$version             = Semver::compare( $template['version'], $current ) > 0 ? $template['version'] : Semver::bump( $current, in_array( $bump, array( 'major', 'minor', 'patch' ), true ) ? $bump : 'patch' );
		$template['version'] = $version;
		$this->store->update(
			$id,
			array(
				'name'     => $template['name'],
				'category' => $template['category'],
				'version'  => $version,
				'doc'      => $template,
				'modified' => gmdate( 'c' ),
			)
		);
		$this->store->add_version( $id, $version, $template, '' !== $note ? $note : 'Edited' );
		return array(
			'ok'       => true,
			'id'       => $id,
			'report'   => $result['report'],
			'template' => $template,
			'changed'  => true,
		);
	}

	/**
	 * Fingerprint of a template ignoring its version number.
	 *
	 * @param array<string, mixed> $doc Doc.
	 */
	public static function fingerprint( array $doc ): string {
		unset( $doc['version'] );
		return hash( 'sha256', Json::encode( $doc ) );
	}

	/**
	 * Duplicate a template.
	 *
	 * @param int    $id Id.
	 * @param string $name New name.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null}
	 */
	public function duplicate( int $id, string $name = '' ): array {
		$record = $this->store->find( $id );
		if ( null === $record ) {
			$report = new ValidationReport();
			$report->error( '$', 'Template not found.' );
			return array(
				'ok'       => false,
				'id'       => 0,
				'report'   => $report,
				'template' => null,
			);
		}
		$doc            = $record['doc'];
		$doc['name']    = '' !== $name ? $name : $doc['name'] . ' (copy)';
		$doc['id']      = $this->unique_uid( $record['uid'] . '-copy' );
		$doc['version'] = '1.0.0';
		return $this->create( $doc, 'duplicated', array( 'assets' => $record['assets'] ?? array() ) );
	}

	/**
	 * Find a free uid based on a candidate.
	 *
	 * @param string $candidate Candidate.
	 */
	public function unique_uid( string $candidate ): string {
		$candidate = substr( Ids::slugify( $candidate ), 0, 90 );
		$uid       = $candidate;
		$n         = 2;
		while ( null !== $this->store->find_by_uid( $uid ) ) {
			$uid = $candidate . '-' . ( $n++ );
		}
		return $uid;
	}

	/**
	 * Rename.
	 *
	 * @param int    $id Id.
	 * @param string $name Name.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null, changed: bool}
	 */
	public function rename( int $id, string $name ): array {
		$record      = $this->store->find( $id );
		$doc         = $record['doc'] ?? array();
		$doc['name'] = $name;
		return $this->save( $id, $doc, 'patch', 'Renamed' );
	}

	/**
	 * Toggle favourite.
	 *
	 * @param int  $id Id.
	 * @param bool $favorite Favourite.
	 */
	public function set_favorite( int $id, bool $favorite ): void {
		$this->store->update( $id, array( 'favorite' => $favorite ) );
	}

	/**
	 * Archive or restore.
	 *
	 * @param int  $id Id.
	 * @param bool $archived Archived.
	 */
	public function set_archived( int $id, bool $archived ): void {
		$this->store->update( $id, array( 'status' => $archived ? 'archived' : 'active' ) );
	}

	/**
	 * Record that a template was used.
	 *
	 * @param int $id Id.
	 */
	public function touch_used( int $id ): void {
		$this->store->update( $id, array( 'last_used' => gmdate( 'c' ) ) );
	}

	/**
	 * Restore an earlier version as a new version.
	 *
	 * @param int    $id Id.
	 * @param string $version Version.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null, changed: bool}
	 */
	public function restore_version( int $id, string $version ): array {
		$doc = $this->store->get_version( $id, $version );
		if ( null === $doc ) {
			$report = new ValidationReport();
			$report->error( '$', 'Version ' . $version . ' not found.' );
			return array(
				'ok'       => false,
				'id'       => $id,
				'report'   => $report,
				'template' => null,
				'changed'  => false,
			);
		}
		$record         = $this->store->find( $id );
		$doc['version'] = (string) ( $record['version'] ?? '1.0.0' );
		return $this->save( $id, $doc, 'minor', 'Restored version ' . $version );
	}

	/**
	 * Delete with dependency check.
	 *
	 * @param int $id Id.
	 * @return array{ok: bool, message: string, usage: int}
	 */
	public function delete( int $id ): array {
		$usage = $this->store->usage_count( $id );
		if ( $usage > 0 ) {
			return array(
				'ok'      => false,
				'message' => sprintf( 'This template is used by %d stor%s. Archive it instead, or move those stories to another template first.', $usage, 1 === $usage ? 'y' : 'ies' ),
				'usage'   => $usage,
			);
		}
		if ( null === $this->store->find( $id ) ) {
			return array(
				'ok'      => false,
				'message' => 'Template not found.',
				'usage'   => 0,
			);
		}
		$this->store->delete( $id );
		return array(
			'ok'      => true,
			'message' => 'Deleted.',
			'usage'   => 0,
		);
	}

	/**
	 * Filtered list summaries.
	 *
	 * @param string $filter all|starter|mine|imported|duplicated|recent|favorites|archived.
	 * @param string $category Category or ''.
	 * @param string $search Search text.
	 * @return array<int, array<string, mixed>>
	 */
	public function list( string $filter = 'all', string $category = '', string $search = '' ): array {
		$out = array();
		foreach ( $this->store->all() as $r ) {
			$archived = 'archived' === ( $r['status'] ?? 'active' );
			$ok       = match ( $filter ) {
				'archived'   => $archived,
				'starter'    => ! $archived && 'starter' === $r['source'],
				'mine'       => ! $archived && in_array( $r['source'], array( 'custom', 'duplicated' ), true ),
				'imported'   => ! $archived && 'imported' === $r['source'],
				'duplicated' => ! $archived && 'duplicated' === $r['source'],
				'recent'     => ! $archived && ! empty( $r['last_used'] ),
				'favorites'  => ! $archived && ! empty( $r['favorite'] ),
				default      => ! $archived,
			};
			if ( ! $ok ) {
				continue;
			}
			if ( '' !== $category && ( $r['category'] ?? '' ) !== $category ) {
				continue;
			}
			if ( '' !== $search && false === mb_stripos( ( $r['name'] ?? '' ) . ' ' . ( $r['doc']['description'] ?? '' ), $search ) ) {
				continue;
			}
			$out[] = self::summary( $r, $this->store->usage_count( (int) $r['id'] ) );
		}
		if ( 'recent' === $filter ) {
			usort( $out, static fn( $a, $b ) => strcmp( (string) $b['lastUsed'], (string) $a['lastUsed'] ) );
		} else {
			usort( $out, static fn( $a, $b ) => strcmp( (string) $b['modified'], (string) $a['modified'] ) );
		}
		return $out;
	}

	/**
	 * Summary for listings.
	 *
	 * @param array<string, mixed> $r Record.
	 * @param int                  $usage Usage.
	 * @return array<string, mixed>
	 */
	public static function summary( array $r, int $usage = 0 ): array {
		$doc   = $r['doc'] ?? array();
		$count = 0;
		$walk  = function ( array $nodes ) use ( &$walk, &$count ): void {
			foreach ( $nodes as $n ) {
				++$count;
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $doc['sections'] ?? array() );
		return array(
			'id'           => (int) $r['id'],
			'uid'          => $r['uid'],
			'name'         => $r['name'],
			'description'  => $doc['description'] ?? '',
			'author'       => $doc['author'] ?? '',
			'category'     => $r['category'],
			'source'       => $r['source'],
			'status'       => $r['status'] ?? 'active',
			'favorite'     => ! empty( $r['favorite'] ),
			'version'      => $r['version'],
			'modified'     => $r['modified'] ?? '',
			'created'      => $r['created'] ?? '',
			'lastUsed'     => $r['last_used'] ?? '',
			'usage'        => $usage,
			'sections'     => count( $doc['sections'] ?? array() ),
			'elements'     => $count,
			'placeholders' => count( $doc['placeholders'] ?? array() ),
			'thumbnail'    => $r['thumbnail'] ?? '',
			'colors'       => array_slice( array_values( $doc['tokens']['colors'] ?? array() ), 0, 5 ),
		);
	}
}
