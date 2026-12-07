<?php
/**
 * Story independence, stability and migration tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Stories\MemoryStoryStore;
use Advercio\StoryStudio\Stories\StoryService;
use Advercio\StoryStudio\Templates\MemoryTemplateStore;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * Template reuse across stories.
 */
final class StoryServiceTest extends TestCase {

	/**
	 * Definition of done C: reuse, independence, stability, explicit migration.
	 */
	public function test_template_reuse_and_migration(): void {
		$templates = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$stories   = new StoryService( new MemoryStoryStore(), $templates );
		$tid       = $templates->create( self::starter( 'historical-documentary' ), 'starter' )['id'];

		$this->assertTrue( $stories->assign_template( 101, $tid, array( 'title' => 'Story A' ) )['ok'] );
		$this->assertTrue( $stories->assign_template( 102, $tid, array( 'title' => 'Story B' ) )['ok'] );

		// Edit story A only.
		$a_story = $stories->get( 101 );
		$node_id = $a_story['snapshot']['sections'][0]['children'][1]['id'];
		$stories->update(
			101,
			array(
				'values'    => array(
					'title'    => 'Story A edited',
					'chapters' => array( array( 'heading' => 'One' ) ),
				),
				'overrides' => array(
					'nodes' => array(
						$node_id => array(
							'style' => array( 'mobile' => array( 'fontSize' => '30px' ) ),
						),
					),
				),
			)
		);
		$b_before = $stories->render( 102 )['html'];
		$this->assertStringContainsString( 'Story B', $b_before );
		$this->assertStringNotContainsString( 'Story A edited', $b_before );
		$this->assertStringContainsString( 'font-size:30px', $stories->render( 101 )['css'] );
		$this->assertStringNotContainsString( 'font-size:30px', $stories->render( 102 )['css'] );

		// Edit the source template: published stories are unchanged.
		$doc                                   = $templates->store()->find( $tid )['doc'];
		$doc['tokens']['colors']['accent']     = '#00ff00';
		$doc['placeholders'][]                 = array(
			'id'   => 'kicker',
			'name' => 'Kicker',
			'type' => 'text',
		);
		$doc['sections'][0]['children'][0]['bind'] = 'kicker';
		$saved = $templates->save( $tid, $doc, 'minor' );
		$this->assertSame( '1.1.0', $saved['template']['version'] );
		$this->assertSame( $b_before, $stories->render( 102 )['html'] );
		$this->assertStringNotContainsString( '#00ff00', $stories->render( 101 )['css'] );
		$this->assertSame( '1.0.0', $stories->get( 101 )['template']['version'] );

		// Preview and explicit migration of story A only.
		$preview = $stories->migration_preview( 101 );
		$this->assertTrue( $preview['ok'] );
		$this->assertSame( '1.1.0', $preview['toVersion'] );
		$this->assertContains( 'kicker', $preview['placeholders']['added'] );
		$this->assertTrue( $preview['tokensChanged'] );
		$this->assertContains( 'title', $preview['valuesKept'] );
		$this->assertContains( $node_id, $preview['overridesKept'] );

		$migrated = $stories->migrate( 101 );
		$this->assertTrue( $migrated['ok'] );
		$this->assertSame( '1.1.0', $stories->get( 101 )['template']['version'] );
		$this->assertStringContainsString( '#00ff00', $stories->render( 101 )['css'] );
		$this->assertStringContainsString( 'Story A edited', $stories->render( 101 )['html'] );
		$this->assertStringContainsString( 'font-size:30px', $stories->render( 101 )['css'] );
		$this->assertSame( '1.0.0', $stories->get( 102 )['template']['version'] );

		// Rollback.
		$this->assertTrue( $stories->rollback( 101 )['ok'] );
		$this->assertSame( '1.0.0', $stories->get( 101 )['template']['version'] );
		$this->assertStringNotContainsString( '#00ff00', $stories->render( 101 )['css'] );
	}

	/**
	 * Removed placeholders keep content as orphans.
	 */
	public function test_migration_preserves_orphaned_content(): void {
		$templates = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$stories   = new StoryService( new MemoryStoryStore(), $templates );
		$tid       = $templates->create( self::starter( 'historical-documentary' ) )['id'];
		$stories->assign_template(
			5,
			$tid,
			array(
				'title'    => 'T',
				'timeline' => array(
					array(
						'date'  => '1857',
						'title' => 'Revolt',
					),
				),
			)
		);
		$doc                 = $templates->store()->find( $tid )['doc'];
		$doc['placeholders'] = array_values( array_filter( $doc['placeholders'], static fn( $p ) => 'timeline' !== $p['id'] ) );
		unset( $doc['sections'][3]['children'][2]['bind'] );
		$templates->save( $tid, $doc );
		$preview = $stories->migration_preview( 5 );
		$this->assertContains( 'timeline', $preview['valuesOrphaned'] );
		$stories->migrate( 5 );
		$this->assertSame( '1857', $stories->get( 5 )['orphans']['timeline'][0]['date'] );
	}

	/**
	 * Locked nodes and disallowed style overrides are respected.
	 */
	public function test_override_permissions(): void {
		$templates = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$stories   = new StoryService( new MemoryStoryStore(), $templates );
		$doc       = self::starter( 'photo-essay' );
		$doc['sections'][0]['locked']                    = true;
		$doc['settings']['allowStoryStyleOverrides']     = true;
		$tid                                             = $templates->create( $doc )['id'];
		$stories->assign_template( 9, $tid );
		$locked = $doc['sections'][0]['id'];
		$free   = $doc['sections'][1]['id'];
		$r      = $stories->update(
			9,
			array(
				'overrides' => array(
					'nodes' => array(
						$locked => array( 'hidden' => array( 'mobile' => true ) ),
						$free   => array(
							'style'  => array( 'desktop' => array( 'color' => 'url(javascript:x)' ) ),
							'hidden' => array( 'mobile' => true ),
							'props'  => array( 'source' => 'other' ),
						),
					),
				),
			)
		);
		$nodes = $r['story']['overrides']['nodes'];
		$this->assertArrayNotHasKey( $locked, $nodes );
		$this->assertSame( array( 'mobile' => true ), $nodes[ $free ]['hidden'] );
		$this->assertArrayNotHasKey( 'style', $nodes[ $free ] );
		$this->assertTrue( $r['report']->has_errors() );
		$this->assertStringContainsString( 'ass-hide-mobile', $stories->render( 9 )['html'] );
	}
}
