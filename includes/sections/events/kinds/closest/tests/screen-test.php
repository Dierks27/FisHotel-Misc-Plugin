<?php
/**
 * Kind "Closest guess" on the owner's REAL screen (core's handler and the
 * screen as core prints it, with the test stubs) — the owner walk's
 * findings:
 *
 *   1. after Save the guesses box holds the saved guesses, and pressing
 *      Save again keeps them
 *   2. an empty Save over saved guesses is refused, in a sentence, and the
 *      guesses are kept (also for guesses saved before this change)
 *   3. every line the screen asks to fix is a line of the box
 *   4. words like "about" and the signs ~ / ≈ before the number are not
 *      part of the name (not on the screen's reading, the record, the
 *      public view or the forum text), and the help says so
 *   5. the screen carries how each line was read, for the table under the
 *      box (the table itself: screen.test.js)
 *   6. while open: where and when the box for the true weight appears
 *   7. the result post says what was guessed; the opening post when the
 *      winner is announced; no stray "Closest guess" line on the record;
 *      "Guess the mass of …" with a small "the"
 *
 * Run from the plugin root:  php includes/sections/events/kinds/closest/tests/screen-test.php
 */

require_once __DIR__ . '/screen.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

$k = Registry::kinds()['closest'];
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );

/** Press an act button on the screen. */
function fh_cs_act( $cid, $do, array $fields = array() ) {
	return fh_ks_post( array_merge( array( 'todo' => 'act', 'contest' => $cid, 'event' => Contest_Store::contest( $cid )['event'], 'do' => $do ), $fields ) );
}
/** The guesses box's text on the screen (null when there is none). */
function fh_cs_box( $html ) {
	return 1 === preg_match( '#<textarea name="entries" rows="6" class="large-text">(.*?)</textarea>#s', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : null;
}

echo "1. After Save, the box holds the saved guesses\n";
$cid  = fh_ks_closest();
$fh_r = fh_cs_act( $cid, 'save_entries', array( 'entries' => FH_KS_GUESSES ) );
$fh_s = fh_ks_screen( $cid );
check( 'saved, the notice says how the lines were read', $fh_r['ok'] && false !== strpos( $fh_r['text'], 'The guesses are saved: 7 guesses count; 1 second guess is not counted; 3 lines were not read.' ), $fh_r['text'] );
check( 'the box on the screen holds the saved guesses', FH_KS_GUESSES === fh_cs_box( $fh_s ), var_export( fh_cs_box( $fh_s ), true ) );
check( '"Last saved" is shown with the box', false !== strpos( $fh_s, 'Last saved 01-06-31 12:00 PM CST.' ) );
$fh_r = fh_cs_act( $cid, 'save_entries', array( 'entries' => fh_cs_box( $fh_s ) ) );
check( 'pressing Save again with the box as shown keeps every guess', $fh_r['ok'] && FH_KS_GUESSES === Contest_Store::read( Contest_Store::IN . $cid )['data']['guesses_text'], $fh_r['text'] );

echo "2. An empty Save over saved guesses\n";
$fh_before = Contest_Store::raw( Contest_Store::IN . $cid );
$fh_r      = fh_cs_act( $cid, 'save_entries', array( 'entries' => " \n " ) );
check( 'refused in a sentence, nothing changed', ! $fh_r['ok'] && false !== strpos( $fh_r['text'], 'The box was empty, so nothing was saved: the 11 lines saved before are kept.' ) && $fh_before === Contest_Store::raw( Contest_Store::IN . $cid ), $fh_r['text'] );
$cid2 = fh_ks_closest();
Contest_Store::insert_once( Contest_Store::IN . $cid2, array( 'data' => array( 'guesses_text' => "Ann 1200\nBob 1300", 'guesses_saved_at' => '2031-01-06T16:00:00Z' ) ) );
$fh_r = fh_cs_act( $cid2, 'save_entries', array( 'entries' => '' ) );
check( 'guesses saved before this change (no box text kept for the screen): an empty Save is refused too', ! $fh_r['ok'] && false !== strpos( $fh_r['text'], 'the 2 lines saved before are kept' ) && "Ann 1200\nBob 1300" === Contest_Store::read( Contest_Store::IN . $cid2 )['data']['guesses_text'], $fh_r['text'] );
$cid3 = fh_ks_closest();
$fh_r = fh_cs_act( $cid3, 'save_entries', array( 'entries' => '' ) );
check( 'an empty Save with nothing saved yet: fine, nothing to lose', $fh_r['ok'], $fh_r['text'] );

echo "3. Every line the screen asks to fix is in the box\n";
$fh_box   = explode( "\n", (string) fh_cs_box( $fh_s ) );
$fh_named = array();
preg_match_all( '/Line (\d+) was not read: &quot;(.*?)&quot;/', $fh_s, $fh_m, PREG_SET_ORDER );
foreach ( $fh_m as $fh_x ) {
	$fh_named[ (int) $fh_x[1] ] = html_entity_decode( $fh_x[2], ENT_QUOTES, 'UTF-8' );
}
$fh_ok = array( 9, 10, 11 ) === array_keys( $fh_named );
foreach ( $fh_named as $fh_n => $fh_line ) {
	$fh_ok = $fh_ok && isset( $fh_box[ $fh_n - 1 ] ) && trim( $fh_box[ $fh_n - 1 ] ) === $fh_line;
}
check( 'lines 9, 10 and 11 are named, and each is that line of the box', $fh_ok, json_encode( $fh_named ) );
check( 'the box\'s own note names the same lines, no list of lines that are not there', false !== strpos( $fh_s, 'Fix lines 9, 10 and 11 in the box below and save again before you enter the true weight.' ) && 1 === substr_count( $fh_s, 'Line 9 was not read' ), '' );

echo "4. Words before the number are not part of the name\n";
$fh_rd = $k->read_entries( "ClownCarl about 1.3g\nDamselDee ~1400mg\nAnn approx. 1,250 mg\nCy: around ~ 1200\nDot \u{2248}1100\nRoundabout 1300\nabout 1250", array() );
$fh_names = array_column( $fh_rd['rows'], 'name' );
check( '"ClownCarl about 1.3g" → ClownCarl, "DamselDee ~1400mg" → DamselDee, "approx.", "around ~", "≈" left out', array( 'ClownCarl', 'DamselDee', 'Ann', 'Cy', 'Dot', 'Roundabout', '' ) === $fh_names, json_encode( $fh_names ) );
check( '… the guesses read as before (1,300 / 1,400 / 1,250 / 1,200 / 1,100 mg); a name that only has such a word is not read', array( 1300, 1400, 1250, 1200, 1100, 1300, null ) === array_column( $fh_rd['rows'], 'value' ), json_encode( array_column( $fh_rd['rows'], 'value' ) ) );
check( 'the help states the rule', false !== strpos( $k->entries_help(), 'the words about, around, approx., approximately, roughly and circa and the signs ~ and ≈ right before the number are left out of it' ) );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', new DateTimeZone( 'America/Chicago' ) ) );
$cid4 = fh_ks_closest();
fh_cs_act( $cid4, 'save_entries', array( 'entries' => "ReefDad42 1250\nClownCarl about 1.3g\nDamselDee ~1400mg" ) );
$fh_r = fh_cs_act( $cid4, 'decide', array( 'truth' => '1,300 mg' ) );
$fh_c = Contest_Store::contest( $cid4 );
$fh_v = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), Contest_Store::state( $cid4, Clock::now() ), Clock::now() );
$fh_j = wp_json_encode( $fh_v ) . $k->record_html( $fh_c, $fh_v ) . $k->forum_text( $fh_c, $fh_v, array( 'contest' => 'https://shop.test/c' ), 'result' );
check( 'decided: ClownCarl wins; "about" and "~" are nowhere on the public view, the record or the result post', $fh_r['ok'] && array( 'ClownCarl' ) === $fh_v['result']['winners'] && false === strpos( $fh_j, 'about' ) && false === strpos( $fh_j, '~' ), $fh_r['text'] );

