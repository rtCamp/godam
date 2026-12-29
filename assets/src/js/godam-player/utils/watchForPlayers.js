/**
 * Call back when the page's markup changes, at most once per frame.
 *
 * For pages that add players after the player script has run: page-builder
 * previews, and BuddyPress activity streams, which load posts over AJAX.
 *
 * @param {Function} onChange - Called after nodes are added or removed.
 */
export function watchForPlayers( onChange ) {
	if ( ! ( 'MutationObserver' in window ) ) {
		return;
	}

	let scheduled = false;
	const observer = new MutationObserver( () => {
		if ( scheduled ) {
			return;
		}
		scheduled = true;
		window.requestAnimationFrame( () => {
			scheduled = false;
			onChange();
		} );
	} );

	const startObserving = () => observer.observe( document.body, { childList: true, subtree: true } );
	if ( document.body ) {
		startObserving();
	} else {
		document.addEventListener( 'DOMContentLoaded', startObserving );
	}
}
