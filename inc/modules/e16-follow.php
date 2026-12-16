<?php
/**
 * e16 — ডাইনামিক ফলো / সাবস্ক্রাইব: যেকোনো সোশ্যাল নেটওয়ার্ক যোগ করা যায় (লিস্ট + নতুন যোগ);
 * পণ্যভিত্তিক সোশ্যাল পোস্ট/ভিডিও লিংক; PDP-তে বাটন; Instant order মডালে স্ট্রিপ → ক্লিকে দ্বিতীয় পপআপ মডাল (অটো-ক্লোজ টাইমারসহ)।
 *
 * ডেটা: অপশন hitscam_follow_nets (key|label|icon|color|url|btn|where), hitscam_follow_cfg (sec, w, h);
 * পণ্য মেটা _hc_social_posts (এক লাইন: নেটওয়ার্ক-কী|URL|টাইটেল)
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_follow_cfg() {
	$o = get_option( 'hitscam_follow_cfg', array() );
	return wp_parse_args( is_array( $o ) ? $o : array(), array( 'sec' => 25, 'w' => 520, 'h' => 680, 'gid' => '', 'gsec' => '', 'auto' => 8, 'fab' => 1, 'every' => 24 ) );
}

function hitscam_follow_default() {
	$old = get_option( 'hitscam_follow', array() ); $old = is_array( $old ) ? $old : array(); // v3.5.3 থেকে মাইগ্রেট
	return "# key|নাম|আইকন|রং|পেজ/চ্যানেল URL|বাটন টেক্সট|কোথায়\n"
		. 'facebook|Facebook|bi-facebook|#1877f2|' . str_replace( '|', '', (string) ( $old['fb'] ?? '' ) ) . "|Follow|pdp,order\n"
		. 'youtube|YouTube|bi-youtube|#ff0000|' . str_replace( '|', '', (string) ( $old['yt'] ?? '' ) ) . '|Subscribe|pdp,order';
}

function hitscam_follow_list_cfg() {
	return array(
		'slug' => 'hitscam-follow', 'title' => 'ফলো / সাবস্ক্রাইব', 'opt' => 'hitscam_follow_nets', 'default' => hitscam_follow_default(), 'noun' => 'সোশ্যাল নেটওয়ার্ক',
		'help' => 'যেকোনো সোশ্যাল মিডিয়া যোগ করুন। URL দেওয়া নেটওয়ার্কই শুধু দেখায়। পণ্য এডিটে "সোশ্যাল পোস্ট" অংশে ওই পণ্যের নিজস্ব পোস্ট/ভিডিও লিংক জুড়তে পারবেন।',
		'required' => 'key', 'cols' => array( 'icon', 'label', 'url', 'btn', 'where' ),
		'presets' => array(
			'instagram' => array( 'Instagram', 'instagram|Instagram|bi-instagram|#e1306c||Follow|pdp,order' ),
			'tiktok'    => array( 'TikTok', 'tiktok|TikTok|bi-tiktok|#111111||Follow|pdp,order' ),
			'x'         => array( 'X (Twitter)', 'x|X|bi-twitter-x|#111111||Follow|pdp,order' ),
			'telegram'  => array( 'Telegram', 'telegram|Telegram|bi-telegram|#229ed9||Join|pdp,order' ),
			'linkedin'  => array( 'LinkedIn', 'linkedin|LinkedIn|bi-linkedin|#0a66c2||Follow|pdp' ),
			'pinterest' => array( 'Pinterest', 'pinterest|Pinterest|bi-pinterest|#e60023||Follow|pdp' ),
		),
		'fields' => array(
			'key'   => array( 'label' => 'কী', 'ph' => 'facebook', 'sanitize' => 'slug', 'help' => 'ছোট হাতের ইংরেজি; পণ্যের পোস্টের সাথে মেলাতে ব্যবহার হয়' ),
			'label' => array( 'label' => 'নাম', 'ph' => 'Facebook' ),
			'icon'  => array( 'label' => 'আইকন', 'type' => 'icon', 'default' => 'bi-globe', 'help' => 'যেমন <code>bi-facebook</code>, <code>bi-youtube</code>' ),
			'color' => array( 'label' => 'বাটনের রং', 'type' => 'color', 'default' => '#64748b' ),
			'url'   => array( 'label' => 'পেজ / চ্যানেল URL', 'ph' => 'https://www.facebook.com/yourpage', 'help' => 'YouTube-এ <code>@handle</code> বা চ্যানেল URL দিলে Subscribe কনফার্মসহ খোলে' ),
			'btn'   => array( 'label' => 'বাটন টেক্সট', 'ph' => 'Follow', 'default' => 'Follow' ),
			'where' => array( 'label' => 'কোথায় দেখাবে', 'type' => 'multi', 'opts' => array( 'pdp' => 'পণ্য পেজ', 'order' => 'Instant order মডাল' ), 'default' => 'pdp,order' ),
		),
		'after' => 'hitscam_follow_settings',
	);
}

function hitscam_follow_settings() {
	if ( isset( $_POST['hc_follow_cfg'] ) && check_admin_referer( 'hc_follow_cfg' ) ) {
		update_option( 'hitscam_follow_cfg', array_merge( hitscam_follow_cfg(), array(
			'sec' => max( 0, min( 600, (int) ( $_POST['sec'] ?? 25 ) ) ),
			'w'   => max( 320, min( 1200, (int) ( $_POST['w'] ?? 520 ) ) ),
			'h'   => max( 400, min( 1000, (int) ( $_POST['h'] ?? 680 ) ) ),
			'auto' => max( 0, min( 300, (int) ( $_POST['auto'] ?? 8 ) ) ),
			'fab'  => empty( $_POST['fab'] ) ? 0 : 1,
			'every' => max( 0, min( 720, (int) ( $_POST['every'] ?? 24 ) ) ),
		) ) );
		echo '<div class="notice notice-success"><p>সেটিং সেভ হয়েছে।</p></div>';
	}
	$c = hitscam_follow_cfg();
	echo '<hr><h2 style="margin-top:24px">পপআপ সেটিং</h2><form method="post">';
	wp_nonce_field( 'hc_follow_cfg' );
	echo '<table class="form-table"><tr><th>অটো-ক্লোজ টাইমার (সেকেন্ড)</th><td><input type="number" name="sec" min="0" max="600" value="' . (int) $c['sec'] . '" class="small-text"> <span class="description">গ্রাহক ফলো না করলেও এত সেকেন্ড পরে পপআপ নিজে বন্ধ হবে। <code>0</code> = টাইমার বন্ধ (শুধু বন্ধ/Esc বাটনে)।</span></td></tr>';
	echo '<tr><th>পপআপ উইন্ডো সাইজ</th><td><input type="number" name="w" value="' . (int) $c['w'] . '" class="small-text"> × <input type="number" name="h" value="' . (int) $c['h'] . '" class="small-text"> px</td></tr></table>';
	echo '<input type="hidden" name="hc_follow_cfg" value="1">'; submit_button( 'সেভ' ); echo '</form>';
	echo '<p class="description" style="max-width:850px">কীভাবে কাজ করে: গ্রাহক বাটনে চাপলে সেই সোশ্যাল পেজ একটি ছোট পপআপ উইন্ডোতে খোলে এবং সাইটে একটি মডাল দেখায়। গ্রাহক ফলো/সাবস্ক্রাইব করে উইন্ডো বন্ধ করলেই মডাল নিজে বন্ধ হয়; না চাইলে "পরে করব"/বন্ধ বাটন, Esc বা উপরের টাইমারে বন্ধ হয়। (Facebook/YouTube নিজেদের পেজ iframe-এ খুলতে দেয় না, তাই আলাদা উইন্ডো লাগে; আর গ্রাহক সত্যিই ফলো করেছে কিনা সাইট থেকে যাচাই করা যায় না।)</p>';
}
add_action( 'admin_menu', function () { hitscam_e11_page( hitscam_follow_list_cfg(), 'manage_woocommerce', 32 ); }, 30 );

/** YouTube হলে সাবস্ক্রাইব-কনফার্ম প্যারামসহ URL */
function hitscam_follow_url( $key, $u ) {
	$u = trim( (string) $u );
	if ( '' === $u ) { return ''; }
	if ( 'youtube' === $key ) {
		if ( preg_match( '/^@?[A-Za-z0-9._-]+$/', $u ) ) { $u = 'https://www.youtube.com/' . ( 0 === strpos( $u, '@' ) ? $u : '@' . $u ); }
		elseif ( preg_match( '/^UC[A-Za-z0-9_-]{20,}$/', $u ) ) { $u = 'https://www.youtube.com/channel/' . $u; }
		$u = add_query_arg( 'sub_confirmation', '1', $u );
	}
	return esc_url_raw( $u );
}

