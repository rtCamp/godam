/**
 * Unit tests for answers that fail after the page has loaded: a picked date range,
 * the history, and a comparison tried again. They run on the real RTK Query store,
 * with only the request itself faked, because what the store keeps between two
 * requests is what these cases depend on.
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
jest.mock( '../godam/utils', () => ( {
	hasAPIKey: true,
	getAPIKeyErrorInfo: () => null,
} ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( 'video.js', () => jest.fn( () => ( { on: jest.fn() } ) ) );
jest.mock( './helper', () => ( {
	calculateEngagementRate: () => 0,
	calculatePlayRate: () => 0,
	generateLineChart: jest.fn(),
	generateRetentionCurve: jest.fn(),
} ) );
// charts.js writes the numbers into the cards itself, outside React.
jest.mock( './charts.js', () => ( {
	main: jest.fn( () => {
		const el = global.document.getElementById( 'play-rate' );
		if ( el ) {
			el.textContent = `rate of ${ global.window.analyticsDataFetched.plays }`;
		}
	} ),
} ) );
jest.mock( '../godam/components/GoDAMHeader.jsx', () => () => null );
jest.mock( './components/DateRangePicker', () => ( {
	__esModule: true,
	default: ( { onChange, testIdPrefix } ) => (
		<>
			<button data-pick={ testIdPrefix } onClick={ () => onChange( { startDate: '2026-12-01', endDate: '2026-12-07' } ) } />
			<button data-all-time={ testIdPrefix } onClick={ () => onChange( { startDate: null, endDate: null } ) } />
		</>
	),
	triggerLabelFor: () => 'Last 7 days',
} ) );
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
import { main as renderCharts } from './charts.js';
import { generateRetentionCurve } from './helper';
import store from './redux/store';
import { analyticsApi } from './redux/api/analyticsApi';

const ORIGINAL_ID = 5;
const OTHER_ID = 9;
const INSIGHTS = 'godam-video-insights-daterange';
const RETENTION = 'godam-retention-daterange';
const REVENUE = 'godam-video-revenue-daterange';
const FUNNEL = 'godam-video-purchase-funnel-daterange';

const FUNNEL_DATA = {
	stages: [
		{ key: 'played', count: 40 },
		{ key: 'added_to_cart', count: 10, direct: 4, assisted: 6 },
		{ key: 'purchased', count: 2 },
	],
};
const success = ( plays ) => ( {
	data: {
		status: 'success',
		data: {
			plays,
			page_load: 100,
			play_time: 9,
			video_length: 10,
			unique_viewers: 3,
			all_time_heatmap: '[1,2]',
			revenue: 5000,
			revenue_currency: 'USD',
			video_funnel: FUNNEL_DATA,
		},
	},
} );
const refusal = ( errorType, message = 'Too many API key checks.' ) => ( { data: { status: 'error', errorType, message } } );
const FAILED_REQUEST = { error: { status: 500, data: {} } };
const FAILURES = [
	[ 'a rate limit', refusal( 'rate_limited' ) ],
	[ 'a refused key', refusal( 'invalid_key' ) ],
	[ 'an outage', refusal( 'microservice_error' ) ],
	[ 'a failed request', FAILED_REQUEST ],
];

describe( 'Single Video Analytics: answers that fail after the page has loaded', () => {
	let container;
	let root;
	let selectVideo;
	// What the service answers to each kind of request.
	let answers;

	const find = ( id ) => container.querySelector( `[data-test-id="${ id }"]` );
	const button = ( text ) => [ ...container.querySelectorAll( 'button' ) ].find( ( el ) => text === el.textContent );
	// The request starts once React has rendered the action, and the store tells the
	// page about the answer on the next animation frame.
	const settle = async ( action ) => {
		await act( async () => action() );
		await act( () => new Promise( ( resolve ) => setTimeout( resolve, 50 ) ) );
	};
	const click = ( el ) => settle( () => el.click() );
	const pick = ( prefix ) => click( container.querySelector( `[data-pick="${ prefix }"]` ) );
	const pickAllTime = ( prefix ) => click( container.querySelector( `[data-all-time="${ prefix }"]` ) );
	const otherVideoRequests = () => mockRequest.mock.calls.filter( ( [ { params } ] ) => OTHER_ID === params.video_id ).length;

	const open = () => settle( () => root.render( <Provider store={ store }><Analytics attachmentID={ ORIGINAL_ID } /></Provider> ) );

	beforeEach( () => {
		window.userData = { validApiKey: true };
		window.videoData = { isWoo: true, canViewStoreData: true };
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
		answers = {
			allTime: success( 40 ),
			range: success( 7 ),
			other: success( 12 ),
			history: { data: { status: 'success', processed_analytics: [] } },
		};
		mockRequest.mockReset();
		mockRequest.mockImplementation( async ( { url, params } ) => {
			if ( url.endsWith( 'history' ) ) {
				return answers.history;
			}
			if ( OTHER_ID === params.video_id ) {
				return answers.other;
			}
			return params.start_date ? answers.range : answers.allTime;
		} );
		renderCharts.mockClear();
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		act( () => {
			store.dispatch( analyticsApi.util.resetApiState() );
		} );
		container.remove();
		delete window.userData;
		delete window.videoData;
		delete window.wp;
	} );

	describe( 'a picked date range', () => {
		it.each( FAILURES )( 'clears the Insights numbers and says so for %s', async ( label, failure ) => {
			await open();
			expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 40' );

			answers.range = failure;
			await pick( INSIGHTS );

			expect( find( 'godam-video-insights-error' ) ).not.toBeNull();
			expect( document.getElementById( 'play-rate' ) ).toBeNull();
			expect( container.textContent ).not.toContain( 'Unique viewers' );
			// The map and Views by Source follow the same range.
			expect( find( 'godam-video-location-error' ) ).not.toBeNull();
			expect( document.getElementById( 'map-container' ).style.display ).toBe( 'none' );
			expect( find( 'godam-video-source-error' ) ).not.toBeNull();
			expect( document.getElementById( 'post-views-count-chart' ).style.display ).toBe( 'none' );
			// The rest of the page stays.
			expect( document.getElementById( 'retention-curve' ) ).not.toBeNull();
		} );

		it.each( FAILURES )( 'brings the numbers back on All time after %s', async ( label, failure ) => {
			await open();
			answers.range = failure;
			await pick( INSIGHTS );
			await pickAllTime( INSIGHTS );

			expect( find( 'godam-video-insights-error' ) ).toBeNull();
			expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 40' );
			expect( document.getElementById( 'map-container' ).style.display ).toBe( '' );
		} );

		it( 'shows the numbers of the range after Try again', async () => {
			await open();
			answers.range = refusal( 'rate_limited' );
			await pick( INSIGHTS );
			expect( find( 'godam-video-insights-error' ).textContent ).toContain( 'Too many API key checks.' );

			answers.range = success( 7 );
			await click( find( 'godam-video-insights-error' ).querySelector( 'button' ) );

			expect( find( 'godam-video-insights-error' ) ).toBeNull();
			expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 7' );
		} );

		it.each( FAILURES )( 'does not call the retention curve empty for %s', async ( label, failure ) => {
			await open();
			answers.range = failure;
			await pick( RETENTION );

			expect( find( 'godam-video-retention-error' ) ).not.toBeNull();
			expect( document.getElementById( 'retention-curve' ) ).toBeNull();
			expect( container.textContent ).not.toContain( 'once this video receives views' );

			await pickAllTime( RETENTION );
			expect( find( 'godam-video-retention-error' ) ).toBeNull();
			expect( document.getElementById( 'retention-curve' ) ).not.toBeNull();
		} );

		it.each( FAILURES )( 'keeps the Revenue and Purchase Funnel cards, with an error, for %s', async ( label, failure ) => {
			await open();
			expect( find( 'godam-revenue-card' ) ).not.toBeNull();
			expect( find( 'godam-purchase-funnel-card' ) ).not.toBeNull();

			answers.range = failure;
			await pick( REVENUE );
			await pick( FUNNEL );

			expect( find( 'godam-revenue-error' ) ).not.toBeNull();
			expect( find( 'godam-purchase-funnel-error' ) ).not.toBeNull();
			// The date picker is still there to pick another range.
			await pickAllTime( REVENUE );
			await pickAllTime( FUNNEL );
			expect( find( 'godam-revenue-error' ) ).toBeNull();
			expect( find( 'godam-purchase-funnel-error' ) ).toBeNull();
		} );
	} );

	describe( 'Try again on the page\'s error card', () => {
		const retry = () => find( 'godam-analytics-button-analytics-retry' );
		const layerRequests = () => mockRequest.mock.calls.filter( ( [ { url } ] ) => url.includes( 'layer' ) ).length;

		it.each( [
			[ 'a rate limit', refusal( 'rate_limited' ), 'rate-limited' ],
			[ 'an outage', refusal( 'microservice_error' ), 'unavailable' ],
			[ 'a failed request', FAILED_REQUEST, 'unavailable' ],
		] )( 'keeps the card while it checks, then draws the page after %s', async ( label, failure, card ) => {
			answers.allTime = failure;
			await open();
			const notice = `godam-analytics-notice-analytics-${ card }`;
			expect( find( notice ) ).not.toBeNull();
			expect( renderCharts ).not.toHaveBeenCalled();

			let send;
			answers.allTime = new Promise( ( resolve ) => {
				send = () => resolve( success( 40 ) );
			} );
			retry().focus();
			await click( retry() );
			expect( find( notice ) ).not.toBeNull();
			expect( retry().textContent ).toBe( 'Checking…' );

			// The history is asked for only once the numbers are there.
			await settle( send );
			await settle( () => {} );
			expect( find( notice ) ).toBeNull();
			expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 40' );
			expect( document.activeElement ).toBe( container.querySelector( '.godam-analytics-container' ) );
		} );

		it( 'offers GoDAM Settings, not Try again, for a refused key', async () => {
			window.godamRestRoute = { isAdmin: '1' };
			answers.allTime = refusal( 'invalid_key', 'The licence is not active.' );
			await open();
			delete window.godamRestRoute;

			expect( find( 'godam-analytics-notice-analytics-key-refused' ).textContent ).toContain( 'The licence is not active.' );
			expect( find( 'godam-analytics-link-open-settings' ) ).not.toBeNull();
			expect( retry() ).toBeNull();
		} );

		it( 'fetches again the layer numbers that failed next to it', async () => {
			let layers = refusal( 'microservice_error' );
			const reply = mockRequest.getMockImplementation();
			mockRequest.mockImplementation( ( args ) => ( args.url.includes( 'layer' ) ? Promise.resolve( layers ) : reply( args ) ) );
			answers.allTime = refusal( 'microservice_error' );
			await open();
			await settle( () => store.dispatch( analyticsApi.endpoints.fetchProcessedLayerAnalytics.initiate( { layerType: 'cta', videoId: ORIGINAL_ID, siteUrl: 'x' } ) ) );
			expect( layerRequests() ).toBe( 1 );

			answers.allTime = success( 40 );
			layers = { data: { status: 'success', layer_analytics: {} } };
			await click( retry() );

			expect( layerRequests() ).toBe( 2 );
		} );
	} );

	it( 'still draws the charts when only the history could not be loaded', async () => {
		// RTK Query logs an error thrown while reading an answer.
		const log = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		answers.history = refusal( 'rate_limited' );
		await open();
		log.mockRestore();

		expect( renderCharts ).toHaveBeenCalled();
		expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 40' );
	} );

	it.each( [
		[ 'with a history', { data: { status: 'success', processed_analytics: [] } } ],
		[ 'without one', refusal( 'rate_limited' ) ],
	] )( 'draws everything when the media details arrive after the numbers, %s', async ( label, history ) => {
		const log = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		let sendMedia;
		apiFetch.mockImplementation( () => new Promise( ( resolve ) => {
			sendMedia = () => resolve( { id: ORIGINAL_ID, title: { rendered: 'Video' }, meta: {} } );
		} ) );
		answers.history = history;
		await open();
		expect( document.getElementById( 'retention-curve' ) ).toBeNull();
		renderCharts.mockClear();
		generateRetentionCurve.mockClear();

		await settle( sendMedia );
		log.mockRestore();

		expect( document.getElementById( 'play-rate' ).textContent ).toBe( 'rate of 40' );
		expect( generateRetentionCurve ).toHaveBeenCalled();
	} );

	describe( 'a comparison tried again', () => {
		const comparisonError = () => find( 'godam-analytics-notice-ab-comparison-error' );

		async function compare() {
			await click( button( 'Choose' ) );
			await settle( () => selectVideo() );
			await click( button( 'Start Test' ) );
		}

		it.each( FAILURES )( 'asks the service again and shows its numbers after %s', async ( label, failure ) => {
			await open();
			answers.other = failure;
			await compare();
			expect( comparisonError() ).not.toBeNull();
			expect( otherVideoRequests() ).toBe( 1 );

			answers.other = success( 12 );
			await compare();

			expect( otherVideoRequests() ).toBe( 2 );
			expect( comparisonError() ).toBeNull();
			expect( container.querySelector( '.ab-testing-table' ) ).not.toBeNull();
		} );

		it( 'says so again when the second try fails too', async () => {
			await open();
			answers.other = refusal( 'rate_limited' );
			await compare();
			await compare();

			expect( otherVideoRequests() ).toBe( 2 );
			expect( comparisonError() ).not.toBeNull();
			expect( container.textContent ).not.toContain( 'In Progress' );
			expect( button( 'Choose' ) ).toBeDefined();
		} );
	} );
} );
