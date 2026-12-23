/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const contactForm7Api = createApi( {
	reducerPath: 'contactForm7Api',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getCF7Forms: builder.query( {
			query: () => ( {
				url: '/contact-form-7/v1/contact-forms',
				method: 'GET',
			} ),
		} ),
		getSingleCF7Form: builder.query( {
			query: ( { id, theme } ) => ( {
				url: '/godam/v1/cf7-form',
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
	useGetCF7FormsQuery,
	useGetSingleCF7FormQuery,
} = contactForm7Api;

