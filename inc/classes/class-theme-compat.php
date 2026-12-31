<?php
/**
 * Styles that fit GoDAM's blocks into the active theme.
 *
 * @since n.e.x.t
 *
 * @package GoDAM
 */

namespace RTGODAM\Inc;

defined( 'ABSPATH' ) || exit;

use RTGODAM\Inc\Traits\Singleton;

/**
 * Class Theme_Compat
 *
 * The rules are added to the blocks' own stylesheets, so a page only gets those
 * of the blocks it shows.
 *
 * @since n.e.x.t
 */
class Theme_Compat {

	use Singleton;

	/**
	 * Construct method.
	 */
	protected function __construct() {
		// Priority 20: must run after Blocks::register_blocks() has registered the style handles.
		add_action( 'init', array( $this, 'add_block_spacing' ), 20 );
		add_action( 'init', array( $this, 'add_bebuddy_card_colors' ), 20 );
	}

	/**
	 * Add space below GoDAM's blocks in classic themes.
	 *
	 * WordPress gives its own blocks a bottom margin in themes that support
	 * `wp-block-styles`. GoDAM's blocks had none, so the next heading or paragraph
	 * could touch them. Block themes space their blocks themselves.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public function add_block_spacing() {
		if ( wp_is_block_theme() || ! current_theme_supports( 'wp-block-styles' ) ) {
			return;
		}

		foreach ( array( 'video', 'image', 'audio', 'pdf', 'gallery-v2' ) as $block ) {
			wp_add_inline_style( "godam-{$block}-style", ".wp-block-godam-{$block}{margin-bottom:1em}" );
		}
	}

	/**
	 * Give GoDAM's cards the colours of the BeBuddy theme.
	 *
	 * BeBuddy keeps its colours in custom properties and changes their values for
	 * dark mode, with no class or attribute to style by. The properties are set on
	 * the cards, not on `:root`, so they resolve to the values in use there.
	 *
	 * @since n.e.x.t
	 *
	 * @return void
	 */
	public function add_bebuddy_card_colors() {
		if ( 'bebuddy' !== get_template() ) {
			return;
		}

		$colors = '--godam-card-bg:var(--theme-card__background_color);'
			. '--godam-card-border:var(--theme-border__color);'
			. '--godam-card-text:var(--theme-text__color_heading);'
			. '--godam-card-muted:var(--theme-text__color_body);'
			. '--godam-card-soft:var(--theme-body__background_color);'
			. '--godam-card-track:rgba(var(--theme-text__color_base_rgb),.2)';

		wp_add_inline_style( 'godam-audio-style', ".godam-audio-card{{$colors}}" );
		wp_add_inline_style( 'godam-gallery-v2-style', ".godam-gallery-v2{{$colors}}" );
		wp_add_inline_style( 'godam-pdf-style', ".godam-pdf-card{{$colors}}" );
	}
}
