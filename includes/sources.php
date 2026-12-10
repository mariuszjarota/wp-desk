<?php
/**
 * Form sources. Every adapter turns a submission of one form plugin into a ticket through
 * wpdesk_ingest(). A source can be switched off in Desk > Settings. The generic source
 * (the wpdesk_submit action and wpdesk_create_ticket()) is always on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Known sources: key => label, detector, short hint. */
function wpdesk_sources() {
	return array(
		'cf7'         => array(
			'label'     => 'Contact Form 7',
			'available' => class_exists( 'WPCF7_ContactForm' ),
		),
		'wpforms'     => array(
			'label'     => 'WPForms',
			'available' => function_exists( 'wpforms' ),
		),
		'gravity'     => array(
			'label'     => 'Gravity Forms',
			'available' => class_exists( 'GFForms' ),
		),
		'fluent'      => array(
			'label'     => 'Fluent Forms',
			'available' => defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ),
		),
		'ninja'       => array(
			'label'     => 'Ninja Forms',
			'available' => function_exists( 'Ninja_Forms' ) || class_exists( 'Ninja_Forms' ),
		),
		'elementor'   => array(
			'label'     => 'Elementor Pro forms',
			'available' => defined( 'ELEMENTOR_PRO_VERSION' ),
		),
		'de-formularz' => array(
			'label'     => 'Dobry Elektryk: Formularz',
			'available' => function_exists( 'de_fz_create' ) || post_type_exists( 'zgloszenia' ),
		),
	);
}

/**
 * True when a source creates tickets. Every source is on unless it was switched off, so a form
 * plugin installed later starts feeding the desk without any setup.
 */
function wpdesk_source_enabled( $key ) {
	$s = wpdesk_settings();
	return ! in_array( $key, (array) $s['sources_off'], true );
}

/** Number of tickets per source key. */
function wpdesk_source_counts() {
	$out = array();
	foreach ( wpdesk_ticket_ids( 'all' ) as $id ) {
		$k         = (string) get_post_meta( $id, '_wd_source', true );
		$out[ $k ] = isset( $out[ $k ] ) ? $out[ $k ] + 1 : 1;
	}
	return $out;
}

/**
 * Looks up the forms that already exist on this site, per detected source. Titles only.
 * Sources that cannot list their forms (Elementor) are marked as found on first submission.
 *
 * @return array source key => list of form titles.
 */
function wpdesk_detect_forms() {
	$out   = array();
	$posts = function ( $type ) {
		$t = array();
		foreach ( get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'any',
				'numberposts' => 50,
			)
		) as $p ) {
			if ( '' !== trim( (string) $p->post_title ) ) {
				$t[] = (string) $p->post_title;
			}
		}
		return $t;
	};
	if ( class_exists( 'WPCF7_ContactForm' ) ) {
		$out['cf7'] = $posts( 'wpcf7_contact_form' );
	}
	if ( function_exists( 'wpforms' ) ) {
		$out['wpforms'] = $posts( 'wpforms' );
	}
	if ( class_exists( 'GFAPI' ) ) {
		try {
			$t = array();
			foreach ( (array) GFAPI::get_forms() as $f ) {
				if ( ! empty( $f['title'] ) ) {
					$t[] = (string) $f['title'];
				}
			}
			$out['gravity'] = $t;
		} catch ( \Throwable $e ) {
			$out['gravity'] = array();
		}
	}
	if ( defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ) ) {
		global $wpdb;
		$t = array();
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_col' ) ) {
			$table = $wpdb->prefix . 'fluentform_forms';
			if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
				$t = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT title FROM %i ORDER BY id DESC LIMIT 50', $table ) ) );
			}
		}
		$out['fluent'] = $t;
	}
	if ( function_exists( 'Ninja_Forms' ) ) {
		try {
			$t = array();
			foreach ( (array) Ninja_Forms()->form()->get_forms() as $f ) {
				$t[] = (string) $f->get_setting( 'title' );
			}
			$out['ninja'] = array_values( array_filter( $t ) );
		} catch ( \Throwable $e ) {
			$out['ninja'] = array();
		}
	}
	if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
		$out['elementor'] = array();
	}
	if ( function_exists( 'de_fz_create' ) ) {
		$out['de-formularz'] = array( 'Contact form [de_formularz]' );
	}
	return apply_filters( 'wpdesk_detected_forms', $out );
}

