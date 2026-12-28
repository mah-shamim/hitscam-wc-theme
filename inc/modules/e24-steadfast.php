<?php
/**
 * e24 — Steadfast Courier ইন্টিগ্রেশন (v3.12.0): অর্ডার লিস্ট থেকে এক ক্লিকে/বাল্কে পার্সেল বুকিং,
 * কনসাইনমেন্ট ID, ডেলিভারি স্ট্যাটাস চেক, ব্যালেন্স। API: portal.packzy.com/api/v1
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_sf_cfg() { return wp_parse_args( (array) get_option( 'hitscam_sf', array() ), array( 'on' => 0, 'key' => '', 'secret' => '', 'note' => 1, 'done' => '', 'cod' => 'due', 'auto' => 1, 'token' => '' ) ); }
function hitscam_sf_ready() { $c = hitscam_sf_cfg(); return $c['on'] && $c['key'] && $c['secret']; }

/** API কল: [ok(bool), data|msg] */
function hitscam_sf_call( $method, $path, $body = null, $timeout = 30 ) {
	$c = hitscam_sf_cfg();
	$a = array( 'method' => $method, 'timeout' => max( 3, (int) $timeout ), 'headers' => array( 'Content-Type' => 'application/json', 'Api-Key' => trim( $c['key'] ), 'Secret-Key' => trim( $c['secret'] ) ) );
	if ( null !== $body ) { $a['body'] = wp_json_encode( $body ); }
	$r = wp_remote_request( 'https://portal.packzy.com/api/v1/' . ltrim( $path, '/' ), $a );
	if ( is_wp_error( $r ) ) { return array( false, $r->get_error_message() ); }
	$code = wp_remote_retrieve_response_code( $r ); $j = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( 401 === $code || 403 === $code ) { return array( false, 'API Key/Secret ভুল বা অনুমতি নেই' ); }
	if ( ! is_array( $j ) ) { return array( false, 'অপ্রত্যাশিত রেসপন্স (HTTP ' . $code . ')' ); }
	if ( isset( $j['status'] ) && 400 === (int) $j['status'] && ! empty( $j['errors'] ) ) {
		$m = array(); foreach ( (array) $j['errors'] as $f => $ms ) { $m[] = is_array( $ms ) ? implode( ', ', $ms ) : $ms; }
		return array( false, implode( ' | ', $m ) );
	}
	if ( isset( $j['status'] ) && 200 !== (int) $j['status'] ) { return array( false, (string) ( $j['message'] ?? 'ব্যর্থ' ) ); }
	return array( true, $j );
}

