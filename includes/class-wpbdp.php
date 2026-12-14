<?php
/**
 * Main Business Directory class.
 *
 * @package WPBDP
 */
final class WPBDP {

	public $_query_stack = array();

	private $_db_version = null;

	public $settings = null;

	/**
	 * When excerpt listings are displayed, add the fee color to add to css.
	 */
	public $fee_colors = array();

	public $form_fields;
	public $formfields; // deprecated.
	public $cpt_integration;
	public $licensing;
	public $modules;
	public $themes;
	public $installer;
	public $fees;
	public $payment_gateways;
	public $listings;
	public $payments;
	public $cron;
	public $listing_expiration;
	public $listing_email_notification;
	public $assets;
	public $widgets;
	public $query_integration;
	public $dispatcher;
	public $shortcodes;
	public $template_integration;
	public $meta;
	public $recaptcha;
	public $compat;
	public $rewrite;
	public $admin;
	public $privacy;
	public $_importing_csv          = false;
	public $_importing_csv_no_email = false;

	public function __construct() {
		$this->_db_version = get_option( 'wpbdp-db-version', null );
		if ( $this->_db_version === null ) {
			$this->_db_version = get_option( 'wpbusdirman_db_version', null );
		}
		$this->setup_constants();
		$this->includes();
		$this->hooks();
	}

	private function setup_constants() {
		define( 'WPBDP_VERSION', '6.4.31' );

		define( 'WPBDP_PATH', wp_normalize_path( plugin_dir_path( WPBDP_PLUGIN_FILE ) ) );
		define( 'WPBDP_INC', trailingslashit( WPBDP_PATH . 'includes' ) );
		define( 'WPBDP_TEMPLATES_PATH', WPBDP_PATH . 'templates' );

		define( 'WPBDP_POST_TYPE', 'wpbdp_listing' );
		define( 'WPBDP_CATEGORY_TAX', 'wpbdp_category' );
		define( 'WPBDP_TAGS_TAX', 'wpbdp_tag' );

		//Plugin url
		define( 'WPBDP_URL', trailingslashit( plugins_url( '/', WPBDP_PLUGIN_FILE ) ) );

		//Assets url
		define( 'WPBDP_ASSETS_URL', WPBDP_URL . 'assets/' );
	}

	private function includes() {
		require_once WPBDP_INC . 'helpers/class-app.php';

		// Make DBO framework available to everyone.
		require_once WPBDP_INC . 'db/class-db-model.php';

		require_once WPBDP_PATH . 'includes/admin/class-education.php';

		require_once WPBDP_INC . 'abstracts/class-view.php';

		require_once WPBDP_INC . 'class-modules.php';
		require_once WPBDP_INC . 'licensing.php';

		require_once WPBDP_INC . 'form-fields.php';
		require_once WPBDP_INC . 'models/form-fields-validation.php';
		require_once WPBDP_INC . 'payment.php';
		require_once WPBDP_PATH . 'includes/class-payment-gateways.php';
		require_once WPBDP_INC . 'installer.php';

		require_once WPBDP_INC . 'class-cron.php';
		require_once WPBDP_INC . 'admin/settings/class-settings.php';

		require_once WPBDP_INC . 'helpers/functions/general.php';
		require_once WPBDP_INC . 'utils.php';

		require_once WPBDP_INC . 'helpers/listing_flagging.php';

		require_once WPBDP_INC . 'class-cpt-integration.php';
		require_once WPBDP_INC . 'class-listing-expiration.php';
		require_once WPBDP_INC . 'class-listing-email-notification.php';
		require_once WPBDP_INC . 'class-abandoned-payment-notification.php';

		require_once WPBDP_INC . 'compatibility/class-compat.php';
		require_once WPBDP_INC . 'class-rewrite.php';

		require_once WPBDP_INC . 'class-assets.php';
		require_once WPBDP_INC . 'class-meta.php';
		require_once WPBDP_INC . 'widgets/class-widgets.php';

		if ( wpbdp_is_request( 'frontend' ) ) {
			require_once WPBDP_INC . 'helpers/functions/templates-ui.php';
			require_once WPBDP_INC . 'template-sections.php';
			require_once WPBDP_INC . 'class-shortcodes.php';
			require_once WPBDP_INC . 'class-recaptcha.php';
			require_once WPBDP_INC . 'class-query-integration.php';
			require_once WPBDP_INC . 'class-dispatcher.php';
			require_once WPBDP_INC . 'class-wordpress-template-integration.php';
			require_once WPBDP_INC . 'helpers/class-seo.php';
		}

		require_once WPBDP_INC . 'themes.php';

		if ( wpbdp_is_request( 'admin' ) ) {
			require_once WPBDP_INC . 'admin/class-admin.php';
			require_once WPBDP_INC . 'admin/class-personal-data-privacy.php';
		}

		require_once WPBDP_INC . 'helpers/class-access-keys-sender.php';

		WPBDPStrpHooksController::load_hooks();
	}

