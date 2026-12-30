/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * The one place GoDAM's admin scripts read the WordPress REST nonce from.
 *
 * Core's `wp-api-fetch` script keeps the current nonce in its nonce middleware and
 * replaces it from `apiFetch.nonceEndpoint` when a request fails with an expired
 * nonce. Requests that don't go through `apiFetch` (plain `fetch()` and RTK Query)
 * read the same nonce here, and refresh it the same way, so a tab left open past
 * the nonce lifetime keeps working.
 */

/**
 * A nonce fetched by refreshRestNonce() when core's nonce middleware isn't loaded.
 *
 * @type {string}
 */
let refreshedNonce = '';

/**
 * The refresh in progress, so concurrent failures share one request.
 *
 * @type {Promise<boolean>|null}
 */
let refreshing = null;

/**
 * The `wp_rest` nonce printed for the current screen, in the order it's preferred.
 *
 * @return {string} The nonce, or an empty string when the screen prints none.
 */
function localizedNonce() {
	return (
		window.godamRestRoute?.nonce ||
		window.videoData?.nonce ||
		window.MediaLibrary?.nonce ||
		window.godamOnboarding?.nonce ||
		window.godamMediaLibraryTour?.nonce ||
		window.godamTabCallback?.nonce ||
		window.transcoderSettings?.nonce ||
		window.wpApiSettings?.nonce ||
		''
	);
}

/**
 * The current REST nonce.
 *
 * @return {string} The nonce, or an empty string when there is none.
 */
export function getRestNonce() {
	return apiFetch?.nonceMiddleware?.nonce || refreshedNonce || localizedNonce();
}

/**
 * Where to ask for a fresh nonce: core's `rest-nonce` admin-ajax action.
 *
 * @return {string} The URL, or an empty string when it isn't known.
 */
function nonceEndpoint() {
	if ( apiFetch?.nonceEndpoint ) {
		return apiFetch.nonceEndpoint;
	}

	if ( window.ajaxurl ) {
		return `${ window.ajaxurl }?action=rest-nonce`;
	}

	return '';
}

/**
 * Replace an expired nonce with a fresh one, for every reader of getRestNonce()
 * and for core's apiFetch.
 *
 * @return {Promise<boolean>} Whether a fresh nonce was fetched.
 */
export function refreshRestNonce() {
	if ( ! refreshing ) {
		const endpoint = nonceEndpoint();

		if ( ! endpoint ) {
			return Promise.resolve( false );
		}

		refreshing = ( async () => {
			try {
				const response = await window.fetch( endpoint, { credentials: 'same-origin' } );

				if ( ! response.ok ) {
					return false;
				}

				const nonce = ( await response.text() ).trim();

				// admin-ajax answers `0` or `-1` when the visitor is signed out.
				if ( ! /^[a-f0-9]+$/i.test( nonce ) ) {
					return false;
				}

				refreshedNonce = nonce;

				if ( apiFetch?.nonceMiddleware ) {
					apiFetch.nonceMiddleware.nonce = nonce;
				}

				return true;
			} catch {
				return false;
			} finally {
				refreshing = null;
			}
		} )();
	}

	return refreshing;
}

/**
 * Whether a REST error body says the nonce has expired.
 *
 * @param {number} status HTTP status.
 * @param {*}      body   Parsed response body.
 * @return {boolean} Whether to refresh the nonce and retry.
 */
export function isInvalidNonceError( status, body ) {
	return 403 === status && 'rest_cookie_invalid_nonce' === body?.code;
}

/**
 * Whether a URL is on this site, so it may be sent the REST nonce.
 *
 * @param {string|URL|Request} input What was passed to fetch().
 * @return {boolean} Whether the request is same-origin.
 */
function isSameOrigin( input ) {
	try {
		const url = new URL( input?.url ?? input, window.location.href );

		return url.origin === window.location.origin;
	} catch {
		return false;
	}
}

/**
 * The caller's headers with the nonce added, in whichever form fetch() was given
 * them: a plain object, a Headers instance or an array of pairs.
 *
 * @param {Object|Headers|Array|undefined} headers The caller's headers.
 * @param {string}                         nonce   The REST nonce.
 * @return {Object|Headers} Headers that include `X-WP-Nonce`.
 */
function withNonce( headers, nonce ) {
	const isPlain = ! headers || ( ! Array.isArray( headers ) && 'function' !== typeof headers.forEach );

	if ( isPlain ) {
		return { ...headers, 'X-WP-Nonce': nonce };
	}

	const merged = new window.Headers( headers );
	merged.set( 'X-WP-Nonce', nonce );

	return merged;
}

/**
 * fetch() for this site's REST API: sends the current nonce, and when the nonce
 * has expired, fetches a fresh one and retries once.
 *
 * Resolves with the Response, as fetch() does, so callers keep their own
 * status and body handling.
 *
 * @param {string|URL} input     The URL.
 * @param {Object}     [options] fetch() options.
 * @return {Promise<Response>} The response.
 */
export async function restFetch( input, options = {} ) {
	const send = () => {
		const nonce = isSameOrigin( input ) ? getRestNonce() : '';
		const headers = nonce ? withNonce( options.headers, nonce ) : options.headers;

		return window.fetch( input, { credentials: 'same-origin', ...options, ...( headers ? { headers } : {} ) } );
	};

	const response = await send();

	if ( 403 !== response.status ) {
		return response;
	}

	let body;

	try {
		body = await response.clone().json();
	} catch {
		return response;
	}

	if ( ! isInvalidNonceError( response.status, body ) || ! ( await refreshRestNonce() ) ) {
		return response;
	}

	return send();
}
