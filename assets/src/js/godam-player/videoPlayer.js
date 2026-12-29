/**
 * External dependencies
 */
import videojs from 'video.js';

/**
 * Internal dependencies
 */
// Initialize layer registry early so add-ons can register custom layers
import './utils/layer-registry-init.js';

import ConfigurationManager from './managers/configurationManager.js';
import ControlsManager from './managers/controlsManager.js';
import PreviewManager from './managers/previewManager.js';
import LayersManager from './managers/layersManager.js';
import EventsManager from './managers/eventsManager.js';
import ChaptersManager from './managers/chaptersManager.js';
import AdsManager from './managers/adsManager.js';
import HoverManager from './managers/hoverManager.js';
import ShareManager from './managers/shareManager.js';
import MenuButtonHoverManager from './managers/menuButtonHover.js';
import TranscriptManager from './managers/transcriptManager.js';
import TranscriptPanelManager from './managers/transcriptPanelManager.js';
import { getVisibilityManager, resolveOutOfViewMode, resolvePauseOnTabHidden } from './managers/visibilityManager.js';
import { loadFlvPlugin, requiresFlvPlugin, loadAdsPlugins } from './utils/pluginLoader.js';

/**
 * Refactored Video Player Class
 * Main orchestrator that coordinates between different managers
 */
export default class GodamVideoPlayer {
	constructor( video, isDisplayingLayers ) {
		this.video = video;
		this.isDisplayingLayers = isDisplayingLayers;
		this.currentPlayerVideoInstanceId = video.dataset.instanceId;
		this.player = null;
		this.metadataPreloadObserver = null;
		this.deferMetadataPreloadUntilInView = false;

		// Initialize managers
		this.configManager = new ConfigurationManager( video );
		this.controlsManager = null;
		this.previewManager = null;
		this.layersManager = null;
		this.eventsManager = null;
		this.chaptersManager = null;
		this.adsManager = null;
		this.hoverManager = null;
		this.transcriptManager = null;
		this.transcriptPanelManager = null;
		this.shareManager = null;
	}

	/**
	 * Initialize the video player
	 */
	async initialize() {
		// Mark as initializing to prevent double initialization
		this.video.dataset.videojsInitializing = 'true';

		try {
			this.setupVideoElement();
			await this.loadRequiredPlugins();
			this.initializePlayer();
		} finally {
			// Remove initializing flag after initialization
			delete this.video.dataset.videojsInitializing;
			if ( this.video.parentElement ) {
				delete this.video.parentElement.dataset.videojsInitializing;
			}
		}
	}

	/**
	 * Load required plugins based on video sources and configuration
	 * IMPORTANT: This must run BEFORE player initialization to avoid
	 * videojs-contrib-ads missing the loadstart event
	 */
	async loadRequiredPlugins() {
		const sources = this.configManager.videoSetupControls?.sources || [];

		// Check if ads are configured
		const needsAds = !! (
			this.configManager.adTagUrl ||
			( this.configManager.globalAdsSettings?.enable_global_video_ads &&
				this.configManager.globalAdsSettings?.adTagUrl )
		);

		// Check if FLV plugin is needed
		const needsFlv = sources.some( ( source ) => requiresFlvPlugin( source.src || source.type ) );

		// Load plugins in parallel
		const loadPromises = [];

		if ( needsAds ) {
			loadPromises.push(
				// Ads are optional and loadAdsPlugins() already warns once when
				// the chunk is blocked (e.g. by an ad blocker). Swallow here so a
				// blocked ad script doesn't reject Promise.all and halt init.
				loadAdsPlugins().catch( () => {} ),
			);
		}

		if ( needsFlv ) {
			loadPromises.push(
				loadFlvPlugin().catch( ( error ) => {
					// eslint-disable-next-line no-console
					console.error( 'Failed to load FLV plugin:', error );
				} ),
			);
		}

		// Wait for all required plugins to load
		await Promise.all( loadPromises );
	}

