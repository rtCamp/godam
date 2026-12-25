/**
 * Internal dependencies
 */
import EventsManager from './eventsManager';

/**
 * A player in a narrow container (a 260px card), and an events manager
 * pointed at it with spies for the two layout callbacks.
 *
 * @param {Object}  options              Options.
 * @param {boolean} options.fullscreen   What player.isFullscreen() returns.
 * @param {string}  options.skin         Player skin.
 * @param {string}  options.containerCls Extra class on the container.
 * @return {Object} The manager and the callback spies.
 */
const setup = ( { fullscreen = false, skin = 'Pills', containerCls = '' } = {} ) => {
	document.body.innerHTML = `
		<div class="easydam-video-container ${ containerCls }">
			<div class="video-js"><video></video></div>
		</div>`;
	const container = document.querySelector( '.easydam-video-container' );
	Object.defineProperty( container, 'offsetWidth', { configurable: true, get: () => 260 } );

	const player = { isFullscreen: () => fullscreen, controlBar: null };
	const manager = new EventsManager( player, document.querySelector( 'video' ), {
		videoSetupOptions: { playerSkin: skin },
	} );
	const onControlsMove = jest.fn();
	const onControlsReset = jest.fn();
	manager.setEventCallbacks( { onControlsMove, onControlsReset } );
	return { manager, onControlsMove, onControlsReset };
};

describe( 'EventsManager.handleVideoResize', () => {
	beforeEach( () => jest.useFakeTimers() );
	afterEach( () => jest.useRealTimers() );

	it( 'keeps the narrow layout for a small card that is not fullscreen', () => {
		const { manager, onControlsMove, onControlsReset } = setup();
		manager.handleVideoResize();
		jest.runAllTimers();
		expect( onControlsMove ).toHaveBeenCalledTimes( 1 );
		expect( onControlsReset ).not.toHaveBeenCalled();
	} );

	it.each( [ 'Default', 'Minimal', 'Pills', 'Bubble' ] )(
		'uses the wide layout for a small card in fullscreen (%s)',
		( skin ) => {
			const { manager, onControlsMove, onControlsReset } = setup( { fullscreen: true, skin } );
			manager.handleVideoResize();
			jest.runAllTimers();
			expect( onControlsReset ).toHaveBeenCalledTimes( 1 );
			expect( onControlsMove ).not.toHaveBeenCalled();
		},
	);

	it( 'uses the wide layout in the iOS custom fullscreen', () => {
		const { manager, onControlsMove, onControlsReset } = setup( {
			containerCls: 'godam-video-fullscreen',
		} );
		manager.handleVideoResize();
		jest.runAllTimers();
		expect( onControlsReset ).toHaveBeenCalledTimes( 1 );
		expect( onControlsMove ).not.toHaveBeenCalled();
	} );

	it( 'cancels a pending narrow move when the player enters fullscreen', () => {
		let fullscreen = false;
		const { manager, onControlsMove, onControlsReset } = setup();
		manager.player.isFullscreen = () => fullscreen;
		manager.handleVideoResize();
		fullscreen = true;
		manager.handleVideoResize();
		jest.runAllTimers();
		expect( onControlsMove ).not.toHaveBeenCalled();
		expect( onControlsReset ).toHaveBeenCalledTimes( 1 );
	} );
} );
