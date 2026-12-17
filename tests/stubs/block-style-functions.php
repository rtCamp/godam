<?php
/**
 * WordPress block style function stubs for isolated PHPUnit tests.
 *
 * @package GoDAM
 */

if ( ! function_exists( 'register_block_type' ) ) {

	/**
	 * Ignore block metadata in this focused style registration test.
	 *
	 * @param string $path Block path.
	 * @return void
	 */
	function register_block_type( $path ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WordPress stub.
	}
}

if ( ! function_exists( 'wp_enqueue_block_style' ) ) {

	/**
	 * Record the wrapper's state when WordPress registers the block style.
	 *
	 * @param string $block_name Block name.
	 * @param array  $args       Style registration arguments.
	 * @return void
	 */
	function wp_enqueue_block_style( $block_name, $args ) {
		$GLOBALS['rtgodam_block_style_call'] = array(
			'block'              => $block_name,
			'args'               => $args,
			'wrapper_registered' => isset( $GLOBALS['rtgodam_styles']['registered']['godam-player-wrapper-style'] ),
			'player_registered'  => isset( $GLOBALS['rtgodam_styles']['registered']['godam-player-style'] ),
		);
	}
}

if ( ! function_exists( 'wp_style_is' ) ) {

	/**
	 * Check the style registry used by this isolated test.
	 *
	 * @param string $handle Style handle.
	 * @param string $status Registry status list.
	 * @return bool Whether the handle is registered.
	 */
	function wp_style_is( $handle, $status = 'enqueued' ) {
		return 'registered' === $status && isset( $GLOBALS['rtgodam_styles']['registered'][ $handle ] );
	}
}
