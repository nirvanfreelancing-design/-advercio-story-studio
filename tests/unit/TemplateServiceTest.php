<?php
/**
 * Template library and versioning tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Templates\MemoryTemplateStore;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * Template library.
 */
final class TemplateServiceTest extends TestCase {

	/**
	 * Blank template → design → save → reopen → edit creates versions.
	 */
	public function test_manual_creation_and_versioning(): void {
		$service = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$blank   = TemplateService::blank( 'My Feature', 'Designer' );
		$created = $service->create( $blank );
		$this->assertTrue( $created['ok'], json_encode( $created['report']->to_array() ) );
		$id = $created['id'];

		$doc                   = $service->store()->find( $id )['doc'];
		$doc['placeholders'][] = array(
			'id'       => 'title',
			'name'     => 'Title',
			'type'     => 'text',
			'required' => true,
		);
		$doc['placeholders'][] = array(
			'id'     => 'chapters',
			'name'   => 'Chapters',
			'type'   => 'repeater',
			'fields' => array(
				array(
					'id'   => 'heading',
					'name' => 'Heading',
					'type' => 'text',
				),
				array(
					'id'   => 'image',
					'name' => 'Image',
					'type' => 'image',
				),
			),
		);
		$doc['sections'][0]['children'][] = array(
			'id'    => 'title-el',
			'type'  => 'heading',
			'props' => array( 'level' => 1 ),
			'bind'  => 'title',
			'style' => array(
				'desktop' => array( 'fontSize' => '64px' ),
				'mobile'  => array( 'fontSize' => '32px' ),
			),
		);
		$doc['sections'][0]['children'][] = array(
			'type'     => 'repeater',
			'props'    => array( 'source' => 'chapters' ),
			'children' => array(
				array(
					'type' => 'heading',
					'bind' => 'chapters.heading',
				),
				array(
					'type' => 'image',
					'bind' => 'chapters.image',
				),
			),
		);
		$saved = $service->save( $id, $doc );
		$this->assertTrue( $saved['ok'] );
		$this->assertTrue( $saved['changed'] );
		$this->assertSame( '1.0.1', $saved['template']['version'] );

		// Reopen and save without changes: no new version.
		$reopened = $service->store()->find( $id )['doc'];
		$this->assertSame( '32px', $reopened['sections'][0]['children'][0]['style']['mobile']['fontSize'] );
		$again = $service->save( $id, $reopened );
		$this->assertFalse( $again['changed'] );
		$this->assertCount( 2, $service->store()->versions( $id ) );

		// Identity cannot be changed through save.
		$reopened['id']   = 'hijack.other';
		$reopened['name'] = 'Renamed';
		$renamed          = $service->save( $id, $reopened, 'minor' );
		$this->assertSame( $blank['id'], $renamed['template']['id'] );
		$this->assertSame( '1.1.0', $renamed['template']['version'] );

		// Restore an earlier version as a new version.
		$restored = $service->restore_version( $id, '1.0.0' );
		$this->assertTrue( $restored['ok'] );
		$this->assertSame( '1.2.0', $restored['template']['version'] );
		$this->assertSame( array(), $restored['template']['placeholders'] );
	}

	/**
	 * Duplicate, favourite, archive, filters, delete with dependency check.
	 */
	public function test_library_operations(): void {
		$store   = new MemoryTemplateStore();
		$service = new TemplateService( $store, self::PLUGIN_VERSION );
		$a       = $service->create( self::starter( 'historical-documentary' ), 'starter' );
		$copy    = $service->duplicate( $a['id'] );
		$this->assertTrue( $copy['ok'] );
		$this->assertSame( 'advercio.historical-documentary-copy', $copy['template']['id'] );
		$this->assertSame( 'duplicated', $store->find( $copy['id'] )['source'] );
		$this->assertSame( '1.0.0', $copy['template']['version'] );

		$service->set_favorite( $copy['id'], true );
		$service->set_archived( $a['id'], true );
		$this->assertCount( 1, $service->list( 'favorites' ) );
		$this->assertCount( 1, $service->list( 'archived' ) );
		$this->assertCount( 1, $service->list( 'all' ) );
		$this->assertCount( 0, $service->list( 'starter' ) );
		$this->assertCount( 1, $service->list( 'mine' ) );
		$this->assertCount( 1, $service->list( 'all', 'historical' ) );
		$this->assertCount( 0, $service->list( 'all', '', 'nothing-matches' ) );

		$store->usage[ $copy['id'] ] = 2;
		$blocked                     = $service->delete( $copy['id'] );
		$this->assertFalse( $blocked['ok'] );
		$this->assertSame( 2, $blocked['usage'] );
		$this->assertTrue( $service->delete( $a['id'] )['ok'] );
		$this->assertNull( $store->find( $a['id'] ) );
	}

	/**
	 * Duplicate ids are refused on create.
	 */
	public function test_duplicate_uid_refused(): void {
		$service = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$this->assertTrue( $service->create( self::starter( 'photo-essay' ) )['ok'] );
		$this->assertFalse( $service->create( self::starter( 'photo-essay' ) )['ok'] );
	}
}
