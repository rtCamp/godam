/**
 * External dependencies
 */
import { Analytics } from 'analytics';
/**
 * Internal dependencies
 */
import videoAnalyticsPlugin from './video-analytics-plugin';
import GTMVideoTracker from './gtm-video-tracker';
import {
	shouldSkipAnalytics,
	buildAnalyticsRequestBody,
	groupBatchByHostPostId,
} from './analytics-helpers';
import {
	addLayerInteraction as bufferAddLayerInteraction,
	addLayerInteractions as bufferAddLayerInteractions,
	getLayerInteractions as bufferGetLayerInteractions,
	clearLayerInteractions as bufferClearLayerInteractions,
} from './utils/storage';
import { LAYER_ACTIONS, LAYER_TYPE_WHITELIST, getLayerDisplayName } from './utils/layerActions';
import { getUnsentRanges, getWatchedRanges, mergeRanges, subtractRanges } from './utils/timeRanges';
import { consentAwareStorage, hasStatisticsConsent, holdUntilConsent, onStatisticsConsent } from './utils/consent';

// Video instances whose view (type 1) is waiting for consent, so a video that
// scrolls in and out of view before the visitor chooses is held only once.
const heldPageLoadInstances = new Set();

// The consent-aware storage keeps the anonymous visitor id in memory until the
// visitor allows "statistics", so creating the instance stores nothing.
const analytics = Analytics( {
	app: 'analytics-cdp-plugin',
	plugins: [
		videoAnalyticsPlugin(),
	],
	storage: consentAwareStorage,
} );
window.analytics = analytics;

/**
 * Collect all played time ranges from a VideoJS player instance.
 * Module-scoped so it is accessible to both the IIFE (trackVideoEvent)
 * and the module-level sendPlayerHeatmap function.
 *
 * @param {Object} player - VideoJS player instance
 * @return {Array} Array of [start, end] pairs representing played ranges
 */
function collectPlayedRanges( player ) {
	// Played ranges minus seconds that only played out of view
	// ("Keep playing, muted"); see utils/timeRanges.js.
	return getWatchedRanges( player );
}

/**
 * Resolve the canonical video element used for analytics.
 * Falls back to a descendant so callers can pass either the raw <video>
 * element or a wrapping player container.
 *
 * @param {HTMLElement} video - Candidate video or wrapper element.
 * @return {HTMLElement|null} The element carrying analytics data attributes.
 */
function resolveAnalyticsVideoElement( video ) {
	if ( ! video ) {
		return null;
	}

	if ( video.getAttribute?.( 'data-instance-id' ) ) {
		return video;
	}

	return video.querySelector?.( '[data-instance-id]' ) || null;
}

/**
 * Build analytics metadata for a single video instance.
 *
 * @param {HTMLElement} video - Candidate video or wrapper element.
 * @return {{ videoEl: HTMLElement, instanceId: string, videoId: number, jobId: string, blockSource: string, hostPostId: number|null }|null} Parsed analytics data.
 */
function getPageLoadVideoInfo( video ) {
	const videoEl = resolveAnalyticsVideoElement( video );
	const instanceId = videoEl?.getAttribute( 'data-instance-id' ) || '';
	const videoId = parseInt( videoEl?.getAttribute( 'data-id' ), 10 ) || 0;

	if ( ! videoEl || ! instanceId || ! videoId ) {
		return null;
	}

	const hostPostId = parseInt( videoEl.dataset.hostPostId, 10 );

	return {
		videoEl,
		instanceId,
		videoId,
		jobId: videoEl.getAttribute( 'data-job_id' ) || '',
		blockSource: videoEl.dataset.blockSource || '',
		hostPostId: hostPostId > 0 ? hostPostId : null,
	};
}

/**
 * Host-post attribution for a single player element.
 *
 * @param {HTMLElement|null} el The video element (or null).
 * @return {number|null} The host page's post ID, or null when not stamped.
 */
function elementHostPostId( el ) {
	const id = parseInt( el?.dataset?.hostPostId, 10 );
	return id > 0 ? id : null;
}

// Keep instance tracking on window so repeat evaluations share one registry.
window.godamTrackedPageLoadInstances = window.godamTrackedPageLoadInstances || new Set();
window.godamObservedPageLoadVideos = window.godamObservedPageLoadVideos || new WeakSet();
window.godamPageLoadObserver = window.godamPageLoadObserver || null;

// Pending type 1 page_load events awaiting batched dispatch. Kept on window so
// repeat evaluations share one queue; entries are
// { videoId, jobId, blockSource, hostPostId } objects, converted to the wire
// schema (videoIds: [[id, job, source], ...]) at flush time, grouped by
// hostPostId so each request carries the post_id override that applies to it.
window.godamPageLoadQueue = window.godamPageLoadQueue || [];
window.godamPageLoadFlushTimer = window.godamPageLoadFlushTimer || null;

// Flush either when the queue reaches BATCH_SIZE entries or after FLUSH_DELAY_MS,
// whichever comes first. The visibilitychange/pagehide handlers force a
// synchronous flush via a direct keepalive fetch so events are not lost on
// page teardown.
const PAGE_LOAD_BATCH_SIZE = 10;
const PAGE_LOAD_FLUSH_DELAY_MS = 1000;

/**
 * Add a single video instance to the pending page_load batch. Auto-flushes
 * once the queue hits PAGE_LOAD_BATCH_SIZE; otherwise schedules a debounced
 * flush after PAGE_LOAD_FLUSH_DELAY_MS.
 *
 * @param {{ videoId: number, jobId: string, blockSource: string }} videoInfo
 */
