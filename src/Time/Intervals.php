<?php
/**
 * Dates, ranges and absolute intervals in the site's time zone (SPEC §9 component 4, F4).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Time;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Week;

/**
 * Turns the week and the exceptions into per-date ranges and absolute [start, end] Unix intervals.
 *
 * Pure logic: the models and the time zone are passed in, nothing is read from WordPress.
 * An exception replaces the week for its dates. An overnight range belongs to the date it starts on,
 * so a closed exception on the next date does not shorten it.
 */
final class Intervals {

	public const MAX_DAYS = 366;

	/**
	 * The weekly hours.
	 *
	 * @var Week
	 */
	private Week $week;

	/**
	 * The dated exceptions.
	 *
	 * @var Exceptions
	 */
	private Exceptions $exceptions;

	/**
	 * The site's time zone.
	 *
	 * @var DateTimeZone
	 */
	private DateTimeZone $tz;

	/**
	 * Takes the models and the zone; no WordPress state is read.
	 *
	 * @param Week         $week       The weekly hours.
	 * @param Exceptions   $exceptions The dated exceptions.
	 * @param DateTimeZone $tz         The site's time zone, wp_timezone().
	 */
	public function __construct( Week $week, Exceptions $exceptions, DateTimeZone $tz ) {
		$this->week       = $week;
		$this->exceptions = $exceptions;
		$this->tz         = $tz;
	}

	/**
	 * The ranges that apply on a date: the exception's (none when closed), otherwise the week's.
	 *
	 * @param string $ymd The date, Y-m-d.
	 * @return array<int, array<int, string>> List of [ From, To ].
	 */
	public function ranges_for( string $ymd ): array {
		$exception = $this->exceptions->for_date( $ymd );
		if ( null !== $exception ) {
			return $exception['closed'] ? array() : $exception['ranges'];
		}

		$day = Week::DAYS[ (int) $this->midnight( $ymd )->format( 'N' ) - 1 ];
		return $this->week->ranges( $day );
	}

	/**
	 * One entry per date from $from, for the public hours function.
	 *
	 * @param string $from A Y-m-d date, or anything else (such as 'today') for today.
	 * @param int    $days How many dates, 1 to 366.
	 * @return array<int, array<string, mixed>>
	 */
	public function dates( string $from, int $days ): array {
		$days = max( 1, min( self::MAX_DAYS, $days ) );
		$date = $this->is_date( $from ) ? $this->midnight( $from ) : $this->midnight( $this->today( time() ) );

		$out = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$ymd       = $date->modify( "+$i days" )->format( 'Y-m-d' );
			$exception = $this->exceptions->for_date( $ymd );
			$ranges    = array();
			foreach ( $this->ranges_for( $ymd ) as $range ) {
				$ranges[] = array(
					'open'  => $range[0],
					'close' => $range[1],
				);
			}
			$out[] = array(
				'date'      => $ymd,
				'ranges'    => $ranges,
				'exception' => null === $exception ? null : array( 'note' => $exception['note'] ),
			);
		}
		return $out;
	}

	/**
	 * The open intervals still to come, merged and sorted, for the label to carry.
	 *
	 * @param int $now  Unix time.
	 * @param int $days How many dates from today to cover.
	 * @return array{intervals: list<array{0:int,1:int}>, until: int}
	 */
	public function absolute( int $now, int $days = 14 ): array {
		$days  = max( 1, min( self::MAX_DAYS, $days ) );
		$today = $this->midnight( $this->today( $now ) );

		$found = array();
		for ( $i = -1; $i < $days; $i++ ) {
			$date = $today->modify( "$i days" );
			$ymd  = $date->format( 'Y-m-d' );
			foreach ( $this->ranges_for( $ymd ) as $range ) {
				$start = $this->resolve( $ymd, $range[0] );
				$end   = $this->resolve( $ymd, $range[1], '00:00' === $range[1] || '24:00' === $range[1] || $range[1] <= $range[0] );
				if ( $end > $start && $end > $now ) {
					$found[] = array( $start, $end );
				}
			}
		}

		return array(
			'intervals' => $this->merge( $found ),
			'until'     => $today->modify( "+$days days" )->getTimestamp(),
		);
	}

	/**
	 * Whether a moment falls inside the open intervals.
	 *
	 * @param int $timestamp Unix time.
	 * @return bool
	 */
	public function is_open_at( int $timestamp ): bool {
		foreach ( $this->absolute( $timestamp, 2 )['intervals'] as $interval ) {
			if ( $interval[0] <= $timestamp && $timestamp < $interval[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Unix time of a wall-clock time on a date. 24:00 or $next_day means the following date.
	 *
	 * A time inside a skipped hour becomes the moment the clocks jumped; a repeated time is the first one.
	 *
	 * @param string $ymd      The date, Y-m-d.
	 * @param string $time     HH:MM, or 24:00.
	 * @param bool   $next_day Whether the time is on the date after $ymd.
	 * @return int
	 */
	private function resolve( string $ymd, string $time, bool $next_day = false ): int {
		$date = $this->midnight( $ymd );
		if ( $next_day ) {
			$date = $date->modify( '+1 day' );
		}
		$time = '24:00' === $time ? '00:00' : $time;
		$at   = new DateTimeImmutable( $date->format( 'Y-m-d' ) . ' ' . $time, $this->tz );

		if ( $at->format( 'H:i' ) === $time ) {
			return $at->getTimestamp();
		}

		// PHP shifted the time forward past a gap; use the moment the gap ended instead.
		$stamp = $at->getTimestamp();
		$gap   = $stamp;
		foreach ( $this->tz->getTransitions( $stamp - 86400, $stamp ) as $i => $transition ) {
			if ( $i > 0 && $transition['ts'] <= $stamp ) {
				$gap = $transition['ts'];
			}
		}
		return $gap;
	}

	/**
	 * Sorts and joins overlapping or touching intervals.
	 *
	 * @param array<int, array<int, int>> $found Unsorted intervals.
	 * @return list<array{0:int,1:int}>
	 */
	private function merge( array $found ): array {
		sort( $found );
		$merged = array();
		foreach ( $found as $interval ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $interval[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $interval[1] );
			} else {
				$merged[] = array( $interval[0], $interval[1] );
			}
		}
		return $merged;
	}

	/**
	 * Today's date in the zone.
	 *
	 * @param int $now Unix time.
	 * @return string Y-m-d.
	 */
	private function today( int $now ): string {
		return ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $this->tz )->format( 'Y-m-d' );
	}

	/**
	 * 00:00 of a date in the zone.
	 *
	 * @param string $ymd The date, Y-m-d.
	 * @return DateTimeImmutable
	 */
	private function midnight( string $ymd ): DateTimeImmutable {
		return new DateTimeImmutable( $ymd . ' 00:00:00', $this->tz );
	}

	/**
	 * Whether a string is a real Y-m-d date.
	 *
	 * @param string $value The string.
	 * @return bool
	 */
	private function is_date( string $value ): bool {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $this->tz );
		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}
}
