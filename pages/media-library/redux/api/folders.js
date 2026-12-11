/**
 * External dependencies
 */
import { createApi } from '@reduxjs/toolkit/query/react';

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { restFetch } from '../../../utils/rest-api';
import { restBaseQuery } from '../../../utils/rest-base-query';
import { getCurrentMimeTypeFilter, getAllMediaCountRequest } from '../../data/utilities';

const restURL = window.godamRestRoute?.url || window.wpApiSettings?.root || '/wp-json/';

/**
 * Poll a folder-ZIP build job until it finishes.
 *
 * The download endpoint now returns a job id immediately and builds the archive in the
 * background (so large folders no longer time out the request). This polls the status
 * endpoint until the job is `completed` or `failed`, or the timeout is reached.
 *
 * @param {string} jobId                      The job id returned by the downloadZip mutation.
 * @param {Object} [options]                  Polling options.
 * @param {number} [options.intervalMs=2000]  Delay between polls.
 * @param {number} [options.timeoutMs=180000] Give up after this long.
 * @return {Promise<Object>} Resolves with { status, zip_url, zip_name, message }.
 */
export async function pollZipJobStatus( jobId, { intervalMs = 2000, timeoutMs = 180000 } = {} ) {
	const url = `${ restURL }godam/v1/media-library/download-folder-status/${ jobId }`;
	const start = Date.now();

	while ( Date.now() - start < timeoutMs ) {
		try {
			const res = await restFetch( url );
			const json = await res.json();

			// A WP_Error (e.g. 404 unknown/expired job, 403 not-owner) serialises as
			// { code, message, data: { status: <httpCode> } } — so `res.ok` is the reliable
			// signal, not `data.status` (which would be the HTTP code, not the job status).
			if ( ! res.ok ) {
				return { status: 'failed', message: json?.message || __( 'Failed to prepare the ZIP file.', 'godam' ) };
			}

			const data = json?.data || {};

			if ( data.status === 'completed' || data.status === 'failed' ) {
				return data;
			}
		} catch ( e ) {
			// Transient network error — keep polling until the timeout.
		}

		await new Promise( ( resolve ) => setTimeout( resolve, intervalMs ) );
	}

	return { status: 'failed', message: __( 'Timed out while preparing the ZIP file.', 'godam' ) };
}

