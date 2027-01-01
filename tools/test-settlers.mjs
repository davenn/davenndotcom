// Tests that the two copies of the Settlers of Silicon rules agree: the ENGINE
// block in settlers.html and the ST-ENGINE block in api.php. Whole games are
// played by computer players in the page's engine, recording every random
// number, then replayed in PHP, comparing the board, every bot's choice, every
// trade answer and the full state after every move. Needs php on the PATH.
//
//   node tools/test-settlers.mjs [games]
//
// Exits 1 on any difference.
import {readFileSync} from 'node:fs';import {execFileSync} from 'node:child_process';
const at = f => new URL('../' + f, import.meta.url);
const eng=readFileSync(at('settlers.html'),'utf8').match(/\/\* ENGINE:START \*\/([\s\S]*?)\/\* ENGINE:END \*\//)[1],php=readFileSync(at('api.php'),'utf8').match(/\/\/ ST-ENGINE:START\n([\s\S]*?)\/\/ ST-ENGINE:END/)[1];
(0,eval)(eng);const E=globalThis.Settle,real=Math.random;let seq=[];Math.random=()=>{const x=Math.floor(real()*1e9)/1e9;seq.push(x);return x};
const take=()=>{const s=seq;seq=[];return s},copy=x=>JSON.parse(JSON.stringify(x)),games=[];
for(let g=0;g<(+process.argv[2]||100);g++){const n=3+g%2,pl=[...Array(n)].map((_,i)=>({name:'B'+i,bot:true}));take();const S=E.newGame(pl);const G={pl,seq0:take(),S0:copy(S),steps:[]};
 for(let k=0;k<5000&&S.phase!=='over';k++){const p=E.waiting(S)[0],a=E.bot(S,p),sb=take();let st={p,a:copy(a),sb};
  if(a.t==='offer'){E.act(S,p,{t:'offered'});st.ag=S.P.map((_,j)=>j===p?null:E.agrees(S,j,p,a.give,a.get));st.sg=take();const q=st.ag.indexOf(true);st.q=q;if(q>=0)E.act(S,p,{t:'swap',with:q,give:a.give,get:a.get})}
  else{const e=E.act(S,p,a);if(e)throw Error(e);st.sa=take()}
  st.h=JSON.stringify(norm(S));st.rate=[0,1,2,3,4].map(r=>E.rate(S,p,r));G.steps.push(st)}
 games.push(G)}
function norm(S){const o=copy(S);delete o.v;o.P.forEach(p=>{delete p.name});return o}
const out=execFileSync('php',['-d','memory_limit=2G','-r',php+`
$games=json_decode(stream_get_contents(STDIN),true);$bad=[];$n=0;
$sort=function(&$x)use(&$sort){if(is_array($x)){if(!array_is_list($x))ksort($x);foreach($x as &$y)$sort($y);}};
$norm=function($S)use($sort){unset($S['v']);$o=[];foreach($S['owe'] as $k=>$v)$o[]=[$k,$v];$S['owe']=$o;foreach($S['P'] as &$p)unset($p['name']);unset($p);$sort($S);return json_encode($S);};
foreach($games as $gi=>$g){$GLOBALS['st_seq']=$g['seq0'];$S=stNewGame($g['pl']);if($norm($S)!==$norm($g['S0'])||$GLOBALS['st_seq']){$bad[]="game $gi: the boards differ";continue;}
 foreach($g['steps'] as $k=>$s){$n++;$GLOBALS['st_seq']=$s['sb'];$a=stBot($S,$s['p']);$x=$a;$y=$s['a'];$sort($x);$sort($y);if($x!=$y||$GLOBALS['st_seq']){$bad[]="game $gi step $k bot ".json_encode($x).' vs '.json_encode($y);break;}
  if($a['t']==='offer'){stAct($S,$s['p'],['t'=>'offered']);$GLOBALS['st_seq']=$s['sg'];$ag=[];foreach($S['P'] as $j=>$_)$ag[]=$j===$s['p']?null:stAgrees($S,$j,$s['p'],$a['give'],$a['get']);if($ag!==$s['ag']||$GLOBALS['st_seq']){$bad[]="game $gi step $k agrees";break;}if($s['q']>=0)stAct($S,$s['p'],['t'=>'swap','with'=>$s['q'],'give'=>$a['give'],'get'=>$a['get']]);}
  else{$GLOBALS['st_seq']=$s['sa'];$e=stAct($S,$s['p'],$a);if($e!==null){$bad[]="game $gi step $k: $e";break;}}
  if($norm($S)!==$norm(json_decode($s['h'],true)+['v'=>1])&&1){$w=json_decode($s['h'],true);$q=json_decode($norm($S),true);foreach($q as $kk=>$vv)if($vv!=$w[$kk]){$bad[]="game $gi step $k $kk ".substr(json_encode($vv),-200).' vs '.substr(json_encode($w[$kk]),-200);}$bad[]="game $gi step $k differs ".json_encode(array_diff_key($q,$w)).json_encode(array_diff_key($w,$q)).(function($a,$b){for($i=0;$i<strlen($a)&&$a[$i]===($b[$i]??'');$i++);return ' php '.substr($a,max(0,$i-60),120).' js '.substr($b,max(0,$i-60),120);})($norm($S),$norm(json_decode($s['h'],true)+['v'=>1]));break;}
  foreach([0,1,2,3,4] as $r)if(stRate($S,$s['p'],$r)!==$s['rate'][$r]){$bad[]="rate";break 2;}}
}echo json_encode(['steps'=>$n,'bad'=>array_slice($bad,0,6)]);`],{input:JSON.stringify(games),maxBuffer:1<<28}).toString();const r=JSON.parse(out), js=games.reduce((a,g)=>a+g.steps.length,0);
console.log(`${games.length} games, ${js} moves here, ${r.steps} in PHP`);
for(const b of r.bad)console.log('FAIL',b);
if(r.bad.length||r.steps!==js)process.exit(1);
console.log('The two copies agree.');
