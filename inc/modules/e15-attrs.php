<?php
/**
 * e15 — Products → Attributes: ব্যাখ্যা + ডেমো অ্যাট্রিবিউট/টার্ম + নমুনা পণ্যে বসানো (v3.5.0)।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** ডেমো অ্যাট্রিবিউট: slug => array( নাম, array( টার্ম-স্লাগ => টার্ম-নাম ) ) */
function hitscam_attr_demo() {
	$mp = array( '1 MP', '1.3 MP', array( '1-over-3mp', '1/3 MP' ), '2 MP', '3 MP', '4 MP', '6 MP', '8 MP' );
	return array(
		'color'        => array( 'Colour', array( 'black' => 'Black', 'white' => 'White', 'silver' => 'Silver' ) ),
		'resolution'   => array( 'Camera Resolution', hitscam_attr_terms( $mp ) ),
		'connectivity' => array( 'Connection', array( 'wifi' => 'Wi-Fi', '4g-sim' => '4G', '4g-or-wifi' => '4G or Wi-Fi' ) ),
		'storage'      => array( 'SD Card / Storage', hitscam_attr_terms( array( '128 GB', '512 GB', '1 TB', 'TF card' ) ) ),
		'cam-type'     => array( 'Camera Type', hitscam_attr_terms( array( 'Indoor', 'Outdoor', 'Indoor PTZ', 'Outdoor PTZ', 'Bulb Camera', 'Solar PTZ', 'Solar AOV', 'Solar Streetlight', 'LED Streetlight' ) ) ),
		'sector'       => array( 'Use Case / Sector', hitscam_attr_terms( array( 'Home', 'Shop / Retail', 'Garments / Factory', 'Office', 'Farm / Agriculture', 'Mosque / School / Community' ) ) ),
		'aov'          => array( 'AOV', hitscam_attr_terms( array( 'Always-on Video' ) ) ),
		'audio'        => array( 'Audio', hitscam_attr_terms( array( 'Two-way audio' ) ) ),
		'battery-cap'  => array( 'Battery Capacity', hitscam_attr_terms( array( '4,000 mAh', '8,000 mAh', '16,000 mAh' ) ) ),
		'cam-lens'     => array( 'Camera Lens', hitscam_attr_terms( array( 'Single-lens', 'Dual-lens', 'Triple-lens', 'Four-lens' ) ) ),
		'detection'    => array( 'Detection', hitscam_attr_terms( array( 'Human detection', 'Motion alerts' ) ) ),
		'digital-zoom' => array( 'Zoom', hitscam_attr_terms( array( '10x optical zoom' ) ) ),
		'display-size' => array( 'Camera Head Size', hitscam_attr_terms( array( '1.5-inch', '2-inch', '2.5-inch', '2.8-inch', '3-inch', '3.5-inch' ) ) ),
		'led-power'    => array( 'LED Power', hitscam_attr_terms( array( '180 W', '250 W', '380 W' ) ) ),
		'light'        => array( 'Light / Night Vision', hitscam_attr_terms( array( 'Color night vision', 'Dual light' ) ) ),
		'op-mode'      => array( 'Operating Mode', hitscam_attr_terms( array( 'PTZ', 'AOV', 'Solar' ) ) ),
		'protection'   => array( 'Protection Rating', hitscam_attr_terms( array( 'IP66' ) ) ),
		'solar-panel'  => array( 'Solar Panel Power', hitscam_attr_terms( array( '5 W', '8 W', '15 W', '16 W' ) ) ),
		'video-codec'  => array( 'Video Codec', hitscam_attr_terms( array( 'H.264', 'H.265' ) ) ),
		'view'         => array( 'View', hitscam_attr_terms( array( 'Two views', 'Three views' ) ) ),
		'version'      => array( 'Version', hitscam_attr_terms( array( 'F', 'H', 'L', 'Standard', 'Silver Gray' ) ) ),
		'ptz-head'     => array( 'PTZ Head', hitscam_attr_terms( array( '3 PTZ heads' ) ) ),
		'voice-alarm'  => array( 'Voice Alarm', hitscam_attr_terms( array( 'Voice alarm' ) ) ),
		'smart-track'  => array( 'Smart Tracking', hitscam_attr_terms( array( 'Yes', 'No' ) ) ),
		'cam-movement' => array( 'Camera Movement', hitscam_attr_terms( array( 'Pan', 'Tilt', 'Zoom' ) ) ),
		'daylight-rng' => array( 'Daylight Range', hitscam_attr_terms( array( '10 m', '20 m', '30 m', '50 m', '100 m' ) ) ),
		'night-rng'    => array( 'Night Vision Range', hitscam_attr_terms( array( '5 m', '10 m', '15 m', '20 m', '30 m', '50 m', '100 m' ) ) ),
		'solar-power'  => array( 'Solar Power', hitscam_attr_terms( array( 'Solar powered' ) ) ),
	);
}
/** নামের তালিকা → slug => নাম (বা array( slug, নাম )) */
function hitscam_attr_terms( $names ) {
	$o = array();
	foreach ( $names as $n ) {
		if ( is_array( $n ) ) { $o[ $n[0] ] = $n[1]; continue; }
		$o[ sanitize_title( str_replace( array( ' ', ',' ), '', $n ) ) ] = $n;
	}
	return $o;
}