function enqueuePageLoad( videoInfo ) {
	window.godamPageLoadQueue.push( {
		videoId: videoInfo.videoId,
		jobId: videoInfo.jobId,
		blockSource: videoInfo.blockSource || '',
		// Kept per entry so the flush can group by host attribution instead of
		// applying one page-global value to every video on the page.
		hostPostId: videoInfo.hostPostId || null,
	} );

	if ( window.godamPageLoadQueue.length >= PAGE_LOAD_BATCH_SIZE ) {
		flushPageLoadQueue();
		return;
	}

	if ( ! window.godamPageLoadFlushTimer ) {
		window.godamPageLoadFlushTimer = setTimeout( flushPageLoadQueue, PAGE_LOAD_FLUSH_DELAY_MS );
	}
}

/**
 * Flush the pending page_load batch.
 *
 * Normal path goes through window.analytics.track() so the plugin pipeline
 * (skip checks, body construction, retries) applies. The sync path bypasses
 * the async analytics library and issues a direct keepalive fetch — used by
 * visibilitychange/pagehide handlers so events survive page teardown even
 * when the analytics library's async queue has not yet drained.
 *
 * @param {boolean} [sync=false] When true, use direct keepalive fetch.
 */
function flushPageLoadQueue( sync = false ) {
	if ( window.godamPageLoadFlushTimer ) {
		clearTimeout( window.godamPageLoadFlushTimer );
		window.godamPageLoadFlushTimer = null;
	}

	if ( ! window.godamPageLoadQueue.length ) {
		return;
	}

	if ( sync ) {
		// Unload path: bypass the async DavidWells analytics library so the
		// request is initiated before the JS context tears down. keepalive
		// guarantees the browser carries the request to completion at the
		// network layer.
		if ( shouldSkipAnalytics() ) {
			// Not sendable now (admin page, preview, or no statistics consent).
			// Drop them rather than letting the queue grow unbounded across
			// bfcache restores; nothing is held to send after consent arrives.
			window.godamPageLoadQueue.length = 0;
			return;
		}

		const batch = window.godamPageLoadQueue.splice( 0 );
		const userToken = window.analytics?.user?.()?.anonymousId || '';

		// One request per host attribution: post_id is a single top-level field.
		groupBatchByHostPostId( batch ).forEach( ( videoIds, hostPostId ) => {
			const { endpoint, body } = buildAnalyticsRequestBody( {
				type: 1,
				userToken,
				videoIds,
				hostPostId: hostPostId || null,
			} );

			if ( ! endpoint ) {
				return;
			}

			fetch( endpoint + '/analytics/', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( body ),
				keepalive: true,
			} );
		} );

		return;
	}

	if ( ! window.analytics ) {
		// Defensive: analytics library was present at enqueue time but is no
		// longer available. Reschedule so the batch isn't stranded if no
		// further intersections occur to trigger another enqueue.
		window.godamPageLoadFlushTimer = setTimeout( flushPageLoadQueue, PAGE_LOAD_FLUSH_DELAY_MS );
		return;
	}

	const batch = window.godamPageLoadQueue.splice( 0 );

	groupBatchByHostPostId( batch ).forEach( ( videoIds, hostPostId ) => {
		window.analytics.track( 'page_load', {
			type: 1,
			videoIds,
			hostPostId: hostPostId || null,
		} );
	} );
}

/**
 * Mark a video instance as tracked and enqueue its page_load event.
 * Deduplication is per data-instance-id so duplicate renders of the same
 * underlying video each send independently, while re-entries do not.
 *
 * @param {HTMLElement} video       - Candidate video or wrapper element.
 * @param {number}      [reelPopId] - Reel Pop CPT post ID. When > 0 the event is sent immediately instead of batched, since each request carries a single reel_pop_id. Defaults to 0 (normal batched page_load).
 * @return {boolean} True when the caller should stop tracking this element
 * (event enqueued, duplicate, or malformed); false when the
 * caller should keep observing and retry on the next tick
 * (analytics library not yet ready).
 */
function trackPageLoadForVideo( video, reelPopId = 0 ) {
	const videoInfo = getPageLoadVideoInfo( video );

	if ( ! videoInfo ) {
		return true; // Malformed element — nothing more to do.
	}

	if ( window.godamTrackedPageLoadInstances.has( videoInfo.instanceId ) ) {
		return true; // Already tracked — caller can stop observing.
	}

	if ( ! window.analytics ) {
		return false; // Retry on the next observer tick.
	}

	// No statistics consent yet: hold the view. It is counted if the visitor
	// accepts on this page (even after scrolling past the video) and discarded if
	// they refuse. Nothing is stored or sent meanwhile.
	if ( ! hasStatisticsConsent() ) {
		if ( ! heldPageLoadInstances.has( videoInfo.instanceId ) ) {
			heldPageLoadInstances.add( videoInfo.instanceId );
			holdUntilConsent( () => {
				heldPageLoadInstances.delete( videoInfo.instanceId );
				trackPageLoadForVideo( videoInfo.videoEl, reelPopId );
			} );
		}
		return true;
	}

	const rpId = parseInt( reelPopId, 10 ) || 0;
	if ( rpId > 0 ) {
		// Reel-pop page_loads carry per-modal attribution. The batch sends one
		// reel_pop_id per request (see buildAnalyticsRequestBody), so a reel-pop
		// instance can't be folded into the shared batch — dispatch it on its own.
		window.analytics.track( 'page_load', {
			type: 1,
			videoIds: [ [ videoInfo.videoId, videoInfo.jobId, videoInfo.blockSource || '' ] ],
			reelPopId: rpId,
			hostPostId: videoInfo.hostPostId,
		} );
	} else {
		enqueuePageLoad( videoInfo );
	}

	window.godamTrackedPageLoadInstances.add( videoInfo.instanceId );

	return true;
}

