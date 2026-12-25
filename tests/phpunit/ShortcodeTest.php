<?php
/**
 * Shortcode: [performant_opening_hours] prints Render\Table (SPEC F3, §9 component 8).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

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

	public function test_exceptions_no_drops_the_list() {
		$this->save_hours();
		$expected = Table::render(
			array(
				'label'      => true,
				'exceptions' => false,
			)
		);
		$this->assertSame( $expected, do_shortcode( '[performant_opening_hours exceptions="no"]' ) );
	}

	public function test_any_other_value_means_yes() {
		$this->save_hours();
		$this->assertSame(
			do_shortcode( '[performant_opening_hours]' ),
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
}
