/**
 * The admin scripts' one source of the REST nonce, and the refresh that keeps a tab
 * left open past the nonce lifetime working.
 */

/**
 * Internal dependencies
 */
import { getRestNonce, refreshRestNonce, restFetch } from './rest-api';

const sameOrigin = ( path ) => `${ window.location.origin }${ path }`;

const response = ( status, body ) => ( {
	status,
	ok: status >= 200 && status < 300,
	json: () => Promise.resolve( body ),
	text: () => Promise.resolve( typeof body === 'string' ? body : JSON.stringify( body ) ),
	clone() {
		return this;
	},
} );

const expired = () => response( 403, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' } );

describe( 'rest-api', () => {
	beforeEach( () => {
		window.ajaxurl = '/wp-admin/admin-ajax.php';
	} );

	afterEach( () => {
		delete window.godamRestRoute;
		delete window.wpApiSettings;
		delete window.videoData;
		delete window.ajaxurl;
	} );

	describe( 'getRestNonce', () => {
		it( 'prefers godamRestRoute over wpApiSettings', () => {
			window.godamRestRoute = { nonce: 'godam' };
			window.wpApiSettings = { nonce: 'core' };

			expect( getRestNonce() ).toBe( 'godam' );
		} );

		it( 'reads a page-specific nonce when godamRestRoute is absent', () => {
			window.videoData = { nonce: 'editor' };

			expect( getRestNonce() ).toBe( 'editor' );
		} );

		it( 'is empty when the screen prints no nonce', () => {
			expect( getRestNonce() ).toBe( '' );
		} );
	} );

	describe( 'restFetch', () => {
		it( 'sends the nonce to this site, keeping the caller’s headers', async () => {
			window.godamRestRoute = { nonce: 'abc123' };
			window.fetch = jest.fn().mockResolvedValue( response( 200, {} ) );

			await restFetch( sameOrigin( '/wp-json/godam/v1/x' ), { method: 'POST', headers: { 'Content-Type': 'application/json' } } );

			expect( window.fetch ).toHaveBeenCalledWith( sameOrigin( '/wp-json/godam/v1/x' ), {
				credentials: 'same-origin',
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': 'abc123' },
			} );
		} );

		it( 'keeps headers given as a Headers instance', async () => {
			const realHeaders = window.Headers;
			window.Headers = class {
				constructor( init ) {
					this.map = new Map( init instanceof window.Headers ? init.map : init );
				}
				set( key, value ) {
					this.map.set( key, value );
				}
				forEach( callback ) {
					this.map.forEach( callback );
				}
			};
			window.godamRestRoute = { nonce: 'abc123' };
			window.fetch = jest.fn().mockResolvedValue( response( 200, {} ) );

			await restFetch( sameOrigin( '/wp-json/godam/v1/x' ), { headers: new window.Headers( [ [ 'Content-Type', 'application/json' ] ] ) } );

			const sent = window.fetch.mock.calls[ 0 ][ 1 ].headers;
			expect( Object.fromEntries( sent.map ) ).toEqual( { 'Content-Type': 'application/json', 'X-WP-Nonce': 'abc123' } );
			window.Headers = realHeaders;
		} );

		it( 'never sends the nonce to another origin', async () => {
			window.godamRestRoute = { nonce: 'abc123' };
			window.fetch = jest.fn().mockResolvedValue( response( 200, {} ) );

			await restFetch( 'https://elsewhere.example/api' );

			expect( window.fetch.mock.calls[ 0 ][ 1 ].headers ).toBeUndefined();
		} );

		it( 'replaces an expired nonce and retries once', async () => {
			window.godamRestRoute = { nonce: 'stale' };
			window.fetch = jest.fn()
				.mockResolvedValueOnce( expired() )
				.mockResolvedValueOnce( response( 200, 'f00d0123ab' ) )
				.mockResolvedValueOnce( response( 200, { ok: true } ) );

			const result = await restFetch( sameOrigin( '/wp-json/godam/v1/x' ) );

			expect( result.status ).toBe( 200 );
			expect( window.fetch ).toHaveBeenCalledTimes( 3 );
			expect( window.fetch.mock.calls[ 1 ][ 0 ] ).toBe( '/wp-admin/admin-ajax.php?action=rest-nonce' );
			expect( window.fetch.mock.calls[ 2 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'f00d0123ab' );
			expect( getRestNonce() ).toBe( 'f00d0123ab' );
		} );

		it( 'returns the 403 when the visitor is signed out', async () => {
			window.godamRestRoute = { nonce: 'stale' };
			window.fetch = jest.fn()
				.mockResolvedValueOnce( expired() )
				.mockResolvedValueOnce( response( 400, '0' ) );

			const result = await restFetch( sameOrigin( '/wp-json/godam/v1/x' ) );

			expect( result.status ).toBe( 403 );
			expect( window.fetch ).toHaveBeenCalledTimes( 2 );
		} );

		it( 'does not refresh for any other 403', async () => {
			window.fetch = jest.fn().mockResolvedValue( response( 403, { code: 'rest_forbidden' } ) );

			const result = await restFetch( sameOrigin( '/wp-json/godam/v1/x' ) );

			expect( result.status ).toBe( 403 );
			expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'refreshRestNonce', () => {
		it( 'tries again later when no endpoint was known at first', async () => {
			delete window.ajaxurl;
			window.fetch = jest.fn().mockResolvedValue( response( 200, 'abcdef12' ) );

			expect( await refreshRestNonce() ).toBe( false );

			window.ajaxurl = '/wp-admin/admin-ajax.php';

			expect( await refreshRestNonce() ).toBe( true );
			expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'shares one request between concurrent callers', async () => {
			window.fetch = jest.fn().mockResolvedValue( response( 200, 'abcdef12' ) );

			const results = await Promise.all( [ refreshRestNonce(), refreshRestNonce() ] );

			expect( results ).toEqual( [ true, true ] );
			expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		} );
	} );
} );
