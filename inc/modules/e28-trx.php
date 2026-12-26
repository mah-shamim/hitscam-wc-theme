<?php
/**
 * e28 — বিকাশ/নগদ TrxID যাচাই (v3.17.0)
 * উৎস (ক্রমানুসারে):
 *  ১) SMS ইনবক্স — মার্চেন্টের ফোনে SMS-ফরওয়ার্ডার অ্যাপ বিকাশ/নগদের "received" SMS এই সাইটের ওয়েবহুকে পাঠায় (পার্সোনাল নাম্বারের জন্য একমাত্র নির্ভরযোগ্য উপায়)
 *  ২) bKash মার্চেন্ট API — searchTransaction (শুধু মার্চেন্ট অ্যাকাউন্টে আসা পেমেন্ট)
 * + একই TrxID অন্য অর্ডারে ব্যবহার হয়েছে কিনা (ডুপ্লিকেট) সবসময় যাচাই হয়।
 * অ্যাডমিন: HitsCam → TrxID যাচাই (আলাদা চেক-ফর্ম, সেটিংস, SMS ইনবক্স)। REST: /wp-json/hitscam/v1/trx/check
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_trx_cfg() {
	return array_merge( array( 'token' => '', 'bk_mode' => 'live', 'bk_key' => '', 'bk_secret' => '', 'bk_user' => '', 'bk_pass' => '', 'auto' => 1, 'auto_status' => 0, 'block_dup' => 1, 'tol' => 0, 'row' => 1, 'accept_status' => 'processing', 'reject_status' => 'none' ), (array) get_option( 'hitscam_trx', array() ) );
}
function hitscam_trx_states() {
	return array(
		'pending'  => array( 'TrxID আছে — যাচাই হয়নি', '#fff7d6' ),
		'verified' => array( 'যাচাইড — গ্রহণ বাকি', '#dff3ff' ),
		'problem'  => array( 'সমস্যা (টাকা কম / পাওয়া যায়নি / ডুপ্লিকেট)', '#fde2e2' ),
		'accepted' => array( 'গৃহীত (ম্যানুয়াল/অটো)', '#d9f5df' ),
		'api'      => array( 'গৃহীত (HitsCam API)', '#e6dcff' ),
		'rejected' => array( 'বাতিল', '#e5e7eb' ),
	);
}
function hitscam_trx_colors() {
	$sv = (array) ( hitscam_trx_cfg()['colors'] ?? array() ); $o = array();
	foreach ( hitscam_trx_states() as $k => $v ) { $o[ $k ] = array_key_exists( $k, $sv ) ? (string) $sv[ $k ] : $v[1]; }
	return $o;
}
function hitscam_trx_token() {
	$c = hitscam_trx_cfg(); if ( $c['token'] ) { return $c['token']; }
	$c['token'] = wp_generate_password( 32, false ); update_option( 'hitscam_trx', $c ); return $c['token'];
}
function hitscam_trx_table() { global $wpdb; return $wpdb->prefix . 'hc_trx_sms'; }
add_action( 'admin_init', function () {
	if ( get_option( 'hitscam_trx_db' ) === '1' ) { return; }
	global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . hitscam_trx_table() . ' (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, trx varchar(24) NOT NULL, method varchar(10) NOT NULL, amount decimal(12,2) NOT NULL, sender varchar(20) NOT NULL, msg text, at datetime NOT NULL, PRIMARY KEY  (id), KEY trx (trx)) ' . $wpdb->get_charset_collate() . ';' );
	update_option( 'hitscam_trx_db', '1' );
} );

function hitscam_trx_norm( $t ) { return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $t ) ); }
function hitscam_trx_method( $label ) {
	$l = mb_strtolower( (string) $label );
	if ( false !== strpos( $l, 'বিকাশ' ) || false !== strpos( $l, 'bkash' ) ) { return 'bkash'; }
	if ( false !== strpos( $l, 'নগদ' ) || false !== strpos( $l, 'nagad' ) ) { return 'nagad'; }
	return '';
}

/** SMS টেক্সট → [method,trx,amount,from] বা null (শুধু "টাকা পেয়েছি" ধরনের মেসেজ) */
function hitscam_trx_parse_sms( $text, $sender = '' ) {
	$t = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
	if ( '' === $t ) { return null; }
	if ( preg_match( '/you have sent|sent money|cash\s*out|bill pa|recharge|payment to|you have paid|পাঠিয়েছেন|ক্যাশ আউট/i', $t ) ) { return null; }
	if ( ! preg_match( '/received|cash\s*in|add money|পেয়েছেন|জমা/i', $t ) ) { return null; }
	if ( ! preg_match( '/(?:Trx\s*ID|Txn\s*ID|Transaction\s*ID|TransactionId)\s*[:#]?\s*([A-Z0-9]{6,20})/i', $t, $m ) ) { return null; }
	$trx = hitscam_trx_norm( $m[1] );
	$amt = 0.0; if ( preg_match( '/(?:Tk|BDT|৳)\.?\s*:?\s*([\d,]+(?:\.\d+)?)/iu', $t, $a ) ) { $amt = (float) str_replace( ',', '', $a[1] ); }
	elseif ( preg_match( '/Amount\s*:?\s*([\d,]+(?:\.\d+)?)/i', $t, $a ) ) { $amt = (float) str_replace( ',', '', $a[1] ); }
	$from = ''; if ( preg_match( '/(?:from|sender)\s*:?\s*(01\d{9})/i', $t, $f ) ) { $from = $f[1]; }
	$method = ( preg_match( '/nagad/i', $t . ' ' . $sender ) || preg_match( '/TxnID|Txn\s*ID/i', $t ) ) ? 'nagad' : 'bkash';
	return array( 'method' => $method, 'trx' => $trx, 'amount' => $amt, 'from' => $from );
}
/** ইনবক্সে রেখে অপেক্ষমাণ অর্ডারের সাথে মিলিয়ে দেয় (REST SMS ওয়েবহুক ও HitsCam API ব্যবহার করে) → নতুন id | false */
function hitscam_trx_ingest( $p, $raw = '' ) {
	$id = hitscam_trx_store( $p, $raw );
	if ( $id && function_exists( 'wc_get_orders' ) ) {
		foreach ( wc_get_orders( array( 'limit' => 5, 'status' => array( 'on-hold', 'pending', 'processing' ), 'meta_query' => array( array( 'key' => '_hc_trxid', 'value' => $p['trx'] ) ) ) ) as $o ) { hitscam_trx_apply( $o, 5 ); } // phpcs:ignore
	}
	return $id;
}
function hitscam_trx_store( $p, $raw = '' ) {
	global $wpdb; $t = hitscam_trx_table();
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE trx=%s LIMIT 1", $p['trx'] ) ) ) { return false; }
	$wpdb->insert( $t, array( 'trx' => $p['trx'], 'method' => $p['method'], 'amount' => $p['amount'], 'sender' => $p['from'], 'msg' => mb_substr( (string) $raw, 0, 500 ), 'at' => current_time( 'mysql' ) ) );
	return (int) $wpdb->insert_id;
}

