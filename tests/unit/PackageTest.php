<?php
/**
 * Package import/export tests.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Tests\Unit;

use Advercio\StoryStudio\Packages\MemoryAssetSink;
use Advercio\StoryStudio\Packages\PackageImporter;
use Advercio\StoryStudio\Packages\PackageReader;
use Advercio\StoryStudio\Packages\PackageWriter;
use Advercio\StoryStudio\Support\Json;
use Advercio\StoryStudio\Templates\MemoryTemplateStore;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * ATP packages.
 */
final class PackageTest extends TestCase {

	/**
	 * Services.
	 *
	 * @return array{TemplateService, PackageImporter, MemoryAssetSink}
	 */
	private function services(): array {
		$templates = new TemplateService( new MemoryTemplateStore(), self::PLUGIN_VERSION );
		$sink      = new MemoryAssetSink();
		return array( $templates, new PackageImporter( $templates, $sink ), $sink );
	}

	/**
	 * Documentation example packages import cleanly through the real importer.
	 */
	public function test_documentation_examples_import(): void {
		$files = glob( ASS_ROOT_DIR . '/docs/template-format/examples/*.atp.json' );
		$this->assertGreaterThanOrEqual( 3, count( $files ) );
		foreach ( $files as $file ) {
			[ $templates, $importer ] = $this->services();
			$read                     = PackageReader::from_json( (string) file_get_contents( $file ) );
			$info                     = $importer->inspect( $read['package'], $read['report'] );
			$this->assertTrue( $info['installable'], basename( $file ) . ': ' . json_encode( $info['validation']['errors'] ) );
			$this->assertSame( array(), $info['validation']['warnings'], basename( $file ) );
			$this->assertNotEmpty( $info['preview']['html'] );
			$result = $importer->install( $read['package'] );
			$this->assertTrue( $result['ok'] );
			$this->assertSame( 'imported', $templates->store()->find( $result['id'] )['source'] );
		}
	}

	/**
	 * Pasted JSON with fences, a bare template, and invalid JSON.
	 */
	public function test_json_variants(): void {
		$bare = Json::encode( self::starter( 'photo-essay' ) );
		$r    = PackageReader::from_json( "```json\n" . $bare . "\n```" );
		$this->assertNotNull( $r['package'] );
		$this->assertNotEmpty( $r['report']->issues( 'warning' ) );

		$bad = PackageReader::from_json( '{"template": {"id": "x",}}' );
		$this->assertNull( $bad['package'] );
		$this->assertStringContainsString( 'Invalid JSON', $bad['report']->issues( 'error' )[0]['message'] );

		$none = PackageReader::from_json( '{"hello": "world"}' );
		$this->assertNull( $none['package'] );
	}

	/**
	 * Invalid fixture packages are rejected.
	 */
	public function test_invalid_package_rejected(): void {
		[ , $importer ] = $this->services();
		$read           = PackageReader::from_json( self::fixture( 'packages/invalid-unsafe.atp.json' ) );
		$info           = $importer->inspect( $read['package'], $read['report'] );
		$this->assertFalse( $info['installable'] );
		$this->assertGreaterThanOrEqual( 3, count( $info['validation']['errors'] ) );
		$install = $importer->install( $read['package'] );
		$this->assertFalse( $install['ok'] );
	}

	/**
	 * Valid ZIP with assets installs and assets go to the media sink.
	 */
	public function test_zip_with_assets(): void {
		[ $templates, $importer, $sink ] = $this->services();
		$path                            = ASS_TESTS_DIR . '/fixtures/packages/valid-with-assets.zip';
		$read                            = PackageReader::from_zip( $path );
		$this->assertNotNull( $read['package'], json_encode( $read['report']->to_array() ) );
		$info = $importer->inspect( $read['package'], $read['report'] );
		$this->assertTrue( $info['installable'], json_encode( $info['validation'] ) );
		$this->assertTrue( $info['template']['assets'][0]['present'] );
		$this->assertArrayHasKey( 'thumbnail', $info['previews'] );
		$this->assertStringContainsString( 'data:image/png;base64,', $info['preview']['html'] );
		$result = $importer->install( $read['package'] );
		$this->assertTrue( $result['ok'] );
		$record = $templates->store()->find( $result['id'] );
		$this->assertArrayHasKey( 'hero', $record['assets'] );
		$this->assertCount( 2, $sink->files ); // Asset + thumbnail.
	}

