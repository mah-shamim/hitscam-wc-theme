<?php
/**
 * e18 — অ্যাট্রিবিউটের নাম অনুযায়ী আইকন (v3.8.0): ডিফল্ট ম্যাপ + অ্যাডমিন থেকে বদলানো যায়।
 * ব্যবহার: শপ কার্ডের ইনফো, পণ্য পেজের স্পেক তালিকা, WooCommerce "Additional information" ট্যাব।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** অ্যাট্রিবিউট slug (pa_ ছাড়া) => Bootstrap Icon */
function hitscam_attr_icon_defaults() {
	return array(
		'aov' => 'bi-record-btn', 'audio' => 'bi-volume-up', 'battery-cap' => 'bi-battery-charging', 'cam-lens' => 'bi-record-circle',
		'resolution' => 'bi-badge-hd', 'connectivity' => 'bi-wifi', 'detection' => 'bi-person-bounding-box', 'digital-zoom' => 'bi-zoom-in',
		'display-size' => 'bi-aspect-ratio', 'led-power' => 'bi-lightbulb', 'light' => 'bi-moon-stars', 'op-mode' => 'bi-gear',
		'protection' => 'bi-droplet', 'storage' => 'bi-sd-card', 'solar-panel' => 'bi-brightness-high', 'video-codec' => 'bi-film',
		'view' => 'bi-layout-split', 'version' => 'bi-tag', 'ptz-head' => 'bi-bounding-box', 'voice-alarm' => 'bi-megaphone',
		'smart-track' => 'bi-crosshair', 'cam-type' => 'bi-camera-video', 'cam-movement' => 'bi-arrows-move', 'solar-power' => 'bi-sun',
		'sector' => 'bi-geo-alt', 'color' => 'bi-palette', 'daylight-rng' => 'bi-sun', 'night-rng' => 'bi-moon-stars',
	);
}

/** একটি অ্যাট্রিবিউটের আইকন: অ্যাডমিন-সেট → ডিফল্ট ম্যাপ → '' (পুরনো নাম-ভিত্তিক অনুমান ব্যবহার হবে) */
function hitscam_attr_icon_for( $tax ) {
	$slug = 0 === strpos( (string) $tax, 'pa_' ) ? substr( $tax, 3 ) : (string) $tax;
	if ( '' === $slug ) { return ''; }
	$set = (array) get_option( 'hitscam_attr_icons', array() );
	$ic  = $set[ $slug ] ?? ( hitscam_attr_icon_defaults()[ $slug ] ?? '' );
	return preg_match( '/^bi-[a-z0-9-]+$/', (string) $ic ) ? $ic : '';
}

// WooCommerce "Additional information" ট্যাব: লেবেলের আগে আইকন
add_filter( 'woocommerce_display_product_attributes', function ( $rows ) {
	foreach ( $rows as $k => $r ) {
		if ( 0 !== strpos( $k, 'attribute_' ) ) { continue; }
		$ic = hitscam_attr_icon_for( substr( $k, 10 ) );
		if ( $ic ) { $rows[ $k ]['label'] = '<i class="bi ' . esc_attr( $ic ) . ' text-brand" aria-hidden="true"></i> ' . $r['label']; }
	}
	return $rows;
}, 20 );

// অ্যাডমিন: Products → Attributes পেজে আইকন বাছাই
add_action( 'admin_init', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['hc_attr_icons'] ) || ! check_admin_referer( 'hc_attr_icons' ) ) { return; }
	$o = array();
	foreach ( (array) ( $_POST['ic'] ?? array() ) as $slug => $ic ) {
		$slug = sanitize_key( $slug ); $ic = sanitize_text_field( wp_unslash( $ic ) );
		if ( $slug && ( '' === $ic || preg_match( '/^bi-[a-z0-9-]+$/', $ic ) ) ) { $o[ $slug ] = $ic; }
	}
	update_option( 'hitscam_attr_icons', $o );
	set_transient( 'hc_attr_msg_' . get_current_user_id(), 'আইকন সংরক্ষিত।', 60 );
	wp_safe_redirect( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); exit;
} );
add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || 'product_page_product_attributes' !== $s->id || ! function_exists( 'wc_get_attribute_taxonomies' ) ) { return; }
	$labels = function_exists( 'hitscam_spec_icons' ) ? hitscam_spec_icons() : array();
	$icons  = array_unique( array_merge( array_keys( $labels ), array_values( hitscam_attr_icon_defaults() ) ) );
	sort( $icons );
	$set = (array) get_option( 'hitscam_attr_icons', array() );
	echo '<div class="notice notice-info" style="padding:10px 16px"><details><summary><b>অ্যাট্রিবিউটের আইকন</b> (নাম অনুযায়ী ডিফল্ট বসানো আছে; এখান থেকে বদলান)</summary><form method="post" style="margin-top:8px">'; wp_nonce_field( 'hc_attr_icons' );
	echo '<link rel="stylesheet" href="' . esc_url( get_template_directory_uri() . '/assets/vendor/icons/bootstrap-icons.min.css' ) . '"><table class="widefat striped" style="max-width:640px"><thead><tr><th>অ্যাট্রিবিউট</th><th>আইকন</th><th></th></tr></thead><tbody>';
	foreach ( wc_get_attribute_taxonomies() as $t ) {
		$slug = $t->attribute_name; $cur = $set[ $slug ] ?? ( hitscam_attr_icon_defaults()[ $slug ] ?? '' );
		echo '<tr><td>' . esc_html( $t->attribute_label ) . ' <small>(' . esc_html( $slug ) . ')</small></td><td><select name="ic[' . esc_attr( $slug ) . ']" onchange="this.parentNode.nextSibling.firstChild.className=\'bi \'+this.value"><option value="">— অটো —</option>';
		foreach ( $icons as $i ) { echo '<option value="' . esc_attr( $i ) . '" ' . selected( $cur, $i, false ) . '>' . esc_html( ( $labels[ $i ] ?? '' ) ? $labels[ $i ] . ' — ' . $i : $i ) . '</option>'; }
		echo '</select></td><td><i class="bi ' . esc_attr( $cur ) . '" style="font-size:18px"></i></td></tr>';
	}
	echo '</tbody></table><p><button class="button button-primary" name="hc_attr_icons" value="1">আইকন সেভ করুন</button></p></form></details></div>';
}, 11 );
