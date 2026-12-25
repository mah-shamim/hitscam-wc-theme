<?php
/**
 * e21 — অর্ডার সামারি ড্যাশবোর্ড (v3.11.0): স্ট্যাটাস-ভিত্তিক কার্ড, সেলস টার্গেট, মাসিক সেলস চার্ট, রিকভারি।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** রেঞ্জ কী → [from_ts, to_ts] (সাইট টাইমজোন) */
function hitscam_range( $k ) {
	$now = current_time( 'timestamp' ); $d = strtotime( 'today', $now ); $day = DAY_IN_SECONDS;
	switch ( $k ) {
		case 'today': return array( $d, $d + $day - 1 );
		case 'yesterday': return array( $d - $day, $d - 1 );
		case '7d': return array( $d - 6 * $day, $d + $day - 1 );
		case '30d': return array( $d - 29 * $day, $d + $day - 1 );
		case 'month': return array( strtotime( date( 'Y-m-01', $now ) ), $d + $day - 1 );
		case 'lastmonth': $f = strtotime( date( 'Y-m-01', strtotime( '-1 month', $now ) ) ); return array( $f, strtotime( date( 'Y-m-01', $now ) ) - 1 );
	}
	return null;
}
function hitscam_range_opts() {
	return array( '' => 'সব সময়', 'today' => 'আজ', 'yesterday' => 'গতকাল', '7d' => 'শেষ ৭ দিন', '30d' => 'শেষ ৩০ দিন', 'month' => 'এই মাস', 'lastmonth' => 'গত মাস' );
}
/** রেঞ্জের অর্ডার: [status => [count, sum]] ও ['_day' => [Y-m-d => sum]] */
function hitscam_summary_data( $range ) {
	$key = 'hc_sum_' . $range . '_' . floor( time() / 300 );
	$c = get_transient( $key ); if ( is_array( $c ) ) { return $c; }
	$args = array( 'limit' => 5000, 'return' => 'objects', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ) );
	$r = hitscam_range( $range ); if ( $r ) { $args['date_created'] = $r[0] . '...' . $r[1]; }
	$out = array(); $skip = array( 'cancelled', 'failed', 'refunded', 'trash', 'checkout-draft' );
	foreach ( array_keys( wc_get_order_statuses() ) as $sk ) { $sk = 0 === strpos( $sk, 'wc-' ) ? substr( $sk, 3 ) : $sk; if ( function_exists( 'hitscam_status_negative' ) && hitscam_status_negative( $sk ) ) { $skip[] = $sk; } }
	foreach ( wc_get_orders( $args ) as $o ) {
		$s = $o->get_status(); $t = (float) $o->get_total();
		$out[ $s ][0] = ( $out[ $s ][0] ?? 0 ) + 1; $out[ $s ][1] = ( $out[ $s ][1] ?? 0 ) + $t;
		if ( ! in_array( $s, $skip, true ) && $o->get_date_created() ) {
			$dk = $o->get_date_created()->date_i18n( 'Y-m-d' ); $out['_day'][ $dk ] = ( $out['_day'][ $dk ] ?? 0 ) + $t;
		}
	}
	set_transient( $key, $out, 300 );
	return $out;
}
function hitscam_sales_target() { return wp_parse_args( (array) get_option( 'hitscam_sales_target', array() ), array( 'daily' => 0, 'monthly' => 0 ) ); }

add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'অর্ডার সামারি', 'অর্ডার সামারি', 'manage_woocommerce', 'hitscam-summary', 'hitscam_summary_page', 29 );
}, 32 );

