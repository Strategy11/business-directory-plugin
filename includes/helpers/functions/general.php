<?php
/**
 * @package WPBDP
 */

require_once WPBDP_INC . 'helpers/functions/logging.php';
require_once WPBDP_PATH . 'includes/class-listings-api.php';
require_once WPBDP_INC . 'helpers/functions/listings.php';
require_once WPBDP_PATH . 'includes/helpers/class-listing-display-helper.php';

function wpbdp_get_version() {
	return WPBDP_VERSION;
}

/**
 * Check pages that have the shortcode and are public.
 * This is used in the main query to ensure that the views for the main pages are loaded.
 * Allow shortcodes to be used in private pages.
 *
 * @since 5.14.3
 */
function _wpbdp_page_lookup_query( $page_id, $count = false ) {
	global $wpdb;

	static $shortcodes = array(
		'main'            => array( 'businessdirectory', 'business-directory', 'WPBUSDIRMANUI' ),
		'add-listing'     => array( 'businessdirectory-submitlisting', 'WPBUSDIRMANADDLISTING' ),
		'manage-listings' => array( 'businessdirectory-managelistings', 'WPBUSDIRMANMANAGELISTING' ),
		'view-listings'   => array( 'businessdirectory-viewlistings', 'businessdirectory-listings', 'WPBUSDIRMANMVIEWLISTINGS' ),
	);

	if ( ! array_key_exists( $page_id, $shortcodes ) ) {
		return false;
	}

	if ( $count ) {
		_deprecated_argument( __FUNCTION__, '5.16.1', '$count is no longer supported' );
		$query = 'SELECT COUNT(*)';
	} else {
		$query = 'SELECT ID';
	}

	$query .= " FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status in ( 'publish', 'private' ) AND ";
	$query .= $wpdb->prepare( 'post_content REGEXP %s', '\[' . implode( '\]|\[', $shortcodes[ $page_id ] ) );

	return $query;
}

function wpbdp_get_page_ids( $page_id = 'main' ) {
	static $request_cached = array();

	if ( isset( $request_cached[ $page_id ] ) ) {
		$page_ids = $request_cached[ $page_id ];
	} else {
		$page_ids                   = wpbdp_get_page_ids_with_query( $page_id );
		$request_cached[ $page_id ] = $page_ids;
	}

	return apply_filters( 'wpbdp_get_page_ids', $page_ids, $page_id );
}

function wpbdp_get_page_ids_with_query( $page_id ) {
	// Look up for pages.
	$q = _wpbdp_page_lookup_query( $page_id );

	if ( ! $q ) {
		return null;
	}

	$q .= ' ORDER BY ID DESC ';

	if ( ! wp_using_ext_object_cache() ) {
		$results = get_transient( 'wpbdp_page_ids_' . $page_id );
		if ( false !== $results ) {
			return $results;
		}
	}

	$results = WPBDP_Utils::check_cache(
		array(
			'cache_key' => 'wpbdp_page_ids' . $page_id,
			'group'     => 'wpbdp_pages',
			'query'     => $q,
			'type'      => 'get_col',
		)
	);

	if ( ! wp_using_ext_object_cache() ) {
		set_transient( 'wpbdp_page_ids_' . $page_id, $results );
	}

	return $results;
}

function wpbdp_get_page_id( $name = 'main' ) {
	$page_ids = wpbdp_get_page_ids( $name );

	if ( ! $page_ids ) {
		$page_id = false;
	} else {
		$page_id = $page_ids[0];
	}

	return apply_filters( 'wpbdp_get_page_id', $page_id, $name );
}

/**
 * @deprecated since 4.0. Use `wpbdp_url()` instead.
 * @see wpbdp_url()
 */
function wpbdp_get_page_link( $name = 'main', $arg0 = null ) {
	//_deprecated_function( __FUNCTION__, '4.0', 'wpbdp_url' );

	$page_id = wpbdp_get_page_id( $name );

	if ( $page_id ) {
		$link = _get_page_link( $page_id );
		$link = apply_filters( 'wpbdp__get_page_link', $link, $page_id, $name, $arg0 );
	} else {
		switch ( $name ) {
			case 'view':
			case 'viewlisting':
			case 'show-listing':
			case 'showlisting':
				$link = get_permalink( intval( $arg0 ) );
				break;
			case 'edit':
			case 'editlisting':
			case 'edit-listing':
			case 'delete':
			case 'deletelisting':
			case 'delete-listing':
				break;
			case 'viewlistings':
			case 'view-listings':
				$link = wpbdp_url( 'all_listings' );
				break;
			case 'add':
			case 'addlisting':
			case 'add-listing':
			case 'submit':
			case 'submitlisting':
			case 'submit-listing':
				$link = wpbdp_url( 'submit_listing' );
				break;
			case 'search':
				$link = wpbdp_url( 'search' );
				break;
			default:
				if ( ! wpbdp_get_page_id( 'main' ) ) {
					return '';
				}

				$link = wpbdp_get_page_link( 'main' );
				break;
		}
	}

	return apply_filters( 'wpbdp_get_page_link', $link, $name, $arg0 );
}

/* Admin API */

function wpbdp_admin() {
	return wpbdp()->admin;
}

function wpbdp_admin_notices() {
	global $wpbdp;
	return $wpbdp->admin->admin_notices();
}

/* Settings API */

function wpbdp_settings_api() {
	global $wpbdp;
	return $wpbdp->settings;
}

function wpbdp_get_option( $key, $default = false ) {
	$args_ = func_get_args();
	if ( empty( wpbdp()->settings ) ) {
		return $default;
	}
	return call_user_func_array( array( wpbdp()->settings, 'get_option' ), $args_ );
}

