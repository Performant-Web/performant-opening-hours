<?php
/**
 * Admin exceptions: add, list and Remove (SPEC F2).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Admin\Save;
use Performant\OpeningHours\Admin\Screen;
use Performant\OpeningHours\Model\Exceptions;
use WP_UnitTestCase;

/**
 * Covers SPEC F2 and §9 Hooks.
 */
class AdminExceptionsTest extends WP_UnitTestCase {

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
	 * Post to a handler and return the redirect's query args.
	 *
	 * @param string               $action Nonce action.
	 * @param array<string, mixed> $fields Fields.
	 * @param string               $nonce  Nonce action to sign with.
	 * @return array<string, string>
	 */
	private function post( string $action, array $fields, string $nonce = '' ): array {
		// phpcs:disable WordPress.Security
		$_POST                  = wp_slash( $fields );
		$_POST['_wpnonce']      = wp_create_nonce( '' === $nonce ? $action : $nonce );
		$_REQUEST               = $_POST;
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';
		// phpcs:enable WordPress.Security
		'perfhours_save' === $action ? Save::handle() : Save::remove();
		$query = array();
		wp_parse_str( (string) wp_parse_url( $this->location, PHP_URL_QUERY ), $query );
		return $query;
	}

	/**
	 * Add one exception through the form handler.
	 *
	 * @param array<string, mixed> $exception The perfhours_exception fields.
	 * @return array<string, string>
	 */
	private function add( array $exception ): array {
		return $this->post(
			'perfhours_save',
			array(
				'perfhours_section'   => 'exception',
				'perfhours_exception' => $exception,
			)
		);
	}

	private function stored(): array {
		$list = get_option( 'perfhours_exceptions' );
		return is_array( $list ) ? $list : array();
	}

