/**
 * Unit tests for the "Views by Location" map: the bundled country shapes, and
 * how play counts land on them. Runs against the real map file and the real d3
 * build the analytics page loads, not stubs.
 */

/**
 * Internal dependencies
 */
import { generateCountryHeatmap } from './helper';
import { viewsByShape } from './worldShapes';
import world from '../../assets/src/geo/world-countries.json';

const d3 = require( '../../assets/src/libs/d3.js' );

const MAP_URL = 'https://example.com/blog/wp-content/plugins/godam/assets/src/geo/world-countries.json?ver=1';
const NO_PLAYS = '#ddd';
const TOP_OF_SCALE = 'rgb(171, 58, 108)';

const shapeNames = world.features.map( ( feature ) => feature.properties.name );

const renderMap = async ( countryViews ) => {
	document.body.innerHTML = '<div id="map"></div><div id="table"></div>';
	generateCountryHeatmap( countryViews, '#map', '#table' );
	await Promise.resolve();
};

const pathFor = ( name ) => [ ...document.querySelectorAll( '#map path' ) ]
	.find( ( path ) => d3.select( path ).datum().properties.name === name );
const fillOf = ( name ) => pathFor( name ).getAttribute( 'fill' );
const tooltipFor = ( name ) => {
	pathFor( name ).dispatchEvent( new window.MouseEvent( 'mouseover', { bubbles: true } ) );
	return document.querySelector( '.map-tooltip' ).textContent;
};

describe( 'world-countries.json', () => {
	// "West Bank" is the analytics service's name for Palestine, Gaza included.
	it.each( [
		[ 'Gilgit', 'India', [ 74.31, 35.92 ] ],
		[ 'Skardu', 'India', [ 75.63, 35.3 ] ],
		[ 'Muzaffarabad', 'India', [ 73.47, 34.37 ] ],
		[ 'Aksai Chin', 'India', [ 79.5, 35.2 ] ],
		[ 'Leh', 'India', [ 77.58, 34.16 ] ],
		[ 'Shaksgam', 'India', [ 76.5, 36.2 ] ],
		[ 'Islamabad', 'Pakistan', [ 73.05, 33.68 ] ],
		[ 'Gaza City', 'West Bank', [ 34.46, 31.51 ] ],
		[ 'Khan Yunis', 'West Bank', [ 34.31, 31.35 ] ],
		[ 'Ramallah', 'West Bank', [ 35.2, 31.9 ] ],
		[ 'East Jerusalem', 'West Bank', [ 35.234, 31.777 ] ],
		[ 'West Jerusalem', 'Israel', [ 35.21, 31.78 ] ],
		[ 'Tel Aviv', 'Israel', [ 34.79, 32.08 ] ],
		[ 'Ashkelon', 'Israel', [ 34.58, 31.67 ] ],
		[ 'El Arish', 'Egypt', [ 33.8, 31.1 ] ],
		[ 'Amman', 'Jordan', [ 35.93, 31.95 ] ],
		[ 'Andorra la Vella', 'Andorra', [ 1.52, 42.5 ] ],
		[ 'Singapore', 'Singapore', [ 103.82, 1.35 ] ],
	] )( 'draws %s inside %s only', ( place, country, point ) => {
		const owners = world.features
			.filter( ( feature ) => d3.geoContains( feature, point ) )
			.map( ( feature ) => feature.properties.name );
		expect( owners ).toEqual( [ country ] );
	} );

	it( 'has no inside-out shape, which d3 would paint over the whole map', () => {
		const insideOut = world.features.filter( ( feature ) => d3.geoArea( feature ) > Math.PI );
		expect( insideOut ).toEqual( [] );
	} );

	it( 'names countries as the analytics service does, each once', () => {
		expect( shapeNames ).toEqual( expect.arrayContaining( [
			'USA', 'England', 'Republic of Serbia', 'India', 'Morocco', 'West Bank', 'Turkey',
		] ) );
		expect( new Set( shapeNames ).size ).toBe( shapeNames.length );
		expect( shapeNames ).not.toContain( 'Antarctica' );
	} );
} );

describe( 'viewsByShape', () => {
	it( 'adds Kosovo to Serbia and Western Sahara to Morocco', () => {
		const shapes = viewsByShape( { 'Republic of Serbia': 3, Kosovo: 2, 'Western Sahara': 4, India: 1 } );

		expect( Object.fromEntries( shapes ) ).toEqual( {
			'Republic of Serbia': { country: 'Republic of Serbia / Kosovo', views: 5 },
			Morocco: { country: 'Western Sahara', views: 4 },
			India: { country: 'India', views: 1 },
		} );
	} );

	it( 'leaves out "Unknown" and countries with no plays', () => {
		expect( viewsByShape( { Unknown: 9, India: 0 } ).size ).toBe( 0 );
		expect( viewsByShape( null ).size ).toBe( 0 );
	} );
} );

describe( 'generateCountryHeatmap', () => {
	beforeEach( () => {
		window.d3 = { ...d3, json: jest.fn().mockResolvedValue( world ) };
		window.godamPluginData = { worldMapUrl: MAP_URL, flagBasePath: '/flags' };
	} );

	afterEach( () => {
		document.body.innerHTML = '';
		delete window.d3;
		delete window.godamPluginData;
	} );

	it( 'loads the bundled map, only when there is something to draw', async () => {
		await renderMap( {} );
		expect( window.d3.json ).not.toHaveBeenCalled();

		await renderMap( { India: 5 } );
		expect( window.d3.json.mock.calls ).toEqual( [ [ MAP_URL ] ] );
		expect( document.querySelectorAll( '#map path' ) ).toHaveLength( world.features.length );
	} );

	it( 'shades the countries with plays and no others', async () => {
		await renderMap( { India: 5, USA: 3, England: 2, 'Republic of Serbia': 1 } );

		const shaded = shapeNames.filter( ( name ) => fillOf( name ) !== NO_PLAYS );
		expect( shaded.sort() ).toEqual( [ 'England', 'India', 'Republic of Serbia', 'USA' ] );
		expect( fillOf( 'India' ) ).toBe( TOP_OF_SCALE );
	} );

	it( 'shades Serbia for Kosovo and names both in the tooltip', async () => {
		await renderMap( { Kosovo: 2, 'Republic of Serbia': 1, India: 1 } );

		expect( fillOf( 'Republic of Serbia' ) ).toBe( TOP_OF_SCALE );
		const tooltip = tooltipFor( 'Republic of Serbia' );
		expect( tooltip ).toContain( 'Kosovo / Republic of Serbia' );
		expect( tooltip ).toContain( '3 plays' );
		expect( tooltip ).toContain( '75%' );
	} );

	it( 'keeps "Unknown" in the list but out of the map colours', async () => {
		await renderMap( { Unknown: 90, India: 10 } );

		expect( fillOf( 'India' ) ).toBe( TOP_OF_SCALE );
		expect( document.querySelector( '#table' ).textContent ).toBe( 'Unknown90%India10%' );

		await renderMap( { Unknown: 5 } );
		expect( shapeNames.filter( ( name ) => fillOf( name ) !== NO_PLAYS ) ).toEqual( [] );
	} );
} );
