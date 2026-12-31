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
 * It also shows `[godam_video]` shortcodes in posts, which BuddyPress strips
 * from the stream, and gives embedded GoDAM players the shape of their video.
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

		// Posts use the first filter and comments the second. BuddyPress strips
		// shortcodes at priority 5 and formats the text at 10.
		foreach ( array( 'bp_get_activity_content_body', 'bp_get_activity_content' ) as $filter ) {
			add_filter( $filter, array( $this, 'hold_video_shortcodes' ), 4 );
			add_filter( $filter, array( $this, 'render_held_videos' ), 20 );
		}

		add_filter( 'bp_embed_oembed_html', array( $this, 'fit_embedded_player' ) );
	}

	/**
	 * Load the player on pages that show an activity stream.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public function enqueue_player() {
		if ( ! $this->is_activity_page() || ! $this->should_load_player() ) {
			return;
		}

		GoDAM_Player::enqueue_player_assets();
		wp_add_inline_script( 'godam-player-frontend-script', 'window.godamWatchForPlayers = true;', 'before' );
	}

	/**
	 * Swap `[godam_video]` shortcodes in an activity post for placeholders.
	 *
	 * BuddyPress removes shortcodes when it shortens a post for the stream, and
	 * prints them as text on a single post. A placeholder element passes through
	 * both, and doesn't count towards the length of the shortened post.
	 *
	 * Only the video's ID is kept. Any member can write a post, so the
	 * shortcode's other attributes aren't theirs to set.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $content Activity post or comment.
	 *
	 * @return string
	 */
	public function hold_video_shortcodes( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '[godam_video' ) || ! $this->is_visitor_view() || ! $this->should_load_player() ) {
			return $content;
		}

		return (string) preg_replace_callback(
			'/' . get_shortcode_regex( array( 'godam_video' ) ) . '/',
			static function ( $matches ) {
				// [[godam_video]] is an escaped shortcode, meant to be read.
				if ( '[' === $matches[1] && ']' === $matches[6] ) {
					return $matches[0];
				}

				// BuddyPress unslashes the post after this filter.
				$atts = shortcode_parse_atts( wp_unslash( $matches[3] ) );
				$id   = is_array( $atts ) && isset( $atts['id'] ) ? absint( $atts['id'] ) : 0;

				// The blank lines keep wpautop() from wrapping the player in a paragraph.
				return $id ? sprintf( "\n\n<div data-godam-video=\"%d\"></div>\n\n", $id ) : '';
			},
			$content
		);
	}

	/**
	 * Render the players for the placeholders `hold_video_shortcodes()` left.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $content Activity post or comment.
	 *
	 * @return string
	 */
	public function render_held_videos( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, 'data-godam-video=' ) ) {
			return $content;
		}

		// BuddyPress runs mention emails through the same filter, without wpautop(),
		// and strips the tags. A player would leave its button labels in the email.
		if ( doing_filter( 'bp_get_activity_content_body' ) && false === has_filter( 'bp_get_activity_content_body', 'wpautop' ) ) {
			return $content;
		}

		return (string) preg_replace_callback(
			'#<div data-godam-video="(\d+)"></div>#',
			function ( $matches ) {
				$id = (int) $matches[1];

				if ( ! $this->can_show_video( $id ) ) {
					return '';
				}

				$player = (string) do_shortcode( sprintf( '[godam_video id="%d"]', $id ) );

				// Themes such as BeBuddy shorten posts by the length of their text, and
				// count the template's indentation. Left in, a post with only a few words
				// gets a "read more" link.
				return (string) preg_replace( '/>\s+</', '> <', $player );
			},
			$content
		);
	}

	/**
	 * Give an embedded GoDAM player the shape of its video.
	 *
	 * Themes limit the width and height of embeds in activity posts separately,
	 * which leaves black bars around the video. With an aspect ratio, the height
	 * follows whatever width the theme allows. A portrait video is narrowed, so it
	 * isn't taller than the screen.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $html Embed HTML, from the oEmbed provider or BuddyPress's cache.
	 *
	 * @return string
	 */
	public function fit_embedded_player( $html ) {
		$pattern = '#<iframe\b(?=[^>]*\ssrc=["\']' . preg_quote( untrailingslashit( RTGODAM_API_BASE ), '#' ) . '/web/embed/)[^>]*>#i';

		if ( ! is_string( $html ) || ! preg_match( $pattern, $html, $matches ) ) {
			return $html;
		}

		$iframe = $matches[0];

		if ( preg_match( '#\sstyle=#i', $iframe )
			|| ! preg_match( '#\swidth=["\']?(\d+)#i', $iframe, $width )
			|| ! preg_match( '#\sheight=["\']?(\d+)#i', $iframe, $height )
			|| ! (int) $width[1]
			|| ! (int) $height[1]
		) {
			return $html;
		}

		$style = sprintf(
			'aspect-ratio:%1$d/%2$d;width:min(100%%,80vh*%1$d/%2$d);height:auto;max-height:none',
			$width[1],
			$height[1]
		);

		return str_replace( $iframe, substr_replace( $iframe, ' style="' . $style . '"', strlen( '<iframe' ), 0 ), $html );
	}

	/**
	 * Whether a member may show this media library item in a post: it has to be a
	 * video that visitors can already see.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return bool
	 */
	private function can_show_video( int $attachment_id ): bool {
		/**
		 * Fires before checking the video in an activity post, so integrations
		 * that centralize media on another site can switch context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		try {
			return 0 === strpos( (string) get_post_mime_type( $attachment_id ), 'video/' ) && is_post_publicly_viewable( $attachment_id );
		} finally {
			/**
			 * Fires once the video has been checked, to undo any context switched
			 * in `rtgodam_before_attachment_lookup`.
			 *
			 * @since 2.2.0
			 */
			do_action( 'rtgodam_after_attachment_lookup' );
		}
	}

	/**
	 * Whether the post is being rendered for the site's pages, not for the REST
	 * API or an admin screen, which have no player.
	 *
	 * @since n.e.x.t
	 *
	 * @return bool
	 */
	private function is_visitor_view(): bool {
		return ! wp_is_serving_rest_request() && ( ! is_admin() || wp_doing_ajax() );
	}

	/**
	 * Whether this site plays GoDAM videos in activity posts.
	 *
	 * @since n.e.x.t
	 *
	 * @return bool
	 */
	private function should_load_player(): bool {
		/**
		 * Filters whether to load the GoDAM player on BuddyPress activity pages.
		 *
		 * The posts aren't known when the page loads, so the player loads whether
		 * or not one has a GoDAM video. Return false on a site whose members don't
		 * post GoDAM videos. `[godam_video]` shortcodes in posts then stay hidden.
		 *
		 * @since n.e.x.t
		 *
		 * @param bool $load Whether to load the player. Default true.
		 */
		return (bool) apply_filters( 'rtgodam_load_player_on_buddypress_activity', true );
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
