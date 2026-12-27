<?php
/**
 * Upgrading from v0.1 data needs no migration (SPEC §9b Data, §14, F6).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Lifecycle;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Schema\Output;
use WP_UnitTestCase;

/**
 * Options written as v0.1 writes them, read by the v0.2 code.
 */
class UpgradeTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		Output::reset();
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'perfhours_week', array( 'mon' => array( array( '09:00', '17:00' ) ) ), false );
		update_option(
			'perfhours_exceptions',
			array(
				array(
					'from'   => '2027-01-01',
					'to'     => '2027-01-01',
					'closed' => true,
					'note'   => 'New Year',
				),
			),
			false
		);
		update_option(
			'perfhours_texts',
			array(
				'neutral' => 'Hours today',
				'open'    => 'We are open',
				'closed'  => 'We are closed',
			),
			false
		);
		update_option( 'perfhours_schema', false, false );
		update_option( 'perfhours_address', array(), false );
		update_option( 'perfhours_db_version', '0.1.0', false );
	}

	protected function tearDown(): void {
		Output::reset();
		parent::tearDown();
	}

	public function test_v01_hours_exceptions_and_texts_read_the_same() {
		$store = new Store();

		$this->assertSame( array( array( '09:00', '17:00' ) ), $store->week()->to_array()['mon'] );
		$this->assertSame( 1, $store->exceptions()->count() );
		$texts = $store->texts();
		$this->assertSame( 'Hours today', $texts['neutral'] );
		$this->assertSame( 'We are open', $texts['open'] );
		$this->assertSame( 'We are closed', $texts['closed'] );
	}

	public function test_the_six_new_texts_and_the_soon_window_read_as_defaults() {
		$store   = new Store();
		$texts   = $store->texts();
		$default = Store::default_texts();

		foreach ( array( 'closing_soon', 'opening_soon', 'closes_in', 'opens_in', 'open_until', 'opens_at' ) as $key ) {
			$this->assertSame( $default[ $key ], $texts[ $key ], $key );
			$this->assertSame( '', $store->saved_text( $key ), $key );
		}
		$this->assertSame( Store::SOON_DEFAULT, $store->soon_minutes() );
	}

	public function test_v01_shortcode_output_has_no_v02_markup() {
		$html = do_shortcode( '[performant_opening_hours]' );

		$this->assertStringContainsString( 'perfhours-label', $html );
		$this->assertStringContainsString( 'data-perfhours-text-open="We are open"', $html );
		foreach ( array( 'data-perfhours-labels', 'data-perfhours-days', 'data-perfhours-soon', 'data-perfhours-countdown', 'data-perfhours-until-text' ) as $attribute ) {
			$this->assertStringNotContainsString( $attribute, $html );
		}
		$this->assertFalse( wp_script_is( 'perfhours-live', 'enqueued' ) );
	}

	public function test_uninstall_leaves_no_option_when_keep_data_is_off() {
		( new Store() )->save_texts( array_merge( ( new Store() )->texts(), array( 'soon_minutes' => 45 ) ) );
		update_option( 'perfhours_keep_data', false );

		Lifecycle::uninstall();

		global $wpdb;
		$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfhours\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array(), $left );
	}
}
