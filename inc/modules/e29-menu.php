<?php
/**
 * e29 — অ্যাডমিন মেনু সাজানো + গাইডেড হোম (v3.21.0)
 * - HitsCam সাবমেনু গ্রুপে ভাগ (অর্ডার / পেমেন্ট / দোকানের চেহারা / মার্কেটিং / সিস্টেম), ভাঁজ করা যায়, বর্তমান গ্রুপ নিজে খোলে
 * - নতুন/অজানা পেজ আপনাআপনি "অন্যান্য" গ্রুপে যায় (কিছু হারায় না)
 * - প্রতিটি পেজের ওপরে: ব্রেডক্রাম্ব + "এই পেজে কী করবেন" + একই গ্রুপের পেজগুলোর ট্যাব + হোমে ফেরা
 * - হোম: আজকের কাজ, শুরুর চেকলিস্ট (✔/⚠ + "সেট করুন"), সার্চসহ কার্ড-গ্রিড
 * নতুন পেজ রেজিস্টার করতে: add_filter( 'hitscam_menu_registry', fn( $r ) => $r + [ 'slug' => [ 'group', 'নাম', 'dashicons-xxx', 'বর্ণনা' ] ] );
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_menu_groups() {
	return apply_filters( 'hitscam_menu_groups', array(
		'start'   => array( '🏠', 'শুরু ও সারাংশ', 'দোকানের অবস্থা এক নজরে' ),
		'orders'  => array( '🛒', 'অর্ডার ও ডেলিভারি', 'অর্ডার সামলানো, কুরিয়ার, রিটার্ন' ),
		'pay'     => array( '💳', 'পেমেন্ট, চেকআউট ও কুপন', 'টাকা নেওয়া, যাচাই, ঝুঁকি, অফার' ),
		'store'   => array( '🎨', 'দোকানের চেহারা ও কনটেন্ট', 'হোম পেজ, ব্যানার, পণ্য কার্ড, সেবা' ),
		'reach'   => array( '📣', 'গ্রাহকের সাথে যোগাযোগ', 'WhatsApp, SMS, চ্যানেল, ফলো' ),
		'growth'  => array( '🔎', 'SEO ও অ্যাড ট্র্যাকিং', 'গুগলে ভালো র‍্যাংক, Facebook/Google অ্যাড মাপা' ),
		'system'  => array( '⚙️', 'সিস্টেম ও ডেভেলপার', 'ভাষা, API, ইম্পোর্ট টুল' ),
		'other'   => array( '📦', 'অন্যান্য', 'অন্যান্য পেজ' ),
	) );
}
/** slug => [group, নাম, dashicon, বর্ণনা (সাধারণ ভাষায়)] — ক্রম = এখানকার ক্রম */
function hitscam_menu_registry() {
	return apply_filters( 'hitscam_menu_registry', array(
		'hitscam-home'      => array( 'start', 'হোম', 'dashicons-admin-home', 'সব কাজের শুরু এখান থেকে।' ),
		'hitscam-dash'      => array( 'start', 'ড্যাশবোর্ড', 'dashicons-chart-bar', 'বিক্রি, অর্ডার ও পণ্যের সারাংশ।' ),
		'hitscam-summary'   => array( 'start', 'অর্ডার সামারি', 'dashicons-chart-area', 'নির্দিষ্ট সময়ে কত অর্ডার/বিক্রি হলো, টার্গেটের কতটা হলো।' ),
		'hitscam-ol'        => array( 'orders', 'অর্ডার লিস্ট সেটিংস', 'dashicons-list-view', 'WooCommerce → Orders পেজে কয়টি কলাম দেখাবে ও আরও কী সুবিধা থাকবে তা ঠিক করুন।' ),
		'hitscam-abandoned' => array( 'orders', 'পরিত্যক্ত অর্ডার', 'dashicons-cart', 'যারা ফোন/ঠিকানা দিয়েও অর্ডার শেষ করেনি — কল বা WhatsApp করে ফিরিয়ে আনুন।' ),
		'hitscam-steadfast' => array( 'orders', 'Steadfast কুরিয়ার', 'dashicons-airplane', 'অর্ডার এক ক্লিকে Steadfast-এ পাঠান, ডেলিভারির অবস্থা নিজে আপডেট হবে।' ),
		'hitscam-couriers'  => array( 'orders', 'কুরিয়ার ও ট্র্যাকিং', 'dashicons-location-alt', 'Steadfast-এর অবস্থা, আর অন্য কুরিয়ারের ম্যানুয়াল ট্র্যাকিং লিংক।' ),
		'hitscam-rma'       => array( 'orders', 'রিটার্ন / RMA', 'dashicons-undo', 'গ্রাহকের রিটার্ন ও ওয়ারেন্টি অনুরোধ দেখুন ও সিদ্ধান্ত দিন।' ),
		'hitscam-statuses'  => array( 'orders', 'অর্ডার স্ট্যাটাস', 'dashicons-tag', 'নিজের অর্ডার স্ট্যাটাস (যেমন Packed, Ready to ship) যোগ করুন।' ),
		'hitscam-ops'       => array( 'orders', 'অপারেশন টুল', 'dashicons-admin-tools', 'অর্ডার CSV এক্সপোর্ট, ইনভয়েস ও অন্যান্য দৈনন্দিন টুল।' ),
		'hitscam-ty'        => array( 'orders', 'অর্ডার-সম্পন্ন পেজ', 'dashicons-yes-alt', 'অর্ডার শেষে গ্রাহক যে ধন্যবাদ পেজ দেখে তার লেখা ও বাটন।' ),
		'hitscam-paym'      => array( 'pay', 'পেমেন্ট মেথড', 'dashicons-money-alt', 'বিকাশ/নগদ নাম্বার ও COD+অগ্রিমের নিয়ম।' ),
		'hitscam-trx'       => array( 'pay', 'TrxID যাচাই', 'dashicons-search', 'TrxID ও টাকা লিখে অর্ডার খুঁজুন, স্লিপ দেখুন, গ্রহণ বা বাতিল করুন।' ),
		'hitscam-fraud'     => array( 'pay', 'ফ্রড চেক ও অগ্রিম', 'dashicons-shield', 'ঝুঁকিপূর্ণ কাস্টমারের কাছ থেকে অগ্রিম নেওয়া ও অর্ডারের রং।' ),
		'hitscam-cof'       => array( 'pay', 'চেকআউট ফিল্ড', 'dashicons-forms', 'চেকআউট ফর্মে কোন ঘর থাকবে/থাকবে না।' ),
		'hitscam-sales'     => array( 'pay', 'বিক্রি ও কুপন', 'dashicons-tickets-alt', 'ফ্রি ডেলিভারি সীমা, বেশি কিনলে ছাড়, কুপন ওয়ালেট।' ),
		'hitscam-sections'  => array( 'store', 'হোম সেকশন সাজান', 'dashicons-layout', 'হোম পেজে কোন সেকশন কোথায় থাকবে তা ঠিক করুন।' ),
		'hitscam-banners'   => array( 'store', 'হোম ব্যানার', 'dashicons-format-image', 'হোম পেজের স্লাইডার/ব্যানার ছবি ও লিংক।' ),
		'hitscam-strip'     => array( 'store', 'হোম ফিচার স্ট্রিপ', 'dashicons-star-filled', 'স্লাইডারের নিচের ছোট বক্স (সারাদেশে ডেলিভারি, অরিজিনাল পণ্য…)।' ),
		'hitscam-trust'     => array( 'store', 'ট্রাস্ট ব্যাজ', 'dashicons-awards', 'পণ্য/কার্ট/চেকআউট পেজের ভরসার ব্যাজ।' ),
		'hitscam-card'      => array( 'store', 'প্রোডাক্ট কার্ড', 'dashicons-grid-view', 'শপ পেজে পণ্যের কার্ডে কী কী দেখাবে।' ),
		'hitscam-pages'     => array( 'store', 'পেজ ও মেনু', 'dashicons-admin-page', 'সাইটের মেনু ও ফুটার লিংক।' ),
		'hitscam-svc'       => array( 'store', 'সেবা ও পুরস্কার', 'dashicons-heart', 'ইনস্টলেশন, ওয়ারেন্টি এক্সটেনশন, পয়েন্ট/রিওয়ার্ড।' ),
		'hitscam-vmatch'    => array( 'store', 'ক্যাটালগ ম্যাচার', 'dashicons-database-import', 'পণ্যের নাম/SKU দেখে ক্যাটেগরি ও অ্যাট্রিবিউট একসাথে বসান।' ),
		'hitscam-reach'     => array( 'reach', '🧭 কোন কাজ কোথায়', 'dashicons-info-outline', 'যোগাযোগের সব সেটিংয়ের মানচিত্র — কোন কাজের জন্য কোন পেজ, আর এখন কোনটা চালু।' ),
		'hitscam-channels'  => array( 'reach', '১) মেসেজিং চ্যানেল', 'dashicons-megaphone', 'শপের WhatsApp/Telegram/IMO নম্বর ও লিংক; কোন চ্যানেল দিয়ে ভেরিফাই/রিকনফার্ম/নোটিফিকেশন হবে। (কাস্টম কুরিয়ারও এখানে)'),
		'hitscam-wa'        => array( 'reach', '২) WhatsApp Cloud API', 'dashicons-format-chat', 'শুধু Meta-র অফিসিয়াল API সংযোগ (Token, Phone ID) — OTP/আপডেট নিজে থেকে পাঠানোর জন্য।' ),
		'hitscam-gateways'  => array( 'reach', '৩) SMS ও IMO গেটওয়ে', 'dashicons-email-alt', 'SMS প্রোভাইডার ও IMO-র API/ওয়েবহুক URL ও কী — শুধু প্রযুক্তিগত সংযোগ।' ),
		'hitscam-contacts'  => array( 'reach', '৪) অর্ডার লিস্টের বাটন', 'dashicons-share', 'অর্ডার তালিকায় ফোনের পাশে কোন কোন আইকন (WhatsApp/Telegram/কল…) দেখাবে।' ),
		'hitscam-follow'    => array( 'reach', '৫) ফলো / সাবস্ক্রাইব', 'dashicons-groups', 'সোশ্যাল ফলো ও নিউজলেটার বক্স।' ),
		'hitscam-yt'        => array( 'reach', '৬) YouTube যাচাই', 'dashicons-video-alt3', 'YouTube সাবস্ক্রাইব যাচাইয়ের সেটিং।' ),
		'hitscam-seo'       => array( 'growth', 'HitsCam SEO', 'dashicons-search', 'গুগলে সাইট ভালোভাবে দেখানোর টাইটেল, সাইটম্যাপ, রিডাইরেক্ট। প্রথমবার হলে "SEO Wizard" চালান।', 'admin.php?page=hitscam-seo' ),
		'hitscam-tracking'  => array( 'growth', 'HitsCam Tracking', 'dashicons-chart-area', 'Facebook Pixel/CAPI, Google Analytics, GTM — অ্যাডের ফল মাপার কোড।', 'admin.php?page=hitscam-tracking' ),
		'hitscam-lang'      => array( 'system', 'ভাষা ও অনুবাদ', 'dashicons-translation', 'সাইট বাংলা/ইংরেজি, নিজের শব্দ বসানো।' ),
		'hitscam-api'       => array( 'system', 'HitsCam API', 'dashicons-rest-api', 'অন্য সাইট/অ্যাপ/Postman থেকে সংযোগ — API key, ওয়েবহুক, ডাউনলোড।' ),
	) );
}
function hitscam_menu_url( $slug, $row = null ) {
	$row = $row ?: ( hitscam_menu_registry()[ $slug ] ?? array() );
	return admin_url( ! empty( $row[4] ) ? $row[4] : 'admin.php?page=' . $slug );
}

