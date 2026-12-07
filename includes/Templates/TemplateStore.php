<?php
/**
 * Template storage contract.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

/**
 * Persistence for templates and their immutable version snapshots.
 *
 * Record shape:
 *   id (int), uid (string), name, category, source (starter|custom|imported|duplicated),
 *   status (active|archived), favorite (bool), version (string), doc (array),
 *   created (string), modified (string), last_used (string), assets (array<string, array{id:int,url:string}>)
 */
interface TemplateStore {

	/**
	 * Find by numeric id.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Find by template uid.
	 *
	 * @param string $uid Uid.
	 * @return array<string, mixed>|null
	 */
	public function find_by_uid( string $uid ): ?array;

	/**
	 * All records (without full docs is acceptable).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array;

	/**
	 * Insert a record and return its id.
	 *
	 * @param array<string, mixed> $record Record.
	 */
	public function insert( array $record ): int;

	/**
	 * Update a record.
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $record Partial record.
	 */
	public function update( int $id, array $record ): void;

	/**
	 * Delete a record and its versions.
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): void;

	/**
	 * Store an immutable version snapshot.
	 *
	 * @param int                  $id Template id.
	 * @param string               $version Version.
	 * @param array<string, mixed> $doc Doc.
	 * @param string               $note Change note.
	 */
	public function add_version( int $id, string $version, array $doc, string $note ): void;

	/**
	 * Version list (newest first): version, created, note.
	 *
	 * @param int $id Template id.
	 * @return array<int, array{version: string, created: string, note: string}>
	 */
	public function versions( int $id ): array;

	/**
	 * Get a version snapshot.
	 *
	 * @param int    $id Template id.
	 * @param string $version Version.
	 * @return array<string, mixed>|null
	 */
	public function get_version( int $id, string $version ): ?array;

	/**
	 * Number of stories that use a template.
	 *
	 * @param int $id Template id.
	 */
	public function usage_count( int $id ): int;
}
