<?php
/**
 * The old Video Editor URL still reaches the Media Editor on WordPress 7.2.
 *
 * `admin.php?page=rtgodam_video_editor` is no longer a registered page, so
 * WordPress stops in wp-admin/includes/menu.php before `admin_init`. Up to 7.1
 * that stop was the access check, which fires `admin_page_access_denied`, and
 * Pages redirected from there. 7.2 first checks whether the page exists, fires
 * `wp_admin_page_not_found` and dies with "The requested page does not exist."
 * (404), so `admin_page_access_denied` never runs and old links broke.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Pages;

/**
 * Runs in separate processes, like the other tests that stub WordPress functions.
 *
 * @covers \RTGODAM\Inc\Pages::setup_hooks
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LegacyVideoEditorRedirectTest extends TestCase {

	/**
	 * Load Pages with an empty hook registry.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_hooks'] = array();

		require_once dirname( __DIR__, 2 ) . '/inc/traits/trait-singleton.php';
		require_once dirname( __DIR__, 2 ) . '/inc/classes/class-pages.php';
	}

	/**
	 * The redirect runs where each WordPress version stops on an unknown admin page.
	 *
	 * @dataProvider stop_hooks
	 *
	 * @param string $hook The action WordPress fires before it wp_die()s.
	 */
	public function test_the_redirect_runs_where_wordpress_stops( $hook ) {
		$pages = $this->pages_with_hooks();

		$this->assertTrue( has_action( $hook, array( $pages, 'redirect_legacy_video_editor_slug' ) ) );
	}

	/**
	 * Actions fired before WordPress dies on `admin.php?page=rtgodam_video_editor`.
	 *
	 * @return array<string, array>
	 */
	public function stop_hooks() {
		return array(
			'WordPress 7.2+: page does not exist (404)' => array( 'wp_admin_page_not_found' ),
			'WordPress 7.1 and older: access denied'    => array( 'admin_page_access_denied' ),
		);
	}

	/**
	 * Pages with its hooks registered, without the singleton constructor.
	 *
	 * @return Pages
	 */
	private function pages_with_hooks() {
		$class = new \ReflectionClass( Pages::class );
		$pages = $class->newInstanceWithoutConstructor();

		$setup = $class->getMethod( 'setup_hooks' );
		$setup->setAccessible( true );
		$setup->invoke( $pages );

		return $pages;
	}
}
