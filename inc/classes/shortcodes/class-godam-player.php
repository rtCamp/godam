<?php
/**
 * GoDAM Player Shortcode Class.
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc\Shortcodes;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;

/**
 * Class GoDAM_Player.
 *
 * This class handles the GoDAM player shortcode functionality.
 */
class GoDAM_Player {
	use Singleton;

	/**
	 * Stylesheets that only style the video player, so they can load without
	 * blocking the first render: until a player starts, the visitor sees its
	 * poster placeholder, which `godam-player-wrapper-style` styles.
	 *
	 * @var string[]
	 */
	const DEFERRABLE_STYLE_HANDLES = array(
		'godam-player-style',
		'godam-player-minimal-skin',
		'godam-player-pills-skin',
		'godam-player-bubble-skin',
		'godam-player-classic-skin',
	);

	/**
	 * Whether GoDAM content other than a video player, which `godam-player-style`
	 * also styles (the engagement bar, image hotspots, galleries, recorder
	 * fields), is on the page. That content is visible straight away, so the
	 * stylesheet then has to block the first render to avoid a layout shift.
	 *
	 * @var bool
	 */
	private static $styles_needed_at_first_paint = false;

	/**
	 * Constructor.
	 */
	final protected function __construct() {
		add_shortcode( 'godam_video', array( $this, 'render' ) );
		// Player styles register early, so the block editor canvas can resolve them.
		add_action( 'init', array( __CLASS__, 'register_player_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ) );
		// Priority 20: must run after register_scripts() above has registered the handles.
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_lightbox_runtime' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'register_scripts' ) );
		add_action( 'wp_head', array( $this, 'godam_output_admin_player_css' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'godam_skin_styles_enqueue' ) );

		// Player stylesheets load without blocking the first render when that is safe.
		add_filter( 'style_loader_tag', array( $this, 'defer_player_style_tag' ), 10, 4 );
		add_filter( 'render_block_godam/image', array( $this, 'flag_styles_needed_at_first_paint' ) );
		add_action( 'elementor/frontend/widget/before_render', array( __CLASS__, 'require_blocking_player_styles' ) );

		// Invalidate video render cache when rtgodam_meta changes.
		add_action( 'updated_post_meta', array( $this, 'invalidate_video_cache_on_meta_change' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'invalidate_video_cache_on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'invalidate_video_cache_on_meta_change' ), 10, 3 );

		// Fallback: invalidate on attachment save/delete.
		add_action( 'edit_attachment', array( $this, 'invalidate_video_cache_for_post' ) );
		add_action( 'delete_attachment', array( $this, 'invalidate_video_cache_for_post' ) );
	}

	/**
	 * Register the player stylesheets: `godam-player-style` and its
	 * `godam-player-wrapper-style` dependency.
	 *
	 * Runs on `init`, not only with the player scripts: the block editor builds
	 * its canvas styles before `admin_enqueue_scripts`, and a style whose
	 * dependency isn't registered yet is silently dropped there. That took the
	 * `godam/image` block's `godam-player-style` out of the canvas, and every
	 * add-on stylesheet that depends on it, such as the Woo product hotspot's.
	 *
	 * @since 2.9.0
	 *
	 * @return void
	 */
	public static function register_player_styles() {
		/**
		 * Player wrapper styles (placeholder / poster / loading states).
		 *
		 * Shipped as a real stylesheet rather than an inline <style> emitted by
		 * inc/templates/godam-player.php: the style tag rendered as a sibling of
		 * the player markup, so in a flow-layout container (core/column, core/group)
		 * the player became the second child and picked up the container's
		 * `margin-block-start` blockGap rule, adding phantom spacing above the video.
		 * The CSS is static — nothing per-video — so there is nothing to inline.
		 *
		 * Registered as a dependency of `godam-player-style` so every existing
		 * enqueue point (block.json `style`, shortcodes, Elementor `depended_styles`,
		 * gallery) pulls it in with no further changes.
		 */
		wp_register_style(
			'godam-player-wrapper-style',
			RTGODAM_URL . 'assets/build/css/godam-player-wrapper.css',
			array(),
			filemtime( RTGODAM_PATH . 'assets/build/css/godam-player-wrapper.css' )
		);

		wp_register_style(
			'godam-player-style',
			RTGODAM_URL . 'assets/build/css/godam-player.css',
			array( 'godam-player-wrapper-style' ),
			filemtime( RTGODAM_PATH . 'assets/build/css/godam-player.css' )
		);
	}

	/**
	 * Return the work-cache index key for a given video post ID.
	 *
	 * @since 1.8.0
	 *
	 * @param int $post_id Post/attachment ID.
	 * @return string
	 */
	public function get_video_cache_index_key( $post_id ) {
		return 'work_cache_godam_meta_' . absint( $post_id );
	}

	/**
	 * Invalidate the render cache for a video when its rtgodam_meta post meta changes.
	 *
	 * @since 1.8.0
	 *
	 * @param int    $meta_id    Meta entry ID (unused).
	 * @param int    $object_id  Post ID the meta belongs to.
	 * @param string $meta_key   Meta key being updated.
	 */
	public function invalidate_video_cache_on_meta_change( $meta_id, $object_id, $meta_key ) {
		// Only invalidate for attachment posts (GoDAM videos are stored as attachments).
		if ( 'attachment' !== get_post_type( $object_id ) ) { // godam-coverage-ignore -- invalidate_video_cache_on_meta_change(): updated_post_meta/added_post_meta/deleted_post_meta fire for every post type; this is the type-routing check that filters down to attachments — the actual work (invalidate_video_cache_for_post()) only clears a private cache key, not attachment data.
			return;
		}

		$watched_keys = array(
			'rtgodam_meta',
			'rtgodam_transcoded_url',
			'rtgodam_hls_transcoded_url',
			'rtgodam_media_video_thumbnail',
			'rtgodam_media_video_placeholder_thumbnail',
			'rtgodam_media_placeholder_thumbnails',
			'rtgodam_transcript_path',
			'rtgodam_transcript_deleted',
			'rtgodam_transcript_source',
		);

		if ( ! in_array( $meta_key, $watched_keys, true ) ) {
			return;
		}

		$this->invalidate_video_cache_for_post( $object_id );
	}

	/**
	 * Clear all cached render output for a given post/video ID.
	 *
	 * Only acts on attachment post types to avoid unnecessary cache work on
	 * unrelated post deletions/edits.
	 *
	 * @since 1.8.0
	 *
	 * @param int $post_id Post ID.
	 */
	public function invalidate_video_cache_for_post( $post_id ) {
		if ( 'attachment' !== get_post_type( $post_id ) ) { // godam-coverage-ignore -- invalidate_video_cache_for_post(): type-routing check (also reachable directly via edit_attachment/delete_attachment, which only ever fire for attachments); rtgodam_work_cache_index_clear() below only clears a private cache key, not attachment data.
			return;
		}

		rtgodam_work_cache_index_clear( $this->get_video_cache_index_key( $post_id ) );
	}

	/**
	 * Outputs custom css from video player settings tab input field.
	 */
	public function godam_output_admin_player_css() {
		$godam_settings = get_option( 'rtgodam-settings', array() );
		$custom_css     = $godam_settings['video_player']['custom_css'] ?? '';
		if ( ! empty( $custom_css ) ) {
			$safe_css = str_replace( "'", "\\'", $custom_css );
			echo '<style id="godam-player-inline-css">' . wp_kses( $safe_css, array() ) . '</style>';
		}
	}

	/**
	 * Register scripts and styles for the GoDAM player.
	 */
	public function register_scripts() {
		// Allow external stylesheets to be enqueued.
		do_action( 'godam_player_enqueue_styles' );

		$player_frontend_asset_path   = RTGODAM_PATH . 'assets/build/js/godam-player-frontend.min.asset.php';
		$godam_player_frontend_assets = file_exists( $player_frontend_asset_path )
			? include $player_frontend_asset_path
			: array(
				'dependencies' => array(),
				'version'      => RTGODAM_VERSION,
			);

		// Add WooCommerce Blocks data store as a dependency if WooCommerce is active.
		// This is required for the WooCommerce cart store (wc/store/cart) to be available.
		$dependencies = $godam_player_frontend_assets['dependencies'];
		$dependencies = apply_filters( 'godam_player_frontend_dependencies', $dependencies );

		// Register your scripts and styles here.
		wp_register_script(
			'godam-player-frontend-script',
			RTGODAM_URL . 'assets/build/js/godam-player-frontend.min.js',
			$dependencies,
			$godam_player_frontend_assets['version'],
			true
		);

		$player_analytics_path = RTGODAM_PATH . 'assets/build/js/godam-player-analytics.min.js';

		if ( file_exists( $player_analytics_path ) ) {
			wp_register_script(
				'godam-player-analytics-script',
				RTGODAM_URL . 'assets/build/js/godam-player-analytics.min.js',
				array( 'godam-player-frontend-script', 'wp-i18n' ),
				filemtime( $player_analytics_path ),
				true
			);
		}

		/**
		 * Likes, views and comments under a video. Enqueued only when an
		 * engagement bar renders (Video_Engagement::add_engagement_to_video()),
		 * so pages without one never load React or the WordPress data packages
		 * it depends on. Depends on the player loader for `godamData`.
		 */
		$engagement_asset_path = RTGODAM_PATH . 'assets/build/js/godam-player-engagement.min.asset.php';
		$engagement_assets     = file_exists( $engagement_asset_path )
			// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- RTGODAM_PATH plus a fixed build filename, checked to exist.
			? include $engagement_asset_path
			: array(
				'dependencies' => array(),
				'version'      => RTGODAM_VERSION,
			);

		wp_register_script(
			'godam-player-engagement-script',
			RTGODAM_URL . 'assets/build/js/godam-player-engagement.min.js',
			array_merge( $engagement_assets['dependencies'], array( 'godam-player-frontend-script' ) ),
			$engagement_assets['version'],
			true
		);

		self::register_player_styles();

		wp_register_style(
			'godam-player-minimal-skin',
			RTGODAM_URL . 'assets/build/css/minimal-skin.css',
			array(),
			filemtime( RTGODAM_PATH . 'assets/build/css/minimal-skin.css' )
		);

		wp_register_style(
			'godam-player-pills-skin',
			RTGODAM_URL . 'assets/build/css/pills-skin.css',
			array(),
			filemtime( RTGODAM_PATH . 'assets/build/css/pills-skin.css' )
		);

		wp_register_style(
			'godam-player-bubble-skin',
			RTGODAM_URL . 'assets/build/css/bubble-skin.css',
			array(),
			filemtime( RTGODAM_PATH . 'assets/build/css/bubble-skin.css' )
		);

		wp_register_style(
			'godam-player-classic-skin',
			RTGODAM_URL . 'assets/build/css/classic-skin.css',
			array(),
			filemtime( RTGODAM_PATH . 'assets/build/css/classic-skin.css' )
		);

		wp_localize_script(
			'godam-player-frontend-script',
			'godamData',
			array(
				'apiBase'                 => RTGODAM_API_BASE,
				// Used by lightbox element triggers to build the embed-page URL when
				// the requested video is not rendered on the page.
				'embedBaseUrl'            => home_url( '/' ),
				'hostPostId'              => get_the_ID() ? get_the_ID() : '',
				'currentLoggedInUserData' => rtgodam_get_current_user_data_for_page(),
				'loginUrl'                => apply_filters( 'rtgodam_site_login_url', wp_login_url() . '?redirect_to=' . rawurlencode( get_permalink() ) ),
				'registrationUrl'         => apply_filters( 'rtgodam_site_registration_url', wp_registration_url() . '&redirect_to=' . rawurlencode( get_permalink() ) ),
				'defaultAvatar'           => get_avatar_url( 0 ),
			)
		);
	}

	/**
	 * Note that the page has GoDAM content, other than a video player, which
	 * `godam-player-style` styles and which shows before any player starts.
	 *
	 * The player stylesheets then keep blocking the first render, so that
	 * content never shifts when the styles arrive.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public static function require_blocking_player_styles() {
		self::$styles_needed_at_first_paint = true;
	}

	/**
	 * Pass-through `render_block_*` filter that flags blocking player styles.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $block_content Rendered block markup.
	 * @return string The same markup.
	 */
	public function flag_styles_needed_at_first_paint( $block_content ) {
		self::require_blocking_player_styles();
		return $block_content;
	}

	/**
	 * Whether a stylesheet can load without blocking the first render.
	 *
	 * See {@see GoDAM_Player::defer_player_style_tag()} for when that is safe.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $handle Style handle.
	 * @param string $media  Media attribute.
	 * @return bool True to defer it.
	 */
	public static function should_defer_style( $handle, $media ) {
		if ( is_admin() || ! in_array( $handle, self::DEFERRABLE_STYLE_HANDLES, true ) ) {
			return false;
		}

		// A stylesheet for other media (e.g. print) is not render-blocking anyway.
		if ( $media && 'all' !== $media ) {
			return false;
		}

		$content_rendered = did_action( 'wp_footer' ) || ( wp_is_block_theme() && did_filter( 'render_block' ) );

		/**
		 * Filters whether the GoDAM player stylesheets load without blocking the first render.
		 *
		 * @since n.e.x.t
		 *
		 * @param bool   $defer  Whether to defer the stylesheet.
		 * @param string $handle Style handle.
		 */
		return (bool) apply_filters(
			'rtgodam_defer_player_styles',
			$content_rendered && ! self::$styles_needed_at_first_paint,
			$handle
		);
	}

	/**
	 * Load the player stylesheets without blocking the first render.
	 *
	 * The tag is printed as `media="print"`, which the browser downloads at low
	 * priority without blocking rendering, and switched to its real media once
	 * loaded. The player script also switches it before showing a player, in
	 * case a Content Security Policy blocks the inline `onload`. A `<noscript>`
	 * copy keeps the original tag for visitors without JavaScript.
	 *
	 * Only done when it cannot cause a layout shift:
	 * - the page content has already rendered (a block theme, or a stylesheet
	 *   printed late, in the footer), so we know what is on the page; and
	 * - nothing on the page other than video players uses these styles.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $tag    The `<link>` tag.
	 * @param string $handle Style handle.
	 * @param string $href   Stylesheet URL.
	 * @param string $media  Media attribute.
	 * @return string The tag.
	 */
	public function defer_player_style_tag( $tag, $handle, $href, $media ) {
		if ( false !== strpos( $tag, 'data-godam-deferred-style' ) || ! self::should_defer_style( $handle, $media ) ) {
			return $tag;
		}

		$processor = new \WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag( array( 'tag_name' => 'LINK' ) ) ) {
			return $tag;
		}

		$processor->set_attribute( 'media', 'print' );
		$processor->set_attribute( 'data-godam-deferred-style', 'all' );
		$processor->set_attribute( 'onload', "this.media='all'" );

		return $processor->get_updated_html() . '<noscript>' . trim( $tag ) . "</noscript>\n";
	}

	/**
	 * Start every player on the page as it loads, instead of as each one nears
	 * the viewport.
	 *
	 * For single-video pages (the embed page and the video preview page), whose
	 * scripts expect the player to start straight away. Hooked onto
	 * `wp_enqueue_scripts` after the player script is registered.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public static function start_players_eagerly() {
		wp_add_inline_script(
			'godam-player-frontend-script',
			'window.godamPlayerLoaderConfig = Object.assign( window.godamPlayerLoaderConfig || {}, { eager: true } );',
			'before'
		);
	}

	/**
	 * Load the player runtime on pages that only contain a lightbox trigger.
	 *
	 * A rendered player (block, shortcode, gallery, widget) enqueues the runtime
	 * itself. A trigger is markup only — a `data-godam-lightbox` element or an
	 * `<a href="#godam-video-{id}">` — so a page whose sole GoDAM content is a
	 * trigger would otherwise ship no JavaScript and the trigger would do nothing.
	 *
	 * Only singular views are sniffed, since that is where the content is cheaply
	 * available. Triggers placed in a theme template, a widget or a nav menu are
	 * invisible here; use the `rtgodam_enqueue_lightbox_runtime` filter for those.
	 *
	 * @return void
	 */
	public function maybe_enqueue_lightbox_runtime() {
		// Already on its way in — a player on the page did it.
		if ( wp_script_is( 'godam-player-frontend-script', 'enqueued' ) ) {
			return;
		}

		$godam_needs_runtime = false;

		if ( is_singular() ) {
			$godam_post = get_post(); // godam-coverage-ignore -- maybe_enqueue_lightbox_runtime(): bare get_post() resolves to the current singular post, not an attachment.

			if ( $godam_post instanceof \WP_Post ) {
				// Elementor keeps its layout in post meta rather than post_content.
				$godam_haystack = $godam_post->post_content . (string) get_post_meta( $godam_post->ID, '_elementor_data', true ); // godam-coverage-ignore -- maybe_enqueue_lightbox_runtime(): reads the current post's own '_elementor_data', not attachment data.

				$godam_needs_runtime = false !== strpos( $godam_haystack, 'data-godam-lightbox' )
					|| false !== strpos( $godam_haystack, '#godam-video-' );
			}
		}

		/**
		 * Filters whether to load the lightbox runtime on the current request.
		 *
		 * Use this when a trigger lives somewhere the content sniff cannot see, such
		 * as a theme template, a sidebar widget or a nav-menu item.
		 *
		 * @since 2.2.0
		 *
		 * @param bool $godam_needs_runtime Whether the runtime is needed.
		 */
		$godam_needs_runtime = apply_filters( 'rtgodam_enqueue_lightbox_runtime', $godam_needs_runtime );

		if ( ! $godam_needs_runtime ) {
			return;
		}

		wp_enqueue_script( 'godam-player-frontend-script' );
		wp_enqueue_style( 'godam-player-style' );
	}

	/**
	 * Enqueue what a player needs on the page: its scripts, its styles and the
	 * selected skin.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public static function enqueue_player_assets() {
		wp_enqueue_script( 'godam-player-frontend-script' );
		wp_enqueue_script( 'godam-player-analytics-script' );
		wp_enqueue_style( 'godam-player-style' );

		$godam_settings = get_option( 'rtgodam-settings', array() );
		$selected_skin  = isset( $godam_settings['video_player']['player_skin'] ) ? $godam_settings['video_player']['player_skin'] : '';
		$skins          = array(
			'Minimal' => 'godam-player-minimal-skin',
			'Pills'   => 'godam-player-pills-skin',
			'Bubble'  => 'godam-player-bubble-skin',
			'Classic' => 'godam-player-classic-skin',
		);

		if ( isset( $skins[ $selected_skin ] ) ) {
			wp_enqueue_style( $skins[ $selected_skin ] );
		}
	}

	/**
	 * Enqueue all player skin styles on the admin settings page.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public function godam_skin_styles_enqueue( $hook_suffix ) {

		if ( 'godam_page_rtgodam_settings' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'godam-player-style' );
		wp_enqueue_style( 'godam-player-minimal-skin' );
		wp_enqueue_style( 'godam-player-pills-skin' );
		wp_enqueue_style( 'godam-player-bubble-skin' );
		wp_enqueue_style( 'godam-player-classic-skin' );
	}

	/**
	 * Render the GoDAM player shortcode.
	 *
	 * HTML output is NOT cached here by design.  Caching the full rendered blob
	 * would suppress per-request side effects that the template performs on every
	 * call: enqueueing the player wrapper stylesheet, suppressing Gravity Forms autoscroll,
	 * conditionally initialising the IMA SDK for ad-enabled videos, and generating
	 * a unique per-render $godam_instance_id used in DOM IDs.
	 *
	 * Performance is instead improved at the data layer: the template bundles all
	 * expensive attachment meta calls (rtgodam_meta, transcoded URLs, thumbnails,
	 * etc.) into a single persistent cache entry (work_cache_godam_meta_{id}) that
	 * is invalidated precisely when the underlying meta changes.  This avoids the
	 * heavy DB work on warm requests while keeping HTML generation stateless and
	 * side-effect-safe on every render.
	 * 
	 * @since 1.8.0
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output of the player.
	 */
	public function render( $atts ) {
		$attributes = shortcode_atts(
			array(
				'id'                 => '',
				'autoplay'           => false,
				'controls'           => true,
				'loop'               => false,
				'muted'              => false,
				'hoverSelect'        => 'none',
				'hover_select'       => 'none', // WPBakery format (lowercase with underscore).
				'poster'             => '',
				'performanceMode'    => 'balanced',
				'performance_mode'   => 'balanced',
				'src'                => '',
				'sources'            => '',
				'transcoded_url'     => '',
				'hls_transcoded_url' => '',
				'aspectratio'        => 'responsive',
				'aspect_ratio'       => '', // WPBakery format (lowercase with underscore).
				'tracks'             => '',
				'caption'            => '',
				'engagements'        => false,
				'preview'            => false,
				'showShareButton'    => false,
				'show_share_button'  => false, // WPBakery format (lowercase with underscore).
				'showInLightbox'     => false,
				'show_in_lightbox'   => false, // WPBakery format (lowercase with underscore).
				'playerHeight'       => '',
				'player_height'      => '', // WPBakery format (lowercase with underscore).
				'show_transcription' => '', // WPBakery toggle → maps to showTranscription.
				'show_caption'       => '', // WPBakery toggle → maps to showCaption.
				'css'                => '',
				'godam_context'      => '',
				'block_source'       => '', // Analytics placement slug; overrides the godam_context-derived mapping (embed iframes).
				'host_post_id'       => 0, // Post ID of the page hosting an embed iframe, for analytics attribution.
				'outOfViewBehavior'  => '', // off|autoplay|pause|mute; empty inherits the global setting.
				'out_of_view'        => '', // Same, shortcode-friendly name, e.g. [godam_video id="1" out_of_view="mute"].
			),
			$atts,
			'godam_video'
		);

		// Handle boolean attributes passed as strings (do this before mapping).
		$boolean_attributes = array( 'autoplay', 'controls', 'loop', 'muted', 'preview', 'showShareButton', 'show_share_button', 'showInLightbox', 'show_in_lightbox' );
		foreach ( $boolean_attributes as $bool_attr ) {
			if ( isset( $attributes[ $bool_attr ] ) ) {
				$attributes[ $bool_attr ] = filter_var( $attributes[ $bool_attr ], FILTER_VALIDATE_BOOLEAN );
			}
		}

		// Normalize 'engagements' separately: the embed page passes 'show' as a truthy value,
		// which filter_var() would incorrectly map to false. Treat 'show' as true, then fall
		// back to standard boolean parsing for all other string representations.
		if ( isset( $attributes['engagements'] ) && is_string( $attributes['engagements'] ) ) {
			$attributes['engagements'] = 'show' === $attributes['engagements']
				? true
				: filter_var( $attributes['engagements'], FILTER_VALIDATE_BOOLEAN );
		}

		// `out_of_view` is the shortcode-friendly spelling of `outOfViewBehavior`.
		if ( '' !== $attributes['out_of_view'] && '' === $attributes['outOfViewBehavior'] ) {
			$attributes['outOfViewBehavior'] = $attributes['out_of_view'];
		}

		// Resolve the aspect ratio. WordPress lowercases shortcode attribute names, so
		// `aspectRatio="4:3"` arrives as `aspectratio`; map it to the camelCase key the
		// player template reads. An explicit `aspectratio` wins, then the WPBakery
		// `aspect_ratio`, then 'responsive', which lets the template reserve the
		// video's own ratio from its attachment metadata before the player loads.
		// With no ratio given and no metadata, the template keeps the 16:9 default
		// shortcodes have always used ($aspect_ratio_fallback).
		$aspect_ratio_fallback = '';
		if ( is_array( $atts ) && isset( $atts['aspectratio'] ) && '' !== $atts['aspectratio'] ) {
			$attributes['aspectRatio'] = $attributes['aspectratio'];
		} elseif ( '' !== $attributes['aspect_ratio'] ) {
			$attributes['aspectRatio'] = $attributes['aspect_ratio'];
		} else {
			$attributes['aspectRatio'] = 'responsive';
			$aspect_ratio_fallback     = '16:9';
		}
		if ( isset( $attributes['hover_select'] ) && '' !== $attributes['hover_select'] && ( ! isset( $attributes['hoverSelect'] ) || 'none' === $attributes['hoverSelect'] ) ) {
			$attributes['hoverSelect'] = $attributes['hover_select'];
		}
		if ( isset( $attributes['show_share_button'] ) && '' !== $attributes['show_share_button'] && ( ! isset( $attributes['showShareButton'] ) || false === $attributes['showShareButton'] ) ) {
			$attributes['showShareButton'] = $attributes['show_share_button'];
		}
		if ( isset( $attributes['show_in_lightbox'] ) && '' !== $attributes['show_in_lightbox'] && ( ! isset( $attributes['showInLightbox'] ) || false === $attributes['showInLightbox'] ) ) {
			$attributes['showInLightbox'] = $attributes['show_in_lightbox'];
		}
		if ( isset( $attributes['player_height'] ) && '' !== $attributes['player_height'] && ( ! isset( $attributes['playerHeight'] ) || '' === $attributes['playerHeight'] ) ) {
			$attributes['playerHeight'] = $attributes['player_height'];
		}
		$raw_has_performance_mode            = is_array( $atts ) && array_key_exists( 'performance_mode', $atts );
		$raw_has_performance_mode_camel_case = is_array( $atts ) && array_key_exists( 'performanceMode', $atts );
		if ( $raw_has_performance_mode && ! $raw_has_performance_mode_camel_case && isset( $attributes['performance_mode'] ) && '' !== $attributes['performance_mode'] ) {
			$attributes['performanceMode'] = $attributes['performance_mode'];
		}

		// Map the WPBakery caption/transcription toggles to the block's camelCase
		// attributes, but only when explicitly provided with a non-empty value.
		// A bare/empty flag (e.g. [godam_video show_transcription=""]) must NOT be
		// read as `false` — leaving the attribute unset preserves the template's
		// own defaults (showTranscription on; showCaption derived from the
		// attachment). '0'/'false' are still honoured as an explicit "off".
		if ( is_array( $atts ) && isset( $atts['show_transcription'] ) && '' !== $atts['show_transcription'] ) {
			$attributes['showTranscription'] = filter_var( $atts['show_transcription'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( is_array( $atts ) && isset( $atts['show_caption'] ) && '' !== $atts['show_caption'] ) {
			$attributes['showCaption'] = filter_var( $atts['show_caption'], FILTER_VALIDATE_BOOLEAN );
		}

		// Get WPBakery Design Options CSS class if available.
		$attributes['css_class'] = '';
		if ( ! empty( $attributes['css'] ) && function_exists( 'vc_shortcode_custom_css_class' ) ) {
			$attributes['css_class'] = vc_shortcode_custom_css_class( $attributes['css'], ' ' );
		}

		// If autoplay is true, muted must be true for most browsers to allow autoplay.
		// Skipped for "Show in lightbox", which suppresses inline autoplay (see the
		// template): forcing a mute there would carry into the lightbox and play the
		// video silently, which is not what the author asked for.
		if ( $attributes['autoplay'] && empty( $attributes['showInLightbox'] ) ) {
			$attributes['muted'] = true;
		}

		// Decode custom placeholders back to square brackets if sources contain them.
		if ( ! empty( $attributes['sources'] ) && is_string( $attributes['sources'] ) ) {
			// Convert custom placeholders back to square brackets.
			$attributes['sources'] = str_replace( array( '__rtgob__', '__rtgcb__' ), array( '[', ']' ), $attributes['sources'] );
		}

		// Decode tracks if it's a JSON string.
		if ( ! empty( $attributes['tracks'] ) && is_string( $attributes['tracks'] ) ) {
			$attributes['tracks'] = str_replace( array( '__rtgob__', '__rtgcb__' ), array( '[', ']' ), $attributes['tracks'] );
		}

		$is_shortcode = true; // Do not remove this line, this variable is being used in godam-player template.

		self::enqueue_player_assets();

		ob_start();
		require RTGODAM_PATH . 'inc/templates/godam-player.php';
		return ob_get_clean();
	}
}
