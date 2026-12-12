<?php
/**
 * Kind "Closest guess" (kinds/closest): paste the guesses, see how each
 * line was read, enter the true weight after closing, record the closest.
 *
 *   - the manifest (id, label, shows guesses, ranked does not grow, the public proof keys, the fields)
 *   - clean(): what is guessed, the unit (only mg), the unit kept once locked
 *   - actions() in every phase: Save the guesses before a truth; Enter the true weight only once closed; Pick another once decided
 *   - save the guesses through core: the stored input (data.guesses_text / _saved_at), the notice says how the lines were read
 *   - the true weight refused before closing, refused while a line is unread, refused with no guess
 *   - decide: ranking, ties to the earlier line, a guess equal to the truth, the truth at the top of the input (it locks), the record kept
 *   - the guesses locked once the truth is in; a second decide refused
 *   - never the truth or the guesses in facts() or the view before the record
 *   - pick another = the next closest
 *   - the public view (no by / who / guesses text), the record HTML (escaped once, <details> above 50) and the forum text
 *   - the worked example: contest 2 with 40 invented messy lines; 6 and 3,000 guesses
 *
 * Run from the plugin root:  php includes/sections/events/kinds/closest/tests/closest-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );

/** Every key at any depth. */
function fh_cl_keys( $a ) {
	$out = array();
	if ( is_array( $a ) ) {
		foreach ( $a as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, fh_cl_keys( $v ) );
		}
	}
	return $out;
}

/** A Ctx at a shop time. */
function fh_cl_ctx( $at, $source = 'screen' ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner <owner@shop.test>', function ( $a, $b ) { return $a; }, $source );
}

/** The do names of a list of actions. */
function fh_cl_dos( array $acts ) {
	return array_map(
		function ( $a ) {
			return $a['do'];
		},
		$acts
	);
}

/** One action by its do. */
function fh_cl_act( array $acts, $do ) {
	foreach ( $acts as $a ) {
		if ( $do === $a['do'] ) {
			return $a;
		}
	}
	return null;
}

/** A closest-guess contest of the invented event. */
function fh_cl_contest( array $over = array() ) {
	return fh_add_contest(
		array_merge(
			array(
				'kind'         => 'closest',
				'title'        => 'Weigh-in',
				'how_to_enter' => 'Post your guess of the weight in the thread.',
				'settings'     => array(
					'what' => 'the weight of the test pile',
					'unit' => 'mg',
				),
			),
			$over
		)
	);
}

$fh_kinds = Registry::kinds();
check( 'the kind is found in kinds/closest, nothing skipped', isset( $fh_kinds['closest'] ) && array() === Registry::skipped(), json_encode( Registry::skipped() ) );
if ( ! isset( $fh_kinds['closest'] ) ) {
	fh_finish();
}
$fh_k = $fh_kinds['closest'];

$fh_before = '2031-01-04 10:00';
$fh_open   = '2031-01-06 10:00';
$fh_closed = '2031-01-08 09:00';
$fh_later  = '2031-01-09 10:00';

echo "1. The manifest\n";
check( 'class Kinds\\Closest\\Kind', 'FisHotel\\Misc\\Sections\\Events\\Kinds\\Closest\\Kind' === get_class( $fh_k ) );
check( 'id closest, label "Closest guess", shows guesses, ranked does not grow', 'closest' === $fh_k->id() && 'Closest guess' === $fh_k->label() && 'guesses' === $fh_k->shows() && false === $fh_k->ranked_grows() );
check( 'the public proof keys, exactly', array( 'method', 'truth', 'unit', 'tie_rule', 'guesses_saved_at', 'truth_at', 'not_counted' ) === constant( get_class( $fh_k ) . '::PUBLIC_PROOF_KEYS' ) );
$fh_f = $fh_k->fields();
check( 'fields: what (text, "What is guessed") and unit (select, only mg)', array( 'what', 'unit' ) === array_keys( $fh_f ) && 'text' === $fh_f['what']['type'] && 'What is guessed' === $fh_f['what']['label'] && 'select' === $fh_f['unit']['type'] && array( 'mg' ) === array_keys( $fh_f['unit']['options'] ) && 'mg' === $fh_f['unit']['default'], json_encode( $fh_f ) );
$fh_note = 'Paste the guesses in the order they were posted: a tie goes to the earlier post.';
check( 'the fixed note is above the pasted list and on the form', false !== strpos( $fh_k->entries_help(), $fh_note ) && false !== strpos( json_encode( $fh_f, JSON_UNESCAPED_UNICODE ), $fh_note ) );
check( 'label_for(): "Closest guess"; the admin script for the read-back table only (screen.test.js)', 'Closest guess' === $fh_k->label_for( array() ) && array( 'admin' => array( 'js/admin.js' ) ) === $fh_k->assets() );

