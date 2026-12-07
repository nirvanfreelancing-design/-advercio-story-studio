<?php
/**
 * Style sanitizer tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Schema\StyleSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the CSS value grammar.
 */
final class StyleSanitizerTest extends TestCase {

	/**
	 * Valid values.
	 *
	 * @return array<int, array{string, mixed}>
	 */
	public static function valid(): array {
		return array(
			array( 'padding', '24px 48px' ),
			array( 'margin', '0px auto' ),
			array( 'margin', '-12px 0px' ),
			array( 'fontSize', 'clamp(2rem, 5vw, 4rem)' ),
			array( 'color', '#ffcc00' ),
			array( 'color', 'rgba(0, 0, 0, .5)' ),
			array( 'color', 'token:accent' ),
			array( 'backgroundGradient', 'linear-gradient(180deg, rgba(0,0,0,0) 0%, #000 100%)' ),
			array( 'gridTemplateColumns', '7fr 5fr' ),
			array( 'gridTemplateColumns', 'repeat(3, 1fr)' ),
			array( 'fontFamily', '"Noto Serif Devanagari", serif' ),
			array( 'boxShadow', 'lg' ),
			array( 'aspectRatio', '16/9' ),
			array( 'lineHeight', 1.8 ),
			array( 'width', 'auto' ),
			array( 'objectPosition', '50% 30%' ),
		);
	}

	/**
	 * Invalid or hostile values.
	 *
	 * @return array<int, array{string, mixed}>
	 */
	public static function invalid(): array {
		return array(
			array( 'color', 'red;background:url(javascript:alert(1))' ),
			array( 'color', 'expression(alert(1))' ),
			array( 'backgroundGradient', 'linear-gradient(red, blue), url(http://evil/x.png)' ),
			array( 'backgroundGradient', 'linear-gradient(red, var(--x))' ),
			array( 'fontFamily', 'Arial;}</style><script>alert(1)</script>' ),
			array( 'padding', '10px; color: red' ),
			array( 'width', '-10px' ),
			array( 'fontSize', 'calc(100% + 1px)' ),
			array( 'boxShadow', '0 0 1px red; background:url(x)' ),
			array( 'display', 'table' ),
			array( 'notAProperty', 'x' ),
			array( 'gridTemplateColumns', '1fr [line] 1fr' ),
		);
	}

	/**
	 * Valid values pass.
	 *
	 * @param string $key Key.
	 * @param mixed  $value Value.
	 */
	#[DataProvider( 'valid' )]
	public function test_valid_values_are_accepted( string $key, mixed $value ): void {
		$this->assertTrue( StyleSanitizer::check( $key, $value )['ok'], "$key should accept " . var_export( $value, true ) );
	}

	/**
	 * Invalid values fail.
	 *
	 * @param string $key Key.
	 * @param mixed  $value Value.
	 */
	#[DataProvider( 'invalid' )]
	public function test_invalid_values_are_rejected( string $key, mixed $value ): void {
		$this->assertFalse( StyleSanitizer::check( $key, $value )['ok'], "$key should reject " . var_export( $value, true ) );
	}

	/**
	 * Injection attempts are reported as errors, mistakes as warnings.
	 */
	public function test_responsive_styles_classify_issues(): void {
		$r = StyleSanitizer::responsive(
			array(
				'desktop' => array(
					'color'   => 'red;}body{display:none',
					'padding' => '12 px',
					'gap'     => '16px',
				),
				'watch'   => array( 'gap' => '1px' ),
			),
			'$.x'
		);
		$levels = array_column( $r['issues'], 'level' );
		$this->assertContains( 'error', $levels );
		$this->assertContains( 'warning', $levels );
		$this->assertSame( array( 'desktop' => array( 'gap' => '16px' ) ), $r['style'] );
	}

	/**
	 * Absolute positioning is restricted to decorative elements.
	 */
	public function test_absolute_position_requires_permission(): void {
		$r = StyleSanitizer::responsive( array( 'desktop' => array( 'position' => 'absolute' ) ), '$' );
		$this->assertSame( 'relative', $r['style']['desktop']['position'] );
		$r = StyleSanitizer::responsive( array( 'desktop' => array( 'position' => 'absolute' ) ), '$', true );
		$this->assertSame( 'absolute', $r['style']['desktop']['position'] );
	}
}
