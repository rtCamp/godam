/**
 * External dependencies
 */
import { fetchBaseQuery } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { getRestNonce, isInvalidNonceError, refreshRestNonce } from './rest-api';

/**
 * RTK Query base query for this site's REST API.
 *
 * fetchBaseQuery that sends the current REST nonce (see rest-api.js) on every
 * request and, when the nonce has expired, fetches a fresh one and retries once.
 *
 * @param {Object}   [options]                fetchBaseQuery options.
 * @param {Function} [options.prepareHeaders] Runs after the nonce is set.
 * @return {Function} The base query.
 */
export function restBaseQuery( { prepareHeaders, ...options } = {} ) {
	const baseQuery = fetchBaseQuery( {
		...options,
		prepareHeaders: ( headers, api ) => {
			const nonce = getRestNonce();

			if ( nonce ) {
				headers.set( 'X-WP-Nonce', nonce );
			}

			return prepareHeaders ? prepareHeaders( headers, api ) : headers;
		},
	} );

	return async ( args, api, extraOptions ) => {
		const result = await baseQuery( args, api, extraOptions );

		if ( isInvalidNonceError( result.error?.status, result.error?.data ) && ( await refreshRestNonce() ) ) {
			return baseQuery( args, api, extraOptions );
		}

		return result;
	};
}
