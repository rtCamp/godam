<?php
/**
 * PHPUnit bootstrap for GoDAM pure (no-WordPress) unit tests.
 *
 * These cover dependency-free logic that can run without a WordPress test
 * install. Full WP-integration tests (HTTP mocking, route registration) need a
 * wp-phpunit bootstrap — a separate follow-up once the harness is wired into CI.
 *
 * Where a unit under test reaches for a small, well-understood slice of the WP
 * API (e.g. Video_Editor's per-type thumbnail resolution), we define narrow
 * stubs below driven by `$GLOBALS['rtgodam_stub']`, which the test sets per
 * case. This keeps those tests pure without pulling in a full WP install.
 *
 * @package GoDAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

// WP core time constants, needed by the cache-TTL defines in custom-functions.php.
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS );
}

// Minimal stub so the parsing helper can run outside WordPress.
if ( ! function_exists( 'wp_strip_all_tags' ) ) {

	/**
	 * @param string $text Input.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) {
		return trim( preg_replace( '/<[^>]*>/', '', (string) $text ) );
	}
}

// Narrow stubs used by Release_Post's feature parser (ReleasePostFeatureParsingTest).
if ( ! function_exists( 'sanitize_text_field' ) ) {

	/**
	 * @param string $str Input.
	 * @return string
	 */
	function sanitize_text_field( $str ) {
		return trim( preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( (string) $str ) ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {

	/**
	 * Like sanitize_text_field(), but keeps line breaks.
	 *
	 * @param string $str Input.
	 * @return string
	 */
	function sanitize_textarea_field( $str ) {
		return trim( preg_replace( '/[\t ]+/', ' ', wp_strip_all_tags( (string) $str ) ) );
	}
}

if ( ! function_exists( 'esc_url' ) ) {

	/**
	 * @param string $url Input.
	 * @return string
	 */
	function esc_url( $url ) {
		return (string) $url;
	}
}

/*
 * ---------------------------------------------------------------------------
 * Narrow WP stubs for Video_Editor unit tests.
 *
 * Each reads from $GLOBALS['rtgodam_stub'], which VideoEditorTest populates
 * before invoking the method under test (single-value `get_post_meta`
 * semantics — every caller passes $single = true).
 * ---------------------------------------------------------------------------
 */
if ( ! function_exists( 'wp_prepare_attachment_for_js' ) ) {

	/**
	 * @param mixed $post Ignored; the prepared payload is supplied by the test.
	 * @return array
	 */
	function wp_prepare_attachment_for_js( $post ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.postFound, Generic.CodeAnalysis.UnusedFunctionParameter.Found -- signature mirrors the WP function; args are ignored.
		return isset( $GLOBALS['rtgodam_stub']['prepared'] ) && is_array( $GLOBALS['rtgodam_stub']['prepared'] )
			? $GLOBALS['rtgodam_stub']['prepared']
			: array();
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {

	/**
	 * @param int    $post_id Post ID. Only read for a test that sets meta per post in
	 *                        `post_meta_by_id` (post ID => key => value); otherwise ignored.
	 * @param string $key     Meta key.
	 * @param bool   $single  Ignored; always single-value semantics.
	 * @return mixed
	 */
	function get_post_meta( $post_id, $key = '', $single = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- signature mirrors the WP function; $single is ignored.
		if ( isset( $GLOBALS['rtgodam_stub']['post_meta_by_id'][ (int) $post_id ] ) ) {
			$by_id = $GLOBALS['rtgodam_stub']['post_meta_by_id'][ (int) $post_id ];
			return array_key_exists( $key, $by_id ) ? $by_id[ $key ] : '';
		}

		$meta = isset( $GLOBALS['rtgodam_stub']['post_meta'] ) && is_array( $GLOBALS['rtgodam_stub']['post_meta'] )
			? $GLOBALS['rtgodam_stub']['post_meta']
			: array();
		// A test that gives posts their own meta (`attachment_meta`, keyed by post ID) is answered per post.
		if ( isset( $GLOBALS['rtgodam_stub']['attachment_meta'][ $post_id ] ) ) {
			$meta = $GLOBALS['rtgodam_stub']['attachment_meta'][ $post_id ];
		}
		return array_key_exists( $key, $meta ) ? $meta[ $key ] : '';
	}
}

if ( ! function_exists( 'get_post_mime_type' ) ) {

	/**
	 * @param mixed $post Ignored; the mime type is supplied by the test.
	 * @return string
	 */
	function get_post_mime_type( $post = null ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.postFound, Generic.CodeAnalysis.UnusedFunctionParameter.Found -- signature mirrors the WP function; args are ignored.
		return isset( $GLOBALS['rtgodam_stub']['mime'] ) ? (string) $GLOBALS['rtgodam_stub']['mime'] : '';
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {

	/**
	 * @param int $post_id Ignored; the URL is supplied by the test.
	 * @return string
	 */
	function wp_get_attachment_url( $post_id = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- signature mirrors the WP function; $post_id is ignored.
		return isset( $GLOBALS['rtgodam_stub']['attachment_url'] ) ? (string) $GLOBALS['rtgodam_stub']['attachment_url'] : '';
	}
}

if ( ! function_exists( 'wp_get_upload_dir' ) ) {

	/**
	 * @return array Uploads directory info; only `baseurl` is consumed.
	 */
	function wp_get_upload_dir() {
		$baseurl = isset( $GLOBALS['rtgodam_stub']['uploads_baseurl'] )
			? (string) $GLOBALS['rtgodam_stub']['uploads_baseurl']
			: 'https://example.com/wp-content/uploads';

		$dirs = array( 'baseurl' => $baseurl );

		// Only set when a test needs the uploads path on disk (e.g. reading a
		// transcript file from uploads in VideoSeoSchemaTest).
		if ( isset( $GLOBALS['rtgodam_stub']['uploads_basedir'] ) ) {
			$dirs['basedir'] = (string) $GLOBALS['rtgodam_stub']['uploads_basedir'];
		}

		return $dirs;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {

	/**
	 * @param mixed $post Ignored; the title is supplied by the test.
	 * @return string
	 */
	function get_the_title( $post = 0 ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.postFound, Generic.CodeAnalysis.UnusedFunctionParameter.Found -- signature mirrors the WP function; args are ignored.
		return isset( $GLOBALS['rtgodam_stub']['title'] ) ? (string) $GLOBALS['rtgodam_stub']['title'] : '';
	}
}

if ( ! function_exists( 'date_i18n' ) ) {

	/**
	 * @param string   $format    Date format.
	 * @param int|null $timestamp Unix timestamp.
	 * @return string
	 */
	function date_i18n( $format, $timestamp = null ) {
		return gmdate( $format, null === $timestamp ? 0 : (int) $timestamp );
	}
}

if ( ! function_exists( 'absint' ) ) {

	/**
	 * @param mixed $maybeint Value to convert.
	 * @return int
	 */
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {

	/**
	 * @param string $url       URL to parse.
	 * @param int    $component Component to retrieve, per parse_url().
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- this stub is what wp_parse_url() wraps.
	}
}

if ( ! function_exists( 'get_site_url' ) ) {

	/**
	 * @return string The site URL the test set, or https://site.example.
	 */
	function get_site_url() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- stub mirroring the WP function.
		return isset( $GLOBALS['rtgodam_stub']['site_url'] ) ? (string) $GLOBALS['rtgodam_stub']['site_url'] : 'https://site.example';
	}
}

// Stand-in for the WP core base so Video_Editor's parent chain resolves
// without a WordPress install; the constructor is never run (tests build the
// object with ReflectionClass::newInstanceWithoutConstructor()). The route
// tables call get_collection_params() for their `args`; the params themselves
// are not what those tests look at.
if ( ! class_exists( 'WP_REST_Controller' ) ) {
	// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- test stub.
	class WP_REST_Controller {

		/**
		 * @return array
		 */
		public function get_collection_params() {
			return array();
		}
	}
}

/*
 * ---------------------------------------------------------------------------
 * Stubs for the Release_Post caller boundary (ReleasePostFeatureParsingTest's
 * get_release_post() test). The HTTP + transient responses are driven by
 * $GLOBALS['rtgodam_stub'] so a test can feed a canned remote payload and force
 * a cache miss, exercising the full fetch -> parse path without WordPress.
 * ---------------------------------------------------------------------------
 */
if ( ! defined( 'RTGODAM_IO_API_BASE' ) ) {
	define( 'RTGODAM_IO_API_BASE', 'https://godam.io' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- test stub.
	class WP_Error {

		/** @var mixed */
		private $code;

		/** @var string */
		private $message;

		/** @var mixed */
		private $data;

		/**
		 * @param mixed  $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Error data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/** @return mixed */
		public function get_error_code() {
			return $this->code;
		}

		/** @return string */
		public function get_error_message() {
			return $this->message;
		}

		/** @return mixed */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- test stub.
	class WP_REST_Response {
		/** @var mixed */
		public $data;

		/** @var int */
		public $status;

		/**
		 * @param mixed $data   Response payload.
		 * @param int   $status HTTP status code.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		/** @return mixed */
		public function get_data() {
			return $this->data;
		}

		/** @return int */
		public function get_status() {
			return $this->status;
		}

		/** @param int $status HTTP status code. */
		public function set_status( $status ) {
			$this->status = $status;
		}
	}
}

/*
 * ---------------------------------------------------------------------------
 * Stubs for AnalyticsRoutePermissionTest. The route table reads the
 * WP_REST_Server method constants, and the permission callbacks ask
 * current_user_can(), which answers from $GLOBALS['rtgodam_stub']['caps'] and,
 * for a capability asked about one post, from `object_caps`.
 * ---------------------------------------------------------------------------
 */
if ( ! class_exists( 'WP_REST_Server' ) ) {
	// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- test stub.
	class WP_REST_Server {
		const READABLE   = 'GET';
		const CREATABLE  = 'POST';
		const EDITABLE   = 'POST, PUT, PATCH';
		const DELETABLE  = 'DELETE';
		const ALLMETHODS = 'GET, POST, PUT, PATCH, DELETE';
	}
}

if ( ! function_exists( 'current_user_can' ) ) {

	/**
	 * Every check is recorded in `cap_checks`. A meta capability asked about one object is
	 * answered from `object_caps` when a test sets it, in either shape: capability => object IDs
	 * (array( 'edit_post' => array( 7 ) )), or a list of 'capability:ID' entries
	 * (array( 'edit_post:12' )). Otherwise it comes from `caps`, where "edit_post:42" grants
	 * one object and the plain name grants all.
	 *
	 * @param string $capability Capability name.
	 * @param mixed  ...$args    The object ID of a meta capability.
	 * @return bool
	 */
	function current_user_can( $capability, ...$args ) {
		$GLOBALS['rtgodam_stub']['cap_checks'][] = array_merge( array( $capability ), $args );

		if ( isset( $args[0] ) && isset( $GLOBALS['rtgodam_stub']['object_caps'] ) ) {
			$object_caps = (array) $GLOBALS['rtgodam_stub']['object_caps'];

			if ( isset( $object_caps[ $capability ] ) && is_array( $object_caps[ $capability ] ) ) {
				return in_array( $args[0], $object_caps[ $capability ], true );
			}

			// A plain list (even an empty one) answers every object check.
			if ( array_values( $object_caps ) === $object_caps ) {
				return in_array( $capability . ':' . $args[0], $object_caps, true );
			}
		}

		$caps = isset( $GLOBALS['rtgodam_stub']['caps'] ) && is_array( $GLOBALS['rtgodam_stub']['caps'] )
			? $GLOBALS['rtgodam_stub']['caps']
			: array();

		if ( isset( $args[0] ) && is_scalar( $args[0] ) && in_array( $capability . ':' . $args[0], $caps, true ) ) {
			return true;
		}

		return in_array( $capability, $caps, true );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {

	/**
	 * @param mixed $data Data to encode.
	 * @return string|false
	 */
	function wp_json_encode( $data ) {
		return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {

	/**
	 * A WP_Error, or any error-like object exposing get_error_message().
	 *
	 * @param mixed $thing Value to test.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof \WP_Error || ( is_object( $thing ) && method_exists( $thing, 'get_error_message' ) );
	}
}

/*
 * The only wp_remote_* stubs in the suite. A test fakes a response one of two
 * ways, both on $GLOBALS['rtgodam_stub']:
 *  - `http`: a whole response, array( 'code' => 200, 'body' => '...' ), read
 *    back from the response itself (the Analytics proxy tests);
 *  - `remote_response`, with the status and body in `remote_code` and
 *    `remote_body` (the release-post tests).
 */
if ( ! function_exists( 'wp_remote_get' ) ) {

	/**
	 * @param string $url  Requested URL (recorded).
	 * @param array  $args Request args (recorded).
	 * @return mixed
	 */
	function wp_remote_get( $url, $args = array() ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.wp_remote_get_wp_remote_get
		$GLOBALS['rtgodam_stub']['last_remote_url']  = $url;
		$GLOBALS['rtgodam_stub']['last_remote_args'] = $args;
		if ( isset( $GLOBALS['rtgodam_stub']['http'] ) ) {
			return $GLOBALS['rtgodam_stub']['http'];
		}
		return $GLOBALS['rtgodam_stub']['remote_response'] ?? array();
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {

	/**
	 * @param mixed $response The fake response.
	 * @return int The response's own `code`, else `remote_code` (default 200).
	 */
	function wp_remote_retrieve_response_code( $response ) {
		if ( is_array( $response ) && isset( $response['code'] ) ) {
			return (int) $response['code'];
		}
		return (int) ( $GLOBALS['rtgodam_stub']['remote_code'] ?? 200 );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {

	/**
	 * @param mixed $response The fake response.
	 * @return string The response's own `body`, else `remote_body`.
	 */
	function wp_remote_retrieve_body( $response ) {
		if ( is_array( $response ) && isset( $response['body'] ) ) {
			return (string) $response['body'];
		}
		return (string) ( $GLOBALS['rtgodam_stub']['remote_body'] ?? '' );
	}
}

if ( ! function_exists( 'get_transient' ) ) {

	/**
	 * @param string $key Transient key.
	 * @return mixed False on a miss.
	 */
	function get_transient( $key ) {
		return $GLOBALS['rtgodam_stub']['transient'][ $key ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {

	/**
	 * @param string $key        Transient key.
	 * @param mixed  $value      Value to store.
	 * @param int    $expiration Kept under 'transient_expiration', for tests to read.
	 * @return true
	 */
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['rtgodam_stub']['transient'][ $key ]            = $value;
		$GLOBALS['rtgodam_stub']['transient_expiration'][ $key ] = $expiration;
		return true;
	}
}

/*
 * Hook registry and translation-recording stubs. These let the #465 guards
 * assert behaviour — which hook a callback lands on, and whether anything
 * translates while an early hook runs — rather than the shape of the source.
 */
require_once __DIR__ . '/stubs/hooks.php';
require_once __DIR__ . '/stubs/i18n.php';
// Shortcode registry and runner, so a test can register a shortcode and see whether
// text handed to do_shortcode() runs it. Loaded here so its do_shortcode() is the one
// that every test sees.
require_once __DIR__ . '/stubs/shortcode-runtime.php';
// HTTP / REST stubs for the Analytics microservice-proxy tests (fetch_top_videos
// / fetch_top_products): fake wp_remote_* responses + get_option, and minimal
// WP_REST_Request / WP_REST_Response so the proxy's error-vs-empty guard can be
// asserted without a WordPress test install.
require_once __DIR__ . '/stubs/class-wp-rest-request.php';
require_once __DIR__ . '/stubs/class-wp-rest-response.php';
require_once __DIR__ . '/stubs/wp-http-functions.php';
require_once __DIR__ . '/stubs/site-functions.php';
// Current-user, avatar and wp_remote_post stubs for the Engagement route tests.
require_once __DIR__ . '/stubs/engagement-functions.php';
// wp_image_matches_ratio() for the CDN image srcset tests.
require_once __DIR__ . '/stubs/image-functions.php';

// Version-compatibility checks read this. High enough that any add-on minimum
// passes, so tests exercising the incompatible branch raise their own minimum.
if ( ! defined( 'RTGODAM_VERSION' ) ) {
	define( 'RTGODAM_VERSION', '99.0.0' );
}

require_once dirname( __DIR__ ) . '/inc/traits/trait-singleton.php';
require_once dirname( __DIR__ ) . '/inc/classes/addons/class-abstract-addon.php';
require_once dirname( __DIR__ ) . '/inc/classes/addons/class-addon-registry.php';
require_once dirname( __DIR__ ) . '/inc/classes/wpforms/class-wpforms-integration.php';
require_once dirname( __DIR__ ) . '/inc/classes/fluentforms/class-init.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-base.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-video-editor.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-gf.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-analytics.php';

// Loaded for EngagementCommentPrivacyTest, which calls its public handlers on a
// constructor-less instance. Central and the WP user are stubbed per case.
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-engagement.php';

require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-onboarding-response.php';

// Loaded for its feature parser (ReleasePostFeatureParsingTest reaches
// parse_features_from_content() through reflection). The class extends the
// stubbed Base and touches WordPress only inside its route callback, so
// requiring the file runs no WP code.
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-release-post.php';

// Loaded for its media-type => MIME map, which RetranscodeMediaTypeMapTest reaches
// through reflection. The class extends the stubbed Base above and touches WordPress
// only inside its route callbacks, so requiring the file runs no WP code.
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-transcoding.php';

// Loaded for its route table, which AnalyticsRoutePermissionTest builds to check
// every route's permission callback. The class extends the stubbed Base and
// touches WordPress only inside its route callbacks, so requiring it runs no WP code.
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-analytics.php';

// Loaded for get_activities(), which SiteOriginTest drives with the stubs above.
// Requiring the file runs no WP code.
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-engagement.php';

// Loaded for the Dashboard widget's rules and summary shaping (DashboardWidgetTest).
// Each file only declares a class, so requiring them runs no WP code.
require_once dirname( __DIR__ ) . '/inc/classes/enums/class-api-key-status.php';
require_once dirname( __DIR__ ) . '/inc/classes/class-dashboard-widget.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-dashboard-widget-summary.php';

// Loaded for GodamTabAudioMimeTest: get_mime_type_for_job_type() through reflection on a
// constructor-less instance, and the static MIME helpers. Requiring the file only declares the class.
require_once dirname( __DIR__ ) . '/inc/classes/class-media-library-ajax.php';

if ( ! function_exists( 'wp_read_video_metadata' ) ) {

	/**
	 * Narrow stub for AudioOnlyUploadTypeTest: returns `$GLOBALS['rtgodam_stub']['video_metadata'][ $file ]`
	 * (an array with 'mime_type', or false; the string 'throw' throws a TypeError the way getID3
	 * does on some damaged files) and records each path read in
	 * `$GLOBALS['rtgodam_stub']['video_metadata_reads']`.
	 *
	 * @param string $file Path to the file.
	 * @return array|false
	 * @throws TypeError When the stubbed value is 'throw'.
	 */
	function wp_read_video_metadata( $file ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- stub mirroring the WP function.
		$GLOBALS['rtgodam_stub']['video_metadata_reads'][] = $file;

		if ( 'throw' === ( $GLOBALS['rtgodam_stub']['video_metadata'][ $file ] ?? null ) ) {
			throw new TypeError( 'Unsupported operand types: string + int' );
		}

		return $GLOBALS['rtgodam_stub']['video_metadata'][ $file ] ?? false;
	}
}

// Loaded for MediaFolderLockTest: the folder lock check, the lock rules on the taxonomy
// and the media-folder REST route guard. Each file only declares a class, so requiring
// them runs no WP code.
require_once __DIR__ . '/stubs/media-folder-functions.php';
require_once dirname( __DIR__ ) . '/inc/classes/media-library/class-media-folder-utils.php';
require_once dirname( __DIR__ ) . '/inc/classes/taxonomies/class-base.php';
require_once dirname( __DIR__ ) . '/inc/classes/taxonomies/class-media-folders.php';
require_once dirname( __DIR__ ) . '/inc/classes/rest-api/class-media-library.php';

// Helper functions under test (godam_is_supported_document). The file only
// declares functions plus a few guarded define()s, so it is safe to load here.
require_once dirname( __DIR__ ) . '/inc/helpers/custom-functions.php';
// The connection status helper, which the API key verification in admin/godam-transcoder-functions.php records into.
require_once dirname( __DIR__ ) . '/inc/classes/enums/class-connection-status.php';
require_once dirname( __DIR__ ) . '/inc/helpers/class-connection.php';

// Loaded for MapTrackerValidationTest: the static request-shape checks shared by
// Map_Tracker and the map-events REST route. Requiring the file only declares the
// class (the Singleton trait above is its only dependency), so no WP code runs.
require_once dirname( __DIR__ ) . '/inc/classes/class-map-tracker.php';

// Loaded so Map_Tracker::frontend_providers() can read the Marketo and HubSpot
// site-level on/off switches (MapTrackerProvidersTest, and the REST route in
// MapEventsTrackTest). Each file only declares the class, so no WP code runs.
require_once dirname( __DIR__ ) . '/inc/classes/class-marketo.php';
require_once dirname( __DIR__ ) . '/inc/classes/class-hubspot.php';
