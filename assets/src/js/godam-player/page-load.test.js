/**
 * A play only counts when the same page view also reported the page load of that
 * video (type 1) before its watch time (type 2). These tests drive the real
 * analytics bundle through its own events and check that every video a visitor can
 * see reports exactly one page load, first, and that a video nobody sees reports none.
 */

// Same reason as layer-analytics-runtime.test.js: point jest at the client build of
// @analytics/core, the one webpack bundles.
jest.mock( '@analytics/core', () => jest.requireActual( '@analytics/core/client' ) );

let observerCallback;
const observed = new Set();

class FakeIntersectionObserver {
	constructor( callback ) {
		observerCallback = callback;
	}
	observe( el ) {
		observed.add( el );
	}
	unobserve( el ) {
		observed.delete( el );
	}
}

// Report every observed element inside `root` as on screen, as the browser would.
// Like the browser, never report an element that is no longer in the page.
const scrollIntoView = ( root ) => {
	const entries = [ ...observed ]
		.filter( ( el ) => el.isConnected && root.contains( el ) )
		.map( ( target ) => ( { target, isIntersecting: true, intersectionRatio: 1 } ) );
	if ( entries.length ) {
		observerCallback( entries, { unobserve: ( el ) => observed.delete( el ) } );
	}
};

let nextVideoId = 500;

const videoMarkup = ( { id = nextVideoId++, jobId = `job${ id }` } = {} ) => {
	const video = document.createElement( 'video' );
	video.className = 'easydam-player video-js';
	video.setAttribute( 'data-id', String( id ) );
	video.setAttribute( 'data-job_id', jobId );
	video.setAttribute( 'data-instance-id', `video_${ id }` );
	return video;
};

// What video.js does to the <video>: wrap it in a div carrying the same attributes.
// On iPhone and iPad it also swaps the <video> for a copy and drops the original.
const startPlayer = ( video, { ios = false, wrapperAttributes = {} } = {} ) => {
	const wrapper = document.createElement( 'div' );
	[ ...video.attributes ].forEach( ( { name, value } ) => wrapper.setAttribute( name, value ) );
	Object.entries( wrapperAttributes ).forEach( ( [ name, value ] ) => wrapper.setAttribute( name, value ) );
	video.parentNode.insertBefore( wrapper, video );
	wrapper.appendChild( ios ? video.cloneNode( true ) : video );
	if ( ios ) {
		video.remove();
	}

	const handlers = {};
	const player = {
		ranges: [],
		el: () => wrapper,
		played: () => ( {
			length: player.ranges.length,
			start: ( i ) => player.ranges[ i ][ 0 ],
			end: ( i ) => player.ranges[ i ][ 1 ],
		} ),
		duration: () => 60,
		isDisposed: () => false,
		on: ( event, callback ) => {
			handlers[ event ] = callback;
		},
		trigger: ( event ) => handlers[ event ]?.(),
	};
	document.dispatchEvent( new CustomEvent( 'godamPlayerReady', { detail: { player, videoElement: video } } ) );
	return { player, wrapper };
};

const addToPage = ( video, parent = document.body ) => {
	parent.appendChild( video );
	return video;
};

const hideTab = () => {
	Object.defineProperty( document, 'visibilityState', { value: 'hidden', configurable: true } );
	document.dispatchEvent( new Event( 'visibilitychange' ) );
	Object.defineProperty( document, 'visibilityState', { value: 'visible', configurable: true } );
	document.dispatchEvent( new Event( 'visibilitychange' ) );
};

const bodies = () => global.fetch.mock.calls.map( ( call ) => JSON.parse( call[ 1 ].body ) );

// Events for one video, in the order they were sent: 'page load' or 'watched'.
const eventsFor = ( id, list = bodies() ) =>
	list.flatMap( ( body ) => {
		if ( body.type === 1 ) {
			return body.video_ids.filter( ( [ videoId, jobId ] ) => videoId === id || jobId === id ).map( () => 'page load' );
		}
		return body.type === 2 && ( body.video_id === id || body.job_id === id ) ? [ 'watched' ] : [];
	} );

beforeAll( () => {
	// The gallery flush API only exists inside a gallery iframe.
	window.history.pushState( {}, '', '/?godam_gallery=1' );
	window.IntersectionObserver = FakeIntersectionObserver;
	window.videoAnalyticsParams = { endpoint: 'https://analytics.test', token: 'acct-token' };
	global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
	jest.isolateModules( () => {
		require( './analytics' );
	} );
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
} );

beforeEach( () => {
	document.body.innerHTML = '';
	observed.clear();
	window.godamTrackedPlayers.clear();
	window.godamPageLoadQueue.length = 0;
	global.fetch = jest.fn( () => Promise.resolve( { ok: true } ) );
} );

