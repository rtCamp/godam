/**
 * External dependencies
 */
import axios from 'axios';

/**
 * WordPress dependencies
 */
import { Button, Panel, PanelBody, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';

/**
 * Internal dependencies
 */
import ProgressBar from '../ProgressBar.jsx';

const apiBase = () => `${ window.godamRestRoute?.url }godam/v1/media-backfill`;
const headers = () => ( {
	'Content-Type': 'application/json',
	'X-WP-Nonce': window.godamRestRoute?.nonce,
} );
const isAdmin = () => !! window.godamRestRoute?.isAdmin;

const POLL_INTERVAL_MS = 4000;

const MediaUsageSyncTab = () => {
	const [ status, setStatus ] = useState( 'idle' ); // idle | running | stopped | completed
	const [ processed, setProcessed ] = useState( 0 );
	const [ total, setTotal ] = useState( 0 );
	// Running, but nothing is queued in Action Scheduler, so it would never move
	// on. Start re-queues the batch through the backend's self-heal.
	const [ stalled, setStalled ] = useState( false );
	const [ starting, setStarting ] = useState( false );
	const [ stopping, setStopping ] = useState( false );
	const [ notice, setNotice ] = useState( { message: '', type: 'info', visible: false } );

	const pollRef = useRef( null );

	const applyStatusData = ( data ) => {
		setStatus( data.status );
		setProcessed( data.processed );
		setTotal( data.total );
		setStalled( !! data.stalled );
	};

	const fetchStatus = async () => {
		try {
			const res = await axios.get( `${ apiBase() }/status`, { headers: headers() } );
			applyStatusData( res.data );
			return res.data;
		} catch {
			return null;
		}
	};

	const stopPolling = () => {
		if ( pollRef.current ) {
			clearInterval( pollRef.current );
			pollRef.current = null;
		}
	};

	const startPolling = () => {
		if ( pollRef.current ) {
			return;
		}
		pollRef.current = setInterval( async () => {
			const data = await fetchStatus();
			if ( data && ( data.status !== 'running' || data.stalled ) ) {
				stopPolling();
				if ( data.status === 'completed' ) {
					setNotice( {
						message: __( 'Media usage sync completed successfully.', 'godam' ),
						type: 'success',
						visible: true,
					} );
				}
			}
		}, POLL_INTERVAL_MS );
	};

	// On mount, check whether a backfill is already in progress.
	useEffect( () => {
		fetchStatus().then( ( data ) => {
			if ( data?.status === 'running' && ! data.stalled ) {
				startPolling();
			}
		} );
		return () => stopPolling();
	// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const handleStart = async () => {
		setStarting( true );
		setNotice( { ...notice, visible: false } );

		try {
			const res = await axios.post( `${ apiBase() }/start`, {}, { headers: headers() } );
			applyStatusData( res.data );

			if ( res.data.status === 'running' && ! res.data.stalled ) {
				startPolling();
			} else if ( res.data.status === 'completed' ) {
				setNotice( {
					message: __( 'All posts are already synced — nothing to do.', 'godam' ),
					type: 'success',
					visible: true,
				} );
			}
		} catch ( err ) {
			setNotice( {
				message: err.response?.data?.message ||
					__( 'Failed to start the sync. Please try again.', 'godam' ),
				type: 'error',
				visible: true,
			} );
		} finally {
			setStarting( false );
		}
	};

	const handleStop = async () => {
		setStopping( true );

		try {
			const res = await axios.post( `${ apiBase() }/stop`, {}, { headers: headers() } );
			applyStatusData( res.data );
			stopPolling();
			setNotice( {
				message: sprintf(
					// translators: 1: posts synced so far, 2: total posts to sync.
					__( 'Sync stopped. %1$d of %2$d posts were synced. You can resume at any time.', 'godam' ),
					res.data.processed,
					res.data.total,
				),
				type: 'info',
				visible: true,
			} );
		} catch ( err ) {
			setNotice( {
				message: err.response?.data?.message ||
					__( 'Failed to stop the sync. Please try again.', 'godam' ),
				type: 'error',
				visible: true,
			} );
		} finally {
			setStopping( false );
		}
	};

	const isActivelyRunning = status === 'running' && ! stalled;

	const primaryButtonLabel = () => {
		if ( stalled ) {
			return __( 'Resume Sync', 'godam' );
		}
		if ( status === 'running' ) {
			return __( 'Syncing…', 'godam' );
		}
		if ( status === 'stopped' ) {
			return __( 'Resume Sync', 'godam' );
		}
		if ( status === 'completed' ) {
			return __( 'Sync Completed', 'godam' );
		}
		return __( 'Start Sync', 'godam' );
	};

	const showProgress = status === 'running' || status === 'stopped' || ( status === 'completed' && total > 0 );

	const progressLabel = () => {
		if ( stalled ) {
			return sprintf(
				// translators: 1: posts synced so far, 2: total posts to sync.
				__( '%1$d of %2$d posts synced. The sync is not making progress — resume it to continue.', 'godam' ),
				processed,
				total,
			);
		}
		if ( status === 'running' ) {
			return sprintf(
				// translators: 1: posts synced so far, 2: total posts to sync.
				__( '%1$d of %2$d posts synced…', 'godam' ),
				processed,
				total,
			);
		}
		if ( status === 'stopped' ) {
			return sprintf(
				// translators: 1: posts synced so far, 2: total posts to sync.
				__( '%1$d of %2$d posts synced (stopped).', 'godam' ),
				processed,
				total,
			);
		}
		return sprintf(
			// translators: %d: total number of posts synced.
			__( '%d posts synced.', 'godam' ),
			total,
		);
	};

	return (
		<>
			<div className="status-notices-container">
				{ notice.visible && (
					<Notice
						status={ notice.type }
						className="my-2"
						onRemove={ () => setNotice( { ...notice, visible: false } ) }
					>
						{ notice.message }
					</Notice>
				) }
			</div>

			<Panel header={ __( 'Media Usage Sync', 'godam' ) } className="godam-panel">
				<PanelBody opened>
					<p>
						{ __(
							'Scans all existing posts and pages to record which media files are used where. GoDAM starts this scan automatically in the background — use this page to monitor progress or trigger it manually if needed.',
							'godam',
						) }
					</p>
					<p>
						<strong>{ __( 'This sync is completely non-destructive.', 'godam' ) }</strong>
						{ ' ' }
						{ __( 'It will not alter, move, or delete any of your existing media files.', 'godam' ) }
					</p>
					<p>
						<i>
							{ __(
								'Processing runs in small background batches so your site stays fully responsive throughout.',
								'godam',
							) }
						</i>
					</p>

					{ showProgress && (
						<div className="my-5">
							<p className="text-gray-600">{ progressLabel() }</p>
							<ProgressBar done={ processed } total={ total } />
						</div>
					) }

					{ ! isAdmin() && (
						<Notice status="warning" isDismissible={ false }>
							{ __( 'Only administrators can start or stop the media usage sync.', 'godam' ) }
						</Notice>
					) }

					<div className="flex gap-2 mt-4">
						<Button
							variant="primary"
							className="godam-button"
							onClick={ handleStart }
							disabled={ ! isAdmin() || starting || stopping || isActivelyRunning || status === 'completed' }
						>
							{ primaryButtonLabel() }
						</Button>

						{ status === 'running' && (
							<Button
								variant="secondary"
								className="godam-button"
								onClick={ handleStop }
								disabled={ ! isAdmin() || stopping }
								style={ { backgroundColor: '#dc3545', color: 'white' } }
							>
								{ stopping
									? __( 'Stopping…', 'godam' )
									: __( 'Stop Sync', 'godam' )
								}
							</Button>
						) }
					</div>
				</PanelBody>
			</Panel>
		</>
	);
};

export default MediaUsageSyncTab;
