<?php
/* f9 — কাস্টম লোগোর সাইজ ইনলাইন স্টাইলে আটকানো (CSS ক্যাশ/মিনিফাই সমস্যায়ও বড় হবে না) */
defined( 'ABSPATH' ) || exit;
add_filter( 'get_custom_logo_image_attributes', function ( $a ) {
	$a['style'] = 'height:54px;width:auto;max-width:200px;object-fit:contain;display:block';
	$a['class'] = trim( ( $a['class'] ?? '' ) . ' custom-logo' );
	return $a;
} );
