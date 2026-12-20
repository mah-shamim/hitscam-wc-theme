<?php
/**
 * e14 — ভাষা ও অনুবাদ: ডিফল্ট English, একাধিক ভাষা, অ্যাডমিন ট্রান্সলেটর (v3.3.0)।
 *
 * কোডের সোর্স টেক্সট বাংলা; যে ভাষা বাছা হবে (কুকি hc_lang, না থাকলে ডিফল্ট) তার অভিধান দিয়ে
 * পেজের টেক্সট/অ্যাট্রিবিউট সার্ভারেই অনুবাদ হয়, পরে যোগ হওয়া অংশ (AJAX) d2-i18n.js অনুবাদ করে।
 * অভিধান = inc/data/lang-en.json (ইংরেজি বিল্ট-ইন) + অ্যাডমিনের ওভাররাইড (option hitscam_tr[src][lang])।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

const HITSCAM_LANG_SRC = 'bn';

/** সক্রিয় ভাষা: code => array( label, short ) */
function hitscam_langs() {
	$raw = (string) get_option( 'hitscam_langs', "en|English|EN\nbn|বাংলা|বাং" );
	$out = array();
	foreach ( explode( "\n", $raw ) as $l ) {
		$r = array_map( 'trim', explode( '|', $l ) );
		$c = sanitize_key( $r[0] ?? '' );
		if ( $c ) { $out[ $c ] = array( $r[1] ?? strtoupper( $c ), $r[2] ?? strtoupper( $c ) ); }
	}
	if ( ! isset( $out[ HITSCAM_LANG_SRC ] ) ) { $out[ HITSCAM_LANG_SRC ] = array( 'বাংলা', 'বাং' ); }
	return $out;
}
function hitscam_lang_default() {
	$d = sanitize_key( get_option( 'hitscam_lang_default', 'en' ) );
	return isset( hitscam_langs()[ $d ] ) ? $d : HITSCAM_LANG_SRC;
}
/** বর্তমান ভাষা */
function hitscam_lang() {
	static $cur = null;
	if ( null !== $cur ) { return $cur; }
	$c = isset( $_COOKIE['hc_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['hc_lang'] ) ) : '';
	$cur = isset( hitscam_langs()[ $c ] ) ? $c : hitscam_lang_default();
	return $cur;
}
/** একটি স্ট্রিং বর্তমান ভাষায় (ডাটাবেসে লেখা নোট ইত্যাদির জন্য) */
function hitscam_t( $s ) {
	$d = hitscam_dict( hitscam_lang() );
	return $d[ $s ] ?? $s;
}
function hitscam_tr_store() { return (array) get_option( 'hitscam_tr', array() ); }
function hitscam_tr_builtin( $lang ) {
	static $c = array();
	if ( isset( $c[ $lang ] ) ) { return $c[ $lang ]; }
	$f = get_template_directory() . '/inc/data/lang-' . $lang . '.json';
	$d = is_readable( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : array(); // phpcs:ignore
	return $c[ $lang ] = is_array( $d ) ? $d : array();
}
/** ভাষার অভিধান: সোর্স(বাংলা) => অনুবাদ */
function hitscam_dict( $lang ) {
	if ( HITSCAM_LANG_SRC === $lang ) { return array(); }
	$d = hitscam_tr_builtin( $lang );
	foreach ( hitscam_tr_store() as $src => $by ) {
		if ( isset( $by[ $lang ] ) && '' !== $by[ $lang ] ) { $d[ $src ] = $by[ $lang ]; }
	}
	return $d;
}
/** সব সোর্স স্ট্রিং (ক্যাটালগ + বিল্ট-ইন + অ্যাডমিন-যোগ) */
function hitscam_tr_keys() {
	$f = get_template_directory() . '/inc/data/lang-keys.json';
	$k = is_readable( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : array(); // phpcs:ignore
	$k = is_array( $k ) ? $k : array();
	$k = array_merge( $k, (array) get_option( 'hitscam_tr_scan', array() ), array_keys( hitscam_tr_builtin( 'en' ) ), array_keys( hitscam_tr_store() ) );
	$k = array_values( array_unique( array_filter( $k, 'is_string' ) ) );
	sort( $k, SORT_STRING );
	return $k;
}

// ── সার্ভার-সাইড অনুবাদ (HTML টেক্সট নোড + অ্যাট্রিবিউট, পুরো-মিল) ──
function hitscam_lang_html( $html, array $d ) {
	if ( ! preg_match( '/[\x{0980}-\x{09FF}]/u', $html ) ) { return $html; }
	$tr = function ( $s ) use ( $d ) {
		$core = trim( $s );
		if ( '' === $core || ! isset( $d[ $core ] ) ) { return $s; }
		preg_match( '/^(\s*)[\s\S]*?(\s*)$/u', $s, $w );
		return ( $w[1] ?? '' ) . $d[ $core ] . ( $w[2] ?? '' );
	};
	$html = preg_replace_callback( '/>([^<>]*[\x{0980}-\x{09FF}][^<>]*)</u', fn( $m ) => '>' . $tr( $m[1] ) . '<', $html );
	$html = preg_replace_callback( '/\b(placeholder|title|aria-label|alt|data-label)="([^"<>]*[\x{0980}-\x{09FF}][^"<>]*)"/u', fn( $m ) => $m[1] . '="' . esc_attr( $tr( html_entity_decode( $m[2], ENT_QUOTES ) ) ) . '"', $html );
	return $html;
}
add_action( 'template_redirect', function () {
	if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	$l = hitscam_lang(); if ( HITSCAM_LANG_SRC === $l ) { return; }
	$d = hitscam_dict( $l ); if ( ! $d ) { return; }
	ob_start( fn( $h ) => hitscam_lang_html( $h, $d ) );
}, 0 );
/** অ্যাডমিন: HitsCam পেজগুলোও একই অভিধানে অনুবাদ (textarea/script/style অক্ষত — যাতে সেভ করা ডেটা না বদলায়) */
add_action( 'admin_init', function () {
	$pg = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
	if ( 0 !== strpos( $pg, 'hitscam' ) || 'hitscam-lang' === $pg || wp_doing_ajax() ) { return; }
	$l = hitscam_lang(); if ( HITSCAM_LANG_SRC === $l ) { return; }
	$d = hitscam_dict( $l ); if ( ! $d ) { return; }
	ob_start( function ( $h ) use ( $d ) {
		$keep = array();
		$h = preg_replace_callback( '#<(textarea|script|style)\b[^>]*>.*?</\1>#is', function ( $m ) use ( &$keep ) { $keep[] = $m[0]; return '<!--hckeep' . ( count( $keep ) - 1 ) . '-->'; }, $h );
		$h = hitscam_lang_html( $h, $d );
		$h = preg_replace_callback( '/<input\b[^>]*\btype=["\'](?:submit|button|reset)["\'][^>]*>/i', function ( $m ) use ( $d ) {
			return preg_replace_callback( '/\bvalue="([^"]*)"/u', fn( $v ) => 'value="' . esc_attr( $d[ html_entity_decode( trim( $v[1] ), ENT_QUOTES ) ] ?? html_entity_decode( $v[1], ENT_QUOTES ) ) . '"', $m[0] );
		}, $h );
		return preg_replace_callback( '/<!--hckeep(\d+)-->/', fn( $m ) => $keep[ (int) $m[1] ], $h );
	} );
}, 0 );
add_action( 'admin_head', function () {
	$pg = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
	$sc = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$ord = $sc && ( false !== strpos( (string) $sc->id, 'shop_order' ) || false !== strpos( (string) $sc->id, 'wc-orders' ) );
	if ( ( 0 !== strpos( $pg, 'hitscam' ) && ! $ord ) || 'hitscam-lang' === $pg || HITSCAM_LANG_SRC === hitscam_lang() ) { return; }
	$d = hitscam_dict( hitscam_lang() ); if ( ! $d ) { return; }
	// JS দিয়ে পরে যোগ হওয়া অংশ (মডাল, বাটন) অনুবাদ — ইনপুট/textarea/script বাদ
	echo '<script>(function(){var D=' . wp_json_encode( (object) $d ) . ',B=/[\u0980-\u09FF]/,A=["title","placeholder","aria-label","alt"],busy=false;
function t(s){var m=s.match(/^(\s*)([\s\S]*?)(\s*)$/);return m&&m[2]&&D[m[2]]!=null?m[1]+D[m[2]]+m[3]:s}
function w(n){if(n.nodeType===3){if(B.test(n.nodeValue)){var p=n.parentNode&&n.parentNode.nodeName;if(/^(SCRIPT|STYLE|TEXTAREA)$/.test(p))return;var v=t(n.nodeValue);if(v!==n.nodeValue)n.nodeValue=v}}else if(n.nodeType===1&&!/^(SCRIPT|STYLE|TEXTAREA)$/.test(n.nodeName)){if(n.nodeName==="INPUT"&&/^(submit|button|reset)$/.test(n.type)&&B.test(n.value)){var iv=t(n.value);if(iv!==n.value)n.value=iv}A.forEach(function(a){var v=n.getAttribute(a);if(v&&B.test(v)){var r=t(v);if(r!==v)n.setAttribute(a,r)}});for(var c=n.firstChild;c;c=c.nextSibling)w(c)}}
function run(r){if(busy)return;busy=true;try{w(r)}finally{busy=false}}
document.addEventListener("DOMContentLoaded",function(){run(document.body);new MutationObserver(function(ms){if(busy)return;ms.forEach(function(m){m.addedNodes.forEach(run)})}).observe(document.body,{childList:true,subtree:true})});})();</script>' . "\n"; // phpcs:ignore
} );
add_filter( 'language_attributes', function ( $o ) {
	return HITSCAM_LANG_SRC === hitscam_lang() ? $o : preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( hitscam_lang() ) . '"', $o );
} );

// ক্লায়েন্ট (JS) এর জন্য কনফিগ ও অভিধান
add_action( 'wp_head', function () {
	$l = hitscam_lang(); $list = array();
	foreach ( hitscam_langs() as $c => $v ) { $list[] = array( 'c' => $c, 'l' => $v[0], 's' => $v[1] ); }
	echo '<script>window.HC_LANG=' . wp_json_encode( array( 'cur' => $l, 'src' => HITSCAM_LANG_SRC, 'list' => $list, 'dict' => (object) hitscam_dict( $l ) ) ) . ';</script>' . "\n"; // phpcs:ignore
}, 1 );

// ── অ্যাডমিন: ভাষা ও অনুবাদ ──
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'ভাষা ও অনুবাদ', 'ভাষা ও অনুবাদ', 'manage_options', 'hitscam-lang', 'hitscam_lang_admin' );
}, 32 );

