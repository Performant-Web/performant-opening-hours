<?php
/**
 * The weekly hours: seven days, each with up to three ranges (SPEC F1, §9 component 1).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Model;

use WP_Error;
use WP_Locale;

/**
 * Validates and holds the weekly hours. Times stay as the HH:MM strings the owner typed; no storage, no screen.
 *
 * Overnight ranges (To not after From) belong to the day they start. Their tail past midnight still
 * occupies the start of the same day for overlap checks, so "20:00–02:00" and "01:00–03:00" on one day clash.
 */
final class Week {

	public const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	public const MAX_RANGES = 3;

	private const TIME           = '/^([01]\d|2[0-3]):[0-5]\d$/';
	private const MINUTES_IN_DAY = 1440;

	/**
	 * Ranges by day key, each range a list of [ From, To ] strings.
	 *
	 * @var array<string, array<int, array<int, string>>>
	 */
	private array $days;

	/**
	 * Only from the validating constructors below.
	 *
	 * @param array<string, array<int, array<int, string>>> $days Already validated.
	 */
	private function __construct( array $days ) {
		$this->days = $days;
	}

	/**
	 * The default: every day closed.
	 *
	 * @return Week
	 */
	public static function closed(): Week {
		return new self( array_fill_keys( self::DAYS, array() ) );
	}

