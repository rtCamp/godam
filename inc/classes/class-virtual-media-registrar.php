<?php
/**
 * Register virtual media sites with GoDAM Central.
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;

/**
 * Class Virtual_Media_Registrar.
 */
class Virtual_Media_Registrar {

	use Singleton;

	/**
	 * Meta key where the virtual job id is stored.
	 *
	 * @var string
	 */
	const META_ORIGINAL_ID = '_godam_original_id';

	/**
	 * Meta marker to avoid repeated registrations: the address the site was
	 * registered with, or 1 from versions before 2.11.4.
	 *
	 * @var string
	 */
	const META_REGISTERED = '_godam_virtual_site_registered';

	/**
	 * Construct method.
	 */
	protected function __construct() {
		$this->setup_hooks();
	}

	/**
	 * Boot hooks.
	 *
	 * @return void
	 */
	protected function setup_hooks() {
		add_action( 'added_post_meta', array( $this, 'maybe_register_from_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'maybe_register_from_meta_change' ), 10, 3 );
		add_action( 'delete_attachment', array( $this, 'maybe_remove_virtual_media_site_on_delete' ) );

		// Async handlers dispatched by Action Scheduler.
		add_action( 'godam_async_register_virtual_media_site', array( $this, 'async_register_virtual_media_site' ), 10, 2 );
		add_action( 'godam_async_remove_virtual_media_site', array( $this, 'async_remove_virtual_media_site' ), 10, 3 );
	}

	/**
	 * If _godam_original_id meta is added/updated, attempt registration.
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 *
	 * @return void
	 */
	public function maybe_register_from_meta_change( $meta_id, $post_id, $meta_key ) {
		if ( self::META_ORIGINAL_ID !== $meta_key ) {
			return;
		}

		if ( 'attachment' !== get_post_type( $post_id ) ) { // godam-coverage-ignore -- maybe_register_from_meta_change(): added_post_meta/updated_post_meta fire for every post type; this is the type-routing check that filters down to attachments before schedule_register_virtual_media_site() (which wraps its own attachment-meta reads below) — not attachment data access itself.
			return;
		}

		$this->schedule_register_virtual_media_site( $post_id );
	}

	/**
	 * Enqueue an async Action Scheduler task to register the virtual media site.
	 * Guards against duplicate enqueues using the idempotency meta and AS pending-action check.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return void
	 */
	private function schedule_register_virtual_media_site( int $attachment_id ) {
		/**
		 * Fires before reading this attachment's registration-state meta, so
		 * integrations that centralize media on another site can switch
		 * context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		try {
			// Demo assets are shared/public GoDAM media seeded for the onboarding tours,
			// not this site's own uploads — don't register the site as a consumer.
			if ( get_post_meta( $attachment_id, 'rtgodam_is_demo_attachment', true ) ) {
				return;
			}

			$job_name = get_post_meta( $attachment_id, self::META_ORIGINAL_ID, true );
			// Bail early if there is nothing to register.
			if ( empty( $job_name ) ) {
				return;
			}

			// Already successfully registered — nothing to do.
			if ( get_post_meta( $attachment_id, self::META_REGISTERED, true ) ) {
				return;
			}
		} finally {
			do_action( 'rtgodam_after_attachment_lookup' );
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			// Avoid stacking duplicate pending actions for the same attachment.
			if ( ! as_has_scheduled_action( 'godam_async_register_virtual_media_site', array( $attachment_id, $job_name ) ) ) {
				as_enqueue_async_action( 'godam_async_register_virtual_media_site', array( $attachment_id, $job_name ) );
			}
		} else {
			// Action Scheduler unavailable — call synchronously.
			$this->async_register_virtual_media_site( $attachment_id, $job_name );
		}
	}

	/**
	 * Async Action Scheduler handler: perform the HTTP registration call.
	 *
	 * @param int    $attachment_id Attachment ID passed by Action Scheduler.
	 * @param string $job_name The original job name associated with this virtual media site.
	 *
	 * @return void
	 */
	public function async_register_virtual_media_site( $attachment_id, $job_name ) {
		$attachment_id = (int) $attachment_id;
		$result        = $this->register_site_for_attachment_if_needed( $attachment_id, $job_name );

		if ( is_wp_error( $result ) ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf(
					'GoDAM: Failed to register virtual media site for attachment %d (job: %s). Error: %s',
					$attachment_id,
					$job_name,
					$result->get_error_message()
				)
			);
		}
	}

	/**
	 * Register this site as a virtual media site for the attachment job if needed.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $job_name The original job name associated with this virtual media site.
	 *
	 * @return true|\WP_Error True if registration is successful or not needed, WP_Error if registration fails.
	 */
	public function register_site_for_attachment_if_needed( $attachment_id, $job_name ) {

		$api_key = get_option( 'rtgodam-api-key' );

		if ( empty( $api_key ) ) {
			return new \WP_Error( 'godam_missing_api_key', __( 'GoDAM API key is not configured on this site.', 'godam' ) );
		}

		if ( class_exists( '\\RTGODAM_Transcoder_Rest_Routes' ) ) {
			$callback_url = \RTGODAM_Transcoder_Rest_Routes::get_callback_url();
		} else {
			$callback_url = rest_url( 'godam/v1/transcoder-callback' );
		}

		$payload = array(
			'job_name'     => $job_name,
			'site_url'     => rtgodam_get_site_url(),
			'callback_url' => $callback_url,
			'api_key'      => $api_key,
		);

		if ( ! defined( 'RTGODAM_API_BASE' ) || empty( RTGODAM_API_BASE ) ) {
			return new \WP_Error( 'godam_missing_api_base', __( 'RTGODAM_API_BASE is not defined.', 'godam' ) );
		}

		$endpoint = trailingslashit( RTGODAM_API_BASE ) . 'api/method/godam_core.api.transcoder_job.add_virtual_media_site';

		$response = wp_remote_post(
			$endpoint,
			array(
				'method'  => 'POST',
				'timeout' => 10,  // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'godam_virtual_site_register_failed',
				__( 'Failed to connect to GoDAM Central.', 'godam' ),
				array(
					'error' => $response->get_error_message(),
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			return new \WP_Error(
				'godam_virtual_site_register_failed',
				__( 'Failed to register virtual media site with GoDAM Central.', 'godam' ),
				array(
					'http_code' => $code,
					'response'  => $body,
				)
			);
		}

		/**
		 * Fires before writing this attachment's registration-state meta, so
		 * integrations that centralize media on another site can switch
		 * context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		update_post_meta( $attachment_id, self::META_REGISTERED, $payload['site_url'] );
		do_action( 'rtgodam_after_attachment_lookup' );

		// Invalidate the cached job ids.
		delete_transient( 'rtgodam_virtual_media_job_ids' );

		return true;
	}

	/**
	 * When an attachment is deleted, if it has a _godam_original_id meta, call Central to remove the virtual media site.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function maybe_remove_virtual_media_site_on_delete( $post_id ) {
		$post_id = (int) $post_id;

		/**
		 * Fires before reading this (about-to-be-deleted) attachment's
		 * original-id and registration meta, so integrations that centralize media on
		 * another site can switch context first.
		 *
		 * @since 2.2.0
		 */
		do_action( 'rtgodam_before_attachment_lookup' );
		// Only for virtual media attachments.
		$job_name      = get_post_meta( $post_id, self::META_ORIGINAL_ID, true );
		$registered_as = (string) get_post_meta( $post_id, self::META_REGISTERED, true );
		do_action( 'rtgodam_after_attachment_lookup' );

		if ( empty( $job_name ) ) {
			return;
		}

		$job_name = (string) $job_name;

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			$args = array( $job_name, $post_id, $registered_as );
			if ( ! as_has_scheduled_action( 'godam_async_remove_virtual_media_site', $args ) ) {
				as_enqueue_async_action( 'godam_async_remove_virtual_media_site', $args );
			}
		} else {
			// Action Scheduler unavailable — call synchronously through the same handler.
			$this->async_remove_virtual_media_site( $job_name, $post_id, $registered_as );
		}
	}

	/**
	 * Async Action Scheduler handler: perform the HTTP removal call.
	 * Receives the meta values directly because post meta is already gone when this runs.
	 *
	 * @since 2.11.4 Added the `$registered_as` parameter.
	 *
	 * @param string $job_name      The original job name passed by Action Scheduler.
	 * @param int    $post_id       Optional attachment ID for richer fallback logging.
	 * @param string $registered_as Optional value of the META_REGISTERED marker.
	 *
	 * @return void
	 */
	public function async_remove_virtual_media_site( $job_name, $post_id = 0, $registered_as = '' ) {
		$result = $this->remove_virtual_media_site( (string) $job_name, (string) $registered_as );

		if ( is_wp_error( $result ) ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf(
					'GoDAM: Failed to remove virtual media site for job %s on delete of attachment %d. Error: %s',
					$job_name,
					$post_id,
					$result->get_error_message()
				)
			);
		}
	}

	/**
	 * Take this site off a job on GoDAM Central.
	 *
	 * Central matches the exact address. Before 2.11.4 a background job could register an
	 * https site as `http://`, so that address is removed too, unless the marker shows
	 * the media was registered with the address sent now.
	 *
	 * The marker is only compared, never sent: on a copy of the site it holds the
	 * original site's address, whose entry must stay.
	 *
	 * @param string $job_name      The original job name associated with this virtual media site.
	 * @param string $registered_as Value of the META_REGISTERED marker, empty if there is none.
	 * @return true|\WP_Error True if an address was removed, WP_Error if none was.
	 */
	private function remove_virtual_media_site( string $job_name, string $registered_as ) {
		$site_url = rtgodam_get_site_url();
		$http_url = get_site_url( null, '', 'http' );
		$result   = $this->request_removal( $job_name, $site_url );

		if ( $registered_as === $site_url || $http_url === $site_url ) {
			return $result;
		}

		return true === $this->request_removal( $job_name, $http_url ) ? true : $result;
	}

	/**
	 * Call GoDAM Central: remove_virtual_media_site
	 *
	 * @param string $job_name The original job name associated with this virtual media site.
	 * @param string $site_url Address to remove.
	 * @return true|\WP_Error True if removal is successful, WP_Error if it fails.
	 */
	private function request_removal( string $job_name, string $site_url ) {
		$api_key = get_option( 'rtgodam-api-key' );
		if ( empty( $api_key ) ) {
			return new \WP_Error( 'godam_missing_api_key', __( 'GoDAM API key is not configured on this site.', 'godam' ) );
		}

		if ( ! defined( 'RTGODAM_API_BASE' ) || empty( RTGODAM_API_BASE ) ) {
			return new \WP_Error( 'godam_missing_api_base', __( 'RTGODAM_API_BASE is not defined.', 'godam' ) );
		}

		$endpoint = trailingslashit( RTGODAM_API_BASE ) . 'api/method/godam_core.api.transcoder_job.remove_virtual_media_site';

		$payload = array(
			'job_name' => $job_name,
			'site_url' => $site_url,
			'api_key'  => $api_key,
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'method'  => 'POST',
				'timeout' => 5,  // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			return new \WP_Error(
				'godam_virtual_site_remove_failed',
				__( 'Failed to remove virtual media site from GoDAM Central.', 'godam' ),
				array(
					'http_code' => $code,
					'response'  => $body,
				)
			);
		}

		// Invalidate the cached job ids.
		delete_transient( 'rtgodam_virtual_media_job_ids' );

		return true;
	}
}
