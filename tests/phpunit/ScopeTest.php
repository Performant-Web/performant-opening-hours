<?php
/**
 * The free scope (SPEC §12 parity, P2): every capability in §7 is in the package, and no licence check is.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Proves the free package has its public surface and no licence code.
 */
class ScopeTest extends WP_UnitTestCase {

	/**
	 * The public functions other plugins and themes call (SPEC F5, F3).
	 */
	private const FUNCTIONS = array(
		'perfhours_get_hours',
		'perfhours_is_open',
		'perfhours_get_specification',
		'perfhours_render',
		'perfhours_render_if',
	);

	/**
	 * The classes the free plugin ships for structured data and the open-now label.
	 */
	private const CLASSES = array(
		'Performant\\OpeningHours\\Schema\\Output',
		'Performant\\OpeningHours\\Render\\Label',
		'Performant\\OpeningHours\\Render\\Live',
		'Performant\\OpeningHours\\Render\\Conditional',
		'Performant\\OpeningHours\\Block\\Conditional',
		'Performant\\OpeningHours\\Shortcode\\Conditional',
		'Performant\\OpeningHours\\Assets\\LiveScript',
	);

	public function test_shortcode_is_registered() {
		$this->assertTrue( shortcode_exists( 'performant_opening_hours' ) );
	}

	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'performant-opening-hours/hours' ) );
	}

	public function test_v02_block_and_shortcode_are_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'performant-opening-hours/if-open' ) );
		$this->assertTrue( shortcode_exists( 'performant_opening_hours_if' ) );
	}

	public function test_public_functions_exist() {
		foreach ( self::FUNCTIONS as $function ) {
			$this->assertTrue( function_exists( $function ), "$function is missing" );
		}
	}

	public function test_schema_and_label_classes_exist() {
		foreach ( self::CLASSES as $class ) {
			$this->assertTrue( class_exists( $class ), "$class is missing" );
		}
	}

	public function test_no_licence_or_pro_code_in_source() {
		$offenders = array();
		foreach ( $this->source_files() as $file ) {
			$contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match( '/licen/i', $contents ) || str_contains( $contents, 'Pro\\' ) ) {
				$offenders[] = $file;
			}
		}
		$this->assertSame( array(), $offenders, 'Licence or Pro code found in the free package' );
	}

	/**
	 * Every PHP and JS file under src/, blocks/ and assets/.
	 *
	 * @return string[] Absolute paths.
	 */
	private function source_files(): array {
		$files = array();
		foreach ( array( 'src', 'blocks', 'assets' ) as $dir ) {
			$root = PERFHOURS_DIR . '/' . $dir;
			if ( ! is_dir( $root ) ) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && in_array( $file->getExtension(), array( 'php', 'js' ), true ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
		return $files;
	}
}
