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
 * Create API for the forminator forms.
 */
export const forminatorFormsApi = createApi( {
	reducerPath: 'forminatorFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getForminatorForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/forminator-forms',
				method: 'GET',
			} ),
		} ),
		getSingleForminatorForm: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/forminator-form`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const { useGetForminatorFormsQuery, useGetSingleForminatorFormQuery } = forminatorFormsApi;
