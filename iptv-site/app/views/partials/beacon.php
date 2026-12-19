<?php defined('APP') || exit; echo '<!--bcn-->'; if (App\Analytics::$pv) : $pv = (int) App\Analytics::$pv; ?>
<script>(function(){var PV='<?= $pv ?>',S='<?= e(App\Analytics::sig($pv)) ?>',P=<?= json_encode(url('a/ping')) ?>,E=<?= json_encode(url('a/ev')) ?>,HM=<?= setting('heatmap_on', '1') === '1' ? 'true' : 'false' ?>;
var s=Date.now(),a=0,v=document.visibilityState==='visible',l=s,sent=0,q=[],clicks=0,sd=0,sdSent=0,scr=screen.width+'x'+screen.height,scrSent=false;
function acc(){if(v){a+=Date.now()-l}l=Date.now()}
function dev(){var w=innerWidth;return w<640?'m':(w<1024?'t':'d')}
function flush(){if(!navigator.sendBeacon)return;if(!q.length&&scrSent&&sd<=sdSent)return;var f=new FormData();f.append('pv',PV);f.append('s',S);if(!scrSent){f.append('sc',scr);scrSent=true}if(sd>sdSent){f.append('sd',String(sd));sdSent=sd}if(q.length){f.append('e',JSON.stringify(q.splice(0,40)))}navigator.sendBeacon(E,f)}
function send(){var t=Math.round(a/1000);if(t>=1&&t>sent&&navigator.sendBeacon){sent=t;var f=new FormData();f.append('pv',PV);f.append('s',S);f.append('t',String(t));navigator.sendBeacon(P,f)}flush()}
window.__track=function(t,h){q.push({t:t,h:String(h||'').slice(0,250),d:dev()});if(q.length>=10)flush()};
document.addEventListener('visibilitychange',function(){acc();v=document.visibilityState==='visible';if(!v)send()});
addEventListener('pagehide',function(){acc();send()});
addEventListener('scroll',function(){var h=document.documentElement,m=Math.max(1,h.scrollHeight-innerHeight),p=Math.min(100,Math.round(scrollY/m*100));if(p>sd)sd=p},{passive:true});
document.addEventListener('click',function(ev){var el=ev.target&&ev.target.closest?ev.target.closest('a[href]'):null;
if(el){var href=el.href||'',u;try{u=new URL(href,location.href)}catch(x){u=null}
if(u&&/^https?:$/.test(u.protocol)){if(/\.(apk|exe|dmg|zip|rar|7z|pdf|msi|pkg|ipa|aab|tar|gz|mp4|mp3)$/i.test(u.pathname))window.__track('dl',u.href);else if(u.host!==location.host)window.__track('out',u.href)}}
if(HM&&clicks<40){var d=document.documentElement,W=Math.max(1,d.scrollWidth);clicks++;q.push({t:'clk',x:Math.round(ev.pageX/W*1000),y:Math.round(ev.pageY),d:dev()})}
if(q.length>=10)flush()},true);
setTimeout(flush,4000);})();</script>
<?php endif; echo '<!--/bcn-->'; ?>
