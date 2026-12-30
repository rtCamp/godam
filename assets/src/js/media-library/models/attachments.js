/* global jQuery, _, Backbone */
/**
 * Custom Collection model of DAM (GoDAM) Attachments for WordPress Media Library.
 *
 * This code defines a custom query and collection logic for interacting with a custom
 * media endpoint provided by the GoDAM plugin. It integrates with the WordPress Media
 * Library modal and supports infinite scrolling, pagination, and custom fetching logic.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { getRestNonce, isInvalidNonceError, refreshRestNonce } from '../../../../../pages/utils/rest-api';

/**
 * Derive a clear, user-facing message from a failed GoDAM tab request.
 *
 * The GoDAM tab proxies to Central with the stored API key. When that key is missing,
 * invalid, or was revoked, the request fails with a 401/403 (or the REST proxy returns
 * `success:false` carrying the upstream status). Without this the tab either span forever
 * or showed a misleading "No items found", so we translate the failure into an actionable
 * message the UI can display.
 *
 * @param {Object} source The failed jqXHR, or the `{ success:false, message }` response body.
 * @return {string} A human-readable error message.
 */
function deriveGodamTabError( source ) {
	const status = source?.status ?? null;
	const message = source?.responseJSON?.message || source?.message || '';

	// Authentication/authorization failures → the API key is the problem. Trust the HTTP
	// status when present; on the `success:false` path there is no status, so match only the
	// REST proxy's own phrasing ("GoDAM API returned HTTP status: 401") rather than any bare
	// 401/403 token, which could otherwise appear in an unrelated id/count and misclassify a
	// valid key.
	if ( 401 === status || 403 === status || /HTTP status:\s*40[13]\b/i.test( message ) ) {
		return __( 'Invalid or expired GoDAM API key. Please verify your API key on the GoDAM settings page.', 'godam' );
	}

	return message || __( 'Could not load your GoDAM media. Please try again.', 'godam' );
}

/**
 * Extended Attachments Collection to override the default `_requery` behavior.
 * It mirrors the query with a custom query model (`wp.media.godamQuery`).
 */
const Attachments = wp?.media?.model?.Attachments.extend( {
	/**
	 * Custom requery method to fetch updated attachments when properties change.
	 *
	 * @param {Backbone.Model} props - Props model containing query parameters.
	 */
	_requery( props ) {
		if ( props && props.get( 'query' ) ) {
			// Invoke built-in mirror with our own query.
			const queryProps = props.toJSON();
			const query = wp.media.godamQuery.get( queryProps );
			this.mirror( query );
		}
	},

	/**
	 * Whether more results are available.
	 * Delegates to the mirrored GODAMAttachmentCollection.
	 *
	 * @return {boolean} Whether more results are available.
	 */
	hasMore() {
		return this.mirroring ? this.mirroring.hasMore() : false;
	},

	/**
	 * Fetch more attachments from the server.
	 * Delegates to the mirrored GODAMAttachmentCollection.
	 *
	 * @param {Object} options
	 * @return {Promise} A promise to the attachment api.
	 */
	more( options ) {
		const deferred = jQuery.Deferred();
		const mirroring = this.mirroring;
		const attachments = this;

		if ( ! mirroring || ! mirroring.more ) {
			return deferred.resolveWith( this ).promise();
		}

		// Resolve on BOTH success and failure. Previously only `.done()` was handled, so a
		// failed GoDAM request (e.g. an invalid/expired API key returning 401/403) left this
		// deferred pending forever — which is exactly what kept the media modal's GoDAM tab
		// stuck on an infinite loading spinner. `.always()` guarantees the browser view is
		// always told the fetch finished, so the spinner clears either way.
		mirroring.more( options ).always( function() {
			// Surface any error the query captured so the tab can show a clear message
			// rather than an endless spinner or a misleading "No items found". Read it from
			// the query and pass it straight through — no need to stash it on the collection.
			const godamError = mirroring._godamError || null;

			deferred.resolveWith( attachments );

			attachments.trigger( 'godam:fetched', attachments, godamError );
			// Used for the search results.
			attachments.trigger( 'attachments:received', attachments );
		} );

		return deferred.promise();
	},
} );

/**
 * Module-level cache for GoDAM queries, shared between get() and clearCache().
 * Exposed here so clearCache() can reset it without needing a nested closure.
 */
let _godamQueryCache = [];

/**
 * Custom Query model to handle fetching DAM (GoDAM) media items from a custom REST endpoint.
 * This class mimics the native `wp.media.model.Query` but is wired to a different backend source.
 */
