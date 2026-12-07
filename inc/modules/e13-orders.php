<?php
/**
 * e13 — WooCommerce অর্ডার লিস্ট: ইনলাইন স্ট্যাটাস + নোট, টোটাল এডিট, Ship to এডিট,
 * ৬ কলামের পরের কলাম রো-ভিত্তিক শো/হাইড, Origin-এ "কে কী বদলেছে" লগ (v3.2.0)।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_ol_cfg() {
	return wp_parse_args( (array) get_option( 'hitscam_ol_cfg', array() ), array( 'on' => 1, 'n' => 6 ) );
}
function hitscam_ol_can() {
	return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
}
function hitscam_ol_screen() {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) { return false; }
	$s = get_current_screen();
	return $s && in_array( $s->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true );
}

// Ship to কলাম সবসময় দৃশ্যমান
add_filter( 'hidden_columns', function ( $hidden, $screen ) {
	if ( hitscam_ol_cfg()['on'] && $screen && in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
		$hidden = array_values( array_diff( (array) $hidden, array( 'shipping_address' ) ) );
	}
	return $hidden;
}, 20, 2 );

add_action( 'admin_enqueue_scripts', function () {
	if ( ! hitscam_ol_cfg()['on'] || ! hitscam_ol_screen() || ! hitscam_ol_can() ) { return; }
	wp_enqueue_style( 'hitscam-ol', get_template_directory_uri() . '/assets/admin/ol.css', array(), HITSCAM_VERSION );
	wp_enqueue_script( 'hitscam-ol', get_template_directory_uri() . '/assets/admin/ol.js', array(), HITSCAM_VERSION, true );
	$st = array();
	foreach ( wc_get_order_statuses() as $k => $l ) { $st[] = array( 's' => 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k, 'l' => $l ); }
	wp_localize_script( 'hitscam-ol', 'HC_OL', array(
		'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'hc_ol' ), 'n' => max( 1, (int) hitscam_ol_cfg()['n'] ), 'st' => $st,
		'sym'  => html_entity_decode( get_woocommerce_currency_symbol() ),
	) );
} );

/** অর্ডার-লগ: কে কী বদলাল (Origin কলামে দেখায়) */
function hitscam_ol_log( $order, $what, $detail = '' ) {
	$u   = wp_get_current_user();
	$log = (array) $order->get_meta( '_hc_ol_log' );
	$log[] = array( 'u' => $u && $u->ID ? $u->display_name : 'System', 'w' => $what, 'd' => $detail, 't' => time() );
	$order->update_meta_data( '_hc_ol_log', array_slice( $log, -20 ) );
	$order->save_meta_data();
}
// অন্য জায়গা (অর্ডার এডিট পেজ, বাল্ক) থেকে স্ট্যাটাস বদলালেও লগ
add_action( 'woocommerce_order_status_changed', function ( $id, $from, $to, $order ) {
	if ( ! is_admin() || ! get_current_user_id() || defined( 'HC_OL_AJAX' ) || ! $order ) { return; }
	hitscam_ol_log( $order, 'status', $from . ' → ' . $to );
}, 20, 4 );

function hitscam_ol_item( WC_Order $o ) {
	$log = array_reverse( array_slice( (array) $o->get_meta( '_hc_ol_log' ), -3 ) );
	$lab = array( 'status' => 'স্ট্যাটাস', 'note' => 'নোট', 'total' => 'অ্যামাউন্ট', 'ship' => 'Ship to/ঠিকানা' );
	return array(
		'id' => $o->get_id(), 'status' => $o->get_status(), 'total' => (string) $o->get_total(),
		'total_html' => $o->get_formatted_order_total(),
		'ship' => array(
			'fn' => $o->get_shipping_first_name(), 'ln' => $o->get_shipping_last_name(), 'ph' => method_exists( $o, 'get_shipping_phone' ) ? $o->get_shipping_phone() : '',
			'a1' => $o->get_shipping_address_1(), 'a2' => $o->get_shipping_address_2(), 'ci' => $o->get_shipping_city(),
		),
		'ship_html' => $o->get_formatted_shipping_address( '–' ),
		'log' => array_map( fn( $x ) => array(
			'u' => $x['u'], 'w' => $lab[ $x['w'] ] ?? $x['w'], 'd' => $x['d'], 't' => human_time_diff( (int) $x['t'], time() ) . ' আগে',
		), $log ),
	);
}

add_action( 'wp_ajax_hc_ol_load', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$out = array();
	foreach ( array_slice( array_filter( array_map( 'absint', explode( ',', (string) ( $_POST['ids'] ?? '' ) ) ) ), 0, 200 ) as $id ) {
		$o = wc_get_order( $id );
		if ( $o instanceof WC_Order ) { $out[ $id ] = hitscam_ol_item( $o ); }
	}
	wp_send_json_success( $out );
} );

