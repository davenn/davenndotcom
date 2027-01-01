// Plays whole games of Bowl Buddy, computer against computer, with the ENGINE block of bowlbuddy.html, and
// checks that nothing breaks: every game ends, scores add up, downs and the ball stay where they can be.
// Then prints the averages, for keeping the game balanced after changing it. A quarter as many games
// again are played with random buttons on both sides, or one, to check the human controls the same way.
//
//   node tools/test-bowlbuddy.mjs [games] [file]
import { readFileSync } from 'node:fs';
const file = process.argv[3] || new URL('../bowlbuddy.html', import.meta.url), n = +process.argv[2] || 60;
const src = readFileSync(file, 'utf8').match(/\/\* ENGINE:START \*\/([\s\S]*?)\/\* ENGINE:END \*\//)[1];
const B = (0, eval)(src + ';Bowl'), sum = {}, add = (k, v) => { sum[k] = (sum[k] || 0) + v; }, by = {};
const fail = (G, why) => { console.log('FAIL', why, JSON.stringify(B.view(G)).slice(0, 900)); process.exit(1); };
const R = x => Math.floor(Math.random() * x), mash = G => ({ dx: R(3) - 1, dy: R(3) - 1, a: R(20) ? 0 : 1, b: R(40) ? 0 : 1, thr: R(300) ? 0 : 1 + R(5), pick: R(10) ? -1 : R(10) });
const fuzz = Math.ceil(n / 4);
for (let g = -fuzz; g < n; g++) {
  const hum = g >= 0 ? [false, false] : [[true, true], [true, false], [false, true]][-g % 3], held = [null, null];
  const G = B.newGame({ hum, diff: -g % 3 === 0 || g >= 0 ? 1 : R(3), mins: g < 0 ? 1 : 2 }); let k = 0, was = '', sc = '0,0', pre = null, end = null;
  for (; k < 400000 && !(G.scene && G.scene.k === 'final'); k++) {
    B.step(G, hum.map((h, t) => { if (!h) return null; const m = mash(G); if (k % 25 === 0 || !held[t]) held[t] = m; return { ...m, dx: held[t].dx, dy: held[t].dy }; }));
    if (k % 7 === 0) JSON.stringify(B.view(G));
    if (!(G.dn >= 1 && G.dn <= 4)) fail(G, 'down ' + G.dn);
    if (!(G.ball.x > -30 && G.ball.x < 990 && G.ball.y > -30 && G.ball.y < 200)) fail(G, 'ball ' + JSON.stringify(G.ball));
    if (G.P.some(p => !Number.isFinite(p.x + p.y + p.vx + p.vy))) fail(G, 'a player is nowhere');
    if (G.ph === 'pick' && (B.own(G, G.off, G.los) < 0.4 || B.own(G, G.off, G.los) > 99.6)) fail(G, 'line of scrimmage');
    if (g >= 0 && G.ph === 'dead' && was !== 'dead' && G.kind === 'play' && G.play) {
      const p = by[G.play.n] = by[G.play.n] || { n: 0, y: 0, td: 0, inc: 0, sack: 0, big: 0, ex: 0, exy: 0 }, y = G.dd.t === G.off && G.dd.type !== 'inc' ? G.dd.yds : 0;
      p.n++; p.y += y; if (G.exact) { p.ex++; p.exy += y; } if (G.dd.type === 'td') p.td++; if (G.dd.type === 'inc') p.inc++; if (/SACK/.test(G.msg)) p.sack++; if (y >= 20) p.big++; add('secs', G.lt / 60); add('snaps', 1);
    }
    // Downs: work out separately what each play should have led to.
    if (G.ph === 'line' && was === 'pick') pre = G.kind === 'play' && !G.ot ? { off: G.off, dn: G.dn, los: G.los, t: B.own(G, G.off, G.tg) } : null;
    if (G.ph === 'dead' && was !== 'dead') { end = pre && G.kind === 'play' && G.dd.t === pre.off && ['tackle', 'oob', 'inc'].includes(G.dd.type) ? { y: B.own(G, pre.off, G.dd.type === 'inc' ? pre.los : G.dd.x) } : null; if (end && end.y >= 100) fail(G, 'stopped past the goal line'); }
    if (G.ph === 'pick' && was === 'dead' && end) {
      const first = pre.t < 99.99 && end.y >= pre.t - 0.25, want = first ? [pre.off, 1] : pre.dn === 4 ? [1 - pre.off, 1] : [pre.off, pre.dn + 1];
      if (G.off !== want[0] || G.dn !== want[1]) fail(G, `after down ${pre.dn} at ${end.y}, line to gain ${pre.t}, wanted ${want}`);
      add(first ? 'first downs' : pre.dn === 4 ? 'turnovers on downs' : 'next downs', 1); end = null;
    }
    was = G.ph; const now = G.sc.join(); if (now !== sc) { const d = G.sc[0] + G.sc[1] - sc.split(',').reduce((a, b) => +a + +b, 0); if (![1, 2, 3, 6].includes(d)) fail(G, 'score jumped ' + d); sc = now; }
  }
  if (k >= 400000) fail(G, 'the game never ended');
  for (const t of [0, 1]) if (G.qs[t].reduce((a, b) => a + b) !== G.sc[t]) fail(G, 'quarters do not add up');
  if (g < 0) continue;
  add('nd', G.sc[0]); add('iowa', G.sc[1]); add('ndwin', G.sc[0] > G.sc[1] ? 1 : 0); add('ot', G.ot ? 1 : 0); add('mins', k / 3600);
  for (const s of G.st) { add('plays', s.plays); add('rush', s.rush); add('pass', s.pass); add('to', s.to); add('comp', s.comp); add('att', s.att); add('fd', s.fd); }
}
console.log(`${n} games and ${fuzz} button-mashing ones finished cleanly. Per game:`, Object.fromEntries(Object.entries(sum).map(([k, v]) => [k, +(v / n).toFixed(2)])));
console.log('Seconds a play', (sum.secs / sum.snaps).toFixed(1), ' completions', (100 * sum.comp / sum.att).toFixed(0) + '%');
for (const [k, p] of Object.entries(by)) console.log(k.padEnd(11), `n ${p.n}  avg ${(p.y / p.n).toFixed(1)}  read ${(p.exy / p.ex).toFixed(1)}  inc ${(100 * p.inc / p.n).toFixed(0)}%  sack ${(100 * p.sack / p.n).toFixed(0)}%  20+ ${(100 * p.big / p.n).toFixed(0)}%  td ${p.td}`);
