<?php
/**
 * Admin menu, forms list and form actions.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, forms list, form actions (create/duplicate/delete).
 */
class ESF_Admin {
	const CAP = 'manage_options';

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'mail_alert' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_esf_new_form', array( __CLASS__, 'new_form' ) );
		add_action( 'admin_post_esf_duplicate_form', array( __CLASS__, 'duplicate_form' ) );
		add_action( 'admin_post_esf_delete_form', array( __CLASS__, 'delete_form' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( ESF_FILE ),
			function ( $links ) {
				array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=esf-forms' ) ) . '">' . esc_html__( 'Forms', 'signature-forms' ) . '</a>' );
				return $links;
			}
		);
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$unread = ESF_DB::count_entries( 0, 'unread' );
		$bubble = $unread ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '';
		add_menu_page( __( 'Signature Forms', 'signature-forms' ), __( 'Signature Forms', 'signature-forms' ) . $bubble, self::CAP, 'esf-forms', array( __CLASS__, 'page_forms' ), 'dashicons-edit-page', 30 );
		add_submenu_page( 'esf-forms', __( 'Forms', 'signature-forms' ), __( 'All Forms', 'signature-forms' ), self::CAP, 'esf-forms', array( __CLASS__, 'page_forms' ) );
		add_submenu_page( 'esf-forms', __( 'Add New Form', 'signature-forms' ), __( 'Add New', 'signature-forms' ), self::CAP, 'esf-new', array( __CLASS__, 'page_new' ) );
		add_submenu_page( 'esf-forms', __( 'Entries', 'signature-forms' ), __( 'Entries', 'signature-forms' ) . $bubble, self::CAP, 'esf-entries', array( 'ESF_Entries', 'page' ) );
		add_submenu_page( 'esf-forms', __( 'Email Delivery', 'signature-forms' ), __( 'Email Delivery', 'signature-forms' ), self::CAP, 'esf-mail', array( 'ESF_Mail_Log', 'page' ) );
		add_submenu_page( 'esf-forms', __( 'Settings', 'signature-forms' ), __( 'Settings', 'signature-forms' ), self::CAP, 'esf-settings', array( 'ESF_Settings', 'page' ) );
		// Registered under our menu (so it gets a proper page title) and hidden from the sidebar.
		add_submenu_page( 'esf-forms', __( 'Edit Form', 'signature-forms' ), __( 'Edit Form', 'signature-forms' ), self::CAP, 'esf-builder', array( 'ESF_Builder', 'page' ) );
		add_action(
			'admin_head',
			function () {
				echo '<style>#adminmenu a[href="admin.php?page=esf-builder"]{display:none}#adminmenu li:has(> a[href="admin.php?page=esf-builder"]){display:none}</style>';
			}
		);
	}

	/**
	 * Assets.
	 *
	 * @param mixed $hook The $hook value.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'esf-' ) ) {
			return;
		}
		wp_enqueue_style( 'esf-admin', ESF_URL . 'assets/css/admin.css', array(), esf_ver( 'assets/css/admin.css' ) );
		if ( false !== strpos( $hook, 'esf-builder' ) ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'esf-builder', ESF_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ), esf_ver( 'assets/js/builder.js' ), true );
			wp_localize_script(
				'esf-builder',
				'ESFBuilder',
				array(
					'types'        => ESF_Forms::field_types(),
					'operators'    => ESF_Forms::operators(),
					'noteDefaults' => ESF_Forms::notification_defaults(),
					'adminEmail'   => get_option( 'admin_email' ),
				)
			);
		}
	}

	/**
	 * Header.
	 *
	 * @param mixed $title The $title value.

	 * @param mixed $actions The $actions value.
	 */
	public static function header( $title, $actions = '' ) {
		echo '<div class="esf-admin-header"><div class="esf-admin-brand"><span class="dashicons dashicons-edit-page"></span>' . esc_html__( 'Signature Forms', 'signature-forms' ) . '</div><h1>' . esc_html( $title ) . '</h1><div class="esf-admin-actions">' . $actions . '</div></div>'; // phpcs:ignore
	}

