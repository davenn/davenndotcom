// Works out the exact return of every game in videopoker.html, by running the
// page's own rules over every possible hand and every way to hold it, and
// checks it against the percentage the page shows. Run it after touching a pay
// table or evaluate():   node tools/videopoker-check.mjs
//
// For a dealt hand D and held cards H, the total paid over every draw comes from
// inclusion-exclusion: T[A] is the total paid by all five-card hands that
// contain A, and the draws that avoid the discards X are the sum over subsets
// s of X of (-1)^|s| T[H + s]. That needs 243 lookups a hand and no sampling.
import { readFileSync } from 'node:fs';
const html = readFileSync(new URL('../videopoker.html', import.meta.url), 'utf8');
const rules = html.split('RULES-START')[1].split('*/').slice(1).join('*/').split('/* RULES-END')[0];
const { GAMES, evaluate, pays, N } = new Function(rules + '; return { GAMES, evaluate, pays, N };')();

// The rules themselves, on hands with known answers. T is a 10.
const card = s => s === '??' ? 52 : '23456789TJQKA'.indexOf(s[0]) + 13 * 'shcd'.indexOf(s[1]);
const CASES = `job As Ks Qs Js Ts rf|job 9h Kh Qh Jh Th sf|job Ah 2h 3h 4h 5h sf|job Ah 2c 3h 4h 5h st|job Kh Ac 2h 3h 4h -
job Js Jh 2c 3d 4s jj|job Ts Th 2c 3d 4s -|job 2s 2h 3c 3d 9s p2|bp As Ah Ac Ad 9s qA|bp 4s 4h 4c 4d 9s q24|bp 5s 5h 5c 5d 9s q5K
ddb As Ah Ac Ad 4s qAk|ddb As Ah Ac Ad 5s qA|ddb 2s 2h 2c 2d As q24k|ddb 3s 3h 3c 3d 5s q24|ddb 5s 5h 5c 5d As q5K
dw 2s 2h 2c 2d As d4|dwb 2s 2h 2c 2d As d4A|dwb 2s 2h 2c 2d Ks d4|dw 2s Ks Qs Js Ts wr|dw As Ks Qs Js Ts rf|dw 2s 2h 2c 7d 7s k5
dwb 2s 2h 2c Ad As k5A|dwb 2s 2h 5c 5d 5s k535|dwb 2s 2h 6c 6d 6s k56K|dw 2s Ah 3h 4h 5h sf|dw 2s 7h 7c 9h 9c fh|dw 2s 3h 9c Jh Kh -
dw 2s Ah 3c 4h 5h st|dw 2s 2h 3c 8h Kd k3|jp ?? Ks 3h 5c 9d kk|jp ?? Qs 3h 5c 9d -|jp ?? Qs Qh 5c 9d k3|jp ?? 9s 9h 5c 5d fh|jp ?? 9s 9h 9c 9d k5
jp Ks Kh 3h 5c 9d kk|jp Qs Qh 3h 5c 9d -|jp ?? As Ks Qs Ts wr|jp ?? 2s 3s 4s As sf`.split(/[|\n]/);
let bad = 0;
for (const line of CASES) {
  const p = line.split(' '), got = evaluate(GAMES.find(g => g.id === p[0]), p.slice(1, 6).map(card)) || '-';
  if (got !== p[6]) { bad++; console.log(`WRONG ${line}: got ${got}`); }
}
console.log(`${CASES.length - bad} of ${CASES.length} known hands right`);

const C = Array.from({ length: 54 }, (_, n) => { const r = [1]; for (let k = 1; k < 7; k++) r[k] = r[k - 1] * (n - k + 1) / k; return r; });
const BITS = m => { let n = 0; while (m) { n += m & 1; m >>= 1; } return n; };
// Name games to check only those, so runs can go side by side: ... job bp bpd
const only = process.argv.slice(2);
for (const g of GAMES.filter(g => !only.length || only.includes(g.id))) {
  const n = g.wild === 'joker' ? 53 : 52, T = [0, 1, 2, 3, 4, 5].map(k => new Float64Array(C[n][k]));
  const b = [0, 1, 2, 3, 4].map(i => Array.from({ length: n }, (_, c) => [0, 1, 2, 3, 4, 5].map(k => c >= k ? C[c][k] : 0)));
  const h = [0, 0, 0, 0, 0], idx = new Int32Array(32);
  const each = f => { for (h[0] = 0; h[0] < n; h[0]++) for (h[1] = h[0] + 1; h[1] < n; h[1]++) for (h[2] = h[1] + 1; h[2] < n; h[2]++) for (h[3] = h[2] + 1; h[3] < n; h[3]++) for (h[4] = h[3] + 1; h[4] < n; h[4]++) f(); };
  // Where each of the 32 subsets of h sits in its T, by the combinatorial number system.
  const index = () => { for (let m = 1; m < 32; m++) { const top = 31 - Math.clz32(m), rest = m ^ (1 << top); idx[m] = idx[rest] + b[top][h[top]][SIZE[m]]; } };
  const SIZE = Array.from({ length: 32 }, (_, m) => BITS(m));
  each(() => { const k = evaluate(g, h); if (!k) return; const p = pays(g, k, 5); index(); for (let m = 0; m < 32; m++) T[SIZE[m]][idx[m]] += p; });
  let sum = 0;
  const v = new Float64Array(32);
  each(() => {
    index();
    for (let m = 0; m < 32; m++) v[m] = SIZE[m] & 1 ? -T[SIZE[m]][idx[m]] : T[SIZE[m]][idx[m]];
    // Signed superset sums: afterwards v[H] is the total over draws avoiding the discards.
    for (let i = 1; i < 32; i <<= 1) for (let m = 0; m < 32; m++) if (!(m & i)) v[m] += v[m | i];
    let best = 0;
    for (let m = 0; m < 32; m++) { const e = (SIZE[m] & 1 ? -v[m] : v[m]) / C[n - 5][5 - SIZE[m]]; if (e > best) best = e; }
    sum += best;
  });
  const ret = sum / C[n][5] / 5 * 100, ok = ret.toFixed(2) === g.ret.toFixed(2);
  if (!ok) bad++;
  console.log(`${ok ? 'ok   ' : 'WRONG'} ${g.name.padEnd(21)} ${ret.toFixed(4)}%  page says ${g.ret}`);
}
process.exit(bad ? 1 : 0);
