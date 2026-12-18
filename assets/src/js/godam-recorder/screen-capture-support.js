/**
 * Whether this browser can record the screen.
 *
 * Screen recording needs the Screen Capture API (`navigator.mediaDevices.getDisplayMedia`) and
 * `MediaRecorder`. Desktop browsers have both. Chrome, Firefox and WebView on Android do not
 * expose `getDisplayMedia`, and Safari on iOS before 27 does not either.
 *
 * `@uppy/screen-capture` makes the same check in its `install()`, but the Dashboard still shows
 * the plugin when it is named in its `plugins` option. Picking it then calls the missing API and
 * leaves a blank panel, so the recorder must not add the plugin at all when this returns false.
 *
 * Checks the feature, not the user agent, so a mobile browser that adds the API later gets
 * screen recording without a code change.
 *
 * @since n.e.x.t
 *
 * @param {Window} win The window to check. Defaults to the current window.
 * @return {boolean} True when the browser can record the screen.
 */
export const isScreenCaptureSupported = ( win = window ) => {
	const mediaDevices = win?.navigator?.mediaDevices;

	return 'function' === typeof win?.MediaRecorder &&
		'function' === typeof mediaDevices?.getDisplayMedia;
};
