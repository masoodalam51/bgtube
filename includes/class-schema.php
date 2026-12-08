<?php
/**
 * VideoObject structured data (JSON-LD) for embedded videos.
 *
 * Video details come from YouTube's public oEmbed endpoint. With an optional
 * YouTube Data API key the description, upload date and duration are added.
 * Results are cached for 30 days, and requests run on the server only.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Schema {

	const CACHE_DAYS = 30;

	/**
	 * @var array<string,array>
	 */
	private static $items = array();

	/**
	 * @var int
	 */
	private static $fetch_limit = 2;

	/**
	 * @var int
	 */
	private static $fetches = 0;

	/**
	 * @var bool
	 */
	private static $limit_hit = false;

	public static function init(): void {
		add_action( 'wp_footer', array( __CLASS__, 'print_json_ld' ), 20 );
	}

	/**
	 * @param int $limit Maximum remote lookups in this request.
	 */
	public static function set_fetch_limit( int $limit ): void {
		self::$fetch_limit = max( 0, $limit );
	}

	/**
	 * @return bool
	 */
	public static function limit_reached(): bool {
		return self::$limit_hit;
	}

	/**
	 * Video details, from cache or a fresh lookup.
	 *
	 * @param string $video_id Validated video ID.
	 * @param bool   $retry    Ignore the back-off after a failed lookup.
	 * @return array{title?:string,author?:string,description?:string,upload_date?:string,duration?:string}
	 */
	public static function get_meta( $video_id, bool $retry = false ): array {
		if ( ! Video::is_valid_id( $video_id ) ) {
			return array();
		}

		$cached = get_transient( 'bgtube_meta_' . $video_id );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( ! $retry && get_transient( 'bgtube_nometa_' . $video_id ) ) {
			return array();
		}

		if ( self::$fetches >= self::$fetch_limit ) {
			self::$limit_hit = true;
			return array();
		}
		++self::$fetches;

		$meta = array();
		$key  = (string) Options::get( 'youtube_api_key' );
		if ( '' !== $key ) {
			$meta = self::fetch_from_api( $video_id, $key );
		}
		if ( empty( $meta['title'] ) ) {
			$meta = self::fetch_from_oembed( $video_id );
		}

		if ( empty( $meta['title'] ) ) {
			set_transient( 'bgtube_nometa_' . $video_id, 1, HOUR_IN_SECONDS );
			return array();
		}

		set_transient( 'bgtube_meta_' . $video_id, $meta, self::CACHE_DAYS * DAY_IN_SECONDS );
		return $meta;
	}

	/**
	 * @param string $url Request URL (fixed hosts only).
	 * @return array|null Decoded JSON or null.
	 */
	private static function request_json( string $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 3,
				'redirection'         => 0,
				'limit_response_size' => 262144,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * @param string $text   Raw text.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private static function clean( $text, int $length ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	/**
	 * @param string $video_id Validated video ID.
	 * @return array
	 */
	private static function fetch_from_oembed( $video_id ): array {
		$data = self::request_json(
			'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( 'https://www.youtube.com/watch?v=' . $video_id )
		);

		if ( ! $data || empty( $data['title'] ) || ! is_string( $data['title'] ) ) {
			return array();
		}

		return array(
			'title'  => self::clean( $data['title'], 200 ),
			'author' => isset( $data['author_name'] ) && is_string( $data['author_name'] ) ? self::clean( $data['author_name'], 120 ) : '',
		);
	}

	/**
	 * @param string $video_id Validated video ID.
	 * @param string $key      API key.
	 * @return array
	 */
	private static function fetch_from_api( $video_id, string $key ): array {
		$data = self::request_json(
			'https://www.googleapis.com/youtube/v3/videos?part=snippet%2CcontentDetails&id=' . $video_id . '&key=' . rawurlencode( $key )
		);

		if ( ! $data || empty( $data['items'][0]['snippet']['title'] ) ) {
			return array();
		}

		$snippet = $data['items'][0]['snippet'];
		$meta    = array(
			'title'       => self::clean( $snippet['title'], 200 ),
			'author'      => isset( $snippet['channelTitle'] ) ? self::clean( $snippet['channelTitle'], 120 ) : '',
			'description' => isset( $snippet['description'] ) ? self::clean( $snippet['description'], 500 ) : '',
		);

		if ( ! empty( $snippet['publishedAt'] ) && is_string( $snippet['publishedAt'] ) ) {
			$time = strtotime( $snippet['publishedAt'] );
			if ( $time ) {
				$meta['upload_date'] = gmdate( 'c', $time );
			}
		}

		if ( ! empty( $data['items'][0]['contentDetails']['duration'] ) ) {
			$duration = (string) $data['items'][0]['contentDetails']['duration'];
			if ( 1 === preg_match( '/\AP(?:\d+D)?(?:T(?:\d+H)?(?:\d+M)?(?:\d+S)?)?\z/', $duration ) && 'PT' !== $duration ) {
				$meta['duration'] = $duration;
			}
		}

		return $meta;
	}

	/**
	 * Queue a VideoObject for the page footer.
	 *
	 * @param string $video_id Validated video ID.
	 * @param string $explicit Title typed by the author, or empty.
	 * @param array  $meta     Details from get_meta().
	 * @param string $thumb    Thumbnail URL shown on the page, or empty.
	 */
	public static function queue( $video_id, string $explicit, array $meta, string $thumb ): void {
		if ( isset( self::$items[ $video_id ] ) ) {
			return;
		}

		$name = '' !== $explicit ? $explicit : ( isset( $meta['title'] ) ? $meta['title'] : '' );
		if ( '' === $name ) {
			return;
		}

		$date = isset( $meta['upload_date'] ) ? $meta['upload_date'] : '';
		if ( '' === $date ) {
			// Without an API key YouTube does not share the upload date, so use the page's publish date.
			$post = get_post();
			if ( $post ) {
				$date = (string) get_post_time( 'c', true, $post );
			}
		}
		if ( '' === $date ) {
			return;
		}

		if ( '' === $thumb ) {
			$thumb = 'https://i.ytimg.com/vi/' . $video_id . '/hqdefault.jpg';
		}

		$item = array(
			'@type'        => 'VideoObject',
			'name'         => $name,
			'description'  => ! empty( $meta['description'] ) ? $meta['description'] : $name,
			'thumbnailUrl' => array( $thumb ),
			'uploadDate'   => $date,
			'embedUrl'     => 'https://www.youtube.com/embed/' . $video_id,
		);

		if ( ! empty( $meta['duration'] ) ) {
			$item['duration'] = $meta['duration'];
		}

		/**
		 * Filters one VideoObject. Return false to leave it out, for example
		 * when an SEO plugin already outputs video data.
		 *
		 * @param array|false $item     VideoObject data.
		 * @param string      $video_id Video ID.
		 */
		$item = apply_filters( 'bgtube_schema_item', $item, $video_id );
		if ( is_array( $item ) ) {
			self::$items[ $video_id ] = $item;
		}
	}

	/**
	 * Print one JSON-LD block for all videos on the page.
	 */
	public static function print_json_ld(): void {
		if ( empty( self::$items ) || is_feed() ) {
			return;
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@graph'   => array_values( self::$items ),
		);

		// The HEX flags escape < > and & so the data cannot close the script tag.
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( $json ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<script type="application/ld+json">' . $json . "</script>\n";
		}
	}
}
