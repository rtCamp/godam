/**
 * Unit tests for AnalyticsRefusedNotice: the notice the Single Video Analytics page
 * and the Dashboard show when the GoDAM analytics service refused this site's
 * request (its API key or licence, or too many key checks), so the page says why
 * instead of showing nothing or "0 plays".
 *
 * @package
 */

/**
 * WordPress dependencies
 */
import { renderToString } from '@wordpress/element';

// Only the text matters here; the real components pull in a second copy of React.
jest.mock( '@wordpress/components', () => ( {
	Notice: ( { status, children } ) => <div data-status={ status }>{ children }</div>,
} ) );
jest.mock( './analytics-unavailable.scss', () => ( {} ) );

/**
 * Internal dependencies
 */
import AnalyticsRefusedNotice, { isAnalyticsRefused } from './AnalyticsRefusedNotice';

const LICENCE_DETAIL = 'This API key cannot be used for this site: the licence is not active, or the site is not on the licence\'s whitelist. Renew the licence or whitelist the site in GoDAM.';

describe( 'isAnalyticsRefused', () => {
	it.each( [ 'invalid_key', 'rate_limited' ] )( 'is true for %s', ( errorType ) => {
		expect( isAnalyticsRefused( { errorType, message: 'x' } ) ).toBe( true );
	} );

	it.each( [
		[ 'an outage', { errorType: 'microservice_error' } ],
		[ 'a missing key', { errorType: 'missing_key' } ],
		[ 'data', { plays: 3 } ],
		[ 'nothing yet', undefined ],
	] )( 'is false for %s', ( label, data ) => {
		expect( isAnalyticsRefused( data ) ).toBe( false );
	} );
} );

describe( 'AnalyticsRefusedNotice', () => {
	beforeEach( () => {
		window.godamRestRoute = { isAdmin: '1' };
	} );

	afterEach( () => {
		delete window.godamRestRoute;
	} );

	// wp_localize_script() sends false as an empty string.
	it.each( [
		[ 'an Author or Editor', { isAdmin: '' } ],
		[ 'a page without the flag', undefined ],
	] )( 'asks for an administrator instead of linking to settings for %s', ( label, restRoute ) => {
		window.godamRestRoute = restRoute;
		const html = renderToString(
			<AnalyticsRefusedNotice area="dashboard" data={ { errorType: 'invalid_key', message: LICENCE_DETAIL } } />,
		);

		expect( html ).toContain( 'Ask a site administrator to check the API key in GoDAM Settings.' );
		expect( html ).not.toContain( 'page=rtgodam_settings' );
	} );

	it( 'shows the service\'s reason for a refused key, with a link to the API key setting', () => {
		const html = renderToString(
			<AnalyticsRefusedNotice area="analytics" data={ { errorType: 'invalid_key', message: LICENCE_DETAIL } } />,
		);

		expect( html ).toContain( 'godam-analytics-notice-analytics-key-refused' );
		expect( html ).toContain( 'could not load analytics for this site' );
		expect( html ).toContain( 'the site is not on the licence' );
		expect( html ).toContain( 'page=rtgodam_settings' );
		expect( html ).toContain( 'data-status="error"' );
	} );

	it( 'says to wait for too many key checks, without the settings link', () => {
		const html = renderToString(
			<AnalyticsRefusedNotice area="dashboard" data={ { errorType: 'rate_limited', message: 'Too many API key checks. Wait a minute and try again.' } } />,
		);

		expect( html ).toContain( 'godam-dashboard-notice-analytics-rate-limited' );
		expect( html ).toContain( 'Wait a minute' );
		expect( html ).toContain( 'data-status="warning"' );
		expect( html ).not.toContain( 'page=rtgodam_settings' );
	} );

	it( 'renders nothing for an outage, which has its own notice', () => {
		const html = renderToString( <AnalyticsRefusedNotice data={ { errorType: 'microservice_error', message: 'x' } } /> );

		expect( html ).toBe( '' );
	} );

	it( 'ignores a message that is not text', () => {
		const html = renderToString( <AnalyticsRefusedNotice data={ { errorType: 'invalid_key', message: [ { loc: 'x' } ] } } /> );

		expect( html ).toContain( 'could not load analytics for this site' );
		expect( html ).not.toContain( 'loc' );
	} );
} );