	private function html(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_adds_a_closed_day(): void {
		$query = $this->add(
			array(
				'from'   => '2026-12-25',
				'closed' => '1',
				'note'   => 'Christmas',
			)
		);
		$this->assertSame( 'saved', $query['perfhours_notice'] );
		$this->assertSame( '2026-12-25', $this->stored()[0]['from'] );
		$this->assertSame( '2026-12-25', $this->stored()[0]['to'] );
		$this->assertTrue( $this->stored()[0]['closed'] );
	}

	public function test_adds_hours(): void {
		$this->add(
			array(
				'from'   => '2027-03-01',
				'ranges' => array(
					array(
						'from' => '10:00',
						'to'   => '14:00',
					),
				),
			)
		);
		$this->assertSame( array( array( '10:00', '14:00' ) ), $this->stored()[0]['ranges'] );
	}

	public function test_hours_or_closed_required(): void {
		$query = $this->add( array( 'from' => '2027-03-01' ) );
		$this->assertStringContainsString( 'Add hours or tick Closed', $query['perfhours_error'] );
		$this->assertSame( array(), $this->stored() );
	}

	public function test_shared_date_refused_naming_the_first(): void {
		$this->add(
			array(
				'from'   => '2027-01-02',
				'to'     => '2027-01-09',
				'closed' => '1',
			)
		);
		$query = $this->add(
			array(
				'from'   => '2027-01-05',
				'closed' => '1',
			)
		);
		$this->assertStringContainsString( '2027-01-02 – 2027-01-09', $query['perfhours_error'] );
		$this->assertCount( 1, $this->stored() );
	}

	public function test_impossible_date_refused(): void {
		$query = $this->add(
			array(
				'from'   => '2027-02-30',
				'closed' => '1',
			)
		);
		$this->assertArrayHasKey( 'perfhours_error', $query );
		$this->assertSame( array(), $this->stored() );
	}

	public function test_cap_refused(): void {
		$list = array();
		for ( $i = 0; $i < Exceptions::MAX; $i++ ) {
			$day    = gmdate( 'Y-m-d', strtotime( '2030-01-01 +' . $i . ' days' ) );
			$list[] = array(
				'from'   => $day,
				'to'     => $day,
				'closed' => true,
				'ranges' => array(),
				'note'   => '',
			);
		}
		update_option( 'perfhours_exceptions', $list );
		$query = $this->add(
			array(
				'from'   => '2035-01-01',
				'closed' => '1',
			)
		);
		$this->assertStringContainsString( 'the most allowed', $query['perfhours_error'] );
		$this->assertCount( Exceptions::MAX, $this->stored() );
	}

	public function test_note_is_escaped_on_the_screen(): void {
		update_option(
			'perfhours_exceptions',
			array(
				array(
					'from'   => '2099-01-01',
					'to'     => '2099-01-01',
					'closed' => true,
					'ranges' => array(),
					'note'   => '<script>alert(1)</script>',
				),
			)
		);
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_remove_deletes_only_the_named_one(): void {
		$keep = array(
			'from'   => '2099-02-01',
			'to'     => '2099-02-01',
			'closed' => true,
			'ranges' => array(),
			'note'   => '',
		);
		$drop = array_merge(
			$keep,
			array(
				'from' => '2099-03-01',
				'to'   => '2099-03-01',
			)
		);
		update_option( 'perfhours_exceptions', array( $keep, $drop ) );
		$query = $this->post(
			'perfhours_remove_exception',
			array(
				'from' => '2099-03-01',
				'to'   => '2099-03-01',
			)
		);
		$this->assertSame( 'saved', $query['perfhours_notice'] );
		$this->assertSame( array( $keep ), $this->stored() );
	}

	public function test_remove_of_a_missing_one_is_a_no_op(): void {
		$query = $this->post(
			'perfhours_remove_exception',
			array(
				'from' => '2099-03-01',
				'to'   => '2099-03-01',
			)
		);
		$this->assertSame( 'saved', $query['perfhours_notice'] );
	}

	public function test_subscriber_changes_nothing(): void {
		update_option( 'perfhours_exceptions', array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( \WPDieException::class );
		$this->add(
			array(
				'from'   => '2027-03-01',
				'closed' => '1',
			)
		);
	}

	public function test_subscriber_cannot_remove(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( \WPDieException::class );
		$this->post(
			'perfhours_remove_exception',
			array(
				'from' => '2099-03-01',
				'to'   => '2099-03-01',
			)
		);
	}

	public function test_wrong_nonce_changes_nothing(): void {
		add_filter( 'wp_die_handler', fn() => fn( $m ) => throw new \WPDieException( esc_html( (string) $m ) ) );
		$this->expectException( \WPDieException::class );
		try {
			$this->post(
				'perfhours_save',
				array(
					'perfhours_section'   => 'exception',
					'perfhours_exception' => array(
						'from'   => '2027-03-01',
						'closed' => '1',
					),
				),
				'other'
			);
		} finally {
			$this->assertSame( array(), $this->stored() );
		}
	}

	public function test_wrong_nonce_on_remove_changes_nothing(): void {
		$item = array(
			'from'   => '2099-03-01',
			'to'     => '2099-03-01',
			'closed' => true,
			'ranges' => array(),
			'note'   => '',
		);
		update_option( 'perfhours_exceptions', array( $item ) );
		$this->expectException( \WPDieException::class );
		try {
			$this->post(
				'perfhours_remove_exception',
				array(
					'from' => '2099-03-01',
					'to'   => '2099-03-01',
				),
				'other'
			);
		} finally {
			$this->assertSame( array( $item ), $this->stored() );
		}
	}

	public function test_empty_state(): void {
		$this->assertStringContainsString( 'No exceptions yet.', $this->html() );
	}

	public function test_past_is_listed_under_past_not_upcoming(): void {
		update_option(
			'perfhours_exceptions',
			array(
				array(
					'from'   => '2001-01-01',
					'to'     => '2001-01-01',
					'closed' => true,
					'ranges' => array(),
					'note'   => 'Long ago',
				),
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( '<h3>Past</h3>', $html );
		$this->assertStringNotContainsString( '<h3>Upcoming</h3>', $html );
		$this->assertStringContainsString( 'Long ago', $html );
	}
}
