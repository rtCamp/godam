<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.0
 *
 * @package GoDAM
 * @subpackage GoDAM/Admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * The admin-specific functionality of the plugin.
 *
 * @since       1.0.0
 *
 * @package    GoDAM
 * @subpackage GoDAM/Admin
 */
class RTGODAM_Transcoder_Admin {

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {

		include_once RTGODAM_PATH . 'admin/class-rtgodam-transcoder-handler.php'; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingCustomConstant
		include_once RTGODAM_PATH . 'admin/godam-transcoder-actions.php'; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingCustomConstant

		new RTGODAM_Transcoder_Handler();

		if ( is_admin() ) {
			if ( is_multisite() ) {
				add_action( 'network_admin_notices', array( $this, 'api_activation_admin_notice' ) );
			}
			add_action( 'admin_notices', array( $this, 'api_activation_admin_notice' ) );
			add_action( 'admin_notices', array( $this, 'dashboard_offer_banner' ) );
			add_action( 'admin_notices', array( $this, 'free_plan_admin_notice' ) );
			add_action( 'admin_notices', array( $this, 'usage_limit_notices' ) );
			add_action( 'admin_notices', array( $this, 'posthog_tracking_notice' ) );
			add_action( 'admin_notices', array( $this, 'api_key_status_notice' ) );
			add_action( 'admin_notices', array( $this, 'subscription_ended_notice' ) );
			add_action( 'wp_ajax_godam_dismiss_subscription_ended_notice', array( $this, 'dismiss_subscription_ended_notice' ) );
			add_action( 'admin_notices', array( $this, 'preflight_notices' ) );
			add_action( 'wp_ajax_godam_dismiss_preflight_notice', array( $this, 'dismiss_preflight_notice' ) );
			add_action( 'admin_notices', array( $this, 'woo_integration_promo_notice' ) );
			add_action( 'admin_init', array( $this, 'handle_posthog_tracking_action' ) );
			add_action( 'admin_init', array( $this, 'handle_clear_godam_cache' ) );
			add_action( 'wp_ajax_rtgodam_dismiss_free_plan_notice', array( $this, 'dismiss_free_plan_notice' ) );
			add_action( 'wp_ajax_rtgodam_dismiss_woo_promo_notice', array( $this, 'dismiss_woo_promo_notice' ) ); 
		}
	}

	/**
	 * Display admin notice for activating the api key and handle dismissal.
	 *
	 * @since 1.0.0
	 */
	public function api_activation_admin_notice() {
		if ( ! $this->is_dashboard_screen() ) {
			return;
		}

		// Get the api key key from the site options.
		$api_key = \RTGODAM\Inc\Helpers\Api_Key::get_key();

		// Admin URL to the video editor settings page.
		$video_editor_settings_url = admin_url( 'admin.php?page=rtgodam_settings#video-settings' );

		// Get plugin activation time.
		$activation_time       = get_option( 'rtgodam_plugin_activation_time', 0 );
		$days_since_activation = ( time() - $activation_time ) / DAY_IN_SECONDS;

		// Show regular admin notice.
		if ( empty( $api_key ) ) {
			return;
		}

		// Get stored usage data.
		$usage_data = get_option( 'rtgodam-usage', array() );
		$usage_data = isset( $usage_data[ $api_key ] ) ? (array) $usage_data[ $api_key ] : null;

		if ( empty( $usage_data ) ) {
			$this->render_admin_notice(
				sprintf(
					// translators: %s is the URL to the plugin settings page where the API key can be activated.
					__( 'Enjoy using our <strong>DAM and Media Editor</strong> features for free! To unlock Transcoding, Analytics and more, <a href="%s">please activate your API key.</a>', 'godam' ),
					esc_url( $video_editor_settings_url )
				),
				'warning',
				true,
				false
			);
			return;
		}

		$status              = $usage_data['status'] ?? '';
		$subscription_status = $usage_data['subscription_status'] ?? '';
		$subscription_end    = isset( $usage_data['end_date'] ) ? strtotime( $usage_data['end_date'] ) : null;
		$trial_end           = isset( $usage_data['trial_end_date'] ) ? strtotime( $usage_data['trial_end_date'] ) : null;
		$current_time        = time();
		$grace_period_days   = 30;

		// If the user is in trial mode, show trial expiry notice.
		if ( in_array( $subscription_status, array( 'Trialing', 'Trialling' ), true ) && $trial_end ) {
			$days_until_trial_end = ceil( ( $trial_end - $current_time ) / DAY_IN_SECONDS );

			if ( $days_until_trial_end > 0 ) {
				$this->render_admin_notice(
					sprintf(
						/* translators: %d: Number of days until trial ends */
						__( 'Your product is under trial. You will be charged after <strong>%d days</strong>. If you wish to cancel, please visit <a href="https://app.godam.io/subscription/my-account" target="_blank">your subscription settings</a>.', 'godam' ),
						$days_until_trial_end
					),
					'warning',
					false,
					false
				);
				return;
			}
		}

		// If the API key is Active, no need to show any notice.
		if ( 'Active' === $status ) {
			return;
		}

		// Check subscription expiry and display appropriate messages.
		if ( $subscription_end ) {
			$days_until_deletion = floor( ( $subscription_end + ( $grace_period_days * DAY_IN_SECONDS ) - $current_time ) / DAY_IN_SECONDS );

			if ( $days_until_deletion > 0 ) {
				$this->render_admin_notice(
					sprintf(
						/* translators: %d: Number of days until transcoded videos are deleted after subscription ends */
						__( 'Your subscription has ended. No further transcoding can be done. Transcoded videos will be removed after <strong>%d days</strong>, and Pro features will not be accessible. After the 30-day grace period, already transcoded videos will no longer be served from the CDN. Renew your subscription to keep it up and running.', 'godam' ),
						$days_until_deletion
					),
					'error',
					true,
					false,
					'activate'
				);
				return;
			} else {
				$this->render_admin_notice(
					sprintf(
						// translators: %s is the URL to the plugin settings page where the API key can be activated.
						__( 'Enjoy using our <strong>DAM and Media Editor</strong> features for free! To unlock Transcoding, Analytics and more, <a href="%s">please activate your API key.</a>', 'godam' ),
						esc_url( $video_editor_settings_url )
					),
					'error',
					true,
					false
				);
				return;
			}
		}

		// Default fallback notice (if none of the above conditions are met).
		$this->render_admin_notice(
			sprintf(
				// translators: %s is the URL to the plugin settings page where the API key can be activated.
				__( 'Enjoy using our <strong>DAM and Media Editor</strong> features for free! To unlock Transcoding, Analytics and more, <a href="%s">please activate your API key.</a>', 'godam' ),
				esc_url( $video_editor_settings_url )
			),
			'warning',
			true,
			false
		);
	}

