/**
 * Internal dependencies
 */
import MenuButtonHoverManager from './menuButtonHover';

/**
 * Minimal Video.js MenuButton stub: a wrapper with an inner toggle <button>
 * and a `.vjs-menu`, plus the pressed state Video.js keeps for it.
 *
 * Clicking the toggle flips the pressed state first, like Video.js does
 * (its listener sits on the inner button, so it runs before the wrapper's).
 *
 * @param {string} className Wrapper class, e.g. `vjs-settings-button`.
 * @return {Object} The stub component.
 */
const createMenuButton = ( className ) => {
	const wrapper = document.createElement( 'div' );
	wrapper.className = `vjs-menu-button vjs-menu-button-popup vjs-control ${ className }`;

	const toggle = document.createElement( 'button' );
	toggle.className = 'vjs-menu-button vjs-button';
	toggle.setAttribute( 'aria-expanded', 'false' );

	const menu = document.createElement( 'div' );
	menu.className = 'vjs-menu';
	const item = document.createElement( 'li' );
	item.className = 'vjs-menu-item';
	menu.appendChild( item );

	wrapper.append( toggle, menu );

	const component = {
		buttonPressed_: false,
		el: () => wrapper,
		toggle,
		menu,
		item,
		pressButton() {
			this.buttonPressed_ = true;
			menu.classList.add( 'vjs-lock-showing' );
			toggle.setAttribute( 'aria-expanded', 'true' );
		},
		unpressButton: jest.fn( function() {
			this.buttonPressed_ = false;
			menu.classList.remove( 'vjs-lock-showing' );
			toggle.setAttribute( 'aria-expanded', 'false' );
		} ),
	};

	toggle.addEventListener( 'click', () => {
		if ( component.buttonPressed_ ) {
			component.unpressButton();
		} else {
			component.pressButton();
		}
	} );

	return component;
};

/**
 * Player stub with a control bar holding the given menu buttons.
 *
 * @param {Object} buttons Map of component name to stub component.
 * @return {Object} The stub player.
 */
const createPlayer = ( buttons ) => {
	const root = document.createElement( 'div' );
	Object.values( buttons ).forEach( ( button ) => root.appendChild( button.el() ) );
	document.body.appendChild( root );

	return {
		el: () => root,
		one: jest.fn(),
		controlBar: {
			getChild: ( name ) => buttons[ name ] || null,
			children: () => Object.values( buttons ),
		},
	};
};

const pressEscape = () => {
	document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
};

describe( 'MenuButtonHoverManager', () => {
	let settings;
	let captions;
	let manager;

	beforeEach( () => {
		jest.useFakeTimers();
		settings = createMenuButton( 'vjs-settings-button' );
		captions = createMenuButton( 'vjs-subs-caps-button' );
		manager = new MenuButtonHoverManager( createPlayer( { SettingsButton: settings, SubsCapsButton: captions } ) );
	} );

	afterEach( () => {
		manager.destroy();
		document.body.innerHTML = '';
		jest.useRealTimers();
	} );

	it( 'opens on a click of the button and closes on a second click', () => {
		settings.toggle.click();
		expect( settings.buttonPressed_ ).toBe( true );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );

		settings.toggle.click();
		expect( settings.buttonPressed_ ).toBe( false );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );

	it( 'opens again on the next click after the menu was closed from outside the manager', () => {
		settings.toggle.click();

		// Picking an option closes the menu through Video.js, not this manager.
		settings.unpressButton();

		settings.toggle.click();
		expect( settings.buttonPressed_ ).toBe( true );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );

	it( 'closes and unpresses on a click outside', () => {
		settings.toggle.click();

		document.body.click();

		expect( settings.unpressButton ).toHaveBeenCalled();
		expect( settings.buttonPressed_ ).toBe( false );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );

	it( 'does not close on a click inside the menu', () => {
		settings.toggle.click();

		settings.item.click();

		expect( settings.buttonPressed_ ).toBe( true );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );

	it( 'closes on Escape and gives focus back to the button', () => {
		settings.toggle.click();
		settings.item.tabIndex = -1;
		settings.item.focus();

		pressEscape();

		expect( settings.buttonPressed_ ).toBe( false );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
		expect( document.activeElement ).toBe( settings.toggle );
	} );

	it( 'closes a hover-opened menu on Escape', () => {
		settings.el().dispatchEvent( new MouseEvent( 'mouseenter' ) );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );

		pressEscape();

		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );

	it( 'keeps a click-opened menu open when the pointer leaves', () => {
		settings.el().dispatchEvent( new MouseEvent( 'mouseenter' ) );
		settings.toggle.click();
		settings.el().dispatchEvent( new MouseEvent( 'mouseleave' ) );
		jest.advanceTimersByTime( 1000 );

		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );

	it( 'closes a hover-opened menu when the pointer leaves', () => {
		settings.el().dispatchEvent( new MouseEvent( 'mouseenter' ) );
		settings.el().dispatchEvent( new MouseEvent( 'mouseleave' ) );
		jest.advanceTimersByTime( 1000 );

		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );

	it( 'leaves the menu open when something else already handled Escape', () => {
		settings.toggle.click();

		const event = new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } );
		event.preventDefault();
		document.dispatchEvent( event );

		expect( settings.buttonPressed_ ).toBe( true );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );

	it( 'unpresses the other menu button when another menu opens', () => {
		settings.toggle.click();

		captions.toggle.click();

		expect( settings.buttonPressed_ ).toBe( false );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
		expect( captions.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );
} );

describe( 'MenuButtonHoverManager without a component (DOM fallback)', () => {
	let settings;
	let manager;

	beforeEach( () => {
		jest.useFakeTimers();
		settings = createMenuButton( 'vjs-settings-button' );

		// The control bar knows no component, so the manager finds the button
		// through the DOM and can only read `aria-expanded`.
		const player = createPlayer( { SettingsButton: settings } );
		player.controlBar.getChild = () => null;
		player.controlBar.children = () => [];
		manager = new MenuButtonHoverManager( player );
	} );

	afterEach( () => {
		manager.destroy();
		document.body.innerHTML = '';
		jest.useRealTimers();
	} );

	it( 'unpresses through the toggle on a click outside, so the next click opens the menu', () => {
		settings.toggle.click();
		expect( settings.toggle.getAttribute( 'aria-expanded' ) ).toBe( 'true' );

		document.body.click();
		expect( settings.toggle.getAttribute( 'aria-expanded' ) ).toBe( 'false' );

		settings.toggle.click();
		expect( settings.toggle.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( true );
	} );

	it( 'unpresses through the toggle on Escape', () => {
		settings.toggle.click();

		pressEscape();

		expect( settings.toggle.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );

	it( 'hides the menu on hover-out again after it was closed', () => {
		settings.toggle.click();
		pressEscape();

		settings.el().dispatchEvent( new MouseEvent( 'mouseenter' ) );
		settings.el().dispatchEvent( new MouseEvent( 'mouseleave' ) );
		jest.advanceTimersByTime( 1000 );

		expect( settings.menu.classList.contains( 'vjs-lock-showing' ) ).toBe( false );
	} );
} );
