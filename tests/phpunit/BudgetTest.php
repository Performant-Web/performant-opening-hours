<?php
/**
 * The query budgets (SPEC §10): the page with the block, and our screen with 200 exceptions.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use Performant\OpeningHours\Admin\Screen;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Schema\Output;
use WP_UnitTestCase;

/**
 * Counts $wpdb queries from a cold request. What WordPress reads before any page (the autoloaded options and the signed-in user) is loaded first and not counted: it is the baseline.
 */
class BudgetTest extends WP_UnitTestCase {

	private const BLOCK = '<!-- wp:performant-opening-hours/hours /-->';

	protected function setUp(): void {
		parent::setUp();
		Output::reset();
		update_option( 'timezone_string', 'America/Toronto' );

		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );

		$store = new Store();
		$store->save_week( $week );
		$store->save_schema( true );
		$store->save_address(
			array(
				'streetAddress'   => '1 Main Street',
				'addressLocality' => 'Toronto',
				'addressRegion'   => 'ON',
				'postalCode'      => 'M5V 1A1',
				'addressCountry'  => 'CA',
			)
		);
		$store->save_exceptions( $this->two_hundred_exceptions() );
	}

	protected function tearDown(): void {
		Output::reset();
		parent::tearDown();
	}

	/**
	 * 200 one-day closures on consecutive dates from 2027-01-01, the most the screen allows.
	 *
	 * @return Exceptions
	 */
	private function two_hundred_exceptions(): Exceptions {
		$exceptions = Exceptions::from_array( array() );
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		$start = new DateTimeImmutable( '2027-01-01' );
		for ( $i = 0; $i < 200; $i++ ) {
			$day        = $start->modify( "+{$i} day" )->format( 'Y-m-d' );
			$exceptions = $exceptions->add(
				array(
					'from'   => $day,
					'to'     => $day,
					'closed' => true,
				)
			);
			$this->assertInstanceOf( Exceptions::class, $exceptions );
		}
		$this->assertSame( 200, $exceptions->count() );
		return $exceptions;
	}

	/**
	 * Empties the object cache, then loads what WordPress loads before any page: the autoloaded options and the signed-in user.
	 */
	private function cold_request(): void {
		wp_cache_flush();
		get_option( 'timezone_string' );
		wp_get_current_user();
	}

	/**
	 * Queries that $callback runs, after a cold request.
	 *
	 * @param callable $callback What to run.
	 * @return int
	 */
	private function queries_for( callable $callback ): int {
		global $wpdb;
		$this->cold_request();
		$before = $wpdb->num_queries;
		$callback();
		return $wpdb->num_queries - $before;
	}

	/**
	 * Renders the block and the schema print, as a page with the block does.
	 */
	private function render_page(): void {
		ob_start();
		do_blocks( self::BLOCK );
		Output::print();
		ob_end_clean();
	}

	/**
	 * Prints one measurement line in the test output; it is never asserted (DECISIONS row 109).
	 *
	 * @param string $label   What was measured.
	 * @param int    $queries Queries counted.
	 * @param float  $started microtime( true ) at the start.
	 */
	private function report( string $label, int $queries, float $started ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
		fwrite( STDERR, sprintf( "\nBudget: %s, %d queries, %.1f ms\n", $label, $queries, ( microtime( true ) - $started ) * 1000 ) );
	}

	public function test_page_with_the_block_reads_options_at_most_once() {
		$started = microtime( true );
		$queries = $this->queries_for( array( $this, 'render_page' ) );
		$this->report( 'block page, first render', $queries, $started );

		$this->assertLessThanOrEqual( 1, $queries );
	}

	public function test_a_second_render_in_the_same_request_reads_nothing() {
		global $wpdb;
		$this->cold_request();
		$this->render_page();

		$before = $wpdb->num_queries;
		$this->render_page();

		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_our_screen_with_200_exceptions_runs_at_most_8_queries() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$started = microtime( true );
		$queries = $this->queries_for(
			static function () {
				ob_start();
				Screen::render();
				ob_end_clean();
			}
		);
		$this->report( 'settings screen with 200 exceptions', $queries, $started );

		$this->assertLessThanOrEqual( 8, $queries );
	}
}
