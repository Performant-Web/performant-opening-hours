<?php
/**
 * No holiday list ships in the package (SPEC §6 Must never 2). Holidays are entered by the owner.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Fails when a file or folder is named for holidays, or a file names common holidays.
 */
class NoHolidayListTest extends WP_UnitTestCase {

	/**
	 * Names of common holidays; a shipped list would name them.
	 */
	private const HOLIDAY_NAMES = '/\b(Christmas|Thanksgiving|Easter|Boxing Day|New Year\'?s Day|Independence Day|Labou?r Day|Bank Holiday|Hanukkah|Diwali|Eid)\b/i';

	public function test_no_holiday_file_or_folder_names() {
		$offenders = array();
		foreach ( $this->package_files() as $relative ) {
			if ( false !== stripos( $relative, 'holiday' ) ) {
				$offenders[] = $relative;
			}
		}
		$this->assertSame( array(), $offenders, 'Holiday named file or folder in the package' );
	}

	public function test_no_common_holiday_names_in_files() {
		$offenders = array();
		foreach ( $this->package_files() as $relative ) {
			$contents = (string) file_get_contents( PERFHOURS_DIR . '/' . $relative ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match( self::HOLIDAY_NAMES, $contents ) ) {
				$offenders[] = $relative;
			}
		}
		$this->assertSame( array(), $offenders, 'Common holiday names found in the package' );
	}

	/**
	 * Every file under src/, blocks/ and assets/, and the plugin's main file, relative to the plugin folder.
	 *
	 * @return string[]
	 */
	private function package_files(): array {
		$files = array( 'performant-opening-hours.php' );
		foreach ( array( 'src', 'blocks', 'assets' ) as $dir ) {
			$root = PERFHOURS_DIR . '/' . $dir;
			if ( ! is_dir( $root ) ) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
			foreach ( $iterator as $file ) {
				if ( $file->isFile() ) {
					$files[] = substr( $file->getPathname(), strlen( PERFHOURS_DIR ) + 1 );
				}
			}
		}
		return $files;
	}
}