/**
 * Turns a list of form fields into ticket data.
 *
 * @param array $fields Each item: label, value, and optionally key and type.
 * @return array name, email, phone, subject, message, fields.
 */
function wpdesk_normalize( $fields ) {
	$out = array(
		'name'    => '',
		'email'   => '',
		'phone'   => '',
		'subject' => '',
		'message' => '',
		'fields'  => array(),
	);
	foreach ( (array) $fields as $f ) {
		$key   = isset( $f['key'] ) ? (string) $f['key'] : '';
		$label = isset( $f['label'] ) && '' !== trim( (string) $f['label'] ) ? trim( wp_strip_all_tags( (string) $f['label'] ) ) : $key;
		$val   = isset( $f['value'] ) ? $f['value'] : '';
		if ( is_array( $val ) ) {
			$flat = array();
			array_walk_recursive(
				$val,
				function ( $v ) use ( &$flat ) {
					if ( '' !== trim( (string) $v ) ) {
						$flat[] = trim( (string) $v );
					}
				}
			);
			$val = implode( ', ', $flat );
		}
		$val = trim( (string) $val );
		if ( '' === $val ) {
			continue;
		}
		$type = isset( $f['type'] ) ? strtolower( (string) $f['type'] ) : '';
		$hay  = strtolower( $key . ' ' . $label );

		if ( '' === $out['email'] && ( 'email' === $type || is_email( $val ) ) ) {
			$out['email'] = $val;
		} elseif ( '' === $out['phone'] && ( in_array( $type, array( 'tel', 'phone' ), true ) || preg_match( '/phone|tel\b|telefon|mobile|kom[oó]rk/u', $hay ) ) ) {
			$out['phone'] = $val;
		} elseif ( '' === $out['subject'] && preg_match( '/subject|temat|topic/u', $hay ) ) {
			$out['subject'] = $val;
		} elseif ( '' === $out['message'] && ( in_array( $type, array( 'textarea', 'message' ), true ) || preg_match( '/message|wiadomo|tre[sś][cć]|comment|opis|pytanie|question|details/u', $hay ) ) ) {
			$out['message'] = $val;
		} elseif ( '' === $out['name'] && ( 'name' === $type || preg_match( '/name|imi[eę]|nazw/u', $hay ) ) ) {
			$out['name'] = $val;
		} else {
			$out['fields'][ '' !== $label ? $label : 'field' ] = $val;
		}
	}
	return $out;
}

/** Referrer of the current request, when the form was posted from a page of this site. */
function wpdesk_current_page() {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
	return $ref;
}

/**
 * Common entry point for adapters.
 *
 * @param string $source Source key.
 * @param array  $fields Form fields (see wpdesk_normalize()).
 * @param array  $meta   form (form title), ref (dedupe key), page.
 */
function wpdesk_ingest( $source, $fields, $meta = array() ) {
	if ( ! wpdesk_source_enabled( $source ) ) {
		return 0;
	}
	$d           = wpdesk_normalize( $fields );
	$d['source'] = $source;
	$d['form']   = isset( $meta['form'] ) ? $meta['form'] : '';
	$d['ref']    = isset( $meta['ref'] ) ? $meta['ref'] : '';
	$d['page']   = isset( $meta['page'] ) ? $meta['page'] : wpdesk_current_page();
	$d           = apply_filters( 'wpdesk_ingest_data', $d, $source, $fields );
	if ( ! is_array( $d ) || ( '' === $d['message'] && '' === $d['email'] && ! $d['fields'] ) ) {
		return 0;
	}
	if ( '' === $d['message'] && $d['fields'] ) {
		// A form without a message field: show the answers as the first message.
		$lines = array();
		foreach ( $d['fields'] as $k => $v ) {
			$lines[] = $k . ': ' . $v;
		}
		$d['message'] = implode( "\n", $lines );
	}
	return wpdesk_create_ticket( $d );
}

