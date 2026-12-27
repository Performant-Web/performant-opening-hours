<?php
/**
 * Reads and writes the stored settings (SPEC §9 Data) and applies the perfhours_hours filter.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Model;

use Performant\OpeningHours\Lifecycle;
use WP_Error;

/**
 * One place that touches the options. Every option is saved with autoload off and primed in one query.
 */
final class Store {

	public const MAX_TEXT = 80;

	/** The label texts (v0.1 three, v0.2 six), all kept in the option perfhours_texts. */
	private const TEXT_KEYS = array( 'neutral', 'open', 'closed', 'closing_soon', 'opening_soon', 'closes_in', 'opens_in', 'open_until', 'opens_at' );

	/** The soon window in minutes, a whole number in this range (SPEC §9b Data). */
	public const SOON_MIN     = 5;
	public const SOON_MAX     = 240;
	public const SOON_DEFAULT = 30;

	/** The address fields, as schema.org PostalAddress names them. */
	public const ADDRESS_KEYS = array( 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry' );

	/** The fields an address needs before structured data prints (street, town, country). */
	private const ADDRESS_REQUIRED = array( 'streetAddress', 'addressLocality', 'addressCountry' );

	public const MAX_ADDRESS = 120;

	/** Options read on the front end, primed together. */
	private const PRIMED = array( 'perfhours_week', 'perfhours_exceptions', 'perfhours_texts', 'perfhours_schema', 'perfhours_address' );

	/**
	 * Whether the options were primed in this request.
	 *
	 * @var bool
	 */
	private bool $primed = false;

	/**
	 * The resolved week.
	 *
	 * @var Week|null
	 */
	private ?Week $week = null;

	/**
	 * The resolved exceptions.
	 *
	 * @var Exceptions|null
	 */
	private ?Exceptions $exceptions = null;

	/**
	 * Whether the invalid-filter line was written.
	 *
	 * @var bool
	 */
	private bool $logged = false;

	/**
	 * The weekly hours, after the perfhours_hours filter.
	 *
	 * @return Week
	 */
	public function week(): Week {
		$this->resolve();
		return $this->week;
	}

	/**
	 * The exceptions, after the perfhours_hours filter.
	 *
	 * @return Exceptions
	 */
	public function exceptions(): Exceptions {
		$this->resolve();
		return $this->exceptions;
	}

	/**
	 * The label texts; a missing, non-string or empty one is its default.
	 *
	 * @return array<string, string>
	 */
	public function texts(): array {
		$stored = $this->stored_texts();
		$texts  = self::default_texts();
		foreach ( self::TEXT_KEYS as $key ) {
			if ( isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) && '' !== $stored[ $key ] ) {
				$texts[ $key ] = $stored[ $key ];
			}
		}
		return $texts;
	}

	/**
	 * What was saved for one of the v0.2 fields, as text; empty when never saved (the screen then shows the placeholder).
	 *
	 * @param string $key A key from TEXT_KEYS, or soon_minutes.
	 */
	public function saved_text( string $key ): string {
		$value = $this->stored_texts()[ $key ] ?? '';
		return is_string( $value ) || is_int( $value ) ? (string) $value : '';
	}

	/**
	 * The soon window in minutes: the stored whole number from SOON_MIN to SOON_MAX, else SOON_DEFAULT.
	 *
	 * @return int
	 */
	public function soon_minutes(): int {
		$minutes = $this->stored_texts()['soon_minutes'] ?? null;
		return is_int( $minutes ) && $minutes >= self::SOON_MIN && $minutes <= self::SOON_MAX ? $minutes : self::SOON_DEFAULT;
	}

