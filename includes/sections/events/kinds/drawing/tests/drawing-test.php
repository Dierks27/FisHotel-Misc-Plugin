<?php
/**
 * Kinds\Drawing\Kind through core (Contest_Store::run_act()): the owner's
 * fields (no seed field shows until "Use my own seed"), clean() (seed
 * pieces, one typed seed, when the seed was set, nothing changes after
 * Draw), the actions per phase, Save → Draw → Finish → Pick another with
 * every refusal writing nothing, one seed however often Draw is pressed,
 * the public view (nothing before the record; exactly the public proof
 * keys after), the honest label per seed source, the record under the
 * reveal, the forum text and boot().
 *
 * Run from the plugin root:  php includes/sections/events/kinds/drawing/tests/drawing-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_zone( 'America/Chicago' );
fh_core_fixtures();

$fh_kinds = Registry::kinds();
check( 'the kind is found in kinds/drawing/', isset( $fh_kinds['drawing'] ), json_encode( Registry::skipped() ) );
if ( ! isset( $fh_kinds['drawing'] ) ) {
	fh_finish();
}
$k = $fh_kinds['drawing'];

/** A Ctx at a shop time; the rng answers 7 unless given. */
function fh_ctx( $at, $rng = null ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner', $rng ? $rng : function ( $a, $b ) {
		return 7;
	} );
}
$fh_no_rng = function () {
	throw new Exception( 'The rng must not be called.' );
};

echo "1. What it is\n";
check( 'id, label, shows', 'drawing' === $k->id() && 'Random drawing (anyone can check it)' === $k->label() && 'names' === $k->shows() && false === $k->ranked_grows() );
check( 'PUBLIC_PROOF_KEYS exactly as pinned', array( 'method', 'seed', 'seed_from', 'pieces', 'seed_how', 'seed_link', 'seed_set_at', 'entries_saved_at', 'started_at', 'draw_name', 'entries_text', 'people', 'tickets', 'check_base' ) === constant( get_class( $k ) . '::PUBLIC_PROOF_KEYS' ) );
check( 'assets: admin.js, public.js, needing fishotel-draw-check', array( 'admin' => array( 'js/admin.js' ), 'public' => array( 'js/public.js' ), 'deps' => array( 'fishotel-draw-check' ) ) === $k->assets() );

echo "2. The owner's fields: by default no seed field shows\n";
$fh_f = $k->fields();
check( 'max_tickets, seed_from, pieces, typed_seed, seed_how, seed_link', array( 'max_tickets', 'seed_from', 'pieces', 'typed_seed', 'seed_how', 'seed_link' ) === array_keys( $fh_f ) );
$fh_ok = true;
foreach ( array( 'seed_from', 'pieces', 'typed_seed', 'seed_how', 'seed_link' ) as $fh_n ) {
	$fh_ok = $fh_ok && 'Use my own seed' === ( $fh_f[ $fh_n ]['hidden_until'] ?? '' );
}
check( 'every seed field sits behind the one link "Use my own seed"', $fh_ok );
check( 'most tickets per person shows (optional)', ! isset( $fh_f['max_tickets']['hidden_until'] ) && 'number' === $fh_f['max_tickets']['type'] );
check( 'where the seed comes from: site (default), pieces, typed', 'radio' === $fh_f['seed_from']['type'] && 'site' === $fh_f['seed_from']['default'] && array( 'site', 'pieces', 'typed' ) === array_keys( $fh_f['seed_from']['options'] ) );
check( 'the word seed is explained on the screen', false !== stripos( $fh_f['seed_from']['help'], 'the drawing is worked out from' ) );