/* ---------------- bKash মার্চেন্ট API ---------------- */
function hitscam_trx_bk_ready() { $c = hitscam_trx_cfg(); return $c['bk_key'] && $c['bk_secret'] && $c['bk_user'] && $c['bk_pass']; }
function hitscam_trx_bk_base() { return 'sandbox' === hitscam_trx_cfg()['bk_mode'] ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta' : 'https://tokenized.pay.bka.sh/v1.2.0-beta'; }
function hitscam_trx_bk_token( $force = false, $timeout = 15 ) {
	$c = hitscam_trx_cfg(); if ( ! hitscam_trx_bk_ready() ) { return array( false, 'bKash মার্চেন্ট API সেট করা নেই' ); }
	$k = 'hc_bk_tok_' . md5( $c['bk_key'] . $c['bk_mode'] );
	if ( ! $force && ( $t = get_transient( $k ) ) ) { return array( true, $t ); }
	$r = wp_remote_post( hitscam_trx_bk_base() . '/tokenized/checkout/token/grant', array( 'timeout' => $timeout, 'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'username' => $c['bk_user'], 'password' => $c['bk_pass'] ), 'body' => wp_json_encode( array( 'app_key' => $c['bk_key'], 'app_secret' => $c['bk_secret'] ) ) ) );
	if ( is_wp_error( $r ) ) { return array( false, $r->get_error_message() ); }
	$d = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( ! empty( $d['id_token'] ) ) { set_transient( $k, $d['id_token'], max( 300, min( 3300, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) ) ); return array( true, $d['id_token'] ); }
	return array( false, 'bKash টোকেন পাওয়া যায়নি: ' . ( $d['statusMessage'] ?? $d['message'] ?? ( 'HTTP ' . wp_remote_retrieve_response_code( $r ) ) ) );
}
/** searchTransaction রেসপন্স → ['ok'|'notfound'|'error', data|msg] */
function hitscam_trx_bk_interpret( $d ) {
	if ( ! is_array( $d ) ) { return array( 'error', 'অপ্রত্যাশিত রেসপন্স' ); }
	if ( ! empty( $d['trxID'] ) && isset( $d['transactionStatus'] ) ) {
		if ( 'completed' !== strtolower( (string) $d['transactionStatus'] ) ) { return array( 'notfound', 'বিকাশে স্ট্যাটাস: ' . $d['transactionStatus'] ); }
		return array( 'ok', array( 'amount' => (float) ( $d['amount'] ?? 0 ), 'from' => (string) ( $d['customerMsisdn'] ?? '' ), 'at' => (string) ( $d['completedTime'] ?? '' ) ) );
	}
	$code = (string) ( $d['statusCode'] ?? '' );
	if ( in_array( $code, array( '2062', '2029', '2054', '2056' ), true ) || preg_match( '/not\s*found|invalid\s*trx|no\s*transaction/i', (string) ( $d['statusMessage'] ?? '' ) ) ) { return array( 'notfound', (string) ( $d['statusMessage'] ?? 'পাওয়া যায়নি' ) ); }
	return array( 'error', ( $d['statusMessage'] ?? $d['errorMessage'] ?? $d['message'] ?? 'অজানা ত্রুটি' ) . ( $code ? " ($code)" : '' ) );
}
function hitscam_trx_bk_search( $trx, $timeout = 15 ) {
	$c = hitscam_trx_cfg();
	for ( $try = 0; $try < 2; $try++ ) {
		list( $ok, $tok ) = hitscam_trx_bk_token( $try > 0, $timeout ); if ( ! $ok ) { return array( 'error', $tok ); }
		$r = wp_remote_post( hitscam_trx_bk_base() . '/tokenized/checkout/general/searchTransaction', array( 'timeout' => $timeout, 'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'Authorization' => $tok, 'X-APP-Key' => $c['bk_key'] ), 'body' => wp_json_encode( array( 'trxID' => $trx ) ) ) );
		if ( is_wp_error( $r ) ) { return array( 'error', $r->get_error_message() ); }
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 0 === $try && in_array( wp_remote_retrieve_response_code( $r ), array( 401, 403 ), true ) ) { continue; } // টোকেন মেয়াদোত্তীর্ণ → নতুন নিয়ে একবার আবার
		return hitscam_trx_bk_interpret( $d );
	}
	return array( 'error', 'bKash অনুমোদন ব্যর্থ' );
}

/* ---------------- মূল যাচাই ---------------- */
function hitscam_trx_used_orders( $trx, $exclude = 0 ) {
	if ( ! function_exists( 'wc_get_orders' ) ) { return array(); }
	$ids = wc_get_orders( array( 'limit' => 10, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ), 'meta_query' => array( array( 'key' => '_hc_trxid', 'value' => $trx ) ) ) ); // phpcs:ignore
	return array_values( array_diff( array_map( 'intval', (array) $ids ), array( (int) $exclude ) ) );
}
/** TrxID → অর্ডার তালিকা (পুরনো আগে); সরাসরি মিল না থাকলে আংশিক মিল */
function hitscam_trx_find_orders( $trx ) {
	$trx = hitscam_trx_norm( $trx ); if ( '' === $trx || ! function_exists( 'wc_get_orders' ) ) { return array( array(), false ); }
	$q = array( 'limit' => 20, 'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'date', 'order' => 'ASC' );
	$l = wc_get_orders( $q + array( 'meta_query' => array( array( 'key' => '_hc_trxid', 'value' => $trx ) ) ) ); // phpcs:ignore
	if ( $l || strlen( $trx ) < 5 ) { return array( $l, false ); }
	return array( wc_get_orders( $q + array( 'meta_query' => array( array( 'key' => '_hc_trxid', 'value' => $trx, 'compare' => 'LIKE' ) ) ) ), true ); // phpcs:ignore
}
/** → [trx,status(verified|amount_low|not_found|unknown|invalid),src,amount,from,at,used[],msg] */
function hitscam_trx_verify( $trx, $method = '', $amount = 0, $exclude = 0, $timeout = 15 ) {
	global $wpdb; $trx = hitscam_trx_norm( $trx );
	$r = array( 'trx' => $trx, 'status' => 'unknown', 'src' => '', 'amount' => null, 'from' => '', 'at' => '', 'used' => array(), 'msg' => '' );
	if ( ! preg_match( '/^[A-Z0-9]{6,20}$/', $trx ) ) { $r['status'] = 'invalid'; $r['msg'] = 'TrxID সঠিক নয় (৬–২০ অক্ষর/সংখ্যা)।'; return $r; }
	$r['used'] = hitscam_trx_used_orders( $trx, $exclude );
	$t = hitscam_trx_table(); $found = null; $err = '';
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE trx=%s ORDER BY id DESC LIMIT 1", $trx ), ARRAY_A );
	if ( $row ) { $found = array( 'src' => 'sms', 'amount' => (float) $row['amount'], 'from' => $row['sender'], 'at' => $row['at'], 'method' => $row['method'] ); }
	elseif ( hitscam_trx_bk_ready() && ( '' === $method || 'bkash' === $method ) ) {
		list( $st, $d ) = hitscam_trx_bk_search( $trx, $timeout );
		if ( 'ok' === $st ) { $found = array( 'src' => 'bkash_api', 'amount' => $d['amount'], 'from' => $d['from'], 'at' => $d['at'], 'method' => 'bkash' ); }
		elseif ( 'error' === $st ) { $err = $d; }
		else { $err = ''; $r['msg'] = 'বিকাশ API: ' . $d; }
	}
	if ( $found ) {
		$r = array_merge( $r, array( 'src' => $found['src'], 'amount' => $found['amount'], 'from' => $found['from'], 'at' => $found['at'] ) );
		$tol = (float) hitscam_trx_cfg()['tol'];
		if ( $amount > 0 && $found['amount'] > 0 && $found['amount'] + $tol < (float) $amount ) { $r['status'] = 'amount_low'; $r['msg'] = 'TrxID পাওয়া গেছে কিন্তু টাকা কম: পেয়েছি ৳' . $found['amount'] . ', দরকার ৳' . (float) $amount . '।'; }
		else { $r['status'] = 'verified'; $r['msg'] = 'যাচাই হয়েছে — ৳' . $found['amount'] . ( $found['from'] ? ' (প্রেরক ' . $found['from'] . ')' : '' ) . ' · উৎস: ' . ( 'sms' === $found['src'] ? 'SMS ইনবক্স' : 'bKash API' ) . '।'; }
	} else {
		$has_sms = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) > 0;
		if ( $has_sms || hitscam_trx_bk_ready() ) { $r['status'] = 'not_found'; $r['msg'] = $err ? 'যাচাই করা যায়নি: ' . $err : ( $r['msg'] ?: 'এই TrxID-র কোনো পেমেন্ট পাওয়া যায়নি (ভুল TrxID, বা SMS এখনও আসেনি)।' ); }
		else { $r['msg'] = 'কোনো যাচাই-উৎস চালু নেই — HitsCam → TrxID যাচাইয়ে SMS ইনবক্স বা bKash API সেট করুন।'; }
	}
	if ( $r['used'] ) { $r['msg'] .= ' ⚠ এই TrxID আরও ' . count( $r['used'] ) . 'টি অর্ডারে দেওয়া হয়েছে (' . implode( ', ', array_map( function ( $i ) { return '#' . $i; }, $r['used'] ) ) . ')।'; }
	return $r;
}
function hitscam_trx_label( $st ) { return array( 'verified' => '✔ যাচাইড', 'amount_low' => '⚠ টাকা কম', 'not_found' => '✖ পাওয়া যায়নি', 'unknown' => '? উৎস নেই', 'invalid' => '✖ ভুল ID' )[ $st ] ?? $st; }
function hitscam_trx_color( $st ) { return array( 'verified' => '#d1f0d8', 'amount_low' => '#ffe9b8', 'not_found' => '#fbd5d5', 'unknown' => '#e5e7eb', 'invalid' => '#fbd5d5' )[ $st ] ?? '#eee'; }

/** অর্ডারের TrxID যাচাই + মেটা সেভ + নোট (+ ঐচ্ছিক অটো-প্রসেসিং) */
function hitscam_trx_apply( WC_Order $o, $timeout = 15 ) {
	$trx = (string) $o->get_meta( '_hc_trxid' ); if ( '' === $trx ) { return null; }
	list( $adv ) = function_exists( 'hitscam_ol_adv_due' ) ? hitscam_ol_adv_due( $o ) : array( 0 );
	$exp = $adv > 0 ? (float) $adv : (float) $o->get_total();
	$r = hitscam_trx_verify( $trx, hitscam_trx_method( (string) $o->get_meta( '_hc_pay_method' ) ), $exp, $o->get_id(), $timeout );
	$prev = $o->get_meta( '_hc_trx_chk' );
	$o->update_meta_data( '_hc_trx_chk', array( 'status' => $r['status'], 'src' => $r['src'], 'amount' => $r['amount'], 'from' => $r['from'], 'dup' => count( $r['used'] ), 'at' => time() ) ); $o->save_meta_data();
	if ( ! is_array( $prev ) || ( $prev['status'] ?? '' ) !== $r['status'] ) { $o->add_order_note( 'TrxID যাচাই: ' . $r['msg'] ); }
	if ( 'verified' === $r['status'] && ! $r['used'] && hitscam_trx_cfg()['auto_status'] && ! is_array( $o->get_meta( '_hc_trx_acc' ) ) ) { hitscam_trx_decide( $o, 'accept', 'auto' ); }
	return $r;
}
function hitscam_trx_state( WC_Order $o ) {
	if ( '' === (string) $o->get_meta( '_hc_trxid' ) ) { return ''; }
	$a = $o->get_meta( '_hc_trx_acc' );
	if ( is_array( $a ) && ! empty( $a['d'] ) ) { return 'rejected' === $a['d'] ? 'rejected' : ( 'api' === ( $a['by'] ?? '' ) ? 'api' : 'accepted' ); }
	$c = $o->get_meta( '_hc_trx_chk' );
	if ( is_array( $c ) && ! empty( $c['status'] ) ) {
		if ( 'verified' === $c['status'] ) { return empty( $c['dup'] ) ? 'verified' : 'problem'; }
		if ( in_array( $c['status'], array( 'amount_low', 'not_found', 'invalid' ), true ) ) { return 'problem'; }
	}
	return 'pending';
}
/** সিদ্ধান্ত: accept | reject; $by = manual | api | auto */
function hitscam_trx_decide( WC_Order $o, $d, $by = 'manual', $who = '', $amt = null ) {
	$acc = 'accept' === $d; $cfg = hitscam_trx_cfg();
	$o->update_meta_data( '_hc_trx_acc', array( 'd' => $acc ? 'accepted' : 'rejected', 'by' => $by, 'who' => $who, 'at' => time(), 'amt' => $amt ) ); $o->save_meta_data();
	$o->add_order_note( 'TrxID ' . ( $acc ? 'গ্রহণ' : 'বাতিল' ) . ' (' . ( array( 'manual' => 'ম্যানুয়াল', 'api' => 'HitsCam API', 'auto' => 'অটো' )[ $by ] ?? $by ) . ')' . ( $who ? ' — ' . $who : '' ) . ( $amt ? ' · দেখা টাকা ৳' . (float) $amt : '' ) );
	$st = $acc ? $cfg['accept_status'] : $cfg['reject_status'];
	if ( $st && 'none' !== $st && $o->get_status() !== $st && in_array( $o->get_status(), $acc ? array( 'on-hold', 'pending' ) : array( 'on-hold', 'pending', 'processing' ), true ) ) { $o->update_status( $st, 'TrxID সিদ্ধান্ত অনুযায়ী।' ); }
	do_action( 'hitscam_trx_decided', $o, $d, $by, $who );
}
function hitscam_trx_badge( WC_Order $o ) {
	$c = $o->get_meta( '_hc_trx_chk' ); $a = $o->get_meta( '_hc_trx_acc' ); $st = hitscam_trx_state( $o ); $col = hitscam_trx_colors(); $id = (int) $o->get_id();
	$sty = 'padding:1px 7px;border-radius:9px;font-size:11px;font-weight:600;color:#222;background:';
	$h = '';
	if ( is_array( $a ) && ! empty( $a['d'] ) ) {
		$by = array( 'manual' => 'ম্যানুয়াল', 'api' => 'API', 'auto' => 'অটো' )[ $a['by'] ?? '' ] ?? '';
		$h .= '<span class="hc-trx-b" style="' . $sty . esc_attr( $col[ $st ] ?: '#eee' ) . '" title="' . esc_attr( (string) ( $a['who'] ?? '' ) ) . '">' . ( 'rejected' === $a['d'] ? '✖ বাতিল' : '✔ গৃহীত' ) . ( $by ? ' · ' . esc_html( $by ) : '' ) . '</span> ';
	} elseif ( is_array( $c ) && ! empty( $c['status'] ) ) {
		$h .= '<span class="hc-trx-b" style="' . $sty . esc_attr( hitscam_trx_color( $c['status'] ) ) . '">' . esc_html( hitscam_trx_label( $c['status'] ) ) . ( ! empty( $c['dup'] ) ? ' · ⚠ডুপ্লিকেট' : '' ) . '</span> ';
	}
	$h .= '<a href="#" class="hc-trx-v" data-id="' . $id . '" title="TrxID আবার যাচাই">' . ( $h ? '⟳' : '🔎 যাচাই' ) . '</a>';
	$ac = is_array( $a ) ? ( $a['d'] ?? '' ) : '';
	if ( 'accepted' !== $ac ) { $h .= ' <a href="#" class="hc-trx-d" data-d="accept" data-id="' . $id . '" style="color:#1a7f37">✔ গ্রহণ</a>'; }
	if ( 'rejected' !== $ac ) { $h .= ' <a href="#" class="hc-trx-d" data-d="reject" data-id="' . $id . '" style="color:#b32d2e">✖ বাতিল</a>'; }
	return $h;
}

/* ---------------- REST ---------------- */
function hitscam_trx_req_auth( WP_REST_Request $r ) {
	if ( current_user_can( 'manage_woocommerce' ) ) { return true; }
	$tok = ''; $h = (string) $r->get_header( 'authorization' );
	if ( preg_match( '/Bearer\s+(.+)/i', $h, $m ) ) { $tok = trim( $m[1] ); }
	if ( '' === $tok ) { $tok = (string) ( $r->get_header( 'x-token' ) ?: $r->get_param( 'token' ) ); }
	return $tok && hash_equals( hitscam_trx_token(), $tok );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'hitscam/v1', '/trx-sms', array( 'methods' => 'POST', 'permission_callback' => 'hitscam_trx_req_auth', 'callback' => function ( WP_REST_Request $r ) {
		$msg = ''; foreach ( array( 'message', 'body', 'text', 'sms', 'content', 'msg' ) as $k ) { if ( $r->get_param( $k ) ) { $msg = (string) $r->get_param( $k ); break; } }
		$from = (string) ( $r->get_param( 'from' ) ?: $r->get_param( 'sender' ) ?: $r->get_param( 'address' ) ?: '' );
		$p = hitscam_trx_parse_sms( $msg, $from );
		if ( ! $p ) { return new WP_REST_Response( array( 'ok' => false, 'stored' => false, 'reason' => 'unrecognized' ), 202 ); }
		$id = hitscam_trx_ingest( $p, $msg );
		return array( 'ok' => true, 'stored' => (bool) $id, 'trx' => $p['trx'], 'amount' => $p['amount'] );
	} ) );
	register_rest_route( 'hitscam/v1', '/trx/check', array( 'methods' => array( 'GET', 'POST' ), 'permission_callback' => 'hitscam_trx_req_auth', 'callback' => function ( WP_REST_Request $r ) {
		$m = sanitize_key( (string) $r->get_param( 'method' ) ); if ( ! in_array( $m, array( 'bkash', 'nagad' ), true ) ) { $m = ''; }
		$v = hitscam_trx_verify( (string) $r->get_param( 'trx' ), $m, (float) $r->get_param( 'amount' ) );
		return array( 'trx' => $v['trx'], 'status' => $v['status'], 'verified' => 'verified' === $v['status'] && ! $v['used'], 'source' => $v['src'], 'amount' => $v['amount'], 'sender' => $v['from'], 'time' => $v['at'], 'used_in_orders' => $v['used'], 'message' => $v['msg'] );
	} ) );
} );

/* ---------------- চেকআউট ---------------- */
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( ! hitscam_trx_cfg()['block_dup'] ) { return; }
	$pm = sanitize_text_field( wp_unslash( $_POST['payment_method'] ?? '' ) ); // phpcs:ignore
	$tx = hitscam_trx_norm( wp_unslash( $_POST[ 'hc_txn_' . $pm ] ?? '' ) ); // phpcs:ignore
	if ( $tx && hitscam_trx_used_orders( $tx ) ) { $errors->add( 'hc_trx_dup', 'এই TrxID আগেই অন্য অর্ডারে ব্যবহার করা হয়েছে। সঠিক TrxID দিন।' ); }
}, 20, 2 );
add_action( 'woocommerce_checkout_order_processed', function ( $id ) {
	if ( ! hitscam_trx_cfg()['auto'] ) { return; }
	$o = wc_get_order( $id ); if ( $o && $o->get_meta( '_hc_trxid' ) ) { try { hitscam_trx_apply( $o, 8 ); } catch ( \Throwable $e ) {} }
}, 40 );