echo "2. clean()\n";
$fh_cl = $fh_k->clean( array( 'what' => "  the weight\n of <b>the</b> pile ", 'unit' => 'mg' ), array(), false );
check( 'what: one line of plain text; unit mg', array() === $fh_cl['errors'] && 'the weight of the pile' === $fh_cl['settings']['what'] && 'mg' === $fh_cl['settings']['unit'], json_encode( $fh_cl ) );
$fh_cl = $fh_k->clean( array(), array(), false );
check( 'nothing posted: unit mg, what empty, no error', array() === $fh_cl['errors'] && 'mg' === $fh_cl['settings']['unit'] && '' === $fh_cl['settings']['what'] );
$fh_cl = $fh_k->clean( array( 'unit' => 'oz' ), array( 'unit' => 'mg' ), false );
check( 'another unit refused in words; mg kept', 'mg' === $fh_cl['settings']['unit'] && 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'milligrams' ) );
$fh_cl = $fh_k->clean( array( 'what' => 'the pile', 'unit' => 'mg' ), array( 'what' => 'the jar', 'unit' => 'mg' ), true );
check( 'once locked: the words of what may still change', array() === $fh_cl['errors'] && 'the pile' === $fh_cl['settings']['what'] );

echo "3. actions() in every phase\n";
$fh_cid  = fh_cl_contest();
$fh_c    = Contest_Store::contest( $fh_cid );
$fh_st   = function ( $at ) use ( $fh_cid ) {
	return Contest_Store::state( $fh_cid, Clock::at( $at ) );
};
check( 'not open yet: Save the guesses only', array( 'save_entries' ) === fh_cl_dos( $fh_k->actions( $fh_c, $fh_st( $fh_before ), fh_cl_ctx( $fh_before ) ) ) );
$fh_acts = $fh_k->actions( $fh_c, $fh_st( $fh_open ), fh_cl_ctx( $fh_open ) );
check( 'open: Save the guesses only — the true weight box is not shown', array( 'save_entries' ) === fh_cl_dos( $fh_acts ) );
$fh_save = fh_cl_act( $fh_acts, 'save_entries' );
check( '… a textarea "entries"; the fixed note is printed once, above it (entries_help), not again in its help', 'textarea' === $fh_save['fields']['entries']['type'] && false === strpos( (string) ( $fh_save['fields']['entries']['help'] ?? '' ), $fh_note ) );
$fh_acts = $fh_k->actions( $fh_c, $fh_st( $fh_closed ), fh_cl_ctx( $fh_closed ) );
check( 'closed: Save the guesses and Enter the true weight', array( 'save_entries', 'decide' ) === fh_cl_dos( $fh_acts ) );
$fh_dec = fh_cl_act( $fh_acts, 'decide' );
check( '… decide: the main button, a text field "truth", the confirm sentence', true === $fh_dec['primary'] && 'text' === $fh_dec['fields']['truth']['type'] && false !== strpos( $fh_dec['confirm'], 'This is kept for good and shown at once.' ) && false !== strpos( $fh_dec['confirm'], 'the closest guess' ), json_encode( $fh_dec ) );

