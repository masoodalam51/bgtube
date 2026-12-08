<?php
/**
 * Settings page (Settings > BGTube).
 *
 * @package BGTube
 */

namespace BGTube;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const SLUG = 'bgtube';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_bgtube_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
		add_action( 'admin_post_bgtube_upload_custom', array( __CLASS__, 'handle_upload_custom' ) );
		add_action( 'admin_post_bgtube_delete_custom', array( __CLASS__, 'handle_delete_custom' ) );
	}

	public static function add_menu(): void {
		add_options_page(
			__( 'BGTube', 'bgtube' ),
			__( 'BGTube', 'bgtube' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			'bgtube',
			Options::KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Options::class, 'sanitize' ),
				'default'           => Options::defaults(),
			)
		);
	}

	/**
	 * Permission check shared by every admin-post handler.
	 *
	 * @param string $nonce_action Nonce action.
	 */
	private static function authorize( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bgtube' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * @param array $args Query arguments for the settings page.
	 */
	private static function redirect( array $args ): void {
		$args['page'] = self::SLUG;
		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function handle_clear_cache(): void {
		self::authorize( 'bgtube_clear_cache' );

		$include_custom = isset( $_POST['scope'] ) && 'all' === sanitize_key( wp_unslash( $_POST['scope'] ) );

		// Deleting the owner's own images needs an explicit confirmation.
		if ( $include_custom && empty( $_POST['confirm_all'] ) ) {
			self::redirect( array( 'bgtube_notice' => 'confirm_needed' ) );
		}

		$result = Thumbnails::clear( $include_custom );

		// Fetch fresh copies soon instead of waiting for the next visit.
		if ( 'local' === Options::get( 'thumbnail_source' ) ) {
			Plugin::schedule_soon();
		}

		self::redirect(
			array(
				'bgtube_notice' => 'cleared',
				'yt'            => $result['youtube'],
				'own'           => $result['custom'],
			)
		);
	}

	public static function handle_upload_custom(): void {
		self::authorize( 'bgtube_upload_custom' );

		$video = isset( $_POST['video'] ) ? Video::extract_id( wp_unslash( $_POST['video'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $video ) {
			self::redirect( array( 'bgtube_notice' => 'bad_video' ) );
		}

		if ( empty( $_FILES['image'] ) || ! is_array( $_FILES['image'] ) ) {
			self::redirect( array( 'bgtube_notice' => 'err_no_file' ) );
		}

		$result = Thumbnails::save_custom( $video, $_FILES['image'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_wp_error( $result ) ) {
			self::redirect( array( 'bgtube_notice' => 'err_' . $result->get_error_code() ) );
		}

		self::redirect( array( 'bgtube_notice' => 'uploaded' ) );
	}

	public static function handle_delete_custom(): void {
		self::authorize( 'bgtube_delete_custom' );

		$video = isset( $_POST['video'] ) ? Video::extract_id( wp_unslash( $_POST['video'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $video ) {
			Thumbnails::delete_custom( $video );
			if ( 'local' === Options::get( 'thumbnail_source' ) ) {
				Plugin::schedule_soon();
			}
		}

		self::redirect( array( 'bgtube_notice' => 'removed' ) );
	}

	/**
	 * Fixed messages only. Nothing from the URL is printed except whole numbers.
	 *
	 * @return array{0:string,1:string}|null Class and text.
	 */
	private static function notice(): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['bgtube_notice'] ) ) {
			return null;
		}

		$code = sanitize_key( wp_unslash( $_GET['bgtube_notice'] ) );
		$yt   = isset( $_GET['yt'] ) ? absint( wp_unslash( $_GET['yt'] ) ) : 0;
		$own  = isset( $_GET['own'] ) ? absint( wp_unslash( $_GET['own'] ) ) : 0;
		// phpcs:enable

		$errors = array(
			'err_no_file'   => __( 'Choose an image file to upload.', 'bgtube' ),
			'err_too_large' => __( 'That image is larger than 5 MB.', 'bgtube' ),
			'err_bad_type'  => __( 'Use a JPEG, PNG or WebP image at least 200 by 100 pixels.', 'bgtube' ),
			'err_no_editor' => __( 'This server cannot process images (GD or Imagick is missing).', 'bgtube' ),
			'err_write'     => __( 'The image could not be saved. Check that the uploads folder is writable.', 'bgtube' ),
		);

		if ( isset( $errors[ $code ] ) ) {
			return array( 'notice-error', $errors[ $code ] );
		}

		switch ( $code ) {
			case 'cleared':
				/* translators: 1: number of YouTube thumbnails, 2: number of custom images. */
				$text = sprintf( __( 'Removed %1$d downloaded thumbnails and %2$d of your own images. Thumbnails for videos still on your site download again on the next visit or scheduled check.', 'bgtube' ), $yt, $own );
				return array( 'notice-success', $text );
			case 'confirm_needed':
				return array( 'notice-warning', __( 'Nothing was deleted. Tick the confirmation box to delete your own images as well.', 'bgtube' ) );
			case 'uploaded':
				return array( 'notice-success', __( 'Custom image saved.', 'bgtube' ) );
			case 'removed':
				return array( 'notice-success', __( 'Custom image removed. The YouTube thumbnail is used again.', 'bgtube' ) );
			case 'bad_video':
				return array( 'notice-error', __( 'Enter a valid YouTube video ID or URL.', 'bgtube' ) );
		}

		return null;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = Options::all();
		$status  = Thumbnails::status();
		$custom  = Thumbnails::list_custom();
		$name    = Options::KEY;
		$notice  = self::notice();
		$next    = wp_next_scheduled( Plugin::CRON_HOOK );
		$usable  = $status['usable'] && $status['writable'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'BGTube', 'bgtube' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice <?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'bgtube' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Thumbnails', 'bgtube' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[thumbnail_source]" value="local" <?php checked( $options['thumbnail_source'], 'local' ); ?>> <?php esc_html_e( 'Host a copy on this site (best for privacy and speed)', 'bgtube' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[thumbnail_source]" value="youtube" <?php checked( $options['thumbnail_source'], 'youtube' ); ?>> <?php esc_html_e( 'Load from YouTube (visitors contact YouTube when the page loads)', 'bgtube' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[thumbnail_source]" value="none" <?php checked( $options['thumbnail_source'], 'none' ); ?>> <?php esc_html_e( 'No thumbnail (dark box with the video title)', 'bgtube' ); ?></label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'This applies to videos without a custom image. If the uploads folder cannot be written, the embed shows the dark box instead of contacting YouTube.', 'bgtube' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Player', 'bgtube' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[privacy_mode]" value="1" <?php checked( $options['privacy_mode'], 1 ); ?>> <?php esc_html_e( 'Use youtube-nocookie.com (privacy-enhanced mode)', 'bgtube' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[limit_related]" value="1" <?php checked( $options['limit_related'], 1 ); ?>> <?php esc_html_e( 'Show related videos from the same channel only', 'bgtube' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bgtube-default-ratio"><?php esc_html_e( 'Default aspect ratio', 'bgtube' ); ?></label></th>
						<td>
							<select id="bgtube-default-ratio" name="<?php echo esc_attr( $name ); ?>[default_ratio]">
								<?php foreach ( Video::ratios() as $ratio => $label ) : ?>
									<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $options['default_ratio'], $ratio ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bgtube-default-video"><?php esc_html_e( 'Default video', 'bgtube' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="bgtube-default-video" name="<?php echo esc_attr( $name ); ?>[default_video]" value="<?php echo esc_attr( $options['default_video'] ); ?>" autocomplete="off">
							<p class="description"><?php esc_html_e( 'Shown by [bgtube] when it has no v attribute. Leave empty to show nothing.', 'bgtube' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WordPress YouTube links', 'bgtube' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[replace_oembed]" value="1" <?php checked( $options['replace_oembed'], 1 ); ?>> <?php esc_html_e( 'Use BGTube for YouTube links pasted into posts', 'bgtube' ); ?></label>
							<p class="description"><?php esc_html_e( 'Speeds up existing posts that use the standard YouTube embed. Playlists are left alone.', 'bgtube' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'SEO structured data', 'bgtube' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[schema_enabled]" value="1" <?php checked( $options['schema_enabled'], 1 ); ?>> <?php esc_html_e( 'Add VideoObject schema (JSON-LD) for each video on a page', 'bgtube' ); ?></label>
							<p class="description"><?php esc_html_e( 'The title comes from YouTube and is cached for 30 days. Turn this off if your SEO plugin already outputs video data.', 'bgtube' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bgtube-api-key"><?php esc_html_e( 'YouTube API key (optional)', 'bgtube' ); ?></label></th>
						<td>
							<input type="password" class="regular-text code" id="bgtube-api-key" name="<?php echo esc_attr( $name ); ?>[youtube_api_key]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $options['youtube_api_key'] ? '********' : ''; ?>">
							<?php if ( '' !== $options['youtube_api_key'] ) : ?>
								<br><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[remove_api_key]" value="1"> <?php esc_html_e( 'Remove the saved key', 'bgtube' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'With a YouTube Data API v3 key the schema also gets the real description, upload date and duration. Without a key the upload date is the publish date of your page.', 'bgtube' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
				<p class="description"><?php esc_html_e( 'If you use a page cache or CDN, purge it after changing these settings.', 'bgtube' ); ?></p>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Custom images', 'bgtube' ); ?></h2>
			<p><?php esc_html_e( 'Upload your own image for a video. It replaces the YouTube thumbnail for that video everywhere on the site. Remove it to go back to the YouTube thumbnail. You can also pick an image for a single embed with the image attribute of the shortcode or in the block sidebar.', 'bgtube' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="bgtube_upload_custom">
				<?php wp_nonce_field( 'bgtube_upload_custom' ); ?>
				<p>
					<label for="bgtube-up-video"><?php esc_html_e( 'YouTube URL or video ID', 'bgtube' ); ?></label><br>
					<input type="text" class="regular-text code" id="bgtube-up-video" name="video" required autocomplete="off">
				</p>
				<p>
					<label for="bgtube-up-image"><?php esc_html_e( 'Image (JPEG, PNG or WebP, up to 5 MB)', 'bgtube' ); ?></label><br>
					<input type="file" id="bgtube-up-image" name="image" accept="image/jpeg,image/png,image/webp" required>
				</p>
				<?php submit_button( __( 'Upload custom image', 'bgtube' ), 'secondary', 'submit', false ); ?>
			</form>

			<?php if ( $custom ) : ?>
				<table class="widefat striped" style="max-width:700px;margin-top:1em">
					<thead><tr><th><?php esc_html_e( 'Image', 'bgtube' ); ?></th><th><?php esc_html_e( 'Video ID', 'bgtube' ); ?></th><th><?php esc_html_e( 'Size', 'bgtube' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $custom as $item ) : ?>
						<tr>
							<td><img src="<?php echo esc_url( $item['url'] ); ?>" alt="" width="96" height="54" style="object-fit:cover"></td>
							<td><code><?php echo esc_html( $item['id'] ); ?></code></td>
							<td><?php echo esc_html( size_format( $item['bytes'] ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="bgtube_delete_custom">
									<input type="hidden" name="video" value="<?php echo esc_attr( $item['id'] ); ?>">
									<?php wp_nonce_field( 'bgtube_delete_custom' ); ?>
									<?php submit_button( __( 'Remove', 'bgtube' ), 'link-delete', 'submit', false ); ?>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<hr>

			<h2><?php esc_html_e( 'Clear images', 'bgtube' ); ?></h2>
			<p>
				<?php
				if ( ! $usable ) {
					esc_html_e( 'The uploads folder is not writable. Hosted thumbnails are unavailable until its permissions are fixed.', 'bgtube' );
				} else {
					/* translators: 1: number of YouTube thumbnails, 2: their size, 3: number of custom images, 4: their size. */
					echo esc_html( sprintf( __( 'Stored now: %1$d downloaded YouTube thumbnails (%2$s) and %3$d images you uploaded (%4$s).', 'bgtube' ), $status['youtube'], size_format( $status['youtube_bytes'] ), $status['custom'], size_format( $status['custom_bytes'] ) ) );
				}
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bgtube_clear_cache">
				<?php wp_nonce_field( 'bgtube_clear_cache' ); ?>
				<fieldset>
					<label><input type="radio" name="scope" value="youtube" checked> <?php esc_html_e( 'Delete downloaded YouTube thumbnails only. Keep the images I uploaded.', 'bgtube' ); ?></label><br>
					<label><input type="radio" name="scope" value="all"> <?php esc_html_e( 'Delete everything, including the images I uploaded.', 'bgtube' ); ?></label>
				</fieldset>
				<p style="color:#b32d2e">
					<label><input type="checkbox" name="confirm_all" value="1">
					<?php
					/* translators: %d: number of custom images. */
					echo esc_html( sprintf( _n( 'Warning: this also deletes your %d uploaded image. It cannot be undone. Tick to confirm (only needed for the second option).', 'Warning: this also deletes your %d uploaded images. It cannot be undone. Tick to confirm (only needed for the second option).', $status['custom'], 'bgtube' ), $status['custom'] ) );
					?>
					</label>
				</p>
				<?php submit_button( __( 'Clear images', 'bgtube' ), 'secondary', 'submit', false ); ?>
			</form>
			<p class="description">
				<?php esc_html_e( 'Videos that are still on your site get fresh thumbnails automatically on the next visit or scheduled check. Images from the Media Library are never touched.', 'bgtube' ); ?>
				<?php
				if ( $next ) {
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'Next scheduled check: %s.', 'bgtube' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) );
				}
				?>
			</p>

			<hr>

			<h2><?php esc_html_e( 'How to use', 'bgtube' ); ?></h2>
			<p><?php esc_html_e( 'Add the BGTube YouTube block, or use a shortcode. The v attribute accepts a video ID or a full YouTube URL.', 'bgtube' ); ?></p>
			<p><code>[bgtube v="aqz-KE-bpKQ"]</code></p>
			<p><code>[bgtube v="aqz-KE-bpKQ" title="Product walkthrough"]</code></p>
			<p><code>[bgtube url="https://youtu.be/aqz-KE-bpKQ" start="1m30s" ratio="4:3" image="123"]</code></p>
		</div>
		<?php
	}
}
