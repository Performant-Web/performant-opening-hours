<?php
/**
 * The hours table, the upcoming exceptions and the shared wrapper (SPEC F3, §9 component 5).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Render;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Assets\LiveScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Schema\Output;
use WP_Locale;

/**
 * The markup the block, the shortcode and perfhours_render() all print. Plain elements, no inline styles,
 * so it takes the theme's styles (P3).
 */
final class Table {

	/** How many days, from today, the exceptions list covers. */
	private const WINDOW_DAYS = 60;

	/**
	 * Formats a wall-clock time on this date. Mid-January has no time zone change anywhere we know of,
	 * so every HH:MM exists on it and reads as typed.
	 */
	private const REFERENCE_DATE = '2001-01-15';

	/**
	 * The wrapper with the label, the table and the exceptions; '' when there are no hours to show.
	 *
	 * @param array<string, mixed> $args label, exceptions (default true); highlight, soon, countdown, until (default false).
	 * @return string
	 */
	public static function render( array $args ): string {
		$show_label      = (bool) ( $args['label'] ?? true );
		$show_exceptions = (bool) ( $args['exceptions'] ?? true );
		$highlight       = (bool) ( $args['highlight'] ?? false );
		$options         = array(
			'soon'      => (bool) ( $args['soon'] ?? false ),
			'countdown' => (bool) ( $args['countdown'] ?? false ),
			'until'     => (bool) ( $args['until'] ?? false ),
		);

		$zone     = wp_timezone();
		$store    = new Store();
		$week     = $store->week();
		$upcoming = self::upcoming( $store, $zone );

		if ( $week->is_all_closed() && ! self::any_hours( $upcoming ) ) {
			return '';
		}

		$html = '<div class="perfhours">';
		if ( $show_label ) {
			$html .= Label::render( time(), $options );
		}
		$html .= self::table( $week, $zone, $highlight );
		if ( $highlight ) {
			LiveScript::enqueue_highlight();
		}
		if ( $show_exceptions && array() !== $upcoming ) {
			$html .= self::exceptions_list( $upcoming, $zone );
		}
		Output::mark();
		return $html . '</div>';
	}

