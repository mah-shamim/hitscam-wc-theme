<?php
/**
 * e22 — পরিত্যক্ত (Abandoned) অর্ডার (v3.11.0): চেকআউটে ফোন দিলেই লিড সেভ; অর্ডার হলে Converted।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_ab_table() { global $wpdb; return $wpdb->prefix . 'hc_abandoned'; }
add_action( 'admin_init', function () {
	if ( get_option( 'hitscam_ab_db' ) === '1' ) { return; }
	global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . hitscam_ab_table() . ' (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, phone varchar(20) NOT NULL, name varchar(120) DEFAULT \'\', address text, ip varchar(45) DEFAULT \'\', cart text, total decimal(12,2) DEFAULT 0, status varchar(12) DEFAULT \'pending\', created datetime NOT NULL, updated datetime NOT NULL, PRIMARY KEY  (id), KEY phone (phone), KEY status (status)) ' . $wpdb->get_charset_collate() . ';' );
	update_option( 'hitscam_ab_db', '1' );
} );

// ফ্রন্টএন্ড: চেকআউটে কনফিগ
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) { return; }
	echo '<script>window.HC_AB=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'n' => wp_create_nonce( 'hc_ab' ) ) ) . ';</script>' . "\n";
}, 5 );

add_action( 'wp_ajax_nopriv_hc_ab_save', 'hitscam_ab_save' );
add_action( 'wp_ajax_hc_ab_save', 'hitscam_ab_save' );
function hitscam_ab_save() {
	check_ajax_referer( 'hc_ab', '_n' );
	global $wpdb; $t = hitscam_ab_table();
	$ph = function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) ) : preg_replace( '/\D/', '', (string) ( $_POST['phone'] ?? '' ) );
	if ( ! $ph || strlen( preg_replace( '/\D/', '', $ph ) ) < 10 ) { wp_send_json_error( 'phone' ); }
	$cart = array();
	if ( function_exists( 'WC' ) && WC()->cart ) { foreach ( WC()->cart->get_cart() as $ci ) { $cart[] = $ci['quantity'] . '× ' . $ci['data']->get_name(); } }
	$total = ( function_exists( 'WC' ) && WC()->cart ) ? (float) WC()->cart->get_total( 'edit' ) : 0;
	if ( ! $cart ) { wp_send_json_error( 'empty' ); }
	$row = array(
		'name' => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 'address' => sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ),
		'ip' => sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' ), 'cart' => implode( "\n", $cart ), 'total' => $total, 'updated' => current_time( 'mysql' ),
	);
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE phone=%s AND status='pending' ORDER BY id DESC LIMIT 1", $ph ) ); // phpcs:ignore
	if ( $id ) { $wpdb->update( $t, $row, array( 'id' => $id ) ); } else { $wpdb->insert( $t, $row + array( 'phone' => $ph, 'status' => 'pending', 'created' => current_time( 'mysql' ) ) ); }
	wp_send_json_success();
}
add_action( 'woocommerce_checkout_order_processed', function ( $oid ) {
	$o = wc_get_order( $oid ); if ( ! $o ) { return; }
	global $wpdb; $ph = function_exists( 'hitscam_normalize_bd_phone' ) ? hitscam_normalize_bd_phone( $o->get_billing_phone() ) : $o->get_billing_phone();
	$wpdb->update( hitscam_ab_table(), array( 'status' => 'converted', 'updated' => current_time( 'mysql' ) ), array( 'phone' => $ph, 'status' => 'pending' ) );
}, 20 );

function hitscam_ab_stats( $range = '' ) {
	global $wpdb; $t = hitscam_ab_table(); $w = ''; $r = hitscam_range( $range );
	if ( $r ) { $w = $wpdb->prepare( ' WHERE created BETWEEN %s AND %s', wp_date( 'Y-m-d H:i:s', $r[0] ), wp_date( 'Y-m-d H:i:s', $r[1] ) ); }
	$o = array( 'total' => 0, 'pending' => 0, 'converted' => 0, 'cancelled' => 0, 'rate' => 0 );
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$t'" ) !== $t ) { return $o; } // phpcs:ignore
	foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) c FROM $t $w GROUP BY status" ) as $x ) { if ( isset( $o[ $x->status ] ) ) { $o[ $x->status ] = (int) $x->c; $o['total'] += (int) $x->c; } } // phpcs:ignore
	$o['rate'] = $o['total'] ? round( $o['converted'] * 100 / $o['total'], 1 ) : 0;
	return $o;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'পরিত্যক্ত অর্ডার', 'পরিত্যক্ত অর্ডার', 'manage_woocommerce', 'hitscam-abandoned', 'hitscam_ab_page', 30 );
}, 32 );

function hitscam_ab_page() {
	global $wpdb; $t = hitscam_ab_table();
	if ( isset( $_POST['hc_ab_act'] ) && check_admin_referer( 'hc_ab_act' ) ) {
		$ids = array_filter( array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) ) ); $a = sanitize_key( $_POST['hc_ab_act'] );
		foreach ( $ids as $i ) {
			if ( 'delete' === $a ) { $wpdb->delete( $t, array( 'id' => $i ) ); }
			elseif ( in_array( $a, array( 'cancelled', 'converted', 'pending' ), true ) ) { $wpdb->update( $t, array( 'status' => $a, 'updated' => current_time( 'mysql' ) ), array( 'id' => $i ) ); }
		}
		echo '<div class="notice notice-success"><p>সম্পন্ন।</p></div>';
	}
	$st = isset( $_GET['st'] ) ? sanitize_key( $_GET['st'] ) : ''; $rg = isset( $_GET['range'] ) ? sanitize_key( $_GET['range'] ) : ''; $q = isset( $_GET['q'] ) ? preg_replace( '/\D/', '', (string) $_GET['q'] ) : ''; // phpcs:ignore
	$w = array( '1=1' );
	if ( in_array( $st, array( 'pending', 'converted', 'cancelled' ), true ) ) { $w[] = $wpdb->prepare( 'status=%s', $st ); }
	if ( $r = hitscam_range( $rg ) ) { $w[] = $wpdb->prepare( 'created BETWEEN %s AND %s', wp_date( 'Y-m-d H:i:s', $r[0] ), wp_date( 'Y-m-d H:i:s', $r[1] ) ); }
	if ( $q ) { $w[] = $wpdb->prepare( 'phone LIKE %s', '%' . $wpdb->esc_like( $q ) . '%' ); }
	$rows = $wpdb->get_results( "SELECT * FROM $t WHERE " . implode( ' AND ', $w ) . ' ORDER BY id DESC LIMIT 300' ); // phpcs:ignore
	$s = hitscam_ab_stats( $rg );
	echo '<div class="wrap"><style>.hcs{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin:14px 0}.hcs div{background:#fff;border-radius:10px;padding:12px 16px;box-shadow:0 1px 4px #0001}.hcs b{display:block;font-size:24px}</style><h1>⚠ পরিত্যক্ত অর্ডার</h1><div class="hcs"><div><small>মোট পরিত্যক্ত</small><b>' . $s['total'] . '</b></div><div><small>পেন্ডিং (অমীমাংসিত)</small><b>' . $s['pending'] . '</b></div><div><small>কনভার্টেড</small><b>' . $s['converted'] . '</b></div><div><small>বাতিল</small><b>' . $s['cancelled'] . '</b></div><div><small>রিকভারি রেট</small><b>' . $s['rate'] . '%</b></div></div>';
	echo '<form method="get"><input type="hidden" name="page" value="hitscam-abandoned">স্ট্যাটাস <select name="st"><option value="">সব অর্ডার</option>';
	foreach ( array( 'pending' => 'পেন্ডিং', 'converted' => 'কনভার্টেড', 'cancelled' => 'বাতিল' ) as $k => $l ) { echo '<option value="' . $k . '"' . selected( $st, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select> তারিখ <select name="range">';
	foreach ( hitscam_range_opts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $rg, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select> <input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="ফোন দিয়ে খুঁজুন…"> <button class="button">ফিল্টার</button></form>';
	echo '<form method="post">'; wp_nonce_field( 'hc_ab_act' );
	echo '<p><button class="button" name="hc_ab_act" value="cancelled">বাতিল করুন</button> <button class="button" name="hc_ab_act" value="converted">কনভার্টেড মার্ক</button> <button class="button" name="hc_ab_act" value="delete" onclick="return confirm(\'মুছবেন?\')">মুছুন</button></p>';
	echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.hcab\').forEach(c=>c.checked=this.checked)"></td><th>নাম</th><th>ফোন ও IP</th><th>ঠিকানা / কার্ট</th><th>স্ট্যাটাস</th><th>তারিখ</th><th>অ্যাকশন</th></tr></thead><tbody>';
	if ( ! $rows ) { echo '<tr><td colspan="7">কিছু পাওয়া যায়নি।</td></tr>'; }
	foreach ( $rows as $r ) {
		$n = preg_replace( '/\D/', '', $r->phone ); $wa = 'https://wa.me/' . ( 0 === strpos( $n, '0' ) ? '88' . $n : $n );
		echo '<tr><th class="check-column"><input class="hcab" type="checkbox" name="ids[]" value="' . (int) $r->id . '"></th><td><b>' . esc_html( $r->name ?: '—' ) . '</b></td><td>' . esc_html( $r->phone ) . '<br><small>IP: ' . esc_html( $r->ip ) . '</small></td><td>' . esc_html( $r->address ) . '<br><small>' . nl2br( esc_html( $r->cart ) ) . '<br><b>' . esc_html( number_format_i18n( $r->total, 2 ) ) . '</b></small></td><td>' . esc_html( $r->status ) . '</td><td>' . esc_html( $r->created ) . '<br><small>' . esc_html( human_time_diff( strtotime( $r->updated ), current_time( 'timestamp' ) ) ) . ' আগে</small></td><td><a href="tel:' . esc_attr( $r->phone ) . '">📞</a> <a target="_blank" rel="noopener" href="' . esc_url( $wa ) . '">WhatsApp</a></td></tr>';
	}
	echo '</tbody></table></form></div>';
}