function hitscam_follow_posts( $pid ) {
	$out = array();
	foreach ( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $pid, '_hc_social_posts', true ) ) ) ) as $l ) {
		$p = array_pad( explode( '|', $l, 3 ), 3, '' );
		if ( $p[1] && preg_match( '#^https?://#i', $p[1] ) ) { $out[] = array( 'key' => $p[0], 'url' => esc_url_raw( $p[1] ), 'title' => $p[2] ); }
	}
	return $out;
}

/** সক্রিয় নেটওয়ার্ক (URL আছে এমন); $where = pdp|order|'' ; $pid থাকলে পণ্যের পোস্টসহ */
function hitscam_follow_nets( $where = '', $pid = 0 ) {
	$posts = $pid ? hitscam_follow_posts( $pid ) : array(); $out = array();
	foreach ( hitscam_e11_parse( hitscam_follow_list_cfg() ) as $r ) {
		$u = hitscam_follow_url( $r['key'], $r['url'] );
		$w = array_filter( array_map( 'trim', explode( ',', $r['where'] ) ) );
		if ( ! $u || ( $where && ! in_array( $where, $w, true ) ) ) { continue; }
		$out[] = array(
			'key' => $r['key'], 'label' => $r['label'] ?: $r['key'], 'icon' => preg_match( '/^bi-[a-z0-9-]+$/', $r['icon'] ) ? $r['icon'] : 'bi-globe',
			'where' => array_values( $w ), 'color' => preg_match( '/^#[0-9a-f]{6}$/i', $r['color'] ) ? $r['color'] : '#64748b', 'url' => $u, 'btn' => $r['btn'] ?: 'Follow',
			'posts' => array_values( array_filter( $posts, fn( $p ) => $p['key'] === $r['key'] ) ),
		);
	}
	return $out;
}

