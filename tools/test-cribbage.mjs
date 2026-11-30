// Tests the cribbage rules engine inside cribbage.html: hand counting, pegging
// points, the pegging turn logic and the computer's choices. The engine is the
// block between ENGINE:START and ENGINE:END, read straight out of the page so
// the tests always run against what is deployed.
//
//   node tools/test-cribbage.mjs [path/to/cribbage.html]
//
// Exits 1 on any failure.
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const file = process.argv[2] || join(here, '..', 'cribbage.html');
const src = readFileSync(file, 'utf8');
const m = src.match(/\/\* ENGINE:START[\s\S]*?ENGINE:END[^\n]*\n/);
if (!m) { console.error('No ENGINE:START … ENGINE:END block in ' + file); process.exit(1); }
const E = new Function(m[0] + `; return { RANKS, SUITS, rankOf, suitOf, valOf, cardName, sumVal, newDeck,
  scoreHand, pegScore, canPlay, pegStart, pegNeeds, pegPlay, pegGo, pegResetAward, pegClear, pegEndAward,
  cribGuess, cpuDiscard, cpuPeg };`)();

// "5H" → card. Ranks A 2-9 T J Q K, suits S H D C.
const card = s => {
  const r = 'A23456789TJQK'.indexOf(s[0]), su = 'SHDC'.indexOf(s[1]);
  if (r < 0 || su < 0) throw new Error('bad card ' + s);
  return su * 13 + r;
};
const cards = s => s.split(/\s+/).filter(Boolean).map(card);

let fails = 0, passes = 0;
function eq(name, got, want) {
  if (JSON.stringify(got) === JSON.stringify(want)) { passes++; return; }
  fails++;
  console.log(`FAIL ${name}\n  got  ${JSON.stringify(got)}\n  want ${JSON.stringify(want)}`);
}

// ── Hand counting ──
const hand = (h, s, crib = false) => E.scoreHand(cards(h), card(s), crib).total;
eq('29 hand', hand('5H 5D 5C JS', '5S'), 29);
eq('28 hand', hand('5H 5D 5S 5C', 'JH'), 28);
eq('zero hand', hand('KS QH 9D 7C', '2S'), 0);
eq('double run, pair, fifteen', hand('3S 4H 4D 5C', 'KS'), 10);
eq('double double run (3 3 4 4 5)', hand('3S 3H 4D 4C', '5S'), 20);
eq('triple run (3 3 3 4 5)', hand('3S 3H 3D 4C', '5S'), 21);
eq('run of five', hand('AS 2H 3D 4C', '5S'), 7);
// 2 4 6 8 with a king makes no fifteens, so these isolate the flush rules.
eq('hand flush of four', hand('2H 4H 6H 8H', 'KS'), 4);
eq('crib ignores a four-card flush', hand('2H 4H 6H 8H', 'KS', true), 0);
eq('crib counts a flush of five', hand('2H 4H 6H 8H', 'KH', true), 5);
eq('nobs', hand('JS 2H 7D 9C', 'KS'), 1);
eq('no nobs for the wrong suit', hand('JS 2H 7D 9C', 'KH'), 0);
eq('labels', E.scoreHand(cards('5H 5D 5C JS'), card('5S')).items.map(i => i.label), ['8 fifteens', 'Four of a kind', 'Nobs']);

// ── Pegging points ──
const peg = s => E.pegScore(cards(s)).total;
eq('peg fifteen', peg('7S 8H'), 2);
eq('peg thirty-one', peg('TS TH 5D 6C'), 2);
eq('peg pair', peg('9S 9H'), 2);
eq('peg three of a kind', peg('5S 5H 5D'), 8);       // 15 for 2 + 6
eq('peg four of a kind', peg('2S 2H 2D 2C'), 12);
eq('peg run out of order', peg('6S 4H 5D'), 5);       // 15 for 2 + run of 3
eq('peg run broken by a repeat', peg('5S 6H 4D 5C'), 3);
eq('peg run of four', peg('2S 4H 3D AC'), 4);
eq('peg nothing', peg('KS 2H'), 0);