/**
 * Observe a video instance and send its page_load event the first time at
 * least 10% of it is visible in the viewport.
 *
 * @param {HTMLElement} video - Candidate video or wrapper element.
 */
function observePageLoadForVideo( video ) {
	// Honor the auto-instrumentation opt-out (reel-pop widget previews fire
	// type=1 explicitly from inside the modal, never automatically). Enforced
	// here so every call site — DOMContentLoaded, godamPlayerReady, and
	// setupPlayerAnalytics — respects it.
	if ( video?.getAttribute?.( 'data-godam-no-auto-analytics' ) === '1' ) {
		return;
	}

	const videoInfo = getPageLoadVideoInfo( video );

	if ( ! videoInfo ) {
		return;
	}

	if (
		window.godamTrackedPageLoadInstances.has( videoInfo.instanceId ) ||
		window.godamObservedPageLoadVideos.has( videoInfo.videoEl )
	) {
		return;
	}

	if ( ! ( 'IntersectionObserver' in window ) ) {
		trackPageLoadForVideo( videoInfo.videoEl );
		return;
	}

	if ( ! window.godamPageLoadObserver ) {
		window.godamPageLoadObserver = new IntersectionObserver(
			( entries, observer ) => {
				entries.forEach( ( entry ) => {
					if ( ! entry.isIntersecting || entry.intersectionRatio < 0.1 ) {
						return;
					}

					// Only tear down observation when trackPageLoadForVideo
					// reports it is done with this element. A false return
					// (analytics library not yet ready) leaves the entry alive
					// so a subsequent intersection tick can retry, instead of
					// silently dropping the event.
					if ( trackPageLoadForVideo( entry.target ) ) {
						observer.unobserve( entry.target );
						window.godamObservedPageLoadVideos.delete( entry.target );
					}
				} );
			},
			{
				root: null,
				rootMargin: '0px',
				threshold: 0.1,
			},
		);
	}

	window.godamObservedPageLoadVideos.add( videoInfo.videoEl );
	window.godamPageLoadObserver.observe( videoInfo.videoEl );
}

