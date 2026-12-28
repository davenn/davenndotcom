// Tests the Sheepshead rules engine in api.php: the block between
// SH-ENGINE:START and SH-ENGINE:END, read straight out of the file so the
// tests always run against what is deployed. Needs php on the PATH.
//
//   node tools/test-sheepshead.mjs
//
// Plays thousands of all-bot hands at 4, 5 and 6 players and checks every
// hand: each move legal, 120 points accounted for, money that sums to zero
// and pays what the house rules say. Then checks the rules one at a time on
// hands set up by hand: following suit, the forced pick and the jack call,
// the 6-handed blind and dice, buried points, schneider and reinert, and the
// 4-handed jacks.
//
// Exits 1 on any failure.
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const api = readFileSync(join(here, '..', 'api.php'), 'utf8');
const m = api.match(/\/\/ SH-ENGINE:START\n([\s\S]*?)\/\/ SH-ENGINE:END/);
if (!m) { console.error('No SH-ENGINE block in api.php'); process.exit(1); }
try { execFileSync('php', ['-v'], { stdio: 'ignore' }); } catch { console.error('php is not installed'); process.exit(1); }

function php(code, input = {}) {
  try {
    return JSON.parse(execFileSync('php', ['-r', m[1] + '$IN = json_decode(stream_get_contents(STDIN), true);\n' + code],
      { input: JSON.stringify(input), maxBuffer: 1 << 26, stdio: ['pipe', 'pipe', 'pipe'] }).toString());
  } catch (e) {
    console.log('PHP failed:\n' + (e.stderr ? e.stderr.toString() : e.message));
    process.exit(1);
  }
}

let fails = 0, passes = 0;
function eq(name, got, want) {
  if (JSON.stringify(got) === JSON.stringify(want)) { passes++; return; }
  fails++;
  console.log(`FAIL ${name}\n  got  ${JSON.stringify(got)}\n  want ${JSON.stringify(want)}`);
}

// Helpers shared by the PHP below: a started game of n bots, and a driver
// that lets the bots play until the hand is counted.
const HELP = `
function game(int $n): array {
    $S = shNewState('Host', 'x', $n);
    $S['seats'][0]['bot'] = true;
    shStart($S);
    return $S;
}
function playOut(array &$S, array &$errs): void {
    for ($g = 0; $g < 200 && $S['phase'] !== 'done'; $g++) {
        $d = shBotDue($S);
        if (!$d) { $errs[] = 'stuck in ' . $S['phase']; return; }
        $mv = shBotMove($S, $d[0], $d[1]);
        if ($mv['move'] === 'play' && !in_array($mv['card'], shLegal($S['hands'][$d[0]], $S['trick']), true)) $errs[] = 'bot chose an illegal card';
        $e = shMove($S, $d[0], $mv);
        if ($e !== null) { $errs[] = "$d[1]: $e"; return; }
    }
}
`;

