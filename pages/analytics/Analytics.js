/**
 * External dependencies
 */
import React, { useState, useEffect, useMemo } from 'react';
import 'video.js/dist/video-js.css';

/**
 * Internal dependencies
 */
import '../video-editor/style.scss';
import GodamHeader from '../godam/components/GoDAMHeader.jsx';
import { getAPIKeyErrorInfo, hasAPIKey } from '../godam/utils';
import {
	useFetchAnalyticsDataQuery,
	useFetchProcessedAnalyticsHistoryQuery,
	analyticsApi,
} from './redux/api/analyticsApi';
import { calculateEngagementRate, calculatePlayRate, generateLineChart, generateRetentionCurve } from './helper';
import DOMPurify from 'isomorphic-dompurify';
import { main as renderVideoAnalyticsCharts } from './charts.js';
import DateRangePicker, { triggerLabelFor } from './components/DateRangePicker';

/**
 * WordPress dependencies
 */
import { __, sprintf, _n } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Spinner, Icon, Notice, ExternalLink } from '@wordpress/components';
import SingleMetrics from './SingleMetrics.js';
import VideoToCartCard from './VideoToCartCard.js';
import VideoToPurchaseCard from './VideoToPurchaseCard.js';
import RevenueCard from './RevenueCard.js';
import RevenueTips from './RevenueTips.js';
import PurchaseFunnelCard from './PurchaseFunnelCard.js';
import PlaysVsViewers from './PlaysVsViewers.js';
import PlaybackPerformanceDashboard from './PlaybackPerformance.js';
import VideoLayerTimeline from './VideoLayerTimeline.js';
import Placements from './components/Placements';
import videojs from 'video.js';
import { arrowLeft, info } from '@wordpress/icons';
import AnalyticsUnavailableNotice from '../shared/AnalyticsUnavailableNotice';
import useAnalyticsOutage, { isAnalyticsRefused } from '../shared/useAnalyticsOutage';
import AnalyticsSectionError from '../shared/AnalyticsSectionError';
import AnalyticsForbiddenNotice, { isAnalyticsForbidden } from './AnalyticsForbiddenNotice';
import { canViewStoreData } from '../shared/canViewStoreData';
import { formatWatchTime } from '../utils/formatters';
import UpgradePlanAnalyticsBg from '../../assets/src/images/upgrade-plan-analytics-bg.webp';
import DefaultThumbnail from '../../assets/src/images/video-thumbnail-default.png';

/**
 * Whether a query's last answer is a failure: a failed request, or an error the
 * proxy passed on (refused key, rate limit, outage).
 *
 * @param {Object}  result         The query hook's result.
 * @param {Object}  result.data    The last answer.
 * @param {boolean} result.isError Whether the request failed.
 * @return {boolean} True when there are no numbers to show.
 */
const hasFailed = ( { data, isError } ) => !! isError || !! data?.errorType;

/**
 * Shown in place of one card's numbers when only that card's date range failed.
 * A refusal shows the service's own reason; an outage the default text.
 *
 * @param {Object} props
 * @param {Object} props.query  The query hook's result.
 * @param {string} props.testId data-test-id for the wrapper.
 * @return {JSX.Element} The error.
 */
const RangeLoadError = ( { query, testId } ) => (
	<AnalyticsSectionError
		testId={ testId }
		onRetry={ query.refetch }
		message={ isAnalyticsRefused( query.data ) && 'string' === typeof query.data.message ? query.data.message : undefined }
	/>
);

const RenderVideo = ( { attachmentID, attachmentData, className, videoId } ) => {
	const getMimiType = ( mime ) => {
		if ( mime === 'video/quicktime' ) {
			return 'video/mp4';
		}

		return mime;
	};

	return (
		<video id={ videoId } className={ `video-js ${ className }` } data-id={ attachmentID }>
			<source
				src={ attachmentData.source_url || '' }
				type={ getMimiType( attachmentData.mime_type ) || 'video/mp4' }
			/>
			{ attachmentData?.meta?.rtgodam_transcoded_url && (
				<source
					src={ attachmentData?.meta?.rtgodam_transcoded_url || '' }
					type={
						attachmentData?.meta?.rtgodam_transcoded_url.endsWith( '.mpd' )
							? 'application/dash+xml'
							: ''
					}
				/>
			) }
		</video>
	);
};

