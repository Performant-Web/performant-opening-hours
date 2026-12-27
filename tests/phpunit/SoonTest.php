<?php
/**
 * Render\Live: the soon window, the units and touching intervals (SPEC F9).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Live;
use Performant\OpeningHours\Time\Intervals;
use WP_UnitTestCase;

/**
 * Fixed time zone, never the server's.
 */
class SoonTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	private function ts( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( self::ZONE ) ) )->getTimestamp();
	}

	public function test_touching_days_are_one_interval(): void {
		$week = Week::from_array(
			array(
				'mon' => array( array( '00:00', '24:00' ) ),
				'tue' => array( array( '00:00', '24:00' ) ),
			)
		);
		$this->assertInstanceOf( Week::class, $week );
		$zone = new DateTimeZone( self::ZONE );
		$now  = $this->ts( '2027-01-11 23:50' ); // Monday, ten minutes before the days touch.
		$list = ( new Intervals( $week, Exceptions::from_array( array() ), $zone ) )->absolute( $now, 14 )['intervals'];

		$this->assertSame( array( $this->ts( '2027-01-11 00:00' ), $this->ts( '2027-01-13 00:00' ) ), $list[0] );
		$this->assertCount( count( $list ), Live::labels( $list, $zone, 'H:i' ) );
	}

	public function test_soon_window_is_clamped(): void {
		$this->assertSame( 1800, Live::soon_window( 30 ) );
		$this->assertSame( 300, Live::soon_window( 4 ) );
		$this->assertSame( 300, Live::soon_window( -10 ) );
		$this->assertSame( 14400, Live::soon_window( 241 ) );
		$this->assertSame( 14400, Live::soon_window( 240 ) );
	}

	public function test_units(): void {
		$units = Live::units();
		$this->assertSame( array( 'h', 'min' ), array_keys( $units ) );
		$this->assertSame( 'h', $units['h'] );
		$this->assertSame( 'min', $units['min'] );
	}
}