	/**
	 * Setup video element
	 */
	setupVideoElement() {
		this.video.classList.remove( 'vjs-hidden' );

		const parentContainer = this.video.closest( '.godam-video-wrapper' );

		let placeholder, originalVideoContainer;

		if ( parentContainer ) {
			placeholder = parentContainer.querySelector( '.godam-video-placeholder' );
			originalVideoContainer = parentContainer.querySelector( '.easydam-video-container' );
		}

		if ( placeholder ) {
			placeholder.classList.add( 'hidden' );
		}

		if ( originalVideoContainer ) {
			originalVideoContainer.classList.remove( 'loading' );
		}

		// Preserve legacy behavior: remove any animate-video-loading class
		// from the closest relevant container so loading styles are cleared
		// after initialization. This supports both the new placeholder-based
		// loading UI and older markup that still uses .animate-video-loading.
		const loadingContainer =
			this.video.closest( '.animate-video-loading' ) ||
			parentContainer ||
			originalVideoContainer;
		if ( loadingContainer && loadingContainer.classList ) {
			loadingContainer.classList.remove( 'animate-video-loading' );
		}
	}

	/**
	 * Initialize VideoJS player
	 */
	initializePlayer() {
		// Check if player already exists (safety check)
		const existingPlayer = videojs.getPlayer( this.video );
		if ( existingPlayer ) {
			// Use existing player instance (should rarely happen with proper initialization guards)
			this.player = existingPlayer;
		} else {
			// Normal initialization path
			this.player = videojs( this.video, this.configManager.videoSetupControls );
		}

		this.setupDeferredMetadataPreload();

		// Initialize ads manager (async - loads plugins dynamically)
		this.adsManager = new AdsManager( this.player, this.configManager );
		this.adsManager?.setupAdsIntegration().catch( () => {
			// Ads are optional (the ads chunk is commonly blocked by ad
			// blockers); pluginLoader already warns once. Don't surface a hard
			// error — playback is unaffected.
		} );

		this.setupAspectRatio();
		this.setupPlayerReady();
	}

	/**
	 * Defer metadata loading until the player is at least 10% visible
	 * when preload is explicitly disabled.
	 */
	setupDeferredMetadataPreload() {
		const preload = this.configManager.videoSetupControls?.preload;

		if ( preload !== 'none' ) {
			this.deferMetadataPreloadUntilInView = false;
			return;
		}

		this.deferMetadataPreloadUntilInView = true;

		// Playback fetches the media itself, so the deferred load is not needed.
		this.player.one( 'play', () => this.cancelDeferredMetadataPreload() );

		if ( ! ( 'IntersectionObserver' in window ) ) {
			this.preloadVideoMetadata();
			return;
		}

		this.metadataPreloadObserver = new IntersectionObserver(
			( entries ) => {
				entries.forEach( ( entry ) => {
					if ( entry.intersectionRatio >= 0.1 ) {
						this.preloadVideoMetadata();
					}
				} );
			},
			{
				root: null,
				rootMargin: '0px',
				threshold: 0.1,
			},
		);

		this.metadataPreloadObserver.observe( this.video );
		this.player.one( 'dispose', () => this.cleanupMetadataPreloadObserver() );
	}

	/**
	 * Upgrade preload mode to metadata and start loading video metadata.
	 */
	preloadVideoMetadata() {
		if ( ! this.deferMetadataPreloadUntilInView ) {
			return;
		}

		this.cancelDeferredMetadataPreload();

		// The `play` event fires after `play()` returns, so check the state too.
		if ( this.isPlaybackRequested() ) {
			return;
		}

		this.player.preload( 'metadata' );
		this.video.setAttribute( 'preload', 'metadata' );
		this.player.load();
	}

	/**
	 * Stop waiting for the player to scroll into view.
	 */
	cancelDeferredMetadataPreload() {
		this.deferMetadataPreloadUntilInView = false;
		this.cleanupMetadataPreloadObserver();
	}

	/**
	 * Whether playback was requested, even if no media has arrived yet.
	 *
	 * Calling `load()` in that state resets the media element, which cancels the
	 * playback and leaves the video paused at 0 seconds.
	 *
	 * @return {boolean} True when `load()` would cancel playback.
	 */
	isPlaybackRequested() {
		return ! this.player.paused();
	}