echo "3. clean()\n";
Clock::freeze( Clock::at( '2031-01-06 10:00' ) );
$fh_cl = $k->clean( array(), array(), false );
check( 'nothing posted: the site makes the seed, no seed yet, no errors', array() === $fh_cl['errors'] && 'site' === $fh_cl['settings']['seed_from'] && '' === $fh_cl['settings']['seed'] && '' === $fh_cl['settings']['seed_set_at'] && 0 === $fh_cl['settings']['max_tickets'], json_encode( $fh_cl ) );
$fh_post = array(
	'max_tickets' => '2',
	'seed_from'   => 'pieces',
	'pieces'      => "GobyGal | K7Q2\r\nSumpThing | 88",
	'typed_seed'  => '',
	'seed_how'    => 'Two members posted a code each',
	'seed_link'   => 'https://forum.test/t/1',
);
$fh_cl = $k->clean( $fh_post, array(), false );
check( 'pieces: kept as { from, gave } in order, joined into the seed, the time it was set', array() === $fh_cl['errors'] && 'K7Q2-88' === $fh_cl['settings']['seed'] && array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ), array( 'from' => 'SumpThing', 'gave' => '88' ) ) === $fh_cl['settings']['seed_pieces'] && '2031-01-06T16:00:00Z' === $fh_cl['settings']['seed_set_at'] && 2 === $fh_cl['settings']['max_tickets'], json_encode( $fh_cl ) );
check( 'the pieces box keeps its text for the screen', "GobyGal | K7Q2\nSumpThing | 88" === $fh_cl['settings']['pieces'] );
$fh_old = $fh_cl['settings'];
Clock::freeze( Clock::at( '2031-01-06 12:00' ) );
$fh_cl = $k->clean( $fh_post, $fh_old, false );
check( 'saved again unchanged: the seed\'s time stays', $fh_old['seed_set_at'] === $fh_cl['settings']['seed_set_at'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'seed_how' => 'Changed words' ) ), $fh_old, false );
check( 'only the how line changed: the seed\'s time stays', $fh_old['seed_set_at'] === $fh_cl['settings']['seed_set_at'] && 'Changed words' === $fh_cl['settings']['seed_how'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => "GobyGal | K7Q2\nSumpThing | 89" ) ), $fh_old, false );
check( 'a piece changed: the seed\'s time moves', '2031-01-06T18:00:00Z' === $fh_cl['settings']['seed_set_at'] && 'K7Q2-89' === $fh_cl['settings']['seed'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => "GobyGal | K7Q2\nSumpThing |" ) ), $fh_old, false );
check( 'an empty piece is refused', array() !== $fh_cl['errors'] && false !== strpos( implode( ' ', $fh_cl['errors'] ), 'Row 2' ), json_encode( $fh_cl['errors'] ) );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => '' ) ), $fh_old, false );
check( 'seed pieces chosen with no piece: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => 'A | ' . str_repeat( 'x', 199 ) . "\nB | y" ) ), $fh_old, false );
check( 'a finished seed over 200 characters: refused', array() !== $fh_cl['errors'] && false !== strpos( implode( ' ', $fh_cl['errors'] ), '200' ), json_encode( $fh_cl['errors'] ) );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => "A | <b>x</b>\nB | y" ) ), $fh_old, false );
check( 'a piece the Draw Check page would read differently (a tag): refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => "A | two  spaces\nB | y" ) ), $fh_old, false );
check( '… two spaces in a row: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array( 'seed_from' => 'typed', 'typed_seed' => '  MY-SEED-1 ' ), array(), false );
check( 'one typed seed: the seed, its time', array() === $fh_cl['errors'] && 'MY-SEED-1' === $fh_cl['settings']['seed'] && '' !== $fh_cl['settings']['seed_set_at'] );
$fh_cl = $k->clean( array( 'seed_from' => 'typed', 'typed_seed' => '' ), array(), false );
check( 'one typed seed chosen, none typed: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array( 'seed_from' => 'site', 'typed_seed' => 'MY-SEED-1' ), array(), false );
check( 'a seed typed while "the site makes it" is chosen: refused (the record would say the site made it; owner walk, fix 2)', 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'the typed seed box is filled in' ) );
$fh_cl = $k->clean( array( 'seed_from' => 'site' ), $fh_old, false );
check( 'back to the site\'s seed with the pieces left in their box: refused, naming it', 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'the seed pieces box is filled in' ), json_encode( $fh_cl['errors'] ) );
$fh_cl = $k->clean( array( 'seed_from' => 'site', 'pieces' => '' ), $fh_old, false );
check( 'back to the site\'s seed with the pieces box emptied: no seed, no time, no error', array() === $fh_cl['errors'] && '' === $fh_cl['settings']['seed'] && '' === $fh_cl['settings']['seed_set_at'] && array() === $fh_cl['settings']['seed_pieces'], json_encode( $fh_cl ) );
$fh_cl = $k->clean( array( 'seed_link' => 'javascript:alert(1)' ), array(), false );
check( 'a link that is not a web address: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array( 'max_tickets' => '-2' ), array(), false );
check( 'most tickets per person not a whole number from 1: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array( 'seed_from' => 'nonsense' ), array(), false );
check( 'an unknown seed source: refused', array() !== $fh_cl['errors'] );
$fh_cl = $k->clean( array_merge( $fh_post, array( 'pieces' => "GobyGal | K7Q2\nSumpThing | 90" ) ), $fh_old, true );
check( 'after Draw (locked): any change is refused and the old settings are kept', array() !== $fh_cl['errors'] && $fh_old === $fh_cl['settings'], json_encode( $fh_cl ) );
$fh_cl = $k->clean( $fh_post, $fh_old, true );
check( 'after Draw: the same settings posted again pass', array() === $fh_cl['errors'] && $fh_old === $fh_cl['settings'], json_encode( $fh_cl ) );
Clock::freeze( null );

echo "4. Save → Draw → Finish, through core\n";
update_option( Contest_Store::SETTINGS, array( 'check_page' => 'https://shop.test/draw-check/' ) );
$cid = fh_add_contest(
	array(
		'kind'         => 'drawing',
		'title'        => 'Thank-you draw',
		'short'        => 'thank-you',
		'how_to_enter' => 'Reply in the thread.',
		'settings'     => $k->clean( array(), array(), false )['settings'],
	)
);
$fh_list     = "GobyGal\nSumpThing x2\nTangTamer\nReefRat";
$fh_tickets  = json_encode( array( 'GobyGal', 'SumpThing', 'SumpThing', 'TangTamer', 'ReefRat' ) );
$fh_open     = fh_ctx( '2031-01-06 10:00' );
$fh_closed   = fh_ctx( '2031-01-08 09:02' );
$fh_state    = function () use ( $cid ) {
	return Contest_Store::state( $cid, Clock::at( '2031-01-08 09:02' ) );
};
$fh_acts     = function ( $ctx ) use ( $k, $cid ) {
	$st = Contest_Store::state( $cid, $ctx->now );
	return array_column( $k->actions( Contest_Store::contest( $cid ), $st, $ctx ), null, 'do' );
};
$fh_a = $fh_acts( $fh_open );
check( 'open: Save the list (entries + the hidden browser_tickets), no Draw yet', isset( $fh_a['save_entries'] ) && ! isset( $fh_a['draw'] ) && 'textarea' === $fh_a['save_entries']['fields']['entries']['type'] && 'hidden' === $fh_a['save_entries']['fields']['browser_tickets']['type'] );
$fh_r = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => "GobyGal\nBob\t2" ), $fh_open );
check( '"Bob<tab>2" is refused with the line named, nothing saved ("Bob, 2" is saved as "Bob x2": seed-choice-test.php)', false !== strpos( $fh_r['error'], 'Line 2' ) && null === Contest_Store::raw( Contest_Store::IN . $cid ), json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => $fh_list, 'browser_tickets' => json_encode( array( 'GobyGal' ) ) ), $fh_open );
check( 'browser tickets that differ: refused, nothing saved', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::IN . $cid ) );
$fh_r = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => str_replace( "\n", "\r\n", $fh_list ) ), $fh_open );
check( 'saved without browser tickets (script off): kept, line endings made \n', '' === $fh_r['error'] && $fh_list === $fh_state()['input']['entries_text'], json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => $fh_list, 'browser_tickets' => $fh_tickets ), $fh_open );
$fh_in = $fh_state()['input'];
check( 'saved with the browser\'s tickets: the text, the tickets, when, who', '' === $fh_r['error'] && $fh_list === $fh_in['entries_text'] && $fh_tickets === $fh_in['tickets_json'] && '2031-01-06T16:00:00Z' === $fh_in['entries_saved_at'] && 'Shop Owner' === $fh_in['entries_by'] );
$fh_r = Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => $fh_tickets ), $fh_open );
check( 'Draw while open: refused, no commit', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::COMMIT . $cid ) );
$fh_a = $fh_acts( $fh_closed );
check( 'closed with a list: Draw, with its confirm sentence and the hidden browser_tickets', isset( $fh_a['draw'] ) && 'The winner shows on the public page the moment you press Draw. Press it when you want the reveal to happen.' === $fh_a['draw']['confirm'] && array( 'browser_tickets' ) === array_keys( $fh_a['draw']['fields'] ) && 'hidden' === $fh_a['draw']['fields']['browser_tickets']['type'] && ! empty( $fh_a['draw']['primary'] ) );
$fh_r = Contest_Store::run_act( $cid, 'draw', array(), $fh_closed );
check( 'Draw with no browser tickets (script off): refused, no commit', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::COMMIT . $cid ), json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => json_encode( array( 'GobyGal' ) ) ), $fh_closed );
check( 'Draw with browser tickets that differ: refused, no commit', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::COMMIT . $cid ) );
$fh_r = Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => $fh_tickets ), $fh_closed );
$fh_cm = $fh_state()['commit'];
check( 'Draw: the commit, with the site\'s seed', '' === $fh_r['error'] && is_array( $fh_cm ) && 'FH-2031-01-08-HHHHH' === $fh_cm['seed'] && 'site' === $fh_cm['seed_from'] && 'Thank-you draw' === $fh_cm['draw_name'], json_encode( $fh_r ) );
$fh_raw = Contest_Store::raw( Contest_Store::COMMIT . $cid );
$fh_r   = Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => $fh_tickets ), fh_ctx( '2031-01-08 09:05', function () {
	return 30;
} ) );
check( 'Draw again: "The drawing had already started.", still one seed', 'The drawing had already started.' === $fh_r['error'] && $fh_raw === Contest_Store::raw( Contest_Store::COMMIT . $cid ), json_encode( $fh_r ) );
$fh_in_raw = Contest_Store::raw( Contest_Store::IN . $cid );
$fh_r      = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => "A\nB" ), $fh_closed );
check( 'the list after Draw: refused, unchanged', '' !== $fh_r['error'] && $fh_in_raw === Contest_Store::raw( Contest_Store::IN . $cid ) );
$fh_a = $fh_acts( $fh_closed );
check( 'started: only "Finish the drawing", with no field (core posts payload)', array( 'finish' ) === array_keys( $fh_a ) && empty( $fh_a['finish']['fields'] ), json_encode( $fh_a ) );

