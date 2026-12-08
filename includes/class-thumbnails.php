<?php
/**
 * Local thumbnails: copies downloaded from YouTube and images uploaded by the site owner.
 *
 * Visitors never contact YouTube's image servers. The server downloads each
 * thumbnail once from a fixed host and serves it from the uploads folder.
 * Custom images live in the same folder as {ID}-custom.jpg.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Thumbnails {

	const DIR_NAME         = 'bgtube';
	const MAX_BYTES        = 1048576;
	const MAX_UPLOAD_BYTES = 5242880;

	const YOUTUBE_PATTERN = '/\A[A-Za-z0-9_-]{11}\.jpg\z/';
	const CUSTOM_PATTERN  = '/\A[A-Za-z0-9_-]{11}-custom\.jpg\z/';

	/**
	 * @var int
	 */
	private static $fetch_limit = 3;

	/**
	 * @var int
	 */
	private static $fetches = 0;

	/**
	 * @var bool
	 */
	private static $limit_hit = false;

	/**
	 * @var array|false|null
	 */
	private static $paths = null;

	/**
	 * Raise or lower the number of downloads allowed in this request.
	 * Background jobs use a higher number than page views.
	 *
	 * @param int $limit Maximum downloads.
	 */
	public static function set_fetch_limit( int $limit ): void {
		self::$fetch_limit = max( 0, $limit );
	}

	/**
	 * Whether a download was skipped because the limit was reached.
	 *
	 * @return bool
	 */
	public static function limit_reached(): bool {
		return self::$limit_hit;
	}

	/**
	 * Storage directory and URL, or false when uploads are unusable.
	 *
	 * @return array{dir:string,url:string}|false
	 */
	private static function paths() {
		if ( null !== self::$paths ) {
			return self::$paths;
		}

		self::$paths = false;

		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return false;
		}

		$dir = trailingslashit( $uploads['basedir'] ) . self::DIR_NAME . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		if ( ! is_file( $dir . 'index.php' ) && wp_is_writable( $dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}

		self::$paths = array(
			'dir' => $dir,
			'url' => trailingslashit( $uploads['baseurl'] ) . self::DIR_NAME . '/',
		);

		return self::$paths;
	}

	/**
	 * URL of the image the site owner uploaded for this video.
	 *
	 * @param string $video_id Validated video ID.
	 * @return string Empty string when there is none.
	 */
	public static function get_custom_url( $video_id ): string {
		if ( ! Video::is_valid_id( $video_id ) ) {
			return '';
		}

		$paths = self::paths();
		if ( ! $paths ) {
			return '';
		}

		$file = $paths['dir'] . $video_id . '-custom.jpg';
		if ( ! is_file( $file ) ) {
			return '';
		}

		// The version number makes browsers and CDNs pick up a replaced image.
		return $paths['url'] . $video_id . '-custom.jpg?v=' . (int) filemtime( $file );
	}

	/**
	 * Public URL of the downloaded YouTube thumbnail, downloading it first if needed.
	 *
	 * @param string $video_id Validated video ID.
	 * @param bool   $retry    Ignore the short back-off after a failed download.
	 * @return string Empty string when no local copy is available.
	 */
	public static function get_url( $video_id, bool $retry = false ): string {
		if ( ! Video::is_valid_id( $video_id ) ) {
			return '';
		}

		$paths = self::paths();
		if ( ! $paths ) {
			return '';
		}

		$file = $paths['dir'] . $video_id . '.jpg';
		if ( is_file( $file ) || self::fetch( $video_id, $file, $retry ) ) {
			return $paths['url'] . $video_id . '.jpg';
		}

		return '';
	}

	/**
	 * Download a thumbnail from YouTube's image host.
	 *
	 * The host is fixed and the ID is validated, so no user input shapes the URL.
	 *
	 * @param string $video_id Validated video ID.
	 * @param string $file     Destination path.
	 * @param bool   $retry    Ignore the back-off.
	 * @return bool
	 */
	private static function fetch( $video_id, $file, bool $retry ): bool {
		$paths = self::paths();
		if ( ! $paths || ! wp_is_writable( $paths['dir'] ) ) {
			return false;
		}

		$backoff_key = 'bgtube_nothumb_' . $video_id;
		if ( ! $retry && get_transient( $backoff_key ) ) {
			return false;
		}

		if ( self::$fetches >= self::$fetch_limit ) {
			self::$limit_hit = true;
			return false;
		}
		++self::$fetches;

		foreach ( array( 'maxresdefault', 'hqdefault' ) as $name ) {
			$response = wp_safe_remote_get(
				'https://i.ytimg.com/vi/' . $video_id . '/' . $name . '.jpg',
				array(
					'timeout'             => 4,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES,
				)
			);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$body   = wp_remote_retrieve_body( $response );
			$length = strlen( $body );
			if ( $length < 2048 || $length >= self::MAX_BYTES ) {
				continue;
			}

			$info = getimagesizefromstring( $body );
			if ( ! $info || IMAGETYPE_JPEG !== $info[2] || $info[0] < 320 ) {
				continue;
			}

			// Write to a temporary file first so a half-written image is never served.
			$tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $tmp, $body, LOCK_EX ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! rename( $tmp, $file ) ) {
				wp_delete_file( $tmp );
				continue;
			}

			self::set_permissions( $file );
			return true;
		}

		set_transient( $backoff_key, 1, 15 * MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * @param string $file File path.
	 */
	private static function set_permissions( $file ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.chmod_chmod
		chmod( $file, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
	}

	/**
	 * Store an uploaded image as the custom thumbnail for a video.
	 *
	 * The image is decoded and saved again as a JPEG, which removes metadata
	 * and anything that is not pixel data.
	 *
	 * @param string $video_id Validated video ID.
	 * @param array  $file     One entry of $_FILES.
	 * @return true|\WP_Error
	 */
	public static function save_custom( $video_id, array $file ) {
		$paths = self::paths();
		if ( ! Video::is_valid_id( $video_id ) || ! $paths || ! wp_is_writable( $paths['dir'] ) ) {
			return new \WP_Error( 'write', 'folder' );
		}

		if ( empty( $file['tmp_name'] ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new \WP_Error( 'no_file', 'no file' );
		}

		$tmp = (string) $file['tmp_name'];
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_uploaded_file( $tmp ) ) {
			return new \WP_Error( 'no_file', 'not an upload' );
		}

		$size = (int) filesize( $tmp );
		if ( $size < 1 || $size > self::MAX_UPLOAD_BYTES ) {
			return new \WP_Error( 'too_large', 'size' );
		}

		$info = getimagesize( $tmp );
		$ok   = array( IMAGETYPE_JPEG, IMAGETYPE_PNG, defined( 'IMAGETYPE_WEBP' ) ? IMAGETYPE_WEBP : -1 );
		if ( ! $info || ! in_array( $info[2], $ok, true ) || $info[0] < 200 || $info[1] < 100 || $info[0] * $info[1] > 40000000 ) {
			return new \WP_Error( 'bad_type', 'type' );
		}

		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new \WP_Error( 'no_editor', 'editor' );
		}

		if ( $info[0] > 1280 ) {
			$editor->resize( 1280, null );
		}
		$editor->set_quality( 85 );

		$work  = $paths['dir'] . 'tmp-' . wp_generate_password( 8, false ) . '.jpg';
		$saved = $editor->save( $work, 'image/jpeg' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return new \WP_Error( 'write', 'save' );
		}

		$final = $paths['dir'] . $video_id . '-custom.jpg';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! rename( $saved['path'], $final ) ) {
			wp_delete_file( $saved['path'] );
			return new \WP_Error( 'write', 'rename' );
		}

		self::set_permissions( $final );
		return true;
	}

	/**
	 * Remove the custom image of one video.
	 *
	 * @param string $video_id Validated video ID.
	 * @return bool
	 */
	public static function delete_custom( $video_id ): bool {
		$paths = self::paths();
		if ( ! Video::is_valid_id( $video_id ) || ! $paths ) {
			return false;
		}

		$file = $paths['dir'] . $video_id . '-custom.jpg';
		if ( ! is_file( $file ) ) {
			return false;
		}

		wp_delete_file( $file );
		return true;
	}

	/**
	 * Custom images for the settings page.
	 *
	 * @return array<int,array{id:string,url:string,bytes:int}>
	 */
	public static function list_custom(): array {
		$paths = self::paths();
		$items = array();
		if ( ! $paths ) {
			return $items;
		}

		foreach ( (array) glob( $paths['dir'] . '*-custom.jpg' ) as $file ) {
			$name = basename( $file );
			if ( 1 === preg_match( self::CUSTOM_PATTERN, $name ) ) {
				$id      = substr( $name, 0, 11 );
				$items[] = array(
					'id'    => $id,
					'url'   => self::get_custom_url( $id ),
					'bytes' => (int) filesize( $file ),
				);
			}
		}

		return $items;
	}

	/**
	 * Delete cached thumbnails.
	 *
	 * @param bool $include_custom Also delete images uploaded by the site owner.
	 * @return array{youtube:int,custom:int}
	 */
	public static function clear( bool $include_custom = false ): array {
		$result = array(
			'youtube' => 0,
			'custom'  => 0,
		);

		$paths = self::paths();
		if ( ! $paths ) {
			return $result;
		}

		foreach ( (array) glob( $paths['dir'] . '*.jpg' ) as $file ) {
			$name = basename( $file );
			if ( 1 === preg_match( self::YOUTUBE_PATTERN, $name ) ) {
				wp_delete_file( $file );
				delete_transient( 'bgtube_nothumb_' . substr( $name, 0, 11 ) );
				++$result['youtube'];
			} elseif ( $include_custom && 1 === preg_match( self::CUSTOM_PATTERN, $name ) ) {
				wp_delete_file( $file );
				++$result['custom'];
			}
		}

		return $result;
	}

	/**
	 * Cache status for the settings page.
	 *
	 * @return array{usable:bool,writable:bool,youtube:int,youtube_bytes:int,custom:int,custom_bytes:int}
	 */
	public static function status(): array {
		$status = array(
			'usable'        => false,
			'writable'      => false,
			'youtube'       => 0,
			'youtube_bytes' => 0,
			'custom'        => 0,
			'custom_bytes'  => 0,
		);

		$paths = self::paths();
		if ( ! $paths ) {
			return $status;
		}

		$status['usable']   = true;
		$status['writable'] = wp_is_writable( $paths['dir'] );

		foreach ( (array) glob( $paths['dir'] . '*.jpg' ) as $file ) {
			$name = basename( $file );
			if ( 1 === preg_match( self::YOUTUBE_PATTERN, $name ) ) {
				++$status['youtube'];
				$status['youtube_bytes'] += (int) filesize( $file );
			} elseif ( 1 === preg_match( self::CUSTOM_PATTERN, $name ) ) {
				++$status['custom'];
				$status['custom_bytes'] += (int) filesize( $file );
			}
		}

		return $status;
	}
}
