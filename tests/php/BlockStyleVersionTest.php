<?php
/**
 * GoDAM's block stylesheets carry a GoDAM version, so their URLs change when the
 * plugin or the built file changes.
 *
 * @package GoDAM
 */

namespace RTGODAM\Tests;

use PHPUnit\Framework\TestCase;
use RTGODAM\Inc\Blocks;

require_once dirname( __DIR__ ) . '/stubs/layer-registry.php';
require_once dirname( __DIR__, 2 ) . '/inc/classes/class-blocks.php';

/**
 * @covers \RTGODAM\Inc\Blocks::set_block_asset_version
 */
class BlockStyleVersionTest extends TestCase {

	/**
	 * Modified times of the fixture stylesheets, by path, to put back after a test.
	 *
	 * @var array
	 */
	private $modified_times = array();

	/**
	 * Hook the class up on a clean registry, with fresh style records.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['rtgodam_stub']   = array();
		$GLOBALS['rtgodam_styles'] = array(
			'registered' => array(),
			'enqueued'   => array(),
			'data'       => array(),
		);

		// The first get_instance() call hooks the class up too, so clear the hooks after it.
		$blocks                   = Blocks::get_instance();
		$GLOBALS['rtgodam_hooks'] = array();
		$blocks->setup_hooks();

		foreach ( glob( $this->fixture_dir() . '/*.css' ) as $stylesheet ) {
			$this->modified_times[ $stylesheet ] = filemtime( $stylesheet );
		}
	}

	/**
	 * Put the fixture's modified times back.
	 */
	protected function tearDown(): void {
		foreach ( $this->modified_times as $stylesheet => $modified ) {
			touch( $stylesheet, $modified );
		}
		$GLOBALS['rtgodam_hooks'] = array();
		parent::tearDown();
	}

	/**
	 * The fixture block's folder.
	 *
	 * @return string
	 */
	private function fixture_dir(): string {
		return RTGODAM_PATH . 'tests/fixtures/blocks/versioned';
	}

	/**
	 * Set the modified time of every fixture stylesheet.
	 *
	 * @param int $modified Timestamp.
	 */
	private function touch_fixture( int $modified ): void {
		foreach ( array_keys( $this->modified_times ) as $stylesheet ) {
			touch( $stylesheet, $modified );
		}
	}

	/**
	 * Read a block.json the way register_block_type() does, with its real path in `file`.
	 *
	 * @param string $file Path of the block.json.
	 *
	 * @return array
	 */
	private function read_metadata( string $file ): array {
		$metadata         = wp_json_file_decode( $file, array( 'associative' => true ) );
		$metadata['file'] = wp_normalize_path( realpath( $file ) );
		return $metadata;
	}

	/**
	 * Register a block's `file:` stylesheets with the version core gives them:
	 * the filtered metadata's `version`, or false, which prints the WordPress version.
	 *
	 * @param array $metadata Block metadata.
	 *
	 * @return array Versions, keyed by `<block name>:<field>:<index>`.
	 */
	private function register_styles( array $metadata ): array {
		$metadata = apply_filters( 'block_type_metadata', $metadata );
		$versions = array();

		foreach ( array( 'editorStyle', 'style', 'viewStyle' ) as $field ) {
			foreach ( (array) ( $metadata[ $field ] ?? array() ) as $index => $style ) {
				if ( 0 !== strpos( $style, 'file:' ) ) {
					continue;
				}
				$handle = $metadata['name'] . ':' . $field . ':' . $index;
				wp_register_style( $handle, $style, array(), $metadata['version'] ?? false );
				$versions[ $handle ] = $GLOBALS['rtgodam_styles']['registered'][ $handle ]['ver'];
			}
		}

		return $versions;
	}

