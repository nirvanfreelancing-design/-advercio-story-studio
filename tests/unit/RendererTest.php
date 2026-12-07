<?php
/**
 * Renderer tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Render\Renderer;
use Advercio\StoryStudio\Schema\TemplateValidator;

/**
 * Rendering, escaping and responsive CSS.
 */
final class RendererTest extends TestCase {

	/**
	 * Validated template.
	 *
	 * @param string $slug Slug.
	 * @return array<string, mixed>
	 */
	private function template( string $slug ): array {
		return ( new TemplateValidator() )->validate( self::starter( $slug ) )['template'];
	}

	/**
	 * Story values with chapters.
	 *
	 * @return array<string, mixed>
	 */
	private function values(): array {
		return array(
			'title'      => 'गोमती के किनारे <script>alert(1)</script>',
			'subtitle'   => 'A "quoted" subtitle & more',
			'intro'      => '<p>Intro paragraph.</p>',
			'author'     => 'अनामिका सिंह',
			'hero_image' => array(
				'url'    => 'https://example.com/hero.jpg',
				'alt'    => 'River at dawn',
				'focalX' => 30,
				'focalY' => 60,
			),
			'chapters'   => array(
				array(
					'heading' => 'नवाबी दौर',
					'body'    => '<p>Chapter one.</p>',
					'quote'   => array(
						'text' => 'नदी शहर की याददाश्त है।',
						'cite' => 'नाविक',
					),
				),
				array(
					'heading' => 'Second chapter',
					'body'    => '<p>Chapter two.</p>',
					'image'   => array(
						'url'     => 'https://example.com/c2.jpg',
						'alt'     => 'Ruins',
						'caption' => 'The ruins',
						'credit'  => 'Archive',
					),
				),
			),
		);
	}

	/**
	 * Escaping and story-mode rendering.
	 */
	public function test_story_render_escapes_and_repeats_chapters(): void {
		$out = ( new Renderer() )->render( $this->template( 'historical-documentary' ), $this->values(), array( 'key' => '42', 'lang' => 'hi' ) );
		$this->assertStringNotContainsString( '<script>', $out['html'] );
		$this->assertStringContainsString( '&lt;script&gt;', $out['html'] );
		$this->assertStringContainsString( 'id="ass-s-42"', $out['html'] );
		$this->assertStringContainsString( 'lang="hi"', $out['html'] );
		$this->assertStringContainsString( 'id="chapter-1"', $out['html'] );
		$this->assertStringContainsString( 'id="chapter-2"', $out['html'] );
		$this->assertStringNotContainsString( 'id="chapter-3"', $out['html'] );
		$this->assertStringContainsString( 'ass-ri-odd', $out['html'] );
		$this->assertStringContainsString( 'ass-ri-even', $out['html'] );
		$this->assertStringContainsString( 'object-position:30% 60%', $out['html'] );
		$this->assertStringContainsString( '<h1', $out['html'] );
		$this->assertStringContainsString( 'href="#chapter-2"', $out['html'] );
		$this->assertStringContainsString( 'नदी शहर की याददाश्त है।', $out['html'] );
		$this->assertSame( 1, substr_count( $out['html'], 'ass-pullquote ' ) ); // Only the chapter with a quote.
		$this->assertTrue( $out['script'] );
	}

	/**
	 * Empty optional content is not rendered in story mode, but shown as design placeholders in template mode.
	 */
	public function test_empty_optional_elements(): void {
		$tpl   = $this->template( 'historical-documentary' );
		$story = ( new Renderer() )->render( $tpl, array( 'title' => 'Only a title' ) );
		$this->assertStringNotContainsString( 'ass-timeline__item', $story['html'] );
		$this->assertStringNotContainsString( 'ass-sources', $story['html'] );
		$this->assertStringNotContainsString( 'ass-image--empty', $story['html'] );
		$design = ( new Renderer() )->render( $tpl, array(), array( 'mode' => 'template' ) );
		$this->assertStringContainsString( 'ass-timeline__item', $design['html'] );
		$this->assertStringContainsString( 'data-ass-node=', $design['html'] );
	}