	/**
	 * @since 5.2.1 Removed usage of create_function().
	 */
	private function hooks() {
		register_activation_hook( WPBDP_PLUGIN_FILE, array( $this, 'plugin_activation' ) );
		register_deactivation_hook( WPBDP_PLUGIN_FILE, array( $this, 'plugin_deactivation' ) );

		add_action( 'init', array( $this, 'init' ), 0 );
		self::translation_filters();
		add_filter( 'plugin_action_links_' . plugin_basename( WPBDP_PLUGIN_FILE ), array( $this, 'plugin_action_links' ) );

		// Clear cache of page IDs when a page is created, trashed, or saved.
		add_action( 'save_post_page', 'wpbdp_delete_page_ids_cache' );

		// AJAX actions.
		// TODO: Use Dispatcher AJAX support instead of hardcoding these actions here.
		add_action( 'wp_ajax_wpbdp-listing-submit-image-upload', array( &$this, 'ajax_listing_submit_image_upload' ) );
		add_action( 'wp_ajax_nopriv_wpbdp-listing-submit-image-upload', array( &$this, 'ajax_listing_submit_image_upload' ) );
		add_action( 'wp_ajax_wpbdp-listing-submit-image-delete', array( &$this, 'ajax_listing_submit_image_delete' ) );
		add_action( 'wp_ajax_nopriv_wpbdp-listing-submit-image-delete', array( &$this, 'ajax_listing_submit_image_delete' ) );
		add_action( 'wp_ajax_wpbdp-listing-media-image', array( &$this, 'ajax_listing_media_image' ) );

		add_action( 'plugins_loaded', array( $this, 'register_cache_groups' ) );
		add_action( 'switch_blog', array( $this, 'register_cache_groups' ) );
	}

