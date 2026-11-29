<?php
/**
 * Front-end rendering: shortcode, block and preview.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end rendering: [esign_form id="123"] shortcode + block + admin preview.
 */
class ESF_Render {

	/**
	 * Registers the WordPress hooks for this class.
	 */
	public static function init() {
		add_shortcode( 'esign_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'template_redirect', array( __CLASS__, 'preview' ) );
	}

	/**
	 * Admin-only preview: /?esf_preview=ID
	 */
	public static function preview() {
		if ( '' === esf_request( 'esf_preview' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id   = absint( esf_request( 'esf_preview' ) );
		$post = get_post( $id );
		if ( ! $post || ESF_Forms::CPT !== $post->post_type ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			add_filter( 'esf_allow_unpublished', '__return_true' );
		}
		self::register_assets();
		$html = self::shortcode( array( 'id' => $id ) );
		?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $post->post_title ); ?> – Preview</title><?php wp_head(); ?><style>body{background:#f3f5f7;margin:0;padding:32px 16px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}.esf-preview-bar{max-width:860px;margin:0 auto 16px;color:#5f6b77;font-size:13px}</style></head><body><div class="esf-preview-bar">Preview: <strong><?php echo esc_html( $post->post_title ); ?></strong></div><?php echo $html; // phpcs:ignore ?><?php wp_footer(); ?></body></html><?php
		exit;
	}

	/**
	 * Registers the front-end scripts and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'esf-front', ESF_URL . 'assets/css/front.css', array(), esf_ver( 'assets/css/front.css' ) );
		wp_register_script( 'esf-signature', ESF_URL . 'assets/js/signature-pad.js', array(), esf_ver( 'assets/js/signature-pad.js' ), true );
		wp_register_script( 'esf-front', ESF_URL . 'assets/js/front.js', array( 'esf-signature' ), esf_ver( 'assets/js/front.js' ), true );
		wp_localize_script( 'esf-front', 'ESF', self::js_data() );
	}

	/**
	 * Returns the strings and settings used by the front-end script.
	 */
	public static function js_data() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => array(
				'required'    => __( 'Please fill in this field.', 'signature-forms' ),
				'email'       => __( 'Please enter an email address, for example name@example.com.', 'signature-forms' ),
				'phone'       => __( 'Please enter a phone number, for example 6123 4567.', 'signature-forms' ),
				'number'      => __( 'Please enter a valid number.', 'signature-forms' ),
				'url'         => __( 'Please enter a valid URL (starting with http:// or https://).', 'signature-forms' ),
				/* translators: %d: minimum number of characters. */
				'minlength'   => __( 'Please enter at least %d characters.', 'signature-forms' ),
				'signature'   => __( 'Please add your signature to continue.', 'signature-forms' ),
				'consent'     => __( 'Please tick this box to continue.', 'signature-forms' ),
				'fileType'    => __( 'This file type is not allowed.', 'signature-forms' ),
				/* translators: %s: maximum file size in megabytes. */
				'fileSize'    => __( 'File is too large. Maximum size is %s MB.', 'signature-forms' ),
				/* translators: %d: maximum number of files. */
				'fileCount'   => __( 'You can upload up to %d files.', 'signature-forms' ),
				'imageOnly'   => __( 'Please choose a PNG or JPG image.', 'signature-forms' ),
				'captcha'     => __( 'Please complete the captcha.', 'signature-forms' ),
				'fixErrors'   => __( 'Please check these fields before you continue:', 'signature-forms' ),
				'sending'     => __( 'Sending…', 'signature-forms' ),
				'error'       => __( 'We could not send your form. Check your internet connection and try again. Your answers are still here.', 'signature-forms' ),
				/* translators: 1: current step number, 2: total number of steps. */
				'stepOf'      => __( 'Step %1$s of %2$s', 'signature-forms' ),
				'remove'      => __( 'Remove', 'signature-forms' ),
				'redirecting' => __( 'Redirecting…', 'signature-forms' ),
			),
		);
	}

	/**
	 * Registers the eSign Form block.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'esf-block', ESF_URL . 'assets/js/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), esf_ver( 'assets/js/block.js' ), true );
		add_action(
			'enqueue_block_editor_assets',
			function () {
				$forms = array();
				foreach ( get_posts(
					array(
						'post_type'   => ESF_Forms::CPT,
						'post_status' => 'publish',
						'numberposts' => -1,
					)
				) as $p ) {
					$forms[] = array(
						'id'    => $p->ID,
						'title' => $p->post_title,
					);
				}
				wp_localize_script( 'esf-block', 'ESFBlock', array( 'forms' => $forms ) );
			}
		);
		register_block_type(
			'esign-forms/form',
			array(
				'editor_script'   => 'esf-block',
				'attributes'      => array(
					'id' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'render_callback' => function ( $atts ) {
					return self::shortcode( array( 'id' => isset( $atts['id'] ) ? $atts['id'] : 0 ) );
				},
			)
		);
	}

	/**
	 * Captcha provider config: script URL + widget class + site key option.
	 *
	 * @param mixed $type The $type value.
	 */
	public static function captcha_config( $type ) {
		$map = array(
			'recaptcha_v2' => array(
			'site'   => esf_option( 'recaptcha_v2_site' ),
			'script' => 'https://www.google.com/recaptcha/api.js',
			'class'  => 'g-recaptcha',
			),
			'recaptcha_v3' => array(
			'site'   => esf_option( 'recaptcha_v3_site' ),
			'script' => 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( esf_option( 'recaptcha_v3_site' ) ),
			'class'  => '',
			), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Captcha widget script must come from the provider.
			'hcaptcha'     => array(
		'site'   => esf_option( 'hcaptcha_site' ),
		'script' => 'https://js.hcaptcha.com/1/api.js',
		'class'  => 'h-captcha',
		), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Captcha widget script must come from the provider.
			'turnstile'    => array(
		'site'   => esf_option( 'turnstile_site' ),
		'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Captcha widget script must come from the provider.
		'class'  => 'cf-turnstile',
		), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Captcha widget script must come from the provider.
		);
		return isset( $map[ $type ] ) && $map[ $type ]['site'] ? $map[ $type ] : null;
	}

	/**
	 * Does the current page contain the form (shortcode, block or Elementor widget)?
	 */
	public static function page_has_form() {
		$post = get_post();
		if ( ! $post ) {
			return false;
		}
		if ( has_shortcode( (string) $post->post_content, 'esign_form' ) || has_block( 'esign-forms/form', $post ) ) {
			return true;
		}
		// Elementor stores widgets in post meta, not in post_content. Also covers the Elementor editor preview.
		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		return is_string( $elementor ) && false !== strpos( $elementor, 'esign_form' );
	}

	/**
	 * Loads the form assets early on pages that contain the form, so page builders print them too.
	 */
	public static function maybe_enqueue() {
		if ( self::page_has_form() ) {
			self::register_assets();
			wp_enqueue_style( 'esf-front' );
			wp_enqueue_script( 'esf-front' );
		}
	}

	/**
	 * Renders the [esign_form] shortcode.
	 *
	 * @param mixed $atts The $atts value.
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'esign_form' );
		$form_id = absint( $atts['id'] );
		$form    = get_post( $form_id );
		if ( ! $form || ESF_Forms::CPT !== $form->post_type || ( 'publish' !== $form->post_status && ! apply_filters( 'esf_allow_unpublished', false ) ) ) {
			return current_user_can( 'manage_options' ) ? '<p><em>' . esc_html__( 'Signature Forms: form not found or not published.', 'signature-forms' ) . '</em></p>' : '';
		}
		$settings = ESF_Forms::get_settings( $form_id );
		if ( ! wp_style_is( 'esf-front', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'esf-front' );
		$wrap_open = '<div class="esf-wrap ' . ( 'card' === $settings['style'] ? 'esf-style-card' : 'esf-style-flat' ) . '" style="--esf-accent:' . esc_attr( $settings['accent_color'] ) . '">';

		if ( ! empty( $settings['require_login'] ) && ! is_user_logged_in() ) {
			return $wrap_open . '<div class="esf-notice">' . esc_html__( 'Please log in to fill in this form.', 'signature-forms' ) . ' <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'signature-forms' ) . '</a></div></div>';
		}
		$closed = ESF_Forms::availability( $form_id, $settings );
		if ( $closed ) {
			return $wrap_open . '<div class="esf-notice">' . wp_kses_post( wpautop( $closed ) ) . '</div></div>';
		}
		wp_enqueue_script( 'esf-front' );

		$captcha = 'none' !== $settings['captcha'] ? self::captcha_config( $settings['captcha'] ) : null;
		if ( $captcha ) {
			wp_enqueue_script( 'esf-captcha-' . $settings['captcha'], $captcha['script'], array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}

		$fields = ESF_Forms::get_fields( $form_id );
		$steps  = array(
			array(
				'label'  => $settings['first_step_label'],
				'fields' => array(),
			),
		);
		foreach ( $fields as $f ) {
			if ( 'page_break' === $f['type'] ) {
				$steps[] = array(
					'label'  => isset( $f['label'] ) ? $f['label'] : '',
					'fields' => array(),
				);
				continue;
			}
			$steps[ count( $steps ) - 1 ]['fields'][] = $f;
		}
		$total        = count( $steps );
		$uid          = 'esf-' . $form_id . '-' . wp_rand( 100, 999 );
		$has_required = (bool) array_filter(
			$fields,
			function ( $f ) {
				return ! empty( $f['required'] );
			}
		);
		$redirect     = ESF_Forms::redirect_target( $settings );
		// Set after a no-JavaScript submit when the form has no redirect target.
		$done = $form_id > 0 && absint( esf_request( 'esf_done' ) ) === $form_id;

		ob_start();
		if ( ! empty( $settings['custom_css'] ) ) {
			echo '<style>' . wp_strip_all_tags( $settings['custom_css'] ) . '</style>'; // phpcs:ignore
		}
		?>
		<div class="esf-wrap <?php echo 'card' === $settings['style'] ? 'esf-style-card' : 'esf-style-flat'; ?>" id="<?php echo esc_attr( $uid ); ?>" data-esf-form="<?php echo (int) $form_id; ?>" style="--esf-accent: <?php echo esc_attr( $settings['accent_color'] ); ?>;">
			<form class="esf-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" novalidate data-form-id="<?php echo esc_attr( $form_id ); ?>" data-steps="<?php echo esc_attr( $total ); ?>" data-hide-on-success="<?php echo esc_attr( $settings['hide_form_on_success'] ); ?>" data-new-tab="<?php echo esc_attr( $settings['redirect_new_tab'] ); ?>"<?php echo $captcha && 'recaptcha_v3' === $settings['captcha'] ? ' data-recaptcha-v3="' . esc_attr( $captcha['site'] ) . '"' : ''; ?>>
				<input type="hidden" name="action" value="esf_submit">
				<input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>">
				<input type="hidden" name="_esf_nonce" value="<?php echo esc_attr( wp_create_nonce( 'esf_submit_' . $form_id ) ); ?>">
				<input type="hidden" name="page_url" value="">
				<?php if ( ! empty( $settings['honeypot'] ) ) : ?>
					<div class="esf-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="esf_website" tabindex="-1" autocomplete="off"></label></div>
				<?php endif; ?>

				<?php if ( $total > 1 && 'none' !== $settings['progress'] ) : ?>
					<div class="esf-progress esf-progress--<?php echo esc_attr( $settings['progress'] ); ?>" aria-hidden="true">
						<?php if ( 'bar' === $settings['progress'] ) : ?>
							<div class="esf-progress-meta"><span class="esf-progress-label"><?php echo esc_html( $steps[0]['label'] ); ?></span><span class="esf-progress-count"></span></div>
							<div class="esf-progress-track"><div class="esf-progress-fill"></div></div>
						<?php else : ?>
							<ol class="esf-steps-nav">
								<?php foreach ( $steps as $i => $s ) : ?>
									<li class="<?php echo 0 === $i ? 'is-active' : ''; ?>" data-step="<?php echo esc_attr( $i ); ?>"><span class="esf-step-dot"><?php echo esc_html( $i + 1 ); ?></span><span class="esf-step-name"><?php echo esc_html( $s['label'] ); ?></span></li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $has_required ) : ?>
					<p class="esf-required-note"><span class="esf-req" aria-hidden="true">*</span> <?php esc_html_e( 'Required fields are marked with an asterisk.', 'signature-forms' ); ?></p>
				<?php endif; ?>

				<?php foreach ( $steps as $i => $s ) : ?>
					<div class="esf-step<?php echo 0 === $i ? ' is-active' : ''; ?>" data-step="<?php echo esc_attr( $i ); ?>" data-label="<?php echo esc_attr( $s['label'] ); ?>"<?php echo 0 === $i ? '' : ' hidden'; ?>>
						<div class="esf-grid">
							<?php
							foreach ( $s['fields'] as $f ) {
								echo self::render_field( $f, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
							}
							if ( $i === $total - 1 && $captcha && $captcha['class'] ) {
								echo '<div class="esf-field esf-field--captcha esf-col-full" data-type="captcha"><div class="' . esc_attr( $captcha['class'] ) . '" data-sitekey="' . esc_attr( $captcha['site'] ) . '"></div><p class="esf-error" hidden></p></div>';
							}
							?>
						</div>
					</div>
				<?php endforeach; ?>

				<div class="esf-message" role="alert" aria-live="polite" hidden></div>

				<div class="esf-nav">
					<button type="button" class="esf-btn esf-btn--ghost esf-prev" hidden><?php echo esc_html( $settings['prev_text'] ); ?></button>
					<span class="esf-nav-spacer"></span>
					<button type="button" class="esf-btn esf-next"<?php echo $total > 1 ? '' : ' hidden'; ?>><?php echo esc_html( $settings['next_text'] ); ?></button>
					<button type="submit" class="esf-btn esf-submit"<?php echo $total > 1 ? ' hidden' : ''; ?>><span class="esf-btn-text"><?php echo esc_html( $settings['submit_text'] ); ?></span></button>
				</div>
			</form>
			<div class="esf-success" role="status" tabindex="-1"<?php echo $done ? '' : ' hidden'; ?>>
				<svg class="esf-success-icon" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="25" fill="none"/><path fill="none" d="M14 27l8 8 16-16"/></svg>
				<div class="esf-success-text"><?php echo $done ? wp_kses_post( wpautop( $settings['success_message'] ) ) : ''; ?></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Attr required.
	 *
	 * @param mixed $f The $f value.
	 */
	private static function attr_required( $f ) {
		return ! empty( $f['required'] ) ? ' required aria-required="true"' : '';
	}

	/**
	 * Builds a field label.
	 *
	 * @param mixed $f The $f value.

	 * @param mixed $target_id The $target_id value.

	 * @param mixed $text The $text value.
	 */
	private static function label( $f, $target_id, $text = null ) {
		$text = null === $text ? ( isset( $f['label'] ) ? $f['label'] : '' ) : $text;
		if ( '' === $text || ! empty( $f['hide_label'] ) ) {
			return '';
		}
		$req = ! empty( $f['required'] ) ? ' <span class="esf-req" aria-hidden="true">*</span>' : '';
		return '<label class="esf-label" for="' . esc_attr( $target_id ) . '">' . esc_html( $text ) . $req . '</label>';
	}

	/**
	 * Builds the help text under a field.
	 *
	 * @param mixed $f The $f value.
	 */
	private static function desc( $f ) {
		return ! empty( $f['description'] ) ? '<p class="esf-desc">' . wp_kses_post( $f['description'] ) . '</p>' : '';
	}

	/**
	 * Default / prefill value. Supports {query:param}, {user_email}, {user_name}, {user_id}, {date}, {page_title}.
	 *
	 * @param mixed $f The $f value.
	 */
	public static function default_value( $f ) {
		$v = isset( $f['default'] ) ? (string) $f['default'] : '';
		if ( '' === $v ) {
			return '';
		}
		$u = wp_get_current_user();
		$v = strtr(
			$v,
			array(
				'{user_email}' => $u && $u->ID ? $u->user_email : '',
				'{user_name}'  => $u && $u->ID ? $u->display_name : '',
				'{user_id}'    => $u && $u->ID ? (string) $u->ID : '',
				'{date}'       => current_time( 'Y-m-d' ),
				'{page_title}' => get_the_title(),
			)
		);
		return preg_replace_callback(
			'/\{query:([a-zA-Z0-9_\-]+)\}/',
			function ( $m ) {
				return esf_request( $m[1] );
			},
			$v
		);
	}

	/**
	 * Cond attr.
	 *
	 * @param mixed $f The $f value.
	 */
	private static function cond_attr( $f ) {
		if ( empty( $f['cond_enabled'] ) || empty( $f['cond_rules'] ) || ! is_array( $f['cond_rules'] ) ) {
			return '';
		}
		$c = array(
			'action' => isset( $f['cond_action'] ) && 'hide' === $f['cond_action'] ? 'hide' : 'show',
			'logic'  => isset( $f['cond_logic'] ) && 'any' === $f['cond_logic'] ? 'any' : 'all',
			'rules'  => $f['cond_rules'],
		);
		return " data-cond='" . esc_attr( wp_json_encode( $c ) ) . "'";
	}

	/**
	 * Renders one form field.
	 *
	 * @param mixed $f The $f value.

	 * @param mixed $uid The $uid value.
	 */
	public static function render_field( $f, $uid ) {
		$type      = $f['type'];
		$id        = $uid . '-' . $f['id'];
		$name      = 'esf[' . $f['id'] . ']';
		$width     = ( isset( $f['width'] ) && 'half' === $f['width'] ) ? 'esf-col-half' : ( isset( $f['width'] ) && 'third' === $f['width'] ? 'esf-col-third' : 'esf-col-full' );
		$ph        = isset( $f['placeholder'] ) ? $f['placeholder'] : '';
		$req       = self::attr_required( $f );
		$cond      = self::cond_attr( $f );
		$def       = self::default_value( $f );
		$extra_cls = ! empty( $f['css_class'] ) ? ' ' . sanitize_html_class( $f['css_class'] ) : '';
		$cls       = 'esf-field esf-field--' . $type . ' ' . $width . ( ! empty( $f['required'] ) ? ' is-required' : '' ) . $extra_cls;
		$data      = ' data-type="' . esc_attr( $type ) . '" data-field="' . esc_attr( $f['id'] ) . '"' . $cond;
		$len       = '';
		if ( ! empty( $f['minlength'] ) ) {
			$len .= ' minlength="' . absint( $f['minlength'] ) . '"';
		}
		if ( ! empty( $f['maxlength'] ) ) {
			$len .= ' maxlength="' . absint( $f['maxlength'] ) . '"';
		}
		$h = '';

		switch ( $type ) {
			case 'section':
				$h .= '<div class="esf-field esf-field--section esf-col-full' . $extra_cls . '" data-type="section" data-field="' . esc_attr( $f['id'] ) . '"' . $cond . '>';
				$h .= '<h3 class="esf-section-title">' . esc_html( $f['label'] ) . '</h3>';
				if ( ! empty( $f['subtitle'] ) ) {
					$h .= '<p class="esf-section-sub">' . esc_html( $f['subtitle'] ) . '</p>';
				}
				return $h . '</div>';

			case 'html':
				return '<div class="esf-field esf-field--html esf-col-full' . $extra_cls . '" data-type="html" data-field="' . esc_attr( $f['id'] ) . '"' . $cond . '><div class="esf-html">' . wp_kses_post( isset( $f['content'] ) ? $f['content'] : '' ) . '</div></div>';

			case 'hidden':
				return '<input type="hidden" class="esf-hidden-field" name="' . esc_attr( $name ) . '" value="' . esc_attr( $def ) . '">';

			case 'text':
			case 'email':
			case 'phone':
			case 'number':
			case 'url':
			case 'time':
				$map   = array(
					'text'   => 'text',
					'email'  => 'email',
					'phone'  => 'tel',
					'number' => 'number',
					'url'    => 'url',
					'time'   => 'time',
				);
				$extra = $len;
				if ( 'email' === $type ) {
					$extra .= ' autocomplete="email" inputmode="email"';
				} elseif ( 'phone' === $type ) {
					$extra .= ' autocomplete="tel" inputmode="tel"';
				} elseif ( 'url' === $type ) {
					$extra .= ' inputmode="url"';
				}
				if ( 'number' === $type ) {
					$extra .= isset( $f['min'] ) && '' !== $f['min'] ? ' min="' . esc_attr( $f['min'] ) . '"' : '';
					$extra .= isset( $f['max'] ) && '' !== $f['max'] ? ' max="' . esc_attr( $f['max'] ) . '"' : '';
					$extra .= ' step="any"';
				}
				if ( ! empty( $f['readonly'] ) ) {
					$extra .= ' readonly';
				}
				$input = '<input class="esf-input" type="' . $map[ $type ] . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $def ) . '" placeholder="' . esc_attr( $ph ) . '"' . $req . $extra . '>';
				if ( ! empty( $f['prefix'] ) || ! empty( $f['suffix'] ) ) {
					$input = '<div class="esf-affix">' . ( ! empty( $f['prefix'] ) ? '<span class="esf-affix-pre">' . esc_html( $f['prefix'] ) . '</span>' : '' ) . $input . ( ! empty( $f['suffix'] ) ? '<span class="esf-affix-suf">' . esc_html( $f['suffix'] ) . '</span>' : '' ) . '</div>';
				}
				$h .= self::label( $f, $id ) . $input;
				if ( ! empty( $f['maxlength'] ) && 'text' === $type ) {
					$h .= '<span class="esf-count" aria-hidden="true"><span>0</span> / ' . absint( $f['maxlength'] ) . '</span>';
				}
				break;

			case 'textarea':
				$h .= self::label( $f, $id );
				$h .= '<textarea class="esf-input" rows="' . ( ! empty( $f['rows'] ) ? absint( $f['rows'] ) : 4 ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $ph ) . '"' . $req . $len . '>' . esc_textarea( $def ) . '</textarea>';
				if ( ! empty( $f['maxlength'] ) ) {
					$h .= '<span class="esf-count" aria-hidden="true"><span>0</span> / ' . absint( $f['maxlength'] ) . '</span>';
				}
				break;

			case 'name':
				$main = '<input class="esf-input" type="text" autocomplete="name" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[name]' ) . '" value="' . esc_attr( $def ) . '" placeholder="' . esc_attr( $ph ) . '"' . $req . $len . '>';
				if ( ! empty( $f['show_prefix'] ) ) {
					$opts = ESF_Forms::options_list( isset( $f['prefix_options'] ) ? $f['prefix_options'] : "Mr.\nMrs.\nMs.\nDr." );
					$h   .= '<div class="esf-name-row"><div class="esf-name-prefix">' . self::label( array( 'label' => isset( $f['prefix_label'] ) ? $f['prefix_label'] : 'Title' ), $id . '-prefix' );
					$h   .= '<div class="esf-select-wrap"><select class="esf-input" id="' . esc_attr( $id . '-prefix' ) . '" name="' . esc_attr( $name . '[prefix]' ) . '">';
					foreach ( $opts as $o ) {
						$h .= '<option value="' . esc_attr( $o ) . '">' . esc_html( $o ) . '</option>';
					}
					$h .= '</select></div></div><div class="esf-name-main">' . self::label( $f, $id ) . $main . '</div></div>';
				} else {
					$h .= self::label( $f, $id ) . $main;
				}
				break;

			case 'select':
				$opts  = ESF_Forms::options_list( isset( $f['options'] ) ? $f['options'] : '' );
				$multi = ! empty( $f['multiple'] );
				$h    .= self::label( $f, $id );
				$h    .= '<div class="esf-select-wrap' . ( $multi ? ' is-multi' : '' ) . '"><select class="esf-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . ( $multi ? '[]' : '' ) ) . '"' . $req . ( $multi ? ' multiple size="' . min( 6, max( 3, count( $opts ) ) ) . '"' : '' ) . '>';
				if ( ! $multi ) {
					$h .= '<option value="">' . esc_html( $ph ? $ph : __( 'Select', 'signature-forms' ) ) . '</option>';
				}
				foreach ( $opts as $o ) {
					$h .= '<option value="' . esc_attr( $o ) . '"' . selected( $def, $o, false ) . '>' . esc_html( $o ) . '</option>';
				}
				$h .= '</select></div>';
				break;

			case 'radio':
			case 'checkbox':
				$opts   = ESF_Forms::options_list( isset( $f['options'] ) ? $f['options'] : '' );
				$layout = ! empty( $f['layout'] ) && 'inline' === $f['layout'] ? ' esf-choices--inline' : '';
				$h     .= '<fieldset class="esf-choices' . $layout . '" id="' . esc_attr( $id ) . '"><legend class="esf-label">' . esc_html( $f['label'] ) . ( ! empty( $f['required'] ) ? ' <span class="esf-req" aria-hidden="true">*</span>' : '' ) . '</legend>';
				$iname  = 'checkbox' === $type ? $name . '[]' : $name;
				$defs   = array_map( 'trim', explode( ',', $def ) );
				foreach ( $opts as $i => $o ) {
					$h .= '<label class="esf-choice"><input type="' . $type . '" name="' . esc_attr( $iname ) . '" value="' . esc_attr( $o ) . '"' . ( in_array( $o, $defs, true ) ? ' checked' : '' ) . ( 'radio' === $type && 0 === $i ? $req : '' ) . '><span class="esf-choice-ui"></span><span>' . esc_html( $o ) . '</span></label>';
				}
				$h .= '</fieldset>';
				break;

			case 'date':
				$extra = '';
				if ( ! empty( $f['no_future'] ) ) {
					$extra .= ' max="' . esc_attr( current_time( 'Y-m-d' ) ) . '"';
				}
				if ( ! empty( $f['no_past'] ) ) {
					$extra .= ' min="' . esc_attr( current_time( 'Y-m-d' ) ) . '"';
				}
				$h .= self::label( $f, $id );
				$h .= '<input class="esf-input esf-date" type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $def ) ? $def : '' ) . '"' . $req . $extra . '>';
				break;

			case 'address':
				$parts = array(
					'street'  => array( __( 'Street address', 'signature-forms' ), 'street-address', 'full' ),
					'line2'   => array( __( 'Apartment, unit, suite (optional)', 'signature-forms' ), 'address-line2', 'full' ),
					'city'    => array( __( 'City', 'signature-forms' ), 'address-level2', 'half' ),
					'state'   => array( __( 'State / Province', 'signature-forms' ), 'address-level1', 'half' ),
					'postal'  => array( __( 'Postal code', 'signature-forms' ), 'postal-code', 'half' ),
					'country' => array( __( 'Country', 'signature-forms' ), 'country-name', 'half' ),
				);
				$shown = array();
				foreach ( $parts as $k => $p ) {
					if ( 'street' === $k ? ( ! isset( $f['show_street'] ) || ! empty( $f['show_street'] ) ) : ! empty( $f[ 'show_' . $k ] ) ) {
						$shown[ $k ] = $p;
					}
				}
				$multi = count( $shown ) > 1;
				$h    .= self::label( $f, $id . '-street' ) . '<div class="esf-address">';
				foreach ( $shown as $k => $p ) {
					$preq = 'line2' !== $k ? $req : '';
					$pph  = 'street' === $k && $ph ? $ph : ( $multi ? $p[0] : '' );
					$h   .= '<div class="esf-address-part esf-address-part--' . $p[2] . '"><input class="esf-input" type="text" autocomplete="' . $p[1] . '" id="' . esc_attr( $id . '-' . $k ) . '" name="' . esc_attr( $name . '[' . $k . ']' ) . '" placeholder="' . esc_attr( $pph ) . '" aria-label="' . esc_attr( $p[0] ) . '"' . $preq . '></div>';
				}
				$h .= '</div>';
				break;

			case 'upload':
				$types    = ! empty( $f['file_types'] ) ? $f['file_types'] : 'pdf,jpg,jpeg,png,doc,docx';
				$exts     = array_filter( array_map( 'trim', explode( ',', strtolower( $types ) ) ) );
				$max      = ! empty( $f['max_size'] ) ? (float) $f['max_size'] : 5;
				$multiple = ! empty( $f['multiple'] );
				$max_n    = $multiple ? ( ! empty( $f['max_files'] ) ? absint( $f['max_files'] ) : 5 ) : 1;
				$h       .= self::label( $f, $id );
				$h       .= '<div class="esf-upload" data-exts="' . esc_attr( implode( ',', $exts ) ) . '" data-max="' . esc_attr( $max ) . '" data-max-files="' . esc_attr( $max_n ) . '">';
				$h       .= '<input type="file" class="esf-upload-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( 'esf_files[' . $f['id'] . '][]' ) . '"' . ( $multiple ? ' multiple' : '' ) . ' accept="' . esc_attr( '.' . implode( ',.', $exts ) ) . '"' . ( ! empty( $f['required'] ) ? ' data-required="1"' : '' ) . '>';
				/* translators: %s: maximum file size in megabytes. */
				$max_text = sprintf( __( 'max %s MB', 'signature-forms' ), $max );
				/* translators: %d: maximum number of files. */
				$files_text = $multiple ? sprintf( __( 'up to %d files', 'signature-forms' ), $max_n ) : '';
				$h         .= '<label class="esf-upload-zone" for="' . esc_attr( $id ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 15v4H5v-4H3v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4h-2zM11 5.83V16h2V5.83l3.59 3.58L18 8l-6-6-6 6 1.41 1.41L11 5.83z"/></svg><span><strong>' . esc_html__( 'Click to upload', 'signature-forms' ) . '</strong> ' . esc_html__( 'or drag and drop', 'signature-forms' ) . '</span><small>' . esc_html( strtoupper( implode( ', ', $exts ) ) ) . ' · ' . esc_html( $max_text ) . ( $multiple ? ' · ' . esc_html( $files_text ) : '' ) . '</small></label>';
				$h         .= '<ul class="esf-upload-list"></ul></div>';
				break;

			case 'consent':
				$h .= '<div class="esf-consent-title">' . esc_html( isset( $f['label'] ) ? $f['label'] : '' ) . ( ! empty( $f['required'] ) ? ' <span class="esf-req" aria-hidden="true">*</span>' : '' ) . '</div>';
				$h .= '<label class="esf-choice esf-consent" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . $req . '><span class="esf-choice-ui"></span><span class="esf-consent-text">' . wp_kses_post( isset( $f['consent_text'] ) ? $f['consent_text'] : '' ) . '</span></label>';
				break;

			case 'signature':
				$h .= self::signature_html( $f, $id, $name );
				break;

			default:
				return '';
		}

		return '<div class="' . esc_attr( $cls ) . '"' . $data . '>' . $h . self::desc( $f ) . '<p class="esf-error" aria-live="polite" hidden></p></div>';
	}

