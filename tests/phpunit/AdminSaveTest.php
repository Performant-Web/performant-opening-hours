<?php
/**
 * Admin\Save: the settings form handler (SPEC F1).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Admin\Save;
use WP_UnitTestCase;

/**
 * Covers SPEC F1 and §9 component 14.
 */
class AdminSaveTest extends WP_UnitTestCase {

	/**
	 * The captured redirect.
	 *
	 * @var string
	 */
	private string $location = '';

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->location = '';
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->location = $location;
				return false;
			}
		);
	}

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Post the form as the current user and return the redirect's query args.
	 *
	 * @param array<string, mixed> $fields Posted fields.
	 * @return array<string, string> The redirect's query args.
	 */
	private function submit( array $fields ): array {
		// phpcs:disable WordPress.Security
		$_POST                  = wp_slash( $fields );
		$_POST['_wpnonce']      = wp_create_nonce( 'perfhours_save' );
		$_REQUEST               = $_POST;
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';
		// phpcs:enable WordPress.Security
		Save::handle();
		$query = array();
		wp_parse_str( (string) wp_parse_url( $this->location, PHP_URL_QUERY ), $query );
		return $query;
	}

	private function week_option(): mixed {
		return get_option( 'perfhours_week' );
	}

	private function range( string $from, string $to ): array {
		return array(
			'from' => $from,
			'to'   => $to,
		);
	}

	public function test_saves_two_ranges(): void {
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '09:00', '12:00' ), $this->range( '13:00', '17:00' ), $this->range( '', '' ) ) ) ) );
		$this->assertSame( 'saved', $query['perfhours_notice'] );
		$this->assertSame( array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), $this->week_option()['mon'] );
	}

	public function test_saves_overnight(): void {
		$this->submit( array( 'perfhours_week' => array( 'fri' => array( $this->range( '22:00', '02:00' ) ) ) ) );
		$this->assertSame( array( array( '22:00', '02:00' ) ), $this->week_option()['fri'] );
	}

	public function test_refuses_midnight_to_midnight_and_changes_nothing(): void {
		update_option( 'perfhours_week', array( 'mon' => array( array( '08:00', '09:00' ) ) ) );
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '00:00', '00:00' ) ) ) ) );
		$this->assertStringContainsString( 'Use 00:00 to 24:00 for a full day', $query['perfhours_error'] );
		$this->assertSame( array( array( '08:00', '09:00' ) ), $this->week_option()['mon'] );
	}

	public function test_refused_save_keeps_stored_week_and_keep_data(): void {
		update_option( 'perfhours_week', array( 'mon' => array( array( '08:00', '09:00' ) ) ) );
		update_option( 'perfhours_keep_data', true );
		$query = $this->submit(
			array(
				'perfhours_week' => array( 'mon' => array( $this->range( '9am', '17:00' ) ) ),
			)
		);
		$this->assertArrayHasKey( 'perfhours_error', $query );
		$this->assertSame( array( array( '08:00', '09:00' ) ), $this->week_option()['mon'] );
		$this->assertTrue( (bool) get_option( 'perfhours_keep_data' ) );
	}

	public function test_overlap_names_day_and_texts_not_saved(): void {
		$query = $this->submit(
			array(
				'perfhours_week'  => array( 'tue' => array( $this->range( '09:00', '12:00' ), $this->range( '11:00', '13:00' ) ) ),
				'perfhours_texts' => array( 'open' => 'Come in' ),
			)
		);
		$this->assertStringContainsString( 'Tuesday', $query['perfhours_error'] );
		$this->assertFalse( get_option( 'perfhours_texts' ) );
	}

	public function test_bad_time_names_field(): void {
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '9am', '17:00' ) ) ) ) );
		$this->assertStringContainsString( 'From', $query['perfhours_error'] );
		$this->assertFalse( $this->week_option() );
	}

	public function test_bad_second_to_names_the_field_and_range(): void {
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '09:00', '12:00' ), $this->range( '13:00', '24:30' ) ) ) ) );
		$this->assertStringStartsWith( 'Monday, To, range 2: the To time must be HH:MM', $query['perfhours_error'] );
	}

	public function test_range_number_is_the_screen_position_when_range_one_is_empty(): void {
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '', '' ), $this->range( '13:00', '24:30' ) ) ) ) );
		$this->assertStringStartsWith( 'Monday, To, range 2: ', $query['perfhours_error'] );
	}

	public function test_closed_day_saves_no_ranges(): void {
		$this->submit(
			array(
				'perfhours_week' => array(
					'mon' => array(
						'closed' => '1',
						$this->range( '09:00', '17:00' ),
					),
				),
			)
		);
		$this->assertSame( array(), $this->week_option()['mon'] );
	}

	public function test_long_text_refused(): void {
		$query = $this->submit( array( 'perfhours_texts' => array( 'open' => str_repeat( 'a', 81 ) ) ) );
		$this->assertArrayHasKey( 'perfhours_error', $query );
		$this->assertFalse( get_option( 'perfhours_texts' ) );
	}

	public function test_soon_window_out_of_range_is_refused_naming_the_field_and_changes_nothing(): void {
		update_option( 'perfhours_texts', array( 'open' => 'Kept' ) );
		$query = $this->submit(
			array(
				'perfhours_week'  => array( 'mon' => array( $this->range( '09:00', '17:00' ) ) ),
				'perfhours_texts' => array(
					'open'         => 'New',
					'soon_minutes' => '241',
				),
			)
		);
		$this->assertStringContainsString( 'Soon means (minutes)', $query['perfhours_error'] );
		$this->assertSame( wp_hash( $query['perfhours_error'] ), $query['perfhours_sig'] );
		$this->assertFalse( get_option( 'perfhours_week' ) );
		$this->assertSame( array( 'open' => 'Kept' ), get_option( 'perfhours_texts' ) );
	}

	public function test_valid_post_saves_all_seven_new_keys(): void {
		$query = $this->submit(
			array(
				'perfhours_texts' => array(
					'soon_minutes' => '15',
					'closing_soon' => 'Almost shut',
					'opening_soon' => 'Almost open',
					'closes_in'    => 'Shuts in {time}',
					'opens_in'     => 'Opens in {time}!',
					'open_until'   => 'Here until {time}',
					'opens_at'     => 'Back {time}',
				),
			)
		);
		$this->assertArrayNotHasKey( 'perfhours_error', $query );
		$saved = get_option( 'perfhours_texts' );
		$this->assertSame( 15, $saved['soon_minutes'] );
		$this->assertSame( 'Here until {time}', $saved['open_until'] );
		$this->assertSame( 'Almost shut', $saved['closing_soon'] );
		$this->assertSame( 'Back {time}', $saved['opens_at'] );
	}

	public function test_schema_and_keep_data_on_and_off(): void {
		$this->submit(
			array(
				'perfhours_schema'    => '1',
				'perfhours_keep_data' => '1',
			)
		);
		$this->assertTrue( (bool) get_option( 'perfhours_schema' ) );
		$this->assertTrue( (bool) get_option( 'perfhours_keep_data' ) );
		$this->submit( array() );
		$this->assertFalse( (bool) get_option( 'perfhours_schema' ) );
		$this->assertFalse( (bool) get_option( 'perfhours_keep_data' ) );
	}

	public function test_address_is_saved_and_cleaned(): void {
		$this->submit(
			array(
				'perfhours_address' => array(
					'streetAddress'   => ' <i>1 Main Street</i> ',
					'addressLocality' => 'Toronto',
					'addressCountry'  => 'CA',
				),
			)
		);
		$saved = get_option( 'perfhours_address' );
		$this->assertSame( '1 Main Street', $saved['streetAddress'] );
		$this->assertSame( '', $saved['postalCode'] );
		$this->assertTrue( ( new \Performant\OpeningHours\Model\Store() )->address_complete() );
	}

	public function test_signature_matches_error(): void {
		$query = $this->submit( array( 'perfhours_week' => array( 'mon' => array( $this->range( '9am', '17:00' ) ) ) ) );
		$this->assertSame( wp_hash( $query['perfhours_error'] ), $query['perfhours_sig'] );
	}
}
