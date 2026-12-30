<?php
/**
 * Custom functions.
 *
 * @package GoDAM
 */

defined( 'ABSPATH' ) || exit;

/**
 * This method is an improved version of PHP's filter_input() and
 * works well on PHP CLI as well which PHP default method does not.
 *
 * Reference:
 * - https://bugs.php.net/bug.php?id=49184
 * - https://bugs.php.net/bug.php?id=54672
 *
 * @param int    $type One of INPUT_GET, INPUT_POST, INPUT_COOKIE, INPUT_SERVER, or INPUT_ENV.
 * @param string $variable_name Name of a variable to get.
 * @param int    $filter The ID of the filter to apply.
 * @param mixed  $options filter to apply.
 *
 * @return mixed Value of the requested variable on success, FALSE if the filter fails, or NULL if the
 *               variable_name variable is not set.
 */
function rtgodam_filter_input( $type, $variable_name, $filter = FILTER_DEFAULT, $options = 0 ) {

	if ( php_sapi_name() !== 'cli' ) {

		/**
		 * We can not have code coverage since.
		 * Since this will only execute when sapi is "fpm-fcgi".
		 * While Unit test case run on "cli"
		 */
		// @codeCoverageIgnoreStart

		$sanitized_variable = filter_input( $type, $variable_name, $filter, $options );

		/**
		 * Code is not running on PHP Cli and we are in clear.
		 * Use the PHP method and bail out.
		 */
		if ( ! empty( $sanitized_variable ) && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
			$sanitized_variable = sanitize_text_field( $sanitized_variable );
		}

		return $sanitized_variable;
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Code is running on PHP Cli and INPUT_SERVER returns NULL
	 * even for set vars when run on Cli
	 * See: https://bugs.php.net/bug.php?id=49184
	 *
	 * This is a workaround for that bug till its resolved in PHP binary
	 * which doesn't look to be anytime soon. This is a friggin' 10 year old bug.
	 */

	$input = '';

	$allowed_html_tags = wp_kses_allowed_html( 'post' );

	/**
	 * Marking the switch() block below to be ignored by PHPCS
	 * because PHPCS squawks on using superglobals like $_POST or $_GET
	 * directly but it can't be helped in this case as this code
	 * is running on Cli.
	 */

	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE,  WordPress.Security.ValidatedSanitizedInput.MissingUnslash

	switch ( $type ) {

		case INPUT_GET:
			if ( ! isset( $_GET[ $variable_name ] ) ) {
				return null;
			}

			$input = wp_kses( $_GET[ $variable_name ], $allowed_html_tags );
			break;

		case INPUT_POST:
			if ( ! isset( $_POST[ $variable_name ] ) ) {
				return null;
			}

			$input = wp_kses( $_POST[ $variable_name ], $allowed_html_tags );
			break;

		case INPUT_COOKIE:
			if ( ! isset( $_COOKIE[ $variable_name ] ) ) {
				return null;
			}

			$input = wp_kses( $_COOKIE[ $variable_name ], $allowed_html_tags );
			break;

		case INPUT_SERVER:
			if ( ! isset( $_SERVER[ $variable_name ] ) ) {
				return null;
			}

			$input = wp_kses( $_SERVER[ $variable_name ], $allowed_html_tags );
			break;

		case INPUT_ENV:
			if ( ! isset( $_ENV[ $variable_name ] ) ) {
				return null;
			}

			$input = wp_kses( $_ENV[ $variable_name ], $allowed_html_tags );
			break;

		default:
			return null;

	}

	// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE

	return filter_var( $input, $filter );
}

/**
 * Sanitize an out-of-view behavior value.
 *
 * - `off` (default): do nothing, videos keep playing.
 * - `autoplay`: pause autoplaying videos and resume them when back in view;
 *   videos the visitor started keep playing.
 * - `pause`: also pause videos the visitor started (they stay paused).
 * - `mute`: also keep videos the visitor started playing, muted.
 *
 * See assets/src/js/godam-player/managers/visibilityManager.js.
 *
 * @since 2.7.0
 *
 * @param mixed  $value    Raw value.
 * @param string $fallback Returned when the value is not valid.
 *
 * @return string `off`, `autoplay`, `pause`, `mute`, or the fallback.
 */
function rtgodam_sanitize_out_of_view_behavior( $value, $fallback = 'off' ) {
	$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

	return in_array( $value, array( 'off', 'autoplay', 'pause', 'mute' ), true ) ? $value : $fallback;
}

/**
 * Resolve the out-of-view behavior for one player.
 *
 * A valid per-player value (block attribute or shortcode attribute) wins;
 * empty or `inherit` falls back to the global Video Player setting.
 *
 * @since 2.7.0
 *
 * @param string $override Per-player value, empty to inherit.
 *
 * @return string `off`, `autoplay`, `pause` or `mute`.
 */
function rtgodam_get_out_of_view_behavior( $override = '' ) {
	$override = rtgodam_sanitize_out_of_view_behavior( $override, '' );
	if ( '' !== $override ) {
		return $override;
	}

	$settings = get_option( 'rtgodam-settings', array() );
	$global   = isset( $settings['video_player']['out_of_view_behavior'] ) ? $settings['video_player']['out_of_view_behavior'] : 'off';

	return rtgodam_sanitize_out_of_view_behavior( $global );
}

/**
 * Whether a background browser tab also pauses (or mutes) videos the visitor
 * started. Global Video Player setting, off by default; autoplaying videos
 * always pause in a background tab when the out-of-view behavior isn't `off`.
 *
 * @since 2.7.0
 *
 * @return bool True when the setting is on.
 */
function rtgodam_out_of_view_applies_to_hidden_tab() {
	$settings = get_option( 'rtgodam-settings', array() );

	return ! empty( $settings['video_player']['out_of_view_tab_hidden'] );
}

/**
 * Fetch the URL of a media file by its ID.
 *
 * This function retrieves the URL of a media attachment in WordPress based on the provided media ID.
 * It validates the ID, ensures the media exists, and is of the correct type (attachment).
 *
 * @param int $media_id The ID of the media attachment.
 *
 * @return string The URL of the media file, or an empty string if invalid or not found.
 */
function rtgodam_fetch_overlay_media_url( $media_id ) {
	if ( empty( $media_id ) || 0 === intval( $media_id ) ) {
		return '';
	}

	/**
	 * Fires before resolving this attachment's URL, so integrations that
	 * centralize media on another site can switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$media = get_post( $media_id );

		if ( ! $media || 'attachment' !== $media->post_type ) {
			return '';
		}

		$media_url = wp_get_attachment_url( $media_id );

		return $media_url ? $media_url : '';
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * Generate the HTML for an image-based call-to-action (CTA) overlay.
 *
 * This function creates a dynamic HTML structure for displaying an image CTA overlay.
 * It uses the provided `$layer` data to populate the content, including image, text, and links.
 *
 * @param array $layer Associative array containing CTA details:
 *     - 'image' (int): Media ID for the image.
 *     - 'imageUrlExt' (string): External URL for the image (GoDAM hosted).
 *     - 'cardLayout' (string): Layout type for the CTA card.
 *     - 'imageOpacity' (float): Opacity of the image (default is 1).
 *     - 'imageText' (string): Heading text for the CTA.
 *     - 'imageDescription' (string): Description text for the CTA.
 *     - 'imageLink' (string): URL for the CTA link.
 *     - 'imageCtaButtonText' (string): Text for the CTA button.
 *     - 'imageCtaButtonColor' (string): Background color for the CTA button.
 *
 * @return string The generated HTML string for the image CTA overlay.
 */
function rtgodam_image_cta_html( $layer ) {
	// Determine if the image is a GoDAM hosted media.
	$is_godam_media = isset( $layer['image'] ) && is_string( $layer['image'] ) && str_starts_with( $layer['image'], 'godam_' );

	if ( $is_godam_media && ! empty( $layer['imageUrlExt'] ) ) {
		$image_url = $layer['imageUrlExt'];
	} else {
		$image_url = rtgodam_fetch_overlay_media_url( isset( $layer['image'] ) ? $layer['image'] : 0 );
	}

	// Define allowed layouts for validation.
	$allowed_layouts = array(
		'card-layout--text-imagecover',
		'card-layout--text-image',
		'card-layout--image-bottom',
		'card-layout--image-background',
		'card-layout--imagecover-text',
		'card-layout--image-text',
		'card-layout--image-top',
		'desktop-text-only',
	);

	// Backward compatibility: determine default layout based on imageCtaOrientation.
	$default_layout = 'card-layout--image-text';
	if ( isset( $layer['imageCtaOrientation'] ) && 'landscape' !== $layer['imageCtaOrientation'] ) {
		$default_layout = 'card-layout--image-top';
	}

	$layout = isset( $layer['cardLayout'] ) && in_array( $layer['cardLayout'], $allowed_layouts, true )
		? $layer['cardLayout']
		: $default_layout;

	$has_image            = ! empty( $image_url );
	$image_opacity        = isset( $layer['imageOpacity'] ) ? floatval( $layer['imageOpacity'] ) : 1;
	$image_width          = isset( $layer['imageWidth'] ) ? absint( $layer['imageWidth'] ) : 50;
	$image_text           = isset( $layer['imageText'] ) ? sanitize_text_field( $layer['imageText'] ) : '';
	$image_description    = isset( $layer['imageDescription'] ) ? sanitize_text_field( $layer['imageDescription'] ) : '';
	$image_link           = isset( $layer['imageLink'] ) ? $layer['imageLink'] : '#';
	$cta_background_color = isset( $layer['imageCtaButtonColor'] ) ? sanitize_hex_color( $layer['imageCtaButtonColor'] ) : '#111';
	$cta_text_color       = isset( $layer['imageCtaButtonTextColor'] ) ? sanitize_hex_color( $layer['imageCtaButtonTextColor'] ) : '#ffffff';
	$cta_button_text      = ! empty( $layer['imageCtaButtonText'] ) ? sanitize_text_field( $layer['imageCtaButtonText'] ) : __( 'Check now', 'godam' );

	// Ensure opacity is within valid range.
	$image_opacity = max( 0, min( 1, $image_opacity ) );

	// Ensure width is within valid range.
	$image_width = max( 0, min( 100, $image_width ) );

	// If no image is provided, force text-only layout on frontend.
	if ( ! $has_image ) {
		$layout = 'desktop-text-only';
	}

	// Generate image element.
	if ( $has_image ) {
		$image_element = sprintf(
			'<img src="%s" alt="%s" style="opacity: %s;" />',
			esc_url( $image_url ),
			esc_attr__( 'CTA Card Image', 'godam' ),
			esc_attr( $image_opacity )
		);
	} else {
		$image_element = sprintf(
			'<div class="godam-cta-card-image-placeholder" style="opacity: %s;">%s</div>',
			esc_attr( $image_opacity ),
			esc_html__( 'No Image', 'godam' )
		);
	}

	// Generate content element.
	$content_element = '<div class="godam-cta-card-content">';

	if ( ! empty( $image_text ) ) {
		$content_element .= sprintf( '<h2 class="card-title">%s</h2>', esc_html( $image_text ) );
	}

	if ( ! empty( $image_description ) ) {
		$content_element .= sprintf( '<p class="card-description">%s</p>', esc_html( $image_description ) );
	}

	if ( ! empty( $cta_button_text ) || ! empty( $image_link ) ) {
		$content_element .= sprintf(
			'<div class="btns"><a class="godam-cta-btn" href="%s" target="_blank" rel="noopener noreferrer" style="background-color: %s; color: %s; text-decoration: none;">%s</a></div>',
			esc_url( $image_link ),
			esc_attr( $cta_background_color ),
			esc_attr( $cta_text_color ),
			esc_html( $cta_button_text )
		);
	}

	$content_element .= '</div>';

	// Handle different layouts.
	$card_content = '';

	if ( 'desktop-text-only' === $layout ) {
		// Text only - no image.
		$card_content = $content_element;
	} elseif ( 'card-layout--image-background' === $layout ) {
		// Image background layout.
		$card_content = sprintf(
			'<div class="godam-cta-card-image-bg" style="background-image: url(\'%s\'); opacity: %s;"></div>%s',
			esc_url( $image_url ),
			esc_attr( $image_opacity ),
			$content_element
		);
	} else {
		// All other layouts with image element.
		$image_content = sprintf( '<div class="godam-cta-card-image">%s</div>', $image_element );

		// Return based on layout order.
		if ( in_array( $layout, array( 'card-layout--text-imagecover', 'card-layout--text-image', 'card-layout--image-bottom' ), true ) ) {
			$card_content = $content_element . $image_content;
		} else {
			$card_content = $image_content . $content_element;
		}
	}

	return sprintf(
		'<div class="godam-cta-overlay-container"><div class="godam-cta-card %s" style="--image-width: %s%%;">%s</div></div>',
		esc_attr( $layout ),
		esc_attr( $image_width ),
		$card_content
	);
}

/**
 * Verify the api key for the plugin and return user data.
 *
 * @param bool $use_for_localize_array Whether to use the data for localizing scripts. Defaults to false.
 * @param int  $timeout                The time in seconds after which the user data should be refreshed.
 * @param bool $force_refresh          Whether to force refresh the API key verification bypassing grace period checks.
 */
function rtgodam_get_user_data( $use_for_localize_array = false, $timeout = HOUR_IN_SECONDS, $force_refresh = false ) {
	$rtgodam_user_data = get_option( 'rtgodam_user_data', false );
	$api_key           = get_option( 'rtgodam-api-key', '' );
	$api_key_status    = rtgodam_get_api_key_status();

	// If no API key is stored, skip all remote verification — there is nothing
	// to verify. Return (or persist) a clean NO_API_KEY state immediately.
	// This also handles the legacy backward-compat case: older plugin versions
	// never wrote the status option, so it defaulted to 'valid' even when no key
	// was present. With the new NO_API_KEY default in get_status() that edge case
	// is resolved for new installs; the early-return here is the safety net for
	// any sites that still have stale cached data.
	if ( empty( $api_key ) ) {
		$no_key_data = array(
			'currentUserId'  => get_current_user_id(),
			'valid_api_key'  => false,
			'api_key_status' => \RTGODAM\Inc\Enums\Api_Key_Status::NO_API_KEY,
			'user_data'      => array( 'masked_api_key' => '' ),
			'timestamp'      => time(),
		);

		// Persist only if the cache is missing or has an incorrect status.
		if (
			empty( $rtgodam_user_data ) ||
			! isset( $rtgodam_user_data['api_key_status'] ) ||
			\RTGODAM\Inc\Enums\Api_Key_Status::NO_API_KEY !== $rtgodam_user_data['api_key_status']
		) {
			update_option( 'rtgodam_user_data', $no_key_data );
		}

		if ( $use_for_localize_array ) {
			return array(
				'currentUserId'    => $no_key_data['currentUserId'],
				'validApiKey'      => false,
				'apiKeyStatus'     => \RTGODAM\Inc\Enums\Api_Key_Status::NO_API_KEY,
				'userApiData'      => $no_key_data['user_data'],
				'timestamp'        => $no_key_data['timestamp'],
				'connectionStatus' => \RTGODAM\Inc\Enums\Connection_Status::NONE,
				'trialDaysLeft'    => null,
				'renewalUrl'       => \RTGODAM\Inc\Helpers\Connection::get_renewal_url(),
			);
		}

		return $no_key_data;
	}

	// At most one call to Central per request: later calls in the same request reuse
	// what the first one got, even if another request saved the same data meanwhile.
	static $checked_this_request = null;
	if ( null !== $checked_this_request && ! $force_refresh ) {
		$rtgodam_user_data = $checked_this_request;
	}

	$has_cached_data = is_array( $rtgodam_user_data ) && isset( $rtgodam_user_data['timestamp'] );
	$cache_age       = $has_cached_data ? time() - (int) $rtgodam_user_data['timestamp'] : PHP_INT_MAX;
	$retry_at        = $has_cached_data && isset( $rtgodam_user_data['retry_at'] ) ? (int) $rtgodam_user_data['retry_at'] : 0;

	// Time since the last attempt, successful or not. Checks that Central could not
	// answer don't move `timestamp`, so this is what tells whether WP-Cron is keeping up.
	$last_attempt = $has_cached_data ? (int) ( $rtgodam_user_data['checked_at'] ?? $rtgodam_user_data['timestamp'] ) : 0;
	$attempt_age  = $has_cached_data ? time() - $last_attempt : PHP_INT_MAX;

	// An expired key past its grace period is still re-checked, just rarely, so a
	// renewed subscription comes back on its own without a manual refresh.
	$refresh_after = $timeout;
	if ( \RTGODAM\Inc\Enums\Api_Key_Status::EXPIRED === $api_key_status && ! rtgodam_is_api_key_in_grace_period() ) {
		$refresh_after = max( $timeout, \RTGODAM\Inc\Helpers\Api_Key::EXPIRED_RECHECK_INTERVAL );
	}

	if ( $force_refresh ) {
		$should_verify = true;
	} elseif ( $retry_at ) {
		// Only while Central keeps failing: retry on the short delay. The next
		// successful check drops `retry_at`, which puts the site back on $refresh_after.
		$should_verify = time() >= $retry_at;
	} else {
		$should_verify = $cache_age > $refresh_after;
	}

	if ( null !== $checked_this_request && ! $force_refresh ) {
		$should_verify = false;
	}

	// Verifying can take a while on a cold Central cache, so serve the cached data and
	// let WP-Cron check instead of making this request (often a visitor's page load)
	// wait. Only when no attempt has been made for well past the refresh time, as on
	// sites where WP-Cron never runs, does the request check itself.
	$verify_inline = $should_verify && ! $force_refresh && ! wp_doing_cron();
	if ( $verify_inline && $attempt_age <= $refresh_after + \RTGODAM\Inc\Helpers\Api_Key::BACKGROUND_REFRESH_WINDOW ) {
		rtgodam_schedule_user_data_refresh();
		$should_verify = false;
	}

	$verify_timeout = $verify_inline ? \RTGODAM\Inc\Helpers\Api_Key::INLINE_VERIFY_TIMEOUT : \RTGODAM\Inc\Helpers\Api_Key::VERIFY_TIMEOUT;
	$result         = $should_verify ? rtgodam_verify_api_key( $api_key, false, $verify_timeout ) : null;

	if ( $should_verify && rtgodam_is_verification_unavailable( $result ) ) {
		$rtgodam_user_data = rtgodam_keep_user_data_after_failed_check( $api_key, $rtgodam_user_data );
	} elseif ( $should_verify ) {
		$valid_api_key = false;
		$user_data     = array();

		if ( is_wp_error( $result ) ) {
			// Preserve existing user data for expired/invalid keys.
			$existing_usage = get_option( 'rtgodam-usage', array() );
			if ( ! empty( $existing_usage ) && isset( $existing_usage[ $api_key ] ) ) {
				$user_data = is_object( $existing_usage[ $api_key ] ) ? (array) $existing_usage[ $api_key ] : $existing_usage[ $api_key ];
			}
		} else {
			$valid_api_key = true;
			$user_data     = $result['data'] ?? array();
		}

		$user_data['masked_api_key'] = rtgodam_mask_string( $api_key );

		// Get updated status after verification.
		$api_key_status = rtgodam_get_api_key_status();

		$rtgodam_user_data = array(
			'currentUserId'  => get_current_user_id(),
			'valid_api_key'  => $valid_api_key,
			'api_key_status' => $api_key_status,
			'user_data'      => $user_data,
		);

		$usage_data = rtgodam_get_usage_data();

		if ( ! is_wp_error( $usage_data ) ) {
			$rtgodam_user_data = array_merge( $rtgodam_user_data, $usage_data );

			// Check for exceeded limits and set error messages.
			$bandwidth_exceeded = isset( $usage_data['bandwidth_used'], $usage_data['total_bandwidth'] )
				&& $usage_data['bandwidth_used'] > $usage_data['total_bandwidth'];
			$storage_exceeded   = isset( $usage_data['storage_used'], $usage_data['total_storage'] )
				&& $usage_data['storage_used'] > $usage_data['total_storage'];

			if ( $storage_exceeded ) {
				$storage_percentage                         = $usage_data['total_storage'] > 0
					? number_format( ( $usage_data['storage_used'] / $usage_data['total_storage'] ) * 100, 1 )
					: '0';
				$rtgodam_user_data['storageBandwidthError'] = sprintf(
					/* translators: %s: storage usage percentage */
					__( 'Storage limit exceeded (%s%%). Please upgrade your plan to continue.', 'godam' ),
					$storage_percentage
				);
			} elseif ( $bandwidth_exceeded ) {
				$bandwidth_percentage                       = $usage_data['total_bandwidth'] > 0
					? number_format( ( $usage_data['bandwidth_used'] / $usage_data['total_bandwidth'] ) * 100, 1 )
					: '0';
				$rtgodam_user_data['storageBandwidthError'] = sprintf(
					/* translators: %s: bandwidth usage percentage */
					__( 'Bandwidth limit exceeded (%s%%). Please upgrade your plan to continue.', 'godam' ),
					$bandwidth_percentage
				);
			}
		} elseif ( is_wp_error( $usage_data ) && $valid_api_key ) {
			// Only show usage data fetch error if API key is valid.
			// API key errors are handled separately via apiKeyStatus.
			$rtgodam_user_data['storageBandwidthError'] = $usage_data->get_error_message();
		}

		$rtgodam_user_data['timestamp']  = time();
		$rtgodam_user_data['checked_at'] = $rtgodam_user_data['timestamp'];

		// Save the userData in wp_options.
		update_option( 'rtgodam_user_data', $rtgodam_user_data );
	}

	if ( $should_verify ) {
		$checked_this_request = $rtgodam_user_data;
	}

	// Ensure api_key_status is always present in the data.
	if ( ! isset( $rtgodam_user_data['api_key_status'] ) ) {
		$rtgodam_user_data['api_key_status'] = rtgodam_get_api_key_status();
	}

	if ( $use_for_localize_array ) {
		// Prepare the data for localizing scripts.
		$localized_array_data = array(
			'currentUserId' => $rtgodam_user_data['currentUserId'],
			'validApiKey'   => $rtgodam_user_data['valid_api_key'],
			'apiKeyStatus'  => $rtgodam_user_data['api_key_status'],
			'userApiData'   => $rtgodam_user_data['user_data'],
			'timestamp'     => $rtgodam_user_data['timestamp'],
		);

		if ( isset( $rtgodam_user_data['storageBandwidthError'] ) && ! empty( $rtgodam_user_data['storageBandwidthError'] ) ) {
			$localized_array_data['storageBandwidthError'] = $rtgodam_user_data['storageBandwidthError'];
		}

		// One status for every screen (connected, trial, expired, unreachable, none), with
		// the trial's days left and where to renew.
		$localized_array_data['connectionStatus'] = \RTGODAM\Inc\Helpers\Connection::get_status( $rtgodam_user_data );
		$localized_array_data['trialDaysLeft']    = \RTGODAM\Inc\Helpers\Connection::get_trial_days_left();
		$localized_array_data['renewalUrl']       = \RTGODAM\Inc\Helpers\Connection::get_renewal_url();

		// Use isset() instead of !empty() to allow 0 values.
		if ( isset( $rtgodam_user_data['storage_used'] ) ) {
			$localized_array_data['storageUsed'] = $rtgodam_user_data['storage_used'];
		}

		if ( isset( $rtgodam_user_data['total_storage'] ) ) {
			$localized_array_data['totalStorage'] = $rtgodam_user_data['total_storage'];
		}

		if ( isset( $rtgodam_user_data['bandwidth_used'] ) ) {
			$localized_array_data['bandwidthUsed'] = $rtgodam_user_data['bandwidth_used'];
		}

		if ( isset( $rtgodam_user_data['total_bandwidth'] ) ) {
			$localized_array_data['totalBandwidth'] = $rtgodam_user_data['total_bandwidth'];
		}

		return $localized_array_data;
	}

	return $rtgodam_user_data;
}

/**
 * Whether a verify result means Central could not answer (timeout, network error,
 * 5xx) rather than giving an answer about the key.
 *
 * @since 2.4.0
 *
 * @param array|\WP_Error $result Result of rtgodam_verify_api_key().
 *
 * @return bool
 */
function rtgodam_is_verification_unavailable( $result ) {
	if ( ! is_wp_error( $result ) ) {
		return false;
	}

	$error_data = $result->get_error_data();
	$status     = is_array( $error_data ) && isset( $error_data['status'] ) ? $error_data['status'] : \RTGODAM\Inc\Enums\HTTP_Status_Code::INTERNAL_SERVER_ERROR;

	return \RTGODAM\Inc\Enums\HTTP_Status_Code::INTERNAL_SERVER_ERROR === $status;
}

/**
 * Store the user data to use after a check Central could not answer.
 *
 * A key that verified as valid within Api_Key::LAST_KNOWN_GOOD_WINDOW keeps its
 * cached data and stays valid, so one slow or failed request no longer switches
 * GoDAM off. Otherwise the key is shown as `verification_failed`. Either way the
 * check is retried after Api_Key::RETRY_INTERVAL instead of a full refresh period,
 * until a check succeeds and the site goes back to the normal interval.
 * `timestamp` keeps the time of the last successful check, `checked_at` the time
 * of this attempt.
 *
 * @since 2.4.0
 *
 * @param string     $api_key  The stored API key.
 * @param array|bool $previous The cached user data, or false when there is none.
 *
 * @return array The user data now cached.
 */
function rtgodam_keep_user_data_after_failed_check( $api_key, $previous ) {
	$last_checked  = is_array( $previous ) && isset( $previous['timestamp'] ) ? (int) $previous['timestamp'] : 0;
	$was_valid     = is_array( $previous ) && ! empty( $previous['valid_api_key'] );
	$still_trusted = $was_valid
		&& \RTGODAM\Inc\Enums\Api_Key_Status::VALID === rtgodam_get_api_key_status()
		&& ( time() - $last_checked ) < \RTGODAM\Inc\Helpers\Api_Key::LAST_KNOWN_GOOD_WINDOW;

	if ( $still_trusted ) {
		$user_data = $previous;
	} else {
		$user_data = array(
			'currentUserId'  => get_current_user_id(),
			'valid_api_key'  => false,
			'api_key_status' => \RTGODAM\Inc\Enums\Api_Key_Status::VERIFICATION_FAILED,
			'user_data'      => array( 'masked_api_key' => rtgodam_mask_string( $api_key ) ),
			'timestamp'      => $last_checked,
		);
	}

	$user_data['checked_at'] = time();
	$user_data['retry_at']   = $user_data['checked_at'] + \RTGODAM\Inc\Helpers\Api_Key::RETRY_INTERVAL;

	update_option( 'rtgodam_user_data', $user_data );

	return $user_data;
}

/**
 * Queue a one-off WP-Cron refresh of the cached user data, unless one is queued.
 *
 * @since 2.4.0
 */
function rtgodam_schedule_user_data_refresh() {
	if ( ! wp_next_scheduled( 'rtgodam_refresh_user_data' ) ) {
		wp_schedule_single_event( time(), 'rtgodam_refresh_user_data' );
	}
}

add_action( 'rtgodam_refresh_user_data', 'rtgodam_get_user_data', 10, 0 );

/**
 * Get the licence preflight checks GoDAM Central flagged for this site.
 *
 * Central runs these checks on every `verify_api_key` call and returns them under
 * `preflight`. That response is already kept in the cached user data, so this makes
 * no remote request, and removing the API key (which drops the cache) clears them.
 *
 * The quota check is left out: `usage_limit_notices()` already warns about usage,
 * from fresher numbers and at a lower threshold.
 *
 * @since 2.3.2
 *
 * @see https://github.com/rtCamp/godam-core/issues/856
 *
 * @return array[] Checks with a `warn` or `fail` status, in the order Central sent them.
 */
function rtgodam_get_preflight_issues() {
	$user_data = rtgodam_get_user_data();

	if ( empty( $user_data['valid_api_key'] ) || empty( $user_data['user_data']['preflight']['checks'] ) ) {
		return array();
	}

	$issues = array();

	foreach ( (array) $user_data['user_data']['preflight']['checks'] as $check ) {
		if ( ! is_array( $check ) || 'check_quota' === ( $check['id'] ?? '' ) ) {
			continue;
		}

		if ( in_array( $check['status'] ?? '', array( 'warn', 'fail' ), true ) ) {
			$issues[] = $check;
		}
	}

	return $issues;
}

/**
 * Turn the source-video checks Central failed into a short message for the media item.
 *
 * Central's messages are diagnostics (HTTP codes, Python exceptions) written for
 * support, so the known checks get plain wording here. A check this plugin doesn't
 * know yet falls back to Central's message.
 *
 * When the video URL can't be reached, Central still reports the content-type and
 * size checks, but only to say they were skipped. They add nothing, so only the
 * reachability failure is kept in that case.
 *
 * @since 2.3.2
 *
 * @param array $results The `message.results` list from Central's HTTP 417 response.
 *
 * @return string What went wrong and what to do, or an empty string if no check failed.
 */
function rtgodam_get_preflight_failure_message( $results ) {
	$failed = array_filter(
		(array) $results,
		function ( $check ) {
			return is_array( $check ) && 'fail' === ( $check['status'] ?? '' );
		}
	);

	foreach ( $failed as $check ) {
		if ( 'check_source_reachable' === ( $check['id'] ?? '' ) ) {
			$failed = array( $check );
			break;
		}
	}

	// Central refuses every http:// source, and "make it publicly accessible" is the wrong fix for that.
	foreach ( $failed as $check ) {
		if ( false !== stripos( $check['message'] ?? '', "disallowed scheme 'http'" ) ) {
			return __( 'Only files served over HTTPS can be transcoded. Serve your media over https://.', 'godam' );
		}
	}

	$known = array(
		'check_source_reachable'    => __( 'This file couldn\'t be downloaded from your site. Make sure uploaded videos are publicly accessible.', 'godam' ),
		'check_source_content_type' => __( 'The file\'s link opens a web page instead of the video, often because of a login or media protection plugin.', 'godam' ),
		'check_source_size'         => __( 'The file is empty or too large. Try uploading it again.', 'godam' ),
	);

	$messages = array();

	foreach ( $failed as $check ) {
		$messages[] = $known[ $check['id'] ?? '' ] ?? ( $check['message'] ?? '' );
	}

	return sanitize_text_field( implode( ' ', array_unique( array_filter( $messages ) ) ) );
}

/**
 * Turn Central's refusal of a job (any 4xx answer) into a short message for the media item.
 *
 * Central refuses a job on purpose in two shapes: HTTP 417 with the source-file checks
 * that failed, or Frappe's standard error body for licence and account problems
 * (unknown licence, licence inactive, storage full, site not allowed). The known
 * reasons get plain wording; anything else falls back to Central's own message.
 *
 * @since 2.3.2
 *
 * @see https://github.com/rtCamp/godam-core/issues/856
 *
 * @param int   $status_code HTTP status of Central's answer.
 * @param array $body        Central's decoded JSON answer.
 *
 * @return array{code: string, message: string} Error code (`preflight_failed` for the
 *                                              source-file checks, `job_refused` otherwise)
 *                                              and message, or empty strings when the
 *                                              answer is not a refusal.
 */
function rtgodam_get_job_refusal( $status_code, $body ) {
	$none = array(
		'code'    => '',
		'message' => '',
		'detail'  => '',
	);

	// 408 and 429 are transient (timeout, rate limit), not a refusal: retrying can work.
	if ( $status_code < 400 || $status_code >= 500 || in_array( $status_code, array( 408, 429 ), true ) ) {
		return $none;
	}

	$body = is_array( $body ) ? $body : array();

	if ( ! empty( $body['message']['has_failures'] ) ) {
		$results = $body['message']['results'] ?? array();
		$message = rtgodam_get_preflight_failure_message( $results );

		return '' === $message ? $none : array(
			'code'    => 'preflight_failed',
			'message' => $message,
			'detail'  => rtgodam_get_preflight_failure_detail( $results ),
		);
	}

	$reason = rtgodam_get_frappe_error_message( $body );

	// Central can quote the API key ("Could not find License: <key>"). The plugin never
	// shows it in full, so mask it as GoDAM settings does.
	$api_key = (string) get_option( 'rtgodam-api-key', '' );
	if ( '' !== $api_key ) {
		$reason = str_replace( $api_key, rtgodam_mask_string( $api_key ), $reason );
	}

	$known = array(
		// An unknown key fails Central's link check (HTTP 417) before its own 404 "Invalid License".
		'Could not find License' => __( 'This site\'s API key wasn\'t recognised. Check the key in GoDAM settings.', 'godam' ),
		'Invalid License'        => __( 'This site\'s API key wasn\'t recognised. Check the key in GoDAM settings.', 'godam' ),
		'License Inactive'       => __( 'Your GoDAM licence is inactive. Renew your plan to transcode new uploads.', 'godam' ),
		'Storage limit exceeded' => __( 'Your GoDAM storage is full. Upgrade your plan or delete unused files.', 'godam' ),
	);

	// Not in $known: its message names this site, so it's only built when it's needed.
	$message = rtgodam_is_site_not_allowlisted( $reason ) ? rtgodam_get_site_not_allowlisted_message() : '';

	foreach ( '' === $message ? $known : array() as $needle => $plain ) {
		if ( false !== stripos( $reason, $needle ) ) {
			$message = $plain;
			break;
		}
	}

	if ( '' === $message ) {
		$message = '' !== $reason ? $reason : __( 'This file can\'t be transcoded.', 'godam' );
	}

	$message = sanitize_text_field( $message );
	$detail  = sanitize_text_field( $reason );

	return array(
		'code'    => 'job_refused',
		'message' => $message,
		// Only worth keeping when it says something the plain message doesn't.
		'detail'  => $detail === $message ? '' : $detail,
	);
}

/**
 * Central's own messages for the source-file checks that failed, for support.
 *
 * Follows rtgodam_get_preflight_failure_message(): when the URL can't be reached, only
 * that check is kept.
 *
 * @since 2.3.2
 *
 * @param array $results The `message.results` list from Central's HTTP 417 response.
 *
 * @return string The failing checks' messages, or an empty string.
 */
function rtgodam_get_preflight_failure_detail( $results ) {
	$failed = array_values(
		array_filter(
			(array) $results,
			function ( $check ) {
				return is_array( $check ) && 'fail' === ( $check['status'] ?? '' );
			}
		)
	);

	foreach ( $failed as $check ) {
		if ( 'check_source_reachable' === ( $check['id'] ?? '' ) ) {
			$failed = array( $check );
			break;
		}
	}

	return sanitize_text_field( implode( ' ', array_filter( array_column( $failed, 'message' ) ) ) );
}

/**
 * Read the human message out of a Frappe error body.
 *
 * Frappe sends it JSON-encoded twice in `_server_messages`; `exception` carries it too,
 * after the exception class name.
 *
 * @since 2.3.2
 *
 * @param array $body Central's decoded JSON answer.
 *
 * @return string The message, or an empty string.
 */
function rtgodam_get_frappe_error_message( $body ) {
	if ( ! empty( $body['_server_messages'] ) && is_string( $body['_server_messages'] ) ) {
		$messages = json_decode( $body['_server_messages'], true );
		$first    = is_array( $messages ) && isset( $messages[0] ) ? json_decode( (string) $messages[0], true ) : null;

		if ( is_array( $first ) && ! empty( $first['message'] ) ) {
			return wp_strip_all_tags( (string) $first['message'] );
		}
	}

	if ( ! empty( $body['exception'] ) && is_string( $body['exception'] ) ) {
		$parts = explode( ': ', $body['exception'], 2 );

		return trim( $parts[1] ?? $parts[0] );
	}

	return '';
}

/**
 * Mark an attachment as failed when Central refused its job.
 *
 * A refusal (any 4xx answer) is deliberate: the source file failed Central's checks,
 * or the licence, storage or site isn't allowed to transcode. Before this the plugin
 * kept no status for it, so the admin was never told why the file didn't transcode.
 * Retrying sends the same request, so the attachment is also dropped from the 5xx
 * retry queue in case an earlier attempt put it there.
 *
 * @since 2.3.2
 *
 * @see https://github.com/rtCamp/godam-core/issues/856
 *
 * @param int            $attachment_id ID of attachment.
 * @param array|WP_Error $response      Response from the Transcoder Job request.
 *
 * @return bool Whether the response was a refusal (and was recorded).
 */
function rtgodam_record_job_refusal( $attachment_id, $response ) {
	if ( is_wp_error( $response ) ) {
		return false;
	}

	$refusal = rtgodam_get_job_refusal(
		intval( wp_remote_retrieve_response_code( $response ) ),
		json_decode( wp_remote_retrieve_body( $response ), true )
	);

	if ( '' === $refusal['code'] ) {
		return false;
	}

	update_post_meta( $attachment_id, 'rtgodam_transcoding_status', 'failed' );
	update_post_meta( $attachment_id, 'rtgodam_transcoding_error_code', $refusal['code'] );
	update_post_meta( $attachment_id, 'rtgodam_transcoding_error_msg', $refusal['message'] );
	// Central's own wording, for support: the plain message above can't carry every cause.
	update_post_meta( $attachment_id, 'rtgodam_transcoding_error_detail', $refusal['detail'] );
	delete_post_meta( $attachment_id, 'rtgodam_transcoding_failure_reason' );

	rtgodam_remove_from_retry_queue( $attachment_id );

	return true;
}

/**
 * Remove an attachment from the 5xx retry queue.
 *
 * Entries are keyed by attachment ID, but legacy ones are numerically indexed (see the
 * 5xx branch of wp_media_transcoding()), so a key can hold another attachment. The
 * embedded attachment_id decides; the key only counts for an entry without one.
 *
 * @since 2.3.2
 *
 * @param int $attachment_id ID of attachment.
 *
 * @return void
 */
function rtgodam_remove_from_retry_queue( $attachment_id ) {
	$failed_transcoding_attachments = get_option( 'rtgodam-failed-transcoding-attachments', array() );
	$remaining                      = array_filter(
		(array) $failed_transcoding_attachments,
		function ( $entry, $key ) use ( $attachment_id ) {
			$entry_id = is_array( $entry ) && isset( $entry['attachment_id'] ) ? $entry['attachment_id'] : $key;

			return (int) $entry_id !== (int) $attachment_id;
		},
		ARRAY_FILTER_USE_BOTH
	);

	if ( count( $remaining ) !== count( (array) $failed_transcoding_attachments ) ) {
		update_option( 'rtgodam-failed-transcoding-attachments', $remaining );
	}
}

/**
 * Whether Central refused a job because of the plan: storage full or licence inactive.
 *
 * @since 2.3.2
 *
 * @param string $detail Central's own wording, from `rtgodam_transcoding_error_detail`.
 *
 * @return bool
 */
function rtgodam_refusal_needs_plan( $detail ) {
	return false !== stripos( (string) $detail, 'Storage limit exceeded' ) || false !== stripos( (string) $detail, 'License Inactive' );
}

/**
 * Whether Central turned this site away because it isn't on the licence's Site Allowlist.
 *
 * Central answers "Site is not whitelisted" when verifying the key, and "Site Whitelisting
 * is enabled and … is not whitelisted" when refusing a job.
 *
 * @since n.e.x.t
 *
 * @param string $reason Central's own wording.
 *
 * @return bool
 */
function rtgodam_is_site_not_allowlisted( $reason ) {
	return false !== stripos( (string) $reason, 'not whitelisted' );
}

/**
 * Where a customer adds this site to their Site Allowlist, and the guide that explains it.
 *
 * @since n.e.x.t
 *
 * @return array{sites_url: string, doc_url: string}
 */
function rtgodam_get_site_allowlist_help() {
	$help = array(
		'sites_url' => RTGODAM_API_BASE . '/web/sites',
		'doc_url'   => 'https://godam.io/docs/central/sites-in-godam-central/#h-4-site-whitelisting',
	);

	/**
	 * Filters the links shown when this site isn't on the GoDAM Site Allowlist.
	 *
	 * @since n.e.x.t
	 *
	 * @param array{sites_url: string, doc_url: string} $help The Sites page in GoDAM Central, and its guide.
	 */
	$help = (array) apply_filters( 'rtgodam_site_allowlist_help', $help );

	return array(
		'sites_url' => (string) ( $help['sites_url'] ?? '' ),
		'doc_url'   => (string) ( $help['doc_url'] ?? '' ),
	);
}

/**
 * The message shown when this site isn't on the GoDAM Site Allowlist.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function rtgodam_get_site_not_allowlisted_message() {
	$host = (string) wp_parse_url( get_site_url(), PHP_URL_HOST );

	return '' !== $host
		/* translators: %s: this site's domain, e.g. example.com. */
		? sprintf( __( '%s isn\'t on your GoDAM Site Allowlist. An owner or manager can add it in GoDAM Central under Sites > Site Allowlist.', 'godam' ), $host )
		: __( 'This site isn\'t on your GoDAM Site Allowlist. An owner or manager can add it in GoDAM Central under Sites > Site Allowlist.', 'godam' );
}

/**
 * Whether an attachment's failure is Central refusing its job (see rtgodam_record_job_refusal()).
 *
 * @since 2.3.2
 *
 * @param string $error_code The attachment's `rtgodam_transcoding_error_code`.
 *
 * @return bool
 */
function rtgodam_is_job_refusal( $error_code ) {
	return in_array( $error_code, array( 'preflight_failed', 'job_refused' ), true );
}

/**
 * Error code the plugin stores while a file waits in the 5xx retry queue.
 *
 * @since 2.11.0
 */
const RTGODAM_RETRY_QUEUED_CODE = 'retry_queued';

/**
 * Error code the plugin stores once every automatic retry has failed.
 *
 * @since 2.11.0
 */
const RTGODAM_RETRIES_EXHAUSTED_CODE = 'retries_exhausted';

/**
 * Why GoDAM Central says an accepted job failed, keyed by the `failure_reason` code its
 * callback sends, with the next step for each.
 *
 * Central's own wording is English only, so the plugin keeps a translated copy. A missing
 * or unrecognised code reads as `unknown`.
 *
 * Next steps: `upload_smaller` and `upload_different` (replace the file), `retry`,
 * `settings` (check the API key), `upgrade` (plan page), `retry_support` (retry, then
 * contact support).
 *
 * @since 2.11.0
 *
 * @see https://github.com/rtCamp/godam-core/issues/1887
 * @see https://github.com/rtCamp/godam-core/pull/1969
 *
 * @return array<string, array{message: string, action: string}>
 */
function rtgodam_get_transcoding_failure_reasons() {
	return array(
		'oom'           => array(
			'message' => __( 'The file needed more memory than processing allows. Try a smaller or lower-resolution file.', 'godam' ),
			'action'  => 'upload_smaller',
		),
		'timeout'       => array(
			'message' => __( 'Processing took too long and was stopped.', 'godam' ),
			'action'  => 'retry',
		),
		'download'      => array(
			'message' => __( 'We couldn\'t download the source file.', 'godam' ),
			'action'  => 'retry',
		),
		'transcode'     => array(
			'message' => __( 'We couldn\'t process the file. It may be damaged or in a format we don\'t support.', 'godam' ),
			'action'  => 'upload_different',
		),
		'upload'        => array(
			'message' => __( 'We couldn\'t save the processed file to storage.', 'godam' ),
			'action'  => 'retry',
		),
		'license'       => array(
			'message' => __( 'The license is invalid or inactive.', 'godam' ),
			'action'  => 'settings',
		),
		'storage_limit' => array(
			'message' => __( 'Your plan\'s storage limit has been reached.', 'godam' ),
			'action'  => 'upgrade',
		),
		'unknown'       => array(
			'message' => __( 'Something went wrong while processing the file.', 'godam' ),
			'action'  => 'retry_support',
		),
	);
}

/**
 * Why GoDAM Central couldn't make a document's preview, keyed by the error code its
 * callback sends, with the next step and whether retrying can help.
 *
 * Same wording as GoDAM's own media page (getFailureReason() in godam-core). The original
 * file stays in the media library either way; only the preview is missing.
 *
 * @since 2.11.0
 *
 * @return array<string, array{message: string, action: string, retryable: bool}>
 */
function rtgodam_get_document_failure_reasons() {
	return array(
		'DOCUMENT_ENCRYPTED'         => array(
			'message'   => __( 'This document is password protected, so no preview could be generated. Remove the password and upload it again.', 'godam' ),
			'action'    => '',
			'retryable' => false,
		),
		'DOCUMENT_TOO_LARGE'         => array(
			'message'   => __( 'This document is too large to generate a preview. The original file is still available to download.', 'godam' ),
			'action'    => '',
			'retryable' => false,
		),
		'DOCUMENT_UNSUPPORTED_TYPE'  => array(
			'message'   => __( 'This file type isn\'t supported for preview. The original file is still available to download.', 'godam' ),
			'action'    => '',
			'retryable' => false,
		),
		'DOCUMENT_PROCESSING_FAILED' => array(
			'message'   => __( 'We couldn\'t generate a preview for this document. The original file is still available to download.', 'godam' ),
			'action'    => 'retry',
			'retryable' => true,
		),
	);
}

/**
 * Save why a transcode failed, from a GoDAM Central callback.
 *
 * Central names a reason code on every Failed update, in both the main callback and the
 * status callback (`unknown` when it has none), and "" on progress updates
 * (godam-core#1969). The two callbacks can arrive in either order, so an empty one keeps a
 * reason already saved rather than wiping it. A new job clears the reason when it is sent.
 *
 * @since 2.11.0
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $reason        The `failure_reason` Central sent; empty when none.
 *
 * @return bool True when a reason was saved.
 */
function rtgodam_save_transcoding_failure_reason( $attachment_id, $reason ) {
	$reason = sanitize_key( (string) $reason );

	if ( empty( $attachment_id ) || '' === $reason ) {
		return false;
	}

	update_post_meta( $attachment_id, 'rtgodam_transcoding_failure_reason', $reason );

	return true;
}

/**
 * Where a customer opens a support ticket.
 *
 * @since 2.11.0
 *
 * @return string
 */
function rtgodam_get_support_url() {
	/**
	 * Filters the Contact support link shown with failed transcodes.
	 *
	 * @since 2.11.0
	 *
	 * @param string $url Support URL.
	 */
	return (string) apply_filters( 'rtgodam_support_url', 'https://app.godam.io/helpdesk/my-tickets' );
}

/**
 * Describe why an attachment's transcode failed or seems stuck, and what to do next.
 *
 * The one place the list view, grid view, attachment details panel and status route read
 * from, so all of them say the same thing. Every message is the plugin's own translated
 * text, except a refusal's, which stays as recorded (rtgodam_record_job_refusal()): callers
 * that can show it to someone who can't edit the file must mask it, as they do today.
 * Central's raw error text is never returned.
 *
 * @since 2.11.0
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return array{kind: string, code: string, message: string, action: string, support: bool, retryable?: bool}|null
 *         Null when the file isn't failed or stuck. `kind` is `refusal`, `retrying`,
 *         `retries_exhausted`, `site`, `failed` (Central's reason) or `stalled`.
 *         `retryable` is false when retranscoding would fail the same way again (a
 *         password-protected, oversized or unsupported document).
 */
function rtgodam_get_transcoding_failure( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	if ( ! $attachment_id ) {
		return null;
	}

	/** This action is documented in admin/godam-transcoder-functions.php */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$status     = strtolower( (string) get_post_meta( $attachment_id, 'rtgodam_transcoding_status', true ) );
		$error_code = (string) get_post_meta( $attachment_id, 'rtgodam_transcoding_error_code', true );

		if ( 'failed' === $status ) {
			return rtgodam_describe_failed_transcode( $attachment_id, $error_code );
		}

		return rtgodam_describe_stalled_transcode( $attachment_id, $status );
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}
}

