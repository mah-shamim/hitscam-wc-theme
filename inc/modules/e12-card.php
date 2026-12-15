<?php
/**
 * প্রোডাক্ট কার্ড: মোট স্টক ও রিভিউ স্টারের ডিফল্ট + প্রতি-পণ্য সেটিং (v3.1.2)।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** গ্লোবাল ডিফল্ট */
function hitscam_card_cfg() {
	return wp_parse_args( (array) get_option( 'hitscam_card_cfg', array() ), array(
		'stock'      => 1, // কার্ডে স্টক দেখাও
		'stock_mode' => 'total', // total = "মোট স্টক: N", status = "স্টকে আছে"
		'rating'     => 1, // কার্ডে রিভিউ স্টার দেখাও
		'zero'       => 1, // রিভিউ না থাকলে ফাঁকা স্টার + (০) দেখাও
		'sold_st'    => array(), // ফাঁকা = সব স্ট্যাটাস
		'def_sold'   => 0, // আসল বিক্রি ০ হলে ডিফল্ট টোটাল সেলস
		'def_rating' => 0, // আসল রিভিউ না থাকলে ডিফল্ট স্টার (০ = নেই)
		'def_reviews' => 0,
	) );
}

/** মোট স্টক সংখ্যা: ওভাররাইড > নিজের স্টক > ভ্যারিয়েশনের যোগফল > null */
function hitscam_card_total_stock( WC_Product $p ) {
	$o = get_post_meta( $p->get_id(), '_hc_card_stock', true );
	if ( '' !== $o && is_numeric( $o ) ) { return max( 0, (int) $o ); }
	if ( $p->managing_stock() && null !== $p->get_stock_quantity() ) { return max( 0, (int) $p->get_stock_quantity() ); }
	if ( $p->is_type( 'variable' ) || $p->is_type( 'grouped' ) ) {
		$sum = 0; $any = false;
		foreach ( $p->get_children() as $cid ) {
			$c = wc_get_product( $cid );
			if ( $c && $c->managing_stock() && null !== $c->get_stock_quantity() ) { $sum += max( 0, (int) $c->get_stock_quantity() ); $any = true; }
		}
		if ( $any ) { return $sum; }
	}
	return null;
}

/** কার্ডের স্টক লাইন */
function hitscam_card_stock_html( WC_Product $p ) {
	$cfg = hitscam_card_cfg();
	if ( '1' === get_post_meta( $p->get_id(), '_hc_card_nostock', true ) || ( ! $cfg['stock'] && '' === get_post_meta( $p->get_id(), '_hc_card_stock', true ) ) ) { return ''; }
	if ( ! $p->is_in_stock() ) { return '<div class="stock out"><i class="bi bi-x-circle"></i> স্টক শেষ</div>'; }
	$n = ( 'total' === $cfg['stock_mode'] || '' !== get_post_meta( $p->get_id(), '_hc_card_stock', true ) ) ? hitscam_card_total_stock( $p ) : null;
	if ( null === $n ) { return hitscam_stock_html( $p ); }
	$low = $n <= (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	return '<div class="stock ' . ( $low ? 'low' : 'ok' ) . '"><i class="bi ' . ( $low ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill' ) . '"></i> মোট স্টক: ' . esc_html( hitscam_bn_digits( $n ) ) . 'টি</div>';
}

/** টোটাল সেলস গণনার স্ট্যাটাস তালিকা (স্লাগ, 'wc-' সহ; ড্রাফটও) */
function hitscam_card_all_statuses() {
	$all = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
	$all['checkout-draft'] = 'Draft';
	$all['draft']          = 'Draft (পোস্ট)';
	return $all;
}
function hitscam_card_sold_statuses() {
	$sel = (array) hitscam_card_cfg()['sold_st'];
	$all = array_keys( hitscam_card_all_statuses() );
	return $sel ? array_values( array_intersect( $all, $sel ) ) : $all;
}

/** পণ্য-ভিত্তিক মোট অর্ডার সংখ্যা (নির্বাচিত সব স্ট্যাটাসের অর্ডার; ভ্যারিয়েশন প্যারেন্ট পণ্যে ধরা হয়) */
function hitscam_card_order_count( $pid ) {
	$pid = (int) $pid; $st = hitscam_card_sold_statuses();
	if ( ! $st ) { return 0; }
	$ck = 'hc_oc_' . $pid . '_' . md5( implode( ',', $st ) ); $v = get_transient( $ck );
	if ( false !== $v ) { return (int) $v; }
	global $wpdb;
	$in  = implode( ',', array_fill( 0, count( $st ), '%s' ) );
	$hp  = $wpdb->prefix . 'wc_orders';
	$use_hpos = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hp ) ) === $hp && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	$n = 0;
	if ( $use_hpos ) {
		$q = $wpdb->prepare( "SELECT COUNT(DISTINCT i.order_id) FROM {$wpdb->prefix}woocommerce_order_items i JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key = '_product_id' AND m.meta_value = %d JOIN {$hp} o ON o.id = i.order_id WHERE i.order_item_type = 'line_item' AND o.status IN ($in)", array_merge( array( $pid ), $st ) ); // phpcs:ignore
		$n = (int) $wpdb->get_var( $q ); // phpcs:ignore
	}
	if ( ! $use_hpos || ! $n ) { // পোস্ট-ভিত্তিক স্টোরেজ (বা HPOS-এ সিঙ্ক বাকি)
		$q = $wpdb->prepare( "SELECT COUNT(DISTINCT i.order_id) FROM {$wpdb->prefix}woocommerce_order_items i JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key = '_product_id' AND m.meta_value = %d JOIN {$wpdb->posts} p ON p.ID = i.order_id WHERE i.order_item_type = 'line_item' AND p.post_status IN ($in)", array_merge( array( $pid ), $st ) ); // phpcs:ignore
		$n = max( $n, (int) $wpdb->get_var( $q ) ); // phpcs:ignore
	}
	set_transient( $ck, $n, 10 * MINUTE_IN_SECONDS );
	return $n;
}

