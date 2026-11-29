<?php
/**
 * Sends notification emails.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Email notifications. Uses wp_mail() (works with any SMTP plugin), with an optional
 * built-in SMTP connection, branded HTML template, signature embedded inline (CID),
 * multiple notifications per form, email routing, conditions and attachments.
 */
class ESF_Mailer {

	/**
	 * Signature images to embed inline, keyed by CID.
	 *
	 * @var array
	 */
	private static $embeds = array();
	/**
	 * True while a notification is being sent.
	 *
	 * @var bool
	 */
	private static $sending = false;
	/**
	 * Last error message from wp_mail().
	 *
	 * @var string
	 */
	private static $last_error = '';
	/**
	 * PDFs built during this request.
	 *
	 * @var array
	 */
	private static $pdf_cache = array();

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'phpmailer_init' ), 20 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
		add_action( 'esf_retry_mail', array( __CLASS__, 'retry' ), 10, 3 );
	}

	/**
	 * Capture error.
	 *
	 * @param mixed $wp_error The $wp_error value.
	 */
	public static function capture_error( $wp_error ) {
		if ( self::$sending && is_wp_error( $wp_error ) ) {
			self::$last_error = $wp_error->get_error_message();
		}
	}

	// PHPMailer uses its own CamelCase property names; they are not ours to rename.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	/**
	 * Phpmailer init.
	 *
	 * @param mixed $phpmailer The $phpmailer value.
	 */
	public static function phpmailer_init( $phpmailer ) {
		if ( esf_option( 'smtp_enabled' ) && ( self::$sending || esf_option( 'smtp_all_mail' ) ) ) {
			$phpmailer->isSMTP();
			$phpmailer->Timeout     = 20; // Do not wait long on an unresponsive mail server.
			$phpmailer->Host        = esf_option( 'smtp_host' );
			$phpmailer->Port        = (int) esf_option( 'smtp_port', 587 );
			$secure                 = esf_option( 'smtp_secure', 'tls' );
			$phpmailer->SMTPSecure  = 'none' === $secure ? '' : $secure;
			$phpmailer->SMTPAutoTLS = 'none' !== $secure;
			$user                   = esf_option( 'smtp_user' );
			$phpmailer->SMTPAuth    = (bool) $user;
			if ( $user ) {
				$phpmailer->Username = $user;
				$phpmailer->Password = esf_option( 'smtp_pass' );
			}
		}
		if ( ! self::$sending ) {
			return;
		}
		foreach ( self::$embeds as $cid => $path ) {
			if ( file_exists( $path ) ) {
				$phpmailer->addEmbeddedImage( $path, $cid, 'signature.png', 'base64', 'image/png' );
			}
		}
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	/**
	 * Value lookup used by routing & conditions (matches front-end semantics).
	 *
	 * @param mixed $data The $data value.
	 */
	private static function getter( $data ) {
		return function ( $fid ) use ( $data ) {
			if ( ! isset( $data[ $fid ] ) ) {
				return '';
			}
			$d = $data[ $fid ];
			if ( 'consent' === $d['type'] ) {
				return '' !== $d['value'] ? 'checked' : '';
			}
			if ( 'name' === $d['type'] && isset( $d['parts']['name'] ) ) {
				return $d['parts']['name'];
			}
			if ( isset( $d['parts']['iso'] ) ) {
				return $d['parts']['iso'];
			}
			return $d['value'];
		};
	}

	/**
	 * Resolves the recipient list for a notification (routing → matching routes, else default).
	 *
	 * @param mixed $n The $n value.
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $entry_id The $entry_id value.
	 * @param mixed $data The $data value.
	 */
	public static function recipients_for( $n, $form_id, $entry_id, $data ) {
		$list = '';
		if ( ! empty( $n['routing'] ) && ! empty( $n['routes'] ) ) {
			$get = self::getter( $data );
			foreach ( $n['routes'] as $r ) {
				if ( ESF_Forms::match_rule( $get( $r['field'] ), $r['op'], $r['value'] ) ) {
					$list .= ',' . $r['to'];
				}
			}
		}
		if ( '' === trim( $list, ', ' ) ) {
			$list = $n['recipients'];
		}
		return self::parse_recipients( self::replace_tags( $list, $form_id, $entry_id, $data, false ) );
	}

	/**
	 * Sends every enabled notification for the form. Returns a short status for the entry log.
	 *
	 * If no email reaches the team (notification off, conditions not met or sending failed),
	 * a backup copy goes to the backup recipients from Settings. Failed emails are retried
	 * automatically later.
	 *
	 * @param int        $form_id  Form ID.
	 * @param int        $entry_id Entry ID (0 when entries are not stored).
	 * @param array      $data     Submitted data.
	 * @param array      $settings Form settings.
	 * @param array|null $only     Notification keys to send (retries); null sends all.
	 * @param int        $attempt  Retry number; 0 for the first send.
	 * @return string
	 */
	public static function send_notifications( $form_id, $entry_id, $data, $settings, $only = null, $attempt = 0 ) {
		$status     = array();
		$failed     = array();
		$team_sent  = false;
		$submitters = self::submitter_emails( $data );
		$get        = self::getter( $data );
		foreach ( ESF_Forms::get_notifications( $form_id ) as $n ) {
			$key = self::notification_key( $n );
			if ( null !== $only && ! in_array( $key, $only, true ) ) {
				continue;
			}
			if ( empty( $n['enabled'] ) ) {
				continue;
			}
			if ( ! empty( $n['cond_enabled'] ) && ! empty( $n['cond_rules'] ) ) {
				$pass = ESF_Forms::rules_pass( $n['cond_rules'], $n['cond_logic'], $get );
				$send = 'skip' === $n['cond_action'] ? ! $pass : $pass;
				if ( ! $send ) {
					$status[] = $n['name'] . ':skipped';
					continue;
				}
			}
			$to = self::recipients_for( $n, $form_id, $entry_id, $data );
			if ( ! $to ) {
				$status[] = $n['name'] . ':no recipient';
				continue;
			}
			try {
				$ok = self::send_notification( $n, $to, $form_id, $entry_id, $data, $settings );
			} catch ( \Throwable $e ) {
				$ok               = false;
				self::$last_error = $e->getMessage();
				self::$sending    = false;
			}
			if ( $ok && array_diff( array_map( 'strtolower', $to ), $submitters ) ) {
				$team_sent = true;
			}
			if ( ! $ok ) {
				$failed[] = $key;
			}
			$status[] = $n['name'] . ':' . ( $ok ? 'sent(' . count( $to ) . ')' : 'failed (' . self::$last_error . ')' );
		}

		// Safety net: the team always hears about a new submission.
		$want_backup = null === $only ? ! $team_sent : in_array( '__backup', $only, true );
		if ( $want_backup ) {
			$backup = self::backup_recipients();
			if ( $backup ) {
				try {
					$ok = self::send_backup( $backup, $form_id, $entry_id, $data, $settings );
				} catch ( \Throwable $e ) {
					$ok               = false;
					self::$last_error = $e->getMessage();
					self::$sending    = false;
				}
				if ( ! $ok ) {
					$failed[] = '__backup';
				}
				$status[] = __( 'Backup to team', 'signature-forms' ) . ':' . ( $ok ? 'sent(' . count( $backup ) . ')' : 'failed (' . self::$last_error . ')' );
			}
		}

		self::track_failures( (int) $entry_id, $failed, (int) $attempt );
		return implode( '; ', $status );
	}

	/**
	 * Stable key for a notification (used by retries).
	 *
	 * @param array $n Notification.
	 * @return string
	 */
	public static function notification_key( $n ) {
		return ! empty( $n['id'] ) ? (string) $n['id'] : sanitize_key( isset( $n['name'] ) ? $n['name'] : '' );
	}

	/**
	 * Lower-case email addresses the visitor typed into the form.
	 *
	 * @param array $data Submitted data.
	 * @return string[]
	 */
	private static function submitter_emails( $data ) {
		$out = array();
		foreach ( (array) $data as $d ) {
			if ( isset( $d['type'], $d['value'] ) && 'email' === $d['type'] && is_email( $d['value'] ) ) {
				$out[] = strtolower( $d['value'] );
			}
		}
		return $out;
	}

	/**
	 * Backup recipients from Settings. Empty when the backup is turned off.
	 *
	 * @return string[]
	 */
	public static function backup_recipients() {
		if ( 'off' === esf_option( 'backup_mode', 'on' ) ) {
			return array();
		}
		$list = str_replace( '{admin_email}', (string) get_option( 'admin_email' ), (string) esf_option( 'backup_recipients', '{admin_email}' ) );
		return self::parse_recipients( $list );
	}

	/**
	 * Plain "new submission" email to the backup recipients.
	 *
	 * @param string[] $to       Recipients.
	 * @param int      $form_id  Form ID.
	 * @param int      $entry_id Entry ID.
	 * @param array    $data     Submitted data.
	 * @param array    $settings Form settings.
	 * @return bool
	 */
	private static function send_backup( $to, $form_id, $entry_id, $data, $settings ) {
		$title   = get_the_title( (int) $form_id );
		$subject = $entry_id
			/* translators: 1: form name, 2: entry number. */
			? sprintf( __( 'New submission: %1$s #%2$d', 'signature-forms' ), $title, $entry_id )
			/* translators: %s: form name. */
			: sprintf( __( 'New submission: %s', 'signature-forms' ), $title );
		$body = '<p>' . esc_html__( 'A new form submission was received. Here are the details.', 'signature-forms' ) . '</p>{all_non_empty_fields}';
		if ( $entry_id ) {
			$body .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=esf-entries&entry=' . (int) $entry_id ) ) . '">' . esc_html__( 'Open the entry in WordPress', 'signature-forms' ) . '</a></p>';
		}
		$headers    = array();
		$submitters = self::submitter_emails( $data );
		if ( $submitters ) {
			$headers[] = 'Reply-To: ' . $submitters[0];
		}
		$settings['_notification'] = __( 'Backup to team', 'signature-forms' );
		return self::send( $to, str_replace( array( '{', '}' ), '', $subject ), $body, $headers, array(), $form_id, $entry_id, $data, $settings );
	}

	/**
	 * Schedules retries for failed emails and keeps the admin alert list up to date.
	 *
	 * @param int      $entry_id Entry ID.
	 * @param string[] $failed   Keys of failed notifications.
	 * @param int      $attempt  Retry number just made.
	 */
	private static function track_failures( $entry_id, $failed, $attempt ) {
		if ( ! $entry_id ) {
			return;
		}
		$alerts = get_option( 'esf_mail_alert', array() );
		$alerts = is_array( $alerts ) ? $alerts : array();
		if ( ! $failed ) {
			if ( isset( $alerts[ $entry_id ] ) ) {
				unset( $alerts[ $entry_id ] );
				update_option( 'esf_mail_alert', $alerts, false );
			}
			return;
		}
		$delays = array( 10 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS );
		$final  = $attempt >= count( $delays );
		if ( ! $final ) {
			wp_schedule_single_event( time() + $delays[ $attempt ], 'esf_retry_mail', array( $entry_id, array_values( $failed ), $attempt + 1 ) );
		}
		$alerts[ $entry_id ] = array(
			'time'  => time(),
			'final' => $final,
		);
		update_option( 'esf_mail_alert', array_slice( $alerts, -50, null, true ), false );
	}

	/**
	 * Cron: sends the emails that failed earlier for an entry.
	 *
	 * @param int      $entry_id Entry ID.
	 * @param string[] $keys     Notification keys to resend.
	 * @param int      $attempt  Retry number.
	 */
	public static function retry( $entry_id, $keys, $attempt ) {
		$e = ESF_DB::get_entry( (int) $entry_id );
		if ( ! $e || ! is_array( $e->data ) ) {
			return;
		}
		$status = self::send_notifications( (int) $e->form_id, (int) $entry_id, $e->data, ESF_Forms::get_settings( (int) $e->form_id ), array_map( 'strval', (array) $keys ), (int) $attempt );
		/* translators: %d: retry number. */
		$line = sprintf( __( 'Retry %d', 'signature-forms' ), (int) $attempt ) . ' – ' . $status;
		ESF_DB::update_entry( (int) $entry_id, array( 'mail_status' => substr( $line, 0, 250 ) ) );
	}

	/**
	 * Send notification.
	 *
	 * @param mixed $n The $n value.

	 * @param mixed $to The $to value.

	 * @param mixed $form_id The $form_id value.

	 * @param mixed $entry_id The $entry_id value.

	 * @param mixed $data The $data value.

	 * @param mixed $settings The $settings value.
	 */
	public static function send_notification( $n, $to, $form_id, $entry_id, $data, $settings ) {
		$headers = array();
		foreach ( self::parse_recipients( self::replace_tags( $n['cc'], $form_id, $entry_id, $data, false ) ) as $cc ) {
			$headers[] = 'Cc: ' . $cc;
		}
		foreach ( self::parse_recipients( self::replace_tags( $n['bcc'], $form_id, $entry_id, $data, false ) ) as $bcc ) {
			$headers[] = 'Bcc: ' . $bcc;
		}
		$reply = self::parse_recipients( self::replace_tags( $n['reply_to'], $form_id, $entry_id, $data, false ) );
		if ( $reply ) {
			$headers[] = 'Reply-To: ' . $reply[0];
		}
		$from        = array(
			'name'  => '' !== $n['from_name'] ? self::replace_tags( $n['from_name'], $form_id, $entry_id, $data, false ) : '',
			'email' => '' !== $n['from_email'] ? sanitize_email( self::replace_tags( $n['from_email'], $form_id, $entry_id, $data, false ) ) : '',
		);
		$attachments = array();
		$up          = wp_upload_dir();
		foreach ( $data as $d ) {
			if ( ! empty( $n['attach_sig'] ) && 'signature' === $d['type'] && ! empty( $d['file'] ) ) {
				$attachments[] = ESF_DB::upload_dir()['dir'] . '/' . basename( $d['file'] );
			}
			if ( ! empty( $n['attach_files'] ) && 'upload' === $d['type'] && ! empty( $d['files'] ) ) {
				foreach ( (array) $d['files'] as $rel ) {
					$p = trailingslashit( $up['basedir'] ) . ltrim( str_replace( '..', '', $rel ), '/' );
					if ( file_exists( $p ) ) {
						$attachments[] = $p;
					}
				}
			}
		}
		if ( ! empty( $n['attach_pdf'] ) && ! empty( $settings['pdf_enabled'] ) && class_exists( 'ESF_PDF' ) ) {
			$key = $form_id . ':' . $entry_id . ':' . md5( wp_json_encode( $data ) );
			if ( ! isset( self::$pdf_cache[ $key ] ) ) {
				// A PDF problem must never stop the email itself.
				try {
					self::$pdf_cache[ $key ] = ESF_PDF::create_file(
						$form_id,
						$entry_id,
						$data,
						$settings,
						array(
							'ip'   => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
							'date' => wp_date( 'd-m-Y H:i' ),
						)
					);
				} catch ( \Throwable $e ) {
					self::$pdf_cache[ $key ] = '';
				}
			}
			if ( self::$pdf_cache[ $key ] ) {
				$attachments[] = self::$pdf_cache[ $key ];
			}
		}
		$settings['_notification'] = $n['name'];
		return self::send( $to, $n['subject'], $n['body'], $headers, $attachments, $form_id, $entry_id, $data, $settings, $from );
	}

	/**
	 * Records an unexpected error from background mail work.
	 *
	 * @param string $message Error text.
	 */
	public static function log_failure( $message ) {
		self::$last_error = (string) $message;
		self::$sending    = false;
		do_action( 'esf_mail_exception', $message );
	}

	/**
	 * Last error from the most recent send.
	 *
	 * @return string
	 */
	public static function last_error() {
		return self::$last_error;
	}

	/**
	 * Default sender address: noreply@ plus the site's own domain.
	 *
	 * Mail from a free webmail domain (Gmail, Yahoo) is often rejected when the
	 * web server sends it, so the site's own domain is used unless set otherwise.
	 *
	 * @return string
	 */
	public static function default_from_email() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', $host );
		if ( $host && is_email( 'noreply@' . $host ) ) {
			return 'noreply@' . $host;
		}
		return (string) get_option( 'admin_email' );
	}

	/**
	 * The sender address actually used: the setting if valid, otherwise the default.
	 *
	 * @return string
	 */
	public static function from_email() {
		$set = esf_option( 'from_email' );
		return is_email( $set ) ? $set : self::default_from_email();
	}

	/**
	 * Is the sender on the site's own domain?
	 *
	 * @return bool
	 */
	public static function from_matches_site() {
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$site = preg_replace( '/^www\./i', '', $site );
		$from = self::from_email();
		return $site && substr( strtolower( $from ), -strlen( '@' . $site ) ) === '@' . strtolower( $site );
	}

	/**
	 * Low-level send with HTML template + inline signature images.
	 *
	 * @param mixed $to The $to value.
	 * @param mixed $subject The $subject value.
	 * @param mixed $body The $body value.
	 * @param mixed $headers The $headers value.
	 * @param mixed $attachments The $attachments value.
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $entry_id The $entry_id value.
	 * @param mixed $data The $data value.
	 * @param mixed $settings The $settings value.
	 * @param mixed $from The $from value.
	 */
	public static function send( $to, $subject, $body, $headers, $attachments, $form_id, $entry_id, $data, $settings, $from = array() ) {
		self::$embeds     = array();
		self::$last_error = '';
		$sig_dir          = ESF_DB::upload_dir()['dir'];
		foreach ( $data as $fid => $d ) {
			if ( 'signature' === $d['type'] && ! empty( $d['file'] ) ) {
				self::$embeds[ 'esf-sig-' . $fid ] = $sig_dir . '/' . basename( $d['file'] );
			}
		}
		$attachments = is_array( $attachments ) ? array_values( array_unique( $attachments ) ) : array();

		$subject   = wp_strip_all_tags( html_entity_decode( self::replace_tags( $subject, $form_id, $entry_id, $data, false ), ENT_QUOTES ) );
		$subject   = trim( preg_replace( '/[\r\n]+/', ' ', $subject ) );
		$html      = self::wrap( self::replace_tags( $body, $form_id, $entry_id, $data, true ), $settings, $subject );
		$headers[] = 'Content-Type: text/html; charset=UTF-8';

		$from_email   = ! empty( $from['email'] ) && is_email( $from['email'] ) ? $from['email'] : self::from_email();
		$from_name    = ! empty( $from['name'] ) ? $from['name'] : esf_option( 'from_name', get_bloginfo( 'name' ) );
		$name_part    = str_replace( array( "\r", "\n", '<', '>', '"' ), '', wp_specialchars_decode( $from_name, ENT_QUOTES ) );
		$base_headers = $headers;
		if ( is_email( $from_email ) ) {
			$headers[] = 'From: ' . $name_part . ' <' . $from_email . '>';
		}

		self::$sending = true;
		$ok            = wp_mail( $to, $subject, $html, $headers, $attachments );
		self::$sending = false;

		// Many hosts refuse a sender that is not on the site's own domain. Retry once from the no-reply address so the message still arrives.
		$default_email = self::default_from_email();
		if ( ! $ok && is_email( $default_email ) && $default_email !== $from_email ) {
			self::$last_error = '';
			$sender_headers   = $base_headers;
			$sender_headers[] = 'From: ' . $name_part . ' <' . $default_email . '>';
			self::$sending    = true;
			$ok               = wp_mail( $to, $subject, $html, $sender_headers, $attachments );
			self::$sending    = false;
			if ( $ok ) {
				$from_email = $default_email;
			}
		}

		// Last resort: large or blocked attachments are a common reason for refusal. Send the email without them.
		if ( ! $ok && $attachments ) {
			$note             = '<p><em>' . esc_html__( 'The attachments could not be sent with this email. Open the entry in WordPress to see them.', 'signature-forms' ) . '</em></p>';
			$plain            = self::wrap( self::replace_tags( $body, $form_id, $entry_id, $data, true ) . $note, $settings, $subject );
			$send_from        = is_email( $default_email ) ? $default_email : $from_email;
			$retry_headers    = $base_headers;
			$retry_headers[]  = 'From: ' . $name_part . ' <' . $send_from . '>';
			$first_error      = self::$last_error;
			self::$last_error = '';
			self::$sending    = true;
			$ok               = wp_mail( $to, $subject, $plain, $retry_headers, array() );
			self::$sending    = false;
			if ( $ok ) {
				$from_email = $send_from;
			} elseif ( '' === self::$last_error ) {
				self::$last_error = $first_error;
			}
		}

		if ( ! $ok && '' === self::$last_error ) {
			self::$last_error = __( 'The mail server did not accept the message. Check the email settings.', 'signature-forms' );
		}
		ESF_DB::log_mail(
			array(
				'form_id'      => $form_id,
				'entry_id'     => $entry_id,
				'notification' => isset( $settings['_notification'] ) ? $settings['_notification'] : '',
				'recipients'   => implode( ', ', (array) $to ),
				'subject'      => $subject,
				'from_address' => $from_email,
				'ok'           => (bool) $ok,
				'error'        => $ok ? '' : self::$last_error,
				'method'       => esf_option( 'smtp_enabled' ) ? 'smtp' : 'mail',
			)
		);
		self::$embeds = array();
		return $ok;
	}

	/**
	 * Splits on comma, semicolon, whitespace or new line; keeps valid unique emails.
	 *
	 * @param mixed $str The $str value.
	 */
	public static function parse_recipients( $str ) {
		$out = array();
		foreach ( preg_split( '/[,;\s]+/', (string) $str ) as $e ) {
			$e = sanitize_email( trim( $e ) );
			if ( is_email( $e ) ) {
				$out[ strtolower( $e ) ] = $e;
			}
		}
		return array_values( $out );
	}

	/**
	 * Merge tags: {all_fields} {all_non_empty_fields} {field_id} {name} {form_name} {entry_id}
	 * {site_name} {site_url} {admin_email} {date} {signature} {user_ip} {page_url}
	 *
	 * @param mixed $text The $text value.
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $entry_id The $entry_id value.
	 * @param mixed $data The $data value.
	 * @param mixed $html The $html value.
	 * @param mixed $url The $url value.
	 */
	public static function replace_tags( $text, $form_id, $entry_id, $data, $html = true, $url = false ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$first_name = '';
		foreach ( $data as $d ) {
			if ( 'name' === $d['type'] && '' !== $d['value'] ) {
				$first_name = $d['value'];
				break;
			}
		}
		$map = array(
			'{form_name}'   => get_the_title( $form_id ),
			'{form_id}'     => (string) $form_id,
			'{entry_id}'    => (string) $entry_id,
			'{site_name}'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{site_url}'    => home_url( '/' ),
			'{admin_email}' => get_option( 'admin_email' ),
			'{date}'        => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
			'{name}'        => $first_name,
			'{user_ip}'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		);
		// {submitter} is the first valid email the visitor typed: the person who gets the confirmation.
		$submitter = '';
		foreach ( $data as $d ) {
			if ( 'email' === $d['type'] && is_email( $d['value'] ) ) {
				$submitter = $d['value'];
				break;
			}
		}
		$map['{submitter}'] = $submitter;
		if ( false !== strpos( $text, '{all_fields}' ) ) {
			$map['{all_fields}'] = $html ? self::all_fields_html( $data ) : self::all_fields_text( $data );
		}
		if ( false !== strpos( $text, '{all_non_empty_fields}' ) ) {
			$ne                            = array_filter(
				$data,
				function ( $d ) {
					return '' !== $d['value'];
				}
			);
			$map['{all_non_empty_fields}'] = $html ? self::all_fields_html( $ne ) : self::all_fields_text( $ne );
		}
		$sig_html = '';
		foreach ( $data as $fid => $d ) {
			if ( 'signature' === $d['type'] ) {
				$cell                    = $html ? self::signature_html( $fid, $d ) : $d['value'];
				$map[ '{' . $fid . '}' ] = $cell;
				$sig_html               .= $cell;
			} elseif ( 'upload' === $d['type'] && $html ) {
				$map[ '{' . $fid . '}' ] = self::files_html( $d );
			} else {
				$v                       = $url ? rawurlencode( $d['value'] ) : $d['value'];
				$map[ '{' . $fid . '}' ] = $html ? nl2br( esc_html( $v ) ) : $v;
			}
		}
		$map['{signature}'] = $sig_html;
		if ( $url ) {
			foreach ( array( '{form_name}', '{site_name}', '{name}' ) as $k ) {
				$map[ $k ] = rawurlencode( $map[ $k ] );
			}
		}
		// Unknown tags are removed so recipients never see raw {placeholders}.
		return preg_replace( '/\{[a-z0-9_]+\}/', '', strtr( $text, $map ) );
	}

	/**
	 * Files html.
	 *
	 * @param mixed $d The $d value.
	 */
	private static function files_html( $d ) {
		if ( '' === $d['value'] ) {
			return '—';
		}
		$out = array();
		foreach ( preg_split( '/\n/', $d['value'] ) as $u ) {
			$out[] = '<a href="' . esc_url( $u ) . '" style="color:#1f6f5c">' . esc_html( preg_replace( '/^[A-Za-z0-9]{12}-/', '', basename( $u ) ) ) . '</a>';
		}
		return implode( '<br>', $out );
	}

	/**
	 * Builds the signature field markup.
	 *
	 * @param mixed $fid The $fid value.

	 * @param mixed $d The $d value.
	 */
	private static function signature_html( $fid, $d ) {
		if ( empty( $d['file'] ) ) {
			return '<em style="color:#888">' . esc_html__( 'Not signed', 'signature-forms' ) . '</em>';
		}
		return '<img src="cid:esf-sig-' . esc_attr( $fid ) . '" alt="' . esc_attr__( 'Signature', 'signature-forms' ) . '" style="display:block;max-width:320px;width:100%;height:auto;border:1px solid #e3e6ea;border-radius:6px;background:#fff">';
	}

	/**
	 * All fields html.
	 *
	 * @param mixed $data The $data value.
	 */
	/**
	 * Builds the responsive field table used inside notification emails.
	 *
	 * @param array $data Submission data.
	 * @return string HTML.
	 */
	public static function all_fields_html( $data ) {
		$rows = '';
		$sec  = '';
		foreach ( $data as $fid => $d ) {
			if ( 'hidden' === $d['type'] ) {
				continue;
			}
			if ( ! empty( $d['section'] ) && $d['section'] !== $sec ) {
				$sec   = $d['section'];
				$rows .= '<tr><td colspan="2" style="padding:16px 16px 8px;background:#f6f8f9;border-top:1px solid #e6eaee;color:#1d232a;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase">' . esc_html( $sec ) . '</td></tr>';
			}
			if ( 'signature' === $d['type'] ) {
				$val = self::signature_html( $fid, $d );
			} elseif ( 'upload' === $d['type'] ) {
				$val = self::files_html( $d );
			} else {
				$val = nl2br( esc_html( '' === $d['value'] ? '—' : $d['value'] ) );
			}
			$rows .= '<tr><td class="esf-label" style="padding:12px 16px;border-top:1px solid #eef0f2;vertical-align:top;width:40%;color:#5b6470;font-size:13px;font-weight:600">' . esc_html( $d['label'] ) . '</td>'
				. '<td class="esf-value" style="padding:12px 16px;border-top:1px solid #eef0f2;vertical-align:top;color:#1d232a;font-size:14px">' . $val . '</td></tr>';
		}
		return '<table role="presentation" class="esf-stack" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:separate;border:1px solid #e6eaee;border-radius:10px;margin:16px 0">' . $rows . '</table>';
	}

	/**
	 * Plain-text version of the submission fields, used for text-only emails.
	 *
	 * @param array $data Submission data.
	 * @return string
	 */
	public static function all_fields_text( $data ) {
		$out = '';
		$sec = '';
		foreach ( $data as $d ) {
			if ( ! empty( $d['section'] ) && $d['section'] !== $sec ) {
				$sec  = $d['section'];
				$out .= "\n== " . $sec . " ==\n";
			}
			$out .= $d['label'] . ': ' . $d['value'] . "\n";
		}
		return $out;
	}

	/**
	 * Wraps content in the branded HTML email template.
	 *
	 * @param mixed $content The $content value.

	 * @param mixed $settings The $settings value.

	 * @param mixed $subject The $subject value.
	 */
	/**
	 * Site logo URL: the theme's custom logo, then the site icon. Empty when neither is set.
	 *
	 * @return string
	 */
	public static function site_logo_url() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( $id ) {
			$src = wp_get_attachment_image_url( $id, 'medium' );
			if ( $src ) {
				return $src;
			}
		}
		return (string) get_site_icon_url( 256 );
	}

	/**
	 * File path of the site logo, used to embed it in PDFs. Empty when unavailable.
	 *
	 * @return string
	 */
	public static function site_logo_path() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( ! $id ) {
			$id = (int) get_option( 'site_icon' );
		}
		$path = $id ? get_attached_file( $id ) : '';
		return $path ? (string) $path : '';
	}

	/**
	 * Branded, mobile-friendly HTML wrapper for every plugin email.
	 *
	 * Emails show the site title as text (no logo image).
	 *
	 * @param string $content  Inner HTML.
	 * @param array  $settings Form settings (accent colour).
	 * @param string $subject  Email subject, used as the document title.
	 * @return string
	 */
	private static function wrap( $content, $settings, $subject ) {
		$accent = ! empty( $settings['accent_color'] ) ? $settings['accent_color'] : '#1f6f5c';
		$site   = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		// Text title only: images are often blocked until the reader allows them.
		$head   = '<span style="font-size:20px;font-weight:700;color:#ffffff">' . $site . '</span>';
		$footer = esf_option( 'email_footer', $site );

		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="color-scheme" content="light"><title>' . esc_html( $subject ) . '</title>'
			. '<style>@media only screen and (max-width:620px){'
			. '.esf-container{width:100%!important;border-radius:0!important}'
			. '.esf-pad{padding:20px!important}'
			. '.esf-stack,.esf-stack tbody,.esf-stack tr,.esf-stack td{display:block!important;width:100%!important;box-sizing:border-box}'
			. '.esf-stack td.esf-label{border-top:0!important;padding:14px 16px 2px!important}'
			. '.esf-stack td.esf-value{padding:0 16px 14px!important}'
			. '}</style></head>'
			. '<body style="margin:0;padding:0;background:#f3f5f7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;line-height:1.55;color:#1d232a">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f7"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" class="esf-container" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.06)">'
			. '<tr><td class="esf-pad" style="background:' . esc_attr( $accent ) . ';padding:22px 28px">' . $head . '</td></tr>'
			. '<tr><td class="esf-pad" style="padding:28px;font-size:15px">' . $content . '</td></tr>'
			. '<tr><td class="esf-pad" style="padding:16px 28px;background:#fafbfc;border-top:1px solid #eef0f2;font-size:12px;color:#8a929c">' . wp_kses_post( $footer ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}
}