// ── Pegging turns ──
function playOut(h0, h1, pone, pick) {
  const P = E.pegStart([h0, h1], pone);
  const pts = [0, 0];
  const log = [];
  for (let guard = 0; guard < 100; guard++) {
    const need = E.pegNeeds(P);
    if (need.kind === 'end') { const a = E.pegEndAward(P); if (a) { pts[a.p] += a.pts; log.push(a.label); } return { pts, log, P }; }
    if (need.kind === 'play') {
      const c = pick(P, need.p);
      if (E.valOf(c) + P.count > 31) throw new Error('over 31');
      const s = E.pegPlay(P, need.p, c);
      pts[need.p] += s.total;
      if (P.count > 31) throw new Error('count over 31');
    } else if (need.kind === 'go' || need.kind === 'pass') {
      E.pegGo(P, need.p);
    } else {
      const a = E.pegResetAward(P); if (a) { pts[a.p] += a.pts; log.push(a.label); }
      E.pegClear(P);
    }
  }
  throw new Error('pegging did not finish');
}
const firstPlayable = (P, p) => P.left[p].find(c => E.valOf(c) + P.count <= 31);

{
  // Pone (player 1) leads K, dealer 10 (20), pone K (30), dealer cannot play
  // a 5 → go; pone has nothing that fits → 1 for the go to pone. New count
  // starts with the dealer: 5, then pone Q (15 for 2) and so on.
  const r = playOut(cards('TS 5H 5D 5C'), cards('KS KH QD 9C'), 1, firstPlayable);
  eq('go point goes to the last player', r.log[0], 'Go');
  eq('every card is played', r.P.played.length, 8);
}
{
  // Exactly 31 scores two and no go point.
  const P = E.pegStart([cards('TS AH'), cards('KS JH')], 0);
  E.pegPlay(P, 0, card('TS')); E.pegPlay(P, 1, card('KS'));
  E.pegPlay(P, 0, card('AH')); const s = E.pegPlay(P, 1, card('JH'));
  eq('31 scores two', s.total, 2);
  eq('no last-card point after 31', E.pegEndAward(P), null);
}
{
  // Random play-outs: always terminate, never pass 31, play all eight cards.
  let ok = true;
  for (let g = 0; g < 2000 && ok; g++) {
    const d = E.newDeck();
    const r = playOut(d.slice(0, 4), d.slice(4, 8), g % 2, (P, p) => {
      const opts = P.left[p].filter(c => E.valOf(c) + P.count <= 31);
      return opts[Math.floor(Math.random() * opts.length)];
    });
    if (r.P.played.length !== 8) ok = false;
  }
  eq('2000 random play-outs finish cleanly', ok, true);
}

// ── The computer ──
{
  const best = E.cpuDiscard(cards('5S 5H JD KC 2S 9H'), true);
  eq('keeps both fives', best.keep.filter(c => E.rankOf(c) === 5).length, 2);
  eq('discards two cards', best.toss.length, 2);
}
{
  // With 8 on the table and a 7 in hand, it takes the fifteen.
  const P2 = E.pegStart([cards('3S 4S'), cards('7H KD 4H')], 0);
  P2.seq = cards('8C'); P2.count = 8; P2.played = cards('8C'); P2.turn = 1;
  eq('takes fifteen', E.cardName(E.cpuPeg(P2, [])), '7♥');
}
{
  // Leading, it avoids a five (any ten-card makes fifteen against it).
  const P = E.pegStart([cards('2S 3S 4S 6S'), cards('5H 4D KC QC')], 1);
  eq('does not lead a five', E.rankOf(E.cpuPeg(P, [])) !== 5, true);
}
{
  // Computer (greedy pegging + averaging discards) against random play over
  // many hands: it should come out well ahead.
  let cpu = 0, rnd = 0;
  for (let g = 0; g < 300; g++) {
    const d = E.newDeck();
    const cpuHand = E.cpuDiscard(d.slice(6, 12), g % 2 === 1).keep;
    const rndHand = d.slice(0, 4);
    const starter = d[12];
    const r = playOut(rndHand, cpuHand, g % 2, (P, p) => {
      if (p === 1) return E.cpuPeg(P, [starter]);
      const opts = P.left[p].filter(c => E.valOf(c) + P.count <= 31);
      return opts[Math.floor(Math.random() * opts.length)];
    });
    cpu += r.pts[1] + E.scoreHand(cpuHand, starter).total;
    rnd += r.pts[0] + E.scoreHand(rndHand, starter).total;
  }
  eq('computer outscores random play', cpu > rnd * 1.3, true);
}

console.log(`${passes} passed, ${fails} failed`);
process.exit(fails ? 1 : 0);