/** অর্ডার পাঠানো: [ok, msg] */
function hitscam_sf_send( WC_Order $o ) {
	if ( ! hitscam_sf_ready() ) { return array( false, 'Steadfast সেটিংস সম্পূর্ণ নয়' ); }
	if ( $o->get_meta( '_hc_consignment' ) && 'steadfast' === $o->get_meta( '_hc_courier' ) ) { return array( false, 'আগেই পাঠানো হয়েছে: ' . $o->get_meta( '_hc_consignment' ) ); }
	$c  = hitscam_sf_cfg();
	$ph = preg_replace( '/\D/', '', $o->get_shipping_phone() ?: $o->get_billing_phone() );
	if ( strlen( $ph ) < 10 ) { return array( false, 'ফোন নম্বর সঠিক নয়' ); }
	$ph   = '0' . substr( $ph, -10 );
	$name = trim( $o->get_shipping_first_name() . ' ' . $o->get_shipping_last_name() ) ?: trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
	$addr = implode( ', ', array_filter( array( $o->get_shipping_address_1() ?: $o->get_billing_address_1(), $o->get_shipping_address_2(), $o->get_shipping_city() ?: $o->get_billing_city() ) ) );
	if ( strlen( $addr ) < 5 ) { return array( false, 'ঠিকানা খুব ছোট' ); }
	$cod = (float) $o->get_total();
	$ov  = $o->get_meta( '_hc_sf_cod' );
	if ( '' !== $ov && null !== $ov ) { $cod = (float) $ov; }
	elseif ( 'due' === $c['cod'] && function_exists( 'hitscam_ol_adv_due' ) ) { list( $adv, $due ) = hitscam_ol_adv_due( $o ); if ( $adv ) { $cod = (float) $due; } }
	$items = array(); foreach ( $o->get_items() as $i ) { $items[] = $i->get_quantity() . ' x ' . $i->get_name(); }
	$body = array(
		'invoice' => 'HC-' . ( $o->get_date_created() ? $o->get_date_created()->date_i18n( 'ymd' ) : wp_date( 'ymd' ) ) . '-' . $o->get_id(), 'recipient_name' => mb_substr( $name, 0, 100 ), 'recipient_phone' => $ph, 'recipient_address' => mb_substr( $addr, 0, 250 ),
		'cod_amount' => max( 0, $cod ), 'note' => $c['note'] ? $o->get_customer_note() : '', 'item_description' => mb_substr( implode( ', ', $items ), 0, 250 ),
	);
	list( $ok, $r ) = hitscam_sf_call( 'POST', 'create_order', $body );
	if ( ! $ok ) { return array( false, $r ); }
	$cn = (string) ( $r['consignment']['consignment_id'] ?? '' );
	if ( ! $cn ) { return array( false, 'কনসাইনমেন্ট ID পাওয়া যায়নি' ); }
	$o->update_meta_data( '_hc_courier', 'steadfast' ); $o->update_meta_data( '_hc_consignment', $cn );
	$o->update_meta_data( '_hc_sf_track', (string) ( $r['consignment']['tracking_code'] ?? '' ) );
	$o->update_meta_data( '_hc_sf_status', (string) ( $r['consignment']['status'] ?? 'in_review' ) );
	$o->save();
	if ( function_exists( 'hitscam_ol_log' ) ) { hitscam_ol_log( $o, 'note', 'Steadfast: ' . $cn ); }
	return array( true, $cn );
}
function hitscam_sf_check( WC_Order $o ) {
	$cn = (string) $o->get_meta( '_hc_consignment' ); if ( ! $cn ) { return array( false, 'কনসাইনমেন্ট নেই' ); }
	list( $ok, $r ) = hitscam_sf_call( 'GET', 'status_by_cid/' . rawurlencode( $cn ) );
	if ( ! $ok ) { return array( false, $r ); }
	$s = (string) ( $r['delivery_status'] ?? '' ); $o->update_meta_data( '_hc_sf_status', $s ); $o->save_meta_data();
	$d = hitscam_sf_cfg()['done'];
	if ( $d && in_array( $s, array( 'delivered', 'delivered_approval_pending' ), true ) && ! $o->has_status( $d ) ) { $o->update_status( $d, 'Steadfast: ডেলিভারড। ' ); }
	return array( true, $s );
}
function hitscam_sf_label( $s ) {
	$m = array( 'pending' => 'Pending', 'in_review' => 'In review', 'hold' => 'On hold', 'delivered' => 'Delivered', 'delivered_approval_pending' => 'Delivered (approval pending)', 'partial_delivered' => 'Partial delivered', 'partial_delivered_approval_pending' => 'Partial (approval pending)', 'cancelled' => 'Cancelled', 'cancelled_approval_pending' => 'Cancelled (approval pending)', 'unknown' => 'Unknown', 'unknown_approval_pending' => 'Unknown (approval pending)' );
	return $m[ $s ] ?? ucfirst( str_replace( '_', ' ', $s ) );
}

