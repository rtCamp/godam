<?php
/**
 * Unit tests for the X-GoDAM-Status-Codes header on requests to the analytics service.
 *
 * The header tells the service that this plugin reads its real refusal codes. A
 * request without it gets a 503 for a refused key, so one missed call would show
 * "temporarily unavailable" instead of the reason.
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
 * @covers \RTGODAM\Inc\REST_API\Base::analytics_request_args
 */
class AnalyticsStatusCodesHeaderTest extends TestCase {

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
			// Any error status: these tests look only at the request.
			'http'    => array(
				'code' => 500,
				'body' => '{}',
			),
		);
	}

	/**
	 * Every Analytics route that asks the service, and the timeout it must keep (null: WordPress's default).
	 *
	 * @return array[] [ method, timeout ].
	 */
	public static function routes() {
		return array(
			'layer analytics'   => array( 'fetch_layer_analytics', 3 ),
			'single video'      => array( 'fetch_analytics_data', null ),
			'video history'     => array( 'fetch_analytics_history', null ),
			'dashboard metrics' => array( 'fetch_dashboard_metrics', null ),
			'dashboard history' => array( 'fetch_dashboard_history', null ),
			'top videos'        => array( 'fetch_top_videos', 3 ),
			'placement funnels' => array( 'fetch_placement_funnels', null ),
			'revenue summary'   => array( 'fetch_revenue_summary', null ),
			'video funnel'      => array( 'fetch_video_funnel', null ),
			'top products'      => array( 'fetch_top_products', 3 ),
		);
	}

	/**
	 * Each route sends the header and keeps its timeout.
	 *
	 * @dataProvider routes
	 *
	 * @param string   $method  Analytics method.
	 * @param int|null $timeout Expected timeout.
	 */
	public function test_every_route_sends_the_header( $method, $timeout ) {
		$request   = new \WP_REST_Request(
			array(
				'video_id'   => 0,
				'layer_type' => 'cta',
				'site_url'   => 'https://example.test',
			)
		);
		$analytics = ( new \ReflectionClass( Analytics::class ) )->newInstanceWithoutConstructor();
		$analytics->$method( $request );

		$this->assertArrayHasKey( 'last_remote_url', $GLOBALS['rtgodam_stub'], 'the route must have asked the service' );
		$this->assertStringStartsWith( RTGODAM_ANALYTICS_BASE, $GLOBALS['rtgodam_stub']['last_remote_url'] );

		$args = $GLOBALS['rtgodam_stub']['last_remote_args'];
		$this->assertSame( '1', $args['headers']['X-GoDAM-Status-Codes'] ?? null );
		$this->assertSame( $timeout, $args['timeout'] ?? null );
	}

	/**
	 * The engagement views count sends the header too.
	 */
	public function test_engagement_views_send_the_header() {
		$engagement = ( new \ReflectionClass( Engagement::class ) )->newInstanceWithoutConstructor();
		$engagement->get_views( array( 'video_id' => 7 ) );

		$this->assertSame( '1', $GLOBALS['rtgodam_stub']['last_remote_args']['headers']['X-GoDAM-Status-Codes'] ?? null );
	}

	/**
	 * A request's own headers, timeout and body are kept.
	 */
	public function test_the_helper_keeps_the_other_args() {
		$analytics = ( new \ReflectionClass( Analytics::class ) )->newInstanceWithoutConstructor();
		$helper    = new \ReflectionMethod( $analytics, 'analytics_request_args' );
		if ( PHP_VERSION_ID < 80100 ) {
			$helper->setAccessible( true );
		}

		$this->assertSame(
			array(
				'timeout' => 3,
				'headers' => array(
					'Content-Type'         => 'application/json',
					'X-GoDAM-Status-Codes' => '1',
				),
				'body'    => '{}',
			),
			$helper->invoke(
				$analytics,
				array(
					'timeout' => 3,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => '{}',
				)
			)
		);
	}

	/**
	 * No call in the Analytics proxy skips the helper, the filtered POSTs and any later addition included.
	 */
	public function test_no_analytics_request_skips_the_helper() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local source file in a test.
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/inc/classes/rest-api/class-analytics.php' );

		$calls  = preg_match_all( '/wp_remote_(?:get|post|request)\(/', $source );
		$helped = preg_match_all( '/wp_remote_(?:get|post|request)\(\s*\$\w+,\s*\$this->analytics_request_args\(/', $source );

		$this->assertGreaterThan( 0, $calls );
		$this->assertSame( $calls, $helped );
	}
}
