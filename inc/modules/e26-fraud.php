<?php
/**
 * e26 — ফ্রড চেক + ঝুঁকি-ভিত্তিক অগ্রিম (v3.15.0)
 * - চেকআউটে ফোন নম্বরের Steadfast ডেলিভারি রেকর্ড (fraud_check/score) চেক → স্কোর = সফল ডেলিভারি %।
 * - স্কোর অনুযায়ী ব্যান্ড (High / Medium / Low / New) → অর্ডার লিস্টে রো-রং + ব্যাজ।
 * - ব্যান্ড অনুযায়ী অগ্রিম (নির্দিষ্ট টাকা / %) বাধ্যতামূলক; সাধারণ COD বন্ধ, "COD + অগ্রিম" বা অনলাইন পেমেন্ট।
 * অ্যাডমিন সেটিংস: HitsCam → ফ্রড চেক ও অগ্রিম।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_fraud_defaults() {
	return array(
		'on' => 0, 'hours' => 6, 'timeout' => 8, 'fail_open' => 1, 'min_total' => 0, 'report_high' => 1,
		'th_high' => 50, 'th_med' => 80, 'min_parcels' => 1, 'addr_on' => 1, 'addr_min' => 1,
		'bands' => array(
			'high'   => array( 'label' => 'High risk', 'color' => '#fde2e2', 'mode' => 'percent', 'val' => 50 ),
			'medium' => array( 'label' => 'Medium', 'color' => '#fff4d6', 'mode' => 'percent', 'val' => 20 ),
			'low'    => array( 'label' => 'Trusted', 'color' => '#e3f6e8', 'mode' => 'none', 'val' => 0 ),
			'new'    => array( 'label' => 'New customer', 'color' => '#e8eefc', 'mode' => 'none', 'val' => 0 ),
		),
		'msg' => 'এই অর্ডারে নিরাপত্তার জন্য {amount} অগ্রিম পরিশোধ করতে হবে। বাকিটা ডেলিভারির সময় দিতে পারবেন।',
	);
}
function hitscam_fraud_cfg() {
	$d = hitscam_fraud_defaults(); $c = (array) get_option( 'hitscam_fraud', array() );
	$b = $d['bands']; foreach ( $b as $k => $v ) { $b[ $k ] = array_merge( $v, (array) ( $c['bands'][ $k ] ?? array() ) ); }
	$o = array_merge( $d, $c ); $o['bands'] = $b; return $o;
}
function hitscam_fraud_ready() { $s = (array) get_option( 'hitscam_sf', array() ); return ! empty( $s['key'] ) && ! empty( $s['secret'] ); }
function hitscam_fraud_on() { return (int) hitscam_fraud_cfg()['on'] && hitscam_fraud_ready(); }

/** স্কোর-রেসপন্স → [pct|null, parcels_text, reports] */
function hitscam_fraud_parse( array $r ) {
	$pick = function ( $k ) use ( $r ) { return isset( $r[ $k ] ) && '' !== $r[ $k ] && null !== $r[ $k ] ? $r[ $k ] : null; };
	$pct  = $pick( 'success_ratio' ) ?? $pick( 'delivery_ratio' );
	$pct  = null === $pct ? null : (float) str_replace( '%', '', (string) $pct );
	$par  = (string) ( $pick( 'total_parcels' ) ?? '' );
	if ( null === $pct && isset( $r['total_delivered'], $r['total_cancelled'] ) && is_numeric( $r['total_delivered'] ) && is_numeric( $r['total_cancelled'] ) && ( $r['total_delivered'] + $r['total_cancelled'] ) > 0 ) {
		$pct = round( $r['total_delivered'] * 100 / ( $r['total_delivered'] + $r['total_cancelled'] ), 1 );
	}
	$rep = (int) ( $r['total_reports'] ?? 0 ) + (int) ( $r['doubtful_reports'] ?? 0 );
	return array( $pct, $par, $rep );
}
function hitscam_fraud_band( $pct, $par, $rep, $cfg = null ) {
	$cfg = $cfg ?: hitscam_fraud_cfg();
	$n = (int) preg_replace( '/\D/', '', (string) $par );
	if ( $cfg['report_high'] && $rep > 0 ) { return 'high'; }
	if ( null === $pct || $n < (int) $cfg['min_parcels'] ) { return 'new'; }
	if ( $pct < (float) $cfg['th_high'] ) { return 'high'; }
	if ( $pct < (float) $cfg['th_med'] ) { return 'medium'; }
	return 'low';
}
/** ফোন → ['ok','pct','parcels','reports','band','at'] (ক্যাশসহ; $force=true হলে নতুন) */
function hitscam_fraud_eval( $phone, $force = false ) {
	$phone = function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( $phone ) : preg_replace( '/\D/', '', (string) $phone );
	if ( ! $phone ) { return array( 'ok' => false, 'band' => 'unknown' ); }
	$key = 'hc_fr_' . $phone; $cfg = hitscam_fraud_cfg();
	if ( ! $force && ( $c = get_transient( $key ) ) && is_array( $c ) ) { return $c; }
	if ( ! function_exists( 'hitscam_sf_call' ) || ! hitscam_fraud_ready() ) { return array( 'ok' => false, 'band' => 'unknown' ); }
	list( $ok, $r ) = hitscam_sf_call( 'GET', 'fraud_check/score/' . $phone, null, (int) $cfg['timeout'] );
	if ( ! $ok ) { return array( 'ok' => false, 'band' => 'unknown', 'err' => (string) $r ); } // ব্যর্থ ফল ক্যাশ করি না
	list( $pct, $par, $rep ) = hitscam_fraud_parse( (array) $r );
	$out = array( 'ok' => true, 'pct' => $pct, 'parcels' => $par, 'reports' => $rep, 'band' => hitscam_fraud_band( $pct, $par, $rep, $cfg ), 'at' => time() );
	set_transient( $key, $out, max( 1, (int) $cfg['hours'] ) * HOUR_IN_SECONDS );
	return $out;
}