/** থিম ফাইল স্ক্যান করে বাংলা স্ট্রিং বের করা */
function hitscam_lang_scan() {
	$out = array(); $root = get_template_directory();
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	$add = function ( $s ) use ( &$out ) {
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) );
		if ( '' === $s || strlen( $s ) > 400 || ! preg_match( '/[\x{0980}-\x{09FF}]/u', $s ) || false !== strpos( $s, '<?' ) || false !== strpos( $s, '$' ) ) { return; }
		$out[ $s ] = 1;
	};
	foreach ( $it as $f ) {
		$p = $f->getPathname();
		if ( ! preg_match( '/\.(php|js)$/', $p ) || preg_match( '#/(vendor|languages|node_modules)/|\.min\.js$|bootstrap|swiper#', $p ) ) { continue; }
		$t = (string) file_get_contents( $p ); // phpcs:ignore
		if ( ! preg_match( '/[\x{0980}-\x{09FF}]/u', $t ) ) { continue; }
		if ( preg_match_all( "/'((?:[^'\\\\\\n]|\\\\.)*)'|\"((?:[^\"\\\\\\n]|\\\\.)*)\"/u", $t, $m ) ) {
			foreach ( array_merge( $m[1], $m[2] ) as $s ) {
				$s = str_replace( array( "\\'", '\\"' ), array( "'", '"' ), (string) $s );
				if ( false !== strpos( $s, '<' ) ) {
					if ( preg_match_all( '/>([^<>]+)</u', $s, $h ) ) { foreach ( $h[1] as $x ) { $add( $x ); } }
					if ( preg_match_all( '/(?:placeholder|title|aria-label|alt|value)="([^"]+)"/u', $s, $h ) ) { foreach ( $h[1] as $x ) { $add( $x ); } }
				} else { $add( $s ); }
			}
		}
		if ( preg_match_all( '/>([^<>\n]*[\x{0980}-\x{09FF}][^<>\n]*)</u', $t, $h ) ) { foreach ( $h[1] as $x ) { if ( false === strpos( $x, '?>' ) ) { $add( $x ); } } }
		if ( preg_match_all( '/(?:placeholder|title|aria-label|alt)="([^"<>]*[\x{0980}-\x{09FF}][^"<>]*)"/u', $t, $h ) ) { foreach ( $h[1] as $x ) { $add( $x ); } }
	}
	return array_keys( $out );
}

