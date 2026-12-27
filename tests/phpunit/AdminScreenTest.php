<?php
/**
 * Admin\Screen: the settings screen (SPEC F1).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Admin\Screen;
use WP_UnitTestCase;

/**
 * Covers SPEC F1 and §9 component 13.
 */
class AdminScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * The screen's HTML.
	 *
	 * @return string
	 */
	private function html(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_submenu_is_under_settings_for_manage_options(): void {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		Screen::register();
		$found = array_filter(
			$submenu['options-general.php'] ?? array(),
			fn( $item ) => 'performant-opening-hours' === $item[2] && 'manage_options' === $item[1]
		);
		$this->assertCount( 1, $found );
	}

	public function test_fresh_site_has_every_day_closed_and_the_empty_line(): void {
		$html = $this->html();
		$this->assertSame( 7, substr_count( $html, 'value="1" checked=\'checked\'' ) );
		$this->assertStringContainsString( 'Every day is closed, so nothing shows on your site yet.', $html );
	}

	public function test_soon_group_shows_seven_fields_with_defaults_as_placeholders(): void {
		update_option(
			'perfhours_texts',
			array(
				'open'    => 'Open now',
				'neutral' => 'x',
				'closed'  => 'y',
			)
		); // A v0.1 option.
		$html = $this->html();
		$this->assertStringContainsString( 'Closing soon, countdown and until texts', $html );
		$this->assertStringContainsString( 'Soon means (minutes)', $html );
		$this->assertMatchesRegularExpression( '/<input type="number"[^>]*name="perfhours_texts\[soon_minutes\]" value="" placeholder="30" min="5" max="240" step="1">/', $html );
		foreach ( array(
			'closing_soon' => 'Closing soon',
			'opening_soon' => 'Opening soon',
			'closes_in'    => 'Closes in {time}',
			'opens_in'     => 'Opens in {time}',
			'open_until'   => 'Open until {time}',
			'opens_at'     => 'Opens {time}',
		) as $key => $default ) {
			$this->assertStringContainsString( 'name="perfhours_texts[' . $key . ']" value="" placeholder="' . $default . '" maxlength="80"', $html );
		}
		$this->assertSame( 2, substr_count( $html, '{time} is replaced by the time.' ) );
	}

	public function test_saved_soon_text_is_escaped_in_the_value(): void {
		update_option(
			'perfhours_texts',
			array(
				'open_until'   => '"><script>x</script>',
				'soon_minutes' => 15,
			)
		);
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;script&gt;x&lt;/script&gt;"', $html );
		$this->assertStringContainsString( 'value="15"', $html );
	}

	public function test_utc_offset_line_only_without_a_city(): void {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 5.5 );
		$html = $this->html();
		$this->assertStringContainsString( 'Your site uses a UTC offset (UTC+5:30)', $html );

		update_option( 'timezone_string', 'America/Toronto' );
		$html = $this->html();
		$this->assertStringNotContainsString( 'UTC offset', $html );
		$this->assertStringContainsString( 'America/Toronto', $html );
	}

	public function test_address_fields_and_the_help_until_the_address_is_filled(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'name="perfhours_address[streetAddress]"', $html );
		$this->assertStringContainsString( 'name="perfhours_address[addressCountry]"', $html );
		$this->assertStringContainsString( 'Add your address (street, town and country) to print structured data.', $html );
		( new \Performant\OpeningHours\Model\Store() )->save_address(
			array(
				'streetAddress'   => '1 Main Street',
				'addressLocality' => 'Toronto',
				'addressCountry'  => 'CA',
			)
		);
		$this->assertStringNotContainsString( 'Add your address', $this->html() );
	}

	public function test_error_needs_the_right_signature(): void {
		$_GET = array(
			'perfhours_error' => 'Bad <b>hours</b>',
			'perfhours_sig'   => 'wrong',
		);
		$this->assertStringNotContainsString( 'Bad', $this->html() );

		$_GET['perfhours_sig'] = wp_hash( 'Bad <b>hours</b>' );
		$html                  = $this->html();
		$this->assertStringContainsString( 'Bad &lt;b&gt;hours&lt;/b&gt;', $html );
	}
}
