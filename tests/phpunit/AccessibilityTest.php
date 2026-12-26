<?php
/**
 * Accessibility and right-to-left: labels, fieldsets, a table caption, a live label and no inline styles (SPEC §12, CORE C3).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Performant\OpeningHours\Admin\Screen;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Label;
use Performant\OpeningHours\Render\Table;
use WP_UnitTestCase;

/**
 * Fixed zone and formats, a saved week and one exception, so each run reads the same.
 */
class AccessibilityTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	/**
	 * The locale's text direction before a test changed it.
	 *
	 * @var string
	 */
	private $original_direction;

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', self::ZONE );
		update_option( 'start_of_week', 1 );
		update_option( 'time_format', 'H:i' );
		update_option( 'date_format', 'Y-m-d' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );

		$today      = new DateTimeImmutable( 'today', new DateTimeZone( self::ZONE ) );
		$exceptions = Exceptions::from_array(
			array(
				array(
					'from'   => $today->modify( '+3 days' )->format( 'Y-m-d' ),
					'to'     => $today->modify( '+3 days' )->format( 'Y-m-d' ),
					'closed' => true,
					'ranges' => array(),
					'note'   => 'Holiday',
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		( new Store() )->save_exceptions( $exceptions );

		global $wp_locale;
		$this->original_direction = $wp_locale->text_direction;
	}

	public function tear_down(): void {
		global $wp_locale;
		$wp_locale->text_direction = $this->original_direction;
		$_GET                      = array();
		parent::tear_down();
	}

	/**
	 * The settings screen's HTML.
	 *
	 * @return string
	 */
	private function screen_html(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	/**
	 * Parses a fragment so the tests can query it.
	 *
	 * @param string $html The markup.
	 * @return DOMXPath
	 */
	private function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><div>' . $html . '</div>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/**
	 * Whether a form control has an accessible name: aria-label, a label for its id, or a wrapping label.
	 *
	 * @param DOMElement $control The input or textarea.
	 * @param DOMXPath   $xpath   The parsed document.
	 * @return bool
	 */
	private function is_named( DOMElement $control, DOMXPath $xpath ): bool {
		if ( '' !== trim( $control->getAttribute( 'aria-label' ) ) ) {
			return true;
		}
		$id = $control->getAttribute( 'id' );
		if ( '' !== $id && $xpath->query( '//label[@for=' . self::literal( $id ) . ']' )->length > 0 ) {
			return true;
		}
		return $xpath->query( 'ancestor::label', $control )->length > 0;
	}

	/**
	 * How many fieldsets, inputs and labels the markup has.
	 *
	 * @param string $html The markup.
	 * @return int
	 */
	private function count_structure( string $html ): int {
		return $this->xpath( $html )->query( '//fieldset | //input | //label' )->length;
	}

	/**
	 * The text inside a node, as a string.
	 *
	 * @param DOMNode  $node  The node.
	 * @param DOMXPath $xpath The parsed document.
	 * @return string
	 */
	private function text( DOMNode $node, DOMXPath $xpath ): string {
		return (string) $xpath->evaluate( 'string(.)', $node );
	}

	/**
	 * An XPath string literal for a value.
	 *
	 * @param string $value The value.
	 * @return string
	 */
	private static function literal( string $value ): string {
		return "'" . $value . "'";
	}

	public function test_every_input_and_textarea_on_the_screen_has_a_label(): void {
		$xpath    = $this->xpath( $this->screen_html() );
		$controls = $xpath->query( '//input[not(@type="hidden") and not(@type="submit")] | //textarea' );
		$this->assertGreaterThan( 0, $controls->length );
		foreach ( $controls as $control ) {
			$this->assertTrue(
				$this->is_named( $control, $xpath ),
				'Unlabelled control: ' . $control->getAttribute( 'name' )
			);
		}
	}

	public function test_each_day_is_a_fieldset_with_a_legend_naming_the_day(): void {
		$xpath = $this->xpath( $this->screen_html() );

		$days = $xpath->query( '//fieldset' );
		$this->assertSame( 7, $days->length );
		foreach ( $days as $fieldset ) {
			$legend = $xpath->query( 'legend', $fieldset );
			$this->assertSame( 1, $legend->length );
			$this->assertNotSame( '', trim( $this->text( $legend->item( 0 ), $xpath ) ) );
		}
	}

	public function test_closed_checkbox_names_its_day(): void {
		$xpath = $this->xpath( $this->screen_html() );
		$box   = $xpath->query( '//input[@name="perfhours_week[mon][closed]"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $box );
		$this->assertStringContainsString( 'Monday', $box->getAttribute( 'aria-label' ) );
	}

	public function test_range_inputs_name_the_day_the_range_and_from_or_to(): void {
		$xpath = $this->xpath( $this->screen_html() );
		$from  = $xpath->query( '//input[@name="perfhours_week[mon][0][from]"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $from );
		$this->assertSame( 'Monday, From, range 1', $from->getAttribute( 'aria-label' ) );
	}

	public function test_refusal_notice_is_an_alert(): void {
		$message = 'Bad hours';
		$_GET    = array(
			'perfhours_error' => $message,
			'perfhours_sig'   => wp_hash( $message ),
		);

		$xpath  = $this->xpath( $this->screen_html() );
		$notice = $xpath->query( '//div[contains(@class, "notice-error")]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $notice );
		$this->assertSame( 'alert', $notice->getAttribute( 'role' ) );
		$this->assertStringContainsString( $message, $this->text( $notice, $xpath ) );
	}

	public function test_hours_table_has_a_hidden_caption(): void {
		$xpath = $this->xpath( Table::render( array() ) );

		$caption = $xpath->query( '//table[contains(@class, "perfhours-table")]/caption' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $caption );
		$this->assertStringContainsString( 'screen-reader-text', $caption->getAttribute( 'class' ) );
		$this->assertSame( 'Opening hours', trim( $this->text( $caption, $xpath ) ) );
	}

	public function test_label_is_a_polite_live_region(): void {
		$xpath = $this->xpath( Label::render( time() ) );
		$label = $xpath->query( '//p[contains(@class, "perfhours-label")]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $label );
		$this->assertSame( 'polite', $label->getAttribute( 'aria-live' ) );
	}

	public function test_no_output_of_ours_has_an_inline_style(): void {
		$this->assertStringNotContainsString( 'style=', $this->screen_html() );
		$this->assertStringNotContainsString( 'style=', Table::render( array() ) );
		$this->assertStringNotContainsString( 'style=', Label::render( time() ) );
	}

	public function test_right_to_left_renders_the_same_structure_without_notices(): void {
		global $wp_locale;
		$ltr_html = $this->screen_html();

		$wp_locale->text_direction = 'rtl';

		$rtl_html = $this->screen_html();

		$this->assertSame( $this->count_structure( $ltr_html ), $this->count_structure( $rtl_html ) );
		$this->assertSame( 7, $this->xpath( $rtl_html )->query( '//fieldset' )->length );
	}

	/**
	 * The exceptions come from setUp, so Table::render( array() ) still has rows to lay out.
	 */
	public function test_right_to_left_renders_the_table_with_exceptions_in_the_same_structure(): void {
		global $wp_locale;
		$ltr_html = Table::render( array() );
		$this->assertSame( 1, $this->xpath( $ltr_html )->query( '//table' )->length );

		$wp_locale->text_direction = 'rtl';

		$rtl_html  = Table::render( array() );
		$structure = '//table | //caption | //tr | //th | //td | //li';
		$this->assertSame(
			$this->xpath( $ltr_html )->query( $structure )->length,
			$this->xpath( $rtl_html )->query( $structure )->length
		);
		$this->assertStringContainsString( 'Holiday', $rtl_html );
	}

	public function test_remove_form_has_the_class_and_no_inline_style(): void {
		$xpath = $this->xpath( $this->screen_html() );
		$this->assertGreaterThan( 0, $xpath->query( '//form[contains(@class, "perfhours-remove")]' )->length );
		$this->assertSame( 0, $xpath->query( '//*[@style]' )->length );
	}

	public function test_admin_stylesheet_is_enqueued_on_our_screen_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Screen::register();
		// The suffix WordPress returned when it added the page, not a literal copied from Screen.
		$hook = Screen::hook_suffix();
		$this->assertNotSame( '', $hook );
		$this->assertArrayHasKey( $hook, $GLOBALS['_registered_pages'] );

		wp_dequeue_style( 'perfhours-admin' );
		Screen::enqueue_styles( 'index.php' );
		$this->assertFalse( wp_style_is( 'perfhours-admin', 'enqueued' ) );

		Screen::enqueue_styles( $hook );
		$this->assertTrue( wp_style_is( 'perfhours-admin', 'enqueued' ) );
		$this->assertFileExists( PERFHOURS_DIR . '/assets/admin.css' );
	}
}
