<?php
/**
 * Seasonal offer notice shown in wp-admin to free and trial sites.
 *
 * Each campaign has fixed dates, a code, its own copy and its own dismissal:
 * Black Friday and Cyber Monday 2026 (BFCM2026, November 13 to December 3), then
 * Christmas and New Year (HOLIDAY50, December 23, 2026 to January 4, 2027).
 * Nothing shows outside a campaign's dates, so nothing repeats next year. The
 * message names the integrations the site already uses, so a LifterLMS site
 * reads about course videos and a WooCommerce store about shoppable video.
 *
 * @package GoDAM
 * @since   2.5.2
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Offer_Notice
 *
 * @since 2.5.2
 */
class Offer_Notice {

	/**
	 * The campaigns, in date order.
	 *
	 * `start` and `end` are the first and last moment the notice shows. With an offset such as
	 * `+05:30` (IST) they are the same moment on every site, matching the offer on godam.io;
	 * without one they are read in the site's time zone. Each campaign has its own dismiss option,
	 * so a site that dismissed an earlier offer still sees the next one. `path` is the godam.io page
	 * the Claim button opens, and `utm` its tracking (`utm_content` is added per placement and message).
	 * The words are in get_copy(), because a constant cannot hold translated text.
	 *
	 * @since 2.8.1
	 *
	 * @var array
	 */
	const CAMPAIGNS = array(
		'bfcm-2026'    => array(
			'start'          => '2026-11-13 00:00:00',
			'end'            => '2026-12-03 23:59:59',
			'code'           => 'BFCM2026',
			'dismiss_option' => 'rtgodam_offer_bfcm_2026_dismissed',
			'path'           => '/pricing/',
			'utm'            => array(
				'utm_source'   => 'godam-plugin',
				'utm_medium'   => 'admin-notice',
				'utm_campaign' => 'bfcm2026',
			),
		),
		'holiday-2026' => array(
			'start'          => '2026-12-23 00:00:00+05:30',
			'end'            => '2027-01-04 23:59:59+05:30',
			'code'           => 'HOLIDAY50',
			'dismiss_option' => 'rtgodam_offer_holiday_2026_dismissed',
			'path'           => '/pricing/',
			'utm'            => array(
				'utm_source'   => 'godam-plugin',
				'utm_medium'   => 'admin-notice',
				'utm_campaign' => 'holiday-2026',
			),
		),
	);

	/**
	 * AJAX action and nonce action for dismissing the notice.
	 *
	 * @var string
	 */
	const DISMISS_ACTION = 'godam_dismiss_offer_notice';

	/**
	 * Whether the notice should show to the current user right now.
	 *
	 * Only site administrators of free or trial sites see it, never paid sites,
	 * and only until the campaign ends or an administrator dismisses it.
	 *
	 * @since 2.5.2
	 *
	 * @param \DateTimeInterface|null $now       The moment to check, now when null. Tests pass a fixed time.
	 * @param array|null              $user_data The site's GoDAM account data, read from rtgodam_get_user_data() when null.
	 *
	 * @return bool
	 */
	public static function should_show( $now = null, $user_data = null ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$campaign = self::get_campaign( $now );
		if ( ! $campaign || get_option( self::CAMPAIGNS[ $campaign ]['dismiss_option'], false ) ) {
			return false;
		}

		return self::is_free_or_trial_site( $user_data );
	}

	/**
	 * The campaign running at the given moment. Dates without an offset are in the site's time zone.
	 *
	 * @since 2.8.1
	 *
	 * @param \DateTimeInterface|null $now The moment to check, now when null. Tests pass a fixed time.
	 *
	 * @return string|null A key of CAMPAIGNS, or null between and after campaigns.
	 */
	public static function get_campaign( $now = null ) {
		$timezone = wp_timezone();
		$now      = $now ? $now : new \DateTime( 'now', $timezone );

		foreach ( self::CAMPAIGNS as $key => $campaign ) {
			if ( $now >= new \DateTime( $campaign['start'], $timezone ) && $now <= new \DateTime( $campaign['end'], $timezone ) ) {
				return $key;
			}
		}

		return null;
	}

