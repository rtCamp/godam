/**
 * The RTK Query base query every admin API uses: it sends the REST nonce and,
 * on an expired nonce, refreshes it and retries exactly once.
 */

/**
 * jsdom has no Fetch API classes. These cover what fetchBaseQuery uses for a
 * GET with a JSON response.
 */
class StubHeaders {
	constructor( init = {} ) {
		this.map = new Map();
		const entries = init instanceof StubHeaders ? init.map : Object.entries( init );
		for ( const [ key, value ] of entries ) {
			this.set( key, value );
		}
	}
	set( key, value ) {
		this.map.set( key.toLowerCase(), String( value ) );
	}
	get( key ) {
		return this.map.get( key.toLowerCase() ) ?? null;
	}
	has( key ) {
		return this.map.has( key.toLowerCase() );
	}
	delete( key ) {
		this.map.delete( key.toLowerCase() );
	}
	forEach( callback ) {
		this.map.forEach( ( value, key ) => callback( value, key, this ) );
	}
}

class StubRequest {
	constructor( url, config = {} ) {
		Object.assign( this, config );
		this.url = url;
		this.headers = new StubHeaders( config.headers );
	}
	clone() {
		return new StubRequest( this.url, this );
	}
}

class StubResponse {
	constructor( body, status = 200 ) {
		this.body = body;
		this.status = status;
		this.ok = status >= 200 && status < 300;
		this.headers = new StubHeaders( { 'content-type': 'application/json' } );
	}
	clone() {
		return new StubResponse( this.body, this.status );
	}
	async text() {
		return this.body;
	}
	async json() {
		return JSON.parse( this.body );
	}
}

const EXPIRED = JSON.stringify( { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' } );
const NONCE_URL = '/wp-admin/admin-ajax.php?action=rest-nonce';

const api = () => ( {
	signal: new AbortController().signal,
	dispatch: jest.fn(),
	getState: () => ( {} ),
	abort: jest.fn(),
	endpoint: 'test',
	type: 'query',
	extra: undefined,
} );

describe( 'restBaseQuery', () => {
	let restBaseQuery;
	let requests;

	/**
	 * Answer REST requests from `restAnswers` in order, and the nonce endpoint
	 * with `nonceAnswer`.
	 *
	 * @param {Array}        restAnswers [ body, status ] pairs.
	 * @param {StubResponse} nonceAnswer The nonce endpoint's response.
	 */
	const answer = ( restAnswers, nonceAnswer = new StubResponse( 'f00d0123ab' ) ) => {
		global.fetch = jest.fn( async ( request ) => {
			if ( NONCE_URL === request ) {
				return nonceAnswer;
			}

			requests.push( request );
			const [ body, status ] = restAnswers.shift();

			return new StubResponse( body, status );
		} );
	};

	beforeEach( () => {
		requests = [];
		global.Headers = StubHeaders;
		global.Request = StubRequest;
		global.Response = StubResponse;
		window.ajaxurl = '/wp-admin/admin-ajax.php';
		window.godamRestRoute = { nonce: 'stale00000' };

		// Fresh module state (the refreshed nonce) for each test.
		jest.isolateModules( () => {
			( { restBaseQuery } = require( './rest-base-query' ) );
		} );
	} );

	afterEach( () => {
		delete window.ajaxurl;
		delete window.godamRestRoute;
	} );

	it( 'sends the nonce and keeps the caller’s prepareHeaders', async () => {
		answer( [ [ '{"ok":true}', 200 ] ] );
		const baseQuery = restBaseQuery( {
			baseUrl: 'https://example.test/wp-json/',
			prepareHeaders: ( headers ) => {
				headers.set( 'Content-Type', 'application/json' );
				return headers;
			},
		} );

		const result = await baseQuery( 'godam/v1/x', api(), {} );

		expect( result.data ).toEqual( { ok: true } );
		expect( requests[ 0 ].headers.get( 'X-WP-Nonce' ) ).toBe( 'stale00000' );
		expect( requests[ 0 ].headers.get( 'Content-Type' ) ).toBe( 'application/json' );
	} );

	it( 'refreshes an expired nonce and retries exactly once', async () => {
		answer( [ [ EXPIRED, 403 ], [ '{"ok":true}', 200 ] ] );
		const baseQuery = restBaseQuery( { baseUrl: 'https://example.test/wp-json/' } );

		const result = await baseQuery( 'godam/v1/x', api(), {} );

		expect( result.data ).toEqual( { ok: true } );
		expect( requests ).toHaveLength( 2 );
		expect( requests[ 1 ].headers.get( 'X-WP-Nonce' ) ).toBe( 'f00d0123ab' );
	} );

	it( 'returns the error when the retry also fails', async () => {
		answer( [ [ EXPIRED, 403 ], [ EXPIRED, 403 ] ] );
		const baseQuery = restBaseQuery( { baseUrl: 'https://example.test/wp-json/' } );

		const result = await baseQuery( 'godam/v1/x', api(), {} );

		expect( result.error.status ).toBe( 403 );
		expect( requests ).toHaveLength( 2 );
	} );

	it( 'does not retry any other 403', async () => {
		answer( [ [ JSON.stringify( { code: 'rest_forbidden' } ), 403 ] ] );
		const baseQuery = restBaseQuery( { baseUrl: 'https://example.test/wp-json/' } );

		const result = await baseQuery( 'godam/v1/x', api(), {} );

		expect( result.error.status ).toBe( 403 );
		expect( requests ).toHaveLength( 1 );
		expect( global.fetch ).not.toHaveBeenCalledWith( NONCE_URL, expect.anything() );
	} );

	it( 'does not retry when no fresh nonce can be fetched', async () => {
		answer( [ [ EXPIRED, 403 ] ], new StubResponse( '0', 400 ) );
		const baseQuery = restBaseQuery( { baseUrl: 'https://example.test/wp-json/' } );

		const result = await baseQuery( 'godam/v1/x', api(), {} );

		expect( result.error.status ).toBe( 403 );
		expect( requests ).toHaveLength( 1 );
	} );
} );