function wpbdp_set_option( $key, $value ) {
	$args_ = func_get_args();
	return call_user_func_array( array( wpbdp()->settings, 'set_option' ), $args_ );
}

/**
 * @since 5.0
 */
function wpbdp_delete_option( $key ) {
	$args_ = func_get_args();
	return call_user_func_array( array( wpbdp()->settings, 'delete_option' ), $args_ );
}

/**
 * @since 5.0
 */
function wpbdp_register_settings_group( $args ) {
	$args_ = func_get_args();
	return call_user_func_array( array( wpbdp()->settings, 'register_group' ), $args_ );
}

/**
 * @since 5.0
 */
function wpbdp_register_setting( $args ) {
	$args_ = func_get_args();
	return call_user_func_array( array( wpbdp()->settings, 'register_setting' ), $args_ );
}

/* Form Fields API */

function wpbdp_formfields_api() {
	global $wpbdp;
	return $wpbdp->form_fields;
}

function wpbdp_get_formfield( $id ) {
	if ( is_numeric( $id ) && is_string( $id ) ) {
		return wpbdp_get_formfield( intval( $id ) );
	}

	if ( is_string( $id ) ) {
		return wpbdp_formfields_api()->getFieldsByAssociation( $id, true );
	}

	return wpbdp_formfields_api()->get_field( $id );
}

/* Fees/Payment API */

/**
 * Check if payments are possible.
 * This first checks if there are available enabled premium fees, then checks if there are enabled gateways.
 *
 * @return bool
 */
function wpbdp_payments_possible() {
	if ( ! WPBDP_Fees_API::has_paid_plans() ) {
		return false;
	}
	return wpbdp()->payment_gateways->can_pay();
}

function wpbdp_fees_api() {
	return wpbdp()->fees;
}

function wpbdp_payments_api() {
	return wpbdp()->payments;
}

/* Listings API */

function wpbdp_listings_api() {
	return wpbdp()->listings;
}

/* Misc. */

function wpbdp_get_parent_categories( $catid ) {
	$category = get_term( intval( $catid ), WPBDP_CATEGORY_TAX );

	if ( $category->parent ) {
		return array_merge( array( $category ), wpbdp_get_parent_categories( $category->parent ) );
	}

	return array( $category );
}

function wpbdp_get_parent_catids( $catid ) {
	$parent_categories = wpbdp_get_parent_categories( $catid );
	array_walk(
		$parent_categories,
		function ( &$x ) {
			$x = intval( $x->term_id );
		}
	);

	return $parent_categories;
}

/**
 * Checks if permalinks are enabled.
 *
 * @since 2.1
 *
 * @return bool
 */
function wpbdp_rewrite_on() {
	global $wp_rewrite;
	return $wp_rewrite->permalink_structure ? true : false;
}

/**
 * Checks if a given user can perform some action to a listing.
 *
 * @since 2.1
 *
 * @param string       $action the action to be checked. available actions are 'view', 'edit', 'delete' and 'upgrade-to-sticky'
 * @param (int|object) $listing_id the listing ID. if null, the current post ID will be used
 * @param int          $user_id the user ID. if null, the current user will be used
 *
 * @return bool
 */
function wpbdp_user_can( $action, $listing_id = null, $user_id = null ) {
	$listing_id = $listing_id ? ( is_object( $listing_id ) ? $listing_id->ID : intval( $listing_id ) ) : get_the_ID();
	$user_id    = $user_id ? $user_id : wp_get_current_user()->ID;
	$post       = get_post( $listing_id );

	if ( ! $post ) {
		return false;
	}

	if ( $post->post_type != WPBDP_POST_TYPE ) {
		return false;
	}

	if ( isset( $_GET['preview'] ) && ( $action != 'view' ) ) {
		return false;
	}

	$res = false;

	switch ( $action ) {
		case 'view':
			if ( isset( $_GET['preview'] ) ) {
				$res = user_can( $user_id, 'edit_others_posts' ) || ( $post->post_author && $post->post_author == $user_id );
			} else {
				$res = true;
			}
			break;
		case 'flagging':
			if ( 'publish' !== $post->post_status ) {
				$res = false;
			} elseif ( wpbdp_get_option( 'listing-flagging-register-users' ) ) {
				$res = is_user_logged_in() && false === WPBDP__Listing_Flagging::user_has_flagged( $listing_id, get_current_user_id() );
			} else {
				$res = true;
			}

			break;
		case 'edit':
		case 'delete':
			$res = user_can( $user_id, 'edit_others_posts' );
			$res = $res || ( $user_id && $post->post_author && $post->post_author == $user_id );
			$res = $res || ( ! $user_id && wpbdp_request_has_valid_access_key( $listing_id ) );
			break;
		default:
			break;
	}

	$res = apply_filters( 'wpbdp_user_can', $res, $action, $listing_id, $user_id );
	$res = apply_filters( 'wpbdp_user_can_' . $action, $res, $listing_id, $user_id );

	return $res;
}

/**
 * Whether the current request includes a valid listing access-key hash.
 *
 * @since 6.4.27
 *
 * @param int $listing_id Listing ID.
 *
 * @return bool
 */
function wpbdp_request_has_valid_access_key( $listing_id ) {
	if ( ! wpbdp_get_option( 'enable-key-access' ) ) {
		return false;
	}

	$key_hash = wpbdp_get_var( array( 'param' => 'access_key_hash' ), 'request' );
	if ( ! $key_hash ) {
		return false;
	}

	$listing = wpbdp_get_listing( $listing_id );
	return $listing && $listing->validate_access_key_hash( $key_hash );
}

