/**
 * Pure helpers for the GoDAM Dashboard widget, kept apart so they can be unit tested.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Play counts that count as milestones, largest first.
 *
 * @type {number[]}
 */
export const PLAY_MILESTONES = [ 100000, 50000, 25000, 10000, 5000, 2500, 1000, 500, 250, 100 ];

/**
 * The largest play milestone a site has passed.
 *
 * @param {number} plays Lifetime plays.
 * @return {number} The milestone, or 0 below the first one.
 */
export function playsMilestone( plays ) {
	return PLAY_MILESTONES.find( ( milestone ) => plays >= milestone ) || 0;
}

/**
 * Bar heights as fractions of the busiest day, for a simple bar chart.
 *
 * @param {number[]} values Plays per day.
 * @return {number[]} Each value divided by the largest, or all zeros when every day is zero.
 */
export function scaleBars( values ) {
	const max = Math.max( 0, ...values );

	return values.map( ( value ) => ( max > 0 ? Math.max( 0, value ) / max : 0 ) );
}

/**
 * Round watch time to the largest unit that reads well: hours, then minutes.
 *
 * Ten hours or more rounds to whole hours; one to ten hours keeps one decimal;
 * under an hour rounds to whole minutes. No watch time reads as 0 minutes, and
 * any watch time reads as at least 1 minute.
 *
 * With `allowSeconds`, a single video's sub-minute watch time reads in whole
 * seconds instead, so a 1-second view is not rounded up to "1 minute watched",
 * which would overstate it on a per-video receipt. In that mode both seconds and
 * minutes are truncated, not rounded, so the receipt never reads more than the
 * time actually watched (any positive time still reads as at least 1 second).
 * The aggregate headline leaves this off: a total worth showing is always at
 * least a minute, and its minutes round to the nearest.
 *
 * @param {number}  seconds                      Watch time in seconds.
 * @param {Object}  [options]                    Options.
 * @param {boolean} [options.allowSeconds=false] Read a sub-minute time in seconds, not minutes.
 * @return {{amount: number, unit: string}} The rounded amount and 'hours', 'minutes' or 'seconds'.
 */
export function roundWatchTime( seconds, { allowSeconds = false } = {} ) {
	const hours = seconds / 3600;

	if ( hours >= 1 ) {
		return {
			amount: hours >= 10 ? Math.round( hours ) : Math.round( hours * 10 ) / 10,
			unit: 'hours',
		};
	}

	if ( ! ( seconds > 0 ) ) {
		return { amount: 0, unit: 'minutes' };
	}

	if ( allowSeconds && seconds < 60 ) {
		return { amount: Math.max( 1, Math.floor( seconds ) ), unit: 'seconds' };
	}

	// Per video, floor the minutes too so a 90-second view reads "1 minute", not
	// "2 minutes"; the aggregate headline rounds to the nearest minute.
	const minutes = allowSeconds ? Math.floor( seconds / 60 ) : Math.round( seconds / 60 );

	return { amount: Math.max( 1, minutes ), unit: 'minutes' };
}

/**
 * What the widget says when its numbers did not load.
 *
 * @param {Object|null} summary   The summary answer, or null when there was none.
 * @param {boolean}     canManage Whether the user can open GoDAM Settings.
 * @return {string} The message.
 */
export function failureMessage( summary, canManage ) {
	// An outage, too many key checks, or no response: none of them affects playback.
	if ( ! summary || [ 'microservice_error', 'rate_limited' ].includes( summary.errorType ) ) {
		return __( 'GoDAM analytics is unavailable right now. Your videos keep playing as usual.', 'godam' );
	}

	// The key was refused, or the site has no complete key saved.
	if ( [ 'invalid_key', 'missing_key' ].includes( summary.errorType ) ) {
		return canManage
			? __( 'GoDAM analytics could not load. Check the API key in GoDAM Settings.', 'godam' )
			: __( 'GoDAM analytics could not load. Ask a site administrator to check the API key in GoDAM Settings.', 'godam' );
	}

	if ( 'site_origin_unavailable' === summary.errorType ) {
		return canManage
			? __( 'GoDAM analytics could not load. Check the Site Address in Settings > General.', 'godam' )
			: __( 'GoDAM analytics could not load. Ask a site administrator to check the Site Address in Settings > General.', 'godam' );
	}

	return __( 'GoDAM analytics could not load right now.', 'godam' );
}