/** PDP: শেয়ার সারির নিচের বাটন + এই পণ্যের পোস্ট */
function hitscam_follow_html() {
	$pid = get_the_ID(); $nets = hitscam_follow_nets( 'pdp', $pid ); if ( ! $nets ) { return ''; }
	$h = '<div class="follow-row mb-2">';
	foreach ( $nets as $n ) { $h .= '<button type="button" class="follow-btn" data-hc-follow="' . esc_attr( $n['key'] ) . '" style="background:' . esc_attr( $n['color'] ) . '"><i class="bi ' . esc_attr( $n['icon'] ) . '"></i> ' . esc_html( $n['btn'] ) . '</button>'; }
	$h .= '</div>';
	$ph = '';
	foreach ( $nets as $n ) { foreach ( $n['posts'] as $p ) { $ph .= '<a class="follow-post" data-hc-follow-post="' . esc_url( $p['url'] ) . '" data-net="' . esc_attr( $n['key'] ) . '" target="_blank" rel="noopener" href="' . esc_url( $p['url'] ) . '"><i class="bi ' . esc_attr( $n['icon'] ) . '" style="color:' . esc_attr( $n['color'] ) . '"></i> ' . esc_html( $p['title'] ?: $n['label'] . ' পোস্ট দেখুন' ) . '</a>'; } }
	return $h . ( $ph ? '<div class="follow-posts mb-3"><small class="text-muted d-block mb-1">এই পণ্যের পোস্ট / ভিডিও</small>' . $ph . '</div>' : '' );
}

/** JS ডেটা (PDP বাটন ও Instant order মডাল স্ট্রিপের জন্য) */
add_action( 'wp_footer', function () {
	$pid  = function_exists( 'is_product' ) && is_product() ? get_the_ID() : 0;
	$nets = hitscam_follow_nets( '', $pid ); if ( ! $nets ) { return; }
	$c = hitscam_follow_cfg();
	echo '<script>window.HC_FOLLOW=' . wp_json_encode( array( 'ytv' => hitscam_yt_ready() && is_user_logged_in() ? wp_nonce_url( admin_url( 'admin-post.php?action=hc_yt_start' ), 'hc_yt_start' ) : '', 'ver' => is_user_logged_in() ? array_keys( array_filter( hitscam_follow_user_done( get_current_user_id() ), fn( $r ) => 'google' === ( $r['by'] ?? '' ) ) ) : array(), 'user' => is_user_logged_in() ? 1 : 0, 'done' => is_user_logged_in() ? array_keys( hitscam_follow_user_done( get_current_user_id() ) ) : array(), 'nets' => $nets, 'sec' => (int) $c['sec'], 'w' => (int) $c['w'], 'h' => (int) $c['h'], 'auto' => (int) $c['auto'], 'every' => (int) $c['every'], 'fab' => (int) $c['fab'] ) ) . ';</script>' . "\n";
}, 5 );

