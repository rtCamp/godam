<?php
/**
 * Deleting virtual media takes the site off the job on GoDAM Central, whichever
 * address the site was registered with.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Virtual_Media_Registrar;

/**
 * Central is a stand-in that, like the real one, matches the exact address and
 * answers 500 when an address is not on the job.
 *
 * Runs in separate processes: it evals WP stubs. Action Scheduler is not loaded,
 * so the plugin runs its background handlers at once.
 *
 * @covers \RTGODAM\Inc\Virtual_Media_Registrar
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class VirtualMediaRemovalTest extends TestCase {

	const ATTACHMENT = 7;
	const JOB        = 'job123';

	/**
	 * File that error_log() writes to.
	 *
	 * @var string
	 */
	private $log;

	/**
	 * Load the class, stub the WordPress functions it calls, and stand in for Central.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->log = tempnam( sys_get_temp_dir(), 'godam' );
		ini_set( 'error_log', $this->log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- isolated process.

		$GLOBALS['rtgodam_stub'] = array(
			'options'      => array(
				'siteurl'         => 'https://site.example',
				'rtgodam-api-key' => 'key',
			),
			'post_meta'    => array( '_godam_original_id' => self::JOB ),
			'is_ssl'       => false,
			'central'      => array(),
			'post_handler' => array( $this, 'answer_as_central' ),
		);

		$stubs = array(
			'is_ssl'           => 'function is_ssl() { return $GLOBALS["rtgodam_stub"]["is_ssl"]; }',
			'get_site_url'     => 'function get_site_url( $blog_id = null, $path = "", $scheme = null ) {
				$scheme = $scheme ? $scheme : ( is_ssl() ? "https" : "http" );
				return preg_replace( "#^\w+://#", $scheme . "://", get_option( "siteurl" ) ) . $path;
			}',
			'rest_url'         => 'function rest_url( $path = "" ) { return "https://site.example/wp-json/" . $path; }',
			'trailingslashit'  => 'function trailingslashit( $value ) { return rtrim( $value, "/" ) . "/"; }',
			'update_post_meta' => 'function update_post_meta( $post_id, $key, $value ) { $GLOBALS["rtgodam_stub"]["post_meta"][ $key ] = $value; return true; }',
			'get_post_type'    => 'function get_post_type( $post = null ) { return "attachment"; }',
		);

		foreach ( $stubs as $name => $code ) {
			if ( ! function_exists( $name ) ) {
				eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only stub, isolated process.
			}
		}

		require_once dirname( __DIR__, 2 ) . '/inc/classes/class-virtual-media-registrar.php';
	}

	/**
	 * Delete the log.
	 */
	protected function tearDown(): void {
		unlink( $this->log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- local temp file.
		parent::tearDown();
	}

	/**
	 * An entry added as `http://` before the plugin sent the saved scheme is removed.
	 */
	public function test_removes_an_entry_registered_as_http_by_an_older_version() {
		$GLOBALS['rtgodam_stub']['central'] = array( 'http://site.example', 'https://other.example' );

		$this->mark_registered( 1 );
		$this->delete_attachment();

		$this->assertSame( array( 'https://other.example' ), $this->sites_on_central() );
	}

	/**
	 * Central's own migration can have added the `https://` entry next to it. Both go.
	 */
	public function test_removes_both_entries_when_central_lists_the_site_twice() {
		$GLOBALS['rtgodam_stub']['central'] = array( 'http://site.example', 'https://site.example' );

		$this->mark_registered( 1 );
		$this->delete_attachment();

		$this->assertSame( array(), $this->sites_on_central() );
	}

	/**
	 * Media that only Central's migration registered has no marker on the site.
	 */
	public function test_removes_an_http_entry_of_media_without_a_marker() {
		$GLOBALS['rtgodam_stub']['central'] = array( 'http://site.example' );

		$this->delete_attachment();

		$this->assertSame( array(), $this->sites_on_central() );
	}

	/**
	 * Media registered from now on needs one request: the address is known.
	 */
	public function test_media_registered_by_this_version_is_removed_with_one_request() {
		$this->registrar()->maybe_register_from_meta_change( 1, self::ATTACHMENT, Virtual_Media_Registrar::META_ORIGINAL_ID );
		$this->assertSame( array( 'https://site.example' ), $this->sites_on_central() );

		$GLOBALS['rtgodam_stub']['posts'] = array();
		$this->delete_attachment();

		$this->assertSame( array(), $this->sites_on_central() );
		$this->assertSame( array( 'https://site.example' ), $this->addresses_sent() );
	}

	/**
	 * A copy of the site at another address never removes the original site's entry.
	 */
	public function test_a_copy_of_the_site_leaves_the_original_registered() {
		$GLOBALS['rtgodam_stub']['central']            = array( 'https://site.example' );
		$GLOBALS['rtgodam_stub']['options']['siteurl'] = 'https://staging.example';

		$this->mark_registered( 'https://site.example' );
		$this->delete_attachment();

		$this->assertSame( array( 'https://site.example' ), $this->sites_on_central() );
	}

	/**
	 * A site saved as `http` still sends only its `http://` address from a background job.
	 */
	public function test_a_site_saved_as_http_sends_one_request() {
		$GLOBALS['rtgodam_stub']['central']            = array( 'http://site.example' );
		$GLOBALS['rtgodam_stub']['options']['siteurl'] = 'http://site.example';

		$this->mark_registered( 1 );
		$this->delete_attachment();

		$this->assertSame( array(), $this->sites_on_central() );
		$this->assertSame( array( 'http://site.example' ), $this->addresses_sent() );
	}

	/**
	 * A removal queued by the version before the update passes two arguments.
	 */
	public function test_a_removal_queued_before_the_update_still_works() {
		$GLOBALS['rtgodam_stub']['central'] = array( 'http://site.example' );

		$this->registrar()->async_remove_virtual_media_site( self::JOB, self::ATTACHMENT );

		$this->assertSame( array(), $this->sites_on_central() );
	}

	/**
	 * An https entry added before the update goes too. The extra request for an
	 * `http://` entry that isn't there changes nothing and logs nothing.
	 */
	public function test_an_extra_request_for_a_missing_http_entry_is_harmless() {
		$GLOBALS['rtgodam_stub']['central'] = array( 'https://site.example', 'https://other.example' );

		$this->mark_registered( 1 );
		$this->delete_attachment();

		$this->assertSame( array( 'https://other.example' ), $this->sites_on_central() );
		$this->assertSame( array( 'https://site.example', 'http://site.example' ), $this->addresses_sent() );
		$this->assertSame( '', file_get_contents( $this->log ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
	}

	/**
	 * When one request gets no answer, the other is still sent and still counts.
	 *
	 * @dataProvider addresses
	 *
	 * @param string $unanswered Address whose request fails.
	 * @param string $removed    Address that is still removed.
	 */
	public function test_one_failed_request_does_not_stop_the_other( $unanswered, $removed ) {
		$GLOBALS['rtgodam_stub']['central']      = array( $unanswered, $removed );
		$GLOBALS['rtgodam_stub']['post_handler'] = function ( $url, $args ) use ( $unanswered ) {
			return json_decode( $args['body'], true )['site_url'] === $unanswered
				? new \WP_Error( 'http_request_failed', 'Timed out' )
				: $this->answer_as_central( $url, $args );
		};

		$this->mark_registered( 1 );
		$this->delete_attachment();

		$this->assertSame( array( $unanswered ), $this->sites_on_central() );
	}

	/**
	 * Data for test_one_failed_request_does_not_stop_the_other().
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function addresses() {
		return array(
			'https fails' => array( 'https://site.example', 'http://site.example' ),
			'http fails'  => array( 'http://site.example', 'https://site.example' ),
		);
	}

	/**
	 * When neither address is on Central, the failure is still logged.
	 */
	public function test_logs_when_no_address_could_be_removed() {
		$this->mark_registered( 1 );
		$this->delete_attachment();

		$logged = file_get_contents( $this->log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.

		$this->assertSame( 1, substr_count( $logged, 'Failed to remove virtual media site for job ' . self::JOB ) );
	}

	/**
	 * Central's add_virtual_media_site and remove_virtual_media_site.
	 *
	 * @param string $url  Endpoint.
	 * @param array  $args Request args.
	 *
	 * @return array Response.
	 */
	public function answer_as_central( $url, $args ) {
		$site_url = json_decode( $args['body'], true )['site_url'];
		$listed   = array_search( $site_url, $GLOBALS['rtgodam_stub']['central'], true );

		if ( false !== strpos( $url, 'add_virtual_media_site' ) ) {
			if ( false === $listed ) {
				$GLOBALS['rtgodam_stub']['central'][] = $site_url;
			}
			$found = false === $listed;
		} else {
			$found = false !== $listed;
			if ( $found ) {
				unset( $GLOBALS['rtgodam_stub']['central'][ $listed ] );
			}
		}

		return array(
			'code' => $found ? 200 : 500,
			'body' => '{}',
		);
	}

	/**
	 * Set the marker that the attachment is registered.
	 *
	 * @param mixed $value 1 from an older version, else the address.
	 */
	private function mark_registered( $value ) {
		$GLOBALS['rtgodam_stub']['post_meta'][ Virtual_Media_Registrar::META_REGISTERED ] = $value;
	}

	/**
	 * Run what WordPress runs when the attachment is deleted.
	 */
	private function delete_attachment() {
		$this->registrar()->maybe_remove_virtual_media_site_on_delete( self::ATTACHMENT );
	}

	/**
	 * Addresses still on the job.
	 *
	 * @return string[]
	 */
	private function sites_on_central() {
		return array_values( $GLOBALS['rtgodam_stub']['central'] );
	}

	/**
	 * Addresses sent to Central, in order.
	 *
	 * @return string[]
	 */
	private function addresses_sent() {
		return array_map(
			static function ( $post ) {
				return json_decode( $post['args']['body'], true )['site_url'];
			},
			$GLOBALS['rtgodam_stub']['posts'] ?? array()
		);
	}

	/**
	 * The class under test.
	 *
	 * @return Virtual_Media_Registrar
	 */
	private function registrar() {
		return Virtual_Media_Registrar::get_instance();
	}
}