const Analytics = ( { attachmentID } ) => {
	const [ attachmentData, setAttachmentData ] = useState( null );
	const [ analyticsData, setAnalyticsData ] = useState( null );
	const [ abTestComparisonUrl, setAbComparisonUrl ] = useState( '' );
	const [ abTestComparisonAttachmentData, setAbTestComparisonAttachmentData ] = useState( null );
	const [ abTestComparisonAnalyticsData, setAbTestComparisonAnalyticsData ] =
		useState( null );
	// Counts Start Test presses, see the comparison query.
	const [ abTestAttempt, setAbTestAttempt ] = useState( 0 );
	const [ isABResultsLoading, setIsABResultsLoading ] = useState( false );
	const [ isABTestCompleted, setIsABTestCompleted ] = useState( false );
	const [ mediaLibraryAttachment, setMediaLibraryAttachment ] = useState( null );
	const [ mediaNotFound, setMediaNotFound ] = useState( false );
	// Set when the A/B comparison video can't be loaded (deleted, network error).
	const [ abComparisonError, setAbComparisonError ] = useState( false );

	// Date range scoping the Viewer Retention Curve. Null start/end = all-time.
	// The range-scoped heatmap is summed server-side (godam-analytics #235).
	const [ retentionRange, setRetentionRange ] = useState( { startDate: null, endDate: null } );
	const retentionRangeActive = Boolean( retentionRange.startDate && retentionRange.endDate );

	// Back-link target depends on where the user entered from. Top Videos on the
	// Dashboard links here with `&from=dashboard`, so Back returns to the
	// Dashboard; any other entry (the Media Editor) keeps the editor target, now
	// carrying the video id so it reopens this video instead of the generic media
	// grid. godam-analytics #313 item 2.
	const cameFromDashboard =
		new URLSearchParams( window.location.search ).get( 'from' ) === 'dashboard';
	const backHref = cameFromDashboard
		? 'admin.php?page=rtgodam'
		: `admin.php?page=rtgodam_media_editor&id=${ encodeURIComponent( attachmentID ) }`;
	const backLabel = cameFromDashboard
		? __( 'Back to Dashboard', 'godam' )
		: __( 'Back to Media Editor', 'godam' );

	// RTK Query hooks
	const siteUrl = window.location.origin;
	// Video-to-Cart, Video-to-Purchase, Revenue and the funnel are WooCommerce
	// features; the cards are shown only on Woo sites (otherwise they would read a
	// permanent, misleading "0"). They are store data, so they also need
	// WooCommerce's report permission: editors and authors see video data only, and
	// the route strips the store fields for them.
	const isWoo = !! window.videoData?.isWoo && canViewStoreData();
	const apiKeyError = getAPIKeyErrorInfo();
	const apiKeyErrorType = apiKeyError?.type || null;

	// Skip all analytics queries when there is no API key or there is a locally-known key error.
	const shouldSkipAnalytics = ! hasAPIKey || !! apiKeyErrorType;

	// Page-level date range. All Time by default. Drives the KPIs, geography
	// map and Views-by-Source (all from the ranged metrics query). The "Views
	// across the video" heatmap stays all-time (the microservice nulls
	// all_time_heatmap in range mode), so it reads the unranged query below.
	const [ range, setRange ] = useState( { startDate: null, endDate: null } );
	const rangeActive = Boolean( range.startDate && range.endDate );
	const rangeLabel = rangeActive ? triggerLabelFor( range ) : __( 'All time', 'godam' );

	// All-time query — feeds the always-all-time surfaces: the heatmap, the
	// video length used by the layer timeline, and the A/B comparison baseline.
	const allTimeQuery = useFetchAnalyticsDataQuery(
		{ videoId: attachmentID, siteUrl },
		{ skip: ! attachmentID || shouldSkipAnalytics },
	);
	const {
		data: analyticsDataFetched,
		isLoading: isAnalyticsDataLoading,
		isError: isAnalyticsDataError,
		error: analyticsDataError,
	} = allTimeQuery;

	// Range-scoped copy of the analytics payload, used only for the retention
	// curve. Skipped unless a range is picked, so the all-time request above keeps
	// its own cache key. Range threading (start_date/end_date) is added by #2028.
	const retentionRangeQuery = useFetchAnalyticsDataQuery(
		{
			videoId: attachmentID,
			siteUrl,
			...( retentionRange.startDate ? { startDate: retentionRange.startDate } : {} ),
			...( retentionRange.endDate ? { endDate: retentionRange.endDate } : {} ),
		},
		{ skip: ! attachmentID || shouldSkipAnalytics || ! retentionRangeActive },
	);
	const retentionRangeDataFetched = retentionRangeQuery.data;
	const retentionRangeFailed = retentionRangeActive && hasFailed( retentionRangeQuery );

	// Range-scoped query — feeds the KPIs, geography map and Views-by-Source
	// (via charts.js reading window.analyticsDataFetched). The date args are
	// omitted at All Time so this shares the all-time query's cache key (RTK
	// dedups — one request) and only forks into its own request once a range
	// is picked.
	const rangedAnalyticsQuery = useFetchAnalyticsDataQuery(
		{
			videoId: attachmentID,
			siteUrl,
			...( range.startDate ? { startDate: range.startDate } : {} ),
			...( range.endDate ? { endDate: range.endDate } : {} ),
		},
		{ skip: ! attachmentID || shouldSkipAnalytics },
	);
	const rangedAnalyticsData = rangedAnalyticsQuery.data;
	const rangedAnalyticsFailed = hasFailed( rangedAnalyticsQuery );

	// Per-card independent ranges for the two Woo cards, matching the dashboard's
	// standalone Revenue and Purchase Funnel cards: each carries its own date
	// picker and its own fetch, decoupled from the page range and from each other.
	// Both default to All Time, so they share the all-time query's cache key until
	// a range is picked on that specific card.
	const [ revenueRange, setRevenueRange ] = useState( { startDate: null, endDate: null } );
	const revenueRangeLabel = revenueRange.startDate && revenueRange.endDate
		? triggerLabelFor( revenueRange )
		: __( 'All time', 'godam' );
	const revenueRangeQuery = useFetchAnalyticsDataQuery(
		{
			videoId: attachmentID,
			siteUrl,
			...( revenueRange.startDate ? { startDate: revenueRange.startDate } : {} ),
			...( revenueRange.endDate ? { endDate: revenueRange.endDate } : {} ),
		},
		{ skip: ! attachmentID || shouldSkipAnalytics },
	);
	const revenueRangeData = revenueRangeQuery.data;
	const revenueRangeFailed = hasFailed( revenueRangeQuery );

	const [ purchaseFunnelRange, setPurchaseFunnelRange ] = useState( { startDate: null, endDate: null } );
	const purchaseFunnelRangeLabel = purchaseFunnelRange.startDate && purchaseFunnelRange.endDate
		? triggerLabelFor( purchaseFunnelRange )
		: __( 'All time', 'godam' );
	const purchaseFunnelRangeQuery = useFetchAnalyticsDataQuery(
		{
			videoId: attachmentID,
			siteUrl,
			...( purchaseFunnelRange.startDate ? { startDate: purchaseFunnelRange.startDate } : {} ),
			...( purchaseFunnelRange.endDate ? { endDate: purchaseFunnelRange.endDate } : {} ),
		},
		{ skip: ! attachmentID || shouldSkipAnalytics },
	);
	const purchaseFunnel = hasFailed( purchaseFunnelRangeQuery )
		? { error: true }
		: purchaseFunnelRangeQuery.data?.video_funnel;

	// The route refused this video for this user (an Author opening someone else's video), not an outage.
	const analyticsForbidden = isAnalyticsDataError && isAnalyticsForbidden( analyticsDataError );

	// The service refused this site's key, is limiting its key checks, or can't be reached.
	const analyticsError = useAnalyticsOutage( {
		query: allTimeQuery,
		api: analyticsApi,
		enabled: !! attachmentID && ! shouldSkipAnalytics && ! analyticsForbidden,
		connected: !! window.userData?.validApiKey,
	} );

	// Try again just worked: bring the loading bar back until the charts have drawn
	// and hide it again.
	useEffect( () => {
		const loadingEl = document.getElementById( 'loading-analytics-animation' );
		if ( analyticsError.recoveries && ! mediaNotFound && loadingEl ) {
			loadingEl.style.display = '';
		}
	}, [ analyticsError.recoveries ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// charts.js (KPIs + geography + Views-by-Source) renders from this global.
	window.analyticsDataFetched = rangedAnalyticsData ?? analyticsDataFetched;

	// Skip secondary queries until the primary analytics call has returned without an error.
	// This prevents parallel requests being sent when the server rejects the API key.
	const shouldSkipSecondaryQueries = ! attachmentID || shouldSkipAnalytics || ! analyticsDataFetched || !! analyticsDataFetched?.errorType;

	// Processed analytics history feeds the "vs prev 7 days" trend badges +
	// sparklines, which are inherently a fixed last-7-days window (SingleMetrics
	// / PlaysVsViewers rebuild a today-6..today grid via ensureAll7Days). So it
	// stays pinned to `days: 7` and is NOT range-scoped — range-scoping it made
	// the badge read a false +0.00% for any range not overlapping the last 7
	// days. The KPI values re-scope via the range-scoped query above instead.
	const {
		data: processedAnalyticsHistory,
		isError: isHistoryError,
	} = useFetchProcessedAnalyticsHistoryQuery(
		{ videoId: attachmentID, siteUrl, days: 7 },
		{ skip: shouldSkipSecondaryQueries },
	);

	window.processedAnalyticsHistory = processedAnalyticsHistory;

	const {
		currentData: abTestComparisonAnalyticsDataFetched,
		isError: isAbTestComparisonAnalyticsError,
	} = useFetchAnalyticsDataQuery(
		{
			videoId: abTestComparisonAttachmentData?.id,
			siteUrl,
			// Not sent. The store keeps an answer, a refusal included, for a minute, so
			// each Start Test gets its own entry and always asks the service.
			// refetchOnMountOrArgChange is not enough: it asks again, but the first render
			// still gets the old answer, with isFetching false.
			attempt: abTestAttempt,
		},
		{ skip: ! abTestComparisonAttachmentData?.id || !! apiKeyErrorType || !! analyticsDataFetched?.errorType },
	);

	// Sync main analytics data. The onboarding overlay handles the disconnected
	// case, so on a key/backend error we just stop the loader; otherwise render.
	useEffect( () => {
		const loadingEl = document.getElementById( 'loading-analytics-animation' );
		if ( apiKeyErrorType !== null || analyticsDataFetched?.errorType || isAnalyticsDataError ) {
			if ( loadingEl ) {
				loadingEl.style.display = 'none';
			}
			return;
		}
		if ( analyticsDataFetched ) {
			setAnalyticsData( analyticsDataFetched );
		}
	}, [ analyticsDataFetched, apiKeyErrorType, isAnalyticsDataError ] );

	// Re-render the imperative charts (KPIs + geography + Views-by-Source) when
	// the range-scoped data changes. charts.js reads window.analyticsDataFetched
	// (set above during render) and is idempotent, so this safely re-scopes
	// those surfaces on every range change. The heatmap + video are React-driven
	// from the all-time query and are intentionally left untouched here.
	useEffect( () => {
		// The history feeds none of these, so the page does not wait for one that failed.
		// The cards mount with the media details, which can arrive after the numbers.
		if ( ! rangedAnalyticsData || rangedAnalyticsFailed || ( ! processedAnalyticsHistory && ! isHistoryError ) ) {
			return;
		}
		renderVideoAnalyticsCharts();
	}, [ rangedAnalyticsData, rangedAnalyticsFailed, processedAnalyticsHistory, isHistoryError, attachmentData ] );

	// Sync A/B test comparison data
	useEffect( () => {
		// No numbers for the other video (refused, outage or a failed request): say so
		// and go back to choosing a video, as when the video itself can't be loaded.
		if ( isAbTestComparisonAnalyticsError || abTestComparisonAnalyticsDataFetched?.errorType ) {
			setMediaLibraryAttachment( null );
			setAbTestComparisonAttachmentData( null );
			setAbComparisonUrl( '' );
			setIsABResultsLoading( false );
			setAbComparisonError( true );
			return;
		}
		if ( abTestComparisonAnalyticsDataFetched ) {
			setAbTestComparisonAnalyticsData( abTestComparisonAnalyticsDataFetched );
			setIsABResultsLoading( false );
			setIsABTestCompleted( true );
		}
	}, [ abTestComparisonAnalyticsDataFetched, isAbTestComparisonAnalyticsError ] );

	useEffect( () => {
		if ( attachmentID ) {
			const loadingEl = document.getElementById( 'loading-analytics-animation' );

			apiFetch( { path: `/wp/v2/media/${ attachmentID }` } )
				.then( ( data ) => {
					setAttachmentData( data );
					setMediaNotFound( false );
				} )
				.catch( ( error ) => {
					if ( error?.code === 'rest_post_invalid_id' ) {
						setMediaNotFound( true );
						if ( loadingEl ) {
							loadingEl.style.display = 'none';
						}
					}
				} );
		}
	}, [ attachmentID ] );

	async function startABTesting() {
		setIsABResultsLoading( true );
		setIsABTestCompleted( false );
		setAbTestAttempt( ( attempt ) => attempt + 1 );
		setAbTestComparisonAttachmentData( mediaLibraryAttachment );
	}

	useEffect( () => {
		const originalVideoEl = document.getElementById( 'original-analytics-video' );

		const videoOptions = {
			fluid: false,
			mute: true,
			controls: false,
			// VHS (HLS/DASH) initial configuration to prefer a ~14 Mbps start.
			// This only affects the initial bandwidth guess; VHS will continue to measure actual throughput and adapt.
			html5: {
				vhs: {
					bandwidth: 14_000_000, // Pretend network can do ~14 Mbps at startup
					bandwidthVariance: 1.0, // allow renditions close to estimate
					limitRenditionByPlayerDimensions: false, // don't cap by video element size
				},
			},
		};

		let originalResizeHandler = null;

		if ( originalVideoEl ) {
			const originalVideo = videojs( 'original-analytics-video', videoOptions );

			// Set aspect ratio when metadata loads
			originalVideo.on( 'loadedmetadata', () => {
				const videoWidth = originalVideo.videoWidth();
				const videoHeight = originalVideo.videoHeight();

				if ( videoWidth && videoHeight ) {
					const aspectRatio = `${ videoWidth }:${ videoHeight }`;
					originalVideo.aspectRatio( aspectRatio );

					const container = originalVideoEl.closest( '.block' );
					if ( container ) {
						originalResizeHandler = () => {
							const parentWidth = container.parentElement?.offsetWidth || window.innerWidth;
							const maxWidth = Math.min( parentWidth - 40, 525 );
							const calculatedWidth = 320 * ( videoWidth / videoHeight );
							const finalWidth = Math.min( calculatedWidth, maxWidth );
							container.style.width = `${ finalWidth }px`;
							container.style.maxWidth = '100%';
						};

						originalResizeHandler();
						window.addEventListener( 'resize', originalResizeHandler );
					}
				}
			} );

			if ( isABTestCompleted && analyticsData ) {
				generateLineChart(
					JSON.parse( analyticsData?.all_time_heatmap ),
					'#performance-line-chart',
					originalVideo,
					'.performance-line-chart-tooltip',
					525,
					300,
				);
			}
		}

		const comparisonVideoEl = document.getElementById( 'comparison-analytics-video' );
		let comparisonResizeHandler = null;

		if ( comparisonVideoEl ) {
			const comparisonVideo = videojs( 'comparison-analytics-video', videoOptions );

			// Set aspect ratio when metadata loads
			comparisonVideo.on( 'loadedmetadata', () => {
				const videoWidth = comparisonVideo.videoWidth();
				const videoHeight = comparisonVideo.videoHeight();

				if ( videoWidth && videoHeight ) {
					const aspectRatio = `${ videoWidth }:${ videoHeight }`;
					comparisonVideo.aspectRatio( aspectRatio );

					const container = comparisonVideoEl.closest( '.block' );
					if ( container ) {
						comparisonResizeHandler = () => {
							const parentWidth = container.parentElement?.offsetWidth || window.innerWidth;
							const maxWidth = Math.min( parentWidth - 40, 525 );
							const calculatedWidth = 320 * ( videoWidth / videoHeight );
							const finalWidth = Math.min( calculatedWidth, maxWidth );
							container.style.width = `${ finalWidth }px`;
							container.style.maxWidth = '100%';
						};

						comparisonResizeHandler();
						window.addEventListener( 'resize', comparisonResizeHandler );
					}
				}
			} );

			if ( isABTestCompleted && abTestComparisonAnalyticsData ) {
				generateLineChart(
					JSON.parse( abTestComparisonAnalyticsData?.all_time_heatmap ),
					'#comparison-line-chart',
					comparisonVideo,
					'.comparison-line-chart-tooltip',
					525,
					300,
				);
			}
		}

		// Cleanup function to remove resize listeners
		return () => {
			if ( originalResizeHandler ) {
				window.removeEventListener( 'resize', originalResizeHandler );
			}
			if ( comparisonResizeHandler ) {
				window.removeEventListener( 'resize', comparisonResizeHandler );
			}
		};
	}, [ analyticsData, abTestComparisonAnalyticsData, attachmentData, abTestComparisonAttachmentData, isABTestCompleted, mediaLibraryAttachment ] );

	// Per-second heatmap feeding the retention curve. When a range is picked we
	// use the range-scoped payload (summed daily heatmaps, godam-analytics #235);
	// otherwise the all-time payload. Parsed once and reused for the empty state
	// and the chart render (avoids parsing the JSON twice per render).
	const retentionHeatmapSource = retentionRangeActive
		? retentionRangeDataFetched?.all_time_heatmap
		: analyticsData?.all_time_heatmap;
	const retentionHeatmap = useMemo( () => {
		if ( ! retentionHeatmapSource ) {
			return [];
		}
		try {
			const parsed = JSON.parse( retentionHeatmapSource );
			return Array.isArray( parsed ) ? parsed : [];
		} catch {
			return [];
		}
	}, [ retentionHeatmapSource ] );

	// Whether the heatmap has any real views (drives the empty state).
	const retentionHasData = retentionHeatmap.some( ( v ) => v > 0 );

	// Video hero (thumbnail + title + layer count). The visible player was
	// replaced by the retention curve, so this gives the user a visual reference
	// for which video they're looking at (matches the Figma "Video Detail" head).
	const videoThumbnail = attachmentData?.meta?.rtgodam_media_video_thumbnail || DefaultThumbnail;
	const videoLayers = attachmentData?.meta?.rtgodam_meta?.layers;
	const layerCount = Array.isArray( videoLayers ) ? videoLayers.length : 0;

	// Render the Viewer Retention Curve from the parsed heatmap.
	// (Replaces the old video-overlay line chart — see generateRetentionCurve.)
	// The SVG is viewBox-scaled, so it stays responsive without a resize handler.
	useEffect( () => {
		if ( ! retentionHasData || retentionRangeFailed || ! document.getElementById( 'retention-curve' ) ) {
			return;
		}
		generateRetentionCurve(
			retentionHeatmap,
			'#retention-curve',
			'.retention-curve-tooltip',
			{ width: 900, height: 320 },
		);
	}, [ retentionHeatmap, retentionHasData, retentionRangeFailed, attachmentData ] );

	const openVideoUploader = () => {
		const fileFrame = wp.media( {
			title: __( 'Select Video to Perform Performance Comparison Testing', 'godam' ),
			button: {
				text: __( 'Use this Video', 'godam' ),
			},
			library: {
				type: 'video',
			},
			frame: 'select',
			multiple: false,
			godamAnalyticsContext: true, // Flag to indicate this is from Analytics page
		} );

		fileFrame.on( 'select', function() {
			const attachment = fileFrame.state().get( 'selection' ).first().toJSON();

			setAbComparisonError( false );
			setAbComparisonUrl( attachment.url );

			apiFetch( { path: `/wp/v2/media/${ attachment?.id }` } )
				.then( ( data ) => {
					setMediaLibraryAttachment( data );
				} )
				.catch( () => {
					// Reset the selection so the panel falls back to "Choose" instead
					// of a spinner that never ends, and tell the user why.
					setMediaLibraryAttachment( null );
					setAbComparisonUrl( '' );
					setAbComparisonError( true );
				} );
		} );

		fileFrame.open();
	};

	const engagementRate = calculateEngagementRate(
		analyticsData?.plays,
		analyticsData?.video_length,
		analyticsData?.play_time,
	);

	const comparisonEngagementRate = calculateEngagementRate(
		abTestComparisonAnalyticsData?.plays,
		abTestComparisonAnalyticsData?.video_length,
		abTestComparisonAnalyticsData?.play_time,
	);

	const playRate = calculatePlayRate(
		analyticsData?.page_load,
		analyticsData?.plays,
	);

	const comparisonPlayRate = calculatePlayRate(
		abTestComparisonAnalyticsData?.page_load,
		abTestComparisonAnalyticsData?.plays,
	);

	const plays = analyticsData?.plays;

	const comparisonPlays = abTestComparisonAnalyticsData?.plays;

	const highlightClass = ( a, b ) => {
		if ( a > b ) {
			return 'left-greater';
		}
		if ( a < b ) {
			return 'right-greater';
		}
		return 'left-greater right-greater';
	};

	useEffect( () => {
		const handleResize = () => {
			const smallSize = window.innerWidth <= 1024;
			const analyticsContainer = document.getElementById( 'root-video-analytics' );

			if ( analyticsContainer ) {
				if ( smallSize ) {
					analyticsContainer.style.overflow = 'hidden';
				} else {
					analyticsContainer.style.overflow = 'auto';
				}
			}
		};

		// Initial check
		handleResize();

		// Add listener
		window.addEventListener( 'resize', handleResize );

		// Cleanup
		return () => window.removeEventListener( 'resize', handleResize );
	}, [] );

	// charts.js draws the map and Views by Source outside React, so they are hidden, not removed.
	const failedRangeStyle = rangedAnalyticsFailed ? { display: 'none' } : undefined;

	return (
		<div className="godam-analytics-container" ref={ analyticsError.pageRef } tabIndex={ -1 }>
			<GodamHeader />

			<div id="loading-analytics-animation" className="progress-bar-wrapper">
				<div className="progress-bar-container">
					<div className="progress-bar">
						<div className="progress-bar-inner"></div>
					</div>
				</div>
			</div>

			{ analyticsError.errorType && (
				<AnalyticsUnavailableNotice
					area="analytics"
					errorType={ analyticsError.errorType }
					message={ analyticsError.message }
					onRetry={ allTimeQuery.refetch }
					checking={ analyticsError.checking }
					lastChecked={ analyticsError.lastChecked }
					errorCode={ analyticsError.errorCode }
				/>
			) }
			{ analyticsForbidden && <AnalyticsForbiddenNotice /> }

			<div
				id="media-not-found-overlay"
				className={ `api-key-overlay api-key-overlay--upgrade ${ ! mediaNotFound ? 'hidden' : '' }` }
				style={ { backgroundImage: `url(${ UpgradePlanAnalyticsBg })` } }
			>
				<div className="api-key-message">
					<p>
						{ __( 'This media doesn\'t exist.', 'godam' ) }
						<a href="admin.php?page=rtgodam">
							{ __( 'Go to Dashboard', 'godam' ) }
						</a>
					</p>
				</div>
			</div>

			{ attachmentData && ! mediaNotFound && (
				<div id="analytics-content" className="hidden">
					<div>
						<div className="subheading-container flex flex-row max-md:flex-row-reverse pt-6">
							{ /* Generic page label — the video name now lives in the hero
							    below, so don't repeat it here. */ }
							<div className="subheading">{ __( 'Single Video Analytics', 'godam' ) }</div>
							<Button className="godam-analytics-back-btn" icon={ arrowLeft } onClick={ () => {
								window.location.href = backHref;
							} }><span className="max-md:hidden">{ backLabel }</span></Button>

						</div>
					</div>

					{ /* Page-level FYI — analytics aren't real-time. */ }
					<div className="godam-analytics-fyi flex items-center gap-1.5 mx-10 mt-2 text-xs text-zinc-500">
						<Icon icon={ info } size={ 15 } />
						<span>
							{ __(
								'Heads up: analytics update periodically, so new activity may take up to 30 minutes to show here.',
								'godam',
							) }
						</span>
					</div>

					{ /* Video hero — thumbnail + title + layer count (Figma "Video
					    Detail" head). Gives a visual reference now that the inline
					    player was replaced by the retention curve. */ }
					<div className="godam-video-hero mx-10 mt-4">
						<img
							className="godam-video-hero__thumb"
							src={ videoThumbnail }
							alt={ __( 'Video thumbnail', 'godam' ) }
							onError={ ( e ) => {
								if ( e.currentTarget.src !== DefaultThumbnail ) {
									e.currentTarget.src = DefaultThumbnail;
								}
							} }
						/>
						<div className="godam-video-hero__meta">
							<h2
								className="godam-video-hero__title"
								dangerouslySetInnerHTML={ {
									__html: DOMPurify.sanitize(
										attachmentData?.title?.rendered || __( 'Untitled video', 'godam' ),
									),
								} }
							/>
							{ layerCount > 0 && (
								<span className="godam-video-hero__badge">
									{ sprintf(
										/* translators: %d: number of interactive layers on the video. */
										_n( '%d layer', '%d layers', layerCount, 'godam' ),
										layerCount,
									) }
								</span>
							) }
						</div>
					</div>

					<div
						id="video-analytics-container"
						className="video-analytics-container hidden"
					>
						<div className="godam-analytics-stack">
							{ /* All Time Insights — existing KPIs grouped into the shared card. */ }
							<div className="godam-card godam-insights-card">
								<div className="godam-card__head">
									<h2>{ __( 'Insights', 'godam' ) }</h2>
									<DateRangePicker
										value={ range }
										onChange={ setRange }
										testIdPrefix="godam-video-insights-daterange"
									/>
								</div>
								{ rangedAnalyticsFailed ? (
									<RangeLoadError query={ rangedAnalyticsQuery } testId="godam-video-insights-error" />
								) : (
									<div className="analytics-info-container single-metrics-info-container flex max-lg:flex-row items-stretch flex-wrap justify-center lg:flex-wrap lg:[&>*]:grow lg:[&>*]:basis-40">
										<SingleMetrics
											metricType={ 'engagement-rate' }
											label={ __( 'Average Engagement', 'godam' ) }
											tooltipText={ __(
												'Video engagement rate is the percentage of video watched. Average Engagement = Total time played / (Total plays x Video length)',
												'godam',
											) }
											analyticsDataFetched={ rangedAnalyticsData }
											dataLabel={ rangeLabel }
										/>

										<SingleMetrics
											metricType={ 'play-rate' }
											label={ __( 'Play Rate', 'godam' ) }
											tooltipText={ __(
												'Play rate is the percentage of page visitors who clicked play. Play Rate = Total plays / Page loads',
												'godam',
											) }
											analyticsDataFetched={ rangedAnalyticsData }
											dataLabel={ rangeLabel }
										/>

										<SingleMetrics
											metricType={ 'watch-time' }
											label={ __( 'Watch Time', 'godam' ) }
											tooltipText={ __(
												'Total time the video has been watched, aggregated across all plays',
												'godam',
											) }
											analyticsDataFetched={ rangedAnalyticsData }
											dataLabel={ rangeLabel }
										/>

										{ isWoo && (
											<VideoToCartCard
												videoToCart={ rangedAnalyticsData?.video_to_cart }
												dataLabel={ rangeLabel }
											/>
										) }

										{ /* Video-to-Purchase: the purchase sibling of Video-to-Cart.
										    Woo-gated; renders nothing when the payload is absent. */ }
										{ isWoo && (
											<VideoToPurchaseCard
												videoToPurchase={ rangedAnalyticsData?.video_to_purchase }
												dataLabel={ rangeLabel }
											/>
										) }

										<PlaysVsViewers
											plays={ rangedAnalyticsData?.plays ?? 0 }
											uniqueViewers={ rangedAnalyticsData?.unique_viewers ?? null }
											showRatio={ true }
											isLoading={ isAnalyticsDataLoading }
											dataLabel={ rangeLabel }
										/>
									</div>
								) }
							</div>

							{ /* Per-video Video-Attributed Revenue (single store currency),
							    split Direct/Assisted. Full-width card; Influenced is
							    account-level so the per-video payload omits it and the
							    card hides that box. Woo-gated. */ }
							{ isWoo && ( revenueRangeFailed || ( revenueRangeData?.revenue !== undefined && revenueRangeData?.revenue !== null ) ) && (
								<RevenueCard
									revenue={ revenueRangeFailed ? { error: true } : {
										revenue_minor: revenueRangeData.revenue,
										currency: revenueRangeData.revenue_currency,
										excluded_orders: revenueRangeData.revenue_excluded_orders,
										direct_minor: revenueRangeData.revenue_direct_minor,
										assisted_minor: revenueRangeData.revenue_assisted_minor,
									} }
									dataLabel={ revenueRangeLabel }
									rangeControl={
										<DateRangePicker
											value={ revenueRange }
											onChange={ setRevenueRange }
											testIdPrefix="godam-video-revenue-daterange"
										/>
									}
								/>
							) }

							{ /* Comparative revenue tips (EASY WIN B), Woo-gated. The
							    component renders only the favourable comparisons and
							    nothing when there is nothing worth saying. Follows the
							    Revenue card's own range. */ }
							{ isWoo && ! revenueRangeFailed && revenueRangeData?.revenue_tips && (
								<RevenueTips tips={ revenueRangeData.revenue_tips } />
							) }

							{ /* Purchase Funnel — Viewers -> Added to cart -> Purchased.
							    Woo-gated; carries its own independent date picker and
							    fetch, renders nothing when the funnel payload is absent. */ }
							{ isWoo && (
								<PurchaseFunnelCard
									funnel={ purchaseFunnel }
									dataLabel={ purchaseFunnelRangeLabel }
									scope="video"
									rangeControl={
										<DateRangePicker
											value={ purchaseFunnelRange }
											onChange={ setPurchaseFunnelRange }
											testIdPrefix="godam-video-purchase-funnel-daterange"
										/>
									}
								/>
							) }

							{ /* Viewer Retention Curve — standalone chart of per-second
							    viewer counts across the video timeline (converted from
							    the old "Views across the video" per-second video overlay).
							    Scoped by the date picker; the range-scoped heatmap is
							    summed server-side (godam-analytics #235). */ }
							<div className="godam-card godam-retention-card">
								<div className="godam-card__head">
									<h2>{ __( 'Viewer Retention Curve', 'godam' ) }</h2>
									<DateRangePicker
										value={ retentionRange }
										onChange={ setRetentionRange }
										testIdPrefix="godam-retention-daterange"
									/>
								</div>
								{ retentionRangeFailed && (
									<RangeLoadError query={ retentionRangeQuery } testId="godam-video-retention-error" />
								) }
								{ ! retentionRangeFailed && retentionHasData && (
									<div className="godam-retention">
										<svg id="retention-curve"></svg>
										<div className="retention-curve-tooltip"></div>
									</div>
								) }
								{ ! retentionRangeFailed && ! retentionHasData && (
									<p className="godam-retention__empty">
										{ __( 'Viewer retention will appear here once this video receives views.', 'godam' ) }
									</p>
								) }
								{ /* Hidden trigger marker: on develop, charts.js keys its
								    per-video render (KPIs / geography / Views-by-Source) off
								    the presence of #analytics-video + its data-id. The visible
								    player is gone (replaced by the curve above), so this is a
								    neutral hidden marker — charts.js only reads the id + data-id,
								    never treats it as a media element. The proper fix (an
								    explicit exported init keyed on attachmentID) lands with the
								    charts.js refactor in the date-range PR (#2028). */ }
								<div
									id="analytics-video"
									data-id={ attachmentID }
									className="godam-retention__trigger"
									aria-hidden="true"
									hidden
								/>
							</div>

							{ /* Placements: where this video is embedded and how each placement performs. */ }
							<Placements
								videoId={ attachmentID }
								siteUrl={ siteUrl }
								shouldSkip={ shouldSkipAnalytics }
							/>
						</div>
					</div>
					<VideoLayerTimeline
						attachmentID={ attachmentID }
						videoDuration={ analyticsData?.video_length || 0 }
					/>

					<div className="grid grid-cols-[4fr_2fr_2fr] gap-4 px-10 metrics-container">
						<PlaybackPerformanceDashboard
							attachmentID={ attachmentID }
							initialData={ processedAnalyticsHistory }
						/>
						<div
							className="godam-card country-heatmap-container text-center"
							id="country-heatmap-container"
						>
							{ /* The "Views by Location" heading + map are injected here by the map helper. */ }
							{ rangedAnalyticsFailed && (
								<>
									<h2 className="text-base font-bold text-left mb-4">{ __( 'Views by Location', 'godam' ) }</h2>
									<RangeLoadError query={ rangedAnalyticsQuery } testId="godam-video-location-error" />
								</>
							) }
							<div id="map-container" style={ failedRangeStyle }></div>
							<div id="table-container" className="px-12" style={ failedRangeStyle }></div>
						</div>
						<div className="godam-card posts-count-container lg:col-span-1">
							<div className="godam-card__head">
								<h2>{ __( 'Views by Source', 'godam' ) }</h2>
							</div>
							{ rangedAnalyticsFailed && (
								<RangeLoadError query={ rangedAnalyticsQuery } testId="godam-video-source-error" />
							) }
							<div id="post-views-count-chart" className="text-center" style={ failedRangeStyle }></div>
							<div className="legend" id="legend" style={ failedRangeStyle }></div>
							<div className="total-views" id="total-views" style={ failedRangeStyle }></div>
						</div>
					</div>

					<div className="px-10 py-6">
						<div>
							<h3 className="text-base font-semibold">
								{ __( 'Performance Comparison', 'godam' ) }
							</h3>
						</div>
						<div className="border border-gray-200 bg-white rounded-xl">
							{ attachmentData && mediaLibraryAttachment && (
								<div className="flex gap-4 bg-zinc-100 justify-between py-4 [padding-left:22px] [padding-right:22px] rounded-xl items-center performance-status-container">
									{ ( () => {
										if ( ! isABTestCompleted ) {
											if ( isABResultsLoading ) {
												return (
													<p className="flex items-center">
														{ __( 'In Progress', 'godam' ) }
														<span className="mt-0"><Spinner /></span>
													</p>
												);
											}
											return __(
												'Initiate the test comparison to generate analytical insights.',
												'godam',
											);
										}
										return __(
											'The test is complete! Review results to identify the best-performing video.',
											'godam',
										);
									} )() }
									{ ! isABResultsLoading && ! isABTestCompleted && (
										<div>
											<Button
												variant="primary"
												onClick={ () => startABTesting() }
												className="godam-button"
											>
												{ __( 'Start Test', 'godam' ) }
											</Button>
										</div>
									) }

									{ isABTestCompleted && (
										<div className="flex gap-3">
											<Button
												variant="primary"
												onClick={ () => {
													setMediaLibraryAttachment( null );
													setAbTestComparisonAttachmentData( null );
													setAbComparisonUrl( '' );
													setAbTestComparisonAnalyticsData( null );
													setIsABTestCompleted( false );
													openVideoUploader();
												} }
												className="godam-button"
											>
												{ __( 'Choose Video', 'godam' ) }
											</Button>
										</div>
									) }
								</div>
							) }
							<div className="p-6">
								{ abComparisonError && (
									<div className="mb-4" data-test-id="godam-analytics-notice-ab-comparison-error">
										<Notice status="error" isDismissible={ false }>
											{ __( 'The selected video couldn’t be loaded for comparison. It may have been deleted, or the request failed. Please choose another video or try again.', 'godam' ) }{ ' ' }
											<ExternalLink href="https://app.godam.io/helpdesk/my-tickets">
												{ __( 'Contact support', 'godam' ) }
											</ExternalLink>
										</Notice>
									</div>
								) }
								<div className="flex w-full overflow-scroll">
									<div className="flex-1">
										{ abTestComparisonUrl.length === 0 && (
											<div className="flex justify-center items-center flex-1 h-[280px] gap-6 flex-col">
												<p>
													{ __(
														'Test this video against others to see which performs better.',
														'godam',
													) }
												</p>
												<Button
													onClick={ openVideoUploader }
													variant="primary"
													className="ml-2 godam-button"
													aria-label={ __(
														'Upload or Replace CTA Image',
														'godam',
													) }
												>
													{ __( 'Choose', 'godam' ) }
												</Button>
											</div>
										) }

										{ ! mediaLibraryAttachment &&
											abTestComparisonUrl.length > 0 && (
											<div className="flex justify-center items-center flex-col pt-4 w-full flex-1 border-2 border-solid h-[280px]">
												<Spinner />
											</div>
										) }
										{ mediaLibraryAttachment && (
											<div className="flex gap-4 md:gap-12 w-full h-full pt-6 justify-center flex-col md:flex-row">
												<div className="block w-full md:w-[525px] max-w-full">
													<div className="relative">
														<RenderVideo
															attachmentData={ attachmentData }
															attachmentID={ attachmentID }
															className="w-full object-fill comparison-video-container"
															videoId={ 'original-analytics-video' }
														/>
														<div className="original-video-chart-container relative">
															<div id="original-chart-container">
																<svg id="performance-line-chart" width="525" height="320"></svg>
																<div className="performance-line-chart-tooltip"></div>
															</div>
														</div>
													</div>
													<div>
														<h4 className="text-center m-0 mt-6">{ attachmentData?.title?.rendered }</h4>
													</div>
												</div>
												<div className="w-px bg-gray-200 mx-4 divide-dashed hidden md:block"></div>
												<div className="block w-full md:w-[525px] max-w-full">
													<div className="relative">
														<RenderVideo
															attachmentData={ mediaLibraryAttachment }
															attachmentID={ mediaLibraryAttachment?.id }
															className="w-full object-fill comparison-video-container"
															videoId={ 'comparison-analytics-video' }
														/>
														<div className="original-video-chart-container relative">
															<div id="comparison-chart-container">
																<svg id="comparison-line-chart" width="525" height="320"></svg>
																<div className="comparison-line-chart-tooltip"></div>
															</div>
														</div>
													</div>
													<div>
														<h4 className="text-center m-0 mt-6">
															{ mediaLibraryAttachment?.title?.rendered }
														</h4>
													</div>
												</div>
											</div>
										) }
									</div>
								</div>

								{ analyticsData && abTestComparisonAnalyticsData && (
									<table className="w-full ab-testing-table rounded-xl">
										<tbody>
											<tr
												className={ highlightClass(
													analyticsData?.plays,
													abTestComparisonAnalyticsData?.plays ?? 0,
												) }
											>
												<td>
													{ Number( analyticsData?.plays ?? 0 ).toLocaleString() }
												</td>
												<td>{ __( 'Views', 'godam' ) }</td>
												<td>
													{ Number( abTestComparisonAnalyticsData?.plays ?? 0 ).toLocaleString() }
												</td>
											</tr>
											<tr
												className={ highlightClass(
													engagementRate,
													comparisonEngagementRate,
												) }
											>
												<td>{ engagementRate }%</td>
												<td>{ __( 'Average Engagement', 'godam' ) }</td>
												<td>{ comparisonEngagementRate }%</td>
											</tr>
											<tr className={ highlightClass( plays, comparisonPlays ) }>
												<td>
													{ Number( plays ?? 0 ).toLocaleString() }
												</td>
												<td>{ __( 'Total Plays', 'godam' ) }</td>
												<td>
													{ Number( comparisonPlays ?? 0 ).toLocaleString() }
												</td>
											</tr>
											<tr
												className={ highlightClass( playRate, comparisonPlayRate ) }
											>
												<td>{ playRate }%</td>
												<td>{ __( 'Play Rate', 'godam' ) }</td>
												<td>{ comparisonPlayRate }%</td>
											</tr>
											<tr
												className={ highlightClass(
													analyticsData?.page_load,
													abTestComparisonAnalyticsData?.page_load,
												) }
											>
												<td>
													{ Number( analyticsData?.page_load ?? 0 ).toLocaleString() }
												</td>
												<td>{ __( 'Page Loads', 'godam' ) }</td>
												<td>
													{ Number( abTestComparisonAnalyticsData?.page_load ?? 0 ).toLocaleString() }
												</td>
											</tr>
											<tr
												className={ highlightClass(
													analyticsData?.play_time,
													abTestComparisonAnalyticsData?.play_time,
												) }
											>
												<td>
													{ formatWatchTime( analyticsData?.play_time ) }
												</td>
												<td>{ __( 'Play Time', 'godam' ) }</td>
												<td>
													{ formatWatchTime( abTestComparisonAnalyticsData?.play_time ) }
												</td>
											</tr>
											<tr
												className={ highlightClass(
													analyticsData?.video_length,
													abTestComparisonAnalyticsData?.video_length,
												) }
											>
												<td>
													{ formatWatchTime( analyticsData?.video_length ) }
												</td>
												<td>{ __( 'Video Length', 'godam' ) }</td>
												<td>
													{ formatWatchTime( abTestComparisonAnalyticsData?.video_length ) }
												</td>
											</tr>
										</tbody>
									</table>
								) }
							</div>
						</div>
					</div>
				</div>
			) }
		</div>
	);
};

export default Analytics;