	/**
	 * Page forms.
	 */
	/**
	 * Summary cards shown above the forms list.
	 *
	 * @param array $forms Form posts.
	 */
	private static function stats( $forms ) {
		$published = 0;
		foreach ( $forms as $f ) {
			if ( 'publish' === $f->post_status ) {
				++$published;
			}
		}
		$unread = ESF_DB::count_entries( 0, 'unread' );
		echo '<div class="esf-stats">';
		echo self::stat_card( __( 'Forms', 'signature-forms' ), count( $forms ), /* translators: %d: number of published forms. */ sprintf( __( '%d published', 'signature-forms' ), $published ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in stat_card().
		echo self::stat_card( __( 'Entries', 'signature-forms' ), ESF_DB::count_entries(), __( 'all time', 'signature-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in stat_card().
		echo self::stat_card( __( 'New entries', 'signature-forms' ), $unread, __( 'not opened yet', 'signature-forms' ), $unread ? 'is-alert' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in stat_card().
		echo '</div>';
	}

	/**
	 * One summary card.
	 *
	 * @param string $label    Card title.
	 * @param int    $value    Number to show.
	 * @param string $note     Short line under the number.
	 * @param string $css_class Optional extra class.
	 * @return string HTML.
	 */
	private static function stat_card( $label, $value, $note, $css_class = '' ) {
		return '<div class="esf-stat ' . esc_attr( $css_class ) . '"><span class="esf-stat-label">' . esc_html( $label ) . '</span><strong class="esf-stat-value">' . esc_html( number_format_i18n( (int) $value ) ) . '</strong><span class="esf-stat-note">' . esc_html( $note ) . '</span></div>';
	}

	/**
	 * Renders the Forms list screen.
	 */
	/**
	 * Developer credit card: photo (or initials), name and WordPress.org profile.
	 *
	 * Put a square photo at assets/images/developer.jpg to replace the initials.
	 */
	public static function developer_card() {
		$photo = ESF_DIR . 'assets/images/developer.jpg';
		echo '<aside class="esf-card esf-dev" aria-label="' . esc_attr__( 'About the developer', 'signature-forms' ) . '">';
		if ( file_exists( $photo ) ) {
			echo '<img class="esf-dev-photo" src="' . esc_url( ESF_URL . 'assets/images/developer.jpg' ) . '" alt="' . esc_attr__( 'Nasim Miah', 'signature-forms' ) . '" width="72" height="72" loading="lazy">';
		} else {
			echo '<span class="esf-dev-initials" aria-hidden="true">NM</span>';
		}
		echo '<div class="esf-dev-body"><p class="esf-dev-kicker">' . esc_html__( 'Developed by', 'signature-forms' ) . '</p>';
		echo '<h3 class="esf-dev-name">' . esc_html__( 'Nasim Miah', 'signature-forms' ) . '</h3>';
		echo '<p class="esf-dev-text">' . esc_html__( 'Thank you for using Signature Forms. Questions, feature ideas and bug reports are welcome.', 'signature-forms' ) . '</p>';
		echo '<div class="esf-dev-actions"><a class="button" href="https://profiles.wordpress.org/muddassirnasim/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View WordPress.org profile', 'signature-forms' ) . '</a></div></div></aside>';
	}

	/**
	 * Renders the Forms list screen.
	 */
	public static function page_forms() {
		$forms = get_posts(
			array(
				'post_type'   => ESF_Forms::CPT,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		echo '<div class="wrap esf-admin">';
		self::header( __( 'Forms', 'signature-forms' ), '<a class="button button-primary esf-btn-lg" href="' . esc_url( admin_url( 'admin.php?page=esf-new' ) ) . '">+ ' . esc_html__( 'Create form', 'signature-forms' ) . '</a>' );
		self::notices();
		self::stats( $forms );
		if ( ! $forms ) {
			echo '<div class="esf-card esf-empty"><h2>' . esc_html__( 'No forms yet', 'signature-forms' ) . '</h2><p>' . esc_html__( 'Create your first form from a template.', 'signature-forms' ) . '</p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=esf-new' ) ) . '">' . esc_html__( 'Create form', 'signature-forms' ) . '</a></div></div>';
			return;
		}
		echo '<div class="esf-card esf-table-card"><table class="widefat esf-table"><thead><tr><th>' . esc_html__( 'Form', 'signature-forms' ) . '</th><th>' . esc_html__( 'Shortcode', 'signature-forms' ) . '</th><th>' . esc_html__( 'Entries', 'signature-forms' ) . '</th><th>' . esc_html__( 'Status', 'signature-forms' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $forms as $f ) {
			$edit    = admin_url( 'admin.php?page=esf-builder&form_id=' . $f->ID );
			$entries = admin_url( 'admin.php?page=esf-entries&form_id=' . $f->ID );
			$dup     = wp_nonce_url( admin_url( 'admin-post.php?action=esf_duplicate_form&form_id=' . $f->ID ), 'esf_form_' . $f->ID );
			$del     = wp_nonce_url( admin_url( 'admin-post.php?action=esf_delete_form&form_id=' . $f->ID ), 'esf_form_' . $f->ID );
			$prev    = add_query_arg( 'esf_preview', $f->ID, home_url( '/' ) );
			$count   = ESF_DB::count_entries( $f->ID );
			$unread  = ESF_DB::count_entries( $f->ID, 'unread' );
			echo '<tr>';
			/* translators: %s: time since the form was last changed, such as 2 hours. */
			echo '<td><a class="esf-form-title" href="' . esc_url( $edit ) . '">' . esc_html( $f->post_title ) . '</a><div class="esf-muted">' . esc_html( sprintf( __( 'Updated %s ago', 'signature-forms' ), human_time_diff( strtotime( $f->post_modified_gmt ), time() ) ) ) . '</div></td>';
			echo '<td><code class="esf-copy" title="' . esc_attr__( 'Click to copy', 'signature-forms' ) . '">[esign_form id="' . (int) $f->ID . '"]</code></td>';
			echo '<td><a href="' . esc_url( $entries ) . '">' . (int) $count . '</a>' . ( $unread ? ' <span class="esf-pill esf-pill--new">' . (int) $unread . ' ' . esc_html__( 'new', 'signature-forms' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . ( 'publish' === $f->post_status ? '<span class="esf-pill esf-pill--ok">' . esc_html__( 'Published', 'signature-forms' ) . '</span>' : '<span class="esf-pill">' . esc_html__( 'Draft', 'signature-forms' ) . '</span>' ) . '</td>';
			echo '<td class="esf-row-actions"><a class="button" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'signature-forms' ) . '</a> <a class="button" target="_blank" href="' . esc_url( $prev ) . '">' . esc_html__( 'Preview', 'signature-forms' ) . '</a> <a class="button" href="' . esc_url( $dup ) . '">' . esc_html__( 'Duplicate', 'signature-forms' ) . '</a> <a class="button esf-danger" href="' . esc_url( $del ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this form? Its entries are kept.', 'signature-forms' ) ) . '\')">' . esc_html__( 'Delete', 'signature-forms' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<script>document.querySelectorAll(".esf-copy").forEach(function(c){c.addEventListener("click",function(){navigator.clipboard&&navigator.clipboard.writeText(c.textContent);c.classList.add("is-copied");setTimeout(function(){c.classList.remove("is-copied")},1200)})})</script>';
		self::developer_card();
		echo '</div>';
	}

	/**
	 * Page new.
	 */
	public static function page_new() {
		echo '<div class="wrap esf-admin">';
		self::header( __( 'Create a new form', 'signature-forms' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="esf-card esf-new-form">';
		wp_nonce_field( 'esf_new_form' );
		echo '<input type="hidden" name="action" value="esf_new_form">';
		echo '<label class="esf-field-label" for="esf-title">' . esc_html__( 'Form name', 'signature-forms' ) . '</label><input id="esf-title" class="regular-text esf-input-lg" name="title" required placeholder="' . esc_attr__( 'e.g. NEA Form', 'signature-forms' ) . '">';
		echo '<p class="esf-field-label">' . esc_html__( 'Start from', 'signature-forms' ) . '</p><div class="esf-templates">';
		$i = 0;
		foreach ( ESF_Templates::templates() as $k => $label ) {
			echo '<label class="esf-template"><input type="radio" name="template" value="' . esc_attr( $k ) . '"' . checked( 0, $i++, false ) . '><span><strong>' . esc_html( $label ) . '</strong></span></label>';
		}
		echo '</div><p><button class="button button-primary esf-btn-lg">' . esc_html__( 'Create & open builder', 'signature-forms' ) . '</button></p></form></div>';
	}

	/**
	 * New form.
	 */
	public static function new_form() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'esf_new_form' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$tpl = sanitize_key( esf_request( 'template', 'POST', 'blank' ) );
		$id  = ESF_Templates::create_from_template( array_key_exists( $tpl, ESF_Templates::templates() ) ? $tpl : 'blank' );
		$t   = esf_request( 'title', 'POST' );
		if ( $id && $t ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $t,
				)
			);
		}
		wp_safe_redirect( admin_url( 'admin.php?page=esf-builder&form_id=' . $id ) );
		exit;
	}

	/**
	 * Duplicate form.
	 */
	public static function duplicate_form() {
		$id = absint( esf_request( 'form_id' ) );
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'esf_form_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$src = get_post( $id );
		if ( $src && ESF_Forms::CPT === $src->post_type ) {
			$new = wp_insert_post(
				array(
					'post_type'   => ESF_Forms::CPT,
					'post_status' => 'draft',
					'post_title'  => $src->post_title . ' (copy)',
				)
			);
			update_post_meta( $new, '_esf_fields', wp_slash( get_post_meta( $id, '_esf_fields', true ) ) );
			update_post_meta( $new, '_esf_settings', ESF_Forms::get_settings( $id ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=esf-forms&esf_msg=duplicated' ) );
		exit;
	}

	/**
	 * Delete form.
	 */
	public static function delete_form() {
		$id = absint( esf_request( 'form_id' ) );
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'esf_form_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$p = get_post( $id );
		if ( $p && ESF_Forms::CPT === $p->post_type ) {
			wp_trash_post( $id );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=esf-forms&esf_msg=deleted' ) );
		exit;
	}

	/**
	 * Notices.
	 */
	public static function notices() {
		$msgs = array(
			'saved'      => __( 'Form saved.', 'signature-forms' ),
			'duplicated' => __( 'Form duplicated as a draft.', 'signature-forms' ),
			'deleted'    => __( 'Form moved to trash.', 'signature-forms' ),
			'entry_del'  => __( 'Entries deleted.', 'signature-forms' ),
			'settings'   => __( 'Settings saved.', 'signature-forms' ),
		);
		$k    = sanitize_key( esf_request( 'esf_msg' ) );
		if ( isset( $msgs[ $k ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $k ] ) . '</p></div>';
		}
	}

	/**
	 * Warns admins on every screen when submission emails could not be delivered after all retries.
	 */
	public static function mail_alert() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$alerts = get_option( 'esf_mail_alert', array() );
		$final  = is_array( $alerts ) ? array_filter(
			$alerts,
			function ( $a ) {
				return ! empty( $a['final'] );
			}
		) : array();
		if ( ! $final ) {
			return;
		}
		$count = count( $final );
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Signature Forms:', 'signature-forms' ) . '</strong> ';
		/* translators: %d: number of submissions. */
		echo esc_html( sprintf( _n( 'The email for %d form submission could not be delivered, even after retrying.', 'The emails for %d form submissions could not be delivered, even after retrying.', $count, 'signature-forms' ), $count ) );
		echo ' ' . esc_html__( 'The answers are safe in Entries. Open an entry and click Resend, or check Email Delivery for the reason.', 'signature-forms' );
		echo ' <a href="' . esc_url( admin_url( 'admin.php?page=esf-entries' ) ) . '">' . esc_html__( 'View entries', 'signature-forms' ) . '</a> · <a href="' . esc_url( admin_url( 'admin.php?page=esf-mail&status=failed' ) ) . '">' . esc_html__( 'Email Delivery', 'signature-forms' ) . '</a></p></div>';
	}
}