/* ---- অটো-আপডেট: ক্রন (প্রতি ৩০ মিনিট) + ওয়েবহুক ---- */
/* কাস্টম cron_schedule ছাড়া: প্রতিবার চলার শুরুতে পরের ৩০ মিনিটের সিঙ্গেল ইভেন্ট বসে (থিম বন্ধ থাকলে "invalid_schedule" লগ হয় না) */
function hitscam_sf_cron_next() { if ( ! wp_next_scheduled( 'hitscam_sf_cron' ) ) { wp_schedule_single_event( time() + 1800, 'hitscam_sf_cron' ); } }
add_action( 'init', function () {
	$ev = function_exists( 'wp_get_scheduled_event' ) ? wp_get_scheduled_event( 'hitscam_sf_cron' ) : null;
	if ( $ev && ! empty( $ev->schedule ) ) { wp_clear_scheduled_hook( 'hitscam_sf_cron' ); } // পুরনো রিকারিং (hc_30min) মুছে ফেলা
	hitscam_sf_cron_next();
} );
add_action( 'hitscam_sf_cron', function () {
	hitscam_sf_cron_next();
	if ( ! hitscam_sf_ready() || ! hitscam_sf_cfg()['auto'] || ! function_exists( 'wc_get_orders' ) ) { return; }
	$fin = array( 'delivered', 'cancelled', 'partial_delivered' );
	$ids = wc_get_orders( array( 'limit' => 40, 'return' => 'ids', 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'DESC', 'date_created' => '>' . ( time() - 45 * DAY_IN_SECONDS ),
		'status' => array_keys( wc_get_order_statuses() ), 'meta_query' => array( array( 'key' => '_hc_courier', 'value' => 'steadfast' ), array( 'key' => '_hc_consignment', 'compare' => 'EXISTS' ), array( 'relation' => 'OR', array( 'key' => '_hc_sf_status', 'compare' => 'NOT EXISTS' ), array( 'key' => '_hc_sf_status', 'value' => $fin, 'compare' => 'NOT IN' ) ) ) ) );
	foreach ( $ids as $id ) { $o = wc_get_order( $id ); if ( $o ) { hitscam_sf_check( $o ); } }
} );
function hitscam_sf_webhook_url() { return rest_url( 'hitscam/v1/steadfast' ); }
add_action( 'rest_api_init', function () {
	register_rest_route( 'hitscam/v1', '/steadfast', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ( WP_REST_Request $r ) {
		$c = hitscam_sf_cfg(); $tok = (string) $c['token'];
		$h = (string) $r->get_header( 'authorization' );
		if ( ! $c['on'] || '' === $tok || ! hash_equals( 'Bearer ' . $tok, trim( $h ) ) ) { return new WP_REST_Response( array( 'status' => 'error', 'message' => 'Unauthorized' ), 401 ); }
		$j = (array) $r->get_json_params(); $cn = sanitize_text_field( (string) ( $j['consignment_id'] ?? '' ) );
		if ( 'delivery_status' !== ( $j['notification_type'] ?? '' ) ) { return new WP_REST_Response( array( 'status' => 'success', 'message' => 'ignored' ), 200 ); }
		$q = $cn ? wc_get_orders( array( 'limit' => 1, 'meta_key' => '_hc_consignment', 'meta_value' => $cn, 'status' => array_keys( wc_get_order_statuses() ) ) ) : array();
		if ( ! $q ) { return new WP_REST_Response( array( 'status' => 'error', 'message' => 'Order not found' ), 404 ); }
		$o = $q[0]; $st = sanitize_key( (string) ( $j['status'] ?? '' ) );
		$o->update_meta_data( '_hc_sf_status', $st ); $o->save_meta_data();
		$d = $c['done'];
		if ( $d && in_array( $st, array( 'delivered', 'delivered_approval_pending' ), true ) && ! $o->has_status( $d ) ) { $o->update_status( $d, 'Steadfast: ডেলিভারড। ' ); }
		if ( ! empty( $j['tracking_message'] ) ) { $o->add_order_note( 'Steadfast: ' . sanitize_text_field( $j['tracking_message'] ) ); }
		return new WP_REST_Response( array( 'status' => 'success', 'message' => 'Webhook received successfully.' ), 200 );
	} ) );
} );

/* ---- AJAX ---- */
foreach ( array( 'send', 'check' ) as $hc_a ) {
	add_action( 'wp_ajax_hc_sf_' . $hc_a, function () use ( $hc_a ) {
		check_ajax_referer( 'hc_ol', '_n' );
		if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
		$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o ) { wp_send_json_error( 'অর্ডার নেই' ); }
		list( $ok, $r ) = 'send' === $hc_a ? hitscam_sf_send( $o ) : hitscam_sf_check( $o );
		if ( ! $ok ) { wp_send_json_error( $r ); }
		wp_send_json_success( array( 'cn' => (string) $o->get_meta( '_hc_consignment' ), 'st' => (string) $o->get_meta( '_hc_sf_status' ), 'lb' => hitscam_sf_label( (string) $o->get_meta( '_hc_sf_status' ) ) ) );
	} );
}
unset( $hc_a );