	/**
	 * Render an admin notice for API key activation or expiry warnings.
	 *
	 * @param string $message The message to display.
	 * @param string $notice_type Type of notice (warning, error, etc.).
	 * @param bool   $include_buttons Whether to include action buttons (default: false).
	 * @param bool   $show_godam_message Whether to show the GoDAM update message (default: false).
	 * @param string $button_type The type of button to display (default: 'editor').
	 */
	private function render_admin_notice( $message, $notice_type = 'warning', $include_buttons = false, $show_godam_message = false, $button_type = 'editor' ) {
		// Get the GoDAM logo URL.
		$logo_url = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );

		$button_label = ( 'activate' === $button_type ) ? esc_html__( 'Activate API Key', 'godam' ) : esc_html__( 'Use Media Editor', 'godam' );
		$button_link  = ( 'activate' === $button_type ) ? admin_url( 'admin.php?page=rtgodam_settings' ) : admin_url( 'admin.php?page=rtgodam_media_editor' );

		?>
		<div class="notice notice-<?php echo esc_attr( $notice_type ); ?> is-dismissible rt-transcoder-api-key-notice">

		<div class="godam-notice-header">
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr__( 'GoDAM Logo', 'godam' ); ?>" class="godam-logo">
			<div>
				<?php if ( $show_godam_message ) : ?>
					<p>
						<?php esc_html_e( 'Welcome to GoDAM! Thank you for using our product.', 'godam' ); ?>
					</p>
				<?php endif; ?>

				<p>
				<?php
				echo wp_kses(
					$message,
					array(
						'strong' => array(),
						'a'      => array(
							'href'   => array(),
							'target' => array(),
						),
					)
				);
				?>
					</p>

				<?php if ( $include_buttons ) : ?>
					<p>
						<a href="<?php echo esc_url( $button_link ); ?>" class="button button-primary">
							<?php echo esc_html( $button_label ); ?>
						</a>
						<a href="https://godam.io/" class="button button-secondary" target="_blank">
							<?php esc_html_e( 'Learn More', 'godam' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>
		</div>
		</div>
		<?php
	}

	/**
	 * Display the seasonal offer notice on the WordPress dashboard.
	 *
	 * @return void
	 */
	public function dashboard_offer_banner() {
		if ( ! $this->is_dashboard_screen() ) {
			return;
		}

		\RTGODAM\Inc\Offer_Notice::render( 'dashboard' );
	}

	/**
	 * Display free plan admin notice for users without API key.
	 *
	 * @return void
	 */
	public function free_plan_admin_notice() {
		if ( ! $this->is_dashboard_screen() ) {
			return;
		}

		// Only show to users without an API key.
		if ( rtgodam_is_api_key_valid() ) {
			return;
		}

		// One promotional banner at a time: the seasonal offer replaces this notice while it shows.
		if ( \RTGODAM\Inc\Offer_Notice::should_show() ) {
			return;
		}

		// Check if user has dismissed this notice recently (within 7 days).
		$dismissed_timestamp = get_option( 'rtgodam_free_plan_notice_dismissed_timestamp', false );
		if ( $dismissed_timestamp && ( time() - $dismissed_timestamp ) < ( 7 * DAY_IN_SECONDS ) ) {
			return;
		}

		// Get the GoDAM logo URL.
		$logo_url = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );

