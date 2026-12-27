// Tests the cribbage rules engine inside cribbage.html: hand counting, pegging
// points, the pegging turn logic and the computer's choices. The engine is the
// block between ENGINE:START and ENGINE:END, read straight out of the page so
// the tests always run against what is deployed.
//
//   node tools/test-cribbage.mjs [path/to/cribbage.html]
//
// Online games are run by a PHP copy of the same rules in api.php (the
// CR-ENGINE block). When php is installed, random hands and pegging play-outs
// go through both copies and any disagreement is a failure.
//
// Exits 1 on any failure.
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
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
// h1 may be an array of hands, for three players: playOut([h0, h1, h2], null, pone, pick).
function playOut(h0, h1, pone, pick) {
  const P = E.pegStart(h1 == null ? h0 : [h0, h1], pone);
  const pts = P.left.map(() => 0);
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

// ── Pegging turns with three players ──
{
  // K 9 8 makes 27. You cannot add a queen and the 5 does not fit, so both
  // say go and the 8's owner plays the ace (28) and takes the go. The next
  // count starts with the player after them: Q, then 5 for fifteen and last card.
  const r = playOut([cards('KS QH'), cards('9S 5H'), cards('8D AC')], null, 0, firstPlayable);
  eq('three: go point to the last player', r.log, ['Go', 'Last card']);
  eq('three: points', r.pts, [0, 3, 1]);
  eq('three: every card is played', r.P.played.length, 6);
}
{
  let ok = true;
  for (let g = 0; g < 2000 && ok; g++) {
    const d = E.newDeck();
    const r = playOut([d.slice(0, 4), d.slice(4, 8), d.slice(8, 12)], null, g % 3, (P, p) => {
      const opts = P.left[p].filter(c => E.valOf(c) + P.count <= 31);
      return opts[Math.floor(Math.random() * opts.length)];
    });
    if (r.P.played.length !== 12) ok = false;
  }
  eq('three: 2000 random play-outs finish cleanly', ok, true);
}
{
  const best = E.cpuDiscard(cards('5S 5H JD KC 9H'), false);
  eq('three: discards one of five', [best.toss.length, best.keep.length], [1, 4]);
  eq('three: keeps both fives', best.keep.filter(c => E.rankOf(c) === 5).length, 2);
  // Two computers peg against random play without breaking the rules.
  let ok = true;
  for (let g = 0; g < 300 && ok; g++) {
    const d = E.newDeck(), starter = d[15];
    const hs = [d.slice(0, 4), E.cpuDiscard(d.slice(4, 9), g % 3 === 1).keep, E.cpuDiscard(d.slice(9, 14), g % 3 === 2).keep];
    const r = playOut(hs, null, g % 3, (P, p) => {
      if (p) return E.cpuPeg(P, [starter], p);
      const opts = P.left[p].filter(c => E.valOf(c) + P.count <= 31);
      return opts[Math.floor(Math.random() * opts.length)];
    });
    if (r.P.played.length !== 12) ok = false;
  }
  eq('three: computers peg 300 hands cleanly', ok, true);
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

// ── The PHP copy in api.php agrees ──
{
  const api = readFileSync(join(here, '..', 'api.php'), 'utf8');
  const pm = api.match(/\/\/ CR-ENGINE:START\n([\s\S]*?)\/\/ CR-ENGINE:END/);
  let php = true;
  try { execFileSync('php', ['-v'], { stdio: 'ignore' }); } catch { php = false; }
  if (!pm) eq('api.php has a CR-ENGINE block', false, true);
  else if (!php) console.log('skip: php not installed, PHP engine not compared');
  else {
    // Random counted hands, pegging sequences, and whole pegging play-outs
    // with the moves logged, so PHP can replay them and score each step.
    const hands = [], seqs = [], outs = [];
    for (let i = 0; i < 3000; i++) {
      const d = E.newDeck();
      hands.push({ hand: d.slice(0, 4), starter: d[4], crib: i % 3 === 0 });
      const seq = [];
      for (const c of d) { if (E.sumVal(seq) + E.valOf(c) > 31 || seq.length >= 8) break; seq.push(c); }
      // Repeated ranks make pairs; force some by reusing ranks often.
      seqs.push(i % 2 ? seq : seq.map((c, k) => k % 2 ? (c % 13) + 13 * ((Math.floor(c / 13) + 1) % 4) : c).filter((c, k, a) => a.indexOf(c) === k && E.sumVal(a.slice(0, k + 1)) <= 31));
    }
    // Half of them three-handed, as online games for three are.
    for (let g = 0; g < 2000; g++) {
      const d = E.newDeck(), three = g % 2 === 1, pone = g % (three ? 3 : 2);
      const h = three ? [d.slice(0, 4), d.slice(4, 8), d.slice(8, 12)] : [d.slice(0, 4), d.slice(4, 8)];
      const P = E.pegStart(h, pone);
      const log = [];
      for (let guard = 0; guard < 100; guard++) {
        const need = E.pegNeeds(P);
        if (need.kind === 'end') { log.push({ k: 'end', a: E.pegEndAward(P) }); break; }
        if (need.kind === 'play') {
          const opts = P.left[need.p].filter(c => E.valOf(c) + P.count <= 31);
          const c = opts[Math.floor(Math.random() * opts.length)];
          log.push({ k: 'play', p: need.p, c, pts: E.pegPlay(P, need.p, c).total });
        } else if (need.kind === 'go' || need.kind === 'pass') { log.push({ k: need.kind, p: need.p }); E.pegGo(P, need.p); }
        else { log.push({ k: 'reset', p: need.p, a: E.pegResetAward(P) }); E.pegClear(P); }
      }
      outs.push({ h, pone, log });
    }
    const script = pm[1] + `
      $in = json_decode(stream_get_contents(STDIN), true);
      $r = ['hands' => [], 'seqs' => [], 'outs' => []];
      foreach ($in['hands'] as $h) $r['hands'][] = crScoreHand($h['hand'], $h['starter'], $h['crib']);
      foreach ($in['seqs'] as $s) $r['seqs'][] = $s ? crPegScore($s) : null;
      foreach ($in['outs'] as $o) {
        $P = crPegStart($o['h'], $o['pone']); $bad = null;
        foreach ($o['log'] as $i => $st) {
          $need = crPegNeeds($P);
          if ($need['kind'] !== $st['k'] || ($need['p'] ?? null) !== ($st['p'] ?? null)) { $bad = "step $i: $need[kind]"; break; }
          if ($st['k'] === 'play') { if (crPegPlay($P, $st['p'], $st['c'])['total'] !== $st['pts']) { $bad = "step $i: points"; break; } }
          elseif ($st['k'] === 'go' || $st['k'] === 'pass') crPegGo($P, $st['p']);
          elseif ($st['k'] === 'reset') { if (crPegResetAward($P) != ($st['a'] ? ['p' => $st['a']['p'], 'pts' => 1] : null)) { $bad = "step $i: go point"; break; } crPegClear($P); }
        }
        $r['outs'][] = $bad;
      }
      echo json_encode($r);`;
    const out = JSON.parse(execFileSync('php', ['-r', script], { input: JSON.stringify({ hands, seqs, outs }), maxBuffer: 1 << 26 }).toString());
    const handBad = hands.findIndex((h, i) => JSON.stringify(E.scoreHand(h.hand, h.starter, h.crib)) !== JSON.stringify(out.hands[i]));
    eq('PHP counts 3000 hands the same', handBad < 0 ? 'same' : { case: hands[handBad], php: out.hands[handBad] }, 'same');
    const seqBad = seqs.findIndex((s, i) => s.length && JSON.stringify(E.pegScore(s)) !== JSON.stringify(out.seqs[i]));
    eq('PHP scores 3000 pegging plays the same', seqBad < 0 ? 'same' : { seq: seqs[seqBad], php: out.seqs[seqBad] }, 'same');
    const outBad = out.outs.findIndex(x => x !== null);
    eq('PHP replays 2000 pegging play-outs (two and three players) the same', outBad < 0 ? 'same' : out.outs[outBad], 'same');
    // The hand-picked cases above, through PHP too.
    const fixed = [['5H 5D 5C JS', '5S', false], ['3S 3H 4D 4C', '5S', false], ['2H 4H 6H 8H', 'KS', true], ['2H 4H 6H 8H', 'KH', true], ['JS 2H 7D 9C', 'KS', false]];
    const fx = JSON.parse(execFileSync('php', ['-r', pm[1] + `echo json_encode(array_map(fn($h) => crScoreHand($h[0], $h[1], $h[2])['total'], json_decode(stream_get_contents(STDIN), true)));`],
      { input: JSON.stringify(fixed.map(([h, s, c]) => [cards(h), card(s), c])) }).toString());
    eq('PHP fixed hands', fx, [29, 20, 0, 5, 1]);
  }
}

// ── Turn notifications: PHP's web-push encryption and signing ──
// api.php encrypts each push (RFC 8291) and signs it (VAPID, RFC 8292) with
// openssl by hand, so check both against Node's own crypto: decrypt what PHP
// encrypted, and verify the JWT it signed.
{
  const api = readFileSync(join(here, '..', 'api.php'), 'utf8');
  const pm = api.match(/\/\/ CR-PUSH:START\n([\s\S]*?)\/\/ CR-PUSH:END/);
  let php = true;
  try { execFileSync('php', ['-v'], { stdio: 'ignore' }); } catch { php = false; }
  if (!pm) eq('api.php has a CR-PUSH block', false, true);
  else if (!php) console.log('skip: php not installed, push encryption not checked');
  else {
    const crypto = await import('node:crypto');
    const b64u = b => Buffer.from(b).toString('base64url');
    // A browser's subscription keys.
    const ua = crypto.createECDH('prime256v1'); ua.generateKeys();
    const auth = crypto.randomBytes(16);
    const payload = JSON.stringify({ title: 'Cribbage', body: 'Bob played 7♥: fifteen for 2. Your turn.' });
    const out = JSON.parse(execFileSync('php', ['-r', pm[1] + `
      $in = json_decode(stream_get_contents(STDIN), true);
      $k = crP256New(); openssl_pkey_export($k, $pem);
      echo json_encode([
        'body' => base64_encode(crPushEncrypt($in['payload'], $in['p256dh'], $in['auth'])),
        'jwt' => crVapidJwt($pem, 'https://fcm.googleapis.com', 'https://davenn.com', 1700000000),
        'pub' => crB64u(crP256Raw($k)),
        'hosts' => array_map('crPushHostOk', $in['hosts']),
      ]);`], { input: JSON.stringify({ payload, p256dh: b64u(ua.getPublicKey()), auth: b64u(auth),
        hosts: ['https://fcm.googleapis.com/fcm/send/abc', 'https://web.push.apple.com/x', 'https://updates.push.services.mozilla.com/wpush/v2/x',
                'http://fcm.googleapis.com/x', 'https://evil.example/x', 'https://fcm.googleapis.com:8443/x', 'https://fcm.googleapis.com.evil.example/x', 'https://localhost/x'] }) }).toString());

    // Decrypt as a browser would (RFC 8291 / 8188).
    const body = Buffer.from(out.body, 'base64');
    const salt = body.subarray(0, 16), idlen = body[20], asPub = body.subarray(21, 21 + idlen), ct = body.subarray(21 + idlen);
    const shared = ua.computeSecret(asPub);
    const hkdf = (ikm, salt, info, len) => Buffer.from(crypto.hkdfSync('sha256', ikm, salt, info, len));
    const ikm = hkdf(shared, auth, Buffer.concat([Buffer.from('WebPush: info\0'), ua.getPublicKey(), asPub]), 32);
    const cek = hkdf(ikm, salt, Buffer.from('Content-Encoding: aes128gcm\0'), 16);
    const nonce = hkdf(ikm, salt, Buffer.from('Content-Encoding: nonce\0'), 12);
    let plain = null;
    try {
      const d = crypto.createDecipheriv('aes-128-gcm', cek, nonce);
      d.setAuthTag(ct.subarray(ct.length - 16));
      plain = Buffer.concat([d.update(ct.subarray(0, ct.length - 16)), d.final()]);
    } catch (e) { plain = Buffer.from('decrypt failed: ' + e.message); }
    eq('push record size and key id', [body.readUInt32BE(16), idlen], [4096, 65]);
    eq('push payload decrypts', plain.subarray(0, -1).toString(), payload);
    eq('push payload ends with the last-record delimiter', plain[plain.length - 1], 2);

    // Verify the VAPID JWT with the public key PHP reported.
    const [h, c, sig] = out.jwt.split('.');
    const pub = crypto.createPublicKey({ key: { kty: 'EC', crv: 'P-256', x: b64u(Buffer.from(out.pub, 'base64url').subarray(1, 33)), y: b64u(Buffer.from(out.pub, 'base64url').subarray(33)) }, format: 'jwk' });
    const ok = crypto.verify('sha256', Buffer.from(h + '.' + c), { key: pub, dsaEncoding: 'ieee-p1363' }, Buffer.from(sig, 'base64url'));
    eq('VAPID JWT verifies', ok, true);
    eq('VAPID JWT claims', JSON.parse(Buffer.from(c, 'base64url')), { aud: 'https://fcm.googleapis.com', exp: 1700000000 + 43200, sub: 'https://davenn.com' });
    eq('only known push services are allowed', out.hosts, [true, true, true, false, false, false, false, false]);
  }
}

console.log(`${passes} passed, ${fails} failed`);
process.exit(fails ? 1 : 0);