$fh_v = View::build( Contest_Store::contest( $cid ), Contest_Store::event( 'e1' ), $fh_state(), Clock::at( '2031-01-08 09:03' ) );
check( 'the view while started: no result, no seed, no list', null === $fh_v['result'] && false === strpos( json_encode( $fh_v ), $fh_cm['seed'] ) && false === strpos( json_encode( $fh_v ), 'SumpThing' ) && 'started' === $fh_v['phase'] );

$fh_pay = array(
	'seed'         => $fh_cm['seed'],
	'drawName'     => $fh_cm['draw_name'],
	'n'            => 1,
	'entries_text' => $fh_cm['entries_text'],
	'order'        => array( 'TangTamer', 'SumpThing', 'GobyGal', 'SumpThing', 'ReefRat' ),
	'ranked'       => array( 'TangTamer', 'SumpThing', 'GobyGal', 'ReefRat' ),
);
$fh_r = Contest_Store::run_act( $cid, 'finish', array( 'payload' => json_encode( array_merge( $fh_pay, array( 'seed' => 'FH-2031-01-08-AAAAA' ) ) ) ), $fh_closed );
check( 'a refused finish (a stale seed): no record, the commit kept as it was', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::RECORD . $cid ) && $fh_raw === Contest_Store::raw( Contest_Store::COMMIT . $cid ) );
$fh_r = Contest_Store::run_act( $cid, 'finish', array( 'payload' => 'not json' ), $fh_closed );
check( 'a finish with no readable payload: refused, nothing written', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::RECORD . $cid ) );
$fh_r = Contest_Store::run_act( $cid, 'pick_another', array( 'reason' => 'x' ), $fh_closed );
check( 'Pick another before the record: refused', '' !== $fh_r['error'] );
$fh_r = Contest_Store::run_act( $cid, 'finish', array( 'payload' => json_encode( $fh_pay ) ), fh_ctx( '2031-01-08 09:03', $fh_no_rng ) );
$fh_rec = $fh_state()['record'];
check( 'finish: the record, winner TangTamer, no rng call', '' === $fh_r['error'] && is_array( $fh_rec ) && array( 'TangTamer' ) === Record::current_winners( $fh_rec ), json_encode( $fh_r ) );
check( '… its proof carries the Draw Check page address', 'https://shop.test/draw-check/' === $fh_rec['proof']['check_base'] );
$fh_r = Contest_Store::run_act( $cid, 'finish', array( 'payload' => json_encode( $fh_pay ) ), $fh_closed );
check( 'finish again: refused, the record unchanged', '' !== $fh_r['error'] && $fh_rec === $fh_state()['record'] );

