/**
 * External dependencies
 */
import { useDispatch } from 'react-redux';

/**
 * WordPress dependencies
 */
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { ERROR_TYPE } from './enums';

/**
 * Whether the analytics proxy answered that the service refused this site's
 * request: its API key or licence (`invalid_key`), or too many key checks
 * (`rate_limited`).
 *
 * @since n.e.x.t
 *
 * @param {Object|undefined} data The proxy's answer, as the query's transformResponse returns it.
 * @return {boolean} True when the request was refused.
 */
export const isAnalyticsRefused = ( data ) =>
	ERROR_TYPE.INVALID_KEY === data?.errorType || ERROR_TYPE.RATE_LIMITED === data?.errorType;

/**
 * Fetch again every query of an API that failed.
 *
 * Cards that fetch on their own keep the failure they got while the service was
 * down, and would show it until a reload.
 *
 * @param {Object} api RTK Query API.
 * @return {Function} Thunk.
 */
const refetchFailedQueries = ( api ) => ( dispatch, getState ) => {
	Object.values( getState()[ api.reducerPath ].queries ).forEach( ( query ) => {
		// Some routes keep a failure as data: `errorType`, or `error` for the store cards.
		if ( 'rejected' === query?.status || query?.data?.errorType || query?.data?.error ) {
			dispatch( api.endpoints[ query.endpointName ].initiate( query.originalArgs, { forceRefetch: true, subscribe: false } ) );
		}
	} );
};

/**
 * Why a page has no numbers to show, read from its main query, for the error card.
 *
 * The answer only changes once a request settles: RTK Query clears `isError` the
 * moment a refetch starts, so reading it directly would take the card away for the
 * length of every retry and flash an empty page.
 *
 * @since n.e.x.t
 *
 * @param {Object}  options
 * @param {Object}  options.query     The main query hook's result.
 * @param {Object}  options.api       The RTK Query API the page's cards use.
 * @param {boolean} options.enabled   Whether the page asked for analytics at all.
 * @param {boolean} options.connected Whether the site has a valid key. Without one an outage shows nothing, because the onboarding overlay covers the page.
 * @return {{errorType: ?string, message: *, errorCode: string, checking: boolean, lastChecked: ?Date, recoveries: number, pageRef: Object}} What the card shows; `errorType` is null when there is nothing to show.
 */
const useAnalyticsOutage = ( { query, api, enabled, connected } ) => {
	const { data, error, isError, isFetching } = query;

	let failure = null;
	if ( enabled && ! isError && isAnalyticsRefused( data ) ) {
		failure = data.errorType;
	} else if ( enabled && connected && ( isError || ERROR_TYPE.MICROSERVICE_ERROR === data?.errorType ) ) {
		failure = ERROR_TYPE.MICROSERVICE_ERROR;
	}

	// The last settled answer, kept while a request is in flight.
	const settled = useRef( null );
	if ( ! isFetching ) {
		settled.current = failure;
	}
	const errorType = settled.current;

	const [ lastChecked, setLastChecked ] = useState( null );
	const [ errorCode, setErrorCode ] = useState( '' );
	useEffect( () => {
		if ( isFetching || ! failure ) {
			return;
		}
		setLastChecked( new Date() );
		// After a failed request `data` still holds the answer before it.
		setErrorCode( String( ( isError ? error?.data?.errorType || error?.status : failure ) || '' ) );
	}, [ isFetching, failure, isError, error ] );

	const dispatch = useDispatch();
	const pageRef = useRef( null );
	const [ recoveries, setRecoveries ] = useState( 0 );
	const hadError = useRef( false );
	useEffect( () => {
		// `enabled` turning false also clears the error, but that is not a recovery.
		if ( enabled && hadError.current && ! errorType ) {
			setRecoveries( ( count ) => count + 1 );
			dispatch( refetchFailedQueries( api ) );

			// Try again had the focus and is gone. Keep keyboard users on the page.
			const { activeElement, body } = pageRef.current?.ownerDocument || {};
			if ( pageRef.current && ( ! activeElement || body === activeElement ) ) {
				pageRef.current.focus( { preventScroll: true } );
			}
		}
		hadError.current = !! errorType;
	}, [ enabled, errorType, api, dispatch ] );

	return {
		errorType,
		message: data?.message,
		errorCode,
		checking: !! errorType && !! isFetching,
		lastChecked,
		recoveries,
		pageRef,
	};
};

export default useAnalyticsOutage;
