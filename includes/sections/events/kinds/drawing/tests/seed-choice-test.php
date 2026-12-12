<?php
/**
 * Kind "Random drawing": where the seed comes from, through the owner's
 * REAL screen (core's handler, the fields posted as the screen names them,
 * k[...]) and the owner's decisions 2 to 5 and 12 end to end; and the old
 * wheel's "Bob, 2".
 *
 *   1. "Let the site make it" with seed pieces or a typed seed filled in is
 *      refused at Save, in one plain sentence, and nothing is written (a
 *      how line or a forum link alone is the owner's own words about the
 *      site's seed and is saved)
 *   2. … and at Draw (settings saved before this rule), nothing started
 *   3. decision 12: no seed field shows by default; decisions 2 to 5: each
 *      source ends in a record that says honestly where the seed came from,
 *      and never "made by the site" beside the owner's own how line
 *   4. "Name, 2" is saved as "Name x2" (what the Draw Check page reads),
 *      the notice says so, and it draws as two tickets
 *
 * Run from the plugin root:  php includes/sections/events/kinds/drawing/tests/seed-choice-test.php
 */

require_once __DIR__ . '/screen.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;
use FisHotel\Misc\Sections\Events\Kinds\Drawing\Seeded;

$k = Registry::kinds()['drawing'];
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', new DateTimeZone( 'America/Chicago' ) ) );

/** Press an act button on the screen. */
function fh_sc_act( $cid, $do, array $fields = array() ) {
	return fh_ks_post( array_merge( array( 'todo' => 'act', 'contest' => $cid, 'event' => Contest_Store::contest( $cid )['event'], 'do' => $do ), $fields ) );
}
/** Draw, then finish with an order the server accepts (the tickets reversed). */
function fh_sc_draw_finish( $cid ) {
	$in = Contest_Store::read( Contest_Store::IN . $cid );
	$r  = fh_sc_act( $cid, 'draw', array( 'browser_tickets' => wp_json_encode( Seeded::tickets( Seeded::entrants( $in['entries_text'] ) ) ) ) );
	$st = Contest_Store::state( $cid, Clock::now() );
	if ( empty( $st['commit'] ) ) {
		return array( $r, null );
	}
	$order  = array_reverse( $st['commit']['tickets'] );
	$ranked = array_values( array_unique( $order ) );
	$f      = fh_sc_act( $cid, 'finish', array( 'payload' => wp_json_encode( array( 'seed' => $st['commit']['seed'], 'drawName' => $st['commit']['draw_name'], 'n' => 1, 'entries_text' => $st['commit']['entries_text'], 'order' => $order, 'ranked' => $ranked ) ) ) );
	return array( $r, $f );
}
/** The visitor's view and the record under the reveal. */
function fh_sc_public( $cid ) {
	global $k;
	$c = Contest_Store::contest( $cid );
	$v = View::build( $c, Contest_Store::event( $c['event'] ), Contest_Store::state( $cid, Clock::now() ), Clock::now() );
	return array( $v, $k->record_html( $c, $v ) );
}

echo "1. \"The site makes it\" beside a filled box: refused at Save\n";
$cid = fh_ks_drawing();
foreach ( array(
	'seed pieces'  => array( array( 'pieces' => "GobyGal | K7Q2\nReefRat | 88\nKelpBo | 5Z", 'seed_how' => 'Five members each posted a piece in the thread' ), 'the seed pieces box is filled in. It would not be used' ),
	'a typed seed' => array( array( 'typed_seed' => 'Lottery 01-07-31: 05 18 22 41 63' ), 'the typed seed box is filled in. It would not be used' ),
) as $fh_label => $fh_case ) {
	$fh_before = Contest_Store::raw( Contest_Store::DEFS );
	$fh_r      = fh_ks_post( fh_ks_save_fields( $cid, array_merge( array( 'seed_from' => 'site' ), $fh_case[0] ) ) );
	check(
		$fh_label . ' with "Let the site make it" ticked: refused in a sentence naming it, nothing written',
		! $fh_r['ok'] && false !== strpos( $fh_r['text'], '"Let the site make it when I press Draw" is chosen, but under "Use my own seed" ' . $fh_case[1] . ', and the record would say the site made the seed.' ) && false !== strpos( $fh_r['text'], 'Choose "Seed pieces from members" or "One seed I type", or empty that box.' ) && $fh_before === Contest_Store::raw( Contest_Store::DEFS ),
		$fh_r['text']
	);
}
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'site', 'pieces' => 'GobyGal | K7Q2', 'typed_seed' => 'K7Q2' ) ) );
check( 'both boxes filled: both named in the one sentence', false !== strpos( $fh_r['text'], 'but under "Use my own seed" the seed pieces box and the typed seed box are filled in. They would not be used' ), $fh_r['text'] );
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'site', 'seed_how' => 'Made by the site when Draw was pressed on the live stream', 'seed_link' => 'https://forum.test/t/9' ) ) );
check( 'a how line and a link alone with the site\'s seed: the owner\'s own words, saved', $fh_r['ok'], $fh_r['text'] );
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'site' ) ) );
check( 'the site\'s seed with every seed box empty: saved', $fh_r['ok'], $fh_r['text'] );
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'pieces', 'pieces' => 'GobyGal | K7Q2', 'seed_how' => 'Asked in the thread' ) ) );
check( 'the pieces chosen with the pieces typed: saved', $fh_r['ok'] && 'pieces' === Contest_Store::contest( $cid )['settings']['seed_from'], $fh_r['text'] );