/* ---------- Generic: any PHP code or form ---------- */

/**
 * do_action( 'wpdesk_submit', array( 'name' => …, 'email' => …, 'message' => …, 'subject' => …,
 * 'phone' => …, 'source' => 'my-form', 'ref' => 'unique-id', 'fields' => array( 'Label' => 'Value' ) ) );
 */
add_action(
	'wpdesk_submit',
	function ( $data ) {
		wpdesk_create_ticket( $data );
	}
);

/* ---------- Contact Form 7 ---------- */
add_action(
	'wpcf7_before_send_mail',
	function ( $form ) {
		if ( ! class_exists( 'WPCF7_Submission' ) || ! wpdesk_source_enabled( 'cf7' ) ) {
			return;
		}
		$sub = WPCF7_Submission::get_instance();
		if ( ! $sub ) {
			return;
		}
		$fields = array();
		foreach ( (array) $sub->get_posted_data() as $k => $v ) {
			if ( 0 === strpos( (string) $k, '_' ) ) {
				continue;
			}
			$fields[] = array(
				'key'   => (string) $k,
				'label' => (string) $k,
				'value' => $v,
			);
		}
		wpdesk_ingest( 'cf7', $fields, array( 'form' => method_exists( $form, 'title' ) ? $form->title() : '' ) );
	}
);

