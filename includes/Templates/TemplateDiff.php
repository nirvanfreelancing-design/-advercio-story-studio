<?php
/**
 * Template version comparison.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

use Advercio\StoryStudio\Support\Json;

/**
 * Describes the differences between two template documents so a user can
 * review them before migrating a story.
 */
final class TemplateDiff {

	/**
	 * Compare two documents.
	 *
	 * @param array<string, mixed> $from Old.
	 * @param array<string, mixed> $to New.
	 * @return array<string, mixed>
	 */
	public static function compare( array $from, array $to ): array {
		$from_p = self::placeholders( $from );
		$to_p   = self::placeholders( $to );
		$from_n = self::nodes( $from );
		$to_n   = self::nodes( $to );

		$placeholders = array(
			'added'   => array_values( array_diff( array_keys( $to_p ), array_keys( $from_p ) ) ),
			'removed' => array_values( array_diff( array_keys( $from_p ), array_keys( $to_p ) ) ),
			'changed' => array(),
		);
		foreach ( array_intersect( array_keys( $from_p ), array_keys( $to_p ) ) as $id ) {
			if ( $from_p[ $id ]['type'] !== $to_p[ $id ]['type'] ) {
				$placeholders['changed'][] = array(
					'id'   => $id,
					'from' => $from_p[ $id ]['type'],
					'to'   => $to_p[ $id ]['type'],
				);
			}
		}
		$nodes = array(
			'added'    => array(),
			'removed'  => array(),
			'modified' => array(),
		);
		foreach ( $to_n as $id => $node ) {
			if ( ! isset( $from_n[ $id ] ) ) {
				$nodes['added'][] = self::label( $node );
			} elseif ( Json::encode( $from_n[ $id ] ) !== Json::encode( $node ) ) {
				$nodes['modified'][] = self::label( $node );
			}
		}
		foreach ( $from_n as $id => $node ) {
			if ( ! isset( $to_n[ $id ] ) ) {
				$nodes['removed'][] = self::label( $node );
			}
		}
		$order_changed = array_values( array_intersect( array_keys( $from_n ), array_keys( $to_n ) ) ) !== array_values( array_intersect( array_keys( $to_n ), array_keys( $from_n ) ) );
		return array(
			'fromVersion'     => $from['version'] ?? '',
			'toVersion'       => $to['version'] ?? '',
			'placeholders'    => $placeholders,
			'nodes'           => $nodes,
			'orderChanged'    => $order_changed,
			'tokensChanged'   => Json::encode( $from['tokens'] ?? array() ) !== Json::encode( $to['tokens'] ?? array() ),
			'settingsChanged' => Json::encode( $from['settings'] ?? array() ) !== Json::encode( $to['settings'] ?? array() ),
			'identical'       => TemplateService::fingerprint( $from ) === TemplateService::fingerprint( $to ),
		);
	}

	/**
	 * Flattened placeholders (fields as group.field).
	 *
	 * @param array<string, mixed> $doc Doc.
	 * @return array<string, array<string, mixed>>
	 */
	public static function placeholders( array $doc ): array {
		$out = array();
		foreach ( $doc['placeholders'] ?? array() as $p ) {
			$out[ $p['id'] ] = $p;
			foreach ( $p['fields'] ?? array() as $f ) {
				$out[ $p['id'] . '.' . $f['id'] ] = $f;
			}
		}
		return $out;
	}

	/**
	 * Flattened nodes without children.
	 *
	 * @param array<string, mixed> $doc Doc.
	 * @return array<string, array<string, mixed>>
	 */
	public static function nodes( array $doc ): array {
		$out  = array();
		$walk = function ( array $nodes ) use ( &$walk, &$out ): void {
			foreach ( $nodes as $n ) {
				$copy = $n;
				unset( $copy['children'] );
				$out[ $n['id'] ] = $copy;
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $doc['sections'] ?? array() );
		return $out;
	}

	/**
	 * Human label for a node.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return array{id: string, type: string, name: string}
	 */
	private static function label( array $node ): array {
		return array(
			'id'   => $node['id'],
			'type' => $node['type'],
			'name' => $node['name'] ?? $node['type'],
		);
	}
}
