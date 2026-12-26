<?php
/**
 * The JSON-LD block (SPEC F5, §9 component 11, Must never 6).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Schema;

use Performant\OpeningHours\Api;
use Performant\OpeningHours\Model\Store;

/**
 * Prints one LocalBusiness node in the footer, at most once a request, and only when a page rendered our
 * hours, the owner turned it on, perfhours_print_schema allows it, and the name and address are filled
 * (Google requires both: SPEC §15 Q1). The footer, because a block or shortcode in the middle of a
 * classic-theme page renders after wp_head has run (SPEC §15 Q3).
 */
final class Output {

	/**
	 * Whether our hours rendered in this request.
	 *
	 * @var bool
	 */
	private static bool $marked = false;

	/**
	 * Whether the block was printed in this request.
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Hooks the footer. Nothing is read until a render is marked.
	 */
	public static function register(): void {
		add_action( 'wp_footer', array( self::class, 'print' ) );
	}

	/**
	 * Called by Render\Table when it returns markup.
	 */
	public static function mark(): void {
		self::$marked = true;
	}

	/**
	 * Forget the request's state; for tests.
	 */
	public static function reset(): void {
		self::$marked  = false;
		self::$printed = false;
	}

	/**
	 * Print the script tag when every condition holds.
	 */
	public static function print(): void {
		$node = self::node();
		if ( null === $node ) {
			return;
		}
		self::$printed = true;
		$json          = wp_json_encode( $node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return;
		}
		// JSON_HEX_TAG turns every < and > into < and >, so nothing in the data can close the tag.
		echo '<script type="application/ld+json">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The LocalBusiness node, or null when nothing should print.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function node(): ?array {
		if ( ! self::$marked || self::$printed || is_admin() || is_feed() || wp_is_serving_rest_request() ) {
			return null;
		}
		$store = new Store();
		if ( ! (bool) apply_filters( 'perfhours_print_schema', $store->schema_on() ) || ! $store->address_complete() ) {
			return null;
		}
		$name          = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$specification = Api::get_specification();
		if ( '' === trim( $name ) || array() === $specification ) {
			return null;
		}
		return array(
			'@context'                  => 'https://schema.org',
			'@type'                     => 'LocalBusiness',
			'@id'                       => home_url( '/#perfhours-business' ),
			'name'                      => $name,
			'url'                       => home_url( '/' ),
			'address'                   => array( '@type' => 'PostalAddress' ) + array_filter( $store->address(), static fn( string $value ): bool => '' !== $value ),
			'openingHoursSpecification' => $specification,
		);
	}
}
