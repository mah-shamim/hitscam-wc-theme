<?php
/**
 * e31 — পণ্যভিত্তিক FAQ (প্রশ্ন–উত্তর): Add/Edit product-এ বক্স, সিঙ্গেল পণ্য পেজে অ্যাকর্ডিয়ন, FAQPage schema।
 * ডেটা: post meta _hc_faqs = [ ['q'=>..., 'a'=>...], ... ]
 *
 * @package hitscam
 */
defined( 'ABSPATH' ) || exit;

/** পণ্যের FAQ তালিকা: [ [q, a], ... ] */
function hitscam_product_faqs( $pid ) {
	$m = get_post_meta( (int) $pid, '_hc_faqs', true ); $out = array();
	foreach ( is_array( $m ) ? $m : array() as $r ) {
		$q = trim( (string) ( $r['q'] ?? '' ) ); $a = trim( (string) ( $r['a'] ?? '' ) );
		if ( '' !== $q && '' !== $a ) { $out[] = array( $q, $a ); }
	}
	return $out;
}

add_action( 'add_meta_boxes_product', function () {
	add_meta_box( 'hc_pfaq', 'FAQ — প্রশ্ন ও উত্তর', 'hitscam_pfaq_box', 'product', 'normal', 'default' );
} );

function hitscam_pfaq_box( $post ) {
	wp_nonce_field( 'hc_pfaq', 'hc_pfaq_n' );
	$rows = get_post_meta( $post->ID, '_hc_faqs', true ); $rows = is_array( $rows ) && $rows ? $rows : array();
	$row = function ( $q, $a ) {
		return '<div class="hcfq-row"><div class="hcfq-in"><input type="text" name="hc_faq_q[]" value="' . esc_attr( $q ) . '" placeholder="প্রশ্ন (যেমন: ওয়ারেন্টি কতদিন?)"><textarea name="hc_faq_a[]" rows="3" placeholder="উত্তর">' . esc_textarea( $a ) . '</textarea></div><div class="hcfq-ac"><button type="button" class="button hcfq-up" title="উপরে">↑</button><button type="button" class="button hcfq-dn" title="নিচে">↓</button><button type="button" class="button hcfq-del" title="মুছুন">✕</button></div></div>';
	};
	echo '<p class="description">এই পণ্যের পেজে প্রশ্নগুলো ভাঁজ-খোলা (অ্যাকর্ডিয়ন) আকারে দেখাবে; প্রশ্নে ক্লিক করলে উত্তর খুলবে। এখানে কিছু না দিলে সাইটের সাধারণ FAQ দেখাবে।</p><div id="hcfqBody">';
	foreach ( $rows as $r ) { echo $row( (string) ( $r['q'] ?? '' ), (string) ( $r['a'] ?? '' ) ); } // phpcs:ignore
	echo '</div><p><button type="button" class="button button-primary" id="hcfqAdd">+ প্রশ্ন যোগ করুন</button></p><template id="hcfqTpl">' . $row( '', '' ) . '</template>'; // phpcs:ignore
	echo '<style>.hcfq-row{display:flex;gap:8px;align-items:flex-start;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:8px;margin-bottom:8px}.hcfq-in{flex:1}.hcfq-in input,.hcfq-in textarea{width:100%;margin:0 0 6px}.hcfq-ac{display:flex;flex-direction:column;gap:4px}</style>';
	echo '<script>(function(){var b=document.getElementById("hcfqBody"),t=document.getElementById("hcfqTpl"),a=document.getElementById("hcfqAdd");if(!b||!t||!a)return;a.addEventListener("click",function(){b.appendChild(t.content.cloneNode(true))});b.addEventListener("click",function(e){var r=e.target.closest(".hcfq-row");if(!r)return;if(e.target.classList.contains("hcfq-del")){r.remove()}else if(e.target.classList.contains("hcfq-up")&&r.previousElementSibling){b.insertBefore(r,r.previousElementSibling)}else if(e.target.classList.contains("hcfq-dn")&&r.nextElementSibling){b.insertBefore(r.nextElementSibling,r)}})})();</script>';
}

add_action( 'save_post_product', function ( $id ) {
	if ( ! isset( $_POST['hc_pfaq_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hc_pfaq_n'] ) ), 'hc_pfaq' ) ) { return; }
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
	if ( ! current_user_can( 'edit_post', $id ) ) { return; }
	$q = (array) wp_unslash( $_POST['hc_faq_q'] ?? array() ); $a = (array) wp_unslash( $_POST['hc_faq_a'] ?? array() ); $rows = array(); // phpcs:ignore
	foreach ( $q as $i => $qq ) {
		$qq = sanitize_text_field( $qq ); $aa = wp_kses_post( $a[ $i ] ?? '' );
		if ( '' !== trim( $qq ) && '' !== trim( wp_strip_all_tags( $aa ) ) ) { $rows[] = array( 'q' => $qq, 'a' => $aa ); }
	}
	if ( $rows ) { update_post_meta( $id, '_hc_faqs', $rows ); } else { delete_post_meta( $id, '_hc_faqs' ); }
} );

/** সিঙ্গেল পণ্য পেজের FAQPage schema (SEO-র জন্য) */
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }
	$f = hitscam_product_faqs( get_queried_object_id() ); if ( ! $f ) { return; }
	$ent = array(); foreach ( $f as $r ) { $ent[] = array( '@type' => 'Question', 'name' => $r[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( $r[1] ) ) ); }
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ent ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
}, 30 );