echo "4. Saving the guesses (through core)\n";
$fh_text = "GobyGal, 1240\nSumpThing 1,228 mg\nReef Rat: 1.2 g\n\nBob 1,25\ngobygal 1234\n";
$fh_r    = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => $fh_text ), fh_cl_ctx( $fh_open ) );
check( 'saved while open', '' === $fh_r['error'], json_encode( $fh_r ) );
check( '… the notice says how the lines were read: counted, second guesses, the line not read', false !== strpos( $fh_r['notice'], '3 guesses count' ) && false !== strpos( $fh_r['notice'], '1 second guess' ) && false !== strpos( $fh_r['notice'], 'Line 5 was not read' ), $fh_r['notice'] );
$fh_in = Contest_Store::read( Contest_Store::IN . $fh_cid );
check( '… stored as data.guesses_text (as pasted, line ends made \n) and data.guesses_saved_at (UTC)', $fh_text === $fh_in['data']['guesses_text'] && '2031-01-06T16:00:00Z' === $fh_in['data']['guesses_saved_at'] && ! isset( $fh_in['truth'] ), json_encode( $fh_in ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => str_replace( "\n", "\r\n", $fh_text ) ), fh_cl_ctx( $fh_open ) );
check( 'CRLF pasted is stored with \n', '' === $fh_r['error'] && $fh_text === Contest_Store::read( Contest_Store::IN . $fh_cid )['data']['guesses_text'] );
$fh_save = fh_cl_act( $fh_k->actions( $fh_c, $fh_st( $fh_open ), fh_cl_ctx( $fh_open ) ), 'save_entries' );
check( 'the form shows the saved text and how it was read', $fh_text === $fh_save['fields']['entries']['default'] && false !== strpos( $fh_save['fields']['entries']['help'], '3 guesses count' ) && false !== strpos( $fh_save['fields']['entries']['help'], 'Fix line 5 in the box below' ) ); // The unread lines themselves are listed once, by core, above the box (screen-test.php).
$fh_read = $fh_k->read_entries( $fh_text, array() );
check( 'read_entries(): rows with line, raw, name, value (mg), note, counts; the problem listed', 5 === count( $fh_read['rows'] ) && 1240 === $fh_read['rows'][0]['value'] && 'GobyGal' === $fh_read['rows'][0]['name'] && true === $fh_read['rows'][0]['counts'] && 1 === count( $fh_read['problems'] ) && array( 'line', 'raw', 'name', 'value', 'note', 'counts' ) === array_slice( array_keys( $fh_read['rows'][0] ), 0, 6 ), json_encode( $fh_read ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => str_repeat( "Name, 1234\n", 100000 ) ), fh_cl_ctx( $fh_open ) );
check( 'a list over 1 MB is refused in words, nothing saved', '' !== $fh_r['error'] && false !== strpos( $fh_r['error'], 'too long' ) && $fh_text === Contest_Store::read( Contest_Store::IN . $fh_cid )['data']['guesses_text'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => $fh_text ), fh_cl_ctx( $fh_open, 'core' ) );
check( 'only from the owner\'s screen (core is refused)', '' !== $fh_r['error'] );

echo "5. The true weight: refused before closing, with an unread line, or with no guess\n";
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => '1234' ), fh_cl_ctx( $fh_open ) );
check( 'open: refused — "This contest closes 01-07-31 9:00 PM CST. Enter the true weight after it closes."', 'This contest closes 01-07-31 9:00 PM CST. Enter the true weight after it closes.' === $fh_r['error'], json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => '1234' ), fh_cl_ctx( $fh_before ) );
check( 'not open yet: refused', '' !== $fh_r['error'] && null === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => '1234' ), fh_cl_ctx( $fh_closed ) );
check( 'closed but a line is not read: refused, naming the line, nothing written', false !== strpos( $fh_r['error'], 'Line 5 was not read' ) && null === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) && ! isset( Contest_Store::read( Contest_Store::IN . $fh_cid )['truth'] ), json_encode( $fh_r ) );
$fh_dec = fh_cl_act( $fh_k->actions( $fh_c, $fh_st( $fh_closed ), fh_cl_ctx( $fh_closed ) ), 'decide' );
check( '… the true weight box says to fix the unread line first', false !== strpos( $fh_dec['fields']['truth']['help'], 'line 5' ) );
$fh_text = "GobyGal, 1240\nSumpThing 1,228 mg\nReef Rat: 1.2 g\n\nBob 1250\ngobygal 1234\nTank Boss 1,228\n";
$fh_r    = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => $fh_text ), fh_cl_ctx( $fh_closed ) );
check( 'the guesses can still be fixed after closing, before the truth', '' === $fh_r['error'] );
foreach ( array( '', 'heavy', '1.250', '-4', '1,25' ) as $fh_bad ) {
	$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => $fh_bad ), fh_cl_ctx( $fh_closed ) );
	check( "a true weight of \"$fh_bad\" is refused in words, nothing written", '' !== $fh_r['error'] && null === Contest_Store::read( Contest_Store::RECORD . $fh_cid ), json_encode( $fh_r ) );
}
$fh_cid0 = fh_cl_contest();
$fh_r    = Contest_Store::run_act( $fh_cid0, 'decide', array( 'truth' => '1234' ), fh_cl_ctx( $fh_closed ) );
check( 'no guesses saved: refused ("No guesses are saved yet")', false !== strpos( $fh_r['error'], 'No guesses are saved yet' ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => '1.234 g' ), fh_cl_ctx( $fh_closed, 'core' ) );
check( 'decide only from the owner\'s screen', '' !== $fh_r['error'] && null === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) );

