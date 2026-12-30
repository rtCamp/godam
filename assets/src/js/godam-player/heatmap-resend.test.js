/**
 * The heatmap (type 2) is sent every time the tab is hidden, when the page
 * closes, when a player is disposed and when a gallery modal closes. Each send
 * must carry only the ranges not sent before for that player: the analytics
 * server stores one row per range and merges a page load's ranges itself, so a
 * repeat adds rows and no information. See rtCamp/godam#2430.
 *
 * Drives the real video-player analytics bundle through its own events.
 */

// Same reason as layer-analytics-runtime.test.js: point jest at the client build of
// @analytics/core, the one webpack bundles.
jest.mock( '@analytics/core', () => jest.requireActual( '@analytics/core/client' ) );

let nextVideoId = 100;

// A stub Video.js player whose played() ranges the test controls.
const makePlayer = ( ranges ) => {
	const handlers = {};
	const player = {
		ranges,
		played: () => ( {
			length: player.ranges.length,
			start: ( i ) => player.ranges[ i ][ 0 ],
			end: ( i ) => player.ranges[ i ][ 1 ],
		} ),
		duration: () => 120,
		isDisposed: () => false,
		on: ( event, cb ) => {
			handlers[ event ] = cb;
		},
		trigger: ( event ) => handlers[ event ] && handlers[ event ](),
	};
	return player;
};

// Put a video on the page and announce its player, like the player bundle does.
const addVideo = ( ranges = [] ) => {
	const videoId = nextVideoId++;
	const el = document.createElement( 'div' );
	el.className = 'easydam-player video-js';
	el.setAttribute( 'data-id', String( videoId ) );
	el.setAttribute( 'data-job_id', `job${ videoId }` );
	document.body.appendChild( el );
	const player = makePlayer( ranges );
	document.dispatchEvent( new CustomEvent( 'godamPlayerReady', { detail: { player, videoElement: el } } ) );
	return { player, el, videoId };
};

const setVisibility = ( state ) => {
	Object.defineProperty( document, 'visibilityState', { value: state, configurable: true } );
	document.dispatchEvent( new Event( 'visibilitychange' ) );
};

// Switch to another tab and back.
const hideTab = () => {
	setVisibility( 'hidden' );
	setVisibility( 'visible' );
};

// Flush pending promise callbacks (the fetch .then/.catch).
const settle = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

// Ranges of every type 2 request sent so far, in order.
const heatmapSends = ( videoId ) =>
	global.fetch.mock.calls
		.map( ( call ) => JSON.parse( call[ 1 ].body ) )
		.filter( ( body ) => body.type === 2 && ( ! videoId || body.video_id === videoId ) )
		.map( ( body ) => body.ranges );

beforeAll( () => {
	// The gallery flush API only exists inside a gallery iframe.
	window.history.pushState( {}, '', '/?godam_gallery=1' );
	window.videoAnalyticsParams = { endpoint: 'https://analytics.test', token: 'acct-token' };
	global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
	jest.isolateModules( () => {
		require( './analytics' );
	} );
	// Registers the godamPlayerReady listener.
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
} );

beforeEach( () => {
	window.godamTrackedPlayers.clear();
	global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
} );

afterEach( () => {
	document.body.innerHTML = '';
	delete window.navigator.webdriver;
} );

