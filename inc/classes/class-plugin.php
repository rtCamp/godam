<?php
/**
 * Plugin manifest class.
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;
use RTGODAM\Inc\Pages;
use RTGODAM\Inc\Blocks;
use RTGODAM\Inc\Assets;
use RTGODAM\Inc\Deactivation;
use RTGODAM\Inc\Media_Tracker;
use RTGODAM\Inc\Visitor_Consent;
use RTGODAM\Inc\Map_Tracker;
use RTGODAM\Inc\Recorder_Upload_Nonce;
use RTGODAM\Inc\Rewrite;
use RTGODAM\Inc\BuddyPress;
use RTGODAM\Inc\Theme_Compat;
use RTGODAM\Inc\Video_Preview;
use RTGODAM\Inc\Video_Embed;
use RTGODAM\Inc\Video_Sitemap;
use RTGODAM\Inc\Video_Engagement;
use RTGODAM\Inc\Update;
use RTGODAM\Inc\Virtual_Media_Registrar;
use RTGODAM\Inc\Addons\Addon_Registry;
use RTGODAM\Inc\Layers\Layer_Type_Registry;
use RTGODAM\Inc\Layers\Core_Layer_Types;

use RTGODAM\Inc\Taxonomies\Media_Folders;

use RTGODAM\Inc\REST_API\Jetpack;
use RTGODAM\Inc\REST_API\GF;
use RTGODAM\Inc\REST_API\CF7;
use RTGODAM\Inc\REST_API\WPForms;
use RTGODAM\Inc\REST_API\Forminator_Forms;
use RTGODAM\INC\REST_API\SureForms;
use RTGODAM\Inc\REST_API\Fluent_Forms;
use RTGODAM\Inc\REST_API\Hubspot_Forms;
use RTGODAM\Inc\REST_API\Settings;
use RTGODAM\Inc\REST_API\Onboarding;
use RTGODAM\Inc\REST_API\Marketo_Integration;
use RTGODAM\Inc\REST_API\Hubspot_Integration;
use RTGODAM\Inc\REST_API\Meta_Rest_Fields;
use RTGODAM\Inc\REST_API\Media_Library;
use RTGODAM\Inc\REST_API\Video_Editor;
use RTGODAM\Inc\REST_API\Ads;
use RTGODAM\Inc\REST_API\Transcoding;
use RTGODAM\Inc\REST_API\Transcription;
use RTGODAM\Inc\REST_API\Analytics;
use RTGODAM\Inc\REST_API\Map_Events;
use RTGODAM\Inc\REST_API\Dashboard_Widget_Summary;
use RTGODAM\Inc\REST_API\Polls;
use RTGODAM\Inc\REST_API\Dynamic_Shortcode;
use RTGODAM\Inc\REST_API\Dynamic_Gallery;
use RTGODAM\Inc\REST_API\Engagement;
use RTGODAM\Inc\REST_API\Site;
use RTGODAM\Inc\REST_API\Video_Migration;
use RTGODAM\Inc\REST_API\Virtual_Media_Migration;
use RTGODAM\Inc\REST_API\Release_Post;
use RTGODAM\Inc\REST_API\Video_Sync;
use RTGODAM\Inc\REST_API\Addon_Toggle;
use RTGODAM\Inc\REST_API\Addon_Install;
use RTGODAM\Inc\Gravity_Forms;
use RTGODAM\Inc\REST_API\MetForm;


use RTGODAM\Inc\Shortcodes\GoDAM_Player;
use RTGODAM\Inc\Shortcodes\GoDAM_Video_Gallery;
use RTGODAM\Inc\Shortcodes\GoDAM_Audio;
use RTGODAM\Inc\Shortcodes\GoDAM_Document;
use RTGODAM\Inc\Shortcodes\GoDAM_Image;

use RTGODAM\Inc\Migrations\Runner as Migrations_Runner;
use RTGODAM\Inc\Cron_Jobs\Retranscode_Failed_Media;
use RTGODAM\Inc\Everest_Forms\Everest_Forms_Integration;
use RTGODAM\Inc\Video_Metadata;

use RTGODAM\Inc\Media_Library\Media_Folders_REST_API;
use RTGODAM\Inc\WPForms\WPForms_Integration;
use RTGODAM\Inc\Media_Library\Media_Edit_Enhancements;
use RTGODAM\Inc\Ninja_Forms\Ninja_Forms_Rest_Api;
use RTGODAM\Inc\Ninja_Forms\Ninja_Forms_Integration;
use RTGODAM\Inc\Metform\Metform_Integration;
use RTGODAM\Inc\Metform\Metform_Rest_Api;
use RTGODAM\Inc\Lifter_LMS\Lifter_LMS;
use RTGODAM\Inc\LearnDash\LearnDash;
use RTGODAM\Inc\Abilities\Abilities;

use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Params;
use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Video;
use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Video_Gallery;
use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Audio;
use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Document;
use RTGODAM\Inc\WPBakery_Elements\WPB_GoDAM_Image;

/**
 * Class Plugin.
 */
class Plugin {

	use Singleton;

