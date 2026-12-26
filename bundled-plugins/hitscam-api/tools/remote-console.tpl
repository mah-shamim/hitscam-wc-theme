<?php
/**
 * HitsCam Remote TrxID Console — অন্য যেকোনো সাইট/সার্ভার (PHP 7.4+, cURL) থেকে HitsCam API দিয়ে TrxID যাচাই ও অর্ডার গ্রহণ/বাতিল।
 * ব্যবহার: ফাইলটি আপনার অন্য সাইটের সার্ভারে রাখুন, নিচের ৩টি সেটিং বসান, ব্রাউজারে খুলুন।
 * শপ সাইটে HitsCam → HitsCam API → API Keys-এ স্কোপ payments:read + payments:write সহ key বানান।
 * নিরাপত্তা: API key এই ফাইলের ভেতরেই থাকে (ব্রাউজারে যায় না); পাসওয়ার্ড দিয়ে আটকানো; HTTPS-এ চালান।
 */
const HC_BASE = 'https://YOUR-SHOP.com/wp-json/hitscam/v1';   // শপের API বেস URL
const HC_KEY  = 'hcapi_xxxxxxxxxxxxxxxxxxxxxxxx';              // API key (payments:read + payments:write)
const HC_PASS = 'change-this-password';                         // এই কনসোলের পাসওয়ার্ড (password_hash() মানও চলবে)

