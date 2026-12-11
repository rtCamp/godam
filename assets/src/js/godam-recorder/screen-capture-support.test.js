/**
 * Whether the browser can record the screen.
 *
 * Chrome, Firefox and WebView on Android, and Safari on iOS before 27, have `navigator.mediaDevices`
 * for the camera but no `getDisplayMedia`. The check must tell those apart from desktop browsers.
 */

/**
 * Internal dependencies
 */
import { isScreenCaptureSupported } from './screen-capture-support';

/**
 * A window with the given media features.
 *
 * @param {Object}  features                 Features.
 * @param {boolean} features.getDisplayMedia Whether `navigator.mediaDevices.getDisplayMedia` exists.
 * @param {boolean} features.mediaRecorder   Whether `MediaRecorder` exists.
 * @param {boolean} features.mediaDevices    Whether `navigator.mediaDevices` exists.
 * @return {Object} The fake window.
 */
const fakeWindow = ( { getDisplayMedia = true, mediaRecorder = true, mediaDevices = true } = {} ) => ( {
	MediaRecorder: mediaRecorder ? class {} : undefined,
	navigator: {
		mediaDevices: mediaDevices ? {
			getUserMedia: () => {},
			getDisplayMedia: getDisplayMedia ? () => {} : undefined,
		} : undefined,
	},
} );

describe( 'isScreenCaptureSupported', () => {
	it( 'is true on a desktop browser', () => {
		expect( isScreenCaptureSupported( fakeWindow() ) ).toBe( true );
	} );

	it( 'is false when the camera works but getDisplayMedia is missing, as on Android', () => {
		expect( isScreenCaptureSupported( fakeWindow( { getDisplayMedia: false } ) ) ).toBe( false );
	} );

	it( 'is false without MediaRecorder', () => {
		expect( isScreenCaptureSupported( fakeWindow( { mediaRecorder: false } ) ) ).toBe( false );
	} );

	it( 'is false without mediaDevices, as on a page served over plain http', () => {
		expect( isScreenCaptureSupported( fakeWindow( { mediaDevices: false } ) ) ).toBe( false );
	} );

	it( 'reads the current window by default', () => {
		// jsdom has neither MediaRecorder nor getDisplayMedia.
		expect( isScreenCaptureSupported() ).toBe( false );
	} );
} );
