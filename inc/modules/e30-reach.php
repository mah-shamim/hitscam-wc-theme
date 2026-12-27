<?php
/**
 * e30 — "গ্রাহকের সাথে যোগাযোগ" গ্রুপের মানচিত্র: কোন কাজের সেটিং ঠিক কোন পেজে (প্রতিটি সেটিং একটিমাত্র জায়গায়) + লাইভ স্ট্যাটাস।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'কোন কাজ কোথায়', 'কোন কাজ কোথায়', 'manage_woocommerce', 'hitscam-reach', 'hitscam_reach_page', 23 );
}, 20 );

function hitscam_reach_rows() {
	$ch = function_exists( 'hitscam_channels' ) ? count( hitscam_channels() ) : 0;
	$gw = function_exists( 'hitscam_gateways' ) ? count( array_filter( hitscam_gateways( true ), fn( $g ) => empty( $g['_imo'] ) ) ) : 0;
	$im = function_exists( 'hitscam_imo_cfg' ) ? hitscam_imo_cfg() : array();
	$ct = get_option( 'hitscam_contacts', array() ); $cn = 0; foreach ( (array) ( $ct['items'] ?? array() ) as $i ) { if ( ! empty( $i['on'] ) ) { $cn++; } }
	return array(
		array( 'আমার শপের WhatsApp / Telegram / IMO নম্বর বা লিংক বদলাব; ভেরিফাই/রিকনফার্ম কোন চ্যানেলে হবে', 'hitscam-channels', $ch ? $ch . 'টি চ্যানেল চালু' : 'কোনো চ্যানেল নেই', (bool) $ch ),
		array( 'WhatsApp-এ OTP ও অর্ডার আপডেট নিজে থেকে (অটো) পাঠাতে চাই', 'hitscam-wa', function_exists( 'hitscam_wa_ready' ) && hitscam_wa_ready() ? 'API যুক্ত' : 'যুক্ত নেই (ম্যানুয়াল wa.me চলছে)', function_exists( 'hitscam_wa_ready' ) && hitscam_wa_ready() ),
		array( 'SMS পাঠাতে চাই (OTP, অর্ডার আপডেট) — প্রোভাইডারের কী/URL', 'hitscam-gateways', $gw ? $gw . 'টি SMS গেটওয়ে চালু' : 'SMS গেটওয়ে নেই', (bool) $gw ),
		array( 'IMO নম্বর বা IMO API বসাব', 'hitscam-gateways', ! empty( $im['on'] ) ? 'IMO API চালু' : ( ! empty( $im['num'] ) ? 'নম্বর আছে, API বন্ধ' : 'সেট করা নেই' ), ! empty( $im['num'] ) ),
		array( 'অর্ডার তালিকায় ফোনের পাশে কোন আইকন থাকবে (WhatsApp/কল/SMS…)', 'hitscam-contacts', $cn . 'টি বাটন চালু', (bool) $cn ),
		array( 'কাস্টমারকে আমাদের পেজ/চ্যানেল ফলো বা নিউজলেটারে সাবস্ক্রাইব করাব', 'hitscam-follow', 'সেটিং পেজে দেখুন', true ),
		array( 'YouTube সাবস্ক্রাইব যাচাই চালু/বন্ধ', 'hitscam-yt', '—', true ),
	);
}

function hitscam_reach_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
	echo '<div class="wrap"><h1>🧭 গ্রাহকের সাথে যোগাযোগ — কোন কাজ কোথায়</h1>';
	echo '<p class="description" style="max-width:820px">প্রতিটি সেটিং <b>একটিমাত্র</b> পেজে আছে। কোনটা বদলাতে হবে বুঝে নিন, তারপর "যান" চাপুন। শপের নম্বর শুধু ১ নম্বরে, API-র কী শুধু ২/৩ নম্বরে — একই জিনিস দুই জায়গায় বসাতে হবে না।</p>';
	echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>আমি কী করতে চাই</th><th>এখনকার অবস্থা</th><th></th></tr></thead><tbody>';
	foreach ( hitscam_reach_rows() as $r ) {
		echo '<tr><td>' . esc_html( $r[0] ) . '</td><td><span style="color:' . ( $r[3] ? '#1a7f37' : '#b32d2e' ) . '">' . ( $r[3] ? '●' : '○' ) . '</span> ' . esc_html( $r[2] ) . '</td><td><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . $r[1] ) ) . '">যান →</a></td></tr>';
	}
	echo '</tbody></table>';
	echo '<h2 style="margin-top:24px">পার্থক্য এক নজরে</h2><ul style="list-style:disc;margin-left:22px;max-width:820px"><li><b>মেসেজিং চ্যানেল</b> = গ্রাহক কোন নম্বর/লিংকে আমাদের মেসেজ করবে (ম্যানুয়াল)।</li><li><b>WhatsApp Cloud API / SMS-IMO গেটওয়ে</b> = সিস্টেম নিজে মেসেজ পাঠাবে (অটো)।</li><li><b>অর্ডার লিস্টের বাটন</b> = অ্যাডমিন হিসেবে আপনি গ্রাহককে কীভাবে ধরবেন।</li></ul></div>';
}
