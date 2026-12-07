<?php
/**
 * Validates, previews and installs template packages.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

use Advercio\StoryStudio\Render\Renderer;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Templates\TemplateDiff;
use Advercio\StoryStudio\Templates\TemplateService;

/**
 * Import pipeline: read → validate → inspect/preview → explicit install.
 *
 * An existing template is never overwritten automatically: the caller must
 * choose "copy" (new template id) or "update" (new version of the existing
 * template). Stories keep their own snapshots, so updates never alter them.
 */
final class PackageImporter {

	/**
	 * Constructor.
	 *
	 * @param TemplateService $templates Templates.
	 * @param AssetSink       $assets Asset sink.
	 */
	public function __construct( private TemplateService $templates, private AssetSink $assets ) {}

	/**
	 * Full inspection used by the Import Studio preview step.
	 *
	 * @param array<string, mixed>|null $package Package from PackageReader.
	 * @param ValidationReport          $report Report from PackageReader.
	 * @return array<string, mixed>
	 */
	public function inspect( ?array $package, ValidationReport $report ): array {
		if ( null === $package ) {
			return array(
				'installable' => false,
				'validation'  => $report->to_array(),
			);
		}
		$result = $this->templates->validate( $package['template'] );
		$report->absorb( $result['report'] );
		$template = $result['template'];

		foreach ( $package['manifest']['requires'] ?? array() as $required ) {
			if ( ! in_array( $required, $result['elements'], true ) && null === \Advercio\StoryStudio\Schema\Registry::element( $required ) ) {
				$report->error( '$.manifest.requires', 'Required component "' . $required . '" is not supported by this plugin version.' );
			}
		}

		$info = array(
			'installable' => ! $report->has_errors() && null !== $template,
			'validation'  => $report->to_array(),
			'manifest'    => $package['manifest'],
		);
		if ( null === $template ) {
			$info['installable'] = false;
			return $info;
		}

		$counts = array();
		$walk   = function ( array $nodes ) use ( &$walk, &$counts ): void {
			foreach ( $nodes as $n ) {
				$counts[ $n['type'] ] = ( $counts[ $n['type'] ] ?? 0 ) + 1;
				$walk( $n['children'] ?? array() );
			}
		};
		$walk( $template['sections'] );
		ksort( $counts );

		$assets = array();
		foreach ( $template['assets'] as $asset ) {
			$assets[] = array(
				'id'      => $asset['id'],
				'path'    => $asset['path'],
				'present' => isset( $package['files'][ $asset['path'] ] ),
				'size'    => isset( $package['files'][ $asset['path'] ] ) ? strlen( $package['files'][ $asset['path'] ] ) : 0,
			);
		}
		$previews = array();
		foreach ( array( 'thumbnail', 'preview-desktop', 'preview-tablet', 'preview-mobile' ) as $meta ) {
			foreach ( array( 'png', 'jpg', 'jpeg', 'webp' ) as $ext ) {
				$path = $meta . '.' . $ext;
				if ( isset( $package['files'][ $path ] ) ) {
					$mime              = ( new \finfo( FILEINFO_MIME_TYPE ) )->buffer( $package['files'][ $path ] );
					$previews[ $meta ] = 'data:' . $mime . ';base64,' . base64_encode( $package['files'][ $path ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Validated image preview.
				}
			}
		}

		// Render a live preview (design defaults, no story content). Asset images use embedded data.
		$asset_urls = array();
		foreach ( $template['assets'] as $asset ) {
			if ( isset( $package['files'][ $asset['path'] ] ) ) {
				$mime                        = ( new \finfo( FILEINFO_MIME_TYPE ) )->buffer( $package['files'][ $asset['path'] ] );
				$asset_urls[ $asset['id'] ] = array( 'url' => 'data:' . $mime . ';base64,' . base64_encode( $package['files'][ $asset['path'] ] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			} elseif ( ! empty( $asset['url'] ) ) {
				$asset_urls[ $asset['id'] ] = array( 'url' => $asset['url'] );
			}
		}
		$preview = ( new Renderer() )->render(
			$template,
			array(),
			array(
				'mode'   => 'template',
				'key'    => 'import',
				'images' => static function ( array $img ) use ( $asset_urls ): ?array {
					if ( ! empty( $img['asset'] ) && isset( $asset_urls[ $img['asset'] ] ) ) {
						return array(
							'src' => $asset_urls[ $img['asset'] ]['url'],
							'alt' => (string) ( $img['alt'] ?? '' ),
						);
					}
					return null;
				},
			)
		);

		$existing = $this->templates->store()->find_by_uid( $template['id'] );
		$conflict = null;
		if ( null !== $existing ) {
			$conflict = array(
				'existingId'      => (int) $existing['id'],
				'existingName'    => $existing['name'],
				'existingVersion' => $existing['version'],
				'incomingVersion' => $template['version'],
				'usage'           => $this->templates->store()->usage_count( (int) $existing['id'] ),
				'diff'            => TemplateDiff::compare( $existing['doc'], $template ),
				'options'         => array( 'copy', 'update' ),
			);
		}

		return $info + array(
			'template'     => array(
				'id'           => $template['id'],
				'name'         => $template['name'],
				'description'  => $template['description'],
				'author'       => $template['author'],
				'version'      => $template['version'],
				'category'     => $template['category'],
				'sections'     => count( $template['sections'] ),
				'elements'     => $counts,
				'placeholders' => array_map(
					static fn( $p ) => array(
						'id'       => $p['id'],
						'name'     => $p['name'],
						'type'     => $p['type'],
						'required' => $p['required'],
						'fields'   => array_map(
							static fn( $f ) => array(
								'id'   => $f['id'],
								'name' => $f['name'],
								'type' => $f['type'],
							),
							$p['fields'] ?? array()
						),
					),
					$template['placeholders']
				),
				'components'   => $result['elements'],
				'assets'       => $assets,
				'effects'      => $template['effects'],
			),
			'previews'     => $previews,
			'preview'      => $preview,
			'conflict'     => $conflict,
		);
	}

	/**
	 * Install a validated package.
	 *
	 * @param array<string, mixed> $package Package.
	 * @param string               $mode new|copy|update.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null, mode: string}
	 */
	public function install( array $package, string $mode = 'new' ): array {
		$report   = new ValidationReport();
		$template = $package['template'];
		$existing = is_array( $template ) && is_string( $template['id'] ?? null ) ? $this->templates->store()->find_by_uid( $template['id'] ) : null;

		if ( null !== $existing && 'new' === $mode ) {
			$report->error( '$.id', 'A template with this id already exists. Choose "Install as a separate copy" or "Update the existing template".' );
			return $this->fail( $report, $mode );
		}
		if ( null === $existing && 'update' === $mode ) {
			$mode = 'new';
		}
		if ( 'copy' === $mode && is_array( $template ) ) {
			$template['id']   = $this->templates->unique_uid( (string) ( $template['id'] ?? 'imported' ) . '-copy' );
			$template['name'] = (string) ( $template['name'] ?? 'Imported template' ) . ' (imported copy)';
		}

		// Validate before touching the media library.
		$check = $this->templates->validate( $template );
		if ( $check['report']->has_errors() || null === $check['template'] ) {
			$report->absorb( $check['report'] );
			return $this->fail( $report, $mode );
		}
		$assets = 'update' === $mode ? (array) ( $existing['assets'] ?? array() ) : array();
		foreach ( $check['template']['assets'] as $asset ) {
			$bytes = $package['files'][ $asset['path'] ] ?? null;
			if ( null === $bytes ) {
				if ( ! empty( $asset['url'] ) ) {
					$assets[ $asset['id'] ] = array(
						'id'  => 0,
						'url' => $asset['url'],
					);
				}
				continue;
			}
			$error = PackageReader::check_image( $asset['path'], $bytes );
			if ( '' !== $error ) {
				$report->error( '$.assets', $error );
				return $this->fail( $report, $mode );
			}
			$stored = $this->assets->store( basename( $asset['path'] ), $bytes, '' !== $asset['alt'] ? $asset['alt'] : $asset['id'] );
			if ( null === $stored ) {
				$report->error( '$.assets', 'Could not save asset "' . $asset['path'] . '" to the media library.' );
				return $this->fail( $report, $mode );
			}
			$assets[ $asset['id'] ] = $stored;
		}
		$extra = array( 'assets' => $assets );
		foreach ( array( 'png', 'jpg', 'jpeg', 'webp' ) as $ext ) {
			if ( isset( $package['files'][ 'thumbnail.' . $ext ] ) ) {
				$thumb = $this->assets->store( 'template-thumbnail.' . $ext, $package['files'][ 'thumbnail.' . $ext ], (string) ( $template['name'] ?? '' ) );
				if ( null !== $thumb ) {
					$extra['thumbnail'] = $thumb['url'];
				}
				break;
			}
		}

		if ( 'update' === $mode && null !== $existing ) {
			$result = $this->templates->save( (int) $existing['id'], $template, 'minor', 'Updated from imported package ' . ( $template['version'] ?? '' ) );
			if ( $result['ok'] ) {
				$this->templates->store()->update( (int) $existing['id'], $extra );
			}
			$report->absorb( $result['report'] );
			return array(
				'ok'       => $result['ok'],
				'id'       => (int) $existing['id'],
				'report'   => $report,
				'template' => $result['template'],
				'mode'     => 'update',
			);
		}
		$result = $this->templates->create( $template, 'imported', $extra );
		$report->absorb( $result['report'] );
		return array(
			'ok'       => $result['ok'],
			'id'       => $result['id'],
			'report'   => $report,
			'template' => $result['template'],
			'mode'     => $mode,
		);
	}

	/**
	 * Failure result.
	 *
	 * @param ValidationReport $report Report.
	 * @param string           $mode Mode.
	 * @return array{ok: bool, id: int, report: ValidationReport, template: array<string, mixed>|null, mode: string}
	 */
	private function fail( ValidationReport $report, string $mode ): array {
		return array(
			'ok'       => false,
			'id'       => 0,
			'report'   => $report,
			'template' => null,
			'mode'     => $mode,
		);
	}
}
