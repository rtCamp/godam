/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const pollsAPI = createApi( {
	reducerPath: 'pollsAPI',
	baseQuery: restBaseQuery( {
		baseUrl: window.pathJoin( [ restURL, '/godam/v1/' ] ),
	} ),
	endpoints: ( builder ) => ( {
		getPolls: builder.query( {
			query: () => ( {
				url: 'polls',
				method: 'GET',
			} ),
		} ),
		getPoll: builder.query( {
			query: ( id ) => ( {
				url: `poll/${ id }`,
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetPollsQuery,
	useGetPollQuery,
} = pollsAPI;