describe( 'heatmap sends only new ranges', () => {
	it( 'sends everything watched on the first tab switch', () => {
		const { videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
	} );

	it( 'sends only the part watched since the last tab switch', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 40 ] ];
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ], [ [ 20, 40 ] ] ] );
	} );

	it( 'sends nothing on a tab switch with no new playback', () => {
		const { videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		hideTab();
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
	} );

	it( 'sends only the new piece after a skip ahead', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 20 ], [ 60, 70 ] ];
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ], [ [ 60, 70 ] ] ] );
	} );

	it( 'sends only the new piece when a rewatch extends past what was sent', () => {
		const { player, videoId } = addVideo( [ [ 10, 30 ] ] );
		hideTab();
		// Rewound to 0 and watched up to 50.
		player.ranges = [ [ 0, 50 ] ];
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 10, 30 ] ], [ [ 0, 10 ], [ 30, 50 ] ] ] );
	} );

	it( 'drops a leftover under 0.5 s and sends it with the next real piece', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 20.3 ] ];
		hideTab();
		expect( heatmapSends( videoId ) ).toHaveLength( 1 );

		// The 0.3 s was not marked as sent, so it goes out with the next piece.
		player.ranges = [ [ 0, 25 ] ];
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ], [ [ 20, 25 ] ] ] );
	} );

	it( 'sends nothing on close after a tab switch with no new playback', () => {
		const { videoId } = addVideo( [ [ 0, 20 ] ] );
		setVisibility( 'hidden' );
		window.dispatchEvent( new Event( 'pagehide' ) );
		window.dispatchEvent( new Event( 'beforeunload' ) );
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
		setVisibility( 'visible' );
	} );

	it( 'sends only the new part on close after the visitor came back', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 35 ] ];
		window.dispatchEvent( new Event( 'pagehide' ) );
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ], [ [ 20, 35 ] ] ] );
	} );

	it( 'sends only the new part when the player is disposed', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 30 ] ];
		player.trigger( 'dispose' );
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ], [ [ 20, 30 ] ] ] );
	} );

	it( 'keeps each player separate', () => {
		const a = addVideo( [ [ 0, 10 ] ] );
		const b = addVideo( [ [ 5, 15 ] ] );
		hideTab();
		a.player.ranges = [ [ 0, 20 ] ];
		hideTab();
		expect( heatmapSends( a.videoId ) ).toEqual( [ [ [ 0, 10 ] ], [ [ 10, 20 ] ] ] );
		expect( heatmapSends( b.videoId ) ).toEqual( [ [ [ 5, 15 ] ] ] );
	} );

	it( 'sends the same ranges again after a failed request', async () => {
		const { videoId } = addVideo( [ [ 0, 20 ] ] );
		global.fetch = jest.fn( () => Promise.reject( new TypeError( 'Failed to fetch' ) ) );
		hideTab();
		await settle();

		global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
	} );

	it( 'sends the same ranges again after an error response', async () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		await settle();
		player.ranges = [ [ 0, 40 ] ];
		global.fetch = jest.fn( () => Promise.resolve( { ok: false, status: 503 } ) );
		hideTab();
		await settle();

		global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
		hideTab();
		// [0,20] went through earlier, so only [20,40] is retried.
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 20, 40 ] ] ] );
	} );

	it( 'gallery close hands over only the new part, and the iframe sends nothing more', () => {
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 30 ] ];

		const payloads = window.godamGalleryFlushPayloads();
		expect( payloads.map( ( p ) => p.body.ranges ) ).toEqual( [ [ [ 20, 30 ] ] ] );

		player.ranges = [ [ 0, 32 ] ];
		player.trigger( 'dispose' );
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
	} );
} );

describe( 'automated browsers', () => {
	it( 'sends no heatmap when navigator.webdriver is true', () => {
		Object.defineProperty( window.navigator, 'webdriver', { value: true, configurable: true } );
		const { player, videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		player.ranges = [ [ 0, 40 ] ];
		window.dispatchEvent( new Event( 'pagehide' ) );
		expect( heatmapSends( videoId ) ).toEqual( [] );
	} );

	it( 'sends no request of any type when navigator.webdriver is true', () => {
		Object.defineProperty( window.navigator, 'webdriver', { value: true, configurable: true } );
		addVideo( [ [ 0, 20 ] ] );
		hideTab();
		window.dispatchEvent( new Event( 'pagehide' ) );
		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	it( 'still sends when navigator.webdriver is false', () => {
		Object.defineProperty( window.navigator, 'webdriver', { value: false, configurable: true } );
		const { videoId } = addVideo( [ [ 0, 20 ] ] );
		hideTab();
		expect( heatmapSends( videoId ) ).toEqual( [ [ [ 0, 20 ] ] ] );
	} );
} );