	public function init() {

		$this->load_textdomain();

		$this->form_fields = WPBDP_FormFields::instance();
		$this->formfields  = $this->form_fields; // Backwards compat.

		$this->settings = new WPBDP__Settings();
		$this->settings->bootstrap();

		$this->cpt_integration = new WPBDP__CPT_Integration();

		$this->licensing = new WPBDP_Licensing();
		$this->modules   = new WPBDP__Modules();

		$this->themes = new WPBDP_Themes();

		$this->installer = new WPBDP_Installer( $this->_db_version );
		try {
			$this->installer->install();
		} catch ( Exception $e ) {
			$this->installer->show_installation_error( $e );
			return;
		}

		$this->fees = new WPBDP_Fees_API();

		if ( wpbdp_is_request( 'admin' ) ) {
			// Make sure WPBDP_Admin class file was loaded before instantiate. See #4346.
			if ( ! class_exists( 'WPBDP_Admin' ) ) {
				require_once WPBDP_INC . 'admin/class-admin.php';
			}
			if ( ! class_exists( 'WPBDP_Personal_Data_Privacy' ) ) {
				require_once WPBDP_INC . 'admin/class-personal-data-privacy.php';
			}

			$this->admin   = new WPBDP_Admin();
			$this->privacy = new WPBDP_Personal_Data_Privacy();
		}

		$manual_upgrade = get_option( 'wpbdp-manual-upgrade-pending', array() );
		if ( $manual_upgrade && $this->installer->setup_manual_upgrade() ) {
			add_shortcode( 'businessdirectory', array( $this, 'frontend_manual_upgrade_msg' ) );
			add_shortcode( 'business-directory', array( $this, 'frontend_manual_upgrade_msg' ) );

			// XXX: Temporary fix to disable features until a pending Manual
			// Upgrades have been performed.
			//
			// Ideally, these hooks would be registered later, making the following
			// lines unnecessary.
			remove_action( 'wp_footer', array( $this->themes, 'fee_specific_coloring' ), 999 );
			remove_action( 'admin_notices', array( &$this->licensing, 'admin_notices' ) );

			return;
		}

		$this->modules->load_i18n();
		$this->modules->init(); // Change to something we can fire in WPBDP__Modules to register modules.

		$this->payment_gateways = new WPBDP__Payment_Gateways();

		// Load before wpbdp_register_settings hook runs.
		require_once WPBDP_PATH . 'includes/compatibility/class-fa-compat.php';
		new WPBDP_FA_Compat();

		do_action( 'wpbdp_modules_loaded' );

		do_action_ref_array( 'wpbdp_register_settings', array( &$this->settings ) );
		do_action( 'wpbdp_register_fields', $this->form_fields );
		do_action( 'wpbdp_modules_init' );

		$this->listings = new WPBDP_Listings_API();
		$this->payments = new WPBDP_PaymentsAPI();

		$this->cpt_integration->register_hooks();

		$this->cron = new WPBDP__Cron();

		$this->setup_email_notifications();

		$this->assets  = new WPBDP__Assets();
		$this->widgets = new WPBDP__Widgets();

		// We need to ask for frontend requests first, because
		// wpbdp_is_request( 'admin' ) or is_admin() return true for ajax
		// requests made from the frontend.
		if ( wpbdp_is_request( 'frontend' ) ) {
			$this->query_integration    = new WPBDP__Query_Integration();
			$this->dispatcher           = new WPBDP__Dispatcher();
			$this->shortcodes           = new WPBDP__Shortcodes();
			$this->template_integration = new WPBDP__WordPress_Template_Integration();

			$this->meta      = new WPBDP__Meta();
			$this->recaptcha = new WPBDP_reCAPTCHA();
		}

		$this->compat  = new WPBDP_Compat();
		$this->rewrite = new WPBDP__Rewrite();

		do_action( 'wpbdp_loaded' );
	}

	/**
	 * @since 5.13
	 */
	public function translation_filters() {
		add_filter( 'gettext', array( &$this, 'use_custom_strings' ), 10, 3 );
		add_filter( 'gettext_with_context', array( &$this, 'use_custom_context_strings' ), 10, 4 );
		add_filter( 'ngettext', array( &$this, 'use_custom_n_strings' ), 10, 5 );
	}

	/**
	 * Remove filters when an infinite loop is possible.
	 *
	 * @since 5.13
	 */
	private function remove_translation_filters() {
		remove_filter( 'gettext', array( &$this, 'use_custom_strings' ), 10 );
		remove_filter( 'gettext_with_context', array( &$this, 'use_custom_context_strings' ), 10 );
	}

	/**
	 * Replace default naming in strings with the setting.
	 *
	 * @since 5.13
	 */
	public function use_custom_strings( $translation, $text, $domain ) {
		$domains  = array( 'business-directory-plugin' );
		$is_bd    = in_array( $domain, $domains ) || strpos( $domain, 'wpbdp' ) === 0;
		$is_admin = is_admin() && ! wp_doing_ajax();
		if ( ! $is_bd || $is_admin ) {
			return $translation;
		}

		$this->remove_translation_filters();
		$translation = WPBDP_App_Helper::replace_labels( $translation );
		$this->translation_filters();

		return $translation;
	}

	/**
	 * @since 5.13
	 */
	public function use_custom_context_strings( $translation, $text, $context, $domain ) {
		return $this->use_custom_strings( $translation, $text, $domain );
	}

