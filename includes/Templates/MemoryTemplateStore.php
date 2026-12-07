<?php
/**
 * In-memory template store (tests and dry runs).
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

/**
 * Non-persistent TemplateStore implementation.
 */
final class MemoryTemplateStore implements TemplateStore {

	/**
	 * Records.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $records = array();

	/**
	 * Versions.
	 *
	 * @var array<int, array<int, array{version: string, created: string, note: string, doc: array<string, mixed>}>>
	 */
	private array $versions = array();

	/**
	 * Usage counts.
	 *
	 * @var array<int, int>
	 */
	public array $usage = array();

	/**
	 * Next id.
	 *
	 * @var int
	 */
	private int $next = 1;

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?array {
		return $this->records[ $id ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $uid Uid.
	 */
	public function find_by_uid( string $uid ): ?array {
		foreach ( $this->records as $r ) {
			if ( $r['uid'] === $uid ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		return array_values( $this->records );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $record Record.
	 */
	public function insert( array $record ): int {
		$id                   = $this->next++;
		$record['id']         = $id;
		$this->records[ $id ] = $record;
		return $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $record Record.
	 */
	public function update( int $id, array $record ): void {
		if ( isset( $this->records[ $id ] ) ) {
			$this->records[ $id ] = array_merge( $this->records[ $id ], $record, array( 'id' => $id ) );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): void {
		unset( $this->records[ $id ], $this->versions[ $id ] );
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
		$this->versions[ $id ][] = array(
			'version' => $version,
			'created' => gmdate( 'c' ),
			'note'    => $note,
			'doc'     => $doc,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function versions( int $id ): array {
		$list = array_map(
			static fn( $v ) => array(
				'version' => $v['version'],
				'created' => $v['created'],
				'note'    => $v['note'],
			),
			$this->versions[ $id ] ?? array()
		);
		return array_reverse( $list );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $id Id.
	 * @param string $version Version.
	 */
	public function get_version( int $id, string $version ): ?array {
		foreach ( $this->versions[ $id ] ?? array() as $v ) {
			if ( $v['version'] === $version ) {
				return $v['doc'];
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Id.
	 */
	public function usage_count( int $id ): int {
		return $this->usage[ $id ] ?? 0;
	}
}
