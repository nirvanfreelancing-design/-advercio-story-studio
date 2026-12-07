<?php
/**
 * Server-side story renderer.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Render;

use Advercio\StoryStudio\Schema\Registry;
use Advercio\StoryStudio\Schema\Values;

/**
 * Renders a validated template + story values into accessible HTML and CSS.
 *
 * All output is escaped here. Rich text is filtered through wp_kses (when
 * WordPress is loaded) with a narrow allow-list.
 */
final class Renderer {

	/**
	 * Options.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = array();

	/**
	 * Template being rendered.
	 *
	 * @var array<string, mixed>
	 */
	private array $template = array();

	/**
	 * Story values.
	 *
	 * @var array<string, mixed>
	 */
	private array $values = array();

	/**
	 * Placeholder definitions by id (fields as "group.field").
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $placeholders = array();

	/**
	 * Repeater context stack.
	 *
	 * @var array<int, array{source: string, item: array<string, mixed>, index: int}>
	 */
	private array $context = array();

	/**
	 * Whether the front-end script is needed.
	 *
	 * @var bool
	 */
	private bool $needs_script = false;

	/**
	 * Render.
	 *
	 * @param array<string, mixed> $template Validated template.
	 * @param array<string, mixed> $values   Story values keyed by placeholder id.
	 * @param array<string, mixed> $options  Options: mode (story|template), key, images (callable), assets (array), related (callable), lang.
	 * @return array{html: string, css: string, webfonts: string[], script: bool}
	 */
	public function render( array $template, array $values = array(), array $options = array() ): array {
		$this->template     = $template;
		$this->values       = $values;
		$this->options      = $options + array(
			'mode'    => 'story',
			'key'     => 'preview',
			'images'  => null,
			'assets'  => array(),
			'related' => null,
			'lang'    => '',
			'credits' => null,
		);
		$this->context      = array();
		$this->needs_script = false;
		$this->placeholders = array();
		foreach ( $template['placeholders'] ?? array() as $p ) {
			$this->placeholders[ $p['id'] ] = $p;
			foreach ( $p['fields'] ?? array() as $f ) {
				$this->placeholders[ $p['id'] . '.' . $f['id'] ] = $f;
			}
		}

		$key   = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $this->options['key'] );
		$scope = 'ass-s-' . $key;
		$body  = '';
		foreach ( $template['sections'] ?? array() as $section ) {
			$body .= $this->node( $section );
		}
		$lang  = (string) ( $this->options['lang'] ?: ( $template['settings']['lang'] ?? '' ) );
		$attrs = array(
			'class'             => 'ass-story ass-tpl-' . preg_replace( '/[^a-z0-9-]/', '-', (string) ( $template['id'] ?? 'template' ) ),
			'id'                => $scope,
			'data-ass-template' => ( $template['id'] ?? '' ) . '@' . ( $template['version'] ?? '' ),
		);
		if ( '' !== $lang && preg_match( '/^[a-z]{2,3}(?:-[A-Za-z]{2,4})?$/', $lang ) ) {
			$attrs['lang'] = $lang;
		}
		$html = '<div' . self::attrs( $attrs ) . '>' . $body . '</div>';

		$css = ( new CssBuilder( '#' . $scope ) )->build( $template );

