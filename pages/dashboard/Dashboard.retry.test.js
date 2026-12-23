/**
 * Unit tests for Try again on the Dashboard's error card. They run on the real RTK
 * Query store, with only the request faked: what the store does to a failed answer
 * while a new request is on its way is what these cases depend on.
 *
 * @package
 */

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';

global.IS_REACT_ACT_ENVIRONMENT = true;

const mockRequest = jest.fn();
jest.mock( '../utils/rest-base-query', () => ( { restBaseQuery: () => ( args ) => mockRequest( args ) } ) );
jest.mock( '../godam/utils', () => ( { hasAPIKey: true, getAPIKeyErrorInfo: () => null } ) );
jest.mock( '../analytics/helper', () => ( { generateCountryHeatmap: jest.fn() } ) );
jest.mock( '../godam/components/GoDAMHeader.jsx', () => () => null );
jest.mock( '../analytics/SingleMetrics', () => () => null );
jest.mock( '../analytics/PlaybackPerformance', () => () => null );
jest.mock( '../analytics/components/DateRangePicker', () => ( {
	__esModule: true,
	default: () => null,
	triggerLabelFor: () => '',
	fromISO: ( value ) => new Date( value ),
} ) );
jest.mock( './components/ViewersGauge', () => () => null );
jest.mock( './components/TopVideosTable', () => () => <p>Top videos</p> );
jest.mock( './components/TopProductsTable', () => () => null );
jest.mock( './components/GA4ConnectionWidget', () => () => null );

/**
 * Internal dependencies
 */
import Dashboard from './Dashboard';
import store from './redux/store';
import { dashboardAnalyticsApi } from './redux/api/dashboardAnalyticsApi';

const refusal = ( errorType ) => ( { data: { status: 'error', errorType, message: 'The reason.' } } );
const METRICS = { data: { status: 'success', dashboard_metrics: { plays: 42, unique_viewers: 7, total_videos: 3 } } };

describe( 'Dashboard: Try again on the error card', () => {
	let container;
	let root;
	let metrics;

	const settle = async ( action ) => {
		await act( async () => action() );
		await act( () => new Promise( ( resolve ) => setTimeout( resolve, 50 ) ) );
	};
	const find = ( id ) => container.querySelector( `[data-test-id="${ id }"]` );
	const retry = () => find( 'godam-dashboard-button-analytics-retry' );
	const isHidden = () => container.querySelector( '#dashboard-container' ).classList.contains( 'hidden' );
	const metricsRequests = () => mockRequest.mock.calls.filter( ( [ { url } ] ) => url.includes( 'dashboard-metrics' ) ).length;

	beforeEach( () => {
		window.userData = { validApiKey: true };
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
		mockRequest.mockReset();
		mockRequest.mockImplementation( async ( { url } ) => ( url.includes( 'dashboard-metrics' ) ? metrics : { data: { status: 'success' } } ) );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		act( () => {
			store.dispatch( dashboardAnalyticsApi.util.resetApiState() );
		} );
		container.remove();
		delete window.userData;
	} );

	const open = () => settle( () => root.render( <Provider store={ store }><Dashboard /></Provider> ) );

	it.each( [
		[ 'too many key checks', refusal( 'rate_limited' ), 'rate-limited' ],
		[ 'an outage', refusal( 'microservice_error' ), 'unavailable' ],
		[ 'a failed request', { error: { status: 502, data: {} } }, 'unavailable' ],
	] )( 'keeps the card while it checks, then brings the page back after %s', async ( label, failure, card ) => {
		metrics = failure;
		await open();
		const notice = `godam-dashboard-notice-analytics-${ card }`;
		expect( find( notice ) ).not.toBeNull();
		expect( isHidden() ).toBe( true );
		expect( metricsRequests() ).toBe( 1 );

		let answer;
		metrics = new Promise( ( resolve ) => {
			answer = () => resolve( METRICS );
		} );
		retry().focus();
		await settle( () => retry().click() );

		expect( metricsRequests() ).toBe( 2 );
		expect( find( notice ) ).not.toBeNull();
		expect( isHidden() ).toBe( true );
		expect( retry().textContent ).toBe( 'Checking…' );
		expect( document.activeElement ).toBe( retry() );

		// A second click while it checks sends nothing.
		await settle( () => retry().click() );
		expect( metricsRequests() ).toBe( 2 );

		await settle( answer );

		expect( find( notice ) ).toBeNull();
		expect( isHidden() ).toBe( false );
		// The button is gone, so focus moves to the page instead of getting lost.
		expect( document.activeElement ).toBe( container.querySelector( '.godam-dashboard-container' ) );
	} );

	it( 'keeps the card, and changes its reason, when the retry fails too', async () => {
		metrics = refusal( 'microservice_error' );
		await open();
		metrics = refusal( 'invalid_key' );
		await settle( () => retry().click() );

		expect( find( 'godam-dashboard-notice-analytics-unavailable' ) ).toBeNull();
		expect( find( 'godam-dashboard-notice-analytics-key-refused' ) ).not.toBeNull();
		expect( isHidden() ).toBe( true );
	} );

	it( 'fetches again what failed next to it, such as the placement funnel', async () => {
		window.videoData = { canViewStoreData: true };
		let funnels = { data: { status: 'error', message: 'x' } };
		mockRequest.mockImplementation( async ( { url } ) => {
			if ( url.includes( 'dashboard-metrics' ) ) {
				return metrics;
			}
			return url.includes( 'placement' ) ? funnels : { data: { status: 'success' } };
		} );
		metrics = refusal( 'microservice_error' );
		await open();
		await settle( () => store.dispatch( dashboardAnalyticsApi.endpoints.fetchPlacementFunnels.initiate( { siteUrl: 'https://example.test' } ) ) );
		const asked = () => mockRequest.mock.calls.filter( ( [ { url } ] ) => url.includes( 'placement' ) ).length;
		const before = asked();

		metrics = METRICS;
		funnels = { data: { status: 'success', placement_funnels: [] } };
		await settle( () => retry().click() );

		expect( asked() ).toBeGreaterThan( before );
		const failed = Object.values( store.getState()[ dashboardAnalyticsApi.reducerPath ].queries )
			.filter( ( query ) => 'fetchPlacementFunnels' === query.endpointName && ! Array.isArray( query.data ) );
		expect( failed ).toHaveLength( 0 );
		delete window.videoData;
	} );
} );
