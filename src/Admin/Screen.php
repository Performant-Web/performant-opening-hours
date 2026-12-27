<?php
/**
 * The settings screen (SPEC F1, §9 component 13).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Admin;

use DateTimeZone;
use Performant\OpeningHours\Diagnostics;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use WP_Locale;

/**
 * Settings → Opening Hours: the week, the time-zone line, the texts and the two ticks. No script, no style.
 */
final class Screen {

	public const SLUG = 'performant-opening-hours';

	/**
	 * The hook suffix WordPress returned for our page, so the stylesheet check matches WordPress's own name for it.
	 *
	 * @var string
	 */
	private static string $hook_suffix = '';

	/**
	 * Add the one submenu, under Settings.
	 */
	public static function register(): void {
		self::$hook_suffix = (string) add_options_page(
			__( 'Opening Hours', 'performant-opening-hours' ),
			__( 'Opening Hours', 'performant-opening-hours' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the admin stylesheet on our screen only.
	 *
	 * @param string $hook_suffix The admin page's hook suffix.
	 */
	public static function enqueue_styles( string $hook_suffix ): void {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'perfhours-admin', plugins_url( 'assets/admin.css', PERFHOURS_FILE ), array(), PERFHOURS_VERSION );
	}

	/**
	 * The hook suffix of our page, as WordPress gave it when the submenu was added.
	 */
	public static function hook_suffix(): string {
		return self::$hook_suffix;
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-opening-hours' ), '', array( 'response' => 403 ) );
		}
		$store = new Store();
		$week  = $store->stored_week();

		echo '<div class="wrap"><h1>' . esc_html__( 'Opening Hours', 'performant-opening-hours' ) . '</h1>';
		self::notices();
		self::time_zone_lines();
		if ( $week->is_all_closed() ) {
			echo '<p>' . esc_html__( 'Every day is closed, so nothing shows on your site yet.', 'performant-opening-hours' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfhours_save">';
		wp_nonce_field( 'perfhours_save' );
		self::week_table( $week );
		self::options_table( $store );
		submit_button();
		echo '</form>';
		self::exceptions_section( $store );
		Diagnostics::section();
		echo '</div>';
	}

	/**
	 * The saved and error notices, on this screen only.
	 */
	private static function notices(): void {
		// Read-only display of a redirect's flags; the error is trusted only with its signature.
		// The error is compared with its signature as sent, so it is not sanitised first; it is escaped on output.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$notice = isset( $_GET['perfhours_notice'] ) ? sanitize_key( wp_unslash( $_GET['perfhours_notice'] ) ) : '';
		$error  = isset( $_GET['perfhours_error'] ) && is_string( $_GET['perfhours_error'] ) ? wp_unslash( $_GET['perfhours_error'] ) : '';
		$sig    = isset( $_GET['perfhours_sig'] ) && is_string( $_GET['perfhours_sig'] ) ? sanitize_text_field( wp_unslash( $_GET['perfhours_sig'] ) ) : '';
		// phpcs:enable
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'performant-opening-hours' ) . '</p></div>';
		}
		if ( '' !== $error && hash_equals( wp_hash( $error ), $sig ) ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html( $error ) . '</p></div>';
		}
	}

	/**
	 * The time zone and the time now, and a note when the site uses a UTC offset.
	 */
	private static function time_zone_lines(): void {
		$zone = (string) get_option( 'timezone_string' );
		if ( '' === $zone ) {
			$offset = (float) get_option( 'gmt_offset', 0 );
			$zone   = sprintf( 'UTC%s%s', $offset < 0 ? '-' : '+', self::format_offset( abs( $offset ) ) );
		}
		$link = '<a href="' . esc_url( admin_url( 'options-general.php#timezone_string' ) ) . '">' . esc_html__( 'Change the time zone', 'performant-opening-hours' ) . '</a>';
		printf(
			/* translators: 1: time zone name, 2: the time now. */
			'<p>' . esc_html__( 'Times are in your site\'s time zone, %1$s. It is now %2$s.', 'performant-opening-hours' ) . ' %3$s</p>',
			'<strong>' . esc_html( $zone ) . '</strong>',
			'<strong>' . esc_html( (string) wp_date( (string) get_option( 'time_format' ) ) ) . '</strong>',
			$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
		if ( '' === (string) get_option( 'timezone_string' ) ) {
			/* translators: %s: the UTC offset, such as UTC+5:30. */
			echo '<p>' . esc_html( sprintf( __( 'Your site uses a UTC offset (%s). Choose a city instead so daylight saving changes are followed.', 'performant-opening-hours' ), $zone ) ) . '</p>';
		}
	}

	/**
	 * Hours and minutes of an offset, 5.5 → 5:30.
	 *
	 * @param float $offset Hours, not negative.
	 * @return string
	 */
	private static function format_offset( float $offset ): string {
		$minutes = (int) round( $offset * 60 );
		return sprintf( '%d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Seven rows in the site's week order.
	 *
	 * @param Week $week The saved week.
	 */
	private static function week_table( Week $week ): void {
		global $wp_locale;

		$start = absint( get_option( 'start_of_week', 1 ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		for ( $i = 0; $i < 7; $i++ ) {
			// WordPress counts weekdays from Sunday, 0; Week::DAYS starts at Monday.
			$weekday = ( $start + $i ) % 7;
			$key     = Week::DAYS[ ( $weekday + 6 ) % 7 ];
			$name    = $wp_locale instanceof WP_Locale ? $wp_locale->get_weekday( $weekday ) : $key;
			self::day_row( $key, $name, $week->ranges( $key ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * One day: three From/To pairs and the Closed box.
	 *
	 * @param string                         $key    Day key.
	 * @param string                         $name   Day name.
	 * @param array<int, array<int, string>> $ranges Saved ranges.
	 */
	private static function day_row( string $key, string $name, array $ranges ): void {
		echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $name ) . '</legend>';
		for ( $i = 0; $i < Week::MAX_RANGES; $i++ ) {
			$base = sprintf( 'perfhours_week[%s][%d]', $key, $i );
			foreach ( array(
				'from' => __( 'From', 'performant-opening-hours' ),
				'to'   => __( 'To', 'performant-opening-hours' ),
			) as $part => $label ) {
				printf(
					'<label>%1$s <input type="text" inputmode="numeric" maxlength="5" size="5" placeholder="%2$s" name="%3$s[%4$s]" value="%5$s" aria-label="%6$s"></label> ',
					esc_html( $label ),
					'from' === $part ? '09:00' : '17:00',
					esc_attr( $base ),
					esc_attr( $part ),
					esc_attr( $ranges[ $i ][ 'from' === $part ? 0 : 1 ] ?? '' ),
					esc_attr( Week::field_label( $name, $label, $i + 1 ) )
				);
			}
			echo '<br>';
		}
		printf(
			'<label><input type="checkbox" name="perfhours_week[%1$s][closed]" value="1"%2$s aria-label="%3$s"> %4$s</label>',
			esc_attr( $key ),
			checked( array() === $ranges, true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			/* translators: 1: day name, 2: the word Closed. */
			esc_attr( sprintf( __( '%1$s, %2$s', 'performant-opening-hours' ), $name, __( 'Closed', 'performant-opening-hours' ) ) ),
			esc_html__( 'Closed', 'performant-opening-hours' )
		);
		echo '</fieldset></td></tr>';
	}

	/**
	 * The three texts and the two ticks.
	 *
	 * @param Store $store The settings store.
	 */
	private static function options_table( Store $store ): void {
		$texts  = $store->texts();
		$fields = array(
			'neutral' => __( 'Before the page knows', 'performant-opening-hours' ),
			'open'    => __( 'When open', 'performant-opening-hours' ),
			'closed'  => __( 'When closed', 'performant-opening-hours' ),
		);
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $fields as $key => $label ) {
			printf(
				'<tr><th scope="row"><label for="perfhours_text_%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="perfhours_text_%1$s" name="perfhours_texts[%1$s]" value="%3$s" maxlength="%4$d"></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $texts[ $key ] ),
				(int) Store::MAX_TEXT
			);
		}
		echo '</tbody></table>';
		self::soon_group( $store );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::address_rows( $store->address() );
		self::tick_row( 'perfhours_schema', __( 'Print structured data on pages that show your hours', 'performant-opening-hours' ), $store->schema_on(), $store->address_complete() ? '' : __( 'Add your address (street, town and country) to print structured data.', 'performant-opening-hours' ) );
		self::tick_row( 'perfhours_keep_data', __( 'Keep the hours and settings when the plugin is deleted', 'performant-opening-hours' ), $store->keep_data() );
		echo '</tbody></table>';
	}

	/**
	 * The soon window and the six v0.2 texts; the default of each is its placeholder.
	 *
	 * @param Store $store The settings store.
	 */
	private static function soon_group( Store $store ): void {
		$labels   = Store::text_labels();
		$defaults = Store::default_texts();
		echo '<h2>' . esc_html__( 'Closing soon, countdown and until texts', 'performant-opening-hours' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="perfhours_text_soon_minutes">%1$s</label></th><td><input type="number" class="small-text" id="perfhours_text_soon_minutes" name="perfhours_texts[soon_minutes]" value="%2$s" placeholder="%3$d" min="%4$d" max="%5$d" step="1"></td></tr>',
			esc_html( $labels['soon_minutes'] ),
			esc_attr( $store->saved_text( 'soon_minutes' ) ),
			(int) Store::SOON_DEFAULT,
			(int) Store::SOON_MIN,
			(int) Store::SOON_MAX
		);
		foreach ( array( 'closing_soon', 'opening_soon', 'closes_in', 'opens_in', 'open_until', 'opens_at' ) as $key ) {
			$help = in_array( $key, array( 'closes_in', 'opens_in' ), true ) ? __( '{time} is replaced by the time.', 'performant-opening-hours' ) : '';
			printf(
				'<tr><th scope="row"><label for="perfhours_text_%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="perfhours_text_%1$s" name="perfhours_texts[%1$s]" value="%3$s" placeholder="%4$s" maxlength="%5$d">%6$s</td></tr>',
				esc_attr( $key ),
				esc_html( $labels[ $key ] ),
				esc_attr( $store->saved_text( $key ) ),
				esc_attr( $defaults[ $key ] ),
				(int) Store::MAX_TEXT,
				'' === $help ? '' : '<p class="description">' . esc_html( $help ) . '</p>'
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * The optional business address, used only in the structured data (never geocoded or sent anywhere).
	 *
	 * @param array<string, string> $address The saved address.
	 */
	private static function address_rows( array $address ): void {
		$labels = array(
			'streetAddress'   => __( 'Street address', 'performant-opening-hours' ),
			'addressLocality' => __( 'Town or city', 'performant-opening-hours' ),
			'addressRegion'   => __( 'Region', 'performant-opening-hours' ),
			'postalCode'      => __( 'Postal code', 'performant-opening-hours' ),
			'addressCountry'  => __( 'Country', 'performant-opening-hours' ),
		);
		foreach ( $labels as $key => $label ) {
			printf(
				'<tr><th scope="row"><label for="perfhours_address_%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="perfhours_address_%1$s" name="perfhours_address[%1$s]" value="%3$s" maxlength="%4$d"></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $address[ $key ] ),
				(int) Store::MAX_ADDRESS
			);
		}
	}

	/**
	 * One checkbox row, with an optional help line under it.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param bool   $on    Whether ticked.
	 * @param string $help  Help line; '' for none.
	 */
	private static function tick_row( string $name, string $label, bool $on, string $help = '' ): void {
		printf(
			'<tr><th scope="row"></th><td><label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>%4$s</td></tr>',
			esc_attr( $name ),
			checked( $on, true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $label ),
			'' === $help ? '' : '<p class="description">' . esc_html( $help ) . '</p>'
		);
	}

	/**
	 * Exceptions: the add form, then Upcoming and Past.
	 *
	 * @param Store $store The settings store.
	 */
	private static function exceptions_section( Store $store ): void {
		$today = (string) wp_date( 'Y-m-d' );
		$all   = $store->stored_exceptions();

		echo '<h2>' . esc_html__( 'Exceptions', 'performant-opening-hours' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfhours_save"><input type="hidden" name="perfhours_section" value="exception">';
		wp_nonce_field( 'perfhours_save' );
		echo '<p><label>' . esc_html__( 'From date', 'performant-opening-hours' ) . ' <input type="date" name="perfhours_exception[from]"></label> ';
		echo '<label>' . esc_html__( 'To date', 'performant-opening-hours' ) . ' <input type="date" name="perfhours_exception[to]"></label> ';
		echo '<label><input type="checkbox" name="perfhours_exception[closed]" value="1"> ' . esc_html__( 'Closed', 'performant-opening-hours' ) . '</label></p><p>';
		for ( $i = 0; $i < Week::MAX_RANGES; $i++ ) {
			foreach ( array( 'from', 'to' ) as $part ) {
				$label = 'from' === $part ? __( 'From', 'performant-opening-hours' ) : __( 'To', 'performant-opening-hours' );
				printf(
					'<label>%1$s <input type="text" inputmode="numeric" maxlength="5" size="5" name="perfhours_exception[ranges][%2$d][%3$s]" aria-label="%4$s"></label> ',
					esc_html( $label ),
					(int) $i,
					esc_attr( $part ),
					/* translators: 1: From or To, 2: range number. */
					esc_attr( sprintf( __( 'Exception, %1$s, range %2$d', 'performant-opening-hours' ), $label, $i + 1 ) )
				);
			}
			echo '<br>';
		}
		echo '</p><p><label>' . esc_html__( 'Note', 'performant-opening-hours' ) . ' <input type="text" class="regular-text" maxlength="' . (int) Exceptions::MAX_NOTE . '" name="perfhours_exception[note]"></label></p>';
		submit_button( __( 'Add exception', 'performant-opening-hours' ), 'secondary' );
		echo '</form>';

		if ( 0 === $all->count() ) {
			echo '<p>' . esc_html__( 'No exceptions yet.', 'performant-opening-hours' ) . '</p>';
			return;
		}
		self::exception_list( __( 'Upcoming', 'performant-opening-hours' ), $all->upcoming( $today ) );
		self::exception_list( __( 'Past', 'performant-opening-hours' ), $all->past( $today ) );
	}

	/**
	 * One list of exceptions, each with its Remove button; nothing when empty.
	 *
	 * @param string                           $title Heading.
	 * @param array<int, array<string, mixed>> $items The exceptions.
	 */
	private static function exception_list( string $title, array $items ): void {
		if ( array() === $items ) {
			return;
		}
		echo '<h3>' . esc_html( $title ) . '</h3><ul>';
		foreach ( $items as $item ) {
			$format = (string) get_option( 'date_format' );
			$dates  = (string) wp_date( $format, (int) strtotime( $item['from'] . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
			if ( $item['to'] !== $item['from'] ) {
				$dates .= ' – ' . wp_date( $format, (int) strtotime( $item['to'] . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
			}
			$what = $item['closed'] ? __( 'Closed', 'performant-opening-hours' ) : implode( ', ', array_map( static fn( array $r ): string => $r[0] . '–' . $r[1], $item['ranges'] ) );
			echo '<li>' . esc_html( $dates . ': ' . $what );
			if ( '' !== $item['note'] ) {
				echo ' (' . esc_html( $item['note'] ) . ')';
			}
			echo ' <form class="perfhours-remove" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="perfhours_remove_exception">';
			echo '<input type="hidden" name="from" value="' . esc_attr( $item['from'] ) . '"><input type="hidden" name="to" value="' . esc_attr( $item['to'] ) . '">';
			wp_nonce_field( 'perfhours_remove_exception' );
			submit_button( __( 'Remove', 'performant-opening-hours' ), 'small', '', false );
			echo '</form></li>';
		}
		echo '</ul>';
	}
}