echo "5. The public view and the record page\n";
$fh_v = View::build( Contest_Store::contest( $cid ), Contest_Store::event( 'e1' ), $fh_state(), Clock::at( '2031-01-08 09:04' ) );
check( 'the public proof has exactly the pinned keys', constant( get_class( $k ) . '::PUBLIC_PROOF_KEYS' ) === array_keys( $fh_v['result']['proof'] ), json_encode( array_keys( $fh_v['result']['proof'] ) ) );
check( '… with the seed, the list as drawn, 4 people, 5 tickets, never who pressed', $fh_cm['seed'] === $fh_v['result']['proof']['seed'] && $fh_list === $fh_v['result']['proof']['entries_text'] && 4 === $fh_v['result']['proof']['people'] && 5 === $fh_v['result']['proof']['tickets'] && false === strpos( json_encode( $fh_v ), 'Shop Owner' ) );
check( 'ranked in the recorded order', array( 'TangTamer', 'SumpThing', 'GobyGal', 'ReefRat' ) === array_column( $fh_v['result']['ranked'], 'name' ) );
check( 'the label: the site made the seed, and what that does not show', 0 === strpos( $fh_v['result']['label'], 'Seeded draw. The site made this seed when the drawing started' ) && false !== strpos( $fh_v['result']['label'], 'cannot show the seed was not chosen' ) );
update_option( Contest_Store::SETTINGS, array( 'check_page' => 'https://shop.test/check-it/' ) );
$fh_v = View::build( Contest_Store::contest( $cid ), Contest_Store::event( 'e1' ), $fh_state(), Clock::at( '2031-01-08 09:04' ) );
check( 'the check page set later is used by the page (the record keeps its own)', 'https://shop.test/check-it/' === $fh_v['result']['proof']['check_base'] && 'https://shop.test/draw-check/' === $fh_state()['record']['proof']['check_base'] );
$fh_html = $k->record_html( Contest_Store::contest( $cid ), $fh_v );
check( 'record_html: the winner, the seed, where it came from', false !== strpos( $fh_html, 'TangTamer' ) && false !== strpos( $fh_html, $fh_cm['seed'] ) && false !== strpos( $fh_html, 'Made by the site at the draw' ) );
check( '… "List last saved", "Drawing started" (in the order they happened)', false !== strpos( $fh_html, 'List last saved 01-06-31 10:00 AM CST' ) && false !== strpos( $fh_html, 'Drawing started 01-08-31 9:02 AM CST' ) && strpos( $fh_html, 'List last saved' ) < strpos( $fh_html, 'Drawing started' ), $fh_html );
check( '… 4 people, 5 tickets; the order and the list in <details>', false !== strpos( $fh_html, '4 people' ) && false !== strpos( $fh_html, '5 tickets' ) && 2 <= substr_count( $fh_html, '<details' ) );
check( '… the empty check line and the check-yourself box for public.js', false !== strpos( $fh_html, 'class="fhe-proof-check"' ) && false !== strpos( $fh_html, 'class="fhe-proof-yourself"' ) );
$fh_t = $k->forum_text( Contest_Store::contest( $cid ), $fh_v, array( 'contest' => 'https://shop.test/giveaways/winter-fun/thank-you/', 'watch' => 'https://shop.test/giveaways/winter-fun/thank-you/#watch', 'event' => '', 'check_page' => '' ), 'result' );
check( 'forum result: title, prize, winner, seed, draw name, people / tickets, watch link', false !== strpos( $fh_t, 'Thank-you draw — A test prize' ) && false !== strpos( $fh_t, 'Winner: TangTamer' ) && false !== strpos( $fh_t, $fh_cm['seed'] ) && false !== strpos( $fh_t, 'Draw name: Thank-you draw' ) && false !== strpos( $fh_t, '4 people, 5 tickets' ) && false !== strpos( $fh_t, 'Check it yourself and watch it again: https://shop.test/giveaways/winter-fun/thank-you/#watch' ), $fh_t );
check( '… no entry list, no long link', false === strpos( $fh_t, 'ReefRat' ) && false === strpos( $fh_t, '#seed=' ) );

