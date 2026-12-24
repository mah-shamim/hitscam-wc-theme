<?php
/**
 * e23 — অর্ডার লিস্ট টুলস (v3.11.0): Excel(CSV) এক্সপোর্ট, তারিখ-রেঞ্জ ফিল্টার, কুরিয়ার ও Assigned To কলাম।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** কুরিয়ার: অর্ডার-এডিটের মেটাবক্সের সাথে একই সোর্স (key => নাম) */
function hitscam_couriers() { $o = array(); foreach ( hitscam_a2_couriers() as $k => $c ) { $o[ $k ] = $c[0]; } return $o; }
function hitscam_agents() {
	$o = array();
	foreach ( get_users( array( 'capability' => 'edit_shop_orders', 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) { $o[ $u->ID ] = $u->display_name; }
	return $o;
}

/* ---- ফিল্টার ---- */
function hitscam_ol_range_ui() {
	$rg = isset( $_GET['hc_range'] ) ? sanitize_key( $_GET['hc_range'] ) : ''; // phpcs:ignore
	echo '<select name="hc_range">';
	foreach ( hitscam_range_opts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $rg, $k, false ) . '>' . esc_html( $k ? $l : 'যেকোনো সময়' ) . '</option>'; }
	echo '</select>';
	$u = wp_nonce_url( add_query_arg( array( 'action' => 'hc_ol_export', 'status' => sanitize_key( $_GET['status'] ?? '' ), 'hc_range' => $rg ), admin_url( 'admin-post.php' ) ), 'hc_ol_export' ); // phpcs:ignore
	echo ' <a class="button" href="' . esc_url( $u ) . '">⬇ Export to Excel</a>';
}
add_action( 'woocommerce_order_list_table_restrict_manage_orders', 'hitscam_ol_range_ui' );
add_action( 'restrict_manage_posts', function ( $pt ) { if ( 'shop_order' === $pt ) { hitscam_ol_range_ui(); } } );

add_filter( 'woocommerce_order_list_table_prepare_items_query_args', function ( $a ) {
	$r = isset( $_GET['hc_range'] ) ? hitscam_range( sanitize_key( $_GET['hc_range'] ) ) : null; // phpcs:ignore
	if ( $r ) { $a['date_query'] = array( array( 'after' => wp_date( 'Y-m-d H:i:s', $r[0] ), 'before' => wp_date( 'Y-m-d H:i:s', $r[1] ), 'inclusive' => true ) ); }
	if ( ! empty( $_GET['hc_agent'] ) ) { $a['meta_query'][] = array( 'key' => '_hc_agent', 'value' => absint( $_GET['hc_agent'] ) ); } // phpcs:ignore
	return $a;
} );
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'shop_order' !== $q->get( 'post_type' ) ) { return; }
	$r = isset( $_GET['hc_range'] ) ? hitscam_range( sanitize_key( $_GET['hc_range'] ) ) : null; // phpcs:ignore
	if ( $r ) { $q->set( 'date_query', array( array( 'after' => wp_date( 'Y-m-d H:i:s', $r[0] ), 'before' => wp_date( 'Y-m-d H:i:s', $r[1] ), 'inclusive' => true ) ) ); }
} );

/* ---- এক্সপোর্ট ---- */
add_action( 'admin_post_hc_ol_export', function () {
	if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'perm' ); }
	check_admin_referer( 'hc_ol_export' );
	$a = array( 'limit' => 5000, 'return' => 'objects', 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'DESC' );
	$s = sanitize_key( $_GET['status'] ?? '' ); $a['status'] = $s && 'all' !== $s ? str_replace( 'wc-', '', $s ) : array_keys( wc_get_order_statuses() );
	if ( $r = hitscam_range( sanitize_key( $_GET['hc_range'] ?? '' ) ) ) { $a['date_created'] = $r[0] . '...' . $r[1]; }
	nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename=orders-' . wp_date( 'Ymd-His' ) . '.csv' );
	$f = fopen( 'php://output', 'w' ); fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Order', 'Date', 'Status', 'Name', 'Phone', 'Address', 'Items', 'Total', 'Payment', 'Courier', 'Assigned To', 'Note' ) );
	foreach ( wc_get_orders( $a ) as $o ) {
		$it = array(); foreach ( $o->get_items() as $i ) { $it[] = $i->get_quantity() . '× ' . $i->get_name(); }
		$ag = (int) $o->get_meta( '_hc_agent' ); $u = $ag ? get_userdata( $ag ) : null;
		fputcsv( $f, array( '#' . $o->get_order_number(), $o->get_date_created() ? $o->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '', wc_get_order_status_name( $o->get_status() ), trim( $o->get_shipping_first_name() . ' ' . $o->get_shipping_last_name() ) ?: trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ), $o->get_billing_phone(), wp_strip_all_tags( str_replace( '<br/>', ', ', $o->get_formatted_shipping_address( '' ) ) ), implode( '; ', $it ), $o->get_total(), $o->get_payment_method_title(), ( hitscam_couriers()[ (string) $o->get_meta( '_hc_courier' ) ] ?? '' ), $u ? $u->display_name : '', $o->get_customer_note() ) );
	}
	exit;
} );

