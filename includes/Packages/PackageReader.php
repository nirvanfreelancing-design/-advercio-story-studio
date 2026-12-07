<?php
/**
 * Reads Advercio Template Packages (ATP) from JSON text or ZIP archives.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Packages;

use Advercio\StoryStudio\Schema\TemplateValidator;
use Advercio\StoryStudio\Schema\ValidationReport;
use Advercio\StoryStudio\Schema\Values;
use Advercio\StoryStudio\Support\Ids;
use Advercio\StoryStudio\Support\Json;
use Advercio\StoryStudio\Support\Semver;

/**
 * Parses and structurally checks a package. It never executes or evaluates
 * any imported content: only JSON data and raster images are accepted.
 */
final class PackageReader {

	public const FORMAT         = 'advercio-template-package';
	public const FORMAT_VERSION = '1.0';

	public const MAX_ZIP_BYTES          = 20971520;  // 20 MB archive.
	public const MAX_TOTAL_UNCOMPRESSED = 52428800;  // 50 MB expanded.
	public const MAX_FILE_BYTES         = 10485760;  // 10 MB per file.
	public const MAX_JSON_BYTES         = 2097152;   // 2 MB per JSON file.
	public const MAX_ENTRIES            = 200;
	public const MAX_RATIO              = 100;       // Compression ratio considered a zip bomb.
	public const MAX_IMAGE_PIXELS       = 10000;     // Max width/height.

	public const IMAGE_MIMES = array(
		'image/jpeg' => array( 'jpg', 'jpeg' ),
		'image/png'  => array( 'png' ),
		'image/webp' => array( 'webp' ),
		'image/gif'  => array( 'gif' ),
		'image/avif' => array( 'avif' ),
	);

	private const META_FILES = array( 'thumbnail', 'preview-desktop', 'preview-tablet', 'preview-mobile' );

	/**
	 * Read a package from pasted or uploaded JSON.
	 *
	 * @param string $json JSON text.
	 * @return array{package: array<string, mixed>|null, report: ValidationReport}
	 */
	public static function from_json( string $json ): array {
		$report = new ValidationReport();
		if ( strlen( $json ) > self::MAX_JSON_BYTES ) {
			$report->error( '$', 'JSON is larger than 2 MB.' );
			return array(
				'package' => null,
				'report'  => $report,
			);
		}
		$trimmed = trim( Json::strip_bom( $json ) );
		if ( preg_match( '/^```(?:json)?\s*\n(.*)\n```\s*$/s', $trimmed, $m ) ) {
			$trimmed = $m[1];
			$report->warning( '$', 'Markdown code fences around the JSON were removed.' );
		}
		$decoded = Json::decode( $trimmed );
		if ( ! $decoded['ok'] ) {
			$report->error( '$', 'Invalid JSON: ' . $decoded['error'] );
			return array(
				'package' => null,
				'report'  => $report,
			);
		}
		$report->pass( 'JSON syntax' );
		return self::from_data( $decoded['data'], array(), $report );
	}

