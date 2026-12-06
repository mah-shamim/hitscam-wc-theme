<?php
/**
 * e10 — হোম পেজের ফিচার স্ট্রিপ (সারাদেশে ডেলিভারি / অরিজিনাল পণ্য …) অ্যাডমিন থেকে এডিট।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

const HITSCAM_STRIP_DEFAULT = "# আইকন (Bootstrap Icons)|শিরোনাম|সাব-টেক্সট — প্রতি লাইনে একটি, যত খুশি; সব লাইন মুছলে/# দিলে স্ট্রিপ লুকাবে\nbi-truck|সারাদেশে ডেলিভারি|দ্রুত ও নিরাপদ\nbi-shield-check|অরিজিনাল পণ্য|ওয়ারেন্টিসহ\nbi-cash-coin|ক্যাশ অন ডেলিভারি|হাতে পেয়ে পেমেন্ট\nbi-arrow-repeat|৭ দিনে রিটার্ন|ঝামেলাহীন";

add_action( 'admin_menu', function () {
	hitscam_e11_page( array(
		'slug' => 'hitscam-strip', 'title' => 'হোম ফিচার স্ট্রিপ', 'opt' => 'hitscam_strip', 'default' => HITSCAM_STRIP_DEFAULT, 'noun' => 'ফিচার',
		'help' => 'হোম পেজে স্লাইডারের নিচের ফিচার বক্স (সারাদেশে ডেলিভারি, অরিজিনাল পণ্য…)। যত খুশি যোগ করুন; সব মুছলে স্ট্রিপ লুকাবে। কোড থেকে: <code>add_filter(\'hitscam_home_strip\', …)</code>।',
		'required' => 'title', 'cols' => array( 'icon', 'title', 'sub' ),
		'fields' => array(
			'icon'  => array( 'label' => 'আইকন (Bootstrap Icons)', 'type' => 'icon', 'default' => 'bi-check-circle', 'help' => 'যেমন <code>bi-truck</code> — <a href="https://icons.getbootstrap.com/" target="_blank" rel="noopener">আইকন তালিকা</a>' ),
			'title' => array( 'label' => 'শিরোনাম', 'ph' => 'সারাদেশে ডেলিভারি' ),
			'sub'   => array( 'label' => 'সাব-টেক্সট', 'ph' => 'দ্রুত ও নিরাপদ' ),
		),
	), 'manage_woocommerce', 12 );
}, 20 );

function hitscam_home_strip() {
	$out = array();
	foreach ( hitscam_e0_lines( 'hitscam_strip', HITSCAM_STRIP_DEFAULT ) as $r ) {
		if ( count( $r ) >= 2 && '' !== $r[1] ) { $out[] = array( $r[0] ?: 'bi-check-circle', $r[1], $r[2] ?? '' ); }
	}
	return apply_filters( 'hitscam_home_strip', $out );
}