add_action( 'wp_ajax_hc_ol_save', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'পারমিশন নেই', 403 ); }
	define( 'HC_OL_AJAX', true );
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) );
	if ( ! $o instanceof WC_Order ) { wp_send_json_error( 'অর্ডার পাওয়া যায়নি' ); }
	$f = sanitize_key( $_POST['field'] ?? '' );
	if ( 'status' === $f ) {
		$new  = sanitize_key( $_POST['status'] ?? '' );
		$note = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$cust = ! empty( $_POST['cust'] );
		$all  = array_map( fn( $k ) => 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k, array_keys( wc_get_order_statuses() ) );
		if ( ! in_array( $new, $all, true ) ) { wp_send_json_error( 'ভুল স্ট্যাটাস' ); }
		$old = $o->get_status();
		if ( $new !== $old ) {
			$o->update_status( $new, $note ? $note . ' — ' : '', true );
			hitscam_ol_log( $o, 'status', $old . ' → ' . $new . ( $note ? ' (' . wp_trim_words( $note, 6 ) . ')' : '' ) );
		} elseif ( $note ) {
			$o->add_order_note( $note, $cust ? 1 : 0, true );
			hitscam_ol_log( $o, 'note', wp_trim_words( $note, 8 ) );
		}
		if ( $new !== $old && $note && $cust ) { $o->add_order_note( $note, 1, true ); }
	} elseif ( 'total' === $f ) {
		$raw = wc_format_decimal( wp_unslash( $_POST['total'] ?? '' ) );
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw < 0 ) { wp_send_json_error( 'সঠিক অ্যামাউন্ট দিন' ); }
		$old = $o->get_total();
		$o->set_total( $raw ); $o->save();
		$o->add_order_note( sprintf( 'অ্যামাউন্ট বদলানো হয়েছে: %s → %s (%s)', $old, $raw, wp_get_current_user()->display_name ) );
		hitscam_ol_log( $o, 'total', $old . ' → ' . $raw );
	} elseif ( 'ship' === $f ) {
		$g = fn( $k ) => sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		$o->set_shipping_first_name( $g( 'fn' ) ); $o->set_shipping_last_name( $g( 'ln' ) );
		$o->set_shipping_address_1( $g( 'a1' ) ); $o->set_shipping_address_2( $g( 'a2' ) ); $o->set_shipping_city( $g( 'ci' ) );
		if ( method_exists( $o, 'set_shipping_phone' ) ) { $o->set_shipping_phone( $g( 'ph' ) ); }
		$o->save();
		hitscam_ol_log( $o, 'ship', trim( $g( 'a1' ) . ' ' . $g( 'ci' ) ) );
	} else {
		wp_send_json_error( 'অজানা অ্যাকশন' );
	}
	wp_send_json_success( hitscam_ol_item( wc_get_order( $o->get_id() ) ) );
} );

add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'অর্ডার লিস্ট', 'অর্ডার লিস্ট', 'manage_woocommerce', 'hitscam-ol', function () {
		if ( isset( $_POST['hc_ol_save'] ) && check_admin_referer( 'hc_ol' ) ) {
			update_option( 'hitscam_ol_cfg', array( 'on' => empty( $_POST['on'] ) ? 0 : 1, 'n' => max( 1, min( 12, absint( $_POST['n'] ?? 6 ) ) ) ) );
			echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
		}
		$c = hitscam_ol_cfg();
		echo '<div class="wrap"><h1>WooCommerce অর্ডার লিস্ট</h1><form method="post">'; wp_nonce_field( 'hc_ol' );
		echo '<table class="form-table"><tr><th>ইনলাইন এডিট</th><td><label><input type="checkbox" name="on" value="1"' . checked( $c['on'], 1, false ) . '> স্ট্যাটাস সিলেক্ট + নোট, টোটাল এডিট, Ship to এডিট, কলাম শো/হাইড চালু</label></td></tr>';
		echo '<tr><th>সরাসরি দেখানো কলাম</th><td><input type="number" min="1" max="12" name="n" value="' . esc_attr( $c['n'] ) . '"> <span class="description">(চেকবক্স বাদে) এর পরের কলামগুলো লুকানো থাকবে; প্রতিটি রো-র ▾ বাটনে দেখা যাবে।</span></td></tr></table>';
		echo '<p><button class="button button-primary" name="hc_ol_save" value="1">সংরক্ষণ</button></p></form></div>';
	} );
}, 31 );