		$webfonts = array();
		foreach ( $template['tokens']['fonts'] ?? array() as $font ) {
			foreach ( $font['webfonts'] ?? array() as $wf ) {
				$webfonts[] = $wf;
			}
		}
		return array(
			'html'     => $html,
			'css'      => $css,
			'webfonts' => array_values( array_unique( $webfonts ) ),
			'script'   => $this->needs_script,
		);
	}

	/**
	 * Render a node.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function node( array $node ): string {
		$def = Registry::element( $node['type'] );
		if ( null === $def ) {
			return '';
		}
		$props = $this->props( $node, $def );
		if ( null === $props ) {
			return '';
		}
		// Optional nodes disappear from stories when everything bound inside them is empty.
		if ( ! empty( $node['optional'] ) && 'story' === $this->options['mode'] && false === $this->bound_content( $node ) ) {
			return '';
		}
		$classes = array( 'ass-node', 'ass-' . $node['type'], 'ass-n-' . $node['id'] );
		foreach ( Registry::breakpoints() as $bp ) {
			if ( ! empty( $node['hidden'][ $bp ] ) ) {
				$classes[] = 'ass-hide-' . $bp;
			}
		}
		if ( ! empty( $props['preset'] ) ) {
			$classes[] = 'ass-ts-' . $props['preset'];
		}
		$attrs = array( 'class' => '' );
		if ( ! empty( $props['effect'] ) && 'none' !== $props['effect'] ) {
			$attrs['data-ass-effect'] = $props['effect'];
			$this->needs_script       = true;
		}
		if ( 'template' === $this->options['mode'] || ! empty( $this->options['annotate'] ) ) {
			$attrs['data-ass-node'] = $node['id'];
		}
		$method = 'el_' . str_replace( '-', '_', $node['type'] );
		$html   = method_exists( $this, $method ) ? $this->$method( $node, $props, $classes, $attrs ) : '';
		return $html;
	}

	/**
	 * Resolve props, including bindings. Returns null when the element should be skipped.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $def Definition.
	 * @return array<string, mixed>|null
	 */
	private function props( array $node, array $def ): ?array {
		$props = array();
		foreach ( $def['props'] ?? array() as $key => $pdef ) {
			$props[ $key ] = $pdef['default'] ?? null;
		}
		$props = array_merge( $props, $node['props'] ?? array() );
		$story = 'story' === $this->options['mode'];
		foreach ( $node['bind'] ?? array() as $prop => $ref ) {
			$value       = $this->lookup( $ref );
			$placeholder = $this->placeholders[ $ref ] ?? null;
			$type        = $placeholder['type'] ?? 'text';
			if ( self::is_empty( $value ) ) {
				if ( isset( $placeholder['default'] ) && ! self::is_empty( $placeholder['default'] ) ) {
					$value = $placeholder['default'];
				} elseif ( $story ) {
					// No content for this binding: hide the element in story mode when it is the primary content.
					$primary = $def['primaryProp'] ?? $prop;
					if ( $primary === $prop || in_array( $node['type'], array( 'section', 'container' ), true ) ) {
						if ( in_array( $node['type'], array( 'section', 'container' ), true ) ) {
							$props[ $prop ] = null;
							continue;
						}
						return null;
					}
					$props[ $prop ] = '';
					continue;
				} else {
					continue;
				}
			}
			$props = $this->apply_value( $props, $prop, $type, $value, $node );
		}
		return $props;
	}

	/**
	 * Whether anything bound inside a subtree has content.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return bool|null Null when the subtree has no bindings at all.
	 */
	private function bound_content( array $node ): ?bool {
		$found = null;
		foreach ( $node['bind'] ?? array() as $ref ) {
			if ( ! self::is_empty( $this->lookup( (string) $ref ) ) ) {
				return true;
			}
			$found = false;
		}
		if ( in_array( $node['type'], array( 'repeater', 'chapter-nav' ), true ) && ! empty( $node['props']['source'] ) ) {
			// Items are evaluated per item when rendered; here only whether any exist.
			return ! self::is_empty( $this->values[ $node['props']['source'] ] ?? null );
		}
		foreach ( $node['children'] ?? array() as $child ) {
			$r = $this->bound_content( $child );
			if ( true === $r ) {
				return true;
			}
			$found = $found ?? $r;
		}
		return $found;
	}

	/**
	 * Map a placeholder value onto an element prop.
	 *
	 * @param array<string, mixed> $props Props.
	 * @param string               $prop Prop.
	 * @param string               $type Placeholder type.
	 * @param mixed                $value Value.
	 * @param array<string, mixed> $node Node.
	 * @return array<string, mixed>
	 */
	private function apply_value( array $props, string $prop, string $type, mixed $value, array $node ): array {
		switch ( $type ) {
			case 'quote':
				$props[ $prop ] = is_array( $value ) ? (string) ( $value['text'] ?? '' ) : (string) $value;
				if ( 'pullquote' === $node['type'] && is_array( $value ) && ! empty( $value['cite'] ) && ! isset( $node['bind']['cite'] ) ) {
					$props['cite'] = (string) $value['cite'];
				}
				break;
			case 'richtext':
				if ( 'html' === $prop ) {
					$props['html'] = (string) $value;
				} else {
					$props[ $prop ]     = (string) $value;
					$props['__is_html'] = true;
				}
				break;
			case 'text':
			case 'date':
			case 'author':
			case 'number':
				if ( 'html' === $prop ) {
					$props['html'] = self::paragraphs( (string) $value );
				} else {
					$props[ $prop ] = is_scalar( $value ) ? (string) $value : '';
				}
				break;
			default:
				$props[ $prop ] = $value;
		}
		return $props;
	}

	/**
	 * Look up a placeholder value.
	 *
	 * @param string $ref Reference.
	 */
	private function lookup( string $ref ): mixed {
		if ( str_contains( $ref, '.' ) ) {
			[ $group, $field ] = explode( '.', $ref, 2 );
			for ( $i = count( $this->context ) - 1; $i >= 0; $i-- ) {
				if ( $this->context[ $i ]['source'] === $group ) {
					return $this->context[ $i ]['item'][ $field ] ?? null;
				}
			}
			return null;
		}
		return $this->values[ $ref ] ?? null;
	}

	/**
	 * Is a value empty?
	 *
	 * @param mixed $value Value.
	 */
	public static function is_empty( mixed $value ): bool {
		if ( null === $value || '' === $value || array() === $value ) {
			return true;
		}
		if ( is_string( $value ) ) {
			return '' === trim( self::strip( $value ) );
		}
		if ( is_array( $value ) && isset( $value['text'] ) && ! isset( $value['url'] ) && count( $value ) <= 2 ) {
			return '' === trim( (string) $value['text'] );
		}
		if ( is_array( $value ) && array_key_exists( 'items', $value ) && empty( $value['items'] ) ) {
			return true;
		}
		if ( is_array( $value ) && ! array_is_list( $value ) && ! isset( $value['id'] ) && ! isset( $value['url'] ) && ! isset( $value['asset'] ) && ( isset( $value['alt'] ) || isset( $value['caption'] ) || isset( $value['focalX'] ) ) && ! isset( $value['text'] ) && ! isset( $value['items'] ) ) {
			return true;
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Layout elements                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Section.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_section( array $node, array $props, array $classes, array $attrs ): string {
		$classes[] = ! empty( $props['fullBleed'] ) ? 'ass-bleed' : 'ass-boxed';
		$bg        = $this->background( $props, $classes );
		if ( ! empty( $props['anchor'] ) ) {
			$attrs['id'] = $props['anchor'];
		}
		if ( ! empty( $props['label'] ) ) {
			$attrs['aria-label'] = $props['label'];
		}
		$attrs['class'] = implode( ' ', $classes );
		$tag            = $props['tag'] ?? 'section';
		return '<' . $tag . self::attrs( $attrs ) . '>' . $bg . '<div class="ass-inner">' . $this->children( $node ) . '</div></' . $tag . '>';
	}

	/**
	 * Background image and overlay markup.
	 *
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes (modified).
	 */
	private function background( array $props, array &$classes ): string {
		$out = '';
		if ( ! empty( $props['bgImage'] ) && is_array( $props['bgImage'] ) ) {
			$img = $this->image_attrs( $props['bgImage'], 'full' );
			if ( null !== $img ) {
				$classes[]    = 'ass-has-bg';
				$img['alt']   = '';
				$img['class'] = 'ass-bg-img';
				$img['style'] = self::focal_style( $props['bgImage'] );
				if ( ! empty( $props['effect'] ) && 'parallax' === $props['effect'] ) {
					$img['data-ass-parallax'] = '1';
				}
				$out .= '<img' . self::attrs( $img ) . '>';
			}
		}
		if ( ! empty( $props['overlayColor'] ) ) {
			$classes[] = 'ass-has-overlay';
			$out      .= '<div class="ass-overlay" aria-hidden="true"></div>';
		}
		return $out;
	}

	/**
	 * Generic container.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_container( array $node, array $props, array $classes, array $attrs ): string {
		$bg             = $this->background( $props, $classes );
		$attrs['class'] = implode( ' ', $classes );
		$tag            = $props['tag'] ?? 'div';
		return '<' . $tag . self::attrs( $attrs ) . '>' . $bg . $this->children( $node ) . '</' . $tag . '>';
	}

	/**
	 * Columns.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_columns( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'div', $classes, $attrs, $this->children( $node ) );
	}

	/**
	 * Grid.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_grid( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'div', $classes, $attrs, $this->children( $node ) );
	}

	/**
	 * Stack.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_stack( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'div', $classes, $attrs, $this->children( $node ) );
	}

	/**
	 * Color panel.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_color_panel( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'div', $classes, $attrs, $this->children( $node ) );
	}

	/**
	 * Spacer.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_spacer( array $node, array $props, array $classes, array $attrs ): string {
		$attrs['aria-hidden'] = 'true';
		return $this->wrap( 'div', $classes, $attrs, '' );
	}

	/**
	 * Repeatable group.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_repeater( array $node, array $props, array $classes, array $attrs ): string {
		$source = (string) ( $props['source'] ?? '' );
		$items  = $this->values[ $source ] ?? null;
		if ( ! is_array( $items ) || array() === $items ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			$items = array( array(), array() ); // Template preview: show two sample items using design defaults.
		}
		$tag    = $props['itemTag'] ?? 'article';
		$prefix = $props['anchorPrefix'] ?: 'chapter';
		$out    = '';
		foreach ( array_values( $items ) as $i => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$this->context[] = array(
				'source' => $source,
				'item'   => $item,
				'index'  => $i,
			);
			$item_attrs      = array(
				'class' => 'ass-repeater__item ' . ( 0 === $i % 2 ? 'ass-ri-odd' : 'ass-ri-even' ),
				'id'    => $prefix . '-' . ( $i + 1 ),
			);
			$out            .= '<' . $tag . self::attrs( $item_attrs ) . '>' . $this->children( $node ) . '</' . $tag . '>';
			array_pop( $this->context );
		}
		return $this->wrap( 'div', $classes, $attrs, $out );
	}

	/* ------------------------------------------------------------------ */
	/* Text elements                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Heading.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_heading( array $node, array $props, array $classes, array $attrs ): string {
		$level = max( 1, min( 6, (int) ( $props['level'] ?? 2 ) ) );
		return $this->wrap( 'h' . $level, $classes, $attrs, self::inline_text( (string) ( $props['text'] ?? '' ) ) );
	}

	/**
	 * Paragraph.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_paragraph( array $node, array $props, array $classes, array $attrs ): string {
		if ( ! empty( $props['dropCap'] ) ) {
			$classes[] = 'ass-dropcap';
		}
		$text  = (string) ( $props['text'] ?? '' );
		$inner = ! empty( $props['__is_html'] ) ? self::kses( $text ) : self::paragraphs( $text );
		return $this->wrap( 'div', $classes, $attrs, $inner );
	}

	/**
	 * Rich text.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_richtext( array $node, array $props, array $classes, array $attrs ): string {
		if ( ! empty( $props['dropCap'] ) ) {
			$classes[] = 'ass-dropcap';
		}
		return $this->wrap( 'div', $classes, $attrs, self::kses( (string) ( $props['html'] ?? '' ) ) );
	}

	/**
	 * Subtitle.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_subtitle( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'p', $classes, $attrs, self::inline_text( (string) ( $props['text'] ?? '' ) ) );
	}

	/**
	 * Caption.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_caption( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'p', $classes, $attrs, self::inline_text( (string) ( $props['text'] ?? '' ) ) );
	}

	/**
	 * Source note.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_source_note( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'p', $classes, $attrs, self::inline_text( (string) ( $props['text'] ?? '' ) ) );
	}

	/**
	 * Eyebrow.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_eyebrow( array $node, array $props, array $classes, array $attrs ): string {
		return $this->wrap( 'p', $classes, $attrs, self::esc( (string) ( $props['text'] ?? '' ) ) );
	}

	/**
	 * Pull quote.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_pullquote( array $node, array $props, array $classes, array $attrs ): string {
		$classes[] = 'ass-pq--' . ( $props['variant'] ?? 'classic' );
		$inner     = '<blockquote><p>' . self::inline_text( (string) ( $props['text'] ?? '' ) ) . '</p></blockquote>';
		if ( ! empty( $props['cite'] ) ) {
			$inner .= '<figcaption>' . self::esc( (string) $props['cite'] ) . '</figcaption>';
		}
		return $this->wrap( 'figure', $classes, $attrs, $inner );
	}

	/**
	 * Author information.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_author( array $node, array $props, array $classes, array $attrs ): string {
		$inner = '';
		if ( ! empty( $props['name'] ) ) {
			$inner .= '<span class="ass-author__byline">' . ( ! empty( $props['prefix'] ) ? '<span class="ass-author__prefix">' . self::esc( (string) $props['prefix'] ) . '</span> ' : '' ) . '<span class="ass-author__name">' . self::esc( (string) $props['name'] ) . '</span></span>';
		}
		if ( ! empty( $props['role'] ) ) {
			$inner .= '<span class="ass-author__role">' . self::esc( (string) $props['role'] ) . '</span>';
		}
		if ( ! empty( $props['date'] ) ) {
			$date      = (string) $props['date'];
			$datetime  = preg_match( '/^\d{4}-\d{2}-\d{2}/', $date ) ? substr( $date, 0, 10 ) : '';
			$display   = $datetime && function_exists( 'date_i18n' ) && false !== strtotime( $datetime ) ? date_i18n( (string) get_option( 'date_format', 'F j, Y' ), (int) strtotime( $datetime ) ) : $date;
			$inner    .= '<time class="ass-author__date"' . ( $datetime ? ' datetime="' . self::esc( $datetime ) . '"' : '' ) . '>' . self::esc( (string) $display ) . '</time>';
		}
		if ( '' === $inner ) {
			return '';
		}
		return $this->wrap( 'div', $classes, $attrs, $inner );
	}

	/**
	 * Numbered heading.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_numbered_heading( array $node, array $props, array $classes, array $attrs ): string {
		$number = (string) ( $props['number'] ?? '' );
		if ( ! empty( $props['autoNumber'] ) && $this->context ) {
			$number = str_pad( (string) ( end( $this->context )['index'] + 1 ), 2, '0', STR_PAD_LEFT );
		}
		$level = max( 1, min( 6, (int) ( $props['level'] ?? 2 ) ) );
		$inner = '<span class="ass-num" aria-hidden="true">' . self::esc( $number ) . '</span><span class="ass-num-text">' . self::inline_text( (string) ( $props['text'] ?? '' ) ) . '</span>';
		return $this->wrap( 'h' . $level, $classes, $attrs, $inner );
	}

	/* ------------------------------------------------------------------ */
	/* Media                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Image.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_image( array $node, array $props, array $classes, array $attrs ): string {
		$image = is_array( $props['image'] ?? null ) ? $props['image'] : array();
		$img   = $image ? $this->image_attrs( $image, ! empty( $props['fullBleed'] ) ? 'full' : 'large' ) : null;
		if ( null === $img ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			$classes[]      = 'ass-image--empty';
			$attrs['class'] = implode( ' ', $classes );
			return '<figure' . self::attrs( $attrs ) . '><div class="ass-image__frame ass-ratio-' . self::ratio_class( (string) ( $props['ratio'] ?? 'auto' ) ) . '"><span class="ass-image__placeholder">' . self::esc( $this->label( 'Image' ) ) . '</span></div></figure>';
		}
		$ratio = (string) ( $image['crop'] ?? $props['ratio'] ?? 'auto' );
		if ( ! empty( $props['fullBleed'] ) ) {
			$classes[] = 'ass-bleed';
		}
		if ( ! empty( $props['mask'] ) && 'none' !== $props['mask'] ) {
			$classes[] = 'ass-mask--' . $props['mask'];
		}
		$classes[] = 'ass-fit--' . ( $props['fit'] ?? 'cover' );
		if ( ! empty( $props['priority'] ) ) {
			$img['loading']       = 'eager';
			$img['fetchpriority'] = 'high';
		}
		$style        = self::focal_style( $image );
		$img['style'] = $style;
		$inner        = '<div class="ass-image__frame ass-ratio-' . self::ratio_class( $ratio ) . '"><img' . self::attrs( $img ) . '></div>';
		$caption      = ! empty( $props['showCaption'] ) ? (string) ( $image['caption'] ?? '' ) : '';
		$image        = $this->with_credits( $image );
		$credit       = ! empty( $props['showCredit'] ) ? (string) ( $image['credit'] ?? '' ) : '';
		$inner       .= self::figcaption( $caption, $credit, (string) ( $image['source'] ?? '' ) );
		return $this->wrap( 'figure', $classes, $attrs, $inner );
	}

	/**
	 * Gallery.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_gallery( array $node, array $props, array $classes, array $attrs ): string {
		$images = is_array( $props['images'] ?? null ) ? $props['images'] : array();
		$items  = '';
		foreach ( $images as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$img = $this->image_attrs( $image, 'large' );
			if ( null === $img ) {
				continue;
			}
			$img['style'] = self::focal_style( $image );
			$image        = $this->with_credits( $image );
			$items       .= '<figure class="ass-gallery__item"><div class="ass-image__frame ass-ratio-' . self::ratio_class( (string) ( $props['ratio'] ?? 'auto' ) ) . '"><img' . self::attrs( $img ) . '></div>' . ( ! empty( $props['showCaptions'] ) ? self::figcaption( (string) ( $image['caption'] ?? '' ), (string) ( $image['credit'] ?? '' ), '' ) : '' ) . '</figure>';
		}
		if ( '' === $items ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			for ( $i = 0; $i < 3; $i++ ) {
				$items .= '<figure class="ass-gallery__item ass-image--empty"><div class="ass-image__frame ass-ratio-4-3"><span class="ass-image__placeholder">' . self::esc( $this->label( 'Image' ) ) . '</span></div></figure>';
			}
		}
		$classes[]      = 'ass-gallery--' . ( $props['layout'] ?? 'grid' );
		$attrs['style'] = '--ass-cols:' . max( 1, min( 6, (int) ( $props['columns'] ?? 3 ) ) );
		return $this->wrap( 'div', $classes, $attrs, $items );
	}

	/**
	 * Image comparison.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_image_compare( array $node, array $props, array $classes, array $attrs ): string {
		$before = is_array( $props['before'] ?? null ) ? $this->image_attrs( $props['before'], 'large' ) : null;
		$after  = is_array( $props['after'] ?? null ) ? $this->image_attrs( $props['after'], 'large' ) : null;
		if ( null === $before || null === $after ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			return $this->wrap( 'div', array_merge( $classes, array( 'ass-image--empty' ) ), $attrs, '<div class="ass-image__frame ass-ratio-16-9"><span class="ass-image__placeholder">' . self::esc( $this->label( 'Before / after images' ) ) . '</span></div>' );
		}
		$this->needs_script      = true;
		$attrs['data-ass-compare'] = '1';
		$classes[]               = 'ass-ratio-' . self::ratio_class( (string) ( $props['ratio'] ?? '16/9' ) );
		$inner                   = '<figure class="ass-compare__pane ass-compare__before"><img' . self::attrs( $before ) . '><figcaption>' . self::esc( (string) ( $props['beforeLabel'] ?? '' ) ) . '</figcaption></figure>'
			. '<figure class="ass-compare__pane ass-compare__after"><img' . self::attrs( $after ) . '><figcaption>' . self::esc( (string) ( $props['afterLabel'] ?? '' ) ) . '</figcaption></figure>'
			. '<input class="ass-compare__range" type="range" min="0" max="100" value="50" aria-label="' . self::esc( $this->label( 'Comparison slider' ) ) . '" hidden>';
		return $this->wrap( 'div', $classes, $attrs, $inner );
	}

	/**
	 * Video.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_video( array $node, array $props, array $classes, array $attrs ): string {
		$url = (string) ( $props['url'] ?? '' );
		return $this->embed( 'video', $url, $props, $classes, $attrs, Embeds::video( $url ) );
	}

	/**
	 * Audio.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_audio( array $node, array $props, array $classes, array $attrs ): string {
		$url = (string) ( $props['url'] ?? '' );
		return $this->embed( 'audio', $url, $props, $classes, $attrs, Embeds::audio( $url ) );
	}

	/**
	 * Map.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_map( array $node, array $props, array $classes, array $attrs ): string {
		$url = (string) ( $props['url'] ?? '' );
		return $this->embed( 'map', $url, $props, $classes, $attrs, Embeds::map( $url ) );
	}

	/**
	 * Shared embed markup.
	 *
	 * @param string                           $kind Kind.
	 * @param string                           $url URL.
	 * @param array<string, mixed>             $props Props.
	 * @param string[]                         $classes Classes.
	 * @param array<string, mixed>             $attrs Attributes.
	 * @param array{kind: string, src: string}|null $embed Embed info.
	 */
	private function embed( string $kind, string $url, array $props, array $classes, array $attrs, ?array $embed ): string {
		$title = (string) ( $props['title'] ?? ucfirst( $kind ) );
		if ( '' === $url || null === Values::url( $url ) ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			return $this->wrap( 'figure', array_merge( $classes, array( 'ass-image--empty' ) ), $attrs, '<div class="ass-image__frame ass-ratio-16-9"><span class="ass-image__placeholder">' . self::esc( $this->label( ucfirst( $kind ) . ' embed' ) ) . '</span></div>' );
		}
		$ratio = self::ratio_class( (string) ( $props['ratio'] ?? '16/9' ) );
		if ( null === $embed ) {
			$inner = '<p class="ass-embed__link"><a href="' . self::esc( $url ) . '" rel="noopener nofollow">' . self::esc( $title ) . '</a></p>';
		} elseif ( 'iframe' === $embed['kind'] ) {
			$inner = '<div class="ass-embed__frame ass-ratio-' . ( 'audio' === $kind ? 'audio' : $ratio ) . '"><iframe src="' . self::esc( $embed['src'] ) . '" title="' . self::esc( $title ) . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen"></iframe></div>';
		} elseif ( 'video' === $embed['kind'] ) {
			$inner = '<div class="ass-embed__frame ass-ratio-' . $ratio . '"><video controls preload="metadata" src="' . self::esc( $embed['src'] ) . '" title="' . self::esc( $title ) . '"></video></div>';
		} else {
			$inner = '<audio controls preload="metadata" src="' . self::esc( $embed['src'] ) . '" aria-label="' . self::esc( $title ) . '"></audio>';
		}
		if ( ! empty( $props['caption'] ) ) {
			$inner .= '<figcaption class="ass-caption">' . self::esc( (string) $props['caption'] ) . '</figcaption>';
		}
		$classes[] = 'ass-embed';
		return $this->wrap( 'figure', $classes, $attrs, $inner );
	}

	/* ------------------------------------------------------------------ */
	/* Editorial                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Timeline.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_timeline( array $node, array $props, array $classes, array $attrs ): string {
		$items = is_array( $props['items'] ?? null ) ? $props['items'] : array();
		if ( ! $items ) {
			return '';
		}
		$classes[] = 'ass-timeline--' . ( $props['layout'] ?? 'vertical' );
		$inner     = ! empty( $props['title'] ) ? '<h3 class="ass-block-title">' . self::esc( (string) $props['title'] ) . '</h3>' : '';
		$inner    .= '<ol class="ass-timeline__list">';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$inner .= '<li class="ass-timeline__item"><span class="ass-timeline__date">' . self::esc( (string) ( $item['date'] ?? '' ) ) . '</span><div class="ass-timeline__body">';
			if ( ! empty( $item['title'] ) ) {
				$inner .= '<h4 class="ass-timeline__title">' . self::esc( (string) $item['title'] ) . '</h4>';
			}
			if ( ! empty( $item['text'] ) ) {
				$inner .= '<p>' . self::inline_text( (string) $item['text'] ) . '</p>';
			}
			$inner .= '</div></li>';
		}
		$inner .= '</ol>';
		return $this->wrap( 'div', $classes, $attrs, $inner );
	}

	/**
	 * Fact card.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_fact_card( array $node, array $props, array $classes, array $attrs ): string {
		return $this->list_block( 'aside', $props, $classes, $attrs, false );
	}

	/**
	 * Key takeaways.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_key_takeaways( array $node, array $props, array $classes, array $attrs ): string {
		return $this->list_block( 'aside', $props, $classes, $attrs, ! empty( $props['ordered'] ) );
	}

	/**
	 * List block helper.
	 *
	 * @param string               $tag Tag.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 * @param bool                 $ordered Ordered list.
	 */
	private function list_block( string $tag, array $props, array $classes, array $attrs, bool $ordered ): string {
		$items = array_filter( is_array( $props['items'] ?? null ) ? $props['items'] : array(), static fn( $i ) => is_string( $i ) && '' !== trim( $i ) );
		if ( ! $items ) {
			return '';
		}
		$list  = $ordered ? 'ol' : 'ul';
		$inner = ! empty( $props['title'] ) ? '<h3 class="ass-block-title">' . self::esc( (string) $props['title'] ) . '</h3>' : '';
		$inner .= '<' . $list . '>';
		foreach ( $items as $item ) {
			$inner .= '<li>' . self::inline_text( $item ) . '</li>';
		}
		$inner .= '</' . $list . '>';
		return $this->wrap( $tag, $classes, $attrs, $inner );
	}

	/**
	 * Statistics.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_stat_card( array $node, array $props, array $classes, array $attrs ): string {
		$items = is_array( $props['items'] ?? null ) ? $props['items'] : array();
		if ( ! $items ) {
			return '';
		}
		$attrs['style'] = '--ass-cols:' . max( 1, min( 4, (int) ( $props['columns'] ?? 3 ) ) );
		$inner          = ! empty( $props['title'] ) ? '<h3 class="ass-block-title">' . self::esc( (string) $props['title'] ) . '</h3>' : '';
		$inner         .= '<dl class="ass-stats">';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$inner .= '<div class="ass-stat"><dt class="ass-stat__label">' . self::esc( (string) ( $item['label'] ?? '' ) ) . '</dt><dd class="ass-stat__value">' . self::esc( (string) ( $item['value'] ?? '' ) ) . '</dd>' . ( ! empty( $item['note'] ) ? '<dd class="ass-stat__note">' . self::esc( (string) $item['note'] ) . '</dd>' : '' ) . '</div>';
		}
		$inner .= '</dl>';
		return $this->wrap( 'div', $classes, $attrs, $inner );
	}

	/**
	 * Chart (accessible CSS bar chart with a data table).
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_chart( array $node, array $props, array $classes, array $attrs ): string {
		$chart = is_array( $props['chart'] ?? null ) ? $props['chart'] : array();
		$items = is_array( $chart['items'] ?? null ) ? $chart['items'] : array();
		if ( ! $items ) {
			return '';
		}
		$max = 0.0;
		foreach ( $items as $item ) {
			$max = max( $max, abs( (float) ( $item['value'] ?? 0 ) ) );
		}
		$max       = $max > 0 ? $max : 1;
		$unit      = (string) ( $chart['unit'] ?? '' );
		$classes[] = 'ass-chart--' . ( 'column' === ( $chart['kind'] ?? 'bar' ) ? 'column' : 'bar' );
		$inner     = '<figcaption class="ass-block-title">' . self::esc( (string) ( $props['title'] ?? '' ) ) . '</figcaption><div class="ass-chart__bars" aria-hidden="true">';
		$table     = '<table class="ass-sr-only"><caption>' . self::esc( (string) ( $props['title'] ?? '' ) ) . '</caption><tbody>';
		foreach ( $items as $item ) {
			$value  = (float) ( $item['value'] ?? 0 );
			$pct    = round( abs( $value ) / $max * 100, 2 );
			$label  = self::esc( (string) ( $item['label'] ?? '' ) );
			$shown  = self::esc( self::number( $value ) . $unit );
			$inner .= '<div class="ass-chart__row"><span class="ass-chart__label">' . $label . '</span><span class="ass-chart__track"><span class="ass-chart__bar" style="--ass-v:' . $pct . '%"></span></span><span class="ass-chart__value">' . $shown . '</span></div>';
			$table .= '<tr><th scope="row">' . $label . '</th><td>' . $shown . '</td></tr>';
		}
		$inner .= '</div>' . $table . '</tbody></table>';
		if ( ! empty( $props['source'] ) ) {
			$inner .= '<p class="ass-source-note">' . self::esc( (string) $props['source'] ) . '</p>';
		}
		return $this->wrap( 'figure', $classes, $attrs, $inner );
	}

	/**
	 * Related stories.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_related_stories( array $node, array $props, array $classes, array $attrs ): string {
		$cards = array();
		if ( is_callable( $this->options['related'] ) ) {
			$cards = (array) call_user_func( $this->options['related'], $props );
		}
		if ( ! $cards ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			$count = (int) ( $props['count'] ?? 3 );
			for ( $i = 1; $i <= $count; $i++ ) {
				$cards[] = array(
					'title' => $this->label( 'Related story' ) . ' ' . $i,
					'url'   => '',
				);
			}
		}
		$inner = '<h2 class="ass-block-title">' . self::esc( (string) ( $props['title'] ?? '' ) ) . '</h2><ul class="ass-related__list">';
		foreach ( $cards as $card ) {
			$inner .= '<li class="ass-related__card">';
			if ( ! empty( $card['image'] ) && is_array( $card['image'] ) ) {
				$img = $this->image_attrs( $card['image'], 'medium_large' );
				if ( $img ) {
					$img['alt'] = '';
					$inner     .= '<div class="ass-image__frame ass-ratio-3-2"><img' . self::attrs( $img ) . '></div>';
				}
			}
			$title  = self::esc( (string) ( $card['title'] ?? '' ) );
			$inner .= ! empty( $card['url'] ) ? '<a class="ass-related__title" href="' . self::esc( (string) $card['url'] ) . '">' . $title . '</a>' : '<span class="ass-related__title">' . $title . '</span>';
			$inner .= '</li>';
		}
		$inner .= '</ul>';
		return $this->wrap( 'nav', $classes, $attrs + array( 'aria-label' => (string) ( $props['title'] ?? '' ) ), $inner );
	}

	/**
	 * Chapter navigation.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_chapter_nav( array $node, array $props, array $classes, array $attrs ): string {
		$source = (string) ( $props['source'] ?? '' );
		$items  = $this->values[ $source ] ?? array();
		$field  = (string) ( $props['titleField'] ?? 'heading' );
		$prefix = (string) ( $props['anchorPrefix'] ?: 'chapter' );
		$links  = '';
		if ( is_array( $items ) ) {
			foreach ( array_values( $items ) as $i => $item ) {
				$title = is_array( $item ) ? (string) ( $item[ $field ] ?? '' ) : '';
				if ( '' === trim( $title ) ) {
					$title = $this->label( 'Chapter' ) . ' ' . ( $i + 1 );
				}
				$links .= '<li><a href="#' . self::esc( $prefix . '-' . ( $i + 1 ) ) . '">' . self::esc( $title ) . '</a></li>';
			}
		}
		if ( '' === $links ) {
			if ( 'story' === $this->options['mode'] ) {
				return '';
			}
			$links = '<li><a href="#">' . self::esc( $this->label( 'Chapter' ) ) . ' 1</a></li><li><a href="#">' . self::esc( $this->label( 'Chapter' ) ) . ' 2</a></li>';
		}
		if ( ! empty( $props['sticky'] ) ) {
			$classes[]          = 'ass-chapter-nav--sticky';
			$this->needs_script = true;
		}
		$attrs['aria-label'] = (string) ( $props['title'] ?? 'Chapters' );
		$inner               = ( ! empty( $props['title'] ) ? '<p class="ass-block-title">' . self::esc( (string) $props['title'] ) . '</p>' : '' ) . '<ol>' . $links . '</ol>';
		return $this->wrap( 'nav', $classes, $attrs, $inner );
	}

	/**
	 * Divider.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_divider( array $node, array $props, array $classes, array $attrs ): string {
		$classes[]      = 'ass-divider--' . ( $props['variant'] ?? 'line' );
		$attrs['class'] = implode( ' ', $classes );
		return '<hr' . self::attrs( $attrs ) . '>';
	}

	/**
	 * Sources list.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_sources( array $node, array $props, array $classes, array $attrs ): string {
		$items = is_array( $props['items'] ?? null ) ? $props['items'] : array();
		$items = array_filter( $items, static fn( $i ) => is_array( $i ) && '' !== trim( (string) ( $i['text'] ?? '' ) ) );
		if ( ! $items ) {
			return '';
		}
		$inner = '<h2 class="ass-block-title">' . self::esc( (string) ( $props['title'] ?? '' ) ) . '</h2><ol>';
		foreach ( $items as $item ) {
			$inner .= '<li>' . self::inline_text( (string) $item['text'] );
			if ( ! empty( $item['url'] ) ) {
				$inner .= ' <a href="' . self::esc( (string) $item['url'] ) . '" rel="noopener nofollow">' . self::esc( (string) ( self::host( (string) $item['url'] ) ) ) . '</a>';
			}
			$inner .= '</li>';
		}
		$inner .= '</ol>';
		return $this->wrap( 'section', $classes, $attrs, $inner );
	}

	/**
	 * Shape.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_shape( array $node, array $props, array $classes, array $attrs ): string {
		$classes[]            = 'ass-shape--' . ( $props['shape'] ?? 'circle' );
		$attrs['aria-hidden'] = 'true';
		return $this->wrap( 'div', $classes, $attrs, '' );
	}

	/**
	 * Decorative line.
	 *
	 * @param array<string, mixed> $node Node.
	 * @param array<string, mixed> $props Props.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function el_decorative_line( array $node, array $props, array $classes, array $attrs ): string {
		$classes[]            = 'ass-line--' . ( $props['orientation'] ?? 'horizontal' );
		$attrs['aria-hidden'] = 'true';
		return $this->wrap( 'div', $classes, $attrs, '' );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Render children.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function children( array $node ): string {
		$out = '';
		foreach ( $node['children'] ?? array() as $child ) {
			$out .= $this->node( $child );
		}
		return $out;
	}

	/**
	 * Wrap content.
	 *
	 * @param string               $tag Tag.
	 * @param string[]             $classes Classes.
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $inner Inner HTML (already escaped).
	 */
	private function wrap( string $tag, array $classes, array $attrs, string $inner ): string {
		$attrs['class'] = implode( ' ', $classes );
		return '<' . $tag . self::attrs( $attrs ) . '>' . $inner . '</' . $tag . '>';
	}

	/**
	 * Image attributes for an image reference.
	 *
	 * @param array<string, mixed> $image Image.
	 * @param string               $size Size.
	 * @return array<string, mixed>|null
	 */
	private function image_attrs( array $image, string $size ): ?array {
		if ( is_callable( $this->options['images'] ) ) {
			$r = call_user_func( $this->options['images'], $image, $size );
			if ( is_array( $r ) && ! empty( $r['src'] ) ) {
				return $r + array(
					'loading'  => 'lazy',
					'decoding' => 'async',
				);
			}
		}
		$src = '';
		if ( ! empty( $image['asset'] ) && isset( $this->options['assets'][ $image['asset'] ] ) ) {
			$src = (string) ( $this->options['assets'][ $image['asset'] ]['url'] ?? '' );
		}
		if ( '' === $src && ! empty( $image['url'] ) ) {
			$src = (string) $image['url'];
		}
		if ( '' === $src || null === Values::url( $src ) ) {
			return null;
		}
		$attrs = array(
			'src'      => $src,
			'alt'      => (string) ( $image['alt'] ?? '' ),
			'loading'  => 'lazy',
			'decoding' => 'async',
		);
		if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
			$attrs['width']  = (int) $image['width'];
			$attrs['height'] = (int) $image['height'];
		}
		return $attrs;
	}

	/**
	 * Focal point style.
	 *
	 * @param array<string, mixed> $image Image.
	 */
	private static function focal_style( array $image ): string {
		if ( isset( $image['focalX'] ) || isset( $image['focalY'] ) ) {
			return 'object-position:' . (float) ( $image['focalX'] ?? 50 ) . '% ' . (float) ( $image['focalY'] ?? 50 ) . '%';
		}
		return '';
	}

	/**
	 * Fill an image's empty credit/source from the media library (when a
	 * "credits" callable is supplied by the WordPress layer).
	 *
	 * @param array<string, mixed> $image Image value.
	 * @return array<string, mixed>
	 */
	private function with_credits( array $image ): array {
		if ( empty( $image['id'] ) || ! is_callable( $this->options['credits'] ) || ( ! empty( $image['credit'] ) && ! empty( $image['source'] ) ) ) {
			return $image;
		}
		$meta = (array) call_user_func( $this->options['credits'], (int) $image['id'] );
		foreach ( array( 'credit', 'source' ) as $key ) {
			if ( empty( $image[ $key ] ) && ! empty( $meta[ $key ] ) ) {
				$image[ $key ] = (string) $meta[ $key ];
			}
		}
		return $image;
	}

	/**
	 * Figure caption with credit.
	 *
	 * @param string $caption Caption.
	 * @param string $credit Credit.
	 * @param string $source Source.
	 */
	private static function figcaption( string $caption, string $credit, string $source ): string {
		if ( '' === trim( $caption ) && '' === trim( $credit ) && '' === trim( $source ) ) {
			return '';
		}
		$out = '<figcaption class="ass-figcaption">';
		if ( '' !== trim( $caption ) ) {
			$out .= '<span class="ass-figcaption__text">' . self::inline_text( $caption ) . '</span>';
		}
		if ( '' !== trim( $credit ) ) {
			$out .= '<span class="ass-figcaption__credit">' . self::esc( $credit ) . '</span>';
		}
		if ( '' !== trim( $source ) ) {
			$out .= '<span class="ass-figcaption__source">' . self::esc( $source ) . '</span>';
		}
		return $out . '</figcaption>';
	}

	/**
	 * Ratio CSS class suffix.
	 *
	 * @param string $ratio Ratio.
	 */
	private static function ratio_class( string $ratio ): string {
		return preg_match( '#^\d+/\d+$#', $ratio ) ? str_replace( '/', '-', $ratio ) : 'auto';
	}

	/**
	 * Number formatting.
	 *
	 * @param float $value Value.
	 */
	private static function number( float $value ): string {
		return floor( $value ) == $value ? (string) (int) $value : rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * Translatable label.
	 *
	 * @param string $text Text.
	 */
	private function label( string $text ): string {
		return function_exists( '__' ) ? __( $text, 'advercio-story-studio' ) : $text; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
	}

	/**
	 * Escape text for HTML (text and attribute contexts).
	 *
	 * @param string $text Text.
	 */
	public static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Escape text and convert single line breaks to <br>.
	 *
	 * @param string $text Text.
	 */
	public static function inline_text( string $text ): string {
		return nl2br( self::esc( trim( $text ) ), false );
	}

	/**
	 * Plain text to paragraphs.
	 *
	 * @param string $text Text.
	 */
	public static function paragraphs( string $text ): string {
		$parts = preg_split( '/\R{2,}/', trim( $text ) );
		$out   = '';
		foreach ( (array) $parts as $part ) {
			if ( '' !== trim( (string) $part ) ) {
				$out .= '<p>' . self::inline_text( (string) $part ) . '</p>';
			}
		}
		return $out;
	}

	/**
	 * Filter rich text.
	 *
	 * @param string $html HTML.
	 */
	public static function kses( string $html ): string {
		return Values::kses( $html );
	}

	/**
	 * Build an attribute string.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	public static function attrs( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value || '' === $value ) {
				continue;
			}
			if ( ! preg_match( '/^[a-z][a-z0-9-]*$/', (string) $name ) ) {
				continue;
			}
			$out .= ' ' . $name . ( true === $value ? '' : '="' . self::esc( (string) $value ) . '"' );
		}
		return $out;
	}

	/**
	 * Strip tags without requiring WordPress.
	 *
	 * @param string $text Text.
	 */
	private static function strip( string $text ): string {
		return trim( (string) preg_replace( '/<[^>]*>/', '', $text ) );
	}

	/**
	 * Host part of a URL.
	 *
	 * @param string $url URL.
	 */
	private static function host( string $url ): string {
		$host = parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return is_string( $host ) ? (string) preg_replace( '/^www\./', '', $host ) : $url;
	}
}
