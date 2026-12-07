<?php
/**
 * Plain semantic HTML version of a story.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Render\Renderer;

/**
 * Generates clean, theme-styled HTML that is saved into post_content.
 *
 * It keeps the story readable if the plugin is deactivated, and gives feeds,
 * search, excerpts and SEO plugins real text to work with. The designed
 * version is rendered on top of it while the plugin is active.
 */
final class Fallback {

	/**
	 * Build fallback HTML.
	 *
	 * @param array<string, mixed> $story Story data.
	 */
	public static function html( array $story ): string {
		$template = $story['snapshot'] ?? array();
		$values   = $story['values'] ?? array();
		$out      = '';
		foreach ( $template['placeholders'] ?? array() as $p ) {
			$value = $values[ $p['id'] ] ?? ( $p['default'] ?? null );
			if ( StoryData::empty_value( $value ) || in_array( $p['role'] ?? '', array( 'title' ), true ) || 'title' === $p['id'] ) {
				continue;
			}
			if ( 'repeater' === $p['type'] ) {
				foreach ( (array) $value as $item ) {
					foreach ( $p['fields'] as $f ) {
						$v = $item[ $f['id'] ] ?? null;
						if ( ! StoryData::empty_value( $v ) ) {
							$out .= self::value( $f, $v, true );
						}
					}
				}
				continue;
			}
			$out .= self::value( $p, $value, false );
		}
		return "<!-- advercio-story-studio:fallback -->\n" . $out;
	}

	/**
	 * One value.
	 *
	 * @param array<string, mixed> $p Placeholder.
	 * @param mixed                $v Value.
	 * @param bool                 $in_repeater Inside a chapter.
	 */
	private static function value( array $p, mixed $v, bool $in_repeater ): string {
		$role = $p['role'] ?? '';
		switch ( $p['type'] ) {
			case 'text':
				if ( $in_repeater && ( 'title' === $role || preg_match( '/head|title/', $p['id'] ) ) ) {
					return '<h2>' . Renderer::esc( (string) $v ) . "</h2>\n";
				}
				return '<p>' . Renderer::inline_text( (string) $v ) . "</p>\n";
			case 'author':
			case 'date':
				return '';
			case 'richtext':
				return Renderer::kses( (string) $v ) . "\n";
			case 'image':
				$url = (string) ( $v['url'] ?? '' );
				if ( '' === $url && ! empty( $v['id'] ) && function_exists( 'wp_get_attachment_url' ) ) {
					$url = (string) wp_get_attachment_url( (int) $v['id'] );
				}
				if ( '' === $url ) {
					return '';
				}
				$caption = trim( ( $v['caption'] ?? '' ) . ( ! empty( $v['credit'] ) ? ' — ' . $v['credit'] : '' ) );
				return '<figure><img src="' . Renderer::esc( $url ) . '" alt="' . Renderer::esc( (string) ( $v['alt'] ?? '' ) ) . '" loading="lazy">' . ( '' !== $caption ? '<figcaption>' . Renderer::esc( $caption ) . '</figcaption>' : '' ) . "</figure>\n";
			case 'quote':
				return '<blockquote><p>' . Renderer::inline_text( (string) ( $v['text'] ?? '' ) ) . '</p>' . ( ! empty( $v['cite'] ) ? '<cite>' . Renderer::esc( (string) $v['cite'] ) . '</cite>' : '' ) . "</blockquote>\n";
			case 'list':
			case 'facts':
				return '<ul>' . implode( '', array_map( static fn( $i ) => '<li>' . Renderer::esc( (string) $i ) . '</li>', (array) $v ) ) . "</ul>\n";
			case 'timeline':
				return '<ul>' . implode( '', array_map( static fn( $i ) => '<li><strong>' . Renderer::esc( (string) ( $i['date'] ?? '' ) ) . '</strong> ' . Renderer::esc( trim( ( $i['title'] ?? '' ) . ' ' . ( $i['text'] ?? '' ) ) ) . '</li>', (array) $v ) ) . "</ul>\n";
			case 'stats':
				return '<ul>' . implode( '', array_map( static fn( $i ) => '<li><strong>' . Renderer::esc( (string) ( $i['value'] ?? '' ) ) . '</strong> ' . Renderer::esc( (string) ( $i['label'] ?? '' ) ) . '</li>', (array) $v ) ) . "</ul>\n";
			case 'sources':
				return '<h2>' . Renderer::esc( $p['name'] ) . '</h2><ol>' . implode(
					'',
					array_map(
						static fn( $i ) => '<li>' . Renderer::esc( (string) ( $i['text'] ?? '' ) ) . ( ! empty( $i['url'] ) ? ' <a href="' . Renderer::esc( (string) $i['url'] ) . '">' . Renderer::esc( (string) $i['url'] ) . '</a>' : '' ) . '</li>',
						(array) $v
					)
				) . "</ol>\n";
			case 'gallery':
				$html = '';
				foreach ( (array) $v as $img ) {
					$html .= self::value( array( 'type' => 'image' ) + $p, $img, $in_repeater );
				}
				return $html;
			case 'video':
			case 'audio':
			case 'map':
			case 'url':
				return '<p><a href="' . Renderer::esc( (string) $v ) . '">' . Renderer::esc( $p['name'] ) . "</a></p>\n";
		}
		return '';
	}
}
