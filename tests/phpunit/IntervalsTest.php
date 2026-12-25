<?php
/**
 * Time\Intervals: per-date ranges and absolute intervals (SPEC F4, P4).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Time\Intervals;
use WP_UnitTestCase;

/**
 * Fixed time zones, never the server's.
 */
class IntervalsTest extends WP_UnitTestCase {

	private const ZONES = array( 'America/Toronto', 'Europe/London', 'Australia/Lord_Howe', '+05:30', '+05:45' );

	private function intervals( array $week, array $exceptions, string $zone ): Intervals {
		$w = Week::from_array( $week );
		$e = Exceptions::from_array( $exceptions );
		$this->assertNotWPError( $w );
		$this->assertNotWPError( $e );
		return new Intervals( $w, $e, new DateTimeZone( $zone ) );
	}

	private function ts( string $local, string $zone ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( $zone ) ) )->getTimestamp();
	}

	public function test_overnight_range_ends_on_the_next_date(): void {
		foreach ( self::ZONES as $zone ) {
			$i   = $this->intervals( array( 'fri' => array( array( '22:00', '02:00' ) ) ), array(), $zone );
			$now = $this->ts( '2027-01-08 12:00', $zone ); // Friday.
			$abs = $i->absolute( $now );

			// The 14-day window holds two Fridays, so the whole list is checked: a stray extra interval fails.
			$this->assertSame(
				array(
					array( $this->ts( '2027-01-08 22:00', $zone ), $this->ts( '2027-01-09 02:00', $zone ) ),
					array( $this->ts( '2027-01-15 22:00', $zone ), $this->ts( '2027-01-16 02:00', $zone ) ),
				),
				$abs['intervals'],
				$zone
			);
			$this->assertTrue( $i->is_open_at( $this->ts( '2027-01-09 01:00', $zone ) ), $zone );
			$this->assertFalse( $i->is_open_at( $this->ts( '2027-01-09 02:00', $zone ) ), $zone );
		}
	}

	public function test_closed_exception_does_not_cut_an_overnight_range(): void {
		$i = $this->intervals(
			array( 'fri' => array( array( '22:00', '02:00' ) ) ),
			array(
				array(
					'from'   => '2027-01-09',
					'closed' => true,
				),
			),
			'America/Toronto'
		);
		$this->assertTrue( $i->is_open_at( $this->ts( '2027-01-09 01:59', 'America/Toronto' ) ) );
		$this->assertSame( array(), $i->ranges_for( '2027-01-09' ) );
	}

	public function test_full_days_merge_and_24_00_ends_at_next_midnight(): void {
		$week = array_fill_keys( Week::DAYS, array( array( '00:00', '24:00' ) ) );
		$zone = 'Europe/London';
		$i    = $this->intervals( $week, array(), $zone );
		$now  = $this->ts( '2027-03-10 12:00', $zone );
		$abs  = $i->absolute( $now, 14 );

		$this->assertCount( 1, $abs['intervals'] );
		$this->assertSame( $this->ts( '2027-03-24 00:00', $zone ), $abs['intervals'][0][1] );
		$this->assertSame( $abs['until'], $abs['intervals'][0][1] );

		$one = $this->intervals( array( 'wed' => array( array( '09:00', '24:00' ) ) ), array(), $zone );
		$this->assertSame( $this->ts( '2027-03-11 00:00', $zone ), $one->absolute( $now )['intervals'][0][1] );
	}

	public function test_daylight_saving_gaps_and_repeats(): void {
		$zone = 'America/Toronto';
		$all  = static fn( $r ) => array_fill_keys( Week::DAYS, array( $r ) );

		$spring = $this->intervals( $all( array( '02:30', '05:00' ) ), array(), $zone );
		$got    = $spring->absolute( $this->ts( '2027-03-14 00:30', $zone ), 1 )['intervals'][0];
		$this->assertSame( array( $this->ts( '2027-03-14 03:00', $zone ), $this->ts( '2027-03-14 05:00', $zone ) ), $got );

		$gap = $this->intervals( $all( array( '02:00', '02:30' ) ), array(), $zone );
		$this->assertSame( array(), $gap->absolute( $this->ts( '2027-03-14 00:30', $zone ), 1 )['intervals'] );

		$fall = $this->intervals( $all( array( '01:30', '03:00' ) ), array(), $zone );
		$got  = $fall->absolute( $this->ts( '2027-11-07 00:00', $zone ), 1 )['intervals'][0];
		$this->assertSame( '2027-11-07T01:30:00-04:00', ( new DateTimeImmutable( '@' . $got[0] ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'c' ) );
	}

	public function test_lord_howe_and_odd_offsets(): void {
		$all = static fn( $r ) => array_fill_keys( Week::DAYS, array( $r ) );

		$zone = 'Australia/Lord_Howe'; // Clocks go 02:00 to 02:30 on 2026-10-04.
		$i    = $this->intervals( $all( array( '02:15', '04:00' ) ), array(), $zone );
		$got  = $i->absolute( $this->ts( '2026-10-04 00:30', $zone ), 1 )['intervals'][0];
		$this->assertSame( '2026-10-04T02:30:00+11:00', ( new DateTimeImmutable( '@' . $got[0] ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'c' ) );

		$zone = '+05:45';
		$i    = $this->intervals( $all( array( '09:00', '17:00' ) ), array(), $zone );
		$got  = $i->absolute( $this->ts( '2027-01-05 08:00', $zone ), 1 )['intervals'][0];
		$this->assertSame( gmdate( 'Y-m-d H:i', $got[0] ), '2027-01-05 03:15' );
	}

	public function test_until_and_dates(): void {
		$zone = 'America/Toronto';
		$i    = $this->intervals( array(), array(), $zone );
		$now  = $this->ts( '2027-03-01 15:00', $zone );
		$this->assertSame( $this->ts( '2027-03-15 00:00', $zone ), $i->absolute( $now )['until'] );

		$this->assertCount( 366, $i->dates( 'bad', 400 ) );

		$dates = array_column( $i->dates( '2028-02-27', 4 ), 'date' );
		$this->assertSame( array( '2028-02-27', '2028-02-28', '2028-02-29', '2028-03-01' ), $dates );
	}

	public function test_dates_shape_with_exception(): void {
		$i   = $this->intervals(
			array( 'mon' => array( array( '09:00', '17:00' ) ) ),
			array(
				array(
					'from'   => '2027-01-11',
					'closed' => true,
					'note'   => 'Away',
				),
			),
			'Europe/London'
		);
		$out = $i->dates( '2027-01-04', 8 );
		$this->assertSame(
			array(
				'date'      => '2027-01-04',
				'ranges'    => array(
					array(
						'open'  => '09:00',
						'close' => '17:00',
					),
				),
				'exception' => null,
			),
			$out[0]
		);
		$this->assertSame( array(), $out[7]['ranges'] );
		$this->assertSame( array( 'note' => 'Away' ), $out[7]['exception'] );
	}

	public function test_largest_input_stays_inside_the_budget(): void {
		$day  = array( array( '01:00', '02:00' ), array( '03:00', '04:00' ), array( '05:00', '06:00' ) );
		$week = array_fill_keys( Week::DAYS, $day );
		$ex   = array();
		$d    = new DateTimeImmutable( '2020-01-01' );
		for ( $n = 0; $n < 200; $n++ ) {
			$ex[] = array(
				'from'   => $d->modify( "+$n days" )->format( 'Y-m-d' ),
				'closed' => true,
			);
		}
		$zone = 'Europe/London';
		$i    = $this->intervals( $week, $ex, $zone );
		$this->assertLessThanOrEqual( 45, count( $i->absolute( $this->ts( '2027-01-05 00:00', $zone ) )['intervals'] ) );
		$this->assertCount( 366, $i->dates( 'today', 366 ) );
	}
}
