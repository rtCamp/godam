<?php
/**
 * BuddyPress integration: play GoDAM videos in the activity stream.
 *
 * @since n.e.x.t
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Shortcodes\GoDAM_Player;
use RTGODAM\Inc\Traits\Singleton;

/**
 * Class BuddyPress
 *
 * BuddyPress loads activity posts over AJAX, the first page of them included.
 * A GoDAM link in a post renders the player during that AJAX request, so the
 * assets the player enqueues never print on the page the visitor is looking at.
 * This class loads them with the page instead, and tells the player script to
 * start the players BuddyPress adds later.
 *
 * @since n.e.x.t
 */
class BuddyPress {

	use Singleton;

	/**
	 * Construct method.
	 */
	protected function __construct() {
		// Priority 20: must run after GoDAM_Player::register_scripts() has registered the handles.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_player' ), 20 );
	}

	/**
	 * Load the player on pages that show an activity stream.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public function enqueue_player() {
		if ( ! $this->is_activity_page() ) {
			return;
		}

		/**
		 * Filters whether to load the GoDAM player on BuddyPress activity pages.
		 *
		 * The posts aren't known when the page loads, so the player loads whether
		 * or not one has a GoDAM video. Return false on a site whose members don't
		 * post GoDAM videos.
		 *
		 * @since n.e.x.t
		 *
		 * @param bool $load Whether to load the player. Default true.
		 */
		if ( ! apply_filters( 'rtgodam_load_player_on_buddypress_activity', true ) ) {
			return;
		}

		GoDAM_Player::enqueue_player_assets();
		wp_add_inline_script( 'godam-player-frontend-script', 'window.godamWatchForPlayers = true;', 'before' );
	}

	/**
	 * Whether the current page shows an activity stream: the activity directory,
	 * a single activity, a member's activity or a group's activity.
	 *
	 * The same check BuddyPress uses to load its own activity script.
	 *
	 * @since n.e.x.t
	 *
	 * @return bool
	 */
	private function is_activity_page(): bool {
		return ( function_exists( 'bp_is_activity_component' ) && bp_is_activity_component() )
			|| ( function_exists( 'bp_is_group_activity' ) && bp_is_group_activity() );
	}
}