	/**
	 * An optional section (with its unbound heading) is dropped when all bound content inside is empty.
	 */
	public function test_optional_section_omitted_when_empty(): void {
		$tpl   = $this->template( 'historical-documentary' );
		$empty = ( new Renderer() )->render( $tpl, array( 'title' => 'T' ) );
		$this->assertStringNotContainsString( 'ass-n-hd-sect-21', $empty['html'] );
		$timeline = array(
			array(
				'date'  => '1857',
				'title' => 'Revolt',
				'text'  => '',
			),
		);
		$full = ( new Renderer() )->render( $tpl, array( 'title' => 'T', 'timeline' => $timeline ) );
		$this->assertStringContainsString( 'ass-n-hd-sect-21', $full['html'] );
		$design = ( new Renderer() )->render( $tpl, array(), array( 'mode' => 'template' ) );
		$this->assertStringContainsString( 'ass-n-hd-sect-21', $design['html'] );
	}

	/**
	 * CSS is scoped, responsive and cannot break out of the style element.
	 */
	public function test_css_is_scoped_and_responsive(): void {
		$out = ( new Renderer() )->render( $this->template( 'investigative-feature' ), array(), array( 'key' => '7' ) );
		$css = $out['css'];
		$this->assertStringContainsString( '#ass-s-7 .ass-n-', $css );
		$this->assertStringContainsString( '@media (max-width:640px)', $css );
		$this->assertStringContainsString( '@media (max-width:1024px)', $css );
		$this->assertStringContainsString( '--ass-c-accent:#d3122a', $css );
		$this->assertStringNotContainsString( '</style', $css );
		foreach ( explode( "\n", $css ) as $line ) {
			$this->assertDoesNotMatchRegularExpression( '/url\(|expression|javascript/i', $line );
		}
	}

	/**
	 * Devanagari font stacks are applied in Hindi contexts.
	 */
	public function test_devanagari_font_variables(): void {
		$out = ( new Renderer() )->render( $this->template( 'historical-documentary' ), array(), array( 'key' => 'h' ) );
		$this->assertStringContainsString( ':lang(hi)', $out['css'] );
		$this->assertStringContainsString( 'Tiro Devanagari Hindi', $out['css'] );
		$this->assertContains( 'Tiro Devanagari Hindi', $out['webfonts'] );
	}

	/**
	 * Unsafe URLs never reach output; embeds are allow-listed.
	 */
	public function test_urls_and_embeds(): void {
		$tpl  = $this->template( 'special-report' );
		$out  = ( new Renderer() )->render(
			$tpl,
			array(
				'title' => 'T',
				'video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
				'map'   => 'https://evil.example.com/embed',
			)
		);
		$this->assertStringContainsString( 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $out['html'] );
		$this->assertStringNotContainsString( '<iframe src="https://evil', $out['html'] );
		$this->assertStringContainsString( 'ass-embed__link', $out['html'] );
	}

	/**
	 * Every element type renders in template mode without errors.
	 */
	public function test_all_starters_render_in_template_mode(): void {
		foreach ( array( 'historical-documentary', 'investigative-feature', 'photo-essay', 'personality-biography', 'visual-explainer', 'special-report' ) as $slug ) {
			$out = ( new Renderer() )->render( $this->template( $slug ), array(), array( 'mode' => 'template' ) );
			$this->assertStringStartsWith( '<div class="ass-story', $out['html'] );
			$dom = new \DOMDocument();
			$ok  = @$dom->loadHTML( '<?xml encoding="utf-8"?>' . $out['html'] );
			$this->assertTrue( $ok, $slug );
		}
	}

	/**
	 * Heading hierarchy: exactly one h1 per story.
	 */
	public function test_single_h1(): void {
		foreach ( array( 'historical-documentary', 'investigative-feature', 'photo-essay', 'personality-biography', 'visual-explainer', 'special-report' ) as $slug ) {
			$out = ( new Renderer() )->render( $this->template( $slug ), array( 'title' => 'T' ), array( 'mode' => 'template' ) );
			$this->assertSame( 1, substr_count( $out['html'], '<h1' ), $slug );
		}
	}
}
