<?php
/**
 * Email delivery dashboard: health checks, send log and error hints.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows every email attempt, why failed ones failed, and how to fix the setup.
 */
class ESF_Mail_Log {

	/**
	 * Maps a mail error to a plain-language fix.
	 *
	 * @param string $error Error text from the mail system.
	 * @return string Empty when no hint applies.
	 */
	public static function hint( $error ) {
		$e = strtolower( (string) $error );
		if ( '' === $e ) {
			return '';
		}
		if ( false !== strpos( $e, 'instantiate mail function' ) || false !== strpos( $e, 'mail function' ) ) {
			return __( 'This web server cannot send mail directly. Turn on SMTP in Settings, or install an SMTP plugin.', 'signature-forms' );
		}
		if ( false !== strpos( $e, 'could not connect' ) || false !== strpos( $e, 'connection' ) || false !== strpos( $e, 'timed out' ) ) {
			return __( 'The mail server cannot be reached. Check the SMTP host, port and encryption.', 'signature-forms' );
		}
		if ( false !== strpos( $e, 'authenticate' ) || false !== strpos( $e, 'authentication' ) || false !== strpos( $e, 'username' ) || false !== strpos( $e, 'password' ) || false !== strpos( $e, 'login' ) ) {
			return __( 'The mail login was refused. Check the SMTP username and password. Gmail needs an App Password.', 'signature-forms' );
		}
		if ( false !== strpos( $e, 'from' ) || false !== strpos( $e, 'sender' ) || false !== strpos( $e, 'recipient' ) || false !== strpos( $e, 'address' ) ) {
			return __( 'An address was rejected. Use a sender on your own website domain and check the recipient addresses.', 'signature-forms' );
		}
		if ( false !== strpos( $e, 'did not accept' ) ) {
			return __( 'The server refused the message. Check the sender address and the SMTP settings.', 'signature-forms' );
		}
		return __( 'Open the entry, check the error text, then send a test email from Settings.', 'signature-forms' );
	}

