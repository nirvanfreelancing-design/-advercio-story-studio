<?php
/**
 * Template document validator and normaliser.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Schema;

use Advercio\StoryStudio\Support\Ids;
use Advercio\StoryStudio\Support\Semver;

/**
 * Validates a template document (the "template" part of an ATP package) and
 * returns a normalised copy that is safe to store and render.
 *
 * Every template — built in the designer, imported from an AI tool, or a
 * bundled starter — passes through this class before it is saved.
 */
final class TemplateValidator {

	public const SCHEMA_VERSIONS = array( '1.0' );
	public const CATEGORIES      = array( 'documentary', 'historical', 'investigative', 'photo-essay', 'biography', 'visual-explainer', 'special-report', 'general' );
	public const MAX_NODES       = 3000;
	public const MAX_DEPTH       = 24;

	/**
	 * Current report.
	 *
	 * @var ValidationReport
	 */
	private ValidationReport $report;

	/**
	 * Placeholders by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $placeholders = array();

	/**
	 * Text style names.
	 *
	 * @var string[]
	 */
	private array $text_styles = array();

	/**
	 * Seen node ids.
	 *
	 * @var array<string, bool>
	 */
	private array $seen_ids = array();

	/**
	 * Node count.
	 *
	 * @var int
	 */
	private int $node_count = 0;

	/**
	 * Element types used.
	 *
	 * @var array<string, bool>
	 */
	private array $used_types = array();

	/**
	 * Asset ids declared.
	 *
	 * @var array<string, bool>
	 */
	private array $asset_ids = array();

	/**
	 * Constructor.
	 *
	 * @param string $plugin_version Running plugin version.
	 */
	public function __construct( private string $plugin_version = '0.1.0' ) {
		$this->report = new ValidationReport();
	}