/* ---- কলাম: Courier + Assigned To ---- */
function hitscam_ol_tool_cols( $c ) {
	$o = array();
	foreach ( $c as $k => $v ) { $o[ $k ] = $v; if ( 'order_status' === $k ) { $o['hc_courier'] = 'কুরিয়ার'; $o['hc_agent'] = 'Assigned To'; } }
	return isset( $o['hc_courier'] ) ? $o : $o + array( 'hc_courier' => 'কুরিয়ার', 'hc_agent' => 'Assigned To' );
}
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'hitscam_ol_tool_cols', 60 );
add_filter( 'manage_edit-shop_order_columns', 'hitscam_ol_tool_cols', 60 );
function hitscam_ol_tool_render( $col, $o ) {
	if ( ! in_array( $col, array( 'hc_courier', 'hc_agent' ), true ) ) { return; }
	if ( ! $o instanceof WC_Order ) { $o = wc_get_order( is_object( $o ) ? $o->ID : (int) $o ); }
	if ( ! $o ) { return; }
	if ( 'hc_courier' === $col ) {
		$v = (string) $o->get_meta( '_hc_courier' ); echo '<select class="hc-meta" data-id="' . (int) $o->get_id() . '" data-k="courier"><option value="">নির্বাচন</option>';
		foreach ( hitscam_couriers() as $k => $c ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $v, $k, false ) . '>' . esc_html( $c ) . '</option>'; }
	} else {
		$v = (int) $o->get_meta( '_hc_agent' ); echo '<select class="hc-meta" data-id="' . (int) $o->get_id() . '" data-k="agent"><option value="0">Unassigned</option>';
		foreach ( hitscam_agents() as $id => $n ) { echo '<option value="' . (int) $id . '"' . selected( $v, $id, false ) . '>' . esc_html( $n ) . '</option>'; }
	}
	echo '</select>';
}
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'hitscam_ol_tool_render', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'hitscam_ol_tool_render', 10, 2 );

add_action( 'wp_ajax_hc_ol_meta', function () {
	check_ajax_referer( 'hc_ol', '_n' );
	if ( ! hitscam_ol_can() ) { wp_send_json_error( 'perm', 403 ); }
	$o = wc_get_order( absint( $_POST['id'] ?? 0 ) ); if ( ! $o ) { wp_send_json_error( 'order' ); }
	$k = sanitize_key( $_POST['k'] ?? '' ); $v = sanitize_text_field( wp_unslash( $_POST['v'] ?? '' ) );
	if ( 'courier' === $k ) { $o->update_meta_data( '_hc_courier', isset( hitscam_couriers()[ $v ] ) ? $v : '' ); }
	elseif ( 'agent' === $k ) { $o->update_meta_data( '_hc_agent', array_key_exists( (int) $v, hitscam_agents() ) ? (int) $v : 0 ); }
	else { wp_send_json_error( 'k' ); }
	$o->save(); hitscam_ol_log( $o, 'note', ( 'courier' === $k ? 'কুরিয়ার: ' . ( hitscam_couriers()[ $v ] ?? '—' ) : 'Assigned: ' . ( hitscam_agents()[ (int) $v ] ?? '—' ) ) );
	wp_send_json_success();
} );
add_action( 'admin_footer', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() || ! hitscam_ol_can() ) { return; }
	echo '<script>(function(){function g(){document.querySelectorAll("td.column-hc_courier,td.column-hc_agent").forEach(function(td){if(td._g)return;td._g=1;["click","mousedown","mouseup","pointerdown","touchstart"].forEach(function(ev){td.addEventListener(ev,function(e){e.stopPropagation()})})})}g();setInterval(g,1500)})();document.addEventListener("change",function(e){var s=e.target;if(!s.classList||!s.classList.contains("hc-meta"))return;var f=new FormData();f.append("action","hc_ol_meta");f.append("_n",' . wp_json_encode( wp_create_nonce( 'hc_ol' ) ) . ');f.append("id",s.dataset.id);f.append("k",s.dataset.k);f.append("v",s.value);s.style.opacity=.5;fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){s.style.opacity=1;s.style.outline=j.success?"2px solid #198754":"2px solid #dc3545"})});</script>';
}, 98 );