/* ---- লিস্ট: কলাম + বাল্ক ---- */
function hitscam_sf_cols( $c ) {
	if ( ! hitscam_sf_ready() ) { return $c; }
	$o = array(); foreach ( $c as $k => $v ) { $o[ $k ] = $v; if ( 'hc_courier' === $k ) { $o['hc_sf'] = 'Steadfast'; } }
	return isset( $o['hc_sf'] ) ? $o : $o + array( 'hc_sf' => 'Steadfast' );
}
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'hitscam_sf_cols', 70 );
add_filter( 'manage_edit-shop_order_columns', 'hitscam_sf_cols', 70 );
function hitscam_sf_render( $col, $o ) {
	if ( 'hc_sf' !== $col ) { return; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_object( $o ) ? $o->ID : (int) $o ); }
	if ( ! $o ) { return; }
	$cn = (string) $o->get_meta( '_hc_consignment' ); $id = (int) $o->get_id();
	if ( $cn && 'steadfast' === $o->get_meta( '_hc_courier' ) ) {
		$st = (string) $o->get_meta( '_hc_sf_status' );
		echo '<div class="hc-sf" data-id="' . $id . '"><b>' . esc_html( $cn ) . '</b><br><span class="hc-sf-st hc-sf-' . esc_attr( $st ) . '">' . esc_html( $st ? hitscam_sf_label( $st ) : '—' ) . '</span> <a href="#" class="hc-sf-chk" title="স্ট্যাটাস রিফ্রেশ">⟳</a></div>';
	} elseif ( $cn ) { echo '<small>' . esc_html( $cn ) . '</small>'; }
	else { echo '<div class="hc-sf" data-id="' . $id . '"><button type="button" class="button button-small hc-sf-send">Send</button></div>'; }
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hitscam_sf_render', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hitscam_sf_render', 10, 2 );

function hitscam_sf_bulk_reg( $a ) { if ( hitscam_sf_ready() ) { $a['hc_sf_bulk'] = 'Send to Steadfast'; } return $a; }
add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'hitscam_sf_bulk_reg', 99 );
add_filter( 'bulk_actions-edit-shop_order', 'hitscam_sf_bulk_reg', 99 );
function hitscam_sf_bulk_do( $redirect, $action, $ids ) {
	if ( 'hc_sf_bulk' !== $action || ! hitscam_sf_ready() ) { return $redirect; }
	$ok = 0; $bad = array();
	foreach ( $ids as $id ) { $o = wc_get_order( $id ); if ( ! $o ) { continue; } list( $s, $m ) = hitscam_sf_send( $o ); if ( $s ) { $ok++; } else { $bad[] = '#' . $o->get_order_number() . ': ' . $m; } }
	set_transient( 'hc_sf_bulk_' . get_current_user_id(), array( $ok, $bad ), 120 );
	return add_query_arg( 'hc_sf_done', 1, $redirect );
}
add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'hitscam_sf_bulk_do', 20, 3 );
add_filter( 'handle_bulk_actions-edit-shop_order', 'hitscam_sf_bulk_do', 20, 3 );
add_action( 'admin_notices', function () {
	if ( empty( $_GET['hc_sf_done'] ) ) { return; } // phpcs:ignore
	$r = get_transient( 'hc_sf_bulk_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hc_sf_bulk_' . get_current_user_id() );
	echo '<div class="notice notice-' . ( $r[1] ? 'warning' : 'success' ) . ' is-dismissible"><p><b>Steadfast:</b> ' . (int) $r[0] . 'টি পাঠানো হয়েছে।' . ( $r[1] ? ' ব্যর্থ: ' . esc_html( implode( ' • ', $r[1] ) ) : '' ) . '</p></div>';
} );

