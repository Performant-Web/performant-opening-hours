<?php
/**
 * The Copy diagnostics block: plain text for support, on our screen and in Site Health (SPEC F6, CORE C8).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

use DateTimeImmutable;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;

/**
 * Lists what a support reply needs and nothing personal: no emails, no notes, no option values that could hold secrets.
 */
final class Diagnostics {

	public const SECTION = 'performant-opening-hours';

	/**
	 * Adds our section to Site Health → Info.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * The Site Health section, with the same text as the screen.
	 *
	 * @param array<string, mixed> $info Site Health's sections.
	 * @return array<string, mixed>
	 */
	public static function add_section( array $info ): array {
		$info[ self::SECTION ] = array(
			'label'  => __( 'Opening Hours', 'performant-opening-hours' ),
			'fields' => array(
				'diagnostics' => array(
					'label' => __( 'Copy diagnostics', 'performant-opening-hours' ),
					'value' => self::text(),
				),
			),
		);
		return $info;
	}

	/**
	 * The heading, the read-only textarea and the line that tells the owner what to do with it.
	 */
	public static function section(): void {
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-opening-hours' ) . '</h2>';
		echo '<p>' . esc_html__( 'Select all, copy and paste it into your support request.', 'performant-opening-hours' ) . '</p>';
		printf(
			'<p><textarea readonly rows="16" cols="80" class="large-text code" aria-label="%1$s">%2$s</textarea></p>',
			esc_attr__( 'Copy diagnostics', 'performant-opening-hours' ),
			esc_textarea( self::text() )
		);
	}

	/**
	 * The diagnostics as plain text, one field per line.
	 *
	 * @return string
	 */
	public static function text(): string {
		$store = new Store();
		$lines = array_merge(
			self::versions(),
			self::site(),
			array(
				'Exceptions: ' . $store->exceptions()->count(),
				'Structured data: ' . ( $store->schema_on() ? 'on' : 'off' ),
				'Structured data filter: ' . ( (bool) apply_filters( 'perfhours_print_schema', $store->schema_on() ) ? 'on' : 'off' ),
				'First ranges: ' . self::first_ranges( $store->week() ),
				'Problems: ' . self::problems(),
			)
		);
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Plugin, WordPress, PHP, database and web server.
	 *
	 * @return array<int, string>
	 */
	private static function versions(): array {
		global $wpdb;
		// Only the software name is read; it is sanitised before it is printed.
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return array(
			'Plugin version: ' . PERFHOURS_VERSION,
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Database server: ' . $wpdb->db_version(),
			'Web server: ' . $server,
		);
	}

	/**
	 * The home URL's scheme and host, the theme, the active plugins, the time zone and its offset.
	 *
	 * @return array<int, string>
	 */
	private static function site(): array {
		$home   = home_url();
		$origin = wp_parse_url( $home, PHP_URL_SCHEME ) . '://' . wp_parse_url( $home, PHP_URL_HOST );
		$theme  = wp_get_theme();
		$lines  = array(
			'Home: ' . $origin,
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Active plugins:',
		);
		foreach ( self::active_plugins() as $name => $version ) {
			$lines[] = '  ' . $name . ' ' . $version;
		}
		$lines[] = 'Time zone: ' . wp_timezone_string();
		$lines[] = 'Time zone offset: ' . ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'P' );
		return $lines;
	}

	/**
	 * Names and versions of the active plugins, without paths.
	 *
	 * @return array<string, string>
	 */
	private static function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$active[ (string) $all[ $file ]['Name'] ] = (string) $all[ $file ]['Version'];
			}
		}
		return $active;
	}

	/**
	 * The first two ranges in Monday to Sunday order, as times only.
	 *
	 * @param Week $week The weekly hours.
	 * @return string
	 */
	private static function first_ranges( Week $week ): string {
		$shown = array();
		foreach ( Week::DAYS as $day ) {
			foreach ( $week->ranges( $day ) as $range ) {
				$shown[] = $day . ' ' . $range[0] . '-' . $range[1];
			}
		}
		return array() === $shown ? 'none' : implode( ', ', array_slice( $shown, 0, 2 ) );
	}

	/**
	 * The detected problems, or None.
	 *
	 * @return string
	 */
	private static function problems(): string {
		return '' === (string) get_option( 'timezone_string' ) ? 'Time zone is a UTC offset' : 'None';
	}
}
