<?php
/**
 * e9 — বিবিধ: চেকআউট ফিল্ড ক্রম + ছবি, মেনু ডিডুপ, স্পেসিফিকেশন (DB), সাবস্ক্রাইব সেকশন, কোভিউ ফিক্স।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/* ---------- চেকআউট ফিল্ড ক্রম: নাম, শেষাংশ, ফোন, ইমেইল, ঠিকানা, শহর, জেলা, পোস্টকোড, দেশ, নোট ---------- */
add_filter( 'woocommerce_checkout_fields', function ( $f ) {
	$pr = array( 'billing_first_name' => 10, 'billing_last_name' => 20, 'billing_phone' => 30, 'billing_email' => 40, 'billing_address_1' => 50, 'billing_city' => 60, 'billing_state' => 70, 'billing_postcode' => 80, 'billing_country' => 90 );
	foreach ( $pr as $k => $p ) { if ( isset( $f['billing'][ $k ] ) ) { $f['billing'][ $k ]['priority'] = $p; } }
	foreach ( array( 'billing_phone', 'billing_email' ) as $k ) { if ( isset( $f['billing'][ $k ] ) ) { $f['billing'][ $k ]['class'] = array( 'form-row-wide' ); } }
	if ( isset( $f['billing']['billing_phone'] ) ) { $f['billing']['billing_phone']['required'] = true; }
	return $f;
}, 999 );

/* ---------- রিভিউ অর্ডারে পণ্যের ছবি ---------- */
add_filter( 'woocommerce_cart_item_name', function ( $name, $item ) {
	if ( ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) { return $name; }
	$p = $item['data'] ?? null; if ( ! $p ) { return $name; }
	return $p->get_image( array( 52, 52 ), array( 'class' => 'hc-thumb' ) ) . '<span>' . $name . '</span>';
}, 20, 2 );

/* ---------- কোভিউ/আপসেল: লুকানো (hidden) পণ্য বাদ ---------- */
add_filter( 'hitscam_visible_only', '__return_true' );

/* ---------- মেনু ডিডুপ (object_id/URL/শিরোনাম একই হলে প্রথমটি রেখে বাকি মুছে) ---------- */
function hitscam_e9_dedupe_menus() {
	foreach ( wp_get_nav_menus() as $m ) {
		$seen = array();
		foreach ( (array) wp_get_nav_menu_items( $m->term_id ) as $it ) {
			if ( (int) $it->menu_item_parent ) { continue; }
			$k = ( $it->object_id && 'custom' !== $it->type ? $it->type . ':' . $it->object_id : untrailingslashit( preg_replace( '#^https?://#', '', $it->url ) ) );
			$t = mb_strtolower( trim( $it->title ) );
			if ( isset( $seen[ $k ] ) || isset( $seen[ 't:' . $t ] ) ) { wp_delete_post( $it->ID, true ); continue; }
			$seen[ $k ] = 1; $seen[ 't:' . $t ] = 1;
		}
	}
}
add_action( 'init', function () {
	if ( (int) get_option( 'hitscam_e9_menu', 0 ) >= 1 || ! function_exists( 'hitscam_e8_sync' ) ) { return; }
	hitscam_e9_dedupe_menus(); update_option( 'hitscam_e9_menu', 1 );
}, 40 );
// সিঙ্কের পর প্রতিবার ডিডুপ
add_action( 'update_option_hitscam_pages_x', 'hitscam_e9_dedupe_menus' );

