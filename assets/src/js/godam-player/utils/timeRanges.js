/**
 * Helpers for `[ start, end ]` time-range arrays (seconds).
 *
 * Used to keep playback that happened while a player was out of view and
 * auto-muted out of the heatmap (see managers/visibilityManager.js and
 * analytics.js `collectPlayedRanges()`).
 */

/**
 * Sort and merge overlapping or touching ranges.
 *
 * @param {Array<Array<number>>} ranges - `[ start, end ]` pairs.
 * @return {Array<Array<number>>} New merged, sorted array.
 */
export function mergeRanges( ranges ) {
	const sorted = ( ranges || [] )
		.filter( ( r ) => Array.isArray( r ) && r[ 1 ] > r[ 0 ] )
		.map( ( r ) => [ r[ 0 ], r[ 1 ] ] )
		.sort( ( a, b ) => a[ 0 ] - b[ 0 ] );

	const merged = [];
	sorted.forEach( ( range ) => {
		const last = merged[ merged.length - 1 ];
		if ( last && range[ 0 ] <= last[ 1 ] ) {
			last[ 1 ] = Math.max( last[ 1 ], range[ 1 ] );
		} else {
			merged.push( range );
		}
	} );
	return merged;
}

/**
 * Add one range to a list, keeping it merged.
 *
 * @param {Array<Array<number>>} ranges - Existing ranges.
 * @param {number}               start  - Range start.
 * @param {number}               end    - Range end.
 * @return {Array<Array<number>>} New merged array.
 */
export function addRange( ranges, start, end ) {
	return mergeRanges( [ ...( ranges || [] ), [ start, end ] ] );
}

/**
 * Remove every part of `ranges` covered by `remove`.
 *
 * @param {Array<Array<number>>} ranges - Ranges to keep from.
 * @param {Array<Array<number>>} remove - Ranges to cut out.
 * @return {Array<Array<number>>} New merged array.
 */
export function subtractRanges( ranges, remove ) {
	const cuts = mergeRanges( remove );
	let result = mergeRanges( ranges );

	cuts.forEach( ( [ cutStart, cutEnd ] ) => {
		const next = [];
		result.forEach( ( [ start, end ] ) => {
			if ( cutEnd <= start || cutStart >= end ) {
				next.push( [ start, end ] );
				return;
			}
			if ( cutStart > start ) {
				next.push( [ start, cutStart ] );
			}
			if ( cutEnd < end ) {
				next.push( [ cutEnd, end ] );
			}
		} );
		result = next;
	} );

	return result;
}

/**
 * Pieces shorter than this, left over after subtracting what was already sent,
 * are dropped instead of sent. Subtracting decimal seconds can leave slivers
 * such as `[ 19.9998, 20 ]`, and each one would cost a row on the server.
 */
export const MIN_RESEND_SECONDS = 0.5;

/**
 * The part of `ranges` that has not been sent yet.
 *
 * The heatmap is sent every time the tab is hidden. `player.played()` keeps
 * everything watched since the page loaded, so without this every send would
 * repeat what earlier sends already carried, one server row per range.
 *
 * With nothing sent yet, `ranges` is returned as it is, so the first send
 * is the same as before.
 *
 * @param {Array<Array<number>>} ranges - Everything watched so far.
 * @param {Array<Array<number>>} sent   - Ranges already sent (or being sent).
 * @return {Array<Array<number>>} Ranges still to send; empty when nothing is new.
 */
export function getUnsentRanges( ranges, sent ) {
	if ( ! Array.isArray( sent ) || sent.length === 0 ) {
		return ranges || [];
	}

	return subtractRanges( ranges, sent ).filter(
		( [ start, end ] ) => end - start >= MIN_RESEND_SECONDS,
	);
}

/**
 * Ranges a player has played where the visitor could see it.
 *
 * Starts from `player.played()` and removes seconds that only played while
 * the player was out of view (recorded by managers/visibilityManager.js in
 * `godamHiddenRanges` / `godamVisibleRanges`, e.g. with "Keep playing, muted").
 * Seconds that were also watched in view still count. Shared by the heatmap
 * (analytics.js) and the GTM tracker so both report the same playback.
 *
 * @param {Object} player - Video.js player.
 * @return {Array<Array<number>>} `[ start, end ]` pairs.
 */
export function getWatchedRanges( player ) {
	const played = player && typeof player.played === 'function' ? player.played() : null;
	const ranges = [];
	if ( played && typeof played.length === 'number' ) {
		for ( let i = 0; i < played.length; i++ ) {
			ranges.push( [ played.start( i ), played.end( i ) ] );
		}
	}

	const hidden = player?.godamHiddenRanges;
	if ( Array.isArray( hidden ) && hidden.length && ranges.length ) {
		const unseen = subtractRanges( hidden, player.godamVisibleRanges || [] );
		return subtractRanges( ranges, unseen );
	}

	return ranges;
}
