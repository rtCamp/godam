<?php
/**
 * GoDAM widget on the WordPress Dashboard.
 *
 * Shows the value GoDAM adds as big-number tiles in three sections: Watching
 * (from GoDAM analytics), Your library (from WordPress, so it works without an
 * API key) and Ready to stream and preview. A tile appears once its number is
 * worth showing and then stays, so the widget only ever grows. Local numbers
 * render here; the Watching numbers load after the page renders, from
 * `godam/v1/dashboard-widget/summary`, so a slow analytics service never holds
 * up the Dashboard.
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;
use RTGODAM\Inc\Enums\Api_Key_Status;
use RTGODAM\Inc\Taxonomies\Media_Folders;

/**
 * Class Dashboard_Widget.
 */
class Dashboard_Widget {

	use Singleton;

	/**
	 * Dashboard widget ID.
	 *
	 * Never rename it: WordPress stores each user's Dashboard layout and hidden
	 * widgets by this ID, so a new ID would reset them.
	 *
	 * @var string
	 */
	const WIDGET_ID = 'rtgodam_dashboard_widget';

	/**
	 * Option that records the site's answer to the review ask.
	 *
	 * @var string
	 */
	const REVIEW_OPTION = 'rtgodam_dashboard_widget_review_ask';

	/**
	 * How long "Not now" holds the review ask back.
	 *
	 * @var int
	 */
	const REVIEW_SNOOZE = 30 * DAY_IN_SECONDS;

	/**
	 * Where "Leave a review" goes: the review form on GoDAM's wordpress.org page.
	 *
	 * @var string
	 */
	const REVIEW_URL = 'https://wordpress.org/support/plugin/godam/reviews/#new-post';

	/**
	 * Option that lists the tiles this site has shown, so they never disappear.
	 *
	 * @var string
	 */
	const SEEN_OPTION = 'rtgodam_dashboard_widget_seen';

	/**
	 * Script and style handle.
	 *
	 * @var string
	 */
	const HANDLE = 'rtgodam-dashboard-widget';

	/**
	 * The arrow that marks a link or a clickable tile. Screen readers skip it,
	 * and the stylesheet mirrors it in right-to-left languages.
	 *
	 * @var string
	 */
	const ARROW = '<span class="rtgodam-dw__arrow" aria-hidden="true">&rarr;</span>';

	/**
	 * Transient that holds the processing status counts.
	 *
	 * @var string
	 */
	const COUNTS_TRANSIENT = 'rtgodam_dashboard_widget_counts';

	/**
	 * Transient that holds the IDs of attachments whose processing failed.
	 *
	 * @var string
	 */
	const FAILED_IDS_TRANSIENT = 'rtgodam_dashboard_widget_failed_ids';

	/**
	 * Transient that holds the Media Library counts.
	 *
	 * @var string
	 */
	const LIBRARY_TRANSIENT = 'rtgodam_dashboard_widget_library';

	/**
	 * Transient that holds the combined length of the library's videos.
	 *
	 * @var string
	 */
	const VIDEO_LENGTH_TRANSIENT = 'rtgodam_dashboard_widget_video_seconds';

	/**
	 * Share of a storage or bandwidth quota at which usage is worth flagging.
	 *
	 * @var float
	 */
	const USAGE_WARNING_RATIO = 0.8;

	/**
	 * Every tile and chart, in display order, with the value at which it first
	 * appears. Once shown, a tile stays (see visible_tiles()).
	 *
	 * @var array
	 */
	const FLOORS = array(
		// Watching, from GoDAM analytics.
		'watch_seconds'   => 3600,
		'plays'           => 25,
		'viewers'         => 25,
		'countries'       => 3,
		'times_shown'     => 100,
		'chart_plays'     => 7,
		'top_videos'      => 1,
		// Your library, from WordPress. Works without an API key.
		'library_files'   => 10,
		'folder_files'    => 10,
		'folders'         => 3,
		'files_in_use'    => 10,
		'video_seconds'   => 3600,
		'chart_library'   => 2,
		// Ready to stream and preview.
		'videos_ready'    => 1,
		'audio_ready'     => 1,
		'documents_ready' => 1,
		'images_ready'    => 1,
	);

	/**
	 * Tiles in the Watching section, which the script fills in from the summary endpoint.
	 *
	 * @var string[]
	 */
	const WATCHING_TILES = array( 'watch_seconds', 'plays', 'viewers', 'countries', 'times_shown' );

	/**
	 * Everything the script fills in from the summary endpoint: the Watching
	 * tiles, the plays chart and the top videos list.
	 *
	 * @var string[]
	 */
	const REMOTE_TILES = array( 'watch_seconds', 'plays', 'viewers', 'countries', 'times_shown', 'chart_plays', 'top_videos' );

	/**
	 * Tiles in the Your library section.
	 *
	 * @var string[]
	 */
	const LIBRARY_TILES = array( 'library_files', 'folder_files', 'folders', 'files_in_use', 'video_seconds' );

	/**
	 * Tiles in the Ready to stream and preview section.
	 *
	 * @var string[]
	 */
	const READY_TILES = array( 'videos_ready', 'audio_ready', 'documents_ready', 'images_ready' );

	/**
	 * Where each clickable tile goes: the GoDAM Dashboard (plays, viewers, the
	 * country map, watch time), the Media Library, or the Media Library with its
	 * type filter on (videos, audio, documents or images). The only tiles with no
	 * screen that lists what they count are files in use and videos with captions,
	 * so those are not links. GoDAM Dashboard links also need `edit_pages`, the
	 * page's own capability (see get_tile_url()).
	 *
	 * A ready tile's filter lists every file of its type, not only the ones GoDAM
	 * has processed, which is the screen the spec points it at.
	 *
	 * @var array
	 */
	const TILE_LINKS = array(
		'watch_seconds'   => 'godam',
		'plays'           => 'godam',
		'viewers'         => 'godam',
		'countries'       => 'godam',
		'times_shown'     => 'godam',
		'library_files'   => 'library',
		'folder_files'    => 'library',
		'folders'         => 'library',
		'video_seconds'   => 'video',
		'videos_ready'    => 'video',
		'audio_ready'     => 'audio',
		'documents_ready' => 'document',
		'images_ready'    => 'image',
	);

	/**
	 * Capability of the GoDAM Dashboard and Tools pages (see Pages::add_admin_pages()).
	 *
	 * @var string
	 */
	const GODAM_PAGE_CAP = 'edit_pages';

	/**
	 * Below this many failed files, the Retry link carries the file IDs so the
	 * Tools page retranscodes exactly those; at or above it, Retry opens the
	 * Tools page for a bulk retry.
	 *
	 * @var int
	 */
	const RETRY_IDS_THRESHOLD = 50;

	/**
	 * The model built for this request, so registering and rendering share it.
	 *
	 * @var array|null
	 */
	private $model = null;