function hitscam_summary_page() {
	if ( ! function_exists( 'wc_get_orders' ) ) { echo '<div class="wrap"><p>WooCommerce দরকার।</p></div>'; return; }
	if ( isset( $_POST['hc_tg'] ) && check_admin_referer( 'hc_tg' ) ) {
		update_option( 'hitscam_sales_target', array( 'daily' => (float) ( $_POST['daily'] ?? 0 ), 'monthly' => (float) ( $_POST['monthly'] ?? 0 ) ) );
		echo '<div class="notice notice-success"><p>টার্গেট সংরক্ষিত।</p></div>';
	}
	$rg  = isset( $_GET['range'] ) ? sanitize_key( $_GET['range'] ) : ''; // phpcs:ignore
	$d   = hitscam_summary_data( $rg );
	$cur = html_entity_decode( get_woocommerce_currency_symbol() );
	$ico = array( 'pending' => '#6c757d', 'on-hold' => '#e67e22', 'processing' => '#0d6efd', 'completed' => '#198754', 'cancelled' => '#dc3545', 'refunded' => '#8e44ad', 'failed' => '#c0392b' );
	echo '<div class="wrap"><style>.hcs{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px;margin:16px 0}.hcs div{background:#fff;border-radius:10px;padding:14px 16px;box-shadow:0 1px 4px #0001;border-left:4px solid var(--c,#999)}.hcs b{display:block;font-size:26px}.hcs small{color:#666}.hcs span{color:#555;font-size:13px}.hct{display:grid;grid-template-columns:1fr 1fr;gap:14px}.hct>div{background:#fff;border-radius:10px;padding:16px}.hcbar{height:10px;background:#eee;border-radius:9px;overflow:hidden;margin-top:8px}.hcbar i{display:block;height:100%;background:#f39c12}</style>';
	echo '<h1>📊 অর্ডার সামারি</h1><form method="get" style="margin:10px 0"><input type="hidden" name="page" value="hitscam-summary"><label>ফিল্টার: <select name="range" onchange="this.form.submit()">';
	foreach ( hitscam_range_opts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $rg, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select></label> <a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=wc-reports' ) ) . '">রিপোর্ট →</a></form><div class="hcs">';
	$tc = 0; $ts = 0; foreach ( $d as $k => $v ) { if ( '_day' !== $k ) { $tc += $v[0]; $ts += $v[1]; } }
	echo '<div style="--c:#3498db"><small>মোট অর্ডার</small><b>' . (int) $tc . '</b><span>' . esc_html( number_format_i18n( $ts, 2 ) ) . ' ' . esc_html( $cur ) . '</span></div>';
	foreach ( wc_get_order_statuses() as $k => $l ) {
		$s = 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k; $v = $d[ $s ] ?? array( 0, 0 );
		echo '<div style="--c:' . esc_attr( $ico[ $s ] ?? '#16a085' ) . '"><small>' . esc_html( $l ) . '</small><b>' . (int) $v[0] . '</b><span>' . esc_html( number_format_i18n( $v[1], 2 ) ) . ' ' . esc_html( $cur ) . '</span></div>';
	}
	$ab = function_exists( 'hitscam_ab_stats' ) ? hitscam_ab_stats( $rg ) : array( 'total' => 0, 'pending' => 0, 'converted' => 0, 'cancelled' => 0, 'rate' => 0 );
	foreach ( array( 'total' => 'পরিত্যক্ত অর্ডার', 'pending' => 'পরিত্যক্ত পেন্ডিং', 'converted' => 'পরিত্যক্ত কনভার্টেড', 'cancelled' => 'পরিত্যক্ত বাতিল' ) as $k => $l ) {
		echo '<div style="--c:#7f8c8d"><small>' . esc_html( $l ) . '</small><b>' . (int) $ab[ $k ] . '</b></div>';
	}
	echo '</div>';
	// টার্গেট
	$tg = hitscam_sales_target(); $dd = hitscam_summary_data( 'month' )['_day'] ?? array(); $today = $dd[ wp_date( 'Y-m-d' ) ] ?? 0; $mon = array_sum( $dd );
	$pc = fn( $a, $t ) => $t > 0 ? min( 100, round( $a * 100 / $t ) ) : 0;
	echo '<h2>সেলস টার্গেট</h2><div class="hct"><div><b>দৈনিক</b><br>অর্জন: <b>' . esc_html( number_format_i18n( $today ) ) . '</b> / ' . esc_html( number_format_i18n( $tg['daily'] ) ) . ' (' . $pc( $today, $tg['daily'] ) . '%)<div class="hcbar"><i style="width:' . $pc( $today, $tg['daily'] ) . '%"></i></div></div>';
	echo '<div><b>মাসিক</b><br>অর্জন: <b>' . esc_html( number_format_i18n( $mon ) ) . '</b> / ' . esc_html( number_format_i18n( $tg['monthly'] ) ) . ' (' . $pc( $mon, $tg['monthly'] ) . '%)<div class="hcbar"><i style="width:' . $pc( $mon, $tg['monthly'] ) . '%"></i></div></div></div>';
	echo '<form method="post" style="margin:10px 0">'; wp_nonce_field( 'hc_tg' );
	echo 'দৈনিক টার্গেট <input type="number" name="daily" value="' . esc_attr( $tg['daily'] ) . '"> মাসিক টার্গেট <input type="number" name="monthly" value="' . esc_attr( $tg['monthly'] ) . '"> <button class="button" name="hc_tg" value="1">টার্গেট সেট</button></form>';
	// চার্ট (এই মাস, ইনলাইন SVG)
	$days = (int) wp_date( 't' ); $pts = array(); $max = 1;
	for ( $i = 1; $i <= $days; $i++ ) { $v = $dd[ wp_date( 'Y-m-' ) . sprintf( '%02d', $i ) ] ?? 0; $pts[] = $v; $max = max( $max, $v ); }
	$w = 900; $h = 220; $poly = array();
	foreach ( $pts as $i => $v ) { $poly[] = round( 40 + $i * ( ( $w - 60 ) / max( 1, $days - 1 ) ), 1 ) . ',' . round( $h - 30 - ( $v / $max ) * ( $h - 50 ), 1 ); }
	echo '<h2>মাসিক সেলস অ্যানালিটিক্স</h2><div style="background:#fff;border-radius:10px;padding:12px;overflow:auto"><svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;max-width:' . $w . 'px"><polyline fill="none" stroke="#f39c12" stroke-width="2.5" points="' . esc_attr( implode( ' ', $poly ) ) . '"/>';
	foreach ( $poly as $i => $p ) { list( $x, $y ) = explode( ',', $p ); echo '<circle cx="' . esc_attr( $x ) . '" cy="' . esc_attr( $y ) . '" r="3" fill="#f39c12"><title>' . ( $i + 1 ) . ': ' . esc_html( number_format_i18n( $pts[ $i ] ) ) . '</title></circle>'; if ( 0 === $i % 3 ) { echo '<text x="' . esc_attr( $x ) . '" y="' . ( $h - 10 ) . '" font-size="10" text-anchor="middle">' . ( $i + 1 ) . '</text>'; } }
	echo '<text x="4" y="20" font-size="11">' . esc_html( number_format_i18n( $max ) ) . '</text></svg></div>';
	echo '<h2>রিকভারি পারফরম্যান্স</h2><p>রিকভারি রেট: <b style="color:#198754;font-size:22px">' . esc_html( $ab['rate'] ) . '%</b> — হারানো ' . (int) $ab['pending'] . ' · ফিরে পাওয়া ' . (int) $ab['converted'] . ' · বাতিল ' . (int) $ab['cancelled'] . '</p></div>';
}
