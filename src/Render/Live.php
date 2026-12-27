<?php
/**
 * The extra data for the v0.2 live features: day windows, interval texts, units and the soon window
 * (SPEC §9b component 17, F8, F9, F10).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Render;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds plain arrays for the renderers to encode; prints nothing. The server writes every text and
 * window in the site's time zone, so the visitor's script only compares its clock and picks a string (P4, P5).
 * The intervals come from Time\Intervals::absolute(), already sorted and joined where they touch.
 */
final class Live {

	/** Seconds from the visitor's clock after which the long form (with the weekday) is used (§15 Q7). */
	public const LONG_AFTER = 43200;

	/** How many site-local dates the day windows cover. */
	public const DAYS = 14;

	/** The longest text written for one start or end. */
	public const MAX_CHARS = 24;

	/** The soon window's bounds, in minutes. */
	private const SOON_MIN = 5;
	private const SOON_MAX = 240;

	/**
	 * One [start, end, row] per site-local date from today: midnight to the next midnight, and the row in the table.
	 *
	 * @param int          $now           Unix time.
	 * @param int          $start_of_week The table's first weekday, 0 = Sunday (get_option( 'start_of_week' )).
	 * @param DateTimeZone $zone          The site's time zone, wp_timezone().
	 * @return list<array{0:int,1:int,2:int}>
	 */
	public static function days( int $now, int $start_of_week, DateTimeZone $zone ): array {
		$first = ( ( $start_of_week % 7 ) + 7 ) % 7;
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->format( 'Y-m-d' );
		$date  = self::midnight( $today, $zone );

		$out = array();
		for ( $i = 0; $i < self::DAYS; $i++ ) {
			$next  = self::midnight( $date->modify( '+1 day' )->format( 'Y-m-d' ), $zone );
			$out[] = array(
				$date->getTimestamp(),
				$next->getTimestamp(),
				( (int) $date->format( 'w' ) - $first + 7 ) % 7,
			);
			$date  = $next;
		}
		return $out;
	}

	/**
	 * The start and end texts of each interval, in the same order: [ [startShort, startLong], [endShort, endLong] ].
	 *
	 * Midnight prints in the time format as it comes (§15 Q5). Each string is cut to MAX_CHARS characters.
	 *
	 * @param array<int, array<int, int>> $intervals   The intervals from Intervals::absolute().
	 * @param DateTimeZone                $zone        The site's time zone, wp_timezone().
	 * @param string                      $time_format The site's time format, get_option( 'time_format' ).
	 * @return list<array{0:array{0:string,1:string},1:array{0:string,1:string}}>
	 */
	public static function labels( array $intervals, DateTimeZone $zone, string $time_format ): array {
		$out = array();
		foreach ( $intervals as $interval ) {
			$out[] = array(
				self::texts( (int) $interval[0], $zone, $time_format ),
				self::texts( (int) $interval[1], $zone, $time_format ),
			);
		}
		return $out;
	}

	/**
	 * The short unit words for the countdown, for data-perfhours-units.
	 *
	 * @return array{h: string, min: string}
	 */
	public static function units(): array {
		return array(
			'h'   => _x( 'h', 'hours, short', 'performant-opening-hours' ),
			'min' => _x( 'min', 'minutes, short', 'performant-opening-hours' ),
		);
	}

	/**
	 * The soon window in seconds; the minutes are clamped to 5–240 to guard filtered or bad data.
	 *
	 * @param int $minutes The stored minutes.
	 * @return int
	 */
	public static function soon_window( int $minutes ): int {
		return max( self::SOON_MIN, min( self::SOON_MAX, $minutes ) ) * 60;
	}

	/**
	 * The short and long text of one moment.
	 *
	 * @param int          $timestamp   Unix time.
	 * @param DateTimeZone $zone        The site's time zone.
	 * @param string       $time_format The site's time format.
	 * @return array{0:string,1:string}
	 */
	private static function texts( int $timestamp, DateTimeZone $zone, string $time_format ): array {
		$short = (string) wp_date( $time_format, $timestamp, $zone );
		$long  = (string) wp_date( 'D', $timestamp, $zone ) . ' ' . $short;
		return array( self::cut( $short ), self::cut( $long ) );
	}

	/**
	 * A string cut to MAX_CHARS characters.
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function cut( string $text ): string {
		return mb_substr( $text, 0, self::MAX_CHARS );
	}

	/**
	 * 00:00 of a date in the zone; a skipped midnight becomes the moment the clocks jumped.
	 *
	 * @param string       $ymd  The date, Y-m-d.
	 * @param DateTimeZone $zone The zone.
	 * @return DateTimeImmutable
	 */
	private static function midnight( string $ymd, DateTimeZone $zone ): DateTimeImmutable {
		return new DateTimeImmutable( $ymd . ' 00:00:00', $zone );
	}
}