/**
 * Whether guests may see listing edit/delete links that lead to access-key login.
 *
 * @since 6.4.27
 *
 * @return bool
 */
function wpbdp_guest_can_use_access_key() {
	return ! is_user_logged_in() && (bool) wpbdp_get_option( 'enable-key-access' );
}

/**
 * Whether the current request includes a valid auto-draft submit token.
 *
 * @since 6.4.27
 *
 * @param int $listing_id Listing ID.
 *
 * @return bool
 */
function wpbdp_request_has_valid_submit_token( $listing_id ) {
	$listing_id = absint( $listing_id );
	if ( ! $listing_id ) {
		return false;
	}

	$post = get_post( $listing_id );
	if ( ! $post || WPBDP_POST_TYPE !== $post->post_type || 'auto-draft' !== $post->post_status ) {
		return false;
	}

	$token = wpbdp_get_var( array( 'param' => 'listing_submit_token' ), 'request' );
	if ( ! is_string( $token ) || '' === $token ) {
		return false;
	}

	$listing = wpbdp_get_listing( $listing_id );
	return $listing && $listing->validate_submit_token( $token );
}

/**
 * Whether the current user may continue an auto-draft listing.
 *
 * Logged-in owners and admins pass via edit capability. Guests need the submit token.
 *
 * @since 6.4.27
 *
 * @param int $listing_id Listing ID.
 *
 * @return bool
 */
function wpbdp_user_can_access_auto_draft( $listing_id ) {
	$listing_id = absint( $listing_id );
	if ( ! $listing_id ) {
		return false;
	}

	$post = get_post( $listing_id );
	if ( ! $post || WPBDP_POST_TYPE !== $post->post_type || 'auto-draft' !== $post->post_status ) {
		return false;
	}

	if ( wpbdp_user_can( 'edit', $listing_id ) ) {
		return true;
	}

	return wpbdp_request_has_valid_submit_token( $listing_id );
}

function wpbdp_get_post_by_slug( $slug, $post_type = null ) {
	$post_type = $post_type ? $post_type : WPBDP_POST_TYPE;

	$posts = get_posts(
		array(
			'name'             => $slug,
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'suppress_filters' => false,
		)
	);

	if ( $posts ) {
		return $posts[0];
	} else {
		return 0;
	}
}

function wpbdp_get_current_sort_option() {
	$sort = trim( wpbdp_get_var( array( 'param' => 'wpbdp_sort' ) ) );
	if ( $sort ) {
		$order = substr( $sort, 0, 1 ) == '-' ? 'DESC' : 'ASC';
		$sort  = ltrim( $sort, '-' );

		$obj         = new stdClass();
		$obj->option = $sort;
		$obj->order  = $order;

		return $obj;
	}

	return null;
}

/**
 * Maybe resize image.
 *
 * @since 2.1.6
 * @since 5.14.3 The second parameter is added.
 *
 * @param int   $id   The media attachment id.
 * @param array $args Optional. Accepts an array of width and height in pixels and crop as a boolean.
 */
