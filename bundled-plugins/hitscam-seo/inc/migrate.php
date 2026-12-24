<?php
/** SiteSEO থেকে মাইগ্রেশন (SEOPress-ফর্ক: _siteseo_* মেটা + siteseo_*_option_name অপশন) + প্লাগইন ডিঅ্যাক্টিভেট — v1.1.0 */
defined( 'ABSPATH' ) || exit;

function hcseo_siteseo_plugins() {
	$o = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( false !== stripos( $p, 'siteseo' ) ) { $o[] = $p; } }
	return $o;
}
/** গ্লোবাল সেটিংস → hcseo অপশন (শুধু যেখানে এখনো ডিফল্ট/খালি) */
function hcseo_siteseo_settings() {
	$ti = (array) get_option( 'siteseo_titles_option_name', array() ); $so = (array) get_option( 'siteseo_social_option_name', array() );
	$cur = (array) get_option( 'hcseo', array() ); $done = array(); $def = hcseo_defaults();
	$put = function ( $k, $v ) use ( &$cur, &$done, $def ) { $v = is_string( $v ) ? trim( $v ) : $v; if ( '' === $v || null === $v ) { return; } if ( ! isset( $cur[ $k ] ) || '' === $cur[ $k ] || $cur[ $k ] === ( $def[ $k ] ?? null ) ) { $cur[ $k ] = $v; $done[] = $k; } };
	$t = fn( $s ) => hcseo_convert_vars( (string) $s );
	$put( 'home_title', $t( $ti['titles_home_site_title'] ?? '' ) ); $put( 'home_desc', $t( $ti['titles_home_site_desc'] ?? '' ) );
	$put( 'post_title', $t( $ti['titles_single_titles']['post']['title'] ?? '' ) ); $put( 'post_desc', $t( $ti['titles_single_titles']['post']['description'] ?? '' ) );
	$put( 'page_title', $t( $ti['titles_single_titles']['page']['title'] ?? '' ) ); $put( 'page_desc', $t( $ti['titles_single_titles']['page']['description'] ?? '' ) );
	$put( 'product_title', $t( $ti['titles_single_titles']['product']['title'] ?? '' ) ); $put( 'product_desc', $t( $ti['titles_single_titles']['product']['description'] ?? '' ) );
	$put( 'fb_app_id', (string) ( $so['social_facebook_app_id'] ?? $so['social_fb_app_id'] ?? '' ) );
	$put( 'default_image', esc_url_raw( (string) ( $so['social_facebook_img'] ?? '' ) ) );
	$put( 'kg_name', sanitize_text_field( (string) ( $so['social_knowledge_name'] ?? '' ) ) ); $put( 'kg_logo', esc_url_raw( (string) ( $so['social_knowledge_img'] ?? '' ) ) );
	$put( 'kg_phone', sanitize_text_field( (string) ( $so['social_knowledge_phone'] ?? '' ) ) );
	if ( ! empty( $so['social_knowledge_type'] ) && in_array( $so['social_knowledge_type'], array( 'Organization', 'Person' ), true ) ) { $put( 'kg_type', $so['social_knowledge_type'] ); }
	$same = array(); foreach ( array( 'facebook', 'twitter', 'pinterest', 'instagram', 'youtube', 'linkedin' ) as $n ) { $u = $so[ 'social_accounts_' . $n ] ?? ''; if ( $u && 0 === strpos( (string) $u, 'http' ) ) { $same[] = esc_url_raw( $u ); } elseif ( $u && 'twitter' === $n ) { $put( 'tw_site', '@' . ltrim( (string) $u, '@' ) ); } }
	if ( $same ) { $put( 'kg_same_as', implode( "\n", $same ) ); }
	if ( $done ) { update_option( 'hcseo', $cur ); }
	return $done;
}
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'activate_plugins' ) ) { return; }
	$old = hcseo_siteseo_plugins();
	if ( ! $old || get_option( 'hcseo_siteseo_done' ) ) { return; }
	$set = hcseo_siteseo_settings(); $n = hcseo_import_run( 'siteseo', false );
	update_option( 'hcseo_siteseo_done', 1 );
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	deactivate_plugins( $old, true );
	set_transient( 'hcseo_siteseo_note_' . get_current_user_id(), array( 'set' => count( $set ), 'posts' => $n ), 300 );
}, 6 );
add_action( 'admin_notices', function () {
	$r = get_transient( 'hcseo_siteseo_note_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hcseo_siteseo_note_' . get_current_user_id() );
	echo '<div class="notice notice-success is-dismissible"><p><b>HitsCam SEO:</b> SiteSEO থেকে ' . (int) $r['set'] . 'টি গ্লোবাল সেটিং ও ' . (int) $r['posts'] . 'টি পোস্ট/টার্মের মেটা আনা হয়েছে এবং SiteSEO ডিঅ্যাক্টিভেট করা হয়েছে (মোছা হয়নি)। HitsCam → SEO-তে মিলিয়ে নিন।</p></div>';
} );