/* ---------------- ঠিকানা-ভিত্তিক ইতিহাস (v3.16.0): Steadfast-এ ইতিহাস না থাকলে সাইটের নিজস্ব অর্ডার/কাস্টমার থেকে ---------------- */
function hitscam_fraud_addr_norm( $s ) {
	$s = mb_strtolower( wp_strip_all_tags( (string) $s ) );
	$s = strtr( $s, array( '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ) );
	return (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '', $s );
}
function hitscam_fraud_addr_match( $a, $b ) {
	if ( '' === $a || '' === $b ) { return false; }
	if ( $a === $b ) { return true; }
	$short = mb_strlen( $a ) <= mb_strlen( $b ) ? $a : $b; $long = $short === $a ? $b : $a;
	return mb_strlen( $short ) >= 12 && false !== strpos( $long, $short );
}
function hitscam_fraud_addr_token( $a1 ) {
	$best = ''; foreach ( (array) preg_split( '/[^\p{L}\p{M}\p{N}]+/u', (string) $a1, -1, PREG_SPLIT_NO_EMPTY ) as $w ) { if ( mb_strlen( $w ) > mb_strlen( $best ) ) { $best = $w; } }
	return mb_strlen( $best ) >= 3 ? $best : trim( (string) $a1 );
}
function hitscam_fraud_order_addr( WC_Order $o ) { return array( (string) $o->get_billing_address_1(), (string) $o->get_billing_address_2() ); }
/** একই ঠিকানার অন্য অর্ডার (WC_Order[]) */
function hitscam_fraud_addr_find( $a1, $a2 = '', $exclude = 0, $limit = 60 ) {
	$key = hitscam_fraud_addr_norm( $a1 . ' ' . $a2 );
	if ( mb_strlen( $key ) < 8 ) { return array(); }
	global $wpdb; $like = '%' . $wpdb->esc_like( hitscam_fraud_addr_token( $a1 ) ) . '%';
	$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	if ( $hpos ) { $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$wpdb->prefix}wc_order_addresses WHERE address_type='billing' AND address_1 LIKE %s ORDER BY order_id DESC LIMIT 300", $like ) ); }
	else { $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_billing_address_1' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 300", $like ) ); }
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id; if ( ! $id || $id === (int) $exclude ) { continue; }
		$o = wc_get_order( $id ); if ( ! $o instanceof WC_Order || in_array( $o->get_status(), array( 'checkout-draft', 'trash', 'auto-draft' ), true ) ) { continue; }
		list( $b1, $b2 ) = hitscam_fraud_order_addr( $o );
		if ( hitscam_fraud_addr_match( $key, hitscam_fraud_addr_norm( $b1 . ' ' . $b2 ) ) ) { $out[] = $o; if ( count( $out ) >= $limit ) { break; } }
	}
	return $out;
}
function hitscam_fraud_status_kind( $st ) {
	$st = preg_replace( '/^wc-/', '', (string) $st );
	if ( 'completed' === $st || preg_match( '/deliver/i', $st ) ) { return 'ok'; }
	if ( function_exists( 'hitscam_status_negative' ) ? hitscam_status_negative( $st ) : preg_match( '/cancel|return|refund|fail/i', $st ) ) { return 'bad'; }
	return 'run';
}
/** ['ok'=>ডেলিভারড,'bad'=>বাতিল/ফেরত,'run'=>চলমান,'fin'=>ok+bad] (১০ মিনিট ক্যাশ) */
function hitscam_fraud_addr_stats( $a1, $a2 = '' ) {
	$ck = 'hc_fa_' . md5( hitscam_fraud_addr_norm( $a1 . ' ' . $a2 ) );
	if ( ( $c = get_transient( $ck ) ) && is_array( $c ) ) { return $c; }
	$st = array( 'ok' => 0, 'bad' => 0, 'run' => 0, 'fin' => 0, 'n' => 0 );
	foreach ( hitscam_fraud_addr_find( $a1, $a2 ) as $o ) { $st[ hitscam_fraud_status_kind( $o->get_status() ) ]++; $st['n']++; }
	$st['fin'] = $st['ok'] + $st['bad'];
	set_transient( $ck, $st, 10 * MINUTE_IN_SECONDS );
	return $st;
}
/** Steadfast + ঠিকানা-ফলব্যাক মিলিয়ে চূড়ান্ত মূল্যায়ন */
function hitscam_fraud_resolve( $phone, $a1 = '', $a2 = '', $force = false ) {
	$e = hitscam_fraud_eval( $phone, $force ); $cfg = hitscam_fraud_cfg();
	if ( empty( $cfg['addr_on'] ) || '' === trim( $a1 ) || ( ! empty( $e['ok'] ) && 'new' !== $e['band'] ) ) { return $e; }
	$st = hitscam_fraud_addr_stats( $a1, $a2 );
	if ( $st['fin'] < max( 1, (int) $cfg['addr_min'] ) ) { return $e; }
	$pct = round( $st['ok'] * 100 / $st['fin'], 1 );
	return array( 'ok' => true, 'pct' => $pct, 'parcels' => (string) $st['fin'], 'reports' => (int) ( $e['reports'] ?? 0 ), 'band' => hitscam_fraud_band( $pct, (string) $st['fin'], (int) ( $e['reports'] ?? 0 ), $cfg ), 'at' => time(), 'src' => 'addr' );
}
function hitscam_fraud_pack( $e ) {
	$r = array( 'pct' => $e['pct'], 'parcels' => $e['parcels'], 'reports' => $e['reports'], 'band' => $e['band'], 'at' => $e['at'] );
	if ( ! empty( $e['src'] ) ) { $r['src'] = $e['src']; }
	return $r;
}
/** ঠিকানার ইতিহাস-তালিকা HTML (অর্ডার-এডিট মেটাবক্স ও লিস্ট-পপআপ) */
function hitscam_fraud_addr_html( WC_Order $o ) {
	list( $a1, $a2 ) = hitscam_fraud_order_addr( $o );
	if ( mb_strlen( hitscam_fraud_addr_norm( $a1 . ' ' . $a2 ) ) < 8 ) { return '<p>ঠিকানা খুব ছোট/অস্পষ্ট, তাই মেলানো যায়নি।</p>'; }
	$list = hitscam_fraud_addr_find( $a1, $a2, $o->get_id() );
	$norm = function ( $p ) { return function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( $p ) : preg_replace( '/\D/', '', (string) $p ); };
	$me = $norm( $o->get_billing_phone() );
	$users = array(); $tok = hitscam_fraud_addr_token( $a1 ); $key = hitscam_fraud_addr_norm( $a1 . ' ' . $a2 );
	foreach ( get_users( array( 'meta_key' => 'billing_address_1', 'meta_value' => $tok, 'meta_compare' => 'LIKE', 'number' => 20 ) ) as $u ) {
		if ( hitscam_fraud_addr_match( $key, hitscam_fraud_addr_norm( get_user_meta( $u->ID, 'billing_address_1', true ) . ' ' . get_user_meta( $u->ID, 'billing_address_2', true ) ) ) ) { $users[] = $u; }
	}
	if ( ! $list && ! $users ) { return '<p>এই ঠিকানায় আগে কোনো অর্ডার বা রেজিস্টার্ড কাস্টমার পাওয়া যায়নি — সত্যিই নতুন।</p>'; }
	$k = array( 'ok' => 0, 'bad' => 0, 'run' => 0 ); $ph = array();
	foreach ( $list as $x ) { $k[ hitscam_fraud_status_kind( $x->get_status() ) ]++; $p = $norm( $x->get_billing_phone() ); if ( $p ) { $ph[ $p ] = 1; } }
	$h = '<p style="margin:0 0 8px"><b>এই ঠিকানায় ' . count( $list ) . 'টি আগের অর্ডার</b> — ✔ ডেলিভারড ' . $k['ok'] . ' · ✖ বাতিল/ফেরত ' . $k['bad'] . ' · ⏳ চলমান ' . $k['run'] . ' · ফোন নম্বর ' . count( $ph ) . 'টি' . ( count( $ph ) > 1 || ( $ph && $me && ! isset( $ph[ $me ] ) ) ? ' <span style="color:#b32d2e">⚠ ভিন্ন নম্বর আছে</span>' : '' ) . '</p>';
	if ( $list ) {
		$h .= '<table class="widefat striped" style="font-size:12px"><thead><tr><th>অর্ডার</th><th>তারিখ</th><th>নাম / ফোন</th><th>স্ট্যাটাস</th><th>টোটাল</th></tr></thead><tbody>';
		foreach ( $list as $x ) {
			$p = $norm( $x->get_billing_phone() );
			$h .= '<tr><td><a href="' . esc_url( $x->get_edit_order_url() ) . '" target="_blank">#' . esc_html( $x->get_order_number() ) . '</a></td><td>' . esc_html( $x->get_date_created() ? $x->get_date_created()->date_i18n( 'd M y' ) : '' ) . '</td><td>' . esc_html( trim( $x->get_billing_first_name() . ' ' . $x->get_billing_last_name() ) ) . '<br>' . esc_html( $x->get_billing_phone() ) . ( $p && $me && $p !== $me ? ' <span style="color:#b32d2e" title="বর্তমান অর্ডারের থেকে ভিন্ন নম্বর">⚠</span>' : '' ) . '</td><td>' . esc_html( wc_get_order_status_name( $x->get_status() ) ) . '</td><td>' . wp_kses_post( $x->get_formatted_order_total() ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
	}
	if ( $users ) {
		$h .= '<p style="margin:10px 0 4px"><b>রেজিস্টার্ড কাস্টমার (একই ঠিকানা)</b></p><ul style="margin:0 0 0 16px;list-style:disc">';
		foreach ( $users as $u ) { $h .= '<li><a target="_blank" href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->display_name ) . '</a> · ' . esc_html( (string) get_user_meta( $u->ID, 'billing_phone', true ) ) . ' · ' . esc_html( $u->user_email ) . ' · অর্ডার ' . (int) wc_get_customer_order_count( $u->ID ) . '</li>'; }
		$h .= '</ul>';
	}
	return $h;
}
add_action( 'wp_ajax_hc_fraud_addr', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o ) { wp_send_json_error( 'অর্ডার নেই' ); }
	wp_send_json_success( array( 'html' => hitscam_fraud_addr_html( $o ), 'title' => '#' . $o->get_order_number() . ' — ঠিকানা মিল / কাস্টমার ইতিহাস' ) );
} );
add_action( 'add_meta_boxes', function () {
	$c = hitscam_fraud_cfg(); if ( empty( $c['on'] ) || empty( $c['addr_on'] ) ) { return; }
	foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $s ) { add_meta_box( 'hc_fr_addr', 'ঠিকানা মিল / কাস্টমার ইতিহাস', function ( $x ) {
		$o = $x instanceof WC_Order ? $x : wc_get_order( $x->ID ); if ( $o ) { echo hitscam_fraud_addr_html( $o ); } // phpcs:ignore
	}, $s, 'normal', 'default' ); }
} );

/* ---------------- চেকআউট ---------------- */
function hitscam_fraud_req_phone() {
	$p = '';
	if ( ! empty( $_POST['billing_phone'] ) ) { $p = wp_unslash( $_POST['billing_phone'] ); } // phpcs:ignore
	elseif ( ! empty( $_POST['post_data'] ) ) { parse_str( wp_unslash( $_POST['post_data'] ), $d ); $p = $d['billing_phone'] ?? ''; } // phpcs:ignore
	elseif ( is_user_logged_in() ) { $p = (string) get_user_meta( get_current_user_id(), 'billing_phone', true ); }
	return function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( $p ) : preg_replace( '/\D/', '', $p );
}
function hitscam_fraud_req_addr() {
	$d = array();
	if ( ! empty( $_POST['post_data'] ) ) { parse_str( wp_unslash( $_POST['post_data'] ), $d ); } // phpcs:ignore
	$g = function ( $k ) use ( $d ) { return isset( $_POST[ $k ] ) ? (string) wp_unslash( $_POST[ $k ] ) : (string) ( $d[ $k ] ?? '' ); }; // phpcs:ignore
	$a1 = $g( 'billing_address_1' ); $a2 = $g( 'billing_address_2' );
	if ( '' === $a1 && is_user_logged_in() ) { $a1 = (string) get_user_meta( get_current_user_id(), 'billing_address_1', true ); $a2 = (string) get_user_meta( get_current_user_id(), 'billing_address_2', true ); }
	return array( sanitize_text_field( $a1 ), sanitize_text_field( $a2 ) );
}
/** বর্তমান রিকোয়েস্টের জন্য ঝুঁকি-তথ্য ও অগ্রিম শর্ত: [band, mode, val] বা null */
function hitscam_fraud_current( $total = null ) {
	static $memo = array();
	if ( ! hitscam_fraud_on() || ( function_exists( 'is_checkout' ) && ! is_checkout() && ! wp_doing_ajax() ) ) { return null; }
	$ph = hitscam_fraud_req_phone(); if ( ! $ph ) { return null; }
	if ( null === $total ) { $total = function_exists( 'WC' ) && WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0; }
	$cfg = hitscam_fraud_cfg();
	if ( $total < (float) $cfg['min_total'] ) { return null; }
	list( $a1, $a2 ) = hitscam_fraud_req_addr(); $mk = $ph . '|' . hitscam_fraud_addr_norm( $a1 . $a2 );
	if ( ! isset( $memo[ $mk ] ) ) { $memo[ $mk ] = hitscam_fraud_resolve( $ph, $a1, $a2 ); }
	$e = $memo[ $mk ];
	$band = $e['ok'] ? $e['band'] : ( $cfg['fail_open'] ? '' : 'high' );
	if ( ! $band || empty( $cfg['bands'][ $band ] ) ) { return null; }
	$b = $cfg['bands'][ $band ]; if ( 'none' === $b['mode'] || (float) $b['val'] <= 0 ) { return array( 'band' => $band, 'adv' => 0 ); }
	$adv = 'percent' === $b['mode'] ? round( $total * (float) $b['val'] / 100 ) : (float) $b['val'];
	return array( 'band' => $band, 'adv' => min( $adv, $total ) );
}
// COD+অগ্রিম গেটওয়ের পরিমাণ ওভাররাইড
add_filter( 'hitscam_codadv_amount', function ( $a, $total ) {
	$c = hitscam_fraud_current( (float) $total );
	return $c && $c['adv'] > 0 ? max( (float) $a, (float) $c['adv'] ) : $a;
}, 10, 2 );
// অগ্রিম বাধ্যতামূলক হলে সাধারণ COD বন্ধ
add_filter( 'woocommerce_available_payment_gateways', function ( $g ) {
	if ( is_admin() || ! function_exists( 'WC' ) || ! WC()->cart ) { return $g; }
	$c = hitscam_fraud_current();
	if ( $c && $c['adv'] > 0 ) { unset( $g['cod'] ); }
	return $g;
}, 30 );
add_action( 'woocommerce_review_order_before_payment', function () {
	$c = hitscam_fraud_current(); if ( ! $c || $c['adv'] <= 0 ) { return; }
	$m = str_replace( '{amount}', '<b>' . wp_strip_all_tags( wc_price( $c['adv'] ) ) . '</b>', esc_html( hitscam_fraud_cfg()['msg'] ) );
	echo '<div class="alert alert-warning small hc-fraud-adv">' . wp_kses_post( str_replace( '&lt;b&gt;', '<b>', str_replace( '&lt;/b&gt;', '</b>', $m ) ) ) . '</div>';
} );
add_action( 'woocommerce_checkout_process', function () {
	$c = hitscam_fraud_current(); if ( ! $c || $c['adv'] <= 0 ) { return; }
	$m = sanitize_text_field( wp_unslash( $_POST['payment_method'] ?? '' ) ); // phpcs:ignore
	if ( 'cod' === $m ) { wc_add_notice( str_replace( '{amount}', wp_strip_all_tags( wc_price( $c['adv'] ) ), hitscam_fraud_cfg()['msg'] ) . ' "COD + অগ্রিম" বা অনলাইন পেমেন্ট বেছে নিন।', 'error' ); }
}, 20 );
// অর্ডারে ঝুঁকি-তথ্য সেভ
add_action( 'woocommerce_checkout_create_order', function ( $o ) {
	if ( ! hitscam_fraud_on() ) { return; }
	$ph = function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( $o->get_billing_phone() ) : ''; if ( ! $ph ) { return; }
	list( $a1, $a2 ) = hitscam_fraud_order_addr( $o ); $e = hitscam_fraud_resolve( $ph, $a1, $a2 ); if ( ! $e['ok'] ) { return; }
	$o->update_meta_data( '_hc_fraud', hitscam_fraud_pack( $e ) );
}, 20 );
// চেকআউটে ফোন বদলালে রিভিউ রিফ্রেশ (অগ্রিম/গেটওয়ে বদলায়)
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! hitscam_fraud_on() ) { return; }
	echo '<script>document.addEventListener("change",function(e){if(e.target&&(e.target.id==="billing_phone"||e.target.id==="billing_address_1"||e.target.id==="billing_address_2")&&window.jQuery){jQuery(document.body).trigger("update_checkout")}});</script>';
} );

