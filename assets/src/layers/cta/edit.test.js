/**
 * Unit tests for the Media Editor's card CTA preview: the card's button links to
 * the stored link only when it is an http(s) or mailto URL.
 */

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';
import { configureStore } from '@reduxjs/toolkit';
/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import CTALayer from './edit';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

// The real slice reads a `godamSettings` global at import time; only the action
// creator matters here.
jest.mock( '../../../../pages/video-editor/redux/slice/videoSlice', () => ( {
	updateLayerField: ( payload ) => ( { type: 'updateLayerField', payload } ),
} ) );

// The settings panels are not under test, and need store state the preview does not.
jest.mock( '../../../../pages/video-editor/components/cta/CardCTA', () => ( {
	__esModule: true,
	default: ( { imageMedia } ) => imageMedia?.source_url ? require( 'react' ).createElement( 'img', { className: 'card-cta-test-image', src: imageMedia.source_url, alt: '' } ) : null,
	isMediaGone: ( error ) => error?.code === 'rest_post_invalid_id',
} ) );
jest.mock( '../../../../pages/video-editor/components/cta/HtmlCTA', () => () => null );
jest.mock( '../../../../pages/video-editor/components/layers/LayersHeader.js', () => () => null );
jest.mock( '../../../../pages/video-editor/components/layers/shared/TriggerSection.jsx', () => () => null );

const renderCta = ( layerFields ) => {
	const layer = { id: 'C1', type: 'cta', cta_type: 'image', imageCtaButtonText: 'Shop now', ...layerFields };
	const store = configureStore( {
		reducer: { videoReducer: ( state = { layers: [ layer ] } ) => state },
	} );
	const placeholder = document.createElement( 'div' );
	placeholder.id = 'easydam-layer-placeholder';
	document.body.appendChild( placeholder );
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );

	act( () => {
		root.render( <Provider store={ store }><CTALayer layerID="C1" goBack={ () => {} } duration={ 10 } /></Provider> );
	} );

	const button = placeholder.querySelector( 'a.godam-cta-btn' );
	const result = {
		button,
		href: button ? button.getAttribute( 'href' ) : null,
		text: button ? button.textContent : null,
	};

	act( () => root.unmount() );
	placeholder.remove();
	container.remove();

	return result;
};

describe( 'CTALayer card preview', () => {
	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
	} );

	it.each( [
		[ 'a javascript: link', 'javascript:alert(1)' ],
		[ 'a mixed-case javascript: link', 'JaVaScRiPt:alert(1)' ],
		[ 'a data: link', 'data:text/html,<script>alert(1)</script>' ],
		[ 'a vbscript: link', 'vbscript:msgbox(1)' ],
	] )( 'does not use %s as the button link', ( name, imageLink ) => {
		const { button, href, text } = renderCta( { imageLink } );

		// The button is still shown, styled the same, just not pointing anywhere harmful.
		expect( button ).not.toBeNull();
		expect( text ).toBe( 'Shop now' );
		expect( href ).toBe( '#' );
	} );

	it.each( [
		[ 'an http link', 'http://example.com/x' ],
		[ 'an https link', 'https://example.com/x?a=1&b=2' ],
		[ 'a mailto link', 'mailto:hello@example.com' ],
	] )( 'uses %s as the button link', ( name, imageLink ) => {
		const { href, text } = renderCta( { imageLink } );

		expect( href ).toBe( imageLink );
		expect( text ).toBe( 'Shop now' );
	} );

	it( 'points the button at # when no link is set', () => {
		const { href } = renderCta( {} );

		expect( href ).toBe( '#' );
	} );
} );

describe( 'CTALayer attachment request', () => {
	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		apiFetch.mockReset();
	} );

	const renderWithImage = async () => {
		const actions = [];
		const layer = { id: 'C1', type: 'cta', cta_type: 'image', image: 52 };
		const store = configureStore( {
			reducer: ( state = { videoReducer: { layers: [ layer ] } }, action ) => {
				actions.push( action );
				return state;
			},
		} );
		const placeholder = document.createElement( 'div' );
		placeholder.id = 'easydam-layer-placeholder';
		document.body.appendChild( placeholder );
		const container = document.createElement( 'div' );
		document.body.appendChild( container );
		const root = createRoot( container );
		await act( async () => {
			root.render( <Provider store={ store }><CTALayer layerID="C1" goBack={ () => {} } duration={ 10 } /></Provider> );
		} );
		const images = [ ...document.querySelectorAll( '.card-cta-test-image, .godam-cta-card-image img' ) ].map( ( img ) => img.getAttribute( 'src' ) );
		act( () => root.unmount() );
		placeholder.remove();
		container.remove();
		return { images, actions: actions.filter( ( action ) => action.type === 'updateLayerField' ) };
	};

	it( 'fetches once and supplies both previews', async () => {
		apiFetch.mockResolvedValue( { source_url: 'https://example.test/cta.png' } );
		const { images } = await renderWithImage();
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( apiFetch ).toHaveBeenCalledWith( { path: '/wp/v2/media/52' } );
		expect( images ).toEqual( [ 'https://example.test/cta.png', 'https://example.test/cta.png' ] );
	} );

	it.each( [
		[ 'missing attachment', { code: 'rest_post_invalid_id' }, true ],
		[ 'hidden route', { code: 'rest_no_route', data: { status: 404 } }, false ],
		[ 'server error', { code: 'internal_server_error', data: { status: 500 } }, false ],
	] )( 'handles %s', async ( label, error, shouldClear ) => {
		apiFetch.mockRejectedValue( error );
		const { actions } = await renderWithImage();
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( actions ).toEqual( shouldClear ? [ { type: 'updateLayerField', payload: { id: 'C1', field: 'image', value: 0 } } ] : [] );
	} );
} );
