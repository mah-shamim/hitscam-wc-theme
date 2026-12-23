<?php
/**
 * e19 — VERTO ক্যাটালগ থেকে: ক্যাটেগরি/সাব-ক্যাটেগরি তৈরি, মেনুতে বসানো, হোম ব্যানার (v3.9.0)।
 * সেক্টর (ক্যাটেগরি) → পণ্যের ধরন (সাব-ক্যাটেগরি)। সব কিছু idempotent: আবার চালালে ডুপ্লিকেট হয় না।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** slug => array( নাম, icon, array( সাব-slug => নাম ) ) */
function hitscam_catalog_tree() {
	return array(
		'home-cameras'        => array( 'Home', 'bi-house-door', array( 'bulb-cameras' => 'Bulb Cameras', 'indoor-cameras' => 'Indoor Cameras', 'indoor-ptz-cameras' => 'Indoor PTZ Cameras', 'solar-ptz-cameras' => 'Solar PTZ Cameras' ) ),
		'shop-retail-cameras' => array( 'Shop / Retail', 'bi-shop', array( 'dual-lens-indoor-cameras' => 'Dual-lens Indoor Cameras', 'compact-indoor-ptz-cameras' => 'Indoor PTZ Cameras', 'outdoor-ptz-cameras' => 'Outdoor PTZ Cameras', 'dual-lens-ptz-cameras' => 'Dual-lens PTZ Cameras' ) ),
		'garments-factory-cameras' => array( 'Garments / Factory', 'bi-buildings', array( 'multi-lens-ptz-cameras' => 'Multi-lens PTZ Cameras', 'factory-solar-aov-cameras' => 'Solar AOV Cameras' ) ),
		'office-cameras'      => array( 'Office', 'bi-building', array( 'office-indoor-cameras' => 'Indoor Cameras', 'office-ptz-cameras' => 'PTZ Cameras', 'office-solar-ptz-cameras' => 'Solar PTZ Cameras' ) ),
		'farm-agriculture-cameras' => array( 'Farm / Agriculture', 'bi-tree', array( 'farm-solar-aov-cameras' => 'Solar AOV Cameras', 'farm-solar-ptz-cameras' => 'Solar PTZ Cameras' ) ),
		'community-cameras'   => array( 'Mosque / School / Community', 'bi-bank', array( 'solar-streetlight-cameras' => 'Solar Streetlight Cameras', 'led-streetlight-cameras' => 'LED Streetlight Cameras', 'community-solar-ptz-cameras' => 'Solar PTZ Cameras' ) ),
	);
}

/** ক্যাটেগরি তৈরি; নতুন টার্ম সংখ্যা ফেরত */
function hitscam_catalog_seed_cats() {
	if ( ! taxonomy_exists( 'product_cat' ) ) { return 0; }
	$n = 0;
	foreach ( hitscam_catalog_tree() as $slug => $d ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $t ) { $r = wp_insert_term( $d[0], 'product_cat', array( 'slug' => $slug ) ); if ( is_wp_error( $r ) ) { continue; } $pid = (int) $r['term_id']; $n++; } else { $pid = (int) $t->term_id; }
		foreach ( $d[2] as $ss => $sn ) {
			if ( ! get_term_by( 'slug', $ss, 'product_cat' ) ) { $r = wp_insert_term( $sn, 'product_cat', array( 'slug' => $ss, 'parent' => $pid ) ); if ( ! is_wp_error( $r ) ) { $n++; } }
		}
	}
	return $n;
}