	/**
	 * Whether the site has no API key at all, or is on the free trial.
	 *
	 * The 60-day trial is a Free plan on GoDAM Central, so it is told apart by
	 * `active_plan` "Free" with an end date still ahead, the same test as the
	 * trial banner on GoDAM's own pages.
	 *
	 * @since 2.5.2
	 *
	 * @param array|null $user_data The site's GoDAM account data, read from rtgodam_get_user_data() when null.
	 *
	 * @return bool
	 */
	public static function is_free_or_trial_site( $user_data = null ) {
		$user_data = is_array( $user_data ) ? $user_data : rtgodam_get_user_data();

		// Free means no API key at all. A stored key that is not valid right now is a paid or
		// lapsed account, or a paid site during a short Central outage (`verification_failed`):
		// none of them should be offered a first payment.
		if ( empty( $user_data['valid_api_key'] ) ) {
			return isset( $user_data['api_key_status'] ) && \RTGODAM\Inc\Enums\Api_Key_Status::NO_API_KEY === $user_data['api_key_status'];
		}

		$api_data = isset( $user_data['user_data'] ) && is_array( $user_data['user_data'] ) ? $user_data['user_data'] : array();
		$plan     = isset( $api_data['active_plan'] ) ? strtolower( (string) $api_data['active_plan'] ) : '';
		$end_date = isset( $api_data['end_date'] ) ? strtotime( (string) $api_data['end_date'] . ' UTC' ) : false;

		return 'free' === $plan && $end_date && $end_date > time();
	}