/* ---------- পণ্য এডিট: সোশ্যাল পোস্ট রিপিটার ---------- */
add_action( 'woocommerce_product_options_general_product_data', function () {
	global $post; $rows = $post ? hitscam_follow_posts( $post->ID ) : array();
	$nets = array(); foreach ( hitscam_e11_parse( hitscam_follow_list_cfg() ) as $r ) { $nets[ $r['key'] ] = $r['label'] ?: $r['key']; }
	$row = function ( $k, $u, $t ) use ( $nets ) {
		if ( $k && ! isset( $nets[ $k ] ) ) { $nets[ $k ] = $k; }
		$o = ''; foreach ( $nets as $nk => $nl ) { $o .= '<option value="' . esc_attr( $nk ) . '"' . selected( $k, $nk, false ) . '>' . esc_html( $nl ) . '</option>'; }
		return '<tr><td><select name="hc_so_net[]">' . $o . '</select></td><td><input type="url" name="hc_so_url[]" value="' . esc_attr( $u ) . '" placeholder="https://www.facebook.com/…/posts/…"></td><td><input type="text" name="hc_so_title[]" value="' . esc_attr( $t ) . '" placeholder="টাইটেল (যেমন আনবক্সিং ভিডিও)"></td><td><button type="button" class="button hc-so-del" title="মুছুন">✕</button></td></tr>';
	};
	echo '<div class="options_group hc-socials"><p class="form-field"><label><strong>সোশ্যাল পোস্ট / ভিডিও</strong></label><span class="description" style="margin-left:0">এই পণ্য নিয়ে Facebook/YouTube ইত্যাদিতে পোস্ট করলে লিংক জুড়ুন — পণ্য পেজে ও Instant order মডালে এই পণ্যের সাথেই দেখাবে।</span></p>';
	echo '<table class="widefat" style="margin:0 12px 8px;width:calc(100% - 24px)"><thead><tr><th style="width:20%">নেটওয়ার্ক</th><th>পোস্ট/ভিডিও URL</th><th style="width:28%">টাইটেল</th><th style="width:40px"></th></tr></thead><tbody id="hcSoBody">';
	foreach ( $rows as $r ) { echo $row( $r['key'], $r['url'], $r['title'] ); } // phpcs:ignore
	echo '</tbody></table><p style="margin:0 12px 10px"><button type="button" class="button" id="hcSoAdd">+ পোস্ট যোগ করুন</button></p>';
	echo '<template id="hcSoTpl">' . $row( '', '', '' ) . '</template>'; // phpcs:ignore
	echo '<style>.hc-socials select,.hc-socials input{width:100%;float:none;margin:0}.hc-socials td{padding:4px 6px}</style>';
	echo '<script>(function(){var b=document.getElementById("hcSoBody"),t=document.getElementById("hcSoTpl"),a=document.getElementById("hcSoAdd");if(!b||!t||!a)return;a.addEventListener("click",function(){b.appendChild(t.content.cloneNode(true));});b.addEventListener("click",function(e){if(e.target.classList.contains("hc-so-del")){e.target.closest("tr").remove();}});})();</script></div>';
} );
add_action( 'woocommerce_process_product_meta', function ( $id ) {
	if ( ! isset( $_POST['hc_so_net'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification
	$nt = (array) wp_unslash( $_POST['hc_so_net'] ); $ur = (array) wp_unslash( $_POST['hc_so_url'] ?? array() ); $tt = (array) wp_unslash( $_POST['hc_so_title'] ?? array() ); // phpcs:ignore
	$lines = array();
	foreach ( $nt as $i => $k ) {
		$u = esc_url_raw( trim( (string) ( $ur[ $i ] ?? '' ) ) ); if ( ! $u || str_contains( $u, '|' ) ) { continue; }
		$lines[] = sanitize_key( $k ) . '|' . $u . '|' . trim( str_replace( '|', '/', sanitize_text_field( $tt[ $i ] ?? '' ) ) );
	}
	update_post_meta( $id, '_hc_social_posts', implode( "\n", $lines ) );
} );


/* ---------- রেজিস্টার্ড গ্রাহকের ফলো স্ট্যাটাস (ইউজার মেটা hc_follow: কী => [t, by]) ---------- */
function hitscam_follow_user_done( $uid ) {
	$m = get_user_meta( $uid, 'hc_follow', true );
	return is_array( $m ) ? $m : array();
}
/** গ্রাহক পপআপ বন্ধ করলে — "দাবি" হিসেবে রেকর্ড (আসল ফলো সাইট থেকে যাচাই করা যায় না) */
add_action( 'wp_ajax_hc_follow_mark', function () {
	check_ajax_referer( 'hitscam', 'nonce' );
	$k = sanitize_key( wp_unslash( $_POST['net'] ?? '' ) ); $ok = false;
	foreach ( hitscam_follow_nets() as $n ) { if ( $n['key'] === $k ) { $ok = true; } }
	if ( ! $ok ) { wp_send_json_error(); }
	$uid = get_current_user_id(); $m = hitscam_follow_user_done( $uid );
	if ( empty( $m[ $k ] ) ) { $m[ $k ] = array( 't' => time(), 'by' => 'self' ); update_user_meta( $uid, 'hc_follow', $m ); }
	wp_send_json_success();
} );

/** অ্যাডমিন: ইউজার প্রোফাইলে ফলো স্ট্যাটাস দেখা ও হাতে যাচাই (verified) */
function hitscam_follow_profile( $u ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
	$m = hitscam_follow_user_done( $u->ID ); $nets = hitscam_follow_nets();
	if ( ! $nets ) { return; }
	echo '<h2>ফলো / সাবস্ক্রাইব (HitsCam)</h2><table class="form-table">';
	foreach ( $nets as $n ) {
		$r = $m[ $n['key'] ] ?? null;
		$st = ! $r ? '<span style="color:#999">করেনি</span>' : ( 'google' === ( $r['by'] ?? '' ) ? '<b style="color:#0a7d33">✔✔ Google/YouTube দিয়ে যাচাইকৃত</b>' : ( 'admin' === ( $r['by'] ?? '' ) ? '<b style="color:#0a7d33">✔ অ্যাডমিন যাচাই করেছে</b>' : '<span style="color:#b26a00">গ্রাহকের দাবি (যাচাই হয়নি)</span>' ) ) . ( $r ? ' · ' . esc_html( wp_date( 'd M Y, h:i A', (int) $r['t'] ) ) : '' );
		echo '<tr><th>' . esc_html( $n['label'] ) . '</th><td>' . $st . '<br><label><input type="checkbox" name="hc_follow_ok[]" value="' . esc_attr( $n['key'] ) . '"' . checked( $r && 'admin' === ( $r['by'] ?? '' ), true, false ) . '> যাচাই করেছি (গ্রাহক সত্যিই ফলো করেছে)</label></td></tr>';
	}
	echo '</table>' . wp_nonce_field( 'hc_follow_u', 'hc_follow_n', true, false );
}
add_action( 'show_user_profile', 'hitscam_follow_profile' );
add_action( 'edit_user_profile', 'hitscam_follow_profile' );
function hitscam_follow_profile_save( $uid ) {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['hc_follow_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hc_follow_n'] ) ), 'hc_follow_u' ) ) { return; }
	$ok = array_map( 'sanitize_key', (array) wp_unslash( $_POST['hc_follow_ok'] ?? array() ) ); $m = hitscam_follow_user_done( $uid );
	foreach ( hitscam_follow_nets() as $n ) {
		$k = $n['key'];
		if ( 'google' === ( $m[ $k ]['by'] ?? '' ) ) { continue; }
		if ( in_array( $k, $ok, true ) ) { $m[ $k ] = array( 't' => $m[ $k ]['t'] ?? time(), 'by' => 'admin' ); }
		elseif ( isset( $m[ $k ] ) && 'admin' === ( $m[ $k ]['by'] ?? '' ) ) { $m[ $k ]['by'] = 'self'; }
	}
	update_user_meta( $uid, 'hc_follow', $m );
}
add_action( 'personal_options_update', 'hitscam_follow_profile_save' );
add_action( 'edit_user_profile_update', 'hitscam_follow_profile_save' );

