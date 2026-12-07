<?php
/**
 * Site-wide reusable component library.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Components;

use Advercio\StoryStudio\Schema\TemplateValidator;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * Components are element subtrees that designers save once and insert into
 * any template. They are validated with the same rules as template nodes.
 */
final class ComponentLibrary {

	public const OPTION = 'advercio_story_studio_components';
	public const MAX    = 200;

	/**
	 * Reader/writer for the backing list (overridable in tests).
	 *
	 * @var array{0: callable(): array<int, array<string, mixed>>, 1: callable(array<int, array<string, mixed>>): void}|null
	 */
	private static ?array $io = null;

	/**
	 * Swap storage (tests).
	 *
	 * @param callable|null $read Reader.
	 * @param callable|null $write Writer.
	 */
	public static function use_storage( ?callable $read, ?callable $write ): void {
		self::$io = ( null === $read || null === $write ) ? null : array( $read, $write );
	}

	/**
	 * All components.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$io ) {
			return ( self::$io[0] )();
		}
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * Persist.
	 *
	 * @param array<int, array<string, mixed>> $items List.
	 */
	private static function write( array $items ): void {
		if ( null !== self::$io ) {
			( self::$io[1] )( $items );
			return;
		}
		update_option( self::OPTION, $items, false );
	}

	/**
	 * Validate a component definition.
	 *
	 * @param mixed $component {name, description, category, node}.
	 * @return array{component: array<string, mixed>|null, report: ValidationReport}
	 */
	public static function validate( mixed $component ): array {
		$report = new ValidationReport();
		if ( ! is_array( $component ) || ! isset( $component['node'] ) || ! is_array( $component['node'] ) ) {
			$report->error( '$', 'A component needs a "node".' );
			return array(
				'component' => null,
				'report'    => $report,
			);
		}
		$doc               = TemplateService::blank( 'Component check' );
		$doc['components'] = array(
			array(
				'id'          => $component['id'] ?? null,
				'name'        => $component['name'] ?? 'Component',
				'description' => $component['description'] ?? '',
				'node'        => self::strip_bindings( $component['node'] ),
			),
		);
		$result            = ( new TemplateValidator() )->validate( $doc );
		foreach ( $result['report']->issues() as $issue ) {
			if ( str_starts_with( $issue['path'], '$.components' ) ) {
				$report->add( $issue['level'], $issue['path'], $issue['message'] );
			}
		}
		$clean = $result['template']['components'][0] ?? null;
		if ( null === $clean || $report->has_errors() ) {
			if ( ! $report->has_errors() ) {
				$report->error( '$.node', 'The component could not be validated.' );
			}
			return array(
				'component' => null,
				'report'    => $report,
			);
		}
		$category          = is_string( $component['category'] ?? null ) ? strtolower( preg_replace( '/[^a-z0-9-]/i', '', $component['category'] ) ) : '';
		$clean['category'] = '' !== $category ? substr( $category, 0, 40 ) : 'general';
		return array(
			'component' => $clean,
			'report'    => $report,
		);
	}

	/**
	 * Library components are content-agnostic: drop placeholder bindings.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return array<string, mixed>
	 */
	public static function strip_bindings( array $node ): array {
		unset( $node['bind'] );
		if ( isset( $node['children'] ) && is_array( $node['children'] ) ) {
			$node['children'] = array_map(
				static fn( $c ) => is_array( $c ) ? self::strip_bindings( $c ) : $c,
				$node['children']
			);
		}
		if ( 'repeater' === ( $node['type'] ?? '' ) || 'chapter-nav' === ( $node['type'] ?? '' ) ) {
			unset( $node['props']['source'] );
		}
		return $node;
	}

	/**
	 * Add or replace a component.
	 *
	 * @param mixed $component Raw component.
	 * @return array{ok: bool, component: array<string, mixed>|null, report: ValidationReport}
	 */
	public static function save( mixed $component ): array {
		$v = self::validate( $component );
		if ( null === $v['component'] ) {
			return array( 'ok' => false ) + $v;
		}
		$list  = self::all();
		$found = false;
		foreach ( $list as $i => $existing ) {
			if ( ( $existing['id'] ?? '' ) === $v['component']['id'] ) {
				$list[ $i ] = $v['component'];
				$found      = true;
			}
		}
		if ( ! $found ) {
			if ( count( $list ) >= self::MAX ) {
				$v['report']->error( '$', 'The component library is full (' . self::MAX . ' components).' );
				return array(
					'ok'        => false,
					'component' => null,
					'report'    => $v['report'],
				);
			}
			$list[] = $v['component'];
		}
		self::write( $list );
		return array( 'ok' => true ) + $v;
	}

	/**
	 * Delete by id.
	 *
	 * @param string $id Component id.
	 */
	public static function delete( string $id ): bool {
		$list = self::all();
		$next = array_values( array_filter( $list, static fn( $c ) => ( $c['id'] ?? '' ) !== $id ) );
		if ( count( $next ) === count( $list ) ) {
			return false;
		}
		self::write( $next );
		return true;
	}
}
