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

/** অর্ডার লিস্ট পেজ কিনা — রিকোয়েস্ট দেখে (স্ক্রিন অবজেক্টের উপর নির্ভর না করে) */
function hitscam_ol_is_list() {
	global $pagenow;
	if ( ! is_admin() ) { return false; }
	$pg = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$ac = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'admin.php' === $pagenow && 'wc-orders' === $pg && ( '' === $ac || '-1' === $ac ) ) { return true; }
	return 'edit.php' === $pagenow && 'shop_order' === $pt;
}

// JS/CSS সরাসরি পেজে ইনলাইন (ফাইল-পাথ/ক্যাশের ঝামেলা ছাড়া)
add_action( 'admin_footer', function () {
	if ( ! hitscam_ol_cfg()['on'] || ! hitscam_ol_is_list() || ! hitscam_ol_can() || ! function_exists( 'wc_get_order_statuses' ) ) { return; }
	$st = array();
	foreach ( wc_get_order_statuses() as $k => $l ) { $st[] = array( 's' => 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k, 'l' => $l ); }
	$cfg = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'hc_ol' ), 'n' => max( 1, (int) hitscam_ol_cfg()['n'] ), 'st' => $st );
	$cfg = apply_filters( 'hitscam_ol_cfg_js', $cfg );
	$css = (string) @file_get_contents( get_template_directory() . '/assets/admin/ol.css' ); // phpcs:ignore
	$js  = (string) @file_get_contents( get_template_directory() . '/assets/admin/ol.js' ); // phpcs:ignore
	echo '<style id="hc-ol-css">' . $css . '</style>'; // phpcs:ignore
	echo '<script id="hc-ol-js">window.HC_OL=' . wp_json_encode( $cfg ) . ';try{' . $js . '}catch(e){console.error("HitsCam order list:",e)}</script>'; // phpcs:ignore
}, 99 );

