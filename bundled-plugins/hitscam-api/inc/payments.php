<?php
/**
 * পেমেন্ট (TrxID) এন্ডপয়েন্ট — HitsCam থিমের e28 মডিউলের উপর নির্ভর করে।
 *   GET  /payments/check    [payments:read]  trx, method?, amount?
 *   GET  /payments/pending  [payments:read]  TrxID আছে কিন্তু সিদ্ধান্ত হয়নি এমন অর্ডার
 *   POST /payments/confirm  [payments:write] trx বা order_id; যাচাই হলে গ্রহণ (force=true হলে যাচাই ছাড়া)
 *   POST /payments/reject   [payments:write] trx বা order_id
 */
defined( 'ABSPATH' ) || exit;

function hcapi_pay_ready() {
	return function_exists( 'hitscam_trx_verify' ) && function_exists( 'hitscam_trx_decide' ) ? true : new WP_Error( 'hcapi_theme', 'HitsCam থিমের TrxID মডিউল (v3.18+) পাওয়া যায়নি।', array( 'status' => 501 ) );
}
function hcapi_pay_who( WP_REST_Request $r ) {
	$k = hcapi_find_key( hcapi_extract_key( $r ) );
	return $k ? 'API: ' . $k['name'] : ( is_user_logged_in() ? wp_get_current_user()->display_name : 'API' );
}
/** trx / order_id → WC_Order[] (order_id থাকলে সেটাই) */
function hcapi_pay_orders( WP_REST_Request $r ) {
	if ( $r['order_id'] ) { $o = wc_get_order( (int) $r['order_id'] ); return $o ? array( $o ) : array(); }
	$trx = hitscam_trx_norm( (string) $r['trx'] ); if ( '' === $trx ) { return array(); }
	return wc_get_orders( array( 'limit' => 5, 'status' => array_keys( wc_get_order_statuses() ), 'meta_query' => array( array( 'key' => '_hc_trxid', 'value' => $trx ) ) ) ); // phpcs:ignore
}
function hcapi_pay_one( WP_REST_Request $r ) {
	$list = hcapi_pay_orders( $r );
	if ( ! $list ) { return new WP_Error( 'hcapi_404', 'এই TrxID/অর্ডারে কোনো অর্ডার পাওয়া যায়নি।', array( 'status' => 404 ) ); }
	if ( count( $list ) > 1 ) { return new WP_Error( 'hcapi_multi', 'একাধিক অর্ডারে এই TrxID আছে — order_id দিন: ' . implode( ', ', array_map( function ( $o ) { return $o->get_id(); }, $list ) ), array( 'status' => 409 ) ); }
	$o = $list[0];
	if ( '' === (string) $o->get_meta( '_hc_trxid' ) ) { return new WP_Error( 'hcapi_notrx', 'এই অর্ডারে TrxID নেই।', array( 'status' => 422 ) ); }
	return $o;
}
add_action( 'rest_api_init', function () {
	hcapi_route( '/payments/check', 'GET,POST', 'payments:read', function ( $r ) {
		if ( is_wp_error( $e = hcapi_pay_ready() ) ) { return $e; }
		$m = sanitize_key( (string) $r['method'] ); if ( ! in_array( $m, array( 'bkash', 'nagad' ), true ) ) { $m = ''; }
		$v = hitscam_trx_verify( (string) $r['trx'], $m, (float) $r['amount'] );
		return array( 'trx' => $v['trx'], 'status' => $v['status'], 'verified' => 'verified' === $v['status'] && ! $v['used'], 'source' => $v['src'], 'amount' => $v['amount'], 'sender' => $v['from'], 'time' => $v['at'], 'used_in_orders' => $v['used'], 'message' => $v['msg'] );
	} );
	hcapi_route( '/payments/pending', 'GET', 'payments:read', function ( $r ) {
		if ( is_wp_error( $e = hcapi_pay_ready() ) ) { return $e; }
		$per = min( 100, max( 1, (int) ( $r['per_page'] ?: 20 ) ) ); $out = array();
		foreach ( wc_get_orders( array( 'limit' => $per, 'status' => array( 'on-hold', 'pending' ), 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => array( array( 'key' => '_hc_trxid', 'compare' => '!=', 'value' => '' ) ) ) ) as $o ) { // phpcs:ignore
			if ( is_array( $o->get_meta( '_hc_trx_acc' ) ) ) { continue; }
			$c = $o->get_meta( '_hc_trx_chk' ); list( $adv ) = hitscam_ol_adv_due( $o );
			$out[] = array( 'order_id' => $o->get_id(), 'number' => $o->get_order_number(), 'status' => $o->get_status(), 'trx' => (string) $o->get_meta( '_hc_trxid' ), 'method' => (string) $o->get_meta( '_hc_pay_method' ), 'expected_amount' => $adv > 0 ? (float) $adv : (float) $o->get_total(), 'check' => is_array( $c ) ? ( $c['status'] ?? '' ) : '', 'phone' => $o->get_billing_phone() );
		}
		return $out;
	} );
	hcapi_route( '/payments/confirm', 'POST', 'payments:write', function ( $r ) {
		if ( is_wp_error( $e = hcapi_pay_ready() ) ) { return $e; }
		$o = hcapi_pay_one( $r ); if ( is_wp_error( $o ) ) { return $o; }
		$force = filter_var( $r['force'], FILTER_VALIDATE_BOOLEAN ); $chk = null;
		if ( ! $force ) {
			$chk = hitscam_trx_apply( $o );
			if ( ! $chk || 'verified' !== $chk['status'] || $chk['used'] ) { return new WP_Error( 'hcapi_unverified', 'TrxID যাচাই হয়নি: ' . ( $chk['msg'] ?? '' ), array( 'status' => 422, 'check' => $chk ) ); }
		}
		hitscam_trx_decide( $o, 'accept', 'api', hcapi_pay_who( $r ) ); $o = wc_get_order( $o->get_id() );
		return array( 'order_id' => $o->get_id(), 'accepted' => true, 'order_status' => $o->get_status(), 'forced' => $force, 'check' => $chk ? array( 'status' => $chk['status'], 'amount' => $chk['amount'], 'source' => $chk['src'] ) : null );
	} );
	hcapi_route( '/payments/reject', 'POST', 'payments:write', function ( $r ) {
		if ( is_wp_error( $e = hcapi_pay_ready() ) ) { return $e; }
		$o = hcapi_pay_one( $r ); if ( is_wp_error( $o ) ) { return $o; }
		hitscam_trx_decide( $o, 'reject', 'api', hcapi_pay_who( $r ) ); $o = wc_get_order( $o->get_id() );
		return array( 'order_id' => $o->get_id(), 'rejected' => true, 'order_status' => $o->get_status() );
	} );
} );
