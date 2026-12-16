<?php
/**
 * @package WPBDP\FieldTypes\TextArea
 */

class WPBDP_FieldTypes_TextArea extends WPBDP_Form_Field_Type {

	private $tinymce_settings   = array();
	private $quicktags_settings = array();

	/**
	 * Whether the Description field runs shortcodes. Null until checked.
	 *
	 * @since 6.4.31
	 *
	 * @var bool|null
	 */
	private $content_allows_shortcodes;

	/**
	 * Matches a block delimiter, such as `<!-- wp:paragraph -->`, up to the first `-->`.
	 *
	 * @since 6.4.32
	 *
	 * @var string
	 */
	const BLOCK_DELIMITER_REGEX = '/<!--\s+\/?wp:[^-]*+(?:-(?!->)[^-]*+)*+-->/';

	/**
	 * Listing content as changed before the_content filter runs, keyed by an md5 of the raw content.
	 *
	 * @since 6.4.32
	 *
	 * @var array
	 */
	private $listing_content_variants = array();

	public function __construct() {
		parent::__construct( _x( 'Textarea', 'form-fields api', 'business-directory-plugin' ) );

		add_filter( 'wpbdp_form_field_html_value', array( $this, 'maybe_shorten_output_in_excerpt' ), 10, 4 );
		add_filter( 'wpbdp_render_listing_fields', array( $this, 'maybe_hide_excerpt_field' ), 10, 3 );

		// Before core embeds (8) and do_shortcode (11).
		add_filter( 'the_content', array( $this, 'disable_listing_content_shortcodes' ), 7 );
		add_filter( 'embed_oembed_html', array( $this, 'disable_listing_embed_shortcodes' ) );
	}

	/**
	 * Keep shortcodes in a listing's content from running when the Description field doesn't allow them.
	 *
	 * @since 6.4.31
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function disable_listing_content_shortcodes( $content ) {
		$post = get_post();

		if ( ! $this->is_restricted_listing( $post ) ) {
			return $content;
		}

		$listing_content = $post->post_content;
		$content         = $this->strip_listing_block_delimiters( $content, $listing_content );

		$escaped = preg_replace_callback(
			'/' . get_shortcode_regex() . '/',
			function ( $shortcode ) use ( $listing_content ) {
				return $this->escape_listing_shortcode( $shortcode, $listing_content );
			},
			$content
		);

		return $this->escape_listing_dashed_shortcodes( $escaped ?? self::escape_brackets( $content ), $listing_content );
	}

	/**
	 * Escape a shortcode tag followed by "--", which wptexturize() turns into a dash that ends the tag name.
	 *
	 * @since 6.4.32
	 *
	 * @param string      $content         Content being filtered.
	 * @param string|null $listing_content The listing's raw post content, or null to escape every match.
	 *
	 * @return string
	 */
	private function escape_listing_dashed_shortcodes( $content, $listing_content = null ) {
		global $shortcode_tags;

		if ( empty( $shortcode_tags ) || false === strpos( $content, '--' ) ) {
			return $content;
		}

		$tags = array_map(
			function ( $tag ) {
				return preg_quote( $tag, '/' );
			},
			array_keys( $shortcode_tags )
		);

		$escaped = preg_replace_callback(
			'/\[(?:' . implode( '|', $tags ) . ')--/',
			function ( $match ) use ( $listing_content ) {
				$escape = null === $listing_content || $this->is_listing_text( $match[0], $listing_content );

				return $escape ? '&#091;' . substr( $match[0], 1 ) : $match[0];
			},
			$content
		);

		return $escaped ?? self::escape_brackets( $content );
	}

	/**
	 * Keep shortcodes and blocks in embedded content from running inside a listing's content.
	 *
	 * @since 6.4.32
	 *
	 * @param false|string $html Embed HTML.
	 *
	 * @return false|string
	 */
	public function disable_listing_embed_shortcodes( $html ) {
		if ( ! is_string( $html ) || ! $this->is_restricted_listing( get_post() ) ) {
			return $html;
		}

		$html    = self::strip_block_delimiters( $html );
		$escaped = preg_replace_callback(
			'/' . get_shortcode_regex() . '/',
			function ( $shortcode ) {
				return self::escape_brackets( $shortcode[0] );
			},
			$html
		);

		return $this->escape_listing_dashed_shortcodes( $escaped ?? self::escape_brackets( $html ) );
	}

