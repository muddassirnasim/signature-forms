<?php
/**
 * Ready-made form templates.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ready-made form templates.
 */
class ESF_Templates {

	/**
	 * Templates.
	 */
	public static function templates() {
		return array(
			'nea'     => __( 'NEA Burial Application (with e-signature)', 'signature-forms' ),
			'contact' => __( 'Simple contact form', 'signature-forms' ),
			'blank'   => __( 'Blank form', 'signature-forms' ),
		);
	}

	/**
	 * Create sample form.
	 */
	public static function create_sample_form() {
		return self::create_from_template( 'nea' );
	}

	/**
	 * Create from template.
	 *
	 * @param mixed $key The $key value.
	 */
	public static function create_from_template( $key ) {
		$titles = array(
			'nea'     => 'NEA Form',
			'contact' => 'Contact Form',
			'blank'   => 'Untitled Form',
		);
		$id     = wp_insert_post(
			array(
				'post_type'   => ESF_Forms::CPT,
				'post_status' => 'publish',
				'post_title'  => isset( $titles[ $key ] ) ? $titles[ $key ] : 'Untitled Form',
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		$method = 'fields_' . $key;
		$fields = method_exists( __CLASS__, $method ) ? self::$method() : array();
		ESF_Forms::save_fields( $id, $fields );
		$settings = ESF_Forms::default_settings();
		$admin    = array_merge(
			ESF_Forms::notification_defaults(),
			array(
				'id'         => 'admin',
				'name'       => 'Admin Email',
				'recipients' => '{admin_email}',
				'attach_pdf' => '1',
			)
		);
		$user     = array_merge(
			ESF_Forms::notification_defaults(),
			array(
				'id'         => 'user',
				'name'       => 'Confirmation to submitter',
				'recipients' => '{submitter}',
				'subject'    => 'We have received your submission – {form_name}',
				'body'       => "<p>Dear {name},</p>\n<p>Thank you for your submission. A copy of the details you provided is below for your records.</p>\n{all_fields}\n<p>Regards,<br>{site_name}</p>",
				'attach_pdf' => '1',
			)
		);
		if ( 'nea' === $key ) {
			$settings['first_step_label'] = 'Particulars';
			$settings['success_message']  = 'Thank you. Your NEA form has been submitted successfully. A copy has been emailed to you.';
			$settings['pdf_title']        = 'NEA Form – {deceased_name}';
			$admin['name']                = 'HFS NEA Form';
			$admin['reply_to']            = '{email}';
			$admin['subject']             = 'New NEA Form submission – {deceased_name} (#{entry_id})';
			$user['subject']              = 'Your NEA Form submission has been received';
			$user['body']                 = "<p>Dear {applicant_name},</p>\n<p>Thank you. We have received your NEA application form for the late <strong>{deceased_name}</strong>. Our team will contact you shortly.</p>\n{all_fields}\n<p>Regards,<br>{site_name}</p>";
		}
		if ( 'contact' === $key ) {
			$settings['progress'] = 'none';
			$admin['reply_to']    = '{email}';
		}
		// Every form notifies the team and sends the person who filled it in a confirmation.
		$notifications = array( $admin, $user );
		ESF_Forms::save_notifications( $id, $notifications );
		update_post_meta( $id, '_esf_settings', $settings );
		return $id;
	}

	/**
	 * Fields blank.
	 */
	/**
	 * The confirmation sent to the person who filled in the form.
	 *
	 * @return array
	 */
	public static function submitter_notification() {
		return array_merge(
			ESF_Forms::notification_defaults(),
			array(
				'id'         => 'user',
				'name'       => __( 'Confirmation to submitter', 'signature-forms' ),
				'recipients' => '{submitter}',
				'subject'    => __( 'We have received your submission – {form_name}', 'signature-forms' ),
				'body'       => "<p>Dear {name},</p>\n<p>Thank you for your submission. A copy of the details you provided is below for your records.</p>\n{all_fields}\n<p>Regards,<br>{site_name}</p>",
				'attach_pdf' => '1',
			)
		);
	}

	/**
	 * Adds the confirmation to forms that have an email field but no confirmation yet. Runs once.
	 */
	public static function add_confirmations_to_existing() {
		if ( get_option( 'esf_confirmations_added' ) ) {
			return;
		}
		$forms = get_posts(
			array(
				'post_type'   => ESF_Forms::CPT,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $forms as $form_id ) {
			$has_email = false;
			foreach ( ESF_Forms::get_fields( $form_id ) as $f ) {
				if ( 'email' === $f['type'] ) {
					$has_email = true;
					break;
				}
			}
			if ( ! $has_email ) {
				continue;
			}
			$notes     = ESF_Forms::get_notifications( $form_id );
			$confirmed = false;
			foreach ( $notes as $n ) {
				if ( false !== strpos( $n['recipients'], '{submitter}' ) || false !== strpos( $n['recipients'], '{email}' ) ) {
					$confirmed = true;
					break;
				}
			}
			if ( ! $confirmed ) {
				$notes[] = self::submitter_notification();
				ESF_Forms::save_notifications( $form_id, $notes );
			}
		}
		update_option( 'esf_confirmations_added', 1, false );
	}

	/**
	 * Fields for a blank form: none, the builder adds them.
	 *
	 * @return array
	 */
	public static function fields_blank() {
		return array();
	}

	/**
	 * Fields contact.
	 */
	public static function fields_contact() {
		return array(
			array(
				'id'       => 'name',
				'type'     => 'name',
				'label'    => 'Name',
				'required' => '1',
				'width'    => 'full',
			),
			array(
				'id'       => 'email',
				'type'     => 'email',
				'label'    => 'Email Address',
				'required' => '1',
				'width'    => 'half',
			),
			array(
				'id'    => 'phone',
				'type'  => 'phone',
				'label' => 'Phone',
				'width' => 'half',
			),
			array(
				'id'       => 'message',
				'type'     => 'textarea',
				'label'    => 'Message',
				'required' => '1',
				'width'    => 'full',
			),
		);
	}

	/**
	 * Fields nea.
	 */
	public static function fields_nea() {
		return array(
			array(
				'id'       => 'section_applicant',
				'type'     => 'section',
				'label'    => 'PARTICULARS OF APPLICANT',
				'subtitle' => 'Next Of Kin',
			),
			array(
				'id'             => 'applicant_name',
				'type'           => 'name',
				'label'          => 'Name',
				'required'       => '1',
				'show_prefix'    => '1',
				'prefix_label'   => 'Salutation',
				'prefix_options' => "Mr.\nMrs.\nMs.\nMx.\nMiss\nDr.\nProf.",
				'placeholder'    => 'Name',
				'width'          => 'full',
			),
			array(
				'id'          => 'gender',
				'type'        => 'select',
				'label'       => 'Gender',
				'required'    => '1',
				'options'     => "Male\nFemale",
				'placeholder' => 'Select',
				'width'       => 'half',
			),
			array(
				'id'       => 'id_number',
				'type'     => 'text',
				'label'    => 'Identification / FIN / Passport No',
				'required' => '1',
				'width'    => 'half',
			),
			array(
				'id'       => 'email',
				'type'     => 'email',
				'label'    => 'Email Address',
				'required' => '1',
				'width'    => 'half',
			),
			array(
				'id'       => 'citizenship',
				'type'     => 'text',
				'label'    => 'Citizenship',
				'required' => '1',
				'width'    => 'half',
			),
			array(
				'id'    => 'tel_home',
				'type'  => 'phone',
				'label' => 'Tel (Home)',
				'width' => 'half',
			),
			array(
				'id'       => 'tel_mobile',
				'type'     => 'phone',
				'label'    => 'Tel (Mobile)',
				'required' => '1',
				'width'    => 'half',
			),
			array(
				'id'           => 'address',
				'type'         => 'address',
				'label'        => 'Address',
				'required'     => '1',
				'width'        => 'full',
				'show_street'  => '1',
				'show_line2'   => '',
				'show_city'    => '',
				'show_state'   => '',
				'show_postal'  => '',
				'show_country' => '',
			),
			array(
				'id'          => 'relationship',
				'type'        => 'text',
				'label'       => 'I am the (state relationship) of the deceased',
				'placeholder' => 'e.g. brother in law',
				'required'    => '1',
				'width'       => 'full',
			),
			array(
				'id'          => 'reason',
				'type'        => 'textarea',
				'label'       => 'Reason why application is not made by the following next-of-kin to deceased',
				'description' => '(only applicable if you are not within the following relationships to the deceased: (i) Grandparent, (ii) Parent, (iii) Sibling, (iv) Spouse, (v) Child and (vi) Grandchild)',
				'width'       => 'full',
			),
			array(
				'id'    => 'section_deceased',
				'type'  => 'section',
				'label' => 'PARTICULARS OF DECEASED',
			),
			array(
				'id'       => 'deceased_name',
				'type'     => 'name',
				'label'    => 'Name',
				'required' => '1',
				'width'    => 'full',
			),
			array(
				'id'          => 'date_of_death',
				'type'        => 'date',
				'label'       => 'Date Of Death',
				'required'    => '1',
				'date_format' => 'd-m-Y',
				'width'       => 'half',
			),
			array(
				'id'          => 'death_cert_no',
				'type'        => 'text',
				'label'       => 'Death Certificate No. / Written Confirmation of Death No.',
				'description' => "Write 'NA' if cert isn't issued yet.",
				'required'    => '1',
				'width'       => 'half',
			),
			array(
				'id'    => 'step_declaration',
				'type'  => 'page_break',
				'label' => 'Declaration',
			),
			array(
				'id'           => 'consent_representative',
				'type'         => 'consent',
				'label'        => 'Consent',
				'required'     => '1',
				'consent_text' => 'I hereby instruct and authorise my representative to act on the following matter and do all the necessary things in connection with the said matter, including signing of the aforesaid application.',
			),
			array(
				'id'           => 'consent_burial',
				'type'         => 'consent',
				'label'        => 'Burial',
				'required'     => '1',
				'consent_text' => 'To have the body of the deceased buried at Choa Chu Kang Cemetery.',
			),
			array(
				'id'           => 'consent_lease',
				'type'         => 'consent',
				'label'        => 'Consent',
				'required'     => '1',
				'consent_text' => 'I understand and agree that the lease of a burial plot shall commence from the date of burial and shall be for a duration of fifteen years. Upon the expiry or termination of lease of a burial plot, NEA may carry out the exhumation of the corpse for reburial or cremation. I have read the Terms and Conditions for Burial, also available through the following link: <a href="https://file.go.gov.sg/tnc-burial.pdf" target="_blank" rel="noopener">https://file.go.gov.sg/tnc-burial.pdf</a>',
			),
			array(
				'id'      => 'declaration',
				'type'    => 'html',
				'content' => '<p>I shall be bound by all the terms and conditions laid down by NEA for the service(s) selected above. I accept full responsibility for the services requested.</p><p>The particulars given are true to the best of my knowledge. I have carried out due diligence to ensure that there is no objection from my family members and relatives with regard to this application. I hereby agree to indemnify and hold harmless the Agency against any legal suit, claims, damages, losses, expenses or costs (including those asserted by third parties) arising directly or indirectly from the burial / cremation / exhumation of the abovementioned deceased, storage / removal of the cremated remains at the NEA-managed columbarium and/or scattering of the cremated remains of the abovementioned deceased at the inland ash scattering facilities. I also conscientiously believe the statements made by me in this form are true in every particular to the best of my knowledge, belief and ability. I acknowledge and understand that should I be found to have knowingly provided false information, the Agency will investigate the matter and if warranted, initiate prosecution or take other action against me.</p><p>NEA collects personal information to carry out its various functions and duties under the National Environment Agency Act 2002 including the implementation of environmental and public health policies in Singapore and any other related purposes. I hereby consent to NEA&rsquo;s use of the information provided by me in the course of any application I have made to NEA, to facilitate the processing of such application for such purposes. I hereby further consent to NEA sharing the information in such application with other Government agencies, or non-government entities authorised to carry out specific government services, unless prohibited by legislation.</p>',
			),
			array(
				'id'          => 'signature',
				'type'        => 'signature',
				'label'       => 'Signature of Original Applicant',
				'required'    => '1',
				'description' => 'Draw with your finger, mouse or stylus, type your name, or upload an image of your signature.',
				'pen_color'   => '#111111',
				'height'      => '200',
				'sig_draw'    => '1',
				'sig_type'    => '1',
				'sig_upload'  => '1',
			),
		);
	}
}
