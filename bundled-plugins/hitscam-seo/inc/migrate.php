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
	$put( 'title_sep', (string) ( $ti['titles_sep'] ?? '' ) );
	foreach ( array( 'author' => 'noindex_author', 'date' => 'noindex_date' ) as $a => $k ) { if ( isset( $ti[ 'titles_archives_' . $a . '_noindex' ] ) ) { $cur[ $k ] = empty( $ti[ 'titles_archives_' . $a . '_noindex' ] ) ? 0 : 1; $done[] = $k; } }
	if ( isset( $ti['titles_archives_search_title_noindex'] ) ) { $cur['noindex_search'] = empty( $ti['titles_archives_search_title_noindex'] ) ? 0 : 1; $done[] = 'noindex_search'; }
	if ( isset( $ti['titles_nositelinkssearchbox'] ) ) { $cur['sitelinks'] = empty( $ti['titles_nositelinkssearchbox'] ) ? 1 : 0; $done[] = 'sitelinks'; }
	$put( 'notfound_title', $t( $ti['titles_archives_404_title'] ?? '' ) ); $put( 'search_title', $t( $ti['titles_archives_search_title'] ?? '' ) );
	$put( 'term_title', $t( $ti['titles_tax_titles']['category']['title'] ?? '' ) ); $put( 'term_desc', $t( $ti['titles_tax_titles']['category']['description'] ?? '' ) );
	if ( $done ) { update_option( 'hcseo', $cur ); }
	return $done;
}

