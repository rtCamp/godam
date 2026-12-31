<?php
/**
 * GoDAM videos in BuddyPress activity posts: `[godam_video]` shortcodes, which
 * BuddyPress strips from the stream, and the shape of embedded players.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\BuddyPress;

require_once dirname( __DIR__, 2 ) . '/inc/classes/class-buddypress.php';

/**
 * Runs in separate processes: the WordPress functions defined here behave like
 * core's, where the shared stubs return fixed values.
 *
 * @covers \RTGODAM\Inc\BuddyPress::hold_video_shortcodes
 * @covers \RTGODAM\Inc\BuddyPress::render_held_videos
 * @covers \RTGODAM\Inc\BuddyPress::fit_embedded_player
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class BuddyPressActivityVideosTest extends TestCase {

	/**
	 * Video 6 is public and video 7 is private.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['rtgodam_hooks'] = array();
		$GLOBALS['rtgodam_stub']  = array( 'mime' => 'video/mp4' );

		// phpcs:disable Squiz.PHP.Eval.Discouraged -- test-only stubs, isolated process.
		eval( 'function wp_unslash( $value ) { return stripslashes( $value ); }' );
		eval( 'function wp_doing_ajax() { return ! empty( $GLOBALS["rtgodam_stub"]["ajax"] ); }' );
		eval( 'function doing_filter( $hook = null ) { return $hook === ( $GLOBALS["rtgodam_stub"]["doing"] ?? "" ); }' );
		eval( 'function is_post_publicly_viewable( $id ) { return 6 === $id; }' );
		// phpcs:enable Squiz.PHP.Eval.Discouraged

		require_once dirname( __DIR__ ) . '/stubs/embed-functions.php';

		add_shortcode(
			'godam_video',
			static function ( $atts ) {
				return '<player ' . http_build_query( $atts ) . '>';
			}
		);
	}

	/**
	 * Leave no stub state behind.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['rtgodam_stub'], $GLOBALS['rtgodam_hooks'] );
		parent::tearDown();
	}

	/**
	 * The integration, without its constructor (it registers WP hooks).
	 *
	 * @return BuddyPress
	 */
	private function buddypress(): BuddyPress {
		return ( new \ReflectionClass( BuddyPress::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Run a post through both steps, stripping shortcodes in between as BuddyPress does.
	 *
	 * @param string $content Activity post.
	 * @return string
	 */
	private function show( string $content ): string {
		$held     = $this->buddypress()->hold_video_shortcodes( $content );
		$stripped = preg_replace( '/\[godam_video[^\]]*\]/', '', $held );

		return trim( $this->buddypress()->render_held_videos( stripslashes( $stripped ) ) );
	}

	public function test_a_shortcode_plays_although_buddypress_strips_shortcodes(): void {
		$this->assertSame( "Watch\n\n<player id=6>", $this->show( 'Watch[godam_video id="6"]' ) );
	}

	public function test_a_slashed_shortcode_plays(): void {
		$this->assertSame( '<player id=6>', $this->show( '[godam_video id=\"6\"]' ) );
	}

	public function test_a_member_can_only_set_the_id(): void {
		$this->assertSame( '<player id=6>', $this->show( '[godam_video id="6" autoplay="true" src="https://example.test/x.mp4" css="body{}"]' ) );
	}

	/**
	 * Only videos visitors can already see are shown.
	 *
	 * @dataProvider hidden_media
	 *
	 * @param string $shortcode Shortcode.
	 */
	public function test_other_media_is_not_shown( string $shortcode ): void {
		$this->assertSame( 'Text', $this->show( 'Text' . $shortcode ) );
	}

	/**
	 * Shortcodes that show nothing.
	 *
	 * @return array
	 */
	public static function hidden_media(): array {
		return array(
			'private video' => array( '[godam_video id="7"]' ),
			'missing'       => array( '[godam_video id="99"]' ),
			'no id'         => array( '[godam_video]' ),
			'src only'      => array( '[godam_video src="https://example.test/x.mp4"]' ),
		);
	}

	public function test_the_player_adds_no_indentation_to_the_post(): void {
		add_shortcode(
			'godam_video',
			static function () {
				return "<figure>\n\t\t\t<video>\n\t\t</video>\n</figure>";
			}
		);

		$this->assertSame( '<figure> <video> </video> </figure>', $this->show( '[godam_video id="6"]' ) );
	}

	public function test_an_image_is_not_shown(): void {
		$GLOBALS['rtgodam_stub']['mime'] = 'image/png';
		$this->assertSame( 'Text', $this->show( 'Text[godam_video id="6"]' ) );
	}

	public function test_the_video_is_looked_up_on_the_site_that_holds_the_media(): void {
		$log = array();
		foreach ( array( 'before', 'after' ) as $when ) {
			add_action(
				"rtgodam_{$when}_attachment_lookup",
				static function () use ( &$log, $when ) {
					$log[] = $when;
				}
			);
		}

		$this->show( '[godam_video id="6"][godam_video id="7"]' );

		$this->assertSame( array( 'before', 'after', 'before', 'after' ), $log );
	}

	public function test_an_escaped_shortcode_stays_text(): void {
		$this->assertSame( '[[godam_video id="6"]]', $this->buddypress()->hold_video_shortcodes( '[[godam_video id="6"]]' ) );
	}

	public function test_rest_and_admin_screens_keep_the_shortcode(): void {
		$GLOBALS['rtgodam_stub']['rest_request'] = true;
		$this->assertSame( '[godam_video id="6"]', $this->buddypress()->hold_video_shortcodes( '[godam_video id="6"]' ) );

		$GLOBALS['rtgodam_stub']['rest_request'] = false;
		$GLOBALS['rtgodam_stub']['is_admin']     = true;
		$this->assertSame( '[godam_video id="6"]', $this->buddypress()->hold_video_shortcodes( '[godam_video id="6"]' ) );

		// The activity stream loads over admin-ajax.php.
		$GLOBALS['rtgodam_stub']['ajax'] = true;
		$this->assertStringContainsString( 'data-godam-video="6"', $this->buddypress()->hold_video_shortcodes( '[godam_video id="6"]' ) );
	}

	public function test_the_player_filter_turns_shortcodes_off(): void {
		add_filter( 'rtgodam_load_player_on_buddypress_activity', '__return_false_for_test' );
		// phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only stub, isolated process.
		eval( 'function __return_false_for_test() { return false; }' );

		$this->assertSame( '[godam_video id="6"]', $this->buddypress()->hold_video_shortcodes( '[godam_video id="6"]' ) );
	}

	public function test_mention_emails_get_no_player(): void {
		$GLOBALS['rtgodam_stub']['doing'] = 'bp_get_activity_content_body';
		$this->assertSame( '<div data-godam-video="6"></div>', $this->buddypress()->render_held_videos( '<div data-godam-video="6"></div>' ) );

		add_filter( 'bp_get_activity_content_body', 'wpautop' );
		$this->assertSame( '<player id=6>', $this->buddypress()->render_held_videos( '<div data-godam-video="6"></div>' ) );
	}

	public function test_an_embedded_player_gets_the_shape_of_its_video(): void {
		$html = $this->buddypress()->fit_embedded_player( '<div><iframe title="a" src="https://api.test/web/embed/abc" width="1140" height="641"></iframe></div>' );

		$this->assertSame(
			'<div><iframe style="aspect-ratio:1140/641;width:min(100%,80vh*1140/641);height:auto;max-height:none" title="a" src="https://api.test/web/embed/abc" width="1140" height="641"></iframe></div>',
			$html
		);
	}

	/**
	 * Embeds that are left alone.
	 *
	 * @dataProvider other_embeds
	 *
	 * @param string $html Embed HTML.
	 */
	public function test_other_embeds_do_not_change( string $html ): void {
		$this->assertSame( $html, $this->buddypress()->fit_embedded_player( $html ) );
	}

	/**
	 * Embeds from elsewhere, or with nothing to work from.
	 *
	 * @return array
	 */
	public static function other_embeds(): array {
		return array(
			'another site' => array( '<iframe src="https://example.test/web/embed/abc" width="1140" height="641"></iframe>' ),
			'own style'    => array( '<iframe style="width:50%" src="https://api.test/web/embed/abc" width="1140" height="641"></iframe>' ),
			'no size'      => array( '<iframe src="https://api.test/web/embed/abc"></iframe>' ),
			'zero height'  => array( '<iframe src="https://api.test/web/embed/abc" width="1140" height="0"></iframe>' ),
			'a link'       => array( '<a href="https://api.test/web/embed/abc">Video</a>' ),
		);
	}
}
