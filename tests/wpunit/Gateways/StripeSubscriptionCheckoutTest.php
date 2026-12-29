<?php
/**
 * Tests for Stripe customers and the first payment of a subscription.
 */

namespace Gateways;

use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use WPBDP\Tests\WPUnitTestCase;
use WPBDP__Fee_Plan;
use WPBDP_Payment;
use WPBDPStrpAppHelper;
use WPBDPStrpEventsController;
use WPBDPStripeGateway;

/**
 * Tests for starting a Stripe subscription and recording its payments.
 */
class StripeSubscriptionCheckoutTest extends WPUnitTestCase {

	/**
	 * @var \WpunitTester
	 */
	protected $tester;

	/**
	 * Response of the fake Stripe Connect server for each action.
	 * A string is sent as an error message.
	 *
	 * @var array
	 */
	private $responses = array();

	/**
	 * Actions sent to the fake Stripe Connect server.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Directory page, needed for the checkout return URL.
	 *
	 * @var int
	 */
	private $page_id = 0;

	/**
	 * @since x.x
	 */
	public function setUp(): void {
		parent::setUp();
		$this->responses = array();
		$this->requests  = array();

		$this->page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		add_filter( 'wpbdp_get_page_id', array( $this, 'get_directory_page_id' ) );
		add_filter( 'pre_http_request', array( $this, 'fake_connect_server' ), 10, 3 );
	}

