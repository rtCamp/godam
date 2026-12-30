/**
 * Unit tests for when the Dashboard shows its cards and tables.
 *
 * When the analytics service refuses the site's key, or is down, the Dashboard has
 * no numbers. Its tables would then say "No video plays yet", which is not true, so
 * only the notice may show.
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

jest.mock( './redux/api/dashboardAnalyticsApi', () => ( {
	dashboardAnalyticsApi: { reducerPath: 'dashboardAnalyticsApi' },
	useFetchDashboardMetricsQuery: jest.fn(),
	useFetchDashboardMetricsHistoryQuery: jest.fn( () => ( {} ) ),
	useFetchRevenueSummaryQuery: jest.fn( () => ( {} ) ),
	useFetchVideoFunnelQuery: jest.fn( () => ( {} ) ),
} ) );
jest.mock( '../godam/utils', () => ( {
	hasAPIKey: true,
	getAPIKeyErrorInfo: () => null,
} ) );

// The cards and tables have their own tests; only whether they are visible matters here.
jest.mock( '../analytics/helper', () => ( { generateCountryHeatmap: jest.fn() } ) );
jest.mock( '../godam/components/GoDAMHeader.jsx', () => () => null );
jest.mock( '../analytics/SingleMetrics', () => () => null );
jest.mock( '../analytics/VideoToCartCard', () => () => null );
jest.mock( '../analytics/VideoToPurchaseCard', () => () => null );
jest.mock( '../analytics/RevenueCard', () => () => null );
jest.mock( '../analytics/PurchaseFunnelCard', () => () => null );
jest.mock( '../analytics/PlacementFunnelCard', () => () => null );
jest.mock( '../analytics/PlaybackPerformance', () => () => null );
jest.mock( '../analytics/components/DateRangePicker', () => ( {
	__esModule: true,
	default: () => null,
	triggerLabelFor: () => '',
	fromISO: ( value ) => new Date( value ),
} ) );
jest.mock( './components/ViewersGauge', () => () => null );
jest.mock( './components/TopVideosTable', () => () => <p>No video plays yet</p> );
jest.mock( './components/TopProductsTable', () => () => null );
jest.mock( './components/GA4ConnectionWidget', () => () => null );

/**
 * Internal dependencies
 */
import Dashboard from './Dashboard';
import { useFetchDashboardMetricsQuery } from './redux/api/dashboardAnalyticsApi';

// The queries are faked above; the page only needs a store to be there.
const STORE = { getState: () => ( {} ), subscribe: () => () => {}, dispatch: jest.fn() };
const METRICS = { plays: 42, unique_viewers: 7, total_videos: 3 };
const answer = ( data ) => ( { data, currentData: data, isLoading: false, isError: false, refetch: jest.fn() } );
const refused = ( errorType ) => answer( { errorType, message: 'The licence is not active.' } );

describe( 'Dashboard — cards and tables only show with numbers behind them', () => {
	let container;
	let root;

	beforeEach( () => {
		window.userData = { validApiKey: true };
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		container.remove();
		delete window.userData;
	} );

	const show = ( result ) => {
		useFetchDashboardMetricsQuery.mockReturnValue( result );
		act( () => root.render( <Provider store={ STORE }><Dashboard /></Provider> ) );
	};
	const isHidden = () => container.querySelector( '#dashboard-container' ).classList.contains( 'hidden' );
	const isLoaderHidden = () => 'none' === container.querySelector( '#loading-analytics-animation' ).style.display;
	const notice = ( name ) => container.querySelector( `[data-test-id="godam-dashboard-notice-analytics-${ name }"]` );

	it.each( [
		[ 'invalid_key', 'key-refused' ],
		[ 'rate_limited', 'rate-limited' ],
	] )( 'shows only the notice for %s', ( errorType, testId ) => {
		show( refused( errorType ) );

		expect( isHidden() ).toBe( true );
		expect( isLoaderHidden() ).toBe( true );
		expect( notice( testId ) ).not.toBeNull();
		expect( notice( testId ).closest( '#dashboard-container' ) ).toBeNull();
	} );

	it.each( [
		[ 'an outage', answer( { errorType: 'microservice_error', message: 'x' } ) ],
		[ 'a failed request', { data: undefined, currentData: undefined, isLoading: false, isError: true, refetch: jest.fn() } ],
	] )( 'stays hidden for %s', ( label, result ) => {
		show( result );

		expect( isHidden() ).toBe( true );
		expect( isLoaderHidden() ).toBe( true );
	} );

	it( 'shows the cards and tables with normal numbers', () => {
		show( answer( METRICS ) );

		expect( isHidden() ).toBe( false );
		expect( notice( 'key-refused' ) ).toBeNull();
	} );

	it( 'shows the cards and tables again when a later request succeeds', () => {
		show( refused( 'invalid_key' ) );
		expect( isHidden() ).toBe( true );

		show( answer( METRICS ) );

		expect( isHidden() ).toBe( false );
		expect( notice( 'key-refused' ) ).toBeNull();
	} );

	it( 'hides them when a later request is refused', () => {
		show( answer( METRICS ) );
		show( refused( 'rate_limited' ) );

		expect( isHidden() ).toBe( true );
	} );
} );
