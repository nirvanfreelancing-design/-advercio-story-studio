<?php
/**
 * Suggests how imported article content fills template placeholders.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Render\Renderer;

/**
 * Builds placeholder values from a parsed content document.
 *
 * The result is only a suggestion: the Story Composer shows it to the user,
 * who confirms or edits every assignment. Content that could not be placed is
 * listed as unassigned rather than dropped.
 *
 * Content document:
 * { title, subtitle, intro, author, date, blocks: [ { type: heading|paragraph|quote|image|list|source, level?, text?, html?, items?, image?, cite? } ] }
 */
final class Mapper {

	private const ROLE_HINTS = array(
		'title'    => array( 'title', 'headline', 'main_heading', 'heading', 'शीर्षक' ),
		'subtitle' => array( 'subtitle', 'standfirst', 'dek', 'subheading', 'strapline' ),
		'intro'    => array( 'intro', 'introduction', 'lede', 'lead', 'summary', 'opening' ),
		'author'   => array( 'author', 'byline', 'writer', 'reporter' ),
		'date'     => array( 'date', 'publication_date', 'published', 'pubdate' ),
		'hero'     => array( 'hero', 'hero_image', 'cover', 'cover_image', 'lead_image', 'featured_image' ),
		'quote'    => array( 'quote', 'pull_quote', 'pullquote' ),
		'closing'  => array( 'closing', 'conclusion', 'epilogue', 'outro', 'ending' ),
		'sources'  => array( 'sources', 'references', 'bibliography' ),
		'chapters' => array( 'chapters', 'sections', 'parts', 'chapter' ),
	);

	private const CLOSING_HEADINGS = '/^(conclusion|epilogue|afterword|closing|in closing|उपसंहार|निष्कर्ष|अंत में|समापन)\b/iu';

