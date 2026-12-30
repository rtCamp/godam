/**
 * Internal dependencies
 */
import './godam-player-sdk';

const PLAYER_ORIGIN = 'https://player.example.com';

describe( 'GoDAMPlayer messages', () => {
	let iframe;
	let otherIframe;

	const send = ( { source = iframe.contentWindow, origin = PLAYER_ORIGIN, data } ) =>
		window.dispatchEvent( new window.MessageEvent( 'message', { data, origin, source } ) );

	const ended = { type: 'godam:event', payload: { event: 'ended' } };

	const playerWithListener = ( options ) => {
		const player = new window.GoDAMPlayer( iframe, options );
		const onEnded = jest.fn();
		player.on( 'ended', onEnded );
		return { player, onEnded };
	};

	beforeEach( () => {
		iframe = document.createElement( 'iframe' );
		otherIframe = document.createElement( 'iframe' );
		document.body.append( iframe, otherIframe );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'passes on events from its own iframe', () => {
		const { player, onEnded } = playerWithListener();
		send( { data: { type: 'godam:ready' } } );
		send( { data: ended } );
		expect( player.isReady() ).toBe( true );
		expect( onEnded ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'ignores the same events from any other window', () => {
		const { player, onEnded } = playerWithListener();
		[ otherIframe.contentWindow, window, null ].forEach( ( source ) => {
			send( { source, data: { type: 'godam:ready' } } );
			send( { source, data: ended } );
		} );
		expect( player.isReady() ).toBe( false );
		expect( onEnded ).not.toHaveBeenCalled();
	} );

	it( 'resolves a command only with an answer from its own iframe', async () => {
		const { player } = playerWithListener();
		const postMessage = jest.spyOn( iframe.contentWindow, 'postMessage' ).mockImplementation( () => {} );
		const time = player.getCurrentTime();
		const { id } = postMessage.mock.calls[ 0 ][ 0 ];
		send( { source: otherIframe.contentWindow, data: { type: 'godam:getCurrentTime', id, payload: { time: 99 } } } );
		send( { data: { type: 'godam:getCurrentTime', id, payload: { time: 5 } } } );
		await expect( time ).resolves.toBe( 5 );
	} );

	it( 'keeps two players on one page apart', () => {
		const first = playerWithListener();
		const second = new window.GoDAMPlayer( otherIframe );
		const onSecondEnded = jest.fn();
		second.on( 'ended', onSecondEnded );
		send( { source: otherIframe.contentWindow, data: ended } );
		expect( first.onEnded ).not.toHaveBeenCalled();
		expect( onSecondEnded ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[ [ PLAYER_ORIGIN ], PLAYER_ORIGIN, true ],
		[ [ PLAYER_ORIGIN ], 'https://other.example.com', false ],
		[ [ '*.example.com' ], PLAYER_ORIGIN, true ],
		[ [ '*.example.com' ], 'https://a.b.example.com', true ],
		[ [ '*.example.com' ], 'https://example.com', true ],
		[ [ '*.example.com' ], 'https://notexample.com', false ],
		[ [ '*.example.com:8443' ], 'https://a.example.com:8443', true ],
		[ [ '*.example.com' ], 'null', false ],
	] )( 'with allowedOrigins %j, a message from %s is accepted: %s', ( allowedOrigins, origin, accepted ) => {
		const { onEnded } = playerWithListener( { allowedOrigins } );
		send( { origin, data: ended } );
		expect( onEnded ).toHaveBeenCalledTimes( accepted ? 1 : 0 );
	} );
} );
