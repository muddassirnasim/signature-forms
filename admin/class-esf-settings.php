<?php
/**
 * Global plugin settings screen.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Global settings: sender identity, email branding, optional SMTP, test email.
 */
class ESF_Settings {

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'admin_post_esf_save_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_esf_test_email', array( __CLASS__, 'test_email' ) );
	}

	/**
	 * Validates and saves the posted data.
	 */
	public static function save() {
		if ( ! current_user_can( ESF_Admin::CAP ) || ! check_admin_referer( 'esf_settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$in   = isset( $_POST['esf'] ) ? wp_unslash( (array) $_POST['esf'] ) : array(); // phpcs:ignore
		$old  = get_option( 'esf_settings', array() );
		$keys = array( 'from_name', 'from_email', 'backup_mode', 'backup_recipients', 'email_logo', 'email_footer', 'smtp_enabled', 'smtp_all_mail', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'recaptcha_v2_site', 'recaptcha_v2_secret', 'recaptcha_v3_site', 'recaptcha_v3_secret', 'recaptcha_v3_score', 'hcaptcha_site', 'hcaptcha_secret', 'turnstile_site', 'turnstile_secret' );
		$out  = array();
		foreach ( $keys as $k ) {
			$v = isset( $in[ $k ] ) ? $in[ $k ] : '';
			switch ( $k ) {
				case 'from_email':
					// Empty means "use the no-reply address on this site's domain".
					$out[ $k ] = is_email( sanitize_email( $v ) ) ? sanitize_email( $v ) : ESF_Mailer::default_from_email();
					break;
				case 'backup_mode':
					$out[ $k ] = 'off' === $v ? 'off' : 'on';
					break;
				case 'backup_recipients':
					$list = array();
					foreach ( preg_split( '/[,;\s]+/', (string) $v ) as $item ) {
						if ( '{admin_email}' === $item || is_email( sanitize_email( $item ) ) ) {
							$list[] = '{admin_email}' === $item ? $item : sanitize_email( $item );
						}
					}
					$out[ $k ] = $list ? implode( ', ', array_unique( $list ) ) : '{admin_email}';
					break;
				case 'email_logo':
					$out[ $k ] = esc_url_raw( $v );
					break;
				case 'email_footer':
					$out[ $k ] = wp_kses_post( $v );
					break;
				case 'smtp_port':
					$out[ $k ] = $v ? absint( $v ) : '';
					break;
				case 'smtp_secure':
					$out[ $k ] = in_array( $v, array( 'tls', 'ssl', 'none' ), true ) ? $v : 'tls';
					break;
				case 'smtp_pass':
				case 'recaptcha_v2_secret':
				case 'recaptcha_v3_secret':
				case 'hcaptcha_secret':
				case 'turnstile_secret':
					// Keep the saved secret when the field is left blank.
					$out[ $k ] = '' === $v && isset( $old[ $k ] ) ? $old[ $k ] : esf_secret_encrypt( trim( $v ) );
					break;
				case 'recaptcha_v3_score':
					$out[ $k ] = '' === $v ? '0.5' : (string) min( 1, max( 0, (float) $v ) );
					break;
				default:
					$out[ $k ] = sanitize_text_field( $v );
			}
		}
		update_option( 'esf_settings', $out, false );
		wp_safe_redirect( admin_url( 'admin.php?page=esf-settings&esf_msg=settings' ) );
		exit;
	}

	/**
	 * Test email.
	 */
	public static function test_email() {
		if ( ! current_user_can( ESF_Admin::CAP ) || ! check_admin_referer( 'esf_test_email' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$to = sanitize_email( esf_request( 'to', 'POST' ) );
		$ok = false;
		if ( is_email( $to ) ) {
			$settings                  = ESF_Forms::default_settings();
			$settings['_notification'] = __( 'Test email', 'signature-forms' );
			$ok                        = ESF_Mailer::send( array( $to ), 'Signature Forms test email', '<p>This is a test email from <strong>{site_name}</strong>. If you can read this, form notifications will be delivered.</p>', array(), array(), 0, 0, array(), $settings );
		}
		update_option(
			'esf_last_test',
			array(
				'ok'    => (bool) $ok,
				'error' => $ok ? '' : ESF_Mailer::last_error(),
				'to'    => $to,
				'time'  => time(),
			),
			false
		);
		set_transient( 'esf_test_result_' . get_current_user_id(), $ok ? 'ok' : 'fail', 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=esf-settings' ) );
		exit;
	}

	/**
	 * Renders the admin page.
	 */
	public static function page() {
		$o    = wp_parse_args(
			get_option( 'esf_settings', array() ),
			array(
				'from_name'           => get_bloginfo( 'name' ),
				'from_email'          => '',
				'backup_mode'         => 'on',
				'backup_recipients'   => '{admin_email}',
				'email_logo'          => '',
				'email_footer'        => '',
				'smtp_enabled'        => '',
				'smtp_all_mail'       => '',
				'smtp_host'           => '',
				'smtp_port'           => '587',
				'smtp_secure'         => 'tls',
				'smtp_user'           => '',
				'smtp_pass'           => '',
				'recaptcha_v2_site'   => '',
				'recaptcha_v2_secret' => '',
				'recaptcha_v3_site'   => '',
				'recaptcha_v3_secret' => '',
				'recaptcha_v3_score'  => '0.5',
				'hcaptcha_site'       => '',
				'hcaptcha_secret'     => '',
				'turnstile_site'      => '',
				'turnstile_secret'    => '',
			)
		);
		$test = get_transient( 'esf_test_result_' . get_current_user_id() );
		delete_transient( 'esf_test_result_' . get_current_user_id() );
		echo '<div class="wrap esf-admin">';
		ESF_Admin::header( __( 'Settings', 'signature-forms' ) );
		ESF_Admin::notices();
		if ( 'ok' === $test ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test email sent successfully. Check the inbox (and spam folder).', 'signature-forms' ) . '</p></div>';
		} elseif ( 'fail' === $test ) {
			$last = get_option( 'esf_last_test', array() );
			$hint = ESF_Mail_Log::hint( isset( $last['error'] ) ? $last['error'] : '' );
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'The test email could not be sent.', 'signature-forms' ) . '</strong></p>';
			if ( ! empty( $last['error'] ) ) {
				echo '<p><code>' . esc_html( $last['error'] ) . '</code></p>';
			}
			if ( $hint ) {
				echo '<p>' . esc_html( $hint ) . '</p>';
			}
			echo '</div>';
		}
		$r = function ( $label, $ctl, $help = '' ) {
			echo '<div class="esf-set-row"><label class="esf-set-label">' . esc_html( $label ) . '</label><div class="esf-set-control">' . $ctl . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</div></div>'; // phpcs:ignore
		};
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'esf_settings' );
		echo '<input type="hidden" name="action" value="esf_save_settings">';
		echo '<div class="esf-card"><h2>' . esc_html__( 'Email sender', 'signature-forms' ) . '</h2>';
		$r( __( 'From name', 'signature-forms' ), '<input class="regular-text" name="esf[from_name]" value="' . esc_attr( $o['from_name'] ) . '">' );
		$r( __( 'Sender address', 'signature-forms' ), '<input class="regular-text" type="email" name="esf[from_email]" value="' . esc_attr( '' !== $o['from_email'] ? $o['from_email'] : ESF_Mailer::default_from_email() ) . '">', __( 'All emails are sent from this no-reply address by default. Replies go to the person who filled in the form. Use an address on your own website domain.', 'signature-forms' ) . ( ESF_Mailer::from_matches_site() ? '' : ' ' . __( 'Warning: this address is not on your website domain, so many mail servers will refuse it. Emails will then be sent from the no-reply address automatically.', 'signature-forms' ) ) );
		$logo_now = $o['email_logo'] ? $o['email_logo'] : ESF_Mailer::site_logo_url();
		$r( __( 'Email logo', 'signature-forms' ), '<input class="regular-text" type="url" id="esf-logo-input" name="esf[email_logo]" value="' . esc_attr( $o['email_logo'] ) . '" placeholder="' . esc_attr( ESF_Mailer::site_logo_url() ) . '" oninput="var i=document.getElementById(\'esf-logo-img\');i.src=this.value;i.hidden=!this.value;"><p class="esf-logo-preview"><img id="esf-logo-img" src="' . esc_url( $logo_now ) . '" alt="" onerror="this.hidden=true" ' . ( $logo_now ? '' : 'hidden' ) . '></p>', __( 'Leave empty to use your site logo (Appearance → Customize → Site Identity). Paste a URL to use a different logo in emails.', 'signature-forms' ) );
		$r( __( 'Email footer', 'signature-forms' ), '<textarea class="large-text" rows="2" name="esf[email_footer]">' . esc_textarea( $o['email_footer'] ) . '</textarea>' );
		echo '</div><div class="esf-card"><h2>' . esc_html__( 'Never miss a submission', 'signature-forms' ) . '</h2><p class="esf-intro">' . esc_html__( 'If no email reaches your team for a submission (a notification is turned off, its conditions do not match, or sending fails), a backup copy with all the answers is sent here. Emails that fail are retried automatically after 10 minutes, 1 hour and 6 hours.', 'signature-forms' ) . '</p>';
		$r( __( 'Backup email', 'signature-forms' ), '<select name="esf[backup_mode]"><option value="on"' . selected( 'on', $o['backup_mode'], false ) . '>' . esc_html__( 'On (recommended)', 'signature-forms' ) . '</option><option value="off"' . selected( 'off', $o['backup_mode'], false ) . '>' . esc_html__( 'Off', 'signature-forms' ) . '</option></select>' );
		$r( __( 'Backup recipients', 'signature-forms' ), '<input class="regular-text" name="esf[backup_recipients]" value="' . esc_attr( $o['backup_recipients'] ) . '">', __( 'Separate several addresses with commas. {admin_email} is the site admin address from Settings → General.', 'signature-forms' ) );
		echo '</div><div class="esf-card"><h2>' . esc_html__( 'SMTP (optional)', 'signature-forms' ) . '</h2><p class="esf-intro">' . esc_html__( 'Leave off if you already use an SMTP plugin (WP Mail SMTP, FluentSMTP, etc.). Turn on to send form emails through your mail server, e.g. Google Workspace, Microsoft 365, Brevo or your host.', 'signature-forms' ) . '</p>';
		$r( __( 'Use SMTP', 'signature-forms' ), '<label class="esf-toggle"><input type="checkbox" name="esf[smtp_enabled]" value="1"' . checked( '1', $o['smtp_enabled'], false ) . '><span class="esf-toggle-ui"></span>' . esc_html__( 'Send form emails via SMTP', 'signature-forms' ) . '</label><br><label class="esf-toggle"><input type="checkbox" name="esf[smtp_all_mail]" value="1"' . checked( '1', $o['smtp_all_mail'], false ) . '><span class="esf-toggle-ui"></span>' . esc_html__( 'Also use it for all other WordPress emails', 'signature-forms' ) . '</label>' );
		$r( __( 'Host', 'signature-forms' ), '<input class="regular-text" name="esf[smtp_host]" value="' . esc_attr( $o['smtp_host'] ) . '" placeholder="smtp.gmail.com">' );
		$r( __( 'Port', 'signature-forms' ), '<input class="small-text" type="number" name="esf[smtp_port]" value="' . esc_attr( $o['smtp_port'] ) . '">' );
		$sec = '<select name="esf[smtp_secure]">';
		foreach ( array(
			'tls'  => 'TLS (587)',
			'ssl'  => 'SSL (465)',
			'none' => __( 'None', 'signature-forms' ),
		) as $k => $l ) {
			$sec .= '<option value="' . esc_attr( $k ) . '"' . selected( $o['smtp_secure'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		$r( __( 'Encryption', 'signature-forms' ), $sec . '</select>' );
		$r( __( 'Username', 'signature-forms' ), '<input class="regular-text" name="esf[smtp_user]" value="' . esc_attr( $o['smtp_user'] ) . '" autocomplete="off">' );
		$r( __( 'Password', 'signature-forms' ), '<input class="regular-text" type="password" name="esf[smtp_pass]" value="" autocomplete="new-password" placeholder="' . ( $o['smtp_pass'] ? esc_attr__( '•••••••• (saved – leave blank to keep)', 'signature-forms' ) : '' ) . '">' );
		echo '</div><div class="esf-card"><h2>' . esc_html__( 'Captcha keys', 'signature-forms' ) . '</h2><p class="esf-intro">' . esc_html__( 'Add the keys for the provider you want, then choose it per form under Behaviour → Spam protection. Secret keys are hidden after saving.', 'signature-forms' ) . '</p>';
		$secret = function ( $k ) use ( $o ) {
			return '<input class="regular-text" type="password" autocomplete="new-password" name="esf[' . $k . ']" value="" placeholder="' . ( $o[ $k ] ? esc_attr__( '•••••••• (saved – leave blank to keep)', 'signature-forms' ) : esc_attr__( 'Secret key', 'signature-forms' ) ) . '">';
		};
		$site   = function ( $k ) use ( $o ) {
			return '<input class="regular-text" name="esf[' . $k . ']" value="' . esc_attr( $o[ $k ] ) . '" placeholder="' . esc_attr__( 'Site key', 'signature-forms' ) . '">';
		};
		$r( 'Google reCAPTCHA v2', $site( 'recaptcha_v2_site' ) . '<br>' . $secret( 'recaptcha_v2_secret' ), __( '"I\'m not a robot" checkbox. Get keys at google.com/recaptcha/admin.', 'signature-forms' ) );
		$r( 'Google reCAPTCHA v3', $site( 'recaptcha_v3_site' ) . '<br>' . $secret( 'recaptcha_v3_secret' ) . '<br><label>' . esc_html__( 'Minimum score', 'signature-forms' ) . ' <input class="small-text" type="number" step="0.1" min="0" max="1" name="esf[recaptcha_v3_score]" value="' . esc_attr( $o['recaptcha_v3_score'] ) . '"></label>', __( 'Invisible. Submissions scoring below the minimum are rejected.', 'signature-forms' ) );
		$r( 'hCaptcha', $site( 'hcaptcha_site' ) . '<br>' . $secret( 'hcaptcha_secret' ) );
		$r( 'Cloudflare Turnstile', $site( 'turnstile_site' ) . '<br>' . $secret( 'turnstile_secret' ), __( 'Privacy-friendly and usually invisible. Get keys in the Cloudflare dashboard.', 'signature-forms' ) );
		echo '</div><p><button class="button button-primary esf-btn-lg">' . esc_html__( 'Save settings', 'signature-forms' ) . '</button></p></form>';

		echo '<form method="post" id="esf-test" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="esf-card"><h2>' . esc_html__( 'Send a test email', 'signature-forms' ) . '</h2>';
		wp_nonce_field( 'esf_test_email' );
		echo '<input type="hidden" name="action" value="esf_test_email"><input type="email" class="regular-text" name="to" value="' . esc_attr( wp_get_current_user()->user_email ) . '"> <button class="button">' . esc_html__( 'Send test', 'signature-forms' ) . '</button></form></div>';
		ESF_Admin::developer_card();
	}
}
