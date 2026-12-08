/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const everestFormsApi = createApi( {
	reducerPath: 'everestFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getEverestForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/everest-forms',
				method: 'GET',
			} ),
		} ),
		getSingleEverestForm: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/everest-form`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetEverestFormsQuery,
	useGetSingleEverestFormQuery,
} = everestFormsApi;
