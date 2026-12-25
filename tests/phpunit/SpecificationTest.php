<?php
/**
 * Schema\Specification: openingHoursSpecification from the week and the exceptions (SPEC F5, §9 component 10).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Schema\Specification;
use WP_UnitTestCase;

/**
 * Covers the weekly entries, the time rules, the exception entries and the empty state.
 */
class SpecificationTest extends WP_UnitTestCase {

	/**
	 * Builds a week from day => ranges.
	 *
	 * @param array<string, array<int, array<int, string>>> $days Days.
	 * @return Week
	 */
	private function week( array $days ): Week {
		$week = Week::from_array( $days );
		$this->assertInstanceOf( Week::class, $week );
		return $week;
	}

	/**
	 * Builds exceptions from a list.
	 *
	 * @param array<int, array<string, mixed>> $items Exceptions.
	 * @return Exceptions
	 */
	private function exceptions( array $items = array() ): Exceptions {
		$exceptions = Exceptions::from_array( $items );
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		return $exceptions;
	}

	public function test_weekdays_share_one_entry(): void {
		$range = array( array( '09:00', '17:00' ) );
		$week  = $this->week( array_fill_keys( array( 'mon', 'tue', 'wed', 'thu', 'fri' ), $range ) );

		$this->assertSame(
			array(
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
					'opens'     => '09:00',
					'closes'    => '17:00',
				),
			),
			Specification::build( $week, $this->exceptions(), '2027-01-01' )
		);
	}

	public function test_two_ranges_give_two_entries(): void {
		$week = $this->week( array( 'mon' => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ) ) );

		$result = Specification::build( $week, $this->exceptions(), '2027-01-01' );

		$this->assertCount( 2, $result );
		$this->assertSame( array( 'Monday' ), $result[0]['dayOfWeek'] );
		$this->assertSame( '09:00', $result[0]['opens'] );
		$this->assertSame( '13:00', $result[1]['opens'] );
	}

	public function test_overnight_and_24_hour_times(): void {
		$week = $this->week(
			array(
				'fri' => array( array( '22:00', '02:00' ) ),
				'sat' => array( array( '08:00', '24:00' ) ),
				'sun' => array( array( '00:00', '24:00' ) ),
			)
		);

		$result = Specification::build( $week, $this->exceptions(), '2027-01-01' );

		$this->assertSame( array( 'Friday' ), $result[0]['dayOfWeek'] );
		$this->assertSame( '22:00', $result[0]['opens'] );
		$this->assertSame( '02:00', $result[0]['closes'] );
		$this->assertSame( '23:59', $result[1]['closes'] );
		$this->assertSame( '00:00', $result[2]['opens'] );
		$this->assertSame( '23:59', $result[2]['closes'] );
	}

	public function test_exception_entries_follow_the_weekly_ones(): void {
		$week       = $this->week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$exceptions = $this->exceptions(
			array(
				array(
					'from'   => '2027-12-24',
					'ranges' => array( array( '09:00', '13:00' ) ),
				),
				array(
					'from'   => '2027-01-02',
					'to'     => '2027-01-09',
					'closed' => true,
				),
			)
		);

		$result = Specification::build( $week, $exceptions, '2027-01-01' );

		$this->assertCount( 3, $result );
		$this->assertSame(
			array(
				'@type'        => 'OpeningHoursSpecification',
				'opens'        => '00:00',
				'closes'       => '00:00',
				'validFrom'    => '2027-01-02',
				'validThrough' => '2027-01-09',
			),
			$result[1]
		);
		$this->assertSame( '2027-12-24', $result[2]['validFrom'] );
		$this->assertSame( '2027-12-24', $result[2]['validThrough'] );
		$this->assertSame( '09:00', $result[2]['opens'] );
		$this->assertSame( '13:00', $result[2]['closes'] );
		$this->assertArrayNotHasKey( 'dayOfWeek', $result[2] );
	}

	public function test_past_exceptions_are_left_out(): void {
		$exceptions = $this->exceptions(
			array(
				array(
					'from'   => '2027-01-02',
					'to'     => '2027-01-09',
					'closed' => true,
				),
				array(
					'from'   => '2027-01-10',
					'closed' => true,
				),
			)
		);

		$result = Specification::build( Week::closed(), $exceptions, '2027-01-10' );

		$this->assertCount( 1, $result );
		$this->assertSame( '2027-01-10', $result[0]['validFrom'] );
	}

	public function test_all_closed_gives_an_empty_list_that_encodes(): void {
		$result = Specification::build( Week::closed(), $this->exceptions(), '2027-01-01' );

		$this->assertSame( array(), $result );
		$this->assertSame( '[]', wp_json_encode( $result ) );
	}
}