// ── Thousands of bot hands ──
{
  const out = php(HELP + `
    $r = [];
    foreach ([4, 5, 6] as $n) {
        $errs = []; $hands = 0; $pickWins = 0; $picks = 0; $mults = [0, 0, 0, 0]; $alone = 0; $lone4 = 0;
        for ($g = 0; $g < 150; $g++) {
            $S = game($n);
            for ($h = 0; $h < 12; $h++) {
                $start = array_column($S['seats'], 'bal');
                if (array_sum(array_map('count', $S['hands'])) + count($S['blind']) !== ($n === 6 ? 33 : 32)) $errs[] = 'deal lost cards';
                playOut($S, $errs);
                if ($S['phase'] !== 'done') break;
                $hands++;
                $R = $S['res'];
                $total = array_sum($S['won']) + array_sum(array_map(fn($b) => $b ? shHandPts($b) : 0, $S['buried']));
                if ($total !== 120) $errs[] = "points total $total";
                if (array_sum($R['delta']) !== 0) $errs[] = 'money does not sum to zero';
                foreach ($S['seats'] as $i => $p) if ($p['bal'] !== $start[$i] + $R['delta'][$i]) $errs[] = 'balance not moved by delta';
                foreach ($S['hands'] as $hh) if ($hh) $errs[] = 'cards left over';
                $mults[$R['mult']]++;
                // The payout, worked out again from the rules.
                $u = 25 * $R['mult']; $s = $R['win'] ? 1 : -1;
                $want = array_fill(0, $n, 0);
                if ($n === 4) {
                    $lone = count($R['side']) === 1; if ($lone) $lone4++;
                    foreach (range(0, 3) as $i) $want[$i] = in_array($i, $R['side'], true) ? $s * $u * ($lone ? 3 : 1) : -$s * $u;
                } else {
                    $picks++; if ($R['win']) $pickWins++;
                    if ($R['alone']) { $alone++; foreach (range(0, $n - 1) as $i) $want[$i] = $i === $R['picker'] ? $s * $u * ($n - 1) : -$s * $u; }
                    else foreach (range(0, $n - 1) as $i) $want[$i] = $i === $R['picker'] ? $s * $u * ($n - 3) : ($i === $R['partner'] ? $s * $u : -$s * $u);
                }
                if ($want !== $R['delta']) $errs[] = 'payout ' . json_encode($R['delta']) . ' want ' . json_encode($want);
                $lose = $R['win'] ? 120 - $R['pts'] : $R['pts'];
                $wm = $R['push'] ? 0 : ($lose === 0 ? 3 : ($lose < 30 ? 2 : 1));
                if ($wm !== $R['mult']) $errs[] = "multiplier $R[mult] for losing side on $lose";
                shNextHand($S);
            }
        }
        $r[$n] = ['errs' => array_slice(array_unique($errs), 0, 5), 'hands' => $hands, 'pickRate' => $picks ? $pickWins / $picks : null,
                  'mults' => $mults, 'alone' => $alone, 'lone4' => $lone4];
    }
    echo json_encode($r);`);
  for (const n of [4, 5, 6]) {
    const o = out[n];
    eq(`${n}-handed: 1800 bot hands play with no errors`, o.errs, []);
    eq(`${n}-handed: every hand finished`, o.hands, 1800);
    // 6-handed pickers take the blind unseen and get a partner by die roll,
    // so about half is as well as they do; 5-handed pickers should do better.
    if (n === 5) eq(`5-handed: bot pickers win more than half (${(o.pickRate * 100).toFixed(0)}%)`, o.pickRate > 0.5, true);
    if (n === 6) eq(`6-handed: bot pickers win more than 45% (${(o.pickRate * 100).toFixed(0)}%)`, o.pickRate > 0.45, true);
    eq(`${n}-handed: schneider and reinert both happen`, o.mults[2] > 0 && o.mults[3] > 0, true);
    console.log(`  ${n}-handed: multipliers ${JSON.stringify(o.mults)}${n > 4 ? `, picker wins ${(o.pickRate * 100).toFixed(0)}%` : ""}${n === 5 ? `, alone ${o.alone}` : ''}${n === 4 ? `, lone ${o.lone4}` : ''}`);
  }
}

