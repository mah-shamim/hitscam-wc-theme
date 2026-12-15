<?php
/**
 * e15 — Products → Attributes: ব্যাখ্যা + ডেমো অ্যাট্রিবিউট/টার্ম + নমুনা পণ্যে বসানো (v3.5.0)।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** ডেমো অ্যাট্রিবিউট: slug => array( নাম, array( টার্ম-স্লাগ => টার্ম-নাম ) ) */
function hitscam_attr_demo() {
	return array(
		'color'        => array( 'রং', array( 'black' => 'কালো', 'white' => 'সাদা', 'silver' => 'সিলভার' ) ),
		'resolution'   => array( 'রেজোলিউশন', array( '2mp' => '2MP', '3mp' => '3MP', '4mp' => '4MP', '5mp' => '5MP', '8mp' => '8MP (4K)' ) ),
		'connectivity' => array( 'কানেক্টিভিটি', array( 'wifi' => 'ওয়াইফাই', '4g-sim' => '4G সিম', 'ethernet-poe' => 'LAN / PoE' ) ),
		'storage'      => array( 'স্টোরেজ', array( 'micro-sd' => 'মাইক্রো SD কার্ড', 'cloud' => 'ক্লাউড', 'nvr' => 'NVR / DVR' ) ),
		'cam-type'     => array( 'ক্যামেরা টাইপ', array( 'dome' => 'ডোম', 'bullet' => 'বুলেট', 'ptz' => 'PTZ (ঘোরানো)', 'mini' => 'মিনি / স্পাই' ) ),
	);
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
	return $n;
}

/** প্রথম $limit টি পণ্যে নমুনা হিসেবে বসানো (যেসব পণ্যে আগে থেকে ডেমো অ্যাট্রিবিউট নেই) */
function hitscam_attr_assign( $limit = 5 ) {
	$done = 0; $demo = hitscam_attr_demo(); $i = 0;
	foreach ( wc_get_products( array( 'limit' => $limit, 'status' => 'publish', 'return' => 'objects' ) ) as $p ) {
		$attrs = $p->get_attributes(); $pos = count( $attrs );
		foreach ( $demo as $slug => $d ) {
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
	echo '<button class="button button-primary" name="hc_attr_demo" value="seed">ডেমো অ্যাট্রিবিউট যোগ করুন (রং, রেজোলিউশন, কানেক্টিভিটি, স্টোরেজ, ক্যামেরা টাইপ)</button>';
	echo '<button class="button" name="hc_attr_demo" value="both" onclick="return confirm(\'প্রথম ৫টি পণ্যে নমুনা অ্যাট্রিবিউট বসবে। চালিয়ে যাবেন?\')">ডেমো যোগ + প্রথম ৫টি পণ্যে বসান</button></form></div>';
} );
