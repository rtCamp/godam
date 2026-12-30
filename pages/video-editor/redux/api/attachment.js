/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * Internal dependencies
 */
import { restBaseQuery } from '../../../utils/rest-base-query';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

export const attachmentAPI = createApi( {
	reducerPath: 'attachmentAPI',
	baseQuery: restBaseQuery( {
		baseUrl: restURL,
	} ),
	endpoints: ( builder ) => ( {
		getAttachmentMeta: builder.query( {
			query: ( id ) => ( {
				url: `/wp/v2/media/${ id }`,
				method: 'GET',
			} ),
		} ),
		saveAttachmentMeta: builder.mutation( {
			query: ( { id, data } ) => ( {
				url: `/wp/v2/media/${ id }`,
				method: 'POST',
				body: data,
			} ),
		} ),
		getResolvedAttachment: builder.query( {
			query: ( id ) => ( {
				url: `/godam/v1/media-library/attachment-by-id/${ id }`,
				method: 'GET',
			} ),
		} ),
	} ),
} );

export const {
	useGetAttachmentMetaQuery,
	useSaveAttachmentMetaMutation,
	useGetResolvedAttachmentQuery,
} = attachmentAPI;
