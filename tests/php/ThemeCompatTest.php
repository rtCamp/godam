<?php
/**
 * GoDAM's blocks take their spacing and card colours from the active theme.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Theme_Compat;

require_once dirname( __DIR__, 2 ) . '/inc/classes/class-theme-compat.php';

/**
 * Runs in separate processes: each test defines the theme functions it needs.
 *
 * @covers \RTGODAM\Inc\Theme_Compat
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ThemeCompatTest extends TestCase {

	/**
	 * Set the active theme and collect the inline styles added for it.
	 *
	 * @param string $template     Theme folder.
	 * @param bool   $block_theme  Whether it is a block theme.
	 * @param bool   $block_styles Whether it supports `wp-block-styles`.
	 *
	 * @return array<string, string> CSS by style handle.
	 */
	private function styles( string $template, bool $block_theme, bool $block_styles ): array {
		$GLOBALS['rtgodam_theme'] = array( $template, $block_theme, $block_styles );
		$GLOBALS['rtgodam_css']   = array();

		// phpcs:disable Squiz.PHP.Eval.Discouraged -- test-only stubs, isolated process.
		eval( 'function get_template() { return $GLOBALS["rtgodam_theme"][0]; }' );
		eval( 'function wp_is_block_theme() { return $GLOBALS["rtgodam_theme"][1]; }' );
		eval( 'function current_theme_supports( $feature ) { return "wp-block-styles" === $feature && $GLOBALS["rtgodam_theme"][2]; }' );
		eval( 'function wp_add_inline_style( $handle, $css ) { $GLOBALS["rtgodam_css"][ $handle ] = ( $GLOBALS["rtgodam_css"][ $handle ] ?? "" ) . $css; return true; }' );
		// phpcs:enable Squiz.PHP.Eval.Discouraged

		$compat = ( new \ReflectionClass( Theme_Compat::class ) )->newInstanceWithoutConstructor();
		$compat->add_block_spacing();
		$compat->add_bebuddy_card_colors();

		return $GLOBALS['rtgodam_css'];
	}

	public function test_a_classic_theme_with_block_styles_gets_spacing(): void {
		$styles = $this->styles( 'beehive', false, true );

		$this->assertSame(
			array( 'godam-video-style', 'godam-image-style', 'godam-audio-style', 'godam-pdf-style', 'godam-gallery-v2-style' ),
			array_keys( $styles )
		);
		$this->assertSame( '.wp-block-godam-image{margin-bottom:1em}', $styles['godam-image-style'] );
	}

	public function test_a_block_theme_keeps_its_own_spacing(): void {
		$this->assertSame( array(), $this->styles( 'ipsum', true, true ) );
	}

	public function test_a_theme_without_block_styles_gets_no_spacing(): void {
		$this->assertSame( array(), $this->styles( 'plain', false, false ) );
	}

	public function test_bebuddy_colours_the_cards(): void {
		$styles = $this->styles( 'bebuddy', false, false );

		$this->assertSame( array( 'godam-audio-style', 'godam-gallery-v2-style', 'godam-pdf-style' ), array_keys( $styles ) );
		$this->assertStringStartsWith( '.godam-audio-card{--godam-card-bg:var(--theme-card__background_color);', $styles['godam-audio-style'] );
		$this->assertStringEndsWith( ',.2)}', $styles['godam-audio-style'] );
	}
}
