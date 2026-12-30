<?php
/**
 * The site address sent to GoDAM Central keeps the `https` saved in the site's
 * settings when the code runs without an https request, as background jobs do.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Runs in separate processes: it loads admin/godam-transcoder-functions.php, which
 * EarlyTranslationHooksTest needs to be the first to load, and evals WP stubs.
 *
 * The get_site_url() stub follows WordPress core: without an explicit scheme it
 * replaces the saved one with the current request's.
 *
 * @covers ::rtgodam_get_site_url
 * @covers ::rtgodam_verify_api_key
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SiteUrlSchemeTest extends TestCase {

	/**
	 * Load the code under test and stub the WordPress functions it calls.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_stub'] = array(
			'options'         => array(),
			'is_ssl'          => false,
			'site_url_filter' => null,
			'posts'           => array(),
		);

		$stubs = array(
			'is_ssl'              => 'function is_ssl() { return $GLOBALS["rtgodam_stub"]["is_ssl"]; }',
			'get_site_url'        => 'function get_site_url( $blog_id = null, $path = "", $scheme = null ) {
				$scheme = $scheme ? $scheme : ( is_ssl() ? "https" : "http" );
				$url    = preg_replace( "#^\w+://#", $scheme . "://", get_option( "siteurl" ) ) . $path;
				$filter = $GLOBALS["rtgodam_stub"]["site_url_filter"];
				return $filter ? $filter( $url, $path, $scheme, $blog_id ) : $url;
			}',
			'get_bloginfo'        => 'function get_bloginfo( $show = "" ) { return "Site"; }',
			'wp_safe_remote_post' => 'function wp_safe_remote_post( $url, $args = array() ) {
				$GLOBALS["rtgodam_stub"]["posts"][] = json_decode( $args["body"], true );
				return array( "response" => array( "code" => 503 ), "body" => "{}" );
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
	}

	/**
	 * The licence check, which Central builds the callback checks from, sends `https`
	 * from a request that is not https.
	 */
	public function test_licence_check_sends_the_saved_https_address_without_an_https_request() {
		$this->save_site_url( 'https://site.example' );

		rtgodam_verify_api_key( 'key' );

		$this->assertSame( 'https://site.example', $GLOBALS['rtgodam_stub']['posts'][0]['site_url'] );
	}

	/**
	 * A site saved as `http` is not moved to `https`.
	 */
	public function test_licence_check_keeps_a_saved_http_address() {
		$this->save_site_url( 'http://site.example' );

		rtgodam_verify_api_key( 'key' );

		$this->assertSame( 'http://site.example', $GLOBALS['rtgodam_stub']['posts'][0]['site_url'] );
	}

	/**
	 * Every combination of saved scheme and current request.
	 *
	 * @dataProvider addresses
	 *
	 * @param string $saved    Saved Site URL.
	 * @param bool   $is_ssl   Whether the current request is https.
	 * @param string $expected Address to send.
	 */
	public function test_address_by_saved_scheme_and_request( $saved, $is_ssl, $expected ) {
		$this->save_site_url( $saved );
		$GLOBALS['rtgodam_stub']['is_ssl'] = $is_ssl;

		$this->assertSame( $expected, rtgodam_get_site_url() );
	}

	/**
	 * Data for test_address_by_saved_scheme_and_request().
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string}>
	 */
	public static function addresses() {
		return array(
			'https saved, background job'      => array( 'https://site.example', false, 'https://site.example' ),
			'https saved, https request'       => array( 'https://site.example', true, 'https://site.example' ),
			'https in capitals'                => array( 'HTTPS://site.example', false, 'https://site.example' ),
			'https saved, port and folder'     => array( 'https://site.example:8443/wp', false, 'https://site.example:8443/wp' ),
			'http saved, background job'       => array( 'http://site.example', false, 'http://site.example' ),
			'http saved, https request, as is' => array( 'http://site.example', true, 'https://site.example' ),
		);
	}

	/**
	 * The current site's own setting decides, so a multisite network can mix schemes.
	 */
	public function test_follows_the_current_site_of_a_network() {
		$this->save_site_url( 'https://one.example' );
		$this->assertSame( 'https://one.example', rtgodam_get_site_url() );

		// What switch_to_blog() changes: get_option() now reads the other site's settings.
		$this->save_site_url( 'http://two.example' );
		$this->assertSame( 'http://two.example', rtgodam_get_site_url() );
	}

	/**
	 * A `site_url` filter still has the last word.
	 */
	public function test_site_url_filter_still_applies() {
		$this->save_site_url( 'https://site.example' );
		$GLOBALS['rtgodam_stub']['site_url_filter'] = static function ( $url ) {
			return str_replace( 'site.example', 'cdn.example', $url );
		};

		$this->assertSame( 'https://cdn.example', rtgodam_get_site_url() );
	}

	/**
	 * Set the Site URL saved in Settings > General.
	 *
	 * @param string $url Site URL.
	 */
	private function save_site_url( $url ) {
		$GLOBALS['rtgodam_stub']['options']['siteurl'] = $url;
	}
}
