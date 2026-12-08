<?php
/**
 * Video ID, URL and time parsing.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Video {

	const DEFAULT_ID = 'aqz-KE-bpKQ';

	/**
	 * Whether a value is a well-formed YouTube video ID.
	 *
	 * @param mixed $value Value to test.
	 * @return bool
	 */
	public static function is_valid_id( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{11}\z/', $value );
	}

	/**
	 * Accepts a bare ID or a YouTube URL (watch, youtu.be, embed, shorts, live).
	 *
	 * @param mixed $input ID or URL.
	 * @return array{id:string,start:int}
	 */
	public static function parse( $input ): array {
		$result = array(
			'id'    => '',
			'start' => 0,
		);

		if ( ! is_string( $input ) ) {
			return $result;
		}

		$input = trim( html_entity_decode( $input, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $input || strlen( $input ) > 500 ) {
			return $result;
		}

		if ( self::is_valid_id( $input ) ) {
			$result['id'] = $input;
			return $result;
		}

		if ( ! preg_match( '#^https?://#i', $input ) ) {
			$input = 'https://' . ltrim( $input, '/' );
		}

		$parts = wp_parse_url( $input );
		if ( empty( $parts['host'] ) ) {
			return $result;
		}

		$host     = preg_replace( '/^(www|m|music)\./', '', strtolower( $parts['host'] ) );
		$segments = explode( '/', isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '' );
		$query    = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
		}

		$candidate = '';
		if ( 'youtu.be' === $host ) {
			$candidate = $segments[0];
		} elseif ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com' ), true ) ) {
			if ( 'watch' === $segments[0] && isset( $query['v'] ) && is_string( $query['v'] ) ) {
				$candidate = $query['v'];
			} elseif ( isset( $segments[1] ) && in_array( $segments[0], array( 'embed', 'shorts', 'live', 'v' ), true ) ) {
				$candidate = $segments[1];
			}
		}

		if ( ! self::is_valid_id( $candidate ) ) {
			return $result;
		}

		$result['id'] = $candidate;
		foreach ( array( 't', 'start' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_string( $query[ $key ] ) ) {
				$result['start'] = self::parse_time( $query[ $key ] );
				if ( $result['start'] > 0 ) {
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * Convenience wrapper returning only the ID.
	 *
	 * @param mixed $input ID or URL.
	 * @return string Empty string when invalid.
	 */
	public static function extract_id( $input ): string {
		$parsed = self::parse( $input );
		return $parsed['id'];
	}

	/**
	 * Convert 90, 1:30, 1m30s or 1h2m3s to seconds.
	 *
	 * @param mixed $value Time value.
	 * @return int Seconds, 0 when empty or invalid.
	 */
	public static function parse_time( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, min( $value, 360000 ) );
		}

		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value ) {
			return 0;
		}

		$seconds = 0;
		$m       = array();

		if ( ctype_digit( $value ) ) {
			$seconds = (int) $value;
		} elseif ( preg_match( '/\A(?:(\d+):)?(\d{1,2}):(\d{1,2})\z/', $value, $m ) ) {
			$seconds = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
		} elseif ( preg_match( '/\A(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?\z/', $value, $m ) ) {
			$seconds = ( isset( $m[1] ) ? (int) $m[1] : 0 ) * 3600
				+ ( isset( $m[2] ) ? (int) $m[2] : 0 ) * 60
				+ ( isset( $m[3] ) ? (int) $m[3] : 0 );
		}

		return max( 0, min( $seconds, 360000 ) );
	}

	/**
	 * Supported aspect ratios.
	 *
	 * @return array<string,string> Ratio => label.
	 */
	public static function ratios(): array {
		return array(
			'16:9' => __( '16:9 (widescreen)', 'bgtube' ),
			'4:3'  => __( '4:3', 'bgtube' ),
			'21:9' => __( '21:9 (ultrawide)', 'bgtube' ),
			'1:1'  => __( '1:1 (square)', 'bgtube' ),
			'9:16' => __( '9:16 (vertical)', 'bgtube' ),
		);
	}

	/**
	 * Normalise 16/9, 16x9 or 16:9 to a supported ratio.
	 *
	 * @param mixed $value Ratio.
	 * @return string Supported ratio or empty string.
	 */
	public static function normalize_ratio( $value ): string {
		$value = str_replace( array( '/', 'x', 'X', ' ' ), ':', (string) $value );
		return array_key_exists( $value, self::ratios() ) ? $value : '';
	}
}
