<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

class WPBDPStrpEventsController {

	/**
	 * @var string
	 */
	public static $events_to_skip_option_name = 'wpbdp_strp_events_to_skip';

	private $event;
	private $invoice;

	/**
	 * The Checkout session that created the current payment intent, if found.
	 *
	 * @since 6.4.31
	 *
	 * @var object|null
	 */
	private $checkout_session;

	/**
	 * Tell Stripe Connect API that the request came through by flushing early before processing.
	 * Flushing early allows the API to end the request earlier.
	 *
	 * @since 6.4.9
	 *
	 * @return void
	 */
	private function flush_response() {
		ob_start();

		// Get the size of the output.
		$size = ob_get_length();

		// Disable compression (in case content length is compressed).
		header( 'Content-Encoding: none' );

		// Set the content length of the response.
		header( 'Content-Length: ' . $size );

		// Close the connection.
		header( 'Connection: close' );

		// Flush all output.
		ob_end_flush();
		@ob_flush();
		flush();
	}

	/**
	 * Check for incomplete webhooks and process them.
	 *
	 * @return void
	 */
	public function process_connect_events() {
		$this->flush_response();

		$unprocessed_event_ids = WPBDPStrpConnectHelper::get_unprocessed_event_ids();
		if ( $unprocessed_event_ids ) {
			$this->process_event_ids( $unprocessed_event_ids );
		}
		wp_send_json_success();
	}

	/**
	 * For every incomplete webhook, try to process events.
	 *
	 * @since 6.4.9
	 *
	 * @param array<string> $event_ids
	 *
	 * @return void
	 */
	private function process_event_ids( $event_ids ) {
		foreach ( $event_ids as $event_id ) {
			if ( $this->should_skip_event( $event_id ) ) {
				continue;
			}

			set_transient( 'wpbdp_last_process_' . $event_id, time(), 60 );

			$this->event = WPBDPStrpConnectHelper::get_event( $event_id );
			if ( ! is_object( $this->event ) ) {
				$this->count_failed_event( $event_id );
			} elseif ( $this->handle_event() ) {
				$this->track_handled_event( $event_id );
				WPBDPStrpConnectHelper::process_event( $event_id );
			} elseif ( 'invoice.payment_failed' === $this->event->type ) {
				// A late retry could expire a listing that was paid in the meantime.
				$this->track_handled_event( $event_id );
			} else {
				$this->count_failed_event( $event_id );
			}
		}
	}

	/**
	 * Skip any event that has already been completed or failed too many times.
	 *
	 * @since 6.4.9
	 *
	 * @param string $event_id
	 *
	 * @return bool True if the event should be skipped.
	 */
	private function should_skip_event( $event_id ) {
		if ( $this->last_attempt_to_process_event_is_too_recent( $event_id ) ) {
			return true;
		}

		$option = get_option( self::$events_to_skip_option_name );
		if ( ! is_array( $option ) ) {
			return false;
		}

		return in_array( $event_id, $option, true );
	}

	/**
	 * Skip trying to process any events that were just attempted in the last 60 seconds.
	 *
	 * @param string $event_id
	 *
	 * @return bool
	 */
	private function last_attempt_to_process_event_is_too_recent( $event_id ) {
		$last_process_attempt = get_transient( 'wpbdp_last_process_' . $event_id );
		return is_numeric( $last_process_attempt ) && $last_process_attempt > ( time() - 60 ); // phpcs:ignore SlevomatCodingStandard.PHP.UselessParentheses.UselessParentheses
	}

