<?php
/**
 * Plugin bootstrap: hooks, assets, shortcode, block.
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_shortcode_and_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_early' ), 20 );
		add_filter( 'embed_oembed_html', array( __CLASS__, 'filter_oembed' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'prefetch_thumbnails' ), 20, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( BGTUBE_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'init', array( __CLASS__, 'schedule_refresh' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron_refresh' ) );
		Schema::init();
	}

	const CRON_HOOK = 'bgtube_refresh_thumbnails';

	/**
	 * Make sure the daily check is scheduled.
	 */
	public static function schedule_refresh(): void {
		if ( ! wp_installing() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Background check: download missing thumbnails and video details for every
	 * video used on the site. Runs daily, and shortly after the cache is cleared.
	 */
	public static function cron_refresh(): void {
		$local  = 'local' === Options::get( 'thumbnail_source' );
		$schema = (bool) Options::get( 'schema_enabled' );
		if ( ! $local && ! $schema ) {
			return;
		}

		Thumbnails::set_fetch_limit( 20 );
		Schema::set_fetch_limit( 20 );

		foreach ( self::find_site_video_ids() as $id ) {
			if ( $local && '' === Thumbnails::get_custom_url( $id ) ) {
				Thumbnails::get_url( $id );
			}
			if ( $schema ) {
				Schema::get_meta( $id );
			}
		}

		// More work is waiting than one run allows, so continue in a few minutes.
		if ( Thumbnails::limit_reached() || Schema::limit_reached() ) {
			// WordPress ignores a duplicate one-off event scheduled within ten minutes.
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/**
	 * Schedule a one-off check soon, used after the cache is cleared.
	 */
	public static function schedule_soon(): void {
		wp_schedule_single_event( time() + 30, self::CRON_HOOK );
	}

	/**
	 * @return string[] Video IDs found in published content.
	 */
	private static function find_site_video_ids(): array {
		$searches = array( 'bgtube' );
		if ( Options::get( 'replace_oembed' ) ) {
			$searches[] = 'youtu';
		}

		$ids = array();
		foreach ( $searches as $term ) {
			$query = new \WP_Query(
				array(
					'post_type'              => 'any',
					'post_status'            => 'publish',
					's'                      => $term,
					'posts_per_page'         => 200,
					'orderby'                => 'modified',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
				)
			);

			foreach ( $query->posts as $post ) {
				$ids = array_merge( $ids, self::collect_video_ids( (string) $post->post_content ) );
			}
		}

		return array_values( array_unique( $ids ) );
	}

	public static function register_shortcode_and_block(): void {
		add_shortcode( 'bgtube', array( __CLASS__, 'shortcode' ) );

		register_block_type(
			BGTUBE_PATH . 'blocks/bgtube',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Register assets. Safe to call more than once.
	 */
	public static function register_assets(): void {
		if ( ! wp_style_is( 'bgtube', 'registered' ) ) {
			wp_register_style( 'bgtube', BGTUBE_URL . 'css/bgtube.css', array(), BGTUBE_VERSION );
		}

		if ( ! wp_script_is( 'bgtube', 'registered' ) ) {
			wp_register_script(
				'bgtube',
				BGTUBE_URL . 'js/bgtube.js',
				array(),
				BGTUBE_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Load assets only when an embed is rendered.
	 */
	public static function enqueue_assets(): void {
		self::register_assets();
		wp_enqueue_style( 'bgtube' );
		wp_enqueue_script( 'bgtube' );
	}

	/**
	 * Enqueue the stylesheet in the head on single posts that contain an embed,
	 * so the player area never jumps while the page loads.
	 */
	public static function maybe_enqueue_early(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( ! $post || '' === $post->post_content ) {
			return;
		}

		$found = has_shortcode( $post->post_content, 'bgtube' ) || has_block( 'bgtube/youtube', $post );
		if ( ! $found && Options::get( 'replace_oembed' ) ) {
			$found = 1 === preg_match( '~youtu(?:\.be|be\.com)~i', $post->post_content );
		}

		if ( $found ) {
			self::enqueue_assets();
		}
	}

	/**
	 * [bgtube v="VIDEO_ID" title="Title"] with optional start, ratio and url.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'v'     => null,
				'url'   => '',
				'title' => '',
				'start' => '',
				'ratio' => '',
				'image' => 0,
			),
			(array) $atts,
			'bgtube'
		);

		if ( '' !== trim( (string) $atts['url'] ) ) {
			$video = $atts['url'];
		} elseif ( null === $atts['v'] ) {
			$video = Options::get( 'default_video' );
		} else {
			$video = $atts['v'];
		}

		return Renderer::render(
			array(
				'video' => $video,
				'title' => $atts['title'],
				'start' => $atts['start'],
				'ratio' => $atts['ratio'],
				'image' => $atts['image'],
			)
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();

		return Renderer::render(
			array(
				'video' => isset( $attributes['videoId'] ) ? $attributes['videoId'] : '',
				'title' => isset( $attributes['title'] ) ? $attributes['title'] : '',
				'start' => isset( $attributes['start'] ) ? $attributes['start'] : '',
				'ratio' => isset( $attributes['ratio'] ) ? $attributes['ratio'] : '',
				'image' => isset( $attributes['imageId'] ) ? $attributes['imageId'] : 0,
			),
			true
		);
	}

	/**
	 * Optionally replace WordPress's own YouTube embeds.
	 *
	 * @param mixed  $html Embed HTML.
	 * @param string $url  Embedded URL.
	 * @return mixed
	 */
	public static function filter_oembed( $html, $url ) {
		if ( ! Options::get( 'replace_oembed' ) || ! is_string( $url ) ) {
			return $html;
		}

		// Playlists keep the default embed.
		if ( false !== strpos( $url, 'list=' ) ) {
			return $html;
		}

		$id = Video::extract_id( $url );
		if ( '' === $id ) {
			return $html;
		}

		return Renderer::render( array( 'video' => $url ) );
	}

	/**
	 * Download thumbnails when a post is saved so the first visitor never waits.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function prefetch_thumbnails( $post_id, $post ): void {
		$local  = 'local' === Options::get( 'thumbnail_source' );
		$schema = (bool) Options::get( 'schema_enabled' );

		if ( ( ! $local && ! $schema ) || ! $post instanceof \WP_Post ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return;
		}

		foreach ( array_slice( self::collect_video_ids( $post->post_content ), 0, 5 ) as $id ) {
			if ( $local && '' === Thumbnails::get_custom_url( $id ) ) {
				Thumbnails::get_url( $id, true );
			}
			if ( $schema ) {
				Schema::get_meta( $id, true );
			}
		}
	}

	/**
	 * @param string $content Post content.
	 * @return string[] Unique video IDs used by shortcodes and blocks.
	 */
	public static function collect_video_ids( string $content ): array {
		$ids = array();

		if ( has_shortcode( $content, 'bgtube' ) ) {
			preg_match_all( '/' . get_shortcode_regex( array( 'bgtube' ) ) . '/', $content, $matches, PREG_SET_ORDER );
			foreach ( $matches as $match ) {
				$atts = shortcode_parse_atts( $match[3] );
				if ( is_array( $atts ) && ! empty( $atts['url'] ) ) {
					$ids[] = Video::extract_id( $atts['url'] );
				} elseif ( is_array( $atts ) && isset( $atts['v'] ) ) {
					$ids[] = Video::extract_id( $atts['v'] );
				} else {
					$ids[] = Video::extract_id( Options::get( 'default_video' ) );
				}
			}
		}

		if ( has_block( 'bgtube/youtube', $content ) ) {
			self::collect_from_blocks( parse_blocks( $content ), $ids );
		}

		if ( Options::get( 'replace_oembed' ) && preg_match_all( '~https?://(?:www\.|m\.)?(?:youtube\.com/watch\?[^\s<"\']+|youtu\.be/[A-Za-z0-9_-]{11})~i', $content, $urls ) ) {
			foreach ( $urls[0] as $url ) {
				if ( false === strpos( $url, 'list=' ) ) {
					$ids[] = Video::extract_id( $url );
				}
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $ids    Collected IDs (by reference).
	 */
	private static function collect_from_blocks( array $blocks, array &$ids ): void {
		foreach ( $blocks as $block ) {
			if ( 'bgtube/youtube' === $block['blockName'] && ! empty( $block['attrs']['videoId'] ) ) {
				$ids[] = Video::extract_id( $block['attrs']['videoId'] );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_from_blocks( $block['innerBlocks'], $ids );
			}
		}
	}

	/**
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=bgtube' ) ) . '">' . esc_html__( 'Settings', 'bgtube' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}
}
