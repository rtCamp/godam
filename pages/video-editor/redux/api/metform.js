/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

/**
 * REST URL for the WP site.
 */
const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

/**
 * Create API for the sure forms.
 */
export const metformApi = createApi( {
	reducerPath: 'metFormApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getMetforms: builder.query( {
			query: () => ( {
				url: '/godam/v1/metforms',
				method: 'GET',
			} ),
		} ),
		getSingleMetform: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/metform`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetMetformsQuery,
	useGetSingleMetformQuery,
} = metformApi;

