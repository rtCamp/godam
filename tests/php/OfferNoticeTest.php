<?php
/**
 * The seasonal offer notice: who sees it, when, and which message.
 *
 * A WP-admin notice for sites without a working paid plan: no API key, an expired
 * key, or the Free plan with its trial running or ended. Never on a paid site, or
 * while GoDAM Central cannot be reached. Gone after each offer ends, with a message
 * picked by the integrations the site uses. Black Friday and Cyber Monday runs
 * from November 13 to December 3 (the BFCM 2026 campaign doc), Christmas and New
 * Year from December 23 to January 4. The Halloween 2026 campaign is removed: it
 * ended on November 9 and must never show again.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Offer_Notice;

/**
 * @covers \RTGODAM\Inc\Offer_Notice
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class OfferNoticeTest extends TestCase {

	/**
	 * Load the class and stub what it reads.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_stub'] = array(
			'caps'           => array( 'manage_options' ),
			'options'        => array(),
			'active_plugins' => array(),
			'user_data'      => array(
				'valid_api_key'  => false,
				'api_key_status' => 'no_api_key',
			),
		);

		require_once dirname( __DIR__, 2 ) . '/inc/classes/enums/class-api-key-status.php';
		require_once dirname( __DIR__, 2 ) . '/inc/classes/class-offer-notice.php';
	}

	/**
	 * A fixed moment, in UTC (the stubbed site time zone).
	 *
	 * @param string $time Date and time.
	 *
	 * @return \DateTime
	 */
	private function moment( $time ) {
		return new \DateTime( $time, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * The account data the test set up.
	 *
	 * @return array
	 */
	private function user_data() {
		return $GLOBALS['rtgodam_stub']['user_data'];
	}

	/**
	 * A connected site's plan data.
	 *
	 * @param string $plan     Active plan name.
	 * @param string $end_date Plan end date.
	 */
	private function connect( $plan, $end_date ) {
		$GLOBALS['rtgodam_stub']['user_data'] = array(
			'valid_api_key' => true,
			'user_data'     => array(
				'active_plan' => $plan,
				'end_date'    => $end_date,
			),
		);
	}

	public function test_a_free_site_admin_sees_it_during_the_offer() {
		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_the_ended_halloween_offer_never_shows_again() {
		foreach ( array( '2026-10-01 00:00:00', '2026-10-29 10:00:00', '2026-11-09 23:59:59' ) as $time ) {
			$this->assertNull( Offer_Notice::get_campaign( $this->moment( $time ) ), $time );
			$this->assertFalse( Offer_Notice::should_show( $this->moment( $time ), $this->user_data() ), $time );
		}
		$this->assertArrayNotHasKey( 'halloween-2026', Offer_Notice::CAMPAIGNS );
	}

	public function test_the_end_follows_the_site_time_zone_not_utc() {
		// A site in India: midnight on 4 Dec there is 18:30 UTC on 3 Dec.
		$GLOBALS['rtgodam_stub']['timezone'] = new \DateTimeZone( 'Asia/Kolkata' );

		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-12-03 18:29:59' ), $this->user_data() ) );
		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-12-03 18:30:00' ), $this->user_data() ) );

		// A site in New York: still 3 Dec there when it is already 4 Dec in UTC.
		$GLOBALS['rtgodam_stub']['timezone'] = new \DateTimeZone( 'America/New_York' );

		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-12-04 04:59:59' ), $this->user_data() ) );
		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-12-04 05:00:00' ), $this->user_data() ) );
	}

	public function test_it_never_shows_on_a_later_year() {
		foreach ( array( '2027-10-29 10:00:00', '2027-11-13 00:00:00', '2027-11-26 12:00:00', '2027-12-01 12:00:00' ) as $time ) {
			$this->assertFalse( Offer_Notice::should_show( $this->moment( $time ), $this->user_data() ), $time );
		}
	}

	public function test_a_trial_site_sees_it() {
		$this->connect( 'Free', gmdate( 'Y-m-d H:i:s', time() + 10 * DAY_IN_SECONDS ) );

		$this->assertTrue( Offer_Notice::is_offer_site( $this->user_data() ) );
	}

	public function test_a_paid_site_never_sees_it() {
		$this->connect( 'Starter', gmdate( 'Y-m-d H:i:s', time() + 300 * DAY_IN_SECONDS ) );

		$this->assertFalse( Offer_Notice::is_offer_site( $this->user_data() ) );
		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_a_connected_free_plan_whose_trial_has_ended_sees_it() {
		$this->connect( 'Free', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );

		$this->assertTrue( Offer_Notice::is_offer_site( $this->user_data() ) );
		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-12-25 12:00:00' ), $this->user_data() ) );
	}

	public function test_a_valid_key_without_a_known_plan_does_not_see_it() {
		$this->connect( '', '' );
		$this->assertFalse( Offer_Notice::is_offer_site( $this->user_data() ) );

		unset( $GLOBALS['rtgodam_stub']['user_data']['user_data'] );
		$this->assertFalse( Offer_Notice::is_offer_site( $this->user_data() ) );
	}

	public function test_only_administrators_see_it() {
		$GLOBALS['rtgodam_stub']['caps'] = array( 'edit_posts' );

		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_a_dismissed_notice_stays_hidden_and_an_old_offer_dismissal_does_not_hide_it() {
		$GLOBALS['rtgodam_stub']['options']['rtgodam-offer-banner'] = 0;
		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );

		$GLOBALS['rtgodam_stub']['options']['rtgodam_offer_bfcm_2026_dismissed'] = 1793170000;
		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_lifterlms_wins_over_every_other_integration() {
		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'gravityforms/gravityforms.php', 'js_composer/js_composer.php', 'lifterlms/lifterlms.php' );

		$integrations = Offer_Notice::get_active_integrations();
		$message      = Offer_Notice::get_message( $integrations );

		$this->assertSame( 'lifterlms', $message['key'] );
		$this->assertStringContainsString( 'LifterLMS course videos', $message['message'] );
		$this->assertStringContainsString( 'from Vimeo for free', $message['message'] );
		$this->assertSame( array( 'LifterLMS', 'WPBakery', 'Gravity Forms' ), array_column( $integrations, 'name' ) );
	}

	public function test_wpbakery_names_itself_when_no_lms_store_or_elementor_is_active() {
		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'js_composer/js_composer.php', 'wpforms-lite/wpforms.php' );

		$message = Offer_Notice::get_message( Offer_Notice::get_active_integrations() );

		$this->assertSame( 'wpbakery', $message['key'] );
		$this->assertStringContainsString( 'your WPBakery pages', $message['message'] );
	}

	public function test_forms_message_names_up_to_two_plugins_and_offers_the_recorder_only_where_it_exists() {
		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'wpforms/wpforms.php', 'fluentform/fluentform.php', 'ninja-forms/ninja-forms.php' );
		$with                                      = Offer_Notice::get_message( Offer_Notice::get_active_integrations() );
		$this->assertSame( 'forms', $with['key'] );
		$this->assertStringContainsString( 'forms from WPForms and Fluent Forms inside', $with['message'] );
		$this->assertStringContainsString( 'recorder field', $with['message'] );

		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'contact-form-7/wp-contact-form-7.php' );
		$without                                   = Offer_Notice::get_message( Offer_Notice::get_active_integrations() );
		$this->assertStringContainsString( 'forms from Contact Form 7 inside', $without['message'] );
		$this->assertStringNotContainsString( 'recorder', $without['message'] );
	}

	public function test_no_supported_plugin_gets_the_general_line() {
		$message = Offer_Notice::get_message( Offer_Notice::get_active_integrations() );

		$this->assertSame( 'general', $message['key'] );
		$this->assertStringContainsString( 'Video hosting, transcoding and analytics', $message['message'] );
	}

	public function test_a_site_with_an_expired_key_sees_it_but_not_while_central_is_unreachable() {
		foreach (
			array(
				'expired'             => true,
				'verification_failed' => false,
				'valid'               => false,
			) as $status => $expected
		) {
			$GLOBALS['rtgodam_stub']['user_data'] = array(
				'valid_api_key'  => false,
				'api_key_status' => $status,
				// A lapsed key keeps its last plan data: the status decides, not the plan.
				'user_data'      => array( 'active_plan' => 'Starter' ),
			);

			$this->assertSame( $expected, Offer_Notice::is_offer_site( $this->user_data() ), $status );
			$this->assertSame( $expected, Offer_Notice::should_show( $this->moment( '2026-12-25 12:00:00' ), $this->user_data() ), $status );
		}
	}

	public function test_dismiss_rejects_a_bad_nonce_and_a_non_administrator_and_saves_for_an_administrator() {
		$this->stub_ajax();

		$GLOBALS['rtgodam_stub']['nonce_ok'] = false;
		$this->assertSame( 'bad nonce', $this->call_dismiss() );
		$this->assertSame( array(), $GLOBALS['rtgodam_stub']['options'] );

		$GLOBALS['rtgodam_stub']['nonce_ok'] = true;
		$GLOBALS['rtgodam_stub']['caps']     = array( 'edit_posts' );
		$this->assertSame( 'error 403', $this->call_dismiss() );
		$this->assertSame( array(), $GLOBALS['rtgodam_stub']['options'] );

		$GLOBALS['rtgodam_stub']['caps'] = array( 'manage_options' );
		$this->assertSame( 'success', $this->call_dismiss( $this->moment( '2026-11-20 12:00:00' ) ) );
		$this->assertNotEmpty( $GLOBALS['rtgodam_stub']['options']['rtgodam_offer_bfcm_2026_dismissed'] );
	}

	public function test_render_prints_the_claim_link_with_its_tracking_and_nothing_for_a_paid_site() {
		$this->stub_render();
		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'gravityforms/gravityforms.php' );
		if ( ! class_exists( 'WooCommerce' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only stub, isolated process.
			eval( 'class WooCommerce {}' );
		}

		ob_start();
		Offer_Notice::render( 'dashboard', $this->moment( '2026-11-20 12:00:00' ), $this->user_data() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'utm_campaign=bfcm2026', $html );
		$this->assertStringContainsString( 'utm_content=dashboard-woocommerce', $html );
		$this->assertStringContainsString( 'Works with WooCommerce', $html );
		$this->assertStringContainsString( 'data-code="BFCM2026"', $html );
		// Sized in the markup, so a missing or stale admin.css cannot blow the copy icon up to full width.
		$this->assertStringContainsString( 'viewBox="0 0 24 24" width="18" height="18"', $html );

		$this->connect( 'Starter', gmdate( 'Y-m-d H:i:s', time() + 300 * DAY_IN_SECONDS ) );
		ob_start();
		Offer_Notice::render( 'dashboard', $this->moment( '2026-11-20 12:00:00' ), $this->user_data() );
		$this->assertSame( '', trim( ob_get_clean() ) );
	}

	public function test_black_friday_shows_from_the_first_second_of_november_13_to_the_last_of_december_3() {
		foreach ( array( 'Asia/Kolkata', 'America/New_York' ) as $zone ) {
			$timezone                            = new \DateTimeZone( $zone );
			$GLOBALS['rtgodam_stub']['timezone'] = $timezone;

			$at = static fn( $time ) => new \DateTime( $time, $timezone );

			$this->assertFalse( Offer_Notice::should_show( $at( '2026-11-12 23:59:59' ), $this->user_data() ), $zone );
			$this->assertTrue( Offer_Notice::should_show( $at( '2026-11-13 00:00:00' ), $this->user_data() ), $zone );
			$this->assertTrue( Offer_Notice::should_show( $at( '2026-12-03 23:59:59' ), $this->user_data() ), $zone );
			$this->assertFalse( Offer_Notice::should_show( $at( '2026-12-04 00:00:00' ), $this->user_data() ), $zone );
			$this->assertSame( 'bfcm-2026', Offer_Notice::get_campaign( $at( '2026-11-20 12:00:00' ) ), $zone );
		}
	}

	public function test_nothing_shows_before_black_friday_or_on_a_later_year() {
		foreach ( array( '2026-11-09 23:59:59', '2026-11-10 00:00:00', '2026-11-11 12:00:00', '2026-11-12 23:59:59', '2027-11-20 12:00:00' ) as $time ) {
			$this->assertNull( Offer_Notice::get_campaign( $this->moment( $time ) ), $time );
			$this->assertFalse( Offer_Notice::should_show( $this->moment( $time ), $this->user_data() ), $time );
		}
	}

	public function test_an_old_halloween_dismissal_does_not_hide_black_friday_and_its_own_dismissal_does() {
		$GLOBALS['rtgodam_stub']['options']['rtgodam_offer_halloween_2026_dismissed'] = 1793170000;
		$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );

		$GLOBALS['rtgodam_stub']['options']['rtgodam_offer_bfcm_2026_dismissed'] = 1793170000;
		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_a_paid_site_never_sees_black_friday() {
		$this->connect( 'Starter', gmdate( 'Y-m-d H:i:s', time() + 300 * DAY_IN_SECONDS ) );

		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-11-20 12:00:00' ), $this->user_data() ) );
	}

	public function test_black_friday_render_has_its_code_copy_and_pricing_link_and_no_halloween_content() {
		$this->stub_render();
		$GLOBALS['rtgodam_stub']['active_plugins'] = array( 'lifterlms/lifterlms.php' );

		ob_start();
		Offer_Notice::render( 'media-library', $this->moment( '2026-11-20 12:00:00' ), $this->user_data() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'https://godam.io/pricing/?utm_source=godam-plugin&utm_medium=admin-notice&utm_campaign=bfcm2026&utm_content=media-library-lifterlms', $html );
		$this->assertStringContainsString( 'data-code="BFCM2026"', $html );
		$this->assertStringContainsString( 'Black Friday and Cyber Monday offer', $html );
		$this->assertStringContainsString( 'Black Friday and Cyber Monday deal: <span>Get 50% off</span> GoDAM', $html );
		$this->assertStringContainsString( 'Ends December 3 at 11:59 p.m. 50% off your first month or year on any plan.', $html );
		$this->assertStringNotContainsString( 'rtgodam-offer-notice__art', $html );
		$this->assertStringNotContainsString( 'rtgodam-offer-notice__pumpkin', $html );
		$this->assertStringNotContainsString( 'SPOOKY50', $html );
	}

	public function test_dismissing_during_black_friday_saves_only_its_own_option() {
		$this->stub_ajax();
		$GLOBALS['rtgodam_stub']['nonce_ok'] = true;

		$this->assertSame( 'success', $this->call_dismiss( $this->moment( '2026-11-20 12:00:00' ) ) );
		$this->assertSame( array( 'rtgodam_offer_bfcm_2026_dismissed' ), array_keys( $GLOBALS['rtgodam_stub']['options'] ) );
	}

	public function test_dismissing_between_campaigns_saves_nothing_and_the_ajax_call_without_a_time_still_works() {
		$this->stub_ajax();
		$GLOBALS['rtgodam_stub']['nonce_ok'] = true;

		$this->assertSame( 'success', $this->call_dismiss( $this->moment( '2026-11-12 12:00:00' ) ) );
		$this->assertSame( array(), $GLOBALS['rtgodam_stub']['options'] );

		// WordPress's do_action() passes '' to a one-argument callback: it must read the real clock, not fail.
		$this->assertSame( 'success', $this->call_dismiss( '' ) );
	}

	public function test_the_holiday_offer_starts_and_ends_at_the_same_ist_moment_on_every_site() {
		// In UTC: 23 Dec 00:00:00 IST is 22 Dec 18:30:00, and 4 Jan 23:59:59 IST is 4 Jan 18:29:59.
		foreach ( array( 'America/New_York', 'Asia/Kolkata', 'Australia/Sydney' ) as $zone ) {
			$GLOBALS['rtgodam_stub']['timezone'] = new \DateTimeZone( $zone );

			$this->assertNull( Offer_Notice::get_campaign( $this->moment( '2026-12-22 18:29:59' ) ), $zone );
			$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-12-22 18:29:59' ), $this->user_data() ), $zone );
			$this->assertSame( 'holiday-2026', Offer_Notice::get_campaign( $this->moment( '2026-12-22 18:30:00' ) ), $zone );
			$this->assertTrue( Offer_Notice::should_show( $this->moment( '2026-12-22 18:30:00' ), $this->user_data() ), $zone );
			$this->assertTrue( Offer_Notice::should_show( $this->moment( '2027-01-01 12:00:00' ), $this->user_data() ), $zone );
			$this->assertTrue( Offer_Notice::should_show( $this->moment( '2027-01-04 18:29:59' ), $this->user_data() ), $zone );
			$this->assertFalse( Offer_Notice::should_show( $this->moment( '2027-01-04 18:30:00' ), $this->user_data() ), $zone );
			$this->assertFalse( Offer_Notice::should_show( $this->moment( '2027-12-25 12:00:00' ), $this->user_data() ), $zone );
		}
	}

	public function test_a_black_friday_dismissal_does_not_hide_the_holiday_offer_and_its_own_dismissal_does() {
		$this->stub_ajax();
		$GLOBALS['rtgodam_stub']['nonce_ok'] = true;
		$now                                 = $this->moment( '2026-12-25 12:00:00' );

		$GLOBALS['rtgodam_stub']['options']['rtgodam_offer_bfcm_2026_dismissed'] = 1793170000;
		$this->assertTrue( Offer_Notice::should_show( $now, $this->user_data() ) );

		$GLOBALS['rtgodam_stub']['options'] = array();
		$this->assertSame( 'success', $this->call_dismiss( $now ) );
		$this->assertSame( array( 'rtgodam_offer_holiday_2026_dismissed' ), array_keys( $GLOBALS['rtgodam_stub']['options'] ) );
		$this->assertFalse( Offer_Notice::should_show( $now, $this->user_data() ) );
	}

	public function test_a_paid_site_never_sees_the_holiday_offer() {
		$this->connect( 'Starter', gmdate( 'Y-m-d H:i:s', time() + 300 * DAY_IN_SECONDS ) );

		$this->assertFalse( Offer_Notice::should_show( $this->moment( '2026-12-25 12:00:00' ), $this->user_data() ) );
	}

	public function test_holiday_render_has_its_code_copy_pricing_link_and_decorative_art() {
		$this->stub_render();

		ob_start();
		Offer_Notice::render( 'dashboard', $this->moment( '2026-12-25 12:00:00' ), $this->user_data() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'https://godam.io/pricing/?utm_source=godam-plugin&utm_medium=admin-notice&utm_campaign=holiday-2026&utm_content=dashboard-general', $html );
		$this->assertStringContainsString( 'data-code="HOLIDAY50"', $html );
		$this->assertStringContainsString( 'Christmas and New Year offer', $html );
		$this->assertStringContainsString( 'This Christmas and New Year, get <span>50% off GoDAM</span>', $html );
		$this->assertStringContainsString( 'Claim 50% off', $html );
		$this->assertStringContainsString( 'Ends January 4 at 11:59 p.m. IST. 50% off your first month or year on any plan.', $html );
		$this->assertStringNotContainsString( 'Black Friday', $html );
		// Sized in the markup, so a missing or stale admin.css cannot blow the drawing up to full width.
		$this->assertStringContainsString( 'viewBox="0 0 380 186" width="380" height="186" aria-hidden="true"', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_every_campaign_has_its_own_copy() {
		foreach ( array_keys( Offer_Notice::CAMPAIGNS ) as $key ) {
			$copy = Offer_Notice::get_copy( $key );

			$this->assertSame( array( 'eyebrow', 'title', 'highlight', 'claim', 'ends' ), array_keys( $copy ), $key );
			$this->assertStringContainsString( '%s', $copy['title'], $key );
		}
	}

	/**
	 * Stub the AJAX helpers dismiss() calls. Each one that ends a WordPress request throws instead.
	 */
	private function stub_ajax() {
		// phpcs:disable Squiz.PHP.Eval.Discouraged -- test-only stubs, isolated process.
		if ( ! function_exists( 'check_ajax_referer' ) ) {
			eval( 'function check_ajax_referer( $action, $arg ) { if ( empty( $GLOBALS["rtgodam_stub"]["nonce_ok"] ) ) { throw new \RuntimeException( "bad nonce" ); } return 1; }' );
		}
		if ( ! function_exists( 'wp_send_json_error' ) ) {
			eval( 'function wp_send_json_error( $data = null, $code = null ) { throw new \RuntimeException( "error " . $code ); }' );
		}
		if ( ! function_exists( 'update_option' ) ) {
			eval( 'function update_option( $option, $value, $autoload = null ) { $GLOBALS["rtgodam_stub"]["options"][ $option ] = $value; return true; }' );
		}
		if ( ! function_exists( 'wp_send_json_success' ) ) {
			eval( 'function wp_send_json_success( $data = null ) { throw new \RuntimeException( "success" ); }' );
		}
		// phpcs:enable Squiz.PHP.Eval.Discouraged
	}

	/**
	 * Run dismiss() and return how it ended.
	 *
	 * @param \DateTime|null $now The moment to dismiss at.
	 *
	 * @return string
	 */
	private function call_dismiss( $now = null ) {
		try {
			Offer_Notice::dismiss( $now );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return 'returned';
	}

	/**
	 * Stub the output helpers render() calls that the bootstrap does not have.
	 */
	private function stub_render() {
		// phpcs:disable Squiz.PHP.Eval.Discouraged -- test-only stubs, isolated process.
		if ( ! function_exists( 'esc_attr_e' ) ) {
			eval( 'function esc_attr_e( $text, $domain = "default" ) { echo htmlspecialchars( $text, ENT_QUOTES ); }' );
		}
		if ( ! function_exists( 'esc_html_e' ) ) {
			eval( 'function esc_html_e( $text, $domain = "default" ) { echo htmlspecialchars( $text, ENT_QUOTES ); }' );
		}
		if ( ! function_exists( 'wp_kses' ) ) {
			eval( 'function wp_kses( $content, $allowed_html ) { return $content; }' );
		}
		if ( ! function_exists( 'wp_create_nonce' ) ) {
			eval( 'function wp_create_nonce( $action = -1 ) { return "nonce"; }' );
		}
		// phpcs:enable Squiz.PHP.Eval.Discouraged
	}
}