echo "5. How each line was read, carried on the screen\n";
preg_match( '#name="read_back" value="([^"]*)"#', $fh_s, $fh_m );
$fh_rb = json_decode( html_entity_decode( $fh_m[1] ?? '', ENT_QUOTES, 'UTF-8' ), true );
check( 'one row per line: line, name, mg, counted, why not, left out of the name', is_array( $fh_rb ) && 11 === $fh_rb['total'] && 11 === count( $fh_rb['rows'] ) && array( 5, 'ClownCarl', 1300, true, '', 'about' ) === $fh_rb['rows'][4] && array( 8, 'ReefDad42', 1300, false, 'not counted (second guess; line 1 counts)', '' ) === $fh_rb['rows'][7] && 9 === $fh_rb['rows'][8][0] && null === $fh_rb['rows'][8][2] && false !== strpos( $fh_rb['rows'][8][4], 'a letter touches the guess' ), json_encode( $fh_rb ) );
$fh_big = implode( "\n", array_map( function ( $i ) { return 'Guesser' . $i . ' ' . ( 1000 + $i ); }, range( 1, 3000 ) ) );
$fh_bs  = $k->actions( Contest_Store::contest( $cid ), array( 'phase' => 'open', 'input' => array( 'entries_text' => $fh_big ), 'commit' => null, 'record' => null ), new \FisHotel\Misc\Sections\Events\Core\Ctx( Clock::now(), 'x', function () { return 0; } ) );
$fh_bj  = json_decode( (string) $fh_bs[0]['fields']['read_back']['default'], true );
check( '3,000 guesses: the first 500 rows carried, the total counted (the page stays small)', 3000 === $fh_bj['total'] && 500 === count( $fh_bj['rows'] ), strlen( (string) $fh_bs[0]['fields']['read_back']['default'] ) . ' bytes' );
check( 'the kind\'s admin script is offered for the table', array( 'admin' => array( 'js/admin.js' ) ) === $k->assets() && is_file( dirname( __DIR__ ) . '/js/admin.js' ) );