/** পুরনো (বাংলা/ডুপ্লিকেট) ডেমো টার্ম: slug => নতুন ইংরেজি নাম — ব্যবহার না হলে মুছে ফেলা হয়, হলে নাম ঠিক হয় */
function hitscam_attr_legacy() {
	return array(
		'pa_resolution' => array( '5mp' => '5 MP' ),
		'pa_connectivity' => array( 'ethernet-poe' => 'LAN / PoE' ),
		'pa_storage' => array( 'micro-sd' => 'Micro SD card', 'cloud' => 'Cloud', 'nvr' => 'NVR / DVR' ),
		'pa_cam-type' => array( 'dome' => 'Dome', 'bullet' => 'Bullet', 'ptz' => 'PTZ', 'mini' => 'Mini / Spy' ),
	);
}
/** ডেমো অ্যাট্রিবিউট ইউনিক ও ইংরেজি করা: নাম/টার্ম-নাম ঠিক, ডুপ্লিকেট নাম মার্জ, অব্যবহৃত পুরনো টার্ম মোছা */
function hitscam_attr_tidy() {
	if ( ! function_exists( 'wc_update_attribute' ) ) { return 0; }
	$n = 0;
	foreach ( hitscam_attr_demo() as $slug => $d ) {
		$id = wc_attribute_taxonomy_id_by_name( $slug ); if ( ! $id ) { continue; }
		$a = wc_get_attribute( $id );
		if ( $a && $a->name !== $d[0] ) { $r = wc_update_attribute( $id, array( 'name' => $d[0], 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => (bool) $a->has_archives ) ); if ( ! is_wp_error( $r ) ) { $n++; } }
		$tax = wc_attribute_taxonomy_name( $slug ); delete_transient( 'wc_attribute_taxonomies' );
		if ( ! taxonomy_exists( $tax ) ) { register_taxonomy( $tax, array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false ) ); }
		foreach ( $d[1] as $ts => $tn ) {
			$t = get_term_by( 'slug', $ts, $tax );
			if ( $t && $t->name !== $tn ) { wp_update_term( $t->term_id, $tax, array( 'name' => $tn ) ); $n++; }
		}
		foreach ( hitscam_attr_legacy()[ $tax ] ?? array() as $ts => $tn ) {
			$t = get_term_by( 'slug', $ts, $tax ); if ( ! $t ) { continue; }
			if ( 0 === (int) $t->count ) { wp_delete_term( $t->term_id, $tax ); $n++; } elseif ( $t->name !== $tn ) { wp_update_term( $t->term_id, $tax, array( 'name' => $tn ) ); $n++; }
		}
		// একই নামের ডুপ্লিকেট টার্ম: অব্যবহৃত হলে মুছি
		$seen = array();
		foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) ) as $t ) {
			$k = strtolower( preg_replace( '/[\s\-]/', '', $t->name ) );
			if ( isset( $seen[ $k ] ) && 0 === (int) $t->count ) { wp_delete_term( $t->term_id, $tax ); $n++; } else { $seen[ $k ] = 1; }
		}
	}
	return $n;
}

