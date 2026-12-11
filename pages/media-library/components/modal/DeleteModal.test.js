/**
 * Unit tests for the toast DeleteModal shows after a bulk delete.
 *
 * A partial failure comes back as a 200 body with an `errors` array. Its usual
 * cause is a locked folder, so it is a `fail` (warning) toast, the same as a full
 * failure caused by a lock, and not an `error` with Contact Support.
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
import DeleteModal from './DeleteModal';
import folderReducer from '../../redux/slice/folders';

const mockBulkDelete = jest.fn();

jest.mock( '@wordpress/components', () => {
	const { forwardRef } = jest.requireActual( 'react' );
	return {
		Modal: ( { children } ) => <div>{ children }</div>,
		Button: forwardRef( ( { text, onClick }, ref ) => (
			<button ref={ ref } onClick={ onClick }>{ text }</button>
		) ),
	};
} );

jest.mock( '../../redux/api/folders', () => ( {
	useDeleteFolderMutation: () => [ jest.fn() ],
	useBulkDeleteFoldersMutation: () => [ mockBulkDelete ],
} ) );

jest.mock( '../../data/media-grid', () => ( {
	triggerFilterChange: jest.fn(),
} ) );

describe( 'DeleteModal bulk delete toast', () => {
	let store, root, container;

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		const initial = folderReducer( undefined, { type: '@@init' } );
		store = configureStore( {
			reducer: { FolderReducer: folderReducer },
			preloadedState: {
				FolderReducer: {
					...initial,
					modals: { ...initial.modals, delete: true },
					currentContextMenuFolder: { id: 7, name: 'Seven' },
					isMultiSelecting: true,
					multiSelectedFolderIds: [ 7, 8 ],
				},
			},
		} );
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
		act( () => {
			root.render( <Provider store={ store }><DeleteModal /></Provider> );
		} );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		container.remove();
		mockBulkDelete.mockReset();
	} );

	const confirmDelete = async () => {
		const button = [ ...container.querySelectorAll( 'button' ) ].find( ( el ) => el.textContent === 'Delete' );
		await act( async () => {
			button.click();
		} );
	};

	it( 'shows a partial failure as a `fail` toast', async () => {
		mockBulkDelete.mockReturnValue( {
			unwrap: () => Promise.resolve( { message: 'Some folders are locked', errors: [ { id: 8 } ] } ),
		} );

		await confirmDelete();

		expect( store.getState().FolderReducer.snackbar ).toEqual(
			expect.objectContaining( { message: 'Some folders are locked', type: 'fail' } ),
		);
	} );

	it( 'shows a full success as a `success` toast', async () => {
		mockBulkDelete.mockReturnValue( { unwrap: () => Promise.resolve( { errors: [] } ) } );

		await confirmDelete();

		expect( store.getState().FolderReducer.snackbar.type ).toBe( 'success' );
	} );
} );
