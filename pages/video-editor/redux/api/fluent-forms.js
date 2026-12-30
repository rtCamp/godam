/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const fluentFormsApi = createApi( {
	reducerPath: 'fluentFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getFluentForms: builder.query( {
			query: () => ( {
				url: '/godam/v1/fluent-forms',
				method: 'GET',
			} ),
		} ),
		getSingleFluentForm: builder.query( {
			query: ( formId ) => ( {
				url: `/godam/v1/fluent-form`,
				params: {
					id: formId,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetFluentFormsQuery,
	useGetSingleFluentFormQuery,
} = fluentFormsApi;
