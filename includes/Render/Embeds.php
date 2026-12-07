<?php
/**
 * Embed URL allow-list.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio\Render;

/**
 * Converts user-supplied media URLs into safe embed URLs from a fixed list of
 * providers. Anything else is rendered as a plain link.
 */
final class Embeds {

	/**
	 * Resolve a video URL.
	 *
	 * @param string $url URL.
	 * @return array{kind: string, src: string}|null kind is iframe|video.
	 */
	public static function video( string $url ): ?array {
		if ( preg_match( '#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#', $url, $m ) ) {
			return array(
				'kind' => 'iframe',
				'src'  => 'https://www.youtube-nocookie.com/embed/' . $m[1],
			);
		}
		if ( preg_match( '#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})#', $url, $m ) ) {
			return array(
				'kind' => 'iframe',
				'src'  => 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1',
			);
		}
		if ( preg_match( '#^https?://[^?\#]+\.(?:mp4|webm|ogv|m4v)(?:\?[^\#]*)?$#i', $url ) ) {
			return array(
				'kind' => 'video',
				'src'  => $url,
			);
		}
		return null;
	}

	/**
	 * Resolve an audio URL.
	 *
	 * @param string $url URL.
	 * @return array{kind: string, src: string}|null
	 */
	public static function audio( string $url ): ?array {
		if ( preg_match( '#^https?://[^?\#]+\.(?:mp3|m4a|ogg|oga|wav|aac)(?:\?[^\#]*)?$#i', $url ) ) {
			return array(
				'kind' => 'audio',
				'src'  => $url,
			);
		}
		if ( preg_match( '#^https://(?:www\.)?soundcloud\.com/[A-Za-z0-9_/-]+$#', $url ) ) {
			return array(
				'kind' => 'iframe',
				'src'  => 'https://w.soundcloud.com/player/?url=' . rawurlencode( $url ),
			);
		}
		return null;
	}

	/**
	 * Resolve a map URL.
	 *
	 * @param string $url URL.
	 * @return array{kind: string, src: string}|null
	 */
	public static function map( string $url ): ?array {
		if ( preg_match( '#^https://(?:www\.)?google\.[a-z.]{2,8}/maps/embed\?[A-Za-z0-9!%._~:=&;,+*-]+$#', $url ) ) {
			return array(
				'kind' => 'iframe',
				'src'  => $url,
			);
		}
		if ( preg_match( '#^https://(?:www\.)?openstreetmap\.org/export/embed\.html\?[A-Za-z0-9%._~=&,;+-]+$#', $url ) ) {
			return array(
				'kind' => 'iframe',
				'src'  => $url,
			);
		}
		return null;
	}
}