/** ইউজার লিস্টে কলাম */
add_filter( 'manage_users_columns', function ( $c ) { $c['hc_follow'] = 'ফলো'; return $c; } );
add_filter( 'manage_users_custom_column', function ( $v, $col, $uid ) {
	if ( 'hc_follow' !== $col ) { return $v; }
	$m = hitscam_follow_user_done( $uid ); $o = array();
	foreach ( hitscam_follow_nets() as $n ) { if ( isset( $m[ $n['key'] ] ) ) { $o[] = esc_html( $n['label'] ) . ( 'google' === ( $m[ $n['key'] ]['by'] ?? '' ) ? ' ✔✔' : ( 'admin' === ( $m[ $n['key'] ]['by'] ?? '' ) ? ' ✔' : ' ?' ) ); } }
	return $o ? implode( ', ', $o ) : '—';
}, 10, 3 );

/* ---------- "অর্ডার নাউ" সেটিং: সেটিংস → সাধারণ ---------- */
add_action( 'admin_init', function () {
	register_setting( 'general', 'hitscam_buynow_clear', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; } ) );
	add_settings_field( 'hitscam_buynow_clear', 'HitsCam: অর্ডার নাউ', function () {
		echo '<input type="hidden" name="hitscam_buynow_clear" value="0"><label><input type="checkbox" name="hitscam_buynow_clear" value="1"' . checked( '1', get_option( 'hitscam_buynow_clear', '1' ), false ) . '> "অর্ডার নাউ" চাপলে কার্টে আগে থাকা অন্য পণ্য বাদ দিয়ে শুধু এই পণ্য নিয়ে ইন্সট্যান্ট অর্ডার খুলুন</label>';
	}, 'general' );
} );