	/**
	 * Validate a template document.
	 *
	 * @param mixed $doc Decoded template JSON.
	 * @return array{template: array<string, mixed>|null, report: ValidationReport, elements: string[]}
	 */
	public function validate( mixed $doc ): array {
		$this->report       = new ValidationReport();
		$this->placeholders = array();
		$this->text_styles  = array();
		$this->seen_ids     = array();
		$this->node_count   = 0;
		$this->used_types   = array();
		$this->asset_ids    = array();

		$this->placeholders_used = array();

		if ( ! is_array( $doc ) || array_is_list( $doc ) ) {
			$this->report->error( '$', 'Template must be a JSON object.' );
			return $this->result( null );
		}

		$out = array();

		// Schema version.
		$schema = $doc['schemaVersion'] ?? null;
		if ( ! is_string( $schema ) ) {
			$this->report->error( '$.schemaVersion', 'schemaVersion is required (supported: ' . implode( ', ', self::SCHEMA_VERSIONS ) . ').' );
		} elseif ( ! in_array( $schema, self::SCHEMA_VERSIONS, true ) ) {
			if ( str_starts_with( $schema, '1.' ) ) {
				$this->report->warning( '$.schemaVersion', 'Schema version ' . $schema . ' is newer than this plugin supports (1.0). Unknown features will be reported below.' );
			} else {
				$this->report->error( '$.schemaVersion', 'Unsupported schema version ' . $schema . '.' );
			}
		} else {
			$this->report->pass( 'Schema version supported' );
		}
		$out['schemaVersion'] = '1.0';

		// Identity.
		$id = $doc['id'] ?? null;
		if ( ! is_string( $id ) || ! preg_match( Ids::TEMPLATE_PATTERN, $id ) ) {
			$this->report->error( '$.id', 'Template id is required: 3–100 lowercase letters, digits, dots, dashes or underscores (e.g. "advercio.historical-documentary").' );
		} else {
			$this->report->pass( 'Template identity' );
		}
		$out['id'] = is_string( $id ) ? $id : '';

		$name = Values::text( $doc['name'] ?? null, 200 );
		if ( null === $name || '' === trim( $name ) ) {
			$this->report->error( '$.name', 'Template name is required.' );
		}
		$out['name']        = trim( (string) $name );
		$out['description'] = (string) Values::text( $doc['description'] ?? '', 2000 );
		$out['author']      = (string) Values::text( $doc['author'] ?? '', 200 );

		$version = $doc['version'] ?? null;
		if ( ! Semver::is_valid( $version ) ) {
			$this->report->warning( '$.version', 'Template version missing or not semantic (MAJOR.MINOR.PATCH); using 1.0.0.' );
			$version = '1.0.0';
		} else {
			$this->report->pass( 'Template version' );
		}
		$out['version'] = $version;

		$category = $doc['category'] ?? 'general';
		if ( ! in_array( $category, self::CATEGORIES, true ) ) {
			$this->report->warning( '$.category', 'Unknown category "' . ( is_string( $category ) ? $category : '' ) . '"; using "general". Supported: ' . implode( ', ', self::CATEGORIES ) . '.' );
			$category = 'general';
		}
		$out['category'] = $category;

		if ( isset( $doc['minPluginVersion'] ) ) {
			if ( ! Semver::is_valid( $doc['minPluginVersion'] ) ) {
				$this->report->warning( '$.minPluginVersion', 'minPluginVersion is not a semantic version and was ignored.' );
			} elseif ( Semver::compare( $doc['minPluginVersion'], $this->plugin_version ) > 0 ) {
				$this->report->error( '$.minPluginVersion', 'This template requires Advercio Story Studio ' . $doc['minPluginVersion'] . ' or newer (installed: ' . $this->plugin_version . ').' );
			} else {
				$out['minPluginVersion'] = $doc['minPluginVersion'];
				$this->report->pass( 'Plugin version compatible' );
			}
		}

		$out['tags'] = array();
		if ( isset( $doc['tags'] ) && is_array( $doc['tags'] ) ) {
			foreach ( array_slice( $doc['tags'], 0, 20 ) as $tag ) {
				$t = Values::text( $tag, 60 );
				if ( null !== $t && '' !== $t ) {
					$out['tags'][] = $t;
				}
			}
		}

		$out['tokens']   = $this->tokens( $doc['tokens'] ?? array() );
		$out['settings'] = $this->settings( $doc['settings'] ?? array() );
		$out['assets']   = $this->assets( $doc['assets'] ?? array() );

		$out['placeholders'] = $this->placeholders( $doc['placeholders'] ?? array() );

		$out['effects'] = array();
		if ( isset( $doc['effects'] ) && is_array( $doc['effects'] ) ) {
			$supported = Registry::data()['effects'];
			foreach ( $doc['effects'] as $i => $effect ) {
				if ( in_array( $effect, $supported, true ) ) {
					$out['effects'][] = $effect;
				} else {
					$this->report->warning( '$.effects[' . $i . ']', 'Effect "' . ( is_string( $effect ) ? $effect : '?' ) . '" is not supported and will not be applied. Supported: ' . implode( ', ', $supported ) . '.' );
				}
			}
		}

		// Reusable components.
		$out['components'] = array();
		if ( isset( $doc['components'] ) ) {
			if ( ! is_array( $doc['components'] ) || ! array_is_list( $doc['components'] ) ) {
				$this->report->warning( '$.components', 'components must be an array and was ignored.' );
			} else {
				foreach ( $doc['components'] as $i => $component ) {
					$path = '$.components[' . $i . ']';
					if ( ! is_array( $component ) || ! isset( $component['node'] ) ) {
						$this->report->warning( $path, 'Component must contain a "node"; it was skipped.' );
						continue;
					}
					$cid  = is_string( $component['id'] ?? null ) && preg_match( Ids::NODE_PATTERN, $component['id'] ) ? $component['id'] : Ids::node( 'c' );
					$node = $this->node( $component['node'], $path . '.node', 0, null, false );
					if ( null !== $node ) {
						$out['components'][] = array(
							'id'          => $cid,
							'name'        => (string) ( Values::text( $component['name'] ?? 'Component', 120 ) ?? 'Component' ),
							'description' => (string) Values::text( $component['description'] ?? '', 500 ),
							'node'        => $node,
						);
					}
				}
			}
		}

		// Sections.
		$sections = $doc['sections'] ?? null;
		if ( ! is_array( $sections ) || ! array_is_list( $sections ) ) {
			$this->report->error( '$.sections', 'sections must be an array of section nodes.' );
			$sections = array();
		} elseif ( array() === $sections ) {
			$this->report->warning( '$.sections', 'The template has no sections yet.' );
		}
		$out['sections'] = array();
		foreach ( $sections as $i => $section ) {
			$path = '$.sections[' . $i . ']';
			if ( is_array( $section ) && isset( $section['type'] ) && 'section' !== $section['type'] && null !== Registry::element( (string) $section['type'] ) ) {
				$this->report->warning( $path, 'Top-level "' . $section['type'] . '" was wrapped in a section.' );
				$section = array(
					'type'     => 'section',
					'children' => array( $section ),
				);
			}
			$node = $this->node( $section, $path, 0, null, true );
			if ( null !== $node ) {
				$out['sections'][] = $node;
			}
		}
		if ( ! $this->report->has_errors() ) {
			$this->report->pass( 'Sections, elements and layouts' );
		}

		$this->check_unused_placeholders( $out );

		return $this->result( $out );
	}

