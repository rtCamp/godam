/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const ninjaFormsApi = createApi( {
	reducerPath: 'ninjaFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getNinjaForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/ninja-forms',
				method: 'GET',
			} ),
		} ),
		getSingleNinjaForm: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/ninja-form`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetNinjaFormsQuery,
	useGetSingleNinjaFormQuery,
} = ninjaFormsApi;
