<?php
/**
 * Which setup-check ("preflight") notices an administrator has closed.
 *
 * @see https://github.com/rtCamp/godam/pull/2465
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Groups the checks GoDAM Central flagged into problems, one notice each, and remembers
 * which of them each administrator closed.
 *
 * A failing check can leave new videos at "Processing", so closing a notice only hides it
 * for a while, for the administrator who closed it. It is kept per site, not in user meta:
 * user meta is shared by every site of a network, and a passing check has to clear it for
 * everyone at once.
 *
 * @since n.e.x.t
 */
class Preflight_Notices {

	/**
	 * Option with the closed notices: problem key => user ID => time it was closed.
	 *
	 * @since n.e.x.t
	 */
	const DISMISSED_OPTION_KEY = 'rtgodam-preflight-notices-dismissed';

	/**
	 * How long a closed notice stays hidden while the check still fails.
	 *
	 * @since n.e.x.t
	 */
	const HIDE_FOR = WEEK_IN_SECONDS;

	/**
	 * Turn the flagged checks into problems, one per notice.
	 *
	 * The callback checks share a cause (something between Central and this site is
	 * blocking the requests), so they make one problem, listed first. Every other check is
	 * a problem of its own.
	 *
	 * The status is part of the key, so a closed warning shows again once it fails.
	 *
	 * @since n.e.x.t
	 *
	 * @param array[] $issues Checks from rtgodam_get_preflight_issues().
	 *
	 * @return array[] Problems with a `key`, a `status` (`warn` or `fail`) and the `check`,
	 *                 which is null for the callback checks.
	 */
	public static function get_problems( $issues ) {
		$problems          = array();
		$callback_statuses = array();

		foreach ( $issues as $check ) {
			$id = (string) ( $check['id'] ?? '' );

			if ( 0 === strpos( $id, 'check_callback_' ) ) {
				$callback_statuses[] = $check['status'];
				continue;
			}

			$problems[] = array(
				'key'    => sanitize_key( ( '' !== $id ? $id : ( $check['label'] ?? '' ) ) . '-' . $check['status'] ),
				'status' => $check['status'],
				'check'  => $check,
			);
		}

		if ( ! empty( $callback_statuses ) ) {
			$status = in_array( 'fail', $callback_statuses, true ) ? 'fail' : 'warn';

			array_unshift(
				$problems,
				array(
					'key'    => 'check_callback-' . $status,
					'status' => $status,
					'check'  => null,
				)
			);
		}

		return $problems;
	}

	/**
	 * Whether the current user closed this problem's notice within the last HIDE_FOR seconds.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $key Problem key.
	 *
	 * @return bool
	 */
	public static function is_dismissed( $key ) {
		$dismissed = self::get_dismissed();

		return self::is_recent( $dismissed[ $key ][ get_current_user_id() ] ?? 0 );
	}

	/**
	 * Hide a problem's notice for the current user.
	 *
	 * Only a problem the site has right now can be closed, so a request can't fill the
	 * option with other keys.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $key Problem key.
	 *
	 * @return bool Whether the site has this problem, and so whether it was saved.
	 */
	public static function dismiss( $key ) {
		if ( ! in_array( $key, self::get_keys( rtgodam_get_preflight_issues() ), true ) ) {
			return false;
		}

		$dismissed = self::get_dismissed();

		$dismissed[ $key ]                          = array_filter( $dismissed[ $key ] ?? array(), array( __CLASS__, 'is_recent' ) );
		$dismissed[ $key ][ get_current_user_id() ] = time();

		update_option( self::DISMISSED_OPTION_KEY, $dismissed, false );

		return true;
	}

	/**
	 * Forget the closed notices of problems the site no longer has, for every user.
	 *
	 * Runs each time Central sends its checks, so a check that passes and later fails again
	 * shows its notice again, even if nobody opened wp-admin in between.
	 *
	 * @since n.e.x.t
	 *
	 * @param array[] $issues The checks Central flags now.
	 *
	 * @return void
	 */
	public static function forget_solved( $issues ) {
		$dismissed = self::get_dismissed();
		$remaining = array_intersect_key( $dismissed, array_flip( self::get_keys( $issues ) ) );

		if ( count( $remaining ) === count( $dismissed ) ) {
			return;
		}

		if ( empty( $remaining ) ) {
			delete_option( self::DISMISSED_OPTION_KEY );
		} else {
			update_option( self::DISMISSED_OPTION_KEY, $remaining, false );
		}
	}

	/**
	 * The keys of the problems these checks make.
	 *
	 * @since n.e.x.t
	 *
	 * @param array[] $issues Checks from rtgodam_get_preflight_issues().
	 *
	 * @return string[]
	 */
	private static function get_keys( $issues ) {
		return array_column( self::get_problems( $issues ), 'key' );
	}

	/**
	 * The saved closes.
	 *
	 * @since n.e.x.t
	 *
	 * @return array
	 */
	private static function get_dismissed() {
		$dismissed = get_option( self::DISMISSED_OPTION_KEY, array() );

		return is_array( $dismissed ) ? $dismissed : array();
	}

	/**
	 * Whether a close still hides its notice.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $closed_at When the notice was closed.
	 *
	 * @return bool
	 */
	private static function is_recent( $closed_at ) {
		return ( time() - (int) $closed_at ) < self::HIDE_FOR;
	}
}