// Generic video analytics helper
( function() {
	function findVideoElementById( videoId, root ) {
		const ctx = root && root.querySelector ? root : document;
		// Image-block hotspot frames carry the same data-id (attachment id) but are
		// not `.video-js`. The fallback lets the layer flush find an image frame and
		// read its `data-block-source` ('godam-image'), so on a page that has BOTH a
		// video and an image the tag is not dropped to ''. Attachment ids are unique,
		// so a video and an image never share one; the video match always wins first.
		return (
			ctx.querySelector(
				`.easydam-player.video-js[data-id="${ videoId }"], .video-js[data-id="${ videoId }"]`,
			) || ctx.querySelector( `.godam-image__frame[data-id="${ videoId }"]` )
		);
	}
	window.GoDAM = window.GoDAM || {};
	window.GoDAM.findVideoElementById = findVideoElementById; // Exposed for other plugins as a global helper.

	// Layer analytics buffer + constants — exposed for add-ons (e.g. godam-for-woo)
	// so they can write into the same sessionStorage buffer and benefit from the
	// shared pagehide flush. Single source of truth for layer-action semantics
	// lives in utils/layerActions.js.
	window.GoDAM.addLayerInteraction = bufferAddLayerInteraction;
	window.GoDAM.addLayerInteractions = bufferAddLayerInteractions;
	window.GoDAM.getLayerInteractions = bufferGetLayerInteractions;
	window.GoDAM.clearLayerInteractions = bufferClearLayerInteractions;
	window.GoDAM.LAYER_ACTIONS = LAYER_ACTIONS;
	window.GoDAM.LAYER_TYPE_WHITELIST = LAYER_TYPE_WHITELIST;
	// Display-name fallback. Add-ons (godam-for-woo) call this when they
	// emit events so unnamed layers carry "<TypeLabel> layer at <t>s"
	// instead of leaking the raw UUID into analytics.
	window.GoDAM.getLayerDisplayName = getLayerDisplayName;

	// Tab-hidden accounting for dwell_ms. Wall-clock dwell would otherwise
	// include time the user spent on a different tab — inflates v1.5
	// "consideration time" metrics. Layer managers snapshot this on
	// `_firstVisibleAt` and subtract the delta when computing dwell, so
	// dwell becomes "active foreground time between layer visibility and
	// engagement" rather than wall-clock.
	let tabHiddenAccumulatedMs = 0;
	let tabHiddenSinceMs = null;
	window.GoDAM.getTabHiddenAccumulatedMs = function getTabHiddenAccumulatedMs() {
		if ( tabHiddenSinceMs !== null ) {
			return tabHiddenAccumulatedMs + Math.max( 0, Date.now() - tabHiddenSinceMs );
		}
		return tabHiddenAccumulatedMs;
	};
	// Track the visibility transitions alongside the existing flush listener
	// rather than adding a second handler (single source of truth for
	// visibility state, avoids ordering bugs).
	document.addEventListener( 'visibilitychange', () => {
		if ( document.visibilityState === 'hidden' ) {
			if ( tabHiddenSinceMs === null ) {
				tabHiddenSinceMs = Date.now();
			}
		} else if ( tabHiddenSinceMs !== null ) {
			tabHiddenAccumulatedMs += Math.max( 0, Date.now() - tabHiddenSinceMs );
			tabHiddenSinceMs = null;
		}
	} );

	/**
	 * Flush the sessionStorage layer-interactions buffer to /analytics/ as
	 * one or more type=3 POSTs, one per videoKey.
	 *
	 * Called on pagehide (and via the gallery iframe teardown path, if needed
	 * in future) alongside the existing type=1 / type=2 flushes.
	 */
	window.GoDAM.flushLayerInteractions = function flushLayerInteractions() {
		if ( shouldSkipAnalytics() ) {
			bufferClearLayerInteractions();
			return;
		}

		const buffer = bufferGetLayerInteractions();
		const videoKeys = Object.keys( buffer );
		if ( videoKeys.length === 0 ) {
			return;
		}

		// The microservice enforces a max of 100 layer entries per request.
		// In practice a session almost never exceeds this; if it does we
		// chunk so the back-half doesn't get rejected with 400.
		const MAX_PER_REQUEST = 100;

		// keepalive requests share a per-page ~64 KiB in-flight body budget
		// (Fetch spec); once the aggregate crosses it the browser rejects the
		// request outright with a network error. These type=3 flushes fire
		// during pagehide alongside the type=1 and type=2 keepalive POSTs and
		// share that budget, and per-hotspot `viewed` raises per-impression
		// volume to 1 + hotspots, so a 100-entry chunk (~70 KB at a ~700-byte
		// metadata blob) routinely overflows. Cap each chunk well under 64 KiB
		// by serialized size, not just entry count, leaving room for the
		// sibling flushes.
		const MAX_BYTES_PER_REQUEST = 32 * 1024;

		for ( const videoKey of videoKeys ) {
			const events = Array.isArray( buffer[ videoKey ] ) ? buffer[ videoKey ] : [];
			if ( events.length === 0 ) {
				continue;
			}

			// videoKey is either the WP attachment ID (numeric) or the job_id.
			// Numeric → ride on `video_id`, plus the element's `data-job_id` when
			// it has one; non-numeric → ride on `job_id`.
			const numericId = parseInt( videoKey, 10 );
			const isNumeric = Number.isFinite( numericId ) && String( numericId ) === videoKey;

			// Placement attribution rides along when the video's element is
			// still in the DOM at flush time; best-effort, '' otherwise.
			const flushVideoEl = isNumeric
				? findVideoElementById( numericId )
				: document.querySelector( `.video-js[data-job_id="${ videoKey }"]` );

			// Send the job id WordPress already has for this media, as the page-load
			// event does: an event stored without one is later rewritten by the
			// job-id backfill, and every summary keyed on job_id then has to follow.
			const flushJobId = isNumeric ? flushVideoEl?.getAttribute( 'data-job_id' ) || '' : videoKey;

			// Group events into chunks bounded by BOTH the 100-entry server
			// limit and the byte budget above. A single oversized event still
			// goes alone rather than looping forever.
			const chunks = [];
			let chunk = [];
			let chunkBytes = 0;
			for ( const event of events ) {
				const eventBytes = JSON.stringify( event ).length + 1;
				if (
					chunk.length > 0 &&
					( chunk.length >= MAX_PER_REQUEST ||
						chunkBytes + eventBytes > MAX_BYTES_PER_REQUEST )
				) {
					chunks.push( chunk );
					chunk = [];
					chunkBytes = 0;
				}
				chunk.push( event );
				chunkBytes += eventBytes;
			}
			if ( chunk.length ) {
				chunks.push( chunk );
			}

			for ( const layers of chunks ) {
				const { endpoint, body } = buildAnalyticsRequestBody( {
					type: 3,
					userToken: window.analytics?.user?.()?.anonymousId || '',
					videoId: isNumeric ? numericId : 0,
					jobId: flushJobId,
					layers,
					blockSource: flushVideoEl?.dataset?.blockSource || '',
					// From this video's own element, not a page-level lookup: a
					// single host-stamped player must not re-attribute the rest.
					hostPostId: elementHostPostId( flushVideoEl ),
				} );

				if ( ! endpoint ) {
					continue;
				}

				// keepalive can reject during pagehide; swallow so it does not
				// surface as an unhandled rejection. The buffer is still cleared
				// below by design (re-sending on a later flush would double-count
				// composite rows, which aggregate with COUNT(*), not uniqExact).
				fetch( endpoint + '/analytics/', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( body ),
					keepalive: true,
				} ).catch( () => {} );
			}
		}

		// Clear after dispatch — deliberately unconditional. keepalive carries
		// the requests at the network layer even if the JS context tears down,
		// and re-sending the same events on a later flush (this also fires on
		// visibilitychange:hidden, not just pagehide) would double-count
		// server-side: composite-layer rows aggregate with COUNT(*), not
		// uniqExact. If a keepalive POST is genuinely dropped (offline at
		// unload) those events are lost — accepted v1 data loss (plan §10),
		// preferred over inflated counts.
		bufferClearLayerInteractions();
	};

	function getPlayer( el ) {
		if ( ! el ) {
			return null;
		}
		if ( el.player && typeof el.player.played === 'function' ) {
			return el.player;
		}
		try {
			return videojs.getPlayer( el ); // eslint-disable-line no-undef -- variable is defined globally
		} catch ( e ) {
			return null;
		}
	}

	// Attach to window.analytics
	/**
	 * Tracks video analytics events for engagement and heatmap data.
	 *
	 * @param {Object}           params                - The parameters object
	 * @param {number}           params.type           - Event type (currently only supports type 2 for heatmap)
	 * @param {number}           [params.videoId]      - Specific video ID to track. If not provided, will auto-detect current video
	 * @param {Element|Document} [params.root]         - Root element to search for video elements. Defaults to document
	 *
	 * @param {boolean}          [params.sendPageLoad] - Whether to send a type 1 'page_load' event before the heatmap event. Defaults to true.
	 * @param {number}           [params.reelPopId]    - Reel popup ID associated with the tracked video event. Defaults to 0.
	 * @return {boolean} Returns true if event was successfully tracked, false otherwise
	 *
	 * @description
	 * This function handles video analytics tracking with the following behavior:
	 *
	 * **IMPORTANT: Automatic Type 1 Event Behavior**
	 * When type 2 (heatmap) is requested, this function automatically sends a type 1 'page_load' (Video Loaded)
	 * event BEFORE sending the type 2 (Video Played) event, if sendPageLoad is true (default true). This behavior is intentional and now uses
	 * the shared per-instance type 1 helper so viewport-triggered and type 2-triggered sends stay deduplicated:
	 *
	 * - Called during video switches: Will send a type 1 fallback only if that video instance has not already been tracked
	 * - Called when videos are closed: Will send a type 1 fallback only if that video instance has not already been tracked
	 *
	 * **Event Types:**
	 * - Type 1: Video Loaded (automatically sent before type 2)
	 * - Type 2: Video Played (main functionality)
	 *
	 * @since 1.4.2
	 */
	window.analytics.trackVideoEvent = ( { type, videoId, root, sendPageLoad = true, reelPopId = 0 } = {} ) => {
		if ( ! type ) {
			return false;
		}
		// Type 2: heatmap (derive ranges and length via videojs)
		if ( type === 2 ) {
			const ctx = root && root.querySelector ? root : document;
			let vid = videoId;
			let jobId = '';

			const videoEl = findVideoElementById( vid, root ) || ctx.querySelector( '.easydam-player.video-js, .video-js' );

			// If no videoId provided, automatically find the current video
			if ( ! vid && videoEl ) {
				vid = parseInt( videoEl.getAttribute( 'data-id' ), 10 ) || 0;
			}

			if ( videoEl ) {
				jobId = videoEl.getAttribute( 'data-job_id' ) || '';
			}

			// Fall back to the wrapper's own data-reel-pop-id when the caller
			// didn't pass one explicitly. Lets reel-pop attribution travel with
			// the DOM for callers that don't know about reel pops.
			let rpId = parseInt( reelPopId, 10 ) || 0;
			if ( ! rpId && videoEl ) {
				rpId = parseInt( videoEl.getAttribute( 'data-reel-pop-id' ), 10 ) || 0;
			}

			vid = parseInt( vid, 10 ) || 0;
			if ( ! vid ) {
				return false;
			}

			// Send type 1 first (for the current video instance) if sendPageLoad is true.
			// This reuses the shared page_load helper so viewport and heatmap paths
			// follow the same per-instance deduplication rules.
			if ( sendPageLoad ) {
				// Carry reel-pop attribution through to the page_load. rpId > 0
				// means this is an explicit reel-pop send, which can't share the
				// shared batch (one reel_pop_id per request) — trackPageLoadForVideo
				// dispatches it immediately in that case.
				trackPageLoadForVideo( videoEl, rpId );
			}

			const player = getPlayer( videoEl );
			if ( ! player ) {
				return false;
			}

			const ranges = collectPlayedRanges( player );
			if ( ranges.length === 0 ) {
				return false;
			}

			const videoLength = Number( player.duration && player.duration() ) || 0;

			// Placement attribution stamped on the element by the PHP template.
			const heatmapHostPostId = parseInt( videoEl?.dataset?.hostPostId, 10 ) || 0;

			window.analytics.track( 'video_heatmap', {
				type: 2,
				videoId: vid,
				jobId,
				ranges,
				videoLength,
				reelPopId: rpId,
				blockSource: videoEl?.dataset?.blockSource || '',
				hostPostId: heatmapHostPostId,
			} );
			return true;
		}

		return false;
	};
}() );