	/**
	 * Check if a post is a listing whose content may not run shortcodes or blocks.
	 *
	 * @since 6.4.32
	 *
	 * @param WP_Post|null $post Post.
	 *
	 * @return bool
	 */
	private function is_restricted_listing( $post ) {
		return $post && WPBDP_POST_TYPE === $post->post_type && ! $this->listing_content_allows_shortcodes();
	}

	/**
	 * Remove the block delimiters that come from the listing's own content, so its blocks aren't rendered.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content         Content being filtered.
	 * @param string $listing_content The listing's raw post content.
	 *
	 * @return string
	 */
	private function strip_listing_block_delimiters( $content, $listing_content ) {
		if ( false === strpos( $content, '<!--' ) ) {
			return $content;
		}

		$sources = array( $listing_content, self::remove_more_tags( $listing_content ) );

		// Repeat, since removing a delimiter can join the text around it into a new one.
		do {
			$previous = $content;
			$content  = preg_replace_callback(
				self::BLOCK_DELIMITER_REGEX,
				function ( $delimiter ) use ( $sources ) {
					return self::contains_text( $sources, self::remove_more_span( $delimiter[0] ) ) ? '' : $delimiter[0];
				},
				$content
			);

			$sources = preg_replace( self::BLOCK_DELIMITER_REGEX, '', $sources );
		} while ( null !== $content && null !== $sources && $content !== $previous );

		if ( null === $content || null === $sources ) {
			// If the regex fails, keep any block from rendering.
			return str_replace( '<!--', '&lt;!--', $previous );
		}

		return $content;
	}

	/**
	 * Remove all block delimiters from a text.
	 *
	 * @since 6.4.32
	 *
	 * @param string $text Text with block markup.
	 *
	 * @return string
	 */
	private static function strip_block_delimiters( $text ) {
		do {
			$previous = $text;
			$text     = preg_replace( self::BLOCK_DELIMITER_REGEX, '', $text, -1, $count );
		} while ( $count );

		// If the regex fails, keep any block from rendering.
		return $text ?? str_replace( '<!--', '&lt;!--', $previous );
	}

	/**
	 * Escape the brackets of a shortcode that comes from the listing's own content.
	 *
	 * @since 6.4.31
	 *
	 * @param array  $shortcode       Shortcode regex match.
	 * @param string $listing_content The listing's raw post content.
	 *
	 * @return string
	 */
	private function escape_listing_shortcode( $shortcode, $listing_content ) {
		// [[tag]] is already shown as text by do_shortcode().
		$is_escaped = '[' === $shortcode[1] && ']' === $shortcode[6];

		if ( $is_escaped || ! $this->is_listing_text( $shortcode[0], $listing_content ) ) {
			return $shortcode[0];
		}

		return self::escape_brackets( $shortcode[0] );
	}