add_action( 'admin_footer', function () {
	if ( ! hitscam_sf_ready() || ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() || ! hitscam_ol_can() ) { return; }
	echo '<style>.hc-sf-st{display:inline-block;padding:1px 8px;border-radius:9px;background:#eee;font-size:11px}.hc-sf-delivered,.hc-sf-delivered_approval_pending{background:#d1f0dc}.hc-sf-cancelled,.hc-sf-cancelled_approval_pending{background:#fbd5d5}.hc-sf-hold,.hc-sf-partial_delivered{background:#fde9c4}.hc-sf-chk{text-decoration:none}</style>';
	echo '<script>(function(){var N=' . wp_json_encode( wp_create_nonce( 'hc_ol' ) ) . ';function g(){document.querySelectorAll("td.column-hc_sf").forEach(function(td){if(td._g)return;td._g=1;["click","mousedown","mouseup","pointerdown","touchstart"].forEach(function(ev){td.addEventListener(ev,function(e){e.stopPropagation()})})})}g();setInterval(g,1500);
function call(a,box,btn){var f=new FormData();f.append("action",a);f.append("_n",N);f.append("id",box.dataset.id);if(btn){btn.disabled=true;btn.textContent="…"}fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j.success){var d=j.data;box.innerHTML="<b>"+d.cn+"</b><br><span class=\"hc-sf-st hc-sf-"+d.st+"\">"+(d.lb||"—")+"</span> <a href=\"#\" class=\"hc-sf-chk\" title=\"রিফ্রেশ\">⟳</a>"}else{alert("Steadfast: "+(j.data||"ব্যর্থ"));if(btn){btn.disabled=false;btn.textContent="Send"}}}).catch(function(){alert("নেটওয়ার্ক সমস্যা");if(btn){btn.disabled=false;btn.textContent="Send"}})}
document.addEventListener("click",function(e){var b=e.target.closest(".hc-sf-send,.hc-sf-chk");if(!b)return;e.preventDefault();var box=b.closest(".hc-sf");if(!box)return;if(b.classList.contains("hc-sf-send")){if(!confirm("Steadfast-এ পাঠাবেন?"))return;call("hc_sf_send",box,b)}else{b.textContent="…";call("hc_sf_check",box,null)}})})();</script>';
}, 97 );

