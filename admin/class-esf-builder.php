<?php
/**
 * Form builder screen.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form builder: fields, behaviour, email notifications, PDF, integrations, appearance.
 */
class ESF_Builder {

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_action( 'admin_post_esf_save_form', array( __CLASS__, 'save' ) );
	}

	/**
	 * Validates and saves the posted data.
	 */
	public static function save() {
		$id = absint( esf_request( 'form_id', 'POST' ) );
		if ( ! current_user_can( ESF_Admin::CAP ) || ! check_admin_referer( 'esf_save_form_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'signature-forms' ) );
		}
		$post = get_post( $id );
		if ( ! $post || ESF_Forms::CPT !== $post->post_type ) {
			wp_die( esc_html__( 'Form not found.', 'signature-forms' ) );
		}
		$fields = isset( $_POST['esf_fields_json'] ) ? json_decode( wp_unslash( $_POST['esf_fields_json'] ), true ) : array(); // phpcs:ignore -- sanitized in save_fields.
		ESF_Forms::save_fields( $id, is_array( $fields ) ? $fields : array() );
		$notes = isset( $_POST['esf_notifications_json'] ) ? json_decode( wp_unslash( $_POST['esf_notifications_json'] ), true ) : array(); // phpcs:ignore -- sanitized in save_notifications.
		ESF_Forms::save_notifications( $id, is_array( $notes ) ? $notes : array() );
		update_post_meta( $id, '_esf_settings', ESF_Forms::sanitize_settings( isset( $_POST['esf_settings'] ) ? (array) $_POST['esf_settings'] : array() ) ); // phpcs:ignore
		wp_update_post(
			array(
				'ID'          => $id,
				'post_title'  => isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : $post->post_title,
				'post_status' => ( isset( $_POST['post_status'] ) && 'draft' === $_POST['post_status'] ) ? 'draft' : 'publish',
			)
		);
		$tab = isset( $_POST['esf_tab'] ) ? sanitize_key( $_POST['esf_tab'] ) : 'fields';
		wp_safe_redirect( admin_url( 'admin.php?page=esf-builder&form_id=' . $id . '&esf_msg=saved&tab=' . $tab ) );
		exit;
	}

	/**
	 * Row.
	 *
	 * @param mixed $label The $label value.

	 * @param mixed $control The $control value.

	 * @param mixed $help The $help value.
	 */
	private static function row( $label, $control, $help = '' ) {
		return '<div class="esf-set-row"><label class="esf-set-label">' . esc_html( $label ) . '</label><div class="esf-set-control">' . $control . ( $help ? '<p class="description">' . $help . '</p>' : '' ) . '</div></div>';
	}

	/**
	 * Builds a text input control.
	 *
	 * @param mixed $s The $s value.

	 * @param mixed $key The $key value.

	 * @param mixed $type The $type value.

	 * @param mixed $attrs The $attrs value.
	 */
	private static function text( $s, $key, $type = 'text', $attrs = '' ) {
		$cls = false === strpos( $attrs, 'class=' ) ? 'class="regular-text" ' : '';
		return '<input type="' . esc_attr( $type ) . '" ' . $cls . 'name="esf_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '" ' . $attrs . '>';
	}

	/**
	 * Textarea.
	 *
	 * @param mixed $s The $s value.

	 * @param mixed $key The $key value.

	 * @param mixed $rows The $rows value.

	 * @param mixed $cls The $cls value.
	 */
	private static function textarea( $s, $key, $rows = 4, $cls = 'large-text' ) {
		return '<textarea class="' . esc_attr( $cls ) . '" rows="' . (int) $rows . '" name="esf_settings[' . esc_attr( $key ) . ']">' . esc_textarea( $s[ $key ] ) . '</textarea>';
	}

	/**
	 * Toggle.
	 *
	 * @param mixed $s The $s value.

	 * @param mixed $key The $key value.

	 * @param mixed $label The $label value.
	 */
	private static function toggle( $s, $key, $label ) {
		return '<label class="esf-toggle"><input type="hidden" name="esf_settings[' . esc_attr( $key ) . ']" value=""><input type="checkbox" name="esf_settings[' . esc_attr( $key ) . ']" value="1"' . checked( '1', $s[ $key ], false ) . '><span class="esf-toggle-ui"></span>' . esc_html( $label ) . '</label>';
	}

	/**
	 * Select.
	 *
	 * @param mixed $s The $s value.

	 * @param mixed $key The $key value.

	 * @param mixed $opts The $opts value.

	 * @param mixed $attrs The $attrs value.
	 */
	private static function select( $s, $key, $opts, $attrs = '' ) {
		$h = '<select name="esf_settings[' . esc_attr( $key ) . ']" ' . $attrs . '>';
		foreach ( $opts as $v => $l ) {
			$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $s[ $key ], (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $h . '</select>';
	}

	/**
	 * Renders the admin page.
	 */
	public static function page() {
		$id   = absint( esf_request( 'form_id' ) );
		$post = get_post( $id );
		if ( ! $post || ESF_Forms::CPT !== $post->post_type ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Form not found.', 'signature-forms' ) . '</p></div>';
			return;
		}
		$fields = ESF_Forms::get_fields( $id );
		$notes  = ESF_Forms::get_notifications( $id );
		$s      = ESF_Forms::get_settings( $id );
		$tab    = sanitize_key( esf_request( 'tab', 'GET', 'fields' ) );
		$types  = ESF_Forms::field_types();
		$tabs   = array(
			'fields'       => array( __( 'Form Fields', 'signature-forms' ), 'edit-page' ),
			'behaviour'    => array( __( 'Behaviour', 'signature-forms' ), 'randomize' ),
			'emails'       => array( __( 'Email Notifications', 'signature-forms' ), 'email-alt' ),
			'pdf'          => array( __( 'PDF', 'signature-forms' ), 'pdf' ),
			'integrations' => array( __( 'Integrations', 'signature-forms' ), 'admin-plugins' ),
			'appearance'   => array( __( 'Appearance', 'signature-forms' ), 'art' ),
		);
		$pages  = array( '' => __( '— Select a page —', 'signature-forms' ) );
		foreach ( get_pages( array( 'sort_column' => 'post_title' ) ) as $p ) {
			$pages[ $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		$captchas = array(
			'none'         => __( 'None (honeypot only)', 'signature-forms' ),
			'recaptcha_v2' => 'Google reCAPTCHA v2' . ( esf_option( 'recaptcha_v2_site' ) ? '' : ' – ' . __( 'keys not set', 'signature-forms' ) ),
			'recaptcha_v3' => 'Google reCAPTCHA v3' . ( esf_option( 'recaptcha_v3_site' ) ? '' : ' – ' . __( 'keys not set', 'signature-forms' ) ),
			'hcaptcha'     => 'hCaptcha' . ( esf_option( 'hcaptcha_site' ) ? '' : ' – ' . __( 'keys not set', 'signature-forms' ) ),
			'turnstile'    => 'Cloudflare Turnstile' . ( esf_option( 'turnstile_site' ) ? '' : ' – ' . __( 'keys not set', 'signature-forms' ) ),
		);
		$preview  = add_query_arg( 'esf_preview', $id, home_url( '/' ) );
		?>
		<div class="wrap esf-admin esf-builder-wrap"><h1 class="screen-reader-text"><?php esc_html_e( 'Edit form', 'signature-forms' ); ?></h1><hr class="wp-header-end">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="esf-builder-form">
				<?php wp_nonce_field( 'esf_save_form_' . $id ); ?>
				<input type="hidden" name="action" value="esf_save_form">
				<input type="hidden" name="form_id" value="<?php echo (int) $id; ?>">
				<input type="hidden" name="esf_tab" id="esf-tab-input" value="<?php echo esc_attr( $tab ); ?>">
				<textarea name="esf_fields_json" id="esf-fields-json" hidden><?php echo esc_textarea( wp_json_encode( $fields ) ); ?></textarea>
				<textarea name="esf_notifications_json" id="esf-notifications-json" hidden><?php echo esc_textarea( wp_json_encode( $notes ) ); ?></textarea>

				<div class="esf-builder-top">
					<a class="esf-back" href="<?php echo esc_url( admin_url( 'admin.php?page=esf-forms' ) ); ?>">&larr; <?php esc_html_e( 'All forms', 'signature-forms' ); ?></a>
					<input type="text" name="post_title" class="esf-title-input" value="<?php echo esc_attr( $post->post_title ); ?>" aria-label="<?php esc_attr_e( 'Form name', 'signature-forms' ); ?>">
					<code class="esf-copy" title="<?php esc_attr_e( 'Click to copy', 'signature-forms' ); ?>">[esign_form id="<?php echo (int) $id; ?>"]</code>
					<span class="esf-top-spacer"></span>
					<span class="esf-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'signature-forms' ); ?></span>
					<select name="post_status"><option value="publish"<?php selected( 'publish', $post->post_status ); ?>><?php esc_html_e( 'Published', 'signature-forms' ); ?></option><option value="draft"<?php selected( 'draft', $post->post_status ); ?>><?php esc_html_e( 'Draft', 'signature-forms' ); ?></option></select>
					<a class="button" target="_blank" href="<?php echo esc_url( $preview ); ?>"><span class="dashicons dashicons-visibility" style="vertical-align:-4px"></span> <?php esc_html_e( 'Preview', 'signature-forms' ); ?></a>
					<button class="button button-primary esf-btn-lg" type="submit"><?php esc_html_e( 'Save form', 'signature-forms' ); ?></button>
				</div>
				<?php ESF_Admin::notices(); ?>

				<div class="esf-shell">
				<nav class="esf-side" role="tablist" aria-label="<?php esc_attr_e( 'Customize form', 'signature-forms' ); ?>">
					<p class="esf-side-title"><?php esc_html_e( 'Customize form', 'signature-forms' ); ?></p>
					<?php foreach ( $tabs as $k => $t ) : ?>
						<button type="button" role="tab" class="esf-tab<?php echo $tab === $k ? ' is-active' : ''; ?>" data-tab="<?php echo esc_attr( $k ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $t[1] ); ?>"></span><?php echo esc_html( $t[0] ); ?><?php echo 'emails' === $k ? '<span class="esf-tab-count" id="esf-note-count">' . count( $notes ) . '</span>' : ''; ?></button>
					<?php endforeach; ?>
				</nav>

				<div class="esf-main">
				<section class="esf-panel" data-panel="fields"<?php echo 'fields' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-builder">
						<aside class="esf-palette">
							<?php
							$groups = array(
								'basic'    => __( 'Basic', 'signature-forms' ),
								'choice'   => __( 'Choice & date', 'signature-forms' ),
								'advanced' => __( 'Advanced', 'signature-forms' ),
								'layout'   => __( 'Layout', 'signature-forms' ),
							);
							foreach ( $groups as $g => $gl ) :
								?>
								<h3><?php echo esc_html( $gl ); ?></h3>
								<div class="esf-palette-grid">
								<?php
								foreach ( $types as $k => $t ) :
									if ( $t['group'] !== $g ) {
										continue;
									}
									?>
									<button type="button" class="esf-add-field" data-type="<?php echo esc_attr( $k ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $t['icon'] ); ?>"></span><?php echo esc_html( $t['label'] ); ?></button>
								<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</aside>
						<div class="esf-canvas">
							<div class="esf-canvas-head"><strong><?php esc_html_e( 'Form fields', 'signature-forms' ); ?></strong><span class="esf-muted"><?php esc_html_e( 'Drag to reorder · click a field to edit · "Page break" starts a new step', 'signature-forms' ); ?></span></div>
							<ul id="esf-field-list" class="esf-field-list"></ul>
							<div class="esf-canvas-empty" hidden><?php esc_html_e( 'No fields yet. Add one from the left.', 'signature-forms' ); ?></div>
						</div>
					</div>
				</section>

				<section class="esf-panel" data-panel="behaviour"<?php echo 'behaviour' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-card">
						<h2><?php esc_html_e( 'After submission', 'signature-forms' ); ?></h2>
						<div class="esf-choice-cards">
							<label class="esf-choice-card"><input type="radio" name="esf_settings[after_submit]" value="message"<?php checked( 'message', $s['after_submit'] ); ?>><span class="dashicons dashicons-format-chat"></span><strong><?php esc_html_e( 'Show a message', 'signature-forms' ); ?></strong><small><?php esc_html_e( 'Thank-you message on the same page.', 'signature-forms' ); ?></small></label>
							<label class="esf-choice-card"><input type="radio" name="esf_settings[after_submit]" value="redirect"<?php checked( 'redirect', $s['after_submit'] ); ?>><span class="dashicons dashicons-external"></span><strong><?php esc_html_e( 'Redirect to a page', 'signature-forms' ); ?></strong><small><?php esc_html_e( 'Send people to a thank-you page or URL.', 'signature-forms' ); ?></small></label>
						</div>
						<div class="esf-when" data-when="after_submit=message">
							<?php echo self::row( __( 'Success message', 'signature-forms' ), self::textarea( $s, 'success_message', 3 ), esc_html__( 'Merge tags like {name}, {entry_id} and field tags work here.', 'signature-forms' ) ); // phpcs:ignore ?>
							<?php echo self::row( __( 'Hide form', 'signature-forms' ), self::toggle( $s, 'hide_form_on_success', __( 'Hide the form after a successful submission', 'signature-forms' ) ) ); // phpcs:ignore ?>
						</div>
						<div class="esf-when" data-when="after_submit=redirect">
							<?php echo self::row( __( 'Redirect to page', 'signature-forms' ), self::select( $s, 'redirect_page', $pages, 'class="esf-wide-select"' ), esc_html__( 'Choose a page on this site…', 'signature-forms' ) ); // phpcs:ignore ?>
							<?php echo self::row( __( '…or a custom URL', 'signature-forms' ), self::text( $s, 'redirect_url', 'url', 'placeholder="https://"' ), esc_html__( 'Used when no page is selected. Tags work, e.g. https://example.com/thanks?ref={entry_id}', 'signature-forms' ) ); // phpcs:ignore ?>
							<?php echo self::row( __( 'New tab', 'signature-forms' ), self::toggle( $s, 'redirect_new_tab', __( 'Open the redirect in a new tab (shows the success message here)', 'signature-forms' ) ) ); // phpcs:ignore ?>
						</div>
					</div>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Steps & buttons', 'signature-forms' ); ?></h2>
						<?php
						echo self::row( __( 'Progress indicator', 'signature-forms' ), self::select( $s, 'progress', array( 'steps' => __( 'Numbered steps', 'signature-forms' ), 'bar' => __( 'Progress bar', 'signature-forms' ), 'none' => __( 'None', 'signature-forms' ) ) ), esc_html__( 'Shown only when the form has page breaks.', 'signature-forms' ) ); // phpcs:ignore
						echo self::row( __( 'First step name', 'signature-forms' ), self::text( $s, 'first_step_label' ) ); // phpcs:ignore
						echo self::row( __( 'Button labels', 'signature-forms' ), '<div class="esf-inline-inputs">' . self::text( $s, 'prev_text', 'text', 'class="small-input" aria-label="Previous"' ) . self::text( $s, 'next_text', 'text', 'class="small-input" aria-label="Next"' ) . self::text( $s, 'submit_text', 'text', 'class="small-input" aria-label="Submit"' ) . '</div>', esc_html__( 'Previous · Next · Submit', 'signature-forms' ) ); // phpcs:ignore
						?>
					</div>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Availability', 'signature-forms' ); ?></h2>
						<?php
						echo self::row( __( 'Open from', 'signature-forms' ), self::text( $s, 'open_date', 'datetime-local' ), esc_html__( 'Optional. Leave empty to accept submissions right away.', 'signature-forms' ) ); // phpcs:ignore
						echo self::row( __( 'Close on', 'signature-forms' ), self::text( $s, 'close_date', 'datetime-local' ) ); // phpcs:ignore
						echo self::row( __( 'Submission limit', 'signature-forms' ), self::text( $s, 'entry_limit', 'number', 'class="small-text" min="0"' ), esc_html__( 'Close the form after this many entries. Empty = unlimited.', 'signature-forms' ) ); // phpcs:ignore
						echo self::row( __( 'Closed message', 'signature-forms' ), self::textarea( $s, 'closed_message', 2 ) ); // phpcs:ignore
						echo self::row( __( 'Logged-in users only', 'signature-forms' ), self::toggle( $s, 'require_login', __( 'Only allow logged-in users to fill the form', 'signature-forms' ) ) ); // phpcs:ignore
						?>
					</div>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Data & spam protection', 'signature-forms' ); ?></h2>
						<?php
						echo self::row( __( 'Store entries', 'signature-forms' ), self::toggle( $s, 'store_entries', __( 'Save submissions in the database (Entries page)', 'signature-forms' ) ) ); // phpcs:ignore
						echo self::row( __( 'Honeypot', 'signature-forms' ), self::toggle( $s, 'honeypot', __( 'Invisible honeypot + rate limiting', 'signature-forms' ) ) ); // phpcs:ignore
						echo self::row( __( 'Captcha', 'signature-forms' ), self::select( $s, 'captcha', $captchas ), sprintf( /* translators: %s: link */ esc_html__( 'Add keys under %s.', 'signature-forms' ), '<a href="' . esc_url( admin_url( 'admin.php?page=esf-settings' ) ) . '">' . esc_html__( 'Signature Forms → Settings', 'signature-forms' ) . '</a>' ) ); // phpcs:ignore
						?>
					</div>
				</section>

				<section class="esf-panel" data-panel="emails"<?php echo 'emails' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Email Notifications', 'signature-forms' ); ?></h2>
						<p class="esf-intro"><?php esc_html_e( 'Send customised emails to your team and to the person who filled the form. Each notification can go to several people (separate addresses with commas), be routed by answers, or only send when conditions match.', 'signature-forms' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=esf-settings' ) ); ?>"><?php esc_html_e( 'Set up SMTP for reliable delivery.', 'signature-forms' ); ?></a></p>
						<?php
						if ( ! array_filter(
							$fields,
							function ( $f ) {
								return 'email' === $f['type']; }
						) ) :
							?>
							<div class="esf-notice-box"><strong><?php esc_html_e( 'No email field yet', 'signature-forms' ); ?></strong><p><?php esc_html_e( 'Add an Email field to the form so the person who fills it in receives a confirmation. Your team notification is sent either way.', 'signature-forms' ); ?></p></div>
						<?php endif; ?>
						<ul class="esf-notes" id="esf-notes"></ul>
						<button type="button" class="esf-add-note" id="esf-add-note"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e( 'Add email notification', 'signature-forms' ); ?></button>
					</div>
				</section>

				<section class="esf-panel" data-panel="pdf"<?php echo 'pdf' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-card">
						<h2><?php esc_html_e( 'PDF of each submission', 'signature-forms' ); ?></h2>
						<p class="esf-intro"><?php esc_html_e( 'A clean A4 PDF with every answer and the signature image is generated for each entry. Attach it to any email notification (Advanced tab) and download it from the entry screen.', 'signature-forms' ); ?></p>
						<?php
						echo self::row( __( 'Enable PDF', 'signature-forms' ), self::toggle( $s, 'pdf_enabled', __( 'Generate PDFs for this form', 'signature-forms' ) ) ); // phpcs:ignore
						echo self::row( __( 'PDF title', 'signature-forms' ), self::text( $s, 'pdf_title' ), esc_html__( 'Supports tags, e.g. NEA Form – {deceased_name}', 'signature-forms' ) ); // phpcs:ignore
						?>
					</div>
				</section>

				<section class="esf-panel" data-panel="integrations"<?php echo 'integrations' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Webhook', 'signature-forms' ); ?></h2>
						<p class="esf-intro"><?php esc_html_e( 'Send every submission as JSON to another app — Zapier, Make, n8n, Google Apps Script, your CRM — to connect Google Sheets, Slack, HubSpot, Mailchimp and more.', 'signature-forms' ); ?></p>
						<?php echo self::row( __( 'Webhook URL', 'signature-forms' ), self::text( $s, 'webhook_url', 'url', 'class="large-text" placeholder="https://hooks.zapier.com/…"' ), esc_html__( 'Payload: form_id, form_name, entry_id, submitted, fields {key: value}, labels.', 'signature-forms' ) ); // phpcs:ignore ?>
					</div>
				</section>

				<section class="esf-panel" data-panel="appearance"<?php echo 'appearance' === $tab ? '' : ' hidden'; ?>>
					<div class="esf-card">
						<h2><?php esc_html_e( 'Appearance', 'signature-forms' ); ?></h2>
						<?php
						echo self::row( __( 'Accent colour', 'signature-forms' ), '<input type="text" class="esf-color" name="esf_settings[accent_color]" value="' . esc_attr( $s['accent_color'] ) . '">', esc_html__( 'Buttons, progress, focus rings, email header and PDF.', 'signature-forms' ) ); // phpcs:ignore
						echo self::row( __( 'Style', 'signature-forms' ), self::select( $s, 'style', array( 'card' => __( 'Card (white panel with shadow)', 'signature-forms' ), 'flat' => __( 'Flat (blends into the page)', 'signature-forms' ) ) ) ); // phpcs:ignore
						echo self::row( __( 'Custom CSS', 'signature-forms' ), self::textarea( $s, 'custom_css', 6, 'large-text code' ), esc_html__( 'Optional. Target the form with .esf-wrap', 'signature-forms' ) ); // phpcs:ignore
						?>
					</div>
				</section>
				</div>
				</div>
			</form>
		</div>

		<div class="esf-modal" id="esf-note-modal" hidden role="dialog" aria-modal="true" aria-labelledby="esf-note-modal-title">
			<div class="esf-modal-box">
				<div class="esf-modal-head"><h2 id="esf-note-modal-title"><?php esc_html_e( 'Email Notification', 'signature-forms' ); ?></h2><button type="button" class="esf-modal-x" aria-label="<?php esc_attr_e( 'Close', 'signature-forms' ); ?>">&times;</button></div>
				<nav class="esf-modal-tabs">
					<button type="button" data-mtab="email" class="is-active"><?php esc_html_e( 'Email', 'signature-forms' ); ?></button>
					<button type="button" data-mtab="recipients"><?php esc_html_e( 'Recipients', 'signature-forms' ); ?></button>
					<button type="button" data-mtab="advanced"><?php esc_html_e( 'Advanced', 'signature-forms' ); ?></button>
					<button type="button" data-mtab="conditions"><?php esc_html_e( 'Conditions', 'signature-forms' ); ?></button>
				</nav>
				<div class="esf-modal-body" id="esf-note-body"></div>
				<div class="esf-modal-foot"><button type="button" class="button esf-modal-cancel"><?php esc_html_e( 'Cancel', 'signature-forms' ); ?></button><button type="button" class="button button-primary esf-modal-save"><?php esc_html_e( 'Apply', 'signature-forms' ); ?></button></div>
			</div>
		</div>
		
		<?php
	}
}
