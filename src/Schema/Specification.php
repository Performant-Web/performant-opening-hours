<?php
/**
 * The openingHoursSpecification list (SPEC F5, §9 component 10).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Schema;

use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Week;

/**
 * Builds the schema.org list from the week and the exceptions. Pure: no WordPress state, no query, no output.
 */
final class Specification {

	private const DAY_NAMES = array(
		'mon' => 'Monday',
		'tue' => 'Tuesday',
		'wed' => 'Wednesday',
		'thu' => 'Thursday',
		'fri' => 'Friday',
		'sat' => 'Saturday',
		'sun' => 'Sunday',
	);

	private const TYPE = 'OpeningHoursSpecification';

	/**
	 * The entries: weekly first, then the current and upcoming exceptions.
	 *
	 * @param Week       $week       The weekly hours.
	 * @param Exceptions $exceptions The dated exceptions.
	 * @param string     $today      Today in the site's time zone, Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build( Week $week, Exceptions $exceptions, string $today ): array {
		return array_merge( self::weekly( $week ), self::dated( $exceptions, $today ) );
	}

	/**
	 * One entry per distinct opens/closes pair, listing the days that have it.
	 *
	 * @param Week $week The weekly hours.
	 * @return array<int, array<string, mixed>>
	 */
	private static function weekly( Week $week ): array {
		$groups = array();
		foreach ( self::DAY_NAMES as $key => $name ) {
			foreach ( $week->ranges( $key ) as $range ) {
				$opens  = $range[0];
				$closes = self::closes( $range[1] );
				$id     = $opens . '|' . $closes;
				if ( ! isset( $groups[ $id ] ) ) {
					$groups[ $id ] = array(
						'first'  => array_search( $key, array_keys( self::DAY_NAMES ), true ),
						'opens'  => $opens,
						'closes' => $closes,
						'days'   => array(),
					);
				}
				$groups[ $id ]['days'][ $key ] = $name;
			}
		}

		usort(
			$groups,
			static fn( array $a, array $b ): int => array( $a['first'], $a['opens'] ) <=> array( $b['first'], $b['opens'] )
		);

		return array_map(
			static fn( array $group ): array => array(
				'@type'     => self::TYPE,
				'dayOfWeek' => array_values( $group['days'] ),
				'opens'     => $group['opens'],
				'closes'    => $group['closes'],
			),
			$groups
		);
	}

	/**
	 * Entries for the exceptions that have not ended, by From ascending.
	 *
	 * @param Exceptions $exceptions The dated exceptions.
	 * @param string     $today      Today, Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	private static function dated( Exceptions $exceptions, string $today ): array {
		$entries = array();
		foreach ( $exceptions->upcoming( $today ) as $item ) {
			$ranges = $item['closed'] ? array( array( '00:00', '00:00' ) ) : $item['ranges'];
			foreach ( $ranges as $range ) {
				$entries[] = array(
					'@type'        => self::TYPE,
					'opens'        => $range[0],
					'closes'       => $item['closed'] ? '00:00' : self::closes( $range[1] ),
					'validFrom'    => $item['from'],
					'validThrough' => $item['to'],
				);
			}
		}
		return $entries;
	}

	/**
	 * A To as schema.org's closes: 24:00 has no valid form, so it is 23:59.
	 *
	 * @param string $to The To time.
	 * @return string
	 */
	private static function closes( string $to ): string {
		return '24:00' === $to ? '23:59' : $to;
	}
}
