<?php
/**
 * Imports article text from TXT, Markdown and DOCX.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Stories;

use Advercio\StoryStudio\Render\Renderer;
use Advercio\StoryStudio\Schema\Values;

/**
 * Converts source documents into a content document of ordered blocks.
 *
 * Order is always preserved. Anything that cannot be represented (for example
 * images embedded in a DOCX file) is reported as a warning — never dropped
 * silently.
 */
final class ContentImporter {

	public const MAX_BYTES = 5242880; // 5 MB of text.

	/**
	 * Parse by file extension.
	 *
	 * @param string $format txt|md|markdown|docx.
	 * @param string $data Raw contents (for docx: file path).
	 * @return array{doc: array<string, mixed>, warnings: string[]}
	 */
	public static function parse( string $format, string $data ): array {
		return match ( strtolower( $format ) ) {
			'md', 'markdown' => self::markdown( $data ),
			'docx'           => self::docx( $data ),
			default          => self::text( $data ),
		};
	}

	/**
	 * Normalise line endings and encoding.
	 *
	 * @param string $text Text.
	 */
	private static function normalise( string $text ): string {
		if ( str_starts_with( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		}
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return (string) Values::text( $text, self::MAX_BYTES );
	}

	/**
	 * Plain text.
	 *
	 * @param string $text Text.
	 * @return array{doc: array<string, mixed>, warnings: string[]}
	 */
	public static function text( string $text ): array {
		$text     = self::normalise( $text );
		$paras    = preg_split( '/\n\s*\n/', trim( $text ) );
		$doc      = self::empty_doc();
		$warnings = array();
		foreach ( (array) $paras as $i => $para ) {
			$para = trim( (string) $para );
			if ( '' === $para ) {
				continue;
			}
			if ( 0 === $i && ! str_contains( $para, "\n" ) && mb_strlen( $para ) <= 200 ) {
				$doc['title'] = $para;
				continue;
			}
			$single = ! str_contains( $para, "\n" );
			if ( $single && self::looks_like_heading( $para ) ) {
				$doc['blocks'][] = array(
					'type'  => 'heading',
					'level' => 2,
					'text'  => rtrim( $para, ':' ),
				);
				continue;
			}
			if ( preg_match( '/^["“«](.+)["”»]\s*(?:[—–-]\s*(.+))?$/su', $para, $m ) ) {
				$doc['blocks'][] = array(
					'type' => 'quote',
					'text' => trim( $m[1] ),
					'cite' => trim( $m[2] ?? '' ),
				);
				continue;
			}
			$lines = explode( "\n", $para );
			if ( count( $lines ) > 1 && count( array_filter( $lines, static fn( $l ) => (bool) preg_match( '/^\s*(?:[-*•]|\d+[.)])\s+/u', $l ) ) ) === count( $lines ) ) {
				$doc['blocks'][] = array(
					'type'    => 'list',
					'ordered' => (bool) preg_match( '/^\s*\d/', $lines[0] ),
					'items'   => array_map( static fn( $l ) => trim( (string) preg_replace( '/^\s*(?:[-*•]|\d+[.)])\s+/u', '', $l ) ), $lines ),
				);
				continue;
			}
			$doc['blocks'][] = array(
				'type' => 'paragraph',
				'text' => $para,
			);
		}
		self::extract_meta( $doc );
		return array(
			'doc'      => $doc,
			'warnings' => $warnings,
		);
	}

	/**
	 * Heuristic heading detection for plain text.
	 *
	 * @param string $line Line.
	 */
	private static function looks_like_heading( string $line ): bool {
		if ( mb_strlen( $line ) > 90 || preg_match( '/^(?:by|author|written by|date|published|लेखक|दिनांक)\b/iu', $line ) ) {
			return false;
		}
		if ( preg_match( '/^(chapter|part|section|अध्याय|भाग)\s+[\w\d०-९]+/iu', $line ) ) {
			return true;
		}
		if ( preg_match( '/[.!?।,;"”]$/u', $line ) ) {
			return false;
		}
		if ( preg_match( '/^\d{1,2}[.)]\s+\S/u', $line ) ) {
			return true;
		}
		$letters = preg_replace( '/[^\p{L}]/u', '', $line );
		if ( '' !== $letters && preg_match( '/^[\p{Lu}]+$/u', (string) $letters ) && mb_strlen( (string) $letters ) > 3 ) {
			return true;
		}
		return mb_strlen( $line ) <= 60;
	}

	/**
	 * Markdown (CommonMark subset, with optional YAML-style front matter).
	 *
	 * @param string $text Markdown.
	 * @return array{doc: array<string, mixed>, warnings: string[]}
	 */
	public static function markdown( string $text ): array {
		$text     = self::normalise( $text );
		$doc      = self::empty_doc();
		$warnings = array();

		if ( preg_match( '/^---\n(.*?)\n---\n/s', $text, $m ) ) {
			foreach ( explode( "\n", $m[1] ) as $line ) {
				if ( preg_match( '/^([a-z_]+)\s*:\s*(.+)$/i', trim( $line ), $kv ) ) {
					$key   = strtolower( $kv[1] );
					$value = trim( $kv[2], " \"'" );
					$map   = array(
						'title'    => 'title',
						'subtitle' => 'subtitle',
						'author'   => 'author',
						'date'     => 'date',
						'intro'    => 'intro',
						'summary'  => 'intro',
						'language' => 'language',
						'lang'     => 'language',
						'category' => 'category',
					);
					if ( isset( $map[ $key ] ) ) {
						$doc[ $map[ $key ] ] = $value;
					} elseif ( 'tags' === $key ) {
						$doc['tags'] = array_values( array_filter( array_map( 'trim', explode( ',', trim( $value, '[]' ) ) ) ) );
					}
				}
			}
			$text = substr( $text, strlen( $m[0] ) );
		}

		$lines = explode( "\n", $text );
		$count = count( $lines );
		/**
		 * Lines of the current paragraph, filled by the loop below and read by reference in the closure.
		 *
		 * @var string[] $para
		 */
		$para  = array();
		$flush = static function () use ( &$para, &$doc ): void {
			if ( $para ) {
				$raw             = trim( implode( "\n", $para ) );
				$doc['blocks'][] = array(
					'type' => 'paragraph',
					'text' => self::md_plain( $raw ),
					'html' => '<p>' . self::md_inline( $raw ) . '</p>',
				);
				$para            = array();
			}
		};
		for ( $i = 0; $i < $count; $i++ ) {
			$line = $lines[ $i ];
			if ( '' === trim( $line ) ) {
				$flush();
				continue;
			}
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*$/', $line, $m ) ) {
				$flush();
				$level = strlen( $m[1] );
				$plain = self::md_plain( $m[2] );
				if ( 1 === $level && '' === $doc['title'] ) {
					$doc['title'] = $plain;
					continue;
				}
				$doc['blocks'][] = array(
					'type'  => 'heading',
					'level' => $level,
					'text'  => $plain,
				);
				continue;
			}
			if ( preg_match( '/^\s*(?:-{3,}|\*{3,}|_{3,})\s*$/', $line ) ) {
				$flush();
				$doc['blocks'][] = array( 'type' => 'divider' );
				continue;
			}
			if ( preg_match( '/^\s*!\[([^\]]*)\]\(\s*([^\s)]+)(?:\s+"([^"]*)")?\s*\)\s*$/', $line, $m ) ) {
				$flush();
				$url   = Values::url( $m[2] );
				$image = array( 'alt' => $m[1] );
				if ( ! empty( $url ) ) {
					$image['url'] = $url;
				} else {
					$image['file'] = basename( $m[2] );
					$warnings[]    = sprintf( 'Image "%s" is a local file reference. Upload it in the Media step and assign it.', basename( $m[2] ) );
				}
				if ( ! empty( $m[3] ) ) {
					$parts            = preg_split( '/\s*\|\s*/', $m[3] );
					$image['caption'] = (string) ( $parts[0] ?? '' );
					if ( ! empty( $parts[1] ) ) {
						$image['credit'] = (string) $parts[1];
					}
				}
				$doc['blocks'][] = array(
					'type'  => 'image',
					'image' => $image,
				);
				continue;
			}
			if ( preg_match( '/^\s*>\s?/', $line ) ) {
				$flush();
				$quote = array();
				while ( $i < $count && preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $q ) ) {
					$quote[] = $q[1];
					++$i;
				}
				--$i;
				$raw  = trim( implode( "\n", $quote ) );
				$cite = '';
				if ( preg_match( '/\n\s*(?:—|–|--)\s*(.+)$/u', $raw, $c ) ) {
					$cite = trim( $c[1] );
					$raw  = trim( substr( $raw, 0, -strlen( $c[0] ) ) );
				}
				$doc['blocks'][] = array(
					'type' => 'quote',
					'text' => self::md_plain( $raw ),
					'cite' => self::md_plain( $cite ),
				);
				continue;
			}
			if ( preg_match( '/^\s*(?:[-*+]|\d+[.)])\s+/', $line ) ) {
				$flush();
				$ordered = (bool) preg_match( '/^\s*\d/', $line );
				$items   = array();
				$html    = array();
				while ( $i < $count && preg_match( '/^\s*(?:[-*+]|\d+[.)])\s+(.*)$/', $lines[ $i ], $li ) ) {
					$items[] = self::md_plain( $li[1] );
					$html[]  = self::md_inline( $li[1] );
					++$i;
				}
				--$i;
				$doc['blocks'][] = array(
					'type'    => 'list',
					'ordered' => $ordered,
					'items'   => $items,
					'html'    => array_map( static fn( $h ) => $h, $html ),
				);
				continue;
			}
			if ( preg_match( '/^\s*(?:caption|कैप्शन)\s*:\s*(.+)$/iu', $line, $m ) && self::last_is_image( $doc ) ) {
				$doc['blocks'][ count( $doc['blocks'] ) - 1 ]['image']['caption'] = self::md_plain( $m[1] );
				continue;
			}
			if ( preg_match( '/^\s*(?:credit|photo|photograph|फोटो|चित्र)\s*:\s*(.+)$/iu', $line, $m ) && self::last_is_image( $doc ) ) {
				$doc['blocks'][ count( $doc['blocks'] ) - 1 ]['image']['credit'] = self::md_plain( $m[1] );
				continue;
			}
			$para[] = $line;
		}
		$flush();
		self::extract_meta( $doc );
		return array(
			'doc'      => $doc,
			'warnings' => $warnings,
		);
	}

	/**
	 * XPath query as an array (empty on an invalid query).
	 *
	 * @param \DOMXPath     $xp XPath.
	 * @param string        $query Query.
	 * @param \DOMNode|null $context Context node.
	 * @return \DOMNode[]
	 */
	private static function xq( \DOMXPath $xp, string $query, ?\DOMNode $context = null ): array {
		$nodes = $xp->query( $query, $context );
		return false === $nodes ? array() : iterator_to_array( $nodes );
	}

	/**
	 * DOCX (Office Open XML) — paragraphs, headings, quotes and lists.
	 *
	 * @param string $path File path.
	 * @return array{doc: array<string, mixed>, warnings: string[]}
	 */
	public static function docx( string $path ): array {
		$doc      = self::empty_doc();
		$warnings = array();
		if ( ! class_exists( \ZipArchive::class ) ) {
			return array(
				'doc'      => $doc,
				'warnings' => array( 'The PHP zip extension is not available, so DOCX files cannot be read. Save the document as .txt or .md instead.' ),
			);
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			return array(
				'doc'      => $doc,
				'warnings' => array( 'This file is not a valid DOCX document.' ),
			);
		}
		$stat = $zip->statName( 'word/document.xml' );
		if ( false === $stat || $stat['size'] > 30 * 1024 * 1024 ) {
			$zip->close();
			return array(
				'doc'      => $doc,
				'warnings' => array( 'The DOCX document body is missing or too large.' ),
			);
		}
		$xml    = (string) $zip->getFromName( 'word/document.xml' );
		$images = 0;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP property.
			$name = (string) $zip->getNameIndex( $i );
			if ( str_starts_with( $name, 'word/media/' ) ) {
				++$images;
			}
		}
		$zip->close();

		$dom = new \DOMDocument();
		// LIBXML_NONET blocks network access; no entity substitution (XXE safe).
		$prev = libxml_use_internal_errors( true );
		$ok   = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_COMPACT );
		libxml_use_internal_errors( $prev );
		if ( ! $ok || null !== $dom->doctype ) {
			return array(
				'doc'      => $doc,
				'warnings' => array( 'The DOCX document could not be parsed.' ),
			);
		}
		$xp = new \DOMXPath( $dom );
		$xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
		$list = null;
		foreach ( self::xq( $xp, '//w:body/w:p' ) as $p ) {
			$style = '';
			$node  = $xp->query( 'w:pPr/w:pStyle/@w:val', $p );
			if ( $node && $node->length ) {
				$style = strtolower( (string) $node->item( 0 )->nodeValue );
			}
			$is_list = ( $xp->query( 'w:pPr/w:numPr', $p )->length ?? 0 ) > 0 || str_contains( $style, 'list' );
			$plain   = '';
			$html    = '';
			foreach ( self::xq( $xp, './/w:r|.//w:br', $p ) as $r ) {
				if ( 'br' === $r->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
					continue;
				}
				$t = '';
				foreach ( self::xq( $xp, 'w:t|w:tab|w:br', $r ) as $tn ) {
					$t .= 't' === $tn->localName ? $tn->textContent : ( 'tab' === $tn->localName ? "\t" : "\n" ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
				}
				if ( '' === $t ) {
					continue;
				}
				$bold   = ( $xp->query( 'w:rPr/w:b', $r )->length ?? 0 ) > 0;
				$italic = ( $xp->query( 'w:rPr/w:i', $r )->length ?? 0 ) > 0;
				$esc    = nl2br( Renderer::esc( $t ), false );
				if ( $bold ) {
					$esc = '<strong>' . $esc . '</strong>';
				}
				if ( $italic ) {
					$esc = '<em>' . $esc . '</em>';
				}
				$plain .= $t;
				$html  .= $esc;
			}
			$plain = trim( $plain );
			if ( '' === $plain ) {
				$list = null;
				continue;
			}
			if ( $is_list ) {
				if ( null === $list ) {
					$doc['blocks'][] = array(
						'type'    => 'list',
						'ordered' => false,
						'items'   => array(),
						'html'    => array(),
					);
					$list            = count( $doc['blocks'] ) - 1;
				}
				$doc['blocks'][ $list ]['items'][] = $plain;
				$doc['blocks'][ $list ]['html'][]  = $html;
				continue;
			}
			$list = null;
			if ( 'title' === $style ) {
				if ( '' === $doc['title'] ) {
					$doc['title'] = $plain;
				} else {
					$doc['blocks'][] = array(
						'type'  => 'heading',
						'level' => 2,
						'text'  => $plain,
					);
				}
			} elseif ( 'subtitle' === $style ) {
				$doc['subtitle'] = $plain;
			} elseif ( preg_match( '/^heading\s?([1-6])$/', $style, $m ) ) {
				$level = (int) $m[1];
				if ( 1 === $level && '' === $doc['title'] ) {
					$doc['title'] = $plain;
				} else {
					$doc['blocks'][] = array(
						'type'  => 'heading',
						'level' => max( 2, $level ),
						'text'  => $plain,
					);
				}
			} elseif ( str_contains( $style, 'quote' ) ) {
				$doc['blocks'][] = array(
					'type' => 'quote',
					'text' => $plain,
					'cite' => '',
				);
			} elseif ( str_contains( $style, 'caption' ) && self::last_is_image( $doc ) ) {
				$doc['blocks'][ count( $doc['blocks'] ) - 1 ]['image']['caption'] = $plain;
			} else {
				$doc['blocks'][] = array(
					'type' => 'paragraph',
					'text' => $plain,
					'html' => '<p>' . $html . '</p>',
				);
			}
		}
		if ( $images > 0 ) {
			$warnings[] = sprintf( 'The document contains %d embedded image(s). Images inside DOCX files are not extracted; upload them in the Media step.', $images );
		}
		if ( '' === $doc['title'] && $doc['blocks'] && 'paragraph' === $doc['blocks'][0]['type'] && mb_strlen( $doc['blocks'][0]['text'] ) <= 200 ) {
			$doc['title'] = $doc['blocks'][0]['text'];
			array_shift( $doc['blocks'] );
		}
		self::extract_meta( $doc );
		return array(
			'doc'      => $doc,
			'warnings' => $warnings,
		);
	}

	/**
	 * Fill subtitle/author/date from leading "Key: value" lines.
	 *
	 * @param array<string, mixed> $doc Doc (modified).
	 */
	private static function extract_meta( array &$doc ): void {
		$patterns        = array(
			'author'   => '/^(?:by|author|written by|लेखक|रिपोर्ट)\s*[:\-]?\s+(.{2,120})$/iu',
			'date'     => '/^(?:date|published|दिनांक|तारीख)\s*:\s*(.{4,60})$/iu',
			'subtitle' => '/^(?:subtitle|उपशीर्षक)\s*:\s*(.{2,400})$/iu',
		);
		$doc['language'] = empty( $doc['language'] ) ? self::detect_language( $doc ) : $doc['language'];
		while ( $doc['blocks'] && 'paragraph' === ( $doc['blocks'][0]['type'] ?? '' ) ) {
			$text    = (string) $doc['blocks'][0]['text'];
			$matched = false;
			foreach ( $patterns as $key => $re ) {
				if ( '' === $doc[ $key ] && preg_match( $re, $text, $m ) ) {
					$doc[ $key ] = trim( $m[1] );
					array_shift( $doc['blocks'] );
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				break;
			}
		}
	}

	/**
	 * Detect Hindi / English / mixed.
	 *
	 * @param array<string, mixed> $doc Doc.
	 */
	public static function detect_language( array $doc ): string {
		$text = $doc['title'] . ' ';
		foreach ( array_slice( $doc['blocks'], 0, 30 ) as $b ) {
			$text .= ( $b['text'] ?? '' ) . ' ';
		}
		$deva  = preg_match_all( '/\p{Devanagari}/u', $text );
		$latin = preg_match_all( '/[A-Za-z]/', $text );
		$total = $deva + $latin;
		if ( 0 === $total ) {
			return '';
		}
		if ( $deva / $total > 0.6 ) {
			return 'hi';
		}
		if ( $latin / $total > 0.9 ) {
			return 'en';
		}
		return 'hi'; // Mixed-language articles default to Hindi typography; English runs fall back per glyph.
	}

	/**
	 * Is the last block an image?
	 *
	 * @param array<string, mixed> $doc Doc.
	 */
	private static function last_is_image( array $doc ): bool {
		$last = end( $doc['blocks'] );
		return is_array( $last ) && 'image' === ( $last['type'] ?? '' );
	}

	/**
	 * Empty content document.
	 *
	 * @return array<string, mixed>
	 */
	public static function empty_doc(): array {
		return array(
			'title'    => '',
			'subtitle' => '',
			'intro'    => '',
			'author'   => '',
			'date'     => '',
			'language' => '',
			'category' => '',
			'tags'     => array(),
			'blocks'   => array(),
		);
	}

	/**
	 * Inline markdown to safe HTML.
	 *
	 * @param string $text Markdown.
	 */
	public static function md_inline( string $text ): string {
		$html = Renderer::esc( $text );
		$html = (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( $m ) {
				$url = Values::url( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5 ) );
				return empty( $url ) ? $m[1] : '<a href="' . Renderer::esc( $url ) . '">' . $m[1] . '</a>';
			},
			$html
		);
		$html = (string) preg_replace( '/\*\*(.+?)\*\*|__(.+?)__/u', '<strong>$1$2</strong>', $html );
		$html = (string) preg_replace( '/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?!\*)|(?<![_\w])_(?!\s)(.+?)(?<!\s)_(?![_\w])/u', '<em>$1$2</em>', $html );
		return nl2br( $html, false );
	}

	/**
	 * Markdown to plain text.
	 *
	 * @param string $text Markdown.
	 */
	public static function md_plain( string $text ): string {
		$text = (string) preg_replace( '/\[([^\]]+)\]\([^)]+\)/', '$1', $text );
		$text = (string) preg_replace( '/(\*\*|__)(.+?)\1/u', '$2', $text );
		$text = (string) preg_replace( '/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*|(?<![_\w])_(?!\s)(.+?)(?<!\s)_(?![_\w])/u', '$1$2', $text );
		return trim( $text );
	}

	/**
	 * Render one block as HTML (for rich text placeholders).
	 *
	 * @param array<string, mixed> $block Block.
	 */
	public static function block_html( array $block ): string {
		switch ( $block['type'] ?? '' ) {
			case 'heading':
				$level = max( 2, min( 4, (int) ( $block['level'] ?? 3 ) + 1 ) );
				return '<h' . $level . '>' . Renderer::esc( (string) ( $block['text'] ?? '' ) ) . '</h' . $level . '>';
			case 'quote':
				return '<blockquote><p>' . Renderer::inline_text( (string) ( $block['text'] ?? '' ) ) . '</p>' . ( ! empty( $block['cite'] ) ? '<cite>' . Renderer::esc( (string) $block['cite'] ) . '</cite>' : '' ) . '</blockquote>';
			case 'list':
				$tag   = ! empty( $block['ordered'] ) ? 'ol' : 'ul';
				$items = '';
				foreach ( (array) ( $block['items'] ?? array() ) as $k => $item ) {
					$items .= '<li>' . ( $block['html'][ $k ] ?? Renderer::esc( (string) $item ) ) . '</li>';
				}
				return '<' . $tag . '>' . $items . '</' . $tag . '>';
			case 'paragraph':
				return $block['html'] ?? Renderer::paragraphs( (string) ( $block['text'] ?? '' ) );
		}
		return '';
	}
}
