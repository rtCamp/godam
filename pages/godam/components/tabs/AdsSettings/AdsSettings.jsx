/**
 * External dependencies
 */
import { useSelector, useDispatch } from 'react-redux';

/**
 * WordPress dependencies
 */
import {
	Notice,
	ToggleControl,
	Panel,
	PanelBody,
	Button,
	TextareaControl,
	Spinner,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { scrollToTop } from '../../../utils/index.js';
import { useSaveMediaSettingsMutation } from '../../../redux/api/media-settings.js';
import { updateMediaSetting, resetChangeFlag } from '../../../redux/slice/media-settings.js';
import ContactSupportLink from '../../../../shared/ContactSupportLink';

const AdsSettings = () => {
	const dispatch = useDispatch();

	// Selectors to get media settings and change flag
	const { mediaSettings, isChanged } = useSelector( ( state ) => ( {
		mediaSettings: state.mediaSettings,
		isChanged: state.mediaSettings.isChanged,
	} ) );

	const [ saveMediaSettings, { isLoading: saveMediaSettingsLoading } ] = useSaveMediaSettingsMutation();
	const [ notice, setNotice ] = useState( { message: '', status: 'success', isVisible: false } );

	// Function to show a notice message
	const showNotice = ( message, status = 'success' ) => {
		setNotice( { message, status, isVisible: true } );
		if ( window.scrollY > 0 ) {
			scrollToTop();
		}
	};

	// Function to handle setting change
	const handleSettingChange = ( key, value ) => {
		dispatch( updateMediaSetting( { category: 'ads_settings', key, value } ) );
	};

	// Function to handle saving settings
	const handleSaveSettings = async () => {
		try {
			const response = await saveMediaSettings( { settings: mediaSettings } ).unwrap();

			if ( response?.status === 'success' ) {
				showNotice( __( 'Settings saved successfully.', 'godam' ) );
				dispatch( resetChangeFlag() );
			} else {
				showNotice( __( 'Failed to save settings.', 'godam' ), 'error' );
			}
		} catch ( error ) {
			showNotice( __( 'Failed to save settings.', 'godam' ), 'error' );
		}
	};

	// Add unsaved changes warning
	useEffect( () => {
		const handleBeforeUnload = ( event ) => {
			if ( isChanged ) {
				event.preventDefault();
				event.returnValue = __( 'You have unsaved changes. Are you sure you want to leave?', 'godam' );
			}
		};
		window.addEventListener( 'beforeunload', handleBeforeUnload );
		return () => window.removeEventListener( 'beforeunload', handleBeforeUnload );
	}, [ isChanged ] );

	return (
		<>
			{ notice.isVisible && (
				<div data-test-id="godam-settings-ads-notice" data-notice-status={ notice.status }>
					<Notice
						className="mb-4"
						status={ notice.status }
						onRemove={ () => setNotice( { ...notice, isVisible: false } ) }
					>
						{ notice.message }
						{ 'error' === notice.status && (
							<ContactSupportLink className="godam-support-link-inline" testId="godam-settings-link-contact-support" />
						) }
					</Notice>
				</div>
			) }

			<div>
				<Panel header={ __( 'Video Ads Settings', 'godam' ) } className="godam-panel">
					<PanelBody opened>
						<div data-test-id="godam-settings-ads-control-enable">
							<ToggleControl
								className="mb-4"
								label={ __( 'Enable Global Video Ads', 'godam' ) }
								help={ __( 'Enable or disable video ads on all videos across the site', 'godam' ) }
								checked={ mediaSettings?.ads_settings?.enable_global_video_ads }
								onChange={ ( value ) => handleSettingChange( 'enable_global_video_ads', value ) }
							/>
						</div>

						{
							mediaSettings?.ads_settings?.enable_global_video_ads &&
							<TextareaControl
								className="mb-4"
								data-test-id="godam-settings-ads-control-tag-url"
								label={ __( 'Ad Tag URL', 'godam' ) }
								help={
									<div>
										{ __( 'A VAST ad tag URL is used by a player to retrieve video and audio ads', 'godam' ) }{ ' ' }
										<a href="https://support.google.com/admanager/answer/177207?hl=en" target="_blank" rel="noreferrer noopener" className="text-blue-500 underline">{ __( 'Learn more.', 'godam' ) }</a>
									</div>
								}
								value={ mediaSettings?.ads_settings?.adTagUrl || '' }
								onChange={ ( value ) => handleSettingChange( 'adTagUrl', value ) }
							/>
						}
					</PanelBody>
				</Panel>

				<div className="godam-settings__save-row">
					<Button
						variant="primary"
						onClick={ handleSaveSettings }
						icon={ saveMediaSettingsLoading && <Spinner /> }
						isBusy={ saveMediaSettingsLoading }
						disabled={ saveMediaSettingsLoading || ! isChanged }
						data-test-id="godam-settings-ads-button-save"
					>
						{ saveMediaSettingsLoading ? __( 'Saving…', 'godam' ) : __( 'Save', 'godam' ) }
					</Button>
				</div>
			</div>
		</>
	);
};

export default AdsSettings;
