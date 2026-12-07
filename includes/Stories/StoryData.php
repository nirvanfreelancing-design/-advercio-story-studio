<?php
/**
 * Story data normalisation.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Schema\Registry;
use Advercio\StoryStudio\Schema\StyleSanitizer;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Schema\Values;

/**
 * Sanitises story values (content assigned to placeholders) and story-specific
 * overrides, and merges overrides into a template snapshot for rendering.
 *
 * Story record (stored as JSON post meta):
 * {
 *   "schemaVersion": 1,
 *   "template": { "postId": 12, "id": "advercio.historical-documentary", "version": "1.2.0" },
 *   "snapshot": { ...validated template document at that version... },
 *   "values": { "placeholder_id": value, "chapters": [ { "heading": "...", ... } ] },
 *   "overrides": { "nodes": { "nodeId": { "style": {...}, "hidden": {...}, "props": {...} } }, "tokens": { "colors": {...} } },
 *   "orphans": { ...values whose placeholders were removed by a migration... },
 *   "previous": { "template": {...}, "snapshot": {...}, "values": {...}, "overrides": {...} } | null,
 *   "source": { "title": "...", "blocks": [...] } (imported content, for unassigned-content tracking),
 *   "updatedAt": "ISO date"
 * }
 */
final class StoryData {

	public const SCHEMA_VERSION = 1;

	/**
	 * Props that are structural and can never be overridden per story.
	 */
	private const LOCKED_PROPS = array( 'source', 'anchorPrefix', 'titleField', 'oddStyle', 'evenStyle' );