		?>
		<div class="notice notice-info is-dismissible rtgodam-free-plan-notice">
			<div class="godam-notice-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php esc_attr_e( 'GoDAM Logo', 'godam' ); ?>" class="godam-logo" />
				<div>
					<p style="font-size: 16px; font-weight: 600; margin-bottom: 15px;">
						<?php esc_html_e( 'Unlock Video Analytics, Transcoding and more with GoDAM Pro. Start with a free 60-day trial.', 'godam' ); ?>
					</p>
					<div style="display: flex; gap: 10px; margin-top: 10px; margin-bottom: 15px;">
						<a href="<?php echo esc_url( RTGODAM_IO_API_BASE . '/pricing?utm_campaign=free-plan-notice&utm_source=plugin&utm_medium=admin-notice&utm_content=dashboard' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
							<?php esc_html_e( 'Get your Free Plan', 'godam' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=rtgodam_settings#api-key' ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Activate API Key', 'godam' ); ?>
						</a>
					</div>
				</div>
			</div>
		</div>
		<script>
			jQuery(document).ready(function($) {
				// Use event delegation to handle the click even if the button is added dynamically
				$(document).on('click', '.rtgodam-free-plan-notice .notice-dismiss', function() {
					var $notice = $(this).closest('.rtgodam-free-plan-notice');

					// Hide the notice immediately when clicked
					$notice.fadeOut();

					// Store dismissal timestamp via AJAX
					var url = (typeof ajaxurl !== 'undefined') ? ajaxurl : 'admin-ajax.php';
					$.post(url, {
						action: 'rtgodam_dismiss_free_plan_notice',
						nonce: '<?php echo esc_js( wp_create_nonce( 'dismiss_free_plan_notice' ) ); ?>'
					});
				});
			});
		</script>
		<?php
	}

	/**
	 * Dismiss the free plan notice.
	 *
	 * @return void
	 */
	public function dismiss_free_plan_notice() {
		check_ajax_referer( 'dismiss_free_plan_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'godam' ) ), 403 );
		}

		// Store timestamp for 7-day temporary dismissal.
		update_option( 'rtgodam_free_plan_notice_dismissed_timestamp', time() );

		wp_die();
	}

	/**
	 * Dismiss the WooCommerce integration promo notice.
	 *
	 * @return void
	 */
	public function dismiss_woo_promo_notice() {
		check_ajax_referer( 'dismiss_woo_promo_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'godam' ) ), 403 );
		}

		// Store timestamp for 30-day temporary dismissal.
		update_option( 'rtgodam_woo_promo_dismissed_timestamp', time() );

		wp_die();
	}

	/**
	 * Check if the current screen is the dashboard.
	 *
	 * @return bool
	 */
	public function is_dashboard_screen() {
		$current_screen = get_current_screen();
		return isset( $current_screen->id ) && 'dashboard' === $current_screen->id;
	}

	/**
	 * Handle the cache clearing request for GoDAM usage data.
	 * This runs on admin_init to ensure headers haven't been sent yet.
	 *
	 * @since 1.5.0
	 */
	public function handle_clear_godam_cache() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified below.
		if ( ! isset( $_GET['clear_godam_cache'] ) ) {
			return;
		}

