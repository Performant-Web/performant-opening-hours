<?php
/**
 * Render\Label: the open-now element, its intervals and texts (SPEC F4, Must never 4, P5).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Label;
use Performant\OpeningHours\Time\Intervals;
use WP_UnitTestCase;

/**
 * Fixed time zone set on the site, so wp_timezone() is the same on every run.
 */
class LabelTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', self::ZONE );
	}

	protected function tearDown(): void {
		remove_all_filters( 'perfhours_label_texts' );
		parent::tearDown();
	}

	private function save_monday_hours(): void {
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	private function ts( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( self::ZONE ) ) )->getTimestamp();
	}

	/**
	 * The value of one attribute on the label element, decoded.
	 *
	 * @param string $html The rendered markup.
	 * @param string $name The attribute name.
	 * @return string
	 */
	private function attribute( string $html, string $name ): string {
		$this->assertMatchesRegularExpression( '/ ' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html );
		preg_match( '/ ' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html, $m );
		return html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The text between the element's tags.
	 *
	 * @param string $html The rendered markup.
	 * @return string
	 */
	private function element_text( string $html ): string {
		preg_match( '/<p class="perfhours-label"[^>]*>(.*)<\/p>/s', $html, $m );
		return html_entity_decode( $m[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public function test_intervals_attribute_matches_the_intervals_class(): void {
		$this->save_monday_hours();
		$now = $this->ts( '2027-01-04 10:00' ); // Monday.

		$html = Label::render( $now );

		$zone      = new DateTimeZone( self::ZONE );
		$week      = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$exception = Exceptions::from_array( array() );
		$this->assertInstanceOf( Week::class, $week );
		$this->assertInstanceOf( Exceptions::class, $exception );
		$expected = ( new Intervals( $week, $exception, $zone ) )->absolute( $now, 14 );

		$this->assertSame( $expected['intervals'], json_decode( $this->attribute( $html, 'data-perfhours-intervals' ), true ) );
		$this->assertSame( (string) $expected['until'], $this->attribute( $html, 'data-perfhours-until' ) );
		$this->assertSame( 'See our opening hours', $this->element_text( $html ) );
	}

	public function test_element_text_is_never_open_or_closed_now(): void {
		$this->save_monday_hours();

		foreach ( array( '2027-01-04 10:00', '2027-01-04 20:00', '2027-01-09 12:00' ) as $local ) {
			$text = $this->element_text( Label::render( $this->ts( $local ) ) );
			$this->assertSame( 'See our opening hours', $text, $local );
			$this->assertStringNotContainsString( 'Open now', $text, $local );
			$this->assertStringNotContainsString( 'Closed now', $text, $local );
		}
	}

	public function test_open_text_filter_reaches_its_attribute(): void {
		$this->save_monday_hours();
		add_filter(
			'perfhours_label_texts',
			static function ( array $texts ): array {
				$texts['open'] = "We're in";
				return $texts;
			}
		);

		$html = Label::render( $this->ts( '2027-01-04 10:00' ) );

		$this->assertSame( "We're in", $this->attribute( $html, 'data-perfhours-text-open' ) );
	}

	public function test_a_non_string_filtered_text_falls_back_to_the_stored_one(): void {
		$this->save_monday_hours();
		add_filter(
			'perfhours_label_texts',
			static function ( array $texts ): array {
				$texts['open'] = 42;
				return $texts;
			}
		);

		$html = Label::render( $this->ts( '2027-01-04 10:00' ) );

		$this->assertSame( 'Open now', $this->attribute( $html, 'data-perfhours-text-open' ) );
	}

	public function test_closed_text_is_escaped_in_the_attribute(): void {
		$this->save_monday_hours();
		$payload = '"><script>alert(1)</script>';
		add_filter(
			'perfhours_label_texts',
			static function ( array $texts ) use ( $payload ): array {
				$texts['closed'] = $payload;
				return $texts;
			}
		);

		$html = Label::render( $this->ts( '2027-01-04 20:00' ) );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertSame( $payload, $this->attribute( $html, 'data-perfhours-text-closed' ) );
	}

	public function test_a_fresh_site_renders_nothing(): void {
		$this->assertSame( '', Label::render( $this->ts( '2027-01-04 10:00' ) ) );
	}
}