session_start();
header('X-Frame-Options: DENY');
function ok_pass($p) { return 0 === strpos(HC_PASS, '$2y$') || 0 === strpos(HC_PASS, '$argon') ? password_verify($p, HC_PASS) : hash_equals(HC_PASS, $p); }
function api($m, $path, $q = []) {
	$u = rtrim(HC_BASE, '/') . $path; $ch = curl_init();
	$h = ['Authorization: Bearer ' . HC_KEY, 'Accept: application/json'];
	if ($m === 'GET') { $u .= ($q ? '?' . http_build_query($q) : ''); } else { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($q)); $h[] = 'Content-Type: application/json'; }
	curl_setopt_array($ch, [CURLOPT_URL => $u, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25]);
	$b = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); $e = curl_error($ch); curl_close($ch);
	if ($b === false) { return [0, ['message' => 'সংযোগ ব্যর্থ: ' . $e]]; }
	return [$c, json_decode($b, true) ?: ['message' => 'অপ্রত্যাশিত রেসপন্স (HTTP ' . $c . ')']];
}
if (isset($_POST['pass'])) { if (ok_pass($_POST['pass'])) { $_SESSION['ok'] = 1; $_SESSION['t'] = bin2hex(random_bytes(16)); } else { $err = 'পাসওয়ার্ড ভুল'; } }
if (isset($_GET['logout'])) { session_destroy(); header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?')); exit; }
if (empty($_SESSION['ok'])) { ?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>লগইন</title><body style="font-family:system-ui;max-width:320px;margin:80px auto"><h3>HitsCam Remote Console</h3><form method="post"><input type="password" name="pass" placeholder="পাসওয়ার্ড" autofocus style="width:100%;padding:8px"><button style="margin-top:8px;padding:8px 14px">প্রবেশ</button><?php if (!empty($err)) echo '<p style="color:#b32d2e">' . htmlspecialchars($err) . '</p>'; ?></form></body><?php exit; }

if (isset($_GET['a'])) { // AJAX প্রক্সি
	header('Content-Type: application/json; charset=utf-8');
	if (!hash_equals($_SESSION['t'], $_SERVER['HTTP_X_CSRF'] ?? '')) { http_response_code(403); echo '{"message":"CSRF"}'; exit; }
	$in = json_decode(file_get_contents('php://input'), true) ?: []; $a = $_GET['a'];
	if ($a === 'lookup') { list($c, $d) = api('GET', '/payments/lookup', ['trx' => $in['trx'] ?? '', 'amount' => $in['amount'] ?? '']); }
	elseif ($a === 'pending') { list($c, $d) = api('GET', '/payments/pending', ['per_page' => 50]); }
	elseif ($a === 'confirm' || $a === 'reject') { list($c, $d) = api('POST', '/payments/' . $a, ['order_id' => (int) ($in['order_id'] ?? 0), 'amount' => $in['amount'] ?? '', 'force' => !empty($in['force'])]); }
	else { $c = 400; $d = ['message' => 'unknown']; }
	http_response_code($c ?: 502); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit;
}
?><!doctype html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TrxID কনসোল</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f4f6;color:#111}.w{max-width:1100px;margin:0 auto;padding:16px}input,select,button{padding:7px 10px;font-size:14px}button{cursor:pointer}.card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px;margin-bottom:14px}table{width:100%;border-collapse:collapse;font-size:13px}th,td{border-bottom:1px solid #eee;padding:7px;text-align:left;vertical-align:top}.b{padding:1px 8px;border-radius:9px;font-size:11px;font-weight:600}.r{color:#b32d2e}.g{color:#1a7f37}a{color:#2271b1;cursor:pointer}#m{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;z-index:9}#m>div{background:#fff;max-width:760px;width:94%;max-height:90vh;overflow:auto;padding:14px;border-radius:6px}</style>
<div class="w"><div style="display:flex;justify-content:space-between"><h2 style="margin:0 0 12px">TrxID যাচাই ও অর্ডার গ্রহণ/বাতিল</h2><a href="?logout=1">লগআউট</a></div>
<div class="card"><form id="f"><input id="trx" placeholder="TrxID" required style="width:230px"> <input id="amt" type="number" step="0.01" min="0" placeholder="আপনার দেখা টাকা ৳" style="width:170px"> <button>খুঁজুন</button> <button type="button" id="pend">অপেক্ষমাণ অর্ডার</button></form><div id="out" style="margin-top:12px"></div></div></div>
<div id="m"><div><div style="display:flex;justify-content:space-between"><b id="mt"></b><a id="mx">✕</a></div><div id="mb"></div></div></div>
<script>
var T=<?= json_encode($_SESSION['t']) ?>,out=document.getElementById('out'),COL={pending:'#fff7d6',verified:'#dff3ff',problem:'#fde2e2',accepted:'#d9f5df',api:'#e6dcff',rejected:'#e5e7eb'};
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function call(a,d){return fetch('?a='+a,{method:'POST',headers:{'X-CSRF':T,'Content-Type':'application/json'},body:JSON.stringify(d||{})}).then(function(r){return r.json().then(function(j){return{ok:r.ok,j:j}})})}
function modal(t,h){document.getElementById('mt').textContent=t;document.getElementById('mb').innerHTML=h;document.getElementById('m').style.display='flex'}
document.getElementById('mx').onclick=function(){document.getElementById('m').style.display='none'};
document.getElementById('m').onclick=function(e){if(e.target.id==='m')this.style.display='none'};
function row(o,dup){var p=o.payment||{},st=p.state||'',m=o.amount_match,mm=m==='match'?'<span class="g">✔ মিলেছে</span>':m?'<span class="r">⚠ '+(m==='short'?'কম':'বেশি')+'</span>':'—',dec=p.decision&&p.decision.result;
 return '<tr data-id="'+o.order_id+'" style="background:'+(COL[st]||'')+'"><td><b>#'+esc(o.number)+'</b><br><small>'+esc((o.date||'').slice(0,16).replace('T',' '))+'</small></td><td>'+esc(o.customer)+'<br>'+esc(o.phone)+'</td><td>'+esc(p.method)+'<br><code>'+esc(p.trx)+'</code></td><td>৳'+esc(p.expected_amount)+'<br><small>মোট ৳'+esc(o.total)+'</small></td><td>'+mm+'</td><td>'+esc(o.status)+'</td><td>'+(p.slip_url?'<a data-slip="'+esc(p.slip_url)+'" data-n="'+esc(o.number)+'">🖼 স্লিপ</a>':'<small>নেই</small>')+'</td><td class="act">'+(dec?'<span class="b" style="background:#eee">'+(dec==='accepted'?'✔ গৃহীত':'✖ বাতিল')+' · '+esc(p.decision.by)+'</span>':'')+' '+(dec!=='accepted'?'<a data-d="confirm" data-dup="'+dup+'" style="color:#1a7f37">✔ গ্রহণ</a>':'')+' '+(dec!=='rejected'?'<a data-d="reject" style="color:#b32d2e">✖ বাতিল</a>':'')+'</td></tr>'}
function table(rows){return '<table><thead><tr><th>অর্ডার</th><th>গ্রাহক</th><th>মেথড/TrxID</th><th>প্রত্যাশিত</th><th>টাকা মিল</th><th>স্ট্যাটাস</th><th>স্লিপ</th><th>সিদ্ধান্ত</th></tr></thead><tbody>'+rows+'</tbody></table>'}
document.getElementById('f').onsubmit=function(e){e.preventDefault();out.textContent='খুঁজছি…';call('lookup',{trx:trx.value,amount:amt.value}).then(function(r){if(!r.ok){out.innerHTML='<p class="r">'+esc(r.j.message||'ত্রুটি')+'</p>';return}var j=r.j,h='';
 if(j.source_check)h+='<p><b>স্বয়ংক্রিয় উৎস:</b> '+esc(j.source_check.status)+' — '+esc(j.source_check.message)+'</p>';
 if(!j.count)h+='<p class="r">এই TrxID কোনো অর্ডারে পাওয়া যায়নি।</p>';else{if(j.duplicate)h+='<p class="r"><b>⚠ ডুপ্লিকেট TrxID!</b> '+j.count+'টি অর্ডারে আছে — স্লিপ দেখে বেছে নিন।</p>';if(j.partial_match)h+='<p>সরাসরি মিল নেই — আংশিক মিল।</p>';h+=table(j.orders.map(function(o){return row(o,j.duplicate?j.count:0)}).join(''))}
 out.innerHTML=h})};
document.getElementById('pend').onclick=function(){out.textContent='লোড হচ্ছে…';call('pending').then(function(r){if(!r.ok){out.innerHTML='<p class="r">'+esc(r.j.message||'ত্রুটি')+'</p>';return}out.innerHTML='<table><thead><tr><th>অর্ডার</th><th>TrxID</th><th>মেথড</th><th>প্রত্যাশিত</th><th>ফোন</th><th>যাচাই</th></tr></thead><tbody>'+r.j.map(function(p){return '<tr><td>#'+esc(p.number)+'</td><td><a data-pick="'+esc(p.trx)+'" data-a="'+esc(p.expected_amount)+'">'+esc(p.trx)+'</a></td><td>'+esc(p.method)+'</td><td>৳'+esc(p.expected_amount)+'</td><td>'+esc(p.phone)+'</td><td>'+esc(p.check||'—')+'</td></tr>'}).join('')+'</tbody></table>'||'<p>কিছু নেই</p>'})};
out.onclick=function(e){var a=e.target.closest('a');if(!a)return;
 if(a.dataset.pick){trx.value=a.dataset.pick;amt.value=a.dataset.a;document.getElementById('f').onsubmit(new Event('s'));return}
 if(a.dataset.slip){var u=a.dataset.slip;modal('অর্ডার #'+a.dataset.n+' — স্লিপ',/\.pdf(\?|$)/i.test(u)?'<iframe src="'+esc(u)+'" style="width:100%;height:70vh;border:0"></iframe>':'<img src="'+esc(u)+'" style="max-width:100%">');return}
 if(a.dataset.d){var d=a.dataset.d,tr=a.closest('tr');var msg=(d==='confirm'?'এই অর্ডারের TrxID গ্রহণ করবেন?':'এই অর্ডারের TrxID বাতিল করবেন?')+(+a.dataset.dup>1&&d==='confirm'?'\n\n⚠ এই TrxID '+a.dataset.dup+'টি অর্ডারে আছে!':'');if(!confirm(msg))return;a.textContent='…';
  call(d,{order_id:tr.dataset.id,amount:amt.value,force:true}).then(function(r){if(r.ok){tr.querySelector('.act').innerHTML='<span class="b" style="background:#eee">'+(d==='confirm'?'✔ গৃহীত':'✖ বাতিল')+' · API</span> (অর্ডার: '+esc(r.j.order_status)+')';tr.style.background=d==='confirm'?COL.api:COL.rejected}else{a.textContent='ব্যর্থ';alert(r.j.message||'ত্রুটি')}})}};
</script></html>