echo "6. Before the record: never the truth, never the guesses\n";
$fh_ev = Contest_Store::event( $fh_c['event'] );
foreach ( array( 'open' => $fh_open, 'closed' => $fh_closed ) as $fh_ph => $fh_at ) {
	$fh_s          = $fh_st( $fh_at );
	$fh_s['input'] = array_merge( $fh_s['input'], array( 'truth' => 1241, 'truth_at' => '2031-01-08T15:00:00Z' ) );
	$fh_facts      = $fh_k->facts( $fh_c, $fh_s, $fh_ph );
	$fh_v          = View::build( $fh_c, $fh_ev, $fh_s, Clock::at( $fh_at ) );
	$fh_j          = json_encode( array( $fh_facts, $fh_v ), JSON_UNESCAPED_UNICODE );
	check( "$fh_ph: facts and view hold no truth (1241 / 1,241 / 1.241), no guess, no name", $fh_ph === $fh_v['phase'] && null === $fh_v['result'] && false === strpos( $fh_j, '1241' ) && false === strpos( $fh_j, '1,241' ) && false === strpos( $fh_j, '1.241' ) && false === strpos( $fh_j, 'GobyGal' ) && false === strpos( $fh_j, '1,228' ) && false === strpos( $fh_j, '1240' ), $fh_j );
}
$fh_facts = $fh_k->facts( $fh_c, $fh_st( $fh_open ), 'open' );
check( 'open facts: how to enter, the unit, the tie rule, first guess counts, closing time', in_array( 'Post your guess of the weight in the thread.', $fh_facts, true ) && false !== strpos( implode( ' ', $fh_facts ), 'milligrams (mg)' ) && false !== strpos( implode( ' ', $fh_facts ), 'a tie goes to the earlier post' ) && false !== strpos( implode( ' ', $fh_facts ), 'Only your first guess counts' ) && in_array( 'Closes 01-07-31 9:00 PM CST.', $fh_facts, true ), json_encode( $fh_facts ) );
$fh_facts = $fh_k->facts( $fh_c, $fh_st( $fh_closed ), 'closed' );
check( 'closed facts: closed, when the winner is announced, how many guesses are in', in_array( 'Closed 01-07-31 9:00 PM CST.', $fh_facts, true ) && in_array( 'Winner announced Wednesday, January 8.', $fh_facts, true ) && in_array( '5 guesses are in.', $fh_facts, true ), json_encode( $fh_facts ) );

