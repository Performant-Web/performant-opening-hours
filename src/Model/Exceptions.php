<?php
/**
 * The dated exceptions: holidays and vacations (SPEC F2, §9 component 2).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Model;

use DateTimeImmutable;
use WP_Error;

/**
 * Validates and holds the dated exceptions, sorted by From then To. No storage, no screen.
 *
 * Nothing is ever dropped on its own: past exceptions stay until remove() is called (Must never 8).
 * Instances do not change; add() and remove() return a new one.
 */
final class Exceptions {

	public const MAX = 200;

	public const MAX_NOTE = 120;

	/**
	 * Exceptions sorted by from, then to. Each: from, to, closed, ranges, note.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $items;

	/**
	 * Only from the validating constructors below.
	 *
	 * @param array<int, array<string, mixed>> $items Already validated and sorted.
	 */
	private function __construct( array $items ) {
		$this->items = $items;
	}

	/**
	 * Validates the stored shape: a list of exceptions. Anything wrong refuses the whole list.
	 *
	 * @param mixed $data The exceptions as a list.
	 * @return Exceptions|WP_Error
	 */
	public static function from_array( mixed $data ): Exceptions|WP_Error {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'perfhours_exceptions_invalid', __( 'The exceptions must be a list.', 'performant-opening-hours' ) );
		}

		$result = new self( array() );
		foreach ( $data as $exception ) {
			$result = $result->add( $exception );
			if ( $result instanceof WP_Error ) {
				return $result;
			}
		}
		return $result;
	}

	/**
	 * The exceptions in the shape from_array() accepts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function to_array(): array {
		return $this->items;
	}

	/**
	 * How many exceptions are held.
	 *
	 * @return int
	 */
	public function count(): int {
		return count( $this->items );
	}

	/**
	 * Adds one exception, or refuses it.
	 *
	 * @param mixed $exception An array with from, to (optional), closed, ranges and note.
	 * @return Exceptions|WP_Error A new set, or a refusal naming the field.
	 */
	public function add( mixed $exception ): Exceptions|WP_Error {
		$checked = self::validate( $exception );
		if ( $checked instanceof WP_Error ) {
			return $checked;
		}

		if ( count( $this->items ) >= self::MAX ) {
			return new WP_Error(
				'perfhours_exception_cap',
				/* translators: %d: the most exceptions allowed. */
				sprintf( __( 'You have %d exceptions, the most allowed. Remove past exceptions to add more.', 'performant-opening-hours' ), self::MAX )
			);
		}

		foreach ( $this->items as $existing ) {
			if ( $checked['from'] <= $existing['to'] && $existing['from'] <= $checked['to'] ) {
				return new WP_Error(
					'perfhours_exception_overlap',
					/* translators: %s: the dates of the exception already saved. */
					sprintf( __( 'Dates: these dates are already in the exception for %s. Change that one or pick other dates.', 'performant-opening-hours' ), self::describe( $existing ) )
				);
			}
		}

		$items   = $this->items;
		$items[] = $checked;
		usort(
			$items,
			static fn( array $a, array $b ): int => array( $a['from'], $a['to'] ) <=> array( $b['from'], $b['to'] )
		);
		return new self( $items );
	}

	/**
	 * Removes the exception with exactly these dates; none matching is not an error.
	 *
	 * @param string $from First date, Y-m-d.
	 * @param string $to   Last date, Y-m-d.
	 * @return Exceptions
	 */
	public function remove( string $from, string $to ): Exceptions {
		$items = array_filter(
			$this->items,
			static fn( array $item ): bool => $item['from'] !== $from || $item['to'] !== $to
		);
		return new self( array_values( $items ) );
	}

	/**
	 * The exception whose span includes a date.
	 *
	 * @param string $ymd The date, Y-m-d.
	 * @return array<string, mixed>|null
	 */
	public function for_date( string $ymd ): ?array {
		foreach ( $this->items as $item ) {
			if ( $item['from'] <= $ymd && $ymd <= $item['to'] ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Exceptions that end on or after a date, by From ascending.
	 *
	 * @param string $today The date to split on, Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public function upcoming( string $today ): array {
		return array_values( array_filter( $this->items, static fn( array $item ): bool => $item['to'] >= $today ) );
	}

	/**
	 * Exceptions that ended before a date, by From ascending.
	 *
	 * @param string $today The date to split on, Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public function past( string $today ): array {
		return array_values( array_filter( $this->items, static fn( array $item ): bool => $item['to'] < $today ) );
	}

	/**
	 * Checks one exception and returns it normalised.
	 *
	 * @param mixed $exception The exception as given.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function validate( mixed $exception ): array|WP_Error {
		if ( ! is_array( $exception ) ) {
			return self::refuse( 'perfhours_exception_invalid', __( 'Exception: it must be a list of fields.', 'performant-opening-hours' ) );
		}

		$from = $exception['from'] ?? null;
		if ( ! self::is_date( $from ) ) {
			return self::refuse( 'perfhours_exception_from', __( 'From date: use a real date as YYYY-MM-DD, such as 2027-01-05.', 'performant-opening-hours' ) );
		}
		$to = $exception['to'] ?? $from;
		if ( ! self::is_date( $to ) ) {
			return self::refuse( 'perfhours_exception_to', __( 'To date: use a real date as YYYY-MM-DD, such as 2027-01-09.', 'performant-opening-hours' ) );
		}
		if ( $to < $from ) {
			return self::refuse( 'perfhours_exception_to', __( 'To date: it cannot be before the From date.', 'performant-opening-hours' ) );
		}

		$closed = ! empty( $exception['closed'] );
		$ranges = array();
		if ( ! $closed ) {
			$ranges = Week::validate_ranges( $exception['ranges'] ?? array(), $from );
			if ( $ranges instanceof WP_Error ) {
				return $ranges;
			}
			if ( array() === $ranges ) {
				return self::refuse( 'perfhours_exception_ranges', __( 'Hours: Add hours or tick Closed.', 'performant-opening-hours' ) );
			}
		}

		$note = $exception['note'] ?? '';
		if ( ! is_string( $note ) ) {
			return self::refuse( 'perfhours_exception_note', __( 'Note: it must be text.', 'performant-opening-hours' ) );
		}
		$note = sanitize_text_field( $note );
		if ( mb_strlen( $note ) > self::MAX_NOTE ) {
			/* translators: %d: the most characters a note may have. */
			return self::refuse( 'perfhours_exception_note', sprintf( __( 'Note: use at most %d characters.', 'performant-opening-hours' ), self::MAX_NOTE ) );
		}

		return array(
			'from'   => $from,
			'to'     => $to,
			'closed' => $closed,
			'ranges' => $ranges,
			'note'   => $note,
		);
	}

	/**
	 * Whether a value is a real calendar date written Y-m-d.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	private static function is_date( mixed $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}

	/**
	 * The dates of an exception for messages.
	 *
	 * @param array<string, mixed> $item The exception.
	 * @return string
	 */
	private static function describe( array $item ): string {
		return $item['from'] === $item['to'] ? $item['from'] : $item['from'] . ' – ' . $item['to'];
	}

	/**
	 * A refusal with the field in its code.
	 *
	 * @param string $code   Error code.
	 * @param string $detail Already translated message.
	 * @return WP_Error
	 */
	private static function refuse( string $code, string $detail ): WP_Error {
		return new WP_Error( $code, $detail );
	}
}
