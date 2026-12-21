/**
 * Unit tests for the grid view's failure tooltip on the transcode status icon, and the
 * list view's next-step line.
 */

/**
 * Internal dependencies
 */
import { renderNextStep, setFailureText } from './failure';

describe( 'setFailureText', () => {
	let loader;

	beforeEach( () => {
		document.body.innerHTML = '<div class="transcoding-status__loader"></div>';
		loader = document.querySelector( '.transcoding-status__loader' );
	} );

	it( 'puts the reason in the tooltip and marks the icon for the E2E tests', () => {
		setFailureText( loader, 'Your GoDAM storage is full.' );

		expect( loader.style.getPropertyValue( '--status-text' ) ).toBe( '"Your GoDAM storage is full."' );
		expect( loader.getAttribute( 'aria-label' ) ).toBe( 'Your GoDAM storage is full.' );
		expect( loader.getAttribute( 'data-test-id' ) ).toBe( 'godam-transcode-failure-tooltip' );
	} );

	it( 'clears the reason and the test ID when there is none', () => {
		setFailureText( loader, 'Your GoDAM storage is full.' );
		setFailureText( loader, '' );

		expect( loader.style.getPropertyValue( '--status-text' ) ).toBe( '' );
		expect( loader.hasAttribute( 'aria-label' ) ).toBe( false );
		expect( loader.hasAttribute( 'data-test-id' ) ).toBe( false );
	} );

	it( 'does nothing without an icon', () => {
		expect( () => setFailureText( null, 'x' ) ).not.toThrow();
	} );
} );

describe( 'renderNextStep', () => {
	let container;

	beforeEach( () => {
		document.body.innerHTML = '<div></div>';
		container = document.querySelector( 'div' );
	} );

	it( 'links the firewall guide between the next step and support', () => {
		renderNextStep( container, {
			next_step: 'Retranscode to try again.',
			next_step_url: '',
			help_text: 'Is a firewall blocking GoDAM?',
			help_url: 'https://godam.io/docs/central/ip-whitelisting/',
			support_url: 'https://app.godam.io/helpdesk/my-tickets',
		} );

		const help = container.querySelector( '[data-test-id="godam-transcode-help-link"]' );

		expect( help.textContent ).toBe( 'Is a firewall blocking GoDAM?' );
		expect( help.getAttribute( 'href' ) ).toBe( 'https://godam.io/docs/central/ip-whitelisting/' );
		expect( container.textContent ).toBe( 'Retranscode to try again. Is a firewall blocking GoDAM? Contact support' );
	} );

	it( 'shows the guide on its own when there is nothing else to say', () => {
		renderNextStep( container, { help_text: 'Is a firewall blocking GoDAM?', help_url: 'https://godam.io/docs/central/ip-whitelisting/' } );

		expect( container.querySelectorAll( 'a' ) ).toHaveLength( 1 );
	} );

	it( 'drops a guide that isn\'t http(s)', () => {
		renderNextStep( container, { next_step: 'Retranscode to try again.', help_text: 'Help', help_url: 'javascript:alert(1)' } );

		expect( container.querySelector( '[data-test-id="godam-transcode-help-link"]' ) ).toBeNull();
	} );
} );
