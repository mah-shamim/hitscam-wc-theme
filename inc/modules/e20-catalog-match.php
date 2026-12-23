<?php
/**
 * e20 — VERTO ক্যাটালগ ম্যাচার (v3.10.0): পণ্যের নাম বা SKU-তে ক্যাটালগ মডেল (Q9, SC40-DL, VTS30A …) মিললে
 * ক্যাটেগরি + অ্যাট্রিবিউট একসাথে বসায়। ডেটা: inc/data/verto-catalog.csv (WooCommerce ইমপোর্টার-সামঞ্জস্যপূর্ণ)।
 * প্রথমে প্রিভিউ, তারপর প্রয়োগ। একই পণ্যে একাধিক মডেল মিললে সবচেয়ে লম্বা মডেল নামটি ধরা হয়।
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** CSV → array( array( sku, name, cats, attrs[label=>[values]], notes ) ) */
function hitscam_vm_rows() {
	$f = get_template_directory() . '/inc/data/verto-catalog.csv';
	if ( ! is_readable( $f ) ) { return array(); }
	$h = fopen( $f, 'r' ); if ( ! $h ) { return array(); } // phpcs:ignore
	$hdr = fgetcsv( $h ); if ( ! $hdr ) { return array(); }
	$hdr[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $hdr[0] );
	$out = array();
	while ( ( $r = fgetcsv( $h ) ) !== false ) {
		$row = array_combine( $hdr, array_pad( $r, count( $hdr ), '' ) );
		$at  = array();
		for ( $i = 1; $i <= 40; $i++ ) {
			$n = trim( (string) ( $row[ "Attribute $i name" ] ?? '' ) ); $v = trim( (string) ( $row[ "Attribute $i value(s)" ] ?? '' ) );
			if ( '' === $n && '' === $v && ! array_key_exists( "Attribute $i name", $row ) ) { break; }
			if ( '' !== $n && '' !== $v ) { $at[ $n ] = array_values( array_filter( array_map( fn( $x ) => trim( str_replace( '\\,', ',', $x ) ), preg_split( '/(?<!\\\\),/', $v ) ) ) ); }
		}
		$out[] = array( 'sku' => trim( (string) $row['SKU'] ), 'name' => (string) $row['Name'], 'cats' => array_filter( array_map( 'trim', explode( ',', (string) $row['Categories'] ) ) ), 'attrs' => $at, 'notes' => (string) ( $row['Notes (not imported)'] ?? '' ) );
	}
	fclose( $h ); // phpcs:ignore
	return $out;
}

/** পণ্য → সবচেয়ে লম্বা মিলে যাওয়া মডেল row (নাম বা SKU-তে) */
function hitscam_vm_match( WC_Product $p, array $rows ) {
	$hay = $p->get_name() . ' | ' . $p->get_sku(); $best = null;
	foreach ( $rows as $r ) {
		$re = '/(?<![A-Za-z0-9])' . preg_quote( $r['sku'], '/' ) . '(?![A-Za-z0-9]|-[A-Za-z0-9])/i';
		if ( preg_match( $re, $hay ) && ( ! $best || strlen( $r['sku'] ) > strlen( $best['sku'] ) ) ) { $best = $r; }
	}
	return $best;
}

function hitscam_vm_cat_id( $path ) {
	$parent = 0; $id = 0;
	foreach ( array_map( 'trim', explode( '>', $path ) ) as $name ) {
		$found = get_terms( array( 'taxonomy' => 'product_cat', 'name' => $name, 'parent' => $parent, 'hide_empty' => false, 'number' => 1 ) );
		if ( $found && ! is_wp_error( $found ) ) { $id = (int) $found[0]->term_id; }
		else { $r = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) ); if ( is_wp_error( $r ) ) { return 0; } $id = (int) $r['term_id']; }
		$parent = $id;
	}
	return $id;
}
function hitscam_vm_attr_tax( $label ) {
	foreach ( wc_get_attribute_taxonomies() as $t ) { if ( 0 === strcasecmp( $t->attribute_label, $label ) ) { return array( wc_attribute_taxonomy_name( $t->attribute_name ), (int) $t->attribute_id ); } }
	return array( '', 0 );
}

