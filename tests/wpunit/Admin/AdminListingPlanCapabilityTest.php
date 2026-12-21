<?php
/**
 * Capability tests for changing a listing's plan in wp-admin.
 */

namespace Admin;

use WPBDP\Tests\WPUnitTestCase;
use WPBDP__Fee_Plan;
use WPBDP_Admin_Listings;

/**
 * Plan assignment AJAX and listing save capability tests.
 */
class AdminListingPlanCapabilityTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * The screen to restore after a test changes it.
	 *
	 * @var false|\WP_Screen|null
	 */
	private $previous_screen = false;

	/**
	 * @since x.x
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		require_once WPBDP_INC . 'admin/controllers/class-admin-listings.php';
	}

	/**
	 * @since x.x
	 */
	public function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$this->restore_screen();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * @since x.x
	 *
	 * @return array
	 */
	public function notAdminRolesProvider() {
		return array(
			'contributor' => array( 'contributor' ),
			'author'      => array( 'author' ),
			'editor'      => array( 'editor' ),
		);
	}

	/**
	 * @since x.x
	 *
	 * @return array
	 */
	public function unavailablePlansProvider() {
		return array(
			'disabled'           => array( array( 'enabled' => 0 ) ),
			'private'            => array( array( 'extra_data' => array( 'private' => true ) ) ),
			'per-category price' => array(
				array(
					'pricing_model'   => 'extra',
					'pricing_details' => array( 'extra' => 5 ),
				),
			),
		);
	}

	/**
	 * @since x.x
	 *
	 * @dataProvider notAdminRolesProvider
	 *
	 * @param string $role User role.
	 */
	public function testNonAdminCannotChangeOwnListingPlan( $role ) {
		$user_id    = $this->create_user( $role );
		$free_id    = $this->create_plan();
		$listing_id = $this->create_listing( $user_id, $free_id );

		wp_set_current_user( $user_id );
		$output = $this->run_assign_plan( $listing_id, $this->create_plan( array( 'amount' => 99 ) ) );

		$this->assertStringContainsString( '"success":false', $output );
		$this->assertSame( $free_id, (int) $this->listing_row( $listing_id )['fee_id'] );
	}

	/**
	 * @since x.x
	 *
	 * @dataProvider notAdminRolesProvider
	 *
	 * @param string $role User role.
	 */
	public function testNonAdminCannotAssignPaidPlanToOwnListingWithoutPlan( $role ) {
		$user_id    = $this->create_user( $role );
		$listing_id = $this->create_listing( $user_id );

		wp_set_current_user( $user_id );
		$output = $this->run_assign_plan( $listing_id, $this->create_plan( array( 'amount' => 99 ) ) );

		$this->assertStringContainsString( '"success":false', $output );
		$this->assertNull( $this->listing_row( $listing_id ) );
	}

	/**
	 * @since x.x
	 *
	 * @dataProvider notAdminRolesProvider
	 *
	 * @param string $role User role.
	 */
	public function testNonAdminCanAssignFreePlanToOwnListingWithoutPlan( $role ) {
		$user_id    = $this->create_user( $role );
		$free_id    = $this->create_plan();
		$listing_id = $this->create_listing( $user_id );

		wp_set_current_user( $user_id );
		$output = $this->run_assign_plan( $listing_id, $free_id );

		$this->assertStringContainsString( '"success":true', $output );
		$this->assertSame( $free_id, (int) $this->listing_row( $listing_id )['fee_id'] );
	}

	/**
	 * @since x.x
	 *
	 * @dataProvider unavailablePlansProvider
	 *
	 * @param array $plan_args Plan settings.
	 */
	public function testNonAdminCannotAssignUnavailableFreePlan( $plan_args ) {
		$user_id    = $this->create_user( 'author' );
		$listing_id = $this->create_listing( $user_id );

		wp_set_current_user( $user_id );
		$output = $this->run_assign_plan( $listing_id, $this->create_plan( $plan_args ) );

		$this->assertStringContainsString( '"success":false', $output );
		$this->assertNull( $this->listing_row( $listing_id ) );
	}

	/**
	 * @since x.x
	 */
	public function testEditorCannotAssignFreePlanToAnotherAuthorsListing() {
		$listing_id = $this->create_listing( $this->create_user( 'author' ) );

		wp_set_current_user( $this->create_user( 'editor' ) );
		$output = $this->run_assign_plan( $listing_id, $this->create_plan() );

		$this->assertStringContainsString( '"success":false', $output );
		$this->assertNull( $this->listing_row( $listing_id ) );
	}

	/**
	 * @since x.x
	 *
	 * @dataProvider notAdminRolesProvider
	 *
	 * @param string $role User role.
	 */
	public function testNonAdminListingSaveKeepsPlan( $role ) {
		$user_id    = $this->create_user( $role );
		$listing_id = $this->create_listing( $user_id, $this->create_plan() );
		$before     = $this->listing_row( $listing_id );

		wp_set_current_user( $user_id );
		$this->run_save_plan( $listing_id, $this->create_plan( array( 'amount' => 99 ) ) );

		$this->assertSame( $before, $this->listing_row( $listing_id ) );
		$this->assertSame( 0, $this->count_payments( $listing_id ) );
	}

	/**
	 * @since x.x
	 */
	public function testAdminCanChangeListingPlan() {
		$listing_id = $this->create_listing( $this->create_user( 'author' ), $this->create_plan() );
		$paid_id    = $this->create_plan( array( 'amount' => 99 ) );

		wp_set_current_user( $this->create_user( 'administrator' ) );
		$output = $this->run_assign_plan( $listing_id, $paid_id );

		$this->assertStringContainsString( '"success":true', $output );
		$this->assertSame( $paid_id, (int) $this->listing_row( $listing_id )['fee_id'] );
	}

	/**
	 * @since x.x
	 */
	public function testAdminListingSaveUpdatesPlan() {
		$listing_id = $this->create_listing( $this->create_user( 'author' ), $this->create_plan() );
		$paid_id    = $this->create_plan( array( 'amount' => 99 ) );

		wp_set_current_user( $this->create_user( 'administrator' ) );
		$this->run_save_plan( $listing_id, $paid_id );

		$row = $this->listing_row( $listing_id );
		$this->assertSame( $paid_id, (int) $row['fee_id'] );
		$this->assertSame( '2030-06-15 00:00:00', $row['expiration_date'] );
		$this->assertSame( 999, (int) $row['fee_images'] );
	}

	/**
	 * @since x.x
	 *
	 * @param int $listing_id Listing ID.
	 * @param int $plan_id    Plan ID.
	 *
	 * @return string
	 */
	private function run_assign_plan( $listing_id, $plan_id ) {
		$this->set_request(
			array(
				'listing_id' => $listing_id,
				'plan_id'    => $plan_id,
				'nonce'      => wp_create_nonce( 'wpbdp_ajax' ),
			)
		);

		$listings = $this->get_listings_controller();

		return $this->run_ajax(
			function () use ( $listings ) {
				$listings->ajax_assign_plan_to_listing();
			}
		);
	}

	/**
	 * Run the plan part of the wp-admin listing save with a plan, expiration and image limit.
	 *
	 * @since x.x
	 *
	 * @param int $listing_id Listing ID.
	 * @param int $plan_id    Plan ID.
	 *
	 * @return void
	 */
	private function run_save_plan( $listing_id, $plan_id ) {
		$this->set_request(
			array(
				'wpbdp-admin-listing-plan-nonce' => wp_create_nonce( 'update listing plan' ),
				'listing_plan'                   => array(
					'fee_id'          => $plan_id,
					'expiration_date' => '2030-06-15 00:00:00',
					'fee_images'      => 999,
				),
			)
		);

		$this->previous_screen = $GLOBALS['current_screen'] ?? null;
		set_current_screen( 'edit-' . WPBDP_POST_TYPE );
		$this->get_listings_controller()->maybe_update_plan( $listing_id );
	}

	/**
	 * Put back the screen that was active before run_save_plan() changed it.
	 *
	 * @since x.x
	 *
	 * @return void
	 */
	private function restore_screen() {
		if ( false === $this->previous_screen ) {
			return;
		}

		$GLOBALS['current_screen'] = $this->previous_screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->previous_screen     = false;
	}

	/**
	 * @since x.x
	 *
	 * @return WPBDP_Admin_Listings
	 */
	private function get_listings_controller() {
		return ( new \ReflectionClass( WPBDP_Admin_Listings::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Run an AJAX callback and return its output, turning wp_die() into an exception.
	 *
	 * @since x.x
	 *
	 * @param callable $callback AJAX method.
	 *
	 * @return string
	 */
	private function run_ajax( $callback ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ) );
		add_filter( 'wp_die_handler', array( $this, 'get_die_handler' ) );
		ob_start();

		try {
			$callback();
		} catch ( \WPDieException $e ) {
			echo $e->getMessage(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ) );
		remove_filter( 'wp_die_handler', array( $this, 'get_die_handler' ) );

		return (string) ob_get_clean();
	}

	/**
	 * @since x.x
	 *
	 * @return callable
	 */
	public function get_die_handler() {
		return array( $this, 'handle_die' );
	}

	/**
	 * @since x.x
	 *
	 * @param mixed $message Die message.
	 *
	 * @throws \WPDieException Always.
	 */
	public function handle_die( $message ) {
		throw new \WPDieException( is_scalar( $message ) ? (string) $message : '' );
	}

	/**
	 * @since x.x
	 *
	 * @param array $values Request values.
	 *
	 * @return void
	 */
	private function set_request( $values ) {
		$_GET     = $values;
		$_POST    = $values;
		$_REQUEST = $values;
	}

	/**
	 * @since x.x
	 *
	 * @param string $role User role.
	 *
	 * @return int
	 */
	private function create_user( $role ) {
		return self::factory()->user->create(
			array(
				'role' => $role,
			)
		);
	}

	/**
	 * @since x.x
	 *
	 * @param array $args Plan settings to change from a free, enabled plan.
	 *
	 * @return int Plan ID.
	 */
	private function create_plan( $args = array() ) {
		$plan = new WPBDP__Fee_Plan(
			array_merge(
				array(
					'label'   => 'Plan ' . wp_generate_password( 8, false ),
					'amount'  => 0,
					'days'    => 30,
					'images'  => 5,
					'enabled' => 1,
				),
				$args
			)
		);
		$plan->save();

		$this->assertNotEmpty( $plan->id );

		return (int) $plan->id;
	}

	/**
	 * @since x.x
	 *
	 * @param int $author_id Listing author.
	 * @param int $plan_id   Plan to give the listing, or 0 for none.
	 *
	 * @return int Listing ID.
	 */
	private function create_listing( $author_id, $plan_id = 0 ) {
		global $wpdb;

		$listing_id = self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_type'   => WPBDP_POST_TYPE,
				'post_status' => 'draft',
			)
		);

		// Start from a listing with no plan row, whatever the save hooks added.
		$wpdb->delete( $wpdb->prefix . 'wpbdp_listings', array( 'listing_id' => $listing_id ) );
		$wpdb->delete( $wpdb->prefix . 'wpbdp_payments', array( 'listing_id' => $listing_id ) );

		if ( $plan_id ) {
			wpbdp_get_listing( $listing_id )->set_fee_plan( $plan_id );
		}

		return $listing_id;
	}

	/**
	 * @since x.x
	 *
	 * @param int $listing_id Listing ID.
	 *
	 * @return array|null
	 */
	private function listing_row( $listing_id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT fee_id, fee_price, expiration_date, fee_images, is_sticky FROM {$wpdb->prefix}wpbdp_listings WHERE listing_id = %d",
				$listing_id
			),
			ARRAY_A
		);
	}

	/**
	 * @since x.x
	 *
	 * @param int $listing_id Listing ID.
	 *
	 * @return int
	 */
	private function count_payments( $listing_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpbdp_payments WHERE listing_id = %d", $listing_id )
		);
	}
}
