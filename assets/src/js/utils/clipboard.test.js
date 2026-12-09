/**
 * Unit tests for the shared clipboard helper.
 *
 * Plain-HTTP sites have no `navigator.clipboard`, so copy buttons must fall
 * back to `execCommand( 'copy' )` there, and report failure honestly.
 */

/**
 * Internal dependencies
 */
import { copyTextToClipboard } from './clipboard';

const setSecureContext = ( value ) => {
	Object.defineProperty( window, 'isSecureContext', { value, configurable: true } );
};

const setClipboard = ( clipboard ) => {
	Object.defineProperty( window.navigator, 'clipboard', { value: clipboard, configurable: true } );
};

describe( 'copyTextToClipboard', () => {
	let execCommand;

	beforeEach( () => {
		// jsdom has no execCommand; stand one in that records what was selected.
		execCommand = jest.fn( () => {
			execCommand.copiedText = document.activeElement?.value;
			return true;
		} );
		document.execCommand = execCommand;
	} );

	afterEach( () => {
		delete document.execCommand;
		setClipboard( undefined );
		setSecureContext( false );
	} );

	it( 'uses the async Clipboard API in a secure context', async () => {
		const writeText = jest.fn( () => Promise.resolve() );
		setSecureContext( true );
		setClipboard( { writeText } );

		await expect( copyTextToClipboard( 'hello' ) ).resolves.toBe( true );

		expect( writeText ).toHaveBeenCalledWith( 'hello' );
		expect( execCommand ).not.toHaveBeenCalled();
	} );

	it( 'falls back to execCommand synchronously on a plain-HTTP page', () => {
		setSecureContext( false );
		setClipboard( undefined );

		const result = copyTextToClipboard( '<!-- wp:godam/video /-->' );

		// The fallback must run inside the click, before the promise settles.
		expect( execCommand ).toHaveBeenCalledWith( 'copy' );
		expect( execCommand.copiedText ).toBe( '<!-- wp:godam/video /-->' );
		expect( document.querySelector( 'textarea' ) ).toBeNull();
		return expect( result ).resolves.toBe( true );
	} );

	it( 'falls back to execCommand when the async write is refused', async () => {
		const writeText = jest.fn( () => Promise.reject( new Error( 'NotAllowedError' ) ) );
		setSecureContext( true );
		setClipboard( { writeText } );

		await expect( copyTextToClipboard( 'fallback' ) ).resolves.toBe( true );

		expect( execCommand ).toHaveBeenCalledWith( 'copy' );
		expect( execCommand.copiedText ).toBe( 'fallback' );
	} );

	it( 'resolves false when the fallback copy fails', async () => {
		execCommand.mockReturnValue( false );

		await expect( copyTextToClipboard( 'nope' ) ).resolves.toBe( false );
	} );

	it( 'resolves false when execCommand throws', async () => {
		execCommand.mockImplementation( () => {
			throw new Error( 'SecurityError' );
		} );

		await expect( copyTextToClipboard( 'nope' ) ).resolves.toBe( false );
		expect( document.querySelector( 'textarea' ) ).toBeNull();
	} );

	it( 'resolves false when neither copy route exists', async () => {
		delete document.execCommand;

		await expect( copyTextToClipboard( 'nope' ) ).resolves.toBe( false );
	} );

	it( 'puts the textarea inside the fullscreen element, so fullscreen players can copy', async () => {
		const player = document.createElement( 'div' );
		document.body.appendChild( player );
		Object.defineProperty( document, 'fullscreenElement', { value: player, configurable: true } );
		execCommand.mockImplementation( () => {
			execCommand.parent = document.querySelector( 'textarea' )?.parentElement;
			return true;
		} );

		await expect( copyTextToClipboard( 'fullscreen' ) ).resolves.toBe( true );

		expect( execCommand.parent ).toBe( player );
		expect( player.querySelector( 'textarea' ) ).toBeNull();
		delete document.fullscreenElement;
		player.remove();
	} );

	it( 'falls back to the body when the fullscreen element is a video', async () => {
		const video = document.createElement( 'video' );
		document.body.appendChild( video );
		Object.defineProperty( document, 'fullscreenElement', { value: video, configurable: true } );
		execCommand.mockImplementation( () => {
			execCommand.parent = document.querySelector( 'textarea' )?.parentElement;
			return true;
		} );

		await expect( copyTextToClipboard( 'video' ) ).resolves.toBe( true );

		expect( execCommand.parent ).toBe( document.body );
		delete document.fullscreenElement;
		video.remove();
	} );

	it( 'gives focus back to the element that had it', async () => {
		const button = document.createElement( 'button' );
		document.body.appendChild( button );
		button.focus();

		await copyTextToClipboard( 'focus' );

		expect( document.activeElement ).toBe( button );
		button.remove();
	} );
} );
