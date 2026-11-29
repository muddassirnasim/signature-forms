<?php
/**
 * Form definitions, field types and settings.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Forms are stored as a private custom post type.
 * Fields: post meta _esf_fields (JSON). Settings: _esf_settings (array). Notifications: _esf_notifications (JSON).
 */
class ESF_Forms {
	const CPT = 'esf_form';

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
	}

	/**
	 * Register cpt.
	 */
	public static function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Forms', 'e-signature-form-builder' ),
					'singular_name' => __( 'Form', 'e-signature-form-builder' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_menu'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Field types: label, dashicon, palette group.
	 */
	public static function field_types() {
		return array(
			'section'    => array(
				'label' => __( 'Section heading', 'e-signature-form-builder' ),
				'icon'  => 'heading',
				'group' => 'layout',
			),
			'html'       => array(
				'label' => __( 'HTML / Text block', 'e-signature-form-builder' ),
				'icon'  => 'editor-code',
				'group' => 'layout',
			),
			'page_break' => array(
				'label' => __( 'Page break (new step)', 'e-signature-form-builder' ),
				'icon'  => 'controls-forward',
				'group' => 'layout',
			),
			'name'       => array(
				'label' => __( 'Name', 'e-signature-form-builder' ),
				'icon'  => 'admin-users',
				'group' => 'basic',
			),
			'email'      => array(
				'label' => __( 'Email', 'e-signature-form-builder' ),
				'icon'  => 'email',
				'group' => 'basic',
			),
			'phone'      => array(
				'label' => __( 'Phone', 'e-signature-form-builder' ),
				'icon'  => 'phone',
				'group' => 'basic',
			),
			'text'       => array(
				'label' => __( 'Single line text', 'e-signature-form-builder' ),
				'icon'  => 'editor-textcolor',
				'group' => 'basic',
			),
			'textarea'   => array(
				'label' => __( 'Paragraph text', 'e-signature-form-builder' ),
				'icon'  => 'editor-paragraph',
				'group' => 'basic',
			),
			'number'     => array(
				'label' => __( 'Number', 'e-signature-form-builder' ),
				'icon'  => 'calculator',
				'group' => 'basic',
			),
			'url'        => array(
				'label' => __( 'Website / URL', 'e-signature-form-builder' ),
				'icon'  => 'admin-links',
				'group' => 'basic',
			),
			'select'     => array(
				'label' => __( 'Dropdown', 'e-signature-form-builder' ),
				'icon'  => 'arrow-down-alt2',
				'group' => 'choice',
			),
			'radio'      => array(
				'label' => __( 'Radio buttons', 'e-signature-form-builder' ),
				'icon'  => 'marker',
				'group' => 'choice',
			),
			'checkbox'   => array(
				'label' => __( 'Checkboxes', 'e-signature-form-builder' ),
				'icon'  => 'yes-alt',
				'group' => 'choice',
			),
			'date'       => array(
				'label' => __( 'Date', 'e-signature-form-builder' ),
				'icon'  => 'calendar-alt',
				'group' => 'choice',
			),
			'time'       => array(
				'label' => __( 'Time', 'e-signature-form-builder' ),
				'icon'  => 'clock',
				'group' => 'choice',
			),
			'address'    => array(
				'label' => __( 'Address', 'e-signature-form-builder' ),
				'icon'  => 'location',
				'group' => 'basic',
			),
			'upload'     => array(
				'label' => __( 'File upload', 'e-signature-form-builder' ),
				'icon'  => 'upload',
				'group' => 'advanced',
			),
			'consent'    => array(
				'label' => __( 'Consent / GDPR', 'e-signature-form-builder' ),
				'icon'  => 'shield',
				'group' => 'advanced',
			),
			'signature'  => array(
				'label' => __( 'E-Signature', 'e-signature-form-builder' ),
				'icon'  => 'edit',
				'group' => 'advanced',
			),
			'hidden'     => array(
				'label' => __( 'Hidden field', 'e-signature-form-builder' ),
				'icon'  => 'hidden',
				'group' => 'advanced',
			),
		);
	}

	/**
	 * Field types that do not collect data.
	 */
	public static function display_only_types() {
		return array( 'section', 'html', 'page_break' );
	}

	/**
	 * Default settings.
	 */
	public static function default_settings() {
		return array(
			// Steps & buttons.
			'submit_text'          => __( 'Submit', 'e-signature-form-builder' ),
			'next_text'            => __( 'Next', 'e-signature-form-builder' ),
			'prev_text'            => __( 'Previous', 'e-signature-form-builder' ),
			'first_step_label'     => __( 'Details', 'e-signature-form-builder' ),
			'progress'             => 'steps', // steps | bar | none.
			// After submission.
			'after_submit'         => 'message', // message | redirect.
			'success_message'      => __( 'Thank you! Your form has been submitted successfully.', 'e-signature-form-builder' ),
			'redirect_page'        => '',
			'redirect_url'         => '',
			'redirect_new_tab'     => '',
			'hide_form_on_success' => '1',
			// Availability.
			'open_date'            => '',
			'close_date'           => '',
			'entry_limit'          => '',
			'closed_message'       => __( 'This form is currently closed for submissions.', 'e-signature-form-builder' ),
			'require_login'        => '',
			// Data & security.
			'store_entries'        => '1',
			'honeypot'             => '1',
			'captcha'              => 'none', // none | recaptcha_v2 | recaptcha_v3 | hcaptcha | turnstile.
			// PDF.
			'pdf_enabled'          => '1',
			'pdf_title'            => '{form_name}',
			// Integrations.
			'webhook_url'          => '',
			// Appearance.
			'accent_color'         => '#1f6f5c',
			'style'                => 'card',
			'custom_css'           => '',
		);
	}

	/**
	 * Default notification template.
	 */
	public static function notification_defaults() {
		return array(
			'id'           => '',
			'name'         => __( 'Admin Email', 'e-signature-form-builder' ),
			'enabled'      => '1',
			'recipients'   => '{admin_email}',
			'routing'      => '',
			// Routes are stored as: to, field, op, value.
			'routes'       => array(),
			'subject'      => __( 'New submission: {form_name} #{entry_id}', 'e-signature-form-builder' ),
			'body'         => "<p>You have a new submission for <strong>{form_name}</strong>.</p>\n{all_fields}",
			'from_name'    => '',
			'from_email'   => '',
			'reply_to'     => '',
			'cc'           => '',
			'bcc'          => '',
			'attach_sig'   => '1',
			'attach_pdf'   => '',
			'attach_files' => '1',
			'cond_enabled' => '',
			'cond_action'  => 'send', // send | skip.
			'cond_logic'   => 'all',  // all | any.
			'cond_rules'   => array(),
		);
	}

	/**
	 * Get fields.
	 *
	 * @param mixed $form_id The $form_id value.
	 */
	public static function get_fields( $form_id ) {
		$raw    = get_post_meta( $form_id, '_esf_fields', true );
		$fields = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Get settings.
	 *
	 * @param mixed $form_id The $form_id value.
	 */
	public static function get_settings( $form_id ) {
		$s = get_post_meta( $form_id, '_esf_settings', true );
		$s = is_array( $s ) ? $s : array();
		// v1 → v2: a redirect URL used to imply redirect mode.
		if ( ! isset( $s['after_submit'] ) && ! empty( $s['redirect_url'] ) ) {
			$s['after_submit'] = 'redirect';
		}
		return wp_parse_args( $s, self::default_settings() );
	}

	/**
	 * Get notifications.
	 *
	 * @param mixed $form_id The $form_id value.
	 */
	public static function get_notifications( $form_id ) {
		$raw = get_post_meta( $form_id, '_esf_notifications', true );
		if ( '' === $raw || false === $raw ) {
			return self::legacy_notifications( $form_id );
		}
		$list = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$out  = array();
		foreach ( (array) $list as $n ) {
			$out[] = wp_parse_args( (array) $n, self::notification_defaults() );
		}
		return $out;
	}

	/**
	 * Build notifications from v1 flat settings (admin_* / user_*).
	 *
	 * @param mixed $form_id The $form_id value.
	 */
	private static function legacy_notifications( $form_id ) {
		$s           = get_post_meta( $form_id, '_esf_settings', true );
		$s           = is_array( $s ) ? $s : array();
		$d           = self::notification_defaults();
		$out         = array();
		$out[]       = array_merge(
			$d,
			array(
				'id'         => 'admin',
				'name'       => __( 'Admin Email', 'e-signature-form-builder' ),
				'enabled'    => isset( $s['admin_email_enabled'] ) ? $s['admin_email_enabled'] : '1',
				'recipients' => ! empty( $s['admin_to'] ) ? $s['admin_to'] : '{admin_email}',
				'cc'         => isset( $s['admin_cc'] ) ? $s['admin_cc'] : '',
				'bcc'        => isset( $s['admin_bcc'] ) ? $s['admin_bcc'] : '',
				'reply_to'   => ! empty( $s['admin_reply_to'] ) ? '{' . $s['admin_reply_to'] . '}' : '',
				'subject'    => ! empty( $s['admin_subject'] ) ? $s['admin_subject'] : $d['subject'],
				'body'       => ! empty( $s['admin_body'] ) ? $s['admin_body'] : $d['body'],
				'attach_sig' => isset( $s['admin_attach_sig'] ) ? $s['admin_attach_sig'] : '1',
				'attach_pdf' => '1',
			)
		);
		$email_field = ! empty( $s['user_email_field'] ) ? $s['user_email_field'] : '';
		if ( ! $email_field ) {
			foreach ( self::get_fields( $form_id ) as $f ) {
				if ( 'email' === $f['type'] ) {
					$email_field = $f['id'];
					break;
				}
			}
		}
		if ( $email_field ) {
			$out[] = array_merge(
				$d,
				array(
					'id'         => 'user',
					'name'       => __( 'Confirmation to submitter', 'e-signature-form-builder' ),
					'enabled'    => isset( $s['user_email_enabled'] ) ? $s['user_email_enabled'] : '1',
					'recipients' => '{' . $email_field . '}',
					'subject'    => ! empty( $s['user_subject'] ) ? $s['user_subject'] : __( 'We have received your submission – {form_name}', 'e-signature-form-builder' ),
					'body'       => ! empty( $s['user_body'] ) ? $s['user_body'] : "<p>Dear {name},</p>\n<p>Thank you for your submission. A copy of your details is below.</p>\n{all_fields}\n<p>Regards,<br>{site_name}</p>",
					'attach_sig' => isset( $s['user_attach_sig'] ) ? $s['user_attach_sig'] : '1',
					'attach_pdf' => '1',
				)
			);
		}
		return $out;
	}

	/**
	 * Save fields.
	 *
	 * @param mixed $form_id The $form_id value.

	 * @param mixed $fields The $fields value.
	 */
	public static function save_fields( $form_id, $fields ) {
		update_post_meta( $form_id, '_esf_fields', wp_slash( wp_json_encode( self::sanitize_fields( $fields ) ) ) );
	}

	/**
	 * Save notifications.
	 *
	 * @param mixed $form_id The $form_id value.

	 * @param mixed $notifications The $notifications value.
	 */
	public static function save_notifications( $form_id, $notifications ) {
		update_post_meta( $form_id, '_esf_notifications', wp_slash( wp_json_encode( self::sanitize_notifications( $notifications ) ) ) );
	}

	/**
	 * Sanitize rules.
	 *
	 * @param mixed $rules The $rules value.

	 * @param mixed $with_to The $with_to value.
	 */
	private static function sanitize_rules( $rules, $with_to = false ) {
		$ops   = array_keys( self::operators() );
		$clean = array();
		foreach ( (array) $rules as $r ) {
			if ( ! is_array( $r ) || empty( $r['field'] ) ) {
				continue;
			}
			$row = array(
				'field' => sanitize_key( $r['field'] ),
				'op'    => isset( $r['op'] ) && in_array( $r['op'], $ops, true ) ? $r['op'] : 'is',
				'value' => isset( $r['value'] ) ? sanitize_text_field( $r['value'] ) : '',
			);
			if ( $with_to ) {
				$row['to'] = isset( $r['to'] ) ? sanitize_text_field( $r['to'] ) : '';
			}
			$clean[] = $row;
		}
		return $clean;
	}

	/**
	 * Sanitize fields.
	 *
	 * @param mixed $fields The $fields value.
	 */
	public static function sanitize_fields( $fields ) {
		$clean = array();
		$types = self::field_types();
		$used  = array();
		foreach ( (array) $fields as $f ) {
			if ( empty( $f['type'] ) || ! isset( $types[ $f['type'] ] ) ) {
				continue;
			}
			$id = sanitize_key( isset( $f['id'] ) ? $f['id'] : '' );
			if ( ! $id || isset( $used[ $id ] ) ) {
				$id = sanitize_key( $f['type'] . '_' . wp_generate_password( 6, false, false ) );
			}
			$used[ $id ] = 1;
			$c           = array(
				'id'   => $id,
				'type' => $f['type'],
			);
			foreach ( $f as $k => $v ) {
				if ( in_array( $k, array( 'id', 'type' ), true ) ) {
					continue;
				}
				$k = sanitize_key( $k );
				if ( 'cond_rules' === $k ) {
					$c[ $k ] = self::sanitize_rules( $v );
				} elseif ( in_array( $k, array( 'content', 'consent_text', 'description' ), true ) ) {
					$c[ $k ] = wp_kses_post( $v );
				} elseif ( in_array( $k, array( 'options', 'prefix_options' ), true ) ) {
					$c[ $k ] = sanitize_textarea_field( $v );
				} elseif ( is_scalar( $v ) ) {
					$c[ $k ] = sanitize_text_field( (string) $v );
				}
			}
			$clean[] = $c;
		}
		return $clean;
	}

	/**
	 * Sanitize notifications.
	 *
	 * @param mixed $notifications The $notifications value.
	 */
	public static function sanitize_notifications( $notifications ) {
		$out = array();
		foreach ( (array) $notifications as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			$n = wp_parse_args( $n, self::notification_defaults() );
			$c = array();
			foreach ( self::notification_defaults() as $k => $def ) {
				$v = $n[ $k ];
				if ( 'routes' === $k ) {
					$c[ $k ] = self::sanitize_rules( $v, true );
				} elseif ( 'cond_rules' === $k ) {
					$c[ $k ] = self::sanitize_rules( $v );
				} elseif ( 'body' === $k ) {
					$c[ $k ] = wp_kses_post( $v );
				} elseif ( 'recipients' === $k || 'cc' === $k || 'bcc' === $k ) {
					$c[ $k ] = sanitize_textarea_field( $v );
				} else {
					$c[ $k ] = sanitize_text_field( (string) $v );
				}
			}
			if ( ! $c['id'] ) {
				$c['id'] = 'n' . wp_generate_password( 6, false, false );
			}
			$c['id'] = sanitize_key( $c['id'] );
			$out[]   = $c;
		}
		return $out;
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in The $in value.
	 */
	public static function sanitize_settings( $in ) {
		$defaults = self::default_settings();
		$out      = array();
		foreach ( $defaults as $k => $def ) {
			$v = isset( $in[ $k ] ) ? wp_unslash( $in[ $k ] ) : '';
			if ( in_array( $k, array( 'success_message', 'closed_message' ), true ) ) {
				$out[ $k ] = wp_kses_post( $v );
			} elseif ( in_array( $k, array( 'redirect_url', 'webhook_url' ), true ) ) {
				$out[ $k ] = esc_url_raw( $v );
			} elseif ( 'accent_color' === $k ) {
				$out[ $k ] = sanitize_hex_color( $v ) ? sanitize_hex_color( $v ) : $def;
			} elseif ( 'custom_css' === $k ) {
				$out[ $k ] = wp_strip_all_tags( $v );
			} elseif ( in_array( $k, array( 'redirect_page', 'entry_limit' ), true ) ) {
				$out[ $k ] = '' === $v ? '' : (string) absint( $v );
			} else {
				$out[ $k ] = sanitize_text_field( $v );
			}
		}
		return $out;
	}

	/**
	 * Splits newline-separated options into a clean array.
	 *
	 * @param mixed $str The $str value.
	 */
	public static function options_list( $str ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $str );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Operators.
	 */
	public static function operators() {
		return array(
			'is'           => __( 'is', 'e-signature-form-builder' ),
			'is_not'       => __( 'is not', 'e-signature-form-builder' ),
			'contains'     => __( 'contains', 'e-signature-form-builder' ),
			'not_contains' => __( 'does not contain', 'e-signature-form-builder' ),
			'starts'       => __( 'starts with', 'e-signature-form-builder' ),
			'ends'         => __( 'ends with', 'e-signature-form-builder' ),
			'gt'           => __( 'is greater than', 'e-signature-form-builder' ),
			'lt'           => __( 'is less than', 'e-signature-form-builder' ),
			'empty'        => __( 'is empty', 'e-signature-form-builder' ),
			'not_empty'    => __( 'is not empty', 'e-signature-form-builder' ),
		);
	}

	/**
	 * Same logic as front.js matchRule(): case-insensitive compare.
	 *
	 * @param mixed $actual The $actual value.
	 * @param mixed $op The $op value.
	 * @param mixed $expected The $expected value.
	 */
	public static function match_rule( $actual, $op, $expected ) {
		$a = strtolower( trim( (string) $actual ) );
		$e = strtolower( trim( (string) $expected ) );
		switch ( $op ) {
			case 'is':
				return $a === $e || in_array( $e, array_map( 'trim', explode( ',', $a ) ), true );
			case 'is_not':
				return ! ( $a === $e || in_array( $e, array_map( 'trim', explode( ',', $a ) ), true ) );
			case 'contains':
				return '' !== $e && false !== strpos( $a, $e );
			case 'not_contains':
				return '' === $e || false === strpos( $a, $e );
			case 'starts':
				return '' !== $e && 0 === strpos( $a, $e );
			case 'ends':
				return '' !== $e && substr( $a, -strlen( $e ) ) === $e;
			case 'gt':
				return is_numeric( $a ) && is_numeric( $e ) && (float) $a > (float) $e;
			case 'lt':
				return is_numeric( $a ) && is_numeric( $e ) && (float) $a < (float) $e;
			case 'empty':
				return '' === $a;
			case 'not_empty':
				return '' !== $a;
		}
		return false;
	}

	/**
	 * Evaluates rule set against a value lookup.
	 *
	 * @param array    $rules  [{field, op, value}].
	 * @param string   $logic  all|any.
	 * @param callable $get    fn( field_id ) => string value.
	 */
	public static function rules_pass( $rules, $logic, $get ) {
		if ( ! $rules ) {
			return true;
		}
		$results = array();
		foreach ( $rules as $r ) {
			$results[] = self::match_rule( call_user_func( $get, $r['field'] ), $r['op'], $r['value'] );
		}
		return 'any' === $logic ? in_array( true, $results, true ) : ! in_array( false, $results, true );
	}

	/**
	 * Is the form open right now? Returns '' when open, otherwise the closed message.
	 *
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $s The $s value.
	 */
	public static function availability( $form_id, $s ) {
		$now = time();
		if ( ! empty( $s['open_date'] ) && strtotime( $s['open_date'] ) && $now < strtotime( $s['open_date'] ) ) {
			return $s['closed_message'];
		}
		if ( ! empty( $s['close_date'] ) && strtotime( $s['close_date'] ) && $now > strtotime( $s['close_date'] ) ) {
			return $s['closed_message'];
		}
		if ( ! empty( $s['entry_limit'] ) && ESF_DB::count_entries( $form_id ) >= (int) $s['entry_limit'] ) {
			return $s['closed_message'];
		}
		return '';
	}

	/**
	 * Resolves the redirect target ('' when the form shows a message).
	 *
	 * @param mixed $s The $s value.
	 */
	public static function redirect_target( $s ) {
		if ( 'redirect' !== $s['after_submit'] ) {
			return '';
		}
		if ( ! empty( $s['redirect_page'] ) && get_post_status( (int) $s['redirect_page'] ) ) {
			return get_permalink( (int) $s['redirect_page'] );
		}
		return $s['redirect_url'];
	}
}
