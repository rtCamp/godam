/**
 * External dependencies
 */
import { useDispatch, useSelector } from 'react-redux';
import { store as layersStore, getLayerVariation, isVariationAvailable } from '@godam/layers';

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { useSelect } from '@wordpress/data';

/**
 * Internal dependencies
 */
import { updateLayerField } from '../../../../pages/video-editor/redux/slice/videoSlice';
import ColorPickerButton from '../../../../pages/video-editor/components/shared/color-picker/ColorPickerButton.jsx';
import LayersHeader from '../../../../pages/video-editor/components/layers/LayersHeader.js';
import { VeSection, VeToggle, VeColorList, VeSelect } from '../../../../pages/video-editor/components/controls';
import FormProviderPanel from '../../../../pages/video-editor/components/forms/FormProviderPanel';

/**
 * Component to render and manage a form layer within the video editor. The
 * form plugin's part of the panel comes from the layer's form provider (a Form
 * layer variation): its own `edit` panel, or the shared `FormProviderPanel`.
 *
 * @param {Object}   param0          - Props passed to the FormLayer component.
 * @param {string}   param0.layerID  - Unique identifier for the form layer.
 * @param {Function} param0.goBack   - Callback function to navigate back to the previous view.
 * @param {number}   param0.duration - Total duration of the video (in seconds or milliseconds).
 *
 * @return {JSX.Element} The rendered FormLayer component.
 */
const FormLayer = ( { layerID, goBack, duration } ) => {
	const dispatch = useDispatch();
	const layer = useSelector( ( state ) => state.videoReducer.layers.find( ( _layer ) => _layer.id === layerID ) );

	const formType = useSelect( ( select ) => select( layersStore ).getLayerType( 'form' ), [] );
	const provider = getLayerVariation( formType, layer );
	const ProviderPanel = provider?.edit;
	// Only a known provider whose plugin is inactive locks the shared settings.
	// A layer whose stored form plugin is unknown stays editable so it can be repaired.
	const isLocked = Boolean( provider ) && ! isVariationAvailable( provider );

	if ( ! layer ) {
		return null;
	}

	/**
	 * Switch the layer to a supported form provider. The stored value is kept
	 * until the user picks one here.
	 *
	 * @param {string} name The chosen provider's name.
	 */
	const chooseProvider = ( name ) => {
		const variation = ( formType?.variations || [] ).find( ( item ) => item.name === name );
		if ( ! variation ) {
			return;
		}
		// Always write form_type, so a variation registered with its own
		// attributes still matches its provider afterwards.
		Object.entries( { form_type: variation.name, ...variation.attributes } ).forEach( ( [ field, value ] ) =>
			dispatch( updateLayerField( { id: layer.id, field, value } ) ),
		);
	};

	return (
		<>
			<LayersHeader layer={ layer } goBack={ goBack } duration={ duration } />

			<div className="godam-ve-config">
				{ provider && ProviderPanel && <ProviderPanel layerID={ layer.id } /> }
				{ provider && ! ProviderPanel && <FormProviderPanel layerID={ layer.id } provider={ provider } /> }
				{ ! provider && (
					<VeSection title={ __( 'Form', 'godam' ) }>
						<Notice status="warning" isDismissible={ false }>
							{ layer.form_type
								? sprintf(
									/* translators: %s is a form plugin name stored on the layer, e.g. "acme-forms". */
									__( 'The form plugin stored on this layer ("%s") is not available. Choose a supported form plugin below, or activate the add-on that provides it.', 'godam' ),
									layer.form_type,
								)
								: __( 'This layer has no form plugin set. Choose a supported form plugin below.', 'godam' ) }
						</Notice>
						<div data-test-id="godam-form-control-provider">
							<VeSelect
								label={ __( 'Form plugin', 'godam' ) }
								value=""
								options={ [
									{ label: __( 'Select a form plugin', 'godam' ), value: '', disabled: true },
									...( formType?.variations || [] ).map( ( variation ) => ( {
										label: variation.title,
										value: variation.name,
										disabled: ! isVariationAvailable( variation ),
									} ) ),
								] }
								onChange={ chooseProvider }
							/>
						</div>
					</VeSection>
				) }

				<VeSection title={ __( 'Behaviour', 'godam' ) }>
					<div data-test-id="godam-form-control-allow-skip">
						<VeToggle
							label={ __( 'Allow user to skip', 'godam' ) }
							checked={ layer.allow_skip }
							onChange={ ( value ) =>
								dispatch( updateLayerField( { id: layer.id, field: 'allow_skip', value } ) )
							}
							help={ __( 'If enabled, the user will be able to skip the form submission.', 'godam' ) }
							disabled={ isLocked }
						/>
					</div>
				</VeSection>

				<VeSection title={ __( 'Background Colour', 'godam' ) }>
					<VeColorList>
						<ColorPickerButton
							className="godam-ve-color-row"
							value={ layer?.bg_color ?? '#FFFFFFB3' }
							label={ __( 'Background', 'godam' ) }
							enableAlpha={ true }
							onChange={ ( value ) => dispatch( updateLayerField( { id: layer.id, field: 'bg_color', value } ) ) }
							disabled={ isLocked }
						/>
					</VeColorList>
				</VeSection>
			</div>
		</>
	);
};

export default FormLayer;
