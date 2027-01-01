(function(){
	function init(w){
		var s=w.querySelector('.hc-cat-scroll'),p=w.querySelector('.prev'),n=w.querySelector('.next');
		if(!s||!p||!n){return;}
		function step(){var it=s.querySelector('.hc-cat-item');return it?it.getBoundingClientRect().width+16:s.clientWidth/2;}
		function upd(){
			var max=s.scrollWidth-s.clientWidth-2;
			w.classList.toggle('no-scroll',max<=0);
			p.disabled=s.scrollLeft<=2;n.disabled=s.scrollLeft>=max;
		}
		p.addEventListener('click',function(){s.scrollBy({left:-step()*2,behavior:'smooth'});});
		n.addEventListener('click',function(){s.scrollBy({left:step()*2,behavior:'smooth'});});
		s.addEventListener('scroll',upd,{passive:true});
		window.addEventListener('resize',upd);
		upd();setTimeout(upd,400);
	}
	function go(){document.querySelectorAll('.hc-catrow').forEach(init);}
	if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',go);}else{go();}
})();