/* ---------- সাবমেনু পুনর্বিন্যাস ---------- */
add_action( 'admin_menu', function () {
	global $submenu; if ( empty( $submenu['hitscam-home'] ) ) { return; }
	$reg = hitscam_menu_registry(); $order = array_keys( $reg ); $items = $submenu['hitscam-home'];
	usort( $items, function ( $a, $b ) use ( $reg, $order ) {
		$ga = $reg[ $a[2] ][0] ?? 'other'; $gb = $reg[ $b[2] ][0] ?? 'other'; $gk = array_keys( hitscam_menu_groups() );
		$ia = array_search( $ga, $gk, true ); $ib = array_search( $gb, $gk, true );
		if ( $ia !== $ib ) { return $ia <=> $ib; }
		$oa = array_search( $a[2], $order, true ); $ob = array_search( $b[2], $order, true );
		return ( false === $oa ? 999 : $oa ) <=> ( false === $ob ? 999 : $ob );
	} );
	foreach ( $items as &$it ) { if ( isset( $reg[ $it[2] ] ) ) { $it[0] = $reg[ $it[2] ][1]; } else { $it[0] = wp_strip_all_tags( $it[0] ); } }
	$submenu['hitscam-home'] = array_values( $items );
}, 9999 );
// মেনুতে HitsCam, SEO, Tracking পাশাপাশি
add_filter( 'custom_menu_order', '__return_true' );
add_filter( 'menu_order', function ( $o ) {
	$mine = array( 'hitscam-home', 'hitscam-seo', 'hitscam-tracking' ); $rest = array_values( array_diff( $o, $mine ) );
	$at = array_search( 'woocommerce', $rest, true ); $at = false === $at ? count( $rest ) : $at + 1;
	foreach ( array( 'edit.php?post_type=product' ) as $p ) { $k = array_search( $p, $rest, true ); if ( false !== $k ) { $at = max( $at, $k + 1 ); } }
	$have = array_values( array_intersect( $mine, $o ) );
	array_splice( $rest, $at, 0, $have ); return $rest;
}, 99 );

