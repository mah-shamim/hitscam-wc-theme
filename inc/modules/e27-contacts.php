<?php
/**
 * e27 — যোগাযোগ বাটন (WhatsApp / Telegram / Viber / IMO …) — আইকনসহ, অ্যাডমিন থেকে ম্যানেজ (v3.17.0)
 * অর্ডার লিস্টের মোবাইল কলাম ও প্রিভিউ মডালে ব্যবহার হয়। অ্যাডমিন: HitsCam → যোগাযোগ বাটন।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** URL প্যাটার্নে: {num}=8801XXXXXXXXX, {plus}=+8801XXXXXXXXX, {local}=01XXXXXXXXX। "copy>URL" = নাম্বার কপি করে URL খোলে */
function hitscam_contacts_defaults() {
	return array(
		array( 'k' => 'whatsapp', 'label' => 'WhatsApp', 'color' => '#25d366', 'url' => 'https://wa.me/{num}', 'icon' => '', 'on' => 1 ),
		array( 'k' => 'telegram', 'label' => 'Telegram', 'color' => '#229ed9', 'url' => 'https://t.me/{plus}', 'icon' => '', 'on' => 1 ),
		array( 'k' => 'viber', 'label' => 'Viber', 'color' => '#7360f2', 'url' => 'viber://chat?number=%2B{num}', 'icon' => '', 'on' => 1 ),
		array( 'k' => 'imo', 'label' => 'IMO', 'color' => '#1a8cff', 'url' => 'copy>https://imo.im/', 'icon' => '', 'on' => 1 ),
		array( 'k' => 'call', 'label' => 'কল', 'color' => '#475569', 'url' => 'tel:{plus}', 'icon' => '', 'on' => 0 ),
		array( 'k' => 'sms', 'label' => 'SMS', 'color' => '#0f766e', 'url' => 'sms:{plus}', 'icon' => '', 'on' => 0 ),
	);
}
function hitscam_contacts_cfg() {
	$o = get_option( 'hitscam_contacts', null );
	$mode = 'icon';
	if ( is_array( $o ) && isset( $o['items'] ) ) { $mode = in_array( $o['mode'] ?? '', array( 'icon', 'text', 'both' ), true ) ? $o['mode'] : 'icon'; $items = (array) $o['items']; }
	else { $items = hitscam_contacts_defaults(); }
	return array( 'mode' => $mode, 'items' => $items );
}
/** সরল ব্র্যান্ড-গ্লিফ (সাদা, ২৪×২৪)। কাস্টম আইকন URL দিলে সেটাই ব্যবহার হয়। */
function hitscam_contact_svg( $key ) {
	$p = array(
		'whatsapp' => '<path d="M12 3.2a8.8 8.8 0 0 0-7.6 13.2L3 21l4.7-1.3A8.8 8.8 0 1 0 12 3.2z" fill="none" stroke="#fff" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 7.8c-.4.2-1 .9-.9 2 .3 2.700 3.200 5.600 6 6 .9.1 1.700-.5 1.900-1.100l-1.900-1.100-.9.800c-1.200-.5-2.200-1.500-2.700-2.700l.8-.9L10 7.800z" fill="#fff"/>',
		'telegram' => '<path d="M20.500 4.300 3.400 10.900c-.9.400-.9 1 0 1.300l4.300 1.400 1.700 5.200c.2.600.4.700.9.300l2.400-2 4.400 3.300c.8.400 1.400.2 1.600-.8l2.900-13.600c.3-1.200-.5-1.700-1.100-1.700zM8.900 13.300l9-5.600c.4-.3.800-.1.500.2l-7.400 6.700-.3 3.200z" fill="#fff"/>',
		'viber'    => '<path d="M12 3.500c-4 0-7 2.600-7 6.600 0 2.300 1 4 2.600 5.100V19l2.800-2.300c.5.100 1 .1 1.600.1 4 0 7-2.600 7-6.700S16 3.500 12 3.500z" fill="none" stroke="#fff" stroke-width="1.700" stroke-linejoin="round"/><path d="M9.300 8.300c-.3.200-.5.700-.4 1.200.4 1.600 1.700 2.900 3.300 3.300.5.100 1-.1 1.200-.4l-1-1-.6.400a3.400 3.400 0 0 1-1.500-1.500l.4-.6z" fill="#fff"/>',
		'imo'      => '<text x="12" y="15.500" text-anchor="middle" font-family="Arial,sans-serif" font-weight="700" font-size="9.500" fill="#fff">imo</text>',
		'call'     => '<path d="M6.600 4.500 9 4l1.400 3.600-1.700 1.200c.8 1.800 2.200 3.200 4 4l1.200-1.700L17.500 12l-.5 2.400c-.1.600-.6 1-1.200 1C10 15.400 4.600 10 4.500 5.700c0-.6.400-1.100 1-1.200z" fill="#fff"/>',
		'sms'      => '<path d="M4 5.500h16v10H9.500L5.500 19v-3.500H4z" fill="none" stroke="#fff" stroke-width="1.700" stroke-linejoin="round"/><path d="M8 9h8M8 12h5" stroke="#fff" stroke-width="1.500" stroke-linecap="round"/>',
	);
	$g = $p[ $key ] ?? '<path d="M5 5.500h14v10H10l-4 3.500v-3.500H5z" fill="none" stroke="#fff" stroke-width="1.700" stroke-linejoin="round"/>';
	return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">' . $g . '</svg>';
}
/** সক্রিয় চ্যানেল, ক্রমানুসারে: [k,label,color,url,icon(html)] */
function hitscam_contacts_active() {
	$c = hitscam_contacts_cfg(); $out = array();
	foreach ( $c['items'] as $it ) {
		if ( empty( $it['on'] ) || empty( $it['url'] ) ) { continue; }
		$k = sanitize_key( $it['k'] ?? '' ); $ic = trim( (string) ( $it['icon'] ?? '' ) );
		$icon = $ic && preg_match( '#^https?://#i', $ic ) ? '<img src="' . esc_url( $ic ) . '" alt="" width="16" height="16" style="display:block">' : hitscam_contact_svg( $k );
		$out[] = array( 'k' => $k, 'label' => (string) ( $it['label'] ?? $k ), 'color' => preg_match( '/^#[0-9a-f]{3,6}$/i', $it['color'] ?? '' ) ? $it['color'] : '#555', 'url' => (string) $it['url'], 'icon' => $icon );
	}
	return $out;
}
function hitscam_contact_num( $phone ) {
	$n = preg_replace( '/\D/', '', (string) $phone );
	if ( 0 === strpos( $n, '880' ) ) { return $n; }
	if ( 0 === strpos( $n, '0' ) ) { return '88' . $n; }
	return 10 === strlen( $n ) ? '880' . $n : $n;
}
function hitscam_contact_url( $pat, $num ) {
	return str_replace( array( '{num}', '{plus}', '{local}' ), array( $num, '+' . $num, '0' . substr( $num, 3 ) ), $pat );
}
/** ফোন → আইকন-বাটন HTML (PHP-সাইড; অর্ডার লিস্ট কলাম) */
function hitscam_contact_icons( $phone ) {
	$num = hitscam_contact_num( $phone ); if ( strlen( $num ) < 10 ) { return ''; }
	$mode = hitscam_contacts_cfg()['mode']; $h = '';
	foreach ( hitscam_contacts_active() as $x ) {
		$u = $x['url']; $copy = 0 === strpos( $u, 'copy>' ); if ( $copy ) { $u = substr( $u, 5 ); }
		$inner = ( 'text' === $mode ? '' : $x['icon'] ) . ( 'icon' === $mode ? '' : '<span>' . esc_html( $x['label'] ) . '</span>' );
		$h .= '<a class="hc-ci" href="' . esc_url( hitscam_contact_url( $u, $num ), array( 'http', 'https', 'tel', 'sms', 'viber', 'tg', 'mailto' ) ) . '"' . ( $copy ? ' data-copy="+' . esc_attr( $num ) . '"' : '' ) . ' target="_blank" rel="noopener" style="background:' . esc_attr( $x['color'] ) . '" title="' . esc_attr( $x['label'] . ' +' . $num ) . '">' . $inner . '</a>';
	}
	return $h ? '<span class="hc-cis">' . $h . '</span>' : '';
}
/** JS-এর জন্য (প্রিভিউ মডাল) */
function hitscam_contacts_js() {
	$m = hitscam_contacts_cfg()['mode']; $o = array( 'mode' => $m, 'items' => array() );
	foreach ( hitscam_contacts_active() as $x ) { $o['items'][] = array( 'k' => $x['k'], 'l' => $x['label'], 'c' => $x['color'], 'u' => $x['url'], 'i' => $x['icon'] ); }
	return $o;
}
add_filter( 'hitscam_ol_cfg_js', function ( $cfg ) { $cfg['ct'] = hitscam_contacts_js(); return $cfg; } );