echo "2. … and at Draw\n";
$cid = fh_ks_drawing( array( 'seed_from' => 'site', 'pieces' => 'GobyGal | K7Q2', 'typed_seed' => 'K7Q2', 'seed_how' => 'Five members each posted a piece' ) );
$fh_r = fh_sc_act( $cid, 'draw', array( 'browser_tickets' => wp_json_encode( array( 'Ann', 'Bob', 'Bob', 'Cy' ) ) ) );
check( 'settings saved before this rule (site + pieces + a typed seed): Draw refused, the sentence, nothing started', ! $fh_r['ok'] && false !== strpos( $fh_r['text'], 'but under "Use my own seed" the seed pieces box and the typed seed box are filled in.' ) && false !== strpos( $fh_r['text'], 'Nothing was started.' ) && null === Contest_Store::raw( Contest_Store::COMMIT . $cid ), $fh_r['text'] );
check( 'Seeded::seed_problem() says the same', '' !== Seeded::seed_problem( array( 'seed_from' => 'site', 'typed_seed' => 'X' ) ) && '' === Seeded::seed_problem( array( 'seed_from' => 'site', 'seed_how' => 'h' ) ) && '' === Seeded::seed_problem( array( 'seed_from' => 'typed', 'seed' => 'X', 'seed_how' => 'h' ) ) );

echo "3. The owner's decisions 2 to 5 and 12, end to end\n";
$cid  = fh_ks_drawing();
$fh_s = fh_ks_screen( $cid );
check( 'decision 12: by default the seed fields sit closed behind the one "Use my own seed" link, the site\'s seed ticked', 1 === preg_match( '#<button type="button" class="button-link fhe-reveal" aria-expanded="false"[^>]*>Use my own seed</button></p><div class="fhe-hidden-until" id="[^"]+" data-fhe-open="0"><fieldset class="fhe-field"><legend class="fhe-field__label">Where the seed comes from</legend><label class="fhe-radio"><input type="radio" name="k\[seed_from\]" value="site" checked>#', $fh_s ) && 1 === substr_count( $fh_s, '>Use my own seed<' ), '' );
list( $fh_d, $fh_f ) = fh_sc_draw_finish( $cid );
list( $fh_v, $fh_h )  = fh_sc_public( $cid );
check( 'nothing entered: the site makes FH-<shop date>-<5> at Draw', $fh_d['ok'] && $fh_f['ok'] && 1 === preg_match( '/^FH-2031-01-08-[A-HJ-NP-Z2-9]{5}$/', $fh_v['result']['proof']['seed'] ), $fh_d['text'] . ' / ' . ( $fh_f ? $fh_f['text'] : '' ) );
check( '… the record: "Made by the site at the draw", no how line, no forum link', false !== strpos( $fh_h, 'Made by the site at the draw' ) && false === strpos( $fh_h, 'How the seed was made' ) && false === strpos( $fh_h, 'Forum post' ) );

$cid  = fh_ks_drawing();
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'pieces', 'pieces' => "GobyGal | K7Q2\nReefRat | 88\n| 5Z", 'seed_how' => 'Three members each posted a piece after entries closed', 'seed_link' => 'https://forum.test/t/42' ) ) );
list( $fh_d, $fh_f ) = fh_sc_draw_finish( $cid );
list( $fh_v, $fh_h )  = fh_sc_public( $cid );
check( 'seed pieces: saved on the screen, drawn, finished', $fh_r['ok'] && $fh_d['ok'] && $fh_f['ok'], $fh_r['text'] . ' / ' . $fh_d['text'] );
check( '… the seed is the pieces joined by the stated rule', 'K7Q2-88-5Z' === $fh_v['result']['proof']['seed'] );
check( '… the record: the pieces with who gave each, "Put together from pieces given by members", the rule, the how line, the link', false !== strpos( $fh_h, '<td>GobyGal</td><td><code>K7Q2</code></td>' ) && false !== strpos( $fh_h, '<td>(not named)</td><td><code>5Z</code></td>' ) && false !== strpos( $fh_h, 'Put together from pieces given by members' ) && false !== strpos( $fh_h, 'joined in the listed order with a dash' ) && false !== strpos( $fh_h, 'Three members each posted a piece after entries closed' ) && false !== strpos( $fh_h, 'href="https://forum.test/t/42"' ) );
check( '… and never "Made by the site"', false === strpos( $fh_h, 'Made by the site' ) );
check( 'decision 5: "List last saved", "Seed set" and "Drawing started", in the order they happened', false !== strpos( $fh_h, 'List last saved' ) && false !== strpos( $fh_h, 'Seed set' ) && strpos( $fh_h, 'List last saved' ) < strpos( $fh_h, 'Seed set' ) && strpos( $fh_h, 'Seed set' ) < strpos( $fh_h, 'Drawing started' ) );

