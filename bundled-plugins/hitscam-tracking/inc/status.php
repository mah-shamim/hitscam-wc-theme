<?php
/**
 * Meta Purchase — অর্ডার নির্দিষ্ট স্ট্যাটাসে (ডিফল্ট: Completed) পৌঁছালে Conversions API দিয়ে।
 * চেকআউটের সময় fbp/fbc/IP/UA সেভ হয়, যাতে পরে (অ্যাডমিন থেকে স্ট্যাটাস বদলালেও) বিজ্ঞাপনের সাথে ম্যাচ করে।
 */
defined( 'ABSPATH' ) || exit;

/** GA4 কুকি থেকে client_id (GA1.1.XXXX.YYYY → XXXX.YYYY) ও session_id */
function hctrk_ga_client_id() {
	$c = sanitize_text_field( wp_unslash( $_COOKIE['_ga'] ?? '' ) );
	return preg_match( '/^GA\d\.\d\.(\d+\.\d+)$/', $c, $m ) ? $m[1] : '';
}
function hctrk_ga_session_id() {
	$id = strtoupper( (string) hctrk_opt( 'google', 'ga4_id' ) ); if ( 0 !== strpos( $id, 'G-' ) ) { return ''; }
	$c = sanitize_text_field( wp_unslash( $_COOKIE[ '_ga_' . substr( $id, 2 ) ] ?? '' ) );
	if ( preg_match( '/^GS\d\.\d\.s(\d+)/', $c, $m ) || preg_match( '/^GS\d\.\d\.(\d+)\./', $c, $m ) ) { return $m[1]; }
	return '';
}

/** ক্লিক-আইডি → প্ল্যাটফর্ম */
function hctrk_click_map() {
	return array( 'fbclid' => 'meta', 'gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'ttclid' => 'tiktok', 'epik' => 'pinterest', 'ScCid' => 'snapchat', 'twclid' => 'x', 'li_fat_id' => 'linkedin' );
}
function hctrk_utm_platform( $src ) {
	$src = strtolower( trim( (string) $src ) );
	$m = array( 'facebook' => 'meta', 'fb' => 'meta', 'instagram' => 'meta', 'ig' => 'meta', 'meta' => 'meta', 'google' => 'google', 'adwords' => 'google', 'youtube' => 'google', 'tiktok' => 'tiktok', 'pinterest' => 'pinterest', 'snapchat' => 'snapchat', 'twitter' => 'x', 'x' => 'x', 'linkedin' => 'linkedin' );
	return $m[ $src ] ?? '';
}
/** বিজ্ঞাপনের ক্লিক-আইডি: ল্যান্ডিং URL থেকে কুকিতে রাখি (৯০ দিন, সর্বশেষ ক্লিক = _last), চেকআউটে পড়ি */
add_action( 'init', function () {
	if ( is_admin() || headers_sent() ) { return; }
	$got = array(); $last = '';
	foreach ( hctrk_click_map() as $k => $plat ) { if ( ! empty( $_GET[ $k ] ) ) { $got[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); $last = $plat; } } // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $last && ! empty( $_GET['utm_source'] ) ) { $last = hctrk_utm_platform( sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) ); } // phpcs:ignore WordPress.Security.NonceVerification
	if ( $got || $last ) {
		if ( $last ) { $got['_last'] = $last; }
		setcookie( 'hctrk_clk', wp_json_encode( array_merge( hctrk_click_ids(), $got ) ), time() + 90 * DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), false );
	}
} );
function hctrk_click_ids() {
	$c = json_decode( sanitize_text_field( wp_unslash( $_COOKIE['hctrk_clk'] ?? '' ) ), true );
	$o = array();
	foreach ( (array) $c as $k => $v ) { if ( is_string( $v ) && preg_match( '/^[A-Za-z0-9_\-\.]{2,200}$/', $v ) && ( '_last' === $k || isset( hctrk_click_map()[ $k ] ) ) ) { $o[ $k ] = $v; } }
	foreach ( array( '_ttp' => 'ttp', '_epik' => 'epik', '_scid' => 'scid' ) as $ck => $k ) { if ( empty( $o[ $k ] ) && ! empty( $_COOKIE[ $ck ] ) ) { $o[ $k ] = sanitize_text_field( wp_unslash( $_COOKIE[ $ck ] ) ); } }
	return $o;
}
/** অর্ডার কোন বিজ্ঞাপন-প্ল্যাটফর্ম থেকে এসেছে (সর্বশেষ ক্লিক); না পেলে '' */
function hctrk_detect_source() {
	$c = hctrk_click_ids();
	if ( ! empty( $c['_last'] ) ) { return $c['_last']; }
	foreach ( hctrk_click_map() as $k => $plat ) { if ( ! empty( $c[ $k ] ) ) { return $plat; } }
	if ( ! empty( $_COOKIE['_fbc'] ) ) { return 'meta'; }
	return '';
}
/** রাউটিং: এই অর্ডারের Purchase এই প্ল্যাটফর্মে যাবে কি? (ডিফল্ট: শুধু যে প্ল্যাটফর্ম থেকে অর্ডার এসেছে সেখানে) */
function hctrk_route_allows( $order, $platform ) {
	$a = hctrk_opt( 'general' );
	if ( 'all' === ( $a['routing'] ?? 'source' ) ) { return true; }
	$st  = (array) $order->get_meta( '_hctrk_ud' ); $src = $st['src'] ?? '';
	if ( '' === $src ) { return 'all' === ( $a['unattributed'] ?? 'none' ); }
	if ( 'webhook' === $platform ) { return true; } // ওয়েবহুক সোর্সসহ পায়, নিজে রাউট করবে
	return $src === $platform;
}

