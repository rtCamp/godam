/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const wpFormsApi = createApi( {
	reducerPath: 'wpFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getWPForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/wpforms',
				method: 'GET',
			} ),
		} ),
		getSingleWPForm: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/wpform`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetWPFormsQuery,
	useGetSingleWPFormQuery,
} = wpFormsApi;

