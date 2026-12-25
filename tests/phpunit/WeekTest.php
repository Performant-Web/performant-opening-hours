<?php
/**
 * Model\Week: the weekly hours (SPEC F1).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Week;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers validation and round-trip of the seven days and their ranges.
 */
class WeekTest extends WP_UnitTestCase {

	private function empty_week(): array {
		return array(
			'mon' => array(),
			'tue' => array(),
			'wed' => array(),
			'thu' => array(),
			'fri' => array(),
			'sat' => array(),
			'sun' => array(),
		);
	}

	/**
	 * Builds a week with the given ranges on Monday only.
	 *
	 * @param mixed $ranges Ranges for Monday.
	 * @return mixed Week or WP_Error, as from_array() returns.
	 */
	private function monday( $ranges ) {
		$data        = $this->empty_week();
		$data['mon'] = $ranges;
		return Week::from_array( $data );
	}

	private function assert_refused( $result, string $must_contain ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( $must_contain, $result->get_error_message() );
	}

	public function test_monday_two_ranges_round_trip_unchanged() {
		$data        = $this->empty_week();
		$data['mon'] = array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) );

		$week = Week::from_array( $data );

		$this->assertInstanceOf( Week::class, $week );
		$this->assertSame( $data, $week->to_array() );
		$this->assertSame( $data['mon'], $week->ranges( 'mon' ) );
	}

	public function test_overnight_range_is_accepted() {
		$week = $this->monday( array( array( '22:00', '02:00' ) ) );
		$this->assertInstanceOf( Week::class, $week );
	}

	public function test_zero_to_zero_is_refused_with_the_full_day_hint() {
		$this->assert_refused(
			$this->monday( array( array( '00:00', '00:00' ) ) ),
			'Use 00:00 to 24:00 for a full day'
		);
	}

	public function test_full_day_and_evening_to_midnight_are_accepted() {
		$this->assertInstanceOf( Week::class, $this->monday( array( array( '00:00', '24:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $this->monday( array( array( '18:00', '24:00' ) ) ) );
	}

	public function test_24_00_as_a_from_is_refused_naming_the_field() {
		$this->assert_refused( $this->monday( array( array( '24:00', '01:00' ) ) ), 'From' );
	}

	public function test_overlapping_ranges_on_tuesday_are_refused_naming_tuesday() {
		$data        = $this->empty_week();
		$data['tue'] = array( array( '09:00', '13:00' ), array( '12:00', '17:00' ) );

		$this->assert_refused( Week::from_array( $data ), 'Tuesday' );
	}

	public function test_overnight_range_overlapping_the_early_hours_is_refused() {
		$this->assert_refused(
			$this->monday( array( array( '20:00', '02:00' ), array( '01:00', '03:00' ) ) ),
			'Monday'
		);
	}

	public function test_ranges_that_touch_are_not_overlapping() {
		$week = $this->monday( array( array( '09:00', '12:00' ), array( '12:00', '17:00' ) ) );
		$this->assertInstanceOf( Week::class, $week );
	}

	/**
	 * Values that are not HH:MM are refused, whichever end they are at.
	 *
	 * @dataProvider invalid_times
	 *
	 * @param mixed $from The From value.
	 * @param mixed $to   The To value.
	 */
	public function test_a_value_that_is_not_hh_mm_is_refused_naming_the_field( $from, $to ) {
		$this->assert_refused( $this->monday( array( array( $from, $to ) ) ), 'Monday' );
	}

	public function invalid_times(): array {
		return array(
			'short hour'      => array( '9:00', '12:00' ),
			'hour 25'         => array( '25:00', '26:00' ),
			'minute 60'       => array( '09:00', '12:60' ),
			'letters'         => array( 'abc', '12:00' ),
			'to 24 with mins' => array( '09:00', '24:30' ),
			'non string'      => array( 900, '12:00' ),
		);
	}

	public function test_invalid_time_error_names_the_from_or_to_field() {
		$this->assert_refused( $this->monday( array( array( '9:00', '12:00' ) ) ), 'From' );
		$this->assert_refused( $this->monday( array( array( '09:00', '25:00' ) ) ), 'To' );
	}

	public function test_four_ranges_on_a_day_are_refused() {
		$ranges = array(
			array( '01:00', '02:00' ),
			array( '03:00', '04:00' ),
			array( '05:00', '06:00' ),
			array( '07:00', '08:00' ),
		);
		$this->assert_refused( $this->monday( $ranges ), 'Monday' );
	}

	public function test_three_ranges_on_a_day_are_accepted() {
		$ranges = array(
			array( '01:00', '02:00' ),
			array( '03:00', '04:00' ),
			array( '05:00', '06:00' ),
		);
		$this->assertInstanceOf( Week::class, $this->monday( $ranges ) );
	}

	public function test_closed_week_reports_all_closed() {
		$this->assertTrue( Week::closed()->is_all_closed() );
		$this->assertSame( $this->empty_week(), Week::closed()->to_array() );
	}

	public function test_a_week_with_one_range_is_not_all_closed() {
		$week = $this->monday( array( array( '09:00', '10:00' ) ) );
		$this->assertInstanceOf( Week::class, $week );
		$this->assertFalse( $week->is_all_closed() );
	}

	public function test_an_unknown_day_key_is_refused() {
		$data           = $this->empty_week();
		$data['funday'] = array();

		$this->assert_refused( Week::from_array( $data ), 'funday' );
	}

	public function test_a_non_array_is_refused() {
		$this->assert_refused( Week::from_array( 'Monday 09:00' ), 'list of days' );
	}

	public function test_validate_ranges_returns_normalised_ranges_for_a_label() {
		$ranges = Week::validate_ranges( array( array( '09:00', '10:00' ) ), 'Friday' );
		$this->assertSame( array( array( '09:00', '10:00' ) ), $ranges );
	}

	public function test_validate_ranges_refuses_with_the_label() {
		$this->assert_refused( Week::validate_ranges( array( array( '10:00', '09:00' ), array( '09:30', '11:00' ) ), 'Friday' ), 'Friday' );
	}
}