	/**
	 * Suggest values.
	 *
	 * @param array<string, mixed> $template Template.
	 * @param array<string, mixed> $doc Content document.
	 * @return array{values: array<string, mixed>, assignments: array<string, string>, unassigned: array<int, array<string, mixed>>}
	 */
	public static function suggest( array $template, array $doc ): array {
		$values      = array();
		$assignments = array();
		$blocks      = array_values( (array) ( $doc['blocks'] ?? array() ) );
		$used        = array();
		$by_role     = self::placeholders_by_role( $template );

		// Split blocks into preamble, chapters and closing/sources.
		$preamble    = array();
		$chapters    = array();
		$closing     = array();
		$sources     = array();
		$current     = null;
		$mode        = 'preamble';
		$chapter_lvl = self::chapter_level( $blocks );
		foreach ( $blocks as $i => $block ) {
			$type = $block['type'] ?? '';
			if ( 'source' === $type ) {
				$sources[] = $i;
				continue;
			}
			if ( 'heading' === $type && (int) ( $block['level'] ?? 2 ) <= $chapter_lvl ) {
				$text = trim( (string) ( $block['text'] ?? '' ) );
				if ( preg_match( '/^(sources|references|bibliography|स्रोत|संदर्भ)\s*:?$/iu', $text ) ) {
					$mode       = 'sources';
					$used[ $i ] = true;
					continue;
				}
				if ( preg_match( self::CLOSING_HEADINGS, $text ) && isset( $by_role['closing'] ) ) {
					$mode      = 'closing';
					$closing[] = $i;
					continue;
				}
				$mode       = 'chapter';
				$chapters[] = array(
					'heading' => $i,
					'blocks'  => array(),
				);
				$current    = count( $chapters ) - 1;
				continue;
			}
			if ( 'sources' === $mode && in_array( $type, array( 'list', 'paragraph' ), true ) ) {
				$sources[] = $i;
				continue;
			}
			if ( 'chapter' === $mode && null !== $current ) {
				$chapters[ $current ]['blocks'][] = $i;
			} elseif ( 'closing' === $mode ) {
				$closing[] = $i;
			} else {
				$preamble[] = $i;
			}
		}

		$set = static function ( string $id, mixed $value, string $from ) use ( &$values, &$assignments ): void {
			if ( ! isset( $values[ $id ] ) && ! StoryData::empty_value( $value ) ) {
				$values[ $id ]      = $value;
				$assignments[ $id ] = $from;
			}
		};

		// Metadata fields.
		foreach ( array( 'title', 'subtitle', 'author', 'date' ) as $role ) {
			if ( isset( $by_role[ $role ] ) && ! empty( $doc[ $role ] ) ) {
				$set(
					$by_role[ $role ]['id'],
					self::convert(
						$by_role[ $role ]['type'],
						array(
							'type' => 'paragraph',
							'text' => (string) $doc[ $role ],
						)
					),
					'Story ' . $role
				);
			}
		}

		// Hero image: featured image or first image of the preamble.
		if ( isset( $by_role['hero'] ) ) {
			$hero = $doc['featuredImage'] ?? null;
			$from = 'Featured image';
			if ( empty( $hero ) ) {
				foreach ( $preamble as $i ) {
					if ( 'image' === ( $blocks[ $i ]['type'] ?? '' ) ) {
						$hero       = $blocks[ $i ]['image'] ?? null;
						$used[ $i ] = true;
						$from       = 'First image';
						break;
					}
				}
			}
			if ( ! empty( $hero ) ) {
				$set( $by_role['hero']['id'], $hero, $from );
			}
		}

		// Introduction: explicit intro or preamble paragraphs.
		if ( isset( $by_role['intro'] ) ) {
			if ( ! empty( $doc['intro'] ) ) {
				$set(
					$by_role['intro']['id'],
					self::convert(
						$by_role['intro']['type'],
						array(
							'type' => 'paragraph',
							'text' => (string) $doc['intro'],
						)
					),
					'Story introduction'
				);
			} else {
				$intro_blocks = array_values( array_filter( $preamble, static fn( $i ) => in_array( $blocks[ $i ]['type'] ?? '', array( 'paragraph', 'list' ), true ) ) );
				if ( $intro_blocks ) {
					if ( 'richtext' !== $by_role['intro']['type'] ) {
						$intro_blocks = array( $intro_blocks[0] );
					}
					$set( $by_role['intro']['id'], self::join( $by_role['intro']['type'], $blocks, $intro_blocks ), 'Opening paragraphs' );
					foreach ( $intro_blocks as $i ) {
						$used[ $i ] = true;
					}
				}
			}
		}

		// Chapters.
		$repeater = $by_role['chapters'] ?? null;
		if ( null === $repeater ) {
			foreach ( $template['placeholders'] ?? array() as $p ) {
				if ( 'repeater' === $p['type'] ) {
					$repeater = $p;
					break;
				}
			}
		}
		if ( null !== $repeater && $chapters ) {
			$items = array();
			foreach ( $chapters as $n => $chapter ) {
				$items[]                     = self::chapter_item( $repeater, $blocks, $chapter, $used );
				$used[ $chapter['heading'] ] = true;
			}
			$values[ $repeater['id'] ]      = $items;
			$assignments[ $repeater['id'] ] = sprintf( '%d chapter(s) split at headings', count( $items ) );
		}

		// Top-level quote: first unused quote.
		if ( isset( $by_role['quote'] ) ) {
			foreach ( $blocks as $i => $b ) {
				if ( 'quote' === ( $b['type'] ?? '' ) && empty( $used[ $i ] ) ) {
					$set( $by_role['quote']['id'], self::convert( $by_role['quote']['type'], $b ), 'Quote' );
					$used[ $i ] = true;
					break;
				}
			}
		}

		// Closing section.
		if ( isset( $by_role['closing'] ) && $closing ) {
			$body = array_values( array_filter( $closing, static fn( $i ) => 'heading' !== ( $blocks[ $i ]['type'] ?? '' ) ) );
			if ( $body ) {
				$set( $by_role['closing']['id'], self::join( $by_role['closing']['type'], $blocks, $body ), 'Closing section' );
				foreach ( $closing as $i ) {
					$used[ $i ] = true;
				}
			}
		}

		// Sources.
		if ( isset( $by_role['sources'] ) && $sources ) {
			$items = array();
			foreach ( $sources as $i ) {
				$b = $blocks[ $i ];
				if ( 'list' === ( $b['type'] ?? '' ) ) {
					foreach ( (array) ( $b['items'] ?? array() ) as $item ) {
						$items[] = self::source_item( (string) $item );
					}
				} else {
					$items[] = self::source_item( (string) ( $b['text'] ?? '' ) );
				}
				$used[ $i ] = true;
			}
			$set( $by_role['sources']['id'], $items, 'Sources section' );
		}

		$unassigned = array();
		foreach ( $blocks as $i => $b ) {
			if ( empty( $used[ $i ] ) ) {
				$unassigned[] = array( 'index' => $i ) + $b;
			}
		}
		return array(
			'values'      => $values,
			'assignments' => $assignments,
			'unassigned'  => $unassigned,
		);
	}

