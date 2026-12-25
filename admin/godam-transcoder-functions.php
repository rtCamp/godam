<?php
/**
 * Transcoder functions.
 *
 * @since      1.0.0
 *
 * @package GoDAM
 * @subpackage GoDAM/Functions
 */

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Enums\Api_Key_Status;
use RTGODAM\Inc\Helpers\Api_Key;

/**
 * Get the API key status from database.
 *
 * Only 'valid' and 'expired' are persisted in the database.
 * 'verification_failed' is a runtime state.
 *
 * @since 1.7.0
 *
 * @return string One of: 'valid', 'expired'.
 */
function rtgodam_get_api_key_status() {
	return Api_Key::get_status();
}

/**
 * Set the API key status in the database.
 *
 * Only permanent states (valid, expired) can be persisted.
 * States like verification_failed are handled at runtime.
 *
 * @since 1.7.0
 *
 * @param string $status Status to set: 'valid' or 'expired'.
 *
 * @return bool Whether the option was updated.
 */
function rtgodam_set_api_key_status( $status ) {
	return Api_Key::set_status( $status );
}

/**
 * Check if API key is in grace period (automatic verification should NOT be skipped yet).
 *
 * Grace period only applies to EXPIRED keys to reduce unnecessary verification attempts.
 * When an API key expires, we allow a grace period before stopping automatic checks.
 * After the grace period, automatic verification is paused until manual refresh.
 *
 * @since 1.7.0
 *
 * @return bool True if in grace period (should not skip verification), false otherwise.
 */
function rtgodam_is_api_key_in_grace_period() {
	return Api_Key::is_in_grace_period();
}

/**
 * Mark API key as invalid/expired and set timestamp.
 *
 * @since 1.7.0
 */
function rtgodam_mark_api_key_expired() {
	Api_Key::mark_expired();
}

/**
 * Clear API key invalid timestamp.
 *
 * @since 1.7.0
 */
function rtgodam_clear_api_key_invalid_timestamp() {
	Api_Key::clear_error_timestamp();
}

/**
 * Check whether the file is sent to the transcoder or not.
 *
 * @since   1.0.0
 *
 * @param  number $attachment_id    ID of attachment.
 * @return boolean
 */