	/**
	 * Every block GoDAM ships, the SureForms one included, gets the plugin version.
	 */
	public function test_every_godam_block_gets_the_plugin_version(): void {
		$files = array_merge(
			glob( RTGODAM_PATH . 'assets/src/blocks/*/block.json' ),
			glob( RTGODAM_PATH . 'assets/src/blocks/sureforms/blocks/*/block.json' )
		);
		$names = array();

		foreach ( $files as $file ) {
			$metadata = apply_filters( 'block_type_metadata', $this->read_metadata( $file ) );
			$names[]  = $metadata['name'];
			// The source folders hold no built CSS, so there is no modified time to add.
			$this->assertSame( RTGODAM_VERSION, $metadata['version'], $metadata['name'] );
		}

		$this->assertContains( 'godam/gallery-v2', $names );
		$this->assertContains( 'godam/srfm-recorder', $names );
	}

	/**
	 * Front-end and editor stylesheets get the plugin version and the modified time.
	 */
	public function test_style_handles_carry_the_plugin_version_and_modified_time(): void {
		$this->touch_fixture( 1700000000 );

		$this->assertSame(
			array(
				'godam/versioned:editorStyle:0' => RTGODAM_VERSION . '-1700000000',
				'godam/versioned:style:0'       => RTGODAM_VERSION . '-1700000000',
			),
			$this->register_styles( $this->read_metadata( $this->fixture_dir() . '/block.json' ) )
		);
	}

	/**
	 * A rebuild of any one stylesheet changes the version. The RTL file has no
	 * handle of its own, so it has to change the version it shares.
	 *
	 * @dataProvider stylesheets
	 *
	 * @param string $stylesheet File name.
	 */
	public function test_rebuilding_a_stylesheet_changes_the_version( string $stylesheet ): void {
		$this->touch_fixture( 1700000000 );
		touch( $this->fixture_dir() . '/' . $stylesheet, 1700000500 );

		$versions = $this->register_styles( $this->read_metadata( $this->fixture_dir() . '/block.json' ) );

		$this->assertSame( RTGODAM_VERSION . '-1700000500', $versions['godam/versioned:style:0'] );
	}

	/**
	 * The fixture's stylesheets.
	 *
	 * @return array
	 */
	public function stylesheets(): array {
		return array(
			'editor'    => array( 'index.css' ),
			'front end' => array( 'style-index.css' ),
			'RTL'       => array( 'style-index-rtl.css' ),
		);
	}

	/**
	 * Blocks outside GoDAM's folder keep the metadata they came with.
	 *
	 * @dataProvider other_blocks
	 *
	 * @param array $metadata Block metadata.
	 * @param mixed $expected Version its stylesheet is registered with.
	 */
	public function test_leaves_other_blocks_unchanged( array $metadata, $expected ): void {
		$this->assertSame( $metadata, apply_filters( 'block_type_metadata', $metadata ) );
		$this->assertSame( array( $metadata['name'] . ':style:0' => $expected ), $this->register_styles( $metadata ) );
	}

	/**
	 * Blocks that are not GoDAM's own.
	 *
	 * @return array
	 */
	public function other_blocks(): array {
		$plugins = dirname( __DIR__, 3 );

		return array(
			'another plugin, own version' => array(
				array(
					'name'    => 'acme/card',
					'version' => '1.2.3',
					'style'   => 'file:./style.css',
					'file'    => $plugins . '/acme/build/block.json',
				),
				'1.2.3',
			),
			'another plugin, no version'  => array(
				array(
					'name'  => 'acme/card',
					'style' => 'file:./style.css',
					'file'  => $plugins . '/acme/build/block.json',
				),
				false,
			),
			'add-on in a sibling folder'  => array(
				array(
					'name'  => 'godam/video-product-gallery',
					'style' => 'file:./style.css',
					'file'  => dirname( __DIR__, 2 ) . '-for-woo/build/block.json',
				),
				false,
			),
			'no block.json'               => array(
				array(
					'name'  => 'godam/custom',
					'style' => 'file:./style.css',
					'file'  => null,
				),
				false,
			),
		);
	}
}
