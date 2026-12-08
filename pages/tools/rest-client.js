/**
 * External dependencies
 */
import axios from 'axios';

/**
 * Internal dependencies
 */
import { getRestNonce, isInvalidNonceError, refreshRestNonce } from '../utils/rest-api';

/**
 * axios for the Tools page's REST requests.
 *
 * Sends the current REST nonce (see pages/utils/rest-api.js) and, when the nonce
 * has expired, fetches a fresh one and retries the request once. Long migrations
 * and retranscodes poll for longer than a nonce lives.
 */
const restClient = axios.create( {
	headers: { 'Content-Type': 'application/json' },
} );

restClient.interceptors.request.use( ( config ) => {
	const nonce = getRestNonce();

	if ( nonce ) {
		config.headers.set( 'X-WP-Nonce', nonce );
	}

	return config;
} );

restClient.interceptors.response.use( null, async ( error ) => {
	const { config, response } = error;

	if ( config && ! config.godamNonceRetried && isInvalidNonceError( response?.status, response?.data ) && ( await refreshRestNonce() ) ) {
		config.godamNonceRetried = true;

		return restClient( config );
	}

	throw error;
} );

export default restClient;
