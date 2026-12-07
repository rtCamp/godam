/**
 * Unit tests for how `moveAttachments()` reports a failed move.
 *
 * The Move to folder modal shows a failure inside itself (the page's toast is
 * portalled to <body>, outside the modal's focus trap), so it asks for the notice
 * back with `notify: false` and no toast. Every other caller still gets the toast.
 */

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';
import { configureStore } from '@reduxjs/toolkit';

/**
 * Internal dependencies
 */
import useMoveAttachments from './useMoveAttachments';
import folderReducer from '../redux/slice/folders';
import { refreshAfterMove } from '../data/media-grid';

const mockAssign = jest.fn();

jest.mock( '../redux/api/folders', () => ( {
	useAssignFolderMutation: () => [ mockAssign ],
} ) );

jest.mock( '../data/media-grid', () => ( {
	refreshAfterMove: jest.fn(),
} ) );

describe( 'useMoveAttachments failure reporting', () => {
	let store, root, moveAttachments;

	const Probe = () => {
		( { moveAttachments } = useMoveAttachments() );
		return null;
	};

	const rejectWith = ( error ) => mockAssign.mockReturnValue( { unwrap: () => Promise.reject( error ) } );
	const toastMessage = () => store.getState().FolderReducer.snackbar.message;

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		store = configureStore( { reducer: { FolderReducer: folderReducer } } );
		root = createRoot( document.createElement( 'div' ) );
		act( () => {
			root.render( <Provider store={ store }><Probe /></Provider> );
		} );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		mockAssign.mockReset();
		refreshAfterMove.mockClear();
	} );

	it( 'returns the notice and shows no toast with notify: false', async () => {
		rejectWith( { status: 500, data: { message: 'Service unavailable' } } );

		let result;
		await act( async () => {
			result = await moveAttachments( { attachmentIds: [ 5 ], targetFolderId: 12, sourceFolderId: -1, notify: false } );
		} );

		expect( result ).toEqual( {
			success: false,
			notice: { message: 'Service unavailable', type: 'error' },
			refresh: expect.any( Function ),
		} );
		expect( toastMessage() ).toBe( '' );
	} );

	it( 'leaves the refresh to the caller with notify: false', async () => {
		rejectWith( { status: 500, data: { message: 'Service unavailable' } } );

		let result;
		await act( async () => {
			result = await moveAttachments( { attachmentIds: [ 5 ], targetFolderId: 12, sourceFolderId: -1, notify: false } );
		} );

		// A list-view reload now would close the modal before its notice is read.
		expect( refreshAfterMove ).not.toHaveBeenCalled();

		result.refresh();

		// Nothing is parked for after the reload: the modal has already shown it.
		expect( refreshAfterMove ).toHaveBeenCalledTimes( 1 );
		expect( refreshAfterMove ).toHaveBeenCalledWith();
	} );

	it( 'keeps a refused move a plain `fail`, with no toast either', async () => {
		rejectWith( { status: 403, data: { code: 'godam_folder_locked', message: 'Locked' } } );

		let result;
		await act( async () => {
			result = await moveAttachments( { attachmentIds: [ 5 ], targetFolderId: 12, sourceFolderId: -1, notify: false } );
		} );

		expect( result.notice ).toEqual( { message: 'Locked', type: 'fail' } );
		expect( toastMessage() ).toBe( '' );
	} );

	it( 'still shows the toast by default', async () => {
		rejectWith( { status: 500, data: { message: 'Service unavailable' } } );

		await act( async () => {
			await moveAttachments( { attachmentIds: [ 5 ], targetFolderId: 12, sourceFolderId: -1 } );
		} );

		expect( toastMessage() ).toBe( 'Service unavailable' );
		expect( store.getState().FolderReducer.snackbar.type ).toBe( 'error' );
		expect( refreshAfterMove ).toHaveBeenCalledWith( { notice: { message: 'Service unavailable', type: 'error' } } );
	} );
} );