/* ---------- স্পেসিফিকেশন / ফিচার (DB: _hc_specs, এক লাইনে এক ফিচার) ---------- */
const HITSCAM_SPEC_LABEL = 'Specifications / ফিচার';
/** সব স্পেস আইটেম: array( array( icon, নাম, মান ) ) — লাইন ফরম্যাট `আইকন|নাম|মান`; সাধারণ লাইন = শুধু মান */
function hitscam_spec_items( $pid ) {
	$out = array();
	foreach ( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $pid, '_hc_specs', true ) ) ) ) as $l ) {
		if ( false !== strpos( $l, '|' ) ) {
			$r = array_map( 'trim', explode( '|', $l, 3 ) );
			$ic = preg_match( '/^bi-[a-z0-9-]+$/', $r[0] ) ? $r[0] : 'bi-check2-circle';
			$out[] = array( $ic, $r[1] ?? '', $r[2] ?? '' );
		} else { $out[] = array( 'bi-check2-circle', '', $l ); }
	}
	return $out;
}
/** প্লেইন টেক্সট তালিকা (তুলনা/কার্ড ইত্যাদির জন্য): "নাম: মান" বা শুধু মান */
function hitscam_specs( $pid ) {
	return array_values( array_filter( array_map( fn( $i ) => '' !== $i[1] ? ( '' !== $i[2] ? $i[1] . ': ' . $i[2] : $i[1] ) : $i[2], hitscam_spec_items( $pid ) ) ) );
}
/** অ্যাডমিন ড্রপডাউনের আইকন তালিকা */
function hitscam_spec_icons() {
	return array( 'bi-check2-circle' => 'টিক', 'bi-camera-video' => 'ক্যামেরা', 'bi-badge-hd' => 'HD / রেজোলিউশন', 'bi-aspect-ratio' => 'ভিউ / অ্যাঙ্গেল', 'bi-wifi' => 'ওয়াইফাই', 'bi-ethernet' => 'LAN / PoE', 'bi-broadcast' => 'সিগন্যাল / 4G', 'bi-arrows-move' => 'PTZ / 360°', 'bi-moon-stars' => 'নাইট ভিশন', 'bi-sun' => 'কালার / ডে ভিশন', 'bi-mic' => 'মাইক', 'bi-volume-up' => 'স্পিকার / অডিও', 'bi-sd-card' => 'মেমোরি কার্ড', 'bi-hdd' => 'স্টোরেজ / DVR / NVR', 'bi-cloud' => 'ক্লাউড', 'bi-phone' => 'মোবাইল অ্যাপ', 'bi-bell' => 'অ্যালার্ট', 'bi-people' => 'মোশন / ফেস ডিটেকশন', 'bi-shield-check' => 'সিকিউরিটি', 'bi-lock' => 'এনক্রিপশন', 'bi-droplet' => 'ওয়াটারপ্রুফ', 'bi-thermometer-half' => 'তাপমাত্রা', 'bi-battery-charging' => 'ব্যাটারি', 'bi-lightning-charge' => 'পাওয়ার', 'bi-cpu' => 'প্রসেসর', 'bi-display' => 'ডিসপ্লে', 'bi-rulers' => 'সাইজ / ওজন', 'bi-box-seam' => 'বক্সে যা থাকবে', 'bi-award' => 'ওয়ারেন্টি', 'bi-truck' => 'ডেলিভারি', 'bi-star' => 'বিশেষ ফিচার', 'bi-gear' => 'সেটআপ / ইনস্টলেশন' );
}
/** বর্ণনা থেকে "Specifications / ফিচার" ব্লক ও বুলেট আলাদা করে (clean_description, specs[]) */
function hitscam_e9_extract_specs( $html ) {
	$txt = preg_replace( '#<\s*br\s*/?>#i', "\n", $html );
	$txt = preg_replace( '#</(p|li|h[1-6]|div|ul|ol)>#i', "\n", $txt );
	$txt = html_entity_decode( wp_strip_all_tags( $txt ) );
	if ( ! preg_match( '/^\s*(?:specifications?\s*(?:\/|&|and)?\s*(?:ফিচার|features?)?|features?\s*\/?\s*ফিচার|ফিচার|specifications?)\s*:?\s*$/imu', $txt, $m, PREG_OFFSET_CAPTURE ) ) { return array( $html, array() ); }
	$after = substr( $txt, $m[0][1] + strlen( $m[0][0] ) );
	$lines = array();
	foreach ( preg_split( '/\r\n|\r|\n/', $after ) as $l ) {
		$l = trim( preg_replace( '/^[\s\-\*•·▪●✓✔]+/u', '', $l ) );
		if ( '' !== $l ) { $lines[] = $l; }
	}
	if ( ! $lines ) { return array( $html, array() ); }
	$before = trim( substr( $txt, 0, $m[0][1] ) );
	$clean  = $before ? '<p>' . nl2br( esc_html( $before ) ) . '</p>' : '';
	return array( $clean, $lines );
}
function hitscam_e9_migrate_product( $pid ) {
	$p = wc_get_product( $pid ); if ( ! $p || get_post_meta( $pid, '_hc_specs', true ) ) { return false; }
	foreach ( array( 'description', 'short_description' ) as $fld ) {
		$get = 'get_' . $fld; $set = 'set_' . $fld;
		list( $clean, $specs ) = hitscam_e9_extract_specs( $p->$get() );
		if ( $specs ) { update_post_meta( $pid, '_hc_specs', implode( "\n", $specs ) ); $p->$set( $clean ); $p->save(); return true; }
	}
	return false;
}
add_action( 'save_post_product', function ( $id ) {
	static $busy = false; if ( $busy || wp_is_post_revision( $id ) ) { return; }
	$busy = true; hitscam_e9_migrate_product( $id ); $busy = false;
}, 30 );
add_action( 'init', function () { // একবার: বিদ্যমান সব পণ্য
	if ( get_option( 'hitscam_e9_specs' ) || ! function_exists( 'wc_get_products' ) ) { return; }
	foreach ( wc_get_products( array( 'limit' => -1, 'return' => 'ids', 'status' => array( 'publish', 'draft', 'private' ) ) ) as $id ) { hitscam_e9_migrate_product( $id ); }
	update_option( 'hitscam_e9_specs', 1 );
}, 50 );
add_action( 'woocommerce_product_options_general_product_data', function () {
	global $post; $items = $post ? hitscam_spec_items( $post->ID ) : array(); $icons = hitscam_spec_icons();
	$row = function ( $ic, $nm, $vl ) use ( $icons ) {
		if ( $ic && ! isset( $icons[ $ic ] ) ) { $icons = array( $ic => $ic ) + $icons; }
		$o = '';
		foreach ( $icons as $k => $l ) { $o .= '<option value="' . esc_attr( $k ) . '"' . selected( $ic, $k, false ) . '>' . esc_html( $k . ' — ' . $l ) . '</option>'; }
		return '<tr><td><select name="hc_spec_icon[]">' . $o . '</select></td><td><input type="text" name="hc_spec_name[]" value="' . esc_attr( $nm ) . '" placeholder="নাম (যেমন রেজোলিউশন)"></td><td><input type="text" name="hc_spec_val[]" value="' . esc_attr( $vl ) . '" placeholder="মান (যেমন 4MP)"></td><td><button type="button" class="button hc-sp-del" title="মুছুন">✕</button></td></tr>';
	};
	echo '<div class="options_group hc-specs"><p class="form-field"><label><strong>Specifications / ফিচার</strong></label><span class="description" style="margin-left:0">আইকন বেছে নাম ও মান দিন। পণ্য পেজের "ডিটেলস" ও কার্ডে দেখায়।</span></p>';
	echo '<table class="widefat" style="margin:0 12px 8px;width:calc(100% - 24px)"><thead><tr><th style="width:34%">আইকন</th><th style="width:28%">নাম</th><th>মান</th><th style="width:40px"></th></tr></thead><tbody id="hcSpBody">';
	foreach ( $items as $i ) { echo $row( $i[0], $i[1], $i[2] ); } // phpcs:ignore
	echo '</tbody></table><p style="margin:0 12px 10px"><button type="button" class="button" id="hcSpAdd">+ ফিচার যোগ করুন</button></p>';
	echo '<template id="hcSpTpl">' . $row( 'bi-check2-circle', '', '' ) . '</template>'; // phpcs:ignore
	echo '<style>.hc-specs select,.hc-specs input[type=text]{width:100%;float:none;margin:0}.hc-specs td{padding:4px 6px}</style>';
	echo '<script>(function(){var b=document.getElementById("hcSpBody"),t=document.getElementById("hcSpTpl"),a=document.getElementById("hcSpAdd");if(!b||!t||!a)return;a.addEventListener("click",function(){b.appendChild(t.content.cloneNode(true));});b.addEventListener("click",function(e){if(e.target.classList.contains("hc-sp-del")){e.target.closest("tr").remove();}});})();</script></div>';
} );
add_action( 'woocommerce_process_product_meta', function ( $id ) {
	if ( ! isset( $_POST['hc_spec_icon'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification
	$ic = (array) wp_unslash( $_POST['hc_spec_icon'] ); $nm = (array) wp_unslash( $_POST['hc_spec_name'] ?? array() ); $vl = (array) wp_unslash( $_POST['hc_spec_val'] ?? array() ); // phpcs:ignore
	$lines = array();
	foreach ( $ic as $k => $i ) {
		$i = preg_match( '/^bi-[a-z0-9-]+$/', (string) $i ) ? $i : 'bi-check2-circle';
		$n = trim( str_replace( '|', '/', sanitize_text_field( $nm[ $k ] ?? '' ) ) ); $v = trim( str_replace( '|', '/', sanitize_text_field( $vl[ $k ] ?? '' ) ) );
		if ( '' === $n && '' === $v ) { continue; }
		$lines[] = $i . '|' . $n . '|' . $v;
	}
	update_post_meta( $id, '_hc_specs', implode( "\n", $lines ) );
} );
/** পণ্য পেজে ডিটেলস টেবিলের নিচে স্পেস লিস্ট */
function hitscam_specs_html( $pid ) {
	$s = hitscam_spec_items( $pid ); if ( ! $s ) { return ''; }
	return '<h6 class="fw-bold mt-3">' . esc_html( HITSCAM_SPEC_LABEL ) . '</h6><ul class="spec-list">' . implode( '', array_map( fn( $i ) => '<li><i class="bi ' . esc_attr( $i[0] ) . ' text-brand"></i> ' . ( '' !== $i[1] ? '<b>' . esc_html( $i[1] ) . '</b>' . ( '' !== $i[2] ? ': ' . esc_html( $i[2] ) : '' ) : esc_html( $i[2] ) ) . '</li>', $s ) ) . '</ul>';
}
// কার্ডের info: ভিজিবল অ্যাট্রিবিউট না থাকলে প্রথম ৪ স্পেস
add_filter( 'hitscam_card_info_fallback', function ( $out, $p ) {
	if ( $out ) { return $out; }
	foreach ( array_slice( hitscam_spec_items( $p->get_id() ), 0, 4 ) as $i ) { $out[] = array( $i[0], '' !== $i[1] ? ( '' !== $i[2] ? $i[1] . ': ' . $i[2] : $i[1] ) : $i[2] ); }
	return $out;
}, 10, 2 );

/* ---------- সাবস্ক্রাইব সেকশন (হোম) ---------- */
function hitscam_subscribe_html() {
	return '<section class="container section" id="hcSubscribe"><div class="newsletter"><div class="row align-items-center g-3"><div class="col-lg-6"><h3 class="fw-bold">' . esc_html( hitscam_opt( 'nl_title', 'নতুন পণ্য ও অফারের খবর সবার আগে পান' ) ) . '</h3><p class="mb-0 opacity-75">নতুন পণ্য বা পরিষেবা চালু হলে এবং বিশেষ অফারের সতর্কবার্তা সরাসরি আপনার ইনবক্সে।</p></div><div class="col-lg-6"><form class="input-group input-group-lg" id="nlForm" novalidate><input type="text" class="form-control" name="contact" placeholder="আপনার ই-মেইল বা মোবাইল নাম্বার" required aria-label="ই-মেইল বা মোবাইল"><input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true"><button class="btn btn-brand">সাবস্ক্রাইব</button></form><div class="small mt-2" id="nlMsg"></div></div></div></div></section>';
}
add_action( 'hitscam_after_home', function () { if ( get_option( 'hitscam_show_subscribe', 1 ) ) { echo hitscam_subscribe_html(); } } ); // phpcs:ignore
add_shortcode( 'hitscam_subscribe', 'hitscam_subscribe_html' );
add_action( 'wp_ajax_hc_subscribe', 'hitscam_e9_subscribe' );
add_action( 'wp_ajax_nopriv_hc_subscribe', 'hitscam_e9_subscribe' );
function hitscam_e9_subscribe() {
	check_ajax_referer( 'hitscam', 'nonce' );
	if ( ! empty( $_POST['website'] ) ) { wp_send_json_success(); }
	$c = sanitize_text_field( wp_unslash( $_POST['contact'] ?? '' ) );
	$em = is_email( $c ); $ph = hitscam_normalize_bd_phone( $c );
	if ( ! $em && ! $ph ) { wp_send_json_error( array( 'msg' => 'সঠিক ই-মেইল বা মোবাইল নাম্বার দিন।' ) ); }
	if ( function_exists( 'hitscam_a2_limit' ) && ! hitscam_a2_limit( 'sub', 5, 600 ) ) { wp_send_json_error( array( 'msg' => 'একটু পরে চেষ্টা করুন।' ) ); }
	$key = $em ? strtolower( $c ) : $ph;
	if ( get_posts( array( 'post_type' => 'hc_lead', 'meta_key' => '_hc_sub', 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids', 'post_status' => 'any' ) ) ) { wp_send_json_success( array( 'msg' => 'আপনি আগেই সাবস্ক্রাইব করেছেন ✓' ) ); }
	$id = wp_insert_post( array( 'post_type' => 'hc_lead', 'post_status' => 'publish', 'post_title' => 'সাবস্ক্রাইব: ' . $key ) );
	if ( $id ) { update_post_meta( $id, '_hc_sub', $key ); update_post_meta( $id, '_hc_type', 'subscribe' ); }
	wp_send_json_success( array( 'msg' => 'ধন্যবাদ! সাবস্ক্রাইব সম্পন্ন ✓' ) );
}

/* WooCommerce চেকআউট JS দেশের লোকেল দিয়ে লেবেল/ক্রম বদলায় — BD লোকেলেও আমাদের লেবেল ও ক্রম */
add_filter( 'woocommerce_get_country_locale', function ( $l ) {
	$l['BD'] = array_replace_recursive( $l['BD'] ?? array(), array(
		'first_name' => array( 'priority' => 10 ), 'last_name' => array( 'priority' => 20 ),
		'phone'      => array( 'label' => 'মোবাইল নম্বর', 'required' => true, 'priority' => 30 ),
		'email'      => array( 'priority' => 40 ),
		'address_1'  => array( 'label' => 'পূর্ণ ঠিকানা (বাসা/রোড/এলাকা)', 'priority' => 50 ),
		'city'       => array( 'label' => 'থানা/উপজেলা', 'priority' => 60, 'required' => true ),
		'state'      => array( 'label' => 'জেলা', 'priority' => 70, 'required' => true ),
		'postcode'   => array( 'priority' => 80, 'required' => false ),
		'country'    => array( 'priority' => 90 ),
	) );
	return $l;
} );
add_filter( 'woocommerce_default_address_fields', function ( $f ) {
	foreach ( array( 'first_name' => 10, 'last_name' => 20, 'address_1' => 50, 'city' => 60, 'state' => 70, 'postcode' => 80, 'country' => 90 ) as $k => $p ) { if ( isset( $f[ $k ] ) ) { $f[ $k ]['priority'] = $p; } }
	return $f;
}, 99 );

add_filter( 'woocommerce_account_menu_items', function ( $i ) {
	$bn = array( 'dashboard' => 'ড্যাশবোর্ড', 'orders' => 'অর্ডারসমূহ', 'downloads' => 'ডাউনলোড', 'edit-address' => 'ঠিকানা', 'payment-methods' => 'পেমেন্ট মেথড', 'edit-account' => 'অ্যাকাউন্ট ডিটেইলস', 'customer-logout' => 'লগআউট' );
	foreach ( $bn as $k => $v ) { if ( isset( $i[ $k ] ) ) { $i[ $k ] = $v; } }
	return $i;
} );

/** শর্ট ডেসক্রিপশন না থাকলে: Specifications/ফিচার, তাও না থাকলে দৃশ্যমান Attributes (প্রথম ৫টি) */
function hitscam_pdp_short_fallback( WC_Product $p ) {
	$li = array();
	foreach ( array_slice( hitscam_spec_items( $p->get_id() ), 0, 5 ) as $i ) {
		$li[] = '<li><i class="bi ' . esc_attr( $i[0] ) . ' text-brand"></i> ' . ( '' !== $i[1] ? '<b>' . esc_html( $i[1] ) . '</b>' . ( '' !== $i[2] ? ': ' . esc_html( $i[2] ) : '' ) : esc_html( $i[2] ) ) . '</li>';
	}
	if ( ! $li ) {
		foreach ( $p->get_attributes() as $a ) {
			if ( ! $a->get_visible() ) { continue; }
			$name = $a->get_name(); $val = $p->get_attribute( $name );
			if ( '' === $val ) { continue; }
			$ico = function_exists( 'hitscam_attr_icon' ) ? hitscam_attr_icon( wc_attribute_label( $name, $p ), $name ) : 'bi-check2-circle';
			$li[] = '<li><i class="bi ' . esc_attr( $ico ) . ' text-brand"></i> <b>' . esc_html( wc_attribute_label( $name, $p ) ) . '</b>: ' . esc_html( $val ) . '</li>';
			if ( count( $li ) >= 5 ) { break; }
		}
	}
	return $li ? '<ul class="spec-list small mb-2">' . implode( '', $li ) . '</ul>' : '';
}