// ── Following suit and trump order ──
{
  const out = php(`echo json_encode([
    'legal' => shLegal(['QC', 'AH', '7H', 'TC', '8D'], [[0, 'KH']]),
    'trumpLed' => shLegal(['QC', 'AH', 'JD', 'TC'], [[0, '7D']]),
    'void' => shLegal(['AS', 'TC'], [[0, 'KH']]),
    'queenIsTrump' => shLegal(['QH', 'AH'], [[0, 'KH']]),
    'best' => shTrickBest([[0, 'AH'], [1, '7D'], [2, 'TH']]),
    'bestFail' => shTrickBest([[0, '9S'], [1, 'AH'], [2, 'TS']]),
    'joker' => shTrickBest([[0, 'QC'], [1, 'ZZ'], [2, 'JD']]),
    'order' => shSort(['7D', 'AC', 'QC', 'ZZ', 'JD', 'AD', 'TD', 'QD', '9H', 'KS']),
    'pts' => array_sum(array_map('shPts', ['AC', 'TC', 'KC', 'QC', 'JC', '9C', '8C', '7C'])),
  ]);`);
  eq('must follow the fail suit led (queen of hearts is trump, not a heart)', out.legal, ['AH', '7H']);
  eq('must follow trump when trump is led', out.trumpLed, ['QC', 'JD']);
  eq('void in the suit led: anything', out.void, ['AS', 'TC']);
  eq('queen of hearts does not follow hearts', out.queenIsTrump, ['AH']);
  eq('the lowest trump beats the led ace', out.best, [1, '7D']);
  eq('off-suit ace does not win', out.bestFail, [2, 'TS']);
  eq('the joker beats the queen of clubs', out.joker, [1, 'ZZ']);
  eq('hand order: trump high to low, then clubs, hearts, spades', out.order, ['ZZ', 'QC', 'QD', 'JD', 'AD', 'TD', '7D', 'AC', '9H', 'KS']);
  eq('a suit is worth 30 points', out.pts, 30);
}

// ── 5-handed: the forced pick and the jack call ──
{
  const out = php(`
    function five(array $hands, array $blind, int $dealer): array {
        $S = shNewState('A', 'x', 5);
        foreach (['B', 'C', 'D', 'E'] as $nm) $S['seats'][] = shNewSeat($nm, 'y');
        $S['hn'] = 1; $S['dealer'] = $dealer; shDeal($S);
        $S['hands'] = $hands; $S['blind'] = $blind;
        return $S;
    }
    $hands = [['JD','AC','TC','KC','9C','8C'], ['QC','QS','QH','QD','JC','JS'], ['JH','AS','TS','KS','9S','8S'], ['AH','TH','KH','9H','8H','7H'], ['AD','TD','KD','9D','8D','7D']];
    $o = [];
    // Dealer is seat 4, so seat 0 is first to pick.
    $S = five($hands, ['7C','7S'], 4);
    $o['dealerCannotPass'] = null;
    foreach ([0, 1, 2, 3] as $i) shMove($S, $i, ['move' => 'pass']);
    $o['dealerCannotPass'] = shMove($S, 4, ['move' => 'pass']);
    // Voluntary pick with the jack of diamonds: alone, and secret.
    $S = five($hands, ['7C','7S'], 4);
    shMove($S, 0, ['move' => 'pick']);
    $o['voluntary'] = [$S['phase'], $S['alone'], $S['pknown'], $S['partner']];
    // Someone else picks: the holder of the jack of diamonds is the partner.
    $S = five($hands, ['7C','7S'], 4);
    shMove($S, 0, ['move' => 'pass']); shMove($S, 1, ['move' => 'pick']);
    $o['partner'] = [$S['phase'], $S['partner'], $S['pknown'], count($S['hands'][1])];
    // Forced pick with the jack of diamonds in hand: call phase, next jack he lacks.
    $h2 = $hands; [$h2[0], $h2[4]] = [$h2[4], $h2[0]];          // dealer (4) now holds the J♦
    $S = five($h2, ['7C','7S'], 4);
    foreach ([0, 1, 2, 3] as $i) shMove($S, $i, ['move' => 'pass']);
    shMove($S, 4, ['move' => 'pick']);
    $o['forcedPhase'] = [$S['phase'], shCallJack($S['hands'][4])];
    shMove($S, 4, ['move' => 'call']);
    $o['called'] = [$S['pcard'], $S['partner'], $S['pknown'], $S['phase']];
    // Forced, J♦ picked up in the blind, holding J♥ too: calls spades.
    $h3 = $hands; $h3[4] = ['JH','AD','TD','KD','9D','8D']; $h3[2] = ['7D','AS','TS','KS','9S','8S'];
    $S = five($h3, ['JD','7C'], 4);
    foreach ([0, 1, 2, 3] as $i) shMove($S, $i, ['move' => 'pass']);
    // seat 0 holds JD in $hands; move it so the blind's JD is the only one
    $S['hands'][0][0] = '7S';
    shMove($S, 4, ['move' => 'pick']);
    $o['blindJack'] = [$S['phase'], shCallJack($S['hands'][4])];
    shMove($S, 4, ['move' => 'call', 'alone' => true]);
    $o['forcedAlone'] = [$S['alone'], $S['pknown'], $S['pcard']];
    // Bury: two cards, then play starts left of the dealer.
    $o['buryOne'] = shMove($S, 4, ['move' => 'bury', 'cards' => ['8D']]);
    $o['buryTwo'] = shMove($S, 4, ['move' => 'bury', 'cards' => ['8D', '9D']]);
    $o['afterBury'] = [$S['phase'], $S['turn'], count($S['hands'][4])];
    $o['notYourTurn'] = shMove($S, 2, ['move' => 'play', 'card' => 'AS']);
    echo json_encode($o);`);
  eq('the dealer cannot pass once everyone has', out.dealerCannotPass, 'Everyone passed, so the dealer has to pick.');
  eq('picking with the J♦: alone, kept secret', out.voluntary, ['bury', true, false, null]);
  eq('the J♦ holder is the partner, kept secret; picker has 8 cards', out.partner, ['bury', 0, false, 8]);
  eq('forced pick holding the J♦: may call the J♥', out.forcedPhase, ['call', 'JH']);
  eq('calling the J♥: its holder is the partner, kept secret', out.called, ['JH', 2, false, 'bury']);
  eq('forced, J♦ from the blind, holding the J♥: calls the J♠', out.blindJack, ['call', 'JS']);
  eq('going alone on a forced pick is announced', out.forcedAlone, [true, true, null]);
  eq('must bury exactly two', out.buryOne, 'Bury 2 cards.');
  eq('burying two starts play left of the dealer', [out.buryTwo, ...out.afterBury], [null, 'play', 0, 6]);
  eq('only the player whose turn it is may play', out.notYourTurn, 'It isn’t your move.');
}

