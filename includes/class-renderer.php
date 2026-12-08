<?php
/**
 * Embed markup shared by the shortcode, the block and oEmbed replacement.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Renderer {

	/**
	 * Build the embed HTML.
	 *
	 * @param array $args     video (ID or URL), title, start, ratio.
	 * @param bool  $is_block True when called from the block render callback.
	 * @return string
	 */
	public static function render( array $args, bool $is_block = false ): string {
		$args = wp_parse_args(
			$args,
			array(
				'video' => '',
				'title' => '',
				'start' => '',
				'ratio' => '',
				'image' => 0,
			)
		);

		$parsed = Video::parse( $args['video'] );
		$id     = $parsed['id'];
		if ( '' === $id ) {
			return self::editor_notice();
		}

		$explicit = trim( sanitize_text_field( (string) $args['title'] ) );
		$schema   = (bool) Options::get( 'schema_enabled' ) && ! is_feed();
		$meta     = $schema ? Schema::get_meta( $id ) : array();

		if ( '' !== $explicit ) {
			$title = $explicit;
		} elseif ( ! empty( $meta['title'] ) ) {
			$title = $meta['title'];
		} else {
			$title = __( 'YouTube video', 'bgtube' );
		}

		$start = Video::parse_time( $args['start'] );
		if ( 0 === $start ) {
			$start = $parsed['start'];
		}

		$watch_url = 'https://www.youtube.com/watch?v=' . $id . ( $start > 0 ? '&t=' . $start . 's' : '' );

		// Feeds cannot run JavaScript, so give them a plain link.
		if ( is_feed() ) {
			return '<p><a href="' . esc_url( $watch_url ) . '">' . esc_html( $title ) . '</a></p>';
		}

		Plugin::enqueue_assets();

		$ratio = Video::normalize_ratio( $args['ratio'] );
		if ( '' === $ratio ) {
			$ratio = Video::normalize_ratio( Options::get( 'default_ratio' ) );
		}
		if ( '' === $ratio ) {
			$ratio = '16:9';
		}

		// Order of preference: Media Library image on this embed, image uploaded
		// for this video on the settings page, then the YouTube thumbnail.
		$source   = Options::get( 'thumbnail_source' );
		$thumb    = '';
		$image_id = absint( $args['image'] );
		if ( $image_id && wp_attachment_is_image( $image_id ) ) {
			$thumb = (string) wp_get_attachment_image_url( $image_id, 'large' );
		}
		if ( '' === $thumb ) {
			$thumb = Thumbnails::get_custom_url( $id );
		}
		if ( '' === $thumb ) {
			if ( 'local' === $source ) {
				$thumb = Thumbnails::get_url( $id );
			} elseif ( 'youtube' === $source ) {
				$thumb = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
			}
		}

		/**
		 * Filters the thumbnail URL. Return an empty string for no thumbnail.
		 *
		 * @param string $thumb  Thumbnail URL.
		 * @param string $id     Video ID.
		 * @param string $source Thumbnail source setting.
		 */
		$thumb = (string) apply_filters( 'bgtube_thumbnail_url', $thumb, $id, $source );

		if ( $schema ) {
			Schema::queue( $id, $explicit, $meta, $thumb );
		}

		/**
		 * Filters the loading attribute of the thumbnail. Use "eager" for a video at the top of the page.
		 *
		 * @param string $loading lazy or eager.
		 * @param string $id      Video ID.
		 */
		$loading = apply_filters( 'bgtube_thumbnail_loading', 'lazy', $id );
		$loading = 'eager' === $loading ? 'eager' : 'lazy';

		$attributes = array(
			'class'              => 'bgtube-player bgtube-ratio-' . str_replace( ':', '-', $ratio ) . ( '' === $thumb ? ' bgtube-no-thumb' : '' ),
			'data-video-id'      => $id,
			'data-video-title'   => $title,
			'data-nocookie'      => Options::get( 'privacy_mode' ) ? '1' : '0',
			'data-limit-related' => Options::get( 'limit_related' ) ? '1' : '0',
		);
		if ( $start > 0 ) {
			$attributes['data-start'] = (string) $start;
		}

		if ( $is_block && function_exists( 'get_block_wrapper_attributes' ) ) {
			$wrapper = get_block_wrapper_attributes( $attributes );
		} else {
			$wrapper = self::attributes_to_string( $attributes );
		}

		if ( '' !== $thumb ) {
			$inner = '<img class="bgtube-thumbnail" src="' . esc_url( $thumb ) . '" alt="" width="480" height="360" loading="' . esc_attr( $loading ) . '" decoding="async">';
		} else {
			$inner = '<span class="bgtube-title">' . esc_html( $title ) . '</span>';
		}
		$inner .= '<span class="bgtube-play-icon" aria-hidden="true"></span>';

		/* translators: %s: video title. */
		$label = sprintf( __( 'Play video: %s', 'bgtube' ), $title );

		return '<div ' . $wrapper . '><a class="bgtube-trigger" href="' . esc_url( $watch_url ) . '" aria-label="' . esc_attr( $label ) . '">' . $inner . '</a></div>';
	}

	/**
	 * @param array $attributes Attribute name => value.
	 * @return string
	 */
	private static function attributes_to_string( array $attributes ): string {
		$pairs = array();
		foreach ( $attributes as $name => $value ) {
			$pairs[] = sanitize_key( $name ) . '="' . esc_attr( $value ) . '"';
		}
		return implode( ' ', $pairs );
	}

	/**
	 * Visible only to people who can edit posts, so mistakes are easy to spot.
	 *
	 * @return string
	 */
	private static function editor_notice(): string {
		if ( ! current_user_can( 'edit_posts' ) || is_feed() ) {
			return '';
		}

		Plugin::enqueue_assets();

		return '<p class="bgtube-notice">' . esc_html__( 'BGTube: the video ID or URL is missing or not valid.', 'bgtube' ) . '</p>';
	}
}