	/**
	 * The option perfhours_texts as saved; an array of nothing when absent or not an array.
	 *
	 * @return array<string, mixed>
	 */
	private function stored_texts(): array {
		$this->prime();
		$stored = get_option( 'perfhours_texts' );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The field label the screen shows for each key; the refusal messages name the field with it.
	 *
	 * @return array<string, string>
	 */
	public static function text_labels(): array {
		return array(
			'neutral'      => __( 'Before the page knows', 'performant-opening-hours' ),
			'open'         => __( 'When open', 'performant-opening-hours' ),
			'closed'       => __( 'When closed', 'performant-opening-hours' ),
			'soon_minutes' => __( 'Soon means (minutes)', 'performant-opening-hours' ),
			'closing_soon' => __( 'Closing soon', 'performant-opening-hours' ),
			'opening_soon' => __( 'Opening soon', 'performant-opening-hours' ),
			'closes_in'    => __( 'Countdown while open', 'performant-opening-hours' ),
			'opens_in'     => __( 'Countdown while closed', 'performant-opening-hours' ),
			'open_until'   => __( 'When open, until', 'performant-opening-hours' ),
			'opens_at'     => __( 'When closed, next opening', 'performant-opening-hours' ),
		);
	}

	/**
	 * Whether the owner turned structured data on.
	 *
	 * @return bool
	 */
	public function schema_on(): bool {
		$this->prime();
		return (bool) get_option( 'perfhours_schema', false );
	}

	/**
	 * The business address the owner typed, every key present ('' when empty). Never geocoded or sent anywhere.
	 *
	 * @return array<string, string>
	 */
	public function address(): array {
		$this->prime();
		$stored = get_option( 'perfhours_address' );
		return self::clean_address( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Whether the street, town and country are filled, so the address can go in structured data.
	 *
	 * @return bool
	 */
	public function address_complete(): bool {
		$address = $this->address();
		foreach ( self::ADDRESS_REQUIRED as $key ) {
			if ( '' === $address[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Save the address; each field is sanitised and cut to MAX_ADDRESS characters.
	 *
	 * @param array<string, mixed> $address Keys from ADDRESS_KEYS.
	 */
	public function save_address( array $address ): void {
		$this->write( 'perfhours_address', self::clean_address( $address ) );
	}

	/**
	 * Every address key, as a sanitised string.
	 *
	 * @param array<string, mixed> $address Keys from ADDRESS_KEYS.
	 * @return array<string, string>
	 */
	private static function clean_address( array $address ): array {
		$clean = array();
		foreach ( self::ADDRESS_KEYS as $key ) {
			$value         = isset( $address[ $key ] ) && is_string( $address[ $key ] ) ? sanitize_text_field( $address[ $key ] ) : '';
			$clean[ $key ] = mb_substr( $value, 0, self::MAX_ADDRESS );
		}
		return $clean;
	}

	/**
	 * Whether the owner wants the data kept on uninstall.
	 *
	 * @return bool
	 */
	public function keep_data(): bool {
		return (bool) get_option( 'perfhours_keep_data', false );
	}

	/**
	 * Whether the owner has saved any weekly hours (the stored data, not the filter's).
	 *
	 * @return bool
	 */
	public function has_saved_hours(): bool {
		$this->prime();
		return ! $this->stored_week()->is_all_closed();
	}

	/**
	 * Save the weekly hours.
	 *
	 * @param Week $week The hours.
	 */
	public function save_week( Week $week ): void {
		$this->write( 'perfhours_week', $week->to_array() );
	}

	/**
	 * Save the exceptions.
	 *
	 * @param Exceptions $exceptions The exceptions.
	 */
	public function save_exceptions( Exceptions $exceptions ): void {
		$this->write( 'perfhours_exceptions', $exceptions->to_array() );
	}

	/**
	 * Save the label texts and the soon window; an empty one falls back to its default. Nothing is saved when one is refused.
	 *
	 * @param array<string, mixed> $texts Keys from TEXT_KEYS, and soon_minutes.
	 * @return true|WP_Error
	 */
	public function save_texts( array $texts ): bool|WP_Error {
		$clean = $this->clean_texts( $texts );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}
		$this->write( 'perfhours_texts', $clean );
		return true;
	}

	/**
	 * Check the texts and the soon window without saving them.
	 *
	 * @param array<string, mixed> $texts Keys from TEXT_KEYS, and soon_minutes.
	 * @return true|WP_Error
	 */
	public function check_texts( array $texts ): bool|WP_Error {
		$clean = $this->clean_texts( $texts );
		return $clean instanceof WP_Error ? $clean : true;
	}

	/**
	 * Sanitise the texts, filling defaults, or refuse one that is too long or a soon window out of range.
	 *
	 * @param array<string, mixed> $texts Keys from TEXT_KEYS, and soon_minutes.
	 * @return array<string, string|int>|WP_Error
	 */
	private function clean_texts( array $texts ): array|WP_Error {
		$clean = array();
		foreach ( self::TEXT_KEYS as $key ) {
			$value = isset( $texts[ $key ] ) && is_string( $texts[ $key ] ) ? sanitize_text_field( $texts[ $key ] ) : '';
			if ( mb_strlen( $value ) > self::MAX_TEXT ) {
				/* translators: 1: the field's label, 2: the longest text allowed, in characters. */
				return new WP_Error( 'perfhours_text_too_long', sprintf( __( '“%1$s” can be up to %2$d characters.', 'performant-opening-hours' ), self::text_labels()[ $key ], self::MAX_TEXT ) );
			}
			$clean[ $key ] = '' === $value ? self::default_texts()[ $key ] : $value;
		}
		$minutes = self::clean_soon_minutes( $texts['soon_minutes'] ?? null );
		if ( $minutes instanceof WP_Error ) {
			return $minutes;
		}
		$clean['soon_minutes'] = $minutes;
		return $clean;
	}

	/**
	 * The soon window from the form: empty is the default; anything but a whole number in range is refused.
	 *
	 * @param mixed $raw The posted value.
	 * @return int|WP_Error
	 */
	private static function clean_soon_minutes( mixed $raw ): int|WP_Error {
		if ( null === $raw ) {
			return self::SOON_DEFAULT;
		}
		$text = is_int( $raw ) ? (string) $raw : ( is_string( $raw ) ? trim( $raw ) : null );
		if ( '' === $text ) {
			return self::SOON_DEFAULT;
		}
		if ( null === $text || ! ctype_digit( $text ) || (int) $text < self::SOON_MIN || (int) $text > self::SOON_MAX ) {
			return new WP_Error(
				'perfhours_soon_range',
				sprintf(
					/* translators: 1: the field's label, 2: the smallest window, in minutes, 3: the largest. */
					__( '“%1$s” must be a whole number from %2$d to %3$d.', 'performant-opening-hours' ),
					self::text_labels()['soon_minutes'],
					self::SOON_MIN,
					self::SOON_MAX
				)
			);
		}
		return (int) $text;
	}

	/**
	 * Save whether structured data is printed.
	 *
	 * @param bool $on The owner's choice.
	 */
	public function save_schema( bool $on ): void {
		$this->write( 'perfhours_schema', $on );
	}

	/**
	 * Save whether data is kept on uninstall.
	 *
	 * @param bool $keep The owner's choice.
	 */
	public function save_keep_data( bool $keep ): void {
		$this->write( 'perfhours_keep_data', $keep );
	}

	/**
	 * The default texts (SPEC F4, and the v0.2 texts of SPEC §9b).
	 *
	 * @return array<string, string>
	 */
	public static function default_texts(): array {
		return array(
			'neutral'      => __( 'See our opening hours', 'performant-opening-hours' ),
			'open'         => __( 'Open now', 'performant-opening-hours' ),
			'closed'       => __( 'Closed now', 'performant-opening-hours' ),
			'closing_soon' => __( 'Closing soon', 'performant-opening-hours' ),
			'opening_soon' => __( 'Opening soon', 'performant-opening-hours' ),
			'closes_in'    => __( 'Closes in {time}', 'performant-opening-hours' ),
			'opens_in'     => __( 'Opens in {time}', 'performant-opening-hours' ),
			'open_until'   => __( 'Open until {time}', 'performant-opening-hours' ),
			'opens_at'     => __( 'Opens {time}', 'performant-opening-hours' ),
		);
	}

	/**
	 * Save one option with autoload off and record the schema version.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 */
	private function write( string $name, mixed $value ): void {
		update_option( $name, $value, false );
		Lifecycle::maybe_upgrade();
		$this->week       = null;
		$this->exceptions = null;
	}

	/**
	 * Read the front-end options in one query.
	 */
	private function prime(): void {
		if ( $this->primed ) {
			return;
		}
		$this->primed = true;
		wp_prime_option_caches( self::PRIMED );
	}

	/**
	 * The saved week (not the filter's), or closed when absent or invalid.
	 *
	 * @return Week
	 */
	public function stored_week(): Week {
		$week = Week::from_array( get_option( 'perfhours_week' ) );
		return $week instanceof Week ? $week : Week::closed();
	}

	/**
	 * The saved exceptions, or none when absent or invalid.
	 *
	 * @return Exceptions
	 */
	public function stored_exceptions(): Exceptions {
		$exceptions = Exceptions::from_array( get_option( 'perfhours_exceptions' ) );
		if ( $exceptions instanceof Exceptions ) {
			return $exceptions;
		}
		$none = Exceptions::from_array( array() );
		assert( $none instanceof Exceptions );
		return $none;
	}

	/**
	 * Load both once per request and apply the filter; invalid filter output is ignored.
	 */
	private function resolve(): void {
		if ( null !== $this->week && null !== $this->exceptions ) {
			return;
		}
		$this->prime();
		$week       = $this->stored_week();
		$exceptions = $this->stored_exceptions();

		$filtered = apply_filters(
			'perfhours_hours',
			array(
				'week'       => $week->to_array(),
				'exceptions' => $exceptions->to_array(),
			)
		);

		$new_week       = null;
		$new_exceptions = null;
		if ( is_array( $filtered ) && isset( $filtered['week'], $filtered['exceptions'] ) ) {
			$new_week       = Week::from_array( $filtered['week'] );
			$new_exceptions = Exceptions::from_array( $filtered['exceptions'] );
		}

		if ( $new_week instanceof Week && $new_exceptions instanceof Exceptions ) {
			$week       = $new_week;
			$exceptions = $new_exceptions;
		} elseif ( ! $this->logged ) {
			$this->logged = true;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- SPEC F5: one line in the log, not a notice.
			error_log( 'Performant Opening Hours: the perfhours_hours filter returned invalid data; the saved hours were used.' );
		}

		$this->week       = $week;
		$this->exceptions = $exceptions;
	}
}
