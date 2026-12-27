<?php
/**
 * Model\Store: defaults, autoload, one query and the perfhours_hours filter.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Lifecycle;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Label;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 (Store, Data), §10 and F5.
 */
class StoreTest extends WP_UnitTestCase {

	private function week(): Week {
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		return $week;
	}

	private function exceptions(): Exceptions {
		$set = Exceptions::from_array(
			array(
				array(
					'from'   => '2027-01-02',
					'to'     => '2027-01-02',
					'closed' => true,
					'ranges' => array(),
					'note'   => 'Stocktake',
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $set );
		return $set;
	}

	private function save_all( Store $store ): void {
		$store->save_week( $this->week() );
		$store->save_exceptions( $this->exceptions() );
		$store->save_texts(
			array(
				'neutral' => 'Hours',
				'open'    => 'Yes',
				'closed'  => 'No',
			)
		);
		$store->save_schema( true );
		$store->save_address( array( 'addressLocality' => 'Toronto' ) );
		$store->save_keep_data( true );
	}

	public function test_fresh_site_returns_defaults_and_writes_nothing() {
		$store = new Store();
		$this->assertTrue( $store->week()->is_all_closed() );
		$this->assertSame( 0, $store->exceptions()->count() );
		$this->assertSame( Store::default_texts(), $store->texts() );
		$this->assertSame( 'Open now', $store->texts()['open'] );
		$this->assertFalse( $store->schema_on() );
		$this->assertFalse( $store->keep_data() );
		$this->assertFalse( $store->has_saved_hours() );
		foreach ( Lifecycle::OPTIONS as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
	}

	public function test_saved_values_read_back_with_autoload_off() {
		global $wpdb;
		$this->save_all( new Store() );
		$store = new Store();
		$this->assertSame( $this->week()->to_array(), $store->week()->to_array() );
		$this->assertSame( $this->exceptions()->to_array(), $store->exceptions()->to_array() );
		$this->assertSame( 'Hours', $store->texts()['neutral'] );
		$this->assertTrue( $store->schema_on() );
		$this->assertTrue( $store->keep_data() );
		$this->assertTrue( $store->has_saved_hours() );
		$this->assertSame( PERFHOURS_VERSION, get_option( 'perfhours_db_version' ) );
		foreach ( Lifecycle::OPTIONS as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test reads the raw row.
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$this->assertContains( $autoload, array( 'off', 'no' ), $name );
		}
	}

	public function test_all_reads_cost_one_query() {
		global $wpdb;
		$this->save_all( new Store() );
		wp_cache_flush();
		wp_load_alloptions(); // The baseline every page already pays.
		$store  = new Store();
		$before = $wpdb->num_queries;
		$store->week();
		$store->exceptions();
		$store->texts();
		$store->schema_on();
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	public function test_texts_and_soon_minutes_cost_one_query_on_a_cold_cache() {
		global $wpdb;
		$this->save_all( new Store() );
		wp_cache_flush();
		wp_load_alloptions(); // The baseline every page already pays.
		$store  = new Store();
		$before = $wpdb->num_queries;
		$store->texts();
		$store->soon_minutes();
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	public function test_label_texts_filter_receives_the_nine_keys() {
		$this->save_all( new Store() );
		$seen = null;
		add_filter(
			'perfhours_label_texts',
			static function ( $texts ) use ( &$seen ) {
				$seen = $texts;
				return $texts;
			}
		);
		Label::render( time() );
		remove_all_filters( 'perfhours_label_texts' );
		$this->assertIsArray( $seen );
		$this->assertCount( 9, $seen );
		$this->assertArrayNotHasKey( 'soon_minutes', $seen );
	}

	public function test_filter_replaces_the_hours() {
		$this->save_all( new Store() );
		add_filter(
			'perfhours_hours',
			static function ( $data ) {
				$data['week'] = array( 'tue' => array( array( '10:00', '12:00' ) ) );
				return $data;
			}
		);
		$store = new Store();
		$this->assertSame( array( array( '10:00', '12:00' ) ), $store->week()->ranges( 'tue' ) );
		$this->assertSame( array(), $store->week()->ranges( 'mon' ) );
	}

	public function test_invalid_filter_data_uses_stored_and_logs_once() {
		$this->save_all( new Store() );
		$file = wp_tempnam( 'perfhours-log' );
		$old  = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_filter( 'perfhours_hours', static fn() => 'garbage' );
		$store = new Store();
		$this->assertSame( $this->week()->to_array(), $store->week()->to_array() );
		$store->week();
		$store->exceptions();
		ini_set( 'error_log', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$log = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $file );
		$this->assertSame( 1, substr_count( $log, 'the perfhours_hours filter returned invalid data' ) );
	}

	public function test_text_over_80_characters_is_refused() {
		$store  = new Store();
		$result = $store->save_texts( array( 'open' => str_repeat( 'a', 81 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( get_option( 'perfhours_texts' ) );
	}

	public function test_empty_text_falls_back_to_default() {
		$store = new Store();
		$this->assertTrue( $store->save_texts( array( 'open' => '  ' ) ) );
		$this->assertSame( 'Open now', ( new Store() )->texts()['open'] );
	}

	public function test_stored_garbage_is_the_default() {
		update_option( 'perfhours_week', 'junk', false );
		update_option( 'perfhours_exceptions', 5, false );
		update_option( 'perfhours_texts', 'junk', false );
		$store = new Store();
		$this->assertTrue( $store->week()->is_all_closed() );
		$this->assertSame( 0, $store->exceptions()->count() );
		$this->assertSame( Store::default_texts(), $store->texts() );
	}
}
