<?php
/**
 * Plugin settings storage.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Options {

	const KEY = 'bgtube_options';

	/**
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'thumbnail_source' => 'local', // local, youtube or none.
			'privacy_mode'     => 1,       // Use youtube-nocookie.com.
			'limit_related'    => 1,       // Send rel=0.
			'default_ratio'    => '16:9',
			'default_video'    => Video::DEFAULT_ID,
			'replace_oembed'   => 0,
			'schema_enabled'   => 1,       // Output VideoObject structured data.
			'youtube_api_key'  => '',      // Optional, adds description, upload date and duration.
		);
	}

	/**
	 * @return array
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::KEY, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * @param string $key Option key.
	 * @return mixed Null for unknown keys.
	 */
	public static function get( string $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Settings API sanitize callback. Whitelists every value.
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$source = isset( $input['thumbnail_source'] ) ? (string) $input['thumbnail_source'] : '';
		if ( in_array( $source, array( 'local', 'youtube', 'none' ), true ) ) {
			$out['thumbnail_source'] = $source;
		}

		$out['privacy_mode']   = empty( $input['privacy_mode'] ) ? 0 : 1;
		$out['limit_related']  = empty( $input['limit_related'] ) ? 0 : 1;
		$out['replace_oembed'] = empty( $input['replace_oembed'] ) ? 0 : 1;

		$ratio = Video::normalize_ratio( isset( $input['default_ratio'] ) ? $input['default_ratio'] : '' );
		if ( '' !== $ratio ) {
			$out['default_ratio'] = $ratio;
		}

		$raw_video = isset( $input['default_video'] ) ? trim( (string) $input['default_video'] ) : '';
		$video_id  = Video::extract_id( $raw_video );
		if ( '' !== $raw_video && '' === $video_id ) {
			add_settings_error( self::KEY, 'bgtube_bad_default', __( 'The default video was not a valid YouTube ID or URL, so it was cleared.', 'bgtube' ), 'warning' );
		}
		$out['default_video'] = $video_id;

		$out['schema_enabled'] = empty( $input['schema_enabled'] ) ? 0 : 1;

		// Keep the stored API key unless a new valid one is entered or removal is ticked.
		$stored = get_option( self::KEY, array() );
		$kept   = ( is_array( $stored ) && isset( $stored['youtube_api_key'] ) ) ? (string) $stored['youtube_api_key'] : '';
		$new    = isset( $input['youtube_api_key'] ) ? trim( (string) $input['youtube_api_key'] ) : '';

		if ( ! empty( $input['remove_api_key'] ) ) {
			$out['youtube_api_key'] = '';
		} elseif ( '' !== $new ) {
			if ( 1 === preg_match( '/\A[A-Za-z0-9_-]{20,80}\z/', $new ) ) {
				$out['youtube_api_key'] = $new;
			} else {
				$out['youtube_api_key'] = $kept;
				add_settings_error( self::KEY, 'bgtube_bad_key', __( 'That does not look like a YouTube API key, so the previous value was kept.', 'bgtube' ), 'warning' );
			}
		} else {
			$out['youtube_api_key'] = $kept;
		}

		self::$cache = null;
		return $out;
	}
}
