<?php
/**
 * Validation report.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Schema;

/**
 * Collects PASS / WARNING / ERROR results.
 */
final class ValidationReport {

	/**
	 * Issues.
	 *
	 * @var array<int, array{level: string, path: string, message: string}>
	 */
	private array $issues = array();

	/**
	 * Passed checks.
	 *
	 * @var string[]
	 */
	private array $passed = array();

	/**
	 * Add an issue.
	 *
	 * @param string $level   error|warning.
	 * @param string $path    JSON path.
	 * @param string $message Message.
	 */
	public function add( string $level, string $path, string $message ): void {
		$this->issues[] = array(
			'level'   => $level,
			'path'    => $path,
			'message' => $message,
		);
	}

	/**
	 * Add an error.
	 *
	 * @param string $path Path.
	 * @param string $message Message.
	 */
	public function error( string $path, string $message ): void {
		$this->add( 'error', $path, $message );
	}

	/**
	 * Add a warning.
	 *
	 * @param string $path Path.
	 * @param string $message Message.
	 */
	public function warning( string $path, string $message ): void {
		$this->add( 'warning', $path, $message );
	}

	/**
	 * Record a passed check.
	 *
	 * @param string $check Description.
	 */
	public function pass( string $check ): void {
		$this->passed[] = $check;
	}

	/**
	 * Merge issues from a list.
	 *
	 * @param array<int, array{level: string, path: string, message: string}> $issues Issues.
	 */
	public function merge( array $issues ): void {
		foreach ( $issues as $issue ) {
			$this->add( $issue['level'], $issue['path'], $issue['message'] );
		}
	}

	/**
	 * Merge another report.
	 *
	 * @param ValidationReport $other Report.
	 */
	public function absorb( ValidationReport $other ): void {
		$this->merge( $other->issues() );
		foreach ( $other->passed() as $p ) {
			$this->pass( $p );
		}
	}

	/**
	 * Whether errors exist.
	 */
	public function has_errors(): bool {
		foreach ( $this->issues as $issue ) {
			if ( 'error' === $issue['level'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Issues of a level.
	 *
	 * @param string|null $level Level filter.
	 * @return array<int, array{level: string, path: string, message: string}>
	 */
	public function issues( ?string $level = null ): array {
		if ( null === $level ) {
			return $this->issues;
		}
		return array_values( array_filter( $this->issues, static fn( $i ) => $i['level'] === $level ) );
	}

	/**
	 * Passed checks.
	 *
	 * @return string[]
	 */
	public function passed(): array {
		return $this->passed;
	}

	/**
	 * Overall status: pass, warning or error.
	 */
	public function status(): string {
		if ( $this->has_errors() ) {
			return 'error';
		}
		return array() === $this->issues( 'warning' ) ? 'pass' : 'warning';
	}

	/**
	 * Serialise.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'status'   => $this->status(),
			'errors'   => $this->issues( 'error' ),
			'warnings' => $this->issues( 'warning' ),
			'passed'   => $this->passed,
		);
	}
}
