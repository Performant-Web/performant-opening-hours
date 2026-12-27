<?php
/**
 * Shortcode: [performant_opening_hours] prints Render\Table (SPEC F3, §9 component 8).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Table;
use WP_UnitTestCase;

/**
 * Covers the attributes, the fresh site and text widgets.
 */
class ShortcodeTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'America/Toronto' );
	}

	/**
	 * Saves Monday to Friday, 09:00 to 17:00.
	 */
	private function save_hours(): void {
		$range = array( array( '09:00', '17:00' ) );
		$week  = Week::from_array(
			array(
				'mon' => $range,
				'tue' => $range,
				'wed' => $range,
				'thu' => $range,
				'fri' => $range,
			)
		);
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	public function test_is_registered() {
		$this->assertTrue( shortcode_exists( 'performant_opening_hours' ) );
	}

	public function test_defaults_match_the_table_with_label_and_exceptions() {
		$this->save_hours();
		$expected = Table::render(
			array(
				'label'      => true,
				'exceptions' => true,
			)
		);
		$this->assertNotSame( '', $expected );
		$this->assertSame( $expected, do_shortcode( '[performant_opening_hours]' ) );
	}

	public function test_label_no_in_any_case_drops_the_label() {
		$this->save_hours();
		$expected = Table::render(
			array(
				'label'      => false,
				'exceptions' => true,
			)
		);
		$this->assertSame( $expected, do_shortcode( '[performant_opening_hours label=" NO "]' ) );
		$this->assertNotSame( do_shortcode( '[performant_opening_hours]' ), $expected );
	}

	/**
	 * Saves a closed exception 10 days from today, in the site's time zone, so it falls in the 60-day window.
	 */
	private function save_upcoming_exception(): void {
		$date = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '+10 days' )->format( 'Y-m-d' );
		$list = Exceptions::from_array(
			array(
				array(
					'from'   => $date,
					'closed' => true,
					'note'   => 'Staff training',
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $list );
		( new Store() )->save_exceptions( $list );
	}

	public function test_exceptions_no_drops_the_list() {
		$this->save_hours();
		$this->save_upcoming_exception();

		$default = do_shortcode( '[performant_opening_hours]' );
		$this->assertStringContainsString( 'perfhours-exceptions', $default );
		$this->assertStringContainsString( 'Staff training', $default );

		$no_list = do_shortcode( '[performant_opening_hours exceptions="no"]' );
		$this->assertStringNotContainsString( 'perfhours-exceptions', $no_list );
		$this->assertStringNotContainsString( 'Staff training', $no_list );
		$this->assertSame(
			Table::render(
				array(
					'label'      => true,
					'exceptions' => false,
				)
			),
			$no_list
		);
	}

	public function test_any_other_value_means_yes() {
		$this->save_hours();
		$this->save_upcoming_exception();

		$default = do_shortcode( '[performant_opening_hours]' );
		$this->assertStringContainsString( 'perfhours-exceptions', $default );
		$this->assertSame(
			$default,
			do_shortcode( '[performant_opening_hours label="maybe" exceptions="off"]' )
		);
	}

	public function test_fresh_site_prints_nothing() {
		$this->assertSame( '', do_shortcode( '[performant_opening_hours]' ) );
	}

	public function test_renders_in_a_text_widget() {
		$this->save_hours();
		$html = apply_filters( 'widget_text_content', '[performant_opening_hours]' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$this->assertStringContainsString( '<div class="perfhours">', $html );
		$this->assertStringContainsString( '<table', $html );
	}

	public function test_new_options_are_off_by_default() {
		$this->save_hours();
		$this->assertSame(
			do_shortcode( '[performant_opening_hours]' ),
			do_shortcode( '[performant_opening_hours highlight="no" soon="no" countdown="no" until="no"]' )
		);
		$this->assertStringNotContainsString( 'data-perfhours-days', do_shortcode( '[performant_opening_hours]' ) );
	}

	public function test_only_yes_turns_a_new_option_on() {
		$this->save_hours();
		$this->assertStringContainsString( 'data-perfhours-days', do_shortcode( '[performant_opening_hours highlight="yes"]' ) );
		$expected = array(
			'soon="YES"'      => 'data-perfhours-text-closing-soon',
			'countdown="yes"' => 'data-perfhours-text-closes-in',
			'until=" yes "'   => 'data-perfhours-labels',
		);
		foreach ( $expected as $att => $marker ) {
			$this->assertStringContainsString( $marker, do_shortcode( "[performant_opening_hours $att]" ), $att );
		}
		$this->assertStringNotContainsString( 'data-perfhours-days', do_shortcode( '[performant_opening_hours highlight="ye"]' ) );
		$this->assertStringNotContainsString( 'data-perfhours-labels', do_shortcode( '[performant_opening_hours until="ye"]' ) );
	}
}