function rtgodam_is_file_being_transcoded( $attachment_id ) {
	/**
	 * Fires before reading this attachment's transcoding-status meta, so
	 * integrations that centralize media on another site can switch
	 * context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$job_id = get_post_meta( $attachment_id, 'rtgodam_transcoding_job_id', true );
		if ( ! empty( $job_id ) ) {
			$transcoded_files  = get_post_meta( $attachment_id, 'rtgodam_transcoded_url', true );
			$transcoded_thumbs = get_post_meta( $attachment_id, 'rtgodam_media_thumbnails', true );
			if ( empty( $transcoded_files ) && empty( $transcoded_thumbs ) ) {
				return true;
			}
		}
		return false;
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * Retrieve edit posts link for post. Derived from WordPress core
 *
 * Can be used within the WordPress loop or outside of it. Can be used with
 * pages, posts, attachments, and revisions.
 *
 * @since 1.0.0
 *
 * @param int    $id      Optional. Post ID.
 * @param string $context Optional, defaults to display.
 * @return string|null The edit post link for the given post. null if the post type is invalid or does
 *                     not allow an editing UI.
 */
function rtgodam_get_edit_post_link( $id = 0, $context = 'display' ) {
	/**
	 * Fires before resolving this post by ID, so integrations that
	 * centralize media on another site can switch context first. $id can be
	 * an attachment ID — this function's own docblock documents attachments
	 * as a supported input alongside posts/pages/revisions, and no caller
	 * currently wraps this lookup.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	$_post = get_post( $id );
	do_action( 'rtgodam_after_attachment_lookup' );

	if ( empty( $_post ) ) {
		return;
	}

	if ( 'revision' === $_post->post_type ) {
		$action = '';
	} elseif ( 'display' === $context ) {
		$action = '&amp;action=edit';
	} else {
		$action = '&action=edit';
	}

	$post_type_object = get_post_type_object( $_post->post_type );
	if ( ! $post_type_object ) {
		return;
	}

	if ( $post_type_object->_edit_link ) {
		$link = admin_url( sprintf( $post_type_object->_edit_link . $action, $_post->ID ) );
	} else {
		$link = '';
	}

	return $link;
}

/**
 * Get the job id of attachment
 *
 * @since 1.0.0
 *
 * @param number $attachment_id Attachment id.
 *
 * @return number On success it returns the job id otherwise it returns the false.
 */
function rtgodam_get_job_id_by_attachment_id( $attachment_id ) {

	if ( empty( $attachment_id ) ) {
		return 0;
	}

	/**
	 * Fires before reading this attachment's transcoding job-id meta, so
	 * integrations that centralize media on another site can switch
	 * context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	$job_id = get_post_meta( $attachment_id, 'rtgodam_transcoding_job_id', true );
	do_action( 'rtgodam_after_attachment_lookup' );

	return $job_id ? $job_id : 0;
}

/**
 * Check if track status setting is enabled.
 *
 * This function retrieves the EasyDAM settings and checks the `track_status` value under the `general` section.
 *
 * @since 1.0.0
 *
 * @return boolean TRUE if track status is enabled, FALSE otherwise.
 */
function rtgodam_is_track_status_enabled() {
	// Fetch EasyDAM settings from the database.
	$easydam_settings = get_option( 'rtgodam-settings', array() );

	// Check and return the track_status value, defaulting to false if not set.
	return ! empty( $easydam_settings['general']['track_status'] ) && $easydam_settings['general']['track_status'];
}

/**
 * Deletes the transcoded files related to the attachment
 *
 * @since 1.0.5
 *
 * @param  int $post_id Attachment ID.
 */
function rtgodam_delete_related_transcoded_files( $post_id ) {
	if ( empty( $post_id ) ) {
		return false;
	}

	/**
	 * Fires before reading/deleting this (about-to-be-deleted) attachment's
	 * transcoded-file meta, so integrations that centralize media on
	 * another site can switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );

	$transcoded_files = get_post_meta( $post_id, 'rtgodam_media_transcoded_files', true );

	if ( ! empty( $transcoded_files ) && is_array( $transcoded_files ) ) {
		foreach ( $transcoded_files as $files ) {
			if ( ! empty( $files ) && is_array( $files ) ) {
				rtgodam_delete_transcoded_files( $files );
			}
		}
	}
	delete_post_meta( $post_id, 'rtgodam_media_transcoded_files' );

	$thumbnails = get_post_meta( $post_id, 'rtgodam_media_thumbnails', true );
	if ( ! empty( $thumbnails ) && is_array( $thumbnails ) ) {
		rtgodam_delete_transcoded_files( $thumbnails );
	}
	delete_post_meta( $post_id, 'rtgodam_media_thumbnails' );

	do_action( 'rtgodam_after_attachment_lookup' );
}

add_action( 'delete_attachment', 'rtgodam_delete_related_transcoded_files', 99, 1 );

/**
 * Marks the media file lists as protected meta.
 *
 * Protected meta cannot be written through XML-RPC or the custom fields box. GoDAM
 * writes these keys itself with update_post_meta(), which protection does not affect.
 *
 * @since 2.5.1
 *
 * @param bool   $is_protected Whether the meta key is protected.
 * @param string $meta_key     Meta key.
 *
 * @return bool
 */
function rtgodam_protect_media_file_meta( $is_protected, $meta_key ) {
	if ( in_array( $meta_key, array( 'rtgodam_media_thumbnails', 'rtgodam_media_transcoded_files' ), true ) ) {
		return true;
	}

	return $is_protected;
}

add_filter( 'is_protected_meta', 'rtgodam_protect_media_file_meta', 10, 2 );

/**
 * Deletes/Unlinks the files given in the array
 *
 * Only files inside the uploads folder are deleted; any other path is skipped.
 *
 * @since 1.0.5
 *
 * @param mixed $files Files array or file path string.
 *
 * @return void
 */
function rtgodam_delete_transcoded_files( $files ) {

	if ( empty( $files ) ) {
		return;
	}

	if ( ! empty( $files ) && ! is_array( $files ) ) {
		$files = array( $files );
	}

	foreach ( $files as $file ) {
		$file_path = rtgodam_get_uploads_file_path( $file );

		if ( $file_path ) {
			\RTGODAM\Inc\FileSystem::delete_file( $file_path );
		}
	}
}

/**
 * Resolves a media file path to the real path of a file inside the uploads folder.
 *
 * Paths stored on a media item can point anywhere on the server, so code that deletes
 * or copies media files resolves them here first and skips anything that is not a file
 * inside the uploads folder.
 *
 * @since 2.5.1
 *
 * @param mixed $file File path, absolute or relative to the uploads folder.
 *
 * @return string|false Real path of the file, or false when it is not a file inside the uploads folder.
 */
function rtgodam_get_uploads_file_path( $file ) {
	if ( ! is_string( $file ) || '' === $file || false !== strpos( $file, "\0" ) ) {
		return false;
	}

	$uploads = rtgodam_get_upload_dir();

	if ( empty( $uploads['basedir'] ) ) {
		return false;
	}

	$path = path_join( $uploads['basedir'], $file );

	if ( wp_is_stream( $uploads['basedir'] ) ) {
		// A stream wrapper (offloaded uploads) has no real path to resolve, so compare the paths and refuse dot segments.
		$real_path = wp_normalize_path( $path );
		$basedir   = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );

		if ( preg_match( '#(^|/)\.\.(/|$)#', $real_path ) ) {
			return false;
		}
	} else {
		$real_path = realpath( $path );
		$basedir   = realpath( $uploads['basedir'] );

		if ( false === $real_path || false === $basedir ) {
			return false;
		}

		$real_path = wp_normalize_path( $real_path );
		$basedir   = trailingslashit( wp_normalize_path( $basedir ) );
	}

	if ( 0 !== strpos( $real_path, $basedir ) || ! is_file( $real_path ) ) {
		return false;
	}

	return $real_path;
}

/**
 * Gets the information about the upload directory
 *
 * On success, the returned array will have many indices:
 * 'path' - base directory and sub directory or full path to upload directory.
 * 'url' - base url and sub directory or absolute URL to upload directory.
 * 'subdir' - sub directory if uploads use year/month folders option is on.
 * 'basedir' - path without subdir.
 * 'baseurl' - URL path without subdir.
 * 'error' - false or error message.
 *
 * @since 1.0.5
 *
 * @return array See above for description.
 */
function rtgodam_get_upload_dir() {
	// for WordPress backward compatibility.
	if ( function_exists( 'wp_get_upload_dir' ) ) {
		$uploads = wp_get_upload_dir();
	} else {
		$uploads = wp_upload_dir();
	}

	return $uploads;
}

/**
 * Get remote IP address
 *
 * @return string Remote IP address
 */
function rtgodam_get_remote_ip_address() {
	$client_ip = rtgodam_get_server_var( 'HTTP_CLIENT_IP' );
	$xff       = rtgodam_get_server_var( 'HTTP_X_FORWARDED_FOR' );
	if ( ! empty( $client_ip ) ) {
		return $client_ip;
	} elseif ( ! empty( $xff ) ) {
		return $xff;
	}

	$remote_addr = rtgodam_get_server_var( 'REMOTE_ADDR' );
	return $remote_addr;
}

/**
 * Set status column head in media admin page
 *
 * Whether the column applies at all is decided here rather than at registration
 * time. `rtgodam_is_api_key_valid()` can re-verify the key over HTTP once the
 * cached data is an hour old, and this filter only runs while the media list
 * table is being built — so no other admin screen pays for that call.
 *
 * @since 1.2
 *
 * @param array $defaults columns list.
 *
 * @return array columns list
 */
function rtgodam_add_status_columns_head( $defaults ) {

	if ( ! rtgodam_is_api_key_valid() ) {
		return $defaults;
	}

	$defaults['convert_status'] = __( 'Transcode Status', 'godam' );
	return $defaults;
}

/**
 * Set status column content in media admin page
 *
 * @since 1.2
 *
 * @param string $column_name column name.
 * @param int    $post_id Post ID.
 */
function rtgodam_add_status_columns_content( $column_name, $post_id ) {
	if ( 'convert_status' !== $column_name ) {
		return;
	}

	/**
	 * Fires before reading this attachment's transcoding-status meta, so
	 * integrations that centralize media on another site can switch
	 * context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$transcoded_files = get_post_meta( $post_id, 'rtgodam_transcoded_url', true );

		// Detect virtual media created from GoDAM tab.
		$is_virtual = ! empty( get_post_meta( $post_id, '_godam_original_id', true ) );

		if ( $is_virtual ) {
			?>
			<div id="list-transcoder-status-<?php echo esc_attr( $post_id ); ?>" class="transcoding-status transcoding-status--completed transcoding-status-list" data-id="<?php echo esc_attr( $post_id ); ?>">
				<div class="transcoding-status__loader" data-percent="100">
					<img src="<?php echo esc_url( RTGODAM_URL . '/assets/src/images/godam-logo-gradient.svg' ); ?>" alt="<?php esc_attr_e( 'GoDAM Logo', 'godam' ); ?>" width="22" height="22" />
					</div>
				<span class="status-text"><?php echo esc_html__( 'Media is transcoded.', 'godam' ); ?></span>
			</div>
			<?php
			return;
		}

		// only display the check status button for media that are transcoding.
		$transcoding_status = get_post_meta( $post_id, 'rtgodam_transcoding_status', true );
		$failure            = rtgodam_get_transcoding_failure_for_display( $post_id );
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}

	if ( empty( $transcoding_status ) && empty( $transcoded_files ) ) {
		return;
	}

	$is_stalled = ! empty( $failure ) && 'stalled' === $failure['kind'];

	if ( empty( $transcoded_files ) && ( $is_stalled || in_array( strtolower( (string) $transcoding_status ), array( 'failed', 'blocked' ), true ) ) ) {
		// Show error indicator for both: items where Central rejected the job (no job_id)
		// and items where the job was accepted but later failed. JS polling will update
		// this element if a subsequent retry succeeds.
		?>
		<div id="list-transcoder-status-<?php echo esc_attr( $post_id ); ?>" class="transcoding-status transcoding-status--failed transcoding-status-list" data-id="<?php echo esc_attr( $post_id ); ?>">
			<div class="transcoding-status__loader">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="size-6">
					<path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003ZM12 8.25a.75.75 0 0 1 .75.75v3.75a.75.75 0 0 1-1.5 0V9a.75.75 0 0 1 .75-.75Zm0 8.25a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Z" clip-rule="evenodd" />
				</svg>
			</div>
			<?php if ( ! empty( $failure ) ) : ?>
				<span class="status-text" data-test-id="godam-transcode-failure-reason"><?php echo esc_html( $failure['message'] ); ?></span>
				<?php rtgodam_render_transcoding_next_step( $failure ); ?>
			<?php else : ?>
				<span class="status-text" data-test-id="godam-transcode-failure-reason"><?php esc_html_e( 'Transcoding failed, please try again.', 'godam' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	} elseif ( empty( $transcoded_files ) && rtgodam_is_file_being_transcoded( $post_id ) ) {
		?>
		<div id="list-transcoder-status-<?php echo esc_attr( $post_id ); ?>" class="transcoding-status transcoding-status-list" data-id="<?php echo esc_attr( $post_id ); ?>">
			<div class="transcoding-status__loader">
				<svg class="transcoding-status__loader__progress" viewBox="0 0 36 36">
					<circle class="background" cx="18" cy="18" r="16" />
					<circle class="progress" cx="18" cy="18" r="16" />
				</svg>
			</div>
			<span class="status-text"><?php echo esc_html( $transcoding_status ); ?></span>
		</div>
		<?php
	} elseif ( ! empty( $transcoded_files ) ) {
		?>
		<div id="list-transcoder-status-<?php echo esc_attr( $post_id ); ?>" class="transcoding-status transcoding-status--completed transcoding-status-list" data-id="<?php echo esc_attr( $post_id ); ?>">
			<div class="transcoding-status__loader">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="size-6">
					<path fill-rule="evenodd" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75S2.25 17.385 2.25 12Zm13.36-1.814a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
				</svg>
			</div>
			<span class="status-text"><?php echo esc_html__( 'Media is transcoded.', 'godam' ); ?></span>
		</div>
		<?php
	}
}

/**
 * Print what to do about a failed transcode under its reason in the media list table.
 *
 * Mirrors renderNextStep() in assets/src/js/media-library/transcoding-status/failure.js,
 * which redraws it while the page polls.
 *
 * @since 2.11.0
 *
 * @param array $failure From rtgodam_get_transcoding_failure_for_display().
 */
function rtgodam_render_transcoding_next_step( $failure ) {
	if ( empty( $failure['next_step'] ) && empty( $failure['support_url'] ) && empty( $failure['help_url'] ) ) {
		return;
	}
	?>
	<span class="status-next-step" data-test-id="godam-transcode-next-step">
		<?php if ( ! empty( $failure['next_step'] ) && ! empty( $failure['next_step_url'] ) ) : ?>
			<a href="<?php echo esc_url( $failure['next_step_url'] ); ?>" target="_blank" rel="noopener noreferrer" data-test-id="godam-transcode-next-step-link"><?php echo esc_html( $failure['next_step'] ); ?></a>
		<?php elseif ( ! empty( $failure['next_step'] ) ) : ?>
			<?php echo esc_html( $failure['next_step'] ); ?>
		<?php endif; ?>
		<?php if ( ! empty( $failure['help_text'] ) && ! empty( $failure['help_url'] ) ) : ?>
			<a href="<?php echo esc_url( $failure['help_url'] ); ?>" target="_blank" rel="noopener noreferrer" data-test-id="godam-transcode-help-link"><?php echo esc_html( $failure['help_text'] ); ?></a>
		<?php endif; ?>
		<?php if ( ! empty( $failure['support_url'] ) ) : ?>
			<a href="<?php echo esc_url( $failure['support_url'] ); ?>" target="_blank" rel="noopener noreferrer" data-test-id="godam-transcode-support-link"><?php esc_html_e( 'Contact support', 'godam' ); ?></a>
		<?php endif; ?>
	</span>
	<?php
}

/**
 * Register the transcode status column on the media list table.
 *
 * Hooked to `admin_init` instead of running at file load. Resolving the API key
 * can call `rtgodam_verify_api_key()`, which translates, and at file load that
 * happens before `init` — which WordPress 6.7+ reports as
 * `_load_textdomain_just_in_time was called incorrectly`. It is easy to miss
 * because the key is only re-verified once the cached user data is older than an
 * hour, so most requests never reach the translation.
 *
 * Registering all three hooks together keeps them consistent: each one only ever
 * fires while the media list table is being built. The two that decide whether
 * the column exists check `rtgodam_is_api_key_valid()` there; the content
 * callback does not need to, because `manage_media_custom_column` only fires for
 * a column `manage_media_columns` returned. Deciding it here instead would
 * resolve the key on every admin request — including `admin-ajax.php` — for a
 * column that renders on one screen.
 *
 * @since 2.1.1
 *
 * @see https://github.com/rtCamp/godam/issues/465
 *
 * @return void
 */
function rtgodam_register_media_status_columns() {
	add_filter( 'manage_media_columns', 'rtgodam_add_status_columns_head' );
	add_action( 'manage_media_custom_column', 'rtgodam_add_status_columns_content', 10, 2 );
	add_filter( 'manage_upload_sortable_columns', 'rtgodam_status_column_register_sortable' );
}

add_action( 'admin_init', 'rtgodam_register_media_status_columns' );

/**
 * Set sortable status column in media admin page
 *
 * Registered by `rtgodam_register_media_status_columns()`, and gated on the same
 * condition as the column itself so it cannot advertise a column that
 * `rtgodam_add_status_columns_head()` declined to add.
 *
 * @since 1.2
 *
 * @param array $columns columns list.
 *
 * @return array columns list
 */
function rtgodam_status_column_register_sortable( $columns ) {

	if ( ! rtgodam_is_api_key_valid() ) {
		return $columns;
	}

	$columns['convert_status'] = 'convert_status';
	return $columns;
}

/**
 * To get sanitized server variables.
 *
 * @param string $server_key Key of the $_SERVER superglobal variable.
 * @param int    $filter_type The ID of the filter to apply.
 *
 * @return string Filtered value if supports.
 */
function rtgodam_get_server_var( $server_key, $filter_type = FILTER_SANITIZE_FULL_SPECIAL_CHARS ) {
	$server_val = '';

	if ( function_exists( 'filter_input' ) && filter_has_var( INPUT_SERVER, $server_key ) ) {
		$server_val = rtgodam_filter_input( INPUT_SERVER, $server_key, $filter_type );
	}

	return $server_val;
}

/**
 * Helper function to verify the api key.
 *
 * @param string $api_key The api key to verify.
 * @param bool   $save        Whether to save the API key in the site options.
 * @param int    $timeout     Seconds to wait for Central. Defaults to Api_Key::VERIFY_TIMEOUT.
 *
 * @return array|WP_Error Array with status and data on success, WP_Error on failure.
 */
function rtgodam_verify_api_key( $api_key, $save = false, $timeout = Api_Key::VERIFY_TIMEOUT ) {
	if ( empty( $api_key ) ) {
		return new \WP_Error( 'missing_api_key', __( 'API key is required.', 'godam' ), array( 'status' => 400 ) );
	}

	// Check if request should be blocked due to HTTP or localhost environment.
	if ( rtgodam_is_local_environment() ) {
		// Check if RTGODAM_API_KEY constant is defined in wp-config.php.
		if ( ! defined( 'RTGODAM_API_KEY' ) ) {
			return new \WP_Error(
				'localhost_blocked',
				__( 'API key verification is blocked for localhost environments. To use production API keys on localhost, please add the following constant to your wp-config.php file: define(\'RTGODAM_API_KEY\', \'your-api-key-here\');', 'godam' ),
				array( 'status' => 403 )
			);
		}

		// Match the provided API key with the RTGODAM_API_KEY constant.
		if ( RTGODAM_API_KEY !== $api_key ) {
			return new \WP_Error(
				'api_key_mismatch',
				__( 'The provided API key does not match the RTGODAM_API_KEY constant defined in wp-config.php.', 'godam' ),
				array( 'status' => 403 )
			);
		}
	}

	$api_url = RTGODAM_API_BASE . '/api/method/godam_core.api.verification.verify_api_key';

	// Prepare request body with site title.
	$site_url   = get_site_url();
	$site_title = get_bloginfo( 'name' ); // Get site title from WordPress options.

	$request_body = array(
		'api_key'        => $api_key,
		'site_url'       => $site_url,
		'site_title'     => $site_title,
		'plugin_version' => RTGODAM_VERSION,
	);

	$args = array(
		'body'    => wp_json_encode( $request_body ),
		'headers' => array(
			'Content-Type' => 'application/json',
		),
		'timeout' => $timeout,
	);

	// Use vip_safe_wp_remote_post as primary and wp_safe_remote_post as fallback.
	if ( function_exists( 'vip_safe_wp_remote_post' ) ) {
		$response = vip_safe_wp_remote_post( $api_url, $args, 3, 3 );
	} else {
		$response = wp_safe_remote_post( $api_url, $args );
	}

	// Check for existing API key and user data to preserve on unexpected errors.
	$existing_api_key = get_option( 'rtgodam-api-key', '' );
	$existing_usage   = get_option( 'rtgodam-usage', array() );
	$user_data        = ! empty( $existing_usage ) && isset( $existing_usage[ $existing_api_key ] ) ? $existing_usage[ $existing_api_key ] : array();
	$preserved_data   = is_object( $user_data ) ? (array) $user_data : $user_data;

	$status_code = wp_remote_retrieve_response_code( $response );
	$body        = json_decode( wp_remote_retrieve_body( $response ), true );

	// Central puts an `error` in its 5xx bodies too ("Service temporarily unavailable",
	// "Account setup is still in progress"). Those say nothing about the key, so they
	// must not mark it expired: report a temporary failure and keep the stored status.
	if ( Api_Key::is_retryable_status( $status_code ) ) {
		return new \WP_Error( 'verification_error', __( 'Unable to verify API key. Please try again later.', 'godam' ), array( 'status' => 500 ) );
	}

	// Central answers an invalid or inactive key with an `error` (HTTP 401/403, or 200 on older versions).
	if ( isset( $body['message']['error'] ) ) {
		$error_message = $body['message']['error'];
		$error_data    = array( 'status' => 400 );

		// Central's "Site is not whitelisted" doesn't say where to fix it: name the page, and link it.
		if ( rtgodam_is_site_not_allowlisted( $error_message ) ) {
			$error_message      = rtgodam_get_site_not_allowlisted_message();
			$error_data['help'] = rtgodam_get_site_allowlist_help();
		}

		// Check if there was a previously valid key (existing key in DB).
		$previous_status  = rtgodam_get_api_key_status();
		$has_existing_key = ! empty( $existing_api_key ) && $existing_api_key === $api_key;

		// Central says why with `connection_status` (expired, or none for a key it doesn't
		// know). Only the stored key's answer is kept: a mistyped new key changes nothing.
		if ( $has_existing_key ) {
			\RTGODAM\Inc\Helpers\Connection::record( $body['message'], false, (int) $status_code );
		}

		if ( $has_existing_key && ( Api_Key_Status::VALID === $previous_status ) ) {
			// Previously saved key is expired - preserve it and mark as expired. This function will also check if it is already expired.
			rtgodam_mark_api_key_expired();
			// Key is already in DB, no need to save again.
			return new \WP_Error( 'expired_api_key', $error_message, $error_data );
		}

		// New invalid key - don't save it, just return error.
		return new \WP_Error( 'invalid_api_key', $error_message, $error_data );
	}

	// Handle 200 Success - Save the API key.
	if ( 200 === $status_code && isset( $body['message']['account_token'] ) ) {

		$account_token = $body['message']['account_token'];

		// Mark API key as valid and clear any invalid timestamp.
		rtgodam_set_api_key_status( Api_Key_Status::VALID );
		rtgodam_clear_api_key_invalid_timestamp();

		// Connected or on a trial, and when the trial ends. Kept for the stored key, or for
		// a new key being saved now.
		if ( $save || $existing_api_key === $api_key ) {
			// A different key: forget the previous key's answer first, so its organization
			// doesn't carry over to this key's renewal link.
			if ( $existing_api_key !== $api_key ) {
				\RTGODAM\Inc\Helpers\Connection::clear();
			}

			\RTGODAM\Inc\Helpers\Connection::record( $body['message'], true, (int) $status_code );
		}

		if ( $save ) {
			// Save the API key in the site options only if it is verified.
			update_option( 'rtgodam-api-key', $api_key );
			update_option( 'rtgodam-api-key-stored', $api_key );
			update_option( 'rtgodam-account-token', $account_token );
			delete_option( 'rtgodam_user_data' );

			// Update usage data.
			$handler = new \RTGODAM_Transcoder_Handler( false );
			$handler->update_usage( $api_key );
		}

		return array(
			'status'  => 'success',
			'message' => __( 'API key verified and stored successfully!', 'godam' ),
			'data'    => $body['message'],
		);
	}

	// Handle other errors - Return 500 error to indicate temporary verification failure.
	// The DB status (valid/expired) will be preserved by rtgodam_get_user_data().
	return new \WP_Error( 'verification_error', __( 'Unable to verify API key. Please try again later.', 'godam' ), array( 'status' => 500 ) );
}

/**
 * Mask string.
 *
 * @param string $input  Input string.
 * @param int    $offset Offset.
 *
 * @return string
 */
function rtgodam_mask_string( $input, $offset = 4 ) {
	$length = strlen( $input );
	if ( $length <= $offset ) {
		return $input; // If string length is equal or less than $offset, return as is.
	}

	$masked = str_repeat( '*', $length - $offset ) . substr( $input, -$offset );
	return $masked;
}

/**
 * Get the List of Categories for the post.
 *
 * @param int $post_id Current Post Id.
 *
 * @return array|string List of Categories or empty string on failure.
 */
function rtgodam_get_categories_list( $post_id ) {

	$categories     = get_the_category( $post_id );
	$category_names = array();

	if ( is_array( $categories ) && ! empty( $categories ) ) {

		foreach ( $categories as $category ) {
			$category_names[] = $category->name;
		}

		$comma_separated = implode( ', ', $category_names );

		return $comma_separated;
	}

	return '';
}

/**
 * Get the List of Categories for the post.
 *
 * @param int $post_id Current Post Id.
 *
 * @return array|string List of Tags or empty string on failure.
 */
function rtgodam_get_tags_list( $post_id ) {

	$tags      = get_the_tags( $post_id );
	$tag_names = array();

	if ( ! is_array( $tags ) && ! empty( $tags ) ) {

		foreach ( $tags as $tag ) {
			$tag_names[] = $tag->name;
		}

		$comma_separated = implode( ', ', $tag_names );
		return $comma_separated;
	}

	return '';
}

/**
 * Utility function to get the array to localize.
 *
 * @return array The array to localize
 */
function rtgodam_get_localize_array() {

	$localize_array = array();

	$localize_array['endpoint']  = RTGODAM_ANALYTICS_BASE;
	$localize_array['isPost']    = empty( is_single() ) ? 0 : is_single();
	$localize_array['isPage']    = empty( is_page() ) ? 0 : is_page();
	$localize_array['isArchive'] = empty( is_archive() ) ? 0 : is_archive();
	$localize_array['postTitle'] = get_the_title(); // godam-coverage-ignore -- No argument: reads the title of whatever post/page the current front-end request is viewing (this fn runs unconditionally on every page load via Assets::enqueue_scripts()), not an explicit attachment lookup.

	/**
	 * The signed-in viewer's WordPress user ID is not sent to analytics.
	 *
	 * No analytics report reads it, so it is kept at 0 instead of identifying
	 * the viewer. The key stays because the player and the GoDAM for Woo
	 * senders read it to fill `wp_user_id`, so they all send 0 without a change.
	 */
	$localize_array['userId'] = 0;

	$localize_array['siteId'] = get_current_blog_id();

	if ( get_post_type() ) { // godam-coverage-ignore -- No argument: same current-page-type check as postTitle above, not an explicit attachment lookup.

		$localize_array['postType'] = get_post_type(); // godam-coverage-ignore -- Same call as the `if` check above; not an explicit attachment lookup.
	}

	$post_id = get_the_ID();

	if ( $post_id ) {

		$localize_array['postId']     = $post_id;
		$localize_array['categories'] = rtgodam_get_categories_list( $post_id );
		$localize_array['tags']       = rtgodam_get_tags_list( $post_id );

	}

	if ( null !== get_the_author() ) {

		$localize_array['author'] = get_the_author();
	}

	$localize_array['token'] = get_option( 'rtgodam-account-token', 'unverified' );
	
	// Admin page detection.
	$localize_array['isAdminPage'] = is_admin();

	return $localize_array;
}

/**
 * Get the user's IP address.
 *
 * GoDAM no longer calls this: the analytics service reads the visitor's IP
 * from the request itself, so the page does not print it. It is kept because
 * it is a public helper that other plugins may call.
 *
 * @return string The user's IP address.
 */
function rtgodam_get_user_ip() {
	$ip_address = '';

	$ip_address = filter_var( rtgodam_get_server_var( 'HTTP_CLIENT_IP' ), FILTER_VALIDATE_IP );

	if ( empty( $ip_address ) ) {
		$forwarded_for = rtgodam_get_server_var( 'HTTP_X_FORWARDED_FOR' );
		$ip_address    = ! empty( $forwarded_for ) ? filter_var( explode( ',', $forwarded_for )[0], FILTER_VALIDATE_IP ) : false;
	}

	if ( empty( $ip_address ) ) {
		$ip_address = filter_var( rtgodam_get_server_var( 'REMOTE_ADDR' ), FILTER_VALIDATE_IP );
	}

	return $ip_address; // Return an empty string if invalid.
}

/**
 * Return transcoded url from attachment.
 *
 * @since 1.3.0
 *
 * @param int|\WP_Post $attachment Attachment.
 *
 * @return string|false
 */
function rtgodam_get_transcoded_url_from_attachment( $attachment ) {
	$attachment_id = 0;

	if ( $attachment instanceof \WP_Post ) {
		$attachment_id = $attachment->ID;
	} elseif ( is_numeric( $attachment ) ) {
		$attachment_id = $attachment;
	}

	if ( $attachment_id <= 0 ) {
		return '';
	}

	/**
	 * Fires before resolving this attachment's post/transcoded-url meta,
	 * so integrations that centralize media on another site can switch
	 * context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$attachment_obj = get_post( $attachment_id );

		if ( empty( $attachment_obj ) || ! is_a( $attachment_obj, 'WP_Post' ) ) {
			return '';
		}

		if ( 'attachment' !== $attachment_obj->post_type ) {
			return '';
		}

		return get_post_meta( $attachment_id, 'rtgodam_transcoded_url', true );
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * Return hls transcoded url from attachment.
 *
 * @since 1.3.1
 *
 * @param int|\WP_Post $attachment Attachment.
 *
 * @return string|false
 */
function rtgodam_get_hls_transcoded_url_from_attachment( $attachment ) {
	$attachment_id = 0;

	if ( $attachment instanceof \WP_Post ) {
		$attachment_id = $attachment->ID;
	} elseif ( is_numeric( $attachment ) ) {
		$attachment_id = $attachment;
	}

	if ( $attachment_id <= 0 ) {
		return '';
	}

	/**
	 * Fires before resolving this attachment's post/HLS-transcoded-url
	 * meta, so integrations that centralize media on another site can
	 * switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$attachment_obj = get_post( $attachment_id );

		if ( empty( $attachment_obj ) || ! is_a( $attachment_obj, 'WP_Post' ) ) {
			return '';
		}

		if ( 'attachment' !== $attachment_obj->post_type ) {
			return '';
		}

		return get_post_meta( $attachment_id, 'rtgodam_hls_transcoded_url', true );
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * Return transcoded status from attachment.
 *
 * @since 1.3.0
 *
 * @param int|\WP_Post $attachment Attachment.
 *
 * @return string
 */
function rtgodam_get_transcoded_status_from_attachment( $attachment ) {
	$attachment_id = 0;

	if ( $attachment instanceof \WP_Post ) {
		$attachment_id = $attachment->ID;
	} elseif ( is_numeric( $attachment ) ) {
		$attachment_id = $attachment;
	}

	if ( $attachment_id <= 0 ) {
		return '';
	}

	/**
	 * Fires before resolving this attachment's post/transcoding-status
	 * meta, so integrations that centralize media on another site can
	 * switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$attachment_obj = get_post( $attachment_id );

		if ( 'attachment' !== $attachment_obj->post_type ) {
			return '';
		}

		$status = strval( get_post_meta( $attachment_id, 'rtgodam_transcoding_status', true ) );
		$status = function_exists( 'mb_strtolower' ) ? mb_strtolower( $status ) : strtolower( $status );
		$status = empty( trim( $status ) ) ? 'not_started' : $status;

		return $status;
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * Return transcoded error message from attachment.
 *
 * @since 1.3.0
 *
 * @param int|\WP_Post $attachment Attachment.
 *
 * @return string|false
 */
function rtgodam_get_transcoded_error_message_from_attachment( $attachment ) {
	$attachment_id = 0;

	if ( $attachment instanceof \WP_Post ) {
		$attachment_id = $attachment->ID;
	} elseif ( is_numeric( $attachment ) ) {
		$attachment_id = $attachment;
	}

	if ( $attachment_id <= 0 ) {
		return '';
	}

	/**
	 * Fires before resolving this attachment's post/transcoding-error
	 * meta, so integrations that centralize media on another site can
	 * switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$attachment_obj = get_post( $attachment_id );

		if ( 'attachment' !== $attachment_obj->post_type ) {
			return '';
		}

		return strval( get_post_meta( $attachment_id, 'rtgodam_transcoding_error_msg', true ) );
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}
