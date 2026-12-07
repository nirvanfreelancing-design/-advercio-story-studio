<?php
/**
 * Content import and mapping tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Schema\TemplateValidator;
use Advercio\StoryStudio\Stories\ContentImporter;
use Advercio\StoryStudio\Stories\Mapper;
use Advercio\StoryStudio\Stories\StoryData;
use Advercio\StoryStudio\Schema\ValidationReport;

/**
 * TXT / Markdown / DOCX import and automatic placeholder suggestions.
 */
final class ContentImportTest extends TestCase {

	/**
	 * Hindi Markdown with front matter, images, quotes, closing and sources.
	 */
	public function test_hindi_markdown_maps_to_documentary(): void {
		$parsed = ContentImporter::markdown( self::fixture( 'stories/hindi-story.md' ) );
		$doc    = $parsed['doc'];
		$this->assertSame( 'गोमती के किनारे बसा इतिहास', $doc['title'] );
		$this->assertSame( 'अनामिका सिंह', $doc['author'] );
		$this->assertSame( 'hi', $doc['language'] );
		$types = array_column( $doc['blocks'], 'type' );
		$this->assertSame( array( 'paragraph', 'image', 'heading', 'paragraph', 'quote', 'heading', 'paragraph', 'image', 'heading', 'paragraph', 'heading', 'list' ), $types );
		$this->assertSame( 'फोटो: राज्य अभिलेखागार', $doc['blocks'][1]['image']['credit'] );
		$this->assertSame( 'एक बुज़ुर्ग नाविक', $doc['blocks'][4]['cite'] );

		$template = ( new TemplateValidator() )->validate( self::starter( 'historical-documentary' ) )['template'];
		$map      = Mapper::suggest( $template, $doc );
		$values   = $map['values'];
		$this->assertSame( 'गोमती के किनारे बसा इतिहास', $values['title'] );
		$this->assertSame( 'https://example.com/images/old-bridge.jpg', $values['hero_image']['url'] );
		$this->assertStringContainsString( 'गोमती की धुंध', $values['intro'] );
		$this->assertCount( 2, $values['chapters'] );
		$this->assertSame( 'नवाबी दौर', $values['chapters'][0]['heading'] );
		$this->assertStringContainsString( '<strong>इमामबाड़े</strong>', $values['chapters'][0]['body'] );
		$this->assertSame( 'नदी सिर्फ़ पानी नहीं, शहर की याददाश्त है।', $values['chapters'][0]['quote']['text'] );
		$this->assertSame( 'https://example.com/images/residency.jpg', $values['chapters'][1]['image']['url'] );
		$this->assertStringContainsString( 'रिवरफ्रंट', $values['closing'] );
		$this->assertSame( 'https://example.org/archives', $values['sources'][0]['url'] );
		$this->assertSame( array(), $map['unassigned'], json_encode( $map['unassigned'], JSON_UNESCAPED_UNICODE ) );

		$clean = StoryData::sanitize_values( $template, $values, new ValidationReport() );
		$state = StoryData::completeness( $template, $clean );
		$this->assertSame( array(), $state['missingRequired'] );
		// Markdown images carry alt text, so no accessibility problems are reported.
		$this->assertSame( array(), preg_grep( '/alt text/', $state['problems'] ) );
	}

	/**
	 * Images without alt text are reported as (non-blocking) problems.
	 */
	public function test_missing_alt_text_is_reported(): void {
		$template = ( new TemplateValidator() )->validate( self::starter( 'photo-essay' ) )['template'];
		$images   = array_values( array_filter( $template['placeholders'], static fn( $p ) => in_array( $p['type'], array( 'image', 'gallery' ), true ) ) );
		$this->assertNotEmpty( $images );
		$values = array();
		foreach ( $images as $p ) {
			$img                  = array( 'url' => 'https://example.com/a.jpg', 'alt' => '' );
			$values[ $p['id'] ] = 'gallery' === $p['type'] ? array( $img, array_merge( $img, array( 'alt' => 'x' ) ) ) : $img;
		}
		$clean    = StoryData::sanitize_values( $template, $values, new ValidationReport() );
		$problems = StoryData::completeness( $template, $clean )['problems'];
		$this->assertCount( count( $images ), preg_grep( '/alt text/', $problems ) );
	}

	/**
	 * English Markdown: byline extraction and chapter split.
	 */
	public function test_english_markdown(): void {
		$doc = ContentImporter::markdown( self::fixture( 'stories/english-story.md' ) )['doc'];
		$this->assertSame( 'The Last Lamplighters of Awadh', $doc['title'] );
		$this->assertSame( 'Rahul Verma', $doc['author'] );
		$this->assertSame( 'en', $doc['language'] );
		$template = ( new TemplateValidator() )->validate( self::starter( 'investigative-feature' ) )['template'];
		$map      = Mapper::suggest( $template, $doc );
		$this->assertCount( 2, $map['values']['chapters'] );
		$this->assertSame( 'Photo: Private collection', $map['values']['chapters'][0]['image']['credit'] );
		$this->assertCount( 2, $map['values']['sources'] );
	}