// ── 6-handed: the blind and the dice ──
{
  const out = php(HELP + `
    $o = ['counts' => [], 'seats' => array_fill(0, 6, 0), 'onPicker' => 0];
    for ($k = 0; $k < 6000; $k++) {
        $S = game(6);
        $S['dealer'] = 5; $S['pickTurn'] = 0;
        $picker = $k % 2 ? 2 : 0;                       // sometimes the dealer's left picks
        for ($i = 0; $i < $picker; $i++) shMove($S, $i, ['move' => 'pass']);
        shMove($S, $picker, ['move' => 'pick']);
        if ($k === 0) $o['take'] = shMove($S, $picker, ['move' => 'take', 'at' => [0]]);
        shMove($S, $picker, ['move' => 'take', 'at' => [0, 1]]);
        if ($k === 0) $o['counts'] = [count($S['hands'][$picker]), count($S['hands'][$picker + 1]), $S['next']];
        shMove($S, $picker, ['move' => 'roll']);
        $r = $S['dice']; $p = $S['partner'];
        $want = ($picker + ($r === 6 ? 1 : $r)) % 6;
        if ($p !== $want) $o['wrong'] = [$r, $p, $want, $picker];
        if ($picker === 0) $o['seats'][$p]++;
        if ($k === 1) {
            $o['buryPicker'] = shMove($S, $picker, ['move' => 'bury', 'cards' => array_slice($S['hands'][$picker], 0, 2)]);
            $o['midBury'] = $S['phase'];
            $o['buryNext'] = shMove($S, $picker + 1, ['move' => 'bury', 'cards' => array_slice($S['hands'][$picker + 1], 0, 1)]);
            $o['afterBury'] = [$S['phase'], array_map('count', $S['hands'])];
        }
    }
    echo json_encode($o);`);
  eq('the picker takes exactly two of the three', out.take, 'Take two cards from the blind.');
  eq('the picker has 7 cards and the player on their left 6', out.counts, [7, 6, 1]);
  eq('every roll lands where the rule says', out.wrong, undefined);
  // Picker at seat 0, dealer 5: the count starts from the picker, so rolls
  // of 1 and 6 both land on seat 1, a third of the rolls.
  const s = out.seats, tot = s.reduce((a, b) => a + b, 0);
  eq('never the picker', s[0], 0);
  eq('the seat left of the picker gets about a third of the rolls', Math.abs(s[1] / tot - 1 / 3) < 0.04, true);
  eq('seats 2-5, the dealer too, get about a sixth each', [2, 3, 4, 5].every(i => Math.abs(s[i] / tot - 1 / 6) < 0.03), true);
  eq('6-handed bury: both must bury before play', [out.buryPicker, out.midBury, out.buryNext], [null, 'bury', null]);
  eq('after burying everyone has 5 cards', out.afterBury, ['play', [5, 5, 5, 5, 5, 5]]);
}