	/**
	 * Validates the stored or posted shape: day key => list of [ From, To ]. A missing day is closed.
	 *
	 * @param mixed $data The weekly hours as an array.
	 * @return Week|WP_Error
	 */
	public static function from_array( mixed $data ): Week|WP_Error {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'perfhours_week_invalid', __( 'The weekly hours must be a list of days.', 'performant-opening-hours' ) );
		}

		$days = array_fill_keys( self::DAYS, array() );
		foreach ( $data as $day => $ranges ) {
			if ( ! in_array( $day, self::DAYS, true ) ) {
				/* translators: %s: the unknown day key as typed. */
				return new WP_Error( 'perfhours_week_invalid', sprintf( __( 'Unknown day "%s". Use mon, tue, wed, thu, fri, sat or sun.', 'performant-opening-hours' ), (string) $day ) );
			}

			$checked = self::validate_ranges( $ranges, self::day_label( $day ), true );
			if ( $checked instanceof WP_Error ) {
				return $checked;
			}
			$days[ $day ] = $checked;
		}

		return new self( $days );
	}

	/**
	 * The hours in the shape from_array() accepts.
	 *
	 * @return array<string, array<int, array<int, string>>>
	 */
	public function to_array(): array {
		return $this->days;
	}

	/**
	 * The ranges of one day; an unknown day has none.
	 *
	 * @param string $day Day key, mon to sun.
	 * @return array<int, array<int, string>>
	 */
	public function ranges( string $day ): array {
		return $this->days[ $day ] ?? array();
	}

	/**
	 * Whether no day has a range.
	 *
	 * @return bool
	 */
	public function is_all_closed(): bool {
		return array_filter( $this->days ) === array();
	}

	/**
	 * Validates one day's ranges, for this class and for dated exceptions.
	 *
	 * @param mixed  $ranges The ranges as a list of [ From, To ].
	 * @param string $label  The day's name, used in every refusal.
	 * @param bool   $name_fields Whether a refusal about one From or To starts with that field's label (the weekly screen).
	 * @return array<int, array<int, string>>|WP_Error Normalised ranges, or a refusal naming the day or the field.
	 */
	public static function validate_ranges( mixed $ranges, string $label, bool $name_fields = false ): array|WP_Error {
		if ( ! is_array( $ranges ) ) {
			return self::refuse( $label, __( 'the ranges must be a list.', 'performant-opening-hours' ) );
		}
		if ( count( $ranges ) > self::MAX_RANGES ) {
			/* translators: %d: the most ranges allowed in a day. */
			return self::refuse( $label, sprintf( __( 'at most %d ranges a day.', 'performant-opening-hours' ), self::MAX_RANGES ) );
		}

		$checked  = array();
		$taken    = array();
		$position = 0;
		foreach ( $ranges as $key => $range ) {
			// The posted position (key) is the number on screen; a plain list counts from 1.
			$number = is_int( $key ) && $name_fields ? $key + 1 : ++$position;
			$pair   = self::validate_range( $range, $label, $name_fields ? $number : null );
			if ( $pair instanceof WP_Error ) {
				return $pair;
			}

			$parts = self::occupied( self::minutes( $pair[0] ), self::minutes( $pair[1] ) );
			foreach ( $parts as $part ) {
				foreach ( $taken as $other ) {
					if ( $part[0] < $other[1] && $other[0] < $part[1] ) {
						return self::refuse( $label, __( 'two of its ranges overlap.', 'performant-opening-hours' ) );
					}
				}
			}

			$taken     = array_merge( $taken, $parts );
			$checked[] = $pair;
		}

		return $checked;
	}

	/**
	 * The name of one From or To field, for its aria-label and for refusals about it.
	 *
	 * @param string $day_name The day's name.
	 * @param string $part     The word From or To, translated.
	 * @param int    $number   The range's position on the screen, 1 to 3.
	 * @return string
	 */
	public static function field_label( string $day_name, string $part, int $number ): string {
		/* translators: 1: day name, 2: From or To, 3: range number. */
		return sprintf( __( '%1$s, %2$s, range %3$d', 'performant-opening-hours' ), $day_name, $part, $number );
	}

	/**
	 * Checks one [ From, To ] pair: HH:MM, 24:00 only as a To, and no 00:00–00:00.
	 *
	 * @param mixed    $range  The pair.
	 * @param string   $label  The day's name.
	 * @param int|null $number The range's number on the screen, or null to name only the day.
	 * @return array<int, string>|WP_Error
	 */
	private static function validate_range( mixed $range, string $label, ?int $number = null ): array|WP_Error {
		if ( ! is_array( $range ) || count( $range ) !== 2 ) {
			return self::refuse( $label, __( 'each range needs a From and a To.', 'performant-opening-hours' ) );
		}

		$from       = $range[0] ?? null;
		$to         = $range[1] ?? null;
		$from_label = null === $number ? $label : self::field_label( $label, __( 'From', 'performant-opening-hours' ), $number );
		$to_label   = null === $number ? $label : self::field_label( $label, __( 'To', 'performant-opening-hours' ), $number );
		if ( ! self::is_time( $from, false ) ) {
			return self::refuse( $from_label, __( 'the From time must be HH:MM, such as 09:00.', 'performant-opening-hours' ) );
		}
		if ( ! self::is_time( $to, true ) ) {
			return self::refuse( $to_label, __( 'the To time must be HH:MM, such as 17:00, or 24:00.', 'performant-opening-hours' ) );
		}
		if ( '00:00' === $from && '00:00' === $to ) {
			return self::refuse( $label, __( 'Use 00:00 to 24:00 for a full day.', 'performant-opening-hours' ) );
		}

		return array( $from, $to );
	}

	/**
	 * Whether a value is a time the owner may type. 24:00 is allowed only as a To.
	 *
	 * @param mixed $value        The value.
	 * @param bool  $allow_24_00  Whether 24:00 is allowed.
	 * @return bool
	 */
	private static function is_time( mixed $value, bool $allow_24_00 ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		if ( $allow_24_00 && '24:00' === $value ) {
			return true;
		}
		return 1 === preg_match( self::TIME, $value );
	}

	/**
	 * Minutes after midnight of an HH:MM string; 24:00 is 1440.
	 *
	 * @param string $time A checked time.
	 * @return int
	 */
	private static function minutes( string $time ): int {
		list( $hours, $minutes ) = explode( ':', $time );
		return (int) $hours * 60 + (int) $minutes;
	}

	/**
	 * The part of one day a range occupies: an overnight range also takes the start of the same day.
	 *
	 * @param int $from Minutes of the From.
	 * @param int $to   Minutes of the To.
	 * @return array<int, array<int, int>>
	 */
	private static function occupied( int $from, int $to ): array {
		if ( $to > $from ) {
			return array( array( $from, $to ) );
		}
		return array( array( $from, self::MINUTES_IN_DAY ), array( 0, $to ) );
	}

	/**
	 * The day's name in the site's language, for messages.
	 *
	 * @param string $day Day key, mon to sun.
	 * @return string
	 */
	private static function day_label( string $day ): string {
		global $wp_locale;

		$index = array_search( $day, self::DAYS, true );
		if ( false === $index || ! $wp_locale instanceof WP_Locale ) {
			return $day;
		}
		// WordPress counts weekdays from Sunday, 0; our list starts at Monday.
		return $wp_locale->get_weekday( ( $index + 1 ) % 7 );
	}

	/**
	 * A refusal that names the day and the problem.
	 *
	 * @param string $label  The day's name.
	 * @param string $detail What is wrong, already translated.
	 * @return WP_Error
	 */
	private static function refuse( string $label, string $detail ): WP_Error {
		/* translators: 1: the day's name, 2: what is wrong with its hours. */
		return new WP_Error( 'perfhours_week_invalid', sprintf( __( '%1$s: %2$s', 'performant-opening-hours' ), $label, $detail ) );
	}
}