/** বর্তমান HitsCam পেজের slug বা '' */
function hitscam_menu_current() {
	$pg = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
	if ( isset( hitscam_menu_registry()[ $pg ] ) ) { return $pg; }
	global $submenu; foreach ( (array) ( $submenu['hitscam-home'] ?? array() ) as $x ) { if ( $x[2] === $pg ) { return $pg; } }
	return '';
}
/** গ্রুপ-ভিত্তিক সংগ্রহ: group => [slug => row] (রেজিস্ট্রি + অজানা সাবমেনু) */
function hitscam_menu_grouped() {
	global $submenu; $reg = hitscam_menu_registry(); $out = array(); $present = array();
	foreach ( (array) ( $submenu['hitscam-home'] ?? array() ) as $s ) { $present[ $s[2] ] = $s; }
	foreach ( $reg as $slug => $r ) { if ( isset( $present[ $slug ] ) || ! empty( $r[4] ) ) { $out[ $r[0] ][ $slug ] = $r; } }
	foreach ( $present as $slug => $s ) { if ( ! isset( $reg[ $slug ] ) && 0 !== strpos( $slug, 'edit.php' ) ) { $out['other'][ $slug ] = array( 'other', wp_strip_all_tags( $s[0] ), 'dashicons-admin-generic', 'এই পেজের সেটিংস।' ); } }
	$g = array(); foreach ( array_keys( hitscam_menu_groups() ) as $k ) { if ( ! empty( $out[ $k ] ) ) { $g[ $k ] = $out[ $k ]; } }
	return $g;
}

