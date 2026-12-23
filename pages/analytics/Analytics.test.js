/**
 * Unit tests for the Performance Comparison on the Single Video Analytics page: a
 * comparison whose numbers could not be loaded must not take the page down.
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

jest.mock( './redux/api/analyticsApi', () => ( {
	analyticsApi: { reducerPath: 'analyticsApi' },
	useFetchAnalyticsDataQuery: jest.fn(),
	useFetchProcessedAnalyticsHistoryQuery: jest.fn( () => ( {} ) ),
} ) );
jest.mock( '../godam/utils', () => ( {
	hasAPIKey: true,
	getAPIKeyErrorInfo: () => null,
} ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( 'video.js', () => jest.fn( () => ( { on: jest.fn() } ) ) );
jest.mock( './charts.js', () => ( { main: jest.fn() } ) );
jest.mock( './helper', () => ( {
	calculateEngagementRate: () => 0,
	calculatePlayRate: () => 0,
	generateLineChart: jest.fn(),
	generateRetentionCurve: jest.fn(),
} ) );
jest.mock( '../godam/components/GoDAMHeader.jsx', () => () => null );
jest.mock( './components/DateRangePicker', () => ( {
	__esModule: true,
	default: () => null,
	triggerLabelFor: () => '',
} ) );
jest.mock( './SingleMetrics.js', () => () => null );
jest.mock( './PlaysVsViewers.js', () => () => null );
jest.mock( './PlaybackPerformance.js', () => () => null );
jest.mock( './VideoLayerTimeline.js', () => () => null );
jest.mock( './components/Placements', () => () => null );

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import Analytics from './Analytics';
import { generateLineChart } from './helper';
import { useFetchAnalyticsDataQuery } from './redux/api/analyticsApi';

const ORIGINAL_ID = 5;
const OTHER_ID = 9;
const numbers = ( heatmap ) => ( { plays: 3, page_load: 6, play_time: 9, video_length: 10, all_time_heatmap: heatmap } );
const loaded = ( data ) => ( { data, currentData: data, isLoading: false, isError: false } );
const ORIGINAL = loaded( numbers( '[1,2]' ) );
// The queries are faked above; the page only needs a store to be there.
const STORE = { getState: () => ( {} ), subscribe: () => () => {}, dispatch: jest.fn() };
const NOT_ASKED = { data: undefined, currentData: undefined, isLoading: false, isError: false };

describe( 'Single Video Analytics — Performance Comparison', () => {
	let container;
	let root;
	let selectVideo;

	beforeEach( () => {
		window.userData = { validApiKey: true };
		window.wp = {
			media: () => ( {
				on: ( event, callback ) => {
					selectVideo = callback;
				},
				state: () => ( { get: () => ( { first: () => ( { toJSON: () => ( { id: OTHER_ID, url: 'https://example.test/9.mp4' } ) } ) } ) } ),
				open: () => {},
			} ),
		};
		apiFetch.mockImplementation( ( { path } ) => Promise.resolve( {
			id: Number( path.split( '/' ).pop() ),
			title: { rendered: path },
			mime_type: 'video/mp4',
			source_url: 'https://example.test/video.mp4',
			meta: {},
		} ) );
		generateLineChart.mockClear();
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		container.remove();
		delete window.userData;
		delete window.wp;
	} );

	const button = ( text ) => [ ...container.querySelectorAll( 'button' ) ].find( ( el ) => text === el.textContent );
	const comparisonError = () => container.querySelector( '[data-test-id="godam-analytics-notice-ab-comparison-error"]' );

	/**
	 * Open the page, pick the other video and press Start Test.
	 *
	 * @param {Object} comparison What the analytics query returns for the other video.
	 */
	async function runComparison( comparison ) {
		useFetchAnalyticsDataQuery.mockImplementation( ( { videoId }, { skip } = {} ) => {
			if ( skip ) {
				return NOT_ASKED;
			}
			return OTHER_ID === videoId ? comparison : ORIGINAL;
		} );
		await act( async () => root.render( <Provider store={ STORE }><Analytics attachmentID={ ORIGINAL_ID } /></Provider> ) );
		await act( async () => button( 'Choose' ).click() );
		await act( async () => selectVideo() );
		await act( async () => button( 'Start Test' ).click() );
	}

	it.each( [
		[ 'a refused key', loaded( { errorType: 'invalid_key', message: 'x' } ) ],
		[ 'too many key checks', loaded( { errorType: 'rate_limited', message: 'x' } ) ],
		[ 'an outage', loaded( { errorType: 'microservice_error', message: 'x' } ) ],
		[ 'a failed request', { ...NOT_ASKED, isError: true } ],
	] )( 'stays up and says the comparison could not be loaded for %s', async ( label, comparison ) => {
		await runComparison( comparison );

		expect( container.textContent ).toContain( 'Single Video Analytics' );
		expect( comparisonError() ).not.toBeNull();
		expect( container.querySelector( '.ab-testing-table' ) ).toBeNull();
		expect( container.textContent ).not.toContain( 'The test is complete' );
		expect( container.textContent ).not.toContain( 'In Progress' );
		expect( button( 'Choose' ) ).toBeDefined();
	} );

	it( 'compares the two videos when both have numbers', async () => {
		await runComparison( loaded( numbers( '[3,4]' ) ) );

		expect( comparisonError() ).toBeNull();
		expect( container.querySelector( '.ab-testing-table' ) ).not.toBeNull();
		expect( generateLineChart.mock.calls.map( ( call ) => call[ 0 ] ) ).toEqual( expect.arrayContaining( [ [ 1, 2 ], [ 3, 4 ] ] ) );
	} );
} );
