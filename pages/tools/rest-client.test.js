/**
 * The Tools page's axios client: it sends the REST nonce and, on an expired
 * nonce, refreshes it and retries the request once.
 */

/**
 * External dependencies
 */
import { AxiosError } from 'axios';

const EXPIRED = { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' };

describe( 'Tools restClient', () => {
	let restClient;
	let sent;

	/**
	 * Answer requests from `answers` in order: [ status, data ] pairs.
	 *
	 * @param {Array} answers The responses.
	 */
	const answer = ( answers ) => {
		restClient.defaults.adapter = jest.fn( async ( config ) => {
			sent.push( config.headers.get( 'X-WP-Nonce' ) );
			const [ status, data ] = answers.shift();
			const response = { status, data, headers: {}, config, statusText: '' };

			if ( status >= 400 ) {
				throw new AxiosError( 'failed', AxiosError.ERR_BAD_REQUEST, config, null, response );
			}

			return response;
		} );
	};

	beforeEach( () => {
		sent = [];
		window.ajaxurl = '/wp-admin/admin-ajax.php';
		window.godamRestRoute = { nonce: 'stale00000' };
		window.fetch = jest.fn().mockResolvedValue( { ok: true, text: () => Promise.resolve( 'f00d0123ab' ) } );

		// Fresh module state (the refreshed nonce) for each test.
		jest.isolateModules( () => {
			restClient = require( './rest-client' ).default;
		} );
	} );

	afterEach( () => {
		delete window.ajaxurl;
		delete window.godamRestRoute;
	} );

	it( 'sends the nonce', async () => {
		answer( [ [ 200, { ok: true } ] ] );

		const response = await restClient.get( '/wp-json/godam/v1/x' );

		expect( response.data ).toEqual( { ok: true } );
		expect( sent ).toEqual( [ 'stale00000' ] );
	} );

	it( 'refreshes an expired nonce and retries exactly once', async () => {
		answer( [ [ 403, EXPIRED ], [ 200, { ok: true } ] ] );

		const response = await restClient.post( '/wp-json/godam/v1/x', { id: 1 } );

		expect( response.data ).toEqual( { ok: true } );
		expect( sent ).toEqual( [ 'stale00000', 'f00d0123ab' ] );
		expect( window.fetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'stops after one retry', async () => {
		answer( [ [ 403, EXPIRED ], [ 403, EXPIRED ] ] );

		await expect( restClient.get( '/wp-json/godam/v1/x' ) ).rejects.toMatchObject( { response: { status: 403 } } );
		expect( sent ).toHaveLength( 2 );
	} );

	it( 'does not retry any other 403', async () => {
		answer( [ [ 403, { code: 'rest_forbidden' } ] ] );

		await expect( restClient.get( '/wp-json/godam/v1/x' ) ).rejects.toMatchObject( { response: { status: 403 } } );
		expect( sent ).toHaveLength( 1 );
		expect( window.fetch ).not.toHaveBeenCalled();
	} );
} );