/** প্রধান মেনুতে "সেক্টর অনুযায়ী" আইটেম (সেক্টর → সাব-ক্যাটেগরি); একবারই যোগ হয় */
function hitscam_catalog_seed_menu() {
	$locs = get_nav_menu_locations(); $m = ! empty( $locs['primary'] ) ? (int) $locs['primary'] : 0;
	if ( ! $m ) {
		$m = wp_create_nav_menu( 'প্রধান মেনু' ); if ( is_wp_error( $m ) ) { return 0; }
		$locs['primary'] = $m; set_theme_mod( 'nav_menu_locations', $locs );
	}
	foreach ( (array) wp_get_nav_menu_items( $m ) as $it ) { if ( 'hc-sector-root' === get_post_meta( $it->ID, '_hc_cat_menu', true ) ) { return 0; } }
	$root = wp_update_nav_menu_item( $m, 0, array( 'menu-item-title' => 'সেক্টর অনুযায়ী', 'menu-item-url' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) . '#sectors' : home_url( '/' ), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
	if ( is_wp_error( $root ) ) { return 0; }
	update_post_meta( $root, '_hc_cat_menu', 'hc-sector-root' ); $n = 1;
	foreach ( hitscam_catalog_tree() as $slug => $d ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' ); if ( ! $t ) { continue; }
		$p = wp_update_nav_menu_item( $m, 0, array( 'menu-item-title' => $d[0], 'menu-item-object' => 'product_cat', 'menu-item-object-id' => $t->term_id, 'menu-item-type' => 'taxonomy', 'menu-item-parent-id' => $root, 'menu-item-status' => 'publish' ) ); $n++;
		if ( is_wp_error( $p ) ) { continue; }
		foreach ( $d[2] as $ss => $sn ) {
			$c = get_term_by( 'slug', $ss, 'product_cat' ); if ( ! $c ) { continue; }
			wp_update_nav_menu_item( $m, 0, array( 'menu-item-title' => $sn, 'menu-item-object' => 'product_cat', 'menu-item-object-id' => $c->term_id, 'menu-item-type' => 'taxonomy', 'menu-item-parent-id' => $p, 'menu-item-status' => 'publish' ) ); $n++;
		}
	}
	return $n;
}

// ── ব্যানার (হোম হিরো স্লাইডার; ছবি ছাড়াই গ্রেডিয়েন্ট+আইকন, চাইলে ছবি URL) ──
const HITSCAM_BANNERS_DEFAULT = "# আইকন|শিরোনাম|সাব-টেক্সট|বাটন|লিংক (cat:স্লাগ = ক্যাটেগরি, নয়তো পুরো URL)|ব্যাকগ্রাউন্ড ছবি URL (ঐচ্ছিক)\nbi-house-door|ঘরের জন্য Wi-Fi ক্যামেরা|ফ্ল্যাট, ফ্যামিলি রুম ও গেটের জন্য — সোলার অপশনসহ|হোম ক্যামেরা দেখুন|cat:home-cameras|\nbi-shop|দোকান ও শোরুমের নিরাপত্তা|ক্যাশ কাউন্টার, শাটার এন্ট্রি ও স্টকরুম কভার করুন|দোকানের ক্যামেরা দেখুন|cat:shop-retail-cameras|\nbi-buildings|গার্মেন্টস ও ফ্যাক্টরির জন্য মাল্টি-লেন্স ক্যামেরা|গেট, লোডিং বে ও ওয়্যারহাউস — ৩ PTZ হেড ও ১০x জুম|ফ্যাক্টরি ক্যামেরা দেখুন|cat:garments-factory-cameras|\nbi-building|অফিসের জন্য স্মার্ট ক্যামেরা|রিসেপশন, করিডোর ও পার্কিং এন্ট্রি|অফিস ক্যামেরা দেখুন|cat:office-cameras|\nbi-tree|ফার্ম ও মাছের খামারের সোলার ক্যামেরা|Wi-Fi নেই এমন জায়গায় 4G সোলার AOV ক্যামেরা|ফার্ম ক্যামেরা দেখুন|cat:farm-agriculture-cameras|\nbi-bank|মসজিদ, স্কুল ও কমিউনিটির জন্য সোলার স্ট্রিটলাইট ক্যামেরা|গেট ও সাধারণ পথে আলো ও নিরাপত্তা একসাথে|কমিউনিটি ক্যামেরা দেখুন|cat:community-cameras|";

add_action( 'admin_menu', function () {
	if ( ! function_exists( 'hitscam_e11_page' ) ) { return; }
	hitscam_e11_page( array(
		'slug' => 'hitscam-banners', 'title' => 'হোম ব্যানার', 'opt' => 'hitscam_banners', 'default' => HITSCAM_BANNERS_DEFAULT, 'noun' => 'ব্যানার',
		'help' => 'হোম পেজের স্লাইডারের শুরুতে দেখায়। লিংকে <code>cat:home-cameras</code> লিখলে ওই ক্যাটেগরির পেজে যাবে। ব্যাকগ্রাউন্ড ছবি না দিলে সুন্দর গ্রেডিয়েন্ট ব্যবহার হয়।',
		'required' => 'title', 'cols' => array( 'icon', 'title', 'btn' ),
		'fields' => array(
			'icon'  => array( 'label' => 'আইকন (Bootstrap Icons)', 'type' => 'icon', 'default' => 'bi-camera-video' ),
			'title' => array( 'label' => 'শিরোনাম', 'ph' => 'ঘরের জন্য Wi-Fi ক্যামেরা' ),
			'text'  => array( 'label' => 'সাব-টেক্সট', 'ph' => 'ফ্ল্যাট, ফ্যামিলি রুম ও গেটের জন্য' ),
			'btn'   => array( 'label' => 'বাটন', 'ph' => 'দেখুন' ),
			'url'   => array( 'label' => 'লিংক', 'ph' => 'cat:home-cameras' ),
			'img'   => array( 'label' => 'ব্যাকগ্রাউন্ড ছবি URL (ঐচ্ছিক)', 'ph' => 'https://…' ),
		),
	), 'manage_woocommerce', 13 );
}, 20 );

function hitscam_home_banners() {
	$out = array();
	foreach ( hitscam_e0_lines( 'hitscam_banners', HITSCAM_BANNERS_DEFAULT ) as $r ) {
		if ( count( $r ) < 2 || '' === $r[1] ) { continue; }
		$u = $r[4] ?? '';
		if ( 0 === strpos( $u, 'cat:' ) ) { $t = get_term_by( 'slug', substr( $u, 4 ), 'product_cat' ); $u = $t && ! is_wp_error( $l = get_term_link( $t ) ) ? $l : ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ); }
		$out[] = array( 'icon' => $r[0] ?: 'bi-camera-video', 'title' => $r[1], 'text' => $r[2] ?? '', 'btn' => ( $r[3] ?? '' ) ?: 'দেখুন', 'url' => $u ?: home_url( '/' ), 'img' => esc_url_raw( $r[5] ?? '' ) );
	}
	return apply_filters( 'hitscam_home_banners', $out );
}
/** হিরো স্লাইডারের জন্য ব্যানার স্লাইড HTML */
function hitscam_home_banner_slides() {
	$cls = array( 'hero-1', 'hero-2', 'hero-3' ); $h = '';
	foreach ( hitscam_home_banners() as $i => $b ) {
		$st = $b['img'] ? ' style="background-image:linear-gradient(90deg,rgba(15,23,42,.72),rgba(15,23,42,.15)),url(' . esc_url( $b['img'] ) . ');background-size:cover;background-position:center;color:#fff"' : '';
		$h .= '<div class="hero-slide hc-banner ' . esc_attr( $cls[ $i % 3 ] ) . '"' . $st . '><div class="row align-items-center w-100"><div class="col-md-8"><span class="badge bg-danger mb-2">' . esc_html( 'সেক্টর অনুযায়ী' ) . '</span><h1>' . esc_html( $b['title'] ) . '</h1><p class="lead">' . esc_html( $b['text'] ) . '</p><a href="' . esc_url( $b['url'] ) . '" class="btn btn-brand btn-lg">' . esc_html( $b['btn'] ) . '</a></div><div class="col-md-4 d-none d-md-block text-center"><i class="bi ' . esc_attr( $b['icon'] ) . '" style="font-size:7rem;opacity:.85"></i></div></div></div>';
	}
	return $h;
}