/** টোটাল সেলস = ডিফল্ট (পণ্যের, না থাকলে গ্লোবাল) + নির্বাচিত স্ট্যাটাসের মোট অর্ডার */
function hitscam_card_sold( WC_Product $p ) {
	$d = get_post_meta( $p->get_id(), '_hc_def_sold', true );
	$d = '' !== $d ? max( 0, (int) $d ) : (int) hitscam_card_cfg()['def_sold'];
	return $d + hitscam_card_order_count( $p->get_id() );
}

/** রিভিউ [গড়, সংখ্যা]: আসল > পণ্যের ডিফল্ট > গ্লোবাল ডিফল্ট */
function hitscam_card_rating_vals( WC_Product $p ) {
	$cnt = (int) $p->get_review_count();
	if ( $cnt > 0 ) { return array( (float) $p->get_average_rating(), $cnt ); }
	$cfg = hitscam_card_cfg(); $r = get_post_meta( $p->get_id(), '_hc_def_rating', true );
	if ( '' !== $r && (float) $r > 0 ) { return array( min( 5, (float) $r ), max( 0, (int) get_post_meta( $p->get_id(), '_hc_def_reviews', true ) ) ); }
	if ( (float) $cfg['def_rating'] > 0 ) { return array( min( 5, (float) $cfg['def_rating'] ), max( 0, (int) $cfg['def_reviews'] ) ); }
	return array( 0.0, 0 );
}

/** কার্ডের রিভিউ স্টার */
function hitscam_card_rating_html( WC_Product $p ) {
	$cfg = hitscam_card_cfg(); list( $avg, $cnt ) = hitscam_card_rating_vals( $p );
	if ( '1' === get_post_meta( $p->get_id(), '_hc_card_norate', true ) || ! $cfg['rating'] ) { return ''; }
	if ( $avg <= 0 && ! $cfg['zero'] ) { return ''; }
	$stars = '<span class="hc-stars" role="img" aria-label="' . esc_attr( sprintf( '%s / 5', number_format_i18n( $avg, 1 ) ) ) . '" title="' . esc_attr( number_format_i18n( $avg, 1 ) ) . '">';
	for ( $i = 1; $i <= 5; $i++ ) {
		$stars .= '<i class="bi ' . ( $avg >= $i - 0.25 ? 'bi-star-fill' : ( $avg >= $i - 0.75 ? 'bi-star-half' : 'bi-star' ) ) . '"></i>';
	}
	$stars .= '</span>';
	return $stars . ' <span class="text-muted">(' . esc_html( hitscam_bn_digits( $cnt ) ) . ')</span>';
}

