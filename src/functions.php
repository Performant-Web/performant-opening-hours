<?php
/**
 * The public functions for other plugins and themes (SPEC F5, F3). One-line wrappers over Api.
 *
 * @package Performant\OpeningHours
 */

use Performant\OpeningHours\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfhours_get_hours' ) ) {
	/**
	 * One entry per date: date, ranges (open, close) and exception (note or null).
	 *
	 * @param string $from A Y-m-d date; anything else means today.
	 * @param int    $days How many dates, 1 to 366.
	 * @return array<int, array<string, mixed>>
	 */
	function perfhours_get_hours( string $from = 'today', int $days = 7 ): array {
		return Api::get_hours( $from, $days );
	}
}

if ( ! function_exists( 'perfhours_is_open' ) ) {
	/**
	 * Whether the site is open at a Unix time (now by default).
	 *
	 * @param int|null $timestamp Unix time.
	 * @return bool
	 */
	function perfhours_is_open( ?int $timestamp = null ): bool {
		return Api::is_open( $timestamp );
	}
}

if ( ! function_exists( 'perfhours_get_specification' ) ) {
	/**
	 * The openingHoursSpecification list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function perfhours_get_specification(): array {
		return Api::get_specification();
	}
}

if ( ! function_exists( 'perfhours_render' ) ) {
	/**
	 * The hours markup; label and exceptions default to true, highlight, soon, countdown and until to false.
	 *
	 * @param array<string, mixed> $args label, exceptions, highlight, soon, countdown, until.
	 * @return string
	 */
	function perfhours_render( array $args = array() ): string {
		return Api::render( $args );
	}
}

if ( ! function_exists( 'perfhours_render_if' ) ) {
	/**
	 * The content in a wrapper the visitor's browser shows only when open ("open") or closed ("closed").
	 *
	 * @param string $state   open or closed.
	 * @param string $content The HTML to wrap; printed as given.
	 * @return string
	 */
	function perfhours_render_if( string $state, string $content ): string {
		return Api::render_if( $state, $content );
	}
}
