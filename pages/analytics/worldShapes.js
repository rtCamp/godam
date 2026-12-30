/**
 * Play counts for the "Views by Location" map, grouped by map shape.
 *
 * The shapes are in assets/src/geo/world-countries.json: Natural Earth 5.1.1,
 * India point of view, so India is drawn with its official border. Each shape
 * is named as the analytics service names the country ("USA", "England").
 * bin/geo/build_world_countries.py rebuilds the file.
 */

/**
 * Places the analytics service names that have no shape of their own in that
 * data. Their plays shade the shape they sit inside.
 */
const SHAPE_ALIASES = {
	Kosovo: 'Republic of Serbia',
	'Western Sahara': 'Morocco',
};

/** Plays with no known country. They stay in the list but have no shape. */
const UNKNOWN_COUNTRY = 'Unknown';

/**
 * Add up plays per map shape.
 *
 * @param {Object<string, number>} countryViews Plays keyed by country name.
 * @return {Map<string, {country: string, views: number}>} Keyed by shape name.
 * `country` is the name or names the plays came in under, most plays first
 * ("Morocco / Western Sahara").
 */
export function viewsByShape( countryViews ) {
	const shapes = new Map();

	Object.entries( countryViews || {} )
		.filter( ( [ name, views ] ) => name !== UNKNOWN_COUNTRY && views > 0 )
		.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
		.forEach( ( [ name, views ] ) => {
			const shapeName = SHAPE_ALIASES[ name ] || name;
			const shape = shapes.get( shapeName );
			shapes.set( shapeName, {
				country: shape ? `${ shape.country } / ${ name }` : name,
				views: ( shape?.views || 0 ) + views,
			} );
		} );

	return shapes;
}