// ── Scoring: buried points, schneider, reinert, 4-handed jacks ──
{
  const out = php(`
    // A counted hand from won points and tricks, skipping the play.
    function counted(int $n, ?int $picker, ?int $partner, array $won, array $tk, array $buried = [], array $jacks = []): array {
        $S = shNewState('A', 'x', $n);
        for ($i = 1; $i < $n; $i++) $S['seats'][] = shNewSeat("P$i", 'y');
        $S['hn'] = 1; shDeal($S);
        $S['picker'] = $picker; $S['partner'] = $partner; $S['won'] = $won; $S['tk'] = $tk; $S['jacks'] = $jacks;
        $S['buried'] = array_replace(array_fill(0, $n, null), $buried);
        shScore($S);
        return [$S['res']['pts'], $S['res']['win'], $S['res']['mult'], $S['res']['delta']];
    }
    echo json_encode([
      'plain'      => counted(5, 0, 1, [40, 30, 20, 20, 0], [2, 2, 1, 1, 0], [0 => ['8C', '7C']]),
      'defWin'     => counted(5, 0, 1, [30, 20, 40, 30, 0], [2, 1, 2, 1, 0], [0 => ['8C', '7C']]),
      'buryCounts' => counted(5, 0, 1, [55, 0, 30, 25, 0], [1, 0, 3, 2, 0], [0 => ['TC', '7C']]),
      'buryLost'   => counted(5, 0, 1, [0, 0, 60, 50, 0], [0, 0, 3, 3, 0], [0 => ['TC', '7C']]),
      'schneider'  => counted(5, 0, 1, [60, 31, 29, 0, 0], [3, 1, 2, 0, 0]),
      'justOut'    => counted(5, 0, 1, [60, 30, 30, 0, 0], [3, 1, 2, 0, 0]),
      'reinert'    => counted(5, 0, 1, [80, 40, 0, 0, 0], [4, 2, 0, 0, 0]),
      'alone'      => counted(5, 0, null, [70, 20, 20, 10, 0], [3, 1, 1, 1, 0]),
      'alonePicked'=> counted(5, 0, null, [20, 40, 40, 20, 0], [1, 2, 2, 1, 0]),
      'six'        => counted(6, 0, 3, [40, 0, 20, 30, 20, 10], [2, 0, 1, 1, 0, 1], [0 => ['8C', '7C'], 1 => ['9H']]),
      'sixNextBury'=> counted(6, 0, 3, [40, 0, 20, 15, 20, 15], [2, 1, 1, 1, 0, 0], [0 => ['8C', '7C'], 1 => ['TH']]),
      'four'       => counted(4, null, null, [40, 30, 30, 20], [2, 3, 2, 1], [], [0, 2, 1, 3]),
      'fourLone'   => counted(4, null, null, [70, 10, 20, 20], [4, 1, 2, 1], [], [0, 0, 1, 3]),
      'fourPush'   => counted(4, null, null, [30, 30, 30, 30], [2, 2, 2, 2], [], [0, 1, 2, 3]),
    ]);`);
  eq('picker and partner win 70-50: picker +50¢, partner +25¢, defenders -25¢', out.plain, [70, true, 1, [50, 25, -25, -25, -25]]);
  eq('picker side on 50 loses: picker pays 50¢, partner 25¢', out.defWin, [50, false, 1, [-50, -25, 25, 25, 25]]);
  eq('buried points count once the picker takes a trick', out.buryCounts, [65, true, 1, [50, 25, -25, -25, -25]]);
  eq('no trick: buried points go to the defenders, reinert', out.buryLost, [0, false, 3, [-150, -75, 75, 75, 75]]);
  eq('losers on 29: schneider pays double', out.schneider, [91, true, 2, [100, 50, -50, -50, -50]]);
  eq('losers on 30 are out of schneider', out.justOut, [90, true, 1, [50, 25, -25, -25, -25]]);
  eq('losers on 0: reinert pays triple', out.reinert, [120, true, 3, [150, 75, -75, -75, -75]]);
  eq('alone and winning: the picker takes every payout', out.alone, [70, true, 1, [100, -25, -25, -25, -25]]);
  eq('alone and losing: the picker pays every payout', out.alonePicked, [20, false, 2, [-200, 50, 50, 50, 50]]);
  eq('6-handed: picker +75¢, partner +25¢, four defenders -25¢', out.six, [70, true, 1, [75, -25, -25, 25, -25, -25]]);
  eq('6-handed: the next player’s buried card counts for their side', out.sixNextBury, [55, false, 1, [-75, 25, 25, -25, 25, 25]]);
  eq('4-handed: first two jacks are partners, each loser pays one', out.four, [70, true, 1, [25, -25, 25, -25]]);
  eq('4-handed: one player plays both jacks and is alone', out.fourLone, [70, true, 1, [75, -25, -25, -25]]);
  eq('4-handed: 60-60 is a push', out.fourPush, [60, false, 0, [0, 0, 0, 0]]);
}