echo "6. Pick another winner: the next in the same order, never a redraw\n";
$fh_a = $fh_acts( $fh_closed );
check( 'decided: only Pick another winner, with a reason', array( 'pick_another' ) === array_keys( $fh_a ) && isset( $fh_a['pick_another']['fields']['reason'] ) );
$fh_r = Contest_Store::run_act( $cid, 'pick_another', array( 'reason' => '   ' ), fh_ctx( '2031-01-09 10:00', $fh_no_rng ) );
check( 'no reason: refused', '' !== $fh_r['error'] && 1 === count( $fh_state()['record']['lines'] ) );
$fh_r = Contest_Store::run_act( $cid, 'pick_another', array( 'reason' => 'Did not answer in 3 days' ), fh_ctx( '2031-01-09 10:00', $fh_no_rng ) );
$fh_rec = $fh_state()['record'];
check( 'rank 1 next (SumpThing), no rng call', '' === $fh_r['error'] && array( 'SumpThing' ) === Record::current_winners( $fh_rec ) && 1 === $fh_rec['lines'][1]['rank'], json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $cid, 'pick_another', array( 'reason' => 'Said no thanks' ), fh_ctx( '2031-01-09 11:00', $fh_no_rng ) );
$fh_rec = $fh_state()['record'];
check( 'then rank 2 (GobyGal), the earlier lines kept with their reasons', array( 'GobyGal' ) === Record::current_winners( $fh_rec ) && 2 === $fh_rec['lines'][2]['rank'] && 'Did not answer in 3 days' === $fh_rec['lines'][0]['reason'] && 'Said no thanks' === $fh_rec['lines'][1]['reason'] );
check( 'the commit is still the one seed', $fh_raw === Contest_Store::raw( Contest_Store::COMMIT . $cid ) );
$fh_v    = View::build( Contest_Store::contest( $cid ), Contest_Store::event( 'e1' ), $fh_state(), Clock::at( '2031-01-09 12:00' ) );
$fh_html = $k->record_html( Contest_Store::contest( $cid ), $fh_v );
check( 'the record page shows the reasons', false !== strpos( $fh_html, 'Did not answer in 3 days' ) && false !== strpos( $fh_html, 'GobyGal' ) );