/* ---------------- অর্ডার লিস্ট: মোবাইল কলাম, ব্যাজ, রো-রং ---------------- */
function hitscam_fraud_order_data( WC_Order $o ) {
	$f = $o->get_meta( '_hc_fraud' );
	if ( is_array( $f ) && isset( $f['band'] ) ) { return $f; }
	$l = get_post_meta( $o->get_id(), 'stdf_score_data', true ); // পুরনো Steadfast প্লাগইনের ডেটা
	if ( is_array( $l ) ) { list( $pct, $par, $rep ) = hitscam_fraud_parse( $l ); return array( 'pct' => $pct, 'parcels' => $par, 'reports' => $rep, 'band' => hitscam_fraud_band( $pct, $par, $rep ), 'at' => 0, 'legacy' => 1 ); }
	return null;
}
function hitscam_fraud_cols( $c ) {
	$lb = hitscam_fraud_on() ? 'মোবাইল / ঝুঁকি' : 'মোবাইল';
	$o = array(); foreach ( $c as $k => $v ) { $o[ $k ] = $v; if ( 'order_number' === $k ) { $o['hc_phone'] = $lb; } }
	return isset( $o['hc_phone'] ) ? $o : $o + array( 'hc_phone' => $lb );
}
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'hitscam_fraud_cols', 40 );
add_filter( 'manage_edit-shop_order_columns', 'hitscam_fraud_cols', 40 );
function hitscam_fraud_badge( WC_Order $o ) {
	$f = hitscam_fraud_order_data( $o ); $cfg = hitscam_fraud_cfg();
	if ( ! $f ) { return '<a href="#" class="hc-fr-chk" title="ফ্রড চেক করুন">🔍 চেক</a> <a href="#" class="hc-fr-addr" title="একই ঠিকানার আগের অর্ডার">📍 ঠিকানা</a>'; }
	$b = $cfg['bands'][ $f['band'] ] ?? array( 'label' => $f['band'], 'color' => '#eee' );
	$src = ( ! empty( $f['src'] ) && 'addr' === $f['src'] ) ? ' 📍' : '';
	$txt = null === $f['pct'] ? 'নতুন' : round( $f['pct'] ) . '%' . ( $f['parcels'] ? ' · ' . esc_html( $f['parcels'] ) : '' );
	return '<span class="hc-fr-b" style="background:' . esc_attr( $b['color'] ) . '"' . ( $src ? ' title="Steadfast-এ ইতিহাস নেই; এই ঠিকানার আগের অর্ডার থেকে হিসাব"' : '' ) . '>' . esc_html( $b['label'] ) . ' — ' . esc_html( $txt ) . $src . ( ! empty( $f['reports'] ) ? ' ⚠' . (int) $f['reports'] : '' ) . '</span> <a href="#" class="hc-fr-chk" title="আবার চেক">⟳</a>' . ( 'new' === $f['band'] ? ' <a href="#" class="hc-fr-addr" title="একই ঠিকানার আগের অর্ডার">📍 ঠিকানা</a>' : '' );
}
function hitscam_fraud_render( $col, $o ) {
	if ( 'hc_phone' !== $col ) { return; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_object( $o ) ? $o->ID : (int) $o ); }
	if ( ! $o ) { return; }
	$ph = $o->get_billing_phone() ?: ( method_exists( $o, 'get_shipping_phone' ) ? $o->get_shipping_phone() : '' );
	$n = preg_replace( '/\D/', '', (string) $ph ); $wa = $n ? 'https://wa.me/' . ( 0 === strpos( $n, '0' ) ? '88' . $n : $n ) : '';
	echo '<div class="hc-fr" data-id="' . (int) $o->get_id() . '">';
	$ic = function_exists( 'hitscam_contact_icons' ) ? hitscam_contact_icons( $ph ) : ( $wa ? ' <a target="_blank" rel="noopener" href="' . esc_url( $wa ) . '" title="WhatsApp">💬</a>' : '' );
	echo $ph ? '<a href="tel:' . esc_attr( $ph ) . '"><b>' . esc_html( $ph ) . '</b></a><br>' . $ic : '—'; // phpcs:ignore
	if ( hitscam_fraud_on() ) { echo '<br><span class="hc-fr-badge">' . wp_kses_post( hitscam_fraud_badge( $o ) ) . '</span>'; }
	echo '</div>';
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hitscam_fraud_render', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hitscam_fraud_render', 10, 2 );