describe( 'normal page', () => {
	it( 'sends one page load, before the watch time, and never a second one', () => {
		const video = addToPage( videoMarkup( { id: 101 } ) );
		const { player } = startPlayer( video );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 5 ] ];
		hideTab();
		expect( eventsFor( 101 ) ).toEqual( [ 'page load', 'watched' ] );

		scrollIntoView( document.body );
		document.dispatchEvent( new CustomEvent( 'godamPlayerReady', { detail: { player, videoElement: video } } ) );
		scrollIntoView( document.body );
		hideTab();
		expect( eventsFor( 101 ).filter( ( event ) => event === 'page load' ) ).toHaveLength( 1 );
	} );

	it( 'sends no page load for a video that is never on screen', () => {
		startPlayer( addToPage( videoMarkup( { id: 102 } ) ) );
		hideTab();
		expect( eventsFor( 102 ) ).toEqual( [] );
	} );
} );

describe( 'iPhone and iPad, where video.js replaces the <video>', () => {
	it( 'still sends exactly one page load, before the watch time', () => {
		const { player } = startPlayer( addToPage( videoMarkup( { id: 201 } ) ), { ios: true } );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 5 ] ];
		hideTab();
		scrollIntoView( document.body );
		hideTab();
		expect( eventsFor( 201 ).filter( ( event ) => event === 'page load' ) ).toHaveLength( 1 );
		expect( eventsFor( 201 )[ 0 ] ).toBe( 'page load' );
	} );

	it( 'sends neither a page load nor watch time for a player that opted out after video.js wrapped it', () => {
		const { player } = startPlayer( addToPage( videoMarkup( { id: 202 } ) ), {
			ios: true,
			wrapperAttributes: { 'data-godam-no-auto-analytics': '1' },
		} );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 5 ] ];
		hideTab();
		expect( eventsFor( 202 ) ).toEqual( [] );
	} );
} );

describe.each( [ [ 'desktop', false ], [ 'iPhone', true ] ] )( 'pop-up added after the page loaded (%s)', ( name, ios ) => {
	const base = ios ? 320 : 300;

	it( 'sends one page load once the pop-up is opened', () => {
		const popup = document.createElement( 'div' );
		document.body.appendChild( popup );
		const { player } = startPlayer( addToPage( videoMarkup( { id: base + 1 } ), popup ), { ios } );
		hideTab();
		expect( eventsFor( base + 1 ) ).toEqual( [] );

		scrollIntoView( popup );
		player.ranges = [ [ 0, 5 ] ];
		hideTab();
		expect( eventsFor( base + 1 ) ).toEqual( [ 'page load', 'watched' ] );
	} );

	it( 'sends nothing if the pop-up is never opened', () => {
		startPlayer( addToPage( videoMarkup( { id: base + 2 } ) ), { ios } );
		hideTab();
		expect( eventsFor( base + 2 ) ).toEqual( [] );
	} );
} );

describe( 'gallery pop-up closed before the page load was sent', () => {
	it( 'hands the page load to the gallery, ahead of the watch time, and does not send it again', () => {
		const { player } = startPlayer( addToPage( videoMarkup( { id: 401 } ) ) );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 0.6 ] ];

		const handedOver = window.godamGalleryFlushPayloads().map( ( payload ) => payload.body );
		expect( eventsFor( 401, handedOver ) ).toEqual( [ 'page load', 'watched' ] );
		expect( handedOver[ 0 ].visitor_timestamp ).toBeLessThanOrEqual( handedOver[ 1 ].visitor_timestamp );
		expect( handedOver[ 0 ].page_load_session_id ).toBe( handedOver[ 1 ].page_load_session_id );

		hideTab();
		expect( eventsFor( 401 ) ).toEqual( [] );
	} );

	it( 'hands over nothing without statistics consent, and does not keep the page load for later', () => {
		const { player } = startPlayer( addToPage( videoMarkup( { id: 402 } ) ) );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 0.6 ] ];

		window.wp_has_consent = () => false;
		expect( window.godamGalleryFlushPayloads() ).toEqual( [] );
		delete window.wp_has_consent;
		expect( window.godamPageLoadQueue ).toHaveLength( 0 );
	} );
} );

describe( 'player removed before the page load was sent', () => {
	it( 'sends the page load ahead of the watch time, once', () => {
		const { player } = startPlayer( addToPage( videoMarkup( { id: 501 } ) ) );
		scrollIntoView( document.body );
		player.ranges = [ [ 0, 0.6 ] ];
		player.trigger( 'dispose' );
		hideTab();
		expect( eventsFor( 501 ) ).toEqual( [ 'page load', 'watched' ] );
	} );
} );