/* ---- অর্ডার-এডিট মেটাবক্স: COD ওভাররাইড + পাঠান ---- */
add_action( 'add_meta_boxes', function ( $pt ) {
	if ( ! hitscam_sf_ready() ) { return; }
	foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $s ) { add_meta_box( 'hc_sf', 'Steadfast', function ( $x ) {
		$o = $x instanceof WC_Order ? $x : wc_get_order( $x->ID ); if ( ! $o ) { return; }
		wp_nonce_field( 'hc_sf_save', 'hc_sf_n' );
		$cn = (string) $o->get_meta( '_hc_consignment' );
		echo '<p><label>COD অ্যামাউন্ট (ফাঁকা = অটো)<br><input type="number" step="0.01" name="hc_sf_cod" style="width:100%" value="' . esc_attr( $o->get_meta( '_hc_sf_cod' ) ) . '"></label></p>';
		if ( $cn && 'steadfast' === $o->get_meta( '_hc_courier' ) ) { echo '<p>কনসাইনমেন্ট: <b>' . esc_html( $cn ) . '</b><br>স্ট্যাটাস: ' . esc_html( hitscam_sf_label( (string) $o->get_meta( '_hc_sf_status' ) ) ) . '</p>'; }
		else { echo '<p><label><input type="checkbox" name="hc_sf_now" value="1"> সেভ করার সময় Steadfast-এ পাঠান</label></p>'; }
	}, $s, 'side', 'default' ); }
} );
add_action( 'woocommerce_process_shop_order_meta', function ( $id ) {
	if ( ! isset( $_POST['hc_sf_n'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hc_sf_n'] ), 'hc_sf_save' ) || ! hitscam_ol_can() ) { return; }
	$o = wc_get_order( $id ); if ( ! $o ) { return; }
	$v = sanitize_text_field( wp_unslash( $_POST['hc_sf_cod'] ?? '' ) ); $o->update_meta_data( '_hc_sf_cod', '' === $v ? '' : (float) $v ); $o->save_meta_data();
	if ( ! empty( $_POST['hc_sf_now'] ) ) { list( $ok, $m ) = hitscam_sf_send( $o ); if ( ! $ok && class_exists( 'WC_Admin_Notices' ) ) { WC_Admin_Notices::add_custom_notice( 'hc_sf_err', 'Steadfast: ' . esc_html( $m ) ); } }
}, 30 );

/* ---- সেটিংস পেজ ---- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'Steadfast কুরিয়ার', 'Steadfast কুরিয়ার', 'manage_woocommerce', 'hitscam-steadfast', function () {
		if ( isset( $_POST['hc_sf_save'] ) && check_admin_referer( 'hc_sf' ) ) {
			update_option( 'hitscam_sf', array( 'on' => empty( $_POST['on'] ) ? 0 : 1, 'key' => sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ), 'secret' => sanitize_text_field( wp_unslash( $_POST['secret'] ?? '' ) ), 'note' => empty( $_POST['note'] ) ? 0 : 1, 'done' => sanitize_key( $_POST['done'] ?? '' ), 'cod' => 'total' === ( $_POST['cod'] ?? '' ) ? 'total' : 'due', 'auto' => empty( $_POST['auto'] ) ? 0 : 1, 'token' => sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) ) ) );
			echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
		}
		$c = hitscam_sf_cfg();
		if ( isset( $_POST['hc_sf_bal'] ) && check_admin_referer( 'hc_sf' ) ) {
			list( $ok, $r ) = hitscam_sf_call( 'GET', 'get_balance' );
			echo $ok ? '<div class="notice notice-success"><p>বর্তমান ব্যালেন্স: <b>' . esc_html( $r['current_balance'] ?? '?' ) . ' ৳</b></p></div>' : '<div class="notice notice-error"><p>' . esc_html( $r ) . '</p></div>';
		}
		echo '<div class="wrap"><h1>Steadfast কুরিয়ার</h1><p class="description">Steadfast মার্চেন্ট প্যানেল → Settings → API Credentials থেকে Key ও Secret নিন।</p><form method="post">'; wp_nonce_field( 'hc_sf' );
		echo '<table class="form-table"><tr><th>চালু</th><td><label><input type="checkbox" name="on" value="1"' . checked( $c['on'], 1, false ) . '> অর্ডার লিস্টে Send / বাল্ক অ্যাকশন চালু</label></td></tr>';
		echo '<tr><th>API Key</th><td><input class="regular-text" name="key" value="' . esc_attr( $c['key'] ) . '" autocomplete="off"></td></tr>';
		echo '<tr><th>Secret Key</th><td><input class="regular-text" type="password" name="secret" value="' . esc_attr( $c['secret'] ) . '" autocomplete="new-password"></td></tr>';
		echo '<tr><th>COD অ্যামাউন্ট</th><td><select name="cod"><option value="due"' . selected( $c['cod'], 'due', false ) . '>অগ্রিম থাকলে শুধু বাকিটা</option><option value="total"' . selected( $c['cod'], 'total', false ) . '>সবসময় পুরো টোটাল</option></select></td></tr>';
		echo '<tr><th>কাস্টমার নোট</th><td><label><input type="checkbox" name="note" value="1"' . checked( $c['note'], 1, false ) . '> ডেলিভারি নোট হিসেবে পাঠান</label></td></tr>';
		echo '<tr><th>ডেলিভারড হলে</th><td><select name="done"><option value="">স্ট্যাটাস বদলাবেন না</option>';
		foreach ( wc_get_order_statuses() as $k => $l ) { $s = 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k; echo '<option value="' . esc_attr( $s ) . '"' . selected( $c['done'], $s, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <span class="description">⟳ চাপলে Steadfast-এ delivered দেখালে অর্ডারের স্ট্যাটাস এটাতে যাবে।</span></td></tr>';
		echo '<tr><th>অটো-আপডেট (ক্রন)</th><td><label><input type="checkbox" name="auto" value="1"' . checked( $c['auto'], 1, false ) . '> প্রতি ৩০ মিনিটে চলমান পার্সেলের স্ট্যাটাস চেক</label></td></tr>';
		echo '<tr><th>ওয়েবহুক</th><td><input class="large-text code" readonly onclick="this.select()" value="' . esc_attr( hitscam_sf_webhook_url() ) . '"><br><input class="regular-text" name="token" placeholder="Auth Token" value="' . esc_attr( $c['token'] ) . '" autocomplete="off"> <span class="description">Steadfast প্যানেলের Webhook সেটিংসে এই URL ও একই Token (Bearer) দিন — স্ট্যাটাস তাৎক্ষণিক আপডেট হবে।</span></td></tr>';
		echo '</table>';
		echo '<p><button class="button button-primary" name="hc_sf_save" value="1">সংরক্ষণ</button> <button class="button" name="hc_sf_bal" value="1">ব্যালেন্স চেক</button></p></form></div>';
	} );
}, 34 );

/* ---- পুরনো "SteadFast API" প্লাগইন থাকলে: সেটিংস + অর্ডার-ডেটা অটো-মাইগ্রেট, তারপর প্লাগইন ডিঅ্যাক্টিভেট (v3.12.2) ---- */
function hitscam_sf_legacy_plugins() {
	$o = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( preg_match( '#(^|/)(steadfast-api|send-to-steadfast)[^/]*\.php$#i', $p ) || false !== stripos( $p, 'steadfast-api/' ) || false !== stripos( $p, 'send-to-steadfast/' ) ) { $o[] = $p; } }
	return $o;
}
function hitscam_sf_migrate() {
	$res = array( 'settings' => 0, 'orders' => 0, 'left' => 0 );
	$c = (array) get_option( 'hitscam_sf', array() );
	$key = (string) get_option( 'api_settings_tab_api_key', '' ); $sec = (string) get_option( 'api_settings_tab_api_secret_key', '' );
	if ( $key && $sec && empty( $c['key'] ) ) {
		$c = array_merge( $c, array( 'on' => 'yes' === get_option( 'stdf_settings_tab_checkbox', 'yes' ) ? 1 : 0, 'key' => $key, 'secret' => $sec, 'note' => 'yes' === get_option( 'stdf_settings_tab_notes', 'yes' ) ? 1 : 0 ) );
		$wt = (string) get_option( 'stdf_webhook_token', '' ); if ( '' === $wt ) { $wt = (string) ( ( (array) get_option( 'fb_courier_settings', array() ) )['integrated_couriers']['steadfast']['webhook_secret'] ?? '' ); }
		if ( $wt && empty( $c['token'] ) ) { $c['token'] = $wt; }
		update_option( 'hitscam_sf', $c ); $res['settings'] = 1;
	}
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='steadfast_consignment_id' AND meta_value<>'' AND post_id NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_hc_sf_migrated') LIMIT 300" ); // phpcs:ignore
	foreach ( (array) $ids as $id ) {
		$o = wc_get_order( (int) $id );
		if ( $o && ! $o->get_meta( '_hc_consignment' ) ) {
			$o->update_meta_data( '_hc_courier', 'steadfast' ); $o->update_meta_data( '_hc_consignment', (string) get_post_meta( $id, 'steadfast_consignment_id', true ) );
			$st = (string) get_post_meta( $id, 'stdf_delivery_status', true ); if ( $st ) { $o->update_meta_data( '_hc_sf_status', $st ); }
			$am = get_post_meta( $id, 'steadfast_amount', true ); if ( '' !== $am && null !== $am ) { $o->update_meta_data( '_hc_sf_cod', (float) $am ); }
			$o->save(); $res['orders']++;
		}
		update_post_meta( $id, '_hc_sf_migrated', 1 );
	}
	$res['left'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key='steadfast_consignment_id' AND meta_value<>'' AND post_id NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_hc_sf_migrated')" ); // phpcs:ignore
	return $res;
}
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'activate_plugins' ) || ! function_exists( 'wc_get_order' ) ) { return; }
	$old = hitscam_sf_legacy_plugins();
	if ( ! $old && get_option( 'hitscam_sf_mig' ) ) { return; }
	if ( ! $old && ! get_option( 'api_settings_tab_api_key' ) ) { update_option( 'hitscam_sf_mig', 1 ); return; }
	$r = hitscam_sf_migrate();
	if ( $r['left'] > 0 ) { return; } // বাকি থাকলে পরের লোডে চলবে; সব শেষ হলে তবেই ডিঅ্যাক্টিভেট
	update_option( 'hitscam_sf_mig', 1 );
	if ( $old ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		deactivate_plugins( $old, true );
		set_transient( 'hc_sf_mig_note_' . get_current_user_id(), $r + array( 'plugins' => $old ), 300 );
	}
}, 5 );
add_action( 'admin_notices', function () {
	$r = get_transient( 'hc_sf_mig_note_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hc_sf_mig_note_' . get_current_user_id() );
	echo '<div class="notice notice-success is-dismissible"><p><b>Steadfast:</b> পুরনো প্লাগইন থেকে ডেটা আনা হয়েছে (সেটিংস: ' . ( $r['settings'] ? 'হ্যাঁ' : 'আগেই ছিল' ) . ', অর্ডার: ' . (int) $r['orders'] . 'টি) এবং প্লাগইনটি ডিঅ্যাক্টিভেট করা হয়েছে (মোছা হয়নি)।</p></div>';
} );