$cid  = fh_ks_drawing();
$fh_r = fh_ks_post( fh_ks_save_fields( $cid, array( 'seed_from' => 'typed', 'typed_seed' => 'Lottery 01-07-31: 05 18 22 41 63' ) ) );
list( $fh_d, $fh_f ) = fh_sc_draw_finish( $cid );
list( $fh_v, $fh_h )  = fh_sc_public( $cid );
check( 'one typed seed: the seed as typed, "Entered by the shop"', $fh_r['ok'] && $fh_f['ok'] && 'Lottery 01-07-31: 05 18 22 41 63' === $fh_v['result']['proof']['seed'] && false !== strpos( $fh_h, 'Entered by the shop' ) && false === strpos( $fh_h, 'Made by the site' ), $fh_r['text'] );
check( 'decision 4: after Draw the list cannot be saved again', ! fh_sc_act( $cid, 'save_entries', array( 'entries' => "Ann\nZed" ) )['ok'] );
$fh_p = fh_sc_act( $cid, 'pick_another', array( 'reason' => 'Did not claim in 3 days' ) );
$fh_rk = Contest_Store::read( Contest_Store::RECORD . $cid );
check( '… Pick another takes the next person in the same recorded order', $fh_p['ok'] && $fh_rk['ranked'][1]['name'] === $fh_rk['lines'][1]['name'], $fh_p['text'] );

echo "4. The old wheel's \"Name, 2\"\n";
$cid  = fh_ks_drawing();
$fh_r = fh_sc_act( $cid, 'save_entries', array( 'entries' => "Ann\nTangTamer, 2\nCy,3\nDee", 'browser_tickets' => wp_json_encode( array( 'Ann', 'TangTamer', 'TangTamer', 'Cy', 'Cy', 'Cy', 'Dee' ) ) ) );
$fh_in = Contest_Store::read( Contest_Store::IN . $cid );
check( 'saved, written the way the Draw Check page reads it', $fh_r['ok'] && "Ann\nTangTamer x2\nCy x3\nDee" === $fh_in['entries_text'], $fh_r['text'] . ' ' . json_encode( $fh_in ) );
check( 'the notice says which lines were written that way', false !== strpos( $fh_r['text'], 'line 2 "TangTamer, 2" as "TangTamer x2"; line 3 "Cy,3" as "Cy x3"' ), $fh_r['text'] );
$fh_s = fh_ks_screen( $cid );
check( 'the box now holds the list as saved', false !== strpos( $fh_s, "<textarea name=\"entries\" rows=\"6\" class=\"large-text\">Ann\nTangTamer x2\nCy x3\nDee</textarea>" ) );
list( $fh_d, $fh_f ) = fh_sc_draw_finish( $cid );
list( $fh_v, $fh_h )  = fh_sc_public( $cid );
check( 'it draws as 4 people, 7 tickets; the record\'s list is the saved one', $fh_f['ok'] && 7 === $fh_v['result']['counts']['entries'] && "Ann\nTangTamer x2\nCy x3\nDee" === $fh_v['result']['proof']['entries_text'] );
$cid  = fh_ks_drawing();
$fh_r = fh_sc_act( $cid, 'save_entries', array( 'entries' => "Ann\nTangTamer, 2", 'browser_tickets' => wp_json_encode( array( 'Ann', 'TangTamer, 2' ) ) ) );
check( 'a page from before this change (it read "TangTamer, 2" as one name): refused with the sentence to write "TangTamer x2", nothing saved', ! $fh_r['ok'] && false !== strpos( $fh_r['text'], 'Write two tickets as TangTamer x2.' ) && "Ann\nBob x2\nCy" === Contest_Store::read( Contest_Store::IN . $cid )['entries_text'], $fh_r['text'] );
$fh_w = Seeded::old_wheel_lines( "Ann\n, 2\nBob\t2\nSmith, J, 2\nBob x2" );
check( 'only "name, number" lines change: ", 2" alone, a tab, "x2" stay as typed', "Ann\n, 2\nBob\t2\nSmith, J x2\nBob x2" === $fh_w['text'] && array( 4 ) === array_column( $fh_w['changed'], 'line' ), json_encode( $fh_w ) );
check( 'the help says so', false !== strpos( $k->entries_help(), 'The old wheel\'s "Bob, 2" means the same and is saved as "Bob x2", the way the Draw Check page reads it.' ) );

fh_finish();
