<?php
/**
 * AJAX and form-post submission handling.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX submission handler with full server-side validation.
 */
class ESF_Submit {

	const BLOCKED_EXT = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'phps', 'pht', 'cgi', 'pl', 'py', 'sh', 'exe', 'js', 'html', 'htm', 'svg', 'shtml', 'asp', 'aspx', 'jsp', 'htaccess' );

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'wp_ajax_esf_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_esf_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_esf_nonce', array( __CLASS__, 'nonce' ) );
		add_action( 'esf_run_job', array( __CLASS__, 'run_job' ) );
		// Plain (no-JavaScript) form posts go through admin-post.php.
		add_action( 'admin_post_esf_submit', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_esf_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_esf_nonce', array( __CLASS__, 'nonce' ) );
	}

	/**
	 * Nonce.
	 */
	public static function nonce() {
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
		self::reply_success( array( 'nonce' => wp_create_nonce( 'esf_submit_' . $form_id ) ) );
	}

	/**
	 * Client ip.
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Verifies reCAPTCHA v2/v3, hCaptcha or Turnstile.
	 *
	 * @param mixed $type The $type value.
	 */
	private static function verify_captcha( $type ) {
		$cfg = array(
			'recaptcha_v2' => array( 'https://www.google.com/recaptcha/api/siteverify', 'recaptcha_v2_secret', 'g-recaptcha-response' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Provider verification API called server-side; not asset offloading.
			'recaptcha_v3' => array( 'https://www.google.com/recaptcha/api/siteverify', 'recaptcha_v3_secret', 'g-recaptcha-response' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Provider verification API called server-side; not asset offloading.
			'hcaptcha'     => array( 'https://api.hcaptcha.com/siteverify', 'hcaptcha_secret', 'h-captcha-response' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Provider verification API called server-side; not asset offloading.
			'turnstile'    => array( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'turnstile_secret', 'cf-turnstile-response' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Provider verification API called server-side; not asset offloading.
		);
		if ( ! isset( $cfg[ $type ] ) || ! ESF_Render::captcha_config( $type ) ) {
			return true; // Not configured: do not block submissions.
		}
		list( $url, $secret_key, $field ) = $cfg[ $type ];
		$token                            = esf_request( $field, 'POST' ); // Verified by the captcha provider below.
		if ( '' === $token ) {
			return false;
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => esf_option( $secret_key ),
					'response' => $token,
					'remoteip' => self::client_ip(),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['success'] ) ) {
			return false;
		}
		if ( 'recaptcha_v3' === $type && isset( $body['score'] ) ) {
			return (float) $body['score'] >= (float) esf_option( 'recaptcha_v3_score', 0.5 );
		}
		return true;
	}

	/**
	 * Flat string value of a submitted field (mirrors front.js fieldValue()).
	 *
	 * @param mixed $f The $f value.
	 * @param mixed $raw The $raw value.
	 */
	private static function raw_string( $f, $raw ) {
		if ( 'consent' === $f['type'] ) {
			return ! empty( $raw ) ? 'checked' : '';
		}
		if ( 'name' === $f['type'] ) {
			return is_array( $raw ) ? (string) ( isset( $raw['name'] ) ? $raw['name'] : '' ) : (string) $raw;
		}
		if ( is_array( $raw ) ) {
			return implode(
				', ',
				array_filter(
					array_map(
						'strval',
						array_map(
							function ( $v ) {
								return is_array( $v ) ? '' : $v;
							},
							$raw
						)
					),
					'strlen'
				)
			);
		}
		return (string) $raw;
	}

	/**
	 * Field ids hidden by conditional logic for this submission.
	 *
	 * @param mixed $fields The $fields value.
	 * @param mixed $input The $input value.
	 */
	public static function hidden_fields( $fields, $input ) {
		$hidden = array();
		$by_id  = array();
		foreach ( $fields as $f ) {
			$by_id[ $f['id'] ] = $f;
		}
		for ( $pass = 0; $pass < 2; $pass++ ) {
			$get = function ( $fid ) use ( $by_id, $input, &$hidden ) {
				if ( isset( $hidden[ $fid ] ) || ! isset( $by_id[ $fid ] ) ) {
					return '';
				}
				return self::raw_string( $by_id[ $fid ], isset( $input[ $fid ] ) ? $input[ $fid ] : '' );
			};
			foreach ( $fields as $f ) {
				if ( empty( $f['cond_enabled'] ) || empty( $f['cond_rules'] ) ) {
					continue;
				}
				$ok   = ESF_Forms::rules_pass( $f['cond_rules'], isset( $f['cond_logic'] ) ? $f['cond_logic'] : 'all', $get );
				$show = ( isset( $f['cond_action'] ) && 'hide' === $f['cond_action'] ) ? ! $ok : $ok;
				if ( $show ) {
					unset( $hidden[ $f['id'] ] );
				} else {
					$hidden[ $f['id'] ] = true;
				}
			}
		}
		return $hidden;
	}

	/**
	 * Form id of the submission being handled (used for plain-post redirects).
	 *
	 * @var int
	 */
	private static $form_id = 0;

	/**
	 * Is plain.
	 */
	private static function is_plain() {
		return ! wp_doing_ajax();
	}

	/**
	 * Success reply: JSON for AJAX, redirect for plain posts. Always exits.
	 *
	 * @param mixed $data The $data value.
	 */
	public static function reply_success( $data ) {
		if ( ! self::is_plain() ) {
			$body = wp_json_encode(
				array(
					'success' => true,
					'data'    => $data,
				)
			);
			nocache_headers();
			header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
			header( 'Content-Length: ' . strlen( $body ) );
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
			self::end_response();
		}
		if ( ! empty( $data['redirect'] ) ) {
			header( 'Content-Length: 0' );
			wp_redirect( esc_url_raw( $data['redirect'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- admin-set URL.
			self::end_response();
		}
		$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$url  = add_query_arg( 'esf_done', self::$form_id, remove_query_arg( 'esf_done', $back ) );
		header( 'Content-Length: 0' );
		wp_safe_redirect( $url );
		self::end_response();
	}

	/**
	 * Queues the emails and webhook to run after the visitor's reply.
	 * A WP-Cron event one minute later is the backup if the request ends before the job runs.
	 *
	 * @param int   $form_id  Form ID.
	 * @param int   $entry_id Entry ID.
	 * @param array $data     Submitted data.
	 * @param array $settings Form settings.
	 */
	private static function deliver_later( $form_id, $entry_id, $data, $settings ) {
		$token = wp_generate_password( 32, false, false );
		set_transient(
			'esf_job_' . $token,
			array(
				'form_id'  => (int) $form_id,
				'entry_id' => (int) $entry_id,
				'data'     => $data,
				'settings' => $settings,
			),
			10 * MINUTE_IN_SECONDS
		);
		// WordPress runs the job as soon as possible, with a backup one minute later.
		// Whichever runs first claims the job, so each submission is sent once.
		wp_schedule_single_event( time(), 'esf_run_job', array( $token ) );
		wp_schedule_single_event( time() + 60, 'esf_run_job', array( $token ) );
		spawn_cron();
	}

	/**
	 * Sends the emails and webhook for one submission. Runs once per token.
	 *
	 * @param string $token Job token.
	 */
	public static function run_job( $token ) {
		$key = 'esf_job_' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $token ); // Tokens are letters and digits; case matters.
		$job = get_transient( $key );
		if ( ! is_array( $job ) ) {
			return;
		}
		delete_transient( $key );
		ignore_user_abort( true );
		try {
			$mail = ESF_Mailer::send_notifications( $job['form_id'], $job['entry_id'], $job['data'], $job['settings'] );
			if ( $job['entry_id'] ) {
				ESF_DB::update_entry( $job['entry_id'], array( 'mail_status' => substr( $mail, 0, 250 ) ) );
			}
			if ( ! empty( $job['settings']['webhook_url'] ) ) {
				self::webhook( $job['settings']['webhook_url'], $job['form_id'], $job['entry_id'], $job['data'] );
			}
			do_action( 'esf_after_submit', $job['form_id'], $job['entry_id'], $job['data'] );
		} catch ( \Throwable $e ) {
			ESF_Mailer::log_failure( $e->getMessage() );
		}
	}

	/**
	 * Sends the complete reply (headers and body, with an exact Content-Length) to the browser,
	 * then exits. Emails run afterwards on shutdown, so the visitor never waits for them.
	 */
	private static function end_response() {
		ignore_user_abort( true ); // Keep going after the browser has its reply.
		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
		flush();
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		exit;
	}

	/**
	 * Error reply: JSON for AJAX, readable page for plain posts. Always exits.
	 *
	 * @param mixed $data The $data value.
	 * @param mixed $status The $status value.
	 */
	public static function reply_error( $data, $status = 400 ) {
		if ( ! self::is_plain() ) {
			wp_send_json_error( $data, $status );
		}
		$msg   = isset( $data['message'] ) ? $data['message'] : __( 'Something went wrong. Please try again.', 'signature-forms' );
		$items = '';
		if ( ! empty( $data['errors'] ) ) {
			foreach ( (array) $data['errors'] as $e ) {
				$items .= '<li>' . esc_html( $e ) . '</li>';
			}
			$items = '<ul>' . $items . '</ul>';
		}
		$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		wp_die(
			wp_kses_post( '<p>' . esc_html( $msg ) . '</p>' . $items . '<p><a href="' . esc_url( $back ) . '">' . esc_html__( '← Go back and fix the form', 'signature-forms' ) . '</a></p>' ),
			esc_html__( 'Form not sent', 'signature-forms' ),
			array(
				'response'  => (int) $status,
				'back_link' => false,
			)
		);
	}

	/**
	 * Handle.
	 */
	public static function handle() {
		$form_id       = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
		self::$form_id = $form_id;
		$form          = get_post( $form_id );
		if ( ! $form || ESF_Forms::CPT !== $form->post_type || 'publish' !== $form->post_status ) {
			self::reply_error( array( 'message' => __( 'This form is not available.', 'signature-forms' ) ), 404 );
		}
		if ( ! isset( $_POST['_esf_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_esf_nonce'] ) ), 'esf_submit_' . $form_id ) ) {
			self::reply_error(
				array(
					'code'    => 'nonce',
					'message' => __( 'Your session has expired. Please try again.', 'signature-forms' ),
				),
				403
			);
		}
		$settings = ESF_Forms::get_settings( $form_id );
		if ( ! empty( $settings['require_login'] ) && ! is_user_logged_in() ) {
			self::reply_error( array( 'message' => __( 'Please log in to submit this form.', 'signature-forms' ) ), 403 );
		}
		$closed = ESF_Forms::availability( $form_id, $settings );
		if ( $closed ) {
			self::reply_error( array( 'message' => wp_strip_all_tags( $closed ) ), 403 );
		}

		// Spam: honeypot + per-IP throttle.
		if ( ! empty( $settings['honeypot'] ) && '' !== esf_request( 'esf_website', 'POST' ) ) {
			self::reply_success( array( 'message' => wp_kses_post( wpautop( $settings['success_message'] ) ) ) );
		}
		$ip       = self::client_ip();
		$throttle = 'esf_rl_' . md5( $ip . '|' . $form_id );
		$count    = (int) get_transient( $throttle );
		if ( $count >= (int) apply_filters( 'esf_rate_limit', 5 ) ) {
			self::reply_error( array( 'message' => __( 'Too many submissions. Please wait a minute and try again.', 'signature-forms' ) ), 429 );
		}
		if ( 'none' !== $settings['captcha'] && ! self::verify_captcha( $settings['captcha'] ) ) {
			self::reply_error(
				array(
					'message' => __( 'Captcha verification failed. Please try again.', 'signature-forms' ),
					'errors'  => array( '_captcha' => __( 'Please complete the captcha.', 'signature-forms' ) ),
				),
				422
			);
		}

		$input   = isset( $_POST['esf'] ) && is_array( $_POST['esf'] ) ? wp_unslash( $_POST['esf'] ) : array(); // phpcs:ignore -- sanitized per field below.
		$methods = isset( $_POST['esf_sig_method'] ) && is_array( $_POST['esf_sig_method'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['esf_sig_method'] ) ) : array();
		$fields  = ESF_Forms::get_fields( $form_id );
		$hidden  = self::hidden_fields( $fields, $input );
		$errors  = array();
		$data    = array();
		$sigs    = array();
		$uploads = array();
		$group   = '';

		foreach ( $fields as $f ) {
			if ( 'section' === $f['type'] || 'page_break' === $f['type'] ) {
				if ( ! isset( $hidden[ $f['id'] ] ) ) {
					$group = isset( $f['label'] ) ? $f['label'] : '';
				}
				continue;
			}
			if ( in_array( $f['type'], ESF_Forms::display_only_types(), true ) || isset( $hidden[ $f['id'] ] ) ) {
				continue;
			}
			$fid      = $f['id'];
			$raw      = isset( $input[ $fid ] ) ? $input[ $fid ] : '';
			$required = ! empty( $f['required'] );
			$label    = isset( $f['label'] ) && '' !== $f['label'] ? $f['label'] : $fid;
			$value    = '';
			$extra    = array();
			$str      = is_string( $raw ) ? $raw : '';

			switch ( $f['type'] ) {
				case 'text':
				case 'hidden':
					$value = sanitize_text_field( $str );
					break;
				case 'select':
				case 'radio':
					$allowed = ESF_Forms::options_list( isset( $f['options'] ) ? $f['options'] : '' );
					if ( 'select' === $f['type'] && ! empty( $f['multiple'] ) ) {
						$vals  = array_values( array_intersect( array_map( 'sanitize_text_field', (array) $raw ), $allowed ) );
						$value = implode( ', ', $vals );
						break;
					}
					$value = sanitize_text_field( $str );
					if ( '' !== $value && ! in_array( $value, $allowed, true ) ) {
						$errors[ $fid ] = __( 'Please choose a valid option.', 'signature-forms' );
					}
					break;
				case 'textarea':
					$value = sanitize_textarea_field( $str );
					break;
				case 'email':
					$value = sanitize_email( $str );
					if ( '' !== trim( $str ) && ! is_email( $value ) ) {
						$errors[ $fid ] = __( 'Please enter a valid email address.', 'signature-forms' );
					}
					break;
				case 'url':
					$value = esc_url_raw( trim( $str ), array( 'http', 'https' ) );
					if ( '' !== trim( $str ) && ( '' === $value || ! wp_http_validate_url( $value ) ) ) {
						$errors[ $fid ] = __( 'Please enter a valid URL.', 'signature-forms' );
					}
					break;
				case 'phone':
					$value = sanitize_text_field( $str );
					if ( '' !== $value && ! preg_match( '/^\+?[0-9\s\-\(\)\.]{6,20}$/', $value ) ) {
						$errors[ $fid ] = __( 'Please enter a valid phone number.', 'signature-forms' );
					}
					break;
				case 'number':
					$value = trim( $str );
					if ( '' !== $value && ! is_numeric( $value ) ) {
						$errors[ $fid ] = __( 'Please enter a valid number.', 'signature-forms' );
					} elseif ( '' !== $value && ( ( isset( $f['min'] ) && '' !== $f['min'] && (float) $value < (float) $f['min'] ) || ( isset( $f['max'] ) && '' !== $f['max'] && (float) $value > (float) $f['max'] ) ) ) {
						$errors[ $fid ] = __( 'Number is out of the allowed range.', 'signature-forms' );
					}
					break;
				case 'time':
					$value = sanitize_text_field( $str );
					if ( '' !== $value && ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value ) ) {
						$errors[ $fid ] = __( 'Please enter a valid time.', 'signature-forms' );
					} elseif ( '' !== $value ) {
						$extra['iso'] = $value;
						$value        = gmdate( get_option( 'time_format', 'g:i a' ), strtotime( '2000-01-01 ' . $value ) );
					}
					break;
				case 'checkbox':
					$allowed = ESF_Forms::options_list( isset( $f['options'] ) ? $f['options'] : '' );
					$vals    = array_values( array_intersect( array_map( 'sanitize_text_field', (array) $raw ), $allowed ) );
					$value   = implode( ', ', $vals );
					break;
				case 'date':
					$value = sanitize_text_field( $str );
					if ( '' !== $value ) {
						$dt = DateTime::createFromFormat( 'Y-m-d', $value );
						if ( ! $dt || $dt->format( 'Y-m-d' ) !== $value ) {
							$errors[ $fid ] = __( 'Please enter a valid date.', 'signature-forms' );
						} else {
							$extra['iso'] = $value;
							$value        = $dt->format( ! empty( $f['date_format'] ) ? $f['date_format'] : 'd-m-Y' );
						}
					}
					break;
				case 'name':
					$raw    = is_array( $raw ) ? $raw : array( 'name' => $raw );
					$prefix = isset( $raw['prefix'] ) ? sanitize_text_field( $raw['prefix'] ) : '';
					$nm     = isset( $raw['name'] ) ? sanitize_text_field( $raw['name'] ) : '';
					if ( $prefix && ! in_array( $prefix, ESF_Forms::options_list( isset( $f['prefix_options'] ) ? $f['prefix_options'] : '' ), true ) ) {
						$prefix = '';
					}
					$extra = array(
						'prefix' => $prefix,
						'name'   => $nm,
					);
					$value = '' === $nm ? '' : trim( $prefix . ' ' . $nm );
					$str   = $nm;
					break;
				case 'address':
					$raw   = is_array( $raw ) ? $raw : array();
					$parts = array();
					foreach ( array( 'street', 'line2', 'city', 'state', 'postal', 'country' ) as $k ) {
						if ( isset( $raw[ $k ] ) && is_string( $raw[ $k ] ) && '' !== trim( $raw[ $k ] ) ) {
							$parts[ $k ] = sanitize_text_field( $raw[ $k ] );
						}
					}
					$extra = $parts;
					$value = implode( ', ', $parts );
					if ( $required && empty( $parts['street'] ) && ( ! isset( $f['show_street'] ) || ! empty( $f['show_street'] ) ) ) {
						$value = '';
					}
					break;
				case 'consent':
					$value = ! empty( $raw ) ? __( 'Agreed', 'signature-forms' ) : '';
					break;
				case 'signature':
					if ( '' !== $str ) {
						$png = self::decode_signature( $str );
						if ( false === $png ) {
							$errors[ $fid ] = __( 'The signature could not be read. Please sign again.', 'signature-forms' );
						} else {
							$sigs[ $fid ] = $png;
							$value        = 'signed';
							$m            = isset( $methods[ $fid ] ) && in_array( $methods[ $fid ], array( 'draw', 'type', 'upload' ), true ) ? $methods[ $fid ] : 'draw';
							$extra        = array( 'method' => $m );
						}
					}
					break;
				case 'upload':
					$res = self::collect_upload( $f );
					if ( is_wp_error( $res ) ) {
						$errors[ $fid ] = $res->get_error_message();
					} elseif ( $res ) {
						$uploads[ $fid ] = $res;
						$value           = 'pending';
					}
					break;
			}

			// Length limits for free-text fields.
			if ( ! isset( $errors[ $fid ] ) && '' !== $value && in_array( $f['type'], array( 'text', 'textarea', 'name' ), true ) ) {
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $str ) : strlen( $str );
				if ( ! empty( $f['minlength'] ) && $len < (int) $f['minlength'] ) {
					/* translators: %d: number of characters */
					$errors[ $fid ] = sprintf( __( 'Please enter at least %d characters.', 'signature-forms' ), (int) $f['minlength'] );
				} elseif ( ! empty( $f['maxlength'] ) && $len > (int) $f['maxlength'] ) {
					/* translators: %d: number of characters */
					$errors[ $fid ] = sprintf( __( 'Please enter no more than %d characters.', 'signature-forms' ), (int) $f['maxlength'] );
				}
			}

			if ( $required && '' === $value && ! isset( $errors[ $fid ] ) ) {
				if ( 'consent' === $f['type'] ) {
					$errors[ $fid ] = __( 'You must agree to continue.', 'signature-forms' );
				} elseif ( 'signature' === $f['type'] ) {
					$errors[ $fid ] = __( 'Please provide your signature.', 'signature-forms' );
				} else {
					$errors[ $fid ] = __( 'This field is required.', 'signature-forms' );
				}
			}

			$data[ $fid ] = array_merge(
				array(
					'label'   => $label,
					'type'    => $f['type'],
					'value'   => $value,
					'section' => $group,
				),
				$extra ? array( 'parts' => $extra ) : array()
			);
		}

		$errors = apply_filters( 'esf_validate', $errors, $data, $form_id );
		if ( $errors ) {
			self::reply_error(
				array(
					'message' => __( 'Please correct the highlighted fields.', 'signature-forms' ),
					'errors'  => $errors,
				),
				422
			);
		}

		set_transient( $throttle, $count + 1, MINUTE_IN_SECONDS );

		// Persist signatures as PNG files with unguessable names.
		if ( $sigs ) {
			ESF_DB::protect_dir( ESF_DB::upload_dir()['dir'] );
			$dir = ESF_DB::upload_dir();
			foreach ( $sigs as $fid => $png ) {
				$file = 'sig-' . $form_id . '-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 20, false, false ) . '.png';
				if ( ESF_DB::write_file( $dir['dir'] . '/' . $file, $png ) ) {
					$data[ $fid ]['file']  = $file;
					$data[ $fid ]['value'] = $dir['url'] . '/' . $file;
				}
			}
		}
		// Persist uploaded files.
		foreach ( $uploads as $fid => $files ) {
			$saved                 = self::store_uploads( $form_id, $files );
			$data[ $fid ]['files'] = wp_list_pluck( $saved, 'rel' );
			$data[ $fid ]['value'] = implode( "\n", wp_list_pluck( $saved, 'url' ) );
		}

		$page_url = esc_url_raw( esf_request( 'page_url', 'POST' ) );
		$entry_id = 0;
		if ( ! empty( $settings['store_entries'] ) ) {
			$entry_id = ESF_DB::insert_entry(
				$form_id,
				$data,
				array(
					'ip'       => $ip,
					'ua'       => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
					'page_url' => $page_url,
				)
			);
		}

		// The visitor gets their reply straight away; emails and the webhook run in the background,
		// so a slow mail server can never leave the form stuck on "Sending…".
		self::deliver_later( $form_id, $entry_id, $data, $settings );

		self::reply_success(
			array(
				'message'  => wp_kses_post( wpautop( ESF_Mailer::replace_tags( $settings['success_message'], $form_id, $entry_id, $data, true ) ) ),
				'redirect' => ESF_Forms::redirect_target( $settings ) ? ESF_Mailer::replace_tags( ESF_Forms::redirect_target( $settings ), $form_id, $entry_id, $data, false, true ) : '',
				'entry_id' => $entry_id,
			)
		);
	}

	/**
	 * Validates the $_FILES entries for an upload field. Returns array|WP_Error.
	 *
	 * @param mixed $f The $f value.
	 */
	private static function collect_upload( $f ) {
		$fid = $f['id'];
		if ( empty( $_FILES['esf_files']['name'][ $fid ] ) ) { // phpcs:ignore
			return array();
		}
		$names   = (array) $_FILES['esf_files']['name'][ $fid ]; // phpcs:ignore
		$tmp     = (array) $_FILES['esf_files']['tmp_name'][ $fid ]; // phpcs:ignore
		$sizes   = (array) $_FILES['esf_files']['size'][ $fid ]; // phpcs:ignore
		$errs    = (array) $_FILES['esf_files']['error'][ $fid ]; // phpcs:ignore
		$allowed = array_filter( array_map( 'trim', explode( ',', strtolower( ! empty( $f['file_types'] ) ? $f['file_types'] : 'pdf,jpg,jpeg,png,doc,docx' ) ) ) );
		$allowed = array_diff( $allowed, self::BLOCKED_EXT );
		$max     = ( ! empty( $f['max_size'] ) ? (float) $f['max_size'] : 5 ) * MB_IN_BYTES;
		$max_n   = ! empty( $f['multiple'] ) ? ( ! empty( $f['max_files'] ) ? absint( $f['max_files'] ) : 5 ) : 1;
		$out     = array();
		foreach ( $names as $i => $n ) {
			if ( '' === $n || ( isset( $errs[ $i ] ) && UPLOAD_ERR_NO_FILE === (int) $errs[ $i ] ) ) {
				continue;
			}
			if ( UPLOAD_ERR_OK !== (int) $errs[ $i ] || ! is_uploaded_file( $tmp[ $i ] ) ) {
				return new WP_Error( 'upload', __( 'The file could not be uploaded. Please try again.', 'signature-forms' ) );
			}
			$name  = sanitize_file_name( $n );
			$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$check = wp_check_filetype_and_ext( $tmp[ $i ], $name );
			if ( ! in_array( $ext, $allowed, true ) || empty( $check['ext'] ) || ! in_array( strtolower( $check['ext'] ), $allowed, true ) ) {
				return new WP_Error( 'upload', __( 'This file type is not allowed.', 'signature-forms' ) );
			}
			if ( (int) $sizes[ $i ] > $max ) {
				/* translators: %s: size in MB */
				return new WP_Error( 'upload', sprintf( __( 'File is too large. Maximum size is %s MB.', 'signature-forms' ), $max / MB_IN_BYTES ) );
			}
			$out[] = array(
				'tmp'  => $tmp[ $i ],
				'name' => $name,
			);
		}
		if ( count( $out ) > $max_n ) {
			/* translators: %d: number of files */
			return new WP_Error( 'upload', sprintf( __( 'You can upload up to %d files.', 'signature-forms' ), $max_n ) );
		}
		return $out;
	}

	/**
	 * Moves validated uploads into the protected files folder.
	 *
	 * @return array<int, array{rel: string, url: string, path: string}>
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $files The $files value.
	 */
	private static function store_uploads( $form_id, $files ) {
		$up   = wp_upload_dir();
		$root = ESF_DB::upload_dir()['root'];
		$sub  = 'esign-forms/files/' . gmdate( 'Y/m' );
		$dir  = trailingslashit( $up['basedir'] ) . $sub;
		$out  = array();
		$fs   = ESF_DB::fs();
		if ( ! $fs ) {
			return $out;
		}
		ESF_DB::protect_dir( $root . '/files' );
		ESF_DB::protect_dir( $dir );
		foreach ( $files as $f ) {
			$name = wp_generate_password( 12, false, false ) . '-' . $f['name'];
			$name = wp_unique_filename( $dir, $name );
			if ( $fs->move( $f['tmp'], $dir . '/' . $name, true ) ) {
				$out[] = array(
					'rel'  => $sub . '/' . $name,
					'url'  => trailingslashit( $up['baseurl'] ) . $sub . '/' . $name,
					'path' => $dir . '/' . $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Webhook.
	 *
	 * @param mixed $url The $url value.

	 * @param mixed $form_id The $form_id value.

	 * @param mixed $entry_id The $entry_id value.

	 * @param mixed $data The $data value.
	 */
	private static function webhook( $url, $form_id, $entry_id, $data ) {
		$fields = array();
		foreach ( $data as $fid => $d ) {
			$fields[ $fid ] = $d['value'];
		}
		wp_remote_post(
			$url,
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'form_id'   => $form_id,
						'form_name' => get_the_title( $form_id ),
						'entry_id'  => $entry_id,
						'submitted' => current_time( 'c' ),
						'fields'    => $fields,
						'labels'    => wp_list_pluck( $data, 'label' ),
					)
				),
			)
		);
	}

	/**
	 * Validates a data:image/png;base64 string and returns raw PNG bytes.
	 *
	 * @param mixed $raw The $raw value.
	 */
	public static function decode_signature( $raw ) {
		if ( 0 !== strpos( $raw, 'data:image/png;base64,' ) ) {
			return false;
		}
		$b64 = substr( $raw, strlen( 'data:image/png;base64,' ) );
		if ( strlen( $b64 ) > 4 * MB_IN_BYTES ) {
			return false;
		}
		$bin = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes a PNG data URL from the signature pad; validated as a PNG below.
		if ( false === $bin || "\x89PNG\r\n\x1a\n" !== substr( $bin, 0, 8 ) ) {
			return false;
		}
		if ( function_exists( 'getimagesizefromstring' ) ) {
			$info = getimagesizefromstring( $bin );
			if ( ! $info || IMAGETYPE_PNG !== $info[2] ) {
				return false;
			}
		}
		return $bin;
	}
}
