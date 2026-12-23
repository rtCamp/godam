/**
 * Unit tests for the Playback Performance card when the history could not be loaded:
 * it says so, instead of drawing the flat line of a video nobody has played.
 *
 * @package
 */

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';

global.IS_REACT_ACT_ENVIRONMENT = true;

jest.mock( './redux/api/analyticsApi', () => ( {
	useFetchProcessedAnalyticsHistoryQuery: jest.fn(),
	useFetchProcessedLayerAnalyticsQuery: jest.fn( () => ( {} ) ),
} ) );
jest.mock( '../dashboard/redux/api/dashboardAnalyticsApi', () => ( { useFetchDashboardMetricsHistoryQuery: jest.fn() } ) );
jest.mock( '../godam/utils', () => ( { hasAPIKey: true, getAPIKeyErrorInfo: () => null } ) );
jest.mock( './components/DateRangePicker', () => ( { __esModule: true, default: () => <i data-picker /> } ) );

/**
 * Internal dependencies
 */
import PlaybackPerformanceDashboard from './PlaybackPerformance';
import { useVideoLayerData } from './hooks/useVideoLayerData';
import { useFetchProcessedAnalyticsHistoryQuery } from './redux/api/analyticsApi';
import { useFetchDashboardMetricsHistoryQuery } from '../dashboard/redux/api/dashboardAnalyticsApi';

// The days of the range picked before, which the store still hands out after a failure.
const EARLIER_DAYS = [ { date: '2026-12-01', plays: 4, unique_converting_sessions: 2, play_time: 1, video_length: 2, page_load: 8 } ];
const refetch = jest.fn();
const failed = { data: EARLIER_DAYS, isError: true, refetch };
const loaded = { data: EARLIER_DAYS, isError: false, refetch };

describe( 'a history that could not be loaded', () => {
	let container;
	let root;

	beforeEach( () => {
		global.d3 = { timeParse: () => () => new Date(), select: () => ( { remove: () => {} } ) };
		global.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
		refetch.mockClear();
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		container.remove();
		delete global.d3;
		delete global.ResizeObserver;
	} );

	const error = () => container.querySelector( '[data-test-id="godam-playback-performance-error"]' );
	const show = ( mode, result ) => {
		useFetchProcessedAnalyticsHistoryQuery.mockReturnValue( 'analytics' === mode ? result : {} );
		useFetchDashboardMetricsHistoryQuery.mockReturnValue( 'dashboard' === mode ? result : {} );
		act( () => root.render( <PlaybackPerformanceDashboard attachmentID={ 5 } mode={ mode } /> ) );
	};

	it.each( [ 'analytics', 'dashboard' ] )( 'shows an error instead of the chart (%s)', ( mode ) => {
		show( mode, failed );

		expect( error() ).not.toBeNull();
		expect( container.querySelector( '[data-picker]' ) ).not.toBeNull();
		act( () => error().querySelector( 'button' ).click() );
		expect( refetch ).toHaveBeenCalledTimes( 1 );

		show( mode, loaded );
		expect( error() ).toBeNull();
	} );

	it( 'leaves out the interaction rate of the range picked before', () => {
		let rate;
		const Rate = () => {
			rate = useVideoLayerData( { videoId: 5, siteUrl: 'https://example.test' } ).videoConversion.rate;
			return null;
		};
		useFetchProcessedAnalyticsHistoryQuery.mockReturnValue( loaded );
		act( () => root.render( <Rate /> ) );
		expect( rate ).toBe( 50 );

		useFetchProcessedAnalyticsHistoryQuery.mockReturnValue( failed );
		act( () => root.render( <Rate /> ) );
		expect( rate ).toBeNull();
	} );
} );
