<?php
/**
 * অন্যান্য সোশ্যাল/অ্যাড প্ল্যাটফর্ম — সার্ভার-সাইড Purchase, শুধু নির্ধারিত স্ট্যাটাসে (ডিফল্ট Completed)।
 * TikTok Events API, Pinterest Conversions API, জেনেরিক ওয়েবহুক, এবং ডেভেলপারদের জন্য অ্যাকশন হুক।
 */
defined( 'ABSPATH' ) || exit;

function hctrk_ads_post( $platform, $url, $args, $order, $ok_check = null ) {
	$r = wp_remote_post( $url, array_merge( array( 'timeout' => 6 ), $args ) );
	if ( is_wp_error( $r ) ) { hctrk_log( 'api', $platform, 'purchase', 'error', str_replace( (string) ( $args['_tok'] ?? '~' ), '***', $r->get_error_message() ) ); return false; }
	$code = wp_remote_retrieve_response_code( $r ); $ok = $code >= 200 && $code < 300;
	hctrk_log( 'api', $platform, 'purchase', $ok ? 'ok' : 'error', 'HTTP ' . $code . ' order ' . $order->get_id() . ( $ok ? '' : ' ' . mb_substr( wp_remote_retrieve_body( $r ), 0, 200 ) ) );
	return $ok;
}