const GODAMAttachmentCollection = wp?.media?.model?.Query?.extend(
	{
		/**
		 * Initialize the custom query with pagination variables.
		 */
		initialize() {
			// Call parent initialize method.
			wp.media.model.Query.prototype.initialize.apply( this, arguments );

			// Initialize instance-specific properties.
			this._hasMore = true;
			this._page = 1;
			this._perPage = 40;
			this.total = 0;
			this.totalAttachments = 0;
			this.totalPages = 0;
			this.currentPage = 1;
		},

		/**
		 * Whether more results are available for pagination.
		 *
		 * @return {boolean} If more results available.
		 */
		hasMore() {
			return !! this._hasMore;
		},

		/**
		 * Load more attachments (for infinite scroll).
		 *
		 * @param {Object} options - Options passed to fetch.
		 * @return {Promise} A promise to the attachment api.
		 */
		more( options = {} ) {
			// Avoid duplicate fetches
			if ( this._more && this._more.state() === 'pending' ) {
				return this._more;
			}

			if ( ! this.hasMore() ) {
				// No fetch will run on this short-circuit, so drop any error from a previous
				// page load — otherwise the caller's `.always()` would re-emit a stale message.
				this._godamError = null;
				return jQuery.Deferred().resolveWith( this ).promise();
			}

			options.remove = false;

			// Trigger fetch and update internal state
			return ( this._more = this.fetch( options ) );
		},

		/**
		 * Override the sync method to fetch attachments from GoDAM API.
		 *
		 * @param {string}         method  - Backbone method (only 'read' expected).
		 * @param {Backbone.Model} model   - The model instance.
		 * @param {Object}         options - AJAX options.
		 * @return {Promise} A jQuery promise that settles as the request's jqXHR would.
		 */
		sync( method, model, options = {} ) {
			const perPage = this._perPage;
			const page = this._page;
			const requestData = {
				page,
				per_page: perPage,
				...( this.props?.get( 'search' ) && { search: this.props.get( 'search' ) } ),
				...( this.props?.get( 'type' ) && { type: this.props.get( 'type' ) } ),
			};

			const onSuccess = ( response ) => {
				if ( response.success && Array.isArray( response?.data ) ) {
					const items = response.data;
					const totalCount = parseInt( response.total_count ?? response.total_items, 10 ) || 0;
					const totalPages = parseInt( response.total_pages, 10 ) || 0;
					const currentPage = Math.max( 1, parseInt( response.current_page ?? page, 10 ) || page );
					const loadedCount = this.length + items.length;
					const effectiveTotal = totalCount > 0 ? totalCount : loadedCount;
					let hasMore = items.length === perPage;

					if ( totalPages > 0 ) {
						hasMore = currentPage < totalPages;
					}

					if ( 'boolean' === typeof response.has_more ) {
						hasMore = response.has_more;
					}

					// Successful response — clear any error from a previous failed fetch.
					this._godamError = null;

					// Update pagination state - stop loading if no more results or empty response.
					this._hasMore = hasMore && items.length > 0;

					// Increment page counter only on successful response with items.
					if ( items.length > 0 ) {
						this._page++;
					}

					// Update supplementary pagination data.
					this.total = effectiveTotal;
					this.totalPages = totalPages;
					this.currentPage = currentPage;

					// Call success callback with items - this resolves the promise.
					// NOTE: options.success triggers Backbone's collection.set(), which fires
					// 'add' events, causing WordPress's _addToTotalAttachments to increment
					// this.totalAttachments once per newly added item. We must set
					// totalAttachments AFTER this to counteract that inflation and keep
					// the "Showing X of Y" footer accurate.
					options.success?.( items );

					// WordPress uses this field for the "Showing x of y media items" footer text.
					// Set AFTER options.success so it overrides the increments from _addToTotalAttachments.
					this.totalAttachments = effectiveTotal;

					return items;
				}

				// Reached on `success:false` (e.g. the REST proxy relaying an upstream
				// 401/403 for an invalid key, or an unexpected response format).
				this._hasMore = false;
				this.total = 0;
				this._godamError = deriveGodamTabError( response );
				options.error?.( response );
			};

			// Reached on an HTTP-level failure (401/403, network error, etc.).
			const onError = ( xhr ) => {
				this._hasMore = false;
				this._godamError = deriveGodamTabError( xhr );
				options.error?.( xhr );
			};

			// Perform AJAX fetch to custom endpoint. When the REST nonce has expired (a Media
			// Library left open), fetch a fresh one and send the request once more.
			const result = jQuery.Deferred();

			const send = ( retried ) => jQuery.ajax( {
				url: window.godamTabCallback.apiUrl,
				method: 'GET',
				data: requestData,
				beforeSend( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', getRestNonce() );
				},
			} )
				.done( ( response, textStatus, xhr ) => {
					onSuccess( response );
					result.resolve( response, textStatus, xhr );
				} )
				.fail( async ( xhr, textStatus, errorThrown ) => {
					if ( ! retried && isInvalidNonceError( xhr.status, xhr.responseJSON ) && ( await refreshRestNonce() ) ) {
						send( true );
						return;
					}

					onError( xhr );
					result.reject( xhr, textStatus, errorThrown );
				} );

			send( false );

			return result.promise();
		},

	},

	/**
	 * Static method to generate new GoDAM queries.
	 */
	{
		/**
		 * Create and return a new instance of the GODAMAttachmentCollection,
		 * reusing an existing cached instance when props are identical.
		 *
		 * @param {Object} props   - Props for the query (e.g., type, search).
		 * @param {Object} options - Additional options to pass to the collection.
		 * @return {GODAMAttachmentCollection} - A collection instance matching the given props.
		 */
		get( props = {}, options = {} ) {
			delete props.query;
			_.defaults( props );

			// Check if we already have a query with these props to prevent redundant instances.
			let query = _.find( _godamQueryCache, ( q ) => {
				return _.isEqual( q.props.toJSON(), props );
			} );

			if ( ! query ) {
				query = new wp.media.godamQuery( [], {
					props,
					args: {},
					...options,
				} );
				_godamQueryCache.push( query );

				// Initialize internal pagination state only for newly created queries.
				if ( typeof query._page !== 'undefined' ) {
					query._page = 1;
				}
				if ( typeof query._hasMore !== 'undefined' ) {
					query._hasMore = true;
				}
				if ( typeof query.reset === 'function' ) {
					query.reset();
				}
			}

			return query;
		},

		/**
		 * Clear the query cache so the next GoDAM tab session starts fresh.
		 *
		 * Called from GoDAMCreate() each time the GoDAM tab is activated,
		 * preventing stale _hasMore / _page state from a previous session
		 * from hiding the Load More button on subsequent visits.
		 */
		clearCache() {
			_godamQueryCache = [];
		},
	},
);

// Assign the custom query to global `wp.media` namespace.
if ( wp?.media ) {
	wp.media.godamQuery = GODAMAttachmentCollection;
}

export default Attachments;