/* ---------------- অর্ডার লিস্ট কলাম + এডিট মেটাবক্স ---------------- */
function hitscam_trx_col_extra( $col, $o ) {
	if ( 'hc_trx' !== $col ) { return; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_object( $o ) ? $o->ID : (int) $o ); }
	if ( $o && $o->get_meta( '_hc_trxid' ) ) { echo '<br><span class="hc-trx-box">' . hitscam_trx_badge( $o ) . '</span>'; } // phpcs:ignore
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hitscam_trx_col_extra', 20, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hitscam_trx_col_extra', 20, 2 );
add_action( 'wp_ajax_hc_trx_verify', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o ) { wp_send_json_error( 'অর্ডার নেই' ); }
	$r = hitscam_trx_apply( $o ); if ( ! $r ) { wp_send_json_error( 'এই অর্ডারে TrxID নেই' ); }
	wp_send_json_success( array( 'html' => hitscam_trx_badge( $o ), 'msg' => $r['msg'], 'status' => $r['status'], 'state' => hitscam_trx_state( $o ) ) );
} );
add_action( 'wp_ajax_hc_trx_decide', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o || '' === (string) $o->get_meta( '_hc_trxid' ) ) { wp_send_json_error( 'এই অর্ডারে TrxID নেই' ); }
	hitscam_trx_decide( $o, 'reject' === ( $_POST['d'] ?? '' ) ? 'reject' : 'accept', 'manual', wp_get_current_user()->display_name, isset( $_POST['amt'] ) && (float) $_POST['amt'] > 0 ? (float) $_POST['amt'] : null );
	$o = wc_get_order( $o->get_id() );
	wp_send_json_success( array( 'html' => hitscam_trx_badge( $o ), 'state' => hitscam_trx_state( $o ), 'status' => $o->get_status() ) );
} );
// রো-রং (অবস্থা অনুযায়ী, অ্যাডমিনের সেট করা)
function hitscam_trx_row_class( $classes, $o ) {
	if ( ! hitscam_trx_cfg()['row'] ) { return $classes; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_numeric( $o ) ? $o : 0 ); }
	if ( $o && ( $st = hitscam_trx_state( $o ) ) && hitscam_trx_colors()[ $st ] ) { $classes[] = 'hc-trxr'; $classes[] = 'hc-trxs-' . sanitize_html_class( $st ); }
	return $classes;
}
add_filter( 'woocommerce_shop_order_list_table_order_css_classes', 'hitscam_trx_row_class', 20, 2 );
add_filter( 'post_class', function ( $c, $cl, $id ) { return is_admin() && 'shop_order' === get_post_type( $id ) ? hitscam_trx_row_class( $c, (int) $id ) : $c; }, 20, 3 );
add_action( 'admin_head', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() || ! hitscam_trx_cfg()['row'] ) { return; }
	$css = ''; foreach ( hitscam_trx_colors() as $k => $c ) { if ( preg_match( '/^#[0-9a-f]{3,6}$/i', $c ) ) { $css .= 'tr.hc-trxr.hc-trxs-' . $k . ',tr.hc-trxr.hc-trxs-' . $k . ' td,tr.hc-trxr.hc-trxs-' . $k . ' th{background-color:' . $c . ' !important}'; } }
	echo '<style>' . $css . '</style>'; // phpcs:ignore
} );
// বাল্ক অ্যাকশন
function hitscam_trx_bulk_reg( $a ) { $a['hc_trx_verify'] = 'TrxID যাচাই'; $a['hc_trx_accept'] = 'TrxID গ্রহণ (যাচাইড হলে)'; $a['hc_trx_reject'] = 'TrxID বাতিল'; return $a; }
add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'hitscam_trx_bulk_reg', 98 );
add_filter( 'bulk_actions-edit-shop_order', 'hitscam_trx_bulk_reg', 98 );
function hitscam_trx_bulk_do( $redirect, $action, $ids ) {
	if ( ! in_array( $action, array( 'hc_trx_verify', 'hc_trx_accept', 'hc_trx_reject' ), true ) || ! hitscam_ol_can() ) { return $redirect; }
	$ok = 0; $skip = array(); $who = wp_get_current_user()->display_name;
	foreach ( $ids as $id ) {
		$o = wc_get_order( $id ); if ( ! $o || '' === (string) $o->get_meta( '_hc_trxid' ) ) { continue; }
		if ( 'hc_trx_reject' === $action ) { hitscam_trx_decide( $o, 'reject', 'manual', $who ); $ok++; continue; }
		$r = hitscam_trx_apply( $o ); if ( ! $r ) { continue; }
		if ( 'hc_trx_verify' === $action ) { $ok++; continue; }
		if ( 'verified' === $r['status'] && ! $r['used'] ) { hitscam_trx_decide( $o, 'accept', 'manual', $who ); $ok++; } else { $skip[] = '#' . $o->get_order_number() . ' (' . hitscam_trx_label( $r['status'] ) . ')'; }
	}
	set_transient( 'hc_trx_bulk_' . get_current_user_id(), array( $ok, $skip ), 120 );
	return add_query_arg( 'hc_trx_done', 1, $redirect );
}
add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'hitscam_trx_bulk_do', 20, 3 );
add_filter( 'handle_bulk_actions-edit-shop_order', 'hitscam_trx_bulk_do', 20, 3 );
add_action( 'admin_notices', function () {
	if ( empty( $_GET['hc_trx_done'] ) ) { return; } // phpcs:ignore
	$r = get_transient( 'hc_trx_bulk_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hc_trx_bulk_' . get_current_user_id() );
	echo '<div class="notice notice-' . ( $r[1] ? 'warning' : 'success' ) . ' is-dismissible"><p><b>TrxID:</b> ' . (int) $r[0] . 'টি সম্পন্ন।' . ( $r[1] ? ' বাদ (যাচাইড নয়): ' . esc_html( implode( ', ', $r[1] ) ) : '' ) . '</p></div>'; // phpcs:ignore
} );
add_action( 'add_meta_boxes', function () {
	foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $s ) { add_meta_box( 'hc_trx_box', 'TrxID যাচাই', function ( $x ) {
		$o = $x instanceof WC_Order ? $x : wc_get_order( $x->ID ); if ( ! $o ) { return; }
		$t = (string) $o->get_meta( '_hc_trxid' ); if ( '' === $t ) { echo '<p>এই অর্ডারে TrxID নেই।</p>'; return; }
		echo '<p><b>' . esc_html( (string) $o->get_meta( '_hc_pay_method' ) ?: 'TrxID' ) . ' #</b> <code>' . esc_html( $t ) . '</code></p><div class="hc-trx-box" data-id="' . (int) $o->get_id() . '">' . hitscam_trx_badge( $o ) . '</div><p class="description hc-trx-msg"></p>'; // phpcs:ignore
		$N = wp_create_nonce( 'hc_ol' );
		echo '<script>document.addEventListener("click",function(e){var a=e.target.closest(".hc-trx-v,.hc-trx-d");if(!a||!a.closest(".postbox"))return;e.preventDefault();var d=a.dataset.d;if(d&&!confirm(d==="accept"?"TrxID সঠিক — গ্রহণ করবেন?":"TrxID বাতিল করবেন?"))return;var b=a.closest(".hc-trx-box");a.textContent="…";var f=new FormData();f.append("action",d?"hc_trx_decide":"hc_trx_verify");f.append("_n",' . wp_json_encode( $N ) . ');f.append("id",a.dataset.id);if(d)f.append("d",d);fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j.success){b.innerHTML=j.data.html;var m=b.parentNode.querySelector(".hc-trx-msg");if(m)m.textContent=j.data.msg||(j.data.status?"অর্ডার স্ট্যাটাস: "+j.data.status:"")}else{a.textContent="⟳";alert(j.data||"ব্যর্থ")}})})</script>'; // phpcs:ignore
	}, $s, 'side', 'default' ); }
} );
add_action( 'admin_footer', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() || ! hitscam_ol_can() ) { return; }
	echo '<script>(function(){var N=' . wp_json_encode( wp_create_nonce( 'hc_ol' ) ) . ';function g(){document.querySelectorAll("td.column-hc_trx").forEach(function(td){if(td._g)return;td._g=1;["click","mousedown","mouseup","pointerdown","touchstart"].forEach(function(ev){td.addEventListener(ev,function(e){e.stopPropagation()})})})}g();setInterval(g,1500);document.addEventListener("click",function(e){var a=e.target.closest(".hc-trx-v,.hc-trx-d");if(!a||a.closest(".postbox"))return;e.preventDefault();var d=a.dataset.d;if(d&&!confirm(d==="accept"?"TrxID সঠিক — অর্ডার গ্রহণ করবেন?":"TrxID বাতিল করবেন?"))return;var b=a.closest(".hc-trx-box");a.textContent="…";var f=new FormData();f.append("action",d?"hc_trx_decide":"hc_trx_verify");f.append("_n",N);f.append("id",a.dataset.id);if(d)f.append("d",d);fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j.success){b.innerHTML=j.data.html;b.title=j.data.msg||"";var tr=b.closest("tr");if(tr){tr.className=tr.className.replace(/hc-trx[rs]\\S*/g,"").replace(/\\s+/g," ").trim();if(j.data.state)tr.className+=" hc-trxr hc-trxs-"+j.data.state}}else{a.textContent="⟳";alert(j.data||"ব্যর্থ")}})})})();</script>'; // phpcs:ignore
}, 98 );