/** ভেরিফিকেশন কোড, সাইটম্যাপ, robots.txt, রিডাইরেক্ট (v1.2.0) */
function hcseo_siteseo_extras() {
	global $wpdb; $cur = (array) get_option( 'hcseo', array() ); $done = array(); $log = array( 'verify' => 0, 'sitemap' => 0, 'robots' => 0, 'redirects' => 0 );
	// ভেরিফিকেশন: advanced option (siteseo_/seopress_ প্রিফিক্স দুটোই চেষ্টা)
	$adv = array_merge( (array) get_option( 'seopress_advanced_option_name', array() ), (array) get_option( 'siteseo_advanced_option_name', array() ) );
	foreach ( array( 'google' => 'google', 'bing' => 'bing', 'yandex' => 'yandex', 'pinterest' => 'pinterest' ) as $to => $from ) {
		foreach ( array( 'advanced_' . $from, 'seopress_advanced_advanced_' . $from, 'siteseo_advanced_advanced_' . $from, 'advanced_advanced_' . $from ) as $k ) {
			if ( ! empty( $adv[ $k ] ) && empty( $cur[ 'verify_' . $to ] ) ) { $cur[ 'verify_' . $to ] = hcseo_verify_code( $adv[ $k ] ); $log['verify']++; break; }
		}
	}
	// সাইটম্যাপ
	$sm = (array) get_option( 'siteseo_xml_sitemap_option_name', array() );
	if ( $sm ) {
		$gen = $sm['xml_sitemap_general_enable'] ?? null; if ( null !== $gen ) { $cur['sm_enable'] = empty( $gen ) ? 0 : 1; $log['sitemap']++; }
		if ( isset( $sm['xml_sitemap_img_enable'] ) ) { $cur['sm_images'] = empty( $sm['xml_sitemap_img_enable'] ) ? 0 : 1; }
		foreach ( array( 'xml_sitemap_post_types_list' => 'sm_types', 'xml_sitemap_taxonomies_list' => 'sm_tax' ) as $src => $dst ) {
			if ( ! empty( $sm[ $src ] ) && is_array( $sm[ $src ] ) ) { $l = array(); foreach ( $sm[ $src ] as $name => $v ) { if ( ! empty( $v['include'] ) ) { $l[] = sanitize_key( $name ); } }
				if ( post_type_exists( 'product' ) || class_exists( 'WooCommerce' ) ) { $l[] = 'sm_types' === $dst ? 'product' : 'product_cat'; } // শপে পণ্য সাইটম্যাপে থাকতেই হবে
				$l = array_values( array_unique( $l ) ); if ( $l ) { $cur[ $dst ] = implode( ',', $l ); $log['sitemap']++; } }
		}
	}
	update_option( 'hcseo', $cur );
	// robots.txt: ১) SiteSEO-র ফিল্টার-আউটপুট (যা এখন সাইটে সার্ভ হয়), ২) সেভ করা অপশন
	if ( '' === trim( (string) get_option( 'hcseo_robots', '' ) ) ) {
		$base = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
		$out  = (string) apply_filters( 'robots_txt', $base, (bool) get_option( 'blog_public' ) );
		$txt  = '';
		if ( trim( $out ) !== trim( $base ) && false !== stripos( $out, 'user-agent' ) ) { $txt = $out; }
		if ( '' === $txt ) {
			foreach ( array( 'siteseo_pro_option_name', 'siteseo_advanced_option_name', 'siteseo_option_name', 'seopress_pro_option_name' ) as $on ) {
				$o = (array) get_option( $on, array() ); foreach ( array( 'robots_file', 'seopress_robots_file', 'siteseo_robots_file', 'robots_txt' ) as $k ) { if ( ! empty( $o[ $k ] ) && is_string( $o[ $k ] ) && false !== stripos( $o[ $k ], 'user-agent' ) ) { $txt = $o[ $k ]; break 2; } }
			}
		}
		if ( $txt ) { update_option( 'hcseo_robots', wp_kses( $txt, array() ) ); $log['robots'] = 1; }
	}
	// রিডাইরেক্ট: siteseo_404 (সিক্স/সিওপ্রেস-ফর্ক CPT)
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('siteseo_404','seopress_404') AND post_status IN ('publish','pending','draft') LIMIT 2000" ); // phpcs:ignore
	foreach ( (array) $ids as $id ) {
		$g = function ( $k ) use ( $id ) { $v = get_post_meta( $id, '_siteseo_redirections_' . $k, true ); return '' !== $v ? $v : get_post_meta( $id, '_seopress_redirections_' . $k, true ); };
		if ( 'yes' !== $g( 'enabled' ) && '1' !== (string) $g( 'enabled' ) ) { continue; }
		$param = (string) $g( 'param' ); if ( $param && 'exact_match' !== $param ) { continue; } // কোয়েরি-প্যারাম/কনটেইনস নিয়ম বাদ
		$code = (int) $g( 'type' ); $code = in_array( $code, array( 301, 302, 307, 410 ), true ) ? $code : ( 451 === $code ? 410 : 301 );
		if ( hcseo_add_redirect( (string) get_the_title( $id ), (string) $g( 'value' ), $code ) ) { $log['redirects']++; }
	}
	// পোস্ট/পেজ-ভিত্তিক রিডাইরেক্ট (মেটাবক্স): enabled + value থাকলে পারমালিংক → টার্গেট
	$rows = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_siteseo_redirections_value','_seopress_redirections_value') AND meta_value <> ''" ); // phpcs:ignore
	foreach ( (array) $rows as $pid ) {
		$g = fn( $k ) => (string) ( get_post_meta( $pid, '_siteseo_redirections_' . $k, true ) ?: get_post_meta( $pid, '_seopress_redirections_' . $k, true ) );
		if ( ! in_array( $g( 'enabled' ), array( 'yes', '1' ), true ) || 'publish' !== get_post_status( $pid ) ) { continue; }
		$code = (int) $g( 'type' ); $code = in_array( $code, array( 301, 302, 307, 410 ), true ) ? $code : 301;
		if ( hcseo_add_redirect( (string) wp_parse_url( get_permalink( $pid ), PHP_URL_PATH ), $g( 'value' ), $code ) ) { $log['redirects']++; }
	}
	return $log;
}
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'activate_plugins' ) ) { return; }
	$old = hcseo_siteseo_plugins();
	if ( get_option( 'hcseo_siteseo_done' ) ) { return; }
	if ( ! $old && false === get_option( 'siteseo_titles_option_name', false ) && false === get_option( 'siteseo_social_option_name', false ) ) { return; } // প্লাগইন বন্ধ থাকলেও ডেটা থাকলে আনি
	$set = hcseo_siteseo_settings(); $n = hcseo_import_run( 'siteseo', false ); $ex = hcseo_siteseo_extras(); update_option( 'hcseo_siteseo_x', 1 );
	update_option( 'hcseo_siteseo_done', 1 );
	if ( $old ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; deactivate_plugins( $old, true ); }
	set_transient( 'hcseo_siteseo_note_' . get_current_user_id(), array( 'set' => count( $set ), 'posts' => $n, 'ex' => $ex ), 300 );
}, 6 );
add_action( 'admin_notices', function () {
	$r = get_transient( 'hcseo_siteseo_note_' . get_current_user_id() ); if ( ! $r ) { return; } delete_transient( 'hcseo_siteseo_note_' . get_current_user_id() );
	echo '<div class="notice notice-success is-dismissible"><p><b>HitsCam SEO:</b> SiteSEO থেকে ' . (int) $r['set'] . 'টি গ্লোবাল সেটিং ও ' . (int) $r['posts'] . 'টি পোস্ট/টার্মের মেটা, ' . (int) $r['ex']['verify'] . 'টি ভেরিফিকেশন কোড, ' . (int) $r['ex']['redirects'] . 'টি রিডাইরেক্ট' . ( $r['ex']['robots'] ? ', robots.txt' : '' ) . ( $r['ex']['sitemap'] ? ', সাইটম্যাপ সেটিং' : '' ) . ' আনা হয়েছে এবং SiteSEO ডিঅ্যাক্টিভেট করা হয়েছে (মোছা হয়নি)। HitsCam → SEO-তে মিলিয়ে নিন।</p></div>';
} );

/** 3.13.0 চালিয়ে ফেলা সাইটের জন্য: এক্সট্রা (ভেরিফিকেশন/সাইটম্যাপ/robots/রিডাইরেক্ট) একবার */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || get_option( 'hcseo_siteseo_x' ) || ! get_option( 'hcseo_siteseo_done' ) ) { return; }
	update_option( 'hcseo_siteseo_x', 1 );
	$ex = hcseo_siteseo_extras();
	set_transient( 'hcseo_siteseo_note_' . get_current_user_id(), array( 'set' => 0, 'posts' => 0, 'ex' => $ex ), 300 );
}, 8 );