// ── Seats: leaving, bots, buying back in ──
{
  const out = php(`
    $S = shNewState('A', 'a', 5);
    $S['seats'][] = shNewSeat('B', 'b');
    $o = [];
    $o['tooFew'] = shMove($S, 0, ['move' => 'players', 'n' => 3]);
    $o['notHost'] = shMove($S, 1, ['move' => 'start']);
    shMove($S, 0, ['move' => 'players', 'n' => 6]);
    shMove($S, 0, ['move' => 'start']);
    $o['seats'] = [count($S['seats']), count(array_filter($S['seats'], fn($p) => $p['bot'])), $S['phase']];
    shMove($S, 1, ['move' => 'buyin']);
    $o['buy'] = [$S['seats'][1]['bal'], $S['seats'][1]['buy']];
    shMove($S, 0, ['move' => 'leave']);
    $o['afterLeave'] = [$S['seats'][0]['bot'], $S['host'], $S['phase']];
    shMove($S, 1, ['move' => 'leave']);
    $o['allGone'] = $S['phase'];
    echo json_encode($o);`);
  eq('cannot set fewer than 4 players', out.tooFew, 'Sheepshead here is for 4, 5 or 6 players.');
  eq('only the host starts', out.notHost, 'Only the host can start the game.');
  eq('starting fills the empty seats with bots', out.seats, [6, 4, 'pick']);
  eq('buying back in adds $3 and counts it', out.buy, [600, 1]);
  eq('the host leaving hands the seat to a bot and hosting to the next person', out.afterLeave, [true, 1, 'pick']);
  eq('the last person leaving ends the game', out.allGone, 'ended');
}

console.log(`${passes} passed, ${fails} failed`);
process.exit(fails ? 1 : 0);
