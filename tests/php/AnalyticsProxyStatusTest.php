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
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_analytics_history
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_dashboard_history
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_top_videos
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_top_products
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_placement_funnels
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_revenue_summary
 * @covers \RTGODAM\Inc\REST_API\Analytics::fetch_video_funnel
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
	const FALLBACK_KEY     = 'The GoDAM analytics service did not accept this site\'s API key.';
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
	 * A 200 that is JSON but carries no `processed_analytics` is a failed call, not 0 plays.
	 *
	 * @dataProvider bodies_without_analytics
	 *
	 * @param string $body    Response body.
	 * @param string $message Expected message.
	 */
	public function test_video_analytics_200_without_the_key_is_an_error( $body, $message ) {
		$data = $this->video_analytics( 200, $body );

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( 'microservice_error', $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
	}

	/**
	 * The history route has the same guard.
	 *
	 * @dataProvider bodies_without_analytics
	 *
	 * @param string $body    Response body.
	 * @param string $message Expected message.
	 */
	public function test_history_200_without_the_key_is_an_error( $body, $message ) {
		$data = $this->ranged_route( 'fetch_analytics_history', 200, $body );

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( 'microservice_error', $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
	}

	/**
	 * JSON bodies of a 200 that is not an analytics answer.
	 *
	 * @return array[] [ body, message ].
	 */
	public static function bodies_without_analytics() {
		return array(
			'an empty object' => array( '{}', self::FALLBACK_ERROR ),
			'only a detail'   => array( self::detail( 'Something else' ), 'Something else' ),
			'not an object'   => array( '{"processed_analytics":"oops"}', self::FALLBACK_ERROR ),
		);
	}

	/**
	 * Call one of the routes that take a date range against a fake answer.
	 *
	 * @param string $method Analytics method.
	 * @param int    $code   HTTP status.
	 * @param string $body   Response body.
	 * @return array Response data.
	 */
	private function ranged_route( $method, $code, $body ) {
		$this->answer( $code, $body );
		$request = new \WP_REST_Request(
			array(
				'video_id' => 7,
				'site_url' => 'https://example.test',
				'search'   => '',
			)
		);

		return $this->analytics()->$method( $request )->get_data();
	}

	/**
	 * The history route answers every non-200 with an error, never an empty history.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code       HTTP status.
	 * @param string $body       Response body.
	 * @param string $error_type Expected errorType.
	 * @param string $message    Expected message.
	 */
	public function test_history_reads_every_status_as_an_error( $code, $body, $error_type, $message ) {
		$data = $this->ranged_route( 'fetch_analytics_history', $code, $body );

		$this->assertSame( 'error', $data['status'], 'a non-200 answer must never look like a video with no plays' );
		$this->assertSame( 400 === $code ? 'bad_request' : $error_type, $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
		$this->assertArrayNotHasKey( 'processed_analytics', $data );
	}

	/**
	 * The history route still passes on a real history, and the service's empty one.
	 */
	public function test_history_200_is_data() {
		$data = $this->ranged_route( 'fetch_analytics_history', 200, '{"processed_analytics":[{"date":"2026-12-01","plays":4}]}' );
		$this->assertSame( 'success', $data['status'] );
		$this->assertSame( 4, $data['processed_analytics'][0]['plays'] );

		$data = $this->ranged_route( 'fetch_analytics_history', 200, '{"processed_analytics":[]}' );
		$this->assertSame( 'success', $data['status'] );
		$this->assertSame( array(), $data['processed_analytics'] );
	}

	/**
	 * Every other route that takes a date range, with every non-200 answer.
	 *
	 * @return array[] [ method, status, body, errorType, message ].
	 */
	public static function other_route_refusals() {
		$cases = array();
		foreach ( array( 'fetch_dashboard_history', 'fetch_top_videos', 'fetch_top_products', 'fetch_placement_funnels', 'fetch_revenue_summary', 'fetch_video_funnel' ) as $method ) {
			foreach ( self::refusals() as $name => $refusal ) {
				$cases[ $method . ': ' . $name ] = array_merge( array( $method ), $refusal );
			}
		}
		return $cases;
	}

	/**
	 * These routes name a refused key and a rate limit too, so the abilities do not call them an outage.
	 * A 400 is there also a bad date range, so it stays a request error.
	 *
	 * @dataProvider other_route_refusals
	 *
	 * @param string $method     Analytics method.
	 * @param int    $code       HTTP status.
	 * @param string $body       Response body.
	 * @param string $error_type Expected errorType.
	 * @param string $message    Expected message.
	 */
	public function test_other_routes_read_every_status_as_an_error( $method, $code, $body, $error_type, $message ) {
		$data = $this->ranged_route( $method, $code, $body );

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( 400 === $code ? 'bad_request' : $error_type, $data['errorType'] );
		$this->assertSame( $message, $data['message'] );
	}

	/**
	 * A 200 without the history is still a failed call on the Dashboard history route.
	 */
	public function test_dashboard_history_200_without_the_key_is_an_error() {
		$data = $this->ranged_route( 'fetch_dashboard_history', 200, '{}' );

		$this->assertSame( 'error', $data['status'] );
		$this->assertSame( 'microservice_error', $data['errorType'] );
	}

	/**
	 * Ask for the views of video 7.
	 *
	 * @return array
	 */
	private function views() {
		$engagement = ( new \ReflectionClass( Engagement::class ) )->newInstanceWithoutConstructor();

		return $engagement->get_views(
			array(
				'video_id'      => 7,
				'site_url'      => 'https://example.test',
				'account_token' => 'verified-account',
				'api_key'       => 'test-key',
			)
		);
	}

	/**
	 * Engagement views: only a 200 is a views count. A failure is remembered for the
	 * shortest cache time, so the next visitors do not each wait for the same refusal.
	 *
	 * @dataProvider refusals
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	public function test_engagement_views_remember_a_failure_briefly( $code, $body ) {
		$key = 'rtgodam-engagements-views-video-id-7';
		$this->answer( $code, $body );

		$this->assertSame( array(), $this->views(), 'a refused or failed call has no views count' );
		$this->assertSame( 300, $GLOBALS['rtgodam_stub']['transient_expiration'][ $key ], 'a failure must not be kept for the 15 minutes a count is kept' );

		unset( $GLOBALS['rtgodam_stub']['last_remote_url'] );
		$this->assertSame( array(), $this->views(), 'a remembered failure has no views count either' );
		$this->assertArrayNotHasKey( 'last_remote_url', $GLOBALS['rtgodam_stub'], 'the second visitor must not trigger another call' );

		// The marker has expired and the key is fixed.
		unset( $GLOBALS['rtgodam_stub']['transient'][ $key ] );
		$this->answer( 200, '{"processed_analytics":{"post_views":{"3":4}}}' );
		$this->assertSame( 4, array_sum( $this->views()['processed_analytics']['post_views'] ) );
	}

	/**
	 * Engagement views: a 200 is read and cached as before.
	 */
	public function test_engagement_views_cache_a_200() {
		$this->answer( 200, '{"processed_analytics":{"post_views":{"3":4,"5":6}}}' );

		$views = $this->views();

		$this->assertSame( 10, array_sum( $views['processed_analytics']['post_views'] ) );
		$this->assertSame( $views, $GLOBALS['rtgodam_stub']['transient']['rtgodam-engagements-views-video-id-7'] );
		$this->assertSame( 900, $GLOBALS['rtgodam_stub']['transient_expiration']['rtgodam-engagements-views-video-id-7'] );
	}
}