/**
 * The failure description for an attachment whose status is `failed`.
 *
 * @since 2.11.0
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $error_code    Its `rtgodam_transcoding_error_code`.
 *
 * @return array{kind: string, code: string, message: string, action: string, support: bool, retryable?: bool}
 */
function rtgodam_describe_failed_transcode( $attachment_id, $error_code ) {
	if ( rtgodam_is_job_refusal( $error_code ) ) {
		$detail = (string) get_post_meta( $attachment_id, 'rtgodam_transcoding_error_detail', true );
		$msg    = (string) get_post_meta( $attachment_id, 'rtgodam_transcoding_error_msg', true );

		return array(
			'kind'    => 'refusal',
			'code'    => $error_code,
			'message' => '' !== $msg ? $msg : __( 'This file can\'t be transcoded.', 'godam' ),
			// Central refuses the same file again until the plan or the allowlist changes, so
			// only those get a next step; otherwise its reason says it all.
			'action'  => rtgodam_refusal_needs_plan( $detail ) ? 'upgrade' : ( rtgodam_is_site_not_allowlisted( $detail ) ? 'allowlist' : '' ),
			'support' => false,
		);
	}

	// Files queued by older versions have no code while they wait in the queue.
	$queued = RTGODAM_RETRY_QUEUED_CODE === $error_code
		|| ( '' === $error_code && rtgodam_is_in_retry_queue( $attachment_id ) );

	if ( $queued ) {
		return array(
			'kind'    => 'retrying',
			'code'    => RTGODAM_RETRY_QUEUED_CODE,
			'message' => __( 'Couldn\'t reach GoDAM. Retrying automatically.', 'godam' ),
			'action'  => '',
			'support' => false,
		);
	}

	if ( RTGODAM_RETRIES_EXHAUSTED_CODE === $error_code ) {
		$max_retries = class_exists( '\RTGODAM\Inc\Cron_Jobs\Retranscode_Failed_Media' )
			? \RTGODAM\Inc\Cron_Jobs\Retranscode_Failed_Media::MAX_RETRY_ATTEMPTS
			: 3;

		return array(
			'kind'    => 'retries_exhausted',
			'code'    => RTGODAM_RETRIES_EXHAUSTED_CODE,
			// translators: %d is the number of automatic retries.
			'message' => sprintf( _n( 'Failed after %d retry.', 'Failed after %d retries.', $max_retries, 'godam' ), $max_retries ),
			'action'  => 'retry',
			'support' => true,
		);
	}

	// The plugin's own check found HTTP authentication on the site: its message says what to do.
	if ( 'http_auth_enabled' === $error_code ) {
		return array(
			'kind'    => 'site',
			'code'    => $error_code,
			'message' => __( 'HTTP authentication is enabled on your site, preventing transcoding.', 'godam' ),
			'action'  => 'retry',
			'support' => false,
		);
	}

	// A document Central couldn't make a preview for. Its error code is more specific than
	// `failure_reason` (Central sends `transcode` for all of them), and says whether retrying
	// can help: a password-protected, oversized or unsupported file fails the same way again.
	$documents = rtgodam_get_document_failure_reasons();

	if ( isset( $documents[ $error_code ] ) ) {
		return array(
			'kind'      => 'failed',
			'code'      => $error_code,
			'message'   => $documents[ $error_code ]['message'],
			'action'    => $documents[ $error_code ]['action'],
			'support'   => false,
			'retryable' => $documents[ $error_code ]['retryable'],
		);
	}

	// Central accepted the job, then it failed. Its callback says why in `failure_reason`.
	$reasons = rtgodam_get_transcoding_failure_reasons();
	$reason  = (string) get_post_meta( $attachment_id, 'rtgodam_transcoding_failure_reason', true );

	if ( ! isset( $reasons[ $reason ] ) ) {
		$reason = 'unknown';
	}

	return array(
		'kind'    => 'failed',
		'code'    => $reason,
		'message' => $reasons[ $reason ]['message'],
		'action'  => $reasons[ $reason ]['action'],
		'support' => 'retry_support' === $reasons[ $reason ]['action'],
	);
}

