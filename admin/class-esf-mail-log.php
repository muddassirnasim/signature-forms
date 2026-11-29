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
			return __( 'This web server cannot send mail directly. Turn on SMTP in Settings, or install an SMTP plugin.', 'e-signature-form-builder' );
		}
		if ( false !== strpos( $e, 'could not connect' ) || false !== strpos( $e, 'connection' ) || false !== strpos( $e, 'timed out' ) ) {
			return __( 'The mail server cannot be reached. Check the SMTP host, port and encryption.', 'e-signature-form-builder' );
		}
		if ( false !== strpos( $e, 'authenticate' ) || false !== strpos( $e, 'authentication' ) || false !== strpos( $e, 'username' ) || false !== strpos( $e, 'password' ) || false !== strpos( $e, 'login' ) ) {
			return __( 'The mail login was refused. Check the SMTP username and password. Gmail needs an App Password.', 'e-signature-form-builder' );
		}
		if ( false !== strpos( $e, 'from' ) || false !== strpos( $e, 'sender' ) || false !== strpos( $e, 'recipient' ) || false !== strpos( $e, 'address' ) ) {
			return __( 'An address was rejected. Use a sender on your own website domain and check the recipient addresses.', 'e-signature-form-builder' );
		}
		if ( false !== strpos( $e, 'did not accept' ) ) {
			return __( 'The server refused the message. Check the sender address and the SMTP settings.', 'e-signature-form-builder' );
		}
		return __( 'Open the entry, check the error text, then send a test email from Settings.', 'e-signature-form-builder' );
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
		$method  = esf_option( 'smtp_enabled' ) ? __( 'Built-in SMTP', 'e-signature-form-builder' ) : __( 'Website mail server', 'e-signature-form-builder' );

		echo '<div class="wrap esf-admin">';
		ESF_Admin::header( __( 'Email delivery', 'e-signature-form-builder' ), '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=esf-settings#esf-test' ) ) . '">' . esc_html__( 'Send test email', 'e-signature-form-builder' ) . '</a>' );
		ESF_Admin::notices();

		// Health checks.
		echo '<div class="esf-health">';
		echo self::health_item( __( 'Sending method', 'e-signature-form-builder' ), $method, 'ok', esf_option( 'smtp_enabled' ) ? '' : __( 'Works on most hosts. Use SMTP if emails go missing.', 'e-signature-form-builder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		echo self::health_item( __( 'Sender address', 'e-signature-form-builder' ), $from, $match ? 'ok' : 'warn', $match ? __( 'Matches your website domain.', 'e-signature-form-builder' ) : sprintf( /* translators: %s: suggested sender address. */ __( 'Not on your website domain. Mail from free email domains is often rejected. Use %s in Settings.', 'e-signature-form-builder' ), $suggest ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		if ( empty( $last ) ) {
			echo self::health_item( __( 'Last test email', 'e-signature-form-builder' ), __( 'Not sent yet', 'e-signature-form-builder' ), 'muted', __( 'Send a test email to confirm delivery works.', 'e-signature-form-builder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		} else {
			$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );
			echo self::health_item( __( 'Last test email', 'e-signature-form-builder' ), ! empty( $last['ok'] ) ? __( 'Delivered', 'e-signature-form-builder' ) : __( 'Failed', 'e-signature-form-builder' ), ! empty( $last['ok'] ) ? 'ok' : 'bad', $when . ' → ' . $last['to'] . ( empty( $last['ok'] ) && ! empty( $last['error'] ) ? ' · ' . $last['error'] : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in health_item().
		}
		echo '</div>';

		if ( ! $match ) {
			echo '<div class="esf-notice-box"><strong>' . esc_html__( 'Fix the sender address', 'e-signature-form-builder' ) . '</strong><p>' . esc_html( sprintf( /* translators: %s: suggested sender address. */ __( 'Set the sender to %s under Settings → Sender. Emails will then come from your domain and are far less likely to be marked as spam.', 'e-signature-form-builder' ), $suggest ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=esf-settings' ) ) . '">' . esc_html__( 'Open settings', 'e-signature-form-builder' ) . '</a></p></div>';
		}
		if ( ! empty( $last ) && empty( $last['ok'] ) && ! empty( $last['error'] ) ) {
			$hint = self::hint( $last['error'] );
			echo '<div class="esf-notice-box is-error"><strong>' . esc_html__( 'The last test email failed', 'e-signature-form-builder' ) . '</strong><p><code>' . esc_html( $last['error'] ) . '</code></p>' . ( $hint ? '<p>' . esc_html( $hint ) . '</p>' : '' ) . '</div>'; // phpcs:ignore -- hint and error are escaped.
		}

		// Summary.
		echo '<div class="esf-stats">';
		echo self::stat( __( 'Sent (7 days)', 'e-signature-form-builder' ), $stats['sent'], __( 'delivered to the mail server', 'e-signature-form-builder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo self::stat( __( 'Failed (7 days)', 'e-signature-form-builder' ), $stats['failed'], $stats['failed'] ? __( 'see the list below', 'e-signature-form-builder' ) : __( 'none', 'e-signature-form-builder' ), $stats['failed'] ? 'is-alert' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo self::stat( __( 'Success rate', 'e-signature-form-builder' ), $rate . '%', __( 'last 7 days', 'e-signature-form-builder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in stat().
		echo '</div>';

		// Log.
		$base = admin_url( 'admin.php?page=esf-mail' );
		echo '<div class="esf-tabs-inline"><a class="' . ( 'all' === $status ? 'is-active' : '' ) . '" href="' . esc_url( $base ) . '">' . esc_html__( 'All emails', 'e-signature-form-builder' ) . '</a><a class="' . ( 'failed' === $status ? 'is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'status', 'failed', $base ) ) . '">' . esc_html__( 'Failed only', 'e-signature-form-builder' ) . '</a></div>';

		if ( empty( $log['rows'] ) ) {
			echo '<div class="esf-card esf-empty"><h2>' . esc_html__( 'No emails yet', 'e-signature-form-builder' ) . '</h2><p>' . esc_html__( 'Each email sent by a form appears here with its delivery result.', 'e-signature-form-builder' ) . '</p></div></div>';
			return;
		}

		echo '<div class="esf-card esf-table-card"><table class="widefat esf-table esf-mail-table"><thead><tr><th>' . esc_html__( 'When', 'e-signature-form-builder' ) . '</th><th>' . esc_html__( 'Notification', 'e-signature-form-builder' ) . '</th><th>' . esc_html__( 'To', 'e-signature-form-builder' ) . '</th><th>' . esc_html__( 'Subject', 'e-signature-form-builder' ) . '</th><th>' . esc_html__( 'Status', 'e-signature-form-builder' ) . '</th></tr></thead><tbody>';
		foreach ( $log['rows'] as $r ) {
			$ok    = 'sent' === $r->status;
			$entry = $r->entry_id ? admin_url( 'admin.php?page=esf-entries&entry=' . (int) $r->entry_id ) : '';
			echo '<tr class="' . ( $ok ? '' : 'is-failed' ) . '">';
			echo '<td data-label="' . esc_attr__( 'When', 'e-signature-form-builder' ) . '">' . esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $r->created_at ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Notification', 'e-signature-form-builder' ) . '"><strong>' . esc_html( $r->notification ? $r->notification : __( 'Email', 'e-signature-form-builder' ) ) . '</strong><div class="esf-muted">' . esc_html( get_the_title( (int) $r->form_id ) ) . ( $entry ? ' · <a href="' . esc_url( $entry ) . '">' . esc_html__( 'Open entry', 'e-signature-form-builder' ) . '</a>' : '' ) . '</div></td>'; // phpcs:ignore -- escaped parts.
			echo '<td data-label="' . esc_attr__( 'To', 'e-signature-form-builder' ) . '" class="esf-break">' . esc_html( $r->recipients ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Subject', 'e-signature-form-builder' ) . '" class="esf-break">' . esc_html( $r->subject ) . '<div class="esf-muted">' . esc_html( sprintf( /* translators: %s: sender address. */ __( 'From %s', 'e-signature-form-builder' ), $r->from_address ) ) . '</div></td>';
			echo '<td data-label="' . esc_attr__( 'Status', 'e-signature-form-builder' ) . '">';
			if ( $ok ) {
				echo '<span class="esf-pill esf-pill--ok">' . esc_html__( 'Sent', 'e-signature-form-builder' ) . '</span>';
			} else {
				$hint = self::hint( $r->error );
				echo '<span class="esf-pill esf-pill--bad">' . esc_html__( 'Failed', 'e-signature-form-builder' ) . '</span>';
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