	/**
	 * Build the result.
	 *
	 * @param array<string, mixed>|null $template Template.
	 * @return array{template: array<string, mixed>|null, report: ValidationReport, elements: string[]}
	 */
	private function result( ?array $template ): array {
		return array(
			'template' => $template,
			'report'   => $this->report,
			'elements' => array_keys( $this->used_types ),
		);
	}

	/**
	 * Design tokens.
	 *
	 * @param mixed $tokens Raw.
	 * @return array<string, mixed>
	 */
	private function tokens( mixed $tokens ): array {
		$out = array(
			'colors'     => array(),
			'fonts'      => array(),
			'textStyles' => array(),
		);
		if ( ! is_array( $tokens ) ) {
			$this->report->warning( '$.tokens', 'tokens must be an object; ignored.' );
			return $out;
		}
		foreach ( (array) ( $tokens['colors'] ?? array() ) as $name => $color ) {
			$path = '$.tokens.colors.' . $name;
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9-]{0,40}$/', $name ) ) {
				$this->report->warning( $path, 'Color token names must be lowercase (a-z, 0-9, -).' );
				continue;
			}
			$r = StyleSanitizer::color( $color );
			if ( ! $r['ok'] || str_starts_with( (string) $color, 'token:' ) ) {
				$this->report->add( StyleSanitizer::looks_dangerous( $color ) ? 'error' : 'warning', $path, 'Invalid color token value.' );
				continue;
			}
			$out['colors'][ $name ] = $r['value'];
		}
		foreach ( (array) ( $tokens['fonts'] ?? array() ) as $name => $font ) {
			$path = '$.tokens.fonts.' . $name;
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9-]{0,40}$/', $name ) ) {
				$this->report->warning( $path, 'Font token names must be lowercase (a-z, 0-9, -).' );
				continue;
			}
			if ( is_string( $font ) ) {
				$font = array( 'family' => $font );
			}
			if ( ! is_array( $font ) ) {
				$this->report->warning( $path, 'Font token must be a font stack string or object.' );
				continue;
			}
			$entry = array();
			foreach ( array( 'family', 'devanagari' ) as $key ) {
				if ( isset( $font[ $key ] ) ) {
					$r = StyleSanitizer::check( 'fontFamily', $font[ $key ] );
					if ( $r['ok'] && ! str_starts_with( (string) $r['value'], 'token:' ) ) {
						$entry[ $key ] = $r['value'];
					} else {
						$this->report->add( StyleSanitizer::looks_dangerous( $font[ $key ] ) ? 'error' : 'warning', $path . '.' . $key, 'Invalid font stack.' );
					}
				}
			}
			if ( isset( $font['webfonts'] ) && is_array( $font['webfonts'] ) ) {
				$entry['webfonts'] = array();
				foreach ( array_slice( $font['webfonts'], 0, 6 ) as $wf ) {
					if ( is_string( $wf ) && preg_match( '/^[A-Za-z0-9 ]{2,60}(?::[0-9;,.ital@wght]{1,60})?$/', $wf ) ) {
						$entry['webfonts'][] = $wf;
					} else {
						$this->report->warning( $path . '.webfonts', 'Web font names may contain letters, digits and spaces only.' );
					}
				}
			}
			if ( ! isset( $entry['family'] ) ) {
				$this->report->warning( $path, 'Font token requires "family".' );
				continue;
			}
			$out['fonts'][ $name ] = $entry;
		}
		$allowed_keys = Registry::data()['textStyleKeys'];
		foreach ( (array) ( $tokens['textStyles'] ?? array() ) as $name => $style ) {
			$path = '$.tokens.textStyles.' . $name;
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9-]{0,40}$/', $name ) ) {
				$this->report->warning( $path, 'Text style names must be lowercase (a-z, 0-9, -).' );
				continue;
			}
			$r = StyleSanitizer::responsive( $style, $path );
			$this->report->merge( $r['issues'] );
			$clean = array();
			foreach ( $r['style'] as $bp => $values ) {
				foreach ( $values as $key => $value ) {
					if ( in_array( $key, $allowed_keys, true ) ) {
						$clean[ $bp ][ $key ] = $value;
					} else {
						$this->report->warning( $path . '.' . $bp . '.' . $key, 'Text styles only support typography keys; "' . $key . '" was not imported.' );
					}
				}
			}
			$out['textStyles'][ $name ] = $clean;
			$this->text_styles[]        = $name;
		}
		return $out;
	}

	/**
	 * Template settings.
	 *
	 * @param mixed $settings Raw.
	 * @return array<string, mixed>
	 */
	private function settings( mixed $settings ): array {
		$out = array(
			'lang'                     => '',
			'contentWidth'             => '760px',
			'wideWidth'                => '1200px',
			'backgroundColor'          => '',
			'textColor'                => '',
			'baseFontSize'             => '18px',
			'devanagariLineHeight'     => 1.85,
			'allowStoryStyleOverrides' => true,
			'displayMode'              => 'inherit',
		);
		if ( ! is_array( $settings ) ) {
			return $out;
		}
		if ( isset( $settings['lang'] ) ) {
			if ( is_string( $settings['lang'] ) && preg_match( '/^(?:[a-z]{2,3}(?:-[A-Za-z]{2,4})?)?$/', $settings['lang'] ) ) {
				$out['lang'] = $settings['lang'];
			} else {
				$this->report->warning( '$.settings.lang', 'Language must be a code such as "hi", "en" or "en-IN".' );
			}
		}
		foreach ( array( 'contentWidth', 'wideWidth', 'baseFontSize' ) as $key ) {
			if ( isset( $settings[ $key ] ) ) {
				$r = StyleSanitizer::check( 'maxWidth', $settings[ $key ] );
				if ( $r['ok'] ) {
					$out[ $key ] = $r['value'];
				} else {
					$this->report->warning( '$.settings.' . $key, $r['reason'] );
				}
			}
		}
		foreach ( array( 'backgroundColor', 'textColor' ) as $key ) {
			if ( isset( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
				$r = StyleSanitizer::color( $settings[ $key ] );
				if ( $r['ok'] ) {
					$out[ $key ] = $r['value'];
				} else {
					$this->report->warning( '$.settings.' . $key, $r['reason'] );
				}
			}
		}
		if ( isset( $settings['devanagariLineHeight'] ) && is_numeric( $settings['devanagariLineHeight'] ) ) {
			$out['devanagariLineHeight'] = max( 1, min( 3, (float) $settings['devanagariLineHeight'] ) );
		}
		if ( isset( $settings['allowStoryStyleOverrides'] ) ) {
			$out['allowStoryStyleOverrides'] = (bool) $settings['allowStoryStyleOverrides'];
		}
		if ( isset( $settings['displayMode'] ) && in_array( $settings['displayMode'], array( 'inherit', 'content', 'canvas' ), true ) ) {
			$out['displayMode'] = $settings['displayMode'];
		}
		return $out;
	}

	/**
	 * Asset declarations.
	 *
	 * @param mixed $assets Raw.
	 * @return array<int, array<string, mixed>>
	 */
	private function assets( mixed $assets ): array {
		$out = array();
		if ( ! is_array( $assets ) ) {
			$this->report->warning( '$.assets', 'assets must be an array; ignored.' );
			return $out;
		}
		foreach ( $assets as $i => $asset ) {
			$path = '$.assets[' . $i . ']';
			if ( ! is_array( $asset ) || ! isset( $asset['id'], $asset['path'] ) ) {
				$this->report->warning( $path, 'Asset requires "id" and "path"; skipped.' );
				continue;
			}
			if ( ! is_string( $asset['id'] ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/i', $asset['id'] ) ) {
				$this->report->warning( $path . '.id', 'Invalid asset id; skipped.' );
				continue;
			}
			if ( ! is_string( $asset['path'] ) || ! self::is_safe_asset_path( $asset['path'] ) ) {
				$this->report->error( $path . '.path', 'Unsafe or unsupported asset path. Use assets/<name>.(jpg|jpeg|png|webp|gif|avif).' );
				continue;
			}
			$entry = array(
				'id'   => $asset['id'],
				'path' => $asset['path'],
				'type' => 'image',
				'alt'  => (string) Values::text( $asset['alt'] ?? '', 500 ),
			);
			if ( isset( $asset['attachmentId'] ) && is_numeric( $asset['attachmentId'] ) ) {
				$entry['attachmentId'] = (int) $asset['attachmentId'];
			}
			if ( isset( $asset['url'] ) ) {
				$url = Values::url( $asset['url'] );
				if ( null !== $url && '' !== $url ) {
					$entry['url'] = $url;
				}
			}
			$this->asset_ids[ $asset['id'] ] = true;
			$out[]                           = $entry;
		}
		return $out;
	}

	/**
	 * Safe asset path check (also used by the ZIP reader).
	 *
	 * @param string $path Path.
	 */
	public static function is_safe_asset_path( string $path ): bool {
		return 1 === preg_match( '#^assets/(?:[a-z0-9_-]+/){0,3}[a-z0-9][a-z0-9._-]{0,120}\.(?:jpe?g|png|webp|gif|avif)$#i', $path ) && ! str_contains( $path, '..' );
	}

	/**
	 * Placeholders.
	 *
	 * @param mixed $items Raw list.
	 * @return array<int, array<string, mixed>>
	 */
	private function placeholders( mixed $items ): array {
		$out = array();
		if ( ! is_array( $items ) || ( array() !== $items && ! array_is_list( $items ) ) ) {
			$this->report->error( '$.placeholders', 'placeholders must be an array.' );
			return $out;
		}
		foreach ( $items as $i => $raw ) {
			$p = $this->placeholder( $raw, '$.placeholders[' . $i . ']', false );
			if ( null === $p ) {
				continue;
			}
			if ( isset( $this->placeholders[ $p['id'] ] ) ) {
				$this->report->error( '$.placeholders[' . $i . '].id', 'Duplicate placeholder id "' . $p['id'] . '".' );
				continue;
			}
			$this->placeholders[ $p['id'] ] = $p;
			$out[]                          = $p;
		}
		$this->report->pass( 'Placeholders' );
		return $out;
	}

	/**
	 * One placeholder.
	 *
	 * @param mixed  $raw Raw.
	 * @param string $path Path.
	 * @param bool   $is_field Whether it is a repeater field.
	 * @return array<string, mixed>|null
	 */
	private function placeholder( mixed $raw, string $path, bool $is_field ): ?array {
		if ( ! is_array( $raw ) ) {
			$this->report->error( $path, 'Placeholder must be an object.' );
			return null;
		}
		$id = $raw['id'] ?? null;
		if ( ! is_string( $id ) || ! preg_match( Ids::PLACEHOLDER_PATTERN, $id ) ) {
			$this->report->error( $path . '.id', 'Placeholder id must start with a letter and use lowercase letters, digits or underscores.' );
			return null;
		}
		$types = Registry::placeholder_types();
		$type  = $raw['type'] ?? null;
		if ( ! is_string( $type ) || ! isset( $types[ $type ] ) ) {
			$this->report->error( $path . '.type', 'Unsupported placeholder type. Supported: ' . implode( ', ', array_keys( $types ) ) . '.' );
			return null;
		}
		if ( $is_field && 'repeater' === $type ) {
			$this->report->error( $path . '.type', 'Repeatable groups cannot be nested.' );
			return null;
		}
		$p = array(
			'id'          => $id,
			'name'        => (string) ( Values::text( $raw['name'] ?? $id, 120 ) ?? $id ),
			'type'        => $type,
			'required'    => (bool) ( $raw['required'] ?? false ),
			'editable'    => (bool) ( $raw['editable'] ?? true ),
			'description' => (string) Values::text( $raw['description'] ?? '', 500 ),
			'role'        => '',
		);
		if ( isset( $raw['role'] ) && is_string( $raw['role'] ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $raw['role'] ) ) {
			$p['role'] = $raw['role'];
		}
		if ( array_key_exists( 'default', $raw ) && null !== $raw['default'] && 'repeater' !== $type ) {
			$r = Values::typed( $type, $raw['default'] );
			if ( $r['ok'] ) {
				$p['default'] = $r['value'];
			} else {
				$this->report->warning( $path . '.default', 'Default value does not match type "' . $type . '"; ignored.' );
			}
		}
		$validation = array();
		if ( isset( $raw['validation'] ) && is_array( $raw['validation'] ) ) {
			foreach ( array( 'minLength', 'maxLength', 'minItems', 'maxItems' ) as $key ) {
				if ( isset( $raw['validation'][ $key ] ) && is_numeric( $raw['validation'][ $key ] ) ) {
					$validation[ $key ] = max( 0, (int) $raw['validation'][ $key ] );
				}
			}
			$unknown = array_diff( array_keys( $raw['validation'] ), array( 'minLength', 'maxLength', 'minItems', 'maxItems' ) );
			if ( $unknown ) {
				$this->report->warning( $path . '.validation', 'Unsupported validation rules not imported: ' . implode( ', ', $unknown ) . '.' );
			}
		}
		$p['validation'] = (object) $validation;
		if ( isset( $raw['formats'] ) && is_array( $raw['formats'] ) ) {
			$allowed      = $types[ $type ]['formats'] ?? array();
			$p['formats'] = array();
			foreach ( $raw['formats'] as $f ) {
				$f = is_string( $f ) ? strtolower( ltrim( $f, '.' ) ) : '';
				if ( in_array( $f, $allowed, true ) ) {
					$p['formats'][] = $f;
				} else {
					$this->report->warning( $path . '.formats', 'Format "' . $f . '" is not supported for ' . $type . '.' );
				}
			}
		}
		if ( 'repeater' === $type ) {
			$p['min']    = max( 0, (int) ( $raw['min'] ?? 1 ) );
			$p['max']    = max( $p['min'], min( 200, (int) ( $raw['max'] ?? 50 ) ) );
			$p['fields'] = array();
			$seen        = array();
			$fields      = $raw['fields'] ?? null;
			if ( ! is_array( $fields ) || array() === $fields ) {
				$this->report->error( $path . '.fields', 'A repeatable group needs at least one field.' );
				return null;
			}
			foreach ( $fields as $j => $field ) {
				$f = $this->placeholder( $field, $path . '.fields[' . $j . ']', true );
				if ( null === $f ) {
					continue;
				}
				if ( isset( $seen[ $f['id'] ] ) ) {
					$this->report->error( $path . '.fields[' . $j . '].id', 'Duplicate field id "' . $f['id'] . '".' );
					continue;
				}
				$seen[ $f['id'] ] = true;
				$p['fields'][]    = $f;
			}
		}
		return $p;
	}

	/**
	 * Validate one node recursively.
	 *
	 * @param mixed       $raw Raw node.
	 * @param string      $path Path.
	 * @param int         $depth Depth.
	 * @param string|null $repeater Active repeater source.
	 * @param bool        $top_level Whether the node is at section level.
	 * @return array<string, mixed>|null
	 */
	private function node( mixed $raw, string $path, int $depth, ?string $repeater, bool $top_level ): ?array {
		if ( ! is_array( $raw ) ) {
			$this->report->error( $path, 'Node must be an object.' );
			return null;
		}
		if ( $depth > self::MAX_DEPTH ) {
			$this->report->error( $path, 'Nesting is deeper than ' . self::MAX_DEPTH . ' levels.' );
			return null;
		}
		if ( ++$this->node_count > self::MAX_NODES ) {
			if ( self::MAX_NODES + 1 === $this->node_count ) {
				$this->report->error( $path, 'Template exceeds ' . self::MAX_NODES . ' elements.' );
			}
			return null;
		}
		$type = $raw['type'] ?? null;
		$def  = is_string( $type ) ? Registry::element( $type ) : null;
		if ( null === $def ) {
			$this->report->error( $path . '.type', 'Unsupported element type "' . ( is_string( $type ) ? $type : '?' ) . '". See SUPPORTED_COMPONENTS.md.' );
			return null;
		}
		if ( 'section' === $type && ! $top_level ) {
			$this->report->warning( $path, 'Sections cannot be nested; converted to a container.' );
			$type = 'container';
			$def  = (array) Registry::element( 'container' );
		}
		$this->used_types[ $type ] = true;

		$id = $raw['id'] ?? null;
		if ( ! is_string( $id ) || ! preg_match( Ids::NODE_PATTERN, $id ) ) {
			if ( null !== $id ) {
				$this->report->warning( $path . '.id', 'Invalid node id replaced.' );
			}
			$id = Ids::node();
		}
		if ( isset( $this->seen_ids[ $id ] ) ) {
			$this->report->warning( $path . '.id', 'Duplicate node id "' . $id . '" replaced with a unique id.' );
			$id = Ids::node();
		}
		$this->seen_ids[ $id ] = true;

		$node = array(
			'id'   => $id,
			'type' => $type,
		);
		if ( isset( $raw['name'] ) ) {
			$node['name'] = (string) Values::text( $raw['name'], 120 );
		}

		// Props.
		$props     = array();
		$raw_props = $raw['props'] ?? array();
		if ( ! is_array( $raw_props ) ) {
			$this->report->warning( $path . '.props', 'props must be an object; ignored.' );
			$raw_props = array();
		}
		foreach ( $raw_props as $key => $value ) {
			$pdef = $def['props'][ $key ] ?? null;
			if ( null === $pdef ) {
				$this->report->warning( $path . '.props.' . $key, 'Property "' . $key . '" is not supported by "' . $type . '" and was not imported.' );
				continue;
			}
			$r = Values::typed( $pdef['type'], $value, $pdef );
			if ( ! $r['ok'] ) {
				$dangerous = ( is_string( $value ) && ( Values::html_is_dangerous( $value ) || preg_match( '/^\s*(?:javascript|data|vbscript):/i', $value ) ) ) || ( 'style' === $pdef['type'] );
				$this->report->add( $dangerous ? 'error' : 'warning', $path . '.props.' . $key, ( $dangerous ? 'Unsafe value rejected' : 'Invalid value not imported' ) . ' (expected ' . $pdef['type'] . ').' );
				continue;
			}
			if ( 'placeholderRef' === $pdef['type'] && '' !== $r['value'] ) {
				$ref = $this->placeholders[ $r['value'] ] ?? null;
				if ( null === $ref || ( isset( $pdef['placeholderType'] ) && $ref['type'] !== $pdef['placeholderType'] ) ) {
					$this->report->warning( $path . '.props.' . $key, 'Referenced placeholder "' . $r['value'] . '" does not exist or is not a ' . ( $pdef['placeholderType'] ?? '' ) . '.' );
					continue;
				}
			}
			if ( 'textStyleRef' === $pdef['type'] && '' !== $r['value'] && ! in_array( $r['value'], $this->text_styles, true ) ) {
				$this->report->warning( $path . '.props.' . $key, 'Text style "' . $r['value'] . '" is not defined in tokens.textStyles.' );
				continue;
			}
			if ( 'image' === $pdef['type'] && is_array( $r['value'] ) && isset( $r['value']['asset'] ) && ! isset( $this->asset_ids[ $r['value']['asset'] ] ) ) {
				$this->report->warning( $path . '.props.' . $key, 'Image refers to undeclared asset "' . $r['value']['asset'] . '".' );
			}
			$props[ $key ] = $r['value'];
		}
		if ( 'repeater' === $type ) {
			if ( empty( $props['source'] ) ) {
				$this->report->warning( $path . '.props.source', 'Repeatable group has no source placeholder; it will render nothing until one is chosen.' );
			} elseif ( null !== $repeater ) {
				$this->report->error( $path, 'Repeatable groups cannot be nested.' );
				return null;
			}
		}
		if ( $props ) {
			$node['props'] = $props;
		}

		// Style.
		if ( isset( $raw['style'] ) ) {
			$r = StyleSanitizer::responsive( $raw['style'], $path . '.style', ! empty( $def['allowAbsolute'] ) );
			$this->report->merge( $r['issues'] );
			if ( $r['style'] ) {
				$node['style'] = $r['style'];
			}
		}

		// Visibility.
		if ( isset( $raw['hidden'] ) && is_array( $raw['hidden'] ) ) {
			$hidden = array();
			foreach ( Registry::breakpoints() as $bp ) {
				if ( ! empty( $raw['hidden'][ $bp ] ) ) {
					$hidden[ $bp ] = true;
				}
			}
			if ( $hidden ) {
				$node['hidden'] = $hidden;
			}
		}
		if ( ! empty( $raw['locked'] ) ) {
			$node['locked'] = true;
		}
		if ( isset( $raw['customizable'] ) ) {
			$node['customizable'] = (bool) $raw['customizable'];
		}
		if ( isset( $raw['optional'] ) ) {
			$node['optional'] = (bool) $raw['optional'];
		}

		// Bindings.
		if ( isset( $raw['bind'] ) ) {
			$bind = $this->binding( $raw['bind'], $def, $path . '.bind', 'repeater' === $type ? ( $props['source'] ?? $repeater ) : $repeater );
			if ( $bind ) {
				$node['bind'] = $bind;
			}
		}

		// Children.
		if ( isset( $raw['children'] ) ) {
			if ( empty( $def['container'] ) ) {
				if ( array() !== $raw['children'] ) {
					$this->report->warning( $path . '.children', '"' . $type . '" cannot contain other elements; children were not imported.' );
				}
			} elseif ( ! is_array( $raw['children'] ) || ! array_is_list( $raw['children'] ) ) {
				$this->report->warning( $path . '.children', 'children must be an array.' );
			} else {
				$child_repeater   = 'repeater' === $type ? ( $props['source'] ?? null ) : $repeater;
				$node['children'] = array();
				foreach ( $raw['children'] as $i => $child ) {
					$c = $this->node( $child, $path . '.children[' . $i . ']', $depth + 1, $child_repeater, false );
					if ( null !== $c ) {
						$node['children'][] = $c;
					}
				}
			}
		} elseif ( ! empty( $def['container'] ) ) {
			$node['children'] = array();
		}
		return $node;
	}

	/**
	 * Validate a binding map.
	 *
	 * @param mixed                $raw Raw binding (string or object).
	 * @param array<string, mixed> $def Element definition.
	 * @param string               $path Path.
	 * @param string|null          $repeater Active repeater source.
	 * @return array<string, string>
	 */
	private function binding( mixed $raw, array $def, string $path, ?string $repeater ): array {
		$bind_props = $def['bindProps'] ?? array();
		if ( is_string( $raw ) ) {
			$primary = $def['primaryProp'] ?? array_key_first( $bind_props );
			if ( null === $primary || ! isset( $bind_props[ $primary ] ) ) {
				$this->report->warning( $path, 'This element cannot be bound to content.' );
				return array();
			}
			$raw = array( $primary => $raw );
		}
		if ( ! is_array( $raw ) ) {
			$this->report->warning( $path, 'bind must be a placeholder id or an object of prop → placeholder id.' );
			return array();
		}
		$out = array();
		foreach ( $raw as $prop => $ref ) {
			if ( ! isset( $bind_props[ $prop ] ) ) {
				$this->report->warning( $path . '.' . $prop, 'Property "' . $prop . '" cannot be bound to content.' );
				continue;
			}
			if ( ! is_string( $ref ) ) {
				continue;
			}
			$placeholder = $this->resolve_ref( $ref, $repeater );
			if ( null === $placeholder ) {
				$this->report->warning( $path . '.' . $prop, 'Binding "' . $ref . '" does not match a placeholder' . ( str_contains( $ref, '.' ) ? ' field inside its repeatable group' : '' ) . '; it was not imported.' );
				continue;
			}
			if ( ! in_array( $placeholder['type'], $bind_props[ $prop ], true ) ) {
				$this->report->warning( $path . '.' . $prop, 'Placeholder "' . $ref . '" (' . $placeholder['type'] . ') cannot fill "' . $prop . '" (accepts: ' . implode( ', ', $bind_props[ $prop ] ) . ').' );
				continue;
			}
			$this->placeholders_used[ $ref ] = true;
			$out[ $prop ]                    = $ref;
		}
		return $out;
	}

	/**
	 * Used placeholders.
	 *
	 * @var array<string, bool>
	 */
	private array $placeholders_used = array();

	/**
	 * Resolve a placeholder reference ("id" or "repeater.field").
	 *
	 * @param string      $ref Reference.
	 * @param string|null $repeater Active repeater.
	 * @return array<string, mixed>|null
	 */
	private function resolve_ref( string $ref, ?string $repeater ): ?array {
		if ( str_contains( $ref, '.' ) ) {
			[ $group, $field ] = explode( '.', $ref, 2 );
			if ( $group !== $repeater || ! isset( $this->placeholders[ $group ] ) ) {
				return null;
			}
			foreach ( $this->placeholders[ $group ]['fields'] ?? array() as $f ) {
				if ( $f['id'] === $field ) {
					return $f;
				}
			}
			return null;
		}
		$p = $this->placeholders[ $ref ] ?? null;
		return ( null !== $p && 'repeater' !== $p['type'] ) ? $p : null;
	}

	/**
	 * Warn about placeholders that nothing displays.
	 *
	 * @param array<string, mixed> $template Template.
	 */
	private function check_unused_placeholders( array $template ): void {
		$used_repeaters = array();
		$walk           = function ( array $nodes ) use ( &$walk, &$used_repeaters ): void {
			foreach ( $nodes as $n ) {
				if ( in_array( $n['type'], array( 'repeater', 'chapter-nav' ), true ) && ! empty( $n['props']['source'] ) ) {
					$used_repeaters[ $n['props']['source'] ] = true;
				}
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $template['sections'] );
		foreach ( $template['components'] as $c ) {
			$walk( array( $c['node'] ) );
		}
		foreach ( $template['placeholders'] as $p ) {
			$used = 'repeater' === $p['type'] ? isset( $used_repeaters[ $p['id'] ] ) : isset( $this->placeholders_used[ $p['id'] ] );
			if ( ! $used ) {
				$this->report->warning( '$.placeholders.' . $p['id'], 'Placeholder "' . $p['id'] . '" is not displayed by any element.' );
			}
		}
		$this->placeholders_used = array();
	}
}
