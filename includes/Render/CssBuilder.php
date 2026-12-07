<?php
/**
 * Generates scoped CSS from validated template styles.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Render;

use Advercio\StoryStudio\Schema\Registry;

/**
 * Converts the responsive style objects of a validated template into CSS.
 *
 * Input must already have passed StyleSanitizer, so every value is known to
 * match a strict grammar. The JavaScript editor contains a line-for-line port
 * (src/lib/css-builder.js) so the canvas and the published page match.
 */
final class CssBuilder {

	/**
	 * Rules grouped by breakpoint.
	 *
	 * @var array<string, string[]>
	 */
	private array $rules = array();

	/**
	 * Constructor.
	 *
	 * @param string $scope CSS scope selector, e.g. "#ass-s-12".
	 */
	public function __construct( private string $scope ) {
		foreach ( Registry::breakpoints() as $bp ) {
			$this->rules[ $bp ] = array();
		}
	}

	/**
	 * Build the complete stylesheet for a template.
	 *
	 * @param array<string, mixed> $template Validated template.
	 */
	public function build( array $template ): string {
		$this->root( $template );
		foreach ( $template['tokens']['textStyles'] ?? array() as $name => $style ) {
			$this->add_style( '.ass-ts-' . $name, $style );
		}
		$walk = function ( array $nodes ) use ( &$walk ): void {
			foreach ( $nodes as $node ) {
				$this->node( $node );
				$walk( $node['children'] ?? array() );
			}
		};
		$walk( $template['sections'] ?? array() );
		return $this->render();
	}

	/**
	 * Root variables.
	 *
	 * @param array<string, mixed> $template Template.
	 */
	private function root( array $template ): void {
		$decl     = array();
		$deva     = array();
		$settings = $template['settings'] ?? array();
		foreach ( $template['tokens']['colors'] ?? array() as $name => $color ) {
			$decl[] = '--ass-c-' . $name . ':' . $color;
		}
		foreach ( $template['tokens']['fonts'] ?? array() as $name => $font ) {
			$decl[] = '--ass-f-' . $name . ':' . $font['family'];
			if ( ! empty( $font['devanagari'] ) ) {
				$deva[] = '--ass-f-' . $name . ':' . $font['devanagari'] . ',' . $font['family'];
			}
		}
		foreach ( array(
			'contentWidth' => '--ass-content-width',
			'wideWidth'    => '--ass-wide-width',
			'baseFontSize' => '--ass-base-size',
		) as $key => $var ) {
			if ( ! empty( $settings[ $key ] ) ) {
				$decl[] = $var . ':' . $settings[ $key ];
			}
		}
		if ( ! empty( $settings['backgroundColor'] ) ) {
			$decl[] = 'background-color:' . $this->value( $settings['backgroundColor'] );
		}
		if ( ! empty( $settings['textColor'] ) ) {
			$decl[] = 'color:' . $this->value( $settings['textColor'] );
		}
		if ( isset( $template['tokens']['fonts']['body'] ) ) {
			$decl[] = 'font-family:var(--ass-f-body)';
		}
		$decl[]                   = '--ass-deva-lh:' . (float) ( $settings['devanagariLineHeight'] ?? 1.85 );
		$this->rules['desktop'][] = $this->scope . '{' . implode( ';', $decl ) . '}';
		if ( $deva ) {
			$this->rules['desktop'][] = $this->scope . ':lang(hi),' . $this->scope . ' :lang(hi),' . $this->scope . ':lang(mr),' . $this->scope . ' :lang(mr),' . $this->scope . ':lang(ne),' . $this->scope . ' :lang(ne){' . implode( ';', $deva ) . '}';
		}
	}

