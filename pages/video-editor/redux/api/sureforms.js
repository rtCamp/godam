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
export const sureformsApi = createApi( {
	reducerPath: 'sureFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getSureforms: builder.query( {
			query: () => ( {
				url: '/godam/v1/sureforms',
				method: 'GET',
			} ),
		} ),
		getSingleSureform: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/sureform`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetSureformsQuery,
	useGetSingleSureformQuery,
} = sureformsApi;