	/**
	 * Mixed-language content keeps both scripts intact.
	 */
	public function test_mixed_language(): void {
		$doc = ContentImporter::markdown( self::fixture( 'stories/mixed-story.md' ) )['doc'];
		$this->assertSame( 'Chikankari: धागों में बुनी विरासत', $doc['title'] );
		$this->assertSame( 'hi', $doc['language'] );
		$this->assertSame( 'Origins / शुरुआत', $doc['blocks'][1]['text'] );
		$this->assertSame( array( '2.5 lakh artisans', '90% women' ), $doc['blocks'][5]['items'] );
	}

	/**
	 * Missing optional content leaves optional placeholders empty and reports required ones.
	 */
	public function test_missing_optional_content(): void {
		$doc      = ContentImporter::markdown( self::fixture( 'stories/missing-optional.md' ) )['doc'];
		$template = ( new TemplateValidator() )->validate( self::starter( 'historical-documentary' ) )['template'];
		$map      = Mapper::suggest( $template, $doc );
		$state    = StoryData::completeness( $template, $map['values'] );
		$missing  = array_column( $state['missingRequired'], 'id' );
		$this->assertContains( 'hero_image', $missing );
		$this->assertContains( 'chapters', $missing );
		$this->assertContains( 'timeline', array_column( $state['emptyOptional'], 'id' ) );
	}

	/**
	 * Long documentary: twelve chapters, every block placed.
	 */
	public function test_long_documentary(): void {
		$doc      = ContentImporter::markdown( self::fixture( 'stories/long-documentary.md' ) )['doc'];
		$template = ( new TemplateValidator() )->validate( self::starter( 'special-report' ) )['template'];
		$map      = Mapper::suggest( $template, $doc );
		$this->assertCount( 12, $map['values']['chapters'] );
		$this->assertSame( 'Witness 7', $map['values']['chapters'][6]['quote']['cite'] );
		$this->assertSame( array(), $map['unassigned'] );
	}

	/**
	 * Plain text heuristics.
	 */
	public function test_plain_text(): void {
		$doc = ContentImporter::text( self::fixture( 'stories/plain-story.txt' ) )['doc'];
		$this->assertSame( 'The Bridge Builders', $doc['title'] );
		$this->assertSame( 'Meera Joshi', $doc['author'] );
		$types = array_column( $doc['blocks'], 'type' );
		$this->assertSame( array( 'paragraph', 'heading', 'paragraph', 'quote', 'heading', 'paragraph' ), $types );
	}

	/**
	 * DOCX with headings, quote, list, bold text and an embedded image (reported, not dropped silently).
	 */
	public function test_docx(): void {
		$p    = static fn( string $style, string $runs ) => '<w:p>' . ( $style ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '' ) . $runs . '</w:p>';
		$r    = static fn( string $t, bool $b = false ) => '<w:r>' . ( $b ? '<w:rPr><w:b/></w:rPr>' : '' ) . '<w:t xml:space="preserve">' . $t . '</w:t></w:r>';
		$body = $p( 'Title', $r( 'दस्तावेज़ शीर्षक' ) )
			. $p( '', $r( 'Opening ' ) . $r( 'bold', true ) . $r( ' text.' ) )
			. $p( 'Heading1', $r( 'पहला अध्याय' ) )
			. $p( '', $r( 'Chapter paragraph.' ) )
			. $p( 'Quote', $r( 'A quoted line.' ) )
			. '<w:p><w:pPr><w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="0"/></w:numPr></w:pPr>' . $r( 'Item one' ) . '</w:p>'
			. '<w:p><w:pPr><w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="0"/></w:numPr></w:pPr>' . $r( 'Item two' ) . '</w:p>';
		$xml  = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>';
		$path = self::zip(
			array(
				'[Content_Types].xml' => '<Types/>',
				'word/document.xml'   => $xml,
				'word/media/image1.png' => self::png(),
			)
		);
		$out = ContentImporter::docx( $path );
		$doc = $out['doc'];
		$this->assertSame( 'दस्तावेज़ शीर्षक', $doc['title'] );
		$this->assertSame( array( 'paragraph', 'heading', 'paragraph', 'quote', 'list' ), array_column( $doc['blocks'], 'type' ) );
		$this->assertStringContainsString( '<strong>bold</strong>', $doc['blocks'][0]['html'] );
		$this->assertSame( array( 'Item one', 'Item two' ), $doc['blocks'][4]['items'] );
		$this->assertStringContainsString( '1 embedded image', $out['warnings'][0] );
	}

	/**
	 * XXE payloads in DOCX are not expanded.
	 */
	public function test_docx_xxe_is_rejected(): void {
		$xml  = '<?xml version="1.0"?><!DOCTYPE w [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&xxe;</w:t></w:r></w:p></w:body></w:document>';
		$path = self::zip( array( 'word/document.xml' => $xml ) );
		$out  = ContentImporter::docx( $path );
		$this->assertSame( array(), $out['doc']['blocks'] );
		$this->assertStringNotContainsString( 'root:', json_encode( $out ) );
	}

	/**
	 * Inline Markdown is escaped before formatting.
	 */
	public function test_markdown_inline_is_safe(): void {
		$html = ContentImporter::md_inline( '**bold** <img src=x onerror=alert(1)> [link](javascript:alert(1)) [ok](https://example.com)' );
		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '&lt;img', $html );
		$this->assertStringNotContainsString( 'href="javascript', $html );
		$this->assertStringContainsString( 'href="https://example.com"', $html );
	}
}