	/**
	 * Escape square brackets so the text can't run as a shortcode.
	 *
	 * @since 6.4.32
	 *
	 * @param string $text Text.
	 *
	 * @return string
	 */
	private static function escape_brackets( $text ) {
		// Unlike &#91;, unescape_invalid_shortcodes() doesn't turn &#091; back into a bracket.
		return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $text );
	}

	/**
	 * Check if a text comes from the listing's content, as stored or as prepared for display or for an excerpt.
	 *
	 * @since 6.4.32
	 *
	 * @param string $text            Text to look for.
	 * @param string $listing_content The listing's raw post content.
	 *
	 * @return bool
	 */
	private function is_listing_text( $text, $listing_content ) {
		if ( false !== strpos( $listing_content, $text ) ) {
			return true;
		}

		// Newer versions of wp_trim_excerpt() also unhook do_blocks() while running the_content filter.
		$in_excerpt = doing_filter( 'get_the_excerpt' ) || false === has_filter( 'the_content', 'do_blocks' );
		$key        = md5( $listing_content ) . (int) $in_excerpt;

		if ( ! isset( $this->listing_content_variants[ $key ] ) ) {
			$this->listing_content_variants = array( $key => $this->listing_content_variants( $listing_content, $in_excerpt ) );
		}

		$variants = $this->listing_content_variants[ $key ];

		return self::contains_text( $variants['content'], self::remove_more_span( $text ) ) || self::starts_in_teaser( $text, $variants['teasers'] );
	}

	/**
	 * Check if any of the texts contains a string.
	 *
	 * @since 6.4.32
	 *
	 * @param string[] $texts  Texts to search.
	 * @param string   $needle String to find.
	 *
	 * @return bool
	 */
	private static function contains_text( $texts, $needle ) {
		foreach ( $texts as $text ) {
			if ( false !== strpos( $text, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if a text starts inside a teaser and continues past its end, into the "more" link.
	 *
	 * @since 6.4.32
	 *
	 * @param string   $text    Text to look for.
	 * @param string[] $teasers Teasers of the listing content.
	 *
	 * @return bool
	 */
	private static function starts_in_teaser( $text, $teasers ) {
		foreach ( $teasers as $teaser ) {
			$position = strpos( $teaser, '[' );

			while ( false !== $position ) {
				if ( 0 === strpos( $text, substr( $teaser, $position ) ) ) {
					return true;
				}

				$position = strpos( $teaser, '[', $position + 1 );
			}
		}

		return false;
	}

	/**
	 * Split content into pages, like generate_postdata() does.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content Post content.
	 *
	 * @return string[] Pages, or an empty array if there is only one.
	 */
	private static function split_pages( $content ) {
		if ( false === strpos( $content, '<!--nextpage-->' ) ) {
			return array();
		}

		$content = str_replace(
			array( "\n<!--nextpage-->\n", "\n<!--nextpage-->", "<!--nextpage-->\n", '<!-- wp:nextpage -->', '<!-- /wp:nextpage -->' ),
			array( '<!--nextpage-->', '<!--nextpage-->', '<!--nextpage-->', '', '' ),
			$content
		);

		return explode( '<!--nextpage-->', $content );
	}

	/**
	 * Remove the more and noteaser tags, like get_the_content() does.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	private static function remove_more_tags( $content ) {
		$content = str_replace( '<!--noteaser-->', '', $content );

		return preg_replace( '/<!--more(.*?)?-->/', '', $content, 1 ) ?? $content;
	}

	/**
	 * Remove the span that get_the_content() adds in place of the more tag.
	 *
	 * @since 6.4.32
	 *
	 * @param string $text Text.
	 *
	 * @return string
	 */
	private static function remove_more_span( $text ) {
		return preg_replace( '/<span id="more-\d+"><\/span>/', '', $text ) ?? $text;
	}

	/**
	 * Get the listing content after the changes made before the_content filter runs, which can join text into a shortcode.
	 *
	 * @since 6.4.32
	 *
	 * @param string $listing_content The listing's raw post content.
	 * @param bool   $in_excerpt      Whether the content is being prepared for an excerpt.
	 *
	 * @return array
	 */
	private function listing_content_variants( $listing_content, $in_excerpt ) {
		$variants = array(
			'content' => array(),
			'teasers' => array(),
		);

		$has_more = preg_match( '/<!--more(.*?)?-->/', $listing_content, $more );
		$bases    = array_map( array( __CLASS__, 'remove_more_tags' ), array_merge( array( $listing_content ), self::split_pages( $listing_content ) ) );

		if ( $has_more ) {
			$teaser  = explode( $more[0], $listing_content, 2 )[0];
			$bases[] = $teaser;

			// get_the_content() uses the text in the more tag as the "more" link text.
			$variants['content'][] = strip_tags( wp_kses_no_null( trim( $more[1] ) ) );
			$variants['teasers']   = array( $teaser, force_balance_tags( $teaser ) );
		}

		foreach ( $bases as $base ) {
			// get_the_content() also balances the tags of a teaser.
			foreach ( array( $base, force_balance_tags( $base ) ) as $text ) {
				$variants['content'][] = $text;
				$variants['content'][] = self::strip_block_delimiters( $text );

				if ( $in_excerpt ) {
					$variants['content'][] = self::excerpt_content( $text );
				}
			}
		}

		$variants['teasers'] = array_merge( $variants['teasers'], array_map( array( __CLASS__, 'strip_block_delimiters' ), $variants['teasers'] ) );

		return $variants;
	}

	/**
	 * Prepare content the way wp_trim_excerpt() does before running the_content filter.
	 *
	 * @since 6.4.32
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	private static function excerpt_content( $content ) {
		$content = excerpt_remove_blocks( strip_shortcodes( $content ) );

		if ( function_exists( 'excerpt_remove_footnotes' ) ) {
			$content = excerpt_remove_footnotes( $content );
		}

		return $content;
	}

	/**
	 * Check if the Description field runs shortcodes when the plugin displays it.
	 *
	 * @since 6.4.31
	 *
	 * @return bool
	 */
	private function listing_content_allows_shortcodes() {
		if ( null === $this->content_allows_shortcodes ) {
			$fields = wpbdp_get_form_fields( array( 'association' => 'content' ) );
			$field  = $fields ? reset( $fields ) : null;

			$this->content_allows_shortcodes = ! $field || $field->data( 'allow_shortcodes' ) || $field->data( 'allow_filters' );
		}

		return $this->content_allows_shortcodes;
	}

	public function get_id() {
		return 'textarea';
	}

	public function render_field_inner( &$field, $value, $context, &$extra = null, $field_settings = array() ) {
		// render textareas as textfields when searching
		if ( $context == 'search' ) {
			global $wpbdp;
			return $wpbdp->form_fields->get_field_type( 'textfield' )->render_field_inner( $field, $value, $context, $extra, $field_settings );
		}

		// @since 5.5.12
		$value = apply_filters_ref_array( 'wpbdp_fields_text_value_for_rendering', array( $value, null, $field ) );

		if ( $this->should_show_wysiwyg_editor( $field ) && $this->can_show_wysiwyg_editor() ) {
			$html = $this->render_wysiwyg_editor( $field, $value );
		} else {
			$html = sprintf(
				'<textarea id="%s" name="%s">%s</textarea>',
				'wpbdp-field-' . $field->get_id(),
				apply_filters( 'wpbdp_fields_text_input_name', 'listingfields[' . $field->get_id() . ']', $field, $context, $extra, $field_settings ),
				$value ? esc_attr( $value ) : ''
			);
		}

		return $html;
	}

	private function should_show_wysiwyg_editor( $field ) {
		return 'content' == $field->get_association() && $field->data( 'allow_html' ) && $field->data( 'wysiwyg_editor' );
	}

	private function can_show_wysiwyg_editor() {
		if ( ! function_exists( 'wp_enqueue_editor' ) ) {
			return false;
		}

		$wp_editor_path = ABSPATH . WPINC . '/class-wp-editor.php';

		if ( ! file_exists( $wp_editor_path ) ) {
			return false;
		}

		require_once $wp_editor_path;

		if ( ! class_exists( '_WP_Editors' ) ) {
			return false;
		}

		if ( ! method_exists( '_WP_Editors', 'parse_settings' ) || ! method_exists( '_WP_Editors', 'editor_settings' ) ) {
			return false;
		}

		return true;
	}

	private function render_wysiwyg_editor( $field, $value ) {
		wp_enqueue_editor();

		// _WP_Editors::editor_settings() schedules editor_js() and enqueue_scripts()
		// static class methods to print initialization for the core editor.
		//
		// We call editor_settings() to get the same settings used in the core editor,
		// but we don't want the initialization code. If editor_js() and
		// enqueue_scripts() are not already scheduled, we will remove them as
		// action handlers a few lines below.
		if ( is_admin() ) {
			$action_name = 'admin_print_footer_scripts';
		} else {
			$action_name = 'wp_print_footer_scripts';
		}

		$is_editor_js_scheduled       = has_action( $action_name, array( '_WP_Editors', 'editor_js' ) );
		$is_enqueue_scripts_scheduled = has_action( $action_name, array( '_WP_Editors', 'enqueue_scripts' ) );

		// _WP_Editors does not offers direct access to the TinyMCE and QuickTags
		// arrays of settings.
		add_filter( 'tiny_mce_before_init', array( $this, 'capture_tinymce_settings' ), 100, 2 );
		add_filter( 'quicktags_settings', array( $this, 'capture_quicktag_settings' ), 100, 2 );

		$settings = array(
			'drag_drop_upload' => false,
			'media_buttons'    => false,
			'quicktags'        => (bool) $field->data( 'wysiwyg_images' ),
		);

		// Trick _WP_Editors into generating the array of TinyMCE and QuickTags
		// settings for us, as it would be generated for the core editor.
		$settings = _WP_Editors::parse_settings( 'wpbdp-field-' . $field->get_id(), $settings );
		_WP_Editors::editor_settings( 'wpbdp-field-' . $field->get_id(), $settings );

		// We are interested in this editor's settings only.
		remove_filter( 'tiny_mce_before_init', array( $this, 'capture_tinymce_settings' ), 100 );
		remove_filter( 'quicktags_settings', array( $this, 'capture_quicktag_settings' ), 100 );

		// Removing _WP_Editors::editor_js if it was not previously configured
		// as a handler.
		if ( ! $is_editor_js_scheduled ) {
			remove_action( $action_name, array( '_WP_Editors', 'editor_js' ), 50 );
		}

		// Removing _WP_Editors::enqueue_scripts() if it was not previously
		// configured as a handler.
		if ( ! $is_enqueue_scripts_scheduled ) {
			remove_action( $action_name, array( '_WP_Editors', 'enqueue_scripts' ), 1 );
		}

		$html = sprintf(
			'<textarea id="%s" class="wpbdp-editor-area" name="%s">%s</textarea>',
			'wpbdp-field-' . $field->get_id(),
			'listingfields[' . $field->get_id() . ']',
			$value ? esc_attr( $value ) : ''
		);

		$html .= sprintf(
			'<script>
                var WPBDPTinyMCESettings = WPBDPTinyMCESettings || {};

                WPBDPTinyMCESettings[ \'%s\' ] = {
                    \'tinymce\': %s,
                    \'quicktags\': %s
                };
            </script>',
			'wpbdp-field-' . $field->get_id(),
			$this->parse_tinymce_settings( $this->tinymce_settings ),
			$this->parse_tinymce_settings( $this->quicktags_settings )
		);

		return $html;
	}

	public function capture_tinymce_settings( $settings, $editor_id ) {
		$this->tinymce_settings = $settings;
		return $settings;
	}

	public function capture_quicktag_settings( $settings, $editor_id ) {
		$this->quicktags_settings = $settings;
		return $settings;
	}

	/**
	 * A copy of _WP_Editors::_parse_init().
	 *
	 * @since 5.0
	 */
	private function parse_tinymce_settings( $init ) {
		$options = '';

		foreach ( $init as $key => $value ) {
			if ( is_bool( $value ) ) {
				$val      = $value ? 'true' : 'false';
				$options .= $key . ':' . $val . ',';
				continue;
			} elseif ( ! empty( $value ) && is_string( $value ) && (
				( '{' == $value[0] && '}' == $value[ strlen( $value ) - 1 ] ) ||
				( '[' == $value[0] && ']' == $value[ strlen( $value ) - 1 ] ) ||
				preg_match( '/^\(?function ?\(/', $value ) ) ) {

				$options .= $key . ':' . $value . ',';
				continue;
			}
			$options .= $key . ':"' . $value . '",';
		}

		return '{' . trim( $options, ' ,' ) . '}';
	}

	public function get_supported_associations() {
		return array( 'title', 'excerpt', 'content', 'meta' );
	}

	public function render_field_settings( &$field = null, $association = null ) { // phpcs:ignore SlevomatCodingStandard.Complexity
		$settings = array();

		$settings['allow_html'][] = _x( 'Allow HTML input for this field?', 'form-fields admin', 'business-directory-plugin' );
		$settings['allow_html'][] = '<input type="checkbox" value="1" name="field[allow_html]" ' . ( $field && $field->data( 'allow_html' ) ? ' checked="checked"' : '' ) . ' />';

		$settings['allow_iframes'][] = _x( 'Allow IFRAME tags in content?', 'form-fields admin', 'business-directory-plugin' );
		$settings['allow_iframes'][] =
			'<div class="iframe-confirm wpbdp-note warning">' .
			'<p>' .
			_x(
				// phpcs:ignore SlevomatCodingStandard.Files.LineLength
				'Enabling iframe support in your listings can allow users to execute arbitrary scripts on a page if they want, which can possibly infect your site with malware. We do NOT recommend using this setting UNLESS you are posting the listings yourself and have sole control over the content. Are you sure you want to enable this?',
				'admin form-fields',
				'business-directory-plugin'
			) .
			'</p>' .
			'<a href="#" class="button no">' . esc_html__( 'No', 'business-directory-plugin' ) . '</a> ' .
			'<a href="#" class="button button-primary yes">' . esc_html__( 'Yes', 'business-directory-plugin' ) . '</a>' .
			'</div>' .
			'<input type="checkbox" value="1" name="field[allow_iframes]" ' . ( $field && $field->data( 'allow_iframes' ) ? ' checked="checked"' : '' ) . ' />';

		if ( ( $field && in_array( $field->get_association(), array( 'content', 'excerpt' ) ) ) || ( in_array( $association, array( 'content', 'excerpt' ) ) ) ) {
			$settings['allow_shortcodes'][] = _x( 'Allow WordPress shortcodes in this field?', 'form-fields admin', 'business-directory-plugin' );
			$settings['allow_shortcodes'][] = '<input type="checkbox" value="1" name="field[allow_shortcodes]" ' . ( $field && $field->data( 'allow_shortcodes' ) ? ' checked="checked"' : '' ) . ' />';
		}

		if ( ( $field && $field->get_association() == 'content' ) || ( $association == 'content' ) ) {
			$settings['wysiwyg_editor'][] = _x( 'Display a WYSIWYG editor on the frontend?', 'form-fields admin', 'business-directory-plugin' );
			$settings['wysiwyg_editor'][] = '<input type="checkbox" value="1" name="field[wysiwyg_editor]" ' . ( $field && $field->data( 'wysiwyg_editor' ) ? ' checked="checked"' : '' ) . ' />';

			$desc                         = __( 'Warning: Users can use this feature to get around your image limits in plans.', 'business-directory-plugin' );
			$settings['wysiwyg_images'][] = esc_html__( 'Allow images in HTML?', 'business-directory-plugin' );
			$settings['wysiwyg_images'][] = '<input type="checkbox" value="1" name="field[wysiwyg_images]" ' .
				( $field && $field->data( 'wysiwyg_images' ) ? ' checked="checked"' : '' ) . ' /> ' .
				'<span class="description">' . esc_html( $desc ) . '</span>';

			$desc                        = _x( '<b>Advanced users only!</b> Unless you\'ve been told to change this, don\'t switch it unless you know what you\'re doing.', 'form-fields admin', 'business-directory-plugin' );
			$settings['allow_filters'][] = _x( 'Apply "the_content" filter before displaying this field?', 'form-fields admin', 'business-directory-plugin' );
			$settings['allow_filters'][] = '<input type="checkbox" value="1" name="field[allow_filters]" ' . ( $field && $field->data( 'allow_filters' ) ? ' checked="checked"' : '' ) . ' /> <span class="description">' . $desc . '</span>';

			$settings['excerpt_override'][] = _x( 'Use shortened version of Description field as excerpt', 'form-fields admin', 'business-directory-plugin' );
			$settings['excerpt_override'][] = '<input type="radio" value="1" name="field[excerpt_override]" ' .
				( $field && 1 === $field->data( 'excerpt_override' ) ? ' checked="checked"' : '' ) .
				'/>' .
				_x( 'Enable always (override the Short Description given with a shortened Long Description)', 'form-fields admin', 'business-directory-plugin' ) .
				'<br/>' .
				'<input type="radio" value="2" name="field[excerpt_override]" ' .
				( $field && 2 === $field->data( 'excerpt_override' ) ? ' checked="checked"' : '' ) .
				'/>' .
				_x( 'Enable conditionally (override ONLY when Short Description is empty with a shortened Long Description)', 'form-fields admin', 'business-directory-plugin' ) .
				'<br/>' .
				'<input type="radio" value="0" name="field[excerpt_override]" ' .
				( $field && ! in_array( $field->data( 'excerpt_override' ), array( 1, 2 ) ) ? ' checked="checked"' : '' ) .
				'/>' .
				_x( 'Disable (use the Short Description all the time, empty or not)', 'form-fields admin', 'business-directory-plugin' );

			$desc                     = _x( 'Truncates the description field to the value set here. To display all of the description, set to 0.', 'form-fields admin', 'business-directory-plugin' );
			$settings['max_length'][] = _x( 'Number of Characters from Short Description/Excerpt to Display in List View (only)', 'form-fields admin', 'business-directory-plugin' );
			$settings['max_length'][] = '<input type="number" value="' . ( $field && $field->data( 'max_length' ) ? $field->data( 'max_length' ) : 0 ) . '" name="field[max_length]" /> <span class="wpbdp-setting-description">' . $desc . '</span>';
		}

		if ( ( $field && $field->get_association() == 'excerpt' ) || ( $association == 'excerpt' ) ) {
			$settings['auto_excerpt'][] = _x( 'Automatically generate excerpt from content field?', 'form-fields admin', 'business-directory-plugin' );
			$settings['auto_excerpt'][] = '<input type="checkbox" value="1" name="field[auto_excerpt]" ' . ( $field && $field->data( 'auto_excerpt' ) ? ' checked="checked"' : '' ) . ' /> ';
		}

		return self::render_admin_settings( $settings );
	}

	/**
	 * @return void|WP_Error
	 */
	public function process_field_settings( &$field ) {
		$field->set_data( 'allow_html', isset( $_POST['field']['allow_html'] ) ? (bool) intval( $_POST['field']['allow_html'] ) : false );
		$field->set_data( 'allow_iframes', isset( $_POST['field']['allow_iframes'] ) ? (bool) intval( $_POST['field']['allow_iframes'] ) : false );
		$field->set_data( 'allow_filters', isset( $_POST['field']['allow_filters'] ) ? (bool) intval( $_POST['field']['allow_filters'] ) : false );
		$field->set_data( 'allow_shortcodes', isset( $_POST['field']['allow_shortcodes'] ) ? (bool) intval( $_POST['field']['allow_shortcodes'] ) : false );
		$field->set_data( 'max_length', isset( $_POST['field']['max_length'] ) ? intval( $_POST['field']['max_length'] ) : 0 );
		$field->set_data( 'wysiwyg_editor', isset( $_POST['field']['wysiwyg_editor'] ) ? (bool) intval( $_POST['field']['wysiwyg_editor'] ) : false );
		$field->set_data( 'wysiwyg_images', isset( $_POST['field']['wysiwyg_images'] ) ? (bool) intval( $_POST['field']['wysiwyg_images'] ) : false );
		$field->set_data( 'excerpt_override', isset( $_POST['field']['excerpt_override'] ) ? intval( $_POST['field']['excerpt_override'] ) : 0 ); // Input var okay.
		$field->set_data( 'auto_excerpt', isset( $_POST['field']['auto_excerpt'] ) ? (bool) intval( $_POST['field']['auto_excerpt'] ) : false );
		$field->set_data( 'word_count', in_array( 'word_number', $field->get_validators() ) && isset( $_POST['field']['word_count'] ) ? intval( $_POST['field']['word_count'] ) : 0 );
	}

	public function store_field_value( &$field, $post_id, $value ) {

		$tags  = $this->allowed_html_tags( $field );
		$value = wp_kses( $value, $tags );

		if ( ! $tags && is_string( $value ) ) {
			$value = self::strip_block_delimiters( $value );
		}

		return parent::store_field_value( $field, $post_id, $value );
	}

	/**
	 * @return array
	 */
	private function allowed_html_tags( $field ) {

		$allow_html = $field->data( 'allow_html' ) || $field->data( 'allow_iframes' ) || $field->data( 'wysiwyg_editor' );
		if ( ! $allow_html ) {
			return array();
		}

		$tags = wp_kses_allowed_html( 'post' );

		if ( isset( $tags['img'] ) && 'content' === $field->get_association() && ! $field->data( 'wysiwyg_images' ) ) {
			// Don't allow images when the setting is available.
			unset( $tags['img'] );
		}

		if ( $field->data( 'allow_iframes' ) ) {
			$tags = self::allow_iframe( $tags );
			add_filter( 'wp_kses_allowed_html', array( $this, 'allow_iframe' ), 1 );
		}

		return $tags;
	}

	/**
	 * @since 5.8.2
	 */
	public function allow_iframe( $tags ) {
		$tags['iframe'] = array(
			'align'        => true,
			'width'        => true,
			'height'       => true,
			'frameborder'  => true,
			'name'         => true,
			'src'          => true,
			'id'           => true,
			'class'        => true,
			'style'        => true,
			'scrolling'    => true,
			'marginwidth'  => true,
			'marginheight' => true,
		);

		return $tags;
	}

	public function get_field_value( &$field, $post_id ) {
		$value = parent::get_field_value( $field, $post_id );

		// Only return auto-generated excerpt if there's no value at all.
		if ( 'excerpt' === $field->get_association() && $field->data( 'auto_excerpt' ) && ! $value ) {
			$value = $this->get_excerpt_value_from_post( $post_id );
		}

		return $value;
	}

	public function get_field_html_value( &$field, $post_id ) {
		$value = apply_filters( 'wpbdp_form_field_html_value', $field->value( $post_id ), $post_id, $field );

		$allowed_tags = self::allowed_html_tags( $field );

		$value = wp_kses( $value, $allowed_tags );

		if ( 'content' == $field->get_association() ) {
			if ( $field->data( 'allow_filters' ) ) {
				$value = apply_filters( 'the_content', $value );
			} else {
				$value = wpautop( $value );
				if ( $field->data( 'allow_shortcodes' ) ) {
					$value = do_shortcode( shortcode_unautop( $value ) );
				}
			}
		} elseif ( 'excerpt' == $field->get_association() ) {
			if ( $field->data( 'auto_excerpt' ) ) {
				$value = $this->get_excerpt_value_from_post( $post_id );
			}

			if ( $field->data( 'allow_shortcodes' ) ) {
				$value = wpautop( $value );
				$value = do_shortcode( shortcode_unautop( $value ) );
			} elseif ( $field->data( 'allow_html' ) ) {
				$value = wpautop( $value );
			}

			if ( ! $field->data( 'allow_html' ) ) {
				$value = nl2br( $value );
			}
		} elseif ( $field->data( 'allow_html' ) ) {
			$value = wpautop( $value );
		} else {
			$value = nl2br( $value );
		}

		return $value;
	}

	private function get_excerpt_value_from_post( $post_id ) {
		global $post;

		$current_post = $post;
		$post         = get_post( $post_id );
		$value        = apply_filters( 'get_the_excerpt', '', $post );
		$post         = $current_post;

		return $value;
	}

	public function get_field_csv_value( &$field, $post_id ) {
		$value = parent::get_field_csv_value( $field, $post_id );
		$value = str_replace( "\r\n", "\n", $value );
		$value = str_replace( "\n", "\\n", $value );

		return $value;
	}

	/**
	 * Truncate content fields in excerpt (if needed).
	 */
	public function maybe_shorten_output_in_excerpt( $value, $post_id, $field, $display_context = 'listing' ) {
		if ( 'excerpt' != $display_context ) {
			return $value;
		}

		if ( 'content' != $field->get_association() ) {
			return $value;
		}

		if ( $field->data( 'max_length' ) < 1 ) {
			return $value;
		}

		$excerpt_field    = wpbdp_get_form_fields( array( 'association' => 'excerpt' ) );
		$excerpt_val      = $excerpt_field ? $excerpt_field[0]->value( $post_id ) : null;
		$excerpt_override = $field->data( 'excerpt_override' );

		if ( 1 == $excerpt_override || ( 2 == $excerpt_override && empty( $excerpt_val ) ) ) {
			return wpautop( wp_html_excerpt( $field->value( $post_id ), $field->data( 'max_length' ), '...' ) );
		}

		return $value;
	}

	public function maybe_hide_excerpt_field( &$fields, $listing_id, $display ) {
		if ( 'excerpt' != $display ) {
			return $fields;
		}

		$content_field = array_filter(
			$fields,
			function ( $f ) {
				return 'content' === $f->get_association();
			}
		);

		$content_field = ! empty( $content_field ) ? $content_field : wpbdp_get_form_fields( array( 'association' => 'content' ) );

		if ( empty( $content_field ) ) {
			return $fields;
		}

		$content_field    = is_array( $content_field ) ? array_shift( $content_field ) : $content_field;
		$excerpt_override = $content_field->data( 'excerpt_override' );

		if ( ! in_array( $excerpt_override, array( 1, 2 ) ) ) {
			return $fields;
		}

		foreach ( $fields as $k => $f ) {
			if ( 'excerpt' == $f->get_association() ) {
				if ( 1 == $excerpt_override || ( 2 == $excerpt_override && empty( $f->value( $listing_id ) ) ) ) {
					unset( $fields[ $k ] );
				}
			}
		}

		return $fields;
	}
}