	/**
	 * Translate _n() strings.
	 *
	 * @since 6.3.4
	 */
	public function use_custom_n_strings( $translation, $single, $plural, $number, $domain ) {
		$translation = $this->use_custom_strings( $translation, $single, $domain );
		return $this->use_custom_strings( $translation, $plural, $domain );
	}

	/**
	 * Is this a page we should be changing?
	 *
	 * @since 5.8.2
	 *
	 * @return bool
	 */
	public function is_bd_page() {
		return WPBDP_App_Helper::is_bd_page();
	}

	/**
	 * @since 5.8.2
	 */
	public function is_bd_post_page() {
		return WPBDP_App_Helper::is_bd_post_page();
	}

	/**
	 * Only activate BD plugins during BD-related AJAX requests
	 *
	 * @since 5.12.1
	 * @deprecated 5.13.2
	 *
	 * @param  array $plugins
	 *
	 * @return array $plugins
	 */
	public function run_ajax_compat_mode( $plugins ) {
		_deprecated_function( __METHOD__, '5.13.2' );
		return array_filter( $plugins, array( $this, 'keep_only_bd_plugins' ) );
	}

	/**
	 * Check if this is a BD plugin.
	 *
	 * @since 5.12.1
	 * @deprecated 5.13.2
	 *
	 * @param string $plugin
	 *
	 * @return bool
	 */
	private function keep_only_bd_plugins( $plugin ) {
		_deprecated_function( __METHOD__, '5.13.2' );
		return false !== strpos( $plugin, 'business-directory-' );
	}

	public function setup_email_notifications() {
		global $wpdb;

		$this->listing_expiration         = new WPBDP__Listing_Expiration();
		$this->listing_email_notification = new WPBDP__Listing_Email_Notification();

		if ( $this->settings->get_option( 'payment-abandonment' ) ) {
			$abandoned_payment_notification = new WPBDP__Abandoned_Payment_Notification( $this->settings, $wpdb );
			add_action( 'wpbdp_hourly_events', array( $abandoned_payment_notification, 'send_abandoned_payment_notifications' ) );
		}
	}

	public function register_cache_groups() {
		wp_cache_add_non_persistent_groups( array( 'wpbdp pages', 'wpbdp fees', 'wpbdp submit state', 'wpbdp' ) );
	}

	private function load_textdomain() {
		$languages_dir = trailingslashit( basename( (string) WPBDP_PATH ) ) . 'languages';
		load_plugin_textdomain( 'business-directory-plugin', false, $languages_dir );
	}

	public function plugin_activation() {
		require_once WPBDP_INC . 'admin/controllers/class-onboarding-wizard.php';

		if ( get_transient( WPBDP_Onboarding_Wizard::TRANSIENT_NAME ) !== 'no' ) {
			set_transient(
				WPBDP_Onboarding_Wizard::TRANSIENT_NAME,
				WPBDP_Onboarding_Wizard::TRANSIENT_VALUE,
				60
			);
		}

		add_action( 'shutdown', 'flush_rewrite_rules' );
		wpbdp_delete_page_ids_cache();
	}

	public function plugin_deactivation() {
		wp_clear_scheduled_hook( 'wpbdp_hourly_events' );
		wp_clear_scheduled_hook( 'wpbdp_daily_events' );
		wp_clear_scheduled_hook( 'wpbdp_site_tracking' );
	}