echo "7. Seed pieces and a typed seed, end to end\n";
Clock::freeze( Clock::at( '2031-01-07 22:00' ) );
$fh_set = $k->clean(
	array(
		'seed_from' => 'pieces',
		'pieces'    => "GobyGal | K7Q2\n<i>Reef</i>Rat | 88\n | 5Z",
		'seed_how'  => 'Three members each posted a code after entries closed',
		'seed_link' => 'https://forum.test/t/42',
	),
	array(),
	false
);
Clock::freeze( null );
check( 'the pieces settings are clean', array() === $fh_set['errors'], json_encode( $fh_set ) );
$cid2 = fh_add_contest(
	array(
		'kind'     => 'drawing',
		'title'    => 'Thank-you draw',
		'short'    => 'thank-you-2',
		'settings' => $fh_set['settings'],
	)
);
Contest_Store::run_act( $cid2, 'save_entries', array( 'entries' => "Ann\nBob" ), fh_ctx( '2031-01-07 23:00' ) );
$fh_r  = Contest_Store::run_act( $cid2, 'draw', array( 'browser_tickets' => json_encode( array( 'Ann', 'Bob' ) ) ), fh_ctx( '2031-01-08 09:00', $fh_no_rng ) );
$fh_c2 = Contest_Store::state( $cid2, Clock::at( '2031-01-08 09:00' ) )['commit'];
check( 'Draw with pieces: the joined seed, no rng call', '' === $fh_r['error'] && 'K7Q2-88-5Z' === $fh_c2['seed'] && 'pieces' === $fh_c2['seed_from'], json_encode( $fh_r ) );
$fh_r  = Contest_Store::run_act( $cid2, 'finish', array( 'payload' => json_encode( array( 'seed' => $fh_c2['seed'], 'drawName' => $fh_c2['draw_name'], 'n' => 1, 'entries_text' => $fh_c2['entries_text'], 'order' => array( 'Bob', 'Ann' ), 'ranked' => array( 'Bob', 'Ann' ) ) ) ), fh_ctx( '2031-01-08 09:01' ) );
$fh_st = Contest_Store::state( $cid2, Clock::at( '2031-01-08 09:01' ) );
$fh_v  = View::build( Contest_Store::contest( $cid2 ), Contest_Store::event( 'e1' ), $fh_st, Clock::at( '2031-01-08 09:01' ) );
check( 'the public proof keeps the pieces as { from, gave } (the givers\' names survive)', array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ), array( 'from' => 'ReefRat', 'gave' => '88' ), array( 'from' => '', 'gave' => '5Z' ) ) === $fh_v['result']['proof']['pieces'], json_encode( $fh_v['result']['proof']['pieces'] ) );
check( 'the label: put together from pieces given by members, naming them', 0 === strpos( $fh_v['result']['label'], 'Seeded draw. The seed was put together from pieces given by members: GobyGal, ReefRat and one not named.' ), $fh_v['result']['label'] );
$fh_html = $k->record_html( Contest_Store::contest( $cid2 ), $fh_v );
check( 'record_html: each piece with its giver, the rule, the how line and the link', false !== strpos( $fh_html, '<td>GobyGal</td><td><code>K7Q2</code></td>' ) && false !== strpos( $fh_html, 'joined in the listed order with a dash' ) && false !== strpos( $fh_html, 'Three members each posted a code after entries closed' ) && false !== strpos( $fh_html, 'href="https://forum.test/t/42"' ), $fh_html );
check( '… "Seed set" before "List last saved" here, as they happened', false !== strpos( $fh_html, 'Seed set 01-07-31 10:00 PM CST' ) && strpos( $fh_html, 'Seed set' ) < strpos( $fh_html, 'List last saved' ) );
$fh_t = $k->forum_text( Contest_Store::contest( $cid2 ), View::build( Contest_Store::contest( $cid2 ), Contest_Store::event( 'e1' ), array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( '2031-01-06 10:00' ) ), array( 'contest' => 'https://shop.test/giveaways/winter-fun/thank-you-2/' ), 'opening' );
check( 'forum opening: the seed source line, never the pieces themselves', false !== strpos( $fh_t, 'pieces given by members' ) && false === strpos( $fh_t, 'K7Q2' ) && false !== strpos( $fh_t, 'https://shop.test/giveaways/winter-fun/thank-you-2/' ), $fh_t );
$fh_facts = $k->facts( Contest_Store::contest( $cid2 ), array( 'input' => array( 'entries_text' => "Ann\nBob" ), 'commit' => null, 'record' => null, 'phase' => 'open' ), 'open' );
check( 'facts before the record: never the seed or a piece or the list', false === strpos( json_encode( $fh_facts ), 'K7Q2' ) && false === strpos( json_encode( $fh_facts ), 'Ann' ), json_encode( $fh_facts ) );

