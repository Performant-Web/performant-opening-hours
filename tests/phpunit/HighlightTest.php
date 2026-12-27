<?php
/**
 * Render\Live::days(): the day windows for the current-day highlight (SPEC F8, P4).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Render\Live;
use WP_UnitTestCase;

/**
 * Fixed time zones, never the server's.
 */
class HighlightTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	private function ts( string $local, string $zone = self::ZONE ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( $zone ) ) )->getTimestamp();
	}

	private function window_holding( array $days, int $at ): array {
		foreach ( $days as $day ) {
			if ( $day[0] <= $at && $at < $day[1] ) {
				return $day;
			}
		}
		$this->fail( 'No window holds ' . $at );
	}

	public function test_daylight_saving_days_are_23_and_25_hours(): void {
		$zone = new DateTimeZone( self::ZONE );

		$spring = Live::days( $this->ts( '2027-03-14 00:30' ), 0, $zone );
		$this->assertSame( $this->ts( '2027-03-14 00:00' ), $spring[0][0] );
		$this->assertSame( 23 * 3600, $spring[0][1] - $spring[0][0] );
		$this->assertSame( $spring[0], $this->window_holding( $spring, $this->ts( '2027-03-14 23:30' ) ) );

		$fall = Live::days( $this->ts( '2027-11-07 23:30' ), 0, $zone );
		$this->assertSame( $this->ts( '2027-11-07 00:00' ), $fall[0][0] );
		$this->assertSame( 25 * 3600, $fall[0][1] - $fall[0][0] );
		$this->assertSame( $fall[0], $this->window_holding( $fall, $this->ts( '2027-11-07 00:30' ) ) );
	}

	public function test_rows_follow_the_start_of_the_week(): void {
		$zone   = new DateTimeZone( self::ZONE );
		$sunday = $this->ts( '2027-01-10 12:00' );
		$monday = $this->ts( '2027-01-11 12:00' );

		$this->assertSame( 0, Live::days( $sunday, 0, $zone )[0][2] );
		$this->assertSame( 1, Live::days( $monday, 0, $zone )[0][2] );
		$this->assertSame( 0, Live::days( $monday, 1, $zone )[0][2] );
		$this->assertSame( 6, Live::days( $sunday, 1, $zone )[0][2] );

		$rows = array_column( Live::days( $sunday, 1, $zone ), 2 );
		$this->assertSame( array( 6, 0, 1, 2, 3, 4, 5, 6, 0, 1, 2, 3, 4, 5 ), $rows );
	}

	public function test_fourteen_windows_that_touch(): void {
		foreach ( array( self::ZONE, 'Australia/Lord_Howe', '+05:45' ) as $name ) {
			$days = Live::days( $this->ts( '2027-03-10 15:00', $name ), 0, new DateTimeZone( $name ) );
			$this->assertCount( 14, $days, $name );
			for ( $i = 0; $i < 13; $i++ ) {
				$this->assertSame( $days[ $i + 1 ][0], $days[ $i ][1], $name );
				$this->assertGreaterThan( $days[ $i ][0], $days[ $i + 1 ][0], $name );
			}
		}
	}

	public function test_skipped_midnight_uses_the_moment_the_clocks_jumped(): void {
		// Santiago springs forward at 00:00 on 2027-09-05: that date starts at 01:00 local, 04:00 UTC.
		$name = 'America/Santiago';
		$zone = new DateTimeZone( $name );
		$jump = null;
		foreach ( $zone->getTransitions( $this->ts( '2027-09-01 12:00', $name ), $this->ts( '2027-09-30 12:00', $name ) ) as $i => $t ) {
			if ( $i > 0 ) {
				$jump = $t['ts'];
			}
		}
		$this->assertNotNull( $jump );
		$days = Live::days( $jump - 7200, 0, $zone );
		$this->assertSame( $jump, $days[1][0] );
		$this->assertSame( 23 * 3600, $days[1][1] - $days[1][0] );
	}

	public function test_hours_are_not_needed(): void {
		delete_option( 'perfhours_week' );
		$this->assertCount( 14, Live::days( time(), (int) get_option( 'start_of_week' ), wp_timezone() ) );
	}
}