/* ---------- সাইডবার: গ্রুপ-হেডিং + ভাঁজ ---------- */
add_action( 'admin_footer', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
	$map = array(); foreach ( hitscam_menu_grouped() as $g => $rows ) { foreach ( $rows as $slug => $r ) { $map[ $slug ] = $g; } }
	$grp = array(); foreach ( hitscam_menu_groups() as $k => $v ) { $grp[ $k ] = $v[0] . ' ' . $v[1]; }
	echo '<style>#adminmenu li.hc-mgh{list-style:none;margin:6px 0 0;padding:6px 12px 4px;font-size:11px;font-weight:600;letter-spacing:.2px;color:#a7aaad;cursor:pointer;user-select:none;border-top:1px solid rgba(255,255,255,.08)}#adminmenu li.hc-mgh:first-child{border-top:0;margin-top:0}#adminmenu li.hc-mgh:hover{color:#fff}#adminmenu li.hc-mgh:after{content:"▾";float:right;opacity:.7}#adminmenu li.hc-mgh.hc-c:after{content:"▸"}#adminmenu li.hc-mgi.hc-h{display:none}#adminmenu li.hc-mgi a{padding-left:18px!important}.folded #adminmenu li.hc-mgh{display:none}.folded #adminmenu li.hc-mgi.hc-h{display:list-item}</style>'; // phpcs:ignore
	echo '<script>(function(){var M=' . wp_json_encode( $map ) . ',G=' . wp_json_encode( $grp ) . ';var ul=document.querySelector("#toplevel_page_hitscam-home .wp-submenu");if(!ul)return;var lis=[].slice.call(ul.querySelectorAll("li")).filter(function(l){return !l.classList.contains("wp-submenu-head")});var cur=null;lis.forEach(function(li){var a=li.querySelector("a");if(!a)return;var m=(a.getAttribute("href")||"").match(/page=([^&]+)/);var slug=m?m[1]:"";var g=M[slug]||"other";li.dataset.g=g;li.classList.add("hc-mgi");if(li.classList.contains("current"))cur=g});var seen={},st={};try{st=JSON.parse(localStorage.getItem("hcmg")||"{}")}catch(e){}lis.forEach(function(li){var g=li.dataset.g;if(!g||seen[g])return;seen[g]=1;var h=document.createElement("li");h.className="hc-mgh";h.dataset.g=g;h.textContent=G[g]||g;li.parentNode.insertBefore(h,li)});function apply(){[].forEach.call(ul.querySelectorAll("li.hc-mgi"),function(li){var g=li.dataset.g;li.classList.toggle("hc-h",!!st[g]&&g!==cur)});[].forEach.call(ul.querySelectorAll("li.hc-mgh"),function(h){h.classList.toggle("hc-c",!!st[h.dataset.g]&&h.dataset.g!==cur)})}ul.addEventListener("click",function(e){var h=e.target.closest(".hc-mgh");if(!h)return;e.preventDefault();var g=h.dataset.g;st[g]=!st[g];try{localStorage.setItem("hcmg",JSON.stringify(st))}catch(x){}if(g===cur){cur=null}apply()});var first=!localStorage.getItem("hcmg");if(first){Object.keys(G).forEach(function(k){if(k!==cur&&k!=="start")st[k]=1});try{localStorage.setItem("hcmg",JSON.stringify(st))}catch(x){}}apply()})();</script>'; // phpcs:ignore
}, 5 );