	/**
	 * Sanitise values against template placeholders.
	 *
	 * @param array<string, mixed> $template Template.
	 * @param mixed                $values Raw values.
	 * @param ValidationReport     $report Report.
	 * @return array<string, mixed>
	 */
	public static function sanitize_values( array $template, mixed $values, ValidationReport $report ): array {
		$out = array();
		if ( ! is_array( $values ) ) {
			return $out;
		}
		foreach ( $template['placeholders'] ?? array() as $p ) {
			if ( ! array_key_exists( $p['id'], $values ) ) {
				continue;
			}
			$raw = $values[ $p['id'] ];
			if ( empty( $p['editable'] ) && ( $p['editable'] ?? true ) === false ) {
				continue; // Locked by the designer: the template default is used.
			}
			if ( 'repeater' === $p['type'] ) {
				if ( ! is_array( $raw ) ) {
					$report->warning( 'values.' . $p['id'], 'Expected a list of items.' );
					continue;
				}
				$items = array();
				foreach ( array_slice( array_values( $raw ), 0, (int) ( $p['max'] ?? 200 ) ) as $i => $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$row = array();
					foreach ( $p['fields'] as $f ) {
						if ( array_key_exists( $f['id'], $item ) ) {
							$v = self::value( $f, $item[ $f['id'] ], 'values.' . $p['id'] . '[' . $i . '].' . $f['id'], $report );
							if ( null !== $v ) {
								$row[ $f['id'] ] = $v;
							}
						}
					}
					if ( isset( $item['_key'] ) && is_string( $item['_key'] ) && preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $item['_key'] ) ) {
						$row['_key'] = $item['_key'];
					}
					$items[] = $row;
				}
				$out[ $p['id'] ] = $items;
				continue;
			}
			$v = self::value( $p, $raw, 'values.' . $p['id'], $report );
			if ( null !== $v ) {
				$out[ $p['id'] ] = $v;
			}
		}
		return $out;
	}

	/**
	 * One value.
	 *
	 * @param array<string, mixed> $p Placeholder.
	 * @param mixed                $raw Raw.
	 * @param string               $path Path.
	 * @param ValidationReport     $report Report.
	 */
	private static function value( array $p, mixed $raw, string $path, ValidationReport $report ): mixed {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		$r = Values::typed( $p['type'], $raw, array( 'maxLength' => 'richtext' === $p['type'] ? 200000 : 20000 ) );
		if ( ! $r['ok'] ) {
			$report->warning( $path, 'Value for "' . $p['name'] . '" is not a valid ' . $p['type'] . ' and was not saved.' );
			return null;
		}
		return $r['value'];
	}

	/**
	 * Check required placeholders and validation limits.
	 *
	 * @param array<string, mixed> $template Template.
	 * @param array<string, mixed> $values Clean values.
	 * @return array{missingRequired: array<int, array{id: string, name: string}>, emptyOptional: array<int, array{id: string, name: string}>, assigned: array<int, array{id: string, name: string}>, problems: array<int, string>}
	 */
	public static function completeness( array $template, array $values ): array {
		$out = array(
			'missingRequired' => array(),
			'emptyOptional'   => array(),
			'assigned'        => array(),
			'problems'        => array(),
		);
		foreach ( $template['placeholders'] ?? array() as $p ) {
			$v     = $values[ $p['id'] ] ?? ( $p['default'] ?? null );
			$entry = array(
				'id'   => $p['id'],
				'name' => $p['name'],
			);
			$empty = self::empty_value( $v );
			if ( 'repeater' === $p['type'] ) {
				$count = is_array( $v ) ? count( $v ) : 0;
				if ( $count < (int) ( $p['min'] ?? 0 ) ) {
					$out['problems'][] = sprintf( '%s needs at least %d item(s).', $p['name'], (int) $p['min'] );
				}
				foreach ( (array) $v as $i => $item ) {
					foreach ( $p['fields'] as $f ) {
						$fv = $item[ $f['id'] ] ?? ( $f['default'] ?? null );
						if ( ! empty( $f['required'] ) && self::empty_value( $fv ) ) {
							$out['missingRequired'][] = array(
								'id'   => $p['id'] . '[' . $i . '].' . $f['id'],
								'name' => $p['name'] . ' ' . ( $i + 1 ) . ': ' . $f['name'],
							);
						}
						self::check_alt( $f['type'], $fv, $p['name'] . ' ' . ( $i + 1 ) . ': ' . $f['name'], $out['problems'] );
					}
				}
			}
			if ( $empty ) {
				$out[ ! empty( $p['required'] ) ? 'missingRequired' : 'emptyOptional' ][] = $entry;
			} else {
				$out['assigned'][] = $entry;
				self::check_alt( $p['type'], $v, $p['name'], $out['problems'] );
				$rules             = (array) ( $p['validation'] ?? array() );
				if ( is_string( $v ) ) {
					$len = mb_strlen( trim( (string) preg_replace( '/<[^>]*>/', '', $v ) ) );
					if ( isset( $rules['maxLength'] ) && $len > $rules['maxLength'] ) {
						$out['problems'][] = sprintf( '%s is %d characters; the template recommends at most %d.', $p['name'], $len, $rules['maxLength'] );
					}
					if ( isset( $rules['minLength'] ) && $len < $rules['minLength'] ) {
						$out['problems'][] = sprintf( '%s is %d characters; the template expects at least %d.', $p['name'], $len, $rules['minLength'] );
					}
				}
				if ( is_array( $v ) && array_is_list( $v ) ) {
					if ( isset( $rules['maxItems'] ) && count( $v ) > $rules['maxItems'] ) {
						$out['problems'][] = sprintf( '%s has %d items; at most %d are shown well.', $p['name'], count( $v ), $rules['maxItems'] );
					}
					if ( isset( $rules['minItems'] ) && count( $v ) < $rules['minItems'] ) {
						$out['problems'][] = sprintf( '%s needs at least %d items.', $p['name'], $rules['minItems'] );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Accessibility: report images that have no alternative text.
	 *
	 * @param string   $type Placeholder type.
	 * @param mixed    $v Value.
	 * @param string   $name Field label for the message.
	 * @param string[] $problems Problems list (appended to).
	 */
	private static function check_alt( string $type, mixed $v, string $name, array &$problems ): void {
		$images = match ( $type ) {
			'image'   => is_array( $v ) && ! self::empty_value( $v ) ? array( $v ) : array(),
			'gallery' => is_array( $v ) ? array_values( array_filter( $v, 'is_array' ) ) : array(),
			default   => array(),
		};
		$missing = count( array_filter( $images, static fn( array $img ): bool => '' === trim( (string) ( $img['alt'] ?? '' ) ) ) );
		if ( 1 === $missing && 'image' === $type ) {
			$problems[] = sprintf( '%s has no alt text; describe the image for screen-reader users.', $name );
		} elseif ( $missing > 0 ) {
			$problems[] = sprintf( '%s: %d of %d images have no alt text.', $name, $missing, count( $images ) );
		}
	}

	/**
	 * Is a value empty?
	 *
	 * @param mixed $v Value.
	 */
	public static function empty_value( mixed $v ): bool {
		if ( null === $v || '' === $v || array() === $v ) {
			return true;
		}
		if ( is_string( $v ) ) {
			return '' === trim( (string) preg_replace( '/<[^>]*>/', '', $v ) );
		}
		if ( is_array( $v ) && ! array_is_list( $v ) ) {
			if ( array_key_exists( 'text', $v ) && ! isset( $v['url'] ) ) {
				return '' === trim( (string) $v['text'] );
			}
			if ( array_key_exists( 'items', $v ) ) {
				return array() === $v['items'];
			}
			if ( ! isset( $v['id'] ) && ! isset( $v['url'] ) && ! isset( $v['asset'] ) && ( isset( $v['alt'] ) || isset( $v['caption'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sanitise story overrides against the snapshot.
	 *
	 * @param array<string, mixed> $template Template snapshot.
	 * @param mixed                $overrides Raw.
	 * @param ValidationReport     $report Report.
	 * @return array<string, mixed>
	 */
	public static function sanitize_overrides( array $template, mixed $overrides, ValidationReport $report ): array {
		$out = array(
			'nodes'  => array(),
			'tokens' => array( 'colors' => array() ),
		);
		if ( ! is_array( $overrides ) ) {
			return $out;
		}
		$nodes       = self::index_nodes( $template );
		$allow_style = (bool) ( $template['settings']['allowStoryStyleOverrides'] ?? true );
		foreach ( (array) ( $overrides['nodes'] ?? array() ) as $id => $o ) {
			$path = 'overrides.nodes.' . $id;
			if ( ! is_string( $id ) || ! isset( $nodes[ $id ] ) || ! is_array( $o ) ) {
				continue;
			}
			$node = $nodes[ $id ];
			if ( ! empty( $node['locked'] ) || ( isset( $node['customizable'] ) && false === $node['customizable'] ) ) {
				$report->warning( $path, 'This element is locked by the template designer.' );
				continue;
			}
			$def   = Registry::element( $node['type'] ) ?? array();
			$clean = array();
			if ( isset( $o['style'] ) ) {
				if ( ! $allow_style ) {
					$report->warning( $path . '.style', 'This template does not allow story-specific styling.' );
				} else {
					$r = StyleSanitizer::responsive( $o['style'], $path . '.style', ! empty( $def['allowAbsolute'] ) );
					$report->merge( $r['issues'] );
					if ( $r['style'] ) {
						$clean['style'] = $r['style'];
					}
				}
			}
			if ( isset( $o['hidden'] ) && is_array( $o['hidden'] ) ) {
				foreach ( Registry::breakpoints() as $bp ) {
					if ( array_key_exists( $bp, $o['hidden'] ) ) {
						$clean['hidden'][ $bp ] = (bool) $o['hidden'][ $bp ];
					}
				}
			}
			if ( isset( $o['props'] ) && is_array( $o['props'] ) ) {
				foreach ( $o['props'] as $key => $value ) {
					$pdef = $def['props'][ $key ] ?? null;
					if ( null === $pdef || in_array( $key, self::LOCKED_PROPS, true ) ) {
						continue;
					}
					$r = Values::typed( $pdef['type'], $value, $pdef );
					if ( $r['ok'] ) {
						$clean['props'][ $key ] = $r['value'];
					} else {
						$report->warning( $path . '.props.' . $key, 'Invalid value ignored.' );
					}
				}
			}
			if ( $clean ) {
				$out['nodes'][ $id ] = $clean;
			}
		}
		foreach ( (array) ( $overrides['tokens']['colors'] ?? array() ) as $name => $color ) {
			if ( isset( $template['tokens']['colors'][ $name ] ) ) {
				$r = StyleSanitizer::color( $color );
				if ( $r['ok'] && ! str_starts_with( (string) $color, 'token:' ) ) {
					$out['tokens']['colors'][ $name ] = $r['value'];
				}
			}
		}
		return $out;
	}

	/**
	 * Merge overrides into a template snapshot.
	 *
	 * @param array<string, mixed> $template Snapshot.
	 * @param array<string, mixed> $overrides Clean overrides.
	 * @return array<string, mixed>
	 */
	public static function apply_overrides( array $template, array $overrides ): array {
		foreach ( $overrides['tokens']['colors'] ?? array() as $name => $color ) {
			$template['tokens']['colors'][ $name ] = $color;
		}
		$nodes = $overrides['nodes'] ?? array();
		if ( ! $nodes ) {
			return $template;
		}
		$apply                = function ( array $list ) use ( &$apply, $nodes ): array {
			foreach ( $list as $i => $node ) {
				$o = $nodes[ $node['id'] ] ?? null;
				if ( $o ) {
					if ( isset( $o['style'] ) ) {
						foreach ( $o['style'] as $bp => $values ) {
							$node['style'][ $bp ] = array_merge( $node['style'][ $bp ] ?? array(), $values );
						}
					}
					if ( isset( $o['hidden'] ) ) {
						foreach ( $o['hidden'] as $bp => $hidden ) {
							if ( $hidden ) {
								$node['hidden'][ $bp ] = true;
							} else {
								unset( $node['hidden'][ $bp ] );
							}
						}
					}
					if ( isset( $o['props'] ) ) {
						$node['props'] = array_merge( $node['props'] ?? array(), $o['props'] );
					}
				}
				if ( ! empty( $node['children'] ) ) {
					$node['children'] = $apply( $node['children'] );
				}
				$list[ $i ] = $node;
			}
			return $list;
		};
		$template['sections'] = $apply( $template['sections'] ?? array() );
		return $template;
	}

	/**
	 * Index nodes by id.
	 *
	 * @param array<string, mixed> $template Template.
	 * @return array<string, array<string, mixed>>
	 */
	public static function index_nodes( array $template ): array {
		$out  = array();
		$walk = function ( array $nodes ) use ( &$walk, &$out ): void {
			foreach ( $nodes as $n ) {
				$out[ $n['id'] ] = $n;
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $template['sections'] ?? array() );
		return $out;
	}
}
