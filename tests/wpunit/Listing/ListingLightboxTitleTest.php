<?php
/**
 * Tests for image captions used as ThickBox link titles.
 */

namespace Listing;

use WPBDP\Tests\WPUnitTestCase;
use WPBDP_Listing_Image;

/**
 * ThickBox link title escaping tests.
 */
class ListingLightboxTitleTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * The title as the browser exposes it to ThickBox, after decoding the attribute once.
	 *
	 * @since 6.4.32
	 *
	 * @param string $caption Stored caption.
	 *
	 * @return string
	 */
	private function decoded_title( $caption ) {
		return html_entity_decode( WPBDP_Listing_Image::esc_lightbox_title( $caption ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * @since 6.4.32
	 */
	public function testEntityEncodedMarkupStaysEscapedAfterDecoding() {
		$title = $this->decoded_title( '&lt;img src=x onerror=alert(1)&gt;' );

		$this->assertSame( '&lt;img src=x onerror=alert(1)&gt;', $title );
	}

	/**
	 * @since 6.4.32
	 */
	public function testQuotesCannotBreakOutOfThickBoxAltAttribute() {
		$title = $this->decoded_title( "x' onload='alert(1)" );

		$this->assertStringNotContainsString( "'", $title );
		$this->assertSame( 'x&#039; onload=&#039;alert(1)', $title );
	}

	/**
	 * @since 6.4.32
	 */
	public function testDoubleEncodedMarkupStaysEscapedAfterDecoding() {
		$title = $this->decoded_title( '&amp;lt;script&amp;gt;' );

		$this->assertSame( '&amp;lt;script&amp;gt;', $title );
	}

	/**
	 * @since 6.4.32
	 */
	public function testPlainCaptionRendersAsTextInThickBox() {
		$title = $this->decoded_title( 'Tom & Jerry\'s "red" &lt; photo' );

		$this->assertSame( 'Tom & Jerry\'s "red" < photo', html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );
	}
}