echo "7. Deciding\n";
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => ' 1.234 g ' ), fh_cl_ctx( $fh_closed ) );
check( 'closed, every line read: "1.234 g" is taken and the closest recorded', '' === $fh_r['error'] && false !== strpos( $fh_r['notice'], 'GobyGal' ) && false !== strpos( $fh_r['notice'], '1,234 mg' ), json_encode( $fh_r ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'the record: kind closest, the closest first, ties to the earlier line', is_array( $fh_rec ) && 'closest' === $fh_rec['kind'] && '' === Record::check( $fh_rec ) && array( 'GobyGal', 'SumpThing', 'Tank Boss', 'Bob', 'Reef Rat' ) === array_column( $fh_rec['ranked'], 'name' ), json_encode( $fh_rec['ranked'] ?? null ) );
check( '… GobyGal\'s first guess (1240) counted, not the later exact one', '1,240 mg · 6 mg off' === $fh_rec['ranked'][0]['note'] && '1,228 mg · 6 mg off' === $fh_rec['ranked'][1]['note'] && '1,250 mg · 16 mg off' === $fh_rec['ranked'][3]['note'], json_encode( $fh_rec['ranked'] ) );
check( '… counts: 5 people, 5 counted guesses', array( 'people' => 5, 'entries' => 5 ) === $fh_rec['counts'] );
$fh_p = $fh_rec['proof'];
check( '… proof: method closest, truth 1234 (an int), unit mg, the tie rule, the two times (UTC), the not-counted line', 'closest' === $fh_p['method'] && 1234 === $fh_p['truth'] && 'mg' === $fh_p['unit'] && 'A tie goes to the earlier post.' === $fh_p['tie_rule'] && '2031-01-08T15:00:00Z' === $fh_p['guesses_saved_at'] && '2031-01-08T15:00:00Z' === $fh_p['truth_at'] && array( array( 'line' => 6, 'name' => 'gobygal', 'mg' => 1234, 'why' => 'second guess' ) ) === $fh_p['not_counted'], json_encode( $fh_p ) );
check( '… the pasted text is kept in the proof (not public)', $fh_text === $fh_p['guesses_text'] && ! in_array( 'guesses_text', constant( get_class( $fh_k ) . '::PUBLIC_PROOF_KEYS' ), true ) );
$fh_in = Contest_Store::read( Contest_Store::IN . $fh_cid );
check( 'the truth sits at the top of the input (input[truth] = 1234, truth_at)', 1234 === $fh_in['truth'] && '2031-01-08T15:00:00Z' === $fh_in['truth_at'] && $fh_text === $fh_in['data']['guesses_text'] );
$fh_state = $fh_st( $fh_closed );
check( 'core\'s lock reads it; the kind adds its own sentence', '' !== Contest_Store::locked( $fh_state, $fh_k ) && 'The true weight is entered: the guesses are kept as they were.' === $fh_k->is_locked( array( 'input' => array( 'truth' => 1234 ) ) ) );
check( 'a truth of 0 locks too; no truth does not', '' !== $fh_k->is_locked( array( 'input' => array( 'truth' => 0 ) ) ) && '' === $fh_k->is_locked( array( 'input' => array() ) ) && '' === $fh_k->is_locked( array( 'input' => array( 'truth' => '' ) ) ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => 'Late Larry, 1234' ), fh_cl_ctx( $fh_closed ) );
check( 'saving guesses after the truth is refused; nothing changes', '' !== $fh_r['error'] && $fh_text === Contest_Store::read( Contest_Store::IN . $fh_cid )['data']['guesses_text'] );
$fh_s2 = array( 'input' => array( 'truth' => 1234, 'data' => array( 'guesses_text' => $fh_text ) ), 'commit' => null, 'record' => null, 'phase' => 'closed' );
check( 'with a truth and no record (a lost write), the form offers no Save', ! in_array( 'save_entries', fh_cl_dos( $fh_k->actions( $fh_c, $fh_s2, fh_cl_ctx( $fh_closed ) ) ), true ) );
check( '… and the kind refuses a posted save there too', '' !== ( $fh_k->act( 'save_entries', $fh_c, $fh_s2, array( 'entries' => 'X, 1' ), fh_cl_ctx( $fh_closed ) )['error'] ?? '' ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'decide', array( 'truth' => '999' ), fh_cl_ctx( $fh_closed ) );
check( 'a second decide is refused; the record is unchanged', '' !== $fh_r['error'] && $fh_rec === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) );
check( 'decided: only Pick another', array( 'pick_another' ) === fh_cl_dos( $fh_k->actions( $fh_c, $fh_st( $fh_later ), fh_cl_ctx( $fh_later ) ) ) );
$fh_pa = fh_cl_act( $fh_k->actions( $fh_c, $fh_st( $fh_later ), fh_cl_ctx( $fh_later ) ), 'pick_another' );
check( '… with a reason field and a confirm', 'text' === $fh_pa['fields']['reason']['type'] && array( 'reason' ) === array_keys( $fh_pa['fields'] ) && '' !== $fh_pa['confirm'] );

echo "8. The public view and the record\n";
$fh_v = View::build( $fh_c, $fh_ev, $fh_st( $fh_later ), Clock::at( $fh_later ) );
check( 'the view: shows guesses, the winner, the ranked notes', 'guesses' === $fh_v['shows'] && array( 'GobyGal' ) === $fh_v['result']['winners'] && '1,240 mg · 6 mg off' === $fh_v['result']['ranked'][0]['note'] && 'Closest guess' === $fh_v['result']['label'] );
check( '… proof: only the public keys, in order', array( 'method', 'truth', 'unit', 'tie_rule', 'guesses_saved_at', 'truth_at', 'not_counted' ) === array_keys( $fh_v['result']['proof'] ) );
$fh_j = json_encode( $fh_v );
check( '… nobody who pressed, no pasted text, no by / who at any depth', false === strpos( $fh_j, 'Shop Owner' ) && false === strpos( $fh_j, 'owner@shop.test' ) && false === strpos( $fh_j, 'guesses_text' ) && array() === array_intersect( array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ), fh_cl_keys( $fh_v ) ) );
$fh_html = $fh_k->record_html( $fh_c, $fh_v );
check( 'record HTML: the true weight, the winner with the guess and the distance', false !== strpos( $fh_html, '1,234 mg' ) && false !== strpos( $fh_html, 'GobyGal' ) && false !== strpos( $fh_html, '6 mg off' ) && false !== strpos( $fh_html, 'fhe-record--closest' ), $fh_html );
check( '… every counted guess in order, the winner lit, then the line not counted', preg_match_all( '/<li class="fhe-record__guess[^"]*"/', $fh_html ) === 5 && 1 === preg_match_all( '/is-winner/', $fh_html ) && strpos( $fh_html, 'GobyGal' ) < strpos( $fh_html, 'SumpThing' ) && strpos( $fh_html, 'SumpThing' ) < strpos( $fh_html, 'Tank Boss' ) && false !== strpos( $fh_html, 'Not counted' ) && false !== strpos( $fh_html, 'Line 6' ) && false !== strpos( $fh_html, 'second guess' ) );
check( '… no <details> for 5 guesses; the tie rule and when the guesses were saved', false === strpos( $fh_html, '<details' ) && false !== strpos( $fh_html, 'A tie goes to the earlier post.' ) && false !== strpos( $fh_html, '01-08-31 9:00 AM CST' ) );
$fh_t = $fh_k->forum_text( $fh_c, $fh_v, array( 'contest' => 'https://shop.test/giveaways/winter-fun/weigh-in/', 'watch' => '', 'event' => '', 'check_page' => '' ), 'result' );
check( 'forum text: title, true weight, winner with guess and distance, the closest five, page link', false !== strpos( $fh_t, 'Weigh-in — A test prize' ) && false !== strpos( $fh_t, 'The true weight: 1,234 mg' ) && false !== strpos( $fh_t, 'Winner: GobyGal — guessed 1,240 mg · 6 mg off' ) && false !== strpos( $fh_t, '4. Bob — 1,250 mg · 16 mg off' ) && false !== strpos( $fh_t, 'https://shop.test/giveaways/winter-fun/weigh-in/' ) && false === strpos( $fh_t, 'Shop Owner' ), $fh_t );
$fh_t = $fh_k->forum_text( $fh_c, View::build( $fh_c, $fh_ev, $fh_st( $fh_open ), Clock::at( $fh_open ) ), array( 'contest' => 'https://shop.test/giveaways/winter-fun/weigh-in/' ), 'opening' );
check( 'opening forum text: how to enter, the guess rules, closing time, link', false !== strpos( $fh_t, 'Post your guess' ) && false !== strpos( $fh_t, 'Only your first guess counts' ) && false !== strpos( $fh_t, 'Closes 01-07-31 9:00 PM CST.' ) && false !== strpos( $fh_t, 'https://shop.test/' ), $fh_t );

