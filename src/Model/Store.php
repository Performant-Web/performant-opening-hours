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

	private const TEXT_KEYS = array( 'neutral', 'open', 'closed' );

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
	 * The three label texts; a missing or empty one is its default.
	 *
	 * @return array{neutral: string, open: string, closed: string}
	 */
	public function texts(): array {
		$this->prime();
		$stored = get_option( 'perfhours_texts' );
		$stored = is_array( $stored ) ? $stored : array();
		$texts  = self::default_texts();
		foreach ( self::TEXT_KEYS as $key ) {
			if ( isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) && '' !== $stored[ $key ] ) {
				$texts[ $key ] = $stored[ $key ];
			}
		}
		return $texts;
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
	 * Save the label texts; an empty one falls back to its default.
	 *
	 * @param array<string, mixed> $texts Keys neutral, open, closed.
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
	 * Check the label texts without saving them.
	 *
	 * @param array<string, mixed> $texts Keys neutral, open, closed.
	 * @return true|WP_Error
	 */
	public function check_texts( array $texts ): bool|WP_Error {
		$clean = $this->clean_texts( $texts );
		return $clean instanceof WP_Error ? $clean : true;
	}

	/**
	 * Sanitise the texts, filling defaults, or refuse one that is too long.
	 *
	 * @param array<string, mixed> $texts Keys neutral, open, closed.
	 * @return array<string, string>|WP_Error
	 */
	private function clean_texts( array $texts ): array|WP_Error {
		$clean = array();
		foreach ( self::TEXT_KEYS as $key ) {
			$value = isset( $texts[ $key ] ) && is_string( $texts[ $key ] ) ? sanitize_text_field( $texts[ $key ] ) : '';
			if ( mb_strlen( $value ) > self::MAX_TEXT ) {
				/* translators: %d: the longest text allowed, in characters. */
				return new WP_Error( 'perfhours_text_too_long', sprintf( __( 'A text can be up to %d characters.', 'performant-opening-hours' ), self::MAX_TEXT ) );
			}
			$clean[ $key ] = '' === $value ? self::default_texts()[ $key ] : $value;
		}
		return $clean;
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
	 * The default texts (SPEC F4).
	 *
	 * @return array{neutral: string, open: string, closed: string}
	 */
	public static function default_texts(): array {
		return array(
			'neutral' => __( 'See our opening hours', 'performant-opening-hours' ),
			'open'    => __( 'Open now', 'performant-opening-hours' ),
			'closed'  => __( 'Closed now', 'performant-opening-hours' ),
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