	/**
	 * Construct method.
	 */
	protected function __construct() {
		$this->setup_hooks();
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	protected function setup_hooks() {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Recount when any attachment's processing status, or a video's length, changes.
		add_action( 'added_post_meta', array( $this, 'flush_counts_on_status_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'flush_counts_on_status_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'flush_counts_on_status_change' ), 10, 3 );

		// Recount the library when files come, go or move between folders.
		add_action( 'add_attachment', array( $this, 'flush_library_counts' ) );
		add_action( 'delete_attachment', array( $this, 'flush_library_counts' ) );

		// Every count excludes the trash, so a file entering or leaving it changes them all.
		add_action( 'trashed_post', array( $this, 'flush_all_counts_for_attachment' ) );
		add_action( 'untrashed_post', array( $this, 'flush_all_counts_for_attachment' ) );
		add_action( 'set_object_terms', array( $this, 'flush_library_counts_on_folder_change' ), 10, 4 );
		add_action( 'deleted_term_relationships', array( $this, 'flush_library_counts_on_term_change' ), 10, 3 );
		add_action( 'created_term', array( $this, 'flush_library_counts_on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'flush_library_counts_on_term_change' ), 10, 3 );
	}

	/**
	 * Register the widget for users who can open the GoDAM Dashboard (editors and
	 * above). Authors can upload media but not see the Dashboard, so the widget —
	 * whose main value is store-wide analytics — stays off their screen.
	 *
	 * @return void
	 */
	public function register_widget() {
		if ( ! current_user_can( self::GODAM_PAGE_CAP ) ) {
			return;
		}

		// WordPress still renders a widget hidden in Screen Options (and hides it with CSS),
		// so skip every count and show one line in case it is turned back on.
		if ( $this->is_hidden_by_user() ) {
			wp_add_dashboard_widget( self::WIDGET_ID, esc_html__( 'GoDAM', 'godam' ), array( $this, 'render_hidden' ), null, null, 'normal', 'high' );
			return;
		}

		$model = $this->get_model();

		// Only a tile that draws a section counts as content here: the library chart
		// renders inside the library section, so chart_library alone shows nothing.
		// Without a key and without such a tile, only an admin can act on the connect prompt.
		$renderable = array_intersect( $model['show'], array_merge( self::LIBRARY_TILES, self::READY_TILES ) );
		if ( 'not_connected' === $model['state'] && empty( $renderable ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Top of the first column, like WooCommerce's status widget. A user's own arrangement still wins.
		wp_add_dashboard_widget( self::WIDGET_ID, esc_html__( 'GoDAM', 'godam' ), array( $this, 'render' ), null, null, 'normal', 'high' );
	}

	/**
	 * Enqueue the widget's script and styles on the Dashboard only.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		// Same audience as the widget: users who can open the GoDAM Dashboard.
		if ( 'index.php' !== $hook_suffix || ! current_user_can( self::GODAM_PAGE_CAP ) ) {
			return;
		}

		// Network Admin and User Admin dashboards are also index.php, but have no widget.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}

		// A widget the user hid in Screen Options loads nothing, and fetches nothing.
		if ( $this->is_hidden_by_user() ) {
			return;
		}

		$style_path = RTGODAM_PATH . 'assets/build/css/dashboard-widget.css';
		if ( file_exists( $style_path ) ) {
			wp_enqueue_style( self::HANDLE, RTGODAM_URL . 'assets/build/css/dashboard-widget.css', array(), filemtime( $style_path ) );
		}

		$model      = $this->get_model();
		$asset_path = RTGODAM_PATH . 'assets/build/js/dashboard-widget.min.asset.php';
		$asset      = file_exists( $asset_path )
			// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- file path is a plugin constant + hardcoded build filename.
			? include $asset_path
			: array(
				'dependencies' => array( 'wp-api-fetch', 'wp-i18n' ),
				'version'      => RTGODAM_VERSION,
			);

		wp_enqueue_script(
			self::HANDLE,
			RTGODAM_URL . 'assets/build/js/dashboard-widget.min.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( self::HANDLE, 'godam', RTGODAM_PATH . 'languages' );
		wp_localize_script(
			self::HANDLE,
			'godamDashboardWidget',
			array(
				'path'       => '/godam/v1/dashboard-widget/summary',
				'preview'    => self::preview_state(),
				'reviewAsk'  => ! empty( $model['review_ask'] ),
				'reviewPath' => '/godam/v1/dashboard-widget/review-ask',
				// The GoDAM Dashboard holds the setup checklist for a site with no plays yet.
				// Only users who can open it get this script (see the check above).
				'setupUrl'   => admin_url( 'admin.php?page=rtgodam' ),
				// wp_localize_script() turns false into '', which the script reads as false.
				'canManage'  => current_user_can( 'manage_options' ),
			)
		);
	}

	/**
	 * Clear cached numbers when the meta behind them changes: the processing
	 * counts on a status change, and the video length when a video's
	 * `_video_duration` is written or removed.
	 *
	 * @param int|int[] $meta_id   Meta ID or IDs.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public function flush_counts_on_status_change( $meta_id, $object_id, $meta_key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- hook signature.
		if ( 'rtgodam_transcoding_status' === $meta_key ) {
			delete_transient( self::COUNTS_TRANSIENT );
			delete_transient( self::FAILED_IDS_TRANSIENT );
		} elseif ( '_video_duration' === $meta_key ) {
			delete_transient( self::VIDEO_LENGTH_TRANSIENT );
		}
	}

	/**
	 * Clear the cached library counts.
	 *
	 * @return void
	 */
	public function flush_library_counts() {
		delete_transient( self::LIBRARY_TRANSIENT );
	}

	/**
	 * Clear every cached number when an attachment is trashed or restored, since
	 * all of the counts exclude the trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function flush_all_counts_for_attachment( $post_id ) {
		if ( 'attachment' !== get_post_type( $post_id ) ) { // godam-coverage-ignore -- flush_all_counts_for_attachment(): trashed_post/untrashed_post fire for every post type; this is the type-routing guard on the post being trashed on the current site, not attachment data access — it only decides whether to clear this site's count transients.
			return;
		}

		delete_transient( self::COUNTS_TRANSIENT );
		delete_transient( self::FAILED_IDS_TRANSIENT );
		delete_transient( self::LIBRARY_TRANSIENT );
		delete_transient( self::VIDEO_LENGTH_TRANSIENT );
	}

	/**
	 * Clear the cached library counts when a file moves between folders.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public function flush_library_counts_on_folder_change( $object_id, $terms, $tt_ids, $taxonomy ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- hook signature.
		if ( Media_Folders::SLUG === $taxonomy ) {
			$this->flush_library_counts();
		}
	}

	/**
	 * Clear the cached library counts when a folder is created or deleted, or
	 * files leave a folder. These fire `created_term`, `delete_term` or
	 * `deleted_term_relationships`, not `set_object_terms`.
	 *
	 * @param int    $id       Term or object ID.
	 * @param int    $tt_id    Term taxonomy ID or IDs.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function flush_library_counts_on_term_change( $id, $tt_id, $taxonomy ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- hook signature.
		if ( Media_Folders::SLUG === $taxonomy ) {
			$this->flush_library_counts();
		}
	}

	/**
	 * Whether the widget shows the account alerts (key, storage, bandwidth) on
	 * this screen, so GoDAM's own admin notices can stay off the Dashboard
	 * instead of saying the same thing twice.
	 *
	 * @return bool
	 */
	public function shows_account_alerts() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// The widget only stands in for the notices while its body is actually on
		// screen: not hidden in Screen Options, not collapsed, and not removed by
		// another plugin. Otherwise the alert would show nowhere.
		return $this->is_widget_on_screen();
	}

	/**
	 * Whether the widget's body is visible on the Dashboard right now: registered
	 * (not removed via remove_meta_box()), not hidden in Screen Options, and not
	 * collapsed. Runs at `admin_notices`, after `wp_dashboard_setup`, so the
	 * meta-box registry is populated.
	 *
	 * @return bool
	 */
	private function is_widget_on_screen() {
		if ( $this->is_hidden_by_user() ) {
			return false;
		}

		if ( in_array( self::WIDGET_ID, (array) get_user_option( 'closedpostboxes_dashboard' ), true ) ) {
			return false;
		}

		// If the dashboard meta boxes are registered, the widget must be among
		// them; a plugin may have removed it with remove_meta_box().
		global $wp_meta_boxes;
		if ( empty( $wp_meta_boxes['dashboard'] ) || ! is_array( $wp_meta_boxes['dashboard'] ) ) {
			return true;
		}

		foreach ( $wp_meta_boxes['dashboard'] as $contexts ) {
			foreach ( (array) $contexts as $priorities ) {
				if ( ! empty( $priorities[ self::WIDGET_ID ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The preview state requested on this page load. The preview class is
	 * excluded from the release zip (.distignore), so production sites never
	 * load it.
	 *
	 * @return string
	 */
	private static function preview_state() {
		return class_exists( Dashboard_Widget_Preview::class ) ? Dashboard_Widget_Preview::get_requested() : '';
	}

	/**
	 * Whether the current user hid the widget in the Dashboard's Screen Options.
	 *
	 * @return bool
	 */
	private function is_hidden_by_user() {
		if ( ! function_exists( 'get_hidden_meta_boxes' ) ) {
			return false;
		}

		return in_array( self::WIDGET_ID, (array) get_hidden_meta_boxes( 'dashboard' ), true );
	}

	/**
	 * The widget model for this request: sample data in preview, real data otherwise.
	 *
	 * @return array
	 */
	public function get_model() {
		if ( null === $this->model ) {
			$preview     = self::preview_state();
			$this->model = $preview ? Dashboard_Widget_Preview::local_model( $preview ) : $this->build_model();
		}

		return $this->model;
	}

	/**
	 * Build the model from this site's own data.
	 *
	 * @return array
	 */
	private function build_model() {
		$api_key_status = rtgodam_get_api_key_status();
		$can_manage     = current_user_can( 'manage_options' );
		$counts         = $this->get_transcode_counts();
		$library        = $this->get_library_counts();
		$usage          = array();

		if ( Api_Key_Status::NO_API_KEY !== $api_key_status && $can_manage ) {
			$user_data = rtgodam_get_user_data();

			foreach ( array( 'storage_used', 'total_storage', 'bandwidth_used', 'total_bandwidth' ) as $key ) {
				if ( isset( $user_data[ $key ] ) ) {
					$usage[ $key ] = (float) $user_data[ $key ];
				}
			}

			// The cached user data can carry a temporary verification_failed status.
			if ( ! empty( $user_data['api_key_status'] ) ) {
				$api_key_status = $user_data['api_key_status'];
			}
		}

		$values = self::local_values( $library, $counts, $this->get_video_seconds() );
		$seen   = $this->get_seen();
		$tiles  = self::visible_tiles( $values, $seen );

		if ( $tiles['seen'] !== $seen ) {
			update_option( self::SEEN_OPTION, $tiles['seen'], false );
		}

		$attention = self::build_attention_items( $api_key_status, $counts, $usage, $can_manage );

		return array(
			'state'          => self::determine_state( $api_key_status, $counts['transcoded'] ),
			'api_key_status' => $api_key_status,
			'can_manage'     => $can_manage,
			'counts'         => $counts,
			'usage'          => $usage,
			'attention'      => $attention,
			'review_ask'     => self::review_ask_eligible( get_option( self::REVIEW_OPTION, array() ), time(), $can_manage, $attention ),
			'values'         => $values,
			'types'          => $library['types'],
			'show'           => $tiles['show'],
			'remote_seen'    => array_values( array_intersect( self::REMOTE_TILES, $tiles['seen'] ) ),
			'connect'        => self::pick_connect_prompt( $library['types'] ),
		);
	}

	/**
	 * The tiles this site has shown before.
	 *
	 * @return string[]
	 */
	private function get_seen() {
		$seen = get_option( self::SEEN_OPTION, array() );

		return is_array( $seen ) ? array_values( array_filter( $seen, 'is_string' ) ) : array();
	}

	/**
	 * Count attachments by processing status and file type, cached until a status changes.
	 *
	 * @return array From summarize_status_rows().
	 */
	private function get_transcode_counts() {
		$counts = get_transient( self::COUNTS_TRANSIENT );
		if ( is_array( $counts ) && isset( $counts['videos_ready'] ) ) {
			return $counts;
		}

		global $wpdb;

		/**
		 * Fires before counting attachments by processing status, so
		 * integrations that centralize media on another site can switch
		 * context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );

		// One grouped count across all attachments. No WordPress API returns grouped meta counts.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below, cleared on status changes.
			$wpdb->prepare(
				"SELECT p.post_mime_type AS mime, LOWER( pm.meta_value ) AS status, COUNT( * ) AS total
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND p.post_type = 'attachment' AND p.post_status <> 'trash'
				GROUP BY p.post_mime_type, LOWER( pm.meta_value )",
				'rtgodam_transcoding_status'
			),
			ARRAY_A
		);

		do_action( 'rtgodam_after_attachment_lookup' );

		$counts = self::summarize_status_rows( is_array( $rows ) ? $rows : array() );
		set_transient( self::COUNTS_TRANSIENT, $counts, 15 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * The IDs of up to RETRY_IDS_THRESHOLD attachments whose processing failed,
	 * cached until a status changes. Used to pre-select them on the Tools page
	 * so the Retry link can retranscode exactly those files.
	 *
	 * @return int[]
	 */
	private function get_failed_ids() {
		$cached = get_transient( self::FAILED_IDS_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		/**
		 * Fires before looking up the failed attachments, so integrations that
		 * centralize media on another site can switch context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below, cleared on status changes.
			$wpdb->prepare(
				"SELECT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND LOWER( pm.meta_value ) = 'failed'
				AND p.post_type = 'attachment' AND p.post_status <> 'trash'
				ORDER BY pm.post_id DESC
				LIMIT %d",
				'rtgodam_transcoding_status',
				self::RETRY_IDS_THRESHOLD
			)
		);

		do_action( 'rtgodam_after_attachment_lookup' );

		$ids = array_map( 'intval', (array) $ids );
		set_transient( self::FAILED_IDS_TRANSIENT, $ids, 15 * MINUTE_IN_SECONDS );

		return $ids;
	}

	/**
	 * Where the "Retry" alert link goes. For a small number of failed files, it
	 * links to the Tools page with those IDs pre-selected (the `media_ids` + the
	 * `rtgodam_tools` nonce hand-off the Media Library's retranscode action uses),
	 * so retrying exactly those files is one step. At or above the threshold, it
	 * links to the Tools page for a bulk retry.
	 *
	 * @param int $count Number of failed files.
	 * @return string
	 */
	private function retry_url( $count ) {
		$tools = admin_url( 'admin.php?page=rtgodam_tools' );

		if ( $count <= 0 || $count >= self::RETRY_IDS_THRESHOLD ) {
			return $tools;
		}

		$ids = $this->get_failed_ids();
		if ( empty( $ids ) ) {
			return $tools;
		}

		return add_query_arg(
			array(
				'media_ids' => implode( ',', $ids ),
				'goback'    => 1,
				'_wpnonce'  => wp_create_nonce( 'rtgodam_tools' ),
			),
			$tools
		);
	}

	/**
	 * Count the Media Library by type, folder and use. Needs no API key.
	 *
	 * @return array With 'types' (from group_mime_counts()), 'folder_files', 'folders'
	 *               and 'files_in_use' (null until the usage scan has finished).
	 */
	private function get_library_counts() {
		$cached = get_transient( self::LIBRARY_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		/**
		 * Fires before counting the Media Library's files, folders and usage,
		 * so integrations that centralize media on another site can switch
		 * context first. Every count below reads the same library.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );

		$by_mime = array();
		foreach ( (array) wp_count_attachments() as $mime => $count ) {
			if ( 'trash' !== $mime ) {
				$by_mime[ $mime ] = (int) $count;
			}
		}

		// Caption files (.srt, .vtt) are stored as text/plain, but they are not documents.
		if ( ! empty( $by_mime['text/plain'] ) ) {
			$caption_files = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below.
				$wpdb->prepare(
					"SELECT COUNT( * )
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					WHERE p.post_type = 'attachment' AND p.post_status <> 'trash' AND p.post_mime_type = %s
					AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s )",
					'_wp_attached_file',
					'text/plain',
					'%.srt',
					'%.vtt'
				)
			);

			$caption_files              = min( $caption_files, $by_mime['text/plain'] );
			$by_mime['text/plain']     -= $caption_files;
			$by_mime['text/x-captions'] = $caption_files;
		}

		$counts = array(
			'types'        => self::group_mime_counts( $by_mime ),
			'folder_files' => 0,
			'folders'      => 0,
			'files_in_use' => null,
		);

		// Folders stay in the library when folder organization is turned off, so count them anyway.
		$folders           = wp_count_terms(
			array(
				'taxonomy'   => Media_Folders::SLUG,
				'hide_empty' => false,
			)
		);
		$counts['folders'] = is_wp_error( $folders ) ? 0 : (int) $folders;

		$counts['folder_files'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below.
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT tr.object_id )
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = 'attachment' AND p.post_status <> 'trash'",
				Media_Folders::SLUG
			)
		);

		// Usage is only complete once the one-off scan of existing posts has finished.
		if ( Media_Usage_Backfill::STATUS_COMPLETED === get_option( Media_Usage_Backfill::OPT_STATUS ) ) {
			$counts['files_in_use'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below.
				$wpdb->prepare(
					"SELECT COUNT( DISTINCT pm.post_id )
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_type = 'attachment' AND p.post_status <> 'trash'",
					'_godam_usage_post_ids'
				)
			);
		}

		do_action( 'rtgodam_after_attachment_lookup' );

		set_transient( self::LIBRARY_TRANSIENT, $counts, 15 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * The combined length of the library's videos, in seconds, refreshed twice a day.
	 *
	 * Reads `_video_duration`, which Video_Metadata stores in whole seconds for
	 * each video, so one SUM() does the work.
	 *
	 * @return float
	 */
	private function get_video_seconds() {
		$cached = get_transient( self::VIDEO_LENGTH_TRANSIENT );
		if ( false !== $cached ) {
			return (float) $cached;
		}

		global $wpdb;

		/**
		 * Fires before summing video lengths, so integrations that centralize
		 * media on another site can switch context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );

		$seconds = (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below for 12 hours.
			$wpdb->prepare(
				"SELECT COALESCE( SUM( CAST( pm.meta_value AS UNSIGNED ) ), 0 )
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND p.post_type = 'attachment' AND p.post_status <> 'trash'",
				'_video_duration'
			)
		);

		do_action( 'rtgodam_after_attachment_lookup' );

		set_transient( self::VIDEO_LENGTH_TRANSIENT, $seconds, 12 * HOUR_IN_SECONDS );

		return $seconds;
	}

	/**
	 * The numbers behind the local tiles and the library chart.
	 *
	 * @param array $library       From get_library_counts().
	 * @param array $counts        From summarize_status_rows().
	 * @param float $video_seconds Combined length of the library's videos.
	 * @return array Values keyed by tile ID. 'files_in_use' is left out until the usage scan finishes.
	 */
	public static function local_values( array $library, array $counts, $video_seconds ) {
		$types = $library['types'] ?? array();
		$kinds = array_intersect_key( $types, array_flip( array( 'images', 'videos', 'audio', 'documents', 'other' ) ) );

		$values = array(
			'library_files'   => (int) array_sum( $kinds ),
			'folder_files'    => (int) ( $library['folder_files'] ?? 0 ),
			'folders'         => (int) ( $library['folders'] ?? 0 ),
			'video_seconds'   => (float) $video_seconds,
			'chart_library'   => count( array_filter( $kinds ) ),
			'videos_ready'    => (int) ( $counts['videos_ready'] ?? 0 ),
			'audio_ready'     => (int) ( $counts['audio_ready'] ?? 0 ),
			'documents_ready' => (int) ( $counts['documents_ready'] ?? 0 ),
			'images_ready'    => (int) ( $counts['images_ready'] ?? 0 ),
		);

		if ( isset( $library['files_in_use'] ) ) {
			$values['files_in_use'] = (int) $library['files_in_use'];
		}

		return $values;
	}

	/**
	 * The numbers behind the Watching tiles, the plays chart and the top videos list.
	 *
	 * A part the summary marks unavailable (top videos or history) has no value,
	 * so visible_tiles() leaves it out this time without forgetting it.
	 *
	 * @param array $summary From Dashboard_Widget_Summary::shape_summary().
	 * @return array Values keyed by tile ID. The chart's value is its days with plays.
	 */
	public static function remote_values( array $summary ) {
		$receipts    = $summary['receipts'] ?? array();
		$active_days = 0;
		foreach ( (array) ( $summary['history'] ?? array() ) as $day ) {
			if ( ! empty( $day['plays'] ) ) {
				++$active_days;
			}
		}

		$values = array(
			'watch_seconds' => (float) ( $receipts['watch_seconds'] ?? 0 ),
			'plays'         => (int) ( $receipts['plays'] ?? 0 ),
			'viewers'       => (int) ( $receipts['unique_viewers'] ?? 0 ),
			'countries'     => (int) ( $receipts['countries'] ?? 0 ),
			'times_shown'   => (int) ( $receipts['times_shown'] ?? 0 ),
			'chart_plays'   => $active_days,
			'top_videos'    => count( (array) ( $summary['top_videos'] ?? array() ) ),
		);

		$unavailable = (array) ( $summary['unavailable'] ?? array() );
		if ( in_array( 'history', $unavailable, true ) ) {
			unset( $values['chart_plays'] );
		}
		if ( in_array( 'top_videos', $unavailable, true ) ) {
			unset( $values['top_videos'] );
		}

		return $values;
	}

	/**
	 * Which tiles to show: every tile that clears its floor now, plus every tile
	 * this site has shown before, so the widget only ever grows.
	 *
	 * Tiles missing from $values (for example the Watching tiles during the
	 * server render) are skipped but stay remembered.
	 *
	 * @param array    $values Values keyed by tile ID.
	 * @param string[] $seen   Tiles shown before.
	 * @return array With 'show' (tile IDs in display order) and 'seen' (the updated list).
	 */
	public static function visible_tiles( array $values, array $seen ) {
		$show = array();
		foreach ( self::FLOORS as $id => $floor ) {
			if ( ! array_key_exists( $id, $values ) ) {
				continue;
			}

			if ( in_array( $id, $seen, true ) || $values[ $id ] >= $floor ) {
				$show[] = $id;
			}
		}

		return array(
			'show' => $show,
			'seen' => array_values( array_unique( array_merge( $seen, $show ) ) ),
		);
	}

	/**
	 * The family a MIME type belongs to in the library chart.
	 *
	 * @param string $mime MIME type.
	 * @return string 'images', 'videos', 'audio', 'documents' or 'other'.
	 */
	public static function mime_family( $mime ) {
		$mime = strtolower( (string) $mime );

		if ( 0 === strpos( $mime, 'image/' ) ) {
			return 'images';
		}

		if ( 0 === strpos( $mime, 'video/' ) || 'application/ogg' === $mime ) {
			return 'videos';
		}

		if ( 0 === strpos( $mime, 'audio/' ) ) {
			return 'audio';
		}

		if ( 'application/pdf' === $mime || 'text/csv' === $mime || array_key_exists( $mime, rtgodam_get_supported_document_types() ) ) {
			return 'documents';
		}

		return 'other';
	}

	/**
	 * Whether a MIME type is a Word, Excel or PowerPoint file (or the OpenDocument
	 * equivalent), which GoDAM converts into a preview visitors can read on the page.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	public static function is_office_mime( $mime ) {
		$mime = strtolower( (string) $mime );

		return 'documents' === self::mime_family( $mime )
			&& ! in_array( $mime, array( 'application/pdf', 'text/plain', 'text/csv', 'application/csv' ), true );
	}

	/**
	 * Fold Media Library counts by MIME type into the chart's families.
	 *
	 * @param array $by_mime Counts keyed by MIME type.
	 * @return array Counts for images, videos, audio, documents and other, plus
	 *               'office' (the part of documents GoDAM converts into previews).
	 */
	public static function group_mime_counts( array $by_mime ) {
		$types = array(
			'images'    => 0,
			'videos'    => 0,
			'audio'     => 0,
			'documents' => 0,
			'other'     => 0,
			'office'    => 0,
		);

		foreach ( $by_mime as $mime => $count ) {
			$count = max( 0, (int) $count );

			$types[ self::mime_family( $mime ) ] += $count;

			if ( self::is_office_mime( $mime ) ) {
				$types['office'] += $count;
			}
		}

		return $types;
	}

	/**
	 * Pick the one connect prompt, from the file type the library has most of.
	 *
	 * Videos, office documents and audio are the types GoDAM does most for;
	 * ties go to video. A library of only images or PDFs gets the library line.
	 *
	 * @param array $types From group_mime_counts().
	 * @return array With 'type' ('videos', 'office', 'audio' or 'library') and 'count'.
	 */
	public static function pick_connect_prompt( array $types ) {
		$pick = array(
			'type'  => 'library',
			'count' => 0,
		);

		foreach ( array( 'videos', 'office', 'audio' ) as $type ) {
			$count = (int) ( $types[ $type ] ?? 0 );
			if ( $count > $pick['count'] ) {
				$pick = array(
					'type'  => $type,
					'count' => $count,
				);
			}
		}

		return $pick;
	}

	/**
	 * Decide which state the widget is in.
	 *
	 * @param string $api_key_status One of the Api_Key_Status values.
	 * @param int    $processed      Attachments GoDAM finished processing.
	 * @return string 'not_connected', 'setting_up' or 'active'.
	 */
	public static function determine_state( $api_key_status, $processed ) {
		if ( Api_Key_Status::NO_API_KEY === $api_key_status ) {
			return 'not_connected';
		}

		return $processed > 0 ? 'active' : 'setting_up';
	}

	/**
	 * Fold raw status rows into the counts the widget shows.
	 *
	 * The plugin writes both `Transcoded` and `transcoded`, and Central writes its
	 * own progress values, so statuses are matched case-insensitively. Finished
	 * files are split by type, because GoDAM processes audio and documents too.
	 *
	 * Failed counts every file whose processing failed, whatever its type
	 * (images included): a file only carries a `failed` status if GoDAM actually
	 * submitted it, so this mirrors the failures the Media Library flags.
	 * `blocked` is not counted: it means storage was over the limit at upload
	 * (the storage alert covers that).
	 *
	 * @param array $rows Rows of array( 'mime' => string, 'status' => string, 'total' => int ).
	 * @return array Counts: videos_ready, audio_ready, documents_ready, images_ready, transcoded
	 *               (the three streamed types, not images), failed, processing and total (every status).
	 */
	public static function summarize_status_rows( array $rows ) {
		$counts = array(
			'videos_ready'    => 0,
			'audio_ready'     => 0,
			'documents_ready' => 0,
			'images_ready'    => 0,
			'transcoded'      => 0,
			'failed'          => 0,
			'processing'      => 0,
			'total'           => 0,
		);
		$groups = array(
			'queued'      => 'processing',
			'downloading' => 'processing',
			'downloaded'  => 'processing',
			'transcoding' => 'processing',
		);
		$ready  = array(
			'videos'    => 'videos_ready',
			'audio'     => 'audio_ready',
			'documents' => 'documents_ready',
		);

		foreach ( $rows as $row ) {
			$status = strtolower( trim( (string) ( $row['status'] ?? '' ) ) );
			$total  = (int) ( $row['total'] ?? 0 );

			$counts['total'] += $total;

			$family = self::mime_family( $row['mime'] ?? '' );

			if ( 'transcoded' === $status ) {
				if ( isset( $ready[ $family ] ) ) {
					$counts[ $ready[ $family ] ] += $total;
					$counts['transcoded']        += $total;
				} elseif ( 'images' === $family ) {
					// Images are not streamed, so they stay out of the `transcoded`
					// state signal, but a processed image earns its own ready tile.
					$counts['images_ready'] += $total;
				}
			} elseif ( 'failed' === $status ) {
				// Count every failed file, whatever its type (images included): a
				// file only carries a `failed` status if GoDAM actually submitted
				// it, so this matches the failures the Media Library flags.
				$counts['failed'] += $total;
			} elseif ( isset( $groups[ $status ] ) ) {
				$counts[ $groups[ $status ] ] += $total;
			}
		}

		return $counts;
	}

	/**
	 * Work out what needs the user's attention.
	 *
	 * Returns data, not copy, so the rules stay testable; get_attention_copy()
	 * turns each item into a sentence. Account items (key, storage, bandwidth)
	 * are for admins only. Errors come first.
	 *
	 * @param string $api_key_status One of the Api_Key_Status values.
	 * @param array  $counts         From summarize_status_rows().
	 * @param array  $usage          storage_used, total_storage, bandwidth_used and total_bandwidth, in GB.
	 * @param bool   $can_manage     Whether the user manages the site.
	 * @return array[] Items with 'id', 'tone' ('error' or 'warning') and, where relevant, 'percent' or 'count'.
	 */
	public static function build_attention_items( $api_key_status, array $counts, array $usage, $can_manage ) {
		$items = array();

		if ( $can_manage && Api_Key_Status::EXPIRED === $api_key_status ) {
			$items[] = array(
				'id'   => 'key_expired',
				'tone' => 'error',
			);
		} elseif ( $can_manage && Api_Key_Status::VERIFICATION_FAILED === $api_key_status ) {
			$items[] = array(
				'id'   => 'key_unverified',
				'tone' => 'warning',
			);
		}

		if ( $can_manage ) {
			foreach ( array( 'storage', 'bandwidth' ) as $meter ) {
				$used  = (float) ( $usage[ $meter . '_used' ] ?? 0 );
				$total = (float) ( $usage[ 'total_' . $meter ] ?? 0 );

				if ( $total <= 0 ) {
					continue;
				}

				// Matches the plugin's own rule: over the limit means used > total.
				// Keep the raw percent; get_attention_copy() floors warnings, and
				// rounding here first would turn 99.96% into "100% full".
				$ratio = $used / $total;
				if ( $ratio > 1 ) {
					$items[] = array(
						'id'      => $meter . '_over',
						'tone'    => 'error',
						'percent' => $ratio * 100,
					);
				} elseif ( $ratio >= self::USAGE_WARNING_RATIO ) {
					$items[] = array(
						'id'      => $meter . '_high',
						'tone'    => 'warning',
						'percent' => $ratio * 100,
					);
				}
			}
		}

		if ( ! empty( $counts['failed'] ) ) {
			$items[] = array(
				'id'    => 'transcode_failed',
				'tone'  => 'error',
				'count' => (int) $counts['failed'],
			);
		}

		$errors   = array_values(
			array_filter(
				$items,
				function ( $item ) {
					return 'error' === $item['tone'];
				}
			)
		);
		$warnings = array_values(
			array_filter(
				$items,
				function ( $item ) {
					return 'error' !== $item['tone'];
				}
			)
		);

		return array_merge( $errors, $warnings );
	}

	/**
	 * Whether this user may be shown the review ask.
	 *
	 * Admins only, never while something needs fixing, never again after a
	 * review or "No thanks", and not until "Not now" has run its course. The
	 * script adds the last condition: the site has passed a plays milestone.
	 *
	 * @param mixed   $record     The stored REVIEW_OPTION value.
	 * @param int     $now        Current Unix time.
	 * @param bool    $can_manage Whether the user manages the site.
	 * @param array[] $attention  From build_attention_items().
	 * @return bool
	 */
	public static function review_ask_eligible( $record, $now, $can_manage, array $attention ) {
		if ( ! $can_manage ) {
			return false;
		}

		foreach ( $attention as $item ) {
			if ( 'error' === ( $item['tone'] ?? '' ) ) {
				return false;
			}
		}

		$record = is_array( $record ) ? $record : array();
		$status = $record['status'] ?? '';

		if ( in_array( $status, array( 'reviewed', 'never' ), true ) ) {
			return false;
		}

		return ! ( 'later' === $status && (int) ( $record['until'] ?? 0 ) > $now );
	}

	/**
	 * The record to store for an answer to the review ask.
	 *
	 * @param string $choice 'review', 'later' or 'never'. Anything else counts as 'later'.
	 * @param int    $now    Current Unix time.
	 * @return array
	 */
	public static function review_choice_record( $choice, $now ) {
		if ( 'review' === $choice ) {
			return array(
				'status' => 'reviewed',
				'at'     => (int) $now,
			);
		}

		if ( 'never' === $choice ) {
			return array(
				'status' => 'never',
				'at'     => (int) $now,
			);
		}

		return array(
			'status' => 'later',
			'at'     => (int) $now,
			'until'  => (int) $now + self::REVIEW_SNOOZE,
		);
	}

	/**
	 * Turn an attention item into a sentence and an optional action.
	 *
	 * @param array $item From build_attention_items().
	 * @return array With 'message' and, when there is one, 'action_label' and 'action_url'.
	 */
	private function get_attention_copy( array $item ) {
		// Round a warning down, so 99.6% never reads "100% full" while uploads still transcode.
		$percent = '';
		if ( isset( $item['percent'] ) ) {
			$percent = number_format_i18n( 'warning' === ( $item['tone'] ?? '' ) ? floor( $item['percent'] ) : $item['percent'], 0 );
		}
		$godam = admin_url( 'admin.php?page=rtgodam' );

		switch ( $item['id'] ) {
			case 'key_expired':
				return array(
					'message'      => __( 'Your GoDAM API key has expired.', 'godam' ),
					'action_label' => __( 'Update key', 'godam' ),
					'action_url'   => admin_url( 'admin.php?page=rtgodam_settings' ),
				);
			case 'key_unverified':
				return array(
					'message' => __( 'GoDAM could not verify your API key just now. It will try again automatically.', 'godam' ),
				);
			case 'storage_over':
				return array(
					/* translators: %s: storage used, as a percentage of the plan. */
					'message'      => sprintf( __( 'Storage is full (%s%%). New uploads are not being transcoded.', 'godam' ), $percent ),
					'action_label' => __( 'View plan', 'godam' ),
					'action_url'   => $godam,
				);
			case 'storage_high':
				return array(
					/* translators: %s: storage used, as a percentage of the plan. */
					'message'      => sprintf( __( 'Storage is %s%% full. At 100%%, new uploads stop transcoding.', 'godam' ), $percent ),
					'action_label' => __( 'View plan', 'godam' ),
					'action_url'   => $godam,
				);
			case 'bandwidth_over':
				return array(
					/* translators: %s: bandwidth used this billing period, as a percentage of the plan. */
					'message'      => sprintf( __( 'Bandwidth is over this period\'s limit (%s%%).', 'godam' ), $percent ),
					'action_label' => __( 'View plan', 'godam' ),
					'action_url'   => $godam,
				);
			case 'bandwidth_high':
				return array(
					/* translators: %s: bandwidth used this billing period, as a percentage of the plan. */
					'message'      => sprintf( __( 'Bandwidth is %s%% used this billing period.', 'godam' ), $percent ),
					'action_label' => __( 'View plan', 'godam' ),
					'action_url'   => $godam,
				);
			case 'transcode_failed':
				$count = (int) ( $item['count'] ?? 0 );
				$copy  = array(
					/* translators: %s: number of files. */
					'message' => sprintf( _n( 'GoDAM could not process %s file.', 'GoDAM could not process %s files.', $count, 'godam' ), number_format_i18n( $count ) ),
				);

				// Tools only exists while the key verifies, and only for editors and above.
				if ( rtgodam_is_api_key_valid() && current_user_can( self::GODAM_PAGE_CAP ) ) {
					$copy['action_label'] = __( 'Retry', 'godam' );
					$copy['action_url']   = $this->retry_url( $count );
				}

				return $copy;
		}

		return array( 'message' => '' );
	}

	/**
	 * Render the widget.
	 *
	 * @return void
	 */
	public function render() {
		$model = $this->get_model();

		printf( '<div id="rtgodam-dashboard-widget" class="rtgodam-dw" data-state="%s">', esc_attr( $model['state'] ) );

		$this->render_attention( $model['attention'] );

		if ( 'active' === $model['state'] ) {
			$this->render_watching( $model );
		}

		$library_shown = $this->render_local_section( 'library', __( 'Your library', 'godam' ), self::LIBRARY_TILES, $model );
		$this->render_local_section( 'ready', __( 'Ready to stream and preview', 'godam' ), self::READY_TILES, $model );

		if ( 'active' === $model['state'] ) {
			if ( ! empty( $model['review_ask'] ) ) {
				$this->render_review_ask();
			}
		} elseif ( 'setting_up' === $model['state'] ) {
			$this->render_checklist( $model['counts'], (int) ( $model['types']['videos'] ?? 0 ) );
		} elseif ( $model['can_manage'] ) {
			// Not connected: one prompt, fitted to the library when there is one to show.
			if ( $library_shown ) {
				$this->render_connect_line( $model['connect'] );
			} else {
				$this->render_not_connected();
			}
		}

		if ( 'not_connected' !== $model['state'] ) {
			$open = '';
			if ( current_user_can( self::GODAM_PAGE_CAP ) ) {
				$open = sprintf(
					'<a href="%1$s">%2$s%3$s</a>',
					esc_url( admin_url( 'admin.php?page=rtgodam' ) ),
					esc_html__( 'Open GoDAM', 'godam' ),
					self::ARROW
				);
			}

			printf(
				'<p class="rtgodam-dw__footer">%s<span class="rtgodam-dw__updated" data-rtgodam-dw="updated"></span></p>',
				$open // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			);
		}

		echo '</div>';
	}

	/**
	 * Render the widget while it is hidden in Screen Options: one line, no counts.
	 *
	 * @return void
	 */
	public function render_hidden() {
		printf( '<p class="rtgodam-dw__status">%s</p>', esc_html__( 'Reload the page to load your GoDAM numbers.', 'godam' ) );
	}

	/**
	 * Render the Watching section, which the script fills in from GoDAM analytics.
	 *
	 * Tiles this site has shown before get a placeholder, so the layout does
	 * not jump; the rest stay hidden until the numbers clear their floor. The
	 * section's status line carries the loading, empty and failed messages.
	 *
	 * @param array $model From get_model().
	 * @return void
	 */
	private function render_watching( array $model ) {
		// When the user has hidden the widget, its script is not loaded, so draw no placeholders.
		$loading = ! $this->is_hidden_by_user();
		$seen    = $loading ? $model['remote_seen'] : array();

		printf(
			'<section class="rtgodam-dw__section" data-rtgodam-dw="section-watching"%1$s><h3 class="rtgodam-dw__heading">%2$s</h3><ul class="rtgodam-dw__receipts" data-rtgodam-dw="tiles" data-count="%3$d">',
			$loading && empty( $seen ) ? ' hidden' : '',
			esc_html__( 'Watching', 'godam' ),
			count( array_intersect( self::WATCHING_TILES, $seen ) )
		);

		foreach ( self::WATCHING_TILES as $id ) {
			$placeholder = in_array( $id, $seen, true );
			echo $this->tile_markup( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tile_markup().
				$id,
				array(
					'class' => $placeholder ? 'is-loading' : '',
					'attrs' => ' data-rtgodam-dw="tile-' . esc_attr( $id ) . '"' . ( $placeholder ? '' : ' hidden' ),
				)
			);
		}

		echo '</ul>';

		$chart_seen = in_array( 'chart_plays', $seen, true );
		printf(
			'<div class="rtgodam-dw__chart%1$s" data-rtgodam-dw="chart"%2$s><div class="rtgodam-dw__chart-head"><h4 class="rtgodam-dw__subheading">%3$s</h4><span class="rtgodam-dw__chart-total" data-rtgodam-dw="chart-total"></span></div><svg class="rtgodam-dw__chart-svg" data-rtgodam-dw="chart-svg" viewBox="0 0 300 64" preserveAspectRatio="none" role="img" focusable="false"></svg></div>',
			$chart_seen ? ' is-loading' : '',
			$chart_seen ? '' : ' hidden',
			esc_html__( 'Plays, last 30 days', 'godam' )
		);

		$top_seen = in_array( 'top_videos', $seen, true );
		printf(
			'<div class="rtgodam-dw__top%1$s" data-rtgodam-dw="top"%2$s><h4 class="rtgodam-dw__subheading">%3$s</h4><ol class="rtgodam-dw__top-list" data-rtgodam-dw="top-list">%4$s</ol></div>',
			$top_seen ? ' is-loading' : '',
			$top_seen ? '' : ' hidden',
			esc_html__( 'Top videos, last 30 days', 'godam' ),
			$top_seen ? str_repeat( '<li class="rtgodam-dw__top-skeleton" aria-hidden="true"></li>', 3 ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup.
		);

		$this->render_status( $loading );

		echo '</section>';
	}

	/**
	 * Render a section of local tiles, if any of them are showing.
	 *
	 * @param string   $key   Section key.
	 * @param string   $title Section heading.
	 * @param string[] $ids   Tile IDs in this section, in display order.
	 * @param array    $model From get_model().
	 * @return bool Whether the section rendered.
	 */
	private function render_local_section( $key, $title, array $ids, array $model ) {
		$tiles = array_values( array_intersect( $model['show'], $ids ) );
		if ( empty( $tiles ) ) {
			return false;
		}

		printf(
			'<section class="rtgodam-dw__section" data-rtgodam-dw="section-%1$s"><h3 class="rtgodam-dw__heading">%2$s</h3><ul class="rtgodam-dw__receipts" data-count="%3$d">',
			esc_attr( $key ),
			esc_html( $title ),
			count( $tiles )
		);

		foreach ( $tiles as $id ) {
			echo $this->tile_markup( $id, $this->get_local_tile( $id, $model['values'][ $id ] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tile_markup().
		}

		echo '</ul>';

		if ( 'library' === $key && in_array( 'chart_library', $model['show'], true ) ) {
			$this->render_library_mix( $model['types'] );
		}

		echo '</section>';

		return true;
	}

	/**
	 * A tile's markup: a list item, with a link filling it when the tile has
	 * somewhere to go, marked by an arrow.
	 *
	 * @param string $id   Tile ID.
	 * @param array  $tile Optional 'value', 'label' and 'title' (empty for a tile the
	 *                     script fills in), 'class' for the list item, and 'attrs',
	 *                     extra list-item attributes that are already escaped.
	 * @return string
	 */
	private function tile_markup( $id, array $tile = array() ) {
		$url   = $this->get_tile_url( $id );
		$title = (string) ( $tile['title'] ?? '' );
		$class = trim( 'rtgodam-dw__receipt ' . ( $tile['class'] ?? '' ) . ( '' === $url ? '' : ' is-link' ) );
		$inner = sprintf(
			'<span class="rtgodam-dw__value">%1$s</span><span class="rtgodam-dw__label">%2$s</span>',
			esc_html( (string) ( $tile['value'] ?? '' ) ),
			esc_html( (string) ( $tile['label'] ?? '' ) )
		);
		$tip   = '' === $title ? '' : sprintf( ' title="%s"', esc_attr( $title ) );

		if ( '' !== $url ) {
			// The tooltip goes on the link, so it describes the link.
			$inner = sprintf( '<a class="rtgodam-dw__tile-link" href="%1$s"%2$s>%3$s%4$s</a>', esc_url( $url ), $tip, $inner, self::ARROW );
			$tip   = '';
		}

		return sprintf( '<li class="%1$s"%2$s%3$s>%4$s</li>', esc_attr( $class ), $tip, $tile['attrs'] ?? '', $inner );
	}

	/**
	 * The page a tile links to, or '' when it is not a link.
	 *
	 * A type tile links to the Media Library filtered to its type, using whichever
	 * URL parameter the user's current view reads (see tile_filter_args()). The
	 * view comes from `media_library_mode`, the per-user option core sets from the
	 * grid/list toggle; it is read, never written, so the link leaves the user's
	 * saved view as it is.
	 *
	 * @param string $id Tile ID.
	 * @return string
	 */
	private function get_tile_url( $id ) {
		$target = self::TILE_LINKS[ $id ] ?? '';

		switch ( $target ) {
			case '':
				return '';
			case 'godam':
				return current_user_can( self::GODAM_PAGE_CAP ) ? admin_url( 'admin.php?page=rtgodam' ) : '';
			case 'library':
				return admin_url( 'upload.php' );
		}

		$key = self::media_filter_key( $target, array_keys( get_post_mime_types() ) );
		if ( '' === $key ) {
			return admin_url( 'upload.php' );
		}

		// Core defaults to grid view when the option is unset.
		$mode = 'list' === get_user_option( 'media_library_mode', get_current_user_id() ) ? 'list' : 'grid';

		return add_query_arg( self::tile_filter_args( $key, $mode ), admin_url( 'upload.php' ) );
	}

	/**
	 * The Media Library query args that filter it to a type, for the user's view.
	 *
	 * List view reads `attachment-filter`; grid view (core's default) reads `type`
	 * into its filter dropdown. The two cannot be combined: a grid-view
	 * `attachment-filter` is folded into a raw `post_mime_type` query the dropdown
	 * can neither show nor clear with "All media items", and list view ignores
	 * `type`. So each view is given only its own parameter.
	 *
	 * @param string $key  The Media Library filter key, from media_filter_key().
	 * @param string $mode 'list' or 'grid'.
	 * @return array
	 */
	public static function tile_filter_args( $key, $mode ) {
		$args = 'list' === $mode
			? array( 'attachment-filter' => rawurlencode( 'post_mime_type:' . $key ) )
			: array( 'type' => rawurlencode( $key ) );

		$args['order'] = 'DESC';

		return $args;
	}

	/**
	 * The Media Library filter key for a file type. Images, audio and video have
	 * keys of their own in core's filter; documents appear under a key that is the
	 * comma-joined list of their MIME types (not the word "document"), so that key
	 * is found by the one that covers PDFs.
	 *
	 * Core's Documents filter does not list every type GoDAM counts as a document:
	 * spreadsheets and CSV sit under the separate Spreadsheets filter, and
	 * presentations, plain text and OpenDocument presentations are in no core
	 * filter. The key is still the closest single screen for the documents tile.
	 *
	 * @param string   $target 'image', 'audio', 'video' or 'document'.
	 * @param string[] $keys   Keys of get_post_mime_types().
	 * @return string The key, or '' when there is none.
	 */
	public static function media_filter_key( $target, array $keys ) {
		if ( in_array( $target, array( 'image', 'audio', 'video' ), true ) ) {
			return in_array( $target, $keys, true ) ? $target : '';
		}

		if ( 'document' === $target ) {
			foreach ( $keys as $key ) {
				$mimes = array_map( 'trim', explode( ',', (string) $key ) );
				if ( in_array( 'application/pdf', $mimes, true ) ) {
					return (string) $key;
				}
			}
		}

		return '';
	}

	/**
	 * The value, label and tooltip of a local tile.
	 *
	 * @param string    $id    Tile ID.
	 * @param int|float $value Tile value.
	 * @return array With 'value', 'label' and 'title'.
	 */
	private function get_local_tile( $id, $value ) {
		$count = (int) $value;

		switch ( $id ) {
			case 'library_files':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'file', 'files', $count, 'godam' ),
					'title' => __( 'Everything in your Media Library.', 'godam' ),
				);
			case 'folder_files':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'file in folders', 'files in folders', $count, 'godam' ),
					'title' => __( 'Files sorted into a GoDAM folder.', 'godam' ),
				);
			case 'folders':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'folder', 'folders', $count, 'godam' ),
					'title' => __( 'Folders in your Media Library.', 'godam' ),
				);
			case 'files_in_use':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'file in use on your site', 'files in use on your site', $count, 'godam' ),
					'title' => __( 'Files that appear in at least one post, page or widget. Drafts count too.', 'godam' ),
				);
			case 'video_seconds':
				$hours = (float) $value / HOUR_IN_SECONDS;
				$hours = $hours >= 10 ? round( $hours ) : round( $hours, 1 );
				return array(
					'value' => number_format_i18n( $hours, $hours >= 10 || floor( $hours ) === $hours ? 0 : 1 ),
					// Only exactly one hour is singular; "0.5 hours" and "1.5 hours" are plural.
					'label' => _n( 'hour of video', 'hours of video', 1.0 === (float) $hours ? 1 : max( 2, (int) ceil( $hours ) ), 'godam' ),
					'title' => __( 'The combined length of the videos in your Media Library.', 'godam' ),
				);
			case 'videos_ready':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'video ready to stream', 'videos ready to stream', $count, 'godam' ),
					'title' => __( 'Videos GoDAM has transcoded into adaptive streams.', 'godam' ),
				);
			case 'audio_ready':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'audio file ready to stream', 'audio files ready to stream', $count, 'godam' ),
					'title' => __( 'Audio files GoDAM has prepared for streaming.', 'godam' ),
				);
			case 'documents_ready':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'document ready to preview', 'documents ready to preview', $count, 'godam' ),
					'title' => __( 'Documents GoDAM has prepared for the on-page viewer.', 'godam' ),
				);
			case 'images_ready':
				return array(
					'value' => number_format_i18n( $count ),
					'label' => _n( 'image ready', 'images ready', $count, 'godam' ),
					'title' => __( 'Images GoDAM has finished processing.', 'godam' ),
				);
		}

		return array(
			'value' => number_format_i18n( $count ),
			'label' => '',
			'title' => '',
		);
	}

	/**
	 * Render the library's mix of file types as one bar with a legend.
	 *
	 * @param array $types From group_mime_counts().
	 * @return void
	 */
	private function render_library_mix( array $types ) {
		// Plain counts first: make-pot skips an _n() whose count reads "(int) ( $x ?? 0 )".
		$counts = array_map(
			'intval',
			array_merge(
				array(
					'images'    => 0,
					'videos'    => 0,
					'documents' => 0,
					'audio'     => 0,
					'other'     => 0,
				),
				array_intersect_key( $types, array_flip( array( 'images', 'videos', 'documents', 'audio', 'other' ) ) )
			)
		);

		$parts = array(
			/* translators: %s: number of images. */
			'images'    => _n( '%s image', '%s images', $counts['images'], 'godam' ),
			/* translators: %s: number of videos. */
			'videos'    => _n( '%s video', '%s videos', $counts['videos'], 'godam' ),
			/* translators: %s: number of documents. */
			'documents' => _n( '%s document', '%s documents', $counts['documents'], 'godam' ),
			/* translators: %s: number of audio files. */
			'audio'     => _n( '%s audio file', '%s audio files', $counts['audio'], 'godam' ),
			/* translators: %s: number of other files. */
			'other'     => _n( '%s other file', '%s other files', $counts['other'], 'godam' ),
		);

		$segments = '';
		$legend   = '';
		$labels   = array();
		foreach ( $parts as $type => $format ) {
			$count = $counts[ $type ];
			if ( $count <= 0 ) {
				continue;
			}

			$label     = sprintf( $format, number_format_i18n( $count ) );
			$labels[]  = $label;
			$segments .= sprintf( '<span class="rtgodam-dw__mix-part is-%1$s" style="flex-grow: %2$d"></span>', esc_attr( $type ), $count );
			$legend   .= sprintf( '<li><span class="rtgodam-dw__swatch is-%1$s" aria-hidden="true"></span>%2$s</li>', esc_attr( $type ), esc_html( $label ) );
		}

		printf(
			'<div class="rtgodam-dw__mix"><div class="rtgodam-dw__mix-bar" role="img" aria-label="%1$s">%2$s</div><ul class="rtgodam-dw__mix-legend">%3$s</ul></div>',
			/* translators: %s: the library's file counts by type, such as "1,980 images, 48 videos". */
			esc_attr( sprintf( __( 'Your Media Library: %s', 'godam' ), implode( ', ', $labels ) ) ),
			$segments, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			$legend // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		);
	}

	/**
	 * Render the one-line connect prompt shown under a library without a key.
	 *
	 * The count only picks the file type; the line itself says "all your", so
	 * it reads the same for 2 files as for 2,000.
	 *
	 * @param array $connect From pick_connect_prompt().
	 * @return void
	 */
	private function render_connect_line( array $connect ) {
		switch ( $connect['type'] ) {
			case 'videos':
				$text = __( 'Connect GoDAM to stream all your videos in the right quality for every screen.', 'godam' );
				break;
			case 'office':
				$text = __( 'Connect GoDAM to turn all your Word, Excel and PowerPoint files into previews visitors can read on the page.', 'godam' );
				break;
			case 'audio':
				$text = __( 'Connect GoDAM to stream all your audio files in a player that can show chapters and transcripts.', 'godam' );
				break;
			default:
				$text = __( 'Connect GoDAM to use this library on your other sites and share it with your team.', 'godam' );
				break;
		}

		printf(
			'<p class="rtgodam-dw__connect">%1$s <a href="%2$s">%3$s%4$s</a></p>',
			esc_html( $text ),
			esc_url( admin_url( 'admin.php?page=rtgodam' ) ),
			esc_html__( 'Connect', 'godam' ),
			self::ARROW // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup.
		);
	}

	/**
	 * Render the prompt shown before a key is connected, when there is no library to show yet.
	 *
	 * @return void
	 */
	private function render_not_connected() {
		printf(
			'<p class="rtgodam-dw__lead">%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a></p>',
			esc_html__( 'Connect GoDAM to stream your videos in the right quality for every screen.', 'godam' ),
			esc_url( admin_url( 'admin.php?page=rtgodam' ) ),
			esc_html__( 'Connect GoDAM', 'godam' )
		);
	}

	/**
	 * Render the status line the script uses while loading and for empty or failed loads.
	 *
	 * @param bool $loading Whether the script is loaded to fill the section in.
	 * @return void
	 */
	private function render_status( $loading ) {
		if ( ! $loading ) {
			printf( '<p class="rtgodam-dw__status" data-rtgodam-dw="status">%s</p>', esc_html__( 'Reload the page to load your GoDAM numbers.', 'godam' ) );
			return;
		}

		// Read out while the placeholders show; the script replaces or clears it.
		printf( '<p class="rtgodam-dw__status screen-reader-text" data-rtgodam-dw="status">%s</p>', esc_html__( 'Loading your numbers...', 'godam' ) );
	}

	/**
	 * Render the review ask, hidden until the script sees a plays milestone.
	 *
	 * One ask, no incentive, and every star rating goes to the same public form
	 * (wordpress.org guideline 9).
	 *
	 * @return void
	 */
	private function render_review_ask() {
		printf(
			'<div class="rtgodam-dw__review" data-rtgodam-dw="review" hidden><p class="rtgodam-dw__review-text" data-rtgodam-dw="review-text"></p><p class="rtgodam-dw__review-actions"><a class="button button-primary" href="%1$s" target="_blank" rel="noopener noreferrer" data-rtgodam-dw-review="review">%2$s<span class="screen-reader-text"> %3$s</span></a><button type="button" class="button-link" data-rtgodam-dw-review="later">%4$s</button><button type="button" class="button-link" data-rtgodam-dw-review="never">%5$s</button></p></div>',
			esc_url( self::REVIEW_URL ),
			esc_html__( 'Leave a review', 'godam' ),
			esc_html__( '(opens in a new tab)', 'godam' ),
			esc_html__( 'Not now', 'godam' ),
			esc_html__( 'No thanks', 'godam' )
		);
	}

	/**
	 * Render the Needs attention list, if anything needs attention.
	 *
	 * @param array[] $items From build_attention_items().
	 * @return void
	 */
	private function render_attention( array $items ) {
		if ( empty( $items ) ) {
			return;
		}

		printf( '<div class="rtgodam-dw__attention"><h3 class="rtgodam-dw__heading">%s</h3><ul class="rtgodam-dw__alerts">', esc_html__( 'Needs attention', 'godam' ) );

		foreach ( $items as $item ) {
			$copy = $this->get_attention_copy( $item );
			if ( '' === $copy['message'] ) {
				continue;
			}

			$action = '';
			if ( ! empty( $copy['action_url'] ) ) {
				$action = sprintf( ' <a href="%1$s">%2$s</a>', esc_url( $copy['action_url'] ), esc_html( $copy['action_label'] ) );
			}

			printf(
				'<li class="rtgodam-dw__alert is-%1$s">%2$s%3$s</li>',
				esc_attr( $item['tone'] ),
				esc_html( $copy['message'] ),
				$action // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			);
		}

		echo '</ul></div>';
	}

	/**
	 * Render the setup checklist shown until the first file is ready.
	 *
	 * @param array $counts      From summarize_status_rows().
	 * @param int   $video_count Videos in the Media Library (from the library counts).
	 * @return void
	 */
	private function render_checklist( array $counts, $video_count = 0 ) {
		// The step is "Upload a video", so measure videos in the library, not every
		// attachment: a PDF or audio upload also gets a transcoding status, but it
		// is not a video and must not tick this step.
		$has_video = $video_count > 0;
		$preparing = $has_video && $counts['processing'] > 0;
		$steps     = array(
			array(
				'done'   => true,
				'title'  => __( 'Connect GoDAM', 'godam' ),
				'detail' => __( 'Your site is linked to your GoDAM account.', 'godam' ),
			),
			array(
				'done'   => $has_video,
				'title'  => __( 'Upload a video', 'godam' ),
				'detail' => __( 'Add it to the Media Library. GoDAM prepares it for streaming.', 'godam' ),
				'url'    => admin_url( 'media-new.php' ),
			),
			array(
				'done'   => false,
				'title'  => __( 'Get your first video ready to stream', 'godam' ),
				'detail' => $preparing
					? __( 'GoDAM is preparing it now, so it plays smoothly on any screen and connection.', 'godam' )
					: __( 'GoDAM prepares it to play smoothly on any screen and connection.', 'godam' ),
			),
		);

		printf( '<section class="rtgodam-dw__section"><h3 class="rtgodam-dw__heading">%s</h3><ol class="rtgodam-dw__checklist">', esc_html__( 'Get set up', 'godam' ) );

		foreach ( $steps as $index => $step ) {
			$title = esc_html( $step['title'] );
			if ( ! $step['done'] && ! empty( $step['url'] ) ) {
				$title = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $step['url'] ), $title );
			}

			printf(
				'<li class="rtgodam-dw__step%1$s"><span class="rtgodam-dw__step-marker" aria-hidden="true">%2$s</span><span><span class="rtgodam-dw__step-title">%3$s</span><span class="rtgodam-dw__step-detail">%4$s</span></span></li>',
				$step['done'] ? ' is-done' : '',
				$step['done'] ? '&#10003;' : esc_html( number_format_i18n( $index + 1 ) ),
				$title, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_html( $step['detail'] )
			);
		}

		echo '</ol></section>';
	}
}