/** সংরক্ষিত লগ — খালি/ভুল মান হলে [] (মেটা না থাকলে '' ফেরে) */
function hitscam_ol_getlog( $o ) {
	$l = $o->get_meta( '_hc_ol_log' );
	return is_array( $l ) ? array_values( array_filter( $l, fn( $x ) => is_array( $x ) && isset( $x['u'], $x['w'], $x['t'] ) ) ) : array();
}
/** অর্ডার-লগ: কে কী বদলাল (Origin কলামে দেখায়) */
function hitscam_ol_log( $order, $what, $detail = '' ) {
	$u   = wp_get_current_user();
	$log = hitscam_ol_getlog( $order );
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
	$log = array_reverse( array_slice( hitscam_ol_getlog( $o ), -3 ) );
	$lab = array( 'status' => 'স্ট্যাটাস', 'note' => 'নোট', 'total' => 'অ্যামাউন্ট', 'ship' => 'Ship to/ঠিকানা', 'items' => 'আইটেম', 'shipping' => 'শিপিং' );
	return apply_filters( 'hitscam_ol_item', array(
		'id' => $o->get_id(), 'status' => $o->get_status(), 'total' => (string) $o->get_total(),
		'total_html' => $o->get_formatted_order_total(),
		'ship' => array(
			'fn' => $o->get_shipping_first_name(), 'ln' => $o->get_shipping_last_name(), 'ph' => method_exists( $o, 'get_shipping_phone' ) ? $o->get_shipping_phone() : '',
			'a1' => $o->get_shipping_address_1(), 'a2' => $o->get_shipping_address_2(), 'ci' => $o->get_shipping_city(),
		),
		'ship_html' => $o->get_formatted_shipping_address( '–' ),
		'items' => array_values( array_map( function ( $it ) {
			$p = $it->get_product();
			return array( 'id' => $it->get_id(), 'pid' => $it->get_variation_id() ?: $it->get_product_id(), 'name' => $it->get_name(), 'sku' => $p ? $p->get_sku() : '', 'qty' => (float) $it->get_quantity(), 'total' => (string) $it->get_total() );
		}, array_filter( $o->get_items(), fn( $i ) => $i instanceof WC_Order_Item_Product ) ) ),
		'sm' => ( function () use ( $o ) { $a = array_values( $o->get_items( 'shipping' ) ); return $a ? array( 't' => $a[0]->get_method_title(), 'c' => (string) $a[0]->get_total() ) : array( 't' => '', 'c' => '0' ); } )(),
		'log' => array_map( fn( $x ) => array(
			'u' => $x['u'], 'w' => $lab[ $x['w'] ] ?? $x['w'], 'd' => $x['d'] ?? '', 't' => human_time_diff( (int) $x['t'], time() ) . ' আগে',
		), $log ),
	), $o );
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
			$o->update_status( $new, '', true );
			hitscam_ol_log( $o, 'status', $old . ' → ' . $new );
		}
		if ( $note ) { // নোট ব্যবহারকারীর নামে (সিস্টেম নয়)
			$nid = $o->add_order_note( $note, $cust ? 1 : 0, true ); if ( $nid ) { add_comment_meta( $nid, '_hc_ol_note', 1 ); }
			hitscam_ol_log( $o, 'note', wp_trim_words( $note, 8 ) );
		}
	} elseif ( 'note' === $f ) {
		$note = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( '' === $note ) { wp_send_json_error( 'নোট লিখুন' ); }
		$nid = $o->add_order_note( $note, ! empty( $_POST['cust'] ) ? 1 : 0, true ); if ( $nid ) { add_comment_meta( $nid, '_hc_ol_note', 1 ); }
		hitscam_ol_log( $o, 'note', wp_trim_words( $note, 8 ) );
	} elseif ( 'total' === $f ) {
		$raw = wc_format_decimal( wp_unslash( $_POST['total'] ?? '' ) );
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw < 0 ) { wp_send_json_error( 'সঠিক অ্যামাউন্ট দিন' ); }
		$old = $o->get_total(); $oadv = (float) $o->get_meta( '_hc_advance' );
		$adv = isset( $_POST['adv'] ) && '' !== $_POST['adv'] ? (float) wc_format_decimal( wp_unslash( $_POST['adv'] ) ) : $oadv; // phpcs:ignore
		if ( $adv < 0 || $adv > (float) $raw ) { wp_send_json_error( 'অগ্রিম টোটালের চেয়ে বেশি বা ঋণাত্মক হতে পারে না' ); }
		$o->update_meta_data( '_hc_adj', (float) $raw - ( (float) $old - (float) $o->get_meta( '_hc_adj' ) ) ); // আইটেম বদলালেও এই ম্যানুয়াল পার্থক্য থাকে
		$o->set_total( $raw );
		$o->update_meta_data( '_hc_advance', $adv );
		$o->update_meta_data( '_hc_due', max( 0, (float) $raw - $adv ) );
		$o->save();
		$o->add_order_note( sprintf( hitscam_t( 'অ্যামাউন্ট বদলানো হয়েছে: টোটাল %s → %s, অগ্রিম %s → %s, বাকি %s (%s)' ), $old, $raw, $oadv, $adv, max( 0, (float) $raw - $adv ), wp_get_current_user()->display_name ) );
		hitscam_ol_log( $o, 'total', $old . ' → ' . $raw . ( $adv != $oadv ? ', অগ্রিম ' . $adv : '' ) ); // phpcs:ignore
	} elseif ( 'ship' === $f ) {
		$g = fn( $k ) => sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		$o->set_shipping_first_name( $g( 'fn' ) ); $o->set_shipping_last_name( $g( 'ln' ) );
		$o->set_shipping_address_1( $g( 'a1' ) ); $o->set_shipping_address_2( $g( 'a2' ) ); $o->set_shipping_city( $g( 'ci' ) );
		if ( method_exists( $o, 'set_shipping_phone' ) ) { $o->set_shipping_phone( $g( 'ph' ) ); }
		$o->save();
		hitscam_ol_log( $o, 'ship', trim( $g( 'a1' ) . ' ' . $g( 'ci' ) ) );
	} elseif ( 'shipping' === $f ) {
		$title = sanitize_text_field( wp_unslash( $_POST['mt'] ?? '' ) ); $cost = wc_format_decimal( wp_unslash( $_POST['mc'] ?? '0' ) );
		if ( ! is_numeric( $cost ) || (float) $cost < 0 ) { wp_send_json_error( 'সঠিক চার্জ দিন' ); }
		$its = array_values( $o->get_items( 'shipping' ) );
		if ( $its ) { $it = $its[0]; } else { $it = new WC_Order_Item_Shipping(); $it->set_method_id( 'flat_rate' ); $o->add_item( $it ); }
		$it->set_method_title( $title ?: 'Shipping' ); $it->set_total( $cost );
		$o->save(); $o->calculate_totals( false ); $o->save();
		$o->add_order_note( sprintf( hitscam_t( 'শিপিং বদলানো হয়েছে: %s — %s (%s)' ), $title, $cost, wp_get_current_user()->display_name ) );
		hitscam_ol_log( $o, 'shipping', $title . ' ' . $cost );
	} elseif ( 'items' === $f ) {
		$arr = json_decode( wp_unslash( $_POST['items'] ?? '[]' ), true );
		if ( ! is_array( $arr ) || ! $arr ) { wp_send_json_error( 'কোনো পরিবর্তন নেই' ); }
		$old = $o->get_total(); $ch = array(); $adj = function_exists( 'wc_maybe_adjust_line_item_product_stock' );
		foreach ( $arr as $r ) {
			$iid = absint( $r['id'] ?? 0 ); $qty = max( 0, (float) ( $r['qty'] ?? 0 ) ); $tot = isset( $r['total'] ) && '' !== $r['total'] ? (float) wc_format_decimal( $r['total'] ) : null;
			if ( $iid ) {
				$it = $o->get_item( $iid ); if ( ! $it instanceof WC_Order_Item_Product ) { continue; }
				if ( $qty <= 0 ) { if ( $adj ) { wc_maybe_adjust_line_item_product_stock( $it, 0 ); } $ch[] = '− ' . $it->get_name(); $o->remove_item( $iid ); continue; }
				$it->set_quantity( $qty ); if ( null !== $tot ) { $it->set_subtotal( $tot ); $it->set_total( $tot ); }
				$it->save(); if ( $adj ) { wc_maybe_adjust_line_item_product_stock( $it ); }
				$ch[] = $it->get_name() . ' × ' . $qty;
			} else {
				$p = wc_get_product( absint( $r['pid'] ?? 0 ) ); if ( ! $p || $qty <= 0 ) { continue; }
				$nid = $o->add_product( $p, $qty ); $it = $nid ? $o->get_item( $nid ) : null; if ( ! $it ) { continue; }
				if ( null !== $tot ) { $it->set_subtotal( $tot ); $it->set_total( $tot ); $it->save(); }
				if ( $adj ) { wc_maybe_adjust_line_item_product_stock( $it ); }
				$ch[] = '+ ' . $p->get_name() . ' × ' . $qty;
			}
		}
		$o->save(); $o->calculate_totals( false ); $o->save();
		$o->add_order_note( sprintf( hitscam_t( 'আইটেম বদলানো হয়েছে (%s): টোটাল %s → %s (%s)' ), implode( ', ', $ch ), $old, $o->get_total(), wp_get_current_user()->display_name ) );
		hitscam_ol_log( $o, 'items', $old . ' → ' . $o->get_total() );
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

/* ---------- v3.2.1: অগ্রিম / বাকি / TrxID / স্লিপ কলাম (টোটালের পাশে) ---------- */
function hitscam_ol_pay_cols( $cols ) {
	if ( ! hitscam_ol_cfg()['on'] ) { return $cols; }
	$add = array( 'hc_adv' => 'অগ্রিম', 'hc_due' => 'বাকি', 'hc_trx' => 'TrxID' );
	$out = array(); $done = false;
	foreach ( $cols as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'order_status' === $k ) { $out['hc_note'] = 'নোট'; }
		if ( 'order_total' === $k ) { $out += $add; $done = true; }
	}
	return $done ? $out : $out + $add;
}
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'hitscam_ol_pay_cols', 50 );
add_filter( 'manage_edit-shop_order_columns', 'hitscam_ol_pay_cols', 50 );