if ( ! window.pageLoadEventTracked ) {
	window.pageLoadEventTracked = true; // Mark page_load tracking listeners as initialized.

	document.addEventListener( 'DOMContentLoaded', () => {
		const videos = document.querySelectorAll( '.easydam-player.video-js' );

		// Observe all current videos and send type 1 only when each individual
		// player instance first enters the viewport. The opt-out for reel-pop
		// widget previews (data-godam-no-auto-analytics) is enforced inside
		// observePageLoadForVideo so every call site honors it.
		videos.forEach( ( video ) => observePageLoadForVideo( video ) );

		// Set up analytics for each player when it's ready
		// This prevents double initialization issues during async plugin loading
		document.addEventListener( 'godamPlayerReady', ( event ) => {
			observePageLoadForVideo( event.detail.videoElement );
			setupPlayerAnalytics( event.detail.player, event.detail.videoElement );
		} );

		// Also try to set up analytics for any players that are already ready
		// (in case this runs after some players are initialized)
		playerAnalytics();
	} );

	// Consent given mid-page. A view held before consent is sent by its held action
	// (trackPageLoadForVideo returned true for it). This pass catches the rest:
	// videos still observed because analytics was not ready yet (it returned false),
	// and videos on screen after a refusal and then an Accept on the same page, whose
	// held views were discarded. Observing them again makes the observer report them
	// at once; godamTrackedPageLoadInstances stops a second count.
	onStatisticsConsent( restartPageLoadTracking );
}

/**
 * Re-check every GoDAM video for its page_load event, e.g. after the visitor
 * allows statistics tracking while the page is open.
 */