function hctrk_ads_for_order( $order ) {
	$a = hctrk_opt( 'ads' );
	if ( ! array_filter( array( $a['tiktok']['enabled'] && $a['tiktok']['pixel_id'] && $a['tiktok']['token'], $a['pinterest']['enabled'] && $a['pinterest']['account_id'] && $a['pinterest']['token'], $a['webhook']['enabled'] && $a['webhook']['url'] ) )
		&& ! has_action( 'hitscam_tracking_order_completed' ) ) { return; }
	$st = (array) $order->get_meta( '_hctrk_ud' );
	if ( ! empty( $st['skip'] ) || ( hctrk_opt( 'general', 'require_consent' ) && empty( $st['consent'] ) ) ) { return; }
	$fmt = hctrk_opt( 'meta', 'content_id' ); $items = array();
	foreach ( $order->get_items() as $oi ) { if ( $pr = $oi->get_product() ) { $items[] = hctrk_item( $pr, $oi->get_quantity(), $fmt ); } }
	$raw = hctrk_user_data_raw( $order ); $clk = (array) ( $st['clk'] ?? array() );
	$em  = ! empty( $raw['em'] ) ? hctrk_hash( $raw['em'] ) : ''; $ph = ! empty( $raw['ph'] ) ? hctrk_hash( $raw['ph'] ) : '';
	$total = (float) $order->get_total(); $cur = $order->get_currency(); $ts = time(); $oid = (string) $order->get_order_number();
	$ctx = compact( 'items', 'em', 'ph', 'clk', 'st', 'total', 'cur', 'oid' );
	$done = (array) $order->get_meta( '_hctrk_ads_done' ); $dirty = false;

	if ( $a['tiktok']['enabled'] && $a['tiktok']['pixel_id'] && $a['tiktok']['token'] && empty( $done['tiktok'] ) && hctrk_route_allows( $order, 'tiktok' ) ) {
		$user = array_filter( array( 'email' => $em, 'phone' => ! empty( $raw['ph'] ) ? hctrk_hash( '+' . ltrim( $raw['ph'], '+' ) ) : '', 'ttclid' => $clk['ttclid'] ?? '', 'ttp' => $clk['ttp'] ?? '', 'ip' => $st['ip'] ?? '', 'user_agent' => $st['ua'] ?? '', 'external_id' => $order->get_customer_id() ? hctrk_hash( $order->get_customer_id() ) : '' ) );
		$body = array( 'event_source' => 'web', 'event_source_id' => $a['tiktok']['pixel_id'], 'data' => array( array(
			'event' => 'CompletePayment', 'event_time' => $ts, 'event_id' => 'purchase_' . $order->get_id(), 'user' => $user, 'page' => array( 'url' => $st['url'] ?? home_url( '/' ) ),
			'properties' => array( 'currency' => $cur, 'value' => $total, 'order_id' => $oid, 'content_type' => 'product', 'contents' => array_map( fn( $i ) => array( 'content_id' => (string) $i['id'], 'content_name' => $i['name'], 'quantity' => $i['quantity'], 'price' => $i['price'] ), $items ) ),
		) ) );
		if ( $a['tiktok']['test_code'] ) { $body['test_event_code'] = $a['tiktok']['test_code']; }
		if ( hctrk_ads_post( 'tiktok', 'https://business-api.tiktok.com/open_api/v1.3/event/track/', array( '_tok' => $a['tiktok']['token'], 'headers' => array( 'Content-Type' => 'application/json', 'Access-Token' => $a['tiktok']['token'] ), 'body' => wp_json_encode( $body ) ), $order ) ) { $done['tiktok'] = $ts; $dirty = true; }
	}
	if ( $a['pinterest']['enabled'] && $a['pinterest']['account_id'] && $a['pinterest']['token'] && empty( $done['pinterest'] ) && hctrk_route_allows( $order, 'pinterest' ) ) {
		$ud = array_filter( array( 'em' => $em ? array( $em ) : array(), 'ph' => $ph ? array( $ph ) : array(), 'client_ip_address' => $st['ip'] ?? '', 'client_user_agent' => $st['ua'] ?? '', 'click_id' => $clk['epik'] ?? '' ) );
		$body = array( 'data' => array( array(
			'event_name' => 'checkout', 'action_source' => 'web', 'event_time' => $ts, 'event_id' => 'purchase_' . $order->get_id(), 'event_source_url' => $st['url'] ?? home_url( '/' ), 'user_data' => (object) $ud,
			'custom_data' => array( 'currency' => $cur, 'value' => number_format( $total, 2, '.', '' ), 'order_id' => $oid, 'num_items' => (int) $order->get_item_count(), 'content_ids' => array_map( fn( $i ) => (string) $i['id'], $items ),
				'contents' => array_map( fn( $i ) => array( 'id' => (string) $i['id'], 'item_price' => number_format( $i['price'], 2, '.', '' ), 'quantity' => $i['quantity'] ), $items ) ),
		) ) );
		$url = 'https://api.pinterest.com/v5/ad_accounts/' . rawurlencode( $a['pinterest']['account_id'] ) . '/events' . ( $a['pinterest']['test'] ? '?test=true' : '' );
		if ( hctrk_ads_post( 'pinterest', $url, array( '_tok' => $a['pinterest']['token'], 'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $a['pinterest']['token'] ), 'body' => wp_json_encode( $body ) ), $order ) ) { $done['pinterest'] = $ts; $dirty = true; }
	}
	if ( $a['webhook']['enabled'] && $a['webhook']['url'] && empty( $done['webhook'] ) && hctrk_route_allows( $order, 'webhook' ) ) {
		$body = wp_json_encode( array(
			'event' => $a['webhook']['event'], 'time' => $ts, 'event_id' => 'purchase_' . $order->get_id(), 'source' => $st['src'] ?? '',
			'order' => array( 'id' => $order->get_id(), 'number' => $oid, 'status' => $order->get_status(), 'total' => $total, 'subtotal' => (float) $order->get_subtotal(), 'shipping' => (float) $order->get_shipping_total(), 'tax' => (float) $order->get_total_tax(), 'currency' => $cur, 'coupons' => $order->get_coupon_codes(),
				'items' => array_map( fn( $i ) => array( 'id' => $i['id'], 'sku' => $i['sku'], 'name' => $i['name'], 'category' => $i['category'], 'quantity' => $i['quantity'], 'price' => $i['price'] ), $items ) ),
			'user' => array( 'email_sha256' => $em, 'phone_sha256' => $ph, 'external_id' => $order->get_customer_id() ? (string) $order->get_customer_id() : '' ),
			'tracking' => array( 'ip' => $st['ip'] ?? '', 'user_agent' => $st['ua'] ?? '', 'url' => $st['url'] ?? '', 'fbp' => $st['fbp'] ?? '', 'fbc' => $st['fbc'] ?? '', 'ga_client_id' => $st['ga_cid'] ?? '', 'click_ids' => $clk ),
		) );
		$h = array( 'Content-Type' => 'application/json' );
		if ( $a['webhook']['secret'] ) { $h['X-HitsCam-Signature'] = hash_hmac( 'sha256', $body, $a['webhook']['secret'] ); }
		if ( hctrk_ads_post( 'webhook', $a['webhook']['url'], array( 'headers' => $h, 'body' => $body ), $order ) ) { $done['webhook'] = $ts; $dirty = true; }
	}
	if ( $dirty ) {
		$order->update_meta_data( '_hctrk_ads_done', $done ); $order->save_meta_data();
		$order->add_order_note( 'HitsCam Tracking: Purchase পাঠানো হয়েছে — ' . implode( ', ', array_keys( $done ) ) . '.' );
	}
	$ctx['source'] = $st['src'] ?? '';
	do_action( 'hitscam_tracking_order_completed', $order, $ctx );
}

add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( $to === hctrk_opt( 'general', 'purchase_status' ) ) { hctrk_ads_for_order( $order ); }
}, 25, 4 );