	/**
	 * @since x.x
	 */
	public function tearDown(): void {
		remove_filter( 'wpbdp_get_page_id', array( $this, 'get_directory_page_id' ) );
		remove_filter( 'pre_http_request', array( $this, 'fake_connect_server' ), 10 );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * @since x.x
	 *
	 * @return int
	 */
	public function get_directory_page_id() {
		return $this->page_id;
	}

	/**
	 * A first invoice is not a renewal, no matter how long after the submission it is paid.
	 *
	 * @since x.x
	 *
	 * @dataProvider days_before_paying_provider
	 *
	 * @param int $days Days between submitting the listing and paying.
	 */
	public function testFirstInvoiceIsRecordedOnce( $days ) {
		$payment = $this->create_recurring_payment();
		$paid_at = strtotime( $payment->created_at ) + $days * DAY_IN_SECONDS;

		$this->assertTrue( $this->process_invoice( $payment, 'first', $paid_at ) );

		$payments = $this->get_listing_payments( $payment->listing_id );
		$this->assertCount( 1, $payments );
		$this->assertSame( 'completed', $payments[0]->status );
		$this->assertSame( 'ch_first', $payments[0]->gateway_tx_id );

		// Stripe may send an event more than once.
		$this->process_invoice( $payment, 'first', $paid_at );
		$this->assertCount( 1, $this->get_listing_payments( $payment->listing_id ) );

		$this->process_invoice( $payment, 'second', $paid_at + 30 * DAY_IN_SECONDS );

		$payments = $this->get_listing_payments( $payment->listing_id );
		$this->assertCount( 2, $payments );
		$this->assertSame( 'renewal', $payments[1]->payment_type );
		$this->assertSame( 'ch_second', $payments[1]->gateway_tx_id );
	}

	/**
	 * @since x.x
	 *
	 * @return array
	 */
	public function days_before_paying_provider() {
		return array(
			'paid the same day' => array( 0 ),
			'paid the next day' => array( 1 ),
			'paid a week later' => array( 7 ),
		);
	}

	/**
	 * An error from the Connect server is not used as the ID of a new customer.
	 *
	 * @since x.x
	 *
	 * @dataProvider connect_error_provider
	 *
	 * @param string $error Error message sent by the Connect server.
	 */
	public function testErrorIsNotSavedAsNewCustomer( $error ) {
		wp_set_current_user( 1 );
		delete_user_meta( 1, WPBDPStrpAppHelper::customer_meta_name() );
		$payment = $this->create_recurring_payment();

		$this->responses['get_customer'] = $error;

		$this->assertInstanceOf( WP_Error::class, $this->create_session( $payment ) );
		$this->assertNotContains( 'create_checkout_session', $this->requests );
		$this->assertSame( '', get_user_meta( 1, WPBDPStrpAppHelper::customer_meta_name(), true ) );
		$this->assertSame( '', get_post_meta( $payment->listing_id, WPBDPStrpAppHelper::customer_meta_name(), true ) );
	}

	/**
	 * A failed lookup keeps the saved customer, and the next try uses it.
	 *
	 * @since x.x
	 *
	 * @dataProvider connect_error_provider
	 *
	 * @param string $error Error message sent by the Connect server.
	 */
	public function testErrorKeepsSavedCustomer( $error ) {
		wp_set_current_user( 1 );
		update_user_meta( 1, WPBDPStrpAppHelper::customer_meta_name(), 'cus_saved' );
		$payment = $this->create_recurring_payment();

		$this->responses['get_customer'] = $error;

		$this->assertInstanceOf( WP_Error::class, $this->create_session( $payment ) );
		$this->assertSame( array( 'get_customer' ), array_values( array_unique( $this->requests ) ) );
		$this->assertSame( 'cus_saved', get_user_meta( 1, WPBDPStrpAppHelper::customer_meta_name(), true ) );

		$this->responses = array(
			'get_customer'            => array( 'customer_id' => 'cus_saved' ),
			'get_plan'                => 'Unable to find plan',
			'create_plan'             => array(
				'id'      => 'plan_new',
				'plan_id' => 'plan_new',
			),
			'create_checkout_session' => array( 'id' => 'cs_test' ),
		);

		$this->assertSame( 'cs_test', $this->create_session( $payment )->id );
	}

	/**
	 * Error messages are detected by the failed request, not by how they look.
	 *
	 * @since x.x
	 *
	 * @return array
	 */
	public function connect_error_provider() {
		return array(
			'message with spaces'    => array( 'Response from server is invalid' ),
			'message without spaces' => array( 'customer_lookup_failed' ),
		);
	}

	/**
	 * @since x.x
	 *
	 * @return WPBDP_Payment
	 */
	private function create_recurring_payment() {
		$fee = new WPBDP__Fee_Plan(
			array(
				'label'                => 'Recurring',
				'amount'               => 20.0,
				'days'                 => 30,
				'recurring'            => 1,
				'images'               => 1,
				'supported_categories' => 'all',
				'pricing_model'        => 'flat',
				'enabled'              => 1,
			)
		);
		$fee->save();

		$listing_id = self::factory()->post->create(
			array(
				'post_type'   => WPBDP_POST_TYPE,
				'post_author' => 1,
			)
		);

		$payment = wpbdp_get_listing( $listing_id )->set_fee_plan_with_payment( $fee );
		$payment->save();

		return wpbdp_get_payment( $payment->id );
	}

	/**
	 * Handle an invoice.payment_succeeded event in the shape the Connect server sends.
	 *
	 * @since x.x
	 *
	 * @param WPBDP_Payment $payment Payment that started the subscription.
	 * @param string        $key     Suffix for the invoice and charge IDs.
	 * @param int           $created Time the invoice was created.
	 *
	 * @return bool
	 */
	private function process_invoice( $payment, $key, $created ) {
		$invoice = (object) array(
			'id'           => 'in_' . $key,
			'object'       => 'invoice',
			'subscription' => 'sub_' . $payment->id,
			'customer'     => 'cus_test',
			'charge'       => 'ch_' . $key,
			'total'        => 2000,
			'currency'     => 'usd',
			'created'      => $created,
			'lines'        => (object) array(
				'data' => array(
					(object) array(
						'type'     => 'subscription',
						'metadata' => (object) array( 'wpbdp_payment_id' => (string) $payment->id ),
					),
				),
			),
		);

		$this->responses['get_charge'] = 'Unable to find charge';

		$controller = new WPBDPStrpEventsController();
		$property   = new ReflectionProperty( $controller, 'event' );
		$property->setAccessible( true );
		$property->setValue(
			$controller,
			(object) array(
				'type' => 'invoice.payment_succeeded',
				'data' => (object) array( 'object' => $invoice ),
			)
		);

		$method = new ReflectionMethod( $controller, 'handle_event' );
		$method->setAccessible( true );

		return $method->invoke( $controller );
	}

	/**
	 * @since x.x
	 *
	 * @param int $listing_id Listing the payments belong to.
	 *
	 * @return array
	 */
	private function get_listing_payments( $listing_id ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, payment_type, gateway_tx_id FROM {$wpdb->prefix}wpbdp_payments WHERE listing_id = %d ORDER BY id",
				$listing_id
			)
		);
	}

	/**
	 * @since x.x
	 *
	 * @param WPBDP_Payment $payment Payment to check out.
	 *
	 * @return object
	 */
	private function create_session( $payment ) {
		$method = new ReflectionMethod( WPBDPStripeGateway::class, 'create_stripe_session' );
		$method->setAccessible( true );

		return $method->invoke( new WPBDPStripeGateway(), $payment );
	}

	/**
	 * Answer Stripe Connect requests locally.
	 *
	 * @since x.x
	 *
	 * @param array|false $response Short-circuit response.
	 * @param array       $args     Request arguments.
	 * @param string      $url      Request URL.
	 *
	 * @return array|false
	 */
	public function fake_connect_server( $response, $args, $url ) {
		if ( 0 !== strpos( $url, 'https://api.businessdirectoryplugin.com/' ) ) {
			return $response;
		}

		$action           = $args['body']['wpbdp_strp_connect_action'] ?? '';
		$this->requests[] = $action;
		$data             = $this->responses[ $action ] ?? array();
		$body             = wp_json_encode(
			array(
				'success' => ! is_string( $data ),
				'data'    => $data,
			)
		);

		return array(
			'body'          => $body,
			'response'      => array( 'code' => 200 ),
			'http_response' => new class( $body ) {
				/**
				 * @var object
				 */
				private $response;

				/**
				 * @since x.x
				 *
				 * @param string $body Response body.
				 */
				public function __construct( $body ) {
					$this->response = (object) array( 'body' => $body );
				}

				/**
				 * @since x.x
				 *
				 * @return object
				 */
				public function get_response_object() {
					return $this->response;
				}
			},
		);
	}
}
