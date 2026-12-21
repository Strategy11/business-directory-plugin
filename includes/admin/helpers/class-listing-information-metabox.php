<?php
/**
 * @since 5.0
 */
class WPBDP__Admin__Metaboxes__Listing_Information {

	public $listing;

	public function __construct( $post_id ) {
		$this->listing = WPBDP_Listing::get( $post_id );
	}

	/**
	 * @return string
	 */
	public function render() {
		$tabs   = array();
		$tabs[] = array(
			'id'      => 'plan-info',
			'label'   => __( 'Listing', 'business-directory-plugin' ),
			'content' => $this->plan_info_tab(),
		);
		$tabs[] = array(
			'id'      => 'payments',
			'label'   => _x( 'Recent Payments', 'listing metabox', 'business-directory-plugin' ),
			'content' => $this->payments_tab(),
		);
		$tabs[] = array(
			'id'      => 'other',
			'label'   => _x( 'Access Key', 'listing metabox', 'business-directory-plugin' ),
			'content' => $this->other_tab(),
		);
		$tabs   = apply_filters( 'wpbdp_listing_metabox_tabs', $tabs, $this->listing );

		return wpbdp_render_page( WPBDP_PATH . 'templates/admin/metaboxes-listing-information.tpl.php', array( 'tabs' => $tabs ) );
	}

	/**
	 * @return string
	 */
	private function plan_info_tab() {
		$can_edit_plan = wpbdp_user_is_admin();
		$current_plan  = $this->listing ? $this->listing->get_fee_plan() : 0;
		$plans         = wpbdp_get_fee_plans();

		if ( ! $can_edit_plan ) {
			$plans = array_filter( $plans, array( 'WPBDP_Admin_Listings', 'is_free_plan' ) );
		}

		$vars = array(
			'plans'         => $plans,
			'listing'       => $this->listing,
			'current_plan'  => $current_plan,
			'can_edit_plan' => $can_edit_plan,
			'can_pick_plan' => $can_edit_plan || ( ! $current_plan && WPBDP_Admin_Listings::is_listing_owner( $this->listing->get_id() ) ),
		);

		return wpbdp_render_page( WPBDP_PATH . 'templates/admin/metaboxes-listing-information-plan.tpl.php', $vars );
	}

	/**
	 * @return string
	 */
	private function payments_tab() {
		$vars = array(
			'payments' => $this->listing->get_latest_payments(),
			'listing'  => $this->listing,
		);
		return wpbdp_render_page( WPBDP_PATH . 'templates/admin/metaboxes-listing-information-payments.tpl.php', $vars );
	}

	/**
	 * @return string
	 */
	private function other_tab() {
		$vars = array(
			'access_key' => $this->listing->get_access_key(),
		);
		return wpbdp_render_page( WPBDP_PATH . 'templates/admin/metaboxes-listing-information-other.tpl.php', $vars );
	}
}