function hitscam_lang_admin() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$msg = '';
	if ( isset( $_POST['hc_lang_act'] ) && check_admin_referer( 'hc_lang' ) ) {
		$act = sanitize_key( $_POST['hc_lang_act'] );
		if ( 'settings' === $act ) {
			$lines = array();
			foreach ( explode( "\n", wp_unslash( $_POST['langs'] ?? '' ) ) as $l ) { // phpcs:ignore
				$r = array_map( 'sanitize_text_field', explode( '|', trim( $l ) ) );
				if ( sanitize_key( $r[0] ?? '' ) ) { $lines[] = implode( '|', array( sanitize_key( $r[0] ), $r[1] ?? '', $r[2] ?? '' ) ); }
			}
			update_option( 'hitscam_langs', implode( "\n", $lines ) );
			update_option( 'hitscam_lang_default', sanitize_key( $_POST['def'] ?? 'en' ) );
			$msg = 'ভাষা সেটিং সংরক্ষিত।';
		} elseif ( 'save' === $act ) {
			$lang = sanitize_key( $_POST['lang'] ?? '' ); $st = hitscam_tr_store();
			$ks = (array) ( $_POST['k'] ?? array() ); $ts = (array) ( $_POST['t'] ?? array() ); // phpcs:ignore
			foreach ( $ks as $i => $k ) {
				$k = wp_unslash( $k ); $v = trim( wp_unslash( $ts[ $i ] ?? '' ) ); // phpcs:ignore
				if ( '' === $v ) { unset( $st[ $k ][ $lang ] ); if ( isset( $st[ $k ] ) && ! $st[ $k ] ) { unset( $st[ $k ] ); } continue; }
				$st[ $k ][ $lang ] = wp_kses_post( $v );
			}
			update_option( 'hitscam_tr', $st, false );
			$msg = 'অনুবাদ সংরক্ষিত।';
		} elseif ( 'scan' === $act ) {
			$n = hitscam_lang_scan(); update_option( 'hitscam_tr_scan', $n, false ); $msg = count( $n ) . 'টি স্ট্রিং পাওয়া গেছে।';
		} elseif ( 'import' === $act ) {
			$j = json_decode( wp_unslash( $_POST['json'] ?? '' ), true ); // phpcs:ignore
			if ( is_array( $j ) ) {
				$st = hitscam_tr_store();
				foreach ( $j as $k => $by ) { if ( is_string( $k ) && is_array( $by ) ) { foreach ( $by as $lg => $v ) { if ( is_string( $v ) && '' !== trim( $v ) ) { $st[ $k ][ sanitize_key( $lg ) ] = wp_kses_post( $v ); } } } }
				update_option( 'hitscam_tr', $st, false ); $msg = 'ইমপোর্ট সম্পন্ন।';
			} else { $msg = 'JSON ঠিক নেই।'; }
		}
	}
	$langs = hitscam_langs(); $cur = sanitize_key( $_GET['lang'] ?? '' ); // phpcs:ignore
	$targets = array_diff_key( $langs, array( HITSCAM_LANG_SRC => 1 ) );
	if ( ! isset( $targets[ $cur ] ) ) { $cur = $targets ? array_key_first( $targets ) : ''; }
	echo '<div class="wrap"><h1>ভাষা ও অনুবাদ</h1>';
	if ( $msg ) { echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>'; }
	echo '<p class="description">থিমের সোর্স টেক্সট বাংলা। সাইট ডিফল্টে যে ভাষা নির্বাচিত থাকবে সেই ভাষায় দেখাবে; ভিজিটর হেডারের ভাষা-বাটন থেকে বদলাতে পারবেন। কোনো স্ট্রিংয়ের অনুবাদ না থাকলে বাংলাই দেখায়।</p>';
	// সেটিং
	echo '<h2>ভাষাসমূহ</h2><form method="post">'; wp_nonce_field( 'hc_lang' );
	echo '<input type="hidden" name="hc_lang_act" value="settings"><table class="form-table"><tr><th>ভাষার তালিকা</th><td><textarea name="langs" rows="5" cols="50" class="code">';
	foreach ( $langs as $c => $v ) { echo esc_textarea( $c . '|' . $v[0] . '|' . $v[1] ) . "\n"; }
	echo '</textarea><p class="description">প্রতি লাইনে <code>কোড|নাম|বাটনের-ছোট-লেখা</code>, যেমন <code>hi|हिन्दी|HI</code>, <code>ar|العربية|AR</code>। <code>bn</code> সোর্স ভাষা — রাখতে হবে।</p></td></tr>';
	echo '<tr><th>ডিফল্ট ভাষা</th><td><select name="def">'; foreach ( $langs as $c => $v ) { echo '<option value="' . esc_attr( $c ) . '"' . selected( hitscam_lang_default(), $c, false ) . '>' . esc_html( $v[0] ) . '</option>'; } echo '</select> <span class="description">নতুন ভিজিটরের জন্য (ডিফল্ট: English)</span></td></tr></table>';
	echo '<p><button class="button button-primary">সংরক্ষণ</button></p></form>';
	// ট্রান্সলেটর
	echo '<hr><h2>ট্রান্সলেটর</h2>';
	if ( ! $targets ) { echo '<p>অনুবাদের জন্য আরেকটা ভাষা যোগ করুন।</p></div>'; return; }
	$q = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); $only = ! empty( $_GET['miss'] ); $pg = max( 1, absint( $_GET['pg'] ?? 1 ) ); // phpcs:ignore
	$dict = hitscam_dict( $cur ); $st = hitscam_tr_store(); $keys = hitscam_tr_keys();
	$tot = count( $keys ); $done = 0; foreach ( $keys as $k ) { if ( isset( $dict[ $k ] ) ) { $done++; } }
	if ( $q ) { $keys = array_values( array_filter( $keys, fn( $k ) => false !== mb_stripos( $k, $q ) || false !== mb_stripos( $dict[ $k ] ?? '', $q ) ) ); }
	if ( $only ) { $keys = array_values( array_filter( $keys, fn( $k ) => ! isset( $dict[ $k ] ) ) ); }
	$per = 40; $pages = max( 1, (int) ceil( count( $keys ) / $per ) ); $pg = min( $pg, $pages ); $slice = array_slice( $keys, ( $pg - 1 ) * $per, $per );
	$base = admin_url( 'admin.php?page=hitscam-lang' );
	echo '<form method="get"><input type="hidden" name="page" value="hitscam-lang"><select name="lang">'; foreach ( $targets as $c => $v ) { echo '<option value="' . esc_attr( $c ) . '"' . selected( $cur, $c, false ) . '>' . esc_html( $v[0] ) . '</option>'; }
	echo '</select> <input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="খুঁজুন…"> <label><input type="checkbox" name="miss" value="1"' . checked( $only, true, false ) . '> শুধু অনুবাদ বাকি</label> <button class="button">দেখান</button> <strong style="margin-left:12px">' . (int) $done . ' / ' . (int) $tot . ' অনুবাদিত</strong></form>';
	echo '<form method="post" style="margin-top:10px">'; wp_nonce_field( 'hc_lang' );
	echo '<input type="hidden" name="hc_lang_act" value="save"><input type="hidden" name="lang" value="' . esc_attr( $cur ) . '">';
	echo '<table class="widefat striped"><thead><tr><th style="width:42%">বাংলা (সোর্স)</th><th>' . esc_html( $targets[ $cur ][0] ) . '</th></tr></thead><tbody>';
	foreach ( $slice as $k ) {
		$own = $st[ $k ][ $cur ] ?? ''; $bi = hitscam_tr_builtin( $cur )[ $k ] ?? '';
		echo '<tr><td>' . esc_html( $k ) . '<input type="hidden" name="k[]" value="' . esc_attr( $k ) . '"></td><td><textarea name="t[]" rows="' . ( strlen( $k ) > 80 ? 3 : 1 ) . '" style="width:100%" placeholder="' . esc_attr( $bi ) . '">' . esc_textarea( $own ) . '</textarea></td></tr>';
	}
	if ( ! $slice ) { echo '<tr><td colspan="2">কিছু পাওয়া যায়নি।</td></tr>'; }
	echo '</tbody></table><p><button class="button button-primary">এই পাতা সংরক্ষণ</button> <span class="description">ফাঁকা রাখলে বিল্ট-ইন অনুবাদ (ধূসর) ব্যবহার হয়।</span></p></form>';
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">';
		for ( $i = 1; $i <= $pages; $i++ ) { $u = add_query_arg( array( 'lang' => $cur, 'q' => $q, 'miss' => $only ? 1 : 0, 'pg' => $i ), $base ); echo $i === $pg ? '<strong> ' . (int) $i . ' </strong>' : '<a href="' . esc_url( $u ) . '"> ' . (int) $i . ' </a>'; }
		echo '</div></div>';
	}
	// স্ক্যান + ইমপোর্ট/এক্সপোর্ট
	echo '<hr><h2>টুলস</h2><form method="post" style="display:inline">'; wp_nonce_field( 'hc_lang' ); echo '<input type="hidden" name="hc_lang_act" value="scan"><button class="button">থিম স্ক্যান করে নতুন স্ট্রিং খুঁজুন</button></form>';
	echo '<h3>এক্সপোর্ট / ইমপোর্ট (JSON)</h3><form method="post">'; wp_nonce_field( 'hc_lang' ); echo '<input type="hidden" name="hc_lang_act" value="import">';
	echo '<textarea name="json" rows="8" style="width:100%" class="code" placeholder="{&quot;বাংলা&quot;:{&quot;hi&quot;:&quot;…&quot;}}">' . esc_textarea( wp_json_encode( $st, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ) . '</textarea><p><button class="button">ইমপোর্ট (মার্জ)</button> <span class="description">বক্সের লেখাই বর্তমান এক্সপোর্ট; অন্য জায়গায় সংরক্ষণ করুন বা অনুবাদকের কাছ থেকে পাওয়া JSON পেস্ট করুন।</span></p></form></div>';
}
