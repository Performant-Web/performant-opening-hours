<?php
/**
 * Model\Store: the v0.2 soon window and the six new texts in perfhours_texts (SPEC §9b Data, F9, F10).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * A v0.1 option reads with defaults; the new keys validate and refuse with the field named.
 */
class TextsTest extends WP_UnitTestCase {

	public function test_v01_option_reads_saved_texts_and_new_defaults() {
		update_option(
			'perfhours_texts',
			array(
				'neutral' => 'Hours',
				'open'    => 'Yes',
				'closed'  => 'No',
			),
			false
		);
		$store = new Store();
		$texts = $store->texts();
		$this->assertSame( 'Hours', $texts['neutral'] );
		$this->assertSame( 'Yes', $texts['open'] );
		$this->assertSame( 'No', $texts['closed'] );
		$this->assertSame( 'Closing soon', $texts['closing_soon'] );
		$this->assertSame( 'Opening soon', $texts['opening_soon'] );
		$this->assertSame( 'Closes in {time}', $texts['closes_in'] );
		$this->assertSame( 'Opens in {time}', $texts['opens_in'] );
		$this->assertSame( 'Open until {time}', $texts['open_until'] );
		$this->assertSame( 'Opens {time}', $texts['opens_at'] );
		$this->assertCount( 9, $texts );
		$this->assertSame( 30, $store->soon_minutes() );
	}

	public function test_stored_soon_minutes_is_read_when_in_range() {
		update_option( 'perfhours_texts', array( 'soon_minutes' => 60 ), false );
		$this->assertSame( 60, ( new Store() )->soon_minutes() );
	}

	public function test_soon_minutes_outside_the_range_is_refused_with_the_field_named() {
		foreach ( array( 4, 241, '12.5', 'abc', '-5' ) as $bad ) {
			$store  = new Store();
			$result = $store->save_texts( array( 'soon_minutes' => $bad ) );
			$this->assertInstanceOf( WP_Error::class, $result, (string) $bad );
			$this->assertSame( 'perfhours_soon_range', $result->get_error_code(), (string) $bad );
			$this->assertStringContainsString( 'Soon means (minutes)', $result->get_error_message(), (string) $bad );
		}
		$this->assertFalse( get_option( 'perfhours_texts' ) );
	}

	public function test_soon_minutes_bounds_and_empty_are_saved() {
		$this->assertTrue( ( new Store() )->save_texts( array( 'soon_minutes' => 5 ) ) );
		$this->assertSame( 5, ( new Store() )->soon_minutes() );
		$this->assertTrue( ( new Store() )->save_texts( array( 'soon_minutes' => '240' ) ) );
		$this->assertSame( 240, ( new Store() )->soon_minutes() );
		$this->assertTrue( ( new Store() )->save_texts( array( 'soon_minutes' => '' ) ) );
		$this->assertSame( 30, ( new Store() )->soon_minutes() );
	}

	public function test_a_long_countdown_is_refused_with_its_label_and_nothing_changes() {
		$store  = new Store();
		$result = $store->save_texts( array( 'closes_in' => str_repeat( 'a', 81 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfhours_text_too_long', $result->get_error_code() );
		$this->assertStringContainsString( 'Countdown while open', $result->get_error_message() );
		$this->assertFalse( get_option( 'perfhours_texts' ) );
	}

	public function test_an_empty_open_until_saves_as_its_default() {
		$this->assertTrue( ( new Store() )->save_texts( array( 'open_until' => '  ' ) ) );
		$this->assertSame( 'Open until {time}', ( new Store() )->texts()['open_until'] );
	}

	public function test_markup_in_a_text_is_stripped_before_it_is_stored() {
		$this->assertTrue( ( new Store() )->save_texts( array( 'closes_in' => '<script>alert(1)</script>Closes in {time}' ) ) );
		$this->assertStringNotContainsString( '<', ( new Store() )->texts()['closes_in'] );
	}
}
