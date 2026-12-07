<?php
/**
 * Template validator tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Schema\TemplateValidator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Template validation.
 */
final class TemplateValidatorTest extends TestCase {

	/**
	 * Starter slugs.
	 *
	 * @return array<int, array{string}>
	 */
	public static function starters(): array {
		return array( array( 'historical-documentary' ), array( 'investigative-feature' ), array( 'photo-essay' ), array( 'personality-biography' ), array( 'visual-explainer' ), array( 'special-report' ) );
	}

	/**
	 * Every starter validates without errors or warnings.
	 *
	 * @param string $slug Slug.
	 */
	#[DataProvider( 'starters' )]
	public function test_starters_are_valid( string $slug ): void {
		$r = ( new TemplateValidator( self::PLUGIN_VERSION ) )->validate( self::starter( $slug ) );
		$this->assertSame( array(), $r['report']->issues( 'error' ), $slug . ' has errors' );
		$this->assertSame( array(), $r['report']->issues( 'warning' ), $slug . ' has warnings: ' . json_encode( $r['report']->issues( 'warning' ) ) );
		$this->assertSame( 'pass', $r['report']->status() );
	}

	/**
	 * Validation is idempotent: a normalised template validates to itself.
	 *
	 * @param string $slug Slug.
	 */
	#[DataProvider( 'starters' )]
	public function test_normalisation_is_stable( string $slug ): void {
		$v      = new TemplateValidator( self::PLUGIN_VERSION );
		$first  = $v->validate( self::starter( $slug ) )['template'];
		$second = $v->validate( json_decode( json_encode( $first ), true ) )['template'];
		$this->assertSame( json_encode( $first ), json_encode( $second ) );
	}

	/**
	 * Structural errors.
	 */
	public function test_missing_identity_and_unknown_elements_are_errors(): void {
		$r = ( new TemplateValidator() )->validate(
			array(
				'schemaVersion' => '1.0',
				'name'          => 'X',
				'sections'      => array(
					array(
						'type'     => 'section',
						'children' => array( array( 'type' => 'marquee' ) ),
					),
				),
			)
		);
		$paths = array_column( $r['report']->issues( 'error' ), 'path' );
		$this->assertContains( '$.id', $paths );
		$this->assertContains( '$.sections[0].children[0].type', $paths );
	}

	/**
	 * Script injection in rich text props is an error, not silently stripped.
	 */
	public function test_script_in_html_prop_is_error(): void {
		$doc                                     = self::starter( 'historical-documentary' );
		$doc['sections'][1]['children'][0]['props']['html'] = '<p onclick="alert(1)">Hi</p><script>alert(1)</script>';
		$r = ( new TemplateValidator() )->validate( $doc );
		$this->assertTrue( $r['report']->has_errors() );
	}

	/**
	 * Unsupported features are reported, never silently discarded.
	 */
	public function test_unknown_props_and_styles_are_warnings(): void {
		$doc = array(
			'schemaVersion' => '1.0',
			'id'            => 'test.warnings',
			'name'          => 'Warnings',
			'version'       => '1.0.0',
			'placeholders'  => array(),
			'sections'      => array(
				array(
					'id'       => 's1',
					'type'     => 'section',
					'style'    => array( 'desktop' => array( 'filter' => 'blur(2px)' ) ),
					'children' => array(
						array(
							'id'    => 'h1',
							'type'  => 'heading',
							'props' => array(
								'text'      => 'Hello',
								'animation' => 'spin',
							),
						),
					),
				),
			),
		);
		$r        = ( new TemplateValidator() )->validate( $doc );
		$messages = implode( ' | ', array_column( $r['report']->issues( 'warning' ), 'message' ) );
		$this->assertFalse( $r['report']->has_errors() );
		$this->assertStringContainsString( 'animation', $messages );
		$this->assertStringContainsString( 'Unsupported style property', $messages );
	}

	/**
	 * Repeater bindings must reference fields of the active group.
	 */
	public function test_repeater_bindings(): void {
		$doc = array(
			'schemaVersion' => '1.0',
			'id'            => 'test.repeater',
			'name'          => 'Repeater',
			'placeholders'  => array(
				array(
					'id'     => 'chapters',
					'name'   => 'Chapters',
					'type'   => 'repeater',
					'fields' => array(
						array(
							'id'   => 'heading',
							'name' => 'Heading',
							'type' => 'text',
						),
					),
				),
			),
			'sections'      => array(
				array(
					'type'     => 'section',
					'children' => array(
						array(
							'type'     => 'repeater',
							'props'    => array( 'source' => 'chapters' ),
							'children' => array(
								array(
									'type' => 'heading',
									'bind' => 'chapters.heading',
								),
								array(
									'type' => 'heading',
									'bind' => 'chapters.missing',
								),
							),
						),
					),
				),
			),
		);
		$r        = ( new TemplateValidator() )->validate( $doc );
		$children = $r['template']['sections'][0]['children'][0]['children'];
		$this->assertSame( array( 'text' => 'chapters.heading' ), $children[0]['bind'] );
		$this->assertArrayNotHasKey( 'bind', $children[1] );
		$this->assertNotEmpty( $r['report']->issues( 'warning' ) );
	}

	/**
	 * Newer plugin requirement blocks installation.
	 */
	public function test_min_plugin_version(): void {
		$doc                     = self::starter( 'photo-essay' );
		$doc['minPluginVersion'] = '9.0.0';
		$r                       = ( new TemplateValidator( '0.1.0' ) )->validate( $doc );
		$this->assertTrue( $r['report']->has_errors() );
	}

	/**
	 * Node limits.
	 */
	public function test_depth_limit(): void {
		$node = array(
			'type'     => 'container',
			'children' => array(),
		);
		for ( $i = 0; $i < 30; $i++ ) {
			$node = array(
				'type'     => 'container',
				'children' => array( $node ),
			);
		}
		$r = ( new TemplateValidator() )->validate(
			array(
				'schemaVersion' => '1.0',
				'id'            => 'deep.one',
				'name'          => 'Deep',
				'sections'      => array(
					array(
						'type'     => 'section',
						'children' => array( $node ),
					),
				),
			)
		);
		$this->assertTrue( $r['report']->has_errors() );
	}
}