	/**
	 * Build a package from decoded data.
	 *
	 * @param mixed                 $data Decoded JSON.
	 * @param array<string, string> $files Binary files keyed by package path.
	 * @param ValidationReport      $report Report.
	 * @return array{package: array<string, mixed>|null, report: ValidationReport}
	 */
	public static function from_data( mixed $data, array $files, ValidationReport $report ): array {
		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			$report->error( '$', 'The package must be a JSON object.' );
			return array(
				'package' => null,
				'report'  => $report,
			);
		}
		if ( isset( $data['template'] ) || isset( $data['manifest'] ) || isset( $data['format'] ) ) {
			if ( ( $data['format'] ?? self::FORMAT ) !== self::FORMAT ) {
				$report->error( '$.format', 'Unknown package format. Expected "' . self::FORMAT . '".' );
			}
			$fv = $data['formatVersion'] ?? self::FORMAT_VERSION;
			if ( ! is_string( $fv ) || ! str_starts_with( $fv, '1.' ) ) {
				$report->error( '$.formatVersion', 'Unsupported package format version. Supported: 1.x.' );
			}
			$manifest = is_array( $data['manifest'] ?? null ) ? $data['manifest'] : array();
			$template = $data['template'] ?? null;
			if ( ! isset( $data['manifest'] ) ) {
				$report->warning( '$.manifest', 'No manifest found; it was generated from the template.' );
			}
		} elseif ( isset( $data['sections'] ) || isset( $data['schemaVersion'] ) ) {
			$report->warning( '$', 'A bare template document was provided (no package wrapper); a manifest was generated.' );
			$manifest = array();
			$template = $data;
		} else {
			$report->error( '$', 'This JSON is not an Advercio Template Package: it has neither "template" nor "sections".' );
			return array(
				'package' => null,
				'report'  => $report,
			);
		}
		if ( ! is_array( $template ) ) {
			$report->error( '$.template', 'The package does not contain a template object.' );
			return array(
				'package' => null,
				'report'  => $report,
			);
		}
		$manifest = self::manifest( $manifest, $template, $report );
		$report->pass( 'Package format' );
		return array(
			'package' => array(
				'manifest' => $manifest,
				'template' => $template,
				'files'    => $files,
			),
			'report'  => $report,
		);
	}

	/**
	 * Normalise the manifest and cross-check it with the template.
	 *
	 * @param array<string, mixed> $manifest Manifest.
	 * @param array<string, mixed> $template Template.
	 * @param ValidationReport     $report Report.
	 * @return array<string, mixed>
	 */
	private static function manifest( array $manifest, array $template, ValidationReport $report ): array {
		$out = array(
			'format'           => self::FORMAT,
			'formatVersion'    => self::FORMAT_VERSION,
			'packageId'        => '',
			'templateId'       => is_string( $template['id'] ?? null ) ? $template['id'] : '',
			'name'             => (string) Values::text( $manifest['name'] ?? ( $template['name'] ?? '' ), 200 ),
			'description'      => (string) Values::text( $manifest['description'] ?? ( $template['description'] ?? '' ), 2000 ),
			'author'           => (string) Values::text( $manifest['author'] ?? ( $template['author'] ?? '' ), 200 ),
			'version'          => (string) ( $template['version'] ?? '' ),
			'schemaVersion'    => (string) ( $template['schemaVersion'] ?? '' ),
			'category'         => (string) ( $template['category'] ?? 'general' ),
			'minPluginVersion' => (string) ( $template['minPluginVersion'] ?? ( $manifest['minPluginVersion'] ?? '' ) ),
			'generator'        => (string) Values::text( $manifest['generator'] ?? '', 120 ),
			'createdAt'        => (string) Values::text( $manifest['createdAt'] ?? '', 40 ),
			'requires'         => array(),
		);
		if ( isset( $manifest['packageId'] ) ) {
			if ( is_string( $manifest['packageId'] ) && preg_match( Ids::TEMPLATE_PATTERN, $manifest['packageId'] ) ) {
				$out['packageId'] = $manifest['packageId'];
			} else {
				$report->warning( '$.manifest.packageId', 'Invalid packageId was replaced.' );
			}
		}
		if ( '' === $out['packageId'] ) {
			$out['packageId'] = ( '' !== $out['templateId'] ? $out['templateId'] : 'package' ) . '.pkg';
		}
		if ( isset( $manifest['templateId'] ) && $manifest['templateId'] !== $out['templateId'] ) {
			$report->error( '$.manifest.templateId', 'manifest.templateId ("' . ( is_string( $manifest['templateId'] ) ? $manifest['templateId'] : '?' ) . '") does not match template.id ("' . $out['templateId'] . '").' );
		}
		if ( isset( $manifest['version'] ) && $manifest['version'] !== $out['version'] ) {
			$report->warning( '$.manifest.version', 'manifest.version differs from template.version; the template version is used.' );
		}
		if ( isset( $manifest['minPluginVersion'], $template['minPluginVersion'] ) && $manifest['minPluginVersion'] !== $template['minPluginVersion'] ) {
			$report->warning( '$.manifest.minPluginVersion', 'manifest.minPluginVersion differs from the template; the template value is used.' );
		}
		if ( '' !== $out['minPluginVersion'] && ! Semver::is_valid( $out['minPluginVersion'] ) ) {
			$out['minPluginVersion'] = '';
		}
		if ( isset( $manifest['requires'] ) && is_array( $manifest['requires'] ) ) {
			foreach ( (array) ( $manifest['requires']['elements'] ?? $manifest['requires'] ) as $el ) {
				if ( is_string( $el ) ) {
					$out['requires'][] = $el;
				}
			}
		}
		return $out;
	}

	/**
	 * Read a ZIP package from a file path.
	 *
	 * @param string $path Uploaded file path.
	 * @return array{package: array<string, mixed>|null, report: ValidationReport}
	 */
	public static function from_zip( string $path ): array {
		$report = new ValidationReport();
		$fail   = static fn() => array(
			'package' => null,
			'report'  => $report,
		);
		if ( ! class_exists( \ZipArchive::class ) ) {
			$report->error( '$', 'The PHP zip extension is required to import ZIP packages. Paste or upload template JSON instead.' );
			return $fail();
		}
		if ( ! is_file( $path ) || filesize( $path ) > self::MAX_ZIP_BYTES ) {
			$report->error( '$', 'The ZIP file is missing or larger than 20 MB.' );
			return $fail();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh    = fopen( $path, 'rb' );
		$magic = $fh ? (string) fread( $fh, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( "PK\x03\x04" !== $magic ) {
			$report->error( '$', 'This file is not a ZIP archive.' );
			return $fail();
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS ) ) {
			$report->error( '$', 'The ZIP archive is damaged or could not be opened.' );
			return $fail();
		}
		if ( $zip->numFiles > self::MAX_ENTRIES ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP property.
			$zip->close();
			$report->error( '$', 'The ZIP contains more than ' . self::MAX_ENTRIES . ' files.' );
			return $fail();
		}

		$total = 0;
		$files = array();
		$json  = array();
		$root  = self::common_root( $zip );
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP property.
			$stat = $zip->statIndex( $i );
			if ( false === $stat ) {
				continue;
			}
			$raw_name = (string) $stat['name'];
			if ( str_ends_with( $raw_name, '/' ) ) {
				continue; // Directory entry.
			}
			if ( ! self::is_safe_entry_name( $raw_name ) ) {
				$report->error( '$.zip', 'Unsafe file path in archive: "' . self::printable( $raw_name ) . '". Absolute paths, ".." and backslashes are not allowed.' );
				continue;
			}
			if ( self::is_symlink( $zip, $i ) ) {
				$report->error( '$.zip', 'Symbolic links are not allowed: "' . self::printable( $raw_name ) . '".' );
				continue;
			}
			$name = '' !== $root ? substr( $raw_name, strlen( $root ) ) : $raw_name;
			if ( str_starts_with( basename( $name ), '.' ) || str_starts_with( $name, '__MACOSX/' ) ) {
				continue; // OS metadata files.
			}
			$size   = (int) $stat['size'];
			$csize  = max( 1, (int) $stat['comp_size'] );
			$total += $size;
			if ( $size > self::MAX_FILE_BYTES ) {
				$report->error( '$.zip', '"' . self::printable( $name ) . '" is larger than 10 MB.' );
				continue;
			}
			if ( $total > self::MAX_TOTAL_UNCOMPRESSED ) {
				$report->error( '$.zip', 'The archive expands to more than 50 MB.' );
				break;
			}
			if ( $size > 1048576 && $size / $csize > self::MAX_RATIO ) {
				$report->error( '$.zip', '"' . self::printable( $name ) . '" has a suspicious compression ratio (possible zip bomb).' );
				continue;
			}
			$kind = self::classify( $name );
			if ( null === $kind ) {
				$report->warning( '$.zip', 'Unsupported file "' . self::printable( $name ) . '" was not imported (allowed: manifest.json, template.json, documentation.txt/.md, thumbnail/preview images, assets/*.jpg|png|webp|gif|avif).' );
				continue;
			}
			// Read at most size+1 bytes and confirm the header did not lie.
			$bytes = $zip->getFromIndex( $i, $size + 1 );
			if ( false === $bytes || strlen( $bytes ) !== $size ) {
				$report->error( '$.zip', '"' . self::printable( $name ) . '" could not be read or its size header is wrong.' );
				continue;
			}
			if ( 'json' === $kind ) {
				if ( $size > self::MAX_JSON_BYTES ) {
					$report->error( '$.zip', '"' . $name . '" is larger than 2 MB.' );
					continue;
				}
				$json[ $name ] = $bytes;
			} elseif ( 'doc' === $kind ) {
				$files[ $name ] = $bytes;
			} else {
				$check = self::check_image( $name, $bytes );
				if ( '' !== $check ) {
					$report->error( '$.zip', $check );
					continue;
				}
				$files[ $name ] = $bytes;
			}
		}
		$zip->close();

		if ( ! isset( $json['template.json'] ) ) {
			$report->error( '$.zip', 'The ZIP must contain template.json at its root.' );
			return $fail();
		}
		$tpl = Json::decode( $json['template.json'] );
		if ( ! $tpl['ok'] ) {
			$report->error( 'template.json', 'Invalid JSON: ' . $tpl['error'] );
			return $fail();
		}
		$manifest = array();
		if ( isset( $json['manifest.json'] ) ) {
			$m = Json::decode( $json['manifest.json'] );
			if ( ! $m['ok'] || ! is_array( $m['data'] ) ) {
				$report->error( 'manifest.json', 'Invalid JSON: ' . $m['error'] );
				return $fail();
			}
			$manifest = $m['data'];
			if ( ( $manifest['format'] ?? self::FORMAT ) !== self::FORMAT ) {
				$report->error( 'manifest.json', 'Unknown package format. Expected "' . self::FORMAT . '".' );
			}
		} else {
			$report->warning( '$.zip', 'manifest.json is missing; a manifest was generated from template.json.' );
		}
		$report->pass( 'ZIP structure and file safety' );
		$data   = array(
			'format'        => self::FORMAT,
			'formatVersion' => is_string( $manifest['formatVersion'] ?? null ) ? $manifest['formatVersion'] : self::FORMAT_VERSION,
			'manifest'      => $manifest,
			'template'      => $tpl['data'],
		);
		$result = self::from_data( $data, $files, $report );
		if ( null !== $result['package'] ) {
			self::cross_check_assets( $result['package'], $report );
		}
		return $result;
	}

	/**
	 * Strip a single top-level folder that wraps all entries (common when zipping a folder).
	 *
	 * @param \ZipArchive $zip Archive.
	 */
	private static function common_root( \ZipArchive $zip ): string {
		$root = null;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP property.
			$name = (string) $zip->getNameIndex( $i );
			if ( str_starts_with( $name, '__MACOSX/' ) ) {
				continue;
			}
			$first = str_contains( $name, '/' ) ? substr( $name, 0, (int) strpos( $name, '/' ) + 1 ) : '';
			if ( '' === $first ) {
				return '';
			}
			if ( null === $root ) {
				$root = $first;
			} elseif ( $root !== $first ) {
				return '';
			}
		}
		return ( null !== $root && 'assets/' !== $root && preg_match( '#^[A-Za-z0-9._ -]{1,100}/$#', $root ) ) ? $root : '';
	}

	/**
	 * Is an archive entry name safe?
	 *
	 * @param string $name Entry name.
	 */
	public static function is_safe_entry_name( string $name ): bool {
		if ( '' === $name || strlen( $name ) > 255 ) {
			return false;
		}
		if ( str_contains( $name, "\0" ) || str_contains( $name, '\\' ) || str_starts_with( $name, '/' ) || preg_match( '#^[A-Za-z]:#', $name ) ) {
			return false;
		}
		foreach ( explode( '/', $name ) as $segment ) {
			if ( '..' === $segment || '.' === $segment ) {
				return false;
			}
		}
		return 1 !== preg_match( '/[\x00-\x1F\x7F]/', $name );
	}

	/**
	 * Detect symlink entries (Unix mode bits in external attributes).
	 *
	 * @param \ZipArchive $zip Archive.
	 * @param int         $index Index.
	 */
	private static function is_symlink( \ZipArchive $zip, int $index ): bool {
		$opsys = 0;
		$attr  = 0;
		if ( $zip->getExternalAttributesIndex( $index, $opsys, $attr ) && \ZipArchive::OPSYS_UNIX === $opsys ) {
			$mode = ( $attr >> 16 ) & 0xF000;
			return 0xA000 === $mode;
		}
		return false;
	}

	/**
	 * Classify a package path.
	 *
	 * @param string $name Path.
	 * @return string|null json|doc|meta-image|asset
	 */
	private static function classify( string $name ): ?string {
		if ( in_array( $name, array( 'manifest.json', 'template.json' ), true ) ) {
			return 'json';
		}
		if ( in_array( $name, array( 'documentation.txt', 'documentation.md', 'README.md', 'readme.txt' ), true ) ) {
			return 'doc';
		}
		if ( preg_match( '/^(' . implode( '|', self::META_FILES ) . ')\.(png|jpe?g|webp)$/i', $name ) ) {
			return 'meta-image';
		}
		if ( TemplateValidator::is_safe_asset_path( $name ) ) {
			return 'asset';
		}
		return null;
	}

	/**
	 * Verify that bytes are a real raster image of an allowed type.
	 *
	 * @param string $name File name.
	 * @param string $bytes Bytes.
	 * @return string Empty string when valid, otherwise the error.
	 */
	public static function check_image( string $name, string $bytes ): string {
		$finfo = new \finfo( FILEINFO_MIME_TYPE );
		$mime  = (string) $finfo->buffer( $bytes );
		$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! isset( self::IMAGE_MIMES[ $mime ] ) ) {
			return '"' . self::printable( $name ) . '" is not a supported image (detected ' . $mime . '). SVG and other formats are not accepted.';
		}
		if ( ! in_array( $ext, self::IMAGE_MIMES[ $mime ], true ) ) {
			return '"' . self::printable( $name ) . '" has extension .' . $ext . ' but contains ' . $mime . '.';
		}
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( 'image/avif' !== $mime && ( false === $info || $info[0] < 1 || $info[1] < 1 ) ) {
			return '"' . self::printable( $name ) . '" is not a readable image.';
		}
		if ( false !== $info && ( $info[0] > self::MAX_IMAGE_PIXELS || $info[1] > self::MAX_IMAGE_PIXELS ) ) {
			return '"' . self::printable( $name ) . '" exceeds ' . self::MAX_IMAGE_PIXELS . ' pixels in width or height.';
		}
		if ( preg_match( '/<\?php|<script/i', $bytes ) ) {
			return '"' . self::printable( $name ) . '" contains embedded code and was rejected.';
		}
		return '';
	}

	/**
	 * Ensure declared assets have files and files are declared.
	 *
	 * @param array<string, mixed> $package Package.
	 * @param ValidationReport     $report Report.
	 */
	private static function cross_check_assets( array $package, ValidationReport $report ): void {
		$declared = array();
		foreach ( (array) ( $package['template']['assets'] ?? array() ) as $asset ) {
			if ( is_array( $asset ) && isset( $asset['path'] ) && is_string( $asset['path'] ) ) {
				$declared[ $asset['path'] ] = true;
				if ( ! isset( $package['files'][ $asset['path'] ] ) && empty( $asset['url'] ) ) {
					$report->warning( '$.template.assets', 'Asset "' . self::printable( $asset['path'] ) . '" is declared but missing from the ZIP; images using it will be empty.' );
				}
			}
		}
		foreach ( array_keys( $package['files'] ) as $path ) {
			if ( str_starts_with( $path, 'assets/' ) && ! isset( $declared[ $path ] ) ) {
				$report->warning( '$.zip', 'File "' . self::printable( $path ) . '" is not declared in template.assets and will not be installed.' );
			}
		}
		$report->pass( 'Assets' );
	}

	/**
	 * Printable file name for messages.
	 *
	 * @param string $name Name.
	 */
	private static function printable( string $name ): string {
		return substr( (string) preg_replace( '/[^\x20-\x7E]/', '?', $name ), 0, 120 );
	}
}
