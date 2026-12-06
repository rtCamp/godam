/**
 * External dependencies
 */
import { useSelector, useDispatch } from 'react-redux';

/**
 * WordPress dependencies
 */
import { useState, useEffect } from '@wordpress/element';
import {
	ToggleControl,
	Notice,
	Panel,
	PanelBody,
	Button,
	Spinner,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { scrollToTop } from '../../../utils/index.js';
import { useSaveMediaSettingsMutation } from '../../../redux/api/media-settings.js';
import { updateMediaSetting, resetChangeFlag } from '../../../redux/slice/media-settings.js';
import ContactSupportLink from '../../../../shared/ContactSupportLink';
import AiAgentsSettings from './AiAgentsSettings.jsx';

const GeneralSettings = () => {
	const dispatch = useDispatch();

	// Selectors to get media settings and change flag
	const { mediaSettings, isChanged } = useSelector( ( state ) => ( {
		mediaSettings: state.mediaSettings,
		isChanged: state.mediaSettings.isChanged,
	} ) );

	const [ saveMediaSettings, { isLoading: saveMediaSettingsLoading } ] = useSaveMediaSettingsMutation();
	const [ notice, setNotice ] = useState( { message: '', status: 'success', isVisible: false } );

	// The "folder organization" toggle is GoDAM's media-library integration kill-switch.
	// When set from code (constant/filter) the toggle is locked and the effective value
	// comes from the server; otherwise it reflects the saved setting.
	const mediaLibraryUICodeManaged = window?.godamSettings?.mediaLibraryUICodeManaged || false;
	const mediaLibraryUIEffective = window?.godamSettings?.mediaLibraryUIEffective ?? true;
	const folderOrgEnabled = mediaLibraryUICodeManaged
		? mediaLibraryUIEffective
		: mediaSettings?.general?.enable_folder_organization;

	// Function to show a notice message
	const showNotice = ( message, status = 'success' ) => {
		setNotice( { message, status, isVisible: true } );
		if ( window.scrollY > 0 ) {
			scrollToTop();
		}
	};

	// Function to handle setting change
	const handleSettingChange = ( key, value ) => {
		dispatch( updateMediaSetting( { category: 'general', key, value } ) );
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
			) }

			{ /* Saves on its own, so it sits above the card that the Save button below belongs to. */ }
			<AiAgentsSettings />

			<Panel header={ __( 'General Settings', 'godam' ) } className="godam-panel godam-margin-bottom">
				<PanelBody opened>
					<ToggleControl
						__nextHasNoMarginBottom
						className="godam-margin-bottom"
						label={ __( 'Enable folder organization in media library.', 'godam' ) }
						help={
							mediaLibraryUICodeManaged
								? __( 'This setting is managed by your site administrator and can’t be changed here.', 'godam' )
								: __( 'Keep this option enabled to organize media into folders within the media library. Disabling it will remove folder organization.', 'godam' )
						}
						checked={ folderOrgEnabled }
						disabled={ mediaLibraryUICodeManaged }
						onChange={ ( value ) => handleSettingChange( 'enable_folder_organization', value ) }
						data-test-id="godam-settings-general-control-folder-org"
					/>

					<ToggleControl
						__nextHasNoMarginBottom
						className="godam-margin-bottom"
						label={ __( 'Enable GTM Tracking', 'godam' ) }
						help={ __( 'Enable Google Tag Manager video tracking for analytics and conversion tracking.', 'godam' ) }
						checked={ mediaSettings?.general?.enable_gtm_tracking }
						onChange={ ( value ) => handleSettingChange( 'enable_gtm_tracking', value ) }
						data-test-id="godam-settings-general-control-gtm"
					/>

					<ToggleControl
						__nextHasNoMarginBottom
						className="godam-margin-bottom"
						label={ __( 'Track visitors', 'godam' ) }
						help={ __( 'Count views of GoDAM videos and images, and clicks on their layers, in GoDAM analytics. Turn it off and GoDAM stores nothing in visitors\' browsers and sends no view or click events to GoDAM analytics, for every visitor; GoDAM analytics then shows no new data for this site. The Google Tag Manager option is separate. If you use a page cache, purge it after changing this. With a consent banner that supports the WP Consent API, you can leave this on: GoDAM waits for each visitor\'s statistics consent. A developer can also set this with the godam_visitor_tracking_enabled filter, which overrides this switch.', 'godam' ) }
						checked={ mediaSettings?.general?.enable_visitor_tracking ?? true }
						onChange={ ( value ) => handleSettingChange( 'enable_visitor_tracking', value ) }
						data-test-id="godam-settings-general-control-visitor-tracking"
					/>

				</PanelBody>
			</Panel>

			<div className="godam-settings__save-row">
				<Button
					variant="primary"
					onClick={ handleSaveSettings }
					icon={ saveMediaSettingsLoading && <Spinner /> }
					isBusy={ saveMediaSettingsLoading }
					disabled={ saveMediaSettingsLoading || ! isChanged }
					data-test-id="godam-settings-general-button-save"
				>
					{ saveMediaSettingsLoading ? __( 'Saving…', 'godam' ) : __( 'Save', 'godam' ) }
				</Button>
			</div>

		</>
	);
};

export default GeneralSettings;
