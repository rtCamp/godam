/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const jetpackFormsApi = createApi( {
	reducerPath: 'jetpackFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getJetpackForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/jetpack-forms',
				method: 'GET',
			} ),
		} ),
		getSingleJetpackForm: builder.query( {
			query: ( { id } ) => ( {
				url: `/godam/v1/jetpack-form`,
				params: {
					id,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetJetpackFormsQuery,
	useGetSingleJetpackFormQuery,
} = jetpackFormsApi;
