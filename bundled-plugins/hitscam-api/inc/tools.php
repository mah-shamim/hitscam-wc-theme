<?php
/**
 * টুলস ট্যাব: Postman কালেকশন/এনভায়রনমেন্ট (এই সাইটের URL বসানো), রিমোট কনসোল, OpenAPI লিংক, TrxID-key প্রিসেট।
 */
defined( 'ABSPATH' ) || exit;

function hcapi_base_url() { return untrailingslashit( rest_url( 'hitscam/v1' ) ); }

function hcapi_tool_file( $f ) { $p = HCAPI_DIR . '/tools/' . $f; return is_readable( $p ) ? (string) file_get_contents( $p ) : ''; }

function hcapi_tool_collection() {
	$j = json_decode( hcapi_tool_file( 'collection.json' ), true ); if ( ! is_array( $j ) ) { return ''; }
	$j['info']['name'] = 'HitsCam API — ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	foreach ( $j['variable'] as &$v ) { if ( 'base_url' === $v['key'] ) { $v['value'] = hcapi_base_url(); } }
	return wp_json_encode( $j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
}
function hcapi_tool_environment() {
	$j = json_decode( hcapi_tool_file( 'environment.json' ), true ); if ( ! is_array( $j ) ) { return ''; }
	$j['name'] = 'HitsCam — ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	foreach ( $j['values'] as &$v ) { if ( 'base_url' === $v['key'] ) { $v['value'] = hcapi_base_url(); } }
	return wp_json_encode( $j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
}
function hcapi_tool_console() {
	$t = hcapi_tool_file( 'remote-console.tpl' ); if ( '' === $t ) { return ''; }
	return str_replace( 'https://YOUR-SHOP.com/wp-json/hitscam/v1', hcapi_base_url(), $t );
}

add_action( 'admin_post_hcapi_dl', function () {
	check_admin_referer( 'hcapi_dl' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'অনুমতি নেই' ); }
	$w = sanitize_key( $_GET['what'] ?? '' );
	$map = array(
		'collection'  => array( 'hcapi_tool_collection', 'HitsCam-API.postman_collection.json', 'application/json' ),
		'environment' => array( 'hcapi_tool_environment', 'HitsCam-API.postman_environment.json', 'application/json' ),
		'console'     => array( 'hcapi_tool_console', 'hitscam-remote-console.php', 'text/x-php' ),
	);
	if ( ! isset( $map[ $w ] ) ) { wp_die( 'অজানা ফাইল' ); }
	$body = call_user_func( $map[ $w ][0] ); if ( '' === $body ) { wp_die( 'ফাইল পাওয়া যায়নি' ); }
	nocache_headers();
	header( 'Content-Type: ' . $map[ $w ][2] . '; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $map[ $w ][1] . '"' );
	echo $body; // phpcs:ignore
	exit;
} );
function hcapi_dl_url( $what ) { return wp_nonce_url( admin_url( 'admin-post.php?action=hcapi_dl&what=' . $what ), 'hcapi_dl' ); }

function hcapi_tab_tools() {
	$b = hcapi_base_url();
	echo '<h2>Postman</h2><p>এই সাইটের URL আগে থেকেই বসানো ফাইল। ডাউনলোড করে Postman → Import দিন, Environment-এ শুধু <code>api_key</code> বসান।</p>';
	echo '<p><a class="button button-primary" href="' . esc_url( hcapi_dl_url( 'collection' ) ) . '">⬇ Collection (.json)</a> <a class="button" href="' . esc_url( hcapi_dl_url( 'environment' ) ) . '">⬇ Environment (.json)</a> <a class="button" href="' . esc_url( rest_url( 'hitscam/v1/openapi.json' ) ) . '" target="_blank">OpenAPI স্পেক ↗</a></p>';
	echo '<table class="widefat striped" style="max-width:760px"><tbody><tr><th style="width:150px">base_url</th><td><code style="user-select:all">' . esc_html( $b ) . '</code></td></tr><tr><th>হেডার</th><td><code>Authorization: Bearer &lt;API key&gt;</code> (অথবা <code>X-HitsCam-Key</code>)</td></tr><tr><th>স্কোপ (TrxID)</th><td><code>payments:read</code>, <code>payments:write</code> — <a href="' . esc_url( hcapi_admin_url( 'keys', array( 'preset' => 'trx' ) ) ) . '">এই স্কোপসহ key বানান</a></td></tr></tbody></table>';
	echo '<h2 style="margin-top:26px">রিমোট TrxID কনসোল (অন্য সাইটের জন্য)</h2><p>একটি PHP ফাইল — অন্য সার্ভারে রেখে ভেতরের <code>HC_KEY</code> ও <code>HC_PASS</code> বসালেই চলে। base URL এই সাইটের বসানো আছে। TrxID+টাকা → অর্ডার, স্লিপ-পপআপ, গ্রহণ/বাতিল, অপেক্ষমাণ তালিকা।</p>';
	echo '<p><a class="button" href="' . esc_url( hcapi_dl_url( 'console' ) ) . '">⬇ hitscam-remote-console.php</a></p>';
	echo '<p class="description">API key এই ফাইলের ভেতরে থাকে, ব্রাউজারে যায় না; HTTPS-এ চালান। কনসোল থেকে গ্রহণ করলে অর্ডার-নোটে "API: key-এর নাম" লেখা হয়।</p>';
}

// কী-ফর্মে "TrxID প্রিসেট" (স্কোপ টিক)
add_action( 'admin_footer', function () {
	if ( 'hitscam-api' !== ( $_GET['page'] ?? '' ) || ( $_GET['tab'] ?? 'keys' ) !== 'keys' ) { return; } // phpcs:ignore
	echo '<script>(function(){var f=document.querySelector("form input[name=scopes\\\\[\\\\]]");if(!f)return;var form=f.form,bar=document.createElement("p");bar.innerHTML="দ্রুত প্রিসেট: <button type=button class=button data-p=trx>TrxID (payments + orders:read)</button> <button type=button class=button data-p=all>সব স্কোপ</button> <button type=button class=button data-p=none>কিছু না</button>";form.insertBefore(bar,form.querySelector("p:last-of-type"));function set(list){form.querySelectorAll("input[name=\\"scopes[]\\"]").forEach(function(c){c.checked=list==="all"||(list!=="none"&&list.indexOf(c.value)>-1)})}bar.addEventListener("click",function(e){var p=e.target.dataset.p;if(!p)return;set(p==="trx"?["payments:read","payments:write","orders:read"]:p);if(p==="trx"){var n=form.querySelector("input[name=name]");if(n&&!n.value)n.value="TrxID কনসোল"}});'
		. ( 'trx' === ( $_GET['preset'] ?? '' ) ? 'bar.querySelector("[data-p=trx]").click();' : '' ) . '})()</script>'; // phpcs:ignore
} );