function restartPageLoadTracking() {
	if ( document.readyState === 'loading' ) {
		// The DOMContentLoaded handler above starts tracking with consent in place.
		return;
	}

	document.querySelectorAll( '.easydam-player.video-js' ).forEach( ( video ) => {
		const videoInfo = getPageLoadVideoInfo( video );
		if ( ! videoInfo ) {
			return;
		}

		if ( window.godamPageLoadObserver && window.godamObservedPageLoadVideos.has( videoInfo.videoEl ) ) {
			window.godamPageLoadObserver.unobserve( videoInfo.videoEl );
			window.godamPageLoadObserver.observe( videoInfo.videoEl );
			return;
		}

		observePageLoadForVideo( video );
	} );
}

/**
 * Setup analytics for a single player
 * Extracted to avoid double initialization
 *
 * @param {Object}      player - VideoJS player instance
 * @param {HTMLElement} video  - Video container element
 */
// Store the Map on window so all script evaluations share the same instance.
// If this script runs more than once (guarded via window.pageLoadEventTracked),
// the already-bound unload handler will still see every player registered by any run.
window.godamTrackedPlayers = window.godamTrackedPlayers || new Map();

// Global listener for analytics
if ( ! window.godamUnloadListenerBound ) {
	window.godamUnloadListenerBound = true;

	/**
	 * Final flush on true page unload (navigation away or tab close).
	 * Clears the map since the page will not recover.
	 */
	const handleUnload = () => {
		// Flush any pending type 1 page_load events via the synchronous
		// keepalive path so they survive page teardown.
		flushPageLoadQueue( true );

		// Flush buffered type 3 layer interactions in the same window.
		// Uses keepalive fetches just like the heatmap/page-load paths.
		try {
			window.GoDAM?.flushLayerInteractions?.();
		} catch ( e ) {
			// Best-effort: layer analytics must never break heatmap flush.
		}

		window.godamTrackedPlayers.forEach( ( entry, playerInstance ) => {
			// Parent gallery already POSTed this player's heatmap from its
			// own context; skipping here avoids the duplicate (and the
			// cancelled retry that the browser kills during iframe teardown).
			if ( entry.flushedByGallery ) {
				return;
			}
			// Pass lastSentKey so sendPlayerHeatmap skips if visibilitychange already
			// sent these exact ranges (avoids double-send on tab close).
			sendPlayerHeatmap( playerInstance, entry.videoEl, entry.lastSentKey );
		} );
		// Clear to avoid duplicate sends if the event fires multiple times (e.g. cancelled unload).
		window.godamTrackedPlayers.clear();
	};

	/**
	 * Intermediate flush when the page is hidden (tab switch, window minimize, screen lock).
	 *
	 * Each send carries only the ranges watched since the previous send for that
	 * player (buildHeatmapPayload / `player.godamSentRanges`), so hiding the tab
	 * again with no new playback sends nothing, and a later close sends only what
	 * was watched after the visitor came back. visibilitychange fires before
	 * pagehide/beforeunload when a tab closes; the fingerprint stamped on the
	 * entry below is an older guard against that same double send and is kept.
	 */
	const handleVisibilityHidden = () => {
		if ( document.visibilityState === 'hidden' ) {
			// Flush any pending type 1 page_load events with keepalive so
			// the user backgrounding the tab does not lose in-flight batches.
			flushPageLoadQueue( true );

			// Same for buffered type 3 layer interactions — best-effort
			// guard so this never blocks the heatmap flush below.
			try {
				window.GoDAM?.flushLayerInteractions?.();
			} catch ( e ) {
				// noop
			}

			window.godamTrackedPlayers.forEach( ( entry, playerInstance ) => {
				// Parent gallery has already claimed this player — skip.
				if ( entry.flushedByGallery ) {
					return;
				}
				const sent = sendPlayerHeatmap( playerInstance, entry.videoEl );
				if ( sent ) {
					// Stamp the ranges that were just sent so the unload handler
					// can skip if nothing new was watched after the user returned.
					entry.lastSentKey = sent;
				}
			} );
			// Intentionally NOT clearing the map — ranges keep accumulating if user returns.
		}
	};

	window.addEventListener( 'beforeunload', handleUnload );
	window.addEventListener( 'pagehide', handleUnload ); // For better mobile / bfcache support
	document.addEventListener( 'visibilitychange', handleVisibilityHidden ); // Tab switch, minimize, screen lock
}

/**
 * Build a heatmap analytics payload for a single player without sending it.
 *
 * Split out from sendPlayerHeatmap so the same payload can be either:
 * - fetched from this context (the normal unload/dispose path), or
 * - handed to a parent window via postMessage (the gallery-modal-close path,
 * where the iframe is about to be torn down and an in-context fetch would
 * be cancelled by the browser).
 *
 * The payload carries only the ranges not sent before for this player (see
 * `player.godamSentRanges` and markHeatmapRangesSent()). The analytics server
 * stores one row per range and merges a page load's ranges when it computes
 * watch time, so sending only the new part gives the same totals with fewer
 * rows. Returns null when nothing new was watched since the last send.
 *
 * Building a payload changes nothing: the caller marks `newRanges` as sent
 * once it actually sends them.
 *
 * @param {Object}      player    - VideoJS player instance
 * @param {HTMLElement} video     - Video container element
 * @param {string|null} skipIfKey - Skip when current ranges fingerprint matches this key.
 * @return {{endpoint: string, body: Object, fingerprint: string, newRanges: Array}|null} - Payload data for the heatmap event, or null if no valid payload could be built, nothing new was watched, or skipped due to matching skipIfKey.
 */