	/**
	 * Disconnect the metadata preload observer when it is no longer needed.
	 */
	cleanupMetadataPreloadObserver() {
		if ( this.metadataPreloadObserver ) {
			this.metadataPreloadObserver.disconnect();
			this.metadataPreloadObserver = null;
		}
	}

	/**
	 * Setup aspect ratio based on context
	 */
	setupAspectRatio() {
		const isInModal = this.video.closest( '.godam-modal' ) !== null;

		if ( isInModal ) {
			const aspectRatio = window.innerWidth < 420 ? '9:16' : '16:9';
			// Check if aspect ratio is valid x:y format
			if ( ! /^\d+:\d+$/.test( aspectRatio ) ) {
				// eslint-disable-next-line no-console
				console.warn( `Invalid aspect ratio format: "${ aspectRatio }". Falling back to "16:9".` );
			} else {
				this.player.aspectRatio( aspectRatio );
			}
		}
	}

	/**
	 * Detect and set aspect ratio from video metadata
	 */
	detectAndSetAspectRatio() {
		const videoElement = this.player.el().querySelector( 'video' );
		if ( ! videoElement ) {
			return;
		}

		const setAspectRatioFromDimensions = () => {
			const width = videoElement.videoWidth;
			const height = videoElement.videoHeight;

			if ( width && height ) {
				const calculatedAspectRatio = `${ width }:${ height }`;
				this.player.aspectRatio( calculatedAspectRatio );
			}
		};

		// Try to get dimensions immediately if already loaded
		if ( videoElement.videoWidth && videoElement.videoHeight ) {
			setAspectRatioFromDimensions();
		} else {
			// Wait for metadata to load
			videoElement.addEventListener( 'loadedmetadata', setAspectRatioFromDimensions, { once: true } );
		}
	}

	/**
	 * Setup player ready callback
	 */
	setupPlayerReady() {
		this.player.ready( () => {
			this.handleAspectRatioSetup();
			this.initializeManagers();
			this.setupCaptionsButton();
			this.player.jobId = this.video.dataset.job_id;
			this.initializeChapters();
			this.setupQualitySelector();
			this.initializeTranscript();
			this.setupDefaultSubtitle();

			// Now that managers are initialized, we can safely access them
			this.setupEventListeners();
			new MenuButtonHoverManager( this.player );
			this.setupVisibilityHandling();

			// Emit custom event for external developers
			const playerReadyEvent = new CustomEvent( 'godamPlayerReady', {
				detail: {
					attachmentId: this.video.dataset.id,
					videoElement: this.video,
					player: this.player,
				},
			} );
			document.dispatchEvent( playerReadyEvent );
		} );
	}

	/**
	 * Pause or mute the player when it leaves the visitor's view, per the
	 * out-of-view settings rendered as `data-out-of-view` and
	 * `data-out-of-view-tab-hidden` (see visibilityManager.js).
	 */
	setupVisibilityHandling() {
		const visibilityManager = getVisibilityManager();
		const entry = visibilityManager.register( this.player, {
			mode: resolveOutOfViewMode( this.video ),
			pauseOnTabHidden: resolvePauseOnTabHidden( this.video ),
			isPreview: () => !! this.hoverManager?.isPreviewActive?.(),
		} );

		if ( entry ) {
			this.player.one( 'dispose', () => visibilityManager.unregister( this.player ) );
		}
	}

	/**
	 * Handle aspect ratio setup for non-modal players
	 */
	handleAspectRatioSetup() {
		const isInModal = this.video.closest( '.godam-modal' ) !== null;

		if ( ! isInModal ) {
			const currentAspectRatio = this.configManager.videoSetupOptions?.aspectRatio || '16:9';

			// Handle responsive aspect ratio - detect from video dimensions
			if ( currentAspectRatio === 'responsive' ) {
				this.detectAndSetAspectRatio();
			} else if ( /^\d+:\d+$/.test( currentAspectRatio ) ) {
				// Valid x:y format
				this.player.aspectRatio( currentAspectRatio );
			} else {
				// Invalid format - fall back to 16:9
				// eslint-disable-next-line no-console
				console.warn( `Invalid aspect ratio format: "${ currentAspectRatio }". Falling back to "16:9".` );
				this.player.aspectRatio( '16:9' );
			}
		}
	}

