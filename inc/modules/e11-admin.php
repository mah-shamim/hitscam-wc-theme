<?php
/**
 * e11 — কমন অ্যাডমিন UI: "লিস্ট + নতুন/এডিট ফর্ম" (ট্রাস্ট ব্যাজ, হোম ফিচার স্ট্রিপ, কাস্টম স্ট্যাটাস, পেজ ও মেনু)।
 * ডেটা আগের মতোই "এক লাইন = এক রো, | দিয়ে ভাগ" অপশনে থাকে (পুরনো ডেটা/কোড-এক্সটেনশন অক্ষত)।
 *
 * cfg: slug, title, opt, default, noun, fields[key=>[label,type(text|textarea|select|multi|number|color|icon),opts,ph,default,help]], cols[], help, before, after, after_save
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

function hitscam_e11_parse( array $cfg ) {
	$keys = array_keys( $cfg['fields'] ); $n = count( $keys ); $rows = array();
	foreach ( hitscam_e0_lines( $cfg['opt'], $cfg['default'] ?? '' ) as $r ) {
		$r = array_pad( array_slice( $r, 0, $n ), $n, '' );
		$rows[] = array_combine( $keys, $r );
	}
	return $rows;
}
function hitscam_e11_save( array $cfg, array $rows ) {
	$lines = array();
	foreach ( $rows as $r ) {
		$p = array();
		foreach ( array_keys( $cfg['fields'] ) as $k ) { $p[] = str_replace( array( '|', "\r", "\n" ), array( '¦', ' ', ' ' ), (string) ( $r[ $k ] ?? '' ) ); }
		$lines[] = implode( '|', $p );
	}
	update_option( $cfg['opt'], implode( "\n", $lines ) );
}

function hitscam_e11_field_input( $name, $f, $val ) {
	$type = $f['type'] ?? 'text'; $ph = esc_attr( $f['ph'] ?? '' );
	switch ( $type ) {
		case 'textarea': return '<textarea name="' . $name . '" rows="3" class="large-text" placeholder="' . $ph . '">' . esc_textarea( $val ) . '</textarea>';
		case 'number':   return '<input type="number" name="' . $name . '" value="' . esc_attr( $val ) . '" class="small-text" placeholder="' . $ph . '">';
		case 'color':    return '<input type="color" name="' . $name . '" value="' . esc_attr( preg_match( '/^#[0-9a-f]{6}$/i', $val ) ? $val : '#64748b' ) . '">';
		case 'select':
			$h = '<select name="' . $name . '">';
			foreach ( (array) ( $f['opts'] ?? array() ) as $k => $l ) { $h .= '<option value="' . esc_attr( $k ) . '"' . selected( $val, (string) $k, false ) . '>' . esc_html( $l ) . '</option>'; }
			return $h . '</select>';
		case 'multi':
			$cur = array_filter( array_map( 'trim', explode( ',', $val ) ) ); $h = '<div class="hc11-multi">';
			foreach ( (array) ( $f['opts'] ?? array() ) as $k => $l ) { $h .= '<label><input type="checkbox" name="' . $name . '[]" value="' . esc_attr( $k ) . '"' . checked( in_array( (string) $k, $cur, true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
			return $h . '</div>';
		case 'icon':
			return hitscam_icon_picker( $name, $val );
		default:         return '<input type="text" name="' . $name . '" value="' . esc_attr( $val ) . '" class="regular-text" placeholder="' . $ph . '">';
	}
}

function hitscam_e11_cell( $f, $v ) {
	$t = $f['type'] ?? 'text';
	if ( 'icon' === $t ) { return '<i class="bi ' . esc_attr( $v ) . '" style="font-size:20px"></i> <code>' . esc_html( $v ) . '</code>'; }
	if ( 'color' === $t ) { return '<span style="display:inline-block;width:18px;height:18px;border-radius:4px;vertical-align:middle;background:' . esc_attr( $v ) . '"></span> <code>' . esc_html( $v ) . '</code>'; }
	if ( 'multi' === $t || 'select' === $t ) {
		$o = (array) ( $f['opts'] ?? array() ); $out = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $v ) ) ) as $k ) { $out[] = '<span class="hc11-tag">' . esc_html( $o[ $k ] ?? $k ) . '</span>'; }
		return $out ? implode( ' ', $out ) : '<span style="color:#999">—</span>';
	}
	return esc_html( mb_strimwidth( (string) $v, 0, 70, '…' ) );
}

/** লিস্ট + ফর্ম রেন্ডার (পোস্ট হ্যান্ডলিং সহ) */
function hitscam_e11_list_ui( array $cfg ) {
	$key = $cfg['slug']; $nonce = 'hc11_' . $key; $rows = hitscam_e11_parse( $cfg ); $msg = '';
	$pg = $cfg['page'] ?? $key; $ep = $cfg['eparam'] ?? 'edit'; $fid = 'hc11-form-' . sanitize_key( $key ); $qa = array_merge( array( 'page' => $pg ), (array) ( $cfg['args'] ?? array() ) );
	if ( isset( $_POST['hc11'] ) && $_POST['hc11'] === $key && check_admin_referer( $nonce ) ) { // phpcs:ignore
		$act = sanitize_key( $_POST['act'] ?? '' ); $i = (int) ( $_POST['idx'] ?? -1 );
		if ( 'save' === $act ) {
			$row = array();
			foreach ( $cfg['fields'] as $k => $f ) {
				$v = wp_unslash( $_POST['f'][ $k ] ?? '' ); // phpcs:ignore
				$v = is_array( $v ) ? implode( ',', array_map( 'sanitize_key', $v ) ) : ( 'textarea' === ( $f['type'] ?? '' ) ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ) );
				if ( 'color' !== ( $f['type'] ?? '' ) && 'slug' === ( $f['sanitize'] ?? '' ) ) { $v = sanitize_title( $v ); }
				$row[ $k ] = trim( $v );
			}
			$first = array_key_first( $cfg['fields'] );
			if ( '' === ( $row[ $cfg['required'] ?? $first ] ?? '' ) ) { $msg = '<div class="notice notice-error"><p>আবশ্যক ঘর ফাঁকা।</p></div>'; }
			else {
				if ( $i >= 0 && isset( $rows[ $i ] ) ) { $rows[ $i ] = $row; } else { $rows[] = $row; }
				hitscam_e11_save( $cfg, $rows ); $msg = '<div class="notice notice-success"><p>সেভ হয়েছে।</p></div>';
				if ( ! empty( $cfg['after_save'] ) ) { call_user_func( $cfg['after_save'], $rows ); }
				$_GET[ $ep ] = -1;
			}
		} elseif ( 'del' === $act && isset( $rows[ $i ] ) ) {
			array_splice( $rows, $i, 1 ); hitscam_e11_save( $cfg, $rows ); $msg = '<div class="notice notice-success"><p>মুছে ফেলা হয়েছে।</p></div>';
		} elseif ( ( 'up' === $act && $i > 0 ) || ( 'down' === $act && isset( $rows[ $i + 1 ] ) ) ) {
			$j = 'up' === $act ? $i - 1 : $i + 1; $t = $rows[ $i ]; $rows[ $i ] = $rows[ $j ]; $rows[ $j ] = $t; hitscam_e11_save( $cfg, $rows );
		} elseif ( 'reset' === $act ) {
			delete_option( $cfg['opt'] ); $rows = hitscam_e11_parse( $cfg ); $msg = '<div class="notice notice-success"><p>ডিফল্টে ফেরানো হয়েছে।</p></div>';
		}
	}
	$edit = isset( $_GET[ $ep ] ) ? (int) $_GET[ $ep ] : -1; // phpcs:ignore
	$cur  = $edit >= 0 && isset( $rows[ $edit ] ) ? $rows[ $edit ] : array();
	$pre  = array(); $pk = sanitize_key( $_GET[ 'preset_' . $key ] ?? '' ); // phpcs:ignore
	if ( ! $cur && $pk && isset( $cfg['presets'][ $pk ] ) ) { $pre = array_combine( array_keys( $cfg['fields'] ), array_pad( array_slice( explode( '|', $cfg['presets'][ $pk ][1] ), 0, count( $cfg['fields'] ) ), count( $cfg['fields'] ), '' ) ); }
	$noun = $cfg['noun'] ?? 'আইটেম';
	wp_enqueue_style( 'hitscam-icons', get_theme_file_uri( 'assets/vendor/icons/bootstrap-icons.min.css' ), array(), '1.11.3' );
	echo '<style>.hc11-multi label{display:inline-block;margin:0 14px 4px 0}.hc11-tag{display:inline-block;background:#eef2ff;border-radius:10px;padding:1px 8px;margin:1px;font-size:12px}.hc11-prev{font-size:22px;vertical-align:middle;margin-left:6px}.hc11-form td,.hc11-form th{vertical-align:top;padding:8px 10px}.hc11-act form{display:inline}.hc11-act button{cursor:pointer}</style>';
	echo wp_kses_post( $msg );
	/* লিস্ট */
	echo '<h2>' . esc_html( $noun ) . ' তালিকা (' . count( $rows ) . ')</h2>';
	echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:36px">#</th>';
	foreach ( $cfg['cols'] as $c ) { echo '<th>' . esc_html( $cfg['fields'][ $c ]['label'] ) . '</th>'; }
	echo '<th style="width:190px">অ্যাকশন</th></tr></thead><tbody>';
	if ( ! $rows ) { echo '<tr><td colspan="' . ( count( $cfg['cols'] ) + 2 ) . '" style="color:#777">কিছু নেই — নিচের ফর্ম থেকে যোগ করুন।</td></tr>'; }
	foreach ( $rows as $i => $r ) {
		echo '<tr><td>' . ( $i + 1 ) . '</td>';
		foreach ( $cfg['cols'] as $c ) { echo '<td>' . hitscam_e11_cell( $cfg['fields'][ $c ], $r[ $c ] ) . '</td>'; } // phpcs:ignore
		echo '<td class="hc11-act"><a class="button button-small" href="' . esc_url( add_query_arg( array_merge( $qa, array( $ep => $i ) ), admin_url( 'admin.php' ) ) ) . '#' . $fid . '">এডিট</a> ';
		foreach ( array( 'up' => '↑', 'down' => '↓', 'del' => '🗑' ) as $a => $l ) {
			echo '<form method="post">'; wp_nonce_field( $nonce ); echo '<input type="hidden" name="hc11" value="' . esc_attr( $key ) . '"><input type="hidden" name="act" value="' . esc_attr( $a ) . '"><input type="hidden" name="idx" value="' . (int) $i . '"><button class="button button-small"' . ( 'del' === $a ? ' onclick="return confirm(\'মুছবেন?\')"' : '' ) . '>' . esc_html( $l ) . '</button></form> ';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	/* ফর্ম */
	if ( ! empty( $cfg['presets'] ) ) { echo '<p style="margin-top:20px"><b>রেডিমেড:</b> '; foreach ( $cfg['presets'] as $pk2 => $pv ) { echo '<a class="button button-small" href="' . esc_url( add_query_arg( array_merge( $qa, array( 'preset_' . $key => $pk2 ) ), admin_url( 'admin.php' ) ) . '#' . $fid ) . '">+ ' . esc_html( $pv[0] ) . '</a> '; } echo '</p>'; }
	echo '<h2 id="' . esc_attr( $fid ) . '" style="margin-top:28px">' . ( $cur ? esc_html( $noun ) . ' এডিট (#' . ( $edit + 1 ) . ')' : 'নতুন ' . esc_html( $noun ) ) . '</h2>';
	echo '<form method="post" class="hc11-form" style="background:#fff;border:1px solid #c3c4c7;max-width:1100px;padding:6px 10px">'; wp_nonce_field( $nonce );
	echo '<input type="hidden" name="hc11" value="' . esc_attr( $key ) . '"><input type="hidden" name="act" value="save"><input type="hidden" name="idx" value="' . (int) ( $cur ? $edit : -1 ) . '"><table class="form-table" style="margin:0">';
	foreach ( $cfg['fields'] as $k => $f ) {
		$val = $cur ? $cur[ $k ] : ( $pre ? (string) $pre[ $k ] : (string) ( $f['default'] ?? '' ) );
		echo '<tr><th style="width:190px">' . esc_html( $f['label'] ) . ( ( $cfg['required'] ?? array_key_first( $cfg['fields'] ) ) === $k ? ' <span style="color:#b32d2e">*</span>' : '' ) . '</th><td>' . hitscam_e11_field_input( 'f[' . esc_attr( $k ) . ']', $f, $val ); // phpcs:ignore
		if ( ! empty( $f['help'] ) ) { echo '<p class="description">' . wp_kses_post( $f['help'] ) . '</p>'; }
		echo '</td></tr>';
	}
	echo '</table><p><button class="button button-primary">' . ( $cur ? 'আপডেট করুন' : 'যোগ করুন' ) . '</button> ';
	if ( $cur ) { echo '<a class="button" href="' . esc_url( add_query_arg( $qa, admin_url( 'admin.php' ) ) ) . '">বাতিল</a> '; }
	echo '</p></form>';
	echo '<form method="post" style="margin:8px 0 0">'; wp_nonce_field( $nonce ); echo '<input type="hidden" name="hc11" value="' . esc_attr( $key ) . '"><input type="hidden" name="act" value="reset"><button class="button-link" style="color:#b32d2e" onclick="return confirm(\'ডিফল্ট তালিকায় ফিরবেন? আপনার সব এন্ট্রি মুছে যাবে।\')">ডিফল্ট তালিকায় ফিরুন</button></form>';
	hitscam_icon_picker_assets();
}

/** সম্পূর্ণ পেজ হিসেবে রেজিস্টার */
function hitscam_e11_page( array $cfg, $cap = 'manage_woocommerce', $pos = 30 ) {
	add_submenu_page( 'hitscam-home', $cfg['title'], $cfg['title'], $cap, $cfg['slug'], function () use ( $cfg ) {
		echo '<div class="wrap"><h1>' . esc_html( $cfg['title'] ) . '</h1>';
		if ( ! empty( $cfg['help'] ) ) { echo '<p style="max-width:900px">' . wp_kses_post( $cfg['help'] ) . '</p>'; }
		if ( ! empty( $cfg['before'] ) ) { call_user_func( $cfg['before'] ); }
		hitscam_e11_list_ui( $cfg );
		if ( ! empty( $cfg['after'] ) ) { call_user_func( $cfg['after'] ); }
		echo '</div>';
	}, $pos );
}

/** সাইট-ব্যাপী পেজ-লিস্ট (ট্রাস্ট ব্যাজ ইত্যাদির "কোথায় দেখাবে") */
function hitscam_e11_page_opts() {
	return array( 'product' => 'প্রোডাক্ট', 'cart' => 'কার্ট', 'checkout' => 'চেকআউট', 'home' => 'হোম', 'shop' => 'শপ', 'thankyou' => 'অর্ডার-সম্পন্ন', 'all' => 'সব পেজ' );
}


/** জনপ্রিয় আইকন (বাংলা নামসহ) */
function hitscam_e11_icon_popular() {
	return array( 'bi-truck' => 'ডেলিভারি', 'bi-shield-check' => 'নিরাপদ', 'bi-cash-coin' => 'ক্যাশ/টাকা', 'bi-arrow-repeat' => 'রিটার্ন/বদল', 'bi-headset' => 'সাপোর্ট', 'bi-patch-check' => 'অরিজিনাল/ভেরিফায়েড', 'bi-lightning-charge' => 'দ্রুত', 'bi-credit-card' => 'পেমেন্ট', 'bi-geo-alt' => 'লোকেশন', 'bi-gift' => 'উপহার', 'bi-star' => 'স্টার', 'bi-heart' => 'পছন্দ', 'bi-box-seam' => 'প্যাকেজ', 'bi-clock-history' => 'সময়', 'bi-award' => 'পুরস্কার/ওয়ারেন্টি', 'bi-lock' => 'সিকিউরিটি', 'bi-percent' => 'ডিসকাউন্ট', 'bi-tools' => 'সার্ভিস', 'bi-camera-video' => 'ক্যামেরা', 'bi-wifi' => 'ওয়াইফাই', 'bi-check-circle' => 'টিক' );
}
/** সব Bootstrap Icon (CSS থেকে, ক্যাশসহ) */
function hitscam_e11_icon_all() {
	static $m = null; if ( null !== $m ) { return $m; }
	$c = get_transient( 'hc11_icons_v1' );
	if ( ! is_array( $c ) ) {
		$c = array(); $f = get_template_directory() . '/assets/vendor/icons/bootstrap-icons.min.css';
		if ( is_readable( $f ) && preg_match_all( '/\.(bi-[a-z0-9-]+)::before/', (string) file_get_contents( $f ), $mm ) ) { $n = array_unique( $mm[1] ); sort( $n ); foreach ( $n as $i ) { $c[ $i ] = $i; } }
	set_transient( 'hc11_icons_v1', $c, WEEK_IN_SECONDS );
	}
	return $m = $c;
}


/** সব জায়গায় একই আইকন পিকার (ছবিসহ গ্রিড + সার্চ)। $empty = true হলে "অটো" (ফাঁকা) বাছা যায় */
function hitscam_icon_picker( $name, $val, $empty = false ) {
	hitscam_icon_picker_hook();
	$lbl = '' !== $val ? $val : ( $empty ? 'অটো' : 'আইকন বাছুন' );
	return '<span class="hc11-ic"' . ( $empty ? ' data-empty="1"' : '' ) . '><input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" class="hc11-icon"><button type="button" class="button hc11-icb"><i class="bi ' . esc_attr( $val ) . '"></i> <span>' . esc_html( $lbl ) . '</span> &#9662;</button></span>';
}
function hitscam_icon_picker_hook() {
	static $d = false; if ( $d ) { return; } $d = true;
	add_action( 'admin_footer', 'hitscam_icon_picker_assets' );
}
function hitscam_icon_picker_assets() {
	static $done = false; if ( $done ) { return; } $done = true;
	echo '<link rel="stylesheet" href="' . esc_url( get_template_directory_uri() . '/assets/vendor/icons/bootstrap-icons.min.css' ) . '">';
	$pop = hitscam_e11_icon_popular(); if ( function_exists( 'hitscam_spec_icons' ) ) { $pop = $pop + hitscam_spec_icons(); } $all = array_keys( hitscam_e11_icon_all() );
	echo '<style>.hc11-icb{min-width:220px;text-align:left}.hc11-icb i{font-size:18px;vertical-align:middle;margin-right:4px}#hc11-pan{position:absolute;z-index:100000;background:#fff;border:1px solid #8c8f94;box-shadow:0 6px 20px rgba(0,0,0,.2);width:440px;max-width:94vw;padding:8px;border-radius:4px;display:none}#hc11-pan input{width:100%;margin-bottom:6px}#hc11-pan .g{max-height:300px;overflow:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(62px,1fr));gap:4px}#hc11-pan .g b{grid-column:1/-1;font-size:11px;color:#646970;margin-top:4px}#hc11-pan button{border:1px solid #dcdcde;background:#fafafa;border-radius:3px;padding:6px 2px;cursor:pointer;display:flex;flex-direction:column;align-items:center;gap:2px;font-size:9px;line-height:1.1;overflow:hidden;color:#3c434a}#hc11-pan button:hover{background:#eef2ff;border-color:#2271b1}#hc11-pan button i{font-size:22px}#hc11-pan button span{max-width:100%;word-break:break-all;height:20px;overflow:hidden}</style>';
	echo '<script>(function(){var P=' . wp_json_encode( $pop ) . ',A=' . wp_json_encode( $all ) . ',pan,cur,built=0;
function build(){pan=document.createElement("div");pan.id="hc11-pan";pan.innerHTML="<input type=search placeholder=\"খুঁজুন… (truck, cash, star)\"><div class=g></div>";document.body.appendChild(pan);var g=pan.querySelector(".g"),h="<button type=button class=hc11-none data-k=\"\" title=\"অটো / কোনোটাই নয়\"><i class=\"bi bi-slash-circle\"></i><span>অটো</span></button><b>জনপ্রিয়</b>";for(var k in P){h+=btn(k,P[k])}h+="<b>সব আইকন</b>";A.forEach(function(k){h+=btn(k,"")});g.innerHTML=h;
pan.querySelector("input").addEventListener("input",function(){var q=this.value.toLowerCase();g.querySelectorAll("button:not(.hc11-none)").forEach(function(b){b.style.display=!q||b.dataset.k.indexOf(q)>-1||b.title.toLowerCase().indexOf(q)>-1?"":"none"});g.querySelectorAll("b").forEach(function(b){b.style.display=q?"none":""})});
g.addEventListener("click",function(e){var b=e.target.closest("button");if(!b||!cur)return;set(cur,b.dataset.k);pan.style.display="none"})}
function btn(k,l){return "<button type=button data-k=\""+k+"\" title=\""+(l?l+" — ":"")+k+"\"><i class=\"bi "+k+"\"></i><span>"+k.replace("bi-","")+"</span></button>"}
function set(w,v){w.querySelector("input").value=v;w.querySelector("i").className="bi "+v;w.querySelector(".hc11-icb span").textContent=v||"অটো"}
document.addEventListener("click",function(e){var b=e.target.closest(".hc11-icb");if(b){e.preventDefault();if(!pan)build();cur=b.parentNode;var r=b.getBoundingClientRect();pan.querySelector(".hc11-none").style.display=cur.dataset.empty?"":"none";pan.style.left=Math.max(8,r.left+window.scrollX)+"px";pan.style.top=(r.bottom+window.scrollY+2)+"px";pan.style.display="block";var s=pan.querySelector("input");s.value="";s.dispatchEvent(new Event("input"));s.focus();return}if(pan&&!e.target.closest("#hc11-pan"))pan.style.display="none"});
document.addEventListener("keydown",function(e){if(e.key==="Escape"&&pan)pan.style.display="none"})})();</script>';
}
