<?php
/**
 * Model\Exceptions: dated exceptions (SPEC F2).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Model\Exceptions;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers dates, spans, the shared-date rule, the cap and the note.
 */
class ExceptionsTest extends WP_UnitTestCase {

	private function ok( $result ): Exceptions {
		$this->assertNotWPError( $result );
		return $result;
	}

	private function closed( string $from, ?string $to = null ): array {
		return array(
			'from'   => $from,
			'to'     => $to ?? $from,
			'closed' => true,
		);
	}

	public function test_closed_and_hours_for_date(): void {
		$set = $this->ok( Exceptions::from_array( array( $this->closed( '2026-12-25' ) ) ) );
		$set = $this->ok(
			$set->add(
				array(
					'from'   => '2026-12-24',
					'ranges' => array( array( '09:00', '13:00' ) ),
				)
			)
		);

		$this->assertSame( array(), $set->for_date( '2026-12-25' )['ranges'] );
		$this->assertTrue( $set->for_date( '2026-12-25' )['closed'] );
		$this->assertSame( array( array( '09:00', '13:00' ) ), $set->for_date( '2026-12-24' )['ranges'] );
		$this->assertNull( $set->for_date( '2026-12-26' ) );
		$this->assertSame( '2026-12-24', $set->to_array()[0]['from'] );
	}

	public function test_span_applies_on_each_date_inside_it(): void {
		$set = $this->ok( Exceptions::from_array( array( $this->closed( '2027-01-02', '2027-01-09' ) ) ) );

		foreach ( array( '2027-01-02', '2027-01-05', '2027-01-09' ) as $day ) {
			$this->assertNotNull( $set->for_date( $day ), $day );
		}
		$this->assertNull( $set->for_date( '2027-01-01' ) );
		$this->assertNull( $set->for_date( '2027-01-10' ) );
	}

	public function test_shared_date_is_refused_naming_the_existing_one(): void {
		$set    = $this->ok( Exceptions::from_array( array( $this->closed( '2027-01-02', '2027-01-09' ) ) ) );
		$result = $set->add( $this->closed( '2027-01-05' ) );

		$this->assertWPError( $result );
		$this->assertStringContainsString( '2027-01-02 – 2027-01-09', $result->get_error_message() );
	}

	public function test_bad_dates_are_refused(): void {
		$this->assertWPError( Exceptions::from_array( array( $this->closed( '2027-01-09', '2027-01-02' ) ) ) );
		$this->assertWPError( Exceptions::from_array( array( $this->closed( '2027-02-30' ) ) ) );
		$this->assertWPError( Exceptions::from_array( array( $this->closed( '27-1-5' ) ) ) );
		$this->assertWPError( Exceptions::from_array( array( array( 'closed' => true ) ) ) );
		$this->ok( Exceptions::from_array( array( $this->closed( '2028-02-29' ) ) ) );
	}

	public function test_open_without_hours_is_refused_and_closed_drops_ranges(): void {
		$result = Exceptions::from_array( array( array( 'from' => '2027-03-01' ) ) );
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'Add hours or tick Closed', $result->get_error_message() );

		$bad = Exceptions::from_array(
			array(
				array(
					'from'   => '2027-03-01',
					'ranges' => array( array( '9:00', '12:00' ) ),
				),
			)
		);
		$this->assertWPError( $bad );

		$set = $this->ok(
			Exceptions::from_array(
				array(
					array(
						'from'   => '2027-03-01',
						'closed' => true,
						'ranges' => array( array( '09:00', '12:00' ) ),
					),
				)
			)
		);
		$this->assertSame( array(), $set->to_array()[0]['ranges'] );
	}

	public function test_cap_of_200_and_remove(): void {
		$set  = $this->ok( Exceptions::from_array( array() ) );
		$base = strtotime( '2027-01-01' );
		for ( $i = 0; $i < 200; $i++ ) {
			$set = $this->ok( $set->add( $this->closed( gmdate( 'Y-m-d', $base + $i * DAY_IN_SECONDS ) ) ) );
		}
		$this->assertSame( 200, $set->count() );

		$extra  = $this->closed( '2030-01-01' );
		$result = $set->add( $extra );
		$this->assertWPError( $result );
		$this->assertSame( 'You have 200 exceptions, the most allowed. Remove past exceptions to add more.', $result->get_error_message() );

		$set = $set->remove( '2027-01-01', '2027-01-01' );
		$this->assertSame( 199, $set->count() );
		$this->ok( $set->add( $extra ) );
	}

	public function test_note_is_sanitised_and_limited(): void {
		$long         = $this->closed( '2027-01-05' );
		$long['note'] = str_repeat( 'a', 121 );
		$this->assertWPError( Exceptions::from_array( array( $long ) ) );

		$tagged         = $this->closed( '2027-01-05' );
		$tagged['note'] = 'Closed <script>alert(1)</script> today';
		$set            = $this->ok( Exceptions::from_array( array( $tagged ) ) );
		// What sanitize_text_field() stores: the script element and its text are removed.
		$this->assertSame( 'Closed today', $set->to_array()[0]['note'] );

		$edge         = $this->closed( '2027-01-05' );
		$edge['note'] = str_repeat( 'é', 120 );
		$this->ok( Exceptions::from_array( array( $edge ) ) );
	}

	public function test_upcoming_and_past_split_on_to_and_sort_by_from(): void {
		$set = $this->ok(
			Exceptions::from_array(
				array(
					$this->closed( '2027-03-01' ),
					$this->closed( '2026-12-20', '2026-12-31' ),
					$this->closed( '2026-11-01' ),
					$this->closed( '2027-02-01' ),
				)
			)
		);

		$froms = static fn( array $items ): array => array_column( $items, 'from' );
		$this->assertSame( array( '2026-11-01' ), $froms( $set->past( '2026-12-31' ) ) );
		$this->assertSame( array( '2026-12-20', '2027-02-01', '2027-03-01' ), $froms( $set->upcoming( '2026-12-31' ) ) );
		$this->assertSame( array( '2026-11-01', '2026-12-20' ), $froms( $set->past( '2027-01-01' ) ) );
	}
}
