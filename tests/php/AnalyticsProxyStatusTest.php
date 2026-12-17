<?php
/**
 * Unit tests for how the analytics proxies read every HTTP status the analytics service returns.
 *
 * The service answers a refused API key in two ways, and the plugin must read both:
 *  - as deployed today: 404 for an unknown key (older godam-core), 500 for every
 *    other refusal or failure;
 *  - after godam-analytics#427: 400, 401, 403, 404, 429, 503 and 502, each with
 *    `{"detail": "<what to fix>"}`.
 *
 * Before this, fetch_analytics_data turned a 401, 403 or 429 into a success with
 * all-zero data, so a site with a lapsed licence saw "0 plays" as if it were real.
 * Every answer other than a 200 must be an error, never data.
 *
 * The analytics service is faked through the wp_remote_get() stub in tests/bootstrap.php.
 *
 * @since n.e.x.t
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\REST_API\Analytics;
use RTGODAM\Inc\REST_API\Engagement;

require_once dirname( __DIR__ ) . '/stubs/post-functions.php';

/**
 * @covers \RTGODAM\Inc\REST_API\Analytics::analytics_error_for
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_analytics_data
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_dashboard_metrics
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_layer_analytics
 * @covers \RTGODAM\Inc\REST_API\Engagement::get_views
 */
class AnalyticsProxyStatusTest extends TestCase {

	/**
	 * godam-analytics#427's `detail` for each key-check refusal, word for word.
	 */
	const DETAIL_400 = 'The API key check needs a site_url. Send the site\'s URL with the API key and try again.';
	const DETAIL_401 = 'Invalid API key. Check that the key in GoDAM > Settings > API Key matches the one issued at godam.io.';
	const DETAIL_403 = 'This API key cannot be used for this site: the licence is not active, or the site is not on the licence\'s whitelist. Renew the licence or whitelist the site in GoDAM.';
	const DETAIL_404 = 'Invalid API key. Please try again.';
	const DETAIL_429 = 'Too many API key checks. Wait a minute and try again.';
	const DETAIL_503 = 'GoDAM account setup is still in progress. Try again in a few minutes.';
	const DETAIL_502 = 'Could not verify the API key: the GoDAM licence service is not responding. Try again in a few minutes.';

	/**
	 * Fallback messages, used when the body has no text `detail`.
	 */
	const FALLBACK_KEY     = 'The GoDAM analytics service did not accept this site\'s API key. Check the key in GoDAM > Settings.';
	const FALLBACK_LIMITED = 'Too many analytics requests right now. Wait a minute and try again.';
	const FALLBACK_ERROR   = 'Unexpected error from analytics server.';

