/**
 * Internal dependencies
 */
import { MIN_RESEND_SECONDS, addRange, getUnsentRanges, getWatchedRanges, mergeRanges, subtractRanges } from './timeRanges';

describe( 'timeRanges', () => {
	it( 'merges overlapping and touching ranges', () => {
		expect( mergeRanges( [ [ 5, 8 ], [ 0, 2 ], [ 2, 3 ], [ 7, 10 ] ] ) ).toEqual( [ [ 0, 3 ], [ 5, 10 ] ] );
	} );

	it( 'drops empty and malformed ranges', () => {
		expect( mergeRanges( [ [ 3, 3 ], [ 4, 2 ], null, [ 1, 2 ] ] ) ).toEqual( [ [ 1, 2 ] ] );
	} );

	it( 'adds a range and keeps the list merged', () => {
		expect( addRange( [ [ 0, 2 ] ], 1.5, 4 ) ).toEqual( [ [ 0, 4 ] ] );
	} );

	it( 'subtracts ranges, splitting where needed', () => {
		expect( subtractRanges( [ [ 0, 10 ] ], [ [ 2, 4 ], [ 8, 12 ] ] ) ).toEqual( [ [ 0, 2 ], [ 4, 8 ] ] );
	} );

	it( 'returns the input unchanged when nothing overlaps', () => {
		expect( subtractRanges( [ [ 0, 2 ], [ 5, 6 ] ], [ [ 3, 4 ] ] ) ).toEqual( [ [ 0, 2 ], [ 5, 6 ] ] );
	} );

	it( 'getWatchedRanges drops seconds that only played out of view', () => {
		const ranges = [ [ 0, 20 ] ];
		const player = {
			played: () => ( { length: 1, start: ( i ) => ranges[ i ][ 0 ], end: ( i ) => ranges[ i ][ 1 ] } ),
			godamHiddenRanges: [ [ 5, 15 ] ],
			godamVisibleRanges: [ [ 0, 5 ], [ 10, 12 ], [ 15, 20 ] ],
		};
		expect( getWatchedRanges( player ) ).toEqual( [ [ 0, 5 ], [ 10, 12 ], [ 15, 20 ] ] );
	} );

	it( 'getWatchedRanges returns played ranges as-is when nothing was hidden', () => {
		const player = { played: () => ( { length: 1, start: () => 1, end: () => 4 } ) };
		expect( getWatchedRanges( player ) ).toEqual( [ [ 1, 4 ] ] );
	} );

	describe( 'getUnsentRanges', () => {
		it( 'returns everything when nothing was sent yet', () => {
			expect( getUnsentRanges( [ [ 0, 20 ] ], undefined ) ).toEqual( [ [ 0, 20 ] ] );
			expect( getUnsentRanges( [ [ 0, 20 ] ], [] ) ).toEqual( [ [ 0, 20 ] ] );
		} );

		it( 'returns only the part past what was sent', () => {
			expect( getUnsentRanges( [ [ 0, 40 ] ], [ [ 0, 20 ] ] ) ).toEqual( [ [ 20, 40 ] ] );
		} );

		it( 'returns nothing when nothing new was watched', () => {
			expect( getUnsentRanges( [ [ 0, 20 ] ], [ [ 0, 20 ] ] ) ).toEqual( [] );
		} );

		it( 'returns new pieces on both sides of what was sent', () => {
			expect( getUnsentRanges( [ [ 0, 50 ] ], [ [ 10, 30 ] ] ) ).toEqual( [ [ 0, 10 ], [ 30, 50 ] ] );
		} );

		it( 'returns a separate range watched after a skip', () => {
			expect( getUnsentRanges( [ [ 0, 20 ], [ 60, 70 ] ], [ [ 0, 20 ] ] ) ).toEqual( [ [ 60, 70 ] ] );
		} );

		it( 'drops leftovers shorter than MIN_RESEND_SECONDS', () => {
			expect( MIN_RESEND_SECONDS ).toBe( 0.5 );
			expect( getUnsentRanges( [ [ 0, 20.3 ] ], [ [ 0, 20 ] ] ) ).toEqual( [] );
			expect( getUnsentRanges( [ [ 0, 20.0001 ], [ 30, 40 ] ], [ [ 0, 20 ] ] ) ).toEqual( [ [ 30, 40 ] ] );
			expect( getUnsentRanges( [ [ 0, 20.5 ] ], [ [ 0, 20 ] ] ) ).toEqual( [ [ 20, 20.5 ] ] );
		} );

		it( 'does not drop short ranges on the first send', () => {
			expect( getUnsentRanges( [ [ 3, 3.2 ] ], [] ) ).toEqual( [ [ 3, 3.2 ] ] );
		} );
	} );
} );