/**
 * The failure description for a job Central accepted but hasn't reported on for a day.
 *
 * Central may never call back (a site firewall, the site offline), and the file would say
 * "queued" or "transcoding" forever.
 *
 * @since 2.11.0
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $status        Its `rtgodam_transcoding_status`, lowercased.
 *
 * @return array{kind: string, code: string, message: string, action: string, support: bool, retryable?: bool}|null
 */
function rtgodam_describe_stalled_transcode( $attachment_id, $status ) {
	if ( ! in_array( $status, array( 'queued', 'downloading', 'downloaded', 'transcoding' ), true ) ) {
		return null;
	}

	if ( empty( get_post_meta( $attachment_id, 'rtgodam_transcoding_job_id', true ) )
		|| ! empty( get_post_meta( $attachment_id, 'rtgodam_transcoded_url', true ) ) ) {
		return null;
	}

	$last_update = intval( get_post_meta( $attachment_id, 'rtgodam_transcoding_status_updated', true ) );

	// Jobs sent by older versions have no time stored: the upload time is the best guess.
	if ( ! $last_update ) {
		$last_update = intval( get_post_time( 'U', true, $attachment_id ) );
	}

	/**
	 * Filters how long a job can go without word from Central before it's shown as stuck.
	 *
	 * @since 2.11.0
	 *
	 * @param int $seconds       Seconds. Default one day.
	 * @param int $attachment_id Attachment ID.
	 */
	$stalled_after = (int) apply_filters( 'rtgodam_transcoding_stalled_after', DAY_IN_SECONDS, $attachment_id );

	if ( ! $last_update || time() - $last_update < $stalled_after ) {
		return null;
	}

	return array(
		'kind'    => 'stalled',
		'code'    => 'stalled',
		'message' => __( 'This is taking longer than expected.', 'godam' ),
		'action'  => 'retry',
		'support' => true,
	);
}

/**
 * Whether an attachment waits in the 5xx retry queue.
 *
 * @since 2.11.0
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return bool
 */
function rtgodam_is_in_retry_queue( $attachment_id ) {
	foreach ( (array) get_option( 'rtgodam-failed-transcoding-attachments', array() ) as $key => $entry ) {
		$entry_id = is_array( $entry ) && isset( $entry['attachment_id'] ) ? $entry['attachment_id'] : $key;

		if ( (int) $entry_id === (int) $attachment_id ) {
			return true;
		}
	}

	return false;
}

/**
 * The fields the media library needs to show a failed or stuck transcode, for one viewer.
 *
 * A refusal's message can be Central's own wording, which can carry URLs, so only someone
 * who can edit the file sees it.
 *
 * @since 2.11.0
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return array Empty when the file isn't failed or stuck. Otherwise rtgodam_get_transcoding_failure()'s
 *               fields, plus `support_url`, `next_step`, `next_step_url`, `help_text` and `help_url`.
 */
function rtgodam_get_transcoding_failure_for_display( $attachment_id ) {
	$failure = rtgodam_get_transcoding_failure( $attachment_id );

	if ( null === $failure ) {
		return array();
	}

	if ( 'refusal' === $failure['kind'] && ! current_user_can( 'edit_post', $attachment_id ) ) {
		$failure['message'] = __( 'This file can\'t be transcoded.', 'godam' );
	}

	$failure['support_url'] = $failure['support'] ? rtgodam_get_support_url() : '';

	$next_step                = rtgodam_get_transcoding_next_step( $failure['action'] );
	$failure['next_step']     = $next_step['text'];
	$failure['next_step_url'] = $next_step['url'];

	$help                 = rtgodam_get_transcoding_help( $failure['code'] );
	$failure['help_text'] = $help['text'];
	$failure['help_url']  = $help['url'];

	return $failure;
}

/**
 * A guide for a failure that a firewall in front of the site can cause, as a link.
 *
 * Central fetches the source file from the site and calls back to it when it's done. A
 * firewall, a Cloudflare country rule or a security plugin that blocks Central's IPs breaks
 * both: the download fails, or the file waits for a callback that never comes.
 *
 * @since n.e.x.t
 *
 * @param string $code A failure's `code`, from rtgodam_get_transcoding_failure().
 *
 * @return array{text: string, url: string} Empty strings when no guide applies.
 */
function rtgodam_get_transcoding_help( $code ) {
	if ( ! in_array( $code, array( 'stalled', 'download' ), true ) ) {
		return array(
			'text' => '',
			'url'  => '',
		);
	}

	/**
	 * Filters the guide linked when a firewall may be blocking GoDAM from the site.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $url  Guide URL.
	 * @param string $code The failure's code: `stalled` or `download`.
	 */
	$url = (string) apply_filters( 'rtgodam_firewall_help_url', 'https://godam.io/docs/central/ip-whitelisting/', $code );

	return array(
		'text' => '' !== $url ? __( 'Is a firewall blocking GoDAM?', 'godam' ) : '',
		'url'  => $url,
	);
}

/**
 * What the customer should do about a failed transcode, as one line and an optional link.
 *
 * @since 2.11.0
 *
 * @param string $action A next step from rtgodam_get_transcoding_failure().
 *
 * @return array{text: string, url: string}
 */
function rtgodam_get_transcoding_next_step( $action ) {
	switch ( $action ) {
		case 'upload_smaller':
			return array(
				'text' => __( 'Upload a smaller file.', 'godam' ),
				'url'  => '',
			);
		case 'upload_different':
			return array(
				'text' => __( 'Upload a different file.', 'godam' ),
				'url'  => '',
			);
		case 'retry':
			return array(
				'text' => __( 'Retranscode to try again.', 'godam' ),
				'url'  => '',
			);
		case 'retry_support':
			return array(
				'text' => __( 'Retranscode to try again, and contact support if it keeps failing.', 'godam' ),
				'url'  => '',
			);
		case 'settings':
			return array(
				'text' => __( 'Check your GoDAM settings', 'godam' ),
				'url'  => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=rtgodam_settings#api-key' ) : '',
			);
		case 'upgrade':
			return array(
				'text' => __( 'Upgrade plan', 'godam' ),
				'url'  => 'https://app.godam.io/web/billing?tab=Plans',
			);
		case 'allowlist':
			return array(
				'text' => __( 'Add this site to your Site Allowlist', 'godam' ),
				'url'  => rtgodam_get_site_allowlist_help()['sites_url'],
			);
		default:
			return array(
				'text' => '',
				'url'  => '',
			);
	}
}

/**
 * Get the storage and bandwidth usage data.
 *
 * @return array|WP_Error
 */
