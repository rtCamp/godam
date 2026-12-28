<?php
/**
 * Assets class.
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;
use WP_REST_Request;
use RTGODAM\Inc\Layers\Layer_Type_Registry;

/**
 * Class Assets
 */
class Pages {
	use Singleton;

	/**
	 * Hardcoded Slugs
	 *
	 * @var string
	 */
	private $menu_slug = 'rtgodam';

	/**
	 * Slug for the media editor page.
	 *
	 * Renamed from `rtgodam_video_editor` to `rtgodam_media_editor` (the editor is
	 * multi-media). A redirect from the old slug is registered in
	 * `redirect_legacy_video_editor_slug()` so existing bookmarks keep working.
	 *
	 * @var string
	 */
	private $video_editor_slug = 'rtgodam_media_editor';

	/**
	 * The previous admin slug, kept only to redirect old links to the new one.
	 *
	 * @var string
	 */
	private $legacy_video_editor_slug = 'rtgodam_video_editor';

	/**
	 * Slug for the analytics page.
	 *
	 * @var string
	 */
	private $analytics_slug = 'rtgodam_analytics';

	/**
	 * Slug for the help page.
	 *
	 * @var string
	 */
	private $help_slug = 'rtgodam_help';

	/**
	 * Slug for dashboard page
	 *
	 * @var string
	 */
	private $settings_slug = 'rtgodam_settings';

	/**
	 * Slug for tools page
	 *
	 * @var string
	 */
	private $tools_slug = 'rtgodam_tools';

	/**
	 * Slug for the what's new page.
	 *
	 * @var string
	 */
	private $whats_new_slug = 'rtgodam_whats_new';

	/**
	 * Menu pag ID.
	 *
	 * @var string
	 */
	private $menu_page_id = 'toplevel_page_rtgodam';

	/**
	 * Media editor page ID (WordPress derives this from the slug).
	 *
	 * @var string
	 */
	private $video_editor_page_id = 'godam_page_rtgodam_media_editor';

	/**
	 * Analytics page ID.
	 *
	 * @var string
	 */
	private $analytics_page_id = 'godam_page_rtgodam_analytics';

	/**
	 * Help page ID.
	 *
	 * @var string
	 */
	private $help_page_id = 'godam_page_rtgodam_help';

	/**
	 * Dashboard ID.
	 *
	 * @var string
	 */
	private $settings_page_id = 'godam_page_rtgodam_settings';

	/**
	 * Tools page ID.
	 *
	 * @var string
	 */
	private $tools_page_id = 'godam_page_rtgodam_tools';

	/**
	 * Whats new page ID.
	 *
	 * @var string
	 */
	private $whats_new_page_id = 'godam_page_rtgodam_whats_new';

	/**
	 * Construct method.
	 */
	protected function __construct() {
		$this->setup_hooks();
	}

