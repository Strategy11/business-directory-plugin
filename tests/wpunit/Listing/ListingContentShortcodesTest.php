<?php
/**
 * Shortcodes in listing content and the Description field settings.
 */

namespace Listing;

use WPBDP\Tests\WPUnitTestCase;
use WPBDP_FieldTypes_TextArea;

/**
 * Tests that listing content shortcodes only run when the Description field allows them.
 */
class ListingContentShortcodesTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * Description field settings before the test.
	 *
	 * @var array
	 */
	private $original_settings = array();

	/**
	 * Form fields are only loaded once the plugin knows its db version, which is
	 * read before the test install runs.
	 *
	 * @since 6.4.31
	 */
	protected function after_setup() {
		$db_version = new \ReflectionProperty( 'WPBDP', '_db_version' );
		$db_version->setAccessible( true );
		$db_version->setValue( wpbdp(), get_option( 'wpbdp-db-version' ) );

		$field = $this->content_field();

		$this->original_settings = array(
			'allow_shortcodes' => $field->data( 'allow_shortcodes' ),
			'allow_filters'    => $field->data( 'allow_filters' ),
		);

		$this->set_content_field( false, false );

		add_shortcode(
			'wpbdp_test_marker',
			function () {
				return 'SHORTCODE-RAN';
			}
		);
	}

	/**
	 * @since 6.4.31
	 */
	public function tearDown(): void {
		remove_shortcode( 'wpbdp_test_marker' );
		$this->set_content_field( $this->original_settings['allow_shortcodes'], $this->original_settings['allow_filters'] );
		parent::tearDown();
	}

	/**
	 * @since 6.4.31
	 */
	public function testListingShortcodeStaysInertByDefault() {
		$content = 'before [wpbdp_test_marker] after';
		$this->go_to_listing( $content );

		$filtered = $this->filter( $content );

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', do_shortcode( $filtered ) );
		$this->assertStringContainsString( '&#091;wpbdp_test_marker&#093;', do_shortcode( $filtered ) );
	}

	/**
	 * @since 6.4.31
	 *
	 * @return array
	 */
	public function allowedSettingsProvider() {
		return array(
			'allow shortcodes' => array( true, false ),
			'allow filters'    => array( false, true ),
		);
	}

	/**
	 * @since 6.4.31
	 *
	 * @dataProvider allowedSettingsProvider
	 *
	 * @param bool $allow_shortcodes Description field allow_shortcodes setting.
	 * @param bool $allow_filters    Description field allow_filters setting.
	 */
	public function testListingShortcodeRunsWhenFieldAllowsIt( $allow_shortcodes, $allow_filters ) {
		$this->set_content_field( $allow_shortcodes, $allow_filters );
		$content = 'before [wpbdp_test_marker] after';
		$this->go_to_listing( $content );

		$this->assertSame( $content, $this->filter( $content ) );
	}

	/**
	 * @since 6.4.31
	 */
	public function testNonListingContentIsUnchanged() {
		$content = 'before [wpbdp_test_marker] after';
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_content' => $content ) ) );

		$this->assertSame( $content, $this->filter( $content ) );
	}

	/**
	 * @since 6.4.31
	 */
	public function testShortcodeNotFromListingContentIsUnchanged() {
		$this->go_to_listing( 'listing description' );
		$content = 'widget [wpbdp_test_marker]';

		$this->assertSame( $content, $this->filter( $content ) );
	}

	/**
	 * @since 6.4.31
	 */
	public function testDoubleBracketShortcodeIsUnchanged() {
		$content = 'literal [[wpbdp_test_marker]]';
		$this->go_to_listing( $content );

		$this->assertSame( $content, $this->filter( $content ) );
	}

	/**
	 * A fresh instance, since the field settings are cached per instance.
	 *
	 * @since 6.4.31
	 *
	 * @param string $content Content to filter.
	 *
	 * @return string
	 */
	private function filter( $content ) {
		return ( new WPBDP_FieldTypes_TextArea() )->disable_listing_content_shortcodes( $content );
	}

	/**
	 * @since 6.4.31
	 *
	 * @param string $content Listing content.
	 */
	private function go_to_listing( $content ) {
		$listing_id = wp_insert_post(
			array(
				'post_type'    => WPBDP_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Shortcode listing',
				'post_content' => $content,
			)
		);
		$this->assertTrue( is_int( $listing_id ) );

		$GLOBALS['post'] = get_post( $listing_id );
	}

	/**
	 * @since 6.4.31
	 *
	 * @param bool $allow_shortcodes Description field allow_shortcodes setting.
	 * @param bool $allow_filters    Description field allow_filters setting.
	 */
	private function set_content_field( $allow_shortcodes, $allow_filters ) {
		$field = $this->content_field();
		$field->set_data( 'allow_shortcodes', $allow_shortcodes );
		$field->set_data( 'allow_filters', $allow_filters );
		$field->save();
	}

	/**
	 * @since 6.4.31
	 *
	 * @return \WPBDP_Form_Field
	 */
	private function content_field() {
		$fields = wpbdp_get_form_fields( array( 'association' => 'content' ) );
		$this->assertNotEmpty( $fields );

		return reset( $fields );
	}
}