/** অর্ডার দেওয়ার মুহূর্তে ব্রাউজারের ম্যাচিং ডেটা সেভ */
add_action( 'woocommerce_checkout_order_processed', function ( $order_id ) {
	$o = wc_get_order( $order_id ); if ( ! $o ) { return; }
	$ud = hctrk_capi_user_data( 0 );
	$o->update_meta_data( '_hctrk_ud', array(
		'fbp' => $ud['fbp'] ?? '', 'fbc' => $ud['fbc'] ?? '', 'ip' => $ud['client_ip_address'] ?? '', 'ua' => $ud['client_user_agent'] ?? '',
		'clk' => hctrk_click_ids(), 'src' => hctrk_detect_source(), 'ga_cid' => hctrk_ga_client_id(), 'ga_sid' => hctrk_ga_session_id(),
		'skip' => hctrk_skip() ? 1 : 0, 'consent' => hctrk_has_consent() ? 1 : 0, 'url' => ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ),
	) );
	$o->save_meta_data();
}, 5 );

function hctrk_meta_purchase_for_order( $order ) {
	$m = hctrk_opt( 'meta' );
	if ( ! $m['enabled'] || ! $m['pixel_id'] || ! $m['capi'] || ! $m['token'] || empty( $m['events']['purchase'] ) ) { return; }
	if ( $order->get_meta( '_hctrk_meta_purchased' ) || ! hctrk_route_allows( $order, 'meta' ) ) { return; }
	$st = (array) $order->get_meta( '_hctrk_ud' );
	if ( ! empty( $st['skip'] ) || ( hctrk_opt( 'general', 'require_consent' ) && empty( $st['consent'] ) ) ) { return; }

	$fmt = $m['content_id']; $items = array();
	foreach ( $order->get_items() as $oi ) { if ( $pr = $oi->get_product() ) { $items[] = hctrk_item( $pr, $oi->get_quantity(), $fmt ); } }
	$raw = hctrk_user_data_raw( $order ); $ud = array();
	foreach ( array( 'em', 'ph', 'fn', 'ln', 'ct', 'country' ) as $k ) { if ( ! empty( $raw[ $k ] ) ) { $ud[ $k ] = array( hctrk_hash( $raw[ $k ] ) ); } }
	if ( $order->get_customer_id() ) { $ud['external_id'] = array( hctrk_hash( $order->get_customer_id() ) ); }
	if ( ! empty( $st['ip'] ) ) { $ud['client_ip_address'] = $st['ip']; }
	if ( ! empty( $st['ua'] ) ) { $ud['client_user_agent'] = $st['ua']; }
	if ( ! empty( $st['fbp'] ) ) { $ud['fbp'] = $st['fbp']; }
	if ( ! empty( $st['fbc'] ) ) { $ud['fbc'] = $st['fbc']; }

	global $hctrk_capi_buf; $hctrk_capi_buf = $hctrk_capi_buf ?: array();
	$hctrk_capi_buf[] = array(
		'event_name' => 'Purchase', 'event_time' => time(), 'event_id' => 'purchase_' . $order->get_id(),
		'event_source_url' => ! empty( $st['url'] ) ? $st['url'] : home_url( '/' ), 'action_source' => 'website', 'user_data' => $ud,
		'custom_data' => (object) array_merge( hctrk_meta_contents( $items ), array( 'num_items' => $order->get_item_count(), 'value' => (float) $order->get_total(), 'currency' => $order->get_currency(), 'order_id' => (string) $order->get_order_number() ) ),
	);
	$order->update_meta_data( '_hctrk_meta_purchased', time() ); $order->save_meta_data();
	$order->add_order_note( 'HitsCam Tracking: Facebook Purchase পাঠানো হয়েছে (স্ট্যাটাস: ' . wc_get_order_status_name( $order->get_status() ) . ').' );
}

