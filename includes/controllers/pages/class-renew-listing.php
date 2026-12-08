<?php
/**
 * Renew Listing view
 *
 * @package BDP/Includes/Views/Renew Listing
 */

require_once WPBDP_PATH . 'includes/helpers/class-authenticated-listing-view.php';
/**
 * Class WPBDP__Views__Renew_Listing
 */
class WPBDP__Views__Renew_Listing extends WPBDP__Authenticated_Listing_View {

	private $plan       = null;
	private $payment_id = 0;

	protected $listing = null;

	public function dispatch() {
		global $wpdb;

		if ( ! wpbdp_get_option( 'listing-renewal' ) ) {
			return wpbdp_render_msg( _x( 'Listing renewal is disabled at this moment. Please try again later.', 'renewal', 'business-directory-plugin' ), 'error' );
		}

		$renewal_id = wpbdp_get_var(
			array(
				'param'   => 'renewal_id',
				'default' => 0,
			)
		);

		$this->listing = WPBDP_Listing::get( $renewal_id );

		if ( ! $this->listing ) {
			return wpbdp_render_msg( _x( 'Your renewal ID is invalid. Please use the URL you were given on the renewal e-mail message.', 'renewal', 'business-directory-plugin' ), 'error' );
		}

		$status      = $this->listing->get_status();
		$not_allowed = array( 'abandoned', 'pending_payment', 'incomplete', 'unknown' );
		if ( in_array( $status, $not_allowed, true ) ) {
			return wpbdp_render_msg( __( 'That listing cannot yet be renewed.', 'business-directory-plugin' ), 'error' );
		}

		$auth = $this->_auth_required(
			array(
				'wpbdp_view'          => 'renew_listing',
				'listing'             => $this->listing,
				'redirect_query_args' => array(
					'renewal_id' => $renewal_id,
				),
			)
		);

		if ( $auth ) {
			return $auth;
		}

		$this->plan = $this->listing->get_fee_plan();

		$payment = $this->listing->get_latest_payment();

		if ( $payment && 'initial' == $payment->payment_type && 'pending' == $payment->status ) {
			return $this->_redirect( $payment->get_checkout_url() );
		}

		if ( $this->plan->is_recurring && $this->listing->has_subscription() && $status !== 'expired' ) {
			return $this->render_manage_subscription_page( $this->listing, $this->plan );
		}

		if ( isset( $_POST['cancel-renewal'] ) ) {
			if ( ! $this->can_cancel_renewal() ) {
				return wpbdp_render_msg( __( 'Your session has expired. Please reload the page and try again.', 'business-directory-plugin' ), 'error' );
			}

			if ( $this->listing->delete() ) {
				return wpbdp_render_msg( _x( 'Your listing has been removed from the directory.', 'renewal', 'business-directory-plugin' ) );
			} else {
				return wpbdp_render_msg( _x( 'Could not remove listing from directory.', 'renewal', 'business-directory-plugin' ), 'error' );
			}
		}

		if ( ! $this->listing->can_renew( 'owner' ) ) {
			return wpbdp_render_msg( __( 'That listing cannot yet be renewed.', 'business-directory-plugin' ), 'error' );
		}

		if ( 'pending_renewal' == $this->listing->get_status() ) {
			// Check to see if there's a pending payment for this renewal. If there is, move to checkout.
			if ( $payment = WPBDP_Payment::objects()->get(
				array(
					'listing_id'   => $this->listing->get_id(),
					'payment_type' => 'renewal',
					'status'       => 'pending',
				)
			) ) {
				$this->payment_id = $payment->id;
			}
		}

		if ( ( isset( $_REQUEST['return-to-fee-select'] ) || $this->payment_id == 0 ) && ! isset( $_POST['go-to-checkout'] ) ) {
			return $this->render_plan_selection( $this->plan );
		}

		if ( isset( $_POST['go-to-checkout'] ) ) {
			$result = $this->fee_payment( $payment && 'completed' == $payment->status ? null : $payment );

			return $result ? $result : $this->render_plan_selection( $this->plan );
		}

		if ( ! isset( $_POST['proceed-to-checkout'] ) && $this->payment_id > 0 ) {
			return $this->fee_confirm( $payment );
		}

		return $payment
			? $this->_redirect( $payment->get_checkout_url() )
			: $this->render_plan_selection( $this->plan );
	}