echo "9. Pick another = the next closest\n";
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => '  ' ), fh_cl_ctx( $fh_later ) );
check( 'a reason is needed', '' !== $fh_r['error'] && $fh_rec === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Did not answer in a week' ), fh_cl_ctx( $fh_later ) );
$fh_rec2 = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'SumpThing (the next closest) is the winner; GobyGal\'s line kept with the reason', '' === $fh_r['error'] && array( 'SumpThing' ) === Record::current_winners( $fh_rec2 ) && 2 === count( $fh_rec2['lines'] ) && 'Did not answer in a week' === $fh_rec2['lines'][0]['reason'] && false !== strpos( $fh_r['notice'], 'SumpThing' ), json_encode( $fh_r ) );
$fh_v    = View::build( $fh_c, $fh_ev, $fh_st( $fh_later ), Clock::at( $fh_later ) );
$fh_html = $fh_k->record_html( $fh_c, $fh_v );
check( 'the record HTML lights SumpThing and shows GobyGal set aside with the reason', 1 === preg_match( '/<li class="fhe-record__guess is-winner"[^>]*>.*?SumpThing/s', $fh_html ) && false !== strpos( $fh_html, 'Did not answer in a week' ) && 1 === preg_match_all( '/is-winner/', $fh_html ), $fh_html );
$fh_t = $fh_k->forum_text( $fh_c, $fh_v, array( 'contest' => 'https://shop.test/giveaways/winter-fun/weigh-in/' ), 'result' );
check( 'the forum text names SumpThing with SumpThing\'s guess', false !== strpos( $fh_t, 'Winner: SumpThing — guessed 1,228 mg · 6 mg off' ), $fh_t );
$fh_r = Contest_Store::run_act( $fh_cid0, 'pick_another', array( 'reason' => 'x' ), fh_cl_ctx( $fh_later ) );
check( 'pick another with no result: refused', '' !== $fh_r['error'] );
foreach ( array( 'Reason two', 'Reason three', 'Reason four' ) as $fh_why ) {
	Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => $fh_why ), fh_cl_ctx( $fh_later ) );
}
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Reason five' ), fh_cl_ctx( $fh_later ) );
check( 'when nobody is left: "Nobody is left to pick."', 'Nobody is left to pick.' === $fh_r['error'] && array( 'Reef Rat' ) === Record::current_winners( Contest_Store::read( Contest_Store::RECORD . $fh_cid ) ) );
check( 'an unknown action is refused', '' !== Contest_Store::run_act( $fh_cid, 'nonsense', array(), fh_cl_ctx( $fh_later ) )['error'] );

