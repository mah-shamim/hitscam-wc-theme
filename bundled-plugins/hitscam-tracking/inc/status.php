<?php
/**
 * Meta Purchase — অর্ডার নির্দিষ্ট স্ট্যাটাসে (ডিফল্ট: Completed) পৌঁছালে Conversions API দিয়ে।
 * চেকআউটের সময় fbp/fbc/IP/UA সেভ হয়, যাতে পরে (অ্যাডমিন থেকে স্ট্যাটাস বদলালেও) বিজ্ঞাপনের সাথে ম্যাচ করে।
 */
defined( 'ABSPATH' ) || exit;

/** অর্ডার দেওয়ার মুহূর্তে ব্রাউজারের ম্যাচিং ডেটা সেভ */
add_action( 'woocommerce_checkout_order_processed', function ( $order_id ) {
	$o = wc_get_order( $order_id ); if ( ! $o ) { return; }
	$ud = hctrk_capi_user_data( 0 );
	$o->update_meta_data( '_hctrk_ud', array(
		'fbp' => $ud['fbp'] ?? '', 'fbc' => $ud['fbc'] ?? '', 'ip' => $ud['client_ip_address'] ?? '', 'ua' => $ud['client_user_agent'] ?? '',
		'skip' => hctrk_skip() ? 1 : 0, 'consent' => hctrk_has_consent() ? 1 : 0, 'url' => ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ),
	) );
	$o->save_meta_data();
}, 5 );

function hctrk_meta_purchase_for_order( $order ) {
	$m = hctrk_opt( 'meta' );
	if ( ! $m['enabled'] || ! $m['pixel_id'] || ! $m['capi'] || ! $m['token'] || empty( $m['events']['purchase'] ) ) { return; }
	if ( $order->get_meta( '_hctrk_meta_purchased' ) ) { return; }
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

add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( 'status' !== hctrk_opt( 'meta', 'purchase_when' ) || $to !== hctrk_opt( 'meta', 'purchase_status' ) ) { return; }
	hctrk_meta_purchase_for_order( $order );
}, 20, 4 );