	/**
	 * If an event fails, track the failure and try again later.
	 * If the failure count exceeds the limit, the event will be skipped.
	 *
	 * @since 6.4.9
	 *
	 * @param string $event_id
	 *
	 * @return void
	 */
	private function count_failed_event( $event_id ) {
		$transient_name = 'wpbdp_failed_event_' . $event_id;
		$failures       = get_transient( $transient_name );
		if ( ! is_array( $failures ) ) {
			$failures = array(
				'count' => 0,
				'first' => time(),
			);
		}

		++$failures['count'];

		$maximum_retries = 3;
		$retry_window    = DAY_IN_SECONDS;
		if ( $failures['count'] >= $maximum_retries && time() - $failures['first'] >= $retry_window ) {
			$this->track_handled_event( $event_id );
		} else {
			set_transient( $transient_name, $failures, 4 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Track an event to no longer process.
	 * This is called for successful events, and also for failed events after a number of retries.
	 *
	 * @since 6.4.9
	 *
	 * @param string $event_id
	 *
	 * @return void
	 */
	private function track_handled_event( $event_id ) {
		$option = get_option( self::$events_to_skip_option_name );

		if ( is_array( $option ) ) {
			if ( count( $option ) > 1000 ) {
				// Prevent the option from getting too big by removing the front item before adding the next.
				array_shift( $option );
			}
		} else {
			$option = array();
		}

		$option[] = $event_id;
		update_option( self::$events_to_skip_option_name, $option, false );
	}

	/**
	 * Handle the current event in the queue and update payment records.
	 *
	 * @return bool True if the event was handled by this site.
	 */
	private function handle_event() {
		$this->invoice = $this->event->data->object;

		try {
			$subscription   = new WPBDP__Listing_Subscription( 0, isset( $this->invoice->subscription ) ? $this->invoice->subscription : 0 );
			$parent_payment = $subscription->get_parent_payment();
		} catch ( Exception $e ) {
			$subscription   = null;
			$parent_payment = null;
		}

		switch ( $this->event->type ) {
			case 'invoice.payment_failed':
				return $this->process_invoice_payment_failed( $subscription, $parent_payment );
			case 'invoice.payment_succeeded':
				if ( ! $subscription ) {
					$subscription = $this->maybe_create_listing_subscription();

					if ( $subscription ) {
						$parent_payment = $subscription->get_parent_payment();
					}
				}

				return $this->process_payment_succeeded( $subscription, $parent_payment );
			case 'payment_intent.succeeded':
				return $this->process_payment_intent();
			default:
				return true;
		}
	}

	/**
	 * Handle invoice.payment_failed events.
	 *
	 * @since 6.4.22
	 *
	 * @param WPBDP__Listing_Subscription|null $subscription   The subscription object.
	 * @param object|null                      $parent_payment The parent payment object.
	 *
	 * @return bool True if the payment was found on this site.
	 */
	private function process_invoice_payment_failed( $subscription, $parent_payment ) {
		if ( ! $parent_payment || 'stripe' !== $parent_payment->gateway ) {
			return false;
		}

		// Soft cancel: Mark listing as expired but preserve subscription data for potential recovery.
		$listing = wpbdp_get_listing( $parent_payment->listing_id );

		if ( ! $listing ) {
			return true;
		}

		$was_published = 'publish' === get_post_status( $listing->get_id() );
		$listing->set_status( 'expired' );

		// Store metadata to track this was a payment failure (for recovery on successful retry).
		update_post_meta(
			$parent_payment->listing_id,
			'_wpbdp_stripe_payment_failed',
			array(
				'time'          => time(),
				'was_published' => $was_published ? 1 : 0,
			)
		);

		return true;
	}

	/**
	 * @return object|null
	 */
	private function maybe_create_listing_subscription() {
		foreach ( $this->invoice->lines->data as $invoice_item ) {
			if ( 'subscription' === $invoice_item->type ) {
				$payment = wpbdp_get_payment( $invoice_item->metadata->wpbdp_payment_id );
				break;
			}
		}

		if ( empty( $payment ) ) {
			return null;
		}

		if ( $this->invoice->charge ) {
			$charge = WPBDPStrpConnectHelper::get_charge( $this->invoice->charge );
			if ( is_object( $charge ) ) {
				$this->save_payer_address( $payment, $charge->billing_details );
			}
		}

		$payment->gateway       = 'stripe';
		$payment->gateway_tx_id = $this->invoice->id;
		$payment->status        = 'completed';
		$payment->save();

		$this->set_listing_stripe_customer( $payment->listing_id, $this->invoice->customer );
		$subscription = $payment->get_listing()->get_subscription();
		if ( ! $subscription ) {
			return null;
		}

		$subscription->set_subscription_id( $this->invoice->subscription );
		$subscription->record_payment( $payment );

		return $subscription;
	}

	private function set_listing_stripe_customer( $listing_id, $customer_id ) {
		if ( $listing_id && ! empty( $customer_id ) ) {
			update_post_meta( $listing_id, WPBDPStrpAppHelper::customer_meta_name(), $customer_id );
		}
	}

	/**
	 * Triggered when processing payment_intent.succeeded events.
	 *
	 * @return bool True if the payment was found on this site.
	 */
	private function process_payment_intent() {
		if ( empty( $this->invoice->id ) || 'manual' === $this->invoice->confirmation_method ) {
			return true;
		}

		$payment = $this->find_payment_for_intent();
		if ( ! $payment ) {
			return false;
		}

		if ( 'completed' === $payment->status ) {
			return true;
		}

		if ( ! $this->paid_amount_is_known( $payment ) ) {
			// Adaptive Pricing: the amount in the payment currency is on a Checkout session that isn't listed yet. Retry later.
			$this->log_waiting_for_checkout_session( $payment );
			return false;
		}

		if ( ! $this->paid_amount_covers_payment( $payment ) ) {
			return true;
		}

		$payment->gateway = 'stripe';
		$payment->status  = 'completed';

		if ( ! empty( $this->invoice->charges ) && ! empty( $this->invoice->charges->data[0] ) ) {
			$charge = $this->invoice->charges->data[0];
			$this->save_payer_address( $payment, $charge->billing_details );

			$payment->gateway_tx_id = $charge->id;
		} elseif ( ! empty( $this->invoice->latest_charge ) ) {
			// Fallback to get the charge id from the invoice.
			$payment->gateway_tx_id = $this->invoice->latest_charge;
		}

		$payment->save();
		$this->maybe_reactivate_listing( $payment->listing_id );

		return true;
	}

	/**
	 * Find the WPBDP payment associated with a payment intent.
	 *
	 * @since 6.4.22
	 *
	 * @return WPBDP_Payment|null The payment object if found, null otherwise.
	 */
	private function find_payment_for_intent() {
		$this->checkout_session = null;

		$checkout = $this->verify_transaction();
		if ( $checkout ) {
			$checkout               = array_shift( $checkout );
			$this->checkout_session = $checkout->data->object;
			return wpbdp_get_payment( $checkout->data->object->client_reference_id );
		}

		// Fallback: Check if payment intent has metadata with payment ID.
		if ( ! empty( $this->invoice->metadata->wpbdp_payment_id ) ) {
			return wpbdp_get_payment( $this->invoice->metadata->wpbdp_payment_id );
		}

		return null;
	}

	/**
	 * Check whether the amount paid can be compared with the payment total yet.
	 *
	 * @since 6.4.32
	 *
	 * @param WPBDP_Payment $payment The payment the intent belongs to.
	 *
	 * @return bool
	 */
	private function paid_amount_is_known( $payment ) {
		if ( $this->checkout_session ) {
			return true;
		}

		return strtolower( (string) $payment->currency_code ) === strtolower( (string) ( $this->invoice->currency ?? '' ) );
	}

	/**
	 * Add a note, once, when a payment waits for its Checkout session to confirm the amount paid.
	 *
	 * @since 6.4.32
	 *
	 * @param WPBDP_Payment $payment The payment the intent belongs to.
	 *
	 * @return void
	 */
	private function log_waiting_for_checkout_session( $payment ) {
		$note = sprintf(
			/* translators: %1$s: Stripe payment ID, %2$s: currency charged, %3$s: payment currency */
			__( 'Stripe payment %1$s was charged in %2$s. The payment stays pending until its Checkout session confirms the amount paid in %3$s.', 'business-directory-plugin' ),
			$this->invoice->id,
			strtoupper( (string) ( $this->invoice->currency ?? '' ) ),
			strtoupper( (string) $payment->currency_code )
		);

		foreach ( $payment->get_payment_notes() as $logged ) {
			if ( isset( $logged->message ) && $logged->message === $note ) {
				return;
			}
		}

		$payment->log( $note );
	}

	/**
	 * Check that Stripe charged at least the payment total, in the payment currency.
	 * Payment items can change while an older Checkout session is still open, so
	 * the amount paid may not match the current payment.
	 *
	 * @since 6.4.31
	 *
	 * @param WPBDP_Payment $payment The payment the intent belongs to.
	 *
	 * @return bool True if the payment can be completed.
	 */
	private function paid_amount_covers_payment( $payment ) {
		list( $paid, $currency ) = $this->get_paid_amount();

		$due           = (int) WPBDPStrpAppHelper::amount_to_stripe( $payment->amount, $payment->currency_code );
		$same_currency = strtolower( (string) $payment->currency_code ) === $currency;

		if ( $same_currency && $paid === $due ) {
			return true;
		}

		$covered = $same_currency && $paid > $due;
		$this->log_paid_amount_difference( $payment, $paid, $currency, $covered );

		return $covered;
	}

	/**
	 * Add a note to the payment when the amount paid on Stripe differs from the payment total.
	 *
	 * @since 6.4.31
	 *
	 * @param WPBDP_Payment $payment  The payment the intent belongs to.
	 * @param int           $paid     Amount paid, in the smallest currency unit.
	 * @param string        $currency Currency paid.
	 * @param bool          $covered  Whether the payment is completed anyway.
	 *
	 * @return void
	 */
	private function log_paid_amount_difference( $payment, $paid, $currency, $covered ) {
		$note = sprintf(
			/* translators: %1$s: Stripe payment ID, %2$s: amount paid, %3$s: payment total */
			__( 'Stripe payment %1$s paid %2$s for a payment total of %3$s.', 'business-directory-plugin' ),
			$this->invoice->id,
			wpbdp_currency_format(
				WPBDPStrpAppHelper::amount_from_stripe( $paid, $currency ),
				array(
					'currency'      => strtoupper( $currency ),
					'force_numeric' => true,
				)
			),
			wpbdp_currency_format( $payment->amount, array( 'currency' => $payment->currency_code ) )
		);

		if ( ! $covered ) {
			$note .= ' ' . __( 'The payment was left pending for review.', 'business-directory-plugin' );
		}

		$payment->log( $note );
	}

	/**
	 * Get the amount and currency paid, in the currency the Checkout session was created with.
	 * With Stripe Adaptive Pricing the customer may be charged in another currency,
	 * and the session keeps the original amount in currency_conversion.
	 *
	 * @since 6.4.31
	 *
	 * @return array{0: int, 1: string} Amount in the smallest currency unit and lowercase currency code.
	 */
	private function get_paid_amount() {
		$conversion = $this->checkout_session->currency_conversion ?? null;
		$sources    = array(
			array( $conversion->amount_total ?? null, $conversion->source_currency ?? '' ),
			array( $this->checkout_session->amount_total ?? null, $this->checkout_session->currency ?? '' ),
		);

		foreach ( $sources as list( $amount, $currency ) ) {
			if ( isset( $amount ) && '' !== (string) $currency ) {
				return $this->amount_and_currency( $amount, $currency );
			}
		}

		// No session, or the Connect server sent it without an amount or currency.
		return $this->amount_and_currency( $this->invoice->amount_received ?? 0, $this->invoice->currency ?? '' );
	}

	/**
	 * Normalize a Stripe amount and currency pair for comparison.
	 *
	 * @since 6.4.31
	 *
	 * @param int|string $amount   Amount in the smallest currency unit.
	 * @param string     $currency Currency code.
	 *
	 * @return array{0: int, 1: string}
	 */
	private function amount_and_currency( $amount, $currency ) {
		return array( (int) $amount, strtolower( (string) $currency ) );
	}

	/**
	 * Check recent events for a payment intent match.
	 *
	 * @return array|false The payment if found otherwise false.
	 */
	private function verify_transaction() {
		$payment = $this->invoice;

		$events = WPBDPStrpConnectHelper::get_events(
			array(
				'type'    => 'checkout.session.completed',
				'created' => array(
					// Check for events created in the last 24 hours.
					'gte' => time() - 24 * 60 * 60,
				),
			)
		);

		if ( ! is_array( $events ) ) {
			return false;
		}

		$completed = array_filter(
			$events,
			function ( $event ) use ( $payment ) {
				return isset( $event->data->object->payment_intent ) && $event->data->object->payment_intent === $payment->id;
			}
		);

		if ( ! empty( $completed ) ) {
			return $completed;
		}

		return false;
	}

	/**
	 * Sync the name, email, and address info from the event to the payment object.
	 *
	 * @since 6.4.9
	 *
	 * @param object $payment
	 * @param object $billing_details
	 *
	 * @return void
	 */
	private function save_payer_address( $payment, $billing_details ) {
		$payment->payer_first_name      = $billing_details->name;
		$payment->payer_email           = $billing_details->email;
		$payment->payer_data['address'] = $billing_details->address->line1 . ( $billing_details->address->line2 ? ', ' . $billing_details->address->line2 : '' );
		$payment->payer_data['state']   = $billing_details->address->state;
		$payment->payer_data['city']    = $billing_details->address->city;
		$payment->payer_data['country'] = $billing_details->address->country;
		$payment->payer_data['zip']     = $billing_details->address->postal_code;
	}

	/**
	 * Triggered when the invoice.payment_succeeded events are processed.
	 *
	 * @since 6.4.9
	 *
	 * @param WPBDP__Listing_Subscription $subscription
	 * @param object                       $parent_payment
	 *
	 * @return bool True if the payment was found on this site.
	 */
	private function process_payment_succeeded( $subscription, $parent_payment ) {
		if ( ! $parent_payment ) {
			return false;
		}

		if ( 'stripe' !== $parent_payment->gateway ) {
			return false;
		}

		$invoice = $this->invoice;
		$today   = gmdate( 'Y-n-d', strtotime( $parent_payment->created_at ) ) === gmdate( 'Y-n-d', $invoice->created );

		// The first payment keeps the invoice id until its charge is saved, even when it was paid on a later day.
		$is_first_invoice = ! empty( $invoice->id ) && $invoice->id === $parent_payment->gateway_tx_id;

		// Is this the first payment?
		if ( $today || $is_first_invoice ) {
			$parent_payment->gateway_tx_id = $invoice->charge;
			$parent_payment->gateway       = 'stripe';
			$parent_payment->save();

			$this->maybe_reactivate_listing( $parent_payment->listing_id );

			return true;
		}

		$exists = WPBDP_Payment::objects()->get(
			array(
				'gateway_tx_id' => $invoice->charge,
				'gateway'       => 'stripe',
			)
		);
		if ( $exists ) {
			return true;
		}

		// An installment.
		$subscription->record_payment(
			array(
				'amount'        => WPBDPStrpAppHelper::amount_from_stripe( $invoice->total, $invoice->currency ?? $parent_payment->currency_code ),
				'gateway_tx_id' => $invoice->charge,
				'created_at'    => gmdate( 'Y-m-d H:i:s', $invoice->created ),
			)
		);
		$subscription->renew();
		$this->maybe_reactivate_listing( $parent_payment->listing_id );

		return true;
	}

	/**
	 * Reactivate a listing if it was previously marked as failed.
	 *
	 * @since 6.4.22
	 *
	 * @param int $listing_id The listing ID to check and potentially reactivate.
	 *
	 * @return void
	 */
	private function maybe_reactivate_listing( $listing_id ) {
		$failed_data = get_post_meta( $listing_id, '_wpbdp_stripe_payment_failed', true );
		if ( ! $failed_data ) {
			return;
		}

		$listing = wpbdp_get_listing( $listing_id );
		if ( ! $listing ) {
			return;
		}

		$listing->set_status( 'complete' );

		if ( $this->should_restore_listing_after_payment_failure( $listing, $failed_data ) ) {
			$listing->set_post_status( 'publish' );
		}

		delete_post_meta( $listing_id, '_wpbdp_expired_from_publish' );
		delete_post_meta( $listing_id, '_wpbdp_stripe_payment_failed' );
	}

	/**
	 * Whether a recovered Stripe payment may restore the listing to publish.
	 *
	 * @since 6.4.28
	 *
	 * @param WPBDP_Listing $listing     Listing being recovered.
	 * @param mixed         $failed_data Stored failure metadata.
	 *
	 * @return bool
	 */
	private function should_restore_listing_after_payment_failure( $listing, $failed_data ) {
		if ( $listing->should_publish_on_renewal() ) {
			return true;
		}

		// Legacy scalar timestamps always drafted the listing on failure.
		return ! is_array( $failed_data ) && 'draft' === get_post_status( $listing->get_id() );
	}
}
