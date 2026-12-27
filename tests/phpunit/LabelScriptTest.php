<?php
/**
 * Assets\LabelScript: the open-now script is on a page only when a label is (SPEC F4, §9 component 9, §10).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Assets\LabelScript;
use Performant\OpeningHours\Assets\LiveScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Label;
use WP_UnitTestCase;

/**
 * Each test starts with the handle registered, as `init` does, and nothing enqueued.
 */
class LabelScriptTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		// A v0.2 render left in the queue by another test would count the label script as enqueued, as its dependency.
		wp_dequeue_script( LiveScript::HANDLE );
		LabelScript::register();
	}

	protected function tearDown(): void {
		wp_dequeue_script( LabelScript::HANDLE );
		wp_deregister_script( LabelScript::HANDLE );
		parent::tearDown();
	}

	private function save_monday_hours(): void {
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	/**
	 * How many times the handle is in the enqueue queue.
	 */
	private function queued(): int {
		return count( array_keys( wp_scripts()->queue, LabelScript::HANDLE, true ) );
	}

	public function test_registers_a_deferred_footer_script_with_no_dependencies(): void {
		$script = wp_scripts()->query( LabelScript::HANDLE, 'registered' );
		$this->assertInstanceOf( \_WP_Dependency::class, $script );
		$this->assertSame( array(), $script->deps );
		$this->assertStringEndsWith( 'assets/label.js', $script->src );
		$this->assertSame( 'defer', wp_scripts()->get_data( LabelScript::HANDLE, 'strategy' ) );
		$this->assertSame( 1, wp_scripts()->get_data( LabelScript::HANDLE, 'group' ) );
	}

	public function test_a_rendered_label_enqueues_the_script_once(): void {
		$this->save_monday_hours();

		$this->assertNotSame( '', Label::render( time() ) );
		$this->assertTrue( wp_script_is( LabelScript::HANDLE, 'enqueued' ) );

		Label::render( time() );
		$this->assertSame( 1, $this->queued() );
	}

	public function test_nothing_saved_enqueues_nothing(): void {
		$this->assertSame( '', Label::render( time() ) );
		$this->assertFalse( wp_script_is( LabelScript::HANDLE, 'enqueued' ) );
	}

	public function test_a_page_with_no_label_enqueues_nothing(): void {
		$this->save_monday_hours();
		$this->assertFalse( wp_script_is( LabelScript::HANDLE, 'enqueued' ) );
	}

	public function test_script_is_at_most_one_kilobyte_gzipped(): void {
		$source = file_get_contents( PERFHOURS_DIR . '/assets/label.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertIsString( $source );
		$this->assertLessThanOrEqual( 1024, strlen( (string) gzencode( $source, 9 ) ) );
	}
}