	/**
	 * Rules for one node.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function node( array $node ): void {
		$def      = Registry::element( $node['type'] ) ?? array();
		$selector = '.ass-n-' . $node['id'];
		$style    = self::merge_style( $def['defaultStyle'] ?? array(), $node['style'] ?? array() );
		$this->add_style( $selector, $style );

		$props = $node['props'] ?? array();
		if ( in_array( $node['type'], array( 'section', 'container' ), true ) ) {
			if ( ! empty( $props['overlayColor'] ) ) {
				$this->rules['desktop'][] = $this->scope . ' ' . $selector . '>.ass-overlay{background:' . $this->value( $props['overlayColor'] ) . ';opacity:' . (float) ( $props['overlayOpacity'] ?? 0.4 ) . '}';
			}
		}
		if ( 'section' === $node['type'] && ! empty( $props['innerWidth'] ) ) {
			$this->rules['desktop'][] = $this->scope . ' ' . $selector . '>.ass-inner{max-width:' . $props['innerWidth'] . '}';
		}
		if ( 'chart' === $node['type'] && ! empty( $props['barColor'] ) ) {
			$this->rules['desktop'][] = $this->scope . ' ' . $selector . '{--ass-bar:' . $this->value( $props['barColor'] ) . '}';
		}
		if ( 'repeater' === $node['type'] ) {
			foreach ( array(
				'oddStyle'  => '>.ass-ri-odd',
				'evenStyle' => '>.ass-ri-even',
			) as $key => $suffix ) {
				if ( ! empty( $props[ $key ] ) && is_array( $props[ $key ] ) ) {
					$this->add_style( $selector . $suffix, $props[ $key ] );
				}
			}
		}
	}

	/**
	 * Merge two responsive styles (b wins).
	 *
	 * @param array<string, array<string, mixed>> $a Base.
	 * @param array<string, array<string, mixed>> $b Override.
	 * @return array<string, array<string, mixed>>
	 */
	public static function merge_style( array $a, array $b ): array {
		foreach ( $b as $bp => $values ) {
			$a[ $bp ] = array_merge( $a[ $bp ] ?? array(), $values );
		}
		return $a;
	}

	/**
	 * Add responsive rules for a selector.
	 *
	 * @param string                              $selector Selector (unscoped).
	 * @param array<string, array<string, mixed>> $style Responsive style.
	 */
	private function add_style( string $selector, array $style ): void {
		foreach ( Registry::breakpoints() as $bp ) {
			if ( empty( $style[ $bp ] ) ) {
				continue;
			}
			$decls = $this->declarations( $style[ $bp ] );
			if ( $decls ) {
				$this->rules[ $bp ][] = $this->scope . ' ' . $selector . '{' . implode( ';', $decls ) . '}';
			}
		}
	}

	/**
	 * Convert a flat style object to declarations.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return string[]
	 */
	public function declarations( array $values ): array {
		$defs     = Registry::style_properties();
		$registry = Registry::styles();
		$out      = array();
		$filters  = array();
		$images   = array();
		$sizes    = array();
		foreach ( $values as $key => $value ) {
			$def = $defs[ $key ] ?? null;
			if ( null === $def ) {
				continue;
			}
			switch ( $key ) {
				case 'grayscale':
				case 'sepia':
					$filters[] = $key . '(' . (float) $value . '%)';
					continue 2;
				case 'backgroundPattern':
					if ( 'none' !== $value && isset( $registry['patterns'][ $value ] ) ) {
						$images[] = $registry['patterns'][ $value ]['image'];
						$sizes[]  = $registry['patterns'][ $value ]['size'];
					}
					continue 2;
				case 'backgroundGradient':
					$images[] = $value;
					$sizes[]  = 'auto';
					continue 2;
				case 'boxShadow':
					$value = $registry['shadowPresets'][ $value ] ?? $value;
					break;
				case 'rotate':
					$value = (float) $value . 'deg';
					break;
			}
			if ( null === $def['css'] ) {
				continue;
			}
			$out[] = $def['css'] . ':' . $this->value( $value, $key );
		}
		if ( $filters ) {
			$out[] = 'filter:' . implode( ' ', $filters );
		}
		if ( $images ) {
			$out[] = 'background-image:' . implode( ',', $images );
			$out[] = 'background-size:' . implode( ',', $sizes );
		}
		return $out;
	}

	/**
	 * Convert token references.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Style key.
	 */
	private function value( mixed $value, string $key = 'color' ): string {
		$value = (string) $value;
		if ( str_starts_with( $value, 'token:' ) ) {
			$name = substr( $value, 6 );
			return 'fontFamily' === $key ? 'var(--ass-f-' . $name . ',inherit)' : 'var(--ass-c-' . $name . ',currentColor)';
		}
		return $value;
	}

	/**
	 * Produce the stylesheet text.
	 */
	private function render(): string {
		$css = implode( "\n", $this->rules['desktop'] );
		foreach ( Registry::breakpoints() as $bp ) {
			$max = Registry::breakpoint_max( $bp );
			if ( null === $max || empty( $this->rules[ $bp ] ) ) {
				continue;
			}
			$css .= "\n@media (max-width:" . $max . 'px){' . implode( "\n", $this->rules[ $bp ] ) . '}';
		}
		// Defence in depth: these sequences can never appear in sanitized input.
		return str_ireplace( array( '</style', '<script', '<!--' ), '', $css );
	}
}