function rtgodam_get_usage_data() {

	$api_key = get_option( 'rtgodam-api-key', '' );

	if ( empty( $api_key ) ) {
		return new \WP_Error( 'rtgodam_api_error', __( 'API key not found ( try refreshing the page )', 'godam' ) );
	}

	$endpoint = RTGODAM_API_BASE . '/api/method/godam_core.api.stats.get_bandwidth_and_storage';

	// Prepare request body with API key.
	$request_body = array(
		'api_key' => $api_key,
	);

	$args = array(
		'body'    => wp_json_encode( $request_body ),
		'headers' => array(
			'Content-Type' => 'application/json',
		),
	);

	// Use vip_safe_wp_remote_post as primary and wp_safe_remote_post as fallback.
	if ( function_exists( 'vip_safe_wp_remote_post' ) ) {
		$response = vip_safe_wp_remote_post( $endpoint, $args, 3, 3 );
	} else {
		$response = wp_safe_remote_post( $endpoint, $args );
	}

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$body = wp_remote_retrieve_body( $response );

	$data = json_decode( $body, true );

	// Validate response structure.
	if ( ! isset( $data['message'] ) || ! isset( $data['message']['storage_used'] ) || ! isset( $data['message']['bandwidth_used'] ) ) {
		return new \WP_Error( 'rtgodam_api_error', __( 'Error fetching data for storage and bandwidth ( remove and add again the API key to get usage analytics )', 'godam' ) );
	}

	return array(
		'storage_used'    => floatval( $data['message']['storage_used'] ?? 0 ),
		'total_storage'   => floatval( $data['message']['total_storage'] ?? 0 ),
		'bandwidth_used'  => floatval( $data['message']['bandwidth_used'] ?? 0 ),
		'total_bandwidth' => floatval( $data['message']['total_bandwidth'] ?? 0 ),
	);
}

/**
 * Check if the api key is valid.
 *
 * @return bool
 */
function rtgodam_is_api_key_valid() {
	$user_data = rtgodam_get_user_data();

	return ! empty( $user_data['valid_api_key'] ) ? true : false;
}

/**
 * Resolve whether GoDAM's WordPress media-library admin UI is enabled.
 *
 * "Additive mode" lets GoDAM coexist with another DAM/media plugin by
 * suppressing GoDAM's media-library takeover (folder UI, "Manage Media"
 * button, search override, attachment-browser folder/date filters) while
 * leaving blocks, the front-end player, analytics, transcoding, REST, the
 * GoDAM media-modal tab, and GoDAM's own admin pages intact.
 *
 * The single "enable folder organization" toggle (`general.enable_folder_organization`)
 * is GoDAM's media-library integration master switch; turning it off runs GoDAM in
 * additive mode. This helper resolves that toggle with the code-level overrides.
 *
 * Resolution precedence (code-level is authoritative):
 *  1. A defined, truthy `RTGODAM_DISABLE_MEDIA_LIBRARY_UI` constant forces it
 *     off and cannot be overridden.
 *  2. Otherwise the `rtgodam-settings` → general → `enable_folder_organization`
 *     option (default `true`).
 *  3. The `rtgodam_enable_media_library_ui` filter can override the option value.
 *
 * @since 1.11.2
 *
 * @return bool True when the media-library UI should load (default), false in additive mode.
 */
function rtgodam_is_media_library_ui_enabled() {
	if ( defined( 'RTGODAM_DISABLE_MEDIA_LIBRARY_UI' ) && RTGODAM_DISABLE_MEDIA_LIBRARY_UI ) {
		return false;
	}

	$settings = get_option( 'rtgodam-settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	$general_settings = $settings['general'] ?? array();
	if ( ! is_array( $general_settings ) ) {
		$general_settings = array();
	}

	$enabled = $general_settings['enable_folder_organization'] ?? true;

	/**
	 * Filters whether GoDAM's media-library admin UI is enabled.
	 *
	 * Code-level override for coexistence deployments when the disabling
	 * constant is not set. Return false to run GoDAM in additive mode
	 * (suppress the media-library takeover).
	 *
	 * @since 1.11.2
	 *
	 * @param bool $enabled Whether the media-library UI is enabled.
	 */
	return (bool) apply_filters( 'rtgodam_enable_media_library_ui', $enabled );
}

/**
 * Check whether the media-library UI value is forced from code.
 *
 * Used to render the dashboard toggle as locked ("managed in code") so an
 * admin can't fight a code-level value set via the constant or the
 * `rtgodam_enable_media_library_ui` filter.
 *
 * The filter only counts as "managing" the value when it actually overrides the
 * stored option — a passthrough or observe-only hook (e.g. logging) must not lock
 * the toggle for a setting no code really controls.
 *
 * @since 1.11.2
 *
 * @return bool True when the constant is defined-truthy, or a filter changes the stored value.
 */
function rtgodam_is_media_library_ui_code_managed() {
	if ( defined( 'RTGODAM_DISABLE_MEDIA_LIBRARY_UI' ) && RTGODAM_DISABLE_MEDIA_LIBRARY_UI ) {
		return true;
	}

	if ( ! has_filter( 'rtgodam_enable_media_library_ui' ) ) {
		return false;
	}

	$settings = get_option( 'rtgodam-settings', array() );
	$general  = is_array( $settings ) && isset( $settings['general'] ) && is_array( $settings['general'] )
		? $settings['general']
		: array();
	$stored   = (bool) ( $general['enable_folder_organization'] ?? true );

	// Locked only if the filter resolves to something other than the stored option.
	return rtgodam_is_media_library_ui_enabled() !== $stored;
}

/**
 * Checks if the given filename is an audio file based on its name.
 *
 * Note: The files created by uppy webcam, screen capture, and audio plugin are in the same format. So we are checking the filename to determine if it's an audio file.
 *
 * @since 1.4.1
 *
 * @param string $filename The name of the file to check.
 *
 * @return bool True if the file is an audio file, false otherwise.
 */
function godam_is_audio_file_by_name( $filename ) {
	// Extract only the basename (ignores full path).
	$basename = basename( $filename );

	// Check if 'audio' appears in the filename (case-insensitive).
	return stripos( $basename, 'audio' ) !== false;
}

/**
 * Check if the given file is an audio file.
 *
 * @since 1.6.0
 *
 * @param string $file_path_or_url The file path or URL to check.
 *
 * @return bool True if the file is an audio file, false otherwise.
 */
function godam_is_audio_file( $file_path_or_url ) {
	if ( empty( $file_path_or_url ) || ! is_string( $file_path_or_url ) ) {
		return false;
	}

	$file_type = wp_check_filetype( $file_path_or_url );
	$mime_type = ! empty( $file_type['type'] ) ? $file_type['type'] : '';

	// Check if the MIME type indicates an audio file.
	if ( ! empty( $mime_type ) && str_starts_with( $mime_type, 'audio/' ) ) {
		return true;
	}

	// Container formats that can hold both audio and video.
	// These require filename-based detection to distinguish audio from video.
	$container_formats = array( 'webm', 'mp4' );

	// Handle ambiguous container formats that might be audio.
	// Browser-specific behavior:
	// - Chromium (Chrome, Edge): Saves both video and audio as .webm
	// - Firefox: Saves audio as .ogg, video as .webm
	// - Safari: Saves both audio and video as .mp4
	// We check the filename for 'audio' keyword to determine if it's an audio file.
	if ( in_array( $file_type['ext'], $container_formats, true ) && godam_is_audio_file_by_name( $file_path_or_url ) ) {
		return true;
	}

	return false;
}

/**
 * Document formats the Document block can display, as MIME type => primary extension.
 *
 * Mirrors GoDAM Central's own allowlist (`godam_core/api/media.py::OFFICE_DOCUMENT_MIMES`)
 * plus `application/pdf`. Central converts everything except PDF to a preview PDF, so the
 * block only ever renders a PDF whatever the author uploaded — but the *upload* has to be
 * accepted here first, and the transcoder has to label the job `document` rather than `pdf`.
 *
 * This is the single source of truth on the PHP side; the editor's copy lives in
 * assets/src/blocks/godam-pdf/constants.js and the two are asserted equal by
 * tests/php/DocumentSupportTest.php.
 *
 * @since 2.2.0
 *
 * @return array<string, string> MIME type => primary file extension.
 */
function rtgodam_get_supported_document_types() {
	return array(
		'application/pdf'                                 => 'pdf',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
		'application/msword'                              => 'doc',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
		'application/vnd.ms-excel'                        => 'xls',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
		'application/vnd.ms-powerpoint'                   => 'ppt',
		'application/vnd.oasis.opendocument.text'         => 'odt',
		'application/vnd.oasis.opendocument.spreadsheet'  => 'ods',
		'application/vnd.oasis.opendocument.presentation' => 'odp',
		'text/plain'                                      => 'txt',
		'text/csv'                                        => 'csv',
		// Some servers report .csv as application/csv; Central accepts both.
		'application/csv'                                 => 'csv',
	);
}

/**
 * File extensions accepted by the Document block.
 *
 * Derived from rtgodam_get_supported_document_types(). Note this is intentionally
 * narrower than the MIME list: several extensions share a MIME type, and only the
 * ones named here are recognised when no attachment is available to ask.
 *
 * @since 2.2.0
 *
 * @return string[] Lowercase extensions, without the leading dot.
 */
function rtgodam_get_supported_document_extensions() {
	return array_values( array_unique( rtgodam_get_supported_document_types() ) );
}

/**
 * Read the file extension out of a path or URL.
 *
 * Query strings and fragments are dropped first: CDN URLs routinely carry `?v=2` or
 * `#page=3`, and reading the extension off the raw string would see "pdf?v=2".
 *
 * @since 2.2.0
 *
 * @param string $path_or_url File path or URL.
 *
 * @return string Lowercase extension without the leading dot, or an empty string.
 */
function rtgodam_get_extension_from_path( $path_or_url ) {
	if ( empty( $path_or_url ) || ! is_string( $path_or_url ) ) {
		return '';
	}

	$path = wp_parse_url( $path_or_url, PHP_URL_PATH );

	return strtolower( pathinfo( ! empty( $path ) ? $path : $path_or_url, PATHINFO_EXTENSION ) );
}

/**
 * The extension of the file an attachment actually points at.
 *
 * The stored path is preferred over the URL: it is what the file is called on disk, and it
 * avoids a second query for attachments whose URL is filtered to a CDN.
 *
 * @since 2.2.0
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return string Lowercase extension without the leading dot, or an empty string when the
 *                attachment has no resolvable file.
 */
function rtgodam_get_attachment_extension( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	if ( ! $attachment_id ) {
		return '';
	}

	$file = get_post_meta( $attachment_id, '_wp_attached_file', true );

	if ( empty( $file ) ) {
		$file = wp_get_attachment_url( $attachment_id );
	}

	return rtgodam_get_extension_from_path( $file );
}

/**
 * Check whether a document can be displayed by the Document block.
 *
 * The block renders a PDF: either the file itself, or — for Word / Excel / PowerPoint /
 * OpenDocument / text uploads — the preview PDF GoDAM Central generates for it. Anything
 * outside that set has no preview to show, so callers use this to skip front-end output
 * entirely and to show an "unsupported format" notice in the editors instead.
 *
 * The attachment's stored MIME type is authoritative. The URL extension is only a
 * fallback, for GoDAM tab media whose id is not a local numeric attachment and for
 * documents added by URL alone.
 *
 * WordPress maps .asc/.c/.h/.srt to text/plain exactly as it maps .txt, so the MIME type
 * alone would class every subtitle and source file in the library as a document. Those have
 * no conversion path — rtgodam_is_supported_document_attachment() keeps the transcoder from
 * dispatching them at all — so the extension has to agree with the MIME type whenever the
 * attachment's own file can be resolved. When it cannot (a deleted or virtual attachment),
 * the MIME type stands on its own rather than rejecting content that still renders.
 *
 * @since 2.1.0
 * @since 2.2.0 Widened beyond PDF to the formats in rtgodam_get_supported_document_types().
 *
 * @param int|string $attachment_id Attachment ID, or a non-numeric GoDAM media id.
 * @param string     $url           Document URL. Used when no local attachment is available.
 *
 * @return bool True when the document is a supported format, false otherwise.
 */
function godam_is_supported_document( $attachment_id = 0, $url = '' ) {
	// 0 for anything that cannot be an attachment id, which falls through to the URL check
	// below. See rtgodam_normalize_attachment_id() for why that is stricter than is_numeric().
	$attachment_id = rtgodam_normalize_attachment_id( $attachment_id );

	if ( $attachment_id ) {
		$mime_type = get_post_mime_type( $attachment_id );

		if ( ! empty( $mime_type ) ) {
			if ( ! array_key_exists( $mime_type, rtgodam_get_supported_document_types() ) ) {
				return false;
			}

			$extension = rtgodam_get_attachment_extension( $attachment_id );

			// No resolvable file (virtual GoDAM media, or a file already removed from disk):
			// there is no extension to confirm, so the MIME type is all there is to go on.
			return '' === $extension
				|| in_array( $extension, rtgodam_get_supported_document_extensions(), true );
		}

		// Attachment no longer exists; fall through to the URL check so content
		// that still carries a valid document URL keeps rendering.
	}

	if ( empty( $url ) || ! is_string( $url ) ) {
		return false;
	}

	return in_array( rtgodam_get_extension_from_path( $url ), rtgodam_get_supported_document_extensions(), true );
}

/**
 * Normalise a Document block's `id` attribute to a usable attachment ID.
 *
 * Attachment IDs are positive integers, so this requires digits rather than any
 * numeric-looking value. is_numeric() would also accept floats and scientific notation
 * ('12.5', '1e3'), which absint() then silently turns into a DIFFERENT id — a mistyped
 * shortcode would resolve somebody else's attachment and answer for that instead.
 *
 * Anything else returns 0, which callers treat as "no local attachment" and fall back to the
 * URL they were given. That is the safe direction.
 *
 * @since 2.2.0
 *
 * @param int|string $attachment_id Attachment ID, or a non-numeric GoDAM media id.
 *
 * @return int Attachment ID, or 0 when the value cannot be one.
 */
function rtgodam_normalize_attachment_id( $attachment_id ) {
	if ( is_int( $attachment_id ) && $attachment_id > 0 ) {
		return $attachment_id;
	}

	if ( is_string( $attachment_id ) && ctype_digit( trim( $attachment_id ) ) ) {
		return absint( trim( $attachment_id ) );
	}

	return 0;
}

/**
 * Whether an attachment is a document GoDAM Central can convert.
 *
 * Stricter than a MIME-only test, and deliberately so: several of the supported MIME types
 * are shared with formats that have no conversion path. WordPress maps .srt, .asc, .c, .cc
 * and .h to text/plain exactly as it maps .txt, so a MIME-only check would classify every
 * subtitle and source file in the media library as a document — dispatching them for
 * transcoding and showing them a progress indicator that never resolves.
 *
 * Requiring the extension to match as well costs nothing for the real formats, since each
 * one carries its own extension anyway.
 *
 * @since 2.2.0
 *
 * @param int $attachment_id Attachment ID.
 *
 * @return bool True when the attachment is a convertible document.
 */
function rtgodam_is_supported_document_attachment( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	if ( ! $attachment_id ) {
		return false;
	}

	$mime_type = get_post_mime_type( $attachment_id );

	if ( empty( $mime_type ) || ! array_key_exists( $mime_type, rtgodam_get_supported_document_types() ) ) {
		return false;
	}

	return in_array( rtgodam_get_attachment_extension( $attachment_id ), rtgodam_get_supported_document_extensions(), true );
}

/**
 * Resolve the PDF a Document block should render for an attachment.
 *
 * Always returns a PDF URL or an empty string, never the original Office/text file:
 *
 * 1. `rtgodam_preview_pdf_url` — set by the transcoder callback for every transcoded
 *    document (for a PDF it is the CDN copy; for anything else it is the preview PDF
 *    Central generated). This is the normal path.
 * 2. `rtgodam_transcoded_url` — the key used before document support landed. Only trusted for
 *    PDFs, because for a document it holds the *original* file, which is not renderable.
 * 3. The local attachment URL, again only for PDFs.
 *
 * Steps 2 and 3 are what keep already-published PDF blocks rendering without a migration.
 *
 * An empty return means "no preview available" — either transcoding has not finished or
 * the file is password protected, and the caller should show its download-only panel.
 *
 * @since 2.2.0
 *
 * @param int|string $attachment_id Attachment ID, or a non-numeric GoDAM media id.
 * @param string     $fallback_src  URL to fall back to when there is no local attachment.
 *
 * @return string Preview PDF URL, or an empty string when none is available.
 */
function rtgodam_get_document_preview_url( $attachment_id = 0, $fallback_src = '' ) {
	$attachment_id = rtgodam_normalize_attachment_id( $attachment_id );

	if ( $attachment_id ) {
		/**
		 * Fires before reading this attachment's preview-PDF, MIME type, transcoded-URL and
		 * URL, so integrations that centralize media on another site can switch context
		 * first. Wrapped in try/finally because the block below returns from several points
		 * once it determines which URL to offer.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		try {
			$preview_url = get_post_meta( $attachment_id, 'rtgodam_preview_pdf_url', true );

			if ( ! empty( $preview_url ) ) {
				return $preview_url;
			}

			if ( 'application/pdf' === get_post_mime_type( $attachment_id ) ) {
				$transcoded_url = get_post_meta( $attachment_id, 'rtgodam_transcoded_url', true );

				if ( ! empty( $transcoded_url ) ) {
					return $transcoded_url;
				}

				$attachment_url = wp_get_attachment_url( $attachment_id );

				if ( ! empty( $attachment_url ) ) {
					return $attachment_url;
				}
			}

			return '';
		} finally {
			do_action( 'rtgodam_after_attachment_lookup' );
		}
	}

	// No local attachment: a URL-only document can only be previewed when it is
	// already a PDF, since there is nothing to look a generated preview up against.
	if ( empty( $fallback_src ) || ! is_string( $fallback_src ) ) {
		return '';
	}

	return 'pdf' === rtgodam_get_extension_from_path( $fallback_src ) ? $fallback_src : '';
}

/**
 * Resolve the URL a Document block should offer for download.
 *
 * This is always the file the author actually uploaded — never the generated preview.
 * Somebody who uploads report.xlsx and downloads preview.pdf will think something broke.
 *
 * wp_get_attachment_url() already resolves virtual GoDAM media to its CDN URL via
 * Media_Library_Ajax::filter_attachment_url_for_virtual_media(), so local and GoDAM-tab
 * attachments are both handled here — but see the note in the body on the one case where
 * that resolution silently produces a path nothing serves.
 *
 * Attachment access is bracketed by rtgodam_before_attachment_lookup /
 * rtgodam_after_attachment_lookup, matching rtgodam_get_document_preview_url() above, so
 * neither resolver depends on its caller having opened the pair.
 *
 * @since 2.2.0
 *
 * @param int|string $attachment_id Attachment ID, or a non-numeric GoDAM media id.
 * @param string     $fallback_src  URL to fall back to when there is no local attachment.
 *
 * @return string Original document URL, or an empty string when none is available.
 */
function rtgodam_get_document_download_url( $attachment_id = 0, $fallback_src = '' ) {
	$godam_post_id = rtgodam_normalize_attachment_id( $attachment_id );

	if ( $godam_post_id ) {
		/**
		 * Fires before reading this attachment's URL, its virtual-media marker and its
		 * transcoded-URL meta, so integrations that centralize media on another site can
		 * switch context first. Wrapped in try/finally because the block below returns from
		 * several points once it determines which URL to offer.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		try {
			$attachment_url = wp_get_attachment_url( $godam_post_id );

			/*
			 * Virtual media — a GoDAM tab import, marked by _godam_original_id — has no local
			 * file at all: `_wp_attached_file` holds a bare filename that stands for nothing
			 * on disk.
			 *
			 * filter_attachment_url_for_virtual_media() normally redirects such an attachment
			 * to the CDN, but it does so ONLY through the post guid, and returns WordPress's
			 * own value untouched when that guid is empty. WordPress then joins the bare
			 * filename onto the uploads base URL, so the caller gets a confident-looking
			 * /wp-content/uploads/report.docx that 404s.
			 *
			 * rtgodam_transcoded_url is written for these attachments at import time and
			 * points at the same file on the CDN, so it is the right answer whenever the
			 * resolved URL turns out to be that local dead end. This matters most for a
			 * document with no preview, where the download link is the only thing the block
			 * can offer a visitor.
			 */
			$godam_original_id = get_post_meta( $godam_post_id, '_godam_original_id', true );

			if ( ! empty( $godam_original_id ) ) {
				$godam_uploads     = wp_get_upload_dir();
				$godam_uploads_url = ! empty( $godam_uploads['baseurl'] ) ? $godam_uploads['baseurl'] : '';

				/*
				 * Compared with the scheme stripped. SSL and CDN plugins routinely filter
				 * wp_get_attachment_url() to https:// while wp_get_upload_dir() still reports
				 * http:// (or the reverse); a raw prefix match fails on those sites, so
				 * $godam_is_local would come out false and the 404ing local URL would be
				 * returned — the exact bug this guards against, silently unfixed.
				 *
				 * The host is still part of the comparison, so a filter that moves attachment
				 * URLs onto a different host is treated as NOT local. That is deliberate:
				 * there is no way to tell a CDN mirror of the uploads directory from a
				 * genuinely off-site copy, and honouring the URL the site itself advertises is
				 * the safer of the two guesses.
				 */
				$godam_is_local = empty( $attachment_url )
					|| (
						! empty( $godam_uploads_url )
						&& 0 === strpos(
							preg_replace( '#^https?://#i', '', $attachment_url ),
							preg_replace( '#^https?://#i', '', $godam_uploads_url )
						)
					);

				if ( $godam_is_local ) {
					$godam_transcoded_url = get_post_meta( $godam_post_id, 'rtgodam_transcoded_url', true );

					if ( ! empty( $godam_transcoded_url ) ) {
						return $godam_transcoded_url;
					}
				}
			}

			if ( ! empty( $attachment_url ) ) {
				return $attachment_url;
			}
		} finally {
			do_action( 'rtgodam_after_attachment_lookup' );
		}
	}

	return is_string( $fallback_src ) ? $fallback_src : '';
}

/**
 * Deal with a form recording that couldn't be sent for transcoding.
 *
 * The recording is sent from inside the visitor's submission, after the entry is saved,
 * so a failure must not end that request: the form shows its normal confirmation. The
 * reason is kept for the site owner instead, as a note on the entry where the form
 * plugin has notes (Gravity Forms), and through the `rtgodam_form_transcoding_failed`
 * action for the others.
 *
 * @since 2.3.2
 *
 * @param string          $form_type Form type passed to rtgodam_send_video_to_godam_for_transcoding().
 * @param int             $entry_id  Form entry ID.
 * @param WP_Error|object $response  What rtgodam_send_video_to_godam_for_transcoding() returned.
 *
 * @return void
 */
function rtgodam_handle_form_transcoding_failure( $form_type, $entry_id, $response ) {
	$error_data = is_wp_error( $response ) ? $response->get_error_data() : array();
	$reason     = is_array( $error_data ) && ! empty( $error_data['reason'] ) ? $error_data['reason'] : '';

	if ( '' === $reason && is_wp_error( $response ) && 'transcoding_disabled' === $response->get_error_code() ) {
		$reason = $response->get_error_message();
	}

	if ( '' === $reason ) {
		$reason = __( 'The transcoding service couldn\'t accept the recording. Try again later, or contact support if this keeps happening.', 'godam' );
	}

	if ( 'gf' === $form_type && class_exists( 'GFAPI' ) ) {
		\GFAPI::add_note(
			$entry_id,
			0,
			'GoDAM',
			/* translators: %s: Why the recording couldn't be transcoded. */
			sprintf( __( 'The recording couldn\'t be transcoded. %s', 'godam' ), $reason )
		);
	}

	/**
	 * Fires when a form recording couldn't be sent for transcoding. The submission itself
	 * is unaffected; use this to tell the site owner, for example as an entry note.
	 *
	 * @since 2.3.2
	 *
	 * @param string          $form_type Form type, e.g. `gf`, `wpforms`, `fluentforms`.
	 * @param int             $entry_id  Form entry ID.
	 * @param string          $reason    Plain reason for the site owner.
	 * @param WP_Error|object $response  What the send returned.
	 */
	do_action( 'rtgodam_form_transcoding_failed', $form_type, $entry_id, $reason, $response );
}

/**
 * Audio and video types a form recorder field accepts for an upload.
 *
 * The recorder produces WebM, MP4 and Ogg recordings, and a field that allows local
 * files accepts any other video or audio file the browser can pick. This is the site's
 * allowed upload types narrowed to those, so a site's own `upload_mimes` choices still
 * apply, and it is what the recorder upload handlers pass to wp_handle_upload() as its
 * `mimes` override.
 *
 * @since 2.11.0
 *
 * @return array<string, string> File extensions (separated by `|`) => MIME type.
 */
function rtgodam_get_recorder_upload_mimes() {
	$mimes = array();

	foreach ( get_allowed_mime_types() as $extensions => $mime_type ) {
		if ( 0 === strpos( $mime_type, 'video/' ) || 0 === strpos( $mime_type, 'audio/' ) ) {
			$mimes[ $extensions ] = $mime_type;
		}
	}

	/**
	 * Filters the audio and video types a form recorder field accepts for an upload.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string, string> $mimes File extensions (separated by `|`) => MIME type.
	 */
	return apply_filters( 'rtgodam_recorder_upload_mimes', $mimes );
}

/**
 * Send Video file to GoDAM for transcoding.
 *
 * @param string  $form_type  Form Type.
 * @param string  $form_title Form Title.
 * @param string  $file_url   File URL.
 * @param integer $entry_id   Entry Id.
 * @param string  $job_type   Job type Default is 'stream'.
 *
 * @return array|WP_Error
 */
function rtgodam_send_video_to_godam_for_transcoding( $form_type = '', $form_title = '', $file_url = '', $entry_id = 0, $job_type = 'stream' ) {

	/**
	 * Filter to allow external developers to disable automatic transcoding for form uploads.
	 * This allows clients to have manual control over when form-recorded videos get transcoded.
	 *
	 * This is the same filter used for media library uploads, providing unified control.
	 * When disabled, form submissions will fail with an error message indicating transcoding is disabled.
	 * Manual retranscoding via the admin interface will still work regardless of this setting.
	 *
	 * Example usage:
	 * add_filter( 'godam_auto_transcode_on_upload', '__return_false' ); // Disable globally
	 *
	 * @since 1.5.0
	 *
	 * @param bool $auto_transcode_on_upload Whether to automatically transcode form uploads. Default true.
	 */
	if ( ! apply_filters( 'godam_auto_transcode_on_upload', true ) ) {
		return new WP_Error(
			'transcoding_disabled',
			__( 'Form transcoding has been disabled by the site administrator.', 'godam' )
		);
	}

	/**
	 * Extract file extension.
	 */
	$file_extension = pathinfo( $file_url, PATHINFO_EXTENSION );

	/**
	 * Get MIME type from file URL.
	 */
	$file_type_info = wp_check_filetype( $file_url );
	$content_type   = $file_type_info['type'] ?? '';

	/**
	 * Set the default settings.
	 */
	$default_settings = array(
		'video' => array(
			'adaptive_bitrate'    => true,
			'watermark'           => false,
			'watermark_text'      => '',
			'watermark_url'       => '',
			'video_thumbnails'    => 0,
			'use_watermark_image' => false,
		),
	);

	/**
	 * Fetch Godam site settings.
	 */
	$godam_settings = get_option( 'rtgodam-settings', $default_settings );

	/**
	 * Fetch stored API Key.
	 */
	$api_key = get_option( 'rtgodam-api-key', '' );

	/**
	 * Watermark settings. Saved settings can lack the video section, and this runs inside
	 * the visitor's form submission, so fall back to the defaults key by key.
	 */
	$video_settings              = array_merge( $default_settings['video'], (array) ( $godam_settings['video'] ?? array() ) );
	$rtgodam_watermark           = $video_settings['watermark'];
	$rtgodam_use_watermark_image = $video_settings['use_watermark_image'];
	$rtgodam_watermark_text      = sanitize_text_field( $video_settings['watermark_text'] );
	$rtgodam_watermark_url       = esc_url( $video_settings['watermark_url'] );

	$watermark_to_use = array();

	/**
	 * Include watermark if set.
	 */
	if ( $rtgodam_watermark && $rtgodam_use_watermark_image ) {

		if ( ! empty( $rtgodam_watermark_url ) ) {
			$watermark_to_use['watermark_url'] = $rtgodam_watermark_url;
		}

		if ( ! empty( $rtgodam_watermark_text ) ) {
			$watermark_to_use['watermark_text'] = $rtgodam_watermark_text;
		}
	}

	include_once RTGODAM_PATH . 'admin/class-rtgodam-transcoder-rest-routes.php';

	/**
	 * Callback URL from CMM to plugin for transcoding.
	 */
	$callback_url = \RTGODAM_Transcoder_Rest_Routes::get_callback_url();

	$status_callback_url = \RTGODAM_Transcoder_Rest_Routes::get_callback_url( 'status' );

	/**
	 * Prepare data to send as post request to CMM.
	 */
	// Get current user information for form submissions (since no specific attachment).
	$current_user = wp_get_current_user();
	$site_url     = get_site_url();

	// Get author name with fallback to username.
	$author_first_name = $current_user->first_name ?? '';
	$author_last_name  = $current_user->last_name ?? '';
	$author_email      = $current_user->user_email ?? '';

	// If first and last names are empty, use username as fallback.
	if ( empty( $author_first_name ) && empty( $author_last_name ) ) {
		$author_first_name = $current_user->user_login ?? '';
	}

	$body = array_merge(
		array(
			'api_token'            => $api_key,
			'job_type'             => $job_type ?? 'stream',
			'job_for'              => ! empty( $form_type ) ? $form_type . '-godam-recorder' : 'gf-godam-recorder',
			'file_origin'          => rawurlencode( $file_url ),
			'callback_url'         => rawurlencode( $callback_url ),
			'status_callback'      => rawurlencode( $status_callback_url ),
			'force'                => 0,
			'formats'              => $file_extension,
			'thumbnail_count'      => 0,
			'stream'               => true,
			'watermark'            => boolval( $rtgodam_watermark ),
			'resolutions'          => array( 'auto' ),
			'mime_type'            => $content_type,
			'folder_name'          => ! empty( $form_title ) ? $form_title : __( 'Gravity forms', 'godam' ),
			'wp_author_email'      => apply_filters( 'godam_author_email_to_send', $author_email, 0 ),
			'wp_site'              => $site_url,
			'wp_author_first_name' => apply_filters( 'godam_author_first_name_to_send', $author_first_name, 0 ),
			'wp_author_last_name'  => apply_filters( 'godam_author_last_name_to_send', $author_last_name, 0 ),
			'public'               => 1,
		),
		$watermark_to_use
	);

	/** This filter is documented in admin/class-rtgodam-transcoder-handler.php */
	$verify_ssl = (bool) apply_filters( 'godam_transcoder_verify_ssl', true );

	/**
	 * Prepare the args to pass to request.
	 */
	$args = array(
		'method'    => 'POST',
		'sslverify' => $verify_ssl,
		'timeout'   => 60, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
		'body'      => $body,
	);

	/**
	 * CMM Api key construction.
	 */
	$transcoding_api_url = RTGODAM_API_BASE . '/api/';
	$transcoding_url     = $transcoding_api_url . 'resource/Transcoder Job';

	/**
	 * Response from post request.
	 */
	$response = wp_remote_post( $transcoding_url, $args );

	if ( is_wp_error( $response ) || empty( $response['response']['code'] ) || 200 !== intval( $response['response']['code'] ) ) {
		// The plain reason goes in the error's data, for the site owner (see
		// rtgodam_handle_form_transcoding_failure()); the visitor never sees it.
		$refusal = is_wp_error( $response ) ? array( 'message' => '' ) : rtgodam_get_job_refusal(
			intval( wp_remote_retrieve_response_code( $response ) ),
			json_decode( wp_remote_retrieve_body( $response ), true )
		);

		return new WP_Error(
			400,
			sprintf(
				/* translators: %s: Entry ID for which transcoding failed */
				__( 'Transcoding failed | entry Id: %s', 'godam' ),
				$entry_id
			),
			array( 'reason' => $refusal['message'] )
		);
	}

	return json_decode( $response['body'] );
}

/**
 * Format video duration based on the selected format for GoDAM block.
 *
 * @param string $duration        The raw duration value in seconds.
 * @param string $duration_format The format to use (default, minutes, seconds).
 *
 * @return string The formatted duration string.
 */
function rtgodam_block_format_video_duration( $duration, $duration_format = 'default' ) {
	if ( empty( $duration ) ) {
		return '';
	}

	// Parse the duration - assuming it's stored in seconds.
	$total_seconds = intval( $duration );
	$hours         = floor( $total_seconds / 3600 );
	$minutes       = floor( ( $total_seconds % 3600 ) / 60 );
	$seconds       = $total_seconds % 60;

	switch ( $duration_format ) {
		case 'minutes':
			// Show as MM:SS.
			$total_minutes = floor( $total_seconds / 60 );
			return sprintf( '%02d:%02d', $total_minutes, $seconds );

		case 'seconds':
			// Show total seconds with 's' suffix.
			return $total_seconds . __( 's', 'godam' );

		case 'default':
		default:
			// Show as HH:MM:SS.
			return sprintf( '%02d:%02d:%02d', $hours, $minutes, $seconds );
	}
}

/**
 * Retrieves user data for the current session.
 *
 * This function checks if a user is logged in and returns their email and display name.
 * If no user is logged in, it checks for a guest user cookie and returns the guest user's
 * email and constructed name. If neither is available, it defaults to a bot email and
 * guest name.
 *
 * @return array An associative array containing 'email' and 'name' of the user or guest.
 */
function rtgodam_get_current_logged_in_user_data() {
	if ( is_user_logged_in() ) {
		$current_user = wp_get_current_user();
		return array(
			'email' => $current_user->user_email,
			'name'  => $current_user->display_name,
			'type'  => 'user',
		);
	}

	// @To-do: Check for guest user cookie when we introduce this feature.

	$domain = preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) );
	return array(
		'email' => 'anonymous@' . $domain,
		'name'  => __( 'Anonymous', 'godam' ),
		'type'  => 'non-user',
	);
}

