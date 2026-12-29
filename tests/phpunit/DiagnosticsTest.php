<?php
/**
 * Diagnostics: the Copy diagnostics block (SPEC F6, CORE C8).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Admin\Screen;
use Performant\OpeningHours\Diagnostics;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use WP_UnitTestCase;

/**
 * Covers SPEC F6 and §9 component 15.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'admin_email', 'owner@example.test' );
		update_option( 'timezone_string', 'America/Toronto' );

		$week = Week::from_array(
			array(
				'mon' => array(
					array( '09:00', '12:00' ),
					array( '13:00', '17:00' ),
				),
			)
		);
		$this->assertInstanceOf( Week::class, $week );
		$exceptions = Exceptions::from_array(
			array(
				array(
					'from'   => '2027-12-25',
					'closed' => true,
					'note'   => "Owner's birthday",
				),
				array(
					'from'   => '2027-01-01',
					'closed' => true,
					'note'   => 'New year',
				),
				array(
					'from'   => '2027-07-01',
					'closed' => true,
					'note'   => 'Canada day',
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		$store = new Store();
		$store->save_week( $week );
		$store->save_exceptions( $exceptions );
		$store->save_schema( true );
	}

	public function tear_down(): void {
		remove_all_filters( 'perfhours_print_schema' );
		parent::tear_down();
	}

	public function test_text_has_the_fields_and_nothing_personal(): void {
		$text = Diagnostics::text();

		$this->assertStringContainsString( 'Plugin version: ' . PERFHOURS_VERSION, $text );
		$this->assertStringContainsString( 'America/Toronto', $text );
		$this->assertMatchesRegularExpression( '/Time zone offset: (-05:00|-04:00)/', $text );
		$this->assertStringContainsString( 'Exceptions: 3', $text );
		$this->assertStringContainsString( 'Structured data: on', $text );
		$this->assertStringContainsString( 'mon 09:00-12:00', $text );
		$this->assertStringContainsString( 'mon 13:00-17:00', $text );
		$this->assertStringContainsString( 'Problems: None', $text );
		$this->assertStringNotContainsString( "Owner's birthday", $text );
		$this->assertStringNotContainsString( 'New year', $text );
		$this->assertStringNotContainsString( 'owner@example.test', $text );
	}

	public function test_every_value_matches_its_source(): void {
		global $wpdb;
		$store = new Store();
		$lines = explode( "\n", Diagnostics::text() );

		$this->assertContains( 'WordPress: ' . get_bloginfo( 'version' ), $lines );
		$this->assertContains( 'PHP: ' . PHP_VERSION, $lines );
		$this->assertContains( 'Database server: ' . $wpdb->db_version(), $lines );
		$this->assertContains( 'Time zone: ' . wp_timezone_string(), $lines );
		$this->assertContains( 'Time zone offset: ' . ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'P' ), $lines );
		$this->assertContains( 'Exceptions: ' . $store->exceptions()->count(), $lines );
		$this->assertContains( 'Structured data: ' . ( $store->schema_on() ? 'on' : 'off' ), $lines );
		$origin = wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertContains( 'Home: ' . $origin, $lines );
		$theme = wp_get_theme();
		$this->assertContains( 'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ), $lines );

		$stored = $store->exceptions()->count();
		$this->assertSame( 3, $stored );
		$one = Exceptions::from_array(
			array(
				array(
					'from'   => '2027-02-02',
					'closed' => true,
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $one );
		$store->save_exceptions( $one );
		$this->assertContains( 'Exceptions: 1', explode( "\n", Diagnostics::text() ) );
	}

	public function test_structured_data_is_off_when_the_filter_returns_false(): void {
		add_filter( 'perfhours_print_schema', '__return_false' );
		$text = Diagnostics::text();
		$this->assertStringContainsString( 'Structured data: on', $text );
		$this->assertStringContainsString( 'Structured data filter: off', $text );
	}

	public function test_a_utc_offset_site_names_the_problem(): void {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 5.5 );
		$text = Diagnostics::text();

		$this->assertStringContainsString( 'Time zone is a UTC offset', $text );
		$this->assertStringContainsString( '+05:30', $text );
	}

	public function test_debug_information_has_the_section(): void {
		// Boot registers the hook; the test must not add it, or a missing boot call would pass.
		$this->assertNotFalse( has_filter( 'debug_information', array( Diagnostics::class, 'add_section' ) ) );
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's Site Health hook.

		$this->assertArrayHasKey( 'performant-opening-hours', $info );
		$this->assertStringContainsString( 'Plugin version', wp_json_encode( $info['performant-opening-hours'] ) );
	}

	public function test_screen_has_the_escaped_textarea(): void {
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Copy diagnostics', $html );
		$this->assertStringContainsString( 'Select all, copy and paste it into your support request.', $html );
		$this->assertMatchesRegularExpression( '/<textarea[^>]*readonly[^>]*>(.*?)<\/textarea>/s', $html );
		preg_match( '/<textarea[^>]*readonly[^>]*>(.*?)<\/textarea>/s', $html, $match );
		$this->assertSame( esc_textarea( Diagnostics::text() ), $match[1] ?? '' );
		$this->assertStringNotContainsString( "Owner's birthday", $match[1] ?? '' );
	}
}