/** [অগ্রিম, বাকি] সংখ্যায়; না থাকলে null */
function hitscam_ol_adv_due( WC_Order $o ) {
	$adv = $o->get_meta( '_hc_advance' ); $due = $o->get_meta( '_hc_due' );
	$adv = '' === $adv ? null : (float) $adv; $due = '' === $due ? null : (float) $due;
	if ( $adv && null === $due ) { $due = max( 0, (float) $o->get_total() - $adv ); }
	return array( $adv, $due );
}
function hitscam_ol_due_html( WC_Order $o ) {
	list( $adv, $due ) = hitscam_ol_adv_due( $o );
	return null !== $due && ( $adv || $o->get_meta( '_hc_trxid' ) ) ? wc_price( $due, array( 'currency' => $o->get_currency() ) ) : '–';
}
function hitscam_ol_render_pay_col( $col, $o ) {
	if ( ! in_array( $col, array( 'hc_adv', 'hc_due', 'hc_trx', 'hc_note' ), true ) ) { return; }
	if ( 'hc_note' === $col ) { echo '<span class="hc-note-ph">…</span>'; return; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_object( $o ) ? $o->ID : (int) $o ); }
	if ( ! $o instanceof WC_Order ) { echo '–'; return; }
	if ( 'hc_adv' === $col ) {
		list( $adv ) = hitscam_ol_adv_due( $o );
		echo $adv ? wp_kses_post( wc_price( $adv, array( 'currency' => $o->get_currency() ) ) ) : '–';
	} elseif ( 'hc_due' === $col ) {
		echo '<span class="hc-due">' . wp_kses_post( hitscam_ol_due_html( $o ) ) . '</span>';
	} else { // hc_trx: "বিকাশ # TRXID" + স্লিপ লিংক
		$t = (string) $o->get_meta( '_hc_trxid' ); $m = (string) $o->get_meta( '_hc_pay_method' ); $sl = $o->get_meta( '_hc_slip_url' );
		if ( ! $t && ! $sl ) { echo '–'; return; }
		echo '<span class="hc-trx">' . ( $m ? esc_html( $m ) . ' # ' : '' ) . '<b>' . esc_html( $t ?: '—' ) . '</b></span>';
		if ( $sl ) { echo '<br><a href="#" class="hc-slip" data-id="' . (int) $o->get_id() . '">🖼 স্লিপ দেখুন</a>'; }
	}
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hitscam_ol_render_pay_col', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hitscam_ol_render_pay_col', 10, 2 );