/**
 * Retrieves the current user's details for printing into a front-end page.
 *
 * Only the display name and whether someone is signed in: the page needs nothing
 * else, and the REST routes that need the email read it on the server. The list
 * of fields is fixed here, so a field added later to
 * rtgodam_get_current_logged_in_user_data() is not printed by accident.
 *
 * @since 2.5.0
 *
 * @return array An associative array containing 'name' and 'type' of the user or guest.
 */
function rtgodam_get_current_user_data_for_page() {
	return array_intersect_key(
		rtgodam_get_current_logged_in_user_data(),
		array_flip( array( 'name', 'type' ) )
	);
}

/**
 * Retrieves a cached value by key.
 *
 * This function checks if the external object cache is being used.
 * If so, it retrieves the cached value using the WordPress cache API.
 * Otherwise, it retrieves the value from the transient API.
 *
 * @param string $key The cache key to retrieve the value for.
 * @return mixed The cached value, or false if the value does not exist.
 */
function rtgodam_cache_get( $key ) {
	if ( wp_using_ext_object_cache() ) {
		return wp_cache_get( $key );
	} else {
		return get_transient( $key );
	}
}

/**
 * Sets a value in the cache for a given key.
 *
 * This function checks if the external object cache is being used.
 * If so, it sets the value using the WordPress cache API.
 * Otherwise, it sets the value using the transient API.
 *
 * @param string $key     The cache key to set the value for.
 * @param mixed  $value   The value to set.
 * @param int    $expiration Optional. The time until the value expires in seconds.
 *
 * @return bool True on success, false on failure.
 */
function rtgodam_cache_set( $key, $value, $expiration = 900 ) {
	if ( is_string( $expiration ) || $expiration < 300 ) {
		$expiration = 300;
	}
	if ( wp_using_ext_object_cache() ) {
		return wp_cache_set( $key, $value, '', $expiration ); // phpcs:ignore
	} else {
		return set_transient( $key, $value, $expiration );
	}
}

/**
 * Deletes a cached value by key.
 *
 * This function checks if the external object cache is being used.
 * If so, it deletes the cached value using the WordPress cache API.
 * Otherwise, it deletes the value using the transient API.
 *
 * @param string $key The cache key to delete the value for.
 * @return bool True on success, false on failure.
 */
function rtgodam_cache_delete( $key ) {
	if ( wp_using_ext_object_cache() ) {
		return wp_cache_delete( $key );
	} else {
		return delete_transient( $key );
	}
}

/**
 * Check if the current environment is localhost.
 *
 * This function checks the server's remote address and host to determine if the site is running in a local development environment.
 * It checks against a whitelist of common localhost IPs and also looks for '.local' or '.test' in the host name.
 * Additionally, it respects the RTGODAM_IS_LOCAL constant if defined.
 *
 * @since 1.4.3
 *
 * @return bool True if the environment is localhost, false otherwise.
 */
function rtgodam_is_local_environment() {

	$whitelist = array( '127.0.0.1', '::1', 'localhost' );

	// phpcs:disable -- Disabling phpcs as its not manipulating any data, just reading server variables, and function is used for local environment check only.
	// We do NOT use REMOTE_ADDR because it can be 127.0.0.1 for loopback requests (Server processes) on hosted sites.
	// Instead, we rely on HTTP_HOST to detect if the site is actually hosted on localhost/local domains.
	$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	// phpcs:enable

	// Strip port number if present (e.g., "localhost:8080" → "localhost").
	$host_without_port = preg_replace( '/:\d+$/', '', $host );

	$is_localhost = (
		in_array( $host_without_port, $whitelist, true ) ||
		preg_match( '/\.local$/', $host_without_port ) ||
		preg_match( '/\.test$/', $host_without_port )
	);

	return ( $is_localhost || ( defined( 'RTGODAM_IS_LOCAL' ) && RTGODAM_IS_LOCAL ) );
}

/**
 * Check if the site has HTTP authentication enabled.
 *
 * This function uses a result from JavaScript-based detection.
 * The JS detection runs in the browser and can accurately detect HTTP auth
 * by making a request without credentials, then stores the result in an option.
 * If no cached status exists, this function falls back to a default of "not enabled".
 *
 * @since 1.7.1
 *
 * @return bool True if HTTP auth is enforced, false otherwise.
 */
function rtgodam_has_http_auth(): bool {
	$has_http_auth = false;

	// Get detection result from JavaScript detector.
	$cached_status = get_option( 'rtgodam_http_auth_status', array() );

	// If we have a recent detection result, use it.
	if ( ! empty( $cached_status ) && isset( $cached_status['enabled'] ) ) {
		$has_http_auth = (bool) $cached_status['enabled'];
	}

	/**
	 * Filter to override HTTP auth detection.
	 *
	 * @since 1.7.1
	 *
	 * @param bool $has_http_auth Whether HTTP auth is enforced.
	 */
	return apply_filters( 'godam_has_http_auth', $has_http_auth );
}

/**
 * Fetch AI-generated video transcript path.
 *
 * @param int         $attachment_id The attachment ID (must be numeric).
 * @param string|null $job_id        Optional. The transcription job ID. If not provided, will be retrieved from post meta.
 * @return string|false Transcript path if available, false otherwise.
 */
