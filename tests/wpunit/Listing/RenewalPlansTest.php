<?php
/**
 * Tests for the plans offered on the listing renewal page.
 */

namespace Listing;

use ReflectionClass;
use WPBDP\Tests\WPUnitTestCase;
use WPBDP__Fee_Plan;
use WPBDP__Views__Renew_Listing;
use WPBDP_Utils;

/**
 * Tests which plans a listing can be renewed with.
 */
class RenewalPlansTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * Category IDs keyed by name.
	 *
	 * @var array
	 */
	private $categories = array();

	/**
	 * @since 6.4.31
	 */
	protected function after_setup() {
		global $wpdb;

		require_once WPBDP_INC . 'controllers/pages/class-renew-listing.php';

		// Every plan the test offers is category-restricted, as in the report.
		$wpdb->query( "UPDATE {$wpdb->prefix}wpbdp_plans SET enabled = 0" );

		$this->categories = array(
			'artists'   => self::factory()->term->create( array( 'taxonomy' => WPBDP_CATEGORY_TAX ) ),
			'galleries' => self::factory()->term->create( array( 'taxonomy' => WPBDP_CATEGORY_TAX ) ),
		);
	}

	/**
	 * @since 6.4.31
	 */
	public function testCurrentPlanIsOfferedWhenNoPlanCoversAllCategories() {
		$artist  = $this->create_plan( array( 'artists' ) );
		$gallery = $this->create_plan( array( 'galleries' ) );

		$plan_ids = $this->get_renewal_plan_ids( $artist, array( 'artists', 'galleries' ) );

		$this->assertSame( array( $artist ), $plan_ids );
		$this->assertNotContains( $gallery, $plan_ids );
	}

	/**
	 * @since 6.4.31
	 */
	public function testPlansCoveringTheCategoriesAreStillOffered() {
		$artist      = $this->create_plan( array( 'artists' ) );
		$artist_free = $this->create_plan( array( 'artists' ) );
		$gallery     = $this->create_plan( array( 'galleries' ) );

		$plan_ids = $this->get_renewal_plan_ids( $artist, array( 'artists' ) );

		$this->assertEqualsCanonicalizing( array( $artist, $artist_free ), $plan_ids );
		$this->assertNotContains( $gallery, $plan_ids );
	}

	/**
	 * @since 6.4.31
	 */
	public function testDisabledCurrentPlanIsNotOffered() {
		$retired = $this->create_plan( array( 'artists' ), array( 'enabled' => 0 ) );

		$this->assertSame( array(), $this->get_renewal_plan_ids( $retired, array( 'artists', 'galleries' ) ) );
	}

	/**
	 * Variable pricing charges nothing for unsupported categories, so that plan would renew for free.
	 *
	 * @since 6.4.31
	 */
	public function testVariableCurrentPlanMissingACategoryIsNotOffered() {
		$variable = $this->create_plan(
			array( 'galleries' ),
			array(
				'pricing_model'   => 'variable',
				'pricing_details' => array( $this->categories['galleries'] => 25 ),
			)
		);

		$this->assertSame( array(), $this->get_renewal_plan_ids( $variable, array( 'artists', 'galleries' ) ) );
	}

	/**
	 * Get the IDs of the plans offered when renewing a listing.
	 *
	 * @since 6.4.31
	 *
	 * @param int   $plan_id    The listing's current plan.
	 * @param array $categories Category names the listing is in.
	 *
	 * @return int[]
	 */
	private function get_renewal_plan_ids( $plan_id, $categories ) {
		$listing_id = self::factory()->post->create( array( 'post_type' => WPBDP_POST_TYPE ) );
		wp_set_post_terms( $listing_id, array_values( array_intersect_key( $this->categories, array_flip( $categories ) ) ), WPBDP_CATEGORY_TAX );

		$listing = wpbdp_get_listing( $listing_id );
		$listing->set_fee_plan( wpbdp_get_fee_plan( $plan_id ) );

		$view  = ( new ReflectionClass( WPBDP__Views__Renew_Listing::class ) )->newInstanceWithoutConstructor();
		$class = new ReflectionClass( $view );
		foreach ( array( 'listing' => $listing, 'plan' => $listing->get_fee_plan() ) as $name => $value ) {
			$property = $class->getProperty( $name );
			$property->setAccessible( true );
			$property->setValue( $view, $value );
		}

		$method = $class->getMethod( 'get_renewal_plans' );
		$method->setAccessible( true );

		return array_map(
			function ( $plan ) {
				return (int) $plan->id;
			},
			$method->invoke( $view )
		);
	}

	/**
	 * Create a free plan restricted to some categories.
	 *
	 * @since 6.4.31
	 *
	 * @param array $categories Category names the plan supports.
	 * @param array $data       Plan data to override.
	 *
	 * @return int
	 */
	private function create_plan( $categories, $data = array() ) {
		$plan = new WPBDP__Fee_Plan(
			array_merge(
				array(
					'label'                => 'Plan ' . wp_generate_password( 6, false ),
					'amount'               => 0,
					'days'                 => 30,
					'enabled'              => 1,
					'supported_categories' => array_values( array_intersect_key( $this->categories, array_flip( $categories ) ) ),
				),
				$data
			)
		);
		$plan->save();
		WPBDP_Utils::cache_delete_group( 'wpbdp_plans' );

		return (int) $plan->id;
	}
}
