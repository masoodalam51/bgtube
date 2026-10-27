<?php
/**
 * Plugin Name:       BGTube
 * Plugin URI:        https://bloggyaani.com/speed-up-wordpress-site/
 * Description:       Privacy-enhanced, click-to-load YouTube embeds with a Gutenberg block and shortcode support.
 * Version:           2.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Shaikh Masood Alam
 * Author URI:        https://bloggyaani.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bgtube
 */

defined( 'ABSPATH' ) || exit;

define( 'BGTUBE_VERSION', '2.2.0' );
define( 'BGTUBE_FILE', __FILE__ );
define( 'BGTUBE_PATH', plugin_dir_path( __FILE__ ) );
define( 'BGTUBE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Register frontend assets. Enqueue only when a BGTube embed is rendered.
 *
 * @return void
 */
function bgtube_register_assets() {
	wp_register_style(
		'bgtube',
		BGTUBE_URL . 'css/bgtube.css',
		array(),
		BGTUBE_VERSION
	);

	wp_register_script(
		'bgtube',
		BGTUBE_URL . 'js/bgtube.js',
		array(),
		BGTUBE_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'bgtube_register_assets' );

/**
 * Validate a YouTube video ID.
 *
 * @param string $video_id YouTube video ID.
 * @return bool
 */
function bgtube_is_valid_video_id( $video_id ) {
	return is_string( $video_id ) && 1 === preg_match( '/\A[a-zA-Z0-9_-]{11}\z/', $video_id );
}

/**
 * Render the shared embed markup used by the shortcode and block.
 *
 * @param array $attributes Embed attributes.
 * @return string
 */
function bgtube_render_embed( $attributes ) {
	$video_id = isset( $attributes['videoId'] ) ? sanitize_text_field( $attributes['videoId'] ) : '';
	if ( ! bgtube_is_valid_video_id( $video_id ) ) {
		return '';
	}

	if ( ! is_admin() ) {
		wp_enqueue_style( 'bgtube' );
		wp_enqueue_script( 'bgtube' );
	}

	$title = isset( $attributes['title'] ) ? sanitize_text_field( $attributes['title'] ) : '';
	if ( '' === $title ) {
		$title = __( 'YouTube video', 'bgtube' );
	}

	return sprintf(
		'<div class="bgtube-player youtube-player" data-video-id="%1$s" data-id="%1$s" data-video-title="%2$s">
			<a class="bgtube-fallback" href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a>
		</div>',
		esc_attr( $video_id ),
		esc_attr( $title ),
		esc_url( 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id ) ),
		esc_html__( 'Watch this video on YouTube', 'bgtube' )
	);
}

/**
 * Backward-compatible [bgtube v="VIDEO_ID"] shortcode.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function bgtube_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'v'     => 'aqz-KE-bpKQ',
			'title' => __( 'YouTube video', 'bgtube' ),
		),
		(array) $atts,
		'bgtube'
	);

	return bgtube_render_embed(
		array(
			'videoId' => $atts['v'],
			'title'   => $atts['title'],
		)
	);
}
add_shortcode( 'bgtube', 'bgtube_shortcode' );

/**
 * Register the dynamic Gutenberg block.
 *
 * @return void
 */
function bgtube_register_block() {
	register_block_type(
		BGTUBE_PATH . 'blocks/bgtube',
		array(
			'render_callback' => 'bgtube_render_embed',
		)
	);
}
add_action( 'init', 'bgtube_register_block' );