/** অ্যাট্রিবিউট + টার্ম তৈরি (আগে থেকে থাকলে বাদ); তৈরি টার্ম সংখ্যা ফেরত */
function hitscam_attr_seed() {
	if ( ! function_exists( 'wc_create_attribute' ) ) { return 0; }
	$n = 0;
	foreach ( hitscam_attr_demo() as $slug => $d ) {
		$id = wc_attribute_taxonomy_id_by_name( $slug );
		if ( ! $id ) {
			$id = wc_create_attribute( array( 'name' => $d[0], 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
			if ( is_wp_error( $id ) ) { continue; }
			delete_transient( 'wc_attribute_taxonomies' );
			$n++;
		}
		$tax = wc_attribute_taxonomy_name( $slug );
		if ( ! taxonomy_exists( $tax ) ) { register_taxonomy( $tax, array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false ) ); }
		foreach ( $d[1] as $ts => $tn ) {
			if ( ! term_exists( $ts, $tax ) ) { $r = wp_insert_term( $tn, $tax, array( 'slug' => $ts ) ); if ( ! is_wp_error( $r ) ) { $n++; } }
		}
	}
	return $n + hitscam_attr_tidy();
}

/** প্রথম $limit টি পণ্যে নমুনা হিসেবে বসানো (যেসব পণ্যে আগে থেকে ডেমো অ্যাট্রিবিউট নেই) */
function hitscam_attr_assign( $limit = 5 ) {
	$done = 0; $demo = hitscam_attr_demo(); $i = 0;
	foreach ( wc_get_products( array( 'limit' => $limit, 'status' => 'publish', 'return' => 'objects' ) ) as $p ) {
		$attrs = $p->get_attributes(); $pos = count( $attrs );
		foreach ( array_slice( $demo, 0, 8, true ) as $slug => $d ) {
			$tax = wc_attribute_taxonomy_name( $slug );
			if ( isset( $attrs[ $tax ] ) || ! taxonomy_exists( $tax ) ) { continue; }
			$keys = array_keys( $d[1] ); $ts = $keys[ ( $i + $pos ) % count( $keys ) ];
			$term = get_term_by( 'slug', $ts, $tax ); if ( ! $term ) { continue; }
			$a = new WC_Product_Attribute();
			$a->set_id( wc_attribute_taxonomy_id_by_name( $slug ) ); $a->set_name( $tax ); $a->set_options( array( $term->term_id ) );
			$a->set_position( $pos++ ); $a->set_visible( true ); $a->set_variation( false );
			$attrs[ $tax ] = $a;
		}
		$p->set_attributes( $attrs ); $p->save(); $done++; $i++;
	}
	return $done;
}

add_action( 'admin_init', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['hc_attr_demo'] ) || ! check_admin_referer( 'hc_attr_demo' ) ) { return; }
	$msg = '';
	if ( 'seed' === $_POST['hc_attr_demo'] || 'both' === $_POST['hc_attr_demo'] ) { $msg .= hitscam_attr_seed() . 'টি নতুন অ্যাট্রিবিউট/টার্ম তৈরি। '; }
	if ( 'tidy' === $_POST['hc_attr_demo'] ) { $msg .= hitscam_attr_tidy() . 'টি পরিবর্তন (নাম ঠিক/ডুপ্লিকেট-পুরনো টার্ম মোছা)। '; }
	if ( 'both' === $_POST['hc_attr_demo'] ) { $msg .= hitscam_attr_assign( 5 ) . 'টি পণ্যে নমুনা বসানো।'; }
	set_transient( 'hc_attr_msg_' . get_current_user_id(), $msg, 60 );
	wp_safe_redirect( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); exit;
} );

add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || 'product_page_product_attributes' !== $s->id ) { return; }
	$m = get_transient( 'hc_attr_msg_' . get_current_user_id() );
	if ( $m ) { delete_transient( 'hc_attr_msg_' . get_current_user_id() ); echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
	echo '<div class="notice notice-info" style="padding:12px 16px"><p style="margin-top:0"><strong>অ্যাট্রিবিউট কী কাজ করে?</strong></p><ul style="list-style:disc;margin-left:20px">';
	echo '<li><b>ফিল্টার:</b> শপ পেজের সাইডবারে "রং / রেজোলিউশন" দিয়ে পণ্য ছাঁকা যায় (Layered Nav উইজেট)।</li>';
	echo '<li><b>ভ্যারিয়েশন:</b> একই পণ্যের রং/সাইজ ভেদে আলাদা দাম ও স্টক (Variable Product-এ "Used for variations" টিক দিন)।</li>';
	echo '<li><b>পণ্য পেজে তথ্য:</b> "Additional information"-এ ও কার্ডের ছোট ইনফোতে দেখায়।</li></ul>';
	echo '<p>ব্যবহার: এখানে অ্যাট্রিবিউট (যেমন রং) তৈরি → <b>Configure terms</b>-এ মান (কালো/সাদা) যোগ → পণ্য এডিটে <b>Attributes</b> ট্যাবে বেছে নিন।</p>';
	echo '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap">'; wp_nonce_field( 'hc_attr_demo' );
	echo '<button class="button button-primary" name="hc_attr_demo" value="seed">ডেমো অ্যাট্রিবিউট যোগ করুন (রং, রেজোলিউশন, কানেকশন, স্টোরেজ, ক্যামেরা টাইপ, লেন্স, ব্যাটারি, সোলার ইত্যাদি ২৫টি)</button>';
	echo '<button class="button" name="hc_attr_demo" value="tidy">ডেমো অ্যাট্রিবিউট ইউনিক ও ইংরেজি করুন</button>';
	echo '<button class="button" name="hc_attr_demo" value="both" onclick="return confirm(\'প্রথম ৫টি পণ্যে নমুনা অ্যাট্রিবিউট বসবে। চালিয়ে যাবেন?\')">ডেমো যোগ + প্রথম ৫টি পণ্যে বসান</button></form></div>';
} );
