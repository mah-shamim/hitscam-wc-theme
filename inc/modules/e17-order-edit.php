<?php
/**
 * e17 — অর্ডারের আইটেম বদলানো (অ্যাডমিন) সবসময় চালু; অগ্রিম ঠিক থাকে, বাকি নিজে হিসাব হয়।
 * + ডিফল্ট ছবি (WooCommerce প্লেসহোল্ডার) = hitscam-logo
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** ডিফল্ট পণ্য ছবি */
add_filter( 'woocommerce_placeholder_img_src', function () { return HITSCAM_URI . '/assets/img/hitscam-logo.jpg'; } );

/** "This order is no longer editable" দূর: বাতিল/রিফান্ড/ফেইলড ছাড়া সব স্ট্যাটাসে এডিট চলে (সেটিংস → সাধারণ থেকে বন্ধ করা যায়) */
add_filter( 'wc_order_is_editable', function ( $editable, $order ) {
	if ( '1' !== get_option( 'hitscam_order_editable', '1' ) || $editable ) { return $editable; }
	return ! in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true );
}, 20, 2 );

add_action( 'admin_init', function () {
	register_setting( 'general', 'hitscam_order_editable', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; } ) );
	add_settings_field( 'hitscam_order_editable', 'HitsCam: অর্ডার এডিট', function () {
		echo '<input type="hidden" name="hitscam_order_editable" value="0"><label><input type="checkbox" name="hitscam_order_editable" value="1"' . checked( '1', get_option( 'hitscam_order_editable', '1' ), false ) . '> প্রসেসিং/কমপ্লিটসহ সব স্ট্যাটাসে অর্ডারের আইটেম যোগ/বাদ/বদলানো যাবে (বাতিল, রিফান্ড, ফেইলড বাদে)</label>';
	}, 'general' );
} );

/** আইটেম পুনর্হিসাবের পর: ম্যানুয়াল অ্যামাউন্ট-অ্যাডজাস্টমেন্ট রাখি, অগ্রিম অপরিবর্তিত, বাকি = টোটাল − অগ্রিম */
function hitscam_oe_refresh( $order ) {
	if ( ! $order instanceof WC_Order ) { return; }
	$adv = (float) $order->get_meta( '_hc_advance' );
	if ( $adv > 0 ) {
		$order->update_meta_data( '_hc_due', max( 0, (float) $order->get_total() - $adv ) );
	}
}
add_action( 'woocommerce_order_after_calculate_totals', function ( $and_taxes, $order ) {
	$adj = (float) $order->get_meta( '_hc_adj' ); // অর্ডার-লিস্টে হাতে বদলানো টোটালের পার্থক্য
	if ( $adj ) { $order->set_total( (float) $order->get_total() + $adj ); }
	hitscam_oe_refresh( $order );
}, 20, 2 );
add_action( 'woocommerce_saved_order_items', function ( $order_id ) {
	$o = wc_get_order( $order_id ); if ( ! $o ) { return; }
	$before = $o->get_meta( '_hc_due' ); hitscam_oe_refresh( $o );
	if ( $o->get_meta( '_hc_due' ) !== $before ) { $o->save(); }
}, 20 );

/** অর্ডার এডিট পেজের টোটালসে অগ্রিম ও বাকি দেখাই */
add_action( 'woocommerce_admin_order_totals_after_total', function ( $order_id ) {
	$o = wc_get_order( $order_id ); if ( ! $o ) { return; }
	$adv = (float) $o->get_meta( '_hc_advance' ); if ( $adv <= 0 ) { return; }
	$due = max( 0, (float) $o->get_total() - $adv );
	echo '<tr><td class="label">অগ্রিম (পেইড):</td><td width="1%"></td><td class="total">' . wc_price( $adv, array( 'currency' => $o->get_currency() ) ) . '</td></tr>'; // phpcs:ignore
	echo '<tr><td class="label"><strong>বাকি (ডেলিভারিতে):</strong></td><td width="1%"></td><td class="total"><strong>' . wc_price( $due, array( 'currency' => $o->get_currency() ) ) . '</strong></td></tr>'; // phpcs:ignore
} );

/** অর্ডার এডিট পেজ থেকে "Custom Fields" বক্স লুকাই (ফিল্টার hitscam_hide_order_customfields দিয়ে ফেরানো যায়) */
add_action( 'add_meta_boxes', function () {
	if ( ! apply_filters( 'hitscam_hide_order_customfields', true ) ) { return; }
	$scr = array( 'shop_order', 'woocommerce_page_wc-orders' );
	if ( function_exists( 'wc_get_page_screen_id' ) ) { $scr[] = wc_get_page_screen_id( 'shop-order' ); }
	foreach ( array_unique( $scr ) as $sc ) { remove_meta_box( 'postcustom', $sc, 'normal' ); }
}, 99 );
add_action( 'admin_head', function () {
	if ( apply_filters( 'hitscam_hide_order_customfields', true ) ) { echo '<style>body.woocommerce_page_wc-orders #postcustom,body.post-type-shop_order #postcustom,body.woocommerce_page_wc-orders #woocommerce-order-custom-fields{display:none!important}</style>'; }
} );