/** একটি পণ্যে প্রয়োগ; ফেরত: array( ক্যাটেগরি-সংখ্যা, অ্যাট্রিবিউট-সংখ্যা ) */
function hitscam_vm_apply( WC_Product $p, array $r ) {
	$cids = array_values( array_filter( array_map( 'hitscam_vm_cat_id', $r['cats'] ) ) );
	// পরের স্তরের (সাব) ক্যাটেগরির পাশাপাশি প্যারেন্টও যাক
	foreach ( $cids as $c ) { foreach ( get_ancestors( $c, 'product_cat' ) as $a ) { $cids[] = (int) $a; } }
	$cur = array_diff( (array) $p->get_category_ids(), array( (int) get_option( 'default_product_cat' ) ) );
	$p->set_category_ids( array_values( array_unique( array_merge( $cur, $cids ) ) ) );
	$attrs = $p->get_attributes(); $pos = count( $attrs ); $na = 0;
	foreach ( $r['attrs'] as $label => $vals ) {
		list( $tax, $aid ) = hitscam_vm_attr_tax( $label ); if ( ! $tax ) { continue; }
		if ( ! taxonomy_exists( $tax ) ) { register_taxonomy( $tax, array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false ) ); }
		$ids = array();
		foreach ( $vals as $v ) {
			$t = term_exists( $v, $tax ); if ( ! $t ) { $t = wp_insert_term( $v, $tax ); }
			if ( ! is_wp_error( $t ) ) { $ids[] = (int) ( is_array( $t ) ? $t['term_id'] : $t ); }
		}
		if ( ! $ids ) { continue; }
		$a = $attrs[ $tax ] ?? new WC_Product_Attribute();
		$ids = array_values( array_unique( array_merge( $a->get_options(), $ids ) ) );
		$a->set_id( $aid ); $a->set_name( $tax ); $a->set_options( $ids ); $a->set_visible( true );
		if ( ! isset( $attrs[ $tax ] ) ) { $a->set_position( $pos++ ); $a->set_variation( false ); }
		$attrs[ $tax ] = $a; $na++;
	}
	$p->set_attributes( $attrs ); $p->save();
	return array( count( $cids ), $na );
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'hitscam-home', 'ক্যাটালগ ম্যাচার', 'ক্যাটালগ ম্যাচার', 'manage_woocommerce', 'hitscam-vmatch', 'hitscam_vm_page' );
}, 33 );

function hitscam_vm_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'wc_get_products' ) ) { return; }
	$rows = hitscam_vm_rows();
	echo '<div class="wrap"><h1>VERTO ক্যাটালগ ম্যাচার</h1>';
	if ( ! $rows ) { echo '<p>ক্যাটালগ ডেটা পাওয়া যায়নি।</p></div>'; return; }
	$by = array(); foreach ( $rows as $r ) { $by[ $r['sku'] ] = $r; }
	if ( isset( $_POST['hc_vm_apply'] ) && check_admin_referer( 'hc_vm' ) ) {
		$ok = 0; $ca = 0; $aa = 0;
		foreach ( array_map( 'absint', (array) ( $_POST['pid'] ?? array() ) ) as $pid ) {
			$p = wc_get_product( $pid ); $m = sanitize_text_field( wp_unslash( $_POST['model'][ $pid ] ?? '' ) );
			if ( $p && isset( $by[ $m ] ) ) { list( $c, $a ) = hitscam_vm_apply( $p, $by[ $m ] ); $ok++; $ca += $c; $aa += $a; }
		}
		echo '<div class="notice notice-success"><p>' . (int) $ok . 'টি পণ্যে বসেছে (' . (int) $ca . 'টি ক্যাটেগরি, ' . (int) $aa . 'টি অ্যাট্রিবিউট)।</p></div>';
	}
	$prods = wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'draft', 'private' ), 'return' => 'objects' ) );
	$hit = array();
	foreach ( $prods as $p ) { $m = hitscam_vm_match( $p, $rows ); if ( $m ) { $hit[] = array( $p, $m ); } }
	echo '<p style="max-width:860px">পণ্যের <b>নাম বা SKU</b>-তে ক্যাটালগের মডেল (যেমন <code>Q9</code>, <code>SC40-DL</code>) থাকলে সেই পণ্যে ক্যাটেগরি ও অ্যাট্রিবিউট বসবে। আগের ক্যাটেগরি/অ্যাট্রিবিউট থাকলে মুছবে না, যোগ হবে। ক্যাটালগে মোট ' . count( $rows ) . 'টি মডেল; ' . count( $prods ) . 'টি পণ্যের মধ্যে ' . count( $hit ) . 'টি মিলেছে।</p>';
	if ( ! $hit ) { echo '<p><i>কোনো পণ্য মেলেনি। পণ্যের নাম/SKU-তে মডেল কোড লিখুন, অথবা নিচের CSV ইমপোর্ট করুন।</i></p>'; }
	else {
		echo '<form method="post">'; wp_nonce_field( 'hc_vm' );
		echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th style="width:30px"></th><th>পণ্য</th><th>SKU</th><th>মডেল</th><th>ক্যাটেগরি</th><th>নোট</th></tr></thead><tbody>';
		foreach ( $hit as list( $p, $m ) ) {
			echo '<tr><td><input type="checkbox" name="pid[]" value="' . (int) $p->get_id() . '" checked><input type="hidden" name="model[' . (int) $p->get_id() . ']" value="' . esc_attr( $m['sku'] ) . '"></td><td><a href="' . esc_url( get_edit_post_link( $p->get_id() ) ) . '">' . esc_html( $p->get_name() ) . '</a></td><td>' . esc_html( $p->get_sku() ) . '</td><td><b>' . esc_html( $m['sku'] ) . '</b></td><td>' . esc_html( implode( ', ', $m['cats'] ) ) . '</td><td><small>' . esc_html( $m['notes'] ) . '</small></td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary" name="hc_vm_apply" value="1">নির্বাচিতগুলোতে ক্যাটেগরি ও অ্যাট্রিবিউট বসান</button></p></form>';
	}
	echo '<hr><p>ডেটা ফাইল: <code>wp-content/themes/hitscam/inc/data/verto-catalog.csv</code> — WooCommerce ইমপোর্টার (Products → Import) দিয়েও ইমপোর্ট করা যায় (SKU = মডেল কোড; "Update existing products" টিক দিলে SKU মিললে আপডেট হবে)। আগে ক্যাটেগরি ও অ্যাট্রিবিউট সেটআপ করে নিন।</p></div>';
}