// CSS + কপি-ক্লিক (অর্ডার লিস্ট পেজে)
add_action( 'admin_head', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() ) { return; }
	echo '<style>.hc-cis{display:inline-flex;gap:4px;flex-wrap:wrap;vertical-align:middle;margin-left:4px}.hc-ci{display:inline-flex;align-items:center;gap:4px;min-width:24px;height:24px;padding:0 4px;justify-content:center;border-radius:50%;color:#fff!important;text-decoration:none!important;font-size:11px;line-height:1;border:0;cursor:pointer}.hc-ci span{padding:0 3px}.hc-ci svg{display:block}</style>'; // phpcs:ignore
} );
add_action( 'admin_footer', function () {
	if ( ! function_exists( 'hitscam_ol_is_list' ) || ! hitscam_ol_is_list() ) { return; }
	echo '<script>document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a.hc-ci[data-copy]");if(!a)return;try{navigator.clipboard.writeText(a.getAttribute("data-copy"))}catch(x){}a.title="নাম্বার কপি হয়েছে — অ্যাপে সার্চ করুন"},true)</script>'; // phpcs:ignore
}, 97 );

/* ---------------- অ্যাডমিন পেজ ---------------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'যোগাযোগ বাটন', 'যোগাযোগ বাটন', 'manage_woocommerce', 'hitscam-contacts', function () {
		if ( isset( $_POST['hc_ct_save'] ) && check_admin_referer( 'hc_ct' ) ) {
			$in = wp_unslash( $_POST ); $rows = array();
			foreach ( (array) ( $in['ct'] ?? array() ) as $r ) {
				$lab = sanitize_text_field( $r['label'] ?? '' ); $url = trim( (string) ( $r['url'] ?? '' ) ); if ( '' === $lab || '' === $url ) { continue; }
				$k = sanitize_key( $r['k'] ?? '' ) ?: sanitize_key( $lab ) ?: 'ch' . wp_rand( 100, 999 );
				$rows[] = array( 'k' => $k, 'label' => $lab, 'color' => preg_match( '/^#[0-9a-f]{3,6}$/i', $r['color'] ?? '' ) ? $r['color'] : '#555555', 'url' => sanitize_text_field( $url ), 'icon' => esc_url_raw( trim( (string) ( $r['icon'] ?? '' ) ) ), 'on' => empty( $r['on'] ) ? 0 : 1, 'o' => (int) ( $r['o'] ?? 0 ) );
			}
			usort( $rows, function ( $a, $b ) { return $a['o'] <=> $b['o']; } );
			update_option( 'hitscam_contacts', array( 'mode' => in_array( $in['mode'] ?? '', array( 'icon', 'text', 'both' ), true ) ? $in['mode'] : 'icon', 'items' => $rows ) );
			echo '<div class="notice notice-success"><p>সংরক্ষিত।</p></div>';
		}
		if ( isset( $_POST['hc_ct_reset'] ) && check_admin_referer( 'hc_ct' ) ) { delete_option( 'hitscam_contacts' ); echo '<div class="notice notice-success"><p>ডিফল্টে ফেরানো হয়েছে।</p></div>'; }
		$c = hitscam_contacts_cfg(); $items = $c['items']; $items[] = array( 'k' => '', 'label' => '', 'color' => '#555555', 'url' => '', 'icon' => '', 'on' => 1 );
		echo '<div class="wrap"><h1>যোগাযোগ বাটন</h1><p class="description">অর্ডার লিস্টের "মোবাইল" কলাম ও অর্ডার প্রিভিউ-তে ফোন নম্বরের পাশে এই বাটনগুলো দেখায়। চালু/বন্ধ, ক্রম, রং, লিংক ও আইকন এখান থেকে বদলান; নিচের ফাঁকা সারিতে নতুন চ্যানেল (যেমন Messenger, Signal) যোগ করুন।</p><form method="post">'; wp_nonce_field( 'hc_ct' );
		echo '<p>দেখানোর ধরন: <select name="mode">'; foreach ( array( 'icon' => 'শুধু আইকন', 'text' => 'শুধু লেখা', 'both' => 'আইকন + লেখা' ) as $k => $l ) { echo '<option value="' . $k . '"' . selected( $c['mode'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select></p>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>চালু</th><th>ক্রম</th><th>নাম</th><th>রং</th><th>লিংক প্যাটার্ন</th><th>কাস্টম আইকন URL (ঐচ্ছিক)</th><th>প্রিভিউ</th></tr></thead><tbody>';
		foreach ( $items as $i => $r ) {
			$ic = trim( (string) ( $r['icon'] ?? '' ) ); $svg = $ic && preg_match( '#^https?://#i', $ic ) ? '<img src="' . esc_url( $ic ) . '" width="16" height="16" alt="">' : hitscam_contact_svg( $r['k'] ?? '' );
			echo '<tr><td><input type="checkbox" name="ct[' . $i . '][on]" value="1"' . checked( ! empty( $r['on'] ), true, false ) . '><input type="hidden" name="ct[' . $i . '][k]" value="' . esc_attr( $r['k'] ?? '' ) . '"></td><td><input type="number" name="ct[' . $i . '][o]" value="' . ( $i + 1 ) * 10 . '" style="width:60px"></td><td><input name="ct[' . $i . '][label]" value="' . esc_attr( $r['label'] ?? '' ) . '" style="width:110px"></td><td><input type="color" name="ct[' . $i . '][color]" value="' . esc_attr( $r['color'] ?? '#555555' ) . '"></td><td><input name="ct[' . $i . '][url]" value="' . esc_attr( $r['url'] ?? '' ) . '" class="regular-text" style="width:280px"></td><td><input name="ct[' . $i . '][icon]" value="' . esc_attr( $r['icon'] ?? '' ) . '" placeholder="https://…/icon.png" style="width:200px"></td><td><span style="display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:' . esc_attr( $r['color'] ?? '#555' ) . '">' . $svg . '</span></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table><p class="description">লিংকে <code>{num}</code> = 8801XXXXXXXXX, <code>{plus}</code> = +8801XXXXXXXXX, <code>{local}</code> = 01XXXXXXXXX। <code>copy&gt;https://imo.im/</code> লিখলে ক্লিকে নাম্বার কপি হয়ে ঐ সাইট খোলে (IMO-র সরাসরি চ্যাট-লিংক নেই)। নাম বা লিংক মুছে দিলে সারিটি বাদ যায়।</p>';
		echo '<p><button class="button button-primary" name="hc_ct_save" value="1">সংরক্ষণ</button> <button class="button" name="hc_ct_reset" value="1" onclick="return confirm(\'ডিফল্টে ফেরাবেন?\')">ডিফল্টে ফেরান</button></p></form></div>';
	}, 36 );
}, 36 );
