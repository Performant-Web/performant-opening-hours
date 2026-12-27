<?php
/**
 * Render\Live::labels(): the "Open until" and "Opens" texts of each interval (SPEC F10, P4).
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
class LabelsTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	protected function tearDown(): void {
		remove_all_filters( 'gettext' );
		$GLOBALS['wp_locale']->init();
		parent::tearDown();
	}

	private function ts( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( self::ZONE ) ) )->getTimestamp();
	}

	private function labels( array $week, array $exceptions, string $now, string $format ): array {
		$w = Week::from_array( $week );
		$e = Exceptions::from_array( $exceptions );
		$this->assertNotWPError( $w );
		$this->assertNotWPError( $e );
		$zone = new DateTimeZone( self::ZONE );
		$list = ( new Intervals( $w, $e, $zone ) )->absolute( $this->ts( $now ), 14 )['intervals'];
		return Live::labels( $list, $zone, $format );
	}

	public function test_short_and_long_forms(): void {
		$week = array( 'mon' => array( array( '09:00', '17:00' ) ) );

		$h24 = $this->labels( $week, array(), '2027-01-11 08:00', 'H:i' );
		$this->assertSame( array( array( '09:00', 'Mon 09:00' ), array( '17:00', 'Mon 17:00' ) ), $h24[0] );

		$h12 = $this->labels( $week, array(), '2027-01-11 08:00', 'g:i a' );
		$this->assertSame( array( array( '9:00 am', 'Mon 9:00 am' ), array( '5:00 pm', 'Mon 5:00 pm' ) ), $h12[0] );
		$this->assertCount( 2, $h12, 'Two Mondays in the 14-day window.' );
	}

	public function test_day_name_comes_from_the_site_language(): void {
		add_filter(
			'gettext',
			static fn( string $translation, string $text, string $domain ): string => ( 'default' === $domain && 'Mon' === $text ) ? 'Mo.' : $translation,
			10,
			3
		);
		$GLOBALS['wp_locale']->init();

		$out = $this->labels( array( 'mon' => array( array( '09:00', '17:00' ) ) ), array(), '2027-01-11 08:00', 'H:i' );
		$this->assertSame( 'Mo. 09:00', $out[0][0][1] );
	}

	public function test_overnight_end_is_on_saturday(): void {
		$out = $this->labels( array( 'fri' => array( array( '22:00', '02:00' ) ) ), array(), '2027-01-08 12:00', 'H:i' );
		$this->assertSame( array( array( '22:00', 'Fri 22:00' ), array( '02:00', 'Sat 02:00' ) ), $out[0] );
	}

	public function test_touching_days_end_at_the_end_of_the_run(): void {
		$week = array(
			'mon' => array( array( '00:00', '24:00' ) ),
			'tue' => array( array( '00:00', '24:00' ) ),
		);
		$out  = $this->labels( $week, array(), '2027-01-11 12:00', 'H:i' );
		$this->assertSame( array( array( '00:00', 'Mon 00:00' ), array( '00:00', 'Wed 00:00' ) ), $out[0] );
		$this->assertCount( 2, $out );
	}

	public function test_closure_moves_the_next_start(): void {
		$week = array_fill_keys( Week::DAYS, array( array( '09:00', '17:00' ) ) );
		$ex   = array(
			array(
				'from'   => '2027-01-12',
				'to'     => '2027-01-13',
				'closed' => true,
			),
		);
		$out  = $this->labels( $week, $ex, '2027-01-11 18:00', 'H:i' );
		$this->assertSame( array( '09:00', 'Thu 09:00' ), $out[0][0] );
	}

	public function test_midnight_prints_in_the_time_format(): void {
		$out = $this->labels( array( 'sat' => array( array( '18:00', '00:00' ) ) ), array(), '2027-01-09 12:00', 'H:i' );
		$this->assertSame( array( '00:00', 'Sun 00:00' ), $out[0][1] );
	}

	public function test_largest_input_is_inside_the_budget(): void {
		$week = array_fill_keys( Week::DAYS, array( array( '01:00', '02:00' ), array( '03:00', '04:00' ), array( '05:00', '06:00' ) ) );
		$out  = $this->labels( $week, array(), '2027-01-11 00:00', '\O\p\e\n\s \a\t \t\h\e \h\o\u\r H:i' );
		$this->assertLessThanOrEqual( 42, count( $out ) );
		$this->assertGreaterThan( 0, count( $out ) );
		foreach ( $out as $pair ) {
			foreach ( array_merge( $pair[0], $pair[1] ) as $text ) {
				$this->assertLessThanOrEqual( Live::MAX_CHARS, mb_strlen( $text ) );
			}
		}
		$this->assertSame( array(), Live::labels( array(), new DateTimeZone( self::ZONE ), 'H:i' ) );
	}
}
