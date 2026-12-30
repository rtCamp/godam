/**
 * Internal dependencies
 */
import PlayerManager from './managers/playerManager.js';

jest.mock( './managers/playerManager.js', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( './managers/modalManager.js', () => ( { getLightbox: jest.fn(), initLightboxUrlSync: jest.fn() } ) );
jest.mock( './lightboxTriggers.js', () => ( { initLightboxTriggers: jest.fn(), prepareTriggers: jest.fn() } ) );
jest.mock( './api/godam-api.js', () => ( {} ) );

const nextFrame = () => new Promise( ( resolve ) => setTimeout( resolve, 50 ) );

const loadFrontend = () => jest.isolateModules( () => require( './frontend.js' ) );

const addPost = ( attributes = '' ) => {
	document.getElementById( 'activity-stream' ).innerHTML = `<div class="easydam-player video-js" ${ attributes }></div>`;
	return nextFrame();
};

describe( 'players added after the page has loaded', () => {
	let initializePendingVideos;
	let observers;
	const RealObserver = window.MutationObserver;

	beforeEach( () => {
		document.body.innerHTML = '<div id="activity-stream"></div>';
		initializePendingVideos = jest.fn();
		PlayerManager.mockImplementation( () => ( { initializePendingVideos } ) );

		// Keep each test's observers, so they can be stopped before the next one.
		observers = [];
		window.MutationObserver = class extends RealObserver {
			constructor( callback ) {
				super( callback );
				observers.push( this );
			}
		};
	} );

	afterEach( () => {
		observers.forEach( ( observer ) => observer.disconnect() );
		window.MutationObserver = RealObserver;
		delete window.godamWatchForPlayers;
	} );

	it( 'starts them on a page that sets godamWatchForPlayers', async () => {
		window.godamWatchForPlayers = true;
		loadFrontend();
		expect( initializePendingVideos ).not.toHaveBeenCalled();

		await addPost();

		expect( initializePendingVideos ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does nothing when the new posts have no player left to start', async () => {
		window.godamWatchForPlayers = true;
		loadFrontend();

		await addPost( 'data-godam-initialized="true"' );

		expect( initializePendingVideos ).not.toHaveBeenCalled();
	} );

	it( 'does not watch any other page', async () => {
		loadFrontend();

		await addPost();

		expect( observers ).toHaveLength( 0 );
		expect( initializePendingVideos ).not.toHaveBeenCalled();
	} );
} );