function godam_get_transcript_path( $attachment_id, $job_id = null ) {
	if ( empty( $attachment_id ) || ! is_numeric( $attachment_id ) ) {
		return false;
	}

	/**
	 * Fires before reading this attachment's transcript/job-id meta, so
	 * integrations that centralize media on another site can switch
	 * context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		// Check post meta first.
		$transcript_path = get_post_meta( $attachment_id, 'rtgodam_transcript_path', true );
		if ( ! empty( $transcript_path ) ) {
			return $transcript_path;
		}

		// Get job_id from parameter or post meta.
		if ( empty( $job_id ) ) {
			$job_id = get_post_meta( $attachment_id, 'rtgodam_transcoding_job_id', true );
			if ( empty( $job_id ) ) {
				$job_id = get_post_meta( $attachment_id, '_godam_original_id', true );
			}
		}
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}

	if ( empty( $job_id ) ) {
		return false;
	}

	// Get API key.
	$api_key = get_option( 'rtgodam-api-key', '' );
	if ( empty( $api_key ) ) {
		return false;
	}

	// Make POST request to Frappe API.
	$rest_url = RTGODAM_API_BASE . '/api/method/godam_core.api.process.get_transcription';

	$request_body = array(
		'job_name' => sanitize_text_field( $job_id ),
		'api_key'  => sanitize_text_field( $api_key ),
	);

	$args = array(
		'method'  => 'POST',
		'timeout' => 3,
		'headers' => array(
			'Content-Type' => 'application/json',
		),
		'body'    => wp_json_encode( $request_body ),
	);

	$response = wp_remote_post( $rest_url, $args );

	if ( is_wp_error( $response ) ) {
		return false;
	}

	$response_code = wp_remote_retrieve_response_code( $response );

	if ( 200 !== $response_code ) {
		return false;
	}

	$body = wp_remote_retrieve_body( $response );
	$data = json_decode( $body, true );

	if (
		is_array( $data ) &&
		isset( $data['message']['transcript_path'], $data['message']['transcription_status'] ) &&
		'Transcribed' === $data['message']['transcription_status']
	) {
		$transcript_path = esc_url_raw( $data['message']['transcript_path'] );

		// Save to post meta using the attachment ID.
		if ( ! empty( $transcript_path ) ) {
			/**
			 * Fires before writing this attachment's transcript-path meta, so
			 * integrations that centralize media on another site can switch
			 * context first.
			 *
			 * @since 2.2.0
			 */
			do_action( 'rtgodam_before_attachment_lookup' );
			update_post_meta( $attachment_id, 'rtgodam_transcript_path', $transcript_path );
			// Marked as Central's, so only transcripts stored before 2.8.0 need the
			// address check in Transcription::is_wordpress_upload().
			update_post_meta( $attachment_id, 'rtgodam_transcript_source', 'central' );
			do_action( 'rtgodam_after_attachment_lookup' );
		}

		return $transcript_path;
	}

	return false;
}

/**
 * Whether the current user may see an attachment on GoDAM's public routes and
 * pages: the preview and embed pages, the video shortcode route and the
 * transcoding status route.
 *
 * Media follows the post it was uploaded to, as WordPress's own media API does.
 * It is shown when it is unattached, or when that post is published (or has
 * another public status), with or without a password. Users who can edit the
 * attachment always see it, so editors can preview their own unpublished
 * media; users who can read a private or draft parent see its media too.
 *
 * Media used on a publicly viewable post is shown as well, whichever post it
 * was uploaded to: a video uploaded while drafting one post and placed on a
 * published page keeps working in that page's player, gallery and embed. The
 * usage comes from GoDAM's media usage index (see Media_Usage_Tracker).
 *
 * Fires the attachment lookup hooks itself, so a site that keeps its media on
 * another site answers from there.
 *
 * @since 2.5.1
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function rtgodam_can_view_attachment( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	if ( ! $attachment_id ) {
		return false;
	}

	/**
	 * Fires before reading this attachment and the post it belongs to, so
	 * integrations that centralize media on another site can switch context
	 * first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	try {
		$attachment = get_post( $attachment_id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return false;
		}

		$can_view  = true;
		$parent_id = (int) $attachment->post_parent;
		$parent    = $parent_id ? get_post( $parent_id ) : null;

		// A parent that no longer exists counts as unattached, as in get_post_status().
		if ( $parent && ! current_user_can( 'edit_post', $attachment_id ) ) {
			$can_view = is_post_status_viewable( get_post_status( $parent ) ) || current_user_can( 'read_post', $parent_id );
		}
	} finally {
		do_action( 'rtgodam_after_attachment_lookup' );
	}

	// The posts using the media belong to the current site, so they are read once the lookup above has closed.
	if ( ! $can_view ) {
		$can_view = rtgodam_usage_includes_public_post( \RTGODAM\Inc\Media_Usage_Tracker::get_instance()->get_usage_post_ids( $attachment_id ) );
	}

	/**
	 * Filters whether the current user may see an attachment on GoDAM's public
	 * routes and pages (preview, embed, video shortcode route and transcoding
	 * status).
	 *
	 * The gallery listing is limited in the database query instead, so this
	 * filter does not run for it.
	 *
	 * @since 2.5.1
	 *
	 * @param bool     $can_view   Whether the attachment may be shown.
	 * @param \WP_Post $attachment The attachment.
	 */
	return (bool) apply_filters( 'rtgodam_can_view_attachment', $can_view, $attachment );
}

/**
 * Whether any of the given posts, listed in a media usage record, shows its
 * media to everyone: a post that is publicly viewable.
 * Post ID 0 is the site-wide anchor for media in a block widget, which shows
 * on every page.
 *
 * @since 2.5.1
 *
 * @param int[] $post_ids Post IDs from the media usage index.
 * @return bool
 */