	/**
	 * Initialize all managers
	 */
	initializeManagers() {
		// Initialize controls manager
		this.controlsManager = new ControlsManager( this.player, this.video, this.configManager );

		// Initialize preview manager
		this.previewManager = new PreviewManager( this.player, this.video, this.configManager );

		// Initialize layers manager
		this.layersManager = new LayersManager(
			this.player,
			this.video,
			this.configManager,
			this.isDisplayingLayers,
			this.currentPlayerVideoInstanceId,
		);

		// Initialize events manager
		this.eventsManager = new EventsManager( this.player, this.video, this.configManager );

		// Initialize chapters manager
		this.chaptersManager = new ChaptersManager( this.player, this.video );

		// Initialize hover and share managers (existing)
		this.hoverManager = new HoverManager( this.player, this.video );
		this.shareManager = new ShareManager( this.player, this.video, this.configManager.videoSetupOptions );

		// Set up cross-manager communication
		this.setupManagerCommunication();

		// Attach managers to player for external access
		this.player.hoverManager = this.hoverManager;
		this.player.shareManager = this.shareManager;
	}

	/**
	 * Setup communication between managers
	 */
	setupManagerCommunication() {
		// Set up event callbacks
		this.eventsManager.setEventCallbacks( {
			onPlayerConfigurationSetup: () => this.controlsManager.setupPlayerConfiguration(),
			onTimeUpdate: ( currentTime ) => this.handleTimeUpdate( currentTime ),
			onFullscreenChange: () => this.layersManager.handleFullscreenChange(),
			onVideoResize: () => this.layersManager.handleVideoResize(),
			onPlay: () => this.layersManager.handlePlay(),
			onControlsMove: () => this.controlsManager.moveVideoControls(),
			onControlsReset: () => this.controlsManager.resetVideoControls(),
		} );

		const previewWatcher = this.previewManager.getPreviewWatcher();

		// Suppress layers while an uncommitted hover preview ("Start Preview",
		// or the muted preview of a `preview="true"` video) is playing – the
		// preview is meant to show playback, not layers.
		this.layersManager.setSuppressionCheck(
			() => this.hoverManager?.isPreviewActive() === true || previewWatcher?.value === true,
		);

		// A `preview="true"` video mounts its layers when real playback starts.
		if ( previewWatcher ) {
			this.previewManager.setPreviewStateChangeCallback(
				( isPreviewing ) => this.layersManager.handlePreviewStateChange( isPreviewing ),
			);
			// Playback started without clicking the video (the big play button,
			// the keyboard, GoDAMAPI) never ends a preview, but is real playback too.
			this.player.on( 'play', () => {
				if ( previewWatcher.value !== true ) {
					this.layersManager.handlePreviewStateChange( false );
				}
			} );
		}
	}

	/**
	 * Setup captions button styling
	 */
	setupCaptionsButton() {
		this.controlsManager.setupCaptionsButton();
	}

	/**
	 * Initialize chapters
	 */
	initializeChapters() {
		this.chaptersManager.initialize();
	}

	/**
	 * Initialize AI-generated transcript loading.
	 * Fetches transcript from GoDAM API and adds it as a text track.
	 */
	initializeTranscript() {
		this.transcriptManager = new TranscriptManager(
			this.player,
			this.video,
			this.configManager,
		);

		// Load transcript asynchronously (non-blocking)
		this.transcriptManager.initialize().catch( ( error ) => {
			// eslint-disable-next-line no-console
			console.debug( 'Failed to initialize transcript:', error );
		} );

		// Attach to player for external access
		this.player.transcriptManager = this.transcriptManager;

		// Initialize the on-video transcript panel (toggle button + side panel).
		// Reads its own config (`showTranscription`, `showShareBtn`) and resolves
		// the transcript independently, so it works regardless of subtitle state.
		this.transcriptPanelManager = new TranscriptPanelManager(
			this.player,
			this.video,
			this.configManager.videoSetupOptions,
		);
		this.player.transcriptPanelManager = this.transcriptPanelManager;
	}

