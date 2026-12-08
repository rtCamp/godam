/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const marketoFormsApi = createApi( {
	reducerPath: 'marketoFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: window.pathJoin( [ restURL, '/godam/v1/' ] ),
	} ),
	endpoints: ( builder ) => ( {
		getMarketoForms: builder.query( {
			query: () => ( {
				url: 'marketo/forms',
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const { useGetMarketoFormsQuery } = marketoFormsApi;
