/**
 * Unit tests for the Media Editor's Copy block helpers.
 *
 * The media details come from core's `wp/v2/media` route through `apiFetch`,
 * which adds the REST nonce (sites that close the route to logged-out requests
 * refuse a request without it). A failed request must not be cached: before,
 * one failed prefetch made every later Copy put a block with no video source on
 * the clipboard for the rest of the session.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import { copyGoDAMVideoBlock, getGoDAMVideoBlockMarkup, prefetchMediaDataForCopy, prefetchMediaDataForCopyBatch } from './index';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const media = ( id ) => ( {
	id,
	source_url: `https://example.test/video-${ id }.mp4`,
	mime_type: 'video/mp4',
	media_details: { width: 1920, height: 1080 },
	meta: {},
} );

describe( 'Copy block helpers', () => {
	let writeText;

	beforeEach( () => {
		apiFetch.mockReset();
		writeText = jest.fn( () => Promise.resolve() );
		Object.defineProperty( window.navigator, 'clipboard', { value: { writeText }, configurable: true } );
		Object.defineProperty( window, 'isSecureContext', { value: true, configurable: true } );
	} );

	it( 'reads the media through apiFetch and copies a block with the video source', async () => {
		apiFetch.mockResolvedValue( media( 101 ) );

		await expect( copyGoDAMVideoBlock( 101 ) ).resolves.toBe( true );

		expect( apiFetch ).toHaveBeenCalledWith( { path: '/wp/v2/media/101' } );
		expect( writeText.mock.calls[ 0 ][ 0 ] ).toContain( '"src":"https://example.test/video-101.mp4"' );
	} );

	it( 'reports failure and caches nothing when the media request fails', async () => {
		apiFetch.mockRejectedValueOnce( { code: 'rest_not_logged_in', data: { status: 401 } } );

		await expect( copyGoDAMVideoBlock( 102 ) ).resolves.toBe( false );
		expect( writeText ).not.toHaveBeenCalled();

		apiFetch.mockResolvedValueOnce( media( 102 ) );
		await expect( copyGoDAMVideoBlock( 102 ) ).resolves.toBe( true );

		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( writeText.mock.calls[ 0 ][ 0 ] ).toContain( '"src":"https://example.test/video-102.mp4"' );
	} );

	it( 'does not let a failed prefetch poison later copies', async () => {
		apiFetch.mockRejectedValueOnce( { code: 'rest_not_logged_in', data: { status: 401 } } );
		await prefetchMediaDataForCopy( 103 );

		apiFetch.mockResolvedValueOnce( media( 103 ) );
		await expect( copyGoDAMVideoBlock( 103 ) ).resolves.toBe( true );

		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( writeText.mock.calls[ 0 ][ 0 ] ).toContain( '"src":"https://example.test/video-103.mp4"' );
	} );

	it( 'returns no markup for the product guide when the media request fails', async () => {
		apiFetch.mockRejectedValueOnce( { code: 'rest_not_logged_in', data: { status: 401 } } );
		await expect( getGoDAMVideoBlockMarkup( 104 ) ).resolves.toBeNull();

		apiFetch.mockResolvedValueOnce( media( 104 ) );
		await expect( getGoDAMVideoBlockMarkup( 104 ) ).resolves.toContain( '"src":"https://example.test/video-104.mp4"' );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'shares the in-flight prefetch with a Copy click', async () => {
		let resolveFetch;
		apiFetch.mockReturnValueOnce( new Promise( ( resolve ) => {
			resolveFetch = resolve;
		} ) );

		const prefetch = prefetchMediaDataForCopy( 105 );
		const copy = copyGoDAMVideoBlock( 105 );
		resolveFetch( media( 105 ) );
		await prefetch;

		await expect( copy ).resolves.toBe( true );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'prefetches a page of copy payloads with one request', async () => {
		apiFetch.mockResolvedValueOnce( [ media( 201 ), media( 202 ), media( 203 ) ] );

		await prefetchMediaDataForCopyBatch( [ 201, 202, 203 ] );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( apiFetch ).toHaveBeenCalledWith( { path: '/wp/v2/media?include=201,202,203&per_page=3' } );
		await expect( copyGoDAMVideoBlock( 202 ) ).resolves.toBe( true );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( writeText.mock.calls[ 0 ][ 0 ] ).toContain( '"src":"https://example.test/video-202.mp4"' );
	} );

	it( 'lets a Copy click wait for the batch, and fetches an item the batch missed', async () => {
		let resolveBatch;
		apiFetch.mockReturnValueOnce( new Promise( ( resolve ) => {
			resolveBatch = resolve;
		} ) );

		const prefetch = prefetchMediaDataForCopyBatch( [ 211, 212 ] );
		const copyHit = copyGoDAMVideoBlock( 211 );
		const copyMiss = copyGoDAMVideoBlock( 212 );
		apiFetch.mockResolvedValueOnce( media( 212 ) );
		resolveBatch( [ media( 211 ) ] );
		await prefetch;

		await expect( copyHit ).resolves.toBe( true );
		await expect( copyMiss ).resolves.toBe( true );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( apiFetch ).toHaveBeenLastCalledWith( { path: '/wp/v2/media/212' } );
	} );

	it( 'skips items that are already cached', async () => {
		apiFetch.mockResolvedValueOnce( media( 221 ) );
		await prefetchMediaDataForCopy( 221 );
		apiFetch.mockResolvedValueOnce( [ media( 222 ) ] );

		await prefetchMediaDataForCopyBatch( [ 221, 222 ] );

		expect( apiFetch ).toHaveBeenLastCalledWith( { path: '/wp/v2/media?include=222&per_page=1' } );
	} );

	describe( 'on a plain-HTTP page', () => {
		beforeEach( () => {
			Object.defineProperty( window.navigator, 'clipboard', { value: undefined, configurable: true } );
			Object.defineProperty( window, 'isSecureContext', { value: false, configurable: true } );
			document.execCommand = jest.fn( () => true );
		} );

		afterEach( () => {
			delete document.execCommand;
		} );

		it( 'copies cached markup inside the click, with no await first', async () => {
			apiFetch.mockResolvedValueOnce( media( 106 ) );
			await prefetchMediaDataForCopy( 106 );

			const result = copyGoDAMVideoBlock( 106 );

			// execCommand needs the click's user gesture, so it must already have run.
			expect( document.execCommand ).toHaveBeenCalledWith( 'copy' );
			await expect( result ).resolves.toBe( true );
		} );

		it( 'reports failure when the browser refuses the copy', async () => {
			document.execCommand.mockReturnValue( false );
			apiFetch.mockResolvedValueOnce( media( 107 ) );

			await expect( copyGoDAMVideoBlock( 107 ) ).resolves.toBe( false );
		} );
	} );
} );