/* ---------- প্রতিটি পেজের ওপরে বার ---------- */
add_action( 'in_admin_header', function () {
	$cur = hitscam_menu_current(); if ( ! $cur || 'hitscam-home' === $cur || ! current_user_can( 'manage_woocommerce' ) ) { return; }
	$reg = hitscam_menu_registry(); $groups = hitscam_menu_groups(); $grouped = hitscam_menu_grouped();
	$g = $reg[ $cur ][0] ?? 'other'; $row = $reg[ $cur ] ?? array( 'other', $cur, '', '' );
	echo '<style>.hc-bar{background:#fff;border:1px solid #dcdcde;border-left:4px solid #2271b1;border-radius:3px;margin:14px 20px 0 2px;padding:10px 14px}.hc-bar .bc{font-size:12px;color:#646970}.hc-bar .bc a{text-decoration:none}.hc-bar .ds{margin:4px 0 8px;font-size:13px}.hc-tabs{display:flex;flex-wrap:wrap;gap:6px}.hc-tabs a{padding:3px 11px;border:1px solid #dcdcde;border-radius:14px;text-decoration:none;font-size:12px;color:#1d2327;background:#f6f7f7}.hc-tabs a.on{background:#2271b1;border-color:#2271b1;color:#fff;font-weight:600}.hc-tabs a:hover{border-color:#2271b1}</style>'; // phpcs:ignore
	echo '<div class="hc-bar"><div class="bc"><a href="' . esc_url( admin_url( 'admin.php?page=hitscam-home' ) ) . '">🏠 HitsCam হোম</a> › ' . esc_html( $groups[ $g ][0] . ' ' . $groups[ $g ][1] ) . ' › <b>' . esc_html( $row[1] ) . '</b></div>';
	if ( ! empty( $row[3] ) ) { echo '<div class="ds">ℹ️ ' . esc_html( $row[3] ) . '</div>'; }
	echo '<div class="hc-tabs">';
	foreach ( (array) ( $grouped[ $g ] ?? array() ) as $slug => $r ) { echo '<a class="' . ( $slug === $cur ? 'on' : '' ) . '" href="' . esc_url( hitscam_menu_url( $slug, $r ) ) . '">' . esc_html( $r[1] ) . '</a>'; }
	echo '</div></div>';
} );

