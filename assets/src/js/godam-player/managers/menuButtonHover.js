/**
 * MenuButtonHoverManager
 *
 * Opens the control bar menus (captions, settings) while the pointer is over
 * the button or its menu, and keeps a menu open once it was opened by a click
 * until it is closed by a second click, a click outside, Escape or picking an
 * option.
 *
 * Whether a menu was opened by a click is read from the Video.js MenuButton
 * itself (`buttonPressed_`, mirrored in `aria-expanded`). Keeping a separate
 * flag here let the two drift apart: after picking an option the menu looked
 * closed but was still "clicked open" here, so the next gear click closed it
 * again instead of opening it.
 */

/**
 * Video.js MenuButton components keyed by their wrapper element, so a menu
 * that is closed from another button can be unpressed as well.
 *
 * @type {WeakMap<HTMLElement, Object>}
 */
const menuButtonComponents = new WeakMap();

/**
 * Whether a keyboard event is the Escape key. Video.js 8.19 only checks the
 * legacy `Esc` value, so Escape never closed a menu.
 *
 * @param {KeyboardEvent} event Keyboard event.
 * @return {boolean} True for Escape.
 */
const isEscapeKey = ( event ) => event.key === 'Escape' || event.key === 'Esc';

class MenuButtonHoverManager {
	constructor( player ) {
		if ( player.godamMenuButtonHoverManager?.destroy ) {
			player.godamMenuButtonHoverManager.destroy();
		}

		this.player = player;
		this.cleanups = [];
		this.isDestroyed = false;

		// Add more menu button component names as needed
		this.menuButtons = [ 'SubsCapsButton', 'SettingsButton', 'CaptionsButton', 'SubtitlesButton' ];

		this.player.godamMenuButtonHoverManager = this;

		if ( typeof this.player.one === 'function' ) {
			this.player.one( 'dispose', () => this.destroy() );
		}

		this.init();
	}

	init() {
		this.menuButtons.forEach( ( buttonName ) => {
			const button = this.player.controlBar?.getChild( buttonName );
			let btnEl = button?.el();

			// Fallback to DOM search if component not found via getChild (common in Safari/iOS)
			if ( ! btnEl ) {
				const classMap = {
					SubsCapsButton: '.vjs-subs-caps-button',
					SettingsButton: '.vjs-settings-button',
					CaptionsButton: '.vjs-captions-button',
					SubtitlesButton: '.vjs-subtitles-button',
				};

				const className = classMap[ buttonName ] || null;

				if ( className ) {
					btnEl = this.player.el().querySelector( className );
				}
			}

			if ( ! btnEl ) {
				return;
			}

			// Avoid duplicate listeners when manager is initialized multiple times.
			if ( btnEl.dataset.menuHoverBound === 'true' ) {
				return;
			}
			btnEl.dataset.menuHoverBound = 'true';

			const component = button || this.findComponentByEl( btnEl );
			if ( component ) {
				menuButtonComponents.set( btnEl, component );
			}

			this.attachMenuListeners( btnEl, component );
		} );
	}

	/**
	 * Finds the control bar component that renders the given element.
	 *
	 * @since n.e.x.t
	 *
	 * @param {HTMLElement} el Menu button wrapper element.
	 * @return {Object|null} Video.js component, or null.
	 */
	findComponentByEl( el ) {
		const children = this.player.controlBar?.children?.() || [];
		return children.find( ( child ) => child?.el?.() === el ) || null;
	}