	/**
	 * When "Show caption" is enabled, turn on the first available
	 * subtitle/caption track by default. Re-checks as tracks are added (the
	 * AI transcript track loads asynchronously) and never overrides a track
	 * the viewer has already enabled.
	 */
	setupDefaultSubtitle() {
		if ( ! this.configManager.videoSetupOptions?.showCaption ) {
			return;
		}

		const textTracks = this.player.textTracks();
		if ( ! textTracks ) {
			return;
		}

		// Auto-enable at most once. After the first track is turned on (or one is
		// already showing), a viewer who turns captions back off must be respected
		// even when a late-loading track (the async AI transcript) fires `addtrack`.
		let hasAutoEnabled = false;
		const enableFirstSubtitle = () => {
			if ( hasAutoEnabled ) {
				return;
			}
			const subtitleTracks = [];
			for ( let i = 0; i < textTracks.length; i++ ) {
				const track = textTracks[ i ];
				if ( track.kind === 'subtitles' || track.kind === 'captions' ) {
					// A subtitle track is already active — respect the viewer's choice.
					if ( track.mode === 'showing' ) {
						hasAutoEnabled = true;
						return;
					}
					subtitleTracks.push( track );
				}
			}
			if ( subtitleTracks.length > 0 ) {
				subtitleTracks[ 0 ].mode = 'showing';
				hasAutoEnabled = true;
			}
		};

		enableFirstSubtitle();
		textTracks.addEventListener( 'addtrack', enableFirstSubtitle );
		// Avoid leaking the listener on SPA / infinite-scroll teardowns.
		this.player.one( 'dispose', () => textTracks.removeEventListener( 'addtrack', enableFirstSubtitle ) );
	}

	/**
	 * Setup event listeners
	 * Handles async layer setup for FontAwesome loading
	 */
	setupEventListeners() {
		this.eventsManager?.setupEventListeners();

		// Setup layers asynchronously (loads FontAwesome if needed)
		this.layersManager?.setupLayers().catch( ( error ) => {
			// eslint-disable-next-line no-console
			console.error( 'Failed to setup layers:', error );
		} );
	}

	/**
	 * Handle time update events (coordinating between managers)
	 *
	 * @param {number} currentTime - Current video time in seconds
	 */
	handleTimeUpdate( currentTime ) {
		// Every mounted layer: core, add-on (WooCommerce, etc.) and GoDAMAPI layers.
		this.layersManager.handleTimeUpdate( currentTime );
	}

	/**
	 * If quality selector button is not present, render it.
	 */
	renderQualitySelectorButton() {
		if ( this.player.qualityLevels && this.player.qualityLevels().length > 0 ) {
			// Avoid adding the button multiple times.
			if ( typeof this.player.hlsQualitySelector === 'function' ) {
				this.player.hlsQualitySelector();
			} else if ( typeof this.player.qualityMenuButton === 'function' ) {
				this.player.qualityMenuButton();
			}

			// Refresh control bar.
			this.player.controlBar.show();
			if ( this.player.qualityLevels ) {
				this.player.qualityLevels().trigger( 'change' );
			}
		}
	}

	/**
	 * Setup quality selector button in control bar.
	 */
	setupQualitySelector() {
		if ( this.deferMetadataPreloadUntilInView ) {
			this.player.one( 'loadedmetadata', () => this.renderQualitySelectorButton() );
			if ( ! this.hasQualitySelectorButton() ) {
				this.eventsManager.onQualityLevelsAvailable( () => this.renderQualitySelectorButton() );
			}
			return;
		}

		// Force load. Required, unless playback is already fetching the media.
		if ( this.player.readyState() === 0 && ! this.isPlaybackRequested() ) {
			this.player.load();
		}

		// Try to render immediately.
		this.renderQualitySelectorButton();

		/**
		 * Check if quality button is already present.
		 * If not, wait for quality levels to be available and then render it.
		 */
		if ( ! this.hasQualitySelectorButton() ) {
			this.eventsManager.onQualityLevelsAvailable( () => this.renderQualitySelectorButton() );
		}
	}

	/**
	 * Check if quality button has been created
	 */
	hasQualitySelectorButton() {
		return !! ( this.player.controlBar.getChild( 'QualityMenuButton' ) || this.player.controlBar.getChild( 'SettingsButton' ) );
	}
}