function rtgodam_usage_includes_public_post( array $post_ids ) {
	foreach ( $post_ids as $post_id ) {
		if ( 0 === (int) $post_id ) {
			return true;
		}

		$post = get_post( $post_id ); // godam-coverage-ignore -- rtgodam_usage_includes_public_post(): the IDs come from the media usage index and name the posts that use the media, never attachments.

		if ( $post && is_post_publicly_viewable( $post ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Statuses of the posts that anyone can view on the front end.
 *
 * @since 2.5.1
 *
 * @return string[]
 */
function rtgodam_get_viewable_post_statuses() {
	$statuses = array_values( array_filter( get_post_stati(), 'is_post_status_viewable' ) );

	return empty( $statuses ) ? array( 'publish' ) : $statuses;
}

/**
 * IDs of the video attachments that were uploaded to a post that is not public
 * (a draft, a private or scheduled post, and so on) but are used on one
 * that is. The listing query keeps these, see rtgodam_public_media_query_clauses().
 *
 * Read once per request and site: the usage index lists the posts as serialized
 * arrays, so the check of each is done in PHP, for the small set of videos that
 * have both a non-public parent and a usage record.
 *
 * @since 2.5.1
 *
 * @param bool $refresh Whether to read again instead of using this request's copy.
 * @return int[]
 */
function rtgodam_get_publicly_used_media_ids( $refresh = false ) {
	static $cache = array();

	$blog_id = get_current_blog_id();

	if ( ! $refresh && isset( $cache[ $blog_id ] ) ) {
		return $cache[ $blog_id ];
	}

	global $wpdb;

	$statuses     = rtgodam_get_viewable_post_statuses();
	$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$query_args   = array_merge( array( \RTGODAM\Inc\Media_Usage_Tracker::ATTACHMENT_META_KEY, $wpdb->esc_like( 'video/' ) . '%' ), $statuses );

	/**
	 * Fires before querying the media and the posts they belong to, so
	 * integrations that centralize media on another site can switch context
	 * first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the result is kept for the request below.
		$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- each status adds one replacement to the two counted here.
			"SELECT media.ID, usage_meta.meta_value
			FROM {$wpdb->posts} AS media
			INNER JOIN {$wpdb->posts} AS media_parent ON media_parent.ID = media.post_parent
			INNER JOIN {$wpdb->postmeta} AS usage_meta ON usage_meta.post_id = media.ID AND usage_meta.meta_key = %s
			WHERE media.post_type = 'attachment'
			AND media.post_mime_type LIKE %s
			AND media_parent.post_status NOT IN ( {$placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from $wpdb; the meta key and mime type, then one %s per status.
			$query_args
		)
	);
	do_action( 'rtgodam_after_attachment_lookup' );

	$usage_by_media = array();
	$usage_post_ids = array();

	foreach ( (array) $rows as $row ) {
		$post_ids = maybe_unserialize( $row->meta_value );

		if ( is_array( $post_ids ) && ! empty( $post_ids ) ) {
			$usage_by_media[ (int) $row->ID ] = array_map( 'intval', $post_ids );
			$usage_post_ids                   = array_merge( $usage_post_ids, $usage_by_media[ (int) $row->ID ] );
		}
	}

	// Load the posts using the media together, so the checks below add no queries.
	if ( ! empty( $usage_post_ids ) && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_values( array_unique( array_filter( $usage_post_ids ) ) ), false, false );
	}

	$media_ids = array();

	foreach ( $usage_by_media as $media_id => $post_ids ) {
		if ( rtgodam_usage_includes_public_post( $post_ids ) ) {
			$media_ids[] = $media_id;
		}
	}

	$cache[ $blog_id ] = $media_ids;

	return $media_ids;
}

/**
 * Limit a query flagged with `rtgodam_public_media_only` to attachments that are
 * unattached, or whose parent post is published (or has another public status),
 * plus the media used on a public post whichever post it
 * was uploaded to (see rtgodam_get_publicly_used_media_ids()).
 *
 * The SQL counterpart of rtgodam_can_view_attachment(), for listings: filtering
 * in the query keeps paging and counts right. It applies to every viewer, so a
 * listing shows editors the same media it shows visitors.
 *
 * @since 2.5.1
 *
 * @param array     $clauses Query clauses.
 * @param \WP_Query $query   The query.
 * @return array
 */
function rtgodam_public_media_query_clauses( $clauses, $query ) {
	if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! $query->get( 'rtgodam_public_media_only' ) ) {
		return $clauses;
	}

	global $wpdb;

	$statuses            = rtgodam_get_viewable_post_statuses();
	$used_media_ids      = rtgodam_get_publicly_used_media_ids();
	$status_placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$used_clause         = '';

	if ( ! empty( $used_media_ids ) ) {
		$used_clause = " OR {$wpdb->posts}.ID IN ( " . implode( ', ', array_fill( 0, count( $used_media_ids ), '%d' ) ) . ' )';
	}

	$clauses['join'] .= " LEFT JOIN {$wpdb->posts} AS rtgodam_media_parent ON ( rtgodam_media_parent.ID = {$wpdb->posts}.post_parent )";

	// A parent that no longer exists counts as unattached, as in get_post_status().
	$clauses['where'] .= $wpdb->prepare(
		" AND ( rtgodam_media_parent.ID IS NULL OR rtgodam_media_parent.post_status IN ( {$status_placeholders} ){$used_clause} )", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb; one %s per status and one %d per media ID.
		array_merge( $statuses, $used_media_ids )
	);

	return $clauses;
}

add_filter( 'posts_clauses', 'rtgodam_public_media_query_clauses', 10, 2 );

/**
 * Generate the HTML content for the preview page.
 *
 * Constructs the HTML for the shared front-end preview page based on the given
 * attachment ID. It checks that the attachment exists and renders the markup for
 * its media type — video player, audio player, or the image block (with hotspot /
 * product layers) — or an error message when the attachment is missing.
 *
 * @param int $video_id The ID of the attachment to preview (video, audio or image).
 * @return string The generated HTML content for the preview page.
 */
function godam_preview_page_content( $video_id ) {
	ob_start();
	// Check if video ID is provided and if video attachment exists.
	$video_attachment = null;
	$show_video       = false;
	$video_id         = intval( $video_id );

	$godam_mime        = '';
	$godam_video_title = '';

	if ( ! empty( $video_id ) ) {
		/**
		 * Fires before resolving this attachment's post/mime data, so
		 * integrations that centralize media on another site can switch
		 * context first. The mime type and title are captured into variables
		 * here (not re-read later) since the shortcode/block render further
		 * down must run on the *current* site, after this bracket has closed.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		$video_attachment = get_post( $video_id );
		if ( $video_attachment && 'attachment' === $video_attachment->post_type ) {
			$godam_mime        = (string) get_post_mime_type( $video_id );
			$godam_video_title = get_the_title( $video_id );
		}
		do_action( 'rtgodam_after_attachment_lookup' );
		$show_video = $video_attachment && 'attachment' === $video_attachment->post_type && rtgodam_can_view_attachment( $video_id );
	}

	if ( ! $show_video ) {
		// Display error message for missing or invalid video.
		?>
		<div class="godam-video-preview--container">
			<p class="video-not-found"><?php esc_html_e( 'Oops! We could not locate your video', 'godam' ); ?></p>
		</div>
		<?php
	} else {
		// Render the markup appropriate to the attachment's media type: audio
		// attachments use the audio shortcode, image attachments the image block
		// (hotspot / product layers), everything else the video player.
		$godam_is_audio = 0 === strpos( $godam_mime, 'audio/' );
		$godam_is_image = 0 === strpos( $godam_mime, 'image/' );

		if ( $godam_is_image ) {
			$godam_notice = __( 'Note: This is a simple image preview. The image and its layers may display differently when added to a page based on theme styles.', 'godam' );
		} elseif ( $godam_is_audio ) {
			$godam_notice = __( 'Note: This is a simple audio preview. The player may display differently when added to a page based on theme styles.', 'godam' );
		} else {
			$godam_notice = __( 'Note: This is a simple video preview. The video player may display differently when added to a page based on theme styles.', 'godam' );
		}

		// The image block is dynamic and has no shortcode, so render it directly
		// via do_blocks(); audio and video reuse their registered shortcodes. This
		// runs before wp_head() in the template, so the block's lazily-enqueued
		// styles / scripts are still printed.
		if ( $godam_is_image ) {
			$godam_media_output = do_blocks(
				'<!-- wp:godam/image ' . wp_json_encode(
					array(
						'id'              => $video_id,
						'showImageLayers' => true,
					)
				) . ' /-->'
			);
		} else {
			$godam_media_output = rtgodam_render_shortcode_from_atts(
				$godam_is_audio ? 'godam_audio' : 'godam_video',
				array( 'id' => (string) $video_id )
			);
		}
		?>
		<div class="godam-video-preview--notice">
			<?php echo esc_html( $godam_notice ); ?>
		</div>
		<div class="godam-video-preview">
			<h1 class="godam-video-preview__title"><?php echo esc_html( $godam_video_title ); ?></h1>
			<?php echo $godam_media_output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped inside the block / shortcode render templates. ?>
		</div>
		<?php
	}
	return ob_get_clean();
}

/**
 * Get post id from meta key and value.
 *
 * @since 1.5.0
 *
 * @param string $key   Meta key.
 * @param mixed  $value Meta value.
 *
 * @return int|bool     Return post id if found else false.
 */
function rtgodam_get_post_id_by_meta_key_and_value( $key, $value ) {
	global $wpdb;
	$cache_key = md5( 'meta_key_' . $key . '_meta_value_' . $value );

	$meta = rtgodam_cache_get( $cache_key );
	if ( empty( $meta ) ) {
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, $value ) );  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, godam-coverage-ignore -- rtgodam_get_post_id_by_meta_key_and_value(): covered transitively — sole real caller (Media_Library::update_image_attachment_meta_after_lookup(), looking up 'rtgodam_transcoding_job_id') already runs inside its caller's try/finally before/after pair.
		rtgodam_cache_set( $cache_key, $meta, HOUR_IN_SECONDS );
	}

	if ( is_array( $meta ) && ! empty( $meta ) && isset( $meta[0] ) ) {
		$meta = $meta[0];
	}
	if ( is_object( $meta ) ) {
		return $meta->post_id;
	}
	return false;
}

/**
 * Check whether the engagement feature is available in GoDAM.
 *
 * Returning true enables engagement settings and runtime behavior for
 * GoDAM video, gallery, and embed experiences.
 *
 * @since 1.8.0
 *
 * @return bool Whether the engagement feature is enabled.
 */
function rtgodam_is_engagement_feature_enabled() {
	/**
	 * Filters whether the GoDAM engagement feature is enabled.
	 *
	 * Return true to enable engagement settings and functionality for GoDAM
	 * videos, galleries, and embeds.
	 *
	 * @since 1.8.0
	 *
	 * @param bool $is_enabled Whether the engagement feature is enabled. Default false.
	 */
	return (bool) apply_filters( 'rtgodam_enable_engagement_feature', false );
}

/**
 * Map a player context (godam_context) to its analytics block_source slug.
 *
 * The placement taxonomy the analytics microservice groups by. Known contexts
 * map to their canonical slug; an empty context means the plain video block /
 * shortcode; unknown contexts pass through as-is (the microservice normalizes
 * server-side and never rejects on this value).
 *
 * @since 2.1.0
 *
 * @param string $context The godam_context attribute value.
 * @return string The block_source slug for analytics events.
 */
function rtgodam_get_block_source_from_context( $context ) {
	$context = (string) $context;

	if ( '' === $context ) {
		return 'video-block';
	}

	$map = array(
		'godam-video-product-gallery'      => 'shoppable-video',
		'godam-featured-video-gallery'     => 'wc-product-gallery',
		'godam-for-woo-product-page-reels' => 'product-reels',
		'godam-reel-pop-widget'            => 'reel-pop',
	);

	return isset( $map[ $context ] ) ? $map[ $context ] : $context;
}

/**
 * Render a registered shortcode from an attributes array.
 *
 * Calls the shortcode's callback directly, so each attribute value is passed to
 * the renderer as plain data and is never parsed as shortcode syntax. Use it
 * instead of do_shortcode() when a value comes from a request, a form
 * submission or other stored user data.
 *
 * @since 2.5.1
 *
 * @param string               $tag  Shortcode tag, for example 'godam_video'.
 * @param array<string, mixed> $atts Attributes, keyed in lowercase as the shortcode parser would key them.
 * @return string The shortcode output, or an empty string when the shortcode is not registered or its callback cannot be called.
 */
function rtgodam_render_shortcode_from_atts( $tag, $atts = array() ) {
	global $shortcode_tags;

	if ( ! shortcode_exists( $tag ) || ! is_callable( $shortcode_tags[ $tag ] ) ) {
		return '';
	}

	return (string) call_user_func( $shortcode_tags[ $tag ], $atts, '', $tag );
}

/**
 * Generate HTML content for the video embed page.
 *
 * This function produces the HTML markup for embedding a single video.
 * It displays the video player only, without any headers or notices,
 * making it suitable for embedding in iframes or modals.
 *
 * @param int    $video_id      The ID of the video attachment to embed.
 * @param string $godam_context Optional. The player context passed to the godam_video shortcode (e.g. 'video-only'). Reduced to slug characters with sanitize_key().
 * @param string $bg_color      Optional. Hex background color applied as --godam-video-bg-color CSS variable on the wrapper.
 * @param bool   $show_engagements Optional. Whether to show engagements in the embed. Default false (no engagements shown).
 * @param string $block_source  Optional. Analytics placement slug forwarded to the player (e.g. 'video-gallery' for gallery iframes). Reduced to slug characters with sanitize_key().
 * @param int    $host_post_id  Optional. Post ID of the page embedding this iframe, so analytics attribute to the host page.
 *
 * @since 1.5.0
 *
 * @return string The generated HTML content for the video embed page.
 */
function godam_embed_page_content( $video_id, $godam_context = '', $bg_color = '', $show_engagements = false, $block_source = '', $host_post_id = 0 ) {
	ob_start();
	// Check if video ID is provided and if video attachment exists.
	$video_attachment  = null;
	$show_video        = false;
	$video_id          = intval( $video_id );
	$engagements_value = rtgodam_is_engagement_feature_enabled() && $show_engagements ? 'show' : '';

	// Both values arrive from the URL; keep them to slug characters.
	$godam_context = sanitize_key( $godam_context );
	$block_source  = sanitize_key( $block_source );

	if ( ! empty( $video_id ) ) {
		/**
		 * Fires before resolving this attachment's post/mime data, so
		 * integrations that centralize media on another site can switch
		 * context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		$video_attachment = get_post( $video_id );
		do_action( 'rtgodam_after_attachment_lookup' );
		$show_video = $video_attachment && 'attachment' === $video_attachment->post_type && 'video/' === substr( $video_attachment->post_mime_type, 0, 6 ) && rtgodam_can_view_attachment( $video_id );
	}

	if ( ! $show_video ) {
		// Display error message for missing or invalid video.
		?>
		<div class="godam-video-embed--container">
			<p class="video-not-found"><?php esc_html_e( 'Video not found', 'godam' ); ?></p>
		</div>
		<?php
	} else {
		// Display video content.
		$godam_atts = array( 'id' => (string) $video_id );
		if ( ! empty( $godam_context ) ) {
			$godam_atts['godam_context'] = $godam_context;
		}
		if ( ! empty( $engagements_value ) ) {
			$godam_atts['engagements'] = $engagements_value;
		}
		if ( ! empty( $block_source ) ) {
			$godam_atts['block_source'] = $block_source;
		}
		if ( ! empty( $host_post_id ) ) {
			$godam_atts['host_post_id'] = (string) absint( $host_post_id );
		}

		$godam_wrapper_style = ! empty( $bg_color ) ? '--godam-video-bg-color: ' . $bg_color . ';' : '';
		?>
		<div 
			class="godam-video-embed" data-godam-context="<?php echo esc_attr( $godam_context ); ?>"
			data-show-engagements="<?php echo esc_attr( $show_engagements ? 'true' : 'false' ); ?>"
			style="<?php echo esc_attr( $godam_wrapper_style ); ?>"
		>
			<?php echo rtgodam_render_shortcode_from_atts( 'godam_video', $godam_atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The player template escapes its output. ?>
		</div>
		<?php
	}
	return ob_get_clean();
}

/**
 * Convert one or more URLs to HTTPS if the current page is using SSL.
 *
 * This function checks whether the current page is using SSL and,
 * if so, returns the given URL string or array of URLs with their scheme changed to HTTPS.
 * If SSL is not active, the original value is returned unchanged.
 *
 * @since 1.7.0
 *
 * @param array|string $urls The URLs to change the scheme of.
 *
 * @return array|string The URLs with the scheme changed to HTTPS.
 */
function rtgodam_convert_to_https_url( $urls ) {

	if ( ! is_ssl() ) {
		return $urls;
	}

	if ( is_array( $urls ) ) {

		$filtered_urls = array_filter(
			$urls,
			function ( $url ) {
				return null !== $url && '' !== $url;
			}
		);

		$converted_urls = array_map(
			function ( $url ) {
				return set_url_scheme( $url, 'https' );
			},
			$filtered_urls
		);

		return array_filter(
			$converted_urls,
			function ( $url ) {
				return null !== $url && '' !== $url;
			}
		);
	}

	if ( null === $urls || '' === $urls ) {
		return $urls;
	}

	return set_url_scheme( $urls, 'https' );
}

/**
 * Whether the current admin screen hosts the WordPress media library / a wp.media modal
 * and therefore needs GoDAM's media-library integration.
 *
 * Single source of truth for the enqueue gates below. Covers the core screens that host
 * the media grid or open a wp.media modal, plus every GoDAM admin page (all of them call
 * wp_enqueue_media() and may open the modal — dashboard, media editor, analytics,
 * settings, tools, help, what's-new).
 *
 * @param WP_Screen|null $screen Current screen object.
 * @return bool True if the screen uses the media library / wp.media.
 */
function godam_is_media_library_screen( $screen ) {
	if ( ! $screen ) {
		return false;
	}

	// Core screens that host the media grid or a wp.media modal. `post`/`page` (as bases)
	// also cover the Elementor and WPBakery editors, which run on post.php.
	$media_bases = array(
		'upload',      // Media Library (grid & list views).
		'post',        // Add/Edit any post type.
		'page',        // Add/Edit Page.
		'attachment',  // Edit Media.
		'widgets',     // Classic widgets (image widget uses wp.media).
		'site-editor', // FSE.
	);

	if ( in_array( $screen->base, $media_bases, true ) || in_array( $screen->id, $media_bases, true ) ) {
		return true;
	}

	// GoDAM's own admin pages (screen ids derive from the `rtgodam` menu slug).
	$godam_pages = array(
		'toplevel_page_rtgodam',
		'godam_page_rtgodam_media_editor',
		'godam_page_rtgodam_analytics',
		'godam_page_rtgodam_settings',
		'godam_page_rtgodam_tools',
		'godam_page_rtgodam_help',
		'godam_page_rtgodam_whats_new',
	);

	return in_array( $screen->id, $godam_pages, true );
}

/**
 * Check if auth detector scripts should be loaded on current screen.
 *
 * @param WP_Screen|null $screen Current screen object.
 *
 * @return bool True if auth detector scripts should load.
 */
function godam_should_load_auth_detector_script( $screen ) {
	return godam_is_media_library_screen( $screen );
}

/**
 * Whether the (heavy) GoDAM media-library JS bundles should load on the current screen.
 *
 * The media-library.min.js (bundles video.js) and pages/media-library.min.js (React/Redux
 * folder sidebar) were enqueued on EVERY admin screen via a global admin_enqueue_scripts
 * hook. They are only needed where the media library / wp.media modal is actually used
 * (see godam_is_media_library_screen()). Everywhere else the payload is pure overhead.
 * Integrations that open wp.media on other screens can opt in via the filter below.
 *
 * @param WP_Screen|null $screen Current screen object.
 * @return bool True if the media-library bundles should be enqueued.
 */
function godam_should_load_media_library_assets( $screen ) {
	/**
	 * Filters whether the GoDAM media-library JS bundles load on the current screen.
	 *
	 * Use this to force-load the bundles on custom screens that open wp.media (e.g.
	 * term-edit screens with media fields).
	 *
	 * @param bool           $should_load Whether to enqueue the media-library bundles.
	 * @param WP_Screen|null $screen      Current screen object.
	 */
	return (bool) apply_filters( 'godam_should_load_media_library_assets', godam_is_media_library_screen( $screen ), $screen );
}

// ---------------------------------------------------------------------------
// Work-cache helpers
// ---------------------------------------------------------------------------

/** Cache group used across all work-cache entries. */
if ( ! defined( 'RTGODAM_WORK_CACHE_GROUP' ) ) {
	define( 'RTGODAM_WORK_CACHE_GROUP', 'rtgodam_work_cache' );
}

/** Cache version — bump to globally invalidate all work-cache entries. */
if ( ! defined( 'RTGODAM_WORK_CACHE_VERSION' ) ) {
	// v2: the cached attachment payload gained the transcript path/deleted keys.
	define( 'RTGODAM_WORK_CACHE_VERSION', 'v2' );
}

/** Default TTL (seconds) used as hard-expiry fallback: 30 minutes. */
if ( ! defined( 'RTGODAM_WORK_CACHE_TTL' ) ) {
	define( 'RTGODAM_WORK_CACHE_TTL', 30 * MINUTE_IN_SECONDS );
}

/**
 * Retrieve a value from the work cache.
 *
 * Uses the WordPress object cache when an external cache is active,
 * otherwise uses transients.
 *
 * @since 1.8.0
 *
 * @param string $key Cache key (without version prefix).
 * @return mixed|false Cached value or false on miss.
 */
function rtgodam_work_cache_get( $key ) {
	$versioned_key = RTGODAM_WORK_CACHE_VERSION . '_' . $key;

	if ( wp_using_ext_object_cache() ) {
		return wp_cache_get( $versioned_key, RTGODAM_WORK_CACHE_GROUP );
	}

	return get_transient( 'rtgodam_wc_' . md5( $versioned_key ) );
}

/**
 * Store a value in the work cache.
 *
 * Uses the WordPress object cache when an external cache is active,
 * otherwise uses transients.
 *
 * @since 1.8.0
 *
 * @param string $key   Cache key (without version prefix).
 * @param mixed  $value Value to cache.
 * @param int    $ttl   Time-to-live in seconds. Defaults to RTGODAM_WORK_CACHE_TTL.
 */
function rtgodam_work_cache_set( $key, $value, $ttl = RTGODAM_WORK_CACHE_TTL ) {
	$versioned_key = RTGODAM_WORK_CACHE_VERSION . '_' . $key;

	if ( wp_using_ext_object_cache() ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.LowExpiryCacheTime.CacheTimeUndetermined -- $ttl defaults to RTGODAM_WORK_CACHE_TTL (1800s) and callers must pass >= 300s.
		wp_cache_set( $versioned_key, $value, RTGODAM_WORK_CACHE_GROUP, $ttl );
	} else {
		set_transient( 'rtgodam_wc_' . md5( $versioned_key ), $value, $ttl );
	}
}

/**
 * Delete a single entry from the work cache.
 *
 * Clears both the dedicated object-cache entry and the transient key so
 * stale data is removed even if the site's cache backend changed.
 *
 * @since 1.8.0
 *
 * @param string $key Cache key (without version prefix).
 */
function rtgodam_work_cache_delete( $key ) {
	$versioned_key = RTGODAM_WORK_CACHE_VERSION . '_' . $key;

	wp_cache_delete( $versioned_key, RTGODAM_WORK_CACHE_GROUP );
	delete_transient( 'rtgodam_wc_' . md5( $versioned_key ) );
}

/**
 * Register a cache key under an index so it can be bulk-deleted later.
 *
 * The index is stored as a transient with a TTL aligned to the maximum
 * render-cache TTL (RTGODAM_WORK_CACHE_TTL). This ensures stale keys are
 * pruned naturally when the index expires rather than accumulating indefinitely
 * in permanent options.
 *
 * If a key is already registered under the index the TTL of the transient is
 * refreshed so the index stays alive as long as any of its members could still
 * be cached.
 *
 * @since 1.8.0
 *
 * @param string $index_key Human-readable index identifier (e.g. `work_cache_godam_meta_{post_id}`).
 * @param string $cache_key The cache key to register.
 */
function rtgodam_work_cache_index_add( $index_key, $cache_key ) {
	$transient_name = 'rtgodam_wc_idx_' . md5( $index_key );
	$members        = (array) get_transient( $transient_name );

	if ( ! in_array( $cache_key, $members, true ) ) {
		$members[] = $cache_key;
	}

	// Always refresh the TTL so the index outlives the youngest member.
	set_transient( $transient_name, $members, RTGODAM_WORK_CACHE_TTL );
}

/**
 * Return all cache keys registered under an index.
 *
 * Returns an empty array when the index transient has expired, which means
 * all previously registered cache entries have also naturally expired.
 *
 * @since 1.8.0
 *
 * @param string $index_key Index identifier.
 * @return string[] List of registered cache keys.
 */
function rtgodam_work_cache_index_members( $index_key ) {
	$members = get_transient( 'rtgodam_wc_idx_' . md5( $index_key ) );
	return is_array( $members ) ? $members : array();
}

/**
 * Delete every cache key registered under an index and remove the index transient.
 *
 * @since 1.8.0
 *
 * @param string $index_key Index identifier.
 */
function rtgodam_work_cache_index_clear( $index_key ) {
	$members = rtgodam_work_cache_index_members( $index_key );

	foreach ( $members as $cache_key ) {
		rtgodam_work_cache_delete( $cache_key );
	}

	delete_transient( 'rtgodam_wc_idx_' . md5( $index_key ) );
}

// ---------------------------------------------------------------------------

/**
 * Normalize a GoDAM video performance mode value.
 *
 * @since 1.8.0
 *
 * @param string $mode     Candidate performance mode.
 * @param string $fallback Fallback mode when the candidate is invalid.
 *
 * @return string
 */
function rtgodam_normalize_video_performance_mode( $mode, $fallback = 'balanced' ) {
	$mode     = is_string( $mode ) ? sanitize_key( $mode ) : '';
	$fallback = 'priority' === sanitize_key( $fallback ) ? 'priority' : 'balanced';

	if ( in_array( $mode, array( 'balanced', 'priority' ), true ) ) {
		return $mode;
	}

	return $fallback;
}

/**
 * Resolve the effective performance mode for a video from modern or legacy attributes.
 *
 * @since 1.8.0
 *
 * @param array  $attributes Block or shortcode attributes.
 * @param string $default_mode Default performance mode when no stored value exists.
 *
 * @return string
 */
function rtgodam_resolve_video_performance_mode( $attributes, $default_mode = 'balanced' ) {
	if ( ! is_array( $attributes ) ) {
		return rtgodam_normalize_video_performance_mode( '', $default_mode );
	}

	if ( ! empty( $attributes['performanceMode'] ) ) {
		return rtgodam_normalize_video_performance_mode( $attributes['performanceMode'], $default_mode );
	}

	if ( ! empty( $attributes['performance_mode'] ) ) {
		return rtgodam_normalize_video_performance_mode( $attributes['performance_mode'], $default_mode );
	}

	$legacy_preload = isset( $attributes['preload'] ) ? strtolower( trim( (string) $attributes['preload'] ) ) : '';

	if ( in_array( $legacy_preload, array( 'metadata', 'auto', 'none' ), true ) ) {
		return 'balanced';
	}

	if ( in_array( $legacy_preload, array( 'preload only video thumbnail' ), true ) ) {
		return 'priority';
	}

	if ( ! empty( $attributes['preloadPoster'] ) ) {
		return 'priority';
	}

	return rtgodam_normalize_video_performance_mode( '', $default_mode );
}

/**
 * Resolve the final performance-driven render settings for a single video.
 *
 * @since 1.8.0
 *
 * @param array  $attributes Block or shortcode attributes.
 * @param string $default_mode Default performance mode.
 *
 * @return array<string, mixed>
 */
function rtgodam_get_video_performance_settings( $attributes, $default_mode = 'balanced' ) {
	$mode = rtgodam_resolve_video_performance_mode( $attributes, $default_mode );

	return array(
		'mode'              => $mode,
		'video_attributes'  => array(
			'preload' => 'priority' === $mode ? 'metadata' : 'none',
		),
		'poster_attributes' => 'priority' === $mode
			? array(
				'fetchpriority' => 'high',
			)
			: array(
				'loading' => 'lazy',
			),
	);
}

/**
 * Resolve the render attributes for a gallery tile thumbnail.
 *
 * Priority mode is intentionally capped to the leading tiles to avoid over-eager
 * image loading in multi-video layouts.
 *
 * @since 1.8.0
 *
 * @param string $performance_mode Requested performance mode.
 * @param int    $index            Zero-based tile index.
 * @param int    $priority_cutoff  Number of leading tiles that may stay in priority mode.
 *
 * @return array<string, string>
 */
function rtgodam_get_gallery_tile_image_attributes( $performance_mode, $index = 0, $priority_cutoff = 3 ) {
	$performance_mode = rtgodam_normalize_video_performance_mode( $performance_mode );
	$index            = max( 0, intval( $index ) );
	$priority_cutoff  = max( 0, intval( $priority_cutoff ) );
	$is_priority_tile = 'priority' === $performance_mode && $index < $priority_cutoff;

	if ( $is_priority_tile ) {
		return array(
			'fetchpriority' => 'high',
			'loading'       => 'eager',
		);
	}

	return array(
		'loading' => 'lazy',
	);
}

/**
 * Resolve the selected video thumbnail and its matching blur-up placeholder.
 *
 * @since 1.8.0
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $thumbnail_url Optional pre-resolved thumbnail URL.
 * @return array<string, string>
 */
function rtgodam_get_video_thumbnail_sources( $attachment_id, $thumbnail_url = '' ) {
	$attachment_id = absint( $attachment_id );

	if ( ! $attachment_id ) {
		return array(
			'thumbnail'   => '',
			'placeholder' => '',
		);
	}

	$resolved_thumbnail   = '';
	$resolved_placeholder = '';

	/**
	 * Fires before resolving this attachment's thumbnail/placeholder meta
	 * and image URL, so integrations that centralize media on another site
	 * can switch context first.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_before_attachment_lookup' );

	if ( ! empty( $thumbnail_url ) && is_string( $thumbnail_url ) ) {
		$resolved_thumbnail = esc_url_raw( rtgodam_convert_to_https_url( $thumbnail_url ) );
	}

	if ( empty( $resolved_thumbnail ) ) {
		$custom_thumbnail = get_post_meta( $attachment_id, 'rtgodam_media_video_thumbnail', true );
		if ( ! empty( $custom_thumbnail ) && is_string( $custom_thumbnail ) ) {
			$resolved_thumbnail = esc_url_raw( rtgodam_convert_to_https_url( $custom_thumbnail ) );
		}
	}

	if ( empty( $resolved_thumbnail ) ) {
		$image = wp_get_attachment_image_url( $attachment_id, 'medium' );
		if ( $image ) {
			$resolved_thumbnail = esc_url_raw( $image );
		}
	}

	if ( ! empty( $resolved_thumbnail ) ) {
		$placeholder_map = get_post_meta( $attachment_id, 'rtgodam_media_placeholder_thumbnails', true );
		if ( is_array( $placeholder_map ) ) {
			$normalized_thumbnail = rtgodam_convert_to_https_url( $resolved_thumbnail );
			foreach ( $placeholder_map as $thumbnail_key => $placeholder_url ) {
				if ( empty( $thumbnail_key ) || empty( $placeholder_url ) ) {
					continue;
				}

				if ( rtgodam_convert_to_https_url( (string) $thumbnail_key ) === $normalized_thumbnail ) {
					$resolved_placeholder = esc_url_raw( rtgodam_convert_to_https_url( (string) $placeholder_url ) );
					break;
				}
			}
		}
	}

	if ( empty( $resolved_placeholder ) ) {
		$single_placeholder = get_post_meta( $attachment_id, 'rtgodam_media_video_placeholder_thumbnail', true );
		if ( ! empty( $single_placeholder ) && is_string( $single_placeholder ) ) {
			$resolved_placeholder = esc_url_raw( rtgodam_convert_to_https_url( $single_placeholder ) );
		}
	}

	// Do NOT fall back to wp_mime_type_icon() or a generic default image here.
	// When no real thumbnail is available, returning '' lets the gallery template
	// emit a --pending sentinel instead, which the frontend JS replaces with the
	// video's first frame via initFirstFrameThumbnails().

	/**
	 * Fires after resolving this attachment's thumbnail/placeholder data,
	 * so integrations can restore the site context switched in
	 * `rtgodam_before_attachment_lookup`.
	 *
	 * @since 2.2.0
	 */
	do_action( 'rtgodam_after_attachment_lookup' );

	return array(
		'thumbnail'   => $resolved_thumbnail,
		'placeholder' => $resolved_placeholder,
	);
}

/**
 * Format an associative array of HTML attributes into a string.
 *
 * @since 1.8.0
 *
 * @param array<string, scalar> $attributes Attributes to serialize.
 *
 * @return string
 */
function rtgodam_format_html_attributes( $attributes ) {
	if ( ! is_array( $attributes ) || empty( $attributes ) ) {
		return '';
	}

	$formatted = array();

	foreach ( $attributes as $name => $value ) {
		if ( ! is_scalar( $value ) || '' === $value ) {
			continue;
		}

		$name = strtolower( trim( (string) $name ) );

		if ( ! preg_match( '/^[a-z_:][-a-z0-9_:.]*$/', $name ) ) {
			continue;
		}

		$formatted[] = sprintf( '%s="%s"', $name, esc_attr( (string) $value ) );
	}

	return implode( ' ', $formatted );
}

/**
 * Normalise an origin the way browsers report `window.location.origin`.
 *
 * Accepts only a bare `http(s)://host[:port]`: no path, query, fragment, spaces
 * or userinfo. Stored events are matched exactly, so the result follows what a
 * browser reports: lowercase, an internationalised host as punycode (when the
 * intl extension is available; otherwise it is kept as written), and no port
 * when it is the scheme's default. The host must be a hostname made of valid
 * labels, an IPv4 address or a bracketed IPv6 address, and a port must be
 * 1 to 65535.
 *
 * @since 2.3.1
 *
 * @param mixed $value Candidate origin.
 * @return string The normalised origin, or '' when the value is not one.
 */
function rtgodam_normalize_origin( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	if ( 1 !== preg_match( '#^(https?)://(\[[0-9a-f:.]+\]|[^/?\#\s@:\[\]]+)(?::([0-9]{1,5}))?$#iu', $value, $parts ) ) {
		return '';
	}

	$scheme = strtolower( $parts[1] );
	$host   = strtolower( $parts[2] );
	$port   = isset( $parts[3] ) ? (int) $parts[3] : 0;

	if ( '[' === $host[0] ) {
		if ( false === filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return '';
		}
	} else {
		if ( 1 === preg_match( '/[^\x00-\x7f]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$host = idn_to_ascii( $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );

			if ( ! is_string( $host ) ) {
				return '';
			}
		}

		// Letters, digits, underscore and hyphen (not at either end), and any
		// non-ASCII character for the case where idn_to_ascii() is unavailable.
		$label = '[a-z0-9_\x{80}-\x{10FFFF}](?:[a-z0-9_\x{80}-\x{10FFFF}-]{0,61}[a-z0-9_\x{80}-\x{10FFFF}])?';

		if ( strlen( $host ) > 253 || 1 !== preg_match( '/^' . $label . '(?:\.' . $label . ')*$/u', $host ) ) {
			return '';
		}
	}

	if ( $port < 0 || $port > 65535 || ( isset( $parts[3] ) && 0 === $port ) ) {
		return '';
	}

	$default_port = 'https' === $scheme ? 443 : 80;

	return $scheme . '://' . $host . ( $port && $default_port !== $port ? ':' . $port : '' );
}

/**
 * Get this site's origin: scheme, host and port, with no path.
 *
 * Analytics events are recorded under the visitor's `window.location.origin`,
 * so reads made on the site's behalf use the same shape, built from home_url().
 *
 * This assumes home_url() and the address visitors load the site from give the
 * same origin. They can differ, for example when a proxy ends TLS without
 * telling WordPress (home_url() then keeps `http` while browsers report
 * `https`), or when one site answers on several domains. Use the
 * `rtgodam_site_origin` filter on those sites.
 *
 * @since 2.3.1
 *
 * @return string Origin such as `https://example.com`, or '' when home_url() has no scheme or host.
 */
function rtgodam_get_site_origin() {
	$home_url = home_url();
	$parts    = wp_parse_url( $home_url );
	$origin   = '';

	if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
		$scheme = strtolower( $parts['scheme'] );
		$origin = $scheme . '://' . strtolower( $parts['host'] );

		// Browsers leave the default port out of window.location.origin.
		$default_ports = array(
			'http'  => 80,
			'https' => 443,
		);

		if ( ! empty( $parts['port'] ) && ( $default_ports[ $scheme ] ?? null ) !== (int) $parts['port'] ) {
			$origin .= ':' . $parts['port'];
		}
	}

	$origin = rtgodam_normalize_origin( $origin );

	/**
	 * Filters the origin analytics and engagement reads send as this site's address.
	 *
	 * Return the origin visitors' browsers report as `window.location.origin`:
	 * scheme, host and any non-default port, no path, no userinfo and no trailing
	 * slash. It is lowercased; any other value is ignored.
	 *
	 * @since 2.3.1
	 *
	 * @param string $origin   Origin built from home_url().
	 * @param string $home_url The home_url() it was built from.
	 */
	$filtered = apply_filters( 'rtgodam_site_origin', $origin, $home_url );

	$filtered = rtgodam_normalize_origin( $filtered );

	return '' !== $filtered ? $filtered : $origin;
}

/**
 * Get the origin an authenticated analytics read should send for this site.
 *
 * This is the site's own origin (see rtgodam_get_site_origin()), with one
 * exception: when the request carries an origin on the same host and port and
 * the scheme is the only difference, that origin is used. It covers a proxy that
 * ends TLS without telling WordPress, where home_url() says `http` and the
 * admin's browser is on `https`. A different host (www against apex, another
 * domain) or port, a path, userinfo or a non-http scheme is ignored, so a caller
 * can only pick between the two schemes of this site's own host. Use it only on
 * routes behind a capability check; the public views route uses
 * rtgodam_get_site_origin() directly.
 *
 * @since 2.3.1
 *
 * @param mixed $requested_origin The site_url sent with the request, if any.
 * @return string Origin such as `https://example.com`, or '' when the site has none.
 */
function rtgodam_get_request_site_origin( $requested_origin ) {
	$origin    = rtgodam_get_site_origin();
	$requested = rtgodam_normalize_origin( $requested_origin );

	if ( '' === $origin || '' === $requested || $requested === $origin ) {
		return $origin;
	}

	$own = wp_parse_url( $origin );
	$req = wp_parse_url( $requested );

	if ( ( $own['host'] ?? null ) === ( $req['host'] ?? false ) && ( $own['port'] ?? null ) === ( $req['port'] ?? null ) ) {
		return $requested;
	}

	return $origin;
}

/**
 * Whether a link may be used as an `href`: it is relative, or its scheme is
 * http, https or mailto.
 *
 * The scheme is read the way the browser's URL parser reads it: tabs and
 * newlines anywhere are dropped and leading control characters and spaces are
 * ignored, so `java\tscript:` counts as `javascript:`.
 *
 * @since 2.7.0
 *
 * @param string $link Stored link.
 * @return bool
 */
function rtgodam_is_safe_link_scheme( $link ) {
	$link = preg_replace( '/^[\x00-\x20]+/', '', str_replace( array( "\t", "\n", "\r" ), '', (string) $link ) );

	if ( ! preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $link, $matches ) ) {
		return true;
	}

	return in_array( strtolower( $matches[1] ), array( 'http', 'https', 'mailto' ), true );
}

/**
 * Empty the link of any hotspot that is not an http, https or mailto URL.
 *
 * Hotspot layers are read from an attachment's `rtgodam_meta` and handed to
 * front-end script, which makes each hotspot's `link` the `href` of a link. Only
 * web and mail addresses are kept; a link on any other scheme (for example
 * `javascript:`) is emptied, so the hotspot still renders, just without a
 * destination. The same rule as getSafeLinkUrl() in assets/src/utils/safe-url.js:
 * the scheme is read the way the browser reads an `href` (tabs and newlines
 * removed, leading control characters and spaces ignored), a link without a
 * scheme is relative and kept, and a kept link is only trimmed, never rewritten.
 * Everything else in the layers is returned unchanged.
 *
 * @since 2.7.0
 *
 * @param array $layers Layers read from an attachment's `rtgodam_meta`.
 * @return array The layers, with unsafe hotspot links emptied.
 */
function rtgodam_sanitize_hotspot_links( $layers ) {
	if ( ! is_array( $layers ) ) {
		return array();
	}

	foreach ( $layers as $layer_index => $layer ) {
		if ( ! is_array( $layer ) || empty( $layer['hotspots'] ) || ! is_array( $layer['hotspots'] ) ) {
			continue;
		}

		foreach ( $layer['hotspots'] as $hotspot_index => $hotspot ) {
			if ( ! is_array( $hotspot ) || empty( $hotspot['link'] ) ) {
				continue;
			}

			$layers[ $layer_index ]['hotspots'][ $hotspot_index ]['link'] = is_string( $hotspot['link'] ) && rtgodam_is_safe_link_scheme( $hotspot['link'] )
				? trim( $hotspot['link'] )
				: '';
		}
	}

	return $layers;
}

/**
 * Whether an image URL saved on a block is this attachment's image.
 *
 * A block saves both the attachment ID and the image URL. They stop describing the same
 * image when the block is copied or imported to another site, where the same ID can be
 * a different image. The URL is this attachment's when it is:
 *
 * - the attachment's current URL, ignoring the query string (`?v=v2` and `?v=v3` are
 *   two versions of the same file);
 * - the local upload, with any extension (`…/uploads/2026/11/photo.png` for the attached
 *   file `2026/11/photo.png`, or `photo.webp` for a converted copy);
 * - a file in this attachment's folder on the GoDAM CDN, which keeps its folder when the
 *   image is replaced, even by a file with another name.
 *
 * Anything else, including a URL that can't be told apart, counts as another image.
 *
 * @since 2.11.1
 *
 * @param string $url           Image URL saved on the block.
 * @param int    $attachment_id Attachment ID saved on the block.
 * @param string $current_url   The attachment's current full-size URL, or '' if unknown.
 * @return bool
 */
function rtgodam_is_attachment_image_url( $url, $attachment_id, $current_url = '' ) {
	$saved_path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	if ( '' === $saved_path ) {
		return false;
	}
	$saved_host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );

	$current_path = (string) wp_parse_url( (string) $current_url, PHP_URL_PATH );
	$current_host = strtolower( (string) wp_parse_url( (string) $current_url, PHP_URL_HOST ) );
	if ( '' !== $current_path && $current_host === $saved_host && $current_path === $saved_path ) {
		return true;
	}

	// The local upload. `_wp_attached_file` is relative to the uploads folder; an absolute
	// path (some migrated sites) never matches here, and the URL is treated as another image.
	$attached_file = ltrim( (string) get_post_meta( $attachment_id, '_wp_attached_file', true ), '/' );
	if ( '' !== $attached_file ) {
		$attached_stem = '/' . preg_replace( '/\.[a-z0-9]+$/i', '', $attached_file );
		$saved_stem    = preg_replace( '/\.[a-z0-9]+$/i', '', $saved_path );
		if ( substr( $saved_stem, -strlen( $attached_stem ) ) === $attached_stem ) {
			return true;
		}
	}

	// The attachment's folder on the GoDAM CDN.
	$saved_dir   = substr( $saved_path, 0, (int) strrpos( $saved_path, '/' ) + 1 );
	$godam_url   = (string) get_post_meta( $attachment_id, 'rtgodam_transcoded_url', true );
	$godam_host  = strtolower( (string) wp_parse_url( $godam_url, PHP_URL_HOST ) );
	$godam_path  = (string) wp_parse_url( $godam_url, PHP_URL_PATH );
	$godam_dir   = substr( $godam_path, 0, (int) strrpos( $godam_path, '/' ) + 1 );
	$godam_files = '' !== $godam_host && strlen( $godam_dir ) > 1;

	return $godam_files && $godam_host === $saved_host && $godam_dir === $saved_dir;
}

/**
 * Return a CSS colour only when it is a plain colour value.
 *
 * Meant for colours that are printed into a style attribute, where an escaped
 * value can still carry extra declarations. Accepts a hex colour (3, 4, 6 or 8
 * digits), rgb()/rgba(), hsl()/hsla(), a CSS named colour, `transparent` and
 * `currentcolor`. Anything else, such as a value with a `;`, a `url()` or a
 * stray bracket, gives the fallback.
 *
 * @since 2.7.0
 *
 * @param mixed  $color    The stored colour.
 * @param string $fallback Value to return when the colour is not valid.
 *
 * @return string The colour, trimmed, or the fallback.
 */
function rtgodam_sanitize_css_color( $color, $fallback = '' ) {
	if ( ! is_string( $color ) ) {
		return $fallback;
	}

	$color = trim( $color );

	if ( '' === $color ) {
		return $fallback;
	}

	if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $color ) ) {
		return $color;
	}

	$part = '[+-]?(?:\d+(?:\.\d+)?|\.\d+)(?:%|deg|grad|rad|turn)?';

	if ( preg_match( '/^(?:rgb|hsl)a?\(\s*' . $part . '(?:\s*,\s*|\s+)' . $part . '(?:\s*,\s*|\s+)' . $part . '(?:\s*[,\/]\s*' . $part . ')?\s*\)$/iD', $color ) ) {
		return $color;
	}

	static $named_colors = null;

	if ( null === $named_colors ) {
		$named_colors = explode(
			' ',
			'aliceblue antiquewhite aqua aquamarine azure beige bisque black blanchedalmond blue blueviolet brown '
			. 'burlywood cadetblue chartreuse chocolate coral cornflowerblue cornsilk crimson currentcolor cyan '
			. 'darkblue darkcyan darkgoldenrod darkgray darkgreen darkgrey darkkhaki darkmagenta darkolivegreen '
			. 'darkorange darkorchid darkred darksalmon darkseagreen darkslateblue darkslategray darkslategrey '
			. 'darkturquoise darkviolet deeppink deepskyblue dimgray dimgrey dodgerblue firebrick floralwhite '
			. 'forestgreen fuchsia gainsboro ghostwhite gold goldenrod gray green greenyellow grey honeydew hotpink '
			. 'indianred indigo ivory khaki lavender lavenderblush lawngreen lemonchiffon lightblue lightcoral '
			. 'lightcyan lightgoldenrodyellow lightgray lightgreen lightgrey lightpink lightsalmon lightseagreen '
			. 'lightskyblue lightslategray lightslategrey lightsteelblue lightyellow lime limegreen linen magenta '
			. 'maroon mediumaquamarine mediumblue mediumorchid mediumpurple mediumseagreen mediumslateblue '
			. 'mediumspringgreen mediumturquoise mediumvioletred midnightblue mintcream mistyrose moccasin '
			. 'navajowhite navy oldlace olive olivedrab orange orangered orchid palegoldenrod palegreen '
			. 'paleturquoise palevioletred papayawhip peachpuff peru pink plum powderblue purple rebeccapurple red '
			. 'rosybrown royalblue saddlebrown salmon sandybrown seagreen seashell sienna silver skyblue slateblue '
			. 'slategray slategrey snow springgreen steelblue tan teal thistle tomato transparent turquoise violet '
			. 'wheat white whitesmoke yellow yellowgreen'
		);
	}

	if ( in_array( strtolower( $color ), $named_colors, true ) ) {
		return $color;
	}

	return $fallback;
}

/**
 * Build the Gravity Forms shortcode a form layer renders.
 *
 * The layer's theme is stored data and goes into a shortcode string, so it is
 * reduced to a slug (lowercase letters, numbers, dashes and underscores) and
 * cannot close the shortcode or open another one.
 *
 * @since 2.7.0
 *
 * @param array $layer The form layer: `gf_id` is the form ID, `theme` the optional Gravity Forms theme.
 *
 * @return string The `[gravityform]` shortcode.
 */
function rtgodam_get_gravityform_layer_shortcode( $layer ) {
	$theme = isset( $layer['theme'] ) && is_string( $layer['theme'] ) ? sanitize_key( $layer['theme'] ) : '';

	return sprintf(
		"[gravityform id='%d' title='false' description='false' ajax='true'%s]",
		isset( $layer['gf_id'] ) ? intval( $layer['gf_id'] ) : 0,
		$theme ? " theme='$theme'" : ''
	);
}

/**
 * Get the hosts GoDAM Central serves transcoded files from.
 *
 * Central gives each account its own subdomain on its CDN domain, for example
 * `https://abc123def4.gdcdn.us/{job_id}/video.mp4`, so a name here matches that
 * host and any subdomain of it.
 *
 * @since 2.7.0
 *
 * @return string[] Lowercase host names, without scheme, port or path.
 */
function rtgodam_get_transcoder_file_hosts() {
	/**
	 * Filters the hosts the transcoder callback may download files from.
	 *
	 * A name matches that host and any subdomain of it. Add the CDN domain of a
	 * self-hosted or staging GoDAM Central here, or a domain the CDN is served from.
	 *
	 * Since 2.8.0 these hosts also tell a caption file uploaded in WordPress apart
	 * from a copy of Central's caption, for transcripts stored before 2.8.0 (which
	 * carry no `rtgodam_transcript_source`): a file on any other host is kept as
	 * an upload and never replaced by Central's caption list.
	 *
	 * @since 2.7.0
	 *
	 * @param string[] $hosts Host names, such as `gdcdn.us`.
	 */
	$hosts = apply_filters( 'rtgodam_transcoder_file_hosts', array( 'gdcdn.us' ) );

	$clean = array();

	foreach ( is_array( $hosts ) ? $hosts : array() as $host ) {
		$host = is_string( $host ) ? strtolower( trim( $host, " \t\n\r\0\x0B." ) ) : '';

		if ( '' !== $host ) {
			$clean[] = $host;
		}
	}

	return array_values( array_unique( $clean ) );
}

/**
 * Whether a URL is a file URL on a host GoDAM Central serves transcoded files from.
 *
 * The URL must use https, carry no username or password, and name a plain host
 * that is one of rtgodam_get_transcoder_file_hosts() or a subdomain of one. It is
 * checked as written, so check the decoded form of a URL that is decoded before use.
 *
 * @since 2.7.0
 *
 * @param mixed $url URL to check.
 * @return bool
 */
function rtgodam_is_transcoder_file_url( $url ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return false;
	}

	$parts = wp_parse_url( $url );

	if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return false;
	}

	$host = strtolower( rtrim( $parts['host'], '.' ) );

	// Letters, digits and hyphens only, so nothing here can be read as another host.
	if ( 1 !== preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host ) ) {
		return false;
	}

	foreach ( rtgodam_get_transcoder_file_hosts() as $allowed_host ) {
		if ( $host === $allowed_host || substr( $host, -( strlen( $allowed_host ) + 1 ) ) === '.' . $allowed_host ) {
			return true;
		}
	}

	return false;
}