	/**
	 * Reset the stub state with a verified account so each call reaches the HTTP request.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_translated'] = array();
		$GLOBALS['rtgodam_hooks']      = array();
		$GLOBALS['rtgodam_stub']       = array(
			'options' => array(
				'rtgodam-account-token' => 'verified-account',
				'rtgodam-api-key'       => 'test-key',
			),
		);
	}

	/**
	 * JSON body `{"detail": ...}`.
	 *
	 * @param mixed $detail The detail.
	 * @return string
	 */
	private static function detail( $detail ) {
		return (string) json_encode( array( 'detail' => $detail ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- test fixture, no WordPress loaded.
	}

	/**
	 * Every non-200 answer: status, body, and what the single-video and dashboard proxies must return.
	 *
	 * @return array[] [ status, body, errorType, message ].
	 */
	public static function refusals() {
		return array(
			// godam-analytics#427.
			'#427 400 site_url missing'          => array( 400, self::detail( self::DETAIL_400 ), 'invalid_key', self::DETAIL_400 ),
			'#427 401 unknown key'               => array( 401, self::detail( self::DETAIL_401 ), 'invalid_key', self::DETAIL_401 ),
			'#427 403 licence or whitelist'      => array( 403, self::detail( self::DETAIL_403 ), 'invalid_key', self::DETAIL_403 ),
			'#427 404 older core unknown key'    => array( 404, self::detail( self::DETAIL_404 ), 'invalid_key', self::DETAIL_404 ),
			'#427 429 too many key checks'       => array( 429, self::detail( self::DETAIL_429 ), 'rate_limited', self::DETAIL_429 ),
			'#427 500 analytics failed'          => array( 500, self::detail( 'Failed to fetch processed analytics' ), 'microservice_error', 'Failed to fetch processed analytics' ),
			'#427 502 core not responding'       => array( 502, self::detail( self::DETAIL_502 ), 'microservice_error', self::DETAIL_502 ),
			'#427 503 account setup'             => array( 503, self::detail( self::DETAIL_503 ), 'microservice_error', self::DETAIL_503 ),
			'418 any other status'               => array( 418, self::detail( 'I am a teapot' ), 'microservice_error', 'I am a teapot' ),
			// As deployed on develop today (app/utils/helpers.py verify_api_key).
			'develop 404 unknown key'            => array( 404, self::detail( self::DETAIL_404 ), 'invalid_key', self::DETAIL_404 ),
			'develop 500 core refused with 403'  => array( 500, self::detail( 'API verification failed with status 403. Please check the API endpoint and try again.' ), 'microservice_error', 'API verification failed with status 403. Please check the API endpoint and try again.' ),
			'develop 500 core unreachable'       => array( 500, self::detail( 'An error occurred while verifying the API. Please try again.' ), 'microservice_error', 'An error occurred while verifying the API. Please try again.' ),
			'develop 400 core error message'     => array( 400, self::detail( 'Invalid site_url' ), 'invalid_key', 'Invalid site_url' ),
			// Bodies without a usable detail.
			'401 with an empty body'             => array( 401, '', 'invalid_key', self::FALLBACK_KEY ),
			'403 with an HTML body'              => array( 403, '<html><body>403 Forbidden</body></html>', 'invalid_key', self::FALLBACK_KEY ),
			'429 with no detail'                 => array( 429, '{}', 'rate_limited', self::FALLBACK_LIMITED ),
			'422 with a FastAPI validation list' => array( 422, self::detail( array( array( 'loc' => array( 'query', 'video_id' ) ) ) ), 'microservice_error', self::FALLBACK_ERROR ),
			'502 HTML from a proxy'              => array( 502, '<html><body>502 Bad Gateway</body></html>', 'microservice_error', self::FALLBACK_ERROR ),
			'200 HTML from a proxy'              => array( 200, '<html><body>ok</body></html>', 'microservice_error', self::FALLBACK_ERROR ),
		);
	}

	/**
	 * Point the wp_remote_get() stub at a fake answer.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	private function answer( $code, $body ) {
		$GLOBALS['rtgodam_stub']['http'] = array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * An Analytics instance without its constructor (which registers WordPress hooks).
	 *
	 * @return Analytics
	 */
	private function analytics() {
		return ( new \ReflectionClass( Analytics::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Call fetch_analytics_data (single-video Analytics page) against a fake answer.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 * @return array Response data.
	 */
	private function video_analytics( $code, $body ) {
		$this->answer( $code, $body );
		$request = new \WP_REST_Request(
			array(
				'video_id' => 7,
				'site_url' => 'https://example.test',
			)
		);

		return $this->analytics()->fetch_analytics_data( $request )->get_data();
	}

	/**
	 * Call fetch_dashboard_metrics (GoDAM Dashboard) against a fake answer.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 * @return array Response data.
	 */
	private function dashboard_metrics( $code, $body ) {
		$this->answer( $code, $body );
		$request = new \WP_REST_Request( array( 'site_url' => 'https://example.test' ) );

		return $this->analytics()->fetch_dashboard_metrics( $request )->get_data();
	}

	/**
	 * Call fetch_layer_analytics (layer timeline on the single-video page) against a fake answer.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 * @return array Response data.
	 */
	private function layer_analytics( $code, $body ) {
		$this->answer( $code, $body );
		$request = new \WP_REST_Request(
			array(
				'video_id'   => 0,
				'layer_type' => 'cta',
				'site_url'   => 'https://example.test',
			)
		);

		return $this->analytics()->fetch_layer_analytics( $request )->get_data();
	}

	/**
	 * The single-video Analytics route answers every non-200 with an error, never zero data.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code       HTTP status.
	 * @param string $body       Response body.
	 * @param string $error_type Expected errorType.
	 * @param string $message    Expected message.
	 */
	public function test_video_analytics_reads_every_status_as_an_error( $code, $body, $error_type, $message ) {
		$data = $this->video_analytics( $code, $body );

		$this->assertSame( 'error', $data['status'], 'a non-200 answer must never be shown as data' );
		$this->assertSame( $error_type, $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
		$this->assertArrayNotHasKey( 'data', $data );
	}

	/**
	 * The Dashboard metrics route reads the same statuses the same way.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code       HTTP status.
	 * @param string $body       Response body.
	 * @param string $error_type Expected errorType.
	 * @param string $message    Expected message.
	 */
	public function test_dashboard_metrics_reads_every_status_as_an_error( $code, $body, $error_type, $message ) {
		$data = $this->dashboard_metrics( $code, $body );

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( $error_type, $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
		$this->assertArrayNotHasKey( 'dashboard_metrics', $data );
	}

	/**
	 * The layer route reads them the same way, except a 400, which there is also a bad date range.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code       HTTP status.
	 * @param string $body       Response body.
	 * @param string $error_type Expected errorType.
	 * @param string $message    Expected message.
	 */
	public function test_layer_analytics_reads_every_status_as_an_error( $code, $body, $error_type, $message ) {
		$data = $this->layer_analytics( $code, $body );

		$expected_type    = 400 === $code ? 'bad_request' : $error_type;
		$expected_message = ( 400 === $code && self::FALLBACK_KEY === $message ) ? self::FALLBACK_ERROR : $message;

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( $expected_type, $data['errorType'] );
		$this->assertSame( $expected_message, $data['message'] );
		$this->assertArrayNotHasKey( 'layer_analytics', $data );
	}

	/**
	 * A 200 with data still comes through on the single-video route.
	 */
	public function test_video_analytics_200_is_data() {
		$data = $this->video_analytics( 200, '{"processed_analytics":{"plays":12,"page_load":30,"unique_viewers":9}}' );

		$this->assertSame( 'success', $data['status'] );
		$this->assertSame( 12, $data['data']['plays'] );
		$this->assertSame( array(), $data['data']['post_details'] );
	}

	/**
	 * The service's "no data yet" 200 is still a real zero, not an error.
	 */
	public function test_video_analytics_200_without_data_is_a_real_zero() {
		$data = $this->video_analytics( 200, '{"processed_analytics":null,"message":"No analytics data found for the given parameters."}' );

		$this->assertSame( 'success', $data['status'] );
		$this->assertSame( 0, $data['data']['plays'] );
	}

	/**
	 * A 200 with data still comes through on the Dashboard metrics route.
	 */
	public function test_dashboard_metrics_200_is_data() {
		$data = $this->dashboard_metrics( 200, '{"dashboard_metrics":{"plays":5}}' );

		$this->assertSame( 'success', $data['status'] );
		$this->assertSame( 5, $data['dashboard_metrics']['plays'] );
	}

	/**
	 * A 200 with data still comes through on the layer route.
	 */
	public function test_layer_analytics_200_is_data() {
		$data = $this->layer_analytics( 200, '{"layer_analytics":{"totals":[]}}' );

		$this->assertSame( 'success', $data['status'] );
		$this->assertIsArray( $data['layer_analytics'] );
	}

	/**
	 * Engagement views: only a 200 is a views count, and only a 200 is cached.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	public function test_engagement_views_ignore_and_do_not_cache_a_non_200( $code, $body ) {
		$this->answer( $code, $body );
		$engagement = ( new \ReflectionClass( Engagement::class ) )->newInstanceWithoutConstructor();

		$views = $engagement->get_views(
			array(
				'video_id'      => 7,
				'site_url'      => 'https://example.test',
				'account_token' => 'verified-account',
				'api_key'       => 'test-key',
			)
		);

		$this->assertSame( array(), $views, 'a refused or failed call has no views count' );
		$this->assertEmpty( $GLOBALS['rtgodam_stub']['transient'] ?? array(), 'a refused or failed call must not be cached for 15 minutes' );
	}

	/**
	 * Engagement views: a 200 is read and cached as before.
	 */
	public function test_engagement_views_cache_a_200() {
		$this->answer( 200, '{"processed_analytics":{"post_views":{"3":4,"5":6}}}' );
		$engagement = ( new \ReflectionClass( Engagement::class ) )->newInstanceWithoutConstructor();

		$views = $engagement->get_views(
			array(
				'video_id'      => 7,
				'site_url'      => 'https://example.test',
				'account_token' => 'verified-account',
				'api_key'       => 'test-key',
			)
		);

		$this->assertSame( 10, array_sum( $views['processed_analytics']['post_views'] ) );
		$this->assertSame( $views, $GLOBALS['rtgodam_stub']['transient']['rtgodam-engagements-views-video-id-7'] );
	}
}
