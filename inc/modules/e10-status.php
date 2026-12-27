<?php
/**
 * e10 — কাস্টম অর্ডার স্ট্যাটাস (একাধিক, অ্যাডমিন থেকে যোগ/বদল), রিকনফার্মে কোন স্ট্যাটাস বসবে, কোন কোন স্ট্যাটাসে নোটিফিকেশন যাবে।
 * কোড থেকে: add_filter('hitscam_custom_statuses', fn($a)=>$a+['slug'=>['label'=>'…','color'=>'#000']]);
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

const HITSCAM_ST_DEFAULT = "# স্লাগ|লেবেল|রং (প্রতি লাইনে একটি; স্লাগ ছোট হাতের ইংরেজি, - সহ)\nready-to-ship|Ready to ship|#0d9488\nshipped|Shipped|#2563eb\nfollowup|Follow Up|#d97706\npartial-delivered|Partial Delivered|#0891b2\nreturned|Returned|#7c3aed\ncancelled-re|Cancelled (Return)|#dc2626\nunresolved|Unresolved|#b91c1c";

/** একবার: আগে সেভ-করা তালিকায় নতুন বিল্ট-ইন স্ট্যাটাসগুলো (যেগুলো নেই) যোগ — ব্যবহারকারীর নিজের লাইন অক্ষত থাকে */
add_action( 'admin_init', function () {
	if ( get_option( 'hitscam_st_v321' ) ) { return; }
	$cur = get_option( 'hitscam_statuses', null );
	if ( is_string( $cur ) && '' !== trim( $cur ) ) {
		$have = array();
		foreach ( explode( "\n", $cur ) as $l ) { $l = trim( $l ); if ( '' !== $l && '#' !== $l[0] ) { $have[ sanitize_key( explode( '|', $l )[0] ) ] = 1; } }
		$add = '';
		foreach ( explode( "\n", HITSCAM_ST_DEFAULT ) as $l ) { if ( '' !== $l && '#' !== $l[0] && ! isset( $have[ sanitize_key( explode( '|', $l )[0] ) ] ) ) { $add .= "\n" . $l; } }
		if ( $add ) { update_option( 'hitscam_statuses', rtrim( $cur ) . $add ); }
	}
	update_option( 'hitscam_st_v321', 1 );
}, 3 );

/** কাস্টম স্ট্যাটাস: slug => [label,color] */
function hitscam_custom_statuses() {
	$out = array();
	foreach ( explode( "\n", (string) get_option( 'hitscam_statuses', HITSCAM_ST_DEFAULT ) ) as $l ) {
		$l = trim( $l );
		if ( '' === $l || '#' === $l[0] ) { continue; }
		$r = array_map( 'trim', explode( '|', $l ) );
		$k = sanitize_key( $r[0] );
		if ( ! $k || strlen( 'wc-' . $k ) > 20 ) { continue; }
		$out[ $k ] = array( 'label' => $r[1] ?? $k, 'color' => preg_match( '/^#[0-9a-f]{3,6}$/i', $r[2] ?? '' ) ? $r[2] : '#64748b' );
	}
	return apply_filters( 'hitscam_custom_statuses', $out );
}
/** রিকনফার্মে যে স্ট্যাটাস বসবে (ফাঁকা = কিছু বদলাবে না) */
function hitscam_reconfirm_status() { return sanitize_key( get_option( 'hitscam_reconfirm_status', 'ready-to-ship' ) ); }
/** যেসব স্ট্যাটাসে গ্রাহককে নোটিফিকেশন যাবে */
function hitscam_notify_statuses() {
	$s = get_option( 'hitscam_notify_statuses', null );
	return is_array( $s ) ? $s : array( 'processing', 'ready-to-ship', 'shipped', 'out-for-delivery', 'completed' );
}