/**
 * Splits a block's `style.border.radius` into its four corners as CSS values.
 *
 * The block editor saves either one value for all corners, or an array with
 * `topLeft`, `topRight`, `bottomRight` and `bottomLeft`, any of which may be
 * missing. Numbers get `px`, and a preset reference such as
 * `var:preset|border-radius|md` becomes `var(--wp--preset--border-radius--md)`.
 * A value with characters that cannot be part of a length is dropped, so the
 * result is safe to print in a `style` attribute.
 *
 * @since 2.11.1
 *
 * @param mixed $radius Saved radius.
 *
 * @return array|null `array( 'tl' => …, 'tr' => …, 'br' => …, 'bl' => … )`, with an empty string for a corner that is not set, or null when no corner is set.
 */
function rtgodam_get_border_radius_corners( $radius ) {
	$to_css = static function ( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value . 'px';
		}
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		if ( 0 === strpos( $value, 'var:' ) ) {
			$value = 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')';
		}

		return 1 === preg_match( '/^[a-zA-Z0-9.%()\-\s,+*\/]+$/', $value ) ? $value : '';
	};

	if ( is_array( $radius ) ) {
		$values = array(
			$to_css( $radius['topLeft'] ?? '' ),
			$to_css( $radius['topRight'] ?? '' ),
			$to_css( $radius['bottomRight'] ?? '' ),
			$to_css( $radius['bottomLeft'] ?? '' ),
		);
	} else {
		$values = array_fill( 0, 4, $to_css( $radius ) );
	}

	if ( '' === implode( '', $values ) ) {
		return null;
	}

	return array_combine( array( 'tl', 'tr', 'br', 'bl' ), $values );
}
