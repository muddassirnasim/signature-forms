<?php
/**
 * Entries list, detail view and exports.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Entries: list, filter, search, view, print, bulk delete, CSV export, resend notifications.
 */
class ESF_Entries {

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'admin_post_esf_entries_bulk', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_post_esf_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_esf_resend', array( __CLASS__, 'resend' ) );
		add_action( 'admin_post_esf_entry_pdf', array( __CLASS__, 'pdf' ) );
	}

	/**
	 * Check.
	 *
	 * @param mixed $nonce The $nonce value.
	 */
	private static function check( $nonce ) {
		if ( ! current_user_can( ESF_Admin::CAP ) || ! check_admin_referer( $nonce ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
	}

	/**
	 * Renders the admin page.
	 */
	public static function page() {
		if ( '' !== esf_request( 'entry' ) ) {
			self::view( absint( esf_request( 'entry' ) ) );
			return;
		}
		$form_id = absint( esf_request( 'form_id' ) );
		$search  = esf_request( 's' );
		$paged   = max( 1, absint( esf_request( 'paged', 'GET', '1' ) ) );
		$res     = ESF_DB::query_entries(
			array(
				'form_id'  => $form_id,
				'search'   => $search,
				'page'     => $paged,
				'per_page' => 20,
			)
		);
		$forms   = get_posts(
			array(
				'post_type'   => ESF_Forms::CPT,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
			)
		);
		$names   = wp_list_pluck( $forms, 'post_title', 'ID' );

		$export = wp_nonce_url( admin_url( 'admin-post.php?action=esf_export&form_id=' . $form_id ), 'esf_export' );
		echo '<div class="wrap esf-admin">';
		ESF_Admin::header( __( 'Entries', 'signature-forms' ), '<a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" style="vertical-align:-4px"></span> ' . esc_html__( 'Export CSV', 'signature-forms' ) . '</a>' );
		ESF_Admin::notices();

		echo '<form method="get" class="esf-filter"><input type="hidden" name="page" value="esf-entries"><select name="form_id"><option value="0">' . esc_html__( 'All forms', 'signature-forms' ) . '</option>';
		foreach ( $names as $id => $n ) {
			echo '<option value="' . (int) $id . '"' . selected( $form_id, $id, false ) . '>' . esc_html( $n ) . '</option>';
		}
		echo '</select><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search entries…', 'signature-forms' ) . '"><button class="button">' . esc_html__( 'Filter', 'signature-forms' ) . '</button></form>';

		if ( ! $res['rows'] ) {
			echo '<div class="esf-card esf-empty"><h2>' . esc_html__( 'No entries yet', 'signature-forms' ) . '</h2><p>' . esc_html__( 'Submissions will appear here.', 'signature-forms' ) . '</p></div></div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'esf_entries_bulk' );
		echo '<input type="hidden" name="action" value="esf_entries_bulk"><input type="hidden" name="form_id" value="' . (int) $form_id . '">';
		echo '<div class="esf-card esf-table-card"><table class="widefat esf-table esf-entries-table"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.esf-cb\').forEach(c=>c.checked=this.checked)"></td><th>#</th><th>' . esc_html__( 'Summary', 'signature-forms' ) . '</th><th>' . esc_html__( 'Form', 'signature-forms' ) . '</th><th>' . esc_html__( 'Submitted', 'signature-forms' ) . '</th><th>' . esc_html__( 'Email', 'signature-forms' ) . '</th><th></th></tr></thead><tbody>';
		$alerts = (array) get_option( 'esf_mail_alert', array() );
		foreach ( $res['rows'] as $r ) {
			$summary = array();
			foreach ( (array) $r->data as $d ) {
				if ( in_array( $d['type'], array( 'signature', 'consent' ), true ) || '' === $d['value'] ) {
					continue;
				}
				$summary[] = $d['value'];
				if ( count( $summary ) >= 3 ) {
					break;
				}
			}
			$view = admin_url( 'admin.php?page=esf-entries&entry=' . $r->id );
			$tip  = ' title="' . esc_attr( $r->mail_status ) . '"';
			if ( false !== strpos( $r->mail_status, 'failed' ) ) {
				$label = isset( $alerts[ (int) $r->id ] ) && empty( $alerts[ (int) $r->id ]['final'] ) ? __( 'Retrying', 'signature-forms' ) : __( 'Failed', 'signature-forms' );
				$mail  = '<span class="esf-pill esf-pill--bad"' . $tip . '>' . esc_html( $label ) . '</span>';
			} elseif ( false !== strpos( $r->mail_status, 'sent(' ) ) {
				$mail = '<span class="esf-pill esf-pill--ok"' . $tip . '>' . esc_html__( 'Sent', 'signature-forms' ) . '</span>';
			} else {
				$mail = '<span class="esf-pill"' . $tip . '>' . esc_html( $r->mail_status ? __( 'Not sent', 'signature-forms' ) : '—' ) . '</span>';
			}
			echo '<tr class="' . ( 'unread' === $r->status ? 'is-unread' : '' ) . '"><th class="check-column"><input class="esf-cb" type="checkbox" name="ids[]" value="' . (int) $r->id . '"></th>';
			echo '<td>' . (int) $r->id . '</td>';
			echo '<td><a class="esf-form-title" href="' . esc_url( $view ) . '">' . esc_html( wp_trim_words( implode( ' · ', $summary ), 18 ) ) . '</a>' . ( 'unread' === $r->status ? ' <span class="esf-pill esf-pill--new">' . esc_html__( 'new', 'signature-forms' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $names[ $r->form_id ] ) ? $names[ $r->form_id ] : '#' . $r->form_id ) . '</td>';
			echo '<td>' . esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $r->created_at ) ) . '</td>';
			echo '<td>' . $mail . '</td>'; // phpcs:ignore
			echo '<td><a class="button" href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'signature-forms' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<div class="esf-bulk"><select name="bulk"><option value="">' . esc_html__( 'Bulk actions', 'signature-forms' ) . '</option><option value="delete">' . esc_html__( 'Delete permanently', 'signature-forms' ) . '</option><option value="read">' . esc_html__( 'Mark as read', 'signature-forms' ) . '</option><option value="export">' . esc_html__( 'Export selected (CSV)', 'signature-forms' ) . '</option></select> <button class="button" onclick="var b=this.form.bulk.value;return b!==\'delete\'||confirm(\'' . esc_js( __( 'Delete selected entries permanently?', 'signature-forms' ) ) . '\')">' . esc_html__( 'Apply', 'signature-forms' ) . '</button>';
		$pages = (int) ceil( $res['total'] / 20 );
		if ( $pages > 1 ) {
			echo '<span class="esf-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</span>'; // phpcs:ignore
		}
		/* translators: %d: number of entries. */
		echo '<span class="esf-muted">' . esc_html( sprintf( _n( '%d entry', '%d entries', $res['total'], 'signature-forms' ), $res['total'] ) ) . '</span></div></form></div>';
	}

	/**
	 * View.
	 *
	 * @param mixed $id The $id value.
	 */
	public static function view( $id ) {
		$e = ESF_DB::get_entry( $id );
		echo '<div class="wrap esf-admin">';
		if ( ! $e ) {
			echo '<p>' . esc_html__( 'Entry not found.', 'signature-forms' ) . '</p></div>';
			return;
		}
		if ( 'unread' === $e->status ) {
			ESF_DB::update_entry( $id, array( 'status' => 'read' ) );
		}
		$resend = wp_nonce_url( admin_url( 'admin-post.php?action=esf_resend&entry=' . $id ), 'esf_resend_' . $id );
		$pdf    = wp_nonce_url( admin_url( 'admin-post.php?action=esf_entry_pdf&entry=' . $id ), 'esf_pdf_' . $id );
		$back   = admin_url( 'admin.php?page=esf-entries&form_id=' . $e->form_id );
		ESF_Admin::header(
			/* translators: %d: entry number. */
			sprintf( __( 'Entry #%d', 'signature-forms' ), $id ),
			'<a class="button" href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'Back', 'signature-forms' ) . '</a> <a class="button" target="_blank" rel="noopener" href="' . esc_url( $pdf ) . '"><span class="dashicons dashicons-pdf" style="vertical-align:-4px"></span> ' . esc_html__( 'View PDF', 'signature-forms' ) . '</a> <a class="button" href="' . esc_url( $pdf . '&download=1' ) . '">' . esc_html__( 'Download', 'signature-forms' ) . '</a> <a class="button" href="' . esc_url( $resend ) . '">' . esc_html__( 'Resend emails', 'signature-forms' ) . '</a>'
		);
		if ( 'resent' === esf_request( 'esf_msg' ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Notifications re-sent: ', 'signature-forms' ) . esc_html( $e->mail_status ) . '</p></div>';
		}
		$sig_url = ESF_DB::upload_dir()['url'];
		echo '<div class="esf-entry-layout"><div class="esf-card esf-entry esf-print-area"><h2 class="esf-print-title">' . esc_html( get_the_title( $e->form_id ) ) . ' <span class="esf-muted">#' . (int) $id . '</span></h2><table class="esf-entry-table">';
		$sec = '';
		foreach ( (array) $e->data as $d ) {
			if ( ! empty( $d['section'] ) && $d['section'] !== $sec ) {
				$sec = $d['section'];
				echo '<tr class="esf-entry-sec"><td colspan="2">' . esc_html( $sec ) . '</td></tr>';
			}
			if ( 'signature' === $d['type'] ) {
				$method = isset( $d['parts']['method'] ) ? ucfirst( $d['parts']['method'] ) : 'Draw';
				/* translators: %s: signing method, such as Draw, Type or Upload. */
				$val = ! empty( $d['file'] ) ? '<img class="esf-entry-sig" src="' . esc_url( $sig_url . '/' . basename( $d['file'] ) ) . '" alt="signature"><br><span class="esf-muted">' . esc_html( sprintf( __( 'Method: %s', 'signature-forms' ), $method ) ) . '</span> · <a href="' . esc_url( $sig_url . '/' . basename( $d['file'] ) ) . '" download class="esf-noprint">' . esc_html__( 'Download PNG', 'signature-forms' ) . '</a>' : '—';
			} elseif ( 'upload' === $d['type'] ) {
				$links = array();
				foreach ( array_filter( explode( "\n", $d['value'] ) ) as $u ) {
					$links[] = '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">📎 ' . esc_html( preg_replace( '/^[A-Za-z0-9]{12}-/', '', basename( $u ) ) ) . '</a>';
				}
				$val = $links ? implode( '<br>', $links ) : '<span class="esf-muted">—</span>';
			} else {
				$val = '' === $d['value'] ? '<span class="esf-muted">—</span>' : nl2br( esc_html( $d['value'] ) );
				if ( 'consent' === $d['type'] && $d['value'] ) {
					$val = '<span class="esf-pill esf-pill--ok">✓ ' . esc_html( $d['value'] ) . '</span>';
				}
			}
			echo '<tr><th>' . esc_html( $d['label'] ) . '</th><td>' . $val . '</td></tr>'; // phpcs:ignore
		}
		/* translators: 1: submission date and time, 2: IP address. */
		echo '</table><p class="esf-print-meta">' . esc_html( sprintf( __( 'Submitted %1$s from IP %2$s', 'signature-forms' ), mysql2date( 'd-m-Y H:i', $e->created_at ), $e->ip ) ) . '</p></div>';
		echo '<aside class="esf-card esf-entry-meta esf-noprint"><h3>' . esc_html__( 'Details', 'signature-forms' ) . '</h3><dl>';
		$meta = array(
			__( 'Form', 'signature-forms' )         => get_the_title( $e->form_id ),
			__( 'Submitted', 'signature-forms' )    => mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $e->created_at ),
			__( 'IP address', 'signature-forms' )   => $e->ip,
			__( 'Page', 'signature-forms' )         => $e->page_url,
			__( 'Browser', 'signature-forms' )      => $e->user_agent,
			__( 'Email status', 'signature-forms' ) => $e->mail_status ? $e->mail_status : '—',
		);
		foreach ( $meta as $k => $v ) {
			echo '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
		}
		$del = wp_nonce_url( admin_url( 'admin-post.php?action=esf_entries_bulk&bulk=delete&ids[]=' . $id . '&form_id=' . $e->form_id ), 'esf_entries_bulk' );
		echo '</dl><a class="button esf-danger" href="' . esc_url( $del ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this entry permanently?', 'signature-forms' ) ) . '\')">' . esc_html__( 'Delete entry', 'signature-forms' ) . '</a></aside></div></div>';
	}

	/**
	 * Bulk.
	 */
	public static function bulk() {
		self::check( 'esf_entries_bulk' );
		$req     = $_REQUEST; // phpcs:ignore
		$ids     = isset( $req['ids'] ) ? array_map( 'absint', (array) $req['ids'] ) : array();
		$action  = isset( $req['bulk'] ) ? sanitize_key( $req['bulk'] ) : '';
		$form_id = isset( $req['form_id'] ) ? absint( $req['form_id'] ) : 0;
		if ( $ids && 'export' === $action ) {
			self::output_csv(
				ESF_DB::query_entries(
					array(
						'ids'      => $ids,
						'per_page' => 0,
					)
				)['rows']
			);
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				ESF_DB::delete_entry( $id );
			} elseif ( 'read' === $action ) {
				ESF_DB::update_entry( $id, array( 'status' => 'read' ) );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=esf-entries&form_id=' . $form_id . ( 'delete' === $action ? '&esf_msg=entry_del' : '' ) ) );
		exit;
	}

	/**
	 * Export.
	 */
	public static function export() {
		self::check( 'esf_export' );
		$form_id = absint( esf_request( 'form_id' ) );
		self::output_csv(
			ESF_DB::query_entries(
				array(
					'form_id'  => $form_id,
					'per_page' => 0,
				)
			)['rows']
		);
	}

	/**
	 * Csv cell.
	 *
	 * @param mixed $v The $v value.
	 */
	private static function csv_cell( $v ) {
		$v = (string) $v;
		// Prevent CSV/formula injection in Excel.
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! preg_match( '/^[+\-]?[0-9][0-9\s\-().]*$/', $v ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	/**
	 * One CSV line, every field quoted so commas and line breaks stay inside the cell.
	 *
	 * @param array $fields Cells to join into one CSV line.
	 */
	private static function csv_line( array $fields ) {
		$out = array();
		foreach ( $fields as $field ) {
			$out[] = '"' . str_replace( '"', '""', (string) $field ) . '"';
		}
		return implode( ',', $out );
	}

	/**
	 * Output csv.
	 *
	 * @param mixed $rows The $rows value.
	 */
	private static function output_csv( $rows ) {
		$cols = array();
		foreach ( $rows as $r ) {
			foreach ( (array) $r->data as $k => $d ) {
				if ( ! isset( $cols[ $k ] ) ) {
					$cols[ $k ] = $d['label'];
				}
			}
		}
		$lines   = array();
		$lines[] = self::csv_line( array_merge( array( 'Entry ID', 'Form', 'Submitted' ), array_values( $cols ), array( 'IP' ) ) );
		foreach ( $rows as $r ) {
			$line = array( $r->id, get_the_title( $r->form_id ), $r->created_at );
			foreach ( array_keys( $cols ) as $k ) {
				$line[] = self::csv_cell( isset( $r->data[ $k ]['value'] ) ? $r->data[ $k ]['value'] : '' );
			}
			$line[]  = $r->ip;
			$lines[] = self::csv_line( $line );
		}
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="esign-entries-' . gmdate( 'Y-m-d' ) . '.csv"' );
		// UTF-8 byte-order mark so Excel reads non-English names correctly. Plain CSV download, not HTML.
		echo "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file body.
		exit;
	}

	/**
	 * Pdf.
	 */
	public static function pdf() {
		$id = absint( esf_request( 'entry' ) );
		self::check( 'esf_pdf_' . $id );
		$e = ESF_DB::get_entry( $id );
		if ( ! $e ) {
			wp_die( esc_html__( 'Entry not found.', 'signature-forms' ) );
		}
		$bin = ESF_PDF::render(
			$e->form_id,
			$id,
			(array) $e->data,
			ESF_Forms::get_settings( $e->form_id ),
			array(
				'ip'   => $e->ip,
				'date' => mysql2date( 'd-m-Y H:i', $e->created_at ),
			)
		);
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( '1' === esf_request( 'download' ) ? 'attachment' : 'inline' ) . '; filename="' . sanitize_file_name( get_the_title( $e->form_id ) . '-entry-' . $id ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $bin ) );
		echo $bin; // phpcs:ignore
		exit;
	}

	/**
	 * Resend.
	 */
	public static function resend() {
		$id = absint( esf_request( 'entry' ) );
		self::check( 'esf_resend_' . $id );
		$e = ESF_DB::get_entry( $id );
		if ( $e ) {
			$status = ESF_Mailer::send_notifications( $e->form_id, $id, $e->data, ESF_Forms::get_settings( $e->form_id ) );
			ESF_DB::update_entry( $id, array( 'mail_status' => substr( $status, 0, 250 ) ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=esf-entries&entry=' . $id . '&esf_msg=resent' ) );
		exit;
	}
}