/* ---------- YouTube সাবস্ক্রিপশন যাচাই (Google OAuth, youtube.readonly; টোকেন সেভ হয় না) ---------- */
function hitscam_yt_redirect() { return admin_url( 'admin-post.php?action=hc_yt_cb' ); }
function hitscam_yt_net() { foreach ( hitscam_follow_nets() as $n ) { if ( 'youtube' === $n['key'] ) { return $n; } } return null; }
function hitscam_yt_ready() { $c = hitscam_follow_cfg(); return $c['gid'] && $c['gsec'] && hitscam_yt_net(); }

function hitscam_g_ready() { $c = hitscam_follow_cfg(); return $c['gid'] && $c['gsec']; }
function hitscam_g_start( $mode ) {
	$st = wp_generate_password( 24, false ); set_transient( 'hc_yt_' . $st, array( 'uid' => get_current_user_id(), 'mode' => $mode ), 600 );
	$c = hitscam_follow_cfg();
	wp_redirect( add_query_arg( array( // phpcs:ignore WordPress.Security.SafeRedirect
		'client_id' => $c['gid'], 'redirect_uri' => hitscam_yt_redirect(), 'response_type' => 'code',
		'scope' => 'email' === $mode ? 'openid email' : 'https://www.googleapis.com/auth/youtube.readonly',
		'state' => $st, 'prompt' => 'select_account',
	), 'https://accounts.google.com/o/oauth2/v2/auth' ) );
	exit;
}
add_action( 'admin_post_hc_yt_start', function () {
	if ( ! is_user_logged_in() || ! hitscam_yt_ready() ) { wp_die( 'লগইন করুন।' ); }
	check_admin_referer( 'hc_yt_start' );
	hitscam_g_start( 'yt' );
} );
/** চেকআউটে "Gmail থেকে নিন" — লগইন ছাড়াও চলে; শুধু openid email স্কোপ */
function hitscam_gm_start() { if ( ! hitscam_g_ready() ) { wp_die( 'Google সেটআপ হয়নি।' ); } hitscam_g_start( 'email' ); }
add_action( 'admin_post_hc_gm_start', 'hitscam_gm_start' );
add_action( 'admin_post_nopriv_hc_gm_start', 'hitscam_gm_start' );

