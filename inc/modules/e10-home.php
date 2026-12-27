<?php
/**
 * e10 — হোম পেজের ফিচার স্ট্রিপ (সারাদেশে ডেলিভারি / অরিজিনাল পণ্য …) অ্যাডমিন থেকে এডিট।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

const HITSCAM_STRIP_DEFAULT = "# আইকন (Bootstrap Icons)|শিরোনাম|সাব-টেক্সট — প্রতি লাইনে একটি, যত খুশি; সব লাইন মুছলে/# দিলে স্ট্রিপ লুকাবে\nbi-truck|সারাদেশে ডেলিভারি|দ্রুত ও নিরাপদ\nbi-shield-check|অরিজিনাল পণ্য|ওয়ারেন্টিসহ\nbi-cash-coin|ক্যাশ অন ডেলিভারি|হাতে পেয়ে পেমেন্ট\nbi-arrow-repeat|৭ দিনে রিটার্ন|ঝামেলাহীন";

function hitscam_strip_cfg() {
	return array(
		'slug' => 'hitscam-strip', 'page' => 'hitscam-trust', 'args' => array( 'tab' => 'strip' ), 'title' => 'হোম ফিচার স্ট্রিপ', 'opt' => 'hitscam_strip', 'default' => HITSCAM_STRIP_DEFAULT, 'noun' => 'ফিচার',
		'help' => 'হোম পেজে স্লাইডারের নিচের ফিচার বক্স (সারাদেশে ডেলিভারি, অরিজিনাল পণ্য…)। যত খুশি যোগ করুন; সব মুছলে স্ট্রিপ লুকাবে। কোড থেকে: <code>add_filter(\'hitscam_home_strip\', …)</code>।',
		'required' => 'title', 'cols' => array( 'icon', 'title', 'sub' ),
		'fields' => array(
			'icon'  => array( 'label' => 'আইকন (Bootstrap Icons)', 'type' => 'icon', 'default' => 'bi-check-circle', 'help' => 'যেমন <code>bi-truck</code> — <a href="https://icons.getbootstrap.com/" target="_blank" rel="noopener">আইকন তালিকা</a>' ),
			'title' => array( 'label' => 'শিরোনাম', 'ph' => 'সারাদেশে ডেলিভারি' ),
			'sub'   => array( 'label' => 'সাব-টেক্সট', 'ph' => 'দ্রুত ও নিরাপদ' ),
		),
	);
}

/** এক পেজ, দুই ট্যাব: হোম ফিচার স্ট্রিপ + ট্রাস্ট ব্যাজ */
add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'ভরসা ও ফিচার বক্স', 'ভরসা ও ফিচার বক্স', 'manage_woocommerce', 'hitscam-trust', function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
		$tab = isset( $_GET['tab'] ) && 'strip' === $_GET['tab'] ? 'strip' : 'trust'; // phpcs:ignore
		$tabs = array( 'trust' => 'ট্রাস্ট ব্যাজ (পণ্য/কার্ট/চেকআউট)', 'strip' => 'হোম ফিচার স্ট্রিপ (স্লাইডারের নিচে)' );
		echo '<div class="wrap"><h1>ভরসা ও ফিচার বক্স</h1><h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $l ) { echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=hitscam-trust&tab=' . $k ) ) . '">' . esc_html( $l ) . '</a>'; }
		echo '</h2>';
		$cfg = 'strip' === $tab ? hitscam_strip_cfg() : hitscam_trust_cfg();
		if ( ! empty( $cfg['help'] ) ) { echo '<p style="max-width:900px">' . wp_kses_post( $cfg['help'] ) . '</p>'; }
		hitscam_e11_list_ui( $cfg );
		echo '</div>';
	}, 11 );
}, 20 );

function hitscam_home_strip() {
	$out = array();
	foreach ( hitscam_e0_lines( 'hitscam_strip', HITSCAM_STRIP_DEFAULT ) as $r ) {
		if ( count( $r ) >= 2 && '' !== $r[1] ) { $out[] = array( $r[0] ?: 'bi-check-circle', $r[1], $r[2] ?? '' ); }
	}
	return apply_filters( 'hitscam_home_strip', $out );
}

// পুরনো লিংক/বুকমার্ক: hitscam-strip → নতুন ট্যাব
add_action( 'admin_init', function () {
	if ( isset( $_GET['page'] ) && 'hitscam-strip' === $_GET['page'] && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore
		wp_safe_redirect( admin_url( 'admin.php?page=hitscam-trust&tab=strip' ) ); exit;
	}
} );
