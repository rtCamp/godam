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

// Uses top-level await, which Jest cannot parse. Nothing here needs it.
jest.mock( './masterSettings.js', () => ( { __esModule: true, default: class {} } ) );

/**
 * Observers created by the code under test, newest last.
 */
let observers = [];

/**
 * Minimal IntersectionObserver whose entries the test delivers by hand.
 */
class FakeIntersectionObserver {
	constructor( callback ) {
		this.callback = callback;
		this.observe = jest.fn();
		this.disconnect = jest.fn();
		observers.push( this );
	}

	scrollIntoView( intersectionRatio = 0.1 ) {
		this.callback( [ { intersectionRatio } ] );
	}
}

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
	const originalIntersectionObserver = window.IntersectionObserver;

	beforeEach( () => {
		observers = [];
		window.IntersectionObserver = FakeIntersectionObserver;
	} );

	afterEach( () => {
		window.IntersectionObserver = originalIntersectionObserver;
		document.body.innerHTML = '';
	} );

	describe( 'deferred metadata preload', () => {
		it( 'loads metadata once when the player scrolls into view', () => {
			const { instance, video, player } = createPlayer();
			instance.setupDeferredMetadataPreload();
			const [ observer ] = observers;

			observer.scrollIntoView( 0.05 );
			expect( player.load ).not.toHaveBeenCalled();

			observer.scrollIntoView();
			observer.scrollIntoView();

			expect( player.preload ).toHaveBeenCalledWith( 'metadata' );
			expect( video.getAttribute( 'preload' ) ).toBe( 'metadata' );
			expect( player.load ).toHaveBeenCalledTimes( 1 );
			expect( observer.disconnect ).toHaveBeenCalled();
		} );

		it( 'drops the observer as soon as playback starts', () => {
			const { instance, player } = createPlayer();
			instance.setupDeferredMetadataPreload();
			const [ observer ] = observers;

			player.trigger( 'play' );
			expect( observer.disconnect ).toHaveBeenCalledTimes( 1 );

			// An entry that was already queued when the observer was dropped.
			observer.scrollIntoView();
			expect( player.load ).not.toHaveBeenCalled();
		} );

		it( 'does not load when play() was called but its event has not fired yet', () => {
			const { instance, player } = createPlayer();
			instance.setupDeferredMetadataPreload();
			const [ observer ] = observers;

			player.paused.mockReturnValue( false );
			observer.scrollIntoView();

			expect( player.load ).not.toHaveBeenCalled();
			expect( observer.disconnect ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'quality selector setup', () => {
		it( 'forces a load while the video is idle', () => {
			const { instance, player } = createPlayer( 'metadata' );
			instance.setupQualitySelector();
			expect( player.load ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'does not load once playback was requested', () => {
			const { instance, player } = createPlayer( 'metadata' );
			player.paused.mockReturnValue( false );
			instance.setupQualitySelector();
			expect( player.load ).not.toHaveBeenCalled();
		} );

		it( 'does not load when playback replaced the deferred preload', () => {
			const { instance, player } = createPlayer();
			instance.setupDeferredMetadataPreload();
			player.paused.mockReturnValue( false );
			player.trigger( 'play' );

			instance.setupQualitySelector();

			expect( player.load ).not.toHaveBeenCalled();
		} );
	} );
} );