function hitscam_yt_result( $r, $msg = '' ) {
	nocache_headers();
	echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>YouTube যাচাই</title><body style="font-family:sans-serif;text-align:center;padding:2.5rem 1rem"><p style="font-size:1.1rem">' . esc_html( 'ok' === $r ? '✓ যাচাই সম্পন্ন — উইন্ডো বন্ধ হচ্ছে…' : $msg ) . '</p><script>try{window.opener&&window.opener.postMessage({hcYt:' . wp_json_encode( $r ) . ',msg:' . wp_json_encode( $msg ) . '},location.origin)}catch(e){}setTimeout(function(){window.close()},' . ( 'ok' === $r ? 1200 : 2500 ) . ');</script></body>';
	exit;
}
function hitscam_gm_result( $r, $email = '', $msg = '' ) {
	nocache_headers();
	echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gmail</title><body style="font-family:sans-serif;text-align:center;padding:2.5rem 1rem"><p style="font-size:1.1rem">' . esc_html( 'ok' === $r ? '✓ ' . $email : $msg ) . '</p><script>try{window.opener&&window.opener.postMessage({hcGm:' . wp_json_encode( $r ) . ',email:' . wp_json_encode( $email ) . ',msg:' . wp_json_encode( $msg ) . '},location.origin)}catch(e){}setTimeout(function(){window.close()},' . ( 'ok' === $r ? 700 : 2500 ) . ');</script></body>';
	exit;
}
function hitscam_yt_get( $url, $tok ) {
	$r = wp_remote_get( $url, array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $tok ) ) );
	if ( is_wp_error( $r ) ) { return array( 0, array() ); }
	return array( wp_remote_retrieve_response_code( $r ), json_decode( wp_remote_retrieve_body( $r ), true ) ?: array() );
}
function hitscam_g_cb() {
	$st = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ); $tr = get_transient( 'hc_yt_' . $st ); delete_transient( 'hc_yt_' . $st );
	$mode = is_array( $tr ) ? $tr['mode'] : ''; $uid = is_array( $tr ) ? (int) $tr['uid'] : 0;
	$fail = function ( $m ) use ( $mode ) { 'email' === $mode ? hitscam_gm_result( 'err', '', $m ) : hitscam_yt_result( 'err', $m ); };
	if ( ! $mode || ( 'yt' === $mode && ( ! $uid || $uid !== get_current_user_id() ) ) ) { $fail( 'সেশন মেয়াদোত্তীর্ণ — আবার চেষ্টা করুন।' ); }
	if ( ! empty( $_GET['error'] ) || empty( $_GET['code'] ) ) { $fail( 'Google অনুমতি দেওয়া হয়নি।' ); }
	$c = hitscam_follow_cfg(); $n = hitscam_yt_net();
	$t = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 15, 'body' => array(
		'code' => sanitize_text_field( wp_unslash( $_GET['code'] ) ), 'client_id' => $c['gid'], 'client_secret' => $c['gsec'], 'redirect_uri' => hitscam_yt_redirect(), 'grant_type' => 'authorization_code',
	) ) );
	$tj = is_wp_error( $t ) ? array() : ( json_decode( wp_remote_retrieve_body( $t ), true ) ?: array() );
	if ( empty( $tj['access_token'] ) ) { $fail( 'Google টোকেন পাওয়া যায়নি (Client ID/Secret/Redirect URI মিলিয়ে দেখুন)।' ); }
	$tok = $tj['access_token'];
	if ( 'email' === $mode ) {
		list( $code, $j ) = hitscam_yt_get( 'https://openidconnect.googleapis.com/v1/userinfo', $tok );
		if ( 200 !== $code || empty( $j['email'] ) ) { hitscam_gm_result( 'err', '', 'ইমেইল পাওয়া যায়নি।' ); }
		hitscam_gm_result( 'ok', sanitize_email( $j['email'] ) );
	}
	// চ্যানেল আইডি: URL-এর /channel/UC… অথবা @handle থেকে
	$cid = ''; $u = $n ? $n['url'] : '';
	if ( preg_match( '#youtube\.com/channel/(UC[\w-]{20,})#', $u, $m ) ) { $cid = $m[1]; }
	elseif ( preg_match( '#youtube\.com/(@[\w.\-%]+)#', $u, $m ) ) {
		list( $code, $j ) = hitscam_yt_get( add_query_arg( array( 'part' => 'id', 'forHandle' => $m[1] ), 'https://www.googleapis.com/youtube/v3/channels' ), $tok );
		if ( 403 === $code ) { hitscam_yt_result( 'err', 'YouTube Data API চালু নেই (Google Cloud-এ Enable করুন)।' ); }
		$cid = $j['items'][0]['id'] ?? '';
	}
	if ( ! $cid ) { hitscam_yt_result( 'err', 'চ্যানেল শনাক্ত হয়নি — URL হতে হবে @handle বা /channel/UC…' ); }
	list( $code, $j ) = hitscam_yt_get( add_query_arg( array( 'part' => 'id', 'mine' => 'true', 'forChannelId' => $cid ), 'https://www.googleapis.com/youtube/v3/subscriptions' ), $tok );
	if ( 403 === $code ) { hitscam_yt_result( 'err', 'YouTube Data API চালু নেই বা অনুমতি নেই।' ); }
	if ( 200 !== $code ) { hitscam_yt_result( 'err', 'YouTube চেক করা যায়নি (কোড ' . $code . ')। পরে চেষ্টা করুন।' ); }
	if ( empty( $j['items'] ) ) { hitscam_yt_result( 'no', 'এই চ্যানেলে আপনার সাবস্ক্রিপশন পাওয়া যায়নি। Subscribe করে আবার যাচাই করুন।' ); }
	$m = hitscam_follow_user_done( $uid ); $m['youtube'] = array( 't' => time(), 'by' => 'google' ); update_user_meta( $uid, 'hc_follow', $m );
	hitscam_yt_result( 'ok' );
}
add_action( 'admin_post_hc_yt_cb', 'hitscam_g_cb' );
add_action( 'admin_post_nopriv_hc_yt_cb', 'hitscam_g_cb' );