function buildHeatmapPayload( player, video, skipIfKey = null ) {
	if ( ! player || ! video ) {
		return null;
	}

	try {
		if ( typeof player.isDisposed === 'function' && player.isDisposed() ) {
			return null;
		}

		const ranges = collectPlayedRanges( player );
		if ( ranges.length === 0 ) {
			return null;
		}

		const fingerprint = JSON.stringify( ranges );
		if ( skipIfKey && fingerprint === skipIfKey ) {
			return null;
		}

		// Only what was not sent before. Empty means a tab switch or close with
		// no new playback since the last send: nothing to send.
		const newRanges = getUnsentRanges( ranges, player.godamSentRanges );
		if ( newRanges.length === 0 ) {
			return null;
		}

		const videoId = video.getAttribute( 'data-id' );
		const jobId = video.getAttribute( 'data-job_id' ) || '';
		if ( ! videoId ) {
			return null;
		}

		if ( shouldSkipAnalytics() ) {
			return null;
		}

		const videoLength = Number( player.duration && player.duration() ) || 0;

		// Pick up reel-pop attribution from the wrapper element when present,
		// so the unload-flush heatmap correctly counts against the reel pop
		// even though the godam SDK itself has no concept of reel pops.
		const reelPopId = parseInt( video.getAttribute( 'data-reel-pop-id' ), 10 ) || 0;

		// Placement attribution stamped on the element by the PHP template.
		const blockSource = video.getAttribute( 'data-block-source' ) || '';
		const hostPostId = parseInt( video.getAttribute( 'data-host-post-id' ), 10 ) || 0;

		const { endpoint, body } = buildAnalyticsRequestBody( {
			type: 2,
			userToken: window.analytics?.user?.()?.anonymousId || '',
			videoId: parseInt( videoId, 10 ),
			jobId,
			ranges: newRanges,
			videoLength,
			reelPopId,
			blockSource,
			hostPostId,
		} );

		if ( ! endpoint ) {
			return null;
		}

		return { endpoint, body, fingerprint, newRanges };
	} catch ( e ) {
		return null;
	}
}

/**
 * Record that `ranges` were sent for this player, so later sends skip them.
 *
 * Stored on the player object because one player can be sent from several
 * places (tab hidden, page close, player dispose, gallery close) and they
 * must all agree on what has already gone.
 *
 * @param {Object}               player - VideoJS player instance
 * @param {Array<Array<number>>} ranges - `[ start, end ]` pairs just sent.
 */
function markHeatmapRangesSent( player, ranges ) {
	player.godamSentRanges = mergeRanges( [ ...( player.godamSentRanges || [] ), ...ranges ] );
}

/**
 * Undo markHeatmapRangesSent() for a request that failed, so the next send
 * carries these ranges again. They were not in `godamSentRanges` before (they
 * came from getUnsentRanges), so removing them restores the earlier state.
 *
 * @param {Object}               player - VideoJS player instance
 * @param {Array<Array<number>>} ranges - `[ start, end ]` pairs that failed.
 */
function unmarkHeatmapRangesSent( player, ranges ) {
	player.godamSentRanges = subtractRanges( player.godamSentRanges || [], ranges );
}

/**
 * Send heatmap data for a single player via a keepalive fetch.
 *
 * Sends only the ranges not sent before (see buildHeatmapPayload()). They are
 * marked as sent straight away, because the page may be frozen or closed
 * before the response comes back; if the request fails they are unmarked so
 * the next send retries them.
 *
 * Returns a string fingerprint of the ranges sent (used by the visibilitychange handler
 * to avoid re-sending identical data in the subsequent pagehide/beforeunload), or null
 * if nothing was sent.
 *
 * @param {Object}      player    - VideoJS player instance
 * @param {HTMLElement} video     - Video container element
 * @param {string|null} skipIfKey - If provided, skip sending when current ranges fingerprint matches this key.
 * @return {string|null} Fingerprint of sent ranges, or null if skipped.
 */
function sendPlayerHeatmap( player, video, skipIfKey = null ) {
	const payload = buildHeatmapPayload( player, video, skipIfKey );
	if ( ! payload ) {
		return null;
	}

	/*
	 * IMPORTANT: We bypass window.analytics.track() here intentionally.
	 *
	 * This function is called from beforeunload / pagehide / dispose handlers.
	 * window.analytics.track() dispatches async work (Promises, microtasks).
	 * The browser does NOT block page unload waiting for async work to settle.
	 *
	 * keepalive: true queues the request at the network layer so it survives
	 * top-level page unload. Note: keepalive does NOT survive iframe element
	 * removal by the parent — that case is handled by the gallery's
	 * `godamGalleryFlushPayloads` direct-call flow below.
	 *
	 * Reference: https://fetch.spec.whatwg.org/#keep-alive-flag
	 */
	markHeatmapRangesSent( player, payload.newRanges );

	const request = fetch( payload.endpoint + '/analytics/', {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify( payload.body ),
		keepalive: true,
	} );

	if ( request && typeof request.then === 'function' ) {
		request
			.then( ( response ) => {
				if ( response && response.ok === false ) {
					unmarkHeatmapRangesSent( player, payload.newRanges );
				}
			} )
			.catch( () => unmarkHeatmapRangesSent( player, payload.newRanges ) );
	}

	return payload.fingerprint;
}

