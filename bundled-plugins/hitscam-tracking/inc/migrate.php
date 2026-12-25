<?php
/** PixelYourSite (Free/PRO) থেকে সেটিংস মাইগ্রেশন + প্লাগইন ডিঅ্যাক্টিভেট (ডাবল ট্র্যাকিং এড়াতে) — v1.6.0 */
defined( 'ABSPATH' ) || exit;

function hctrk_pys_plugins() {
	$o = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( false !== stripos( $p, 'pixelyoursite' ) || false !== stripos( $p, 'facebook-pixel-master' ) ) { $o[] = $p; } }
	return $o;
}
/** অপশন অ্যারে থেকে প্রথম অ-খালি মান (অ্যারে হলে প্রথম উপাদান/নেস্টেড) */
function hctrk_pys_pick( $arr, array $keys ) {
	foreach ( $keys as $k ) {
		if ( ! is_array( $arr ) || ! isset( $arr[ $k ] ) ) { continue; }
		$v = $arr[ $k ];
		while ( is_array( $v ) ) { $v = reset( $v ); }
		$v = is_string( $v ) || is_numeric( $v ) ? trim( (string) $v ) : '';
		if ( '' !== $v ) { return $v; }
	}
	return '';
}
function hctrk_pys_all( $arr, $k ) {
	$o = array(); if ( ! is_array( $arr ) || ! isset( $arr[ $k ] ) ) { return $o; }
	if ( is_array( $arr[ $k ] ) ) { array_walk_recursive( $arr[ $k ], function ( $v ) use ( &$o ) { if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) { $o[] = trim( (string) $v ); } } ); }
	elseif ( is_scalar( $arr[ $k ] ) ) { $o[] = trim( (string) $arr[ $k ] ); }
	return array_values( array_unique( array_filter( $o ) ) );
}