echo "10. The worked example: contest 2, 40 invented messy lines\n";
$fh_lines = array(
	'GobyGal, 1180', 'SumpThing 1,212 mg', 'Reef Rat: 1.25 g', 'Bubble Tip Bob - 1300', 'Tang Fan 1.19 g',
	'clown_crew 1,234', 'NanoNate:1100mg', 'Wrasse Wrangler — 1222', 'Coral Kim 1.2 grams', 'Pod Squad, 1245',
	'Big Fin 1260.', 'gobygal 1234', '  Skimmer Sam     1199  ', 'Anemone Annie: 1,248 MG', 'Lionel the Lion 1 210',
	'Mandarin Max 1.2345 g', 'Hermit Herb 1,25', 'Snail Mail, 1215', 'Copepod Cal: 1.222 g', 'Frag Fran 1201',
	'Dottyback Dee 1.3 kg', 'Algae Al 1.250', 'Blenny Ben 1240', 'Chromis Chris 1,228', 'Damsel Dana 1229',
	'Puffer Pat -1234', 'Urchin Ula 1239', 'Basslet Bea 1,000,000,001', 'Cardinal Cy 1241', 'Hawkfish Hal 1227',
	'Goby Gus 1236', 'Jawfish Jo thinks 1232', 'Pipefish Pip 1.226 g', 'Shrimp Shay 1243', 'Tang Fan 1234',
	'Rock Ron 1218', 'Fan Worm Fay 1231', 'Starfish Stu: 1,237', 'Coral Kim 1237', 'Clam Clem 1238',
);
check( 'there are 40 lines', 40 === count( $fh_lines ) );
$fh_cid2 = fh_cl_contest( array( 'short' => 'weigh-in', 'n' => 2 ) );
$fh_r    = Contest_Store::run_act( $fh_cid2, 'save_entries', array( 'entries' => implode( "\n", $fh_lines ) ), fh_cl_ctx( $fh_open ) );
$fh_read = $fh_k->read_entries( implode( "\n", $fh_lines ), array() );
$fh_bad  = array();
foreach ( $fh_read['problems'] as $fh_p ) {
	preg_match( '/^Line (\d+) /', $fh_p, $fh_m );
	$fh_bad[] = (int) $fh_m[1];
}
check( 'saved; the unread lines are exactly 15, 16, 17, 21, 22, 26, 28 (two numbers, 4 decimals, 1,25, kg, no unit, below 0, too big)', '' === $fh_r['error'] && array( 15, 16, 17, 21, 22, 26, 28 ) === $fh_bad, json_encode( $fh_read['problems'] ) );
check( '… second guesses (gobygal, Tang Fan, Coral Kim) read but not counted', array( 12, 35, 39 ) === array_values( array_map( function ( $r ) { return $r['line']; }, array_filter( $fh_read['rows'], function ( $r ) { return ! $r['counts'] && is_int( $r['value'] ); } ) ) ) );
$fh_r = Contest_Store::run_act( $fh_cid2, 'decide', array( 'truth' => '1,234 mg' ), fh_cl_ctx( $fh_closed ) );
check( 'decide refused while 7 lines are unread, naming them', '' !== $fh_r['error'] && false !== strpos( $fh_r['error'], 'Line 15' ) && false !== strpos( $fh_r['error'], 'Line 28' ), $fh_r['error'] );
$fh_fixed = $fh_lines;
$fh_fixed[14] = 'Lionel the Lion 1210';
$fh_fixed[15] = 'Mandarin Max 1.234 g';
$fh_fixed[16] = 'Hermit Herb 1,250';
$fh_fixed[20] = 'Dottyback Dee 1300';
$fh_fixed[21] = 'Algae Al 1.250 g';
$fh_fixed[25] = '';
$fh_fixed[27] = 'Basslet Bea 1,000';
Contest_Store::run_act( $fh_cid2, 'save_entries', array( 'entries' => implode( "\n", $fh_fixed ) ), fh_cl_ctx( $fh_closed ) );
$fh_r    = Contest_Store::run_act( $fh_cid2, 'decide', array( 'truth' => '1,234 mg' ), fh_cl_ctx( $fh_closed ) );
$fh_rec3 = Contest_Store::read( Contest_Store::RECORD . $fh_cid2 );
check( 'fixed and decided: clown_crew (1,234, line 6) beats Mandarin Max (1,234, line 16) on the earlier post', '' === $fh_r['error'] && 'clown_crew' === $fh_rec3['ranked'][0]['name'] && 'Mandarin Max' === $fh_rec3['ranked'][1]['name'] && '1,234 mg · exactly right' === $fh_rec3['ranked'][0]['note'], json_encode( array_slice( $fh_rec3['ranked'] ?? array(), 0, 4 ) ) );
check( '… the record says who tied and lost on the earlier post', false !== strpos( $fh_k->record_html( Contest_Store::contest( $fh_cid2 ), View::build( Contest_Store::contest( $fh_cid2 ), $fh_ev, Contest_Store::state( $fh_cid2, Clock::at( $fh_later ) ), Clock::at( $fh_later ) ) ), 'Mandarin Max was just as close; a tie goes to the earlier post.' ) );
check( '… 36 people counted, 3 second guesses not counted', 36 === $fh_rec3['counts']['people'] && 3 === count( $fh_rec3['proof']['not_counted'] ) );
$fh_v    = View::build( Contest_Store::contest( $fh_cid2 ), $fh_ev, Contest_Store::state( $fh_cid2, Clock::at( $fh_later ) ), Clock::at( $fh_later ) );
$fh_html = $fh_k->record_html( Contest_Store::contest( $fh_cid2 ), $fh_v );
check( '… shown: 36 guesses listed, no <details> (50 or fewer)', 36 === preg_match_all( '/<li class="fhe-record__guess/', $fh_html ) && false === strpos( $fh_html, '<details' ) );
if ( getenv( 'FHE_CLOSEST_HTML' ) ) {
	file_put_contents( getenv( 'FHE_CLOSEST_HTML' ), $fh_html );
}

