/**
 * Unit tests for when the Move to folder modal refreshes the view after a failed move.
 *
 * A failed move can still have moved some items, so the view is re-read. In list
 * view that is a page reload, which would take the modal and its notice with it,
 * so the modal holds the refresh back until it closes.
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
import MoveToFolderModal from './MoveToFolderModal';
import folderReducer, { openMoveToFolder } from '../../redux/slice/folders';

const mockMoveAttachments = jest.fn();

jest.mock( '@wordpress/components', () => {
	const { forwardRef } = jest.requireActual( 'react' );
	return {
		Modal: ( { children } ) => <div>{ children }</div>,
		Button: forwardRef( ( { text, children, onClick, disabled }, ref ) => (
			<button ref={ ref } onClick={ onClick } disabled={ disabled }>{ text || children }</button>
		) ),
		Notice: ( { children } ) => <div className="notice">{ children }</div>,
		SearchControl: forwardRef( () => <input type="search" /> ),
		Spinner: () => null,
	};
} );

jest.mock( '@wordpress/icons', () => ( { Icon: () => null, lock: null } ) );

jest.mock( '../../redux/api/folders', () => ( {
	useSearchFoldersQuery: () => ( { data: undefined, isFetching: false } ),
} ) );

jest.mock( '../../hooks/useMoveAttachments', () => ( {
	__esModule: true,
	default: () => ( { moveAttachments: mockMoveAttachments, isMoving: false } ),
	UNCATEGORIZED_ID: 0,
} ) );

jest.mock( '../../../shared/ContactSupportLink', () => () => null );

describe( 'MoveToFolderModal refresh after a failed move', () => {
	let store, root, container;

	const buttonByText = ( text ) => [ ...container.querySelectorAll( 'button' ) ].find( ( el ) => el.textContent === text );

	const failMove = async ( refresh ) => {
		mockMoveAttachments.mockResolvedValue( {
			success: false,
			notice: { message: 'Service unavailable', type: 'error' },
			refresh,
		} );

		act( () => {
			container.querySelector( 'input[type="radio"]' ).click();
		} );
		await act( async () => {
			buttonByText( 'Move' ).click();
		} );
	};

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		store = configureStore( { reducer: { FolderReducer: folderReducer } } );
		store.dispatch( openMoveToFolder( { attachmentIds: [ 5 ] } ) );
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
		act( () => {
			root.render( <Provider store={ store }><MoveToFolderModal /></Provider> );
		} );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		container.remove();
		mockMoveAttachments.mockReset();
	} );

	it( 'keeps the notice up and refreshes only once the modal closes', async () => {
		const refresh = jest.fn();

		await failMove( refresh );

		expect( mockMoveAttachments ).toHaveBeenCalledWith( expect.objectContaining( { notify: false } ) );
		expect( container.querySelector( '.notice' ).textContent ).toBe( 'Service unavailable' );
		expect( refresh ).not.toHaveBeenCalled();

		act( () => {
			buttonByText( 'Cancel' ).click();
		} );

		expect( store.getState().FolderReducer.modals.moveToFolder ).toBe( false );
		expect( refresh ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'drops the held refresh when a retry succeeds', async () => {
		const refresh = jest.fn();

		await failMove( refresh );

		mockMoveAttachments.mockResolvedValue( { success: true } );
		await act( async () => {
			buttonByText( 'Move' ).click();
		} );

		// The successful move refreshed the view itself.
		expect( store.getState().FolderReducer.modals.moveToFolder ).toBe( false );
		expect( refresh ).not.toHaveBeenCalled();
	} );
} );
