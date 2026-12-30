<?php
/**
 * The player loads on BuddyPress activity pages.
 *
 * BuddyPress loads activity posts over AJAX, so the assets a player enqueues
 * while a post renders never reach the page, and the video never started.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\BuddyPress;

require_once dirname( __DIR__ ) . '/stubs/script-functions.php';
require_once dirname( __DIR__, 2 ) . '/inc/classes/shortcodes/class-godam-player.php';
require_once dirname( __DIR__, 2 ) . '/inc/classes/class-buddypress.php';

/**
 * Runs in separate processes: each test defines the BuddyPress functions it needs.
 *
 * @covers \RTGODAM\Inc\BuddyPress::enqueue_player
 * @covers \RTGODAM\Inc\Shortcodes\GoDAM_Player::enqueue_player_assets
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class BuddyPressPlayerAssetsTest extends TestCase {

	/**
	 * A clean script, style and option state.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['rtgodam_hooks'] = array();
		$GLOBALS['rtgodam_stub']  = array( 'options' => array() );
		unset( $GLOBALS['rtgodam_scripts'], $GLOBALS['rtgodam_styles'] );
	}

	/**
	 * Leave no stub state behind.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['rtgodam_stub'], $GLOBALS['rtgodam_hooks'], $GLOBALS['rtgodam_scripts'], $GLOBALS['rtgodam_styles'] );
		parent::tearDown();
	}

	/**
	 * Define BuddyPress's page checks.
	 *
	 * @param bool $activity Whether the page is in the activity component.
	 * @param bool $group    Whether the page is a group's activity.
	 */
	private function buddypress_page( bool $activity, bool $group ): void {
		$GLOBALS['rtgodam_stub']['bp'] = array( $activity, $group );
		// phpcs:disable Squiz.PHP.Eval.Discouraged -- test-only stubs, isolated process.
		eval( 'function bp_is_activity_component() { return $GLOBALS["rtgodam_stub"]["bp"][0]; }' );
		eval( 'function bp_is_group_activity() { return $GLOBALS["rtgodam_stub"]["bp"][1]; }' );
		// phpcs:enable Squiz.PHP.Eval.Discouraged
	}

	/**
	 * Run the enqueue hook.
	 */
	private function enqueue(): void {
		( new \ReflectionClass( BuddyPress::class ) )->newInstanceWithoutConstructor()->enqueue_player();
	}

	/**
	 * Activity and group pages get the player, its analytics and the flag that
	 * starts players added later.
	 *
	 * @dataProvider activity_pages
	 *
	 * @param bool $activity Whether the page is in the activity component.
	 * @param bool $group    Whether the page is a group's activity.
	 */
	public function test_loads_player_on_activity_pages( bool $activity, bool $group ): void {
		$this->buddypress_page( $activity, $group );
		$this->enqueue();

		$this->assertSame(
			array( 'godam-player-frontend-script', 'godam-player-analytics-script' ),
			rtgodam_scripts_stub()['enqueued']
		);
		$this->assertSame(
			array( 'godam-player-frontend-script' => array( 'window.godamWatchForPlayers = true;' ) ),
			rtgodam_scripts_stub()['inline']
		);
		$this->assertSame( array( 'godam-player-style' ), rtgodam_styles_stub()['enqueued'] );
	}

	/**
	 * Pages with an activity stream.
	 *
	 * @return array
	 */
	public static function activity_pages(): array {
		return array(
			'activity' => array( true, false ),
			'group'    => array( false, true ),
		);
	}

	/**
	 * The selected skin's stylesheet loads too: a post rendered over AJAX can't add it.
	 */
	public function test_loads_selected_skin(): void {
		$GLOBALS['rtgodam_stub']['options']['rtgodam-settings'] = array( 'video_player' => array( 'player_skin' => 'Pills' ) );
		$this->buddypress_page( true, false );
		$this->enqueue();

		$this->assertContains( 'godam-player-pills-skin', rtgodam_styles_stub()['enqueued'] );
	}

	/**
	 * Other BuddyPress pages don't pay for the player.
	 */
	public function test_other_buddypress_pages_do_not_load_player(): void {
		$this->buddypress_page( false, false );
		$this->enqueue();

		$this->assertSame( array(), rtgodam_scripts_stub()['enqueued'] );
	}

	/**
	 * Without BuddyPress nothing loads, and nothing fails.
	 */
	public function test_without_buddypress_nothing_loads(): void {
		$this->enqueue();

		$this->assertSame( array(), rtgodam_scripts_stub()['enqueued'] );
	}
}