$fh_rt = Record::make( 'c9', 'drawing', array( 'A', 'B' ), array( 'method' => 'seeded', 'seed_from' => 'typed', 'seed' => 'MY-SEED-1', 'seed_set_at' => '2031-01-07T11:00:00Z' ), array(), '2031-01-08T15:00:00Z', 'x' );
check( 'the label: typed — entered by the shop, with when', 0 === strpos( $k->label_for( $fh_rt ), 'Seeded draw. The seed was entered by the shop on 01-07-31 5:00 AM CST.' ), $k->label_for( $fh_rt ) );
check( 'a label for any proof, even one without a source', '' !== $k->label_for( array( 'proof' => array() ) ) && '' !== $k->label_for( array() ) );
$fh_cs = Contest_Store::contest( $cid2 );
check( 'opening text with the site\'s seed: no seed line', false === strpos( $k->forum_text( array_merge( $fh_cs, array( 'settings' => array( 'seed_from' => 'site' ) ) ), array(), array( 'contest' => 'u' ), 'opening' ), 'seed' ) );

echo "8. boot(): the shared draw files, registered once, from lottery-draw/js/\n";
$GLOBALS['fh_scripts'] = array();
if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is( $h, $what = 'enqueued' ) {
		return isset( $GLOBALS['fh_scripts'][ $h ] );
	}
}
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $h, $src, $deps = array(), $ver = false, $foot = false ) {
		$GLOBALS['fh_scripts'][ $h ] = array( $src, $deps, $ver, $foot );
		return true;
	}
}
$GLOBALS['fh_scripts']['fishotel-draw-check'] = array( 'kept', array(), 'old', true );
$k->boot();
check( 'fishotel-draw-core registered from lottery-draw/js/draw.js, in the footer', array( 'https://shop.test/wp-content/plugins/fishotel-misc-plugin/includes/sections/lottery-draw/js/draw.js', array(), 'test', true ) === $GLOBALS['fh_scripts']['fishotel-draw-core'], json_encode( $GLOBALS['fh_scripts'] ) );
check( 'one already registered is left as it is', 'kept' === $GLOBALS['fh_scripts']['fishotel-draw-check'][0] );
unset( $GLOBALS['fh_scripts']['fishotel-draw-check'] );
$k->boot();
check( 'fishotel-draw-check registered from draw-check.js, needing fishotel-draw-core', array( 'https://shop.test/wp-content/plugins/fishotel-misc-plugin/includes/sections/lottery-draw/js/draw-check.js', array( 'fishotel-draw-core' ), 'test', true ) === $GLOBALS['fh_scripts']['fishotel-draw-check'] );
check( 'both draw files are there to load', is_file( FISHOTEL_MISC_PATH . 'includes/sections/lottery-draw/js/draw.js' ) && is_file( FISHOTEL_MISC_PATH . 'includes/sections/lottery-draw/js/draw-check.js' ) );

fh_finish();