	/**
	 * Determine heading level used for chapters (the shallowest level below the title).
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 */
	private static function chapter_level( array $blocks ): int {
		$levels = array();
		foreach ( $blocks as $b ) {
			if ( 'heading' === ( $b['type'] ?? '' ) ) {
				$levels[] = (int) ( $b['level'] ?? 2 );
			}
		}
		return $levels ? max( 2, min( $levels ) ) : 2;
	}

	/**
	 * Build one chapter item.
	 *
	 * @param array<string, mixed>               $repeater Repeater placeholder.
	 * @param array<int, array<string, mixed>>   $blocks Blocks.
	 * @param array{heading: int, blocks: int[]} $chapter Chapter.
	 * @param array<int, bool>                   $used Used (modified).
	 * @return array<string, mixed>
	 */
	private static function chapter_item( array $repeater, array $blocks, array $chapter, array &$used ): array {
		$item   = array();
		$fields = array();
		foreach ( $repeater['fields'] as $f ) {
			$fields[ self::role_of( $f ) ][] = $f;
		}
		$heading = $fields['title'][0] ?? null;
		if ( null === $heading ) {
			foreach ( $repeater['fields'] as $f ) {
				if ( in_array( $f['type'], array( 'text' ), true ) && preg_match( '/head|title|शीर्षक/i', $f['id'] . ' ' . $f['name'] ) ) {
					$heading = $f;
					break;
				}
			}
		}
		if ( null !== $heading ) {
			$item[ $heading['id'] ] = (string) ( $blocks[ $chapter['heading'] ]['text'] ?? '' );
		}
		$text_field = null;
		foreach ( $repeater['fields'] as $f ) {
			if ( 'richtext' === $f['type'] ) {
				$text_field = $f;
				break;
			}
		}
		if ( null === $text_field ) {
			foreach ( $repeater['fields'] as $f ) {
				if ( 'text' === $f['type'] && ( null === $heading || $f['id'] !== $heading['id'] ) && preg_match( '/text|body|content|paragraph|copy/i', $f['id'] ) ) {
					$text_field = $f;
					break;
				}
			}
		}
		$image_field   = null;
		$caption_field = null;
		$credit_field  = null;
		$quote_field   = null;
		foreach ( $repeater['fields'] as $f ) {
			if ( 'image' === $f['type'] && null === $image_field ) {
				$image_field = $f;
			}
			if ( 'quote' === $f['type'] && null === $quote_field ) {
				$quote_field = $f;
			}
			if ( 'text' === $f['type'] && preg_match( '/caption/i', $f['id'] ) ) {
				$caption_field = $f;
			}
			if ( 'text' === $f['type'] && preg_match( '/credit|photographer/i', $f['id'] ) ) {
				$credit_field = $f;
			}
		}
		$body = array();
		foreach ( $chapter['blocks'] as $i ) {
			$b    = $blocks[ $i ];
			$type = $b['type'] ?? '';
			if ( 'image' === $type && null !== $image_field && ! isset( $item[ $image_field['id'] ] ) ) {
				$item[ $image_field['id'] ] = $b['image'] ?? array();
				if ( null !== $caption_field && ! empty( $b['image']['caption'] ) ) {
					$item[ $caption_field['id'] ] = $b['image']['caption'];
				}
				if ( null !== $credit_field && ! empty( $b['image']['credit'] ) ) {
					$item[ $credit_field['id'] ] = $b['image']['credit'];
				}
				$used[ $i ] = true;
				continue;
			}
			if ( 'quote' === $type && null !== $quote_field && ! isset( $item[ $quote_field['id'] ] ) ) {
				$item[ $quote_field['id'] ] = self::convert( 'quote', $b );
				$used[ $i ]                 = true;
				continue;
			}
			if ( in_array( $type, array( 'paragraph', 'list', 'heading', 'quote' ), true ) ) {
				$body[] = $i;
			}
		}
		if ( null !== $text_field && $body ) {
			$item[ $text_field['id'] ] = self::join( $text_field['type'], $blocks, $body );
			foreach ( $body as $i ) {
				$used[ $i ] = true;
			}
		}
		return $item;
	}