// প্রতি-পণ্য ফিল্ড
add_action( 'woocommerce_product_options_general_product_data', function () {
	echo '<div class="options_group"><p class="form-field"><strong>HitsCam কার্ড</strong></p>';
	woocommerce_wp_text_input( array( 'id' => '_hc_card_stock', 'label' => 'কার্ডে মোট স্টক', 'type' => 'number', 'custom_attributes' => array( 'min' => 0 ), 'desc_tip' => true, 'description' => 'ফাঁকা = আসল স্টক (WooCommerce) দেখাবে। সংখ্যা দিলে কার্ডে "মোট স্টক: N টি" দেখাবে।' ) );
	woocommerce_wp_text_input( array( 'id' => '_hc_def_sold', 'label' => 'ডিফল্ট টোটাল সেলস (বেস)', 'type' => 'number', 'custom_attributes' => array( 'min' => 0 ), 'desc_tip' => true, 'description' => 'এটা বেস সংখ্যা; কার্ডে = এই সংখ্যা + এই পণ্যের মোট অর্ডার। ফাঁকা = গ্লোবাল ডিফল্ট।' ) );
	woocommerce_wp_text_input( array( 'id' => '_hc_def_rating', 'label' => 'ডিফল্ট রিভিউ স্টার (০–৫)', 'type' => 'number', 'custom_attributes' => array( 'min' => 0, 'max' => 5, 'step' => '0.1' ), 'desc_tip' => true, 'description' => 'আসল রিভিউ না থাকলে কার্ডে এই স্টার দেখাবে। ফাঁকা/০ = গ্লোবাল ডিফল্ট। আসল রিভিউ এলে সেটাই দেখাবে।' ) );
	woocommerce_wp_text_input( array( 'id' => '_hc_def_reviews', 'label' => 'ডিফল্ট মোট রিভিউ সংখ্যা', 'type' => 'number', 'custom_attributes' => array( 'min' => 0 ) ) );
	woocommerce_wp_checkbox( array( 'id' => '_hc_card_nostock', 'label' => 'স্টক লুকান', 'description' => 'এই পণ্যের কার্ডে স্টক লাইন দেখাবে না' ) );
	woocommerce_wp_checkbox( array( 'id' => '_hc_card_norate', 'label' => 'রিভিউ স্টার লুকান', 'description' => 'এই পণ্যের কার্ডে স্টার/রিভিউ সংখ্যা দেখাবে না' ) );
	echo '</div>';
} );
add_action( 'woocommerce_process_product_meta', function ( $id ) {
	$v = isset( $_POST['_hc_card_stock'] ) ? sanitize_text_field( wp_unslash( $_POST['_hc_card_stock'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	update_post_meta( $id, '_hc_card_stock', '' === $v ? '' : max( 0, (int) $v ) );
	foreach ( array( '_hc_def_sold', '_hc_def_reviews' ) as $k ) { $x = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; update_post_meta( $id, $k, '' === $x ? '' : max( 0, (int) $x ) ); } // phpcs:ignore WordPress.Security.NonceVerification
	$x = isset( $_POST['_hc_def_rating'] ) ? sanitize_text_field( wp_unslash( $_POST['_hc_def_rating'] ) ) : ''; update_post_meta( $id, '_hc_def_rating', '' === $x ? '' : max( 0, min( 5, round( (float) $x, 1 ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	update_post_meta( $id, '_hc_card_nostock', isset( $_POST['_hc_card_nostock'] ) ? '1' : '0' ); // phpcs:ignore WordPress.Security.NonceVerification
	update_post_meta( $id, '_hc_card_norate', isset( $_POST['_hc_card_norate'] ) ? '1' : '0' ); // phpcs:ignore WordPress.Security.NonceVerification
} );

// গ্লোবাল সেটিং পেজ
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'প্রোডাক্ট কার্ড', 'প্রোডাক্ট কার্ড', 'manage_woocommerce', 'hitscam-card', 'hitscam_card_admin' );
}, 30 );
function hitscam_card_admin() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
	if ( isset( $_POST['hc_card_save'] ) && check_admin_referer( 'hc_card' ) ) {
		update_option( 'hitscam_card_cfg', array(
			'stock'      => empty( $_POST['stock'] ) ? 0 : 1,
			'stock_mode' => ( $_POST['stock_mode'] ?? '' ) === 'status' ? 'status' : 'total',
			'rating'     => empty( $_POST['rating'] ) ? 0 : 1,
			'zero'       => empty( $_POST['zero'] ) ? 0 : 1,
			'sold_st'    => array_values( array_filter( array_map( 'sanitize_key', (array) ( $_POST['sold_st'] ?? array() ) ) ) ),
			'def_sold'   => absint( $_POST['def_sold'] ?? 0 ),
			'def_rating' => max( 0, min( 5, round( (float) ( $_POST['def_rating'] ?? 0 ), 1 ) ) ),
			'def_reviews' => absint( $_POST['def_reviews'] ?? 0 ),
		) );
		echo '<div class="notice notice-success"><p>সংরক্ষিত হয়েছে।</p></div>';
	}
	$c = hitscam_card_cfg();
	echo '<div class="wrap"><h1>প্রোডাক্ট কার্ড — স্টক ও রিভিউ</h1><form method="post">'; wp_nonce_field( 'hc_card' );
	echo '<table class="form-table">';
	echo '<tr><th>স্টক লাইন</th><td><label><input type="checkbox" name="stock" value="1"' . checked( $c['stock'], 1, false ) . '> কার্ডে স্টক দেখাও</label><br>';
	echo '<label>ধরন <select name="stock_mode"><option value="total"' . selected( $c['stock_mode'], 'total', false ) . '>মোট স্টক: N টি (স্টক ম্যানেজ করা থাকলে)</option><option value="status"' . selected( $c['stock_mode'], 'status', false ) . '>শুধু "স্টকে আছে"</option></select></label></td></tr>';
	echo '<tr><th>রিভিউ স্টার</th><td><label><input type="checkbox" name="rating" value="1"' . checked( $c['rating'], 1, false ) . '> কার্ডে স্টার ও মোট রিভিউ সংখ্যা দেখাও</label><br>';
	echo '<label><input type="checkbox" name="zero" value="1"' . checked( $c['zero'], 1, false ) . '> রিভিউ না থাকলে ফাঁকা স্টার ও (০) দেখাও (ডিফল্ট)</label></td></tr>';
	echo '<tr><th>টোটাল সেলসে গোনা অর্ডার স্ট্যাটাস</th><td>';
	$sel = (array) $c['sold_st'];
	foreach ( hitscam_card_all_statuses() as $k => $lb ) { echo '<label style="display:inline-block;margin:0 14px 4px 0"><input type="checkbox" name="sold_st[]" value="' . esc_attr( $k ) . '"' . checked( ! $sel || in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $lb ) . '</label>'; }
	echo '<p class="description">কার্ডে টোটাল সেলস = ডিফল্ট বেস + এই স্ট্যাটাসগুলোর মোট অর্ডার (পণ্য-ভিত্তিক)। সব টিক থাকলে Processing, Completed, Cancelled, Ready To Ship, Shipped, Returned, Cancelled (Return), Draft সব গোনা হবে। বাদ দিতে আনটিক করুন।</p></td></tr>';
	echo '<tr><th>ডিফল্ট টোটাল সেলস</th><td><input type="number" min="0" name="def_sold" value="' . esc_attr( $c['def_sold'] ) . '"> <span class="description">বেস সংখ্যা: সব পণ্যের টোটাল সেলসে যোগ হবে (পণ্যে আলাদা দিলে সেটা)</span></td></tr>';
	echo '<tr><th>ডিফল্ট রিভিউ স্টার</th><td><input type="number" min="0" max="5" step="0.1" name="def_rating" value="' . esc_attr( $c['def_rating'] ) . '"> স্টার, মোট <input type="number" min="0" name="def_reviews" value="' . esc_attr( $c['def_reviews'] ) . '"> রিভিউ <span class="description">আসল রিভিউ না থাকলে দেখাবে (০ = নেই)। শুধু আপনার সত্যিকারের পূর্ববর্তী ফিডব্যাক অনুযায়ী দিন।</span></td></tr>';
	echo '</table><p class="description">প্রতিটি পণ্যের এডিট পেজে (General ট্যাব → "HitsCam কার্ড") আলাদাভাবে মোট স্টক বদলানো বা স্টক/স্টার লুকানো যায়। আসল বিক্রি/রিভিউ এলে ডিফল্টের বদলে সেটাই দেখায়।</p>';
	echo '<p><button class="button button-primary" name="hc_card_save" value="1">সংরক্ষণ</button></p></form></div>';
}

/** পণ্য পেজের রিভিউ লাইন: আইকন স্টার + (N রিভিউ); আসল রিভিউ না থাকলে ডিফল্ট (সেটিং থাকলে) */
function hitscam_pdp_rating_html( WC_Product $p ) {
	list( $avg, $cnt ) = hitscam_card_rating_vals( $p );
	$st = '<span class="hc-stars hc-stars-lg" role="img" aria-label="' . esc_attr( number_format_i18n( $avg, 1 ) . ' / 5' ) . '">';
	for ( $i = 1; $i <= 5; $i++ ) { $st .= '<i class="bi ' . ( $avg >= $i - 0.25 ? 'bi-star-fill' : ( $avg >= $i - 0.75 ? 'bi-star-half' : 'bi-star' ) ) . '"></i>'; }
	return $st . '</span> <span class="text-muted">(' . esc_html( hitscam_bn_digits( $cnt ) ) . ' রিভিউ)</span>';
}
