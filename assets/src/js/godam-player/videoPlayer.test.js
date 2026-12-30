/**
 * Tests for when the player may call `load()`.
 *
 * `load()` resets the media element, so calling it after playback was requested
 * cancels that playback and leaves the video paused at 0 seconds.
 */

/**
 * External dependencies
 */
import videojs from 'video.js';

/**
 * Internal dependencies
 */
import GodamVideoPlayer from './videoPlayer.js';

// The settings menu is not part of these tests.
jest.mock( './masterSettings.js', () => ( { __esModule: true, default: class {} } ) );

/**
 * `networkState()` values of a media element.
 */
const NETWORK_EMPTY = 0;
const NETWORK_LOADING = 2;

/**
 * Build a GodamVideoPlayer around a stubbed Video.js player.
 *
 * @param {string} preload Preload mode from the video setup.
 * @return {Object} The instance, its video element and the stubbed player.
 */
function createPlayer( preload = 'none' ) {
	const video = document.createElement( 'video' );
	video.dataset.controls = JSON.stringify( { preload } );
	document.body.appendChild( video );

	const events = new videojs.EventTarget();
	const player = {
		one: ( ...args ) => events.one( ...args ),
		trigger: ( ...args ) => events.trigger( ...args ),
		paused: jest.fn( () => true ),
		readyState: jest.fn( () => 0 ),
		networkState: jest.fn( () => NETWORK_EMPTY ),
		preload: jest.fn(),
		load: jest.fn(),
		controlBar: { getChild: () => true },
	};

	const instance = new GodamVideoPlayer( video, {} );
	instance.player = player;
	instance.eventsManager = { onQualityLevelsAvailable: jest.fn() };

	return { instance, video, player };
}

describe( 'GodamVideoPlayer load() calls', () => {
	afterEach( () => {
		document.body.innerHTML = '';
	} );

	describe( 'quality selector setup', () => {
		it( 'forces a load while nothing is loading yet', () => {
			const { instance, player } = createPlayer( 'metadata' );
			instance.setupQualitySelector();
			expect( player.load ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'does not load again once the media is loading', () => {
			const { instance, player } = createPlayer( 'metadata' );
			player.networkState.mockReturnValue( NETWORK_LOADING );
			instance.setupQualitySelector();
			expect( player.load ).not.toHaveBeenCalled();
		} );

		it( 'does not load once playback was requested', () => {
			const { instance, player } = createPlayer( 'metadata' );
			player.paused.mockReturnValue( false );
			instance.setupQualitySelector();
			expect( player.load ).not.toHaveBeenCalled();
		} );

		it( 'never loads a Balanced video before play', () => {
			const { instance, player } = createPlayer( 'none' );
			instance.setupQualitySelector();
			expect( player.load ).not.toHaveBeenCalled();
			expect( player.preload ).not.toHaveBeenCalled();
		} );
	} );
} );