echo "11. Six guesses and 3,000 guesses\n";
$fh_cid6 = fh_cl_contest( array( 'short' => 'six' ) );
Contest_Store::run_act( $fh_cid6, 'save_entries', array( 'entries' => "A1, 10\nA2, 20\nA3, 30\nA4, 40\nA5, 50\nA6, 60" ), fh_cl_ctx( $fh_open ) );
$fh_r = Contest_Store::run_act( $fh_cid6, 'decide', array( 'truth' => '0' ), fh_cl_ctx( $fh_closed ) );
check( 'six guesses, a true weight of 0 (it locks; "0 mg")', '' === $fh_r['error'] && 'A1' === Contest_Store::read( Contest_Store::RECORD . $fh_cid6 )['ranked'][0]['name'] && 0 === Contest_Store::read( Contest_Store::IN . $fh_cid6 )['truth'] && '' !== Contest_Store::locked( Contest_Store::state( $fh_cid6, Clock::at( $fh_later ) ), $fh_k ) );
$fh_html = $fh_k->record_html( Contest_Store::contest( $fh_cid6 ), View::build( Contest_Store::contest( $fh_cid6 ), $fh_ev, Contest_Store::state( $fh_cid6, Clock::at( $fh_later ) ), Clock::at( $fh_later ) ) );
check( '… the record says the true weight was 0 mg', false !== strpos( $fh_html, '<strong>0 mg</strong>' ), $fh_html );
$fh_big = array();
for ( $fh_i = 1; $fh_i <= 3000; $fh_i++ ) {
	$fh_big[] = 'Guesser ' . $fh_i . ', ' . number_format( 200 + ( $fh_i * 7919 ) % 3000 );
}
$fh_cid3 = fh_cl_contest( array( 'short' => 'big' ) );
$fh_t0   = microtime( true );
Contest_Store::run_act( $fh_cid3, 'save_entries', array( 'entries' => implode( "\n", $fh_big ) ), fh_cl_ctx( $fh_open ) );
$fh_r    = Contest_Store::run_act( $fh_cid3, 'decide', array( 'truth' => '1234' ), fh_cl_ctx( $fh_closed ) );
$fh_v    = View::build( Contest_Store::contest( $fh_cid3 ), $fh_ev, Contest_Store::state( $fh_cid3, Clock::at( $fh_later ) ), Clock::at( $fh_later ) );
$fh_html = $fh_k->record_html( Contest_Store::contest( $fh_cid3 ), $fh_v );
$fh_secs = microtime( true ) - $fh_t0;
check( '3,000 guesses: decided, 3,000 ranked, the rest after 50 in a <details>', '' === $fh_r['error'] && 3000 === count( $fh_v['result']['ranked'] ) && 1 === substr_count( $fh_html, '<details' ) && 3000 === preg_match_all( '/<li class="fhe-record__guess/', $fh_html ) && false !== strpos( $fh_html, 'Show the other 2,950 guesses' ) && false !== strpos( $fh_html, '<ol class="fhe-record__guesses" start="51">' ), json_encode( $fh_r ) );
check( '… in good time (under 5 s for save, decide, view and HTML)', $fh_secs < 5, (string) $fh_secs );

echo "12. Guards in act()\n";
$fh_cl6 = Contest_Store::contest( $fh_cid6 );
$fh_sx  = array( 'input' => array(), 'commit' => array( 'seed' => 'x' ), 'record' => null, 'phase' => 'started' );
check( 'a posted save or decide in a phase that does not offer it is refused', '' !== ( $fh_k->act( 'save_entries', $fh_cl6, $fh_sx, array( 'entries' => 'A, 1' ), fh_cl_ctx( $fh_closed ) )['error'] ?? '' ) && '' !== ( $fh_k->act( 'decide', $fh_cl6, $fh_sx, array( 'truth' => '1' ), fh_cl_ctx( $fh_closed ) )['error'] ?? '' ) && array() === $fh_k->actions( $fh_cl6, $fh_sx, fh_cl_ctx( $fh_closed ) ) );

fh_finish();