	/**
	 * Signature with Draw / Type / Upload modes.
	 *
	 * @param mixed $f The $f value.
	 * @param mixed $id The $id value.
	 * @param mixed $name The $name value.
	 */
	private static function signature_html( $f, $id, $name ) {
		$height = isset( $f['height'] ) ? max( 120, min( 400, (int) $f['height'] ) ) : 200;
		$color  = ! empty( $f['pen_color'] ) && sanitize_hex_color( $f['pen_color'] ) ? $f['pen_color'] : '#111111';
		$modes  = array();
		if ( ! isset( $f['sig_draw'] ) || ! empty( $f['sig_draw'] ) ) {
			$modes['draw'] = __( 'Draw', 'signature-forms' );
		}
		if ( ! isset( $f['sig_type'] ) || ! empty( $f['sig_type'] ) ) {
			$modes['type'] = __( 'Type', 'signature-forms' );
		}
		if ( ! isset( $f['sig_upload'] ) || ! empty( $f['sig_upload'] ) ) {
			$modes['upload'] = __( 'Upload', 'signature-forms' );
		}
		if ( ! $modes ) {
			$modes['draw'] = __( 'Draw', 'signature-forms' );
		}
		$icons = array(
			'draw'   => '<path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>',
			'type'   => '<path d="M5 4v3h5.5v12h3V7H19V4z"/>',
			'upload' => '<path d="M19 15v4H5v-4H3v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4h-2zM11 5.83V16h2V5.83l3.59 3.58L18 8l-6-6-6 6 1.41 1.41L11 5.83z"/>',
		);
		$first = key( $modes );
		$h     = '<span class="esf-label" id="' . esc_attr( $id ) . '-label">' . esc_html( $f['label'] ) . ( ! empty( $f['required'] ) ? ' <span class="esf-req" aria-hidden="true">*</span>' : '' ) . '</span>';
		$h    .= '<div class="esf-sigbox" data-mode="' . esc_attr( $first ) . '">';
		if ( count( $modes ) > 1 ) {
			$h .= '<div class="esf-sig-tabs" role="tablist">';
			foreach ( $modes as $k => $l ) {
				$h .= '<button type="button" role="tab" class="esf-sig-tab' . ( $k === $first ? ' is-active' : '' ) . '" aria-selected="' . ( $k === $first ? 'true' : 'false' ) . '" data-mode="' . esc_attr( $k ) . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icons[ $k ] . '</svg>' . esc_html( $l ) . '</button>';
			}
			$h .= '</div>';
		}
		if ( isset( $modes['draw'] ) ) {
			$h .= '<div class="esf-sig-panel" data-panel="draw"' . ( 'draw' === $first ? '' : ' hidden' ) . '>';
			$h .= '<div class="esf-sig" style="--esf-sig-h:' . $height . 'px" data-pen="' . esc_attr( $color ) . '">';
			$h .= '<canvas class="esf-sig-canvas" role="img" aria-labelledby="' . esc_attr( $id ) . '-label"></canvas>';
			$h .= '<div class="esf-sig-placeholder"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icons['draw'] . '</svg>' . esc_html__( 'Sign here', 'signature-forms' ) . '</div>';
			$h .= '<div class="esf-sig-line" aria-hidden="true"></div>';
			$h .= '<div class="esf-sig-actions"><button type="button" class="esf-sig-undo" disabled>' . esc_html__( 'Undo', 'signature-forms' ) . '</button><button type="button" class="esf-sig-clear" disabled>' . esc_html__( 'Clear', 'signature-forms' ) . '</button></div>';
			$h .= '</div></div>';
		}
		if ( isset( $modes['type'] ) ) {
			$h .= '<div class="esf-sig-panel" data-panel="type"' . ( 'type' === $first ? '' : ' hidden' ) . '>';
			$h .= '<input type="text" class="esf-input esf-sig-type-input" maxlength="60" placeholder="' . esc_attr__( 'Type your full name', 'signature-forms' ) . '" aria-label="' . esc_attr__( 'Type your signature', 'signature-forms' ) . '" autocomplete="off">';
			$h .= '<div class="esf-sig-type-preview" style="--esf-sig-h:' . $height . 'px;color:' . esc_attr( $color ) . '" aria-hidden="true"><span></span></div>';
			$h .= '</div>';
		}
		if ( isset( $modes['upload'] ) ) {
			$h .= '<div class="esf-sig-panel" data-panel="upload"' . ( 'upload' === $first ? '' : ' hidden' ) . '>';
			$h .= '<input type="file" class="esf-sig-file" id="' . esc_attr( $id ) . '-file" accept="image/png,image/jpeg">';
			$h .= '<label class="esf-upload-zone esf-sig-drop" for="' . esc_attr( $id ) . '-file" style="--esf-sig-h:' . $height . 'px"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icons['upload'] . '</svg><span><strong>' . esc_html__( 'Upload signature image', 'signature-forms' ) . '</strong></span><small>' . esc_html__( 'PNG or JPG · a photo or scan of your signature on white paper', 'signature-forms' ) . '</small></label>';
			$h .= '<div class="esf-sig-upload-preview" style="--esf-sig-h:' . $height . 'px" hidden><img alt=""><button type="button" class="esf-sig-remove">' . esc_html__( 'Remove', 'signature-forms' ) . '</button></div>';
			$h .= '</div>';
		}
		$h .= '<input type="hidden" class="esf-sig-data" name="' . esc_attr( $name ) . '"' . ( ! empty( $f['required'] ) ? ' data-required="1"' : '' ) . '>';
		$h .= '<input type="hidden" class="esf-sig-method" name="' . esc_attr( 'esf_sig_method[' . $f['id'] . ']' ) . '" value="' . esc_attr( $first ) . '">';
		$h .= '</div>';
		return $h;
	}
}
