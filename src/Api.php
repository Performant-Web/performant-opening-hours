<?php
/**
 * The public functions' implementation (SPEC F5, F3, §9 component 12).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Render\Conditional;
use Performant\OpeningHours\Render\Table;
use Performant\OpeningHours\Schema\Specification;
use Performant\OpeningHours\Time\Intervals;

/**
 * What other plugins and themes call. Every method reads through Store, so the perfhours_hours filter applies.
 */
final class Api {

	/**
	 * One entry per date, for code that wants the hours as data.
	 *
	 * @param string $from A Y-m-d date; anything else means today.
	 * @param int    $days How many dates; kept to 1..366.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_hours( string $from = 'today', int $days = 7 ): array {
		return self::intervals( new Store() )->dates( $from, $days );
	}

	/**
	 * Whether the site is open at a moment. Never prints; for code that is not page-cached.
	 *
	 * @param int|null $timestamp Unix time; null means now.
	 * @return bool
	 */
	public static function is_open( ?int $timestamp = null ): bool {
		return self::intervals( new Store() )->is_open_at( $timestamp ?? time() );
	}

	/**
	 * The openingHoursSpecification list, whether or not the owner turned the JSON-LD output on.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_specification(): array {
		$store = new Store();
		return Specification::build( $store->week(), $store->exceptions(), ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) );
	}

	/**
	 * The same markup as the block and the shortcode.
	 *
	 * @param array<string, mixed> $args label, exceptions (bool, default true); highlight, soon, countdown, until (bool, default false).
	 * @return string
	 */
	public static function render( array $args = array() ): string {
		return Table::render(
			array(
				'label'      => (bool) ( $args['label'] ?? true ),
				'exceptions' => (bool) ( $args['exceptions'] ?? true ),
				'highlight'  => (bool) ( $args['highlight'] ?? false ),
				'soon'       => (bool) ( $args['soon'] ?? false ),
				'countdown'  => (bool) ( $args['countdown'] ?? false ),
				'until'      => (bool) ( $args['until'] ?? false ),
			)
		);
	}

	/**
	 * Content that shows in the visitor's browser only when open or only when closed (SPEC F7).
	 *
	 * @param string $state   open or closed.
	 * @param string $content The calling code's HTML.
	 * @return string
	 */
	public static function render_if( string $state, string $content ): string {
		return Conditional::render( $state, $content, time() );
	}

	/**
	 * Intervals for the stored hours in the site's time zone.
	 *
	 * @param Store $store The settings.
	 * @return Intervals
	 */
	private static function intervals( Store $store ): Intervals {
		return new Intervals( $store->week(), $store->exceptions(), wp_timezone() );
	}
}