export const folderApi = createApi( {
	reducerPath: 'folderApi',
	baseQuery: restBaseQuery( { baseUrl: restURL } ),
	tagTypes: [ 'Folder' ],
	endpoints: ( builder ) => ( {
		getAllMediaCount: builder.query( {
			async queryFn( arg, api, extraOptions, baseQuery ) {
				// The base query sends the REST nonce, so the count runs as the current user
				// (matching the grid). Without it the request is anonymous and only counts
				// public media, undercounting when private/pending attachments exist.
				const result = await baseQuery( getAllMediaCountRequest() );

				if ( result.error ) {
					return { error: result.error };
				}

				const totalMediaCount = parseInt( result.meta?.response?.headers.get( 'X-WP-Total' ) || '0', 10 );

				return { data: totalMediaCount };
			},
		} ),
		getCategoryMediaCount: builder.query( {
			query: ( { folderId } ) => {
				const mimeTypeParams = getCurrentMimeTypeFilter();

				return {
					url: `godam/v1/media-library/category-count/${ folderId }`,
					params: mimeTypeParams,
				};
			},
		} ),
		getFolders: builder.query( {
			query: ( options = {} ) => {
				const isSpecial = options.bookmark || options.locked;

				const mimeTypeParams = getCurrentMimeTypeFilter();

				const params = {
					_fields: 'id,name,parent,attachmentCount,meta',
					per_page: isSpecial ? 100 : 20,
					...( options.bookmark ? { bookmark: true } : {} ),
					...( options.locked ? { locked: true } : {} ),
					...( options.page ? { page: options.page } : {} ),
					...mimeTypeParams,
				};

				return {
					url: 'godam/v1/media-library/media-folders',
					params,
				};
			},
			transformResponse: ( responseData, meta ) => {
				// Extract headers from meta.response.headers
				const headers = meta.response.headers;
				const totalItems = headers.get( 'X-Wp-Total' ) || headers.get( 'x-wp-total' );
				const totalPages = headers.get( 'X-Wp-Totalpages' ) || headers.get( 'x-wp-totalpages' );

				return {
					data: responseData, // Your original response data
					total: totalItems ? parseInt( totalItems, 10 ) : 0,
					totalPages: totalPages ? parseInt( totalPages, 10 ) : 0,
				};
			},
			providesTags: [ 'Folder' ],
		} ),
		createFolder: builder.mutation( {
			query: ( data ) => ( {
				url: 'wp/v2/media-folder',
				method: 'POST',
				body: data,
			} ),
			// NOTE: intentionally NOT invalidating 'Folder' here. The createFolder reducer
			// pushes the new folder optimistically; a refetch would replace page 1 with the
			// server's first 20 (name ASC) and drop a freshly-created folder that sorts onto
			// a later page until Load More / reload.
		} ),
		updateFolder: builder.mutation( {
			query: ( data ) => ( {
				url: `wp/v2/media-folder/${ data.id }`,
				method: 'POST',
				body: data,
			} ),
		} ),
		deleteFolder: builder.mutation( {
			query: ( id ) => ( {
				url: `wp/v2/media-folder/${ id }`,
				params: {
					force: true,
				},
				method: 'DELETE',
			} ),
			invalidatesTags: [ 'Folder' ],
		} ),
		bulkDeleteFolders: builder.mutation( {
			query: ( folderIds ) => ( {
				url: 'godam/v1/media-library/bulk-delete-folders',
				method: 'DELETE',
				body: { folder_ids: folderIds, force: true },
				headers: {
					'Content-Type': 'application/json',
				},
			} ),
			invalidatesTags: [ 'Folder' ],
		} ),
		bulkLockFolders: builder.mutation( {
			query: ( { folderIds, lockedStatus } ) => ( {
				url: 'godam/v1/media-library/bulk-lock-folders',
				method: 'POST',
				body: {
					folder_ids: folderIds,
					locked_status: lockedStatus,
				},
				headers: {
					'Content-Type': 'application/json',
				},
			} ),
		} ),
		bulkBookmarkFolders: builder.mutation( {
			query: ( { folderIds, bookmarkStatus } ) => ( {
				url: 'godam/v1/media-library/bulk-bookmark-folders',
				method: 'POST',
				body: {
					folder_ids: folderIds,
					bookmark_status: bookmarkStatus,
				},
				headers: {
					'Content-Type': 'application/json',
				},
			} ),
		} ),
		assignFolder: builder.mutation( {
			query: ( { attachmentIds, folderTermId } ) => ( {
				url: 'godam/v1/media-library/assign-folder',
				method: 'POST',
				body: {
					attachment_ids: attachmentIds,
					folder_term_id: folderTermId,
				},
			} ),
		} ),
		downloadZip: builder.mutation( {
			query: ( { folderId } ) => ( {
				url: `godam/v1/media-library/download-folder/${ folderId }`,
				method: 'POST',
			} ),
		} ),
		updateSidebarPreference: builder.mutation( {
			query: ( hidden ) => ( {
				url: 'godam/v1/media-library/sidebar-preference',
				method: 'POST',
				body: { hidden },
			} ),
		} ),
		searchFolders: builder.query( {
			async queryFn( { searchTerm, page = 1, perPage = 10 }, api, extraOptions, baseQuery ) {
				const result = await baseQuery( {
					url: `wp/v2/media-folder`,
					params: {
						search: searchTerm,
						page,
						per_page: perPage,
						// Include parent + meta so a folder selected from search keeps its
						// lock/bookmark state. With only id,name the selected folder lost its
						// meta, defeating the locked-folder checks downstream.
						_fields: 'id,name,parent,meta',
					},
				} );

				if ( result.error ) {
					return { error: result.error };
				}

				const totalPages = parseInt(
					result.meta?.response?.headers.get( 'X-WP-Totalpages' ) || '0',
					10,
				);

				return {
					data: {
						items: result.data,
						totalPages,
						currentPage: page,
					},
				};
			},
		} ),
	} ),
} );

export const {
	useGetAllMediaCountQuery,
	useGetCategoryMediaCountQuery,
	useGetFoldersQuery,
	useCreateFolderMutation,
	useUpdateFolderMutation,
	useDeleteFolderMutation,
	useBulkDeleteFoldersMutation,
	useBulkLockFoldersMutation,
	useBulkBookmarkFoldersMutation,
	useAssignFolderMutation,
	useDownloadZipMutation,
	useUpdateSidebarPreferenceMutation,
	useSearchFoldersQuery,
} = folderApi;