	/**
	 * Check the form nonce before a logged-in user removes the listing.
	 *
	 * Logged-out visitors reach this page with an access key from the request,
	 * so the nonce isn't checked for them.
	 *
	 * @since 6.4.31
	 *
	 * @return bool
	 */
	private function can_cancel_renewal() {
		if ( ! is_user_logged_in() ) {
			return true;
		}

		$nonce = wpbdp_get_var( array( 'param' => '_wpnonce' ), 'post' );

		return $nonce && wp_verify_nonce( $nonce, 'cancel renewal ' . $this->listing->get_id() );
	}

	private function render_manage_subscription_page( $listing, $current_plan ) {
		$params = array(
			'listing'                         => $listing,
			'plan'                            => $current_plan,
			'show_cancel_subscription_button' => $this->should_show_cancel_subscription_button( $listing ),
		);

		return wpbdp_render( 'renew-listing-manage-subscription', $params );
	}

	private function should_show_cancel_subscription_button( $listing ) {
		try {
			$subscription = $listing->get_subscription();
		} catch ( Exception $e ) {
			return false;
		}

		$payment = $subscription->get_parent_payment();

		if ( ! $payment || ! $payment->gateway ) {
			return false;
		}

		return true;
	}

	private function fee_payment( $payment = null ) {
		if ( ! $this->listing->can_renew( 'owner' ) ) {
			return;
		}

		$listing_plan = wpbdp_get_var(
			array(
				'param'    => 'listing_plan',
				'sanitize' => 'absint',
			),
			'post'
		);
		if ( ! $listing_plan ) {
			return;
		}

		$fee = wpbdp_get_fee_plan( $listing_plan );
		if ( ! $fee || ! $this->is_renewal_plan( $fee ) ) {
			return;
		}

		if ( ! $payment ) {
			$payment = new WPBDP_Payment(
				array(
					'listing_id'   => $this->listing->get_id(),
					'payment_type' => 'renewal',
				)
			);
		}

		$payment->payment_items   = array();
		$payment->payment_items[] = array(
			'type'        => 'plan',
			'description' => sprintf( _x( 'Fee "%s" renewal.', 'listings', 'business-directory-plugin' ), $fee->label ),
			'amount'      => $fee->calculate_amount( $this->listing->get_categories( 'ids' ) ),
			'fee_id'      => $fee->id,
			'fee_days'    => $fee->days,
			'fee_images'  => $fee->images,
			'is_renewal'  => true,
		);

		if ( $payment->save() ) {
			if ( 0.0 === $payment->amount ) {
				$this->listing->update_plan( $fee, array( 'recalculate' => 0 ) );
				$this->listing->renew( 'owner' );
			}
		}

		$this->payment_id = $payment->id;

		return $this->_redirect( $payment->get_checkout_url() );
	}

	private function render_plan_selection( $current_plan ) {
		$params = array(
			'listing'      => $this->listing,
			'current_plan' => $current_plan,
			'plans'        => $this->get_renewal_plans(),
		);

		return wpbdp_render( 'renew-listing', $params );
	}

	/**
	 * Get the plans the listing can be renewed with.
	 *
	 * @since 6.4.30
	 *
	 * @return array
	 */
	private function get_renewal_plans() {
		$categories      = $this->listing->get_categories( 'ids' );
		$current_plan_id = (int) $this->plan->fee_id;

		$plans = array_filter(
			wpbdp_get_fee_plans(),
			function ( $plan ) use ( $categories, $current_plan_id ) {
				if ( $plan->supports_category_selection( $categories ) ) {
					return true;
				}

				// Variable pricing charges nothing for categories the plan doesn't support.
				return (int) $plan->id === $current_plan_id && 'variable' !== $plan->pricing_model;
			}
		);

		return array_values( $plans );
	}

	/**
	 * Check if a plan is one of the plans offered for this renewal.
	 *
	 * @since 6.4.30
	 *
	 * @param WPBDP__Fee_Plan $plan The plan posted with the renewal form.
	 *
	 * @return bool
	 */
	private function is_renewal_plan( $plan ) {
		foreach ( $this->get_renewal_plans() as $renewal_plan ) {
			if ( (int) $renewal_plan->id === (int) $plan->id ) {
				return true;
			}
		}

		return false;
	}

	private function fee_confirm( $payment = null ) {
		$vars = array(
			'payment'        => $payment,
			'listing'        => $this->listing,
			'invoice_resume' => wpbdp()->payments->render_invoice( $payment ),
		);

		return wpbdp_render( 'renew-resume', $vars );
	}
}
