<?php
/**
 * e25 — মাইগ্রেশন-সামঞ্জস্য (v3.14.0): আগের থিম/প্লাগইনের অর্ডার-স্ট্যাটাস (shipped, returned, cancelled-re…) অটো-শনাক্ত ও রেজিস্টার,
 * যাতে থিম বদলালে ঐ স্ট্যাটাসের অর্ডার লিস্ট/সামারি/রিপোর্ট থেকে হারিয়ে না যায়।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_auto_statuses() { return (array) get_option( 'hitscam_auto_statuses', array() ); }
function hitscam_status_label_guess( $slug ) {
	$m = array( 'shipped' => 'Shipped', 'returned' => 'Returned', 'cancelled-re' => 'Cancelled (Return)', 'out-for-delivery' => 'Out for delivery', 'ready-to-ship' => 'Ready to ship' );
	return $m[ $slug ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
}
// DB-তে পাওয়া অচেনা স্ট্যাটাস টেনে এনে রেজিস্টার (init-এর আগেই ফিল্টারে)
add_filter( 'hitscam_custom_statuses', function ( $a ) {
	foreach ( hitscam_auto_statuses() as $k => $l ) { if ( ! isset( $a[ $k ] ) ) { $a[ $k ] = array( 'label' => $l, 'color' => hitscam_status_negative( $k ) ? '#dc2626' : '#64748b' ); } }
	return $a;
}, 5 );
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'wc_get_order_statuses' ) ) { return; }
	if ( get_transient( 'hitscam_status_scan' ) ) { return; }
	set_transient( 'hitscam_status_scan', 1, 6 * HOUR_IN_SECONDS );
	global $wpdb; $seen = array();
	$hpos = $wpdb->prefix . 'wc_orders';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) === $hpos ) { $seen = $wpdb->get_col( "SELECT DISTINCT status FROM $hpos WHERE type='shop_order'" ); } // phpcs:ignore
	$seen = array_merge( (array) $seen, (array) $wpdb->get_col( "SELECT DISTINCT post_status FROM {$wpdb->posts} WHERE post_type='shop_order'" ) ); // phpcs:ignore
	$known = array_map( fn( $k ) => 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k, array_keys( wc_get_order_statuses() ) );
	$skip  = array( 'trash', 'auto-draft', 'draft', 'checkout-draft', 'publish', 'inherit', 'pending', 'private', 'future' );
	$cur = hitscam_auto_statuses(); $new = array();
	foreach ( array_unique( $seen ) as $st ) {
		$k = 0 === strpos( (string) $st, 'wc-' ) ? substr( $st, 3 ) : (string) $st;
		if ( '' === $k || in_array( $k, $skip, true ) || in_array( $k, $known, true ) || isset( $cur[ $k ] ) || strlen( 'wc-' . $k ) > 20 ) { continue; }
		$cur[ $k ] = hitscam_status_label_guess( $k ); $new[] = $k;
	}
	if ( $new ) { update_option( 'hitscam_auto_statuses', $cur ); set_transient( 'hitscam_auto_note_' . get_current_user_id(), $new, 300 ); }
}, 7 );
add_action( 'admin_notices', function () {
	$n = get_transient( 'hitscam_auto_note_' . get_current_user_id() ); if ( ! $n ) { return; } delete_transient( 'hitscam_auto_note_' . get_current_user_id() );
	echo '<div class="notice notice-info is-dismissible"><p><b>HitsCam:</b> পুরনো অর্ডারে থাকা স্ট্যাটাসগুলো স্বয়ংক্রিয়ভাবে যোগ হয়েছে: <code>' . esc_html( implode( ', ', $n ) ) . '</code>। নাম/রং বদলাতে HitsCam → অর্ডার স্ট্যাটাস পেজে একই স্লাগ দিয়ে লাইন যোগ করুন।</p></div>';
} );