add_action( 'init', function () {
	foreach ( hitscam_custom_statuses() as $k => $s ) {
		register_post_status( 'wc-' . $k, array(
			'label'                     => $s['label'],
			'public'                    => true,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( $s['label'] . ' <span class="count">(%s)</span>', $s['label'] . ' <span class="count">(%s)</span>' ),
		) );
	}
} );
add_filter( 'wc_order_statuses', function ( $st ) {
	$n = array();
	foreach ( $st as $k => $v ) {
		$n[ $k ] = $v;
		if ( 'wc-processing' === $k ) { foreach ( hitscam_custom_statuses() as $s => $d ) { $n[ 'wc-' . $s ] = $d['label']; } }
	}
	foreach ( hitscam_custom_statuses() as $s => $d ) { if ( ! isset( $n[ 'wc-' . $s ] ) ) { $n[ 'wc-' . $s ] = $d['label']; } }
	return $n;
} );
/* কাস্টম স্ট্যাটাস = পেইড/বিক্রি হিসেবে গণ্য (রিপোর্ট ও অ্যানালিটিক্স) */
/** বাতিল/ফেরত/ব্যর্থ ধরনের কাস্টম স্ট্যাটাস বিক্রি হিসেবে গণ্য নয় (cancelled-re, returned…) */
function hitscam_status_negative( $slug ) { return (bool) preg_match( '/cancel|return|refund|fail|reject|lost|unresolved/i', (string) $slug ); }
function hitscam_custom_sales_statuses() { return array_values( array_filter( array_keys( hitscam_custom_statuses() ), fn( $k ) => ! hitscam_status_negative( $k ) ) ); }
add_filter( 'woocommerce_order_is_paid_statuses', function ( $s ) { return array_merge( $s, hitscam_custom_sales_statuses() ); } );
add_filter( 'woocommerce_reports_order_statuses', function ( $s ) { return is_array( $s ) ? array_merge( $s, hitscam_custom_sales_statuses() ) : $s; } );
add_filter( 'woocommerce_analytics_excluded_order_statuses', function ( $s ) { return array_values( array_unique( array_merge( array_diff( (array) $s, hitscam_custom_sales_statuses() ), array_filter( array_keys( hitscam_custom_statuses() ), 'hitscam_status_negative' ) ) ) ); } );
/* অর্ডার লিস্টে স্ট্যাটাসের রং */
add_action( 'admin_head', function () {
	$css = '';
	foreach ( hitscam_custom_statuses() as $k => $s ) { $css .= '.order-status.status-' . esc_attr( $k ) . '{background:' . esc_attr( $s['color'] ) . ';color:#fff}'; }
	if ( $css ) { echo '<style>' . $css . '</style>'; } // phpcs:ignore
} );

add_action( 'admin_menu', function () {
	hitscam_e11_page( array(
		'slug' => 'hitscam-statuses', 'title' => 'অর্ডার স্ট্যাটাস', 'opt' => 'hitscam_statuses', 'default' => HITSCAM_ST_DEFAULT, 'noun' => 'স্ট্যাটাস',
		'help' => 'WooCommerce-এর স্ট্যাটাসের পাশাপাশি নিজের কাস্টম স্ট্যাটাস যোগ করুন (যেমন Packed, Ready to ship)। এগুলো পেইড/বিক্রি হিসেবে গণ্য হয় ও অর্ডার লিস্টে রঙিন দেখায়।',
		'required' => 'label', 'cols' => array( 'slug', 'label', 'color' ),
		'fields' => array(
			'slug'  => array( 'label' => 'স্লাগ', 'ph' => 'packed', 'sanitize' => 'slug', 'help' => 'ইংরেজি ছোট হাতের অক্ষর ও <code>-</code>; সর্বোচ্চ ১৭ অক্ষর। একবার ব্যবহারের পর বদলাবেন না।' ),
			'label' => array( 'label' => 'লেবেল', 'ph' => 'Packed' ),
			'color' => array( 'label' => 'রং', 'type' => 'color', 'default' => '#2563eb' ),
		),
		'after' => 'hitscam_e10_status_settings',
	), 'manage_woocommerce', 27 );
}, 20 );
function hitscam_e10_status_settings() {
	if ( isset( $_POST['hc_st'] ) && check_admin_referer( 'hc_st' ) ) {
		update_option( 'hitscam_reconfirm_status', sanitize_key( $_POST['reconfirm'] ?? '' ) );
		update_option( 'hitscam_notify_statuses', array_map( 'sanitize_key', (array) ( $_POST['notify'] ?? array() ) ) );
		echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
	}
	$all = wc_get_order_statuses(); $rs = hitscam_reconfirm_status(); $ns = hitscam_notify_statuses();
	echo '<hr style="margin:28px 0"><h2>রিকনফার্ম ও নোটিফিকেশন</h2><form method="post">'; wp_nonce_field( 'hc_st' );
	echo '<table class="form-table"><tr><th>রিকনফার্ম করলে স্ট্যাটাস</th><td><select name="reconfirm"><option value="">— বদলাবে না (শুধু নোট) —</option>';
	foreach ( $all as $k => $l ) { $s = 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k; echo '<option value="' . esc_attr( $s ) . '"' . selected( $rs, $s, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><p class="description">কাস্টমার "অর্ডার রিকনফার্ম করুন" চাপলে অর্ডার এই স্ট্যাটাসে যাবে (শুধু pending/on-hold/processing/কাস্টম থাকলে)।</p></td></tr>';
	echo '<tr><th>নোটিফিকেশন যাবে যে স্ট্যাটাসে</th><td>';
	foreach ( $all as $k => $l ) { $s = 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k; echo '<label style="display:inline-block;min-width:200px"><input type="checkbox" name="notify[]" value="' . esc_attr( $s ) . '"' . checked( in_array( $s, $ns, true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
	echo '<p class="description">গ্রাহক আপডেট চাইলে এই স্ট্যাটাসে গেলে SMS/WhatsApp/IMO-তে জানানো হবে।</p></td></tr></table>';
	echo '<p><button class="button button-primary" name="hc_st" value="1">সংরক্ষণ</button></p></form>';
}
