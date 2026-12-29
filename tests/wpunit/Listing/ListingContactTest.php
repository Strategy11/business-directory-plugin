<?php
/**
 * Tests for the listing contact form email.
 */

namespace Listing;

use WPBDP\Tests\WPUnitTestCase;
use WPBDP_Email;
use WPBDP__Views__Listing_Contact;

/**
 * Listing contact email tests.
 */
class ListingContactTest extends WPUnitTestCase {

	/**
	 * Codeception tester.
	 *
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * Emails captured instead of being sent.
	 *
	 * @var array
	 */
	private $emails = array();

	/**
	 * Load the view and capture outgoing emails.
	 *
	 * @since x.x
	 */
	protected function after_setup() {
		require_once WPBDP_INC . 'helpers/class-email.php';
		require_once WPBDP_INC . 'controllers/pages/class-listing-contact.php';

		$this->emails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_email' ), 10, 2 );
	}

	/**
	 * Restore the request.
	 *
	 * @since x.x
	 */
	public function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_email' ), 10 );
		$_POST    = array();
		$_REQUEST = array();
		parent::tearDown();
	}

	/**
	 * Record an email and report it as sent.
	 *
	 * @since x.x
	 *
	 * @param bool|null $sent Whether the email was handled.
	 * @param array     $atts Arguments passed to wp_mail().
	 *
	 * @return bool
	 */
	public function capture_email( $sent, $atts ) {
		$this->emails[] = $atts;
		return true;
	}

	/**
	 * @since x.x
	 */
	public function test_reply_to_keeps_name_and_email() {
		$this->assertSame( "Zoë O'Brien <ann@example.com>", $this->get_reply_to( "Zoë O'Brien" ) );
	}

	/**
	 * @since x.x
	 */
	public function test_reply_to_name_is_a_single_plain_name() {
		$this->assertSame( 'Smith John <ann@example.com>', $this->get_reply_to( 'Smith, John' ) );
		$this->assertSame( 'other@example.com Ann <ann@example.com>', $this->get_reply_to( "<other@example.com>;\r\n\"Ann\"" ) );
	}

	/**
	 * @since x.x
	 */
	public function test_reply_to_name_length_is_limited() {
		$this->assertSame( str_repeat( 'é', 100 ) . ' <ann@example.com>', $this->get_reply_to( str_repeat( 'é', 5000 ) ) );
	}

	/**
	 * @since x.x
	 */
	public function test_reply_to_without_a_usable_name_is_the_email() {
		$this->assertSame( 'ann@example.com', $this->get_reply_to( '' ) );
		$this->assertSame( 'ann@example.com', $this->get_reply_to( ' ,<> ' ) );
	}

	/**
	 * @since x.x
	 */
	public function test_contact_form_email_has_one_reply_to_and_the_full_name() {
		wp_set_current_user( 0 );
		wpbdp_set_option( 'admin-notifications', array() );

		$author_id  = $this->factory()->user->create( array( 'user_email' => 'owner@example.com' ) );
		$listing_id = $this->factory()->post->create(
			array(
				'post_type'   => WPBDP_POST_TYPE,
				'post_status' => 'publish',
				'post_author' => $author_id,
			)
		);

		$_POST    = array(
			'listing_id'           => (string) $listing_id,
			'_wpnonce'             => wp_create_nonce( 'contact-form-' . $listing_id ),
			'_wp_http_referer'     => '/',
			'commentauthorname'    => 'Smith, John',
			'commentauthoremail'   => 'ann@example.com',
			'commentauthormessage' => 'Are you open today?',
		);
		$_REQUEST = $_POST;

		$view = new WPBDP__Views__Listing_Contact();
		$view->dispatch();

		$this->assertCount( 1, $this->emails );
		$this->assertContains( 'Reply-To: Smith John <ann@example.com>', $this->emails[0]['headers'] );
		$this->assertStringContainsString( 'Smith, John', $this->emails[0]['message'] );
	}

	/**
	 * Get the Reply-To value built for a name.
	 *
	 * @since x.x
	 *
	 * @param string $name Display name.
	 *
	 * @return string
	 */
	private function get_reply_to( $name ) {
		$email = new WPBDP_Email();
		$email->set_reply_to( 'ann@example.com', $name );

		return $email->reply_to;
	}
}
