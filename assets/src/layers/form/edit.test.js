/**
 * Layer API (#2293): the Form layer opens its form provider's panel.
 */

/**
 * Internal dependencies
 */
import '../../../../tests/js/mock-form-provider-panels';

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';
import { configureStore } from '@reduxjs/toolkit';
import { registerLayerVariation } from '@godam/layers';

/**
 * Internal dependencies
 */
import FormLayer from './edit';
import { registerEditorLayerTypes } from '../../../../pages/video-editor/layers';

jest.mock( '../cta/edit', () => () => null );
jest.mock( '../hotspot/edit', () => () => null );
jest.mock( '../poll/edit', () => () => null );
jest.mock( '../ad/edit', () => () => null );
jest.mock( '../../../../pages/video-editor/components/layers/LayersHeader.js', () => () => null );
jest.mock( '../../../../pages/video-editor/components/shared/color-picker/ColorPickerButton.jsx', () => () => null );
jest.mock( '../../../../pages/video-editor/components/forms/FormProviderPanel', () => ( props ) =>
	require( 'react' ).createElement( 'div', { 'data-form-panel': `shared:${ props.provider.name }` } ),
);
jest.mock( '../../../../pages/video-editor/components/controls', () => {
	const { createElement: h, Fragment } = require( 'react' );
	return {
		VeSection: ( { children } ) => h( Fragment, null, children ),
		VeColorList: ( { children } ) => h( Fragment, null, children ),
		VeToggle: ( { disabled } ) => h( 'input', { type: 'checkbox', 'data-test-id': 'allow-skip', disabled } ),
		VeSelect: ( { options, onChange } ) => h(
			'select',
			{ 'data-test-id': 'provider-picker', onChange: ( event ) => onChange( event.target.value ) },
			options.map( ( option ) => h( 'option', { key: option.value, value: option.value, disabled: option.disabled }, option.label ) ),
		),
	};
} );
jest.mock( '../../../../pages/video-editor/redux/slice/videoSlice', () => ( {
	updateLayerField: ( payload ) => ( { type: 'updateLayerField', payload } ),
} ) );

window.videoData = { wpformsActive: true };
window.godamVideoEditorConfig = {};
registerEditorLayerTypes();
registerLayerVariation( 'form', { name: 'acme-forms', title: 'Acme Forms', idField: 'acme_form_id' } );
registerLayerVariation( 'form', { name: 'themed-forms', title: 'Themed Forms', idField: 'themed_form_id', attributes: { theme: 'dark' } } );

describe( 'Layer API: FormLayer panel', () => {
	let container, root, dispatched;

	const render = ( layer ) => {
		const store = configureStore( {
			reducer: {
				videoReducer: ( state = { layers: [ layer ] }, action ) => {
					if ( action.type === 'updateLayerField' ) {
						dispatched.push( action );
					}
					return state;
				},
			},
		} );
		act( () => {
			root.render(
				<Provider store={ store }>
					<FormLayer layerID={ layer.id } goBack={ () => {} } duration={ 60 } />
				</Provider>,
			);
		} );
	};
	const panel = () => container.querySelector( '[data-form-panel]' )?.dataset.formPanel;
	const allowSkip = () => container.querySelector( '[data-test-id="allow-skip"]' );
	const picker = () => container.querySelector( '[data-test-id="provider-picker"]' );

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		container = document.createElement( 'div' );
		root = createRoot( container );
		dispatched = [];
	} );

	afterEach( () => act( () => root.unmount() ) );

	it( 'opens the layer\'s form provider panel', () => {
		render( { id: 'l1', type: 'form', form_type: 'wpforms' } );
		expect( panel() ).toBe( 'wpforms' );
		expect( allowSkip().disabled ).toBe( false );
	} );

	it( 'opens Gravity Forms for an older layer with no form_type', () => {
		render( { id: 'l1', type: 'form' } );
		expect( panel() ).toBe( 'gravity' );
	} );

	it( 'disables the shared settings when the provider\'s plugin is inactive', () => {
		render( { id: 'l1', type: 'form', form_type: 'cf7' } );
		expect( panel() ).toBe( 'cf7' );
		expect( allowSkip().disabled ).toBe( true );
	} );

	it( 'opens the shared panel for an add-on provider without its own', () => {
		render( { id: 'l1', type: 'form', form_type: 'acme-forms' } );
		expect( panel() ).toBe( 'shared:acme-forms' );
	} );

	it( 'warns and offers the form plugins when nothing provides the layer\'s form', () => {
		render( { id: 'l1', type: 'form', form_type: 'mystery' } );
		expect( panel() ).toBeUndefined();
		expect( container.textContent ).toContain( 'The form plugin stored on this layer ("mystery") is not available.' );
		expect( picker() ).not.toBeNull();
		// The layer can still be repaired, so its shared settings stay editable.
		expect( allowSkip().disabled ).toBe( false );
	} );

	it( 'opens a layer with an empty form_type instead of crashing', () => {
		render( { id: 'l1', type: 'form', form_type: '' } );
		expect( panel() ).toBeUndefined();
		expect( container.textContent ).toContain( 'This layer has no form plugin set.' );
		expect( picker() ).not.toBeNull();
	} );

	it( 'keeps the stored form_type until a form plugin is picked', () => {
		render( { id: 'l1', type: 'form', form_type: 'mystery' } );
		expect( dispatched ).toEqual( [] );

		const select = picker();
		act( () => {
			select.value = 'wpforms';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );

		expect( dispatched ).toContainEqual( { type: 'updateLayerField', payload: { id: 'l1', field: 'form_type', value: 'wpforms' } } );
	} );

	it( 'sets form_type when the picked provider was registered with its own attributes', () => {
		render( { id: 'l1', type: 'form', form_type: 'mystery' } );

		const select = picker();
		act( () => {
			select.value = 'themed-forms';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );

		expect( dispatched ).toContainEqual( { type: 'updateLayerField', payload: { id: 'l1', field: 'form_type', value: 'themed-forms' } } );
		expect( dispatched ).toContainEqual( { type: 'updateLayerField', payload: { id: 'l1', field: 'theme', value: 'dark' } } );
	} );

	it( 'renders nothing when the layer is missing from the store', () => {
		const store = configureStore( { reducer: { videoReducer: ( state = { layers: [] } ) => state } } );
		act( () => {
			root.render(
				<Provider store={ store }>
					<FormLayer layerID="missing" goBack={ () => {} } duration={ 60 } />
				</Provider>,
			);
		} );
		expect( container.textContent ).toBe( '' );
	} );
} );
