<?php
/**
 * Schema\Output: one JSON-LD block, only when on, with the address (SPEC F5, Must never 6, §15 Q1).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Table;
use Performant\OpeningHours\Schema\Output;
use WP_UnitTestCase;

/**
 * Covers the tick, the mark, once per request, the filter, the address and the escaping.
 */
class SchemaOutputTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		Output::reset();
		update_option( 'timezone_string', 'America/Toronto' );
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		$store = new Store();
		$store->save_week( $week );
		$store->save_address(
			array(
				'streetAddress'   => '1 Main Street',
				'addressLocality' => 'Toronto',
				'addressRegion'   => 'ON',
				'postalCode'      => 'M5V 1A1',
				'addressCountry'  => 'CA',
			)
		);
	}

	protected function tearDown(): void {
		Output::reset();
		parent::tearDown();
	}

	/**
	 * What print() echoes.
	 *
	 * @return string
	 */
	private function printed(): string {
		ob_start();
		Output::print();
		return (string) ob_get_clean();
	}

	/**
	 * Renders the table, which marks the request.
	 */
	private function render(): void {
		$this->assertNotSame( '', Table::render( array() ) );
	}

	/**
	 * The decoded node from one script tag.
	 *
	 * @param string $html The printed markup.
	 * @return array<string, mixed>
	 */
	private function node( string $html ): array {
		$this->assertSame( 1, preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches ) );
		$node = json_decode( $matches[1][0], true );
		$this->assertIsArray( $node );
		return $node;
	}

	public function test_nothing_when_the_tick_is_off() {
		$this->render();
		$this->assertSame( '', $this->printed() );
	}

	public function test_nothing_without_a_render() {
		( new Store() )->save_schema( true );
		$this->assertSame( '', $this->printed() );
	}

	public function test_two_renders_print_one_block_with_address_and_specification() {
		( new Store() )->save_schema( true );
		$this->render();
		$this->render();
		$html = $this->printed() . $this->printed();
		$node = $this->node( $html );
		$this->assertSame( 'LocalBusiness', $node['@type'] );
		$this->assertSame( home_url( '/#perfhours-business' ), $node['@id'] );
		$this->assertSame( perfhours_get_specification(), $node['openingHoursSpecification'] );
		$this->assertSame( 'PostalAddress', $node['address']['@type'] );
		$this->assertSame( '1 Main Street', $node['address']['streetAddress'] );
		$this->assertSame( 'CA', $node['address']['addressCountry'] );
	}

	public function test_the_filter_returning_false_prints_nothing_but_data_stays() {
		( new Store() )->save_schema( true );
		add_filter( 'perfhours_print_schema', '__return_false' );
		$this->render();
		$this->assertSame( '', $this->printed() );
		$this->assertNotSame( array(), perfhours_get_specification() );
	}

	public function test_nothing_without_a_complete_address() {
		$store = new Store();
		$store->save_schema( true );
		$store->save_address( array( 'streetAddress' => '1 Main Street' ) );
		$this->assertFalse( $store->address_complete() );
		$this->render();
		$this->assertSame( '', $this->printed() );
	}

	public function test_a_hostile_site_name_does_not_end_the_tag() {
		( new Store() )->save_schema( true );
		update_option( 'blogname', '</script><script>alert(1)</script>' );
		$this->render();
		$html = $this->printed();
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertSame( '</script><script>alert(1)</script>', $this->node( $html )['name'] );
	}

	public function test_the_address_is_cleaned_and_cut() {
		$store = new Store();
		$store->save_address(
			array(
				'streetAddress' => '<b>1 Main</b> ' . str_repeat( 'x', 200 ),
				'other'         => 'ignored',
			)
		);
		$address = $store->address();
		$this->assertSame( Store::ADDRESS_KEYS, array_keys( $address ) );
		$this->assertSame( Store::MAX_ADDRESS, mb_strlen( $address['streetAddress'] ) );
		$this->assertStringStartsWith( '1 Main x', $address['streetAddress'] );
	}
}