		// Verify user capabilities.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Verify nonce.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'clear_godam_cache' ) ) {
			return;
		}

		// Clear the cache.
		delete_option( 'rtgodam_user_data' );

		// Build redirect URL safely.
		$current_url = remove_query_arg( array( 'clear_godam_cache', '_wpnonce' ) );

		// Perform the redirect with error handling.
		if ( ! headers_sent() ) {
			wp_safe_redirect( $current_url );
			exit;
		}
	}

	/**
	 * Display usage limit notices when bandwidth/storage usage is high.
	 */
	public function usage_limit_notices() {
		// Only show on admin pages.
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}

		// Only show to users who can manage options.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// On the Dashboard, the GoDAM widget shows storage and bandwidth alerts itself.
		if ( \RTGODAM\Inc\Dashboard_Widget::get_instance()->shows_account_alerts() ) {
			return;
		}

		// Don't show usage notices if no API key is configured.
		$api_key = \RTGODAM\Inc\Helpers\Api_Key::get_key();
		if ( empty( $api_key ) ) {
			return;
		}

		// Get user data with usage information.
		$user_data = rtgodam_get_user_data( true );

		// Check if we have valid usage data.
		if ( empty( $user_data ) || ! isset( $user_data['bandwidthUsed'] ) || ! isset( $user_data['totalBandwidth'] ) ||
			! isset( $user_data['storageUsed'] ) || ! isset( $user_data['totalStorage'] ) ) {
			return;
		}

		// Calculate usage percentages.
		$bandwidth_used  = floatval( $user_data['bandwidthUsed'] );
		$bandwidth_total = floatval( $user_data['totalBandwidth'] );
		$storage_used    = floatval( $user_data['storageUsed'] );
		$storage_total   = floatval( $user_data['totalStorage'] );

		$bandwidth_percentage = $bandwidth_total > 0 ? ( $bandwidth_used / $bandwidth_total ) * 100 : 0;
		$storage_percentage   = $storage_total > 0 ? ( $storage_used / $storage_total ) * 100 : 0;

		// Check for exceeded limits (highest priority) - only storage blocks transcoding.
		$bandwidth_exceeded = $bandwidth_used > $bandwidth_total;
		$storage_exceeded   = $storage_used > $storage_total;

		if ( $storage_exceeded ) {
			$this->display_limit_exceeded_notice( $bandwidth_exceeded, $storage_exceeded, $bandwidth_percentage, $storage_percentage );
			return; // Don't show warning notice if storage limits are exceeded.
		}

		// Check for bandwidth exceeded (warning but transcoding still works).
		if ( $bandwidth_exceeded ) {
			$this->display_bandwidth_exceeded_notice( $bandwidth_percentage );
			return; // Don't show regular warning notice if bandwidth is exceeded.
		}

		// Check for 80% warning level.
		$bandwidth_warning = $bandwidth_percentage >= 80;
		$storage_warning   = $storage_percentage >= 80;

		if ( $bandwidth_warning || $storage_warning ) {
			$this->display_limit_warning_notice( $bandwidth_warning, $storage_warning, $bandwidth_percentage, $storage_percentage );
		}
	}

	/**
	 * Display notice when usage limits are exceeded.
	 *
	 * @param bool  $bandwidth_exceeded Whether bandwidth limit is exceeded.
	 * @param bool  $storage_exceeded Whether storage limit is exceeded.
	 * @param float $bandwidth_percentage Current bandwidth usage percentage.
	 * @param float $storage_percentage Current storage usage percentage.
	 */
	private function display_limit_exceeded_notice( $bandwidth_exceeded, $storage_exceeded, $bandwidth_percentage, $storage_percentage ) {
		$message_parts = array();

		if ( $bandwidth_exceeded && $storage_exceeded ) {
			$message_parts[] = sprintf(
				/* translators: %1$s: bandwidth percentage, %2$s: storage percentage */
				__( 'Your bandwidth (%1$s%%) and storage (%2$s%%) usage have exceeded your plan limits.', 'godam' ),
				'<strong>' . number_format( $bandwidth_percentage, 1 ) . '</strong>',
				'<strong>' . number_format( $storage_percentage, 1 ) . '</strong>'
			);
		} elseif ( $bandwidth_exceeded ) {
			$message_parts[] = sprintf(
				/* translators: %s: bandwidth percentage */
				__( 'Your bandwidth usage (%s%%) has exceeded your plan limit.', 'godam' ),
				'<strong>' . number_format( $bandwidth_percentage, 1 ) . '</strong>'
			);
		} elseif ( $storage_exceeded ) {
			$message_parts[] = sprintf(
				/* translators: %s: storage percentage */
				__( 'Your storage usage (%s%%) has exceeded your plan limit.', 'godam' ),
				'<strong>' . number_format( $storage_percentage, 1 ) . '</strong>'
			);
		}

		$message_parts[] = __( 'Transcoding requests may be blocked until you upgrade your plan.', 'godam' );

		$message = implode( ' ', $message_parts );

		// Get the GoDAM logo URL.
		$logo_url = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );

		?>
		<div class="notice notice-error is-dismissible">
			<div class="godam-notice-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="GoDAM Logo" class="godam-logo">
				<div>
					<p><strong><?php esc_html_e( 'GoDAM Usage Limit Exceeded', 'godam' ); ?></strong></p>
					<p><?php echo wp_kses( $message, array( 'strong' => array() ) ); ?></p>
					<p>
						<a href="https://app.godam.io/web/billing?tab=Plans" target="_blank" rel="noopener noreferrer" class="button button-primary">
							<?php esc_html_e( 'Upgrade Your Plan', 'godam' ); ?>
						</a>
						<a href="https://godam.io/docs/troubleshooting/bandwidth-storage?utm_source=wordpress-plugin&utm_medium=admin-notice&utm_campaign=limit-exceeded&utm_content=learn-more-button" target="_blank" rel="noopener noreferrer" class="button button-secondary">
							<?php esc_html_e( 'Learn More', 'godam' ); ?>
						</a>
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'clear_godam_cache', '1' ), 'clear_godam_cache' ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Refresh Status', 'godam' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Display warning notice when usage reaches 80%.
	 *
	 * @param bool  $bandwidth_warning Whether bandwidth is at warning level.
	 * @param bool  $storage_warning Whether storage is at warning level.
	 * @param float $bandwidth_percentage Current bandwidth usage percentage.
	 * @param float $storage_percentage Current storage usage percentage.
	 */
	private function display_limit_warning_notice( $bandwidth_warning, $storage_warning, $bandwidth_percentage, $storage_percentage ) {
		$message_parts = array();

		if ( $bandwidth_warning && $storage_warning ) {
			$message_parts[] = sprintf(
				/* translators: %1$s: bandwidth percentage, %2$s: storage percentage */
				__( 'Your bandwidth (%1$s%%) and storage (%2$s%%) usage are approaching your plan limits.', 'godam' ),
				'<strong>' . number_format( $bandwidth_percentage, 1 ) . '</strong>',
				'<strong>' . number_format( $storage_percentage, 1 ) . '</strong>'
			);
		} elseif ( $bandwidth_warning ) {
			$message_parts[] = sprintf(
				/* translators: %s: bandwidth percentage */
				__( 'Your bandwidth usage (%s%%) is approaching your plan limit.', 'godam' ),
				'<strong>' . number_format( $bandwidth_percentage, 1 ) . '</strong>'
			);
		} elseif ( $storage_warning ) {
			$message_parts[] = sprintf(
				/* translators: %s: storage percentage */
				__( 'Your storage usage (%s%%) is approaching your plan limit.', 'godam' ),
				'<strong>' . number_format( $storage_percentage, 1 ) . '</strong>'
			);
		}

		$message_parts[] = __( 'Consider upgrading your plan to avoid service interruptions.', 'godam' );

		$message = implode( ' ', $message_parts );

		// Get the GoDAM logo URL.
		$logo_url = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );

		?>
		<div class="notice notice-warning is-dismissible">
			<div class="godam-notice-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="GoDAM Logo" class="godam-logo">
				<div>
					<p><strong><?php esc_html_e( 'GoDAM Usage Warning', 'godam' ); ?></strong></p>
					<p><?php echo wp_kses( $message, array( 'strong' => array() ) ); ?></p>
					<p>
						<a href="https://app.godam.io/web/billing?tab=Plans" target="_blank" rel="noopener noreferrer" class="button button-primary">
							<?php esc_html_e( 'View Plans', 'godam' ); ?>
						</a>
						<a href="https://godam.io/docs/troubleshooting/bandwidth-storage?utm_source=wordpress-plugin&utm_medium=admin-notice&utm_campaign=usage-warning&utm_content=learn-more-button" target="_blank" rel="noopener noreferrer" class="button button-secondary">
							<?php esc_html_e( 'Learn More', 'godam' ); ?>
						</a>
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'clear_godam_cache', '1' ), 'clear_godam_cache' ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Refresh Status', 'godam' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Display notice when bandwidth limit is exceeded (but transcoding still works).
	 *
	 * @param float $bandwidth_percentage Current bandwidth usage percentage.
	 */
	private function display_bandwidth_exceeded_notice( $bandwidth_percentage ) {
		$message = sprintf(
			/* translators: %s: bandwidth percentage */
			__( 'Your bandwidth usage (%s%%) has exceeded your plan limit. Your videos keep playing; upgrade your plan to stay within your limit.', 'godam' ),
			'<strong>' . number_format( $bandwidth_percentage, 1 ) . '</strong>'
		);

		// Get the GoDAM logo URL.
		$logo_url = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );

		?>
		<div class="notice notice-error is-dismissible">
			<div class="godam-notice-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="GoDAM Logo" class="godam-logo">
				<div>
					<p><strong><?php esc_html_e( 'GoDAM Bandwidth Exceeded', 'godam' ); ?></strong></p>
					<p><?php echo wp_kses( $message, array( 'strong' => array() ) ); ?> <?php esc_html_e( 'Transcoding will continue to work.', 'godam' ); ?></p>
					<p>
						<a href="https://app.godam.io/web/billing?tab=Plans" target="_blank" rel="noopener noreferrer" class="button button-primary">
							<?php esc_html_e( 'Upgrade Your Plan', 'godam' ); ?>
						</a>
						<a href="https://godam.io/docs/troubleshooting/bandwidth-storage?utm_source=wordpress-plugin&utm_medium=admin-notice&utm_campaign=bandwidth-exceeded&utm_content=learn-more-button" target="_blank" rel="noopener noreferrer" class="button button-secondary">
							<?php esc_html_e( 'Learn More', 'godam' ); ?>
						</a>
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'clear_godam_cache', '1' ), 'clear_godam_cache' ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Refresh Status', 'godam' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Display PostHog tracking notice.
	 *
	 * Only shown on the WP Dashboard.
	 *
	 * @since 1.5.0
	 */
	public function posthog_tracking_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only show on the WP Dashboard screen.
		if ( ! $this->is_dashboard_screen() ) {
			return;
		}

		$settings = get_option( 'rtgodam-settings', array() );

		// Tracking starts only after an admin answers this notice (or sets the toggle on the Help page).
		// Once they have, posthog_initialized is true and the notice stays hidden, whether they chose Allow or No thanks.
		if ( ! empty( $settings['general']['posthog_initialized'] ) ) {
			return;
		}

		$optin_url  = wp_nonce_url( add_query_arg( 'godam_tracker_optin', 'true' ), 'godam_tracker_action' );
		$optout_url = wp_nonce_url( add_query_arg( 'godam_tracker_optout', 'true' ), 'godam_tracker_action' );

		$notice = sprintf(
			__( 'Want to help make <strong>GoDAM</strong> even more awesome? Allow GoDAM to collect diagnostic data and usage information.', 'godam' )
		);

		$policy_url = 'https://posthog.com/privacy';

		echo '<div class="updated"><p>';
		echo wp_kses_post( $notice );
		echo ' (<a class="godam-insights-data-we-collect" href="#">' . esc_html__( 'what we collect', 'godam' ) . '</a>)';
		echo '<div class="description" style="display:none; margin-top: 10px; padding: 10px; background: #f9f9f9; border: 1px solid #e5e5e5; border-radius: 4px;">';
		echo '<p style="margin-top: 0;"><strong>' . esc_html__( 'Data we collect:', 'godam' ) . '</strong></p>';
		echo '<ul style="list-style: disc; margin-left: 20px;">';
		echo '<li>' . esc_html__( 'Server environment details (PHP, MySQL, Server, and WordPress versions)', 'godam' ) . '</li>';
		echo '<li>' . esc_html__( 'Site and user count (Language and number of users)', 'godam' ) . '</li>';
		echo '<li>' . esc_html__( 'Plugin details (Number of active and inactive plugins)', 'godam' ) . '</li>';
		echo '<li>' . esc_html__( 'Usage data (Interactions, navigation, session replays, heatmaps, and errors via PostHog)', 'godam' ) . '</li>';
		echo '</ul>';
		echo '<p style="margin-bottom: 0;">';
		printf(
			wp_kses(
				/* translators: %s: PostHog privacy policy URL */
				__( 'We use PostHog to collect this data. <a href="%s" target="_blank">Learn more</a>. This can be disabled from the settings on the Help page.', 'godam' ),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
					),
				)
			),
			esc_url( $policy_url )
		);
		echo '</p></div>';
		echo '</p><p class="submit">';
		echo '&nbsp;<a href="' . esc_url( $optin_url ) . '" class="button-primary button-large">' . esc_html__( 'Allow', 'godam' ) . '</a>';
		echo '&nbsp;<a href="' . esc_url( $optout_url ) . '" class="button-secondary button-large">' . esc_html__( 'No thanks', 'godam' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Display admin notice when API key is expired or invalid in dashboard, and media library.
	 *
	 * @since 1.7.0
	 */
	public function api_key_status_notice() {
		// Only show on dashboard, media library pages.
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'upload', 'media' ), true ) ) {
			return;
		}

		// On the Dashboard, the GoDAM widget shows the key alert itself.
		if ( \RTGODAM\Inc\Dashboard_Widget::get_instance()->shows_account_alerts() ) {
			return;
		}

		// Get API key.
		$api_key = \RTGODAM\Inc\Helpers\Api_Key::get_key();
		if ( empty( $api_key ) ) {
			return; // No API key, no need to show status notice.
		}

		// Get user data which includes the current status including temporary verification_failed.
		$user_data = rtgodam_get_user_data( true );

		// Check API key status from user data (includes transient verification_failed).
		$api_key_status = isset( $user_data['apiKeyStatus'] ) ? $user_data['apiKeyStatus'] : \RTGODAM\Inc\Enums\Api_Key_Status::VALID;

		$connection_status = $user_data['connectionStatus'] ?? '';
		$key_works         = \RTGODAM\Inc\Enums\Api_Key_Status::VALID === $api_key_status;

		// On a trial, say how long is left so the owner can upgrade before features stop.
		if ( $key_works && \RTGODAM\Inc\Enums\Connection_Status::TRIAL === $connection_status ) {
			$this->render_trial_notice( $user_data['trialDaysLeft'] ?? null, $user_data['renewalUrl'] ?? '' );
			return;
		}


		// Only show notice for expired or verification_failed status.
		if ( \RTGODAM\Inc\Enums\Api_Key_Status::VALID === $api_key_status ) {
			return;
		}

		$settings_url = admin_url( 'admin.php?page=rtgodam_settings#video-settings' );
		// A lapsed plan is renewed on GoDAM, for this site's organization when known.
		$renewal_url = ! empty( $user_data['renewalUrl'] ) ? $user_data['renewalUrl'] : $settings_url;

		// Central refused the key but the plan hasn't lapsed (this site isn't on the key's
		// allowed sites, or Central doesn't know the key): renewing can't fix that, so point
		// to the settings with the generic message below.
		$plan_lapsed = in_array( $connection_status, array( '', \RTGODAM\Inc\Enums\Connection_Status::EXPIRED ), true );
		if ( \RTGODAM\Inc\Enums\Api_Key_Status::EXPIRED === $api_key_status && ! $plan_lapsed ) {
			$api_key_status = 'refused';
		}

		$status_messages = array(
			\RTGODAM\Inc\Enums\Api_Key_Status::EXPIRED => sprintf(
				/* translators: %s: URL to settings page */
				__( 'Your GoDAM API key has expired. Transcoding and other Pro features are currently disabled. Please <a href="%s">renew your subscription</a> to restore access.', 'godam' ),
				esc_url( $renewal_url )
			),
			\RTGODAM\Inc\Enums\Api_Key_Status::VERIFICATION_FAILED => sprintf(
				/* translators: %s: URL to settings page */
				__( 'Temporarily unable to verify your GoDAM API key. Transcoding may not work. Please <a href="%s">check your settings</a> or try refreshing the status.', 'godam' ),
				esc_url( $settings_url )
			),
		);

		$message = isset( $status_messages[ $api_key_status ] )
			? $status_messages[ $api_key_status ]
			: sprintf(
				/* translators: %s: URL to settings page */
				__( 'There is an issue with your GoDAM API key. Transcoding may not work. Please <a href="%s">check your settings</a>.', 'godam' ),
				esc_url( $settings_url )
			);

		$notice_type = ( \RTGODAM\Inc\Enums\Api_Key_Status::EXPIRED === $api_key_status ) ? 'error' : 'warning';

		echo '<div class="notice notice-' . esc_attr( $notice_type ) . ' is-dismissible">';
		echo '<p>' . wp_kses_post( $message ) . '</p>';
		echo '</div>';
	}

	/**
	 * Ask to renew a subscription that ended while the licence is still active.
	 *
	 * Pro features keep working, so this is a dismissible notice in wp-admin only, never a
	 * screen over the dashboard and never on the site. Dismissed, it stays hidden until the
	 * subscription lapses again (\RTGODAM\Inc\Helpers\Connection::record()).
	 *
	 * @since 2.11.0
	 *
	 * @return void
	 */
	public function subscription_ended_notice() {
		if ( ! current_user_can( 'manage_options' ) || '' === \RTGODAM\Inc\Helpers\Api_Key::get_key() ) {
			return;
		}

		if ( ! \RTGODAM\Inc\Helpers\Connection::should_show_subscription_ended_notice() ) {
			return;
		}

		$renewal_url = \RTGODAM\Inc\Helpers\Connection::get_renewal_url();
		?>
		<div class="notice notice-warning is-dismissible godam-subscription-ended-notice" data-nonce="<?php echo esc_attr( wp_create_nonce( 'godam_dismiss_subscription_ended_notice' ) ); ?>">
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: opening link tag to renew the GoDAM subscription, 2: closing link tag */
						__( 'Your GoDAM subscription has ended. %1$sRenew%2$s to keep Pro features.', 'godam' ),
						'<a href="' . esc_url( $renewal_url ) . '" target="_blank" rel="noopener noreferrer">',
						'</a>'
					),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the dismissal of the "subscription has ended" notice for the whole site.
	 *
	 * @since 2.11.0
	 *
	 * @return void
	 */
	public function dismiss_subscription_ended_notice() {
		check_ajax_referer( 'godam_dismiss_subscription_ended_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to dismiss this notice.', 'godam' ) ), 403 );
		}

		\RTGODAM\Inc\Helpers\Connection::dismiss_subscription_ended_notice();

		wp_send_json_success();
	}

	/**
	 * Say how long the GoDAM trial has left, with a link to upgrade.
	 *
	 * @since 2.11.0
	 *
	 * @param int|null $days_left   Whole days left, or null when Central didn't say.
	 * @param string   $upgrade_url Where to upgrade.
	 *
	 * @return void
	 */
	private function render_trial_notice( $days_left, $upgrade_url ) {
		if ( null === $days_left ) {
			return;
		}

		if ( 0 === (int) $days_left ) {
			$message = __( 'Your GoDAM trial ends today.', 'godam' );
		} else {
			$message = sprintf(
				/* translators: %d: days left in the GoDAM trial */
				_n( 'Your GoDAM trial ends in %d day.', 'Your GoDAM trial ends in %d days.', (int) $days_left, 'godam' ),
				(int) $days_left
			);
		}

		echo '<div class="notice notice-info godam-trial-notice">';
		echo '<p>' . esc_html( $message );

		if ( '' !== $upgrade_url ) {
			echo ' <a href="' . esc_url( $upgrade_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to keep transcoding and other Pro features', 'godam' ) . '</a>';
		}

		echo '</p></div>';
	}

	/**
	 * Show the problems GoDAM Central's licence preflight found on this site.
	 *
	 * The notice speaks to the site owner: what goes wrong and the likely cause, in a
	 * sentence, then where to fix it. Central's own messages are diagnostics meant for
	 * support, so the notice links to the troubleshooting guide and to support instead.
	 *
	 * The four callback checks share a cause (something between Central and this site
	 * is blocking the requests), so they make one notice. Any other failing or warning
	 * check gets a notice of its own. They go away once Central's next check passes, which
	 * can take hours (Central caches the result), so like the API key status notice they
	 * show only on the Dashboard and Media screens.
	 *
	 * An administrator can close each one. That hides it for them for a week, or until the
	 * check passes, because a real failure leaves new videos at "Processing"
	 * (\RTGODAM\Inc\Helpers\Preflight_Notices).
	 *
	 * GoDAM's own screens strip admin notices; the settings page shows the same
	 * checks itself, and there they can't be closed.
	 *
	 * @since 2.3.2
	 *
	 * @see https://github.com/rtCamp/godam-core/issues/856
	 */
	public function preflight_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'upload', 'media' ), true ) ) {
			return;
		}

		$issues = rtgodam_get_preflight_issues();

		if ( empty( $issues ) ) {
			return;
		}

		foreach ( \RTGODAM\Inc\Helpers\Preflight_Notices::get_problems( $issues ) as $problem ) {
			if ( \RTGODAM\Inc\Helpers\Preflight_Notices::is_dismissed( $problem['key'] ) ) {
				continue;
			}

			$type  = 'fail' === $problem['status'] ? 'error' : 'warning';
			$check = $problem['check'];

			if ( null === $check ) {
				$this->display_preflight_notice(
					$problem['key'],
					$type,
					__( 'Your site can\'t receive transcoding updates', 'godam' ),
					__( 'New videos may stay at "Processing" because transcoding updates can\'t reach this site. A firewall, security plugin or Cloudflare rule is usually blocking it.', 'godam' ),
					'site-not-reachable'
				);
				continue;
			}

			$this->display_preflight_notice(
				$problem['key'],
				$type,
				$check['label'] ?? __( 'Setup check', 'godam' ),
				// Central's fix text is written for site owners; its raw diagnostic isn't, so a
				// check without one gets plain copy instead.
				'' !== ( $check['remediation'] ?? '' )
					? $check['remediation']
					: __( 'A setup check for this site didn\'t pass. See how to fix it, or contact support.', 'godam' )
			);
		}
	}

	/**
	 * Save that the current user closed a preflight notice.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public function dismiss_preflight_notice() {
		check_ajax_referer( 'godam_dismiss_preflight_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to dismiss this notice.', 'godam' ) ), 403 );
		}

		$problem = isset( $_POST['problem'] ) ? sanitize_key( wp_unslash( $_POST['problem'] ) ) : '';

		// False when the check passed since the page loaded: there is nothing left to hide.
		wp_send_json_success( array( 'saved' => \RTGODAM\Inc\Helpers\Preflight_Notices::dismiss( $problem ) ) );
	}

	/**
	 * Display a single preflight notice.
	 *
	 * Uses the same header layout as the usage-limit notices: the troubleshooting guide
	 * is the call to action, with Contact Support as a secondary link.
	 *
	 * @param string $problem Key of the problem, saved when the notice is closed.
	 * @param string $type    Notice type: `error` or `warning`.
	 * @param string $title   Notice title.
	 * @param string $message One or two sentences for the site owner.
	 * @param string $section Section of the troubleshooting guide that covers this problem.
	 */
	private function display_preflight_notice( $problem, $type, $title, $message, $section = '' ) {
		$logo_url  = plugins_url( 'assets/src/images/godam-logo.svg', __DIR__ );
		$guide_url = 'https://godam.io/docs/troubleshooting/?utm_source=wordpress-plugin&utm_medium=admin-notice&utm_campaign=preflight-check&utm_content=troubleshooting-button' . ( '' !== $section ? '#' . $section : '' );
		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible godam-preflight-notice" data-problem="<?php echo esc_attr( $problem ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'godam_dismiss_preflight_notice' ) ); ?>">
			<div class="godam-notice-header">
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="GoDAM Logo" class="godam-logo">
				<div>
					<p><strong><?php echo esc_html( $title ); ?></strong></p>
					<p><?php echo esc_html( $message ); ?></p>
					<p class="godam-preflight-notice__actions">
						<a href="<?php echo esc_url( $guide_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
							<?php esc_html_e( 'How to fix', 'godam' ); ?>
						</a>
						<a href="https://app.godam.io/helpdesk/my-tickets" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Contact Support', 'godam' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle PostHog tracking action.
	 *
	 * @since 1.4.9
	 */
	public function handle_posthog_tracking_action() {
		if ( ! isset( $_GET['godam_tracker_optin'] ) && ! isset( $_GET['godam_tracker_optout'] ) ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'godam_tracker_action' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = get_option( 'rtgodam-settings', array() );

		if ( ! isset( $settings['general'] ) ) {
			$settings['general'] = array();
		}

		if ( isset( $_GET['godam_tracker_optin'] ) && 'true' === $_GET['godam_tracker_optin'] ) {
			$settings['general']['enable_posthog_tracking'] = true;
			$settings['general']['posthog_initialized']     = true;
		} elseif ( isset( $_GET['godam_tracker_optout'] ) && 'true' === $_GET['godam_tracker_optout'] ) {
			$settings['general']['enable_posthog_tracking'] = false;
			$settings['general']['posthog_initialized']     = true;
		}

		update_option( 'rtgodam-settings', $settings );

		wp_safe_redirect( esc_url_raw( remove_query_arg( array( 'godam_tracker_optin', 'godam_tracker_optout', '_wpnonce' ) ) ) );
		exit;
	}

	/**
	 * Display a contextual admin notice promoting WooCommerce integration.
	 *
	 * The notice adapts based on whether:
	 * - The GoDAM for Woo add-on is installed.
	 * - WooCommerce is installed & active.
	 * - The API key is valid.
	 *
	 * Once the add-on is installed the notice is permanently hidden.
	 *
	 * @since 1.8.0
	 */
	public function woo_integration_promo_notice() {

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// If the add-on is already installed, no promo needed.
		$addon_slug = 'godam-for-woo/godam-for-woo.php';
		if ( file_exists( WP_PLUGIN_DIR . '/' . $addon_slug ) ) {
			return;
		}

		// Check if user dismissed the notice (re-show after 30 days).
		$dismissed = get_option( 'rtgodam_woo_promo_dismissed_timestamp', false );
		if ( $dismissed && ( time() - (int) $dismissed ) < ( 30 * DAY_IN_SECONDS ) ) {
			return;
		}

		$is_woo_active    = is_plugin_active( 'woocommerce/woocommerce.php' );
		$has_valid_key    = rtgodam_is_api_key_valid();
		$pricing_url      = add_query_arg(
			array(
				'utm_campaign' => 'woo-promo',
				'utm_source'   => rawurlencode( site_url() ),
				'utm_medium'   => 'plugin',
				'utm_content'  => 'woo-admin-notice',
			),
			'https://godam.io/pricing'
		);
		$integrations_url = admin_url( 'admin.php?page=rtgodam_settings#integrations-settings' );
		$woo_plugin_url   = admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' );

		if ( $is_woo_active && $has_valid_key ) {
			// Case 4: Required active + valid key → link to integrations page.
			$message = sprintf(
				/* translators: 1: opening link tag, 2: closing link tag */
				__( '<strong>Shoppable video for WooCommerce is live!</strong> %1$sActivate%2$s to start selling directly from your videos.', 'godam' ),
				'<a href="' . esc_url( $integrations_url ) . '">',
				'</a>'
			);
		} elseif ( ! $is_woo_active && $has_valid_key ) {
			// Case 2: WooCommerce not active + valid key → install/activate WooCommerce.
			$message = sprintf(
				/* translators: 1: opening link tag, 2: closing link tag */
				__( '<strong>GoDAM now supports WooCommerce!</strong> %1$sInstall WooCommerce%2$s to start using shoppable videos with GoDAM.', 'godam' ),
				'<a href="' . esc_url( $woo_plugin_url ) . '">',
				'</a>'
			);
		} else {
			// Cases 1 & 3: No valid key → purchase.
			$message = sprintf(
				/* translators: 1: opening link tag, 2: closing link tag */
				__( '<strong>Add shoppable videos to your WooCommerce store!</strong> %1$sUpgrade your plan%2$s to unlock this feature.', 'godam' ),
				'<a href="' . esc_url( $pricing_url ) . '" target="_blank" rel="noopener noreferrer">',
				'</a>'
			);
		}

		printf(
			'<div class="notice notice-info is-dismissible rtgodam-for-woo-promo-notice"><p>%s</p></div>',
			wp_kses_post( $message )
		);

		// Inline script to persist dismissal via AJAX.
		?>
		<script>
			jQuery( document ).on( 'click', '.rtgodam-for-woo-promo-notice .notice-dismiss', function() {
				jQuery.post( ajaxurl, {
					action: 'rtgodam_dismiss_woo_promo_notice',
					nonce: '<?php echo esc_js( wp_create_nonce( 'dismiss_woo_promo_notice' ) ); ?>'
				} );
			} );
		</script>
		<?php
	}
}