/* ---------- WPForms ---------- */
add_action(
	'wpforms_process_complete',
	function ( $fields, $entry, $form_data, $entry_id = 0 ) {
		$list = array();
		foreach ( (array) $fields as $f ) {
			$list[] = array(
				'key'   => isset( $f['name'] ) ? $f['name'] : '',
				'label' => isset( $f['name'] ) ? $f['name'] : '',
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$form = isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '';
		wpdesk_ingest(
			'wpforms',
			$list,
			array(
				'form' => $form,
				'ref'  => $entry_id ? 'wpforms-' . (int) $entry_id : '',
			)
		);
	},
	10,
	4
);

/* ---------- Gravity Forms ---------- */
add_action(
	'gform_after_submission',
	function ( $entry, $form ) {
		$list = array();
		foreach ( (array) ( isset( $form['fields'] ) ? $form['fields'] : array() ) as $field ) {
			$id    = is_object( $field ) ? $field->id : ( isset( $field['id'] ) ? $field['id'] : '' );
			$label = is_object( $field ) ? $field->label : ( isset( $field['label'] ) ? $field['label'] : '' );
			$type  = is_object( $field ) ? $field->type : ( isset( $field['type'] ) ? $field['type'] : '' );
			if ( '' === (string) $id ) {
				continue;
			}
			$value = array();
			foreach ( (array) $entry as $k => $v ) {
				// Composite fields (name, address) keep their parts under "id.N".
				if ( (string) $k === (string) $id || 0 === strpos( (string) $k, $id . '.' ) ) {
					$value[] = $v;
				}
			}
			$list[] = array(
				'key'   => (string) $id,
				'label' => $label,
				'type'  => $type,
				'value' => implode( ' ', array_filter( array_map( 'strval', $value ) ) ),
			);
		}
		wpdesk_ingest(
			'gravity',
			$list,
			array(
				'form' => isset( $form['title'] ) ? $form['title'] : '',
				'ref'  => isset( $entry['id'] ) ? 'gravity-' . (int) $entry['id'] : '',
			)
		);
	},
	10,
	2
);

/* ---------- Fluent Forms (current and legacy hook names) ---------- */
function wpdesk_fluent_handler( $insert_id, $form_data, $form ) {
	$list = array();
	foreach ( (array) $form_data as $k => $v ) {
		if ( 0 === strpos( (string) $k, '_' ) || in_array( $k, array( 'fluentform_nonce', 'g-recaptcha-response', 'h-captcha-response' ), true ) ) {
			continue;
		}
		$list[] = array(
			'key'   => (string) $k,
			'label' => ucfirst( str_replace( array( '_', '-' ), ' ', (string) $k ) ),
			'value' => $v,
		);
	}
	$title = is_object( $form ) && isset( $form->title ) ? $form->title : '';
	wpdesk_ingest(
		'fluent',
		$list,
		array(
			'form' => $title,
			'ref'  => $insert_id ? 'fluent-' . (int) $insert_id : '',
		)
	);
}
add_action( 'fluentform/submission_inserted', 'wpdesk_fluent_handler', 10, 3 );
add_action( 'fluentform_submission_inserted', 'wpdesk_fluent_handler', 10, 3 );

/* ---------- Ninja Forms ---------- */
add_action(
	'ninja_forms_after_submission',
	function ( $form_data ) {
		$list = array();
		foreach ( (array) ( isset( $form_data['fields'] ) ? $form_data['fields'] : array() ) as $f ) {
			if ( isset( $f['type'] ) && in_array( $f['type'], array( 'submit', 'hr', 'html', 'recaptcha', 'hcaptcha', 'spam' ), true ) ) {
				continue;
			}
			$list[] = array(
				'key'   => isset( $f['key'] ) ? $f['key'] : '',
				'label' => isset( $f['label'] ) ? $f['label'] : '',
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		wpdesk_ingest( 'ninja', $list, array( 'form' => isset( $form_data['settings']['title'] ) ? $form_data['settings']['title'] : '' ) );
	}
);

/* ---------- Elementor Pro forms ---------- */
add_action(
	'elementor_pro/forms/new_record',
	function ( $record ) {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		$list = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$list[] = array(
				'key'   => (string) $id,
				'label' => isset( $f['title'] ) ? $f['title'] : (string) $id,
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$form = method_exists( $record, 'get_form_settings' ) ? $record->get_form_settings( 'form_name' ) : '';
		wpdesk_ingest( 'elementor', $list, array( 'form' => (string) $form ) );
	}
);

/* ---------- Dobry Elektryk: Formularz (de-formularz) ---------- */

/** Maps a de-formularz submission (CPT `zgloszenia`) to ticket data. */
function wpdesk_dfz_data( $post_id ) {
	$p = get_post( (int) $post_id );
	if ( ! $p || 'zgloszenia' !== $p->post_type ) {
		return null;
	}
	$status = (string) get_post_meta( $p->ID, 'de_status', true );
	$map    = array(
		''               => 'new',
		'nowe'           => 'new',
		'zarchiwizowane' => 'solved',
		'zrealizowane'   => 'solved',
		'odrzucone'      => 'solved',
	);
	$fields = array();
	$addr   = (string) get_post_meta( $p->ID, 'de_address', true );
	if ( '' !== $addr ) {
		$fields['Address'] = $addr;
	}
	return array(
		'name'    => (string) $p->post_title,
		'email'   => (string) get_post_meta( $p->ID, 'de_email', true ),
		'phone'   => (string) get_post_meta( $p->ID, 'de_phone', true ),
		'message' => (string) $p->post_content,
		'page'    => (string) get_post_meta( $p->ID, 'de_source', true ),
		'fields'  => $fields,
		'source'  => 'de-formularz',
		'form'    => 'Contact form',
		'ref'     => 'dfz-' . (int) $p->ID,
		'status'  => isset( $map[ $status ] ) ? $map[ $status ] : 'open',
	);
}

add_action(
	'de_form_lead_saved',
	function ( $post_id ) {
		if ( ! wpdesk_source_enabled( 'de-formularz' ) ) {
			return;
		}
		$d = wpdesk_dfz_data( $post_id );
		if ( $d ) {
			wpdesk_create_ticket( $d );
		}
	}
);

/** One-off import of existing de-formularz submissions. Returns the number of new tickets. */
function wpdesk_import_dfz() {
	$n = 0;
	foreach ( get_posts(
		array(
			'post_type'   => 'zgloszenia',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	) as $pid ) {
		$d = wpdesk_dfz_data( $pid );
		if ( ! $d || wpdesk_find_ref( $d['ref'] ) ) {
			continue;
		}
		$d['silent'] = true;
		$d['time']   = (int) get_post_time( 'U', true, $pid );
		if ( wpdesk_create_ticket( $d ) ) {
			$n++;
		}
	}
	return $n;
}