/*
 * Gallery-modal-close flush — exposed for the GoDAM gallery modal in the
 * parent window. Returns the heatmap payloads the parent should POST from
 * its own (not-being-destroyed) context before tearing this iframe down.
 * Sending them from here would lose the request to the iframe-teardown
 * cancel. Stamps each player's lastSentKey so the iframe's own pagehide /
 * dispose handlers will dedupe and skip the same ranges later.
 *
 * Same-origin only. The parent calls `iframe.contentWindow.godamGalleryFlushPayloads()`
 * directly; if the iframe is cross-origin the access throws SecurityError
 * which the parent catches and falls through to its normal close path.
 */
// Only expose the gallery flush API when this script is running inside a
// gallery iframe. The gallery embeds the video-embed page with
// `?godam_gallery=1` in the iframe URL; on any other page (standalone embed,
// admin preview, regular video on a post) the function is not defined and
// `flushedByGallery` never gets set — so all non-gallery analytics paths
// behave exactly as they did before this change.
const isGalleryIframeContext = ( () => {
	try {
		return new URLSearchParams( window.location.search ).get( 'godam_gallery' ) === '1';
	} catch ( e ) {
		return false;
	}
} )();

if ( isGalleryIframeContext ) {
	window.godamGalleryFlushPayloads = function() {
		const payloads = [];
		if ( ! window.godamTrackedPlayers ) {
			return payloads;
		}
		window.godamTrackedPlayers.forEach( ( entry, playerInstance ) => {
			const payload = buildHeatmapPayload(
				playerInstance,
				entry.videoEl,
				entry.lastSentKey,
			);
			if ( payload ) {
				payloads.push( { endpoint: payload.endpoint, body: payload.body } );
				entry.lastSentKey = payload.fingerprint;
				// The parent window sends it; this iframe never sees the response.
				markHeatmapRangesSent( playerInstance, payload.newRanges );
			}
			// Set unconditionally — even when buildHeatmapPayload returned null.
			// Every null-return represents "nothing to send right now" (no ranges,
			// already-sent fingerprint, disposed, skip-analytics flag, etc.), so
			// suppressing the iframe-side handlers is always safe here. Setting it
			// only inside `if ( payload )` would be a regression: if more ranges
			// accumulate between this call and iframe teardown, the iframe's own
			// pagehide/dispose would fire and get cancelled by the teardown — the
			// exact failure mode this whole flow exists to prevent.
			entry.flushedByGallery = true;
		} );
		return payloads;
	};
}

function setupPlayerAnalytics( player, video ) {
	observePageLoadForVideo( video );

	// Skip if already set up for this player instance.
	// We use the player object rather than the DOM element because
	// godamPlayerReady provides the raw <video> element, but playerAnalytics()
	// queries the wrapper <div> element. Attaching to player prevents double-setup.
	if ( player._godamAnalyticsSetup ) {
		return;
	}

	// Skip wrappers that opted out of auto-instrumentation. Reel-pop widget
	// previews use this so the SDK does not register them in
	// godamTrackedPlayers — unload-flush would otherwise send type=2 for the
	// muted preview that the user never engaged with through the modal.
	if ( video && video.getAttribute && video.getAttribute( 'data-godam-no-auto-analytics' ) === '1' ) {
		return;
	}

	player._godamAnalyticsSetup = true;
	video.dataset.analyticsSetup = 'true'; // Keep for backwards compatibility

	// Track the active player. Entry shape: { videoEl, lastSentKey }
	// lastSentKey is the JSON fingerprint of the last ranges sent via visibilitychange,
	// used to avoid re-sending identical data in the subsequent pagehide/beforeunload.
	window.godamTrackedPlayers.set( player, { videoEl: video, lastSentKey: null } );

	// Initialize GTM tracker for this video
	if ( typeof window.dataLayer !== 'undefined' && window.godamSettings?.enableGTMTracking ) {
		// Store tracker reference for potential cleanup
		video.gtmTracker = new GTMVideoTracker( player, video );
	}

	// Send heatmap when player is unmounted/disposed (e.g. AJAX navigation)
	player.on( 'dispose', () => {
		const pageLoadVideo = resolveAnalyticsVideoElement( video );
		if ( pageLoadVideo && window.godamPageLoadObserver ) {
			window.godamPageLoadObserver.unobserve( pageLoadVideo );
			window.godamObservedPageLoadVideos.delete( pageLoadVideo );
		}

		if ( window.godamTrackedPlayers.has( player ) ) {
			const entry = window.godamTrackedPlayers.get( player );
			// Parent gallery already sent this player's heatmap from its
			// own context — don't fire a second (cancelled) request as the
			// iframe tears down.
			if ( ! entry.flushedByGallery ) {
				sendPlayerHeatmap( player, entry.videoEl, entry.lastSentKey );
			}
			window.godamTrackedPlayers.delete( player );
		}
	} );
}

/**
 * Initialize analytics for all players on the page
 * Only sets up analytics for players that are already initialized
 */
function playerAnalytics() {
	const videos = document.querySelectorAll( '.easydam-player.video-js' );

	videos.forEach( ( video ) => {
		// Skip if player is still initializing
		if ( video.dataset.videojsInitializing === 'true' ) {
			return;
		}

		// Get existing player, don't initialize new ones here
		// Wrap in try-catch to prevent errors on pages without actual video players
		let player = null;
		try {
			player = videojs.getPlayer( video ); // eslint-disable-line no-undef -- variable is defined globally
		} catch ( e ) {
			// Player not initialized or element is not a valid video element
			return;
		}

		if ( ! player ) {
			// Player not ready yet, skip analytics setup for now
			// It will be set up via godamPlayerReady event
			return;
		}

		setupPlayerAnalytics( player, video );
	} );
}
