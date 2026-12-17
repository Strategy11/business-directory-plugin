<?php
/**
 * Tests that front-end listing edits are stored only when the edit is saved.
 */

namespace Listing;

use WPBDP\Tests\WPUnitTestCase;
use WPBDP_Form_Field;
use WPBDP__Views__Submit_Listing;

/**
 * Tests for field values posted from the front-end edit form before it is completed.
 */
class ListingEditDeferredSaveTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * ID of the main directory page.
	 *
	 * @var int
	 */
	private $main_page_id = 0;

	/**
	 * @since x.x
	 */
	protected function after_setup() {
		$this->main_page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[businessdirectory]',
			)
		);
		add_filter( 'wpbdp_get_page_ids', array( $this, 'filter_main_page_ids' ), 10, 2 );
	}

	/**
	 * @since x.x
	 */
	public function tearDown(): void {
		remove_filter( 'wpbdp_get_page_ids', array( $this, 'filter_main_page_ids' ), 10 );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * @since x.x
	 */
	public function testFieldStepOfAnEditIsNotStored() {
		$owner_id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$listing_id = $this->create_listing( $owner_id );

		wp_set_current_user( $owner_id );
		$this->post_fields_step( $listing_id, array( $this->title_field()->get_id() => 'Changed title' ) );

		$this->assertSame( 'Original title', get_the_title( $listing_id ) );
		$this->assertSame( 'publish', get_post_status( $listing_id ) );
	}

	/**
	 * @since x.x
	 */
	public function testPostedRadioChoiceIsTheOnlyCheckedOption() {
		$owner_id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$listing_id = $this->create_listing( $owner_id );
		$radio      = $this->create_radio_field();
		$radio->store_value( $listing_id, 'Gamma' );

		wp_set_current_user( $owner_id );
		$output = $this->post_fields_step( $listing_id, array( $radio->get_id() => 'Alpha' ) );

		preg_match_all( '/name="listingfields\[' . $radio->get_id() . '\]" value="([^"]*)" checked="checked"/', $output, $checked );

		$this->assertSame( array( 'Alpha' ), $checked[1] );
		$this->assertSame( 'Gamma', get_post_meta( $listing_id, '_wpbdp[fields][' . $radio->get_id() . ']', true ) );
	}

	/**
	 * Point BD at the test's main directory page.
	 *
	 * @since x.x
	 *
	 * @param array|null $page_ids Page IDs found.
	 * @param string     $page     Page name.
	 *
	 * @return array|null
	 */
	public function filter_main_page_ids( $page_ids, $page ) {
		return 'main' === $page ? array( $this->main_page_id ) : $page_ids;
	}

	/**
	 * Post the "Next" button of the listing fields step of the front-end edit form.
	 *
	 * @since x.x
	 *
	 * @param int   $listing_id Listing ID.
	 * @param array $fields     Posted field values keyed by field ID.
	 *
	 * @return string
	 */
	private function post_fields_step( $listing_id, $fields ) {
		require_once WPBDP_INC . 'controllers/pages/class-submit-listing.php';

		$_GET     = array( 'listing_id' => $listing_id );
		$_POST    = array(
			'listing_id'      => $listing_id,
			'editing'         => '1',
			'save_listing'    => '1',
			'current_section' => 'listing_fields',
			'listingfields'   => $fields,
			'_wpnonce'        => wp_create_nonce( 'listing submit' ),
		);
		$_REQUEST = array_merge( $_GET, $_POST );

		$view = new WPBDP__Views__Submit_Listing( array( 'editing' => true ) );

		ob_start();
		$returned = $view->dispatch();
		$printed  = ob_get_clean();

		return $printed . ( is_string( $returned ) ? $returned : '' );
	}

	/**
	 * @since x.x
	 *
	 * @return WPBDP_Form_Field
	 */
	private function title_field() {
		return wpbdp_get_form_fields( array( 'association' => 'title', 'unique' => true ) );
	}

	/**
	 * @since x.x
	 *
	 * @return WPBDP_Form_Field
	 */
	private function create_radio_field() {
		$field = new WPBDP_Form_Field(
			array(
				'association'   => 'meta',
				'field_type'    => 'radio',
				'label'         => 'Delivery Type',
				'display_flags' => array( 'listing' ),
				'field_data'    => array(
					'options' => array( 'Alpha', 'Beta', 'Gamma' ),
				),
			)
		);

		$result = $field->save();

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Field creation failed: ' . $result->get_error_message() );
		}

		return $field;
	}

	/**
	 * @since x.x
	 *
	 * @param int $author_id Listing author.
	 *
	 * @return int
	 */
	private function create_listing( $author_id ) {
		$listing_id = wp_insert_post(
			array(
				'post_author' => $author_id,
				'post_type'   => WPBDP_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Original title',
			)
		);

		wpbdp_get_listing( $listing_id )->set_fee_plan( wpbdp_get_fee_plan( 'free' ) );

		return $listing_id;
	}
}
