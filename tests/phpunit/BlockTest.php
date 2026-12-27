<?php
/**
 * Block: performant-opening-hours/hours prints Render\Table (SPEC F3, §9 component 7).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Table;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Covers the registration and the two toggles.
 */
class BlockTest extends WP_UnitTestCase {

	private const NAME = 'performant-opening-hours/hours';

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

	/**
	 * Renders the block as a post would.
	 *
	 * @param array<string, mixed> $attrs The block's attributes.
	 */
	private function render( array $attrs = array() ): string {
		return render_block(
			array(
				'blockName'    => self::NAME,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	public function test_is_registered_with_both_toggles_on_by_default() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( self::NAME );
		$this->assertNotNull( $type );
		$this->assertTrue( $type->attributes['showLabel']['default'] );
		$this->assertTrue( $type->attributes['showExceptions']['default'] );
		$this->assertTrue( $type->is_dynamic() );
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
		$this->assertSame( $expected, $this->render() );
	}

	public function test_show_label_false_has_no_label() {
		$this->save_hours();
		$expected = Table::render(
			array(
				'label'      => false,
				'exceptions' => true,
			)
		);
		$this->assertSame( $expected, $this->render( array( 'showLabel' => false ) ) );
		$this->assertNotSame( $this->render(), $expected );
	}

	public function test_show_exceptions_false_drops_the_list() {
		$this->save_hours();
		$expected = Table::render(
			array(
				'label'      => true,
				'exceptions' => false,
			)
		);
		$this->assertSame( $expected, $this->render( array( 'showExceptions' => false ) ) );
	}

	public function test_fresh_site_prints_nothing() {
		$this->assertSame( '', $this->render() );
	}

	public function test_has_the_four_new_attributes_off_by_default() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( self::NAME );
		foreach ( array( 'highlightToday', 'showSoon', 'showCountdown', 'showUntil' ) as $name ) {
			$this->assertFalse( $type->attributes[ $name ]['default'], $name );
		}
	}

	public function test_highlight_today_adds_the_days_data() {
		$this->save_hours();
		$this->assertStringNotContainsString( 'data-perfhours-days', $this->render() );
		$this->assertStringContainsString( 'data-perfhours-days', $this->render( array( 'highlightToday' => true ) ) );
	}

	public function test_show_soon_without_the_label_adds_no_label() {
		$this->save_hours();
		$this->assertSame(
			$this->render( array( 'showLabel' => false ) ),
			$this->render(
				array(
					'showLabel' => false,
					'showSoon'  => true,
				)
			)
		);
	}

	public function test_label_options_reach_the_table() {
		$this->save_hours();
		$this->assertStringContainsString( 'data-perfhours-labels', $this->render( array( 'showUntil' => true ) ) );
	}
}
