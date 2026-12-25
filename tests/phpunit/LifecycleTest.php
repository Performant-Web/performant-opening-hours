<?php
/**
 * Lifecycle: uninstall, keep data, the network walk and the schema version.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers SPEC §14 and F6.
 */
class LifecycleTest extends WP_UnitTestCase {

	private function fill_options(): void {
		foreach ( Lifecycle::OPTIONS as $name ) {
			update_option( $name, 'perfhours_db_version' === $name ? '0.0.1' : array( 'x' => 1 ) );
		}
		update_option( 'perfhours_keep_data', false );
	}

	public function test_uninstall_removes_every_option() {
		$this->fill_options();
		Lifecycle::uninstall();
		foreach ( Lifecycle::OPTIONS as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
	}

	public function test_uninstall_keeps_everything_when_keep_data_is_on() {
		$this->fill_options();
		update_option( 'perfhours_keep_data', true );
		Lifecycle::uninstall();
		foreach ( Lifecycle::OPTIONS as $name ) {
			$this->assertNotFalse( get_option( $name ), $name );
		}
	}

	public function test_uninstall_with_nothing_stored_is_quiet() {
		Lifecycle::uninstall();
		$this->assertFalse( get_option( 'perfhours_week' ) );
	}

	public function test_maybe_upgrade_writes_the_version_without_autoload_once() {
		global $wpdb;
		delete_option( 'perfhours_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( PERFHOURS_VERSION, get_option( 'perfhours_db_version' ) );
		$autoload = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfhours_db_version'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'off', 'no' ) );

		$writes  = 0;
		$counter = static function ( $sql ) use ( &$writes ) {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE)/i', $sql ) ) {
				++$writes;
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		Lifecycle::maybe_upgrade();
		remove_filter( 'query', $counter );
		$this->assertSame( 0, $writes );
	}

	public function test_deactivation_and_reactivation_keep_the_hours() {
		update_option( 'perfhours_week', array( 'mon' => 1 ) );
		update_option( 'perfhours_exceptions', array( 'a' => 1 ) );
		$plugin = plugin_basename( PERFHOURS_FILE );
		deactivate_plugins( $plugin );
		activate_plugin( $plugin );
		$this->assertSame( array( 'mon' => 1 ), get_option( 'perfhours_week' ) );
		$this->assertSame( array( 'a' => 1 ), get_option( 'perfhours_exceptions' ) );
	}

	public function test_network_walk_uses_each_sites_own_keep_data() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = self::factory()->blog->create_many( 3 );
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			update_option( 'perfhours_week', array( 'a' => 1 ) );
			update_option( 'perfhours_keep_data', 0 === $i );
			restore_current_blog();
		}
		Lifecycle::uninstall();
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			if ( 0 === $i ) {
				$this->assertNotFalse( get_option( 'perfhours_week' ) );
			} else {
				$this->assertFalse( get_option( 'perfhours_week' ) );
			}
			restore_current_blog();
		}
	}
}