// ── অ্যাডমিন: Products → Categories পেজে সেটআপ বাটন ──
add_action( 'admin_init', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['hc_cat_setup'] ) || ! check_admin_referer( 'hc_cat_setup' ) ) { return; }
	$a = sanitize_key( $_POST['hc_cat_setup'] ); $msg = '';
	if ( 'cats' === $a || 'all' === $a ) { $msg .= hitscam_catalog_seed_cats() . 'টি নতুন ক্যাটেগরি/সাব-ক্যাটেগরি। '; }
	if ( 'menu' === $a || 'all' === $a ) { $m = hitscam_catalog_seed_menu(); $msg .= $m ? $m . 'টি মেনু আইটেম যোগ হয়েছে।' : 'মেনুতে আগেই আছে।'; }
	set_transient( 'hc_catsetup_msg_' . get_current_user_id(), $msg, 60 );
	wp_safe_redirect( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) ); exit;
} );
add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || 'edit-product_cat' !== $s->id ) { return; }
	$m = get_transient( 'hc_catsetup_msg_' . get_current_user_id() );
	if ( $m ) { delete_transient( 'hc_catsetup_msg_' . get_current_user_id() ); echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
	echo '<div class="notice notice-info" style="padding:10px 16px"><p><b>VERTO ক্যাটালগ সেটআপ:</b> ৬টি সেক্টর (Home, Shop / Retail, Garments / Factory, Office, Farm / Agriculture, Mosque / School / Community) ও তাদের সাব-ক্যাটেগরি (পণ্যের ধরন) তৈরি হবে। হোম ব্যানার এডিট: <b>HitsCam → হোম ব্যানার</b>।</p><form method="post" style="display:flex;gap:8px;flex-wrap:wrap">'; wp_nonce_field( 'hc_cat_setup' );
	echo '<button class="button button-primary" name="hc_cat_setup" value="all">ক্যাটেগরি + মেনু তৈরি করুন</button><button class="button" name="hc_cat_setup" value="cats">শুধু ক্যাটেগরি</button><button class="button" name="hc_cat_setup" value="menu">শুধু মেনুতে যোগ</button></form></div>';
}, 11 );