	/**
	 * Index placeholders by role.
	 *
	 * @param array<string, mixed> $template Template.
	 * @return array<string, array<string, mixed>>
	 */
	private static function placeholders_by_role( array $template ): array {
		$out = array();
		foreach ( $template['placeholders'] ?? array() as $p ) {
			$role = self::role_of( $p );
			if ( '' !== $role && ! isset( $out[ $role ] ) ) {
				if ( 'hero' === $role && 'image' !== $p['type'] ) {
					continue;
				}
				if ( 'chapters' === $role && 'repeater' !== $p['type'] ) {
					continue;
				}
				$out[ $role ] = $p;
			}
		}
		return $out;
	}

	/**
	 * Determine a placeholder's semantic role.
	 *
	 * @param array<string, mixed> $p Placeholder.
	 */
	private static function role_of( array $p ): string {
		$candidates = array_filter( array( $p['role'] ?? '', $p['id'] ?? '' ) );
		foreach ( $candidates as $candidate ) {
			$candidate = strtolower( (string) $candidate );
			foreach ( self::ROLE_HINTS as $role => $hints ) {
				if ( $candidate === $role || in_array( $candidate, $hints, true ) ) {
					return $role;
				}
			}
		}
		if ( 'author' === $p['type'] ) {
			return 'author';
		}
		if ( 'date' === $p['type'] ) {
			return 'date';
		}
		if ( 'sources' === $p['type'] ) {
			return 'sources';
		}
		return '';
	}

	/**
	 * Convert a block into a value of the given placeholder type.
	 *
	 * @param string               $type Type.
	 * @param array<string, mixed> $block Block.
	 */
	private static function convert( string $type, array $block ): mixed {
		$text = (string) ( $block['text'] ?? '' );
		switch ( $type ) {
			case 'richtext':
				return $block['html'] ?? Renderer::paragraphs( $text );
			case 'quote':
				return array(
					'text' => $text,
					'cite' => (string) ( $block['cite'] ?? '' ),
				);
			default:
				return $text;
		}
	}

	/**
	 * Join several blocks into one value.
	 *
	 * @param string                           $type Placeholder type.
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param int[]                            $indexes Indexes.
	 */
	private static function join( string $type, array $blocks, array $indexes ): string {
		if ( 'richtext' === $type ) {
			$html = '';
			foreach ( $indexes as $i ) {
				$html .= ContentImporter::block_html( $blocks[ $i ] );
			}
			return $html;
		}
		$parts = array();
		foreach ( $indexes as $i ) {
			$b       = $blocks[ $i ];
			$parts[] = 'list' === ( $b['type'] ?? '' ) ? implode( "\n", array_map( static fn( $x ) => '• ' . $x, (array) $b['items'] ) ) : (string) ( $b['text'] ?? '' );
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Parse a source line into text + URL.
	 *
	 * @param string $line Line.
	 * @return array{text: string, url: string}
	 */
	private static function source_item( string $line ): array {
		$url = '';
		if ( preg_match( '#https?://[^\s<>"\')]+#', $line, $m ) ) {
			$url  = rtrim( $m[0], '.,;' );
			$line = trim( str_replace( $m[0], '', $line ), " \t-–:()" );
		}
		return array(
			'text' => '' !== $line ? $line : $url,
			'url'  => $url,
		);
	}
}