echo "6. While open: where the true weight goes\n";
Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );
check( 'the screen says the box appears under "What you can do now" when it closes, with the time', false !== strpos( fh_ks_screen( $cid ), 'The box for the true weight appears under &quot;What you can do now&quot; once the contest closes, 01-07-31 9:00 PM CST.' ) );

echo "7. Words on the page and in the posts\n";
$fh_c  = Contest_Store::contest( $cid );
$fh_vo = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), Contest_Store::state( $cid, Clock::now() ), Clock::now() );
check( 'the opening post says when the winner is announced', false !== strpos( $k->forum_text( $fh_c, $fh_vo, array( 'contest' => 'u' ), 'opening' ), 'The winner is announced Wednesday, January 8.' ) );
check( 'the page: "Guess the mass of the rocks", with a small "the"', in_array( 'Guess the mass of the rocks in milligrams (mg); grams (g) are fine too, with up to 3 decimals.', $k->facts( $fh_c, array(), 'open' ), true ) );
check( '… a name keeps its capital', in_array( 'Guess Nemo\'s weight in milligrams (mg); grams (g) are fine too, with up to 3 decimals.', $k->facts( array_merge( $fh_c, array( 'settings' => array( 'what' => 'Nemo\'s weight' ) ) ), array(), 'open' ), true ) );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_c = Contest_Store::contest( $cid4 );
check( 'the result post says what was guessed', false !== strpos( $k->forum_text( $fh_c, $fh_v, array( 'contest' => 'u' ), 'result' ), "What was guessed: the mass of the rocks\nThe true weight: 1,300 mg" ) );
check( 'the record has no stray "Closest guess" line', false === strpos( $k->record_html( $fh_c, $fh_v ), 'Closest guess' ) );

fh_finish();
