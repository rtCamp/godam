/**
 * Internal dependencies
 */
import { watchForPlayers } from './watchForPlayers';

const nextFrame = () => new Promise( ( resolve ) => setTimeout( resolve, 50 ) );

describe( 'watchForPlayers', () => {
	beforeEach( () => {
		document.body.innerHTML = '<div id="activity-stream"></div>';
	} );

	it( 'calls back when posts are added after load', async () => {
		const onChange = jest.fn();
		watchForPlayers( onChange );
		expect( onChange ).not.toHaveBeenCalled();

		document.getElementById( 'activity-stream' ).innerHTML = '<ul><li>post</li></ul>';
		await nextFrame();

		expect( onChange ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'calls back once for several changes in one frame, and again for later ones', async () => {
		const onChange = jest.fn();
		watchForPlayers( onChange );
		const stream = document.getElementById( 'activity-stream' );

		stream.append( document.createElement( 'p' ) );
		await Promise.resolve();
		stream.append( document.createElement( 'p' ) );
		await nextFrame();
		expect( onChange ).toHaveBeenCalledTimes( 1 );

		stream.append( document.createElement( 'p' ) );
		await nextFrame();
		expect( onChange ).toHaveBeenCalledTimes( 2 );
	} );
} );
