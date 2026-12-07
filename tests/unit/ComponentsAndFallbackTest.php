<?php
/**
 * Component library, fallback HTML and update URL guard.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Components\ComponentLibrary;
use Advercio\StoryStudio\Stories\Fallback;
use Advercio\StoryStudio\Updates\UpdateChecker;

/**
 * Tests.
 */
final class ComponentsAndFallbackTest extends TestCase {

	/**
	 * In-memory list.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $list = array();

	protected function setUp(): void {
		$this->list = array();
		ComponentLibrary::use_storage(
			fn() => $this->list,
			function ( array $l ): void {
				$this->list = $l;
			}
		);
	}

	protected function tearDown(): void {
		ComponentLibrary::use_storage( null, null );
	}

	public function test_component_saved_and_bindings_stripped(): void {
		$r = ComponentLibrary::save(
			array(
				'name'     => 'Pull quote block',
				'category' => 'Quotes!',
				'node'     => array(
					'type'     => 'container',
					'children' => array(
						array(
							'type'  => 'heading',
							'props' => array( 'text' => 'Hello' ),
							'bind'  => 'title',
						),
					),
				),
			)
		);
		$this->assertTrue( $r['ok'], json_encode( $r['report']->to_array() ) );
		$this->assertCount( 1, $this->list );
		$this->assertSame( 'quotes', $this->list[0]['category'] );
		$this->assertArrayNotHasKey( 'bind', $this->list[0]['node']['children'][0] );

		// Replace by id, then delete.
		$again = ComponentLibrary::save( array( 'name' => 'Renamed' ) + $this->list[0] );
		$this->assertTrue( $again['ok'] );
		$this->assertCount( 1, $this->list );
		$this->assertSame( 'Renamed', $this->list[0]['name'] );
		$this->assertTrue( ComponentLibrary::delete( $this->list[0]['id'] ) );
		$this->assertFalse( ComponentLibrary::delete( 'missing' ) );
		$this->assertSame( array(), $this->list );
	}

	public function test_component_rejects_unknown_or_dangerous_nodes(): void {
		$this->assertFalse( ComponentLibrary::save( array( 'name' => 'x' ) )['ok'] );
		$bad = ComponentLibrary::save( array( 'node' => array( 'type' => 'script' ) ) );
		$this->assertFalse( $bad['ok'] );
		$this->assertSame( array(), $this->list );
	}

	public function test_fallback_html_is_semantic_and_escaped(): void {
		$story = array(
			'snapshot' => array(
				'placeholders' => array(
					array( 'id' => 'title', 'name' => 'Title', 'type' => 'text', 'role' => 'title' ),
					array( 'id' => 'dek', 'name' => 'Dek', 'type' => 'text' ),
					array( 'id' => 'body', 'name' => 'Body', 'type' => 'richtext' ),
					array( 'id' => 'quote', 'name' => 'Quote', 'type' => 'quote' ),
					array(
						'id'     => 'chapters',
						'name'   => 'Chapters',
						'type'   => 'repeater',
						'fields' => array(
							array( 'id' => 'heading', 'name' => 'Heading', 'type' => 'text' ),
							array( 'id' => 'text', 'name' => 'Text', 'type' => 'richtext' ),
						),
					),
					array( 'id' => 'sources', 'name' => 'स्रोत', 'type' => 'sources' ),
				),
			),
			'values'   => array(
				'title'    => 'Not repeated',
				'dek'      => 'A <script>x</script> dek',
				'body'     => '<p>Hello <strong>world</strong></p><script>alert(1)</script>',
				'quote'    => array( 'text' => 'स्वतंत्रता', 'cite' => 'Tilak' ),
				'chapters' => array(
					array( 'heading' => 'अध्याय एक', 'text' => '<p>One</p>' ),
				),
				'sources'  => array( array( 'text' => 'Archive', 'url' => 'https://example.org/a?b=1&c=2' ) ),
			),
		);
		$html  = Fallback::html( $story );
		$this->assertStringNotContainsString( 'Not repeated', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '<strong>world</strong>', $html );
		$this->assertStringContainsString( '<h2>अध्याय एक</h2>', $html );
		$this->assertStringContainsString( '<cite>Tilak</cite>', $html );
		$this->assertStringContainsString( 'https://example.org/a?b=1&amp;c=2', $html );
	}

	public function test_dom_sanitiser_matches_allow_list(): void {
		$out = \Advercio\StoryStudio\Schema\Values::kses_dom(
			'<p onclick="x()" class="a">Hi <a href="javascript:alert(1)">bad</a> <a href="https://ok.example/" target="_top">ok</a></p>'
			. '<iframe src="https://x"></iframe><svg><script>1</script></svg><div><em>unwrapped</em></div><!-- c -->'
		);
		$this->assertStringNotContainsString( 'onclick', $out );
		$this->assertStringNotContainsString( 'javascript', $out );
		$this->assertStringNotContainsString( 'iframe', $out );
		$this->assertStringNotContainsString( 'svg', $out );
		$this->assertStringNotContainsString( '<div', $out );
		$this->assertStringNotContainsString( 'target', $out );
		$this->assertStringContainsString( '<p class="a">', $out );
		$this->assertStringContainsString( '<a href="https://ok.example/">ok</a>', $out );
		$this->assertStringContainsString( '<em>unwrapped</em>', $out );
		$this->assertStringContainsString( 'हिन्दी', \Advercio\StoryStudio\Schema\Values::kses_dom( '<p>हिन्दी</p>' ) );
	}

	public function test_update_repository_guard(): void {
		$this->assertTrue( UpdateChecker::is_github_repo( 'https://github.com/nirvanfreelancing-design/-advercio-story-studio/' ) );
		$this->assertFalse( UpdateChecker::is_github_repo( 'http://github.com/a/b' ) );
		$this->assertFalse( UpdateChecker::is_github_repo( 'https://evil.example/github.com/a/b' ) );
		$this->assertFalse( UpdateChecker::is_github_repo( 'https://github.com/a/b/releases/x' ) );
	}
}
