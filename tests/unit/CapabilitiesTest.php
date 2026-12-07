<?php
/**
 * Permission matrix tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Capabilities;

/**
 * Role/capability design.
 */
final class CapabilitiesTest extends TestCase {

	/**
	 * Designers cannot publish; reporters cannot design or publish.
	 */
	public function test_role_matrix(): void {
		$this->assertTrue( Capabilities::role_has( 'ass_designer', Capabilities::DESIGN_TEMPLATES ) );
		$this->assertTrue( Capabilities::role_has( 'ass_designer', Capabilities::IMPORT_TEMPLATES ) );
		$this->assertFalse( Capabilities::role_has( 'ass_designer', Capabilities::PUBLISH_STORIES ) );
		$this->assertFalse( Capabilities::role_has( 'ass_designer', Capabilities::CREATE_STORIES ) );
		$this->assertArrayNotHasKey( 'publish_posts', Capabilities::roles()['ass_designer']['caps'] );

		$this->assertTrue( Capabilities::role_has( 'ass_reporter', Capabilities::CREATE_STORIES ) );
		$this->assertFalse( Capabilities::role_has( 'ass_reporter', Capabilities::PUBLISH_STORIES ) );
		$this->assertFalse( Capabilities::role_has( 'ass_reporter', Capabilities::DESIGN_TEMPLATES ) );
		$this->assertArrayNotHasKey( 'publish_posts', Capabilities::roles()['ass_reporter']['caps'] );

		$this->assertTrue( Capabilities::role_has( 'ass_managing_editor', Capabilities::PUBLISH_STORIES ) );
		$this->assertFalse( Capabilities::role_has( 'ass_managing_editor', Capabilities::MANAGE_SETTINGS ) );
		foreach ( Capabilities::all() as $cap ) {
			$this->assertTrue( Capabilities::role_has( 'administrator', $cap ) );
		}
	}
}