/** GA4 Measurement Protocol — সার্ভার-সাইড purchase (GA4 + GTM-এর GA4 ট্যাগের জন্য) */
function hctrk_ga_purchase_for_order( $order ) {
	$g = hctrk_opt( 'google' );
	if ( ! $g['enabled'] || 0 !== strpos( strtoupper( (string) $g['ga4_id'] ), 'G-' ) || ! $g['api_secret'] || empty( $g['events']['purchase'] ) ) { return; }
	if ( $order->get_meta( '_hctrk_ga_purchased' ) || ! hctrk_route_allows( $order, 'google' ) ) { return; }
	$st = (array) $order->get_meta( '_hctrk_ud' );
	if ( ! empty( $st['skip'] ) || ( hctrk_opt( 'general', 'require_consent' ) && empty( $st['consent'] ) ) ) { return; }
	$items = array();
	foreach ( $order->get_items() as $oi ) { if ( $pr = $oi->get_product() ) { $items[] = hctrk_item( $pr, $oi->get_quantity(), $g['item_id'] ); } }
	$params = array(
		'transaction_id' => (string) $order->get_order_number(), 'value' => (float) $order->get_total(), 'tax' => (float) $order->get_total_tax(), 'shipping' => (float) $order->get_shipping_total(),
		'currency' => $order->get_currency(), 'coupon' => implode( ',', $order->get_coupon_codes() ), 'items' => hctrk_items_payload( $items ), 'engagement_time_msec' => 1,
	);
	if ( ! empty( $st['ga_sid'] ) ) { $params['session_id'] = $st['ga_sid']; }
	$cid  = ! empty( $st['ga_cid'] ) ? $st['ga_cid'] : sprintf( '%u.%u', crc32( 'hc' . $order->get_id() ), $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time() );
	$body = array( 'client_id' => $cid, 'events' => array( array( 'name' => 'purchase', 'params' => $params ) ) );
	if ( $order->get_customer_id() ) { $body['user_id'] = (string) $order->get_customer_id(); }
	$url = add_query_arg( array( 'measurement_id' => $g['ga4_id'], 'api_secret' => $g['api_secret'] ), 'https://www.google-analytics.com/mp/collect' );
	$r = wp_remote_post( $url, array( 'timeout' => 5, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
	if ( is_wp_error( $r ) ) { hctrk_log( 'mp', 'ga4', 'purchase', 'error', $r->get_error_message() ); return; }
	$code = wp_remote_retrieve_response_code( $r );
	hctrk_log( 'mp', 'ga4', 'purchase', ( $code >= 200 && $code < 300 ) ? 'ok' : 'error', 'HTTP ' . $code . ' order ' . $order->get_id() );
	if ( $code >= 200 && $code < 300 ) {
		$order->update_meta_data( '_hctrk_ga_purchased', time() ); $order->save_meta_data();
		$order->add_order_note( 'HitsCam Tracking: GA4 Purchase পাঠানো হয়েছে (স্ট্যাটাস: ' . wc_get_order_status_name( $order->get_status() ) . ').' );
	}
}

add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( $to !== hctrk_opt( 'general', 'purchase_status' ) ) { return; }
	if ( 'status' === hctrk_opt( 'meta', 'purchase_when' ) ) { hctrk_meta_purchase_for_order( $order ); }
	if ( 'status' === hctrk_opt( 'google', 'purchase_when' ) ) { hctrk_ga_purchase_for_order( $order ); }
}, 20, 4 );
