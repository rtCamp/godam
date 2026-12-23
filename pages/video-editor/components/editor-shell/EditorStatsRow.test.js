/**
 * Unit tests for the Media Editor's stats row: "—" when the numbers could not be
 * loaded, and 0 only when the video really has no plays.
 *
 * @package
 */

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';

global.IS_REACT_ACT_ENVIRONMENT = true;

jest.mock( '../../../analytics/redux/api/analyticsApi', () => ( {
	useFetchAnalyticsDataQuery: jest.fn(),
	useFetchProcessedAnalyticsHistoryQuery: jest.fn(),
} ) );
jest.mock( '../../../analytics/Tooltip', () => () => null );
jest.mock( '../../../utils/rest-api', () => ( { getRestNonce: () => 'nonce' } ) );

/**
 * Internal dependencies
 */
import EditorStatsRow from './EditorStatsRow';
import {
	useFetchAnalyticsDataQuery,
	useFetchProcessedAnalyticsHistoryQuery,
} from '../../../analytics/redux/api/analyticsApi';

const NOT_LOADED = {
	'Total Plays': '—',
	'Layer CTR': '—',
	'Avg. Watch Time': '—',
	'Total Impressions': '—',
};

/**
 * Render the row for one analytics answer and read its cells.
 *
 * @param {Object} result    What the analytics query returns.
 * @param {Array}  [history] What the history query returns.
 * @return {Object} Cell text by label.
 */
function readStats( result, history ) {
	useFetchAnalyticsDataQuery.mockReturnValue( { isLoading: false, isError: false, ...result } );
	useFetchProcessedAnalyticsHistoryQuery.mockReturnValue( { data: history } );

	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () => root.render( <EditorStatsRow attachmentID={ 5 } /> ) );
	const stats = {};
	container.querySelectorAll( '.godam-video-editor__stat' ).forEach( ( cell ) => {
		const label = cell.querySelector( '.godam-video-editor__stat-label' ).textContent;
		stats[ label ] = cell.querySelector( '.godam-video-editor__stat-value' ).textContent;
	} );
	act( () => root.unmount() );
	return stats;
}

describe( 'EditorStatsRow', () => {
	beforeEach( () => {
		window.userData = { validApiKey: true };
	} );

	afterEach( () => {
		delete window.userData;
	} );

	it.each( [ 'invalid_key', 'rate_limited', 'microservice_error' ] )( 'shows no numbers for %s', ( errorType ) => {
		expect( readStats( { data: { errorType, message: 'x' } } ) ).toEqual( NOT_LOADED );
	} );

	it( 'shows no numbers when the request itself failed', () => {
		expect( readStats( { data: undefined, isError: true } ) ).toEqual( NOT_LOADED );
	} );

	it( 'shows no numbers when a failed request leaves another video\'s answer behind', () => {
		expect( readStats( { data: { plays: 10, play_time: 50, page_load: 20 }, isError: true } ) ).toEqual( NOT_LOADED );
	} );

	it( 'shows 0 for a video that has no plays yet', () => {
		expect( readStats( { data: { plays: 0, play_time: 0, page_load: 0 } }, [] ) ).toEqual( {
			'Total Plays': '0',
			'Layer CTR': '—',
			'Avg. Watch Time': '0:00',
			'Total Impressions': '0',
		} );
	} );

	it( 'shows the numbers it was given', () => {
		const stats = readStats(
			{ data: { plays: 1200, play_time: 90000, page_load: 3400 } },
			[ { plays: 100, unique_converting_sessions: 25 } ],
		);

		expect( stats ).toEqual( {
			'Total Plays': '1,200',
			'Layer CTR': '25.0%',
			'Avg. Watch Time': '1:15',
			'Total Impressions': '3,400',
		} );
	} );
} );