	attachMenuListeners( btnEl, component = null ) {
		let overBtn = false;
		let overMenu = false;
		const getMenuEl = () => btnEl.querySelector( '.vjs-menu' );
		// The real <button> inside the wrapper; Video.js toggles the menu on it.
		const getToggleEl = () => btnEl.querySelector( '.vjs-menu-button' );
		let currentMenuEl = null;
		const abortController = new AbortController();
		let menuObserver = null;

		// Opened by a click (or the keyboard), as Video.js sees it.
		const isPressed = () => {
			if ( component ) {
				return !! component.buttonPressed_;
			}
			return getToggleEl()?.getAttribute( 'aria-expanded' ) === 'true';
		};

		const isOpen = ( menuEl ) => isPressed() || menuEl.classList.contains( 'vjs-lock-showing' );

		const showMenu = ( menuEl ) => {
			menuEl.classList.remove( 'vjs-closing', 'vjs-hidden' );
			menuEl.style.display = 'block';
			menuEl.classList.add( 'vjs-lock-showing' );
			this.closeOtherMenus( menuEl );
		};

		const closeMenu = ( menuEl ) => {
			if ( component ) {
				if ( component.buttonPressed_ && typeof component.unpressButton === 'function' ) {
					component.unpressButton();
				}
			} else if ( isPressed() ) {
				// No component to unpress (found through the DOM fallback): click the
				// toggle so Video.js unpresses it, or `aria-expanded` stays "true" and
				// the next gear click would close the menu instead of opening it.
				getToggleEl()?.click();
			}
			btnEl.classList.remove( 'vjs-hover' );
			this.hideMenu( menuEl );
		};

		const update = () => {
			const menuEl = getMenuEl();
			// only hide if not hovered and not opened by a click
			if ( menuEl && ! overBtn && ! overMenu && ! isPressed() ) {
				this.hideMenu( menuEl );
			}
		};

		const ensureMenuHoverListeners = () => {
			const menuEl = getMenuEl();
			if ( ! menuEl || menuEl === currentMenuEl ) {
				return;
			}
			currentMenuEl = menuEl;

			menuEl.addEventListener( 'mouseenter', () => {
				overMenu = true;
				if ( ! isPressed() ) {
					showMenu( menuEl );
					// Keep button in hover state while interacting with menu
					btnEl.classList.add( 'vjs-hover' );
				}
			}, { signal: abortController.signal } );

			menuEl.addEventListener( 'mouseleave', () => {
				overMenu = false;
				btnEl.classList.remove( 'vjs-hover' );
				setTimeout( update, 500 );
			}, { signal: abortController.signal } );
		};

		// A click on the button itself. Video.js has already pressed or unpressed
		// the button (its listener sits on the inner <button>), so follow it.
		// Clicks on menu items never get here: Video.js stops them at the menu.
		btnEl.addEventListener( 'click', ( e ) => {
			const menuEl = getMenuEl();
			const toggleEl = getToggleEl();
			if ( ! menuEl || ! toggleEl || ! toggleEl.contains( e.target ) ) {
				return;
			}

			if ( isPressed() ) {
				showMenu( menuEl );
			} else {
				closeMenu( menuEl );
			}
		}, { signal: abortController.signal } );

		// Hover logic: only affects menus that were not opened by a click
		btnEl.addEventListener( 'mouseenter', () => {
			const menuEl = getMenuEl();
			overBtn = true;
			if ( menuEl && ! isPressed() ) {
				showMenu( menuEl );
				// Add vjs-hover class to button to maintain active state in Safari
				btnEl.classList.add( 'vjs-hover' );
			}
		}, { signal: abortController.signal } );

		btnEl.addEventListener( 'mouseleave', () => {
			overBtn = false;
			btnEl.classList.remove( 'vjs-hover' );
			setTimeout( update, 500 ); // small delay to allow moving between
		}, { signal: abortController.signal } );

		// Close on a click outside this button and its menu.
		document.addEventListener( 'click', ( e ) => {
			const menuEl = getMenuEl();
			if ( ! menuEl || ! isOpen( menuEl ) ) {
				return;
			}

			if ( ! btnEl.contains( e.target ) ) {
				closeMenu( menuEl );
			}
		}, { signal: abortController.signal } );

		// Close on Escape, and give focus back to the button if it was in the menu.
		// An Escape something else already handled (a layer or form over the
		// player) is left alone.
		document.addEventListener( 'keydown', ( e ) => {
			const menuEl = getMenuEl();
			if ( e.defaultPrevented || ! isEscapeKey( e ) || ! menuEl || ! isOpen( menuEl ) ) {
				return;
			}

			const hadFocus = btnEl.contains( btnEl.ownerDocument.activeElement );
			closeMenu( menuEl );

			if ( hadFocus ) {
				getToggleEl()?.focus();
			}
		}, { signal: abortController.signal } );

		// Bind menu hover listeners now and whenever Video.js swaps menu DOM.
		ensureMenuHoverListeners();
		menuObserver = new MutationObserver( () => {
			ensureMenuHoverListeners();
		} );
		menuObserver.observe( btnEl, { childList: true, subtree: true } );

		this.cleanups.push( () => {
			abortController.abort();
			menuObserver?.disconnect();
			menuObserver = null;
			menuButtonComponents.delete( btnEl );
			delete btnEl.dataset.menuHoverBound;
		} );
	}

	destroy() {
		if ( this.isDestroyed ) {
			return;
		}
		this.isDestroyed = true;

		this.cleanups.forEach( ( cleanup ) => cleanup() );
		this.cleanups = [];

		if ( this.player?.godamMenuButtonHoverManager === this ) {
			delete this.player.godamMenuButtonHoverManager;
		}
	}

	hideMenu( menuEl ) {
		// If menu removed or null, nothing to do
		if ( ! menuEl ) {
			return;
		}

		// Start fade-out
		menuEl.classList.add( 'vjs-closing' );
		menuEl.classList.remove( 'vjs-lock-showing' );

		// Wait for transition to finish, then reset display
		setTimeout( () => {
			if ( menuEl.classList.contains( 'vjs-closing' ) ) {
				menuEl.classList.remove( 'vjs-closing' );
				// Now it will animate from 0.5 → 0 (if your CSS has that)
				const onTransitionEnd = () => {
					if ( ! menuEl.classList.contains( 'vjs-lock-showing' ) ) {
						menuEl.style.display = '';
					}
					menuEl.removeEventListener( 'transitionend', onTransitionEnd );
				};
				menuEl.addEventListener( 'transitionend', onTransitionEnd );
			}
		}, 300 );
	}

	// Hide other menus when entering a new one, and unpress their buttons
	closeOtherMenus( currentMenu ) {
		document.querySelectorAll( '.vjs-menu' ).forEach( ( menu ) => {
			if ( menu !== currentMenu ) {
				const otherComponent = menuButtonComponents.get( menu.parentElement );
				if ( otherComponent?.buttonPressed_ && typeof otherComponent.unpressButton === 'function' ) {
					otherComponent.unpressButton();
				}

				menu.classList.remove( 'vjs-lock-showing' );
				menu.style.display = '';
			}
		} );
	}
}

export default MenuButtonHoverManager;