// স্লিপ পপআপ (AJAX)
add_action( 'wp_ajax_hc_ol_slip', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'পারমিশন নেই', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) );
	$u = $o instanceof WC_Order ? (string) $o->get_meta( '_hc_slip_url' ) : '';
	if ( ! $u || ! preg_match( '#^https?://#i', $u ) ) { wp_send_json_error( 'স্লিপ নেই' ); }
	wp_send_json_success( array( 'url' => esc_url_raw( $u ), 'pdf' => (bool) preg_match( '/\.pdf(\?|$)/i', $u ), 'trx' => (string) $o->get_meta( '_hc_trxid' ), 'no' => $o->get_order_number() ) );
} );

// টোটাল বদলালে বাকি আপডেট; রেসপন্সে due_html
add_filter( 'hitscam_ol_item', function ( $item, $o ) {
	$item['due_html'] = hitscam_ol_due_html( $o );
	list( $adv ) = hitscam_ol_adv_due( $o );
	$item['adv']      = null === $adv ? '' : (string) $adv;
	$item['adv_html'] = $adv ? wc_price( $adv, array( 'currency' => $o->get_currency() ) ) : '–';
	// নোট কলামে শুধু নোট-বক্সে লেখা (বা গ্রাহক-নোট); স্ট্যাটাস/ইমেইল/সিস্টেম লগ পপআপে
	$item['note'] = null;
	foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 30 ) ) as $n ) {
		if ( $n->customer_note || get_comment_meta( (int) $n->id, '_hc_ol_note', true ) ) {
			$item['note'] = array( 't' => wp_trim_words( wp_strip_all_tags( $n->content ), 14 ), 'by' => (string) $n->added_by, 'c' => (int) $n->customer_note );
			break;
		}
	}
	$item['nlog'] = count( hitscam_ol_getlog( $o ) );
	return $item;
}, 10, 2 );
add_action( 'woocommerce_update_order', function ( $id, $o ) { /* no-op: জায়গা রাখা */ }, 10, 2 );

// লগ পপআপ: পরিবর্তনের লগ (কে কী বদলাল) + অর্ডার নোট (সিস্টেমসহ)
add_action( 'wp_ajax_hc_ol_log', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'পারমিশন নেই', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) );
	if ( ! $o instanceof WC_Order ) { wp_send_json_error( 'অর্ডার পাওয়া যায়নি' ); }
	$lab = array( 'status' => 'স্ট্যাটাস', 'note' => 'নোট', 'total' => 'অ্যামাউন্ট', 'ship' => 'Ship to/ঠিকানা', 'items' => 'আইটেম', 'shipping' => 'শিপিং' );
	$log = array();
	foreach ( array_reverse( hitscam_ol_getlog( $o ) ) as $x ) {
		$log[] = array( 'u' => $x['u'], 'w' => $lab[ $x['w'] ] ?? $x['w'], 'd' => $x['d'] ?? '', 't' => wp_date( 'd M Y, h:i A', (int) $x['t'] ) );
	}
	$notes = array();
	foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 30 ) ) as $n ) {
		$notes[] = array( 'c' => wp_strip_all_tags( $n->content ), 'by' => (string) $n->added_by, 'cu' => (int) $n->customer_note, 't' => $n->date_created ? wp_date( 'd M Y, h:i A', $n->date_created->getTimestamp() ) : '' );
	}
	wp_send_json_success( array( 'no' => $o->get_order_number(), 'log' => $log, 'notes' => $notes ) );
} );

// পণ্য সার্চ (আইটেম এডিট মডালে যোগ করার জন্য)
add_action( 'wp_ajax_hc_ol_psearch', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$q = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ); $out = array();
	if ( strlen( $q ) >= 2 ) {
		foreach ( wc_get_products( array( 's' => $q, 'limit' => 10, 'status' => 'publish', 'return' => 'objects' ) ) as $p ) {
			if ( $p->is_type( 'variable' ) ) {
				foreach ( $p->get_children() as $vid ) { $v = wc_get_product( $vid ); if ( $v ) { $out[] = array( 'id' => $vid, 'name' => $v->get_name(), 'sku' => $v->get_sku(), 'price' => (float) $v->get_price() ); } }
			} else { $out[] = array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'sku' => $p->get_sku(), 'price' => (float) $p->get_price() ); }
		}
	}
	wp_send_json_success( array_slice( $out, 0, 12 ) );
} );