	/**
	 * Construct method.
	 */
	protected function __construct() {

		// Register persistent migration hooks (includes admin_init trigger).
		Migrations_Runner::init();

		// Load plugin classes.
		Update::get_instance();
		Layer_Type_Registry::get_instance();
		Core_Layer_Types::get_instance();
		Assets::get_instance();
		Blocks::get_instance();
		Pages::get_instance();
		Dashboard_Widget::get_instance();
		Media_Library_Ajax::get_instance();
		Media_Tracker::get_instance();
		Media_Usage_Tracker::get_instance();
		Map_Tracker::get_instance();
		Visitor_Consent::get_instance();
		Media_Usage_Backfill::get_instance();
		Seo::get_instance();
		Video_Sitemap::get_instance();
		Rewrite::get_instance();
		Video_Preview::get_instance();
		Video_Embed::get_instance();
		Embed::get_instance();
		Virtual_Media_Registrar::get_instance();
		Addon_Registry::get_instance();

		// Load shortcodes.
		GoDAM_Player::get_instance();
		GoDAM_Video_Gallery::get_instance();
		GoDAM_Audio::get_instance();
		GoDAM_Document::get_instance();
		GoDAM_Image::get_instance();
		Video_Engagement::get_instance();

		Video_Editor_Form_Layer_Handler::get_instance()->init();
		Everest_Forms_Integration::get_instance()->init();

		// Marketo integration (settings fields + form-layer support).
		Marketo::get_instance();

		// HubSpot integration (settings fields + form-layer support).
		Hubspot::get_instance();

		$this->load_taxonomies();
		$this->load_plugin_configs();

		$this->load_rest_api();
		$this->init_gravity_forms();
		$this->load_sureforms();
		$this->load_fluentforms();

		WPForms_Integration::get_instance()->init();
		Ninja_Forms_Integration::get_instance()->init();

		// Fresh upload nonces for the Fluent Forms and Ninja Forms recorders on cached pages.
		Recorder_Upload_Nonce::get_instance();

		Metform_Integration::get_instance()->init();

		// Load cron jobs.
		Retranscode_Failed_Media::get_instance();

		// Load video metadata.
		Video_Metadata::get_instance();

		// Load LifterLMS integration.
		Lifter_LMS::get_instance();

		// Load LearnDash integration.
		LearnDash::get_instance();

		// Load BuddyPress integration.
		BuddyPress::get_instance();

		// Fit GoDAM's blocks into the active theme.
		Theme_Compat::get_instance();

		// Register abilities for the WordPress Abilities API (WordPress 6.9+).
		Abilities::get_instance();

		// Load Elementor widgets.
		$this->load_elementor_widgets();

		// Load WPBakery elements.
		$this->load_wpbakery_elements();

		$this->load_media_library();
	}

	/**
	 * Load Taxonomies.
	 */
	public function load_taxonomies() {
		Media_Folders::get_instance();
	}

	/**
	 * Load Plugin Configs.
	 */
	public function load_plugin_configs() {
	}

	/**
	 * Load REST API.
	 *
	 * @return void
	 */
	public function load_rest_api() {
		Jetpack::get_instance();
		GF::get_instance();
		CF7::get_instance();
		WPForms::get_instance();
		Forminator_Forms::get_instance();
		SureForms::get_instance();
		Fluent_Forms::get_instance();
		Ninja_Forms_Rest_Api::get_instance();
		Metform_Rest_Api::get_instance();
		Hubspot_Forms::get_instance();
		Settings::get_instance();
		Onboarding::get_instance();
		Marketo_Integration::get_instance();
		Hubspot_Integration::get_instance();
		Meta_Rest_Fields::get_instance();
		Media_Library::get_instance();
		Video_Editor::get_instance();
		Ads::get_instance();
		Transcoding::get_instance();
		Transcription::get_instance();
		Analytics::get_instance();
		Map_Events::get_instance();
		Dashboard_Widget_Summary::get_instance();
		Deactivation::get_instance();
		Polls::get_instance();
		Dynamic_Shortcode::get_instance();
		Dynamic_Gallery::get_instance();
		Engagement::get_instance();
		Site::get_instance();
		Video_Migration::get_instance();
		Virtual_Media_Migration::get_instance();
		Release_Post::get_instance();
		Video_Sync::get_instance();
		Addon_Toggle::get_instance();
		Addon_Install::get_instance();
	}

	/**
	 * Load all the classes related to the media library.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	private function load_media_library() {
		Media_Folders_REST_API::get_instance();
		Media_Edit_Enhancements::get_instance();
	}

	/**
	 * Registers the elementor widgets if required.
	 *
	 * @return void
	 */
	public function load_elementor_widgets() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'elementor/elementor.php' ) ) {
			return;
		}

		Elementor_Widgets::get_instance();
	}

	/**
	 * Registers the WPBakery elements if required.
	 *
	 * @return void
	 */
	public function load_wpbakery_elements() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'js_composer/js_composer.php' ) ) {
			return;
		}

		WPB_GoDAM_Params::get_instance();

		WPB_GoDAM_Video::get_instance();
		WPB_GoDAM_Video_Gallery::get_instance();
		WPB_GoDAM_Audio::get_instance();
		WPB_GoDAM_Document::get_instance();
		WPB_GoDAM_Image::get_instance();
	}

	/**
	 * Init Gravity Forms
	 */
	public function init_gravity_forms() {
		Gravity_Forms\Init::get_instance();
	}

	/**
	 * Initialize SureForms Extension class.
	 *
	 * @return void
	 */
	public function load_sureforms() {
		\RTGODAM\Inc\Sureforms\Init::get_instance();
	}

	/**
	 * Initialize FluentForms Extension class.
	 *
	 * @return void
	 */
	public function load_fluentforms() {
		\RTGODAM\Inc\FluentForms\Init::get_instance();
	}
}