	/**
	 * Renders the Email Delivery screen.
	 */
	public static function page() {
		$status  = 'failed' === esf_request( 'status' ) ? 'failed' : 'all';
		$paged   = max( 1, absint( esf_request( 'paged', 'GET', '1' ) ) );
		$per     = 25;
		$log     = ESF_DB::query_mail_log( $status, $paged, $per );
		$stats   = ESF_DB::mail_counts( 7 );
		$total7  = $stats['sent'] + $stats['failed'];
		$rate    = $total7 ? round( 100 * $stats['sent'] / $total7 ) : 100;
		$last    = get_option( 'esf_last_test', array() );
		$from    = ESF_Mailer::from_email();
		$match   = ESF_Mailer::from_matches_site();
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$real    = false !== strpos( $host, '.' ) && 'localhost' !== $host;
		$suggest = $real ? ESF_Mailer::default_from_email() : 'noreply@yourdomain.com';
		$method  = esf_option( 'smtp_enabled' ) ? __( 'Built-in SMTP', 'signature-forms' ) : __( 'Website mail server', 'signature-forms' );

		echo '<div class="wrap esf-admin">';
		ESF_Admin::header( __( 'Email delivery', 'signature-forms' ), '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=esf-settings#esf-test' ) ) . '">' . esc_html__( 'Send test email', 'signature-forms' ) . '</a>' );
		ESF_Admin::notices();

		// Health checks.
		echo '<div class="esf-health">';
		echo self::health_item( __( 'Sending method', 'signature-forms' ), $method, 'ok', esf_option( 'smtp_enabled' ) ? '' : __( 'Works on most hosts. Use SMTP if emails go missing.', 'signature-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		echo self::health_item( __( 'Sender address', 'signature-forms' ), $from, $match ? 'ok' : 'warn', $match ? __( 'Matches your website domain.', 'signature-forms' ) : sprintf( /* translators: %s: suggested sender address. */ __( 'Not on your website domain. Mail from free email domains is often rejected. Use %s in Settings.', 'signature-forms' ), $suggest ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		if ( empty( $last ) ) {
			echo self::health_item( __( 'Last test email', 'signature-forms' ), __( 'Not sent yet', 'signature-forms' ), 'muted', __( 'Send a test email to confirm delivery works.', 'signature-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		} else {
			$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );
			echo self::health_item( __( 'Last test email', 'signature-forms' ), ! empty( $last['ok'] ) ? __( 'Delivered', 'signature-forms' ) : __( 'Failed', 'signature-forms' ), ! empty( $last['ok'] ) ? 'ok' : 'bad', $when . ' → ' . $last['to'] . ( empty( $last['ok'] ) && ! empty( $last['error'] ) ? ' · ' . $last['error'] : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		}
		echo '</div>';

		self::render_domain_checks( $from );

		if ( ! $match ) {
			echo '<div class="esf-notice-box"><strong>' . esc_html__( 'Fix the sender address', 'signature-forms' ) . '</strong><p>' . esc_html( sprintf( /* translators: %s: suggested sender address. */ __( 'Set the sender to %s under Settings → Sender. Emails will then come from your domain and are far less likely to be marked as spam.', 'signature-forms' ), $suggest ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=esf-settings' ) ) . '">' . esc_html__( 'Open settings', 'signature-forms' ) . '</a></p></div>';
		}
		if ( ! empty( $last ) && empty( $last['ok'] ) && ! empty( $last['error'] ) ) {
			$hint = self::hint( $last['error'] );
			echo '<div class="esf-notice-box is-error"><strong>' . esc_html__( 'The last test email failed', 'signature-forms' ) . '</strong><p><code>' . esc_html( $last['error'] ) . '</code></p>' . ( $hint ? '<p>' . esc_html( $hint ) . '</p>' : '' ) . '</div>'; // phpcs:ignore -- hint and error are escaped.
		}

		// Summary.
		echo '<div class="esf-stats">';
		echo self::stat( __( 'Sent (7 days)', 'signature-forms' ), $stats['sent'], __( 'accepted by the mail server', 'signature-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo self::stat( __( 'Failed (7 days)', 'signature-forms' ), $stats['failed'], $stats['failed'] ? __( 'see the list below', 'signature-forms' ) : __( 'none', 'signature-forms' ), $stats['failed'] ? 'is-alert' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo self::stat( __( 'Success rate', 'signature-forms' ), $rate . '%', __( 'last 7 days', 'signature-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo '</div>';

		// Log.
		$base = admin_url( 'admin.php?page=esf-mail' );
		echo '<div class="esf-tabs-inline"><a class="' . ( 'all' === $status ? 'is-active' : '' ) . '" href="' . esc_url( $base ) . '">' . esc_html__( 'All emails', 'signature-forms' ) . '</a><a class="' . ( 'failed' === $status ? 'is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'status', 'failed', $base ) ) . '">' . esc_html__( 'Failed only', 'signature-forms' ) . '</a></div>';

		if ( empty( $log['rows'] ) ) {
			echo '<div class="esf-card esf-empty"><h2>' . esc_html__( 'No emails yet', 'signature-forms' ) . '</h2><p>' . esc_html__( 'Each email sent by a form appears here with its delivery result.', 'signature-forms' ) . '</p></div></div>';
			return;
		}

		echo '<div class="esf-card esf-table-card"><table class="widefat esf-table esf-mail-table"><thead><tr><th>' . esc_html__( 'When', 'signature-forms' ) . '</th><th>' . esc_html__( 'Notification', 'signature-forms' ) . '</th><th>' . esc_html__( 'To', 'signature-forms' ) . '</th><th>' . esc_html__( 'Subject', 'signature-forms' ) . '</th><th>' . esc_html__( 'Status', 'signature-forms' ) . '</th></tr></thead><tbody>';
		foreach ( $log['rows'] as $r ) {
			$ok    = 'sent' === $r->status;
			$entry = $r->entry_id ? admin_url( 'admin.php?page=esf-entries&entry=' . (int) $r->entry_id ) : '';
			echo '<tr class="' . ( $ok ? '' : 'is-failed' ) . '">';
			echo '<td data-label="' . esc_attr__( 'When', 'signature-forms' ) . '">' . esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $r->created_at ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Notification', 'signature-forms' ) . '"><strong>' . esc_html( $r->notification ? $r->notification : __( 'Email', 'signature-forms' ) ) . '</strong><div class="esf-muted">' . esc_html( get_the_title( (int) $r->form_id ) ) . ( $entry ? ' · <a href="' . esc_url( $entry ) . '">' . esc_html__( 'Open entry', 'signature-forms' ) . '</a>' : '' ) . '</div></td>'; // phpcs:ignore -- escaped parts.
			echo '<td data-label="' . esc_attr__( 'To', 'signature-forms' ) . '" class="esf-break">' . esc_html( $r->recipients ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Subject', 'signature-forms' ) . '" class="esf-break">' . esc_html( $r->subject ) . '<div class="esf-muted">' . esc_html( sprintf( /* translators: %s: sender address. */ __( 'From %s', 'signature-forms' ), $r->from_address ) ) . '</div></td>';
			echo '<td data-label="' . esc_attr__( 'Status', 'signature-forms' ) . '">';
			if ( $ok ) {
				echo '<span class="esf-pill esf-pill--ok">' . esc_html__( 'Sent', 'signature-forms' ) . '</span>';
			} else {
				$hint = self::hint( $r->error );
				echo '<span class="esf-pill esf-pill--bad">' . esc_html__( 'Failed', 'signature-forms' ) . '</span>';
				echo '<div class="esf-error-text">' . esc_html( $r->error ) . '</div>';
				if ( $hint ) {
					echo '<div class="esf-hint">' . esc_html( $hint ) . '</div>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		$pages = (int) ceil( $log['total'] / $per );
		if ( $pages > 1 ) {
			$pagination = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', $base ),
					'format'  => '',
					'current' => $paged,
					'total'   => $pages,
				)
			);
			echo '<div class="esf-pages">' . wp_kses_post( (string) $pagination ) . '</div>';
		}
		echo '</div>';
	}

	/**
	 * DKIM selectors used by common hosts and email providers.
	 *
	 * @return string[]
	 */
	private static function dkim_selectors() {
		$list = array( 'default', 'google', 'selector1', 'selector2', 'k1', 'k2', 'k3', 'mail', 'dkim', 's1', 's2', 'smtp', 'zoho', 'zmail', 'sig1', 'mxvault', 'hs1', 'hs2', 'mandrill', 'pm', 'resend', 'everlytickey1', 'protonmail' );
		/**
		 * Filters the DKIM selectors the Email Delivery screen looks for.
		 *
		 * @param string[] $list Selector names.
		 */
		return array_unique( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'esf_dkim_selectors', $list ) ) ) );
	}

	/**
	 * TXT records for a host name, or false when the lookup is not possible.
	 *
	 * @param string $name Host name.
	 * @return string[]|false
	 */
	private static function txt( $name ) {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return false;
		}
		$records = @dns_get_record( $name, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing record raises a warning; we only need the result.
		if ( ! is_array( $records ) ) {
			return array();
		}
		$out = array();
		foreach ( $records as $r ) {
			if ( isset( $r['entries'] ) && is_array( $r['entries'] ) ) {
				$out[] = implode( '', $r['entries'] );
			} elseif ( isset( $r['txt'] ) ) {
				$out[] = (string) $r['txt'];
			}
		}
		return $out;
	}

	/**
	 * Looks up SPF, DKIM and DMARC for a domain. Cached for six hours.
	 *
	 * @param string $domain  Sender domain.
	 * @param bool   $refresh Ignore the cache.
	 * @return array|false Report, or false when DNS lookups are not available.
	 */
	public static function domain_report( $domain, $refresh = false ) {
		$domain = strtolower( trim( (string) $domain ) );
		$key    = 'esf_dns_' . md5( $domain );
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$root = self::txt( $domain );
		if ( false === $root ) {
			return false;
		}

		$spf = array_values(
			array_filter(
				$root,
				function ( $t ) {
					return 0 === stripos( ltrim( $t ), 'v=spf1' );
				}
			)
		);

		$dkim = '';
		foreach ( self::dkim_selectors() as $sel ) {
			foreach ( self::txt( $sel . '._domainkey.' . $domain ) as $t ) {
				if ( false !== stripos( $t, 'v=DKIM1' ) || preg_match( '/(^|;)\s*p=/i', $t ) ) {
					$dkim = $sel;
					break 2;
				}
			}
		}

		$dmarc = '';
		foreach ( self::txt( '_dmarc.' . $domain ) as $t ) {
			if ( 0 === stripos( ltrim( $t ), 'v=DMARC1' ) ) {
				$dmarc = $t;
				break;
			}
		}

		$report = array(
			'domain'  => $domain,
			'spf'     => $spf,
			'dkim'    => $dkim,
			'dmarc'   => $dmarc,
			'checked' => time(),
		);
		set_transient( $key, $report, 6 * HOUR_IN_SECONDS );
		return $report;
	}

	/**
	 * Renders the domain authentication checks and how to fix what is missing.
	 *
	 * @param string $from Sender address.
	 */
	private static function render_domain_checks( $from ) {
		$domain = strtolower( (string) substr( strrchr( (string) $from, '@' ), 1 ) );
		if ( '' === $domain || false === strpos( $domain, '.' ) ) {
			return;
		}
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$refresh = '1' === esf_request( 'esf_recheck' ) && wp_verify_nonce( $nonce, 'esf_recheck' );
		$report  = self::domain_report( $domain, $refresh );
		$recheck = wp_nonce_url( add_query_arg( 'esf_recheck', '1', admin_url( 'admin.php?page=esf-mail' ) ), 'esf_recheck' );

		echo '<div class="esf-section-head"><h2>' . esc_html( sprintf( /* translators: %s: domain name. */ __( 'Email authentication for %s', 'signature-forms' ), $domain ) ) . '</h2><a class="button" href="' . esc_url( $recheck ) . '">' . esc_html__( 'Check again', 'signature-forms' ) . '</a></div>';
		echo '<p class="esf-intro">' . esc_html__( 'These DNS records prove your emails really come from your domain. Without them, Gmail and Outlook may put form emails in Spam or hold them back, even when the status below says Sent.', 'signature-forms' ) . '</p>';

		if ( false === $report ) {
			echo '<div class="esf-health">' . self::health_item( __( 'Domain records', 'signature-forms' ), __( 'Could not check', 'signature-forms' ), 'muted', __( 'Your server does not allow DNS lookups. Check the records with your host.', 'signature-forms' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
			return;
		}

		$spf_count = count( $report['spf'] );
		if ( 0 === $spf_count ) {
			$spf = array( __( 'Missing', 'signature-forms' ), 'bad', __( 'Receiving servers cannot tell which servers may send for your domain.', 'signature-forms' ) );
		} elseif ( $spf_count > 1 ) {
			$spf = array( __( 'Duplicate records', 'signature-forms' ), 'bad', __( 'Only one SPF record is allowed. Merge them into one.', 'signature-forms' ) );
		} elseif ( preg_match( '/[+]?all\s*$/i', $report['spf'][0] ) && ! preg_match( '/[-~?]all\s*$/i', $report['spf'][0] ) ) {
			$spf = array( __( 'Too open', 'signature-forms' ), 'warn', __( 'The record ends in +all, which lets anyone send as your domain. End it with ~all.', 'signature-forms' ) );
		} else {
			$spf = array( __( 'Found', 'signature-forms' ), 'ok', $report['spf'][0] );
		}

		if ( '' !== $report['dkim'] ) {
			/* translators: %s: DKIM selector name. */
			$dkim = array( __( 'Found', 'signature-forms' ), 'ok', sprintf( __( 'Signing key published (selector "%s").', 'signature-forms' ), $report['dkim'] ) );
		} else {
			$dkim = array( __( 'Not found', 'signature-forms' ), 'warn', __( 'No signing key under the usual names. Your emails are probably not signed.', 'signature-forms' ) );
		}

		if ( '' !== $report['dmarc'] ) {
			$policy = preg_match( '/(?:^|;)\s*p\s*=\s*(\w+)/i', $report['dmarc'], $m ) ? strtolower( $m[1] ) : 'none';
			/* translators: %s: DMARC policy (none, quarantine or reject). */
			$dmarc = array( __( 'Found', 'signature-forms' ), 'ok', sprintf( __( 'Policy: %s', 'signature-forms' ), $policy ) );
		} else {
			$dmarc = array( __( 'Missing', 'signature-forms' ), 'warn', __( 'Gmail and Yahoo expect a DMARC record from senders.', 'signature-forms' ) );
		}

		echo '<div class="esf-health">';
		echo self::health_item( 'SPF', $spf[0], $spf[1], $spf[2] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		echo self::health_item( 'DKIM', $dkim[0], $dkim[1], $dkim[2] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		echo self::health_item( 'DMARC', $dmarc[0], $dmarc[1], $dmarc[2] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		echo '</div>';

		$steps = array();
		if ( 'ok' !== $spf[1] ) {
			/* translators: %s: domain name. */
			$steps[] = esc_html( sprintf( __( 'Add one TXT record on %s for SPF. A common value is shown below; your host can confirm the exact one.', 'signature-forms' ), $domain ) ) . '<br><code>v=spf1 a mx ~all</code>';
		}
		if ( 'ok' !== $dkim[1] ) {
			$steps[] = esc_html__( 'Turn on DKIM. In cPanel open Email → Email Deliverability and click Repair or Install. With Google Workspace or Microsoft 365, turn on DKIM in their admin console.', 'signature-forms' );
		}
		if ( 'ok' !== $dmarc[1] ) {
			/* translators: %s: domain name. */
			$steps[] = esc_html( sprintf( __( 'Add a TXT record named _dmarc on %s with this value:', 'signature-forms' ), $domain ) ) . '<br><code>v=DMARC1; p=none;</code>';
		}
		if ( $steps && ! esf_option( 'smtp_enabled' ) ) {
			$steps[] = esc_html__( 'For the most reliable delivery, send through SMTP with a mailbox on your domain (for example the no-reply mailbox), then send a test email.', 'signature-forms' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=esf-settings' ) ) . '">' . esc_html__( 'Open settings', 'signature-forms' ) . '</a>';
		}
		if ( $steps ) {
			echo '<div class="esf-notice-box"><strong>' . esc_html__( 'How to make sure form emails reach the inbox', 'signature-forms' ) . '</strong><ol class="esf-steps"><li>' . implode( '</li><li>', $steps ) . '</li></ol><p class="esf-muted">' . esc_html__( 'DNS changes can take up to a few hours. Click Check again afterwards.', 'signature-forms' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each step is escaped above.
		}
	}

	/**
	 * One health-check row.
	 *
	 * @param string $label Row title.
	 * @param string $value Value to show.
	 * @param string $state ok, warn, bad or muted.
	 * @param string $note  Optional explanation.
	 * @return string HTML.
	 */
	private static function health_item( $label, $value, $state, $note = '' ) {
		return '<div class="esf-health-item is-' . esc_attr( $state ) . '"><span class="esf-health-label">' . esc_html( $label ) . '</span><strong class="esf-health-value">' . esc_html( $value ) . '</strong>' . ( '' !== $note ? '<span class="esf-health-note">' . esc_html( $note ) . '</span>' : '' ) . '</div>';
	}

	/**
	 * One summary card.
	 *
	 * @param string $label Card title.
	 * @param mixed  $value Number or text to show.
	 * @param string $note  Short line under the value.
	 * @param string $css_class Optional extra class.
	 * @return string HTML.
	 */
	private static function stat( $label, $value, $note, $css_class = '' ) {
		return '<div class="esf-stat ' . esc_attr( $css_class ) . '"><span class="esf-stat-label">' . esc_html( $label ) . '</span><strong class="esf-stat-value">' . esc_html( is_numeric( $value ) ? number_format_i18n( (int) $value ) : $value ) . '</strong><span class="esf-stat-note">' . esc_html( $note ) . '</span></div>';
	}
}
