<?php
/**
 * Closing the setup-check ("preflight") notices.
 *
 * A failing check can leave new videos at "Processing", so closing a notice hides it only
 * for the administrator who closed it, for a week, and only while it is the same problem.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Helpers\Preflight_Notices;

/**
 * Runs in separate processes, like the other tests that load the admin classes
 * and need their own function stubs.
 *
 * @covers \RTGODAM\Inc\Helpers\Preflight_Notices
 * @covers \RTGODAM_Transcoder_Admin::preflight_notices
 * @covers \RTGODAM_Transcoder_Admin::dismiss_preflight_notice
 * @covers ::rtgodam_get_user_data
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PreflightNoticeDismissTest extends TestCase {

	private const OPTION   = 'rtgodam-preflight-notices-dismissed';
	private const CALLBACK = 'data-problem="check_callback-';

	/**
	 * The admin class, built without its constructor (which loads the transcoder handler).
	 *
	 * @var \RTGODAM_Transcoder_Admin
	 */
	private $admin;

	/**
	 * Load the classes under test and stub the slice of WordPress they touch.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_stub'] = array(
			'caps'        => array( 'manage_options' ),
			'nonce_valid' => true,
			'options'     => array(),
			'user'        => 1,
			'response'    => null,
		);

		$stubs = array(
			'update_option'        => 'function update_option( $key, $value ) { $GLOBALS["rtgodam_stub"]["options"][ $key ] = $value; return true; }',
			'delete_option'        => 'function delete_option( $key ) { unset( $GLOBALS["rtgodam_stub"]["options"][ $key ] ); return true; }',
			'sanitize_key'         => 'function sanitize_key( $key ) { return preg_replace( "/[^a-z0-9_\\-]/", "", strtolower( (string) $key ) ); }',
			'get_current_user_id'  => 'function get_current_user_id() { return $GLOBALS["rtgodam_stub"]["user"]; }',
			'get_current_screen'   => 'function get_current_screen() { return (object) array( "id" => "dashboard" ); }',
			'plugins_url'          => 'function plugins_url( $path = "" ) { return $path; }',
			'esc_attr'             => 'function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }',
			'esc_html'             => 'function esc_html( $text ) { return (string) $text; }',
			'esc_html_e'           => 'function esc_html_e( $text ) { echo $text; }',
			'wp_create_nonce'      => 'function wp_create_nonce( $action = -1 ) { return "nonce-" . $action; }',
			'wp_unslash'           => 'function wp_unslash( $value ) { return $value; }',
			'get_site_url'         => 'function get_site_url() { return "https://site.example"; }',
			'get_bloginfo'         => 'function get_bloginfo( $show = "" ) { return "Site"; }',
			'wp_doing_cron'        => 'function wp_doing_cron() { return true; }',
			'check_ajax_referer'   => 'function check_ajax_referer( $action = -1, $query_arg = false, $stop = true ) { if ( empty( $GLOBALS["rtgodam_stub"]["nonce_valid"] ) ) { throw new \RuntimeException( "bad nonce" ); } return 1; }',
			// The senders end the request, so the stubs throw to let the test carry on and read what was sent.
			'wp_send_json_error'   => 'function wp_send_json_error( $data = null, $status = null ) { $GLOBALS["rtgodam_stub"]["json"] = array( "success" => false, "data" => $data, "status" => $status ); throw new \RuntimeException( "json" ); }',
			'wp_send_json_success' => 'function wp_send_json_success( $data = null ) { $GLOBALS["rtgodam_stub"]["json"] = array( "success" => true, "data" => $data, "status" => null ); throw new \RuntimeException( "json" ); }',
			// Answers the verify call with the test's response, and the usage call with an error.
			'wp_safe_remote_post'  => 'function wp_safe_remote_post( $url, $args = array() ) {
				return false === strpos( $url, "verify_api_key" ) ? new \WP_Error( "http_request_failed", "usage unavailable" ) : $GLOBALS["rtgodam_stub"]["response"];
			}',
		);

		foreach ( $stubs as $name => $code ) {
			if ( ! function_exists( $name ) ) {
				eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only stub, isolated process.
			}
		}

		$root = dirname( __DIR__, 2 );
		require_once $root . '/inc/classes/enums/class-api-key-status.php';
		require_once $root . '/inc/classes/enums/class-http-status-code.php';
		require_once $root . '/inc/helpers/class-api-key.php';
		require_once $root . '/admin/godam-transcoder-functions.php';
		require_once $root . '/admin/class-rtgodam-transcoder-admin.php';

		$this->admin = ( new \ReflectionClass( \RTGODAM_Transcoder_Admin::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * The autoloader skips inc/helpers, so the plugin has to load the class itself: without
	 * it every check with Central would end in a fatal error. The test bootstrap loads the
	 * class too, which hides that from the other tests.
	 */
	public function test_the_plugin_loads_the_class() {
		$this->assertStringContainsString(
			"require_once RTGODAM_PATH . 'inc/helpers/class-preflight-notices.php';",
			file_get_contents( dirname( __DIR__, 2 ) . '/godam.php' ) // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- local file.
		);
	}

	/**
	 * Each problem is its own notice, with a close button that says which problem it is.
	 */
	public function test_each_problem_has_its_own_close_button() {
		$this->set_checks(
			array(
				'check_future'              => 'warn',
				'check_callback_transcoder' => 'fail',
				'check_callback_video_sync' => 'warn',
			)
		);

		$html = $this->render();

		$this->assertSame( 2, substr_count( $html, 'is-dismissible' ) );
		$this->assertStringContainsString( 'data-problem="check_callback-fail"', $html );
		$this->assertStringContainsString( 'data-problem="check_future-warn"', $html );
		$this->assertGreaterThan( strpos( $html, self::CALLBACK ), strpos( $html, 'data-problem="check_future' ), 'The callback notice comes first.' );
	}

	/**
	 * A closed notice stays hidden, and the other problem's notice stays.
	 */
	public function test_closing_one_problem_keeps_the_other() {
		$this->set_checks(
			array(
				'check_callback_transcoder' => 'fail',
				'check_future'              => 'warn',
			)
		);

		$this->close( 'check_callback-fail' );

		$this->assertTrue( $GLOBALS['rtgodam_stub']['json']['data']['saved'] );
		$this->assertStringNotContainsString( self::CALLBACK, $this->render() );
		$this->assertStringContainsString( 'check_future', $this->render() );
	}

	/**
	 * A problem that starts after the close is shown.
	 */
	public function test_a_new_problem_shows_after_another_was_closed() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$this->close( 'check_callback-fail' );

		$this->set_checks(
			array(
				'check_callback_transcoder' => 'fail',
				'check_future'              => 'fail',
			)
		);

		$this->assertStringContainsString( 'check_future', $this->render() );
		$this->assertStringNotContainsString( self::CALLBACK, $this->render() );
	}

	/**
	 * The notice is back once seven days have passed, and not a minute earlier.
	 */
	public function test_the_notice_returns_after_a_week() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );

		$this->set_closed_at( time() - WEEK_IN_SECONDS + MINUTE_IN_SECONDS );
		$this->assertSame( '', $this->render() );

		$this->set_closed_at( time() - WEEK_IN_SECONDS );
		$this->assertStringContainsString( self::CALLBACK, $this->render() );
	}

	/**
	 * Another administrator still sees a notice this one closed.
	 */
	public function test_a_close_is_only_for_the_user_who_made_it() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$this->close( 'check_callback-fail' );

		$GLOBALS['rtgodam_stub']['user'] = 2;

		$this->assertStringContainsString( self::CALLBACK, $this->render() );
	}

	/**
	 * A closed warning that turns into a failure shows again.
	 */
	public function test_a_closed_warning_shows_again_when_it_fails() {
		$this->set_checks( array( 'check_callback_transcoder' => 'warn' ) );
		$this->close( 'check_callback-warn' );
		$this->assertSame( '', $this->render() );

		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );

		$this->assertStringContainsString( self::CALLBACK, $this->render() );
	}

	/**
	 * When Central reports the check as passing, the close is forgotten for every user, so
	 * the next failure shows. A problem that is still there stays closed.
	 */
	public function test_a_passing_check_clears_the_close() {
		$this->set_checks(
			array(
				'check_callback_transcoder' => 'fail',
				'check_future'              => 'fail',
			)
		);
		$this->close( 'check_callback-fail' );
		$this->close( 'check_future-fail' );

		$this->central_answers(
			array(
				'check_callback_transcoder' => 'pass',
				'check_future'              => 'fail',
			)
		);

		$this->assertSame( array( 'check_future-fail' ), array_keys( $GLOBALS['rtgodam_stub']['options'][ self::OPTION ] ) );

		$this->central_answers(
			array(
				'check_callback_transcoder' => 'fail',
				'check_future'              => 'fail',
			)
		);

		$this->assertStringContainsString( self::CALLBACK, $this->render() );
		$this->assertStringNotContainsString( 'check_future', $this->render() );
	}

	/**
	 * A check Central could not answer says nothing about the problem: it stays closed.
	 */
	public function test_an_unreachable_central_keeps_the_close() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$this->close( 'check_callback-fail' );

		$GLOBALS['rtgodam_stub']['response'] = new \WP_Error( 'http_request_failed', 'timeout' );
		rtgodam_get_user_data( false, HOUR_IN_SECONDS, true );

		$this->assertArrayHasKey( 'check_callback-fail', $GLOBALS['rtgodam_stub']['options'][ self::OPTION ] );
	}

	/**
	 * Neither an answer without checks nor a refused key means the problem is solved.
	 *
	 * @dataProvider answers_without_checks
	 *
	 * @param int   $code    HTTP status.
	 * @param array $message Central's answer.
	 */
	public function test_an_answer_without_checks_keeps_the_close( $code, $message ) {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$this->close( 'check_callback-fail' );

		$GLOBALS['rtgodam_stub']['response'] = array(
			'code' => $code,
			'body' => wp_json_encode( array( 'message' => $message ) ),
		);
		rtgodam_get_user_data( false, HOUR_IN_SECONDS, true );

		$this->assertArrayHasKey( 'check_callback-fail', $GLOBALS['rtgodam_stub']['options'][ self::OPTION ] );
	}

	/**
	 * Answers that say nothing about the setup checks.
	 *
	 * @return array<string, array>
	 */
	public function answers_without_checks() {
		return array(
			'no checks sent'   => array(
				200,
				array(
					'status'        => 'Active',
					'account_token' => 'token',
				),
			),
			'inactive licence' => array( 403, array( 'error' => 'License is not active' ) ),
		);
	}

	/**
	 * Only a problem the site has can be saved.
	 */
	public function test_an_unknown_problem_is_not_saved() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );

		$this->close( 'something-else' );

		$this->assertFalse( $GLOBALS['rtgodam_stub']['json']['data']['saved'] );
		$this->assertArrayNotHasKey( self::OPTION, $GLOBALS['rtgodam_stub']['options'] );
	}

	/**
	 * A user who cannot manage options saves nothing, and is told so.
	 */
	public function test_a_non_administrator_cannot_close() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$GLOBALS['rtgodam_stub']['caps'] = array( 'edit_posts', 'edit_others_posts', 'upload_files', 'read' );

		$this->close( 'check_callback-fail' );

		$this->assertSame( 403, $GLOBALS['rtgodam_stub']['json']['status'] );
		$this->assertArrayNotHasKey( self::OPTION, $GLOBALS['rtgodam_stub']['options'] );
	}

	/**
	 * The nonce is required, for an administrator too.
	 */
	public function test_a_bad_nonce_saves_nothing() {
		$this->set_checks( array( 'check_callback_transcoder' => 'fail' ) );
		$GLOBALS['rtgodam_stub']['nonce_valid'] = false;

		$this->close( 'check_callback-fail' );

		$this->assertArrayNotHasKey( self::OPTION, $GLOBALS['rtgodam_stub']['options'] );
	}

	/**
	 * The notices as printed for the current user.
	 *
	 * @return string
	 */
	private function render() {
		ob_start();
		$this->admin->preflight_notices();

		return trim( ob_get_clean() );
	}

	/**
	 * Send the request the close button sends.
	 *
	 * @param string $problem Problem key.
	 */
	private function close( $problem ) {
		$_POST['problem'] = $problem;

		try {
			$this->admin->dismiss_preflight_notice();
		} catch ( \RuntimeException $e ) {
			$this->assertContains( $e->getMessage(), array( 'json', 'bad nonce' ) );
		}
	}

	/**
	 * Save a close of the callback notice by user 1 at a given time.
	 *
	 * @param int $time Unix time.
	 */
	private function set_closed_at( $time ) {
		$GLOBALS['rtgodam_stub']['options'][ self::OPTION ] = array( 'check_callback-fail' => array( 1 => $time ) );
	}

	/**
	 * Store fresh cached user data with these checks.
	 *
	 * @param array<string, string> $statuses Check ID => status.
	 */
	private function set_checks( $statuses ) {
		$GLOBALS['rtgodam_stub']['options'] = array_merge(
			$GLOBALS['rtgodam_stub']['options'],
			array(
				'rtgodam-api-key'        => 'key',
				'rtgodam-api-key-status' => 'valid',
				'rtgodam_user_data'      => array(
					'valid_api_key'  => true,
					'api_key_status' => 'valid',
					'user_data'      => array( 'preflight' => array( 'checks' => $this->checks( $statuses ) ) ),
					'timestamp'      => time(),
				),
			)
		);
	}

	/**
	 * Run a real refresh of the user data, answered by Central with these checks.
	 *
	 * @param array<string, string> $statuses Check ID => status.
	 */
	private function central_answers( $statuses ) {
		$GLOBALS['rtgodam_stub']['response'] = array(
			'code' => 200,
			'body' => wp_json_encode(
				array(
					'message' => array(
						'status'        => 'Active',
						'account_token' => 'token',
						'preflight'     => array( 'checks' => $this->checks( $statuses ) ),
					),
				)
			),
		);

		rtgodam_get_user_data( false, HOUR_IN_SECONDS, true );
	}

	/**
	 * Checks in Central's shape.
	 *
	 * @param array<string, string> $statuses Check ID => status.
	 *
	 * @return array[]
	 */
	private function checks( $statuses ) {
		$checks = array();

		foreach ( $statuses as $id => $status ) {
			$checks[] = array(
				'id'          => $id,
				'label'       => $id,
				'status'      => $status,
				'message'     => 'Message.',
				'remediation' => '',
			);
		}

		return $checks;
	}
}
