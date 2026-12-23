/**
 * Unit tests for AnalyticsUnavailableNotice, the card shown in place of the
 * Dashboard or Single Video Analytics page when the page has no numbers: the
 * service refused the site's key, is limiting key checks, or is down.
 *
 * @package
 */

/**
 * WordPress dependencies
 */
import { renderToString } from '@wordpress/element';

/**
 * Internal dependencies
 */
import AnalyticsUnavailableNotice from './AnalyticsUnavailableNotice';
import { SUPPORT_URL } from './ContactSupportLink';

const LICENCE_DETAIL = 'This API key cannot be used for this site: the licence is not active.';
const SETTINGS = 'page=rtgodam_settings';
const RETRY = '<span>Try again</span>';
const ADMIN_LINE = 'Ask a site administrator to check the API key in GoDAM Settings.';

const html = ( props ) => renderToString( <AnalyticsUnavailableNotice onRetry={ () => {} } { ...props } /> );

describe( 'AnalyticsUnavailableNotice', () => {
	beforeEach( () => {
		window.godamRestRoute = { isAdmin: '1' };
	} );

	afterEach( () => {
		delete window.godamRestRoute;
	} );

	it( 'says an outage is temporary and offers Try again', () => {
		const card = html( { errorType: 'microservice_error', message: 'Unexpected error from analytics server.' } );

		expect( card ).toContain( 'godam-dashboard-notice-analytics-unavailable' );
		expect( card ).toContain( 'Analytics are temporarily unavailable' );
		expect( card ).toContain( 'your videos are playing normally' );
		expect( card ).toContain( RETRY );
		expect( card ).not.toContain( SETTINGS );
	} );

	it( 'shows the reason for too many key checks and offers Try again', () => {
		const card = html( { errorType: 'rate_limited', message: 'Too many API key checks. Wait a minute and try again.' } );

		expect( card ).toContain( 'godam-dashboard-notice-analytics-rate-limited' );
		expect( card ).toContain( 'Analytics is busy right now' );
		expect( card ).toContain( 'Too many API key checks.' );
		expect( card ).toContain( RETRY );
		expect( card ).not.toContain( SETTINGS );
	} );

	it( 'shows the reason for a refused key and opens GoDAM Settings', () => {
		const card = html( { area: 'analytics', errorType: 'invalid_key', message: LICENCE_DETAIL } );

		expect( card ).toContain( 'godam-analytics-notice-analytics-key-refused' );
		expect( card ).toContain( 'GoDAM could not load analytics for this site' );
		expect( card ).toContain( LICENCE_DETAIL );
		expect( card ).toContain( SETTINGS );
		expect( card ).toContain( 'Open GoDAM Settings' );
		expect( card ).not.toContain( RETRY );
		expect( card ).not.toContain( ADMIN_LINE );
	} );

	// wp_localize_script() sends false as an empty string.
	it.each( [
		[ 'an Author or Editor', { isAdmin: '' } ],
		[ 'a page without the flag', undefined ],
	] )( 'asks for an administrator, with no settings button, for %s', ( label, restRoute ) => {
		window.godamRestRoute = restRoute;
		const card = html( { errorType: 'invalid_key', message: LICENCE_DETAIL } );

		expect( card ).toContain( LICENCE_DETAIL );
		expect( card ).toContain( ADMIN_LINE );
		expect( card ).not.toContain( SETTINGS );
		expect( card ).not.toContain( RETRY );
	} );

	it.each( [ 'invalid_key', 'rate_limited' ] )( 'ignores a message that is not text (%s)', ( errorType ) => {
		expect( html( { errorType, message: [ { loc: 'not-for-people' } ] } ) ).not.toContain( 'not-for-people' );
	} );

	it.each( [ 'invalid_key', 'rate_limited', 'microservice_error' ] )( 'has a heading, an alert and Contact Support for %s', ( errorType ) => {
		const card = html( { errorType } );

		expect( card ).toMatch( /role="alert"><h2 id="godam-dashboard-analytics-unavailable-title"/ );
		expect( card ).toContain( 'aria-labelledby="godam-dashboard-analytics-unavailable-title"' );
		expect( card ).toContain( `href="${ SUPPORT_URL }"` );
		expect( card ).toContain( '(opens in a new tab)' );
	} );

	it( 'hides the page outline from screen readers', () => {
		expect( html( {} ) ).toMatch( /class="godam-analytics-unavailable__outline" aria-hidden="true"/ );
		expect( html( {} ) ).toContain( 'godam-analytics-unavailable__outline-title' );
		// Only the Dashboard has that title.
		expect( html( { area: 'analytics' } ) ).not.toContain( 'godam-analytics-unavailable__outline-title' );
	} );

	it( 'keeps the button focusable while it is checking', () => {
		const card = html( { checking: true } );

		expect( card ).toContain( '<span>Checking…</span>' );
		expect( card ).not.toContain( RETRY );
		expect( card ).toContain( 'aria-disabled="true"' );
		expect( card ).not.toMatch( /<button[^>]*\sdisabled[\s=>]/ );
	} );

	it( 'shows the last check and the error code, and announces a new check', () => {
		const card = html( { lastChecked: new Date( 2026, 11, 23, 12, 19 ), errorCode: '502' } );

		expect( card ).toMatch( /role="status"[^>]*>.*Last checked/ );
		expect( card ).toContain( '<code>502</code>' );
	} );
} );
