<?php
/* f9 — ডিসক্রিপশনের [gallery] ছবি থাম্বনেইলের বদলে medium সাইজে (ঝাপসা না হতে) */
defined( 'ABSPATH' ) || exit;
add_filter( 'shortcode_atts_gallery', function ( $out ) {
	if ( function_exists( 'is_product' ) && is_product() && ( empty( $out['size'] ) || 'thumbnail' === $out['size'] ) ) { $out['size'] = 'medium'; }
	return $out;
} );