/* ---------- আলাদা অ্যাডমিন মেনু: HitsCam → YouTube যাচাই ---------- */
function hitscam_follow_yt_page() {
	if ( isset( $_POST['hc_yt_cfg'] ) && check_admin_referer( 'hc_yt_cfg' ) ) {
		$old = hitscam_follow_cfg();
		update_option( 'hitscam_follow_cfg', array_merge( $old, array(
			'gid'  => sanitize_text_field( wp_unslash( $_POST['gid'] ?? '' ) ),
			'gsec' => '' !== trim( (string) ( $_POST['gsec'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_POST['gsec'] ) ) : $old['gsec'],
		) ) );
		echo '<div class="notice notice-success"><p>সেভ হয়েছে।</p></div>';
	}
	$c = hitscam_follow_cfg();
	echo '<div class="wrap"><h1>YouTube সাবস্ক্রিপশন যাচাই (লগইন করা গ্রাহক)</h1>';
	echo '<p>গ্রাহক Google দিয়ে অনুমতি দিলে সাইট দেখে সে আপনার YouTube চ্যানেলে সাবস্ক্রাইব করেছে কিনা। চ্যানেল URL সেট হয় <a href="' . esc_url( admin_url( 'admin.php?page=hitscam-follow' ) ) . '">ফলো / সাবস্ক্রাইব</a> পেজের YouTube সারিতে।</p>';
	echo '<form method="post">';
	wp_nonce_field( 'hc_yt_cfg' );
	echo '<table class="form-table"><tr><th>Google OAuth Client ID</th><td><input class="large-text" name="gid" value="' . esc_attr( $c['gid'] ) . '" autocomplete="off"></td></tr>';
	echo '<tr><th>Client Secret</th><td><input type="password" class="regular-text" name="gsec" value="" autocomplete="new-password" placeholder="' . ( $c['gsec'] ? '•••••• (সেভ করা আছে — বদলাতে নতুনটা লিখুন)' : '' ) . '"></td></tr>';
	echo '<tr><th>Redirect URI</th><td><code>' . esc_html( hitscam_yt_redirect() ) . '</code><p class="description">Google Cloud → APIs &amp; Services → Credentials → OAuth client (Web application) → "Authorized redirect URIs"-এ হুবহু এটা দিন।</p></td></tr></table>';
	echo '<div style="max-width:880px" class="description"><b>সেটআপ:</b> ১) Google Cloud-এ প্রজেক্ট খুলে <b>YouTube Data API v3</b> Enable করুন। ২) OAuth consent screen বানান; scope: <code>youtube.readonly</code>। ৩) Web application ধরনের OAuth Client বানিয়ে ওপরের Redirect URI দিন, Client ID/Secret এখানে বসান। ৪) এই একই Client দিয়ে চেকআউটের "Gmail থেকে ইমেইল নিন" বাটনও চলে (scope: openid email, কোনো বাড়তি সেটআপ লাগে না)। ৫) ওপরের লিস্টে YouTube নেটওয়ার্কের URL হতে হবে <code>https://www.youtube.com/@handle</code> বা <code>…/channel/UC…</code>। <br><b>মনে রাখুন:</b> consent screen "Testing" মোডে শুধু আপনার যোগ করা টেস্ট ইউজার (সর্বোচ্চ ১০০) যাচাই করতে পারবে; সবার জন্য খুলতে Google-এর অ্যাপ ভেরিফিকেশন লাগে। আমরা গ্রাহকের টোকেন সেভ করি না — শুধু একবার সাবস্ক্রিপশন চেক করে ফেলে দিই।</div>';
	echo '<input type="hidden" name="hc_yt_cfg" value="1">'; submit_button( 'সেভ' ); echo '</form>';
	echo '<p>স্ট্যাটাস: <b>' . ( hitscam_yt_ready() ? '<span style="color:#0a7d33">প্রস্তুত ✔</span>' : '<span style="color:#b26a00">অসম্পূর্ণ (Client ID/Secret এবং YouTube URL দরকার)</span>' ) . '</b></p></div>';
}
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'YouTube যাচাই', 'YouTube যাচাই', 'manage_woocommerce', 'hitscam-yt', 'hitscam_follow_yt_page', 33 );
}, 30 );


/** চেকআউট (ও Instant order iframe) — "Gmail থেকে নিন" ডেটা */
add_action( 'wp_footer', function () {
	if ( ! hitscam_g_ready() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) { return; }
	echo '<script>window.HC_GM={url:' . wp_json_encode( admin_url( 'admin-post.php?action=hc_gm_start' ) ) . '};</script>' . "\n";
}, 5 );
