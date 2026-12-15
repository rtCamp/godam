/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const hubspotFormsApi = createApi( {
	reducerPath: 'hubspotFormsApi',
	baseQuery: restBaseQuery( {
		baseUrl: window.pathJoin( [ restURL, '/godam/v1/' ] ),
	} ),
	endpoints: ( builder ) => ( {
		getHubspotForms: builder.query( {
			query: () => ( {
				url: 'hubspot-forms',
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const { useGetHubspotFormsQuery } = hubspotFormsApi;