function _wpbdp_resize_image_if_needed( $id, $args = array() ) {

	/**
	 * Add filter to allow user to skin image resizing.
	 *
	 * @since 5.14.3
	 *
	 * @param bool  $resize Whether to resize the image or not.
	 * @param int   $id     The media attachment id.
	 * @param array $args   Optional. An array of width and height in pixels and crop as a boolean.
	 */
	$resize_image = apply_filters( 'wpbdp_resize_image_if_needed', true, $id, $args );
	if ( ! $resize_image ) {
		return;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';

	// Check if image should be resized.
	$should_resized = _wpbdp_should_image_be_resized( $id, $args );
	if ( ! $should_resized ) {
		return;
	}

	$filename = get_attached_file( $id, true );
	if ( ! $filename ) {
		return;
	}

	$attach_data = wp_generate_attachment_metadata( $id, $filename );
	$updated     = wp_update_attachment_metadata( $id, $attach_data );
	if ( ! $updated ) {
		wpbdp_log( sprintf( 'Resize Error "%s" [ID: %d] Unable to update attachment metadata.', $filename, $id ) );
	} else {
		wpbdp_log( sprintf( 'Resized image "%s" [ID: %d] to match updated size constraints.', $filename, $id ) );
	}
}

/**
 * Check if we should resize the image.
 * This checks against the image dimensions and the database image settings.
 * If the dimensions are the same or smaller than what is saved, we skip the resize.
 *
 * @since 5.14.3
 *
 * @param int   $id   The media attachment id.
 * @param array $args Optional. Accepts an array of width and height in pixels and crop as a boolean.
 *
 * @return bool
 */
function _wpbdp_should_image_be_resized( $id, $args = array() ) {

	$metadata = wp_get_attachment_metadata( $id );

	if ( ! $metadata ) {
		return false;
	}

	$def_width = absint( isset( $args['width'] ) ? $args['width'] : wpbdp_get_option( 'thumbnail-width' ) );
	$width     = absint( $metadata['width'] );

	if ( ! $width || $width <= $def_width ) {
		return false;
	}

	$def_height = absint( isset( $args['height'] ) ? $args['height'] : wpbdp_get_option( 'thumbnail-height' ) );
	$height     = absint( $metadata['height'] );

	if ( ! $height || $height <= $def_height ) {
		return false;
	}

	$thumb_info = isset( $metadata['sizes']['wpbdp-thumb'] ) ? $metadata['sizes']['wpbdp-thumb'] : false;

	if ( ! $thumb_info ) {
		return true;
	}

	$thumb_width  = absint( $thumb_info['width'] );
	$thumb_height = absint( $thumb_info['height'] );

	// 10px of tolerance.
	if ( abs( $thumb_width - $def_width ) < 10 ) {
		return false;
	}

	$crop = isset( $args['crop'] ) ? $args['crop'] : wpbdp_get_option( 'thumbnail-crop' );

	if ( $crop && abs( $thumb_height - $def_height ) < 10 ) {
		return false;
	}

	return true;
}

/**
 * @since 3.6.10
 */
function wpbdp_currency_format( $amount, $args = array() ) {
	return WPBDP_Currency_Helper::currency_format( $amount, $args );
}

/**
 * @since 5.1.9
 */
function wpbdp_date_full_format( $timestamp ) {
	return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/**
 * @since 5.1.9
 */
function wpbdp_date( $timestamp ) {
	return date_i18n( get_option( 'date_format' ), $timestamp );
}


/**
 * @since 3.5.3
 */
function wpbdp_get_post_by_id_or_slug( $id_or_slug = false, $try_first = 'id', $result = 'post', $allow_empty = true ) {
	if ( 'slug' === $try_first ) {
		$strategies = array( 'post_name', 'ID' );
	} else {
		$strategies = is_numeric( $id_or_slug ) ? array( 'ID', 'post_name' ) : array( 'post_name' );
	}

	global $wpdb;
	$listing_id = 0;

	foreach ( $strategies as $s ) {
		$q = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE $s = %s AND post_type = %s", $id_or_slug, WPBDP_POST_TYPE );

		$listing_id = WPBDP_Utils::check_cache(
			array(
				'cache_key' => 'get_id_' . $id_or_slug,
				'group'     => 'wpbdp_listings',
				'query'     => $q,
				'type'      => 'get_var',
			),
			$allow_empty
		);
		$listing_id = intval( $listing_id );

		if ( $listing_id ) {
			break;
		}
	}

	if ( ! $listing_id ) {
		return null;
	}

	if ( 'id' == $result ) {
		return $listing_id;
	}

	return get_post( $listing_id );
}

/**
 * @since 3.5.8
 */
function wpbdp_push_query( &$q ) {
	global $wpbdp;

	$wpbdp->_query_stack[] = $q;
}

/**
 * @since 3.5.8
 */
function wpbdp_pop_query() {
	global $wpbdp;
	return array_pop( $wpbdp->_query_stack );
}

/**
 * @since 6.4
 */
function wpbdp_array_filter( $value ) {
	return array_filter(
		$value,
		function ( $item ) {
			return strlen( $item ) > 0;
		}
	);
}

/**
 * @since 3.5.8
 */
function wpbdp_current_query() {
	global $wpbdp;

	$len = count( $wpbdp->_query_stack );

	if ( $len == 0 ) {
		return null;
	}

	return $wpbdp->_query_stack[ $len - 1 ];
}

/**
 * @since 3.6.10
 */
function wpbdp_experimental( $feature ) {
	static $file_overrides = false;
	global $wpbdp_development;

	if ( file_exists( WPBDP_PATH . 'experimental' ) ) {
		$file_overrides = explode( ',', trim( file_get_contents( WPBDP_PATH . 'experimental' ) ) );
	}

	$res = false;
	if ( isset( $wpbdp_development ) ) {
		$res = $wpbdp_development->option_get( $feature );
	}

	if ( $file_overrides && in_array( $feature, $file_overrides, true ) ) {
		$res = true;
	}

	return $res;
}

/**
 * @since 4.0
 */
function wpbdp_current_view_output() {
	global $wpbdp;
	return $wpbdp->dispatcher->current_view_output();
}

/**
 * @since 4.0
 */
function wpbdp_url( $pathorview = '/', $args = array() ) {
	if ( $pathorview === 'admin' ) {
		// If this is an admin page, bail early to avoid extra database calls.
		$url = add_query_arg( $args, admin_url( 'admin.php' ) );
		return apply_filters( 'wpbdp_url', $url, $pathorview, $args );
	}

	$base_id  = wpbdp_get_page_id( 'main' );
	$base_url = _get_page_link( $base_id );
	$base_url = apply_filters( 'wpbdp_url_base_url', $base_url, $base_id, $pathorview, $args );
	$url      = '';

	switch ( $pathorview ) {
		case 'submit_listing':
		case 'all_listings':
		case 'view_listings':
		case 'manage_listings':
		case 'search':
		case 'login':
		case 'request_access_keys':
			$url = add_query_arg( 'wpbdp_view', $pathorview, $base_url );
			break;
		case 'flag_listing':
		case 'delete_listing':
		case 'edit_listing':
		case 'listing_contact':
			$url = add_query_arg(
				array(
					'wpbdp_view' => $pathorview,
					'listing_id' => $args,
				),
				$base_url
			);
			break;
		case 'renew_listing':
			$url = add_query_arg(
				array(
					'wpbdp_view' => $pathorview,
					'renewal_id' => $args,
				),
				$base_url
			);
			break;
		case 'main':
		case '/':
			$url = $base_url;
			break;
		case 'checkout':
			$url = $base_url;
			$url = add_query_arg(
				array(
					'wpbdp_view' => 'checkout',
					'payment'    => $args,
				),
				$base_url
			);
			break;
		default:
			if ( wpbdp_starts_with( $pathorview, '/' ) ) {
				$url = rtrim( wpbdp_url( '/' ), '/' ) . '/' . substr( $pathorview, 1 );
			}

			break;
	}

	$url = apply_filters( 'wpbdp_url', $url, $pathorview, $args );
	return $url;
}

/**
 * Generates Ajax URL and allows plugins to alter it through a filter.
 *
 * @since 5.0.3
 */
function wpbdp_ajax_url() {
	return apply_filters( 'wpbdp_ajax_url', admin_url( 'admin-ajax.php' ) );
}

/**
 * TODO: update before themes-release
 * TODO: Sometimes this functions is called from
 *       WPBDP_WPML_Compat->language_switcher even though no category
 *       is available thorugh get_queried_object(), triggering a
 *       "Trying to get property of non-object" notice.
 *
 *       The is_object() if-statement that is commented out below can prevent
 *       the notice, but the real issue is the fact that the plugin thinks
 *       we are showing a category while the main query has no queried object.
 *
 *       If the rewrite rule for a cateagry matches, but we can't retrieve
 *       a term from the database, we should mark the query as not-found
 *       from the beginning.
 */
function wpbdp_current_category_id() {
	global $wp_query;

	if ( empty( $wp_query->wpbdp_is_category ) ) {
		return false;
	}

	/** @var WP_Query $wp_query */
	$term = $wp_query->get_queried_object();

	return $term->term_id;
}

/**
 * @since 4.1.12
 */
function _wpbdp_current_category_id() {
	$term = _wpbpd_current_category();

	if ( ! $term ) {
		return null;
	}

	return $term->term_id;
}

/**
 * @since 4.1.12
 */
function _wpbpd_current_category() {
	global $wp_query;

	if ( $wp_query->wpbdp_is_category ) {
		/** @var WP_Query $wp_query */
		$term = $wp_query->get_queried_object();
	} else {
		$term = null;
	}

	if ( ! $term ) {
		$category_id = get_query_var( '_' . wpbdp_get_option( 'permalinks-category-slug' ) );

		if ( $category_id ) {
			$term = get_term_by( 'slug', $category_id, WPBDP_CATEGORY_TAX );
		}
	}

	if ( ! $term ) {
		$category_id = get_query_var( 'category_id' );

		if ( $category_id ) {
			$term = get_term_by( 'id', $category_id, WPBDP_CATEGORY_TAX );
		}
	}

	return $term;
}

function wpbdp_current_tag_id() {
	global $wp_query;

	if ( empty( $wp_query->wpbdp_is_tag ) ) {
		return false;
	}

	/** @var WP_Query $wp_query */
	$term = $wp_query->get_queried_object();
	return $term->term_id;
}

function wpbdp_current_action() {
	return wpbdp_current_view();
}

// TODO: how to implement now with CPT? (themes-release)

function wpbdp_current_listing_id() {
	return 0;
}

/**
 * @since 4.0
 */
function wpbdp_current_view() {
	global $wpbdp;

	if ( ! isset( $wpbdp->dispatcher ) || ! is_object( $wpbdp->dispatcher ) ) {
		return '';
	}

	return $wpbdp->dispatcher->current_view();
}

/**
 * @since 4.0
 */
function wpbdp_load_view( $view, $arg0 = null ) {
	global $wpbdp;
	return $wpbdp->dispatcher->load_view( $view, $arg0 );
}

function wpbdp_get_payment( $id ) {
	return WPBDP_Payment::objects()->get( $id );
}

/**
 * @since 5.0
 */
function wpbdp_get_fee_plans( $args = array() ) {
	global $wpdb;
	$payments_on = wpbdp_payments_possible();
	$defaults    = array(
		'include_free'    => ! $payments_on,
		'enabled'         => 1,
		'tag'             => '',
		'orderby'         => 'label',
		'order'           => 'ASC',
		'categories'      => array(),
		'include_private' => false,
		'admin_view'      => false,
	);

	$order = wpbdp_get_option( 'fee-order' );
	if ( $order ) {
		$defaults['orderby'] = 'custom' == $order['method'] ? 'weight' : $order['method'];
		$defaults['order']   = 'custom' == $order['method'] ? 'DESC' : $order['order'];
	}

	$args = wp_parse_args( $args, $defaults );
	$args = apply_filters( 'wpbdp_get_fee_plans_args', $args );
	// Add payments status in arguments to refresh the cache based on payment status.
	$args['payments_on'] = $payments_on;

	$where = '1=1';
	if ( 'all' !== $args['enabled'] ) {
		$where .= $wpdb->prepare( ' AND p.enabled = %d ', (bool) $args['enabled'] );
	}

	if ( ! $args['admin_view'] && ! $payments_on ) {
		$where .= $wpdb->prepare( ' AND p.amount = %d ', 0 );
	}

	if ( $args['tag'] ) {
		$where .= $wpdb->prepare( ' AND p.tag = %s', $args['tag'] );
	}

	$categories = $args['categories'];
	if ( ! empty( $categories ) ) {
		if ( ! is_array( $categories ) ) {
			$categories = array( $categories );
		}

		$categories = array_map( 'absint', $categories );
	}

	$order   = strtoupper( $args['order'] );
	$orderby = $args['orderby'];
	$query   = "SELECT p.id FROM {$wpdb->prefix}wpbdp_plans p WHERE {$where} ORDER BY {$orderby} {$order}";

	$plan_ids = WPBDP_Utils::check_cache(
		array(
			'cache_key' => json_encode( $args ),
			'group'     => 'wpbdp_plans',
			'query'     => $query,
			'type'      => 'get_col',
		)
	);

	$plan_ids = apply_filters( 'wpbdp_pre_get_fee_plans', $plan_ids );

	$plans = array();
	foreach ( $plan_ids as $plan_id ) {
		if ( $plan = wpbdp_get_fee_plan( $plan_id ) ) {
			if ( $categories && ! $plan->supports_category_selection( $categories ) ) {
				continue;
			}
			if ( ! $args['include_private'] && ! empty( $plan->extra_data['private'] ) && ! wpbdp_user_is_admin() ) {
				continue;
			}
			$plans[] = $plan;
		}
	}

	$plans = apply_filters( 'wpbdp_get_fee_plans', $plans );

	return $plans;
}

/**
 * @since 5.0
 */
function wpbdp_get_fee_plan( $plan_id ) {
	global $wpdb;

	if ( 0 === $plan_id || 'free' === $plan_id ) {
		$plan_id = absint( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wpbdp_plans WHERE tag = %s", 'free' ) ) );
	}

	$plan_id = absint( $plan_id );

	return WPBDP__Fee_Plan::get_instance( $plan_id );
}

/**
 * @since 4.1.8
 */
function wpbdp_is_taxonomy() {
	$current_view = wpbdp_current_view();
	$is_taxonomy  = in_array( $current_view, array( 'show_category', 'show_tag' ), true );

	return apply_filters( 'wpbdp_is_taxonomy', $is_taxonomy, $current_view );
}

/**
 * @since 5.5.2
 */
function wpbdp_get_taxonomy_link( $taxonomy, $link = '' ) {
	$taxonomy_type = '';

	switch ( $taxonomy->taxonomy ) {
		case WPBDP_CATEGORY_TAX:
			$taxonomy_type = 'category';
			break;
		case WPBDP_TAGS_TAX:
			$taxonomy_type = 'tags';
			break;
	}

	if ( ! $taxonomy_type ) {
		return $link;
	}

	if ( ! wpbdp_rewrite_on() ) {
		if ( wpbdp_get_option( 'disable-cpt' ) ) {
			return wpbdp_url( '/' ) . '&_' . wpbdp_get_option( 'permalinks-' . $taxonomy_type . '-slug' ) . '=' . $taxonomy->slug;
		}

		return $link ? $link : get_category_link( $taxonomy->term_id );
	}

	return wpbdp_url( sprintf( '/%s/%s/', wpbdp_get_option( 'permalinks-' . $taxonomy_type . '-slug' ), $taxonomy->slug ) );
}

/**
 * Use this when the template should not be overridden, or it has already
 * gone through the override check.
 */
function wpbdp_render_page( $template, $vars = array(), $echo_output = false ) {
	if ( empty( $template ) ) {
		return '';
	}

	if ( $vars ) {
		extract( $vars );
	}

	ob_start();
	include $template;
	$html = ob_get_contents();
	ob_end_clean();

	WPBDP_App_Helper::add_theme_button_class( $html );

	if ( $echo_output ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $html;
	}

	return $html;
}

/**
 * Also used to get taxonomy template when WPBDP is not using CPT.
 *
 * @uses WPBDP_Themes::locate_template()
 *
 * @used-by wpbdp_render()
 */
function wpbdp_locate_template( $template, $allow_override = true ) {
	$template_file = '';

	if ( ! is_array( $template ) ) {
		$template = array( $template );
	}

	if ( ! $allow_override ) {
		// Only get the core file if it hasn't already been checked.
		foreach ( $template as $t ) {
			$template_path = WPBDP_TEMPLATES_PATH . '/' . $t . '.tpl.php';

			if ( file_exists( $template_path ) ) {
				$template_file = $template_path;
				break;
			}
		}
		return $template_file;
	}

	global $wpbdp;

	$search_for    = array();
	$template_file = '';

	foreach ( $template as $t ) {
		$template_file = $wpbdp->themes->locate_template( $t );
		if ( $template_file ) {
			break;
		}

		// These file checks could be a little risky and get unintended results.
		if ( wpbdp_get_option( 'disable-cpt' ) ) {
			$search_for[] = $t . '.tpl.php';
			$search_for[] = $t . '.php';
			$search_for[] = 'single/' . $t . '.tpl.php';
			$search_for[] = 'single/' . $t . '.php';
		}
	}

	// Check for the template in the WP theme when CPT is disabled.
	if ( empty( $template_file ) ) {
		$template_file = locate_template( $search_for );
		if ( $template_file ) {
			$expected = 'business-directory/' . str_replace( ' ', '-', $template[0] ) . '.tpl.php';
			_deprecated_argument(
				__FUNCTION__,
				'6.4',
				'This template will not be used in a future release: ' . $template_file .
				'. Please use the template file ' . $expected . ' instead.'
			);
		}
	}

	return $template_file;
}

/**
 * @uses wpbdp_render_page()
 */
function wpbdp_render( $template, $vars = array(), $allow_override = true ) {
	$vars          = wp_parse_args(
		$vars,
		array(
			'__page__' => array(
				'class'          => array(),
				'content_class'  => array(),
				'before_content' => '',
			),
		)
	);
	$template_name = is_array( $template ) ? $template[0] : $template;
	$vars          = apply_filters( 'wpbdp_template_vars', $vars, $template_name );

	$content = wpbdp_render_page( wpbdp_locate_template( $template, $allow_override ), $vars, false );
	$content = apply_filters( "wpbdp_render_{$template_name}", $content );

	WPBDP_App_Helper::add_theme_button_class( $content );

	if ( isset( $vars['echo'] ) ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $content;
	}
	return $content;
}

function wpbdp_render_msg( $msg, $type = 'status', $echo = false ) {
	$classes = array( 'wpbdp-msg', $type );
	if ( is_admin() ) {
		$classes[] = 'wpbdp-notice notice';
		$classes[] = 'notice-' . $type;
	}
	$msg = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">' . wp_kses_post( $msg ) . '</div>';
	if ( $echo ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $msg;
	}

	return $msg;
}

function _wpbdp_template_mode( $template ) {
	global $wpbdp;

	$has_override = $wpbdp->themes->template_has_override( 'businessdirectory-' . $template ) || $wpbdp->themes->template_has_override( 'wpbusdirman-' . $template );
	if ( $has_override ) {
		return 'template';
	}
	return 'page';
}


/**
 * Queries a single listing, limited to the listings the current user may see on the front end.
 *
 * Users without backend access only get published listings. Other users rely on
 * WP_Query's own status and capability checks for single posts.
 *
 * @since 6.4.31
 *
 * @param int $listing_id Listing ID.
 *
 * @return WP_Query
 */
function wpbdp_query_viewable_listing( $listing_id ) {
	$args = array(
		'post_type' => WPBDP_POST_TYPE,
		'p'         => $listing_id,
	);
	if ( ! wpbdp_user_can_access_backend() ) {
		$args['post_status'] = 'publish';
	}

	return new WP_Query( $args );
}

/**
 * Displays a single listing view taking into account all of the theme overrides.
 *
 * @param mixed  $listing_id listing object or listing id to display.
 * @param string $view 'single' for single view or 'excerpt' for summary view.
 *
 * @return string HTML output.
 */
function wpbdp_render_listing( $listing_id = null, $view = 'single', $echo = false ) {
	$listing_id = $listing_id ? ( is_object( $listing_id ) ? $listing_id->ID : absint( $listing_id ) ) : get_the_ID();

	$q = wpbdp_query_viewable_listing( $listing_id );
	if ( ! $q->have_posts() ) {
		return '';
	}

	$q->the_post();

	if ( 'excerpt' === $view ) {
		$html = WPBDP_Listing_Display_Helper::excerpt();
	} elseif ( post_password_required() ) {
		$html = get_the_password_form();
	} else {
		$html = WPBDP_Listing_Display_Helper::single();
	}

	if ( $echo ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $html;
	}

	wp_reset_postdata();

	return $html;
}

function wpbdp_latest_listings( $n = 10, $before = '<ul>', $after = '</ul>', $before_item = '<li>', $after_item = '</li>' ) {
	$n = max( intval( $n ), 0 );

	$posts = get_posts(
		array(
			'post_type'        => WPBDP_POST_TYPE,
			'post_status'      => 'publish',
			'numberposts'      => $n,
			'orderby'          => 'date',
			'suppress_filters' => false,
		)
	);

	$html = '';

	$html .= $before;

	foreach ( $posts as $post ) {
		$html .= $before_item;
		$html .= sprintf( '<a href="%s">%s</a>', get_permalink( $post->ID ), get_the_title( $post->ID ) );
		$html .= $after_item;
	}

	$html .= $after;

	return $html;
}

/**
 * @since 4.0
 */
function wpbdp_the_listing_actions() {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo wpbdp_listing_actions();
}

/**
 * @since 4.0
 */
function wpbdp_listing_actions() {
	return wpbdp_render(
		'parts/listing-buttons',
		array(
			'listing_id' => get_the_ID(),
			'view'       => 'excerpt',
		),
		false
	);
}

function wpbdp_sortbar_get_field_options() {
	$options = array();

	foreach ( wpbdp_get_form_fields() as $field ) {
		$is_sortable = in_array( $field->get_field_type_id(), array( 'image', 'social-network', 'multiselect', 'checkbox', 'url' ) );
		if ( $is_sortable || in_array( $field->get_association(), array( 'category', 'tags', 'regions' ) ) ) {
			continue;
		}

		$options[ $field->get_id() ] = apply_filters( 'wpbdp_render_field_label', $field->get_label(), $field );
	}

	$options = apply_filters( 'wpbdp_sortbar_get_field_options', $options );

	$options['user_login']      = _x( 'User', 'admin settings', 'business-directory-plugin' );
	$options['user_registered'] = _x( 'User registration date', 'admin settings', 'business-directory-plugin' );
	$options['date']            = _x( 'Date posted', 'admin settings', 'business-directory-plugin' );
	$options['modified']        = _x( 'Date last modified', 'admin settings', 'business-directory-plugin' );

	return $options;
}

/**
 * Returns the admin edit link for the listing.
 *
 * @since 5.1.3
 *
 * @param int $listing_id the listing ID
 *
 * @return string The admin edit link for the listing (if available).
 */
function wpbdp_get_edit_post_link( $listing_id ) {
	if ( ! $post = get_post( $listing_id ) ) {
		return '';
	}

	$post_type_object = get_post_type_object( $post->post_type );
	if ( ! $post_type_object ) {
		return '';
	}

	if ( $post_type_object->_edit_link ) {
		$link = admin_url( sprintf( $post_type_object->_edit_link . '&action=edit', $post->ID ) );
	} else {
		$link = '';
	}

	return $link;
}

/**
 * @since 5.1.6
 */
function wpbdp_get_client_ip_address() {
	$ip = '0.0.0.0';

	$check_vars = array( 'REMOTE_ADDR', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR' );

	foreach ( $check_vars as $varname ) {
		$value = wpbdp_get_server_value( $varname );
		if ( $value ) {
			return $value;
		}
	}

	return $ip;
}

/**
 * @since 5.2.1
 */
function wpbdp_delete_page_ids_cache() {
	WPBDP_Utils::cache_delete_group( 'wpbdp_pages' );
	// Delete page transient cache for the main plugin pages.
	delete_transient( 'wpbdp_page_ids_main' );
	delete_transient( 'wpbdp_page_ids_add-listing' );
	delete_transient( 'wpbdp_page_ids_manage-listings' );
	delete_transient( 'wpbdp_page_ids_view-listings' );
}

/**
 * Echoes a link to return to previous page.
 *
 * @since 5.5.2
 */
function wpbdp_get_return_link() {
	$referer      = ! empty( $_SERVER['HTTP_REFERER'] ) ? filter_var( wpbdp_get_server_value( 'HTTP_REFERER' ), FILTER_VALIDATE_URL ) : '';
	$msg          = '';
	$referer_vars = array();

	if ( $referer ) {
		wp_parse_str( wp_parse_url( $referer, PHP_URL_QUERY ), $referer_vars );
	} else {
		$msg     = __( 'Return to Directory', 'business-directory-plugin' );
		$referer = wpbdp_url( '/' );
	}

	if ( $referer_vars && isset( $referer_vars['wpbdp_view'] ) ) {
		if ( 'search' === $referer_vars['wpbdp_view'] ) {
			$msg = _x( 'Return to results', 'templates', 'business-directory-plugin' );
		}

		if ( 'all_listings' === $referer_vars['wpbdp_view'] ) {
			$msg = __( 'Go back', 'business-directory-plugin' );
		}
	}

	if ( strpos( $referer, wpbdp_get_option( 'permalinks-category-slug' ) ) || strpos( $referer, wpbdp_get_option( 'permalinks-tags-slug' ) ) ) {
		$msg = __( 'Go back', 'business-directory-plugin' );
	}

	if ( ! $msg && wpbdp_is_main_page_referer( $referer, $referer_vars ) ) {
		$msg = __( 'Go back', 'business-directory-plugin' );
	}

	if ( $msg ) {
		echo '<span class="wpbdp-goback"><a href="' . esc_url( $referer ) . '" >' . esc_html( $msg ) . '</a></span>';
	}
}

/**
 * Checks if the referer is the main directory page, including its paginated pages.
 *
 * @since 6.4.29
 *
 * @param string $referer      The referer URL.
 * @param array  $referer_vars The referer query vars.
 *
 * @return bool
 */
function wpbdp_is_main_page_referer( $referer, $referer_vars ) {
	if ( isset( $referer_vars['wpbdp_view'] ) ) {
		return false;
	}

	$main_page = wpbdp_url( '/' );
	if ( wp_parse_url( $referer, PHP_URL_HOST ) !== wp_parse_url( $main_page, PHP_URL_HOST ) ) {
		return false;
	}

	global $wp_rewrite;
	$pagination_base = $wp_rewrite->pagination_base ?? 'page';
	$referer_path    = untrailingslashit( rawurldecode( (string) wp_parse_url( $referer, PHP_URL_PATH ) ) );
	$referer_path    = preg_replace( '#/' . preg_quote( $pagination_base, '#' ) . '/\d+$#', '', $referer_path );

	if ( $referer_path !== untrailingslashit( rawurldecode( (string) wp_parse_url( $main_page, PHP_URL_PATH ) ) ) ) {
		return false;
	}

	$main_vars = array();
	wp_parse_str( (string) wp_parse_url( $main_page, PHP_URL_QUERY ), $main_vars );

	return array_intersect_assoc( $main_vars, $referer_vars ) === $main_vars;
}

/**
 * @since 5.6.3
 */
function wpbdp_users_dropdown() {
	$users = get_users( array( 'fields' => array( 'ID', 'user_login' ) ) );
	$res   = array();

	foreach ( $users as $u ) {
		$res[ $u->ID ] = $u->user_login;
	}

	return $res;
}

/**
 * Check if user is admin.
 *
 * @since 6.3.11
 *
 * @return bool Whether user is admin.
 */
function wpbdp_user_is_admin() {
	return current_user_can( 'manage_options' );
}

/**
 * Whether the current user may install Directory Theme packages.
 *
 * @since 6.4.29
 *
 * @return bool
 */
function wpbdp_user_can_install_themes() {
	return wpbdp_user_is_admin() && current_user_can( 'install_themes' );
}

/**
 * Check if user can edit listings.
 * Defaults to edit_others_posts capability for editors.
 *
 * @since 6.4
 *
 * @return bool
 */
function wpbdp_user_can_edit() {
	return current_user_can( 'edit_others_posts' );
}

/**
 * Check if user can create listings and edit their own.
 * Defaults to edit_posts capability for contributors.
 *
 * @since 6.4
 *
 * @return bool
 */
function wpbdp_user_can_access_backend() {
	return current_user_can( wpbdp_backend_minimim_role() );
}

/**
 * Check if user has backend access.
 *
 * @since 6.4
 *
 * @return string
 */
function wpbdp_backend_minimim_role() {
	/**
	 * Filter the minimum role required to access the backend.
	 *
	 * @since 6.4
	 *
	 * @param string $role The minimum role required to access the backend.
	 *
	 * @return string
	 */
	return apply_filters( 'wpbdp_minimum_backend_role', 'edit_posts' );
}

/**
 * Alias for wpbdp_backend_minimim_role without the typo.
 *
 * @since 6.4.9
 *
 * @return string
 */
function wpbdp_backend_minimum_role() {
	return wpbdp_backend_minimim_role();
}

/**
 * Is this used?
 *
 * @since 4.1.8
 */
function wpbdp_database_helper() {
	return new WPBDP_Database_Helper( $GLOBALS['wpdb'] );
}