	/**
	 * Seven rows, starting from the site's first day of the week.
	 *
	 * @param Week         $week The weekly hours.
	 * @param DateTimeZone $zone The site's time zone.
	 * @param bool         $highlight Whether to carry the day windows for the current-day highlight (F8).
	 * @return string
	 */
	private static function table( Week $week, DateTimeZone $zone, bool $highlight ): string {
		global $wp_locale;

		$start = absint( get_option( 'start_of_week', 1 ) );
		$rows  = '';
		for ( $i = 0; $i < 7; $i++ ) {
			// WordPress counts weekdays from Sunday, 0; Week::DAYS starts at Monday.
			$weekday = ( $start + $i ) % 7;
			$key     = Week::DAYS[ ( $weekday + 6 ) % 7 ];
			$name    = $wp_locale instanceof WP_Locale ? $wp_locale->get_weekday( $weekday ) : $key;

			$rows .= sprintf(
				'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
				esc_html( $name ),
				esc_html( self::ranges_text( $week->ranges( $key ), $zone ) )
			);
		}
		$caption = '<caption class="screen-reader-text">' . esc_html__( 'Opening hours', 'performant-opening-hours' ) . '</caption>';
		$data    = $highlight
			? ' data-perfhours-days="' . esc_attr( (string) wp_json_encode( Live::days( time(), $start, $zone ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ) . '"'
			: '';
		return '<table class="perfhours-table"' . $data . '>' . $caption . '<tbody>' . $rows . '</tbody></table>';
	}

	/**
	 * The list of exceptions in the window, each with its dates, hours, note and expiry.
	 *
	 * @param array<int, array<string, mixed>> $items The exceptions, by From ascending.
	 * @param DateTimeZone                     $zone  The site's time zone.
	 * @return string
	 */
	private static function exceptions_list( array $items, DateTimeZone $zone ): string {
		$html = '<ul class="perfhours-exceptions">';
		foreach ( $items as $item ) {
			$hours = $item['closed'] ? __( 'Closed', 'performant-opening-hours' ) : self::ranges_text( $item['ranges'], $zone );
			$note  = '' === $item['note'] ? '' : sprintf( ' <span class="perfhours-exception-note">%s</span>', esc_html( $item['note'] ) );

			$html .= sprintf(
				'<li data-perfhours-expires="%1$s"><span class="perfhours-exception-dates">%2$s</span>: <span class="perfhours-exception-hours">%3$s</span>%4$s</li>',
				esc_attr( (string) self::expires( $item['to'], $zone ) ),
				esc_html( self::dates_text( $item['from'], $item['to'], $zone ) ),
				esc_html( $hours ),
				$note
			);
		}
		return $html . '</ul>';
	}

	/**
	 * Exceptions whose span includes any date from today to today + 59, by From ascending.
	 *
	 * @param Store        $store The settings.
	 * @param DateTimeZone $zone  The site's time zone.
	 * @return array<int, array<string, mixed>>
	 */
	private static function upcoming( Store $store, DateTimeZone $zone ): array {
		$today = new DateTimeImmutable( 'today', $zone );
		$last  = $today->modify( '+' . ( self::WINDOW_DAYS - 1 ) . ' days' )->format( 'Y-m-d' );

		return array_values(
			array_filter(
				$store->exceptions()->upcoming( $today->format( 'Y-m-d' ) ),
				static fn( array $item ): bool => $item['from'] <= $last
			)
		);
	}

	/**
	 * Whether any of the exceptions opens.
	 *
	 * @param array<int, array<string, mixed>> $items The exceptions.
	 * @return bool
	 */
	private static function any_hours( array $items ): bool {
		foreach ( $items as $item ) {
			if ( ! $item['closed'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One cell's text: "Closed", "Open 24 hours" or the ranges separated by ", ".
	 *
	 * @param array<int, array<int, string>> $ranges The day's ranges.
	 * @param DateTimeZone                   $zone   The site's time zone.
	 * @return string
	 */
	private static function ranges_text( array $ranges, DateTimeZone $zone ): string {
		if ( array() === $ranges ) {
			return __( 'Closed', 'performant-opening-hours' );
		}
		if ( array( array( '00:00', '24:00' ) ) === $ranges ) {
			return __( 'Open 24 hours', 'performant-opening-hours' );
		}

		$parts = array();
		foreach ( $ranges as $range ) {
			$text = self::time_text( $range[0], $zone ) . ' – ' . self::time_text( $range[1], $zone );
			// An overnight range: To not after From. 24:00 ends on the same day, so it is never one.
			if ( '24:00' !== $range[1] && $range[1] <= $range[0] ) {
				/* translators: %s: a time range that ends after midnight, such as "22:00 – 02:00". */
				$text = sprintf( __( '%s (next day)', 'performant-opening-hours' ), $text );
			}
			$parts[] = $text;
		}
		return implode( ', ', $parts );
	}

	/**
	 * An HH:MM time in the site's time format; 24:00 reads as midnight.
	 *
	 * @param string       $time The time, HH:MM.
	 * @param DateTimeZone $zone The site's time zone.
	 * @return string
	 */
	private static function time_text( string $time, DateTimeZone $zone ): string {
		$time   = '24:00' === $time ? '00:00' : $time;
		$moment = new DateTimeImmutable( self::REFERENCE_DATE . ' ' . $time, $zone );
		return (string) wp_date( (string) get_option( 'time_format' ), $moment->getTimestamp(), $zone );
	}

	/**
	 * One date, or "From – To", in the site's date format.
	 *
	 * @param string       $from First date, Y-m-d.
	 * @param string       $to   Last date, Y-m-d.
	 * @param DateTimeZone $zone The site's time zone.
	 * @return string
	 */
	private static function dates_text( string $from, string $to, DateTimeZone $zone ): string {
		$text = self::date_text( $from, $zone );
		return $from === $to ? $text : $text . ' – ' . self::date_text( $to, $zone );
	}

	/**
	 * A Y-m-d date in the site's date format.
	 *
	 * @param string       $ymd  The date.
	 * @param DateTimeZone $zone The site's time zone.
	 * @return string
	 */
	private static function date_text( string $ymd, DateTimeZone $zone ): string {
		// Noon, so no time zone change near midnight can move it to another day.
		$moment = new DateTimeImmutable( $ymd . ' 12:00', $zone );
		return (string) wp_date( (string) get_option( 'date_format' ), $moment->getTimestamp(), $zone );
	}

	/**
	 * The Unix time of 00:00 on the day after a date, when the script hides the exception (SPEC F4).
	 *
	 * @param string       $ymd  The exception's last date.
	 * @param DateTimeZone $zone The site's time zone.
	 * @return int
	 */
	private static function expires( string $ymd, DateTimeZone $zone ): int {
		return ( new DateTimeImmutable( $ymd, $zone ) )->modify( '+1 day' )->getTimestamp();
	}
}
