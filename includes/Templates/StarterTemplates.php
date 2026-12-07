<?php
/**
 * Bundled starter templates.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Templates;

use Advercio\StoryStudio\Support\Json;

/**
 * Installs the JSON starter templates shipped in templates/starter/.
 * Existing templates (same id) are never overwritten.
 */
final class StarterTemplates {

	/**
	 * Paths to bundled starter files.
	 *
	 * @return string[]
	 */
	public static function files(): array {
		$files = glob( dirname( __DIR__, 2 ) . '/templates/starter/*.json' );
		return false === $files ? array() : $files;
	}

	/**
	 * Install any starter template that is not yet present.
	 *
	 * @param TemplateService $service Service.
	 * @return array{installed: string[], skipped: string[], failed: array<string, string>}
	 */
	public static function install( TemplateService $service ): array {
		$out = array(
			'installed' => array(),
			'skipped'   => array(),
			'failed'    => array(),
		);
		foreach ( self::files() as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled file.
			$data = Json::decode( (string) file_get_contents( $file ) );
			if ( ! is_array( $data['data'] ) ) {
				$out['failed'][ basename( $file ) ] = $data['error'];
				continue;
			}
			$uid = (string) ( $data['data']['id'] ?? '' );
			if ( null !== $service->store()->find_by_uid( $uid ) ) {
				$out['skipped'][] = $uid;
				continue;
			}
			$result = $service->create( $data['data'], 'starter' );
			if ( $result['ok'] ) {
				$out['installed'][] = $uid;
			} else {
				$out['failed'][ $uid ] = wp_json_encode( $result['report']->issues( 'error' ) );
			}
		}
		return $out;
	}
}