/* ---------- গাইডেড হোম ---------- */
function hitscam_menu_todo() {
	if ( false !== ( $c = get_transient( 'hc_menu_todo' ) ) ) { return $c; }
	$o = array( 'hold' => 0, 'proc' => 0, 'trx' => 0, 'ab' => 0 );
	if ( function_exists( 'wc_orders_count' ) ) { $o['hold'] = (int) wc_orders_count( 'on-hold' ); $o['proc'] = (int) wc_orders_count( 'processing' ); }
	if ( function_exists( 'wc_get_orders' ) ) {
		$ids = wc_get_orders( array( 'status' => array( 'on-hold', 'pending' ), 'limit' => 200, 'return' => 'ids', 'meta_query' => array( array( 'key' => '_hc_trxid', 'compare' => '!=', 'value' => '' ) ) ) ); // phpcs:ignore
		foreach ( (array) $ids as $id ) { $x = wc_get_order( $id ); if ( $x && ! is_array( $x->get_meta( '_hc_trx_acc' ) ) ) { $o['trx']++; } }
	}
	if ( function_exists( 'hitscam_ab_stats' ) ) { $o['ab'] = (int) ( hitscam_ab_stats( 'today' )['pending'] ?? 0 ); }
	set_transient( 'hc_menu_todo', $o, 3 * MINUTE_IN_SECONDS ); return $o;
}
function hitscam_menu_checklist() {
	$sf = (array) get_option( 'hitscam_sf', array() ); $fr = (array) get_option( 'hitscam_fraud', array() ); $tk = (array) get_option( 'hctrk', array() ); $gw = array();
	if ( function_exists( 'WC' ) && WC()->payment_gateways() ) { foreach ( array( 'hc_bkash', 'hc_nagad', 'hc_codadv' ) as $id ) { $g = WC()->payment_gateways()->payment_gateways()[ $id ] ?? null; if ( $g && 'yes' === $g->enabled ) { $gw[] = $id; } } }
	global $wpdb; $sms = 0; if ( function_exists( 'hitscam_trx_table' ) ) { $t = hitscam_trx_table(); if ( $wpdb->get_var( "SHOW TABLES LIKE '$t'" ) === $t ) { $sms = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); } } // phpcs:ignore
	$u = function ( $s ) { return hitscam_menu_url( $s ); };
	return array(
		array( ! empty( $gw ), 'পেমেন্ট মেথড চালু করুন', 'WooCommerce → পেমেন্টে "HitsCam — বিকাশ/নগদ/COD+অগ্রিম" চালু করুন, আর নম্বর বসান।', $u( 'hitscam-paym' ), 'পেমেন্ট সেট করুন' ),
		array( ! empty( $sf['key'] ) && ! empty( $sf['secret'] ), 'Steadfast কুরিয়ার যুক্ত করুন', 'API Key ও Secret দিলে অর্ডার এক ক্লিকে কুরিয়ারে যায়।', $u( 'hitscam-steadfast' ), 'কুরিয়ার সেট করুন' ),
		array( $sms > 0 || ( function_exists( 'hitscam_trx_bk_ready' ) && hitscam_trx_bk_ready() ), 'TrxID যাচাইয়ের উৎস দিন', 'মার্চেন্টের ফোনের SMS ফরওয়ার্ড বা bKash API — নইলে হাতে মিলিয়ে দেখতে হবে।', $u( 'hitscam-trx' ), 'TrxID সেটআপ' ),
		array( ! empty( $fr['on'] ), 'ফ্রড চেক চালু করুন (ঐচ্ছিক)', 'ঝুঁকিপূর্ণ কাস্টমারকে চেনা ও অগ্রিম নেওয়া।', $u( 'hitscam-fraud' ), 'ফ্রড চেক' ),
		array( ! empty( $tk['meta']['pixel_id'] ), 'Facebook Pixel বসান', 'অ্যাডের ফল মাপতে Pixel ID (ও CAPI token) দিন।', $u( 'hitscam-tracking' ), 'ট্র্যাকিং সেট করুন' ),
		array( (bool) get_option( 'hcseo_siteseo_done' ) || (bool) get_option( 'hcseo_wizard_done' ), 'SEO সেটআপ', 'সাইটের নাম/লোগো/সোশ্যাল প্রোফাইল দিয়ে গুগলে পরিচয় তৈরি করুন।', $u( 'hitscam-seo' ), 'SEO খুলুন' ),
	);
}
function hitscam_menu_home() {
	$groups = hitscam_menu_groups(); $grouped = hitscam_menu_grouped(); $todo = hitscam_menu_todo(); $ck = hitscam_menu_checklist();
	$done = count( array_filter( $ck, function ( $c ) { return $c[0]; } ) ); $pct = $ck ? round( $done * 100 / count( $ck ) ) : 0;
	$ol = function_exists( 'wc_get_page_screen_id' ) && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order';
	echo '<style>.hch{max-width:1150px}.hch h1{margin-bottom:4px}.hcc{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px;margin:14px 0}.hct{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px}.hct a{display:block;text-decoration:none;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;background:#fafafa;color:#1d2327}.hct a b{font-size:22px;display:block;line-height:1.2}.hct a.warn{background:#fff7d6;border-color:#e0c36a}.hct a:hover{border-color:#2271b1}.hck{display:flex;gap:10px;align-items:center;padding:8px 0;border-top:1px solid #f0f0f1}.hck:first-of-type{border-top:0}.hck .i{font-size:18px;width:24px;text-align:center}.hck .t{flex:1}.hck small{color:#646970;display:block}.hpb{height:8px;background:#e5e7eb;border-radius:4px;overflow:hidden;margin:6px 0 10px}.hpb i{display:block;height:100%;background:#1a7f37}.hcg{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:10px}.hcg a{display:flex;gap:10px;text-decoration:none;border:1px solid #dcdcde;border-radius:6px;padding:11px 12px;background:#fff;color:#1d2327}.hcg a:hover{border-color:#2271b1;box-shadow:0 1px 4px rgba(34,113,177,.2)}.hcg .dashicons{font-size:24px;width:24px;height:24px;color:#2271b1;margin-top:2px}.hcg b{display:block;margin-bottom:2px}.hcg small{color:#50575e;line-height:1.35;display:block}#hcq{width:100%;max-width:420px;padding:8px 12px;font-size:14px}.hch h2{margin:22px 0 8px}</style>'; // phpcs:ignore
	echo '<div class="wrap hch"><h1>HitsCam — আপনার দোকানের কন্ট্রোল প্যানেল</h1><p class="description">কী করতে চান? নিচে থেকে বেছে নিন — অথবা সার্চ করুন (যেমন "কুরিয়ার", "বিকাশ", "ব্যানার")।</p><p><input id="hcq" type="search" placeholder="🔍 পেজ খুঁজুন…"></p>';
	echo '<div class="hcc"><b>📋 আজকের কাজ</b><div class="hct" style="margin-top:8px">';
	$cards = array(
		array( 'যাচাই/সিদ্ধান্ত বাকি TrxID', $todo['trx'], admin_url( 'admin.php?page=hitscam-trx' ), $todo['trx'] > 0 ),
		array( 'অপেক্ষমাণ (On-hold) অর্ডার', $todo['hold'], admin_url( $ol . '&post_status=wc-on-hold&status=wc-on-hold' ), $todo['hold'] > 0 ),
		array( 'প্রসেসিং — পাঠানোর অপেক্ষায়', $todo['proc'], admin_url( $ol . '&post_status=wc-processing&status=wc-processing' ), false ),
		array( 'আজকের পরিত্যক্ত অর্ডার', $todo['ab'], admin_url( 'admin.php?page=hitscam-abandoned' ), $todo['ab'] > 0 ),
	);
	foreach ( $cards as $c ) { echo '<a class="' . ( $c[3] ? 'warn' : '' ) . '" href="' . esc_url( $c[2] ) . '"><b>' . (int) $c[1] . '</b>' . esc_html( $c[0] ) . '</a>'; }
	echo '</div></div>';
	echo '<div class="hcc"><b>✅ শুরুর চেকলিস্ট — ' . $done . '/' . count( $ck ) . ' সম্পন্ন</b><div class="hpb"><i style="width:' . (int) $pct . '%"></i></div>';
	foreach ( $ck as $c ) { echo '<div class="hck"><span class="i">' . ( $c[0] ? '✅' : '⚠️' ) . '</span><div class="t"><b>' . esc_html( $c[1] ) . '</b><small>' . esc_html( $c[2] ) . '</small></div>' . ( $c[0] ? '<a class="button" href="' . esc_url( $c[3] ) . '">দেখুন</a>' : '<a class="button button-primary" href="' . esc_url( $c[3] ) . '">' . esc_html( $c[4] ) . ' →</a>' ) . '</div>'; }
	echo '</div>';
	foreach ( $grouped as $g => $rows ) {
		if ( 'start' === $g ) { unset( $rows['hitscam-home'] ); }
		if ( ! $rows ) { continue; }
		echo '<div class="hcsec"><h2>' . esc_html( $groups[ $g ][0] . ' ' . $groups[ $g ][1] ) . ' <small style="font-weight:400;color:#646970;font-size:12px">— ' . esc_html( $groups[ $g ][2] ) . '</small></h2><div class="hcg">';
		foreach ( $rows as $slug => $r ) { echo '<a href="' . esc_url( hitscam_menu_url( $slug, $r ) ) . '" data-q="' . esc_attr( mb_strtolower( $r[1] . ' ' . $r[3] ) ) . '"><span class="dashicons ' . esc_attr( $r[2] ) . '"></span><span><b>' . esc_html( $r[1] ) . '</b><small>' . esc_html( $r[3] ) . '</small></span></a>'; }
		echo '</div></div>';
	}
	echo '<script>(function(){var q=document.getElementById("hcq");q.addEventListener("input",function(){var v=q.value.trim().toLowerCase();document.querySelectorAll(".hcg a").forEach(function(a){a.style.display=!v||a.dataset.q.indexOf(v)>-1?"":"none"});document.querySelectorAll(".hcsec").forEach(function(s){var any=[].some.call(s.querySelectorAll(".hcg a"),function(a){return a.style.display!=="none"});s.style.display=any?"":"none"})})})();</script></div>'; // phpcs:ignore
}
