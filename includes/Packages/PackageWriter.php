<?php
/**
 * Exports templates as ATP JSON or ZIP packages.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

use Advercio\StoryStudio\Support\Json;

/**
 * Builds portable packages from a stored template record.
 */
final class PackageWriter {

	/**
	 * Constructor.
	 *
	 * @param AssetSink $assets Asset source.
	 * @param string    $plugin_version Plugin version.
	 */
	public function __construct( private AssetSink $assets, private string $plugin_version ) {}

	/**
	 * Manifest for a template.
	 *
	 * @param array<string, mixed> $template Template doc.
	 * @return array<string, mixed>
	 */
	public function manifest( array $template ): array {
		$types = array();
		$walk  = function ( array $nodes ) use ( &$walk, &$types ): void {
			foreach ( $nodes as $n ) {
				$types[ $n['type'] ] = true;
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $template['sections'] ?? array() );
		$types = array_keys( $types );
		sort( $types );
		return array(
			'format'           => PackageReader::FORMAT,
			'formatVersion'    => PackageReader::FORMAT_VERSION,
			'packageId'        => $template['id'] . '.pkg',
			'templateId'       => $template['id'],
			'name'             => $template['name'],
			'description'      => $template['description'] ?? '',
			'author'           => $template['author'] ?? '',
			'version'          => $template['version'],
			'schemaVersion'    => $template['schemaVersion'],
			'category'         => $template['category'],
			'minPluginVersion' => $template['minPluginVersion'] ?? '0.1.0',
			'generator'        => 'Advercio Story Studio ' . $this->plugin_version,
			'createdAt'        => gmdate( 'c' ),
			'requires'         => array( 'elements' => $types ),
		);
	}

	/**
	 * Single-file JSON package. Asset images are referenced by absolute URL.
	 *
	 * @param array<string, mixed>                          $template Template doc.
	 * @param array<string, array{id: int, url: string}>    $assets Installed assets map.
	 */
	public function to_json( array $template, array $assets = array() ): string {
		foreach ( $template['assets'] ?? array() as $i => $asset ) {
			if ( isset( $assets[ $asset['id'] ]['url'] ) ) {
				$template['assets'][ $i ]['url'] = $assets[ $asset['id'] ]['url'];
			}
			unset( $template['assets'][ $i ]['attachmentId'] );
		}
		return Json::encode(
			array(
				'format'        => PackageReader::FORMAT,
				'formatVersion' => PackageReader::FORMAT_VERSION,
				'manifest'      => $this->manifest( $template ),
				'template'      => $template,
			),
			true
		);
	}

	/**
	 * Write a ZIP package to a file.
	 *
	 * @param array<string, mixed>                       $template Template doc.
	 * @param array<string, array{id: int, url: string}> $assets Installed assets map.
	 * @param string                                     $path Destination file.
	 * @return array{ok: bool, warnings: string[]}
	 */
	public function to_zip( array $template, array $assets, string $path ): array {
		$warnings = array();
		if ( ! class_exists( \ZipArchive::class ) ) {
			return array(
				'ok'       => false,
				'warnings' => array( 'The PHP zip extension is not available; export as JSON instead.' ),
			);
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return array(
				'ok'       => false,
				'warnings' => array( 'Could not create the ZIP file.' ),
			);
		}
		foreach ( $template['assets'] ?? array() as $i => $asset ) {
			unset( $template['assets'][ $i ]['attachmentId'] );
			$info  = $assets[ $asset['id'] ] ?? null;
			$file  = ( null !== $info && ! empty( $info['id'] ) ) ? $this->assets->read( (int) $info['id'] ) : null;
			if ( null !== $file ) {
				$zip->addFromString( $asset['path'], $file['bytes'] );
				unset( $template['assets'][ $i ]['url'] );
			} elseif ( null !== $info && ! empty( $info['url'] ) ) {
				$template['assets'][ $i ]['url'] = $info['url'];
				$warnings[]                      = 'Asset "' . $asset['id'] . '" could not be read from the media library; it is referenced by URL instead.';
			} else {
				$warnings[] = 'Asset "' . $asset['id'] . '" is missing and was not exported.';
			}
		}
		$zip->addFromString( 'manifest.json', Json::encode( $this->manifest( $template ), true ) );
		$zip->addFromString( 'template.json', Json::encode( $template, true ) );
		$zip->addFromString( 'documentation.txt', $this->documentation( $template ) );
		$zip->close();
		return array(
			'ok'       => true,
			'warnings' => $warnings,
		);
	}

	/**
	 * Human-readable package notes.
	 *
	 * @param array<string, mixed> $template Template.
	 */
	private function documentation( array $template ): string {
		$lines   = array();
		$lines[] = $template['name'] . ' — version ' . $template['version'];
		$lines[] = str_repeat( '=', 60 );
		$lines[] = (string) ( $template['description'] ?? '' );
		$lines[] = '';
		$lines[] = 'Template id: ' . $template['id'];
		$lines[] = 'Category: ' . $template['category'];
		$lines[] = 'Author: ' . ( $template['author'] ?? '' );
		$lines[] = '';
		$lines[] = 'Content placeholders:';
		foreach ( $template['placeholders'] ?? array() as $p ) {
			$lines[] = sprintf( ' - %s (%s, %s)%s', $p['name'], $p['id'], $p['type'], ! empty( $p['required'] ) ? ' — required' : '' );
			foreach ( $p['fields'] ?? array() as $f ) {
				$lines[] = sprintf( '     · %s (%s, %s)', $f['name'], $f['id'], $f['type'] );
			}
		}
		$lines[] = '';
		$lines[] = 'Import this ZIP in WordPress: Story Studio → Import Template.';
		$lines[] = 'Exported by Advercio Story Studio ' . $this->plugin_version . ' on ' . gmdate( 'Y-m-d' ) . '.';
		return implode( "\n", $lines ) . "\n";
	}
}