	/**
	 * The integrations GoDAM supports that are active on this site, in message order.
	 *
	 * @since 2.5.2
	 *
	 * @return array List of arrays with `key`, `name` and, for form plugins, `recorder`.
	 */
	public static function get_active_integrations() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$checks = array(
			array( 'lifterlms', 'LifterLMS', is_plugin_active( 'lifterlms/lifterlms.php' ), false ),
			array( 'woocommerce', 'WooCommerce', class_exists( 'WooCommerce' ), false ),
			array( 'elementor', 'Elementor', class_exists( '\Elementor\Plugin' ), false ),
			array( 'wpbakery', 'WPBakery', is_plugin_active( 'js_composer/js_composer.php' ), false ),
			array( 'forms', 'Gravity Forms', is_plugin_active( 'gravityforms/gravityforms.php' ), true ),
			array( 'forms', 'WPForms', is_plugin_active( 'wpforms/wpforms.php' ) || is_plugin_active( 'wpforms-lite/wpforms.php' ), true ),
			array( 'forms', 'Fluent Forms', is_plugin_active( 'fluentform/fluentform.php' ), true ),
			array( 'forms', 'Ninja Forms', is_plugin_active( 'ninja-forms/ninja-forms.php' ), true ),
			array( 'forms', 'SureForms', is_plugin_active( 'sureforms/sureforms.php' ), true ),
			array( 'forms', 'Everest Forms', is_plugin_active( 'everest-forms/everest-forms.php' ), true ),
			array( 'forms', 'Contact Form 7', is_plugin_active( 'contact-form-7/wp-contact-form-7.php' ), false ),
			array( 'forms', 'Forminator', is_plugin_active( 'forminator/forminator.php' ), false ),
			array( 'forms', 'MetForm', is_plugin_active( 'metform/metform.php' ), false ),
			array( 'forms', 'Jetpack Forms', class_exists( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form' ), false ),
		);

		$active = array();
		foreach ( $checks as $check ) {
			if ( $check[2] ) {
				$active[] = array(
					'key'      => $check[0],
					'name'     => $check[1],
					'recorder' => $check[3],
				);
			}
		}

		return $active;
	}

	/**
	 * The message line for the first matching integration, and its key for the link's utm_content.
	 *
	 * Order: LifterLMS, WooCommerce, Elementor, WPBakery, form plugins, then a general line.
	 *
	 * @since 2.5.2
	 *
	 * @param array $integrations Output of get_active_integrations().
	 *
	 * @return array `key` and `message`.
	 */
	public static function get_message( $integrations ) {
		$first = empty( $integrations ) ? 'general' : $integrations[0]['key'];

		switch ( $first ) {
			case 'lifterlms':
				$message = __( 'Host your LifterLMS course videos on GoDAM, with adaptive streaming and video analytics. We move your entire video library from Vimeo for free.', 'godam' );
				break;

			case 'woocommerce':
				$message = __( 'Add shoppable videos and product hotspots to your WooCommerce store with GoDAM for Woo. Turn video views into product clicks, and product clicks into sales.', 'godam' );
				break;

			case 'elementor':
			case 'wpbakery':
				$message = sprintf(
					/* translators: %s: page builder name, Elementor or WPBakery. */
					__( 'Add GoDAM videos, galleries and audio to your %s pages, with adaptive streaming on every paid plan.', 'godam' ),
					$integrations[0]['name']
				);
				break;

			case 'forms':
				$forms    = array_values( array_filter( $integrations, static fn( $item ) => 'forms' === $item['key'] ) );
				$names    = array_column( array_slice( $forms, 0, 2 ), 'name' );
				$recorder = in_array( true, array_column( $forms, 'recorder' ), true );
				$list     = 2 === count( $names )
					/* translators: 1: first form plugin name, 2: second form plugin name. */
					? sprintf( __( '%1$s and %2$s', 'godam' ), $names[0], $names[1] )
					: $names[0];

				$message = $recorder
					/* translators: %s: one or two form plugin names. */
					? sprintf( __( 'Show forms from %s inside your videos, and collect video and audio answers with the GoDAM recorder field.', 'godam' ), $list )
					/* translators: %s: one or two form plugin names. */
					: sprintf( __( 'Show forms from %s inside your videos, so viewers can sign up without leaving the video.', 'godam' ), $list );
				break;

			default:
				$first   = 'general';
				$message = __( 'Video hosting, transcoding and analytics for your WordPress media, with interactive layers and a custom player.', 'godam' );
		}

		return array(
			'key'     => $first,
			'message' => $message,
		);
	}

	/**
	 * The words of a campaign's notice, unescaped.
	 *
	 * @since 2.11.3
	 *
	 * @param string $campaign_key A key of CAMPAIGNS.
	 *
	 * @return array `eyebrow`, `title` (with %s where the highlight goes), `highlight`, `claim` and `ends`.
	 */
	public static function get_copy( $campaign_key ) {
		$copy = array(
			'bfcm-2026'    => array(
				'eyebrow'   => __( 'Black Friday and Cyber Monday offer', 'godam' ),
				/* translators: %s: the discount, shown in the accent colour, for example "Get 50% off". */
				'title'     => __( 'Black Friday and Cyber Monday deal: %s GoDAM', 'godam' ),
				'highlight' => __( 'Get 50% off', 'godam' ),
				'claim'     => __( 'Claim 50% off', 'godam' ),
				'ends'      => __( 'Ends December 3 at 11:59 p.m. 50% off your first month or year on any plan.', 'godam' ),
			),
			'holiday-2026' => array(
				'eyebrow'   => __( 'Christmas and New Year offer', 'godam' ),
				/* translators: %s: the discount, shown in the accent colour: "50% off GoDAM". */
				'title'     => __( 'This Christmas and New Year, get %s', 'godam' ),
				'highlight' => __( '50% off GoDAM', 'godam' ),
				'claim'     => __( 'Claim 50% off', 'godam' ),
				'ends'      => __( 'Ends January 4 at 11:59 p.m. IST. 50% off your first month or year on any plan.', 'godam' ),
			),
		);

		return $copy[ $campaign_key ];
	}

	/**
	 * Print a campaign's drawing, if it has one.
	 *
	 * Inline, so there is no image URL to index or break. Always set `width` and `height` on the
	 * SVG: without them it fills the whole notice when admin.css is missing or stale.
	 *
	 * @since 2.11.3
	 *
	 * @param string $campaign_key A key of CAMPAIGNS.
	 *
	 * @return void
	 */
	private static function render_art( $campaign_key ) {
		if ( 'holiday-2026' !== $campaign_key ) {
			return;
		}

		// The sky and some snow go above the viewBox: admin.css lets them show when the notice is taller than the drawing.
		?>
		<svg class="rtgodam-offer-notice__art" viewBox="0 0 380 186" width="380" height="186" aria-hidden="true" focusable="false">
			<path d="M100 -180H380V186H0Q40 90 60 0Z" fill="#17104a"/>
			<path d="M172 125h0M92 126h0M248 79h0M371 22h0M80 125h0M222 125h0M247 134h0M99 125h0M214 103h0M85 40h0M320 76h0M181 59h0M140 -22h0M306 -38h0" stroke="#fff" stroke-width="4.4" stroke-linecap="round" opacity="0.8"/>
			<path d="M191 52h0M88 111h0M162 53h0M68 40h0M79 3h0M288 132h0M137 5h0M260 102h0M295 146h0M265 12h0M320 145h0M138 135h0M67 74h0M178 64h0M143 40h0M190 -14h0M345 -16h0M120 -52h0M262 -30h0" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity="0.5"/>
			<path d="M153 36h0M115 67h0M368 82h0M213 75h0M293 122h0M313 112h0M275 44h0M369 140h0M131 142h0M110 52h0M98 125h0M232 -58h0M330 -66h0" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity="0.8"/>
			<path d="M270 10h0M89 40h0M296 46h0M211 18h0M110 79h0M67 113h0M353 107h0" stroke="#fff" stroke-width="4.4" stroke-linecap="round" opacity="0.5"/>
			<path d="M10.5 160Q180 120 380 150V186H0Q5.4 173 10.5 160Z" fill="#e6f7ff"/>
			<rect x="117.2" y="158" width="5.6" height="8" fill="#7a4a2b"/>
			<path d="M120 86L132.4 119.6Q120 123.6 107.6 119.6Z" fill="#4a34d6"/>
			<path d="M120 86L125.2 100.1Q122.5 97.4 120.6 101.5Q117.5 97.4 114.8 100.1Z" fill="#e6f7ff"/>
			<path d="M120 103.6L138.8 138.8Q120 142.8 101.2 138.8Z" fill="#4a34d6"/>
			<path d="M120 103.6L127.9 118.4Q123.8 115.6 120.9 119.8Q116.2 115.6 112.1 118.4Z" fill="#e6f7ff"/>
			<path d="M120 122.8L144.8 159.6Q120 163.6 95.2 159.6Z" fill="#4a34d6"/>
			<path d="M120 122.8L130.4 138.3Q125 135.3 121.2 139.7Q115 135.3 109.6 138.3Z" fill="#e6f7ff"/>
			<rect x="316.8" y="154.8" width="6.4" height="9.2" fill="#7a4a2b"/>
			<path d="M320 72L334.3 110.6Q320 115.2 305.7 110.6Z" fill="#4a34d6"/>
			<path d="M320 72L326 88.2Q322.9 85.1 320.7 89.8Q317.1 85.1 314 88.2Z" fill="#e6f7ff"/>
			<path d="M320 92.2L341.7 132.7Q320 137.3 298.3 132.7Z" fill="#4a34d6"/>
			<path d="M320 92.2L329.1 109.2Q324.3 106 321.1 110.9Q315.7 106 310.9 109.2Z" fill="#e6f7ff"/>
			<path d="M320 114.3L348.5 156.6Q320 161.2 291.5 156.6Z" fill="#4a34d6"/>
			<path d="M320 114.3L332 132.1Q325.7 128.7 321.4 133.8Q314.3 128.7 308 132.1Z" fill="#e6f7ff"/>
			<rect x="214.8" y="161" width="10.5" height="15" fill="#7a4a2b"/>
			<path d="M220 26L243.2 89Q220 96.5 196.8 89Z" fill="#5d31ff"/>
			<path d="M220 26L229.8 52.5Q224.7 47.4 221.2 55Q215.3 47.4 210.2 52.5Z" fill="#fff"/>
			<path d="M220 59L255.3 125Q220 132.5 184.7 125Z" fill="#5d31ff"/>
			<path d="M220 59L234.8 86.7Q227.1 81.4 221.8 89.4Q212.9 81.4 205.2 86.7Z" fill="#fff"/>
			<path d="M220 95L266.5 164Q220 171.5 173.5 164Z" fill="#5d31ff"/>
			<path d="M220 95L239.5 124Q229.3 118.5 222.3 126.7Q210.7 118.5 200.5 124Z" fill="#fff"/>
			<polygon points="220,14.8 223,21.9 230.7,22.5 224.8,27.6 226.6,35.1 220,31.1 213.4,35.1 215.2,27.6 209.3,22.5 217,21.9" fill="#ffc94d" stroke="#ffc94d" stroke-width="2" stroke-linejoin="round"/>
		</svg>
		<?php
	}

	/**
	 * Print the notice.
	 *
	 * @since 2.5.2
	 *
	 * @param string                  $placement Where it shows, for the link's tracking: `dashboard` or `media-library`.
	 * @param \DateTimeInterface|null $now       The moment to check, now when null. Tests pass a fixed time.
	 * @param array|null              $user_data The site's GoDAM account data, read from rtgodam_get_user_data() when null.
	 *
	 * @return void
	 */
	public static function render( $placement, $now = null, $user_data = null ) {
		// Read the clock once, so a campaign that ends mid-request cannot pass should_show() and then be gone.
		$now = $now ? $now : new \DateTime( 'now', wp_timezone() );

		if ( ! self::should_show( $now, $user_data ) ) {
			return;
		}

		$campaign_key = self::get_campaign( $now );
		$campaign     = self::CAMPAIGNS[ $campaign_key ];
		$integrations = self::get_active_integrations();
		$message      = self::get_message( $integrations );
		$copy         = self::get_copy( $campaign_key );
		$chips        = array_slice( array_unique( array_column( $integrations, 'name' ) ), 0, 3 );
		$utm          = $campaign['utm'];

		$utm['utm_content'] = $placement . '-' . $message['key'];
		$claim_url          = add_query_arg( $utm, RTGODAM_IO_API_BASE . $campaign['path'] );
		?>
		<div class="notice rtgodam-offer-notice rtgodam-offer-notice--<?php echo esc_attr( $campaign_key ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::DISMISS_ACTION ) ); ?>">
			<div class="rtgodam-offer-notice__body">
				<p class="rtgodam-offer-notice__eyebrow">
					<?php echo esc_html( $copy['eyebrow'] ); ?>
				</p>
				<p class="rtgodam-offer-notice__title">
					<?php
					echo wp_kses(
						sprintf( esc_html( $copy['title'] ), '<span>' . esc_html( $copy['highlight'] ) . '</span>' ),
						array( 'span' => array() )
					);
					?>
				</p>
				<p class="rtgodam-offer-notice__text"><?php echo esc_html( $message['message'] ); ?></p>
				<?php if ( ! empty( $chips ) ) : ?>
					<p class="rtgodam-offer-notice__chips">
						<?php foreach ( $chips as $chip ) : ?>
							<span class="rtgodam-offer-notice__chip">
								<?php
								/* translators: %s: plugin name, for example LifterLMS. */
								echo esc_html( sprintf( __( 'Works with %s', 'godam' ), $chip ) );
								?>
							</span>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
				<p class="rtgodam-offer-notice__actions">
					<a class="rtgodam-offer-notice__claim" href="<?php echo esc_url( $claim_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html( $copy['claim'] ); ?>
						<span aria-hidden="true">&rarr;</span>
					</a>
					<?php
					/* translators: %s: offer code. */
					$copy_label = sprintf( __( 'Copy the code %s', 'godam' ), $campaign['code'] );
					?>
					<span class="rtgodam-offer-notice__code-group">
					<span class="rtgodam-offer-notice__code-label"><?php esc_html_e( 'Code', 'godam' ); ?></span>
					<button type="button" class="rtgodam-offer-notice__copy" data-code="<?php echo esc_attr( $campaign['code'] ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'godam' ); ?>" aria-label="<?php echo esc_attr( $copy_label ); ?>">
						<span class="rtgodam-offer-notice__copy-text"><?php echo esc_html( $campaign['code'] ); ?></span>
						<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="8" y="8" width="12" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
					</button>
					</span>
					<span class="screen-reader-text rtgodam-offer-notice__status" role="status" aria-live="polite" data-message="<?php esc_attr_e( 'Code copied', 'godam' ); ?>"></span>
				</p>
				<p class="rtgodam-offer-notice__ends">
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
					<?php echo esc_html( $copy['ends'] ); ?>
				</p>
			</div>
			<?php self::render_art( $campaign_key ); ?>
			<button type="button" class="notice-dismiss rtgodam-offer-notice__dismiss"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss this offer', 'godam' ); ?></span></button>
		</div>
		<?php
	}

	/**
	 * Save the dismissal of the running campaign for the whole site.
	 *
	 * @since 2.5.2
	 *
	 * @param \DateTimeInterface|null $now The moment to check, now when empty. Tests pass a fixed time.
	 *
	 * @return void
	 */
	public static function dismiss( $now = null ) {
		check_ajax_referer( self::DISMISS_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to dismiss this offer.', 'godam' ) ), 403 );
		}

		$campaign = self::get_campaign( $now instanceof \DateTimeInterface ? $now : null );
		if ( $campaign ) {
			update_option( self::CAMPAIGNS[ $campaign ]['dismiss_option'], time(), false );
		}

		wp_send_json_success();
	}
}