/* ---------------- অ্যাডমিন পেজ ---------------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'TrxID যাচাই', 'TrxID যাচাই', 'manage_woocommerce', 'hitscam-trx', function () {
		global $wpdb; $t = hitscam_trx_table(); $res = null; $c = hitscam_trx_cfg();
		if ( isset( $_POST['hc_trx_check'] ) && check_admin_referer( 'hc_trx' ) ) {
			$m = sanitize_key( $_POST['method'] ?? '' ); if ( ! in_array( $m, array( 'bkash', 'nagad' ), true ) ) { $m = ''; }
			$res = hitscam_trx_verify( sanitize_text_field( wp_unslash( $_POST['trx'] ?? '' ) ), $m, (float) ( $_POST['amount'] ?? 0 ) );
		}
		if ( isset( $_POST['hc_trx_save'] ) && check_admin_referer( 'hc_trx' ) ) {
			$in = wp_unslash( $_POST ); $n = $c;
			foreach ( array( 'bk_key', 'bk_secret', 'bk_user', 'bk_pass' ) as $k ) { if ( isset( $in[ $k ] ) && '' !== trim( $in[ $k ] ) ) { $n[ $k ] = trim( sanitize_text_field( $in[ $k ] ) ); } }
			if ( ! empty( $in['bk_clear'] ) ) { foreach ( array( 'bk_key', 'bk_secret', 'bk_user', 'bk_pass' ) as $k ) { $n[ $k ] = ''; } }
			$n['bk_mode'] = 'sandbox' === ( $in['bk_mode'] ?? '' ) ? 'sandbox' : 'live'; $n['auto'] = empty( $in['auto'] ) ? 0 : 1; $n['auto_status'] = empty( $in['auto_status'] ) ? 0 : 1; $n['block_dup'] = empty( $in['block_dup'] ) ? 0 : 1; $n['tol'] = max( 0, (float) ( $in['tol'] ?? 0 ) );
			$n['row'] = empty( $in['row'] ) ? 0 : 1; $sts = array_map( function ( $k ) { return 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k; }, array_keys( wc_get_order_statuses() ) );
			$n['accept_status'] = in_array( $in['accept_status'] ?? '', $sts, true ) ? $in['accept_status'] : 'none'; $n['reject_status'] = in_array( $in['reject_status'] ?? '', $sts, true ) ? $in['reject_status'] : 'none';
			$n['colors'] = array(); foreach ( array_keys( hitscam_trx_states() ) as $k ) { $cv = (string) ( $in['colors'][ $k ] ?? '' ); $n['colors'][ $k ] = ! empty( $in['colors_off'][ $k ] ) ? '' : ( preg_match( '/^#[0-9a-f]{3,6}$/i', $cv ) ? $cv : hitscam_trx_states()[ $k ][1] ); }
			if ( ! empty( $in['regen'] ) ) { $n['token'] = wp_generate_password( 32, false ); }
			update_option( 'hitscam_trx', $n ); $c = hitscam_trx_cfg(); echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
		}
		if ( isset( $_POST['hc_trx_add'] ) && check_admin_referer( 'hc_trx' ) ) {
			$trx = hitscam_trx_norm( wp_unslash( $_POST['m_trx'] ?? '' ) );
			if ( preg_match( '/^[A-Z0-9]{6,20}$/', $trx ) && hitscam_trx_store( array( 'trx' => $trx, 'method' => 'nagad' === ( $_POST['m_method'] ?? '' ) ? 'nagad' : 'bkash', 'amount' => (float) ( $_POST['m_amount'] ?? 0 ), 'from' => sanitize_text_field( wp_unslash( $_POST['m_from'] ?? '' ) ) ), 'ম্যানুয়াল এন্ট্রি' ) ) { echo '<div class="notice notice-success"><p>ইনবক্সে যোগ হয়েছে।</p></div>'; }
			else { echo '<div class="notice notice-error"><p>যোগ হয়নি (ভুল ID বা আগেই আছে)।</p></div>'; }
		}
		if ( isset( $_GET['del'] ) && check_admin_referer( 'hc_trx_del' ) ) { $wpdb->delete( $t, array( 'id' => absint( $_GET['del'] ) ) ); }
		echo '<div class="wrap"><h1>TrxID যাচাই</h1>';
		if ( function_exists( 'hcapi_admin_url' ) ) { echo '<p class="description">অন্য সাইট/Postman থেকে এই কাজ করতে: <a href="' . esc_url( hcapi_admin_url( 'tools' ) ) . '">HitsCam API → Postman / টুলস</a> (কালেকশন, রিমোট কনসোল) · <a href="' . esc_url( hcapi_admin_url( 'keys', array( 'preset' => 'trx' ) ) ) . '">TrxID API key বানান</a></p>'; }
		echo '<h2>TrxID ও টাকা দিয়ে অর্ডার খুঁজুন</h2><form method="post" style="background:#fff;border:1px solid #dcdcde;padding:14px;max-width:900px">'; wp_nonce_field( 'hc_trx' );
		echo '<input name="trx" placeholder="TrxID (যেমন DKU687DJB8)" style="width:240px" value="' . esc_attr( $_POST['trx'] ?? '' ) . '" required> <input type="number" step="0.01" min="0" id="hc-trx-amt" name="amount" placeholder="আপনার দেখা টাকা ৳" style="width:170px" value="' . esc_attr( $_POST['amount'] ?? '' ) . '"> <select name="method"><option value="">মেথড: অটো</option><option value="bkash"' . selected( $_POST['method'] ?? '', 'bkash', false ) . '>বিকাশ</option><option value="nagad"' . selected( $_POST['method'] ?? '', 'nagad', false ) . '>নগদ</option></select> <button class="button button-primary" name="hc_trx_check" value="1">খুঁজুন</button>';
		echo '<p class="description" style="margin:8px 0 0">নিজের বিকাশ/নগদ অ্যাপে যে TrxID ও টাকা দেখেছেন সেটা লিখুন — ঐ TrxID যে অর্ডারে দেওয়া হয়েছে সেটা নিচে আসবে; সেখান থেকেই গ্রহণ বা বাতিল করুন।</p></form>';
		if ( $res ) {
			list( $ords, $partial ) = hitscam_trx_find_orders( $res['trx'] ); $amt = (float) ( $_POST['amount'] ?? 0 ); $cn = count( $ords );
			if ( 'unknown' !== $res['status'] ) { echo '<div style="margin-top:12px;padding:8px 12px;border-radius:4px;background:' . esc_attr( hitscam_trx_color( $res['status'] ) ) . ';max-width:900px"><b>স্বয়ংক্রিয় উৎস:</b> ' . esc_html( hitscam_trx_label( $res['status'] ) ) . ' — ' . esc_html( $res['msg'] ) . '</div>'; }
			if ( ! $cn ) { echo '<div class="notice notice-warning inline" style="margin-top:12px;max-width:900px"><p>এই TrxID (<code>' . esc_html( $res['trx'] ) . '</code>) কোনো অর্ডারে পাওয়া যায়নি। ভুল TrxID হতে পারে, বা গ্রাহক এখনও অর্ডার করেননি।</p></div>'; }
			else {
				if ( $cn > 1 && ! $partial ) { echo '<div class="notice notice-error inline" style="margin-top:12px;max-width:900px"><p><b>⚠ ডুপ্লিকেট TrxID!</b> <code>' . esc_html( $res['trx'] ) . '</code> মোট <b>' . $cn . 'টি</b> অর্ডারে দেওয়া হয়েছে। স্লিপ দেখে সঠিকটা বেছে নিন (সাধারণত সবচেয়ে পুরনোটি আসল)।</p></div>'; }
				elseif ( $partial ) { echo '<div class="notice notice-info inline" style="margin-top:12px;max-width:900px"><p>সরাসরি মিল নেই — আংশিক মিল দেখানো হচ্ছে।</p></div>'; }
				echo '<table class="widefat" id="hc-trx-res" style="margin-top:12px;max-width:1100px"><thead><tr><th>অর্ডার</th><th>গ্রাহক</th><th>মেথড / TrxID</th><th>প্রত্যাশিত টাকা</th><th>আপনার টাকার সাথে</th><th>স্ট্যাটাস</th><th>স্লিপ</th><th>অবস্থা / সিদ্ধান্ত</th></tr></thead><tbody>';
				foreach ( $ords as $k => $o ) {
					list( $adv ) = function_exists( 'hitscam_ol_adv_due' ) ? hitscam_ol_adv_due( $o ) : array( 0 ); $exp = $adv > 0 ? (float) $adv : (float) $o->get_total();
					$cmp = $amt > 0 ? ( abs( $exp - $amt ) < 0.01 ? '<span style="color:#1a7f37">✔ মিলেছে</span>' : '<span style="color:#b32d2e">⚠ ' . ( $amt < $exp ? 'কম' : 'বেশি' ) . ' (৳' . esc_html( $amt ) . ' বনাম ৳' . esc_html( $exp ) . ')</span>' ) : '—';
					$sl = (string) $o->get_meta( '_hc_slip_url' ); $stt = hitscam_trx_state( $o ); $bg = hitscam_trx_colors()[ $stt ] ?? '';
					echo '<tr' . ( $bg ? ' style="background:' . esc_attr( $bg ) . '"' : '' ) . '><td><a href="' . esc_url( $o->get_edit_order_url() ) . '" target="_blank"><b>#' . esc_html( $o->get_order_number() ) . '</b></a>' . ( $cn > 1 && 0 === $k ? '<br><small>প্রথম</small>' : '' ) . '<br><small>' . esc_html( $o->get_date_created() ? $o->get_date_created()->date_i18n( 'd M y, h:i A' ) : '' ) . '</small></td><td>' . esc_html( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ) . '<br>' . esc_html( $o->get_billing_phone() ) . '</td><td>' . esc_html( (string) $o->get_meta( '_hc_pay_method' ) ) . '<br><code>' . esc_html( (string) $o->get_meta( '_hc_trxid' ) ) . '</code></td><td>৳' . esc_html( $exp ) . '<br><small>মোট ৳' . esc_html( (float) $o->get_total() ) . '</small></td><td>' . $cmp . '</td><td>' . esc_html( wc_get_order_status_name( $o->get_status() ) ) . '</td><td>' . ( $sl ? '<a href="#" class="hc-slip-v" data-id="' . (int) $o->get_id() . '">🖼 স্লিপ দেখুন</a>' : '<span style="color:#888">স্লিপ নেই</span>' ) . '</td><td class="hc-trx-cell hc-trx-box" data-id="' . (int) $o->get_id() . '" data-dup="' . ( $cn > 1 ? $cn : 0 ) . '">' . hitscam_trx_badge( $o ) . '</td></tr>'; // phpcs:ignore
				}
				echo '</tbody></table>';
				$N = wp_create_nonce( 'hc_ol' );
				echo '<script>(function(){var N=' . wp_json_encode( $N ) . ',cl=' . wp_json_encode( hitscam_trx_colors() ) . ';function modal(t,h){var m=document.createElement("div");m.style.cssText="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100000;display:flex;align-items:center;justify-content:center";m.innerHTML="<div style=\"background:#fff;max-width:760px;width:94%;max-height:90vh;overflow:auto;padding:14px 16px;border-radius:6px\"><div style=\"display:flex;justify-content:space-between;margin-bottom:8px\"><b>"+t+"</b><a href=# class=x style=\"text-decoration:none;font-size:18px\">✕</a></div><div class=b>"+h+"</div></div>";document.body.appendChild(m);m.addEventListener("click",function(e){if(e.target===m||e.target.closest(".x")){e.preventDefault();m.remove()}});return m}
function post(a,d){var f=new FormData();f.append("action",a);f.append("_n",N);Object.keys(d).forEach(function(k){f.append(k,d[k])});return fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()})}
document.getElementById("hc-trx-res").addEventListener("click",function(e){var s=e.target.closest(".hc-slip-v");if(s){e.preventDefault();post("hc_ol_slip",{id:s.dataset.id}).then(function(j){if(!j.success){alert(j.data||"স্লিপ নেই");return}var u=j.data.url;modal("অর্ডার #"+j.data.no+" — স্লিপ"+(j.data.trx?" · TrxID "+j.data.trx:""),j.data.pdf?"<iframe src=\""+u+"\" style=\"width:100%;height:70vh;border:0\"></iframe>":"<img src=\""+u+"\" style=\"max-width:100%;height:auto\">")});return}
var a=e.target.closest(".hc-trx-v,.hc-trx-d");if(!a)return;e.preventDefault();var cell=a.closest(".hc-trx-cell"),d=a.dataset.d;if(d){var dup=+cell.dataset.dup;var msg=(d==="accept"?"এই অর্ডারের TrxID গ্রহণ করবেন?":"এই অর্ডারের TrxID বাতিল করবেন?")+(dup>1&&d==="accept"?"\n\n⚠ এই TrxID "+dup+"টি অর্ডারে আছে!":"");if(!confirm(msg))return}a.textContent="…";var amt=document.getElementById("hc-trx-amt").value;post(d?"hc_trx_decide":"hc_trx_verify",{id:a.dataset.id,d:d||"",amt:amt}).then(function(j){if(j.success){cell.innerHTML=j.data.html;var tr=cell.closest("tr");if(tr&&j.data.state&&cl[j.data.state])tr.style.background=cl[j.data.state]}else{a.textContent="⟳";alert(j.data||"ব্যর্থ")}})})})();</script>'; // phpcs:ignore
			}
		}
		$cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); $ep = rest_url( 'hitscam/v1/trx-sms' );
		echo '<h2 style="margin-top:26px">সেটিংস ও উৎস</h2><form method="post">'; wp_nonce_field( 'hc_trx' );
		echo '<table class="form-table"><tr><th>SMS ইনবক্স (পার্সোনাল বিকাশ/নগদ)</th><td>মার্চেন্টের ফোনে যেকোনো SMS-ফরওয়ার্ডার অ্যাপ বসান; বিকাশ/নগদের "received" SMS এই URL-এ POST হবে:<br><code style="user-select:all">' . esc_html( $ep ) . '</code><br>হেডার <code>Authorization: Bearer ' . esc_html( hitscam_trx_token() ) . '</code> (অথবা প্যারামিটার <code>token</code>); বডিতে <code>message</code> ও <code>from</code>। বর্তমানে ইনবক্সে <b>' . $cnt . '</b>টি এন্ট্রি। <label style="margin-left:8px"><input type="checkbox" name="regen" value="1"> নতুন টোকেন বানান</label></td></tr>';
		echo '<tr><th>bKash মার্চেন্ট API</th><td>মোড: <select name="bk_mode"><option value="live"' . selected( $c['bk_mode'], 'live', false ) . '>Live</option><option value="sandbox"' . selected( $c['bk_mode'], 'sandbox', false ) . '>Sandbox</option></select> ' . ( hitscam_trx_bk_ready() ? '<span style="color:#1a7f37">● কনফিগার করা আছে</span>' : '<span style="color:#888">● সেট নেই</span>' ) . '<br>';
		foreach ( array( 'bk_key' => 'App Key', 'bk_secret' => 'App Secret', 'bk_user' => 'Username', 'bk_pass' => 'Password' ) as $k => $l ) { echo '<input type="password" autocomplete="new-password" name="' . $k . '" placeholder="' . esc_attr( $l . ( $c[ $k ] ? ' (সেভ করা আছে — বদলাতে লিখুন)' : '' ) ) . '" style="width:260px;margin:3px 6px 0 0"> '; }
		echo '<br><label><input type="checkbox" name="bk_clear" value="1"> সেভ করা API তথ্য মুছুন</label><p class="description">এটি শুধু আপনার মার্চেন্ট অ্যাকাউন্টে (bKash Payment Gateway) আসা পেমেন্ট খুঁজে পায়। পার্সোনাল নাম্বারে Send Money-এর TrxID বিকাশের কোনো পাবলিক API-তে মেলে না — সেজন্য উপরের SMS ইনবক্স।</p></td></tr>';
		echo '<tr><th>স্বয়ংক্রিয়</th><td><label><input type="checkbox" name="auto" value="1"' . checked( $c['auto'], 1, false ) . '> অর্ডার দেওয়ার সময় ও SMS এলে অর্ডারের TrxID নিজে যাচাই করুন</label><br><label><input type="checkbox" name="auto_status" value="1"' . checked( $c['auto_status'], 1, false ) . '> যাচাই হলে (টাকা ঠিক, ডুপ্লিকেট নয়) on-hold/pending অর্ডার স্বয়ংক্রিয়ভাবে "প্রসেসিং" করুন</label><br><label><input type="checkbox" name="block_dup" value="1"' . checked( $c['block_dup'], 1, false ) . '> আগে ব্যবহার হওয়া TrxID দিয়ে চেকআউট আটকান</label><br>টাকার সহনীয় ঘাটতি: ৳ <input type="number" step="0.01" min="0" name="tol" value="' . esc_attr( $c['tol'] ) . '" style="width:80px"></td></tr>';
		$stl = array( 'none' => '— অর্ডার স্ট্যাটাস বদলাবে না —' ); foreach ( wc_get_order_statuses() as $sk => $sl ) { $stl[ 0 === strpos( $sk, 'wc-' ) ? substr( $sk, 3 ) : $sk ] = $sl; }
		echo '<tr><th>গ্রহণ / বাতিল</th><td>গ্রহণ করলে (on-hold/pending অর্ডার) → <select name="accept_status">'; foreach ( $stl as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['accept_status'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select><br>বাতিল করলে → <select name="reject_status">'; foreach ( $stl as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['reject_status'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select><p class="description">অর্ডার লিস্ট/এডিট পেজ/বাল্ক থেকে হাতে, অথবা HitsCam API (<code>/wp-json/hitscam/v1/payments/confirm</code>) দিয়ে TrxID গ্রহণ/বাতিল করা যায়।</p></td></tr>';
		echo '<tr><th>অর্ডার লিস্টের রো-রং</th><td><label><input type="checkbox" name="row" value="1"' . checked( $c['row'], 1, false ) . '> TrxID-র অবস্থা অনুযায়ী রো রঙিন করুন</label><table style="margin-top:6px">'; $cl = hitscam_trx_colors();
		foreach ( hitscam_trx_states() as $k => $v ) { echo '<tr><td style="padding:2px 12px 2px 0">' . esc_html( $v[0] ) . '</td><td><input type="color" name="colors[' . $k . ']" value="' . esc_attr( $cl[ $k ] ?: $v[1] ) . '"> <label><input type="checkbox" name="colors_off[' . $k . ']" value="1"' . checked( '' === $cl[ $k ], true, false ) . '> রং নয়</label></td></tr>'; }
		echo '</table></td></tr>';
		echo '<tr><th>REST API</th><td><code>GET/POST ' . esc_html( rest_url( 'hitscam/v1/trx/check' ) ) . '?trx=DKU687DJB8&amp;method=bkash&amp;amount=500</code> — একই টোকেন দিয়ে; JSON-এ <code>verified</code>, <code>status</code>, <code>amount</code>, <code>used_in_orders</code> আসে।</td></tr></table>';
		echo '<p><button class="button button-primary" name="hc_trx_save" value="1">সংরক্ষণ</button></p></form>';
		echo '<h2>SMS ইনবক্স (সর্বশেষ ৩০)</h2><form method="post" style="margin-bottom:8px">'; wp_nonce_field( 'hc_trx' );
		echo 'ম্যানুয়াল যোগ: <select name="m_method"><option value="bkash">বিকাশ</option><option value="nagad">নগদ</option></select> <input name="m_trx" placeholder="TrxID" style="width:140px"> <input type="number" step="0.01" name="m_amount" placeholder="টাকা" style="width:90px"> <input name="m_from" placeholder="প্রেরকের নম্বর" style="width:130px"> <button class="button" name="hc_trx_add" value="1">যোগ</button></form>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>সময়</th><th>মেথড</th><th>TrxID</th><th>টাকা</th><th>প্রেরক</th><th>ব্যবহার</th><th></th></tr></thead><tbody>';
		foreach ( (array) $wpdb->get_results( "SELECT * FROM $t ORDER BY id DESC LIMIT 30", ARRAY_A ) as $r ) {
			$u = hitscam_trx_used_orders( $r['trx'] ); $ul = '';
			foreach ( $u as $i ) { $oo = wc_get_order( $i ); $ul .= '<a href="' . esc_url( $oo ? $oo->get_edit_order_url() : '#' ) . '">#' . (int) $i . '</a> '; }
			echo '<tr><td>' . esc_html( $r['at'] ) . '</td><td>' . esc_html( $r['method'] ) . '</td><td><code>' . esc_html( $r['trx'] ) . '</code></td><td>৳' . esc_html( $r['amount'] ) . '</td><td>' . esc_html( $r['sender'] ?: '—' ) . '</td><td>' . ( $ul ?: '<span style="color:#888">অব্যবহৃত</span>' ) . '</td><td><a href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=hitscam-trx&del=' . (int) $r['id'] ), 'hc_trx_del' ) ) . '" onclick="return confirm(\'মুছবেন?\')">✕</a></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}, 37 );
}, 37 );