function hitscam_fraud_row_class( $classes, $o ) {
	if ( ! hitscam_fraud_on() ) { return $classes; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_numeric( $o ) ? $o : 0 ); }
	if ( $o && ( $f = hitscam_fraud_order_data( $o ) ) ) { $classes[] = 'hc-risk-' . sanitize_html_class( $f['band'] ); }
	return $classes;
}
add_filter( 'woocommerce_shop_order_list_table_order_css_classes', 'hitscam_fraud_row_class', 10, 2 );
add_filter( 'post_class', function ( $c, $cl, $id ) { return is_admin() && 'shop_order' === get_post_type( $id ) ? hitscam_fraud_row_class( $c, (int) $id ) : $c; }, 10, 3 );

add_action( 'admin_head', function () {
	if ( ! hitscam_fraud_on() || ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() ) { return; }
	$css = '.hc-fr-b{display:inline-block;padding:1px 8px;border-radius:9px;font-size:11px;font-weight:600;color:#222}.hc-fr-chk{text-decoration:none}';
	foreach ( hitscam_fraud_cfg()['bands'] as $k => $b ) { $css .= 'tr.hc-risk-' . $k . ',tr.hc-risk-' . $k . ' td,tr.hc-risk-' . $k . ' th{background-color:' . esc_attr( $b['color'] ) . ' !important}'; }
	echo '<style>' . $css . '</style>'; // phpcs:ignore
} );