/** মাইগ্রেট: [কী => মান] যা বসানো হলো */
function hctrk_pys_migrate() {
	$raw = (array) get_option( 'hctrk', array() ); $done = array();
	$fb = (array) get_option( 'pys_facebook', array() ); $ga = (array) get_option( 'pys_ga', array() ); $gtm = (array) get_option( 'pys_gtm', array() ); $tt = (array) get_option( 'pys_tiktok', array() );
	$core = (array) get_option( 'pys_core', array() );

	// Meta Pixel + CAPI
	$px = implode( ',', array_filter( array_map( fn( $x ) => preg_replace( '/\D/', '', $x ), array_merge( hctrk_pys_all( $fb, 'pixel_id' ), hctrk_pys_all( $fb, 'main_pixel' ), hctrk_pys_all( $fb, 'additional_pixels' ) ) ) ) );
	$tok = hctrk_pys_pick( $fb, array( 'server_access_api_token', 'capi_token', 'access_token' ) ); $tc = hctrk_pys_pick( $fb, array( 'test_api_event_code', 'test_event_code' ) );
	if ( $px && empty( $raw['meta']['pixel_id'] ) ) { $raw['meta']['pixel_id'] = $px; $raw['meta']['enabled'] = 1; $done['meta.pixel_id'] = $px; }
	if ( $tok && empty( $raw['meta']['token'] ) ) { $raw['meta']['token'] = $tok; $raw['meta']['capi'] = 1; $done['meta.token'] = '••••'; }
	if ( $tc && empty( $raw['meta']['test_code'] ) ) { $raw['meta']['test_code'] = $tc; $done['meta.test_code'] = $tc; }
	// GA4 / Google Ads
	foreach ( hctrk_pys_all( $ga, 'tracking_id' ) as $id ) {
		$id = strtoupper( $id );
		if ( 0 === strpos( $id, 'G-' ) && empty( $raw['google']['ga4_id'] ) ) { $raw['google']['ga4_id'] = $id; $raw['google']['enabled'] = 1; $done['google.ga4_id'] = $id; }
		elseif ( 0 === strpos( $id, 'AW-' ) && empty( $raw['google']['ads_id'] ) ) { $raw['google']['ads_id'] = $id; $done['google.ads_id'] = $id; }
	}
	$sec = hctrk_pys_pick( $ga, array( 'api_secret', 'measurement_protocol_secret' ) ); if ( $sec && empty( $raw['google']['api_secret'] ) ) { $raw['google']['api_secret'] = $sec; $done['google.api_secret'] = '••••'; }
	// GTM
	$gid = strtoupper( hctrk_pys_pick( $gtm, array( 'gtm_id', 'container_id', 'tracking_id' ) ) ?: hctrk_pys_pick( $core, array( 'gtm_id' ) ) );
	if ( $gid && 0 === strpos( $gid, 'GTM-' ) && empty( $raw['gtm']['container_id'] ) ) { $raw['gtm']['container_id'] = $gid; $raw['gtm']['enabled'] = 1; $done['gtm.container_id'] = $gid; }
	// TikTok
	$tp = hctrk_pys_pick( $tt, array( 'pixel_id' ) ); if ( $tp && empty( $raw['ads']['tiktok']['pixel_id'] ) ) { $raw['ads']['tiktok']['pixel_id'] = $tp; $raw['ads']['tiktok']['enabled'] = 1; $done['tiktok.pixel_id'] = $tp; }
	$tt_tok = hctrk_pys_pick( $tt, array( 'server_access_api_token', 'access_token' ) ); if ( $tt_tok && empty( $raw['ads']['tiktok']['token'] ) ) { $raw['ads']['tiktok']['token'] = $tt_tok; $done['tiktok.token'] = '••••'; }
	// কনসেন্ট/ইউজার-রোল: PYS-এর "disable for roles" থাকলে
	$roles = isset( $core['do_not_track_user_roles'] ) ? array_filter( array_map( 'sanitize_key', (array) $core['do_not_track_user_roles'] ) ) : array();
	if ( $roles && empty( $raw['general']['exclude_roles'] ) ) { $raw['general']['exclude_roles'] = array_values( $roles ); $done['general.exclude_roles'] = implode( ',', $roles ); }
	if ( $done ) { update_option( 'hctrk', $raw ); }
	return $done;
}

add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'activate_plugins' ) ) { return; }
	$old = hctrk_pys_plugins();
	if ( get_option( 'hctrk_pys_done' ) ) { return; }
	// প্লাগইন আগেই বন্ধ থাকলেও তার সেভ-করা সেটিংস (pys_facebook ইত্যাদি) থাকলে আনি
	if ( ! $old && false === get_option( 'pys_facebook', false ) && false === get_option( 'pys_ga', false ) && false === get_option( 'pys_gtm', false ) ) { return; }
	$done = hctrk_pys_migrate();
	update_option( 'hctrk_pys_done', 1 );
	if ( $old ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; deactivate_plugins( $old, true ); }
	set_transient( 'hctrk_pys_note_' . get_current_user_id(), array( 'done' => $done, 'old' => $old ), 300 );
}, 6 );
add_action( 'admin_notices', function () {
	$r = get_transient( 'hctrk_pys_note_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hctrk_pys_note_' . get_current_user_id() );
	$l = array(); foreach ( $r['done'] as $k => $v ) { $l[] = '<code>' . esc_html( $k ) . '</code> = ' . esc_html( $v ); }
	echo '<div class="notice notice-success is-dismissible"><p><b>HitsCam Tracking:</b> PixelYourSite ডিঅ্যাক্টিভেট করা হয়েছে (মোছা হয়নি)। ' . ( $l ? 'আনা হয়েছে: ' . implode( ', ', $l ) . '। HitsCam → ট্র্যাকিং-এ মিলিয়ে নিন।' : 'কোনো সেটিংস খুঁজে পাওয়া যায়নি — নিজে ID/টোকেন বসান।' ) . '</p></div>';
} );
