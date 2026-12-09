/**
 * Clipboard helper shared by admin pages, blocks and the front-end player.
 *
 * The async Clipboard API (`navigator.clipboard.writeText`) only exists in a
 * secure context (HTTPS or localhost). Sites served over plain HTTP have no
 * `navigator.clipboard` at all, so every copy button that relied on it alone
 * did nothing there. This helper uses the async API when it can and falls back
 * to the older hidden-textarea + `document.execCommand( 'copy' )` route
 * otherwise, or when the browser refuses the async write.
 *
 * `execCommand( 'copy' )` only works while the browser still treats the page as
 * handling a user gesture (a click or key press). Call this from the click
 * handler with the text already at hand: on an insecure page the fallback runs
 * synchronously, before this function returns its promise.
 *
 * Keep this file free of dependencies so the front-end bundles stay small.
 *
 * @since n.e.x.t
 */

/**
 * Where to put the hidden textarea.
 *
 * In fullscreen only the fullscreen element's subtree renders, so a textarea
 * on `document.body` would sit outside it and focusing it can fail or drop the
 * viewer out of fullscreen. Use the fullscreen element when there is one that
 * can hold children; a fullscreen `<video>` or `<iframe>` cannot, so those fall
 * back to the body, as does iOS's CSS-only player fullscreen.
 *
 * @since n.e.x.t
 *
 * @param {Document} ownerDocument The document to copy in.
 * @return {HTMLElement} The element to append the textarea to.
 */
function getCopyContainer( ownerDocument ) {
	const fullscreenElement = ownerDocument.fullscreenElement || ownerDocument.webkitFullscreenElement;
	if ( fullscreenElement && ! /^(VIDEO|AUDIO|IFRAME|IMG|CANVAS|EMBED|OBJECT)$/.test( fullscreenElement.tagName ) ) {
		return fullscreenElement;
	}
	return ownerDocument.body;
}

/**
 * Copy text through a hidden, read-only textarea and `execCommand( 'copy' )`.
 *
 * Restores focus and the page's previous selection afterwards, so keyboard
 * users stay where they were.
 *
 * @since n.e.x.t
 *
 * @param {string} text The text to copy.
 * @return {boolean} True when the browser reports the copy succeeded.
 */
export function copyWithExecCommand( text ) {
	if ( typeof document === 'undefined' || ! document.body || typeof document.execCommand !== 'function' ) {
		return false;
	}

	const ownerDocument = document.body.ownerDocument;
	const activeElement = ownerDocument.activeElement;
	const selection = ownerDocument.getSelection ? ownerDocument.getSelection() : null;
	const previousRange = selection && selection.rangeCount > 0 ? selection.getRangeAt( 0 ) : null;

	const field = ownerDocument.createElement( 'textarea' );
	field.value = text;
	field.setAttribute( 'readonly', '' );
	field.setAttribute( 'aria-hidden', 'true' );
	// Fixed and off-screen, so selecting it neither scrolls nor shows anything.
	field.style.position = 'fixed';
	field.style.top = '0';
	field.style.left = '-9999px';
	field.style.opacity = '0';
	getCopyContainer( ownerDocument ).appendChild( field );

	let copied = false;
	try {
		field.focus();
		field.select();
		field.setSelectionRange( 0, field.value.length );
		copied = document.execCommand( 'copy' );
	} catch ( error ) {
		copied = false;
	}

	field.remove();

	if ( activeElement && typeof activeElement.focus === 'function' ) {
		activeElement.focus();
	}
	if ( selection && previousRange ) {
		selection.removeAllRanges();
		selection.addRange( previousRange );
	}

	return !! copied;
}

/**
 * Copy text to the clipboard, on HTTPS and plain HTTP alike.
 *
 * Resolves (never rejects) with whether the text really reached the clipboard,
 * so callers can show "copied" only on success and an error otherwise.
 *
 * @since n.e.x.t
 *
 * @param {string} text The text to copy.
 * @return {Promise<boolean>} True when the copy succeeded.
 */
export function copyTextToClipboard( text ) {
	const value = String( text ?? '' );

	const canUseAsyncApi = typeof window !== 'undefined' &&
		window.isSecureContext &&
		typeof window.navigator?.clipboard?.writeText === 'function';

	if ( canUseAsyncApi ) {
		return window.navigator.clipboard.writeText( value ).then(
			() => true,
			() => copyWithExecCommand( value ),
		);
	}

	// Run the fallback now, inside the caller's user gesture.
	return Promise.resolve( copyWithExecCommand( value ) );
}