add_action( 'wp_ajax_hc_fraud_chk', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o ) { wp_send_json_error( 'অর্ডার নেই' ); }
	list( $a1, $a2 ) = hitscam_fraud_order_addr( $o ); $e = hitscam_fraud_resolve( $o->get_billing_phone(), $a1, $a2, true );
	if ( ! $e['ok'] ) { wp_send_json_error( $e['err'] ?? 'ফোন সঠিক নয়' ); }
	$o->update_meta_data( '_hc_fraud', hitscam_fraud_pack( $e ) ); $o->save_meta_data();
	wp_send_json_success( array( 'html' => hitscam_fraud_badge( $o ), 'band' => $e['band'] ) );
} );
add_action( 'admin_footer', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() || ! hitscam_ol_can() ) { return; }
	echo '<script>(function(){var N=' . wp_json_encode( wp_create_nonce( 'hc_ol' ) ) . ';function g(){document.querySelectorAll("td.column-hc_phone").forEach(function(td){if(td._g)return;td._g=1;["click","mousedown","mouseup","pointerdown","touchstart"].forEach(function(ev){td.addEventListener(ev,function(e){e.stopPropagation()})})})}g();setInterval(g,1500);
document.addEventListener("click",function(e){var a=e.target.closest(".hc-fr-chk");if(!a)return;e.preventDefault();var box=a.closest(".hc-fr");a.textContent="…";var f=new FormData();f.append("action","hc_fraud_chk");f.append("_n",N);f.append("id",box.dataset.id);fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j.success){box.querySelector(".hc-fr-badge").innerHTML=j.data.html;var tr=box.closest("tr");if(tr){tr.className=tr.className.replace(/hc-risk-\\S+/g,"")+" hc-risk-"+j.data.band}}else{a.textContent="⟳";alert("ফ্রড চেক: "+(j.data||"ব্যর্থ"))}})});})();
(function(){var N=' . wp_json_encode( wp_create_nonce( 'hc_ol' ) ) . ';document.addEventListener("click",function(e){var a=e.target.closest(".hc-fr-addr");if(!a)return;e.preventDefault();e.stopPropagation();var box=a.closest(".hc-fr");var m=document.createElement("div");m.style.cssText="position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:100000;display:flex;align-items:center;justify-content:center";m.innerHTML="<div style=\"background:#fff;max-width:760px;width:94%;max-height:85vh;overflow:auto;padding:16px 18px;border-radius:6px\"><div style=\"display:flex;justify-content:space-between;margin-bottom:8px\"><b class=t>লোড হচ্ছে…</b><a href=# class=x style=\"text-decoration:none;font-size:18px\">✕</a></div><div class=b></div></div>";document.body.appendChild(m);m.addEventListener("click",function(ev){if(ev.target===m||ev.target.closest(".x")){ev.preventDefault();m.remove()}});var f=new FormData();f.append("action","hc_fraud_addr");f.append("_n",N);f.append("id",box.dataset.id);fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){m.querySelector(".t").textContent=j.success?j.data.title:"ত্রুটি";m.querySelector(".b").innerHTML=j.success?j.data.html:(j.data||"ব্যর্থ")})},true)})();</script>';
}, 96 );