	/**
	 * Path traversal, executable files, symlinks and bombs.
	 */
	public function test_zip_security(): void {
		$template = Json::encode( self::starter( 'photo-essay' ) );

		$r = PackageReader::from_zip( self::zip( array( 'template.json' => $template, '../evil.php' => '<?php echo 1;' ) ) );
		$this->assertTrue( $r['report']->has_errors() );

		$r = PackageReader::from_zip( self::zip( array( 'template.json' => $template, 'assets/x.php' => '<?php echo 1;' ) ) );
		$this->assertStringContainsString( 'was not imported', json_encode( $r['report']->issues( 'warning' ) ) );
		$this->assertArrayNotHasKey( 'assets/x.php', $r['package']['files'] );

		$r = PackageReader::from_zip( self::zip( array( 'template.json' => $template, 'assets/fake.png' => '<?php system($_GET[1]); ?>' ) ) );
		$this->assertTrue( $r['report']->has_errors() );

		$r = PackageReader::from_zip( self::zip( array( 'template.json' => $template, 'assets/logo.svg' => '<svg onload="alert(1)"/>' ) ) );
		$this->assertArrayNotHasKey( 'assets/logo.svg', $r['package']['files'] );

		$r = PackageReader::from_zip( self::zip( array( 'template.json' => $template, 'documentation.txt' => str_repeat( 'A', 8 * 1024 * 1024 ) ) ) );
		$this->assertStringContainsString( 'zip bomb', json_encode( $r['report']->issues( 'error' ) ) );

		$this->assertFalse( PackageReader::is_safe_entry_name( 'C:/windows/x.json' ) );
		$this->assertFalse( PackageReader::is_safe_entry_name( 'assets\\..\\x.png' ) );
		$this->assertFalse( PackageReader::is_safe_entry_name( '/etc/passwd' ) );
		$this->assertTrue( PackageReader::is_safe_entry_name( 'assets/hero.jpg' ) );

		$not_zip = tempnam( sys_get_temp_dir(), 'atp' );
		file_put_contents( $not_zip, 'not a zip' );
		$this->assertTrue( PackageReader::from_zip( $not_zip )['report']->has_errors() );
	}

	/**
	 * Symlink entries are rejected.
	 */
	public function test_zip_symlink_rejected(): void {
		$path = self::zip( array( 'template.json' => Json::encode( self::starter( 'photo-essay' ) ), 'assets/link.png' => '/etc/passwd' ) );
		$zip  = new \ZipArchive();
		$zip->open( $path );
		$zip->setExternalAttributesName( 'assets/link.png', \ZipArchive::OPSYS_UNIX, ( 0120777 << 16 ) );
		$zip->close();
		$r = PackageReader::from_zip( $path );
		$this->assertStringContainsString( 'Symbolic links', json_encode( $r['report']->issues( 'error' ) ) );
	}

	/**
	 * Export → import round trips preserve the template exactly.
	 */
	public function test_round_trip_json_and_zip(): void {
		[ $templates, $importer, $sink ] = $this->services();
		$created                         = $templates->create( self::starter( 'investigative-feature' ), 'starter' );
		$record                          = $templates->store()->find( $created['id'] );
		$writer                          = new PackageWriter( $sink, self::PLUGIN_VERSION );

		$json = $writer->to_json( $record['doc'], $record['assets'] );
		[ $t2, $i2 ] = $this->services();
		$read        = PackageReader::from_json( $json );
		$this->assertSame( 'pass', $read['report']->status() );
		$installed = $i2->install( $read['package'] );
		$this->assertTrue( $installed['ok'] );
		$this->assertSame( TemplateService::fingerprint( $record['doc'] ), TemplateService::fingerprint( $t2->store()->find( $installed['id'] )['doc'] ) );

		$zip_path = tempnam( sys_get_temp_dir(), 'exp' ) . '.zip';
		$this->assertTrue( $writer->to_zip( $record['doc'], $record['assets'], $zip_path )['ok'] );
		[ $t3, $i3 ] = $this->services();
		$read3       = PackageReader::from_zip( $zip_path );
		$this->assertFalse( $read3['report']->has_errors(), json_encode( $read3['report']->to_array() ) );
		$installed3 = $i3->install( $read3['package'] );
		$this->assertSame( TemplateService::fingerprint( $record['doc'] ), TemplateService::fingerprint( $t3->store()->find( $installed3['id'] )['doc'] ) );
	}

	/**
	 * Re-importing an existing id never overwrites silently.
	 */
	public function test_conflicts_require_explicit_choice(): void {
		[ $templates, $importer ] = $this->services();
		$doc                      = self::starter( 'photo-essay' );
		$templates->create( $doc, 'starter' );

		$doc['version']            = '1.1.0';
		$doc['sections'][0]['name'] = 'Changed hero';
		$read                      = PackageReader::from_json( Json::encode( $doc ) );
		$info                      = $importer->inspect( $read['package'], $read['report'] );
		$this->assertNotNull( $info['conflict'] );
		$this->assertSame( '1.0.0', $info['conflict']['existingVersion'] );
		$this->assertNotEmpty( $info['conflict']['diff']['nodes']['modified'] );

		$this->assertFalse( $importer->install( $read['package'], 'new' )['ok'] );
		$copy = $importer->install( $read['package'], 'copy' );
		$this->assertTrue( $copy['ok'] );
		$this->assertStringEndsWith( '-copy', $copy['template']['id'] );
		$update = $importer->install( $read['package'], 'update' );
		$this->assertTrue( $update['ok'] );
		$this->assertSame( '1.1.0', $templates->store()->find( $update['id'] )['version'] );
		$this->assertCount( 2, $templates->store()->versions( $update['id'] ) );
	}
}