	/**
	 * To setup action/filter.
	 *
	 * @return void
	 */
	protected function setup_hooks() {
		/**
		 * Action
		 */
		add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
		// Priority 5: register the shared-components bundle before add-ons
		// (default priority 10) enqueue scripts that depend on it.
		add_action( 'admin_enqueue_scripts', array( $this, 'register_shared_components' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_media_library_tour' ) );
		add_action( 'admin_head', array( $this, 'handle_admin_head' ) );
		add_filter( 'admin_body_class', array( $this, 'fold_admin_menu_in_media_editor' ) );
		// The old slug is no longer a registered menu page, so WordPress' menu
		// check (wp-admin/includes/menu.php) wp_die()s before `admin_init` fires.
		// Up to WP 7.1 that is the access check, which fires `admin_page_access_denied`.
		// WP 7.2 checks first whether the page exists and fires `wp_admin_page_not_found`
		// (then a 404) instead, so hook both to redirect on every version.
		add_action( 'wp_admin_page_not_found', array( $this, 'redirect_legacy_video_editor_slug' ) );
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_video_editor_slug' ) );

		// "What's New" page related actions.
		add_action( 'current_screen', array( $this, 'redirect_to_whats_new' ) );
		add_action( 'admin_menu', array( $this, 'remove_whats_new_page' ) );

		// Remove anti-spam field during shortcode render for WPForms in Video Editor Page.
		// @see https://github.com/rtCamp/godam/issues/597 issue link.
		add_filter( 'rest_pre_dispatch', array( $this, 'save_current_rest_api_request' ), 10, 3 );
		add_filter( 'wpforms_frontend_form_data', array( $this, 'remove_antispam_setting_from_wpforms' ), 10 );
	}

	/**
	 * To add admin pages.
	 *
	 * @return void
	 */
	public function add_admin_pages() {
		global $admin_page_hooks;

		/**
		 * If the user do not have capability to publish posts, bail out.
		 * That means the users is contributor or below, we don't show the menu.
		 */
		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		add_menu_page(
			__( 'GoDAM', 'godam' ),
			__( 'GoDAM', 'godam' ),
			'edit_pages',
			$this->menu_slug,
			array( $this, 'render_dashboard_page' ),
			'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTYiIGhlaWdodD0iMTYiIHZpZXdCb3g9IjAgMCAxNiAxNiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHBhdGggZD0iTTcuNzY3MDEgMy42MDcwN0M3LjcxODY3IDMuNTUyNzMgNy42Mzk2NiAzLjUzOTA1IDcuNTcxNDIgMy41NzM5TDEuNjU2ODIgNi43MTc2OEMxLjMxNSA2LjkwMTExIDEuMDQ4NzMgNy4yMTA0NSAxLjAwNjY4IDcuNTczMDFDMC45NTc1MjkgOC4wMTI1NyAxLjE4MjM2IDguNDE3ODQgMS41ODc1NSA4LjYzNDI1TDIuNTgzMTYgOS4xNjZDMi42MTAxOCA5LjE4MDQzIDIuNjQwNjQgOS4xNzI5MyAyLjY2MTc3IDkuMTU1N0w3Ljc2ODYzIDMuNzkzMzFDNy44MTgxOSAzLjczODk3IDcuODE5MjEgMy42NjM0NiA3Ljc3NDczIDMuNjExMTlMNy43NjcwMSAzLjYwNzA3WiIgZmlsbD0iI0ZGRkNFRiIvPgo8cGF0aCBkPSJNMTQuODAwNyAyLjQxNTY0QzE0LjgwMjkgMS44NzAyMiAxNC40Njk4IDEuNDQwNCAxNC4wMTMzIDEuMjE1NTZDMTMuNTc0NiAwLjk2MjIzNSAxMy4wMDQ3IDAuOTA5NzcgMTIuNDk1MyAxLjE3OTU3TDEwLjMxNDUgMi4zMzkxN0MxMC4wNTc2IDIuNDc3NjMgOS44NDg0MiAyLjY3OTYxIDkuNzEyNTQgMi45MjA3NUw1LjMyNTI1IDEwLjM1NDhDNS4yNTI1NCAxMC40ODcxIDUuMzAxOSAxMC42NDY2IDUuNDQwODIgMTAuNzIwOEw5LjM0OTk0IDEyLjgwODZDOS40ODg4NiAxMi44ODI4IDkuNjYzMzMgMTIuODQyOSA5Ljc1MTQ4IDEyLjcxODlMMTQuNTU1NSA1LjUwNzM2QzE0LjcxNDYgNS4yNzg1OSAxNC44MDAzIDUuMDEwNjYgMTQuODAyNSA0LjczNjE3TDE0LjgwNjggMi40MTQxNEwxNC44MDA3IDIuNDE1NjRaIiBmaWxsPSIjRkZGQ0VGIi8+CjxwYXRoIGQ9Ik0xNC45OTM0IDEzLjg0MDdMMTQuOTk5OSA3LjU0MTQxQzE1LjAwMjYgNy40NzE1MyAxNC45NDY1IDcuNDEzMDcgMTQuODcxMyA3LjQwMTQ1QzE0Ljc5NjIgNy4zODk4MyAxNC43MjU3IDcuNDI4MjQgMTQuNzAzMiA3LjQ5NzAxTDEyLjIwNSAxNC4yNTI3QzEyLjE5MzIgMTQuMjc5NiAxMi4yMDc0IDE0LjMwNjIgMTIuMjM0NCAxNC4zMjA3TDEzLjIzIDE0Ljg1MjRDMTMuNjM1MiAxNS4wNjg4IDE0LjEyODEgMTUuMDQ2OSAxNC41MTY5IDE0Ljc4ODdDMTQuODM2OCAxNC41NzQ2IDE0Ljk5ODkgMTQuMjA5NiAxNC45OTcyIDEzLjg0MjdMMTQuOTkzNCAxMy44NDA3WiIgZmlsbD0iI0ZGRkNFRiIvPgo8L3N2Zz4K',
			11
		);

		// FIX: Force the admin page hook to use the untranslated slug.
		// This prevents screen ID changes when menu title is translated.
		$admin_page_hooks[ $this->menu_slug ] = 'godam'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		add_submenu_page(
			$this->menu_slug,
			__( 'Dashboard', 'godam' ),
			__( 'Dashboard', 'godam' ),
			'edit_pages', // Dashboard is accessible to editors and above.
			$this->menu_slug,
			array( $this, 'render_dashboard_page' ),
			1
		);

		add_submenu_page(
			$this->menu_slug,
			__( 'Media Editor', 'godam' ),
			__( 'Media Editor', 'godam' ),
			'upload_files', // Media Editor is accessible to authors and above.
			$this->video_editor_slug,
			array( $this, 'render_video_editor_page' ),
			3
		);

		add_submenu_page(
			$this->menu_slug,
			__( 'Analytics', 'godam' ),
			__( 'Analytics', 'godam' ),
			'upload_files', // Analytics is accessible to authors and above.
			$this->analytics_slug,
			array( $this, 'render_analytics_page' ),
			2
		);

		// Only add Tools submenu if a valid API key is set.
		if ( rtgodam_is_api_key_valid() ) {
			add_submenu_page(
				$this->menu_slug,
				__( 'Tools', 'godam' ),
				__( 'Tools', 'godam' ),
				'edit_pages', // Tools is accessible to editors and above.
				$this->tools_slug,
				array( $this, 'render_tools_page' ),
				5
			);
		}

		add_submenu_page(
			$this->menu_slug,
			__( 'Settings', 'godam' ),
			__( 'Settings', 'godam' ),
			'manage_options', // Settings is accessible to admins and above.
			$this->settings_slug,
			array( $this, 'render_godam_page' ),
			6
		);

		add_submenu_page(
			$this->menu_slug,
			__( 'Help', 'godam' ),
			__( 'Help', 'godam' ),
			'edit_posts',
			$this->help_slug,
			array( $this, 'render_help_page' ),
			7
		);

		// GoDAM 2.0 onboarding has no menu item — it overlays the Dashboard when
		// the site isn't connected (see render_dashboard_page()).

		// Only add "What's New" submenu page if we are on a GoDAM menu.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && false !== strpos( sanitize_key( $_GET['page'] ), $this->menu_slug ) ) {
			add_submenu_page(
				$this->menu_slug,
				__( 'What\'s New', 'godam' ),
				__( 'What\'s New', 'godam' ),
				'edit_posts',
				$this->whats_new_slug,
				array( $this, 'render_whats_new_page' ),
				8
			);
		}
	}

	/**
	 * Redirect the old Video Editor admin URL to the renamed Media Editor page.
	 *
	 * The admin slug changed from `rtgodam_video_editor` to `rtgodam_media_editor`,
	 * so existing bookmarks / deep links (media-library "Edit" buttons, block
	 * inspectors, analytics) would otherwise 404. Preserve `id` and `tab`. The URL
	 * fragment (`#layer=`) is not sent to the server, but browsers re-apply it
	 * across the redirect, so analytics deep links keep working.
	 *
	 * @return void
	 */
	public function redirect_legacy_video_editor_slug() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing of a GET page request; no state change.
		if ( ! isset( $_GET['page'] ) || sanitize_key( wp_unslash( $_GET['page'] ) ) !== $this->legacy_video_editor_slug ) {
			return;
		}

		$args = array( 'page' => $this->video_editor_slug );

		if ( isset( $_GET['id'] ) ) {
			// id may be numeric or a GoDAM Central slug — keep it as a text field.
			$args['id'] = sanitize_text_field( wp_unslash( $_GET['id'] ) );
		}

		if ( isset( $_GET['tab'] ) ) {
			$args['tab'] = sanitize_key( wp_unslash( $_GET['tab'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle admin head to remove admin notices.
	 *
	 * @return void
	 */
	public function handle_admin_head() {
		// Get the current screen object.
		$screen = get_current_screen();

		// Check if this is your custom admin page.
		if ( $screen && in_array( $screen->id, array( $this->menu_page_id, $this->video_editor_page_id, $this->analytics_page_id, $this->help_page_id, $this->settings_page_id, $this->tools_page_id, $this->whats_new_page_id ), true ) ) {
			// Remove admin notices.
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );

			// Remove "Thank you for creating with WordPress" text.
			add_filter( 'admin_footer_text', '__return_empty_string' );

			// Remove the WordPress version number.
			add_filter( 'update_footer', '__return_empty_string', 11 );
		}
	}

	/**
	 * Fold the admin menu when the Media Editor opens with a file.
	 *
	 * The editor also folds it from React, but that runs after the page has painted, so the
	 * menu showed at full width and then collapsed.
	 *
	 * @since 2.5.0
	 *
	 * @param string $classes Space-separated admin body classes.
	 *
	 * @return string
	 */
	public function fold_admin_menu_in_media_editor( $classes ) {
		$screen = get_current_screen();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which file the page opens.
		if ( $screen && $this->video_editor_page_id === $screen->id && ! empty( $_GET['id'] ) ) {
			$classes .= ' folded';
		}

		return $classes;
	}

	/**
	 * To render the tools page.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function render_tools_page() {
		?>
		<div class="godam-admin-root">
			<div id="root-godam-tools"></div>
		</div>
		<?php
	}

	/**
	 * To render the help page.
	 *
	 * @return void
	 */
	public function render_help_page() {
		?>
		<div class="godam-admin-root">
			<div id="root-video-help"></div>
		</div>
		<?php
	}

	/**
	 * To render the godam page.
	 *
	 * @return void
	 */
	public function render_godam_page() {
		?>
		<div class="godam-admin-root">
			<div id="root-godam-settings">
				<div class="wrap flex min-h-[80vh] gap-4 my-4">
					<!-- Sidebar Skeleton -->
					<div class="max-w-[220px] w-full rounded-lg bg-white shadow-md border border-gray-200">
						<nav class="loading-skeleton flex flex-col gap-4 p-4">
							<!-- Sidebar Tabs -->
							<div class="skeleton-container skeleton-container-short">
								<div class="skeleton-header w-3/4"></div>
							</div>
							<div class="skeleton-container skeleton-container-short">
								<div class="skeleton-header w-3/4"></div>
							</div>
							<div class="skeleton-container skeleton-container-short">
								<div class="skeleton-header w-3/4"></div>
							</div>
						</nav>
					</div>

					<!-- Main Content Skeleton -->
					<div id="main-content" class="w-full p-5 bg-white rounded-lg border">
						<!-- General Settings Form Skeleton -->
						<div class="loading-skeleton flex flex-col gap-4">
							<!-- Title -->
							<div class="skeleton-container skeleton-container-short">
								<div class="skeleton-header w-1/2"></div>
							</div>

							<!-- Input Field Skeleton -->
							<div class="skeleton-container">
								<div class="skeleton-line w-3/4"></div>
								<div class="skeleton-line short w-1/2"></div>
							</div>

							<!-- Buttons Skeleton -->
							<div class="flex gap-2">
								<div class="skeleton-button w-32 h-10"></div>
								<div class="skeleton-button w-40 h-10"></div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * To render the video-editor page.
	 *
	 * @return void
	 */
	public function render_video_editor_page() {
		// Check if user can edit media with given id.
		$attachment_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$can_edit = true;

		if ( $attachment_id ) {
			/**
			 * Fires before this attachment-specific capability check, so
			 * integrations that centralize media on another site can switch
			 * context first.
			 *
			 * @since 2.2.0
			 */
			do_action( 'rtgodam_before_attachment_lookup' );
			$can_edit = current_user_can( 'edit_post', $attachment_id );
			do_action( 'rtgodam_after_attachment_lookup' );
		}

		if ( ! $can_edit ) {
			?>
			<p class="godam-page-error"><?php echo esc_html( __( 'Sorry, you are not allowed to edit this item.', 'godam' ) ); ?></p>
			<?php
			return;
		}

		?>
		<div class="godam-admin-root godam-video-editor-page">
			<div id="root-video-editor">
				<div class="progress-bar-wrapper">
					<div class="progress-bar-container">
						<div class="progress-bar">
							<div class="progress-bar-inner"></div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * To render the dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard_page() {
		$is_premium_user = rtgodam_is_api_key_valid();
		?>
		<div class="godam-admin-root">
			<div id="root-video-dashboard" class="<?php echo $is_premium_user ? '' : 'free-user'; ?>"></div>
		</div>
		<?php
		// When the site isn't connected, overlay the 2.0 onboarding modal on the
		// (empty-state) dashboard that renders behind it.
		if ( $this->should_overlay_onboarding() ) {
			echo '<div id="root-godam-onboarding"></div>';
		}
	}

	/**
	 * To render the analytics page.
	 *
	 * @return void
	 */
	public function render_analytics_page() {
		$is_premium_user = rtgodam_is_api_key_valid();
		?>
		<div class="godam-admin-root">
			<div id="root-video-analytics" class="<?php echo $is_premium_user ? '' : 'free-user'; ?>"></div>
		</div>
		<?php
		// When the site isn't connected, overlay the onboarding modal here too —
		// the analytics view sits behind it (same gate as the dashboard).
		if ( $this->should_overlay_onboarding() ) {
			echo '<div id="root-godam-onboarding"></div>';
		}
	}

	/**
	 * To render the what's new page.
	 *
	 * @return void
	 */
	public function render_whats_new_page() {
		?>
		<div id="root-whats-new"></div>
		<?php
	}

	/**
	 * Whether to overlay the onboarding modal on the current GoDAM screen.
	 *
	 * True when the site isn't connected and the user can manage options
	 * (matching the onboarding REST routes' capability).
	 *
	 * @return bool
	 */
	private function should_overlay_onboarding() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$status = \RTGODAM\Inc\Helpers\Connection::get_status();

		// No key: the connect screens.
		if ( \RTGODAM\Inc\Enums\Connection_Status::NONE === $status ) {
			return true;
		}

		// A lapsed plan: the renewal screen, not signup. Only once the key stops working:
		// a cancelled subscription on a still-active licence keeps Pro features on, so it gets
		// a renewal notice instead of a screen over the dashboard. While Central can't be
		// reached the site keeps working, so nothing covers the page.
		return \RTGODAM\Inc\Enums\Connection_Status::EXPIRED === $status && ! rtgodam_is_api_key_valid();
	}

	/**
	 * Register the shared GoDAM admin components bundle.
	 *
	 * Exposes `window.GoDAM` (e.g. `window.GoDAM.DateRangePicker`) so separate
	 * plugins — currently godam-for-woo's Reel Pop analytics — can reuse GoDAM
	 * admin components without duplicating the source. Registered (not enqueued)
	 * on every admin page at an early priority so add-ons can list
	 * `godam-shared-components` as a script dependency; GoDAM's own bundles
	 * import the components directly and so do not need it enqueued.
	 *
	 * @return void
	 */
	public function register_shared_components() {
		$asset = RTGODAM_PATH . 'assets/build/pages/shared-components.min.js';

		if ( ! file_exists( $asset ) ) {
			return;
		}

		wp_register_script(
			'godam-shared-components',
			RTGODAM_URL . 'assets/build/pages/shared-components.min.js',
			array( 'wp-element', 'wp-components', 'wp-i18n' ),
			filemtime( $asset ),
			true
		);
	}

	/**
	 * To enqueue scripts and styles in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		$screen = get_current_screen();

		if ( $screen && in_array( $screen->id, array( $this->menu_page_id, $this->video_editor_page_id, $this->analytics_page_id, $this->settings_page_id, $this->help_page_id, $this->tools_page_id, $this->whats_new_page_id ), true ) ) {

			wp_register_script(
				'rtgodam-page-style',
				RTGODAM_URL . 'assets/build/pages/page-css.min.js',
				array( 'wp-components' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/page-css.min.js' ),
				true
			);

			wp_enqueue_script( 'rtgodam-page-style' );
			wp_enqueue_media();

			wp_register_style(
				'easydam-media-library',
				RTGODAM_URL . 'assets/build/css/media-library.css',
				array(),
				filemtime( RTGODAM_PATH . 'assets/build/css/media-library.css' )
			);

			wp_enqueue_style( 'easydam-media-library' );

		}
		// GoDAM 2.0 onboarding SPA — overlays the Dashboard + Analytics when not connected.
		if ( $screen && in_array( $screen->id, array( $this->menu_page_id, $this->analytics_page_id ), true ) && $this->should_overlay_onboarding() ) {
			$onboarding_asset = RTGODAM_PATH . 'assets/build/pages/onboarding.min.js';

			wp_register_script(
				'godam-page-script-onboarding',
				RTGODAM_URL . 'assets/build/pages/onboarding.min.js',
				array( 'wp-element', 'wp-i18n', 'wp-components', 'wp-api-fetch' ),
				file_exists( $onboarding_asset ) ? filemtime( $onboarding_asset ) : RTGODAM_VERSION,
				true
			);

			wp_set_script_translations( 'godam-page-script-onboarding', 'godam' );
			wp_enqueue_script( 'godam-page-script-onboarding' );

			$current_user = wp_get_current_user();

			// Origin of the GoDAM app host — the SPA pins the Google popup's
			// postMessage to this origin before trusting the handoff code.
			$api_parts  = wp_parse_url( defined( 'RTGODAM_API_BASE' ) ? RTGODAM_API_BASE : '' );
			$app_origin = ( ! empty( $api_parts['scheme'] ) && ! empty( $api_parts['host'] ) )
				? $api_parts['scheme'] . '://' . $api_parts['host'] . ( empty( $api_parts['port'] ) ? '' : ':' . $api_parts['port'] )
				: '';

			wp_localize_script(
				'godam-page-script-onboarding',
				'godamOnboarding',
				array(
					'restUrl'          => esc_url_raw( rest_url() ),
					'nonce'            => wp_create_nonce( 'wp_rest' ),
					'siteUrl'          => home_url(),
					'adminUrl'         => admin_url(),
					'dashboardUrl'     => admin_url( 'admin.php?page=' . $this->menu_slug ),
					'isConnected'      => rtgodam_is_api_key_valid(),
					// `expired` opens the renewal screen instead of the connect screens.
					'connectionStatus' => \RTGODAM\Inc\Helpers\Connection::get_status(),
					'renewalUrl'       => \RTGODAM\Inc\Helpers\Connection::get_renewal_url(),
					'displayName'      => $current_user->display_name,
					'appOrigin'        => $app_origin,
					'isE2E'            => ( defined( 'GODAM_E2E' ) && GODAM_E2E ),
					// O9: WooCommerce active → the entry screen shows the Woo signup variant.
					'isWoo'            => class_exists( 'WooCommerce' ),
				)
			);

			wp_localize_script(
				'godam-page-script-onboarding',
				'posthogConfig',
				$this->get_posthog_config()
			);
		}

		// Check if this is your custom admin page.
		if ( $screen && $this->video_editor_page_id === $screen->id ) {
			$this->register_layer_api_script();

			wp_register_script(
				'transcoder-page-script-video-editor',
				RTGODAM_URL . 'assets/build/pages/video-editor.min.js',
				// `@wordpress/dataviews` (used by the videos list view) is bundled
				// but depends on the WP-provided builds of these packages being
				// present. `wp-private-apis` in particular must load so the
				// bundled DataViews can unlock `@wordpress/components` private APIs.
				// `godam-layers` is the layer type registry the editor reads.
				array( 'wp-element', 'wp-components', 'wp-primitives', 'wp-api-fetch', 'wp-data', 'wp-notices', 'wp-private-apis', 'wp-i18n', 'godam-layers' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/video-editor.min.js' ),
				true
			);

			// Whether each form provider can run here, from the Layer API registry
			// (each provider's `is_available`). The `*Active` flags in `videoData`
			// below are kept for code that still reads them.
			$layer_registry       = Layer_Type_Registry::get_instance();
			$layer_editor_config  = $layer_registry->get_editor_settings();
			$form_provider_active = function ( $name ) use ( $layer_editor_config ) {
				$form = $layer_editor_config['layerAvailability']->form ?? null;
				return ! empty( $form['variations']->$name );
			};

			$is_gf_active            = $form_provider_active( 'gravity' );
			$is_cf7_active           = $form_provider_active( 'cf7' );
			$is_wpforms_active       = $form_provider_active( 'wpforms' );
			$is_jetpack_active       = $form_provider_active( 'jetpack' );
			$is_sure_form_active     = $form_provider_active( 'sureforms' );
			$is_forminator_active    = $form_provider_active( 'forminator' );
			$is_fluent_forms_active  = $form_provider_active( 'fluentforms' );
			$is_met_form_active      = $form_provider_active( 'metform' );
			$is_everest_forms_active = $form_provider_active( 'everestforms' );
			$is_ninja_forms_active   = $form_provider_active( 'ninjaforms' );

			// Pass dynamic data to React using wp_localize_script.
			wp_localize_script(
				'transcoder-page-script-video-editor',
				'videoData',
				array(
					'nonce'               => wp_create_nonce( 'wp_rest' ),   // WordPress nonce for API requests.
					'currentUserId'       => get_current_user_id(),          // Current user ID.
					'currentUserRoles'    => wp_get_current_user()->roles,   // Current user roles.
					'validApiKey'         => rtgodam_is_api_key_valid(),
					'productGuideState'   => \RTGODAM\Inc\REST_API\Onboarding::get_product_guide_state(),
					'adminUrl'            => admin_url(),
					'godamBaseUrl'        => RTGODAM_IO_API_BASE,
					'gfActive'            => $is_gf_active,
					'cf7Active'           => $is_cf7_active,
					'wpformsActive'       => $is_wpforms_active,
					'jetpackActive'       => $is_jetpack_active,
					'sureformsActive'     => $is_sure_form_active,
					'forminatorActive'    => $is_forminator_active,
					'fluentformsActive'   => $is_fluent_forms_active,
					'everestFormsActive'  => $is_everest_forms_active,
					'ninjaFormsActive'    => $is_ninja_forms_active,
					'metformActive'       => $is_met_form_active,
					// Marketo is a SaaS (no plugin): "active" means enabled and
					// connected on GoDAM Central.
					'marketoActive'       => \RTGODAM\Inc\Marketo::is_configured(),
					// Account details for the in-editor Marketo form preview, read from
					// the GoDAM Central connection. `instanceHost` is the normalized
					// forms2 base URL (the account's forms host or mktoweb domain).
					// These account IDs are not secret — the frontend embed exposes
					// them too.
					'marketoConfig'       => array(
						'instanceHost' => \RTGODAM\Inc\Marketo::get_instance_host(),
						'munchkinId'   => \RTGODAM\Inc\Marketo::get_munchkin_id(),
					),
					// HubSpot form layer. "Active" means enabled and the admin's
					// chosen source (GoDAM Central or the HubSpot/leadin plugin) is
					// actually connected. Portal ID + region drive the in-editor live
					// preview and come from whichever source is active; they are not
					// secret (the frontend embed exposes them too). `hubspotSource`
					// lets the editor tailor its copy (central / leadin / empty).
					'hubspotActive'       => \RTGODAM\Inc\Hubspot::is_configured(),
					'hubspotEnabled'      => \RTGODAM\Inc\Hubspot::is_enabled(),
					'hubspotPortalId'     => \RTGODAM\Inc\Hubspot::get_effective_portal_id(),
					'hubspotHublet'       => \RTGODAM\Inc\Hubspot::get_effective_region(),
					// Active source is '' when nothing is connected; the chosen source
					// (what the admin picked) is what the editor copy needs to tell them
					// how to connect.
					'hubspotSource'       => \RTGODAM\Inc\Hubspot::get_active_source(),
					'hubspotChosenSource' => \RTGODAM\Inc\Hubspot::get_chosen_source(),
					// O9: Woo empty-state copy on the connected Video Editor.
					'wooActive'           => class_exists( 'WooCommerce' ),
					// Woo product-guide entry: only when GoDAM-for-Woo ships the
					// Shoppable Video tour (capability gate, not just plugin-active),
					// so the Woo card never leads to a missing block or dead-end page.
					'wooGuideActive'      => \RTGODAM\Inc\REST_API\Onboarding::is_woo_guide_available(),
				)
			);

			wp_localize_script(
				'transcoder-page-script-video-editor',
				'posthogConfig',
				$this->get_posthog_config()
			);

			// Enqueue Gravity Forms styles if the plugin is active.
			if ( $is_gf_active ) {
				$this->enqueue_gravity_forms_styles();
			}

			// Enqueue Jetpack Forms styles if the plugin is active.
			if ( $is_jetpack_active ) {
				$this->enqueue_jetpack_forms_styles();
			}

			// Enqueue Sure Forms style if the plugin is active.
			if ( $is_sure_form_active ) {
				$this->enqueue_sureforms_styles();
			}

			// Enqueue Forminator Forms styles if the plugin is active.
			if ( $is_forminator_active ) {
				$this->enqueue_forminator_forms_styles();
			}

			// Enqueue Fluent Forms styles if the plugin is active.
			if ( $is_fluent_forms_active ) {
				$this->enqueue_fluent_forms_styles();
			}

			// Enqueue Everest Forms styles if the plugin is active.
			if ( $is_everest_forms_active ) {
				$this->enqueue_everest_forms_styles();
			}

			$rtgodam_user_data = rtgodam_get_user_data( true );

			wp_localize_script(
				'transcoder-page-script-video-editor',
				'userData',
				$rtgodam_user_data
			);

			// Localize easydamMediaLibrary data for the video editor.
			// Resolve through the helper so the code-level constant/filter override applies here too,
			// keeping this global consistent on the video-editor page.
			$enable_folder_organization = rtgodam_is_media_library_ui_enabled();
			$current_user_id            = get_current_user_id();

			$easydam_media_library_data = array(
				'ajaxUrl'                  => admin_url( 'admin-ajax.php' ),
				'nonce'                    => wp_create_nonce( 'easydam_media_library' ),
				'godamToolsNonce'          => wp_create_nonce( 'rtgodam_tools' ),
				'enableFolderOrganization' => $enable_folder_organization,
				'isPollPluginActive'       => is_plugin_active( 'wp-polls/wp-polls.php' ),
				'page'                     => $screen ? $screen->id : '',
				'userId'                   => $current_user_id,
				'canEditOthersMedia'       => current_user_can( 'edit_others_posts' ),
				'canManageOptions'         => current_user_can( 'manage_options' ),
				'canEditPages'             => current_user_can( 'edit_pages' ),
			);

			/**
			 * Filters the easydamMediaLibrary localized data on the video editor page.
			 * Add-ons can use this to provide additional data (e.g., WooCommerce status).
			 *
			 * @since 1.8.0
			 *
			 * @param array $easydam_media_library_data The data array.
			 */
			$easydam_media_library_data = apply_filters( 'godam_easydam_media_library_data', $easydam_media_library_data );

			wp_localize_script(
				'transcoder-page-script-video-editor',
				'easydamMediaLibrary',
				$easydam_media_library_data
			);

			// Localize video editor layer options and components via PHP filters.
			// Deprecated (#2296): add-ons register layer types with godam_register_layer_type().
			$layer_options    = apply_filters_deprecated( 'godam_video_editor_layer_options', array( array() ), Layer_Type_Registry::HOOKS_DEPRECATED_SINCE, 'godam_register_layer_type()' );
			$layer_components = apply_filters_deprecated( 'godam_video_editor_layer_components', array( array() ), Layer_Type_Registry::HOOKS_DEPRECATED_SINCE, 'godam_register_layer_type() with an editorScript' );

			wp_localize_script(
				'transcoder-page-script-video-editor',
				'godamVideoEditorConfig',
				array(
					'layerOptions'      => $layer_options,
					'layerComponents'   => $layer_components,
					// Layer types registered in PHP: their metadata, merged into
					// `registerLayerType()`, and whether each type and variation can run here.
					'layerTypes'        => $layer_editor_config['layerTypes'],
					'layerAvailability' => $layer_editor_config['layerAvailability'],
				)
			);

			// Each layer type's `editorScript` from its layer.json.
			$layer_registry->enqueue_editor_scripts();

			wp_set_script_translations( 'transcoder-page-script-video-editor', 'godam', RTGODAM_PATH . 'languages' );
			wp_enqueue_script( 'transcoder-page-script-video-editor' );

			// The editor bundle provides `window.godam.layerEditor` (hooks and controls
			// for layer settings panels). This handle lets an add-on's editor script
			// depend on it by name, as `@godam/layer-editor`.
			wp_register_script( 'godam-layer-editor', false, array( 'transcoder-page-script-video-editor' ), RTGODAM_VERSION, true );

			// The "Edit metadata" action reuses the native two-column attachment
			// details modal (wp.media.view.MediaFrame.EditAttachments), which is
			// defined in core's media-grid script. wp_enqueue_media() does not
			// pull it in, so enqueue it explicitly on the video editor screen.
			wp_enqueue_script( 'media-grid' );

			/**
			 * Fires after the video editor scripts are enqueued.
			 * Add-ons can use this to enqueue their own scripts on the video editor page.
			 *
			 * @since 1.8.0
			 */
			do_action( 'godam_enqueue_video_editor_scripts' );

			if ( is_plugin_active( 'gravityforms/gravityforms.php' ) ) {
				$this->enqueue_gravity_forms_styles();
			}

			$poll_ajax_style = get_option( 'poll_ajax_style' );

			if ( is_plugin_active( 'wp-polls/wp-polls.php' ) && isset( $poll_ajax_style['loading'] ) && $poll_ajax_style['loading'] ) {

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Polls plugin constant.
				if ( ! defined( 'WP_POLLS_VERSION' ) ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Polls plugin constant.
					define( 'WP_POLLS_VERSION', '2.77.3' );
				}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Polls plugin constant.
				wp_enqueue_script( 'wp-polls', plugins_url( 'wp-polls/polls-js.js' ), array( 'jquery' ), WP_POLLS_VERSION, true );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Polls plugin constant.
				wp_enqueue_style( 'wp-polls', plugins_url( 'wp-polls/polls-css.css' ), false, WP_POLLS_VERSION, 'all' );

				wp_localize_script(
					'wp-polls',
					'pollsL10n',
					array(
						'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
						'textWait'     => __( 'Your last request is still being processed. Please wait a while ...', 'godam' ),
						'textValid'    => __( 'Please choose a valid poll answer.', 'godam' ),
						'textMultiple' => __( 'Maximum number of choices allowed: ', 'godam' ),
						'showLoading'  => (int) $poll_ajax_style['loading'],
						'showFading'   => (int) $poll_ajax_style['fading'],
					)
				);
			}
		} elseif ( $screen && $this->menu_page_id === $screen->id ) {
			wp_register_script(
				'd3-js',
				RTGODAM_URL . '/assets/src/libs/d3.js',
				array(),
				RTGODAM_VERSION,
				false
			);

			wp_register_script(
				'godam-page-script-dashboard',
				RTGODAM_URL . 'assets/build/pages/dashboard.min.js',
				array( 'wp-element', 'wp-api-fetch' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/dashboard.min.js' ),
				true
			);

			$rtgodam_user_data = rtgodam_get_user_data( true );

			wp_localize_script(
				'godam-page-script-dashboard',
				'userData',
				$rtgodam_user_data
			);

			$timezone     = wp_timezone();
			$current_time = new \DateTime( 'now', $timezone );
			$end_time     = new \DateTime( '2026-01-20 23:59:59', $timezone );

			wp_localize_script(
				'godam-page-script-dashboard',
				'posthogConfig',
				$this->get_posthog_config()
			);

			wp_localize_script(
				'godam-page-script-dashboard',
				'videoData',
				array(
					'adminUrl'              => admin_url( 'admin.php?page=rtgodam_settings#video-settings' ),
					'godamBaseUrl'          => RTGODAM_IO_API_BASE,
					'showNewYearSaleBanner' => ( $current_time <= $end_time ),
					// Top Products and Video to Cart are paid GoDAM for Woo add-on
					// features. Gate them on the same check the add-on uses for its
					// own Pro blocks: the add-on active (function_exists) plus a
					// valid GoDAM license (godam_woo_should_show_premium_blocks).
					// A plain WooCommerce store without the paid add-on does not
					// see them.
					'isWoo'                 => function_exists( 'godam_woo_should_show_premium_blocks' ) && godam_woo_should_show_premium_blocks(),
					// Store data (products, add-to-carts, orders, revenue) follows
					// WooCommerce's own report permission (shop managers and
					// administrators). Editors see video data only. The analytics
					// routes refuse or strip the store fields for everyone else; this
					// flag lets the screen leave out the matching cards and tables.
					'canViewStoreData'      => current_user_can( 'view_woocommerce_reports' ), // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability itself.
				)
			);

			wp_localize_script(
				'godam-page-script-dashboard',
				'godamPluginData',
				array(
					'flagBasePath' => RTGODAM_URL . 'assets/src/images/flags',
					'worldMapUrl'  => RTGODAM_URL . 'assets/src/geo/world-countries.json?ver=' . RTGODAM_VERSION,
				)
			);

			/**
			 * Allow add-ons to enqueue scripts that extend the GoDAM dashboard page.
			 *
			 * Add-ons can register their own JS bundles here that register React
			 * components on `window.godamDashboardSections` to extend the
			 * dashboard with additional sections. This hook must fire before the
			 * main dashboard bundle is enqueued so those registrations are
			 * available when the dashboard app mounts.
			 *
			 * @since 1.11.0
			 */
			do_action( 'godam_enqueue_dashboard_page_scripts' );

			wp_enqueue_script( 'godam-page-script-dashboard' );
			wp_enqueue_script( 'd3-js' );

		} elseif ( $screen && $this->analytics_page_id === $screen->id ) {

			/**
			 * We are using the D3.js library for the analytics page.
			 *
			 * License: https://github.com/d3/d3/blob/main/LICENSE
			 */
			wp_register_script(
				'd3-js',
				RTGODAM_URL . '/assets/src/libs/d3.js',
				array(),
				RTGODAM_VERSION,
				false
			);

			wp_register_script(
				'transcoder-page-script-analytics',
				RTGODAM_URL . 'assets/build/pages/analytics.min.js',
				array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/analytics.min.js' ),
				true
			);

			wp_set_script_translations( 'transcoder-page-script-analytics', 'godam', RTGODAM_PATH . 'languages' );

			// Pass dynamic data to React using wp_localize_script.
			wp_localize_script(
				'transcoder-page-script-analytics',
				'videoData',
				array(
					'nonce'            => wp_create_nonce( 'wp_rest' ),     // WordPress nonce for API requests.
					'currentUserId'    => get_current_user_id(),            // Current user ID.
					'currentUserRoles' => wp_get_current_user()->roles,     // Current user roles.
					'adminUrl'         => admin_url( 'admin.php?page=rtgodam_settings#video-settings' ),
					'godamBaseUrl'     => RTGODAM_IO_API_BASE,
					// Video to Cart is a paid GoDAM for Woo add-on feature; show the
					// per-video card on the same gate as the dashboard: the add-on
					// active plus a valid GoDAM license.
					'isWoo'            => function_exists( 'godam_woo_should_show_premium_blocks' ) && godam_woo_should_show_premium_blocks(),
					// Same rule as the dashboard: store data needs WooCommerce's
					// report permission, and the routes strip it for everyone else.
					'canViewStoreData' => current_user_can( 'view_woocommerce_reports' ), // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability itself.
				)
			);

			wp_localize_script(
				'transcoder-page-script-analytics',
				'posthogConfig',
				$this->get_posthog_config()
			);

			$rtgodam_user_data = rtgodam_get_user_data( true );

			wp_localize_script(
				'transcoder-page-script-analytics',
				'userData',
				$rtgodam_user_data
			);

			wp_localize_script(
				'transcoder-page-script-analytics',
				'godamPluginData',
				array(
					'flagBasePath' => RTGODAM_URL . 'assets/src/images/flags',
					'worldMapUrl'  => RTGODAM_URL . 'assets/src/geo/world-countries.json?ver=' . RTGODAM_VERSION,
				)
			);

			// Add-on layer options (e.g. WooCommerce) so the analytics timeline
			// renders the same marker icons the video editor seekbar does. The
			// editor uses `godam_video_editor_layer_options` to let add-ons
			// supply `iconUrl` for their layer type — we reuse that filter
			// result here so analytics doesn't have a parallel registration
			// surface. Built-in types (cta/form/hotspot/poll) have icons
			// hardcoded in the React bundle; this exposes only the URL-based
			// icons that come from PHP land.
			$addon_layer_options = apply_filters_deprecated( 'godam_video_editor_layer_options', array( array() ), Layer_Type_Registry::HOOKS_DEPRECATED_SINCE, 'godam_register_layer_type()' );
			$addon_layer_options = is_array( $addon_layer_options ) ? $addon_layer_options : array();

			// Layer types registered through the Layer API name their icon in layer.json.
			$addon_layer_types = array_column( $addon_layer_options, 'type' );
			foreach ( Layer_Type_Registry::get_instance()->get_all() as $layer_type_name => $layer_type ) {
				if ( ! empty( $layer_type['iconUrl'] ) && ! in_array( $layer_type_name, $addon_layer_types, true ) ) {
					$addon_layer_options[] = array(
						'type'    => $layer_type_name,
						'title'   => $layer_type['title'],
						'iconUrl' => $layer_type['iconUrl'],
					);
				}
			}

			// Published layer config for the analytics page's "active vs
			// removed" rendering. The analytics service stores events
			// indefinitely (plan §5.8), so a layer the marketer deletes
			// still appears in analytics. We separate it out in the UI by
			// reading the current postmeta and tagging each layer's
			// presence — anything in analytics but missing from postmeta
			// reads as "removed."
			//
			// Source of truth: published postmeta (rtgodam_meta.layers).
			// Mid-edit unsaved changes don't count; the marketer has to
			// save for the active set to change.
			$active_layer_config = array();
			$analytics_video_id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $analytics_video_id > 0 ) {
				/**
				 * Fires before reading this attachment's saved layer meta,
				 * so integrations that centralize media on another site can
				 * switch context first.
				 *
				 * @since 2.2.0
				 */
				do_action( 'rtgodam_before_attachment_lookup' );
				$rtgodam_meta = get_post_meta( $analytics_video_id, 'rtgodam_meta', true );
				do_action( 'rtgodam_after_attachment_lookup' );

				$saved_layers = is_array( $rtgodam_meta ) && ! empty( $rtgodam_meta['layers'] ) && is_array( $rtgodam_meta['layers'] )
					? $rtgodam_meta['layers']
					: array();
				foreach ( $saved_layers as $saved_layer ) {
					if ( empty( $saved_layer['id'] ) || empty( $saved_layer['type'] ) ) {
						continue;
					}
					$entry = array(
						'id'   => (string) $saved_layer['id'],
						'type' => (string) $saved_layer['type'],
					);
					// Sub-hotspot IDs by layer type. Composite ids on the
					// tracker side are `parent.id::<subId>` for hotspot
					// (where subId is hotspot.id) or `parent.id::p<productId>`
					// for woo. We expose the trailing suffix as `subIds`
					// (without the `::` prefix) so the frontend can do a
					// simple endsWith / split match.
					if ( 'hotspot' === $saved_layer['type'] && ! empty( $saved_layer['hotspots'] ) && is_array( $saved_layer['hotspots'] ) ) {
						$sub_ids = array();
						foreach ( $saved_layer['hotspots'] as $sub ) {
							if ( ! empty( $sub['id'] ) ) {
								$sub_ids[] = (string) $sub['id'];
							}
						}
						$entry['subIds'] = $sub_ids;
					} elseif ( 'woo' === $saved_layer['type'] && ! empty( $saved_layer['productHotspots'] ) && is_array( $saved_layer['productHotspots'] ) ) {
						$sub_ids = array();
						foreach ( $saved_layer['productHotspots'] as $product ) {
							if ( ! empty( $product['productId'] ) ) {
								$sub_ids[] = 'p' . (int) $product['productId'];
							}
						}
						$entry['subIds'] = $sub_ids;
					}

					// For form / poll layers, expose a deep link to the
					// integration's entries (or the poll's results) admin page,
					// when one exists. Built here because PHP has admin_url() and
					// the saved integration ids; the React detail panel just
					// renders it.
					$entries_url = $this->get_layer_entries_url( $saved_layer );
					if ( ! empty( $entries_url ) ) {
						$entry['entries_url'] = $entries_url;
					}

					$active_layer_config[] = $entry;
				}
			}

			wp_localize_script(
				'transcoder-page-script-analytics',
				'godamAnalyticsConfig',
				array(
					'addonLayerOptions' => is_array( $addon_layer_options ) ? array_values( $addon_layer_options ) : array(),
					// null means "config unknown" — the frontend fails open
					// (treats everything as active). That's the case when the
					// page loads without a video id: the media-selector flow
					// sets the id client-side via history.replaceState with no
					// reload, so this localization never re-runs. An empty
					// ARRAY is meaningful: valid id, zero published layers —
					// the frontend then renders every layer as removed.
					'activeLayerConfig' => $analytics_video_id > 0 ? $active_layer_config : null,
				)
			);

			wp_enqueue_script( 'transcoder-page-script-analytics' );
			wp_enqueue_script( 'd3-js' );
		} elseif ( $screen && $this->help_page_id === $screen->id ) {
			wp_register_script(
				'godam-page-script-help',
				RTGODAM_URL . 'assets/build/pages/help.min.js',
				array( 'wp-element', 'wp-api-fetch' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/help.min.js' ),
				true
			);

			$rtgodam_user_data = rtgodam_get_user_data( true );

			wp_localize_script(
				'godam-page-script-help',
				'userData',
				$rtgodam_user_data
			);

			wp_localize_script(
				'godam-page-script-help',
				'posthogConfig',
				$this->get_posthog_config()
			);

			// Footer URL data for internal redirection.
			wp_localize_script(
				'godam-page-script-help',
				'footerData',
				array(
					'adminUrl' => admin_url( 'admin.php' ),
				)
			);

			wp_set_script_translations( 'godam-page-script-help', 'godam', RTGODAM_PATH . 'languages' );
			wp_enqueue_script( 'godam-page-script-help' );
		} elseif ( $screen && $this->settings_page_id === $screen->id ) {
			wp_register_script(
				'transcoder-page-script-godam',
				RTGODAM_URL . 'assets/build/pages/godam.min.js',
				array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/godam.min.js' ),
				true
			);

			$rtgodam_user_data = rtgodam_get_user_data( true );

			if ( ! empty( $rtgodam_user_data ) ) {
				wp_localize_script(
					'transcoder-page-script-godam',
					'userData',
					$rtgodam_user_data
				);
			}

			wp_localize_script(
				'transcoder-page-script-godam',
				'posthogConfig',
				$this->get_posthog_config()
			);

			// Footer URL data for internal redirection.
			wp_localize_script(
				'transcoder-page-script-godam',
				'footerData',
				array(
					'adminUrl' => admin_url( 'admin.php' ),
				)
			);

			wp_set_script_translations( 'transcoder-page-script-godam', 'godam', RTGODAM_PATH . 'languages' );

			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$addon_slugs = array( 'godam-for-woo/godam-for-woo.php' );

			/**
			 * Filter the list of recognised add-on plugin slugs.
			 *
			 * @param string[] $addon_slugs Plugin file slugs (e.g. 'godam-for-woo/godam-for-woo.php').
			 */
			$addon_slugs = apply_filters( 'godam_addon_plugin_slugs', $addon_slugs );

			$addon_statuses = array();
			foreach ( $addon_slugs as $slug ) {
				$file_exists             = file_exists( WP_PLUGIN_DIR . '/' . $slug );
				$addon_statuses[ $slug ] = array(
					'installed' => $file_exists ? '1' : '',
					'active'    => ( $file_exists && is_plugin_active( $slug ) ) ? '1' : '',
				);
			}

			// Required / dependency plugins (e.g. WooCommerce itself).
			$required_slugs = array( 'woocommerce/woocommerce.php' );

			/**
			 * Filter the list of required dependency plugin slugs to check.
			 *
			 * @param string[] $required_slugs Plugin file slugs.
			 */
			$required_slugs = apply_filters( 'godam_required_plugin_slugs', $required_slugs );

			foreach ( $required_slugs as $slug ) {
				$file_exists             = file_exists( WP_PLUGIN_DIR . '/' . $slug );
				$addon_statuses[ $slug ] = array(
					'installed' => $file_exists ? '1' : '',
					'active'    => ( $file_exists && is_plugin_active( $slug ) ) ? '1' : '',
				);
			}

			wp_localize_script(
				'transcoder-page-script-godam',
				'godamAddonStatuses',
				$addon_statuses
			);

			// Video sitemap details for the SEO settings tab.
			wp_localize_script(
				'transcoder-page-script-godam',
				'godamVideoSitemap',
				array(
					'sitemapUrl'          => Video_Sitemap::get_sitemap_url( 1 ),
					'activeSeoPlugin'     => Video_Sitemap::get_active_seo_sitemap(),
					'coreSitemapsEnabled' => Video_Sitemap::are_core_sitemaps_enabled(),
					'coreIndexUrl'        => home_url( '/wp-sitemap.xml' ),
				)
			);

			wp_enqueue_script( 'transcoder-page-script-godam' );

			/**
			 * Fires after the GoDAM settings page scripts are enqueued.
			 * Add-ons can use this to enqueue their own settings scripts.
			 *
			 * @since 1.8.0
			 */
			do_action( 'godam_enqueue_settings_page_scripts' );
		} elseif ( $screen && $this->tools_page_id === $screen->id ) {

			wp_register_script(
				'godam-page-script-tools',
				RTGODAM_URL . 'assets/build/pages/tools.min.js',
				array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/tools.min.js' ),
				true
			);

			wp_set_script_translations( 'godam-page-script-tools', 'godam', RTGODAM_PATH . 'languages' );

			$rtgodam_user_data = rtgodam_get_user_data( true );

			wp_localize_script(
				'godam-page-script-tools',
				'userData',
				$rtgodam_user_data
			);

			wp_localize_script(
				'godam-page-script-tools',
				'posthogConfig',
				$this->get_posthog_config()
			);

			// Footer URL data for internal redirection.
			wp_localize_script(
				'godam-page-script-tools',
				'footerData',
				array(
					'adminUrl' => admin_url( 'admin.php' ),
				)
			);

			wp_enqueue_script( 'godam-page-script-tools' );
		} elseif ( $screen && $this->whats_new_page_id === $screen->id ) {

			wp_register_script(
				'godam-page-script-whats-new',
				RTGODAM_URL . 'assets/build/pages/whats-new.min.js',
				array( 'wp-element', 'wp-i18n' ),
				filemtime( RTGODAM_PATH . 'assets/build/pages/whats-new.min.js' ),
				true
			);

			wp_set_script_translations( 'godam-page-script-whats-new', 'godam', RTGODAM_PATH . 'languages' );

			wp_localize_script(
				'godam-page-script-whats-new',
				'headerData',
				array(
					'version' => RTGODAM_VERSION,
				)
			);

			wp_localize_script(
				'godam-page-script-whats-new',
				'posthogConfig',
				$this->get_posthog_config()
			);

			wp_enqueue_script( 'godam-page-script-whats-new' );
		}

		wp_enqueue_style( 'wp-components' );

		// The media-library React sidebar bundle (~1.1 MB) is the remaining work in this
		// method; skip it on screens that never open the media library / wp.media modal.
		// It was previously enqueued on every admin screen.
		if ( ! godam_should_load_media_library_assets( $screen ) ) {
			return;
		}

		// The bundle externalizes several @wordpress packages to wp.* globals
		// (see the `pages` externals in webpack.config.js). On WP admin / the
		// block editor these globals are already present, but in other contexts
		// (e.g. the Elementor editor) they are not — a missing wp.primitives
		// crashed the app ("Cannot read properties of undefined (reading 'SVG')")
		// so the folder sidebar never rendered. Declare them as dependencies, but
		// only the handles actually registered in the current context: a handle
		// missing on older WP / non-standard admin screens would otherwise block
		// the enqueue entirely.
		// `media-views` is included so the bundle's modal-close hook (which patches
		// wp.media.view.Modal in pages/media-library/index.js) has wp.media defined by the
		// time it runs — otherwise the ordering is incidental and the hook can silently
		// no-op, leaving React roots unmounted and UI state un-reset.
		$media_library_deps = array_values(
			array_filter(
				array( 'wp-element', 'wp-i18n', 'wp-components', 'wp-api-fetch', 'wp-primitives', 'wp-data', 'wp-notices', 'media-views' ),
				static function ( $handle ) {
					return wp_script_is( $handle, 'registered' );
				}
			)
		);

		wp_register_script(
			'media-library-react',
			RTGODAM_URL . 'assets/build/pages/media-library.min.js',
			$media_library_deps,
			filemtime( RTGODAM_PATH . 'assets/build/pages/media-library.min.js' ),
			true
		);

		wp_set_script_translations( 'media-library-react', 'godam', RTGODAM_PATH . 'languages' );

		wp_enqueue_script( 'media-library-react' );

		$roles = wp_get_current_user()->roles;
		if ( current_user_can( 'manage_network' ) ) {
			$roles[] = 'superadmin';
		}

		// Add a localized script for the rest nonce.
		wp_localize_script(
			'media-library-react',
			'MediaLibrary',
			array(
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'userData'     => rtgodam_get_user_data( true ),
				'roles'        => $roles,
				// Folder permissions resolved from the SAME capabilities the server
				// authorizes on, so the UI stays in lockstep with REST rather than gating
				// on hardcoded role slugs (which mismatch for custom roles such as
				// shop_manager or membership-plugin roles). See issue #1239 review.
				'capabilities' => array(
					'manageFolders' => current_user_can( 'upload_files' ),     // Create + rename (manage_terms/edit_terms).
					'lockFolders'   => current_user_can( 'manage_categories' ), // Lock + bookmark (Editors and above).
					'deleteFolders' => current_user_can( 'manage_options' ),    // Delete (administrators only).
				),
			)
		);

		wp_localize_script(
			'media-library-react',
			'posthogConfig',
			$this->get_posthog_config()
		);
	}

	/**
	 * Enqueue the Media Library guided tour (folder organization walkthrough).
	 *
	 * A small standalone bundle, loaded only on the Media Library screen and only
	 * while GoDAM's folder organization is enabled, so it never adds weight to the
	 * shared media-library bundle or to any other admin screen. It adds the "Take a
	 * tour" bulb button next to Manage Media and auto-starts the tour once per user.
	 *
	 * @return void
	 */
	public function enqueue_media_library_tour() {
		$screen = get_current_screen();

		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}

		if ( ! rtgodam_is_media_library_ui_enabled() || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		/**
		 * Filter whether the Media Library guided tour is available.
		 *
		 * @param bool $enabled Whether to load the tour. Default true.
		 */
		if ( ! apply_filters( 'godam_media_library_tour_enabled', true ) ) {
			return;
		}

		$asset = RTGODAM_PATH . 'assets/build/pages/media-library-tour.min.js';

		if ( ! file_exists( $asset ) ) {
			return;
		}

		wp_register_script(
			'godam-media-library-tour',
			RTGODAM_URL . 'assets/build/pages/media-library-tour.min.js',
			array( 'wp-element', 'wp-components', 'wp-i18n', 'wp-api-fetch' ),
			filemtime( $asset ),
			true
		);

		wp_set_script_translations( 'godam-media-library-tour', 'godam', RTGODAM_PATH . 'languages' );

		wp_localize_script(
			'godam-media-library-tour',
			'godamMediaLibraryTour',
			array(
				'restUrl'       => esc_url_raw( rest_url() ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'state'         => \RTGODAM\Inc\REST_API\Onboarding::get_media_library_guide_state(),
				// Auto-start is suppressed in E2E runs so existing Media Library tests
				// aren't blocked by the welcome modal; the bulb button still works.
				'autoStart'     => ! ( defined( 'GODAM_E2E' ) && GODAM_E2E ),
				'isApiKeyValid' => rtgodam_is_api_key_valid(),
				'gridUrl'       => admin_url( 'upload.php?mode=grid' ),
			)
		);

		wp_enqueue_script( 'godam-media-library-tour' );
	}

	/**
	 * Build the wp-admin URL to a form layer's entries page (or a poll layer's
	 * results), based on the integration the layer points to.
	 *
	 * Returns '' when there is no native entries view (e.g. Contact Form 7,
	 * which stores nothing without an add-on) or the layer has no saved id —
	 * the analytics detail panel hides the link in that case. SureForms and
	 * Jetpack expose SPA entries screens with no reliable per-form URL filter,
	 * so they link to the list rather than a specific form.
	 *
	 * @param array $layer Saved layer array from rtgodam_meta['layers'].
	 * @return string Absolute admin URL, or '' if not linkable.
	 */
	private function get_layer_entries_url( $layer ) {
		$type = isset( $layer['type'] ) ? (string) $layer['type'] : '';

		if ( 'poll' === $type ) {
			$poll_id = isset( $layer['poll_id'] ) ? absint( $layer['poll_id'] ) : 0;
			return $poll_id
				? admin_url( 'admin.php?page=wp-polls/polls-manager.php&mode=edit&id=' . $poll_id )
				: '';
		}

		if ( 'form' !== $type ) {
			return '';
		}

		$form_type = isset( $layer['form_type'] ) ? (string) $layer['form_type'] : '';

		// form_type => array( saved-id field, admin URL template with {id} ).
		// Integrations without a native entries page (Contact Form 7) are
		// intentionally absent so no link renders. SureForms deep-links to a
		// specific form via its entries SPA hash route (#/?form={id}); Jetpack's
		// responses screen has no per-form URL filter, so it uses an empty id
		// field and links to the list.
		$map = array(
			'gravity'      => array( 'gf_id', 'admin.php?page=gf_entries&id={id}' ),
			'wpforms'      => array( 'wpform_id', 'admin.php?page=wpforms-entries&view=list&form_id={id}' ),
			'fluentforms'  => array( 'fluent_form_id', 'admin.php?page=fluent_forms&route=entries&form_id={id}' ),
			'forminator'   => array( 'forminator_id', 'admin.php?page=forminator-entries&form_type=forminator_forms&form_id={id}' ),
			'everestforms' => array( 'everest_form_id', 'admin.php?page=evf-entries&form_id={id}' ),
			'ninjaforms'   => array( 'ninja_form_id', 'admin.php?page=nf-submissions&form_id={id}' ),
			'metform'      => array( 'metform_id', 'edit.php?post_type=metform-entry&mf_form_id={id}' ),
			'sureforms'    => array( 'sureform_id', 'admin.php?page=sureforms_entries#/?form={id}' ),
			'jetpack'      => array( '', 'admin.php?page=jetpack-forms-admin#/responses' ),
		);

		if ( ! isset( $map[ $form_type ] ) ) {
			return '';
		}

		list( $id_field, $template ) = $map[ $form_type ];

		// List-style screens take no form id.
		if ( '' === $id_field ) {
			return admin_url( $template );
		}

		$form_id = isset( $layer[ $id_field ] ) ? absint( $layer[ $id_field ] ) : 0;
		if ( ! $form_id ) {
			return '';
		}

		return admin_url( str_replace( '{id}', (string) $form_id, $template ) );
	}

	/**
	 * Register `godam-layers`, the Layer API's layer type registry
	 * (`window.godam.layers`). The video editor depends on it, and so can an
	 * add-on's editor script that registers its own layer types.
	 *
	 * @since 2.9.0
	 *
	 * @return void
	 */
	private function register_layer_api_script() {
		if ( wp_script_is( 'godam-layers', 'registered' ) ) {
			return;
		}

		$asset_path = RTGODAM_PATH . 'assets/build/js/godam-layers.min.asset.php';
		$asset      = file_exists( $asset_path )
			// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- file path is a plugin constant + hardcoded build filename.
			? include $asset_path
			: array(
				'dependencies' => array( 'wp-data', 'wp-hooks' ),
				'version'      => RTGODAM_VERSION,
			);

		wp_register_script(
			'godam-layers',
			RTGODAM_URL . 'assets/build/js/godam-layers.min.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}

	/**
	 * Get PostHog configuration for internal GoDAM analytics tracking.
	 * These are hardcoded public keys - clients don't need to configure anything.
	 *
	 * @return array PostHog configuration array with 'key', 'host', and 'enabled' settings.
	 */
	private function get_posthog_config() {
		$settings = get_option( 'rtgodam-settings', array() );
		$general  = isset( $settings['general'] ) && is_array( $settings['general'] ) ? $settings['general'] : array();

		// Tracking runs only when it is switched on AND an admin's choice is recorded (the notice's Allow, or the Help
		// page toggle, set both). A switch with no recorded choice does not count, so nothing but an explicit opt-in starts it.
		$enable_tracking = (bool) (int) ( $general['enable_posthog_tracking'] ?? 0 ) && ! empty( $general['posthog_initialized'] );

		$config = array(
			'key'     => 'phc_9P3X3py1SfwrF78SXXkIyL2cHjkRTpvWzqf8RZJDaSk',
			'host'    => 'https://us.i.posthog.com',
			'enabled' => (int) $enable_tracking, // Convert boolean to int (0/1) for proper JS encoding.
		);

		if ( $enable_tracking ) {
			global $wpdb, $wp_version;

			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$all_plugins    = get_plugins();
			$active_plugins = get_option( 'active_plugins', array() );

			$config['properties'] = array(
				'php_version'          => phpversion(),
				'mysql_version'        => $wpdb->db_version(),
				'server_software'      => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
				'wp_version'           => $wp_version,
				'site_language'        => get_locale(),
				'active_plugins_count' => count( $active_plugins ),
				'total_plugins_count'  => count( $all_plugins ),
				'user_count'           => count_users()['total_users'] ?? 0,
			);
		}

		return $config;
	}

	/**
	 * Enqueue Gravity Forms styles.
	 *
	 * @return void
	 */
	public function enqueue_gravity_forms_styles() {
		$gravity_forms_styles = array(
			'gravity-forms-orbital-theme'    => 'gravityforms/assets/css/dist/gravity-forms-orbital-theme.min.css',
			'gravity-forms-theme-foundation' => 'gravityforms/assets/css/dist/gravity-forms-theme-foundation.min.css',
			'gravity-forms-theme-framework'  => 'gravityforms/assets/css/dist/gravity-forms-theme-framework.min.css',
			'gravity-forms-theme'            => 'gravityforms/assets/css/dist/theme.min.css',
			'gravity-forms-theme-components' => 'gravityforms/assets/css/dist/theme-components.min.css',
			'gravity-forms-basic'            => 'gravityforms/assets/css/dist/basic.min.css',
			'common-css-utilities'           => 'gravityforms/assets/css/dist/common-css-utilities.min.css',
		);

		foreach ( $gravity_forms_styles as $handle => $path ) {
			wp_enqueue_style(
				$handle,
				plugins_url( $path ),
				array(),
				RTGODAM_VERSION
			);
		}
	}

	/**
	 * Enqueue Jetpack Forms styles.
	 *
	 * @return void
	 */
	public function enqueue_jetpack_forms_styles() {
		// Check if the Jetpack Forms class exists.
		if ( ! class_exists( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin' ) ) {
			return;
		}

		// Enqueue the main Jetpack forms stylesheet.
		wp_enqueue_style( 'grunion.css' );
		// In admin, we need to load the block library styles which include button styles.
		wp_enqueue_style( 'wp-block-library' );
	}

	/**
	 * Enqueue sureforms styles.
	 *
	 * @return void
	 */
	public function enqueue_sureforms_styles() {

		/**
		 * Enqueue the sureforms assets.
		 */
		if ( class_exists( 'SRFM\Inc\Frontend_Assets' ) ) {
			$instance = \SRFM\Inc\Frontend_Assets::get_instance();

			if ( $instance ) {
				$instance->register_scripts();
				$instance->enqueue_scripts_and_styles();
			}
		}
	}

	/**
	 * Enqueue the Forminator assets.
	 *
	 * @return void
	 */
	public function enqueue_forminator_forms_styles() {
		// Check if Forminator is active and url is available.
		if ( ! function_exists( 'forminator_plugin_url' ) && ! defined( 'FORMINATOR_VERSION' ) ) {
			return;
		}

		// Get Forminator plugin URL.
		$forminator_url = forminator_plugin_url();

		// Enqueue the CSS files.
		wp_enqueue_style( 'forminator-base', $forminator_url . 'assets/forminator-ui/css/src/form/forminator-form-default.base.min.css', array(), FORMINATOR_VERSION );
		wp_enqueue_style( 'forminator-grid', $forminator_url . 'assets/forminator-ui/css/src/grid/forminator-grid.open.min.css', array(), FORMINATOR_VERSION );
	}

	/**
	 * Enqueue Fluent Forms styles.
	 *
	 * @return void
	 */
	public function enqueue_fluent_forms_styles() {
		if ( ! defined( 'FLUENTFORM_VERSION' ) ) {
			return;
		}

		wp_enqueue_style(
			'fluent-forms-public',
			plugins_url( 'fluentform/assets/css/fluent-forms-public.css' ),
			array(),
			FLUENTFORM_VERSION
		);

		wp_enqueue_style(
			'fluent-forms-default',
			plugins_url( 'fluentform/assets/css/fluentform-public-default.css' ),
			array(),
			FLUENTFORM_VERSION
		);
	}

	/**
	 * Enqueue Everest Forms styles.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	public function enqueue_everest_forms_styles() {
		if ( ! defined( 'EVF_VERSION' ) ) {
			return;
		}

		wp_enqueue_style( 'everest-forms-general', evf()->plugin_url() . '/assets/css/everest-forms.css', array(), EVF_VERSION );

		\EVF_Frontend_Scripts::load_scripts();
	}

	/**
	 * Save current rest api request.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed           $result Response to replace the requested version with. Can be anything a normal endpoint can return, or null to not hijack the request.
	 * @param \WP_REST_Server $server Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 *
	 * @return mixed
	 */
	public function save_current_rest_api_request( $result, $server, $request ) {
		global $godam_current_rest_request;

		// Save the current REST API request.
		$godam_current_rest_request = $request;

		return $result;
	}

	/**
	 * Remove anti-spam settings from wpforms.
	 *
	 * @since 1.2.0
	 *
	 * @param array $form_data Form data to be modified.
	 *
	 * @return array
	 */
	public function remove_antispam_setting_from_wpforms( $form_data ) {
		global $godam_current_rest_request;

		// Check if the global variable is set and is an instance of WP_REST_Request.
		if ( null === $godam_current_rest_request ) {
			return $form_data;
		}

		// Bail early if the global variable is not an instance of WP_REST_Request.
		if ( ! $godam_current_rest_request instanceof \WP_REST_Request ) {
			return $form_data;
		}

		if ( '/godam/v1/wpform' !== $godam_current_rest_request->get_route() ) {
			return $form_data;
		}

		// Remove the antispam settings from the form data.
		if ( isset( $form_data['settings'] ) ) {
			foreach ( $form_data['settings'] as $key => $value ) {
				if ( str_starts_with( $key, 'antispam' ) ) {
					unset( $form_data['settings'][ $key ] );
				}
			}
		}

		$godam_current_rest_request = null;

		return $form_data;
	}

	/**
	 * Redirects to "What's New" submenu page after a plugin update.
	 *
	 * @param object $screen The current screen object.
	 */
	public function redirect_to_whats_new( $screen ) {
		// Only redirect if on a valid GoDAM admin page.
		if (
			! is_admin() ||
			! $screen ||
			false === strpos( $screen->id, $this->menu_slug )
		) {
			return;
		}

		if ( get_option( 'rtgodam_show_whats_new' ) ) {
			// Redirect only once, then clean up any related data.
			delete_option( 'rtgodam_show_whats_new' );
			delete_transient( 'rtgodam_release_data' );

			// Redirect to "What's New" admin page.
			wp_safe_redirect( admin_url( 'admin.php?page=' . $this->whats_new_slug ) );
			exit;
		}
	}

	/**
	 * Remove the "What's New" submenu page once the user navigates away.
	 */
	public function remove_whats_new_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ( isset( $_GET['page'] ) && sanitize_key( $_GET['page'] ) !== $this->whats_new_slug ) ) {
			remove_submenu_page( $this->menu_slug, $this->whats_new_slug );
		}
	}
}