/* ---------------- অ্যাডমিন সেটিংস ---------------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'ফ্রড চেক ও অগ্রিম', 'ফ্রড চেক ও অগ্রিম', 'manage_woocommerce', 'hitscam-fraud', function () {
		if ( isset( $_POST['hc_fr_save'] ) && check_admin_referer( 'hc_fr' ) ) {
			$d = hitscam_fraud_defaults(); $in = wp_unslash( $_POST );
			$s = array(
				'on' => empty( $in['on'] ) ? 0 : 1, 'fail_open' => empty( $in['fail_open'] ) ? 0 : 1, 'report_high' => empty( $in['report_high'] ) ? 0 : 1,
				'hours' => max( 1, min( 72, (int) ( $in['hours'] ?? 6 ) ) ), 'timeout' => max( 3, min( 20, (int) ( $in['timeout'] ?? 8 ) ) ),
				'th_high' => max( 0, min( 100, (float) ( $in['th_high'] ?? 50 ) ) ), 'th_med' => max( 0, min( 100, (float) ( $in['th_med'] ?? 80 ) ) ),
				'min_parcels' => max( 0, (int) ( $in['min_parcels'] ?? 1 ) ), 'addr_on' => empty( $in['addr_on'] ) ? 0 : 1, 'addr_min' => max( 1, (int) ( $in['addr_min'] ?? 1 ) ), 'min_total' => max( 0, (float) ( $in['min_total'] ?? 0 ) ),
				'msg' => sanitize_text_field( $in['msg'] ?? $d['msg'] ), 'bands' => array(),
			);
			foreach ( array_keys( $d['bands'] ) as $k ) {
				$b = (array) ( $in['bands'][ $k ] ?? array() );
				$s['bands'][ $k ] = array( 'label' => sanitize_text_field( $b['label'] ?? $d['bands'][ $k ]['label'] ), 'color' => preg_match( '/^#[0-9a-f]{3,6}$/i', $b['color'] ?? '' ) ? $b['color'] : $d['bands'][ $k ]['color'],
					'mode' => in_array( $b['mode'] ?? '', array( 'none', 'fixed', 'percent' ), true ) ? $b['mode'] : 'none', 'val' => max( 0, (float) ( $b['val'] ?? 0 ) ) );
			}
			update_option( 'hitscam_fraud', $s ); echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
		}
		$c = hitscam_fraud_cfg();
		echo '<div class="wrap"><h1>ফ্রড চেক ও অগ্রিম</h1>';
		if ( ! hitscam_fraud_ready() ) { echo '<div class="notice notice-warning"><p>আগে <a href="' . esc_url( admin_url( 'admin.php?page=hitscam-steadfast' ) ) . '">Steadfast কুরিয়ার</a> পেজে API Key ও Secret দিন (ফ্রড চেক ঐ অ্যাকাউন্ট দিয়েই চলে)।</p></div>'; }
		echo '<p class="description">চেকআউটে ফোন নম্বরের Steadfast ডেলিভারি রেকর্ড দেখে স্কোর (সফল ডেলিভারি %) বের হয়। স্কোর অনুযায়ী ব্যান্ড, অর্ডার লিস্টের রো-রং ও অগ্রিমের শর্ত ঠিক হয়।</p><form method="post">'; wp_nonce_field( 'hc_fr' );
		echo '<table class="form-table"><tr><th>চালু</th><td><label><input type="checkbox" name="on" value="1"' . checked( $c['on'], 1, false ) . '> চেকআউটে ফ্রড চেক ও অগ্রিম নিয়ম চালু</label></td></tr>';
		echo '<tr><th>ব্যান্ডের সীমা</th><td>সফল ডেলিভারি <b>' . '</b> <input type="number" name="th_high" min="0" max="100" value="' . esc_attr( $c['th_high'] ) . '" style="width:70px">% এর নিচে = <b>High risk</b>; <input type="number" name="th_med" min="0" max="100" value="' . esc_attr( $c['th_med'] ) . '" style="width:70px">% এর নিচে = <b>Medium</b>; তার উপরে = <b>Trusted</b>।<br>কমপক্ষে <input type="number" name="min_parcels" min="0" value="' . esc_attr( $c['min_parcels'] ) . '" style="width:60px">টি পার্সেলের ইতিহাস না থাকলে = <b>New customer</b>। <label><input type="checkbox" name="report_high" value="1"' . checked( $c['report_high'], 1, false ) . '> ফ্রড/সন্দেহজনক রিপোর্ট থাকলে সরাসরি High risk</label></td></tr></table>';
		echo '<table class="form-table"><tr><th>ঠিকানা মিলিয়ে ইতিহাস</th><td><label><input type="checkbox" name="addr_on" value="1"' . checked( $c['addr_on'], 1, false ) . '> Steadfast-এ ইতিহাস না থাকলে (New customer) সাইটের আগের অর্ডার/কাস্টমার থেকে একই ঠিকানা খুঁজে ব্যান্ড ঠিক করুন</label><br>কমপক্ষে <input type="number" name="addr_min" min="1" value="' . esc_attr( $c['addr_min'] ) . '" style="width:60px">টি সম্পন্ন (ডেলিভারড/বাতিল/ফেরত) অর্ডার মিললে তার ডেলিভারি-হার দিয়ে স্কোর ধরা হবে। অর্ডার লিস্টে 📍 বাটনে ও অর্ডার-এডিট পেজে ঐ ঠিকানার সব অর্ডার/কাস্টমার তালিকা দেখা যায়।</td></tr></table>';
		echo '<h2>ব্যান্ড অনুযায়ী রং ও অগ্রিম</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>ব্যান্ড</th><th>নাম</th><th>রো-রং</th><th>অগ্রিমের ধরন</th><th>মান</th></tr></thead><tbody>';
		foreach ( $c['bands'] as $k => $b ) {
			echo '<tr><td><b>' . esc_html( ucfirst( $k ) ) . '</b></td><td><input name="bands[' . $k . '][label]" value="' . esc_attr( $b['label'] ) . '"></td><td><input type="color" name="bands[' . $k . '][color]" value="' . esc_attr( $b['color'] ) . '"></td><td><select name="bands[' . $k . '][mode]">';
			foreach ( array( 'none' => 'অগ্রিম লাগবে না', 'fixed' => 'নির্দিষ্ট টাকা', 'percent' => 'মোটের শতকরা %' ) as $mk => $ml ) { echo '<option value="' . $mk . '"' . selected( $b['mode'], $mk, false ) . '>' . esc_html( $ml ) . '</option>'; }
			echo '</select></td><td><input type="number" step="0.01" min="0" name="bands[' . $k . '][val]" value="' . esc_attr( $b['val'] ) . '" style="width:90px"></td></tr>';
		}
		echo '</tbody></table><table class="form-table"><tr><th>ন্যূনতম অর্ডার</th><td><input type="number" name="min_total" min="0" value="' . esc_attr( $c['min_total'] ) . '"> ৳ — এর কম টোটালে অগ্রিম চাইবে না (০ = সবসময়)</td></tr>';
		echo '<tr><th>গ্রাহককে বার্তা</th><td><input class="large-text" name="msg" value="' . esc_attr( $c['msg'] ) . '"><br><span class="description"><code>{amount}</code> = অগ্রিমের পরিমাণ। স্কোর গ্রাহককে দেখানো হয় না।</span></td></tr>';
		echo '<tr><th>API ব্যর্থ হলে</th><td><label><input type="checkbox" name="fail_open" value="1"' . checked( $c['fail_open'], 1, false ) . '> চেক করা না গেলে অর্ডার চলতে দিন (বন্ধ থাকলে High risk ধরা হবে)</label></td></tr>';
		echo '<tr><th>ক্যাশ / টাইমআউট</th><td><input type="number" name="hours" min="1" max="72" value="' . esc_attr( $c['hours'] ) . '" style="width:70px"> ঘণ্টা (একই নম্বর বারবার চেক করে না) · <input type="number" name="timeout" min="3" max="20" value="' . esc_attr( $c['timeout'] ) . '" style="width:70px"> সেকেন্ড টাইমআউট</td></tr></table>';
		echo '<p class="description">অগ্রিম লাগলে সাধারণ COD বন্ধ হয়ে "COD + অগ্রিম" বা অনলাইন পেমেন্ট দেখায়। তাই WooCommerce → সেটিংস → পেমেন্টে <b>HitsCam — COD + অগ্রিম</b> চালু রাখুন; অগ্রিম যা বেশি (ব্যান্ড বনাম গেটওয়ের নিজস্ব সেটিং) সেটাই নেওয়া হবে।</p>';
		echo '<p><button class="button button-primary" name="hc_fr_save" value="1">সংরক্ষণ</button></p></form></div>';
	} );
}, 35 );
