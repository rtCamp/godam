<?php
/**
 * Player wrapper registration order for the image block.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Blocks;

require_once dirname( __DIR__ ) . '/stubs/script-functions.php';
require_once dirname( __DIR__ ) . '/stubs/block-style-functions.php';
require_once dirname( __DIR__, 2 ) . '/inc/classes/shortcodes/class-godam-player.php';
require_once dirname( __DIR__, 2 ) . '/inc/classes/class-blocks.php';

/**
 * Tests for player style registration order.
 *
 * @covers \RTGODAM\Inc\Blocks::register_blocks
 * @covers \RTGODAM\Inc\Shortcodes\GoDAM_Player::register_player_wrapper_style
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PlayerBlockStyleRegistrationTest extends TestCase {

	/**
	 * The wrapper exists before the image block registers the player style.
	 *
	 * @return void
	 */
	public function test_wrapper_is_registered_before_image_block_style() {
		$fixture = sys_get_temp_dir() . '/godam-player-style-' . uniqid( '', true ) . '/';
		mkdir( $fixture . 'assets/build/css', 0777, true );
		file_put_contents( $fixture . 'assets/build/css/godam-player-wrapper.css', '' );
		define( 'RTGODAM_PATH', $fixture );
		define( 'RTGODAM_URL', 'https://example.test/godam/' );
		$GLOBALS['rtgodam_styles'] = array( 'registered' => array() );

		try {
			$blocks = ( new \ReflectionClass( Blocks::class ) )->newInstanceWithoutConstructor();
			$blocks->register_blocks();

			$call = $GLOBALS['rtgodam_block_style_call'];
			$this->assertSame( 'godam/image', $call['block'] );
			$this->assertTrue( $call['wrapper_registered'] );
			$this->assertFalse( $call['player_registered'] );
			$this->assertSame( array( 'godam-player-wrapper-style' ), $call['args']['deps'] );
			$this->assertSame(
				'godam-player-wrapper-style',
				array_key_first( $GLOBALS['rtgodam_styles']['registered'] )
			);
		} finally {
			unlink( $fixture . 'assets/build/css/godam-player-wrapper.css' );
			rmdir( $fixture . 'assets/build/css' );
			rmdir( $fixture . 'assets/build' );
			rmdir( $fixture . 'assets' );
			rmdir( $fixture );
		}
	}
}