	/**
	 * Adds a settings link to the plugins page
	 */
	public function plugin_action_links( $links ) {
		$add_links = array();

		if ( ! WPBDP_Admin_Education::is_installed( 'premium' ) ) {
			$add_links[] = $this->get_plugin_upgrade_action_link();
		}

		$add_links['settings'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wpbdp_settings' ) ) . '">' . esc_html__( 'Settings', 'business-directory-plugin' ) . '</a>';

		return array_merge( $add_links, $links );
	}

	/**
	 * Get the link for the upgrade CTA on the plugins page.
	 *
	 * @since 6.4.18
	 *
	 * @return string
	 */
	private function get_plugin_upgrade_action_link() {
		WPBDP_Admin::setup_sales_api();
		$utm_medium = 'plugin-row';
		$cta_url    = WPBDP_Sales_API::get_best_sale_cta_link( 'plugin_page_cta_link', $utm_medium ) ?? wpbdp_admin_upgrade_link( $utm_medium );
		$cta_text   = WPBDP_Sales_API::get_best_sale_value( 'plugin_page_cta_text' ) ?? __( 'Upgrade to Premium', 'business-directory-plugin' );

		return '<a href="' . esc_url( $cta_url ) . '" target="_blank" rel="noopener" style="color:#1da867" class="wpbdp-upgrade-link">' .
			'<b>' . esc_html( $cta_text ) . '</b>' .
		'</a>';
	}

	public function is_plugin_page() {
		if ( wpbdp_current_view() ) {
			return true;
		}

		global $wp_query;

		if ( ! empty( $wp_query->wpbdp_our_query ) || ! empty( $wp_query->wpbdp_view ) ) {
			return true;
		}

		global $post;

		if ( $post && $this->is_supported_post_type( $post->post_type ) && $this->shortcodes ) {
			foreach ( array_keys( $this->shortcodes->get_shortcodes() ) as $shortcode ) {
				if ( apply_filters( 'wpbdp_has_shortcode', wpbdp_has_shortcode( $post->post_content, $shortcode ), $post, $shortcode ) ) {
					return true;
				}
			}
		}

		if ( $post && WPBDP_POST_TYPE === $post->post_type ) {
			return true;
		}

		// Load CSS in Elementor templates.
		$is_elementor = $post && $post->post_type === 'elementor_library';

		return $is_elementor;
	}

	public function get_post_type() {
		return WPBDP_POST_TYPE;
	}

	public function get_post_type_category() {
		return WPBDP_CATEGORY_TAX;
	}

	public function get_post_type_tags() {
		return WPBDP_TAGS_TAX;
	}

	public function get_supported_post_types() {
		return apply_filters( 'wpbdp_supported_post_types', array( 'page', 'post' ) );
	}

	public function is_supported_post_type( $post_type ) {
		return in_array( $post_type, $this->get_supported_post_types() );
	}

	/**
	 * @deprecated since 5.0. Remove when found, kept for backwards compat.
	 */
	public function is_debug_on() {
		_deprecated_function( __METHOD__, '5.0' );
		return false;
	}

	/**
	 * Handle AJAX image uploads from submit listing form.
	 *
	 * @since 6.4.23
	 */
	public function ajax_listing_submit_image_upload() {
		$res = new WPBDP_AJAX_Response();

		$listing_id = intval( $_REQUEST['listing_id'] ?? 0 );

		if ( ! $listing_id ) {
			return $res->send_error();
		}
		
		if ( ! check_ajax_referer( 'listing-' . $listing_id . '-image-upload', '_wpnonce', false ) ) {
			return $res->send_error( __( 'Security check failed. Please refresh the page and try again.', 'business-directory-plugin' ) );
		}
		
		$listing = WPBDP_Listing::get( $listing_id );
		if ( ! $listing ) {
			return $res->send_error( __( 'Invalid listing', 'business-directory-plugin' ) );
		}

		if ( ! $this->can_edit_listing_images( $listing_id ) ) {
			return $res->send_error( __( 'You do not have permission to upload images to this listing', 'business-directory-plugin' ) );
		}

		$content_range = wpbdp_get_server_value( 'HTTP_CONTENT_RANGE' );
		$size          = null;

		if ( $content_range ) {
			$content_range = preg_split( '/[^0-9]+/', $content_range );
			$size          = $content_range ? $content_range[3] : null;
		}

		$attachments = array();

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$files  = wpbdp_flatten_files_array( isset( $_FILES['images'] ) ? $_FILES['images'] : array() );
		$errors = array();

		$slots_available = 0;
		$plan            = $listing->get_fee_plan();
		if ( ! $plan ) {
			return $res->send_error( __( 'Please select a plan before uploading images to the listing', 'business-directory-plugin' ) );
		}

		$current_images = $listing->get_images( 'ids' );

		// The form may also hold picked images that are not saved yet, so use the higher count.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$images_count    = max( count( $current_images ), absint( $_POST['images_count'] ?? 0 ) );
		$slots_available = absint( $plan->fee_images ) - $images_count;
		if ( 0 >= $slots_available ) {
			return $res->send_error( __( 'Can not upload any more images for this listing.', 'business-directory-plugin' ) );
		} elseif ( $slots_available < count( $files ) ) {
			return $res->send_error(
				sprintf(
					_nx(
						'You\'re trying to upload %1$d images, but only have %2$d slot available. Please adjust your selection.',
						'You\'re trying to upload %1$d images, but only have %2$d slots available. Please adjust your selection.',
						$slots_available,
						'listing image upload',
						'business-directory-plugin'
					),
					count( $files ),
					$slots_available
				)
			);
		}

		foreach ( $files as $i => $file ) {
			$image_error   = '';
			$attachment_id = wpbdp_media_upload(
				$file,
				true,
				true,
				array(
					'image'      => true,
					'min-size'   => intval( wpbdp_get_option( 'image-min-filesize' ) ) * 1024,
					'max-size'   => intval( wpbdp_get_option( 'image-max-filesize' ) ) * 1024,
					'min-width'  => wpbdp_get_option( 'image-min-width' ),
					'min-height' => wpbdp_get_option( 'image-min-height' ),
				),
				$image_error
			); // TODO: handle errors.

			if ( $image_error ) {
				$errors[ $file['name'] ] = $image_error;
			} else {
				$attachments[] = $attachment_id;
			}
		}

		$html = '';
		foreach ( $attachments as $attachment_id ) {
			$html .= wpbdp_render(
				'submit-listing-images-single',
				array(
					'image_id'             => $attachment_id,
					'listing_id'           => $listing_id,
					'listing_submit_token' => $listing->get_submit_token(),
				),
				false
			);
		}

		$listing->set_images( $attachments, true );

		// Maybe set thumbnail if there aren't already images on this listing.
		if ( ! $current_images ) {
			$image_id = reset( $attachments );
			$listing->set_thumbnail_id( $image_id );
		}

		if ( $errors ) {
			$error_msg = '';

			foreach ( $errors as $fname => $error ) {
				$error_msg .= sprintf( '&#149; %s: %s', esc_html( $fname ), esc_html( $error ) ) . '<br />';
			}

			$res->add( 'uploadErrors', $error_msg );
		}

		$res->add( 'is_admin', wpbdp_user_is_admin() );
		$res->add( 'slots_available', $slots_available );
		$res->add( 'attachmentIds', $attachments );
		$res->add( 'html', $html );
		$res->send();
	}

	public function ajax_listing_submit_image_delete() {
		$res = new WPBDP_AJAX_Response();

		$image_id   = wpbdp_get_var(
			array(
				'param'    => 'image_id',
				'sanitize' => 'intval',
			),
			'request'
		);
		$listing_id = wpbdp_get_var(
			array(
				'param'    => 'listing_id',
				'sanitize' => 'intval',
			),
			'request'
		);
		$nonce      = wpbdp_get_var( array( 'param' => '_wpnonce' ), 'request' );

		if ( ! $image_id || ! $listing_id || ! wp_verify_nonce( $nonce, 'delete-listing-' . $listing_id . '-image-' . $image_id ) ) {
			$res->send_error();
		}

		$listing = wpbdp_get_listing( $listing_id );

		if ( ! $listing ) {
			$res->send_error();
		}

		if ( ! $this->can_edit_listing_images( $listing_id ) ) {
			$res->send_error();
		}

		if ( ! $this->can_delete_listing_image( $image_id, $listing_id ) ) {
			$res->send_error();
		}

		// Remove from images list.
		$listing->remove_image( $image_id );

		$res->add( 'imageId', $image_id );
		$res->send();
	}

	/**
	 * Whether the current request may add or remove images on a listing.
	 *
	 * @since 6.4.27
	 *
	 * @param int $listing_id Listing ID.
	 *
	 * @return bool
	 */
	private function can_edit_listing_images( $listing_id ) {
		if ( 'auto-draft' === get_post_status( $listing_id ) ) {
			return wpbdp_user_can_access_auto_draft( $listing_id );
		}

		return (bool) wpbdp_user_can( 'edit', $listing_id );
	}

	/**
	 * Whether the current request may permanently remove a listing image.
	 *
	 * Authenticated users need attachment-level delete rights or must have
	 * uploaded the image themselves (Subscribers lack `delete_posts`).
	 * Guests already proved listing access via submit token or access key.
	 *
	 * @since 6.4.28
	 *
	 * @param int $image_id   Attachment ID.
	 * @param int $listing_id Listing ID.
	 *
	 * @return bool
	 */
	private function can_delete_listing_image( $image_id, $listing_id ) {
		if ( ! WPBDP_Listing_Image::belongs_to_listing( $image_id, $listing_id ) ) {
			return false;
		}

		if ( ! is_user_logged_in() ) {
			return true;
		}

		return current_user_can( 'delete_post', $image_id ) || (int) get_post_field( 'post_author', $image_id ) === get_current_user_id();
	}

	public function ajax_listing_media_image() {
		$json_data  = array(
			'errorElement'   => '.media-area-and-conditions',
			'previewElement' => '#wpbdp-uploaded-images',
			'source'         => 'listing_images',
		);
		$listing_id = wpbdp_get_var(
			array(
				'param'    => 'listing_id',
				'sanitize' => 'intval',
			),
			'request'
		);

		if ( ! $listing_id ) {
			$json_data['errors'] = esc_html__( 'Could not find listing ID', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		$nonce = wpbdp_get_var( array( 'param' => '_wpnonce' ), 'request' );

		if ( ! wp_verify_nonce( $nonce, 'listing-' . $listing_id . '-image-from-media' ) ) {
			$json_data['errors'] = esc_html__( 'Could not verify the image upload request. If problem persists contact site admin.', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		if ( ! current_user_can( 'upload_files' ) || ! wpbdp_user_can( 'edit', $listing_id ) ) {
			$json_data['errors'] = esc_html__( 'You do not have permission to update this listing.', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		$image_ids = WPBDP_Listing_Image::normalize_image_ids(
			wpbdp_get_var(
				array(
					'param'   => 'image_ids',
					'default' => array(),
				),
				'request'
			)
		);

		if ( ! $image_ids ) {
			$json_data['errors'] = esc_html__( 'Could not find image ID', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		if ( ! $this->can_attach_listing_media_images( $image_ids, $listing_id ) ) {
			$json_data['errors'] = esc_html__( 'You do not have permission to use one or more of the selected images.', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		$limit_error = $this->get_media_images_limit_error( $image_ids, $listing_id );
		if ( $limit_error ) {
			$json_data['errors'] = esc_html( $limit_error );
			wp_send_json_error( $json_data );
		}

		WPBDP_Listing_Image::maybe_set_post_parent( $image_ids, $listing_id );
		WPBDP_Utils::cache_delete_group( 'wpbdp_listings' );

		$image_ids = $this->filter_attached_listing_images( $image_ids, $listing_id );
		if ( ! $image_ids ) {
			$json_data['errors'] = esc_html__( 'You do not have permission to use one or more of the selected images.', 'business-directory-plugin' );
			wp_send_json_error( $json_data );
		}

		$json_data['html'] = $this->render_listing_media_image_html( $image_ids, $listing_id );

		wp_send_json_success( $json_data );
	}

	/**
	 * Whether every selected Media Library image may be attached to a listing.
	 *
	 * @since 6.4.28
	 *
	 * @param int[] $image_ids  Attachment IDs.
	 * @param int   $listing_id Listing ID.
	 *
	 * @return bool
	 */
	private function can_attach_listing_media_images( $image_ids, $listing_id ) {
		foreach ( $image_ids as $image_id ) {
			if ( ! WPBDP_Listing_Image::can_attach_from_media_library( $image_id, $listing_id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the error for Media Library images that need more slots than the listing's plan has free.
	 *
	 * Images the listing already has don't use a new slot. Listings without a plan aren't limited.
	 *
	 * @since 6.4.31
	 *
	 * @param int[] $image_ids  Attachment IDs.
	 * @param int   $listing_id Listing ID.
	 *
	 * @return string Empty when the images fit.
	 */
	private function get_media_images_limit_error( $image_ids, $listing_id ) {
		$listing = wpbdp_get_listing( $listing_id );
		$plan    = $listing ? $listing->get_fee_plan() : false;
		if ( ! $plan ) {
			return '';
		}

		$current_images  = $this->get_all_listing_image_ids( $listing_id );
		$new_images      = count( array_diff( $image_ids, $current_images ) );
		$slots_available = absint( $plan->fee_images ) - count( $current_images );

		if ( ! $new_images || $new_images <= $slots_available ) {
			return '';
		}

		if ( 0 >= $slots_available ) {
			return __( 'Can not upload any more images for this listing.', 'business-directory-plugin' );
		}

		return sprintf(
			_nx(
				'You\'re trying to upload %1$d images, but only have %2$d slot available. Please adjust your selection.',
				'You\'re trying to upload %1$d images, but only have %2$d slots available. Please adjust your selection.',
				$slots_available,
				'listing image upload',
				'business-directory-plugin'
			),
			$new_images,
			$slots_available
		);
	}

	/**
	 * Get every image of a listing, without the 50 image cap of WPBDP_Listing::get_images().
	 *
	 * @since 6.4.31
	 *
	 * @param int $listing_id Listing ID.
	 *
	 * @return int[]
	 */
	private function get_all_listing_image_ids( $listing_id ) {
		$attached  = get_posts(
			array(
				'numberposts' => -1,
				'post_type'   => 'attachment',
				'post_parent' => $listing_id,
				'fields'      => 'ids',
			)
		);
		$in_meta   = get_post_meta( $listing_id, '_wpbdp[images]', true );
		$image_ids = array_filter( array_unique( array_map( 'absint', array_merge( (array) $in_meta, $attached ) ) ) );

		return array_values( array_filter( $image_ids, 'wp_attachment_is_image' ) );
	}

	/**
	 * Keep only images that are actually parented to the listing.
	 *
	 * @since 6.4.28
	 *
	 * @param int[] $image_ids  Attachment IDs.
	 * @param int   $listing_id Listing ID.
	 *
	 * @return int[]
	 */
	private function filter_attached_listing_images( $image_ids, $listing_id ) {
		$attached   = array();
		$listing_id = (int) $listing_id;

		foreach ( $image_ids as $image_id ) {
			if ( (int) wp_get_post_parent_id( $image_id ) === $listing_id ) {
				$attached[] = $image_id;
			}
		}

		return $attached;
	}

	/**
	 * Render listing image rows for a successful Media Library attach.
	 *
	 * @since 6.4.28
	 *
	 * @param int[] $image_ids  Attachment IDs.
	 * @param int   $listing_id Listing ID.
	 *
	 * @return string
	 */
	private function render_listing_media_image_html( $image_ids, $listing_id ) {
		$listing              = wpbdp_get_listing( $listing_id );
		$listing_submit_token = $listing ? $listing->get_submit_token() : '';
		$html                 = '';

		foreach ( $image_ids as $id ) {
			$html .= wpbdp_render(
				'submit-listing-images-single',
				array(
					'image_id'             => $id,
					'listing_id'           => $listing_id,
					'listing_submit_token' => $listing_submit_token,
				),
				false
			);
		}

		return $html;
	}

	public function frontend_manual_upgrade_msg() {
		wp_enqueue_style( 'wpbdp-base-css' );

		if ( wpbdp_user_is_admin() ) {
			return wpbdp_render_msg(
				str_replace(
					'<a>',
					'<a href="' . esc_url( admin_url( 'admin.php?page=wpbdp-upgrade-page' ) ) . '">',
					__( 'The directory features are disabled at this time because a <a>manual upgrade</a> is pending.', 'business-directory-plugin' )
				),
				'error'
			);
		}

		return wpbdp_render_msg(
			__( 'The directory is not available at this time. Please try again in a few minutes or contact the administrator if the problem persists.', 'business-directory-plugin' ),
			'error'
		);
	}

	public function get_db_version() {
		return $this->_db_version;
	}
}
