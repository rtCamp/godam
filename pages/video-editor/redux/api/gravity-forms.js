/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const gravityFormsAPI = createApi( {
	reducerPath: 'gravityFormsAPI',
	baseQuery: restBaseQuery( {
		baseUrl: window.pathJoin( [ restURL, '/godam/v1/' ] ),
	} ),
	endpoints: ( builder ) => ( {
		getGravityForms: builder.query( {
			query: () => ( {
				url: 'gforms',
				params: {
					fields: 'id,title,description',
				},
				method: 'GET',
			} ),
		} ),
		getSingleGravityForm: builder.query( {
			query: ( { id, theme } ) => ( {
				url: 'gform',
				params: {
					id,
					theme,
				},
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetGravityFormsQuery,
	useGetSingleGravityFormQuery,
} = gravityFormsAPI;
