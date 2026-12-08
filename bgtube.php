<?php
/**
 * Plugin Name:       BGTube
 * Plugin URI:        https://bloggyaani.com/speed-up-wordpress-site/
 * Description:       Click-to-load YouTube embeds with locally hosted thumbnails. Use the [bgtube] shortcode or the BGTube block.
 * Version:           3.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Shaikh Masood Alam
 * Author URI:        https://bloggyaani.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bgtube
 *
 * @package BGTube
 */

defined( 'ABSPATH' ) || exit;

define( 'BGTUBE_VERSION', '3.0.0' );
define( 'BGTUBE_FILE', __FILE__ );
define( 'BGTUBE_PATH', plugin_dir_path( __FILE__ ) );
define( 'BGTUBE_URL', plugin_dir_url( __FILE__ ) );

require_once BGTUBE_PATH . 'includes/class-video.php';
require_once BGTUBE_PATH . 'includes/class-options.php';
require_once BGTUBE_PATH . 'includes/class-thumbnails.php';
require_once BGTUBE_PATH . 'includes/class-schema.php';
require_once BGTUBE_PATH . 'includes/class-renderer.php';
require_once BGTUBE_PATH . 'includes/class-plugin.php';

if ( is_admin() ) {
	require_once BGTUBE_PATH . 'includes/class-admin.php';
	\BGTube\Admin::init();
}

\BGTube\Plugin::init();
register_deactivation_hook( __FILE__, array( '\\BGTube\\Plugin', 'deactivate' ) );

/**
 * Backward-compatible wrapper from earlier versions.
 *
 * @param string $video_id YouTube video ID.
 * @return bool
 */
function bgtube_is_valid_video_id( $video_id ) {
	return \BGTube\Video::is_valid_id( $video_id );
}

/**
 * Backward-compatible wrapper from earlier versions.
 *
 * @param array $attributes Embed attributes (videoId, title).
 * @return string
 */
function bgtube_render_embed( $attributes ) {
	$attributes = is_array( $attributes ) ? $attributes : array();

	return \BGTube\Renderer::render(
		array(
			'video' => isset( $attributes['videoId'] ) ? $attributes['videoId'] : '',
			'title' => isset( $attributes['title'] ) ? $attributes['title'] : '',
		)
	);
}
