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
	 * A dynamic block registered for the tests.
	 *
	 * @var string
	 */
	const BLOCK = 'wpbdp-test/dynamic';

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

		register_block_type(
			self::BLOCK,
			array(
				'render_callback' => function () {
					return 'BLOCK-RAN';
				},
			)
		);
	}

	/**
	 * @since 6.4.31
	 */
	public function tearDown(): void {
		remove_shortcode( 'wpbdp_test_marker' );
		unregister_block_type( self::BLOCK );
		$GLOBALS['more'] = 0;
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
	 * @since 6.4.32
	 *
	 * @return array
	 */
	public function blockMarkupProvider() {
		$block = self::BLOCK;

		return array(
			'bare'                    => array( "<!-- wp:{$block} /-->" ),
			'wrapped'                 => array( "<!-- wp:{$block} -->x<!-- /wp:{$block} -->" ),
			'attributes'              => array( "<!-- wp:{$block} {\"a\":1} /-->" ),
			'closer in attributes'    => array( "<!-- wp:{$block} {\"a\":\"-->\"} /-->" ),
			'tab'                     => array( "<!--\twp:{$block} /-->" ),
			'newline'                 => array( "<!--\nwp:{$block} /-->" ),
			'several spaces'          => array( "<!--   wp:{$block} /-->" ),
			'after nextpage'          => array( "page one<!--nextpage--><!-- wp:{$block} /-->" ),
			'inside textarea'         => array( "<textarea><!-- wp:{$block} /--></textarea>" ),
			'joined after removal'    => array( "<!<!-- wp:wpbdp-test/other /-->-- wp:{$block} /-->" ),
			'reusable block reference' => array( '<!-- wp:block {"ref":1} /-->' . "<!-- wp:{$block} /-->" ),
		);
	}

	/**
	 * @since 6.4.32
	 *
	 * @dataProvider blockMarkupProvider
	 *
	 * @param string $content Listing content.
	 */
	public function testListingBlockMarkupDoesNotRender( $content ) {
		$this->go_to_listing( $content );

		$this->assertStringNotContainsString( 'BLOCK-RAN', $this->render( $content ) );
	}

	/**
	 * @since 6.4.32
	 */
	public function testTitleShortcodeDoesNotRunThroughPostTitleBlock() {
		$content = 'before <!-- wp:post-title /--> after';
		$this->go_to_listing( $content, 'title [wpbdp_test_marker]' );

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $this->render( $content ) );
	}

	/**
	 * @since 6.4.32
	 *
	 * @return array
	 */
	public function joinedShortcodeProvider() {
		return array(
			'split by a block delimiter'  => array( '[wpbdp_test_<!-- wp:wpbdp-test/other /-->marker]' ),
			'dash turned into an entity' => array( 'before [wpbdp_test_marker--x] after' ),
		);
	}

	/**
	 * @since 6.4.32
	 *
	 * @dataProvider joinedShortcodeProvider
	 *
	 * @param string $content Listing content.
	 */
	public function testJoinedShortcodeStaysInert( $content ) {
		$this->go_to_listing( $content );

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $this->render( $content ) );
	}

	/**
	 * @since 6.4.32
	 *
	 * @return array
	 */
	public function excerptProvider() {
		return array(
			'shortcode removal'            => array( 'A [wpbdp_test_[audio]marker] B' ),
			'block removal'                => array( 'A [wpbdp_test_<!-- wp:wpbdp-test/other -->junk<!-- /wp:wpbdp-test/other -->marker] B' ),
			'shortcode removal in teaser'  => array( 'A [wpbdp_test_[audio]marker] B<!--more-->C [/audio] D' ),
			'shortcode removal on page 1'  => array( 'A [wpbdp_test_[audio]marker] B<!--nextpage-->C [/audio] D' ),
			'dash turned into an entity'   => array( 'A [wpbdp_test_marker--x] B' ),
		);
	}

	/**
	 * @since 6.4.32
	 *
	 * @dataProvider excerptProvider
	 *
	 * @param string $content Listing content.
	 */
	public function testExcerptShortcodeStaysInert( $content ) {
		$this->go_to_listing( $content );
		setup_postdata( $GLOBALS['post'] );

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', get_the_excerpt( $GLOBALS['post'] ) );
	}

	/**
	 * @since 6.4.32
	 *
	 * @return array
	 */
	public function moreTagProvider() {
		return array(
			'split by the more tag'   => array( 'A [wpbdp_test_marker x="<!--more-->"] B', 1 ),
			'teaser tag balancing'    => array( 'A [wpbdp_test_</b>marker] B<!--more-->rest', 0 ),
			'more link text'          => array( 'intro<!--more [wpbdp_test_\\0marker]-->rest', 0 ),
			'teaser into more link'   => array( 'A [wpbdp_test_marker <!--more-->rest', 0 ),
		);
	}

	/**
	 * @since 6.4.32
	 *
	 * @dataProvider moreTagProvider
	 *
	 * @param string $content Listing content.
	 * @param int    $more    Whether the full content is shown.
	 */
	public function testMoreTagShortcodeStaysInert( $content, $more ) {
		$this->go_to_listing( $content, 'Title ]' );
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['more'] = $more;

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', apply_filters( 'the_content', get_the_content() ) );
	}

	/**
	 * @since 6.4.32
	 */
	public function testEmbedHtmlInListingStaysInert() {
		$this->go_to_listing( 'https://example.com/post' );
		$html = '<blockquote>[wpbdp_test_marker] [wpbdp_test_marker--x]<!-- wp:' . self::BLOCK . ' /--></blockquote>';

		$filtered = do_shortcode( wptexturize( do_blocks( apply_filters( 'embed_oembed_html', $html, 'https://example.com/post', array(), 0 ) ) ) );

		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $filtered );
		$this->assertStringNotContainsString( 'BLOCK-RAN', $filtered );
	}

	/**
	 * @since 6.4.32
	 */
	public function testEmbedHtmlOutsideListingIsUnchanged() {
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		$html            = '<blockquote>[wpbdp_test_marker]</blockquote>';

		$this->assertSame( $html, apply_filters( 'embed_oembed_html', $html, 'https://example.com/post', array(), 0 ) );
	}

	/**
	 * @since 6.4.32
	 */
	public function testDescriptionWithoutHtmlIsStoredWithoutBlockDelimiters() {
		$listing_id = $this->create_listing( '' );

		$this->content_field()->store_value( $listing_id, 'a <!-- wp:post-title /--> b <!-- note --> [x]' );

		$this->assertSame( 'a  b <!-- note --> [x]', get_post_field( 'post_content', $listing_id ) );
	}

	/**
	 * @since 6.4.32
	 */
	public function testDescriptionWithHtmlKeepsBlockDelimiters() {
		$field = $this->content_field();
		$field->set_data( 'allow_html', true );
		$field->save();
		$listing_id = $this->create_listing( '' );

		$field->store_value( $listing_id, '<p>a</p><!-- wp:paragraph /-->' );
		$field->set_data( 'allow_html', false );
		$field->save();

		$this->assertStringContainsString( '<!-- wp:paragraph /-->', get_post_field( 'post_content', $listing_id ) );
	}

	/**
	 * @since 6.4.32
	 *
	 * @dataProvider allowedSettingsProvider
	 *
	 * @param bool $allow_shortcodes Description field allow_shortcodes setting.
	 * @param bool $allow_filters    Description field allow_filters setting.
	 */
	public function testListingBlockRendersWhenFieldAllowsIt( $allow_shortcodes, $allow_filters ) {
		$this->set_content_field( $allow_shortcodes, $allow_filters );
		$content = '<!-- wp:' . self::BLOCK . ' /--> [wpbdp_test_marker]';
		$this->go_to_listing( $content );

		$rendered = $this->render( $content );

		$this->assertStringContainsString( 'BLOCK-RAN', $rendered );
		$this->assertStringContainsString( 'SHORTCODE-RAN', $rendered );
	}

	/**
	 * @since 6.4.32
	 */
	public function testBlockNotFromListingContentStillRenders() {
		$this->go_to_listing( "<!-- wp:paragraph -->\n<p>listing</p>\n<!-- /wp:paragraph -->" );

		$rendered = $this->render( "<!-- wp:paragraph -->\n<p>widget</p>\n<!-- /wp:paragraph --><!-- wp:" . self::BLOCK . ' /--> [wpbdp_test_marker]' );

		$this->assertStringContainsString( 'BLOCK-RAN', $rendered );
		$this->assertStringContainsString( 'SHORTCODE-RAN', $rendered );
	}

	/**
	 * Run content through the_content filter, like a page view or REST response.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content Content to render.
	 *
	 * @return string
	 */
	private function render( $content ) {
		return apply_filters( 'the_content', $content );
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
	private function go_to_listing( $content, $title = 'Shortcode listing' ) {
		$GLOBALS['post'] = get_post( $this->create_listing( $content, $title ) );
	}

	/**
	 * Create a listing without content filters, like data already in the database.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content Listing content.
	 * @param string $title   Listing title.
	 *
	 * @return int
	 */
	private function create_listing( $content, $title = 'Shortcode listing' ) {
		kses_remove_filters();
		$listing_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => WPBDP_POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => $content,
				)
			)
		);
		kses_init_filters();
		$this->assertTrue( is_int( $listing_id ) );

		return $listing_id;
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

		// The registered field type caches the settings.
		$cache = new \ReflectionProperty( WPBDP_FieldTypes_TextArea::class, 'content_allows_shortcodes' );
		$cache->setAccessible( true );
		$cache->setValue( wpbdp()->form_fields->get_field_type( 'textarea' ), null );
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
