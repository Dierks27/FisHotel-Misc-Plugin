<?php
/**
 * An entry of the tank log corrected, removed, put back (0.46.44): what
 * each kind of entry may do and in which words it is refused, which days
 * it may be moved to, what is written (and that the second row says what
 * it was), what is asked, an exact way back, two people at once, a write
 * that fails, the red box's "Done late" that rested on a dose — and the
 * SQL of the real Store against a stand-in database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/log-edit-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/log-edit-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Import;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;

$t   = '2026-12-30';
$row = static function ( array $more ) {
	return $more + array( 'id' => 7, 'tank_id' => 0, 'building_id' => 5, 'setup_id' => null, 'kind' => 'note', 'value' => null, 'note' => '', 'logged_at' => '2026-12-28 15:00:00', 'created_at' => '2026-12-28 15:00:00', 'source' => 'manual', 'actor_id' => 8 );
};

echo "1. What an entry is\n";
$kinds = array(
	'dose'    => array( 'kind' => 'dose', 'value' => 2.0, 'note' => 'Metronidazole 2 g · 25 mg per gallon, 205 gal' ),
	'tick'    => array( 'kind' => 'dose', 'note' => 'metronidazole' ),
	'copper'  => array( 'kind' => 'copper', 'value' => 2.4 ),
	'note'    => array( 'note' => 'filter cleaned' ),
	'answer'  => array( 'note' => 'Not done: forgot (x)' . Missed::marker( 'skip', 'b5', 'copper test', '2026-12-25' ) ),
	'removed' => array( 'note' => 'Removed: copper 2.4 · logedit:removed' ),
);
foreach ( $kinds as $kind => $fields ) {
	check_same( $kind, $kind, Log_Edit::kind_of( $row( $fields ) ) );
}
check_same( 'a test, a water change, a feeding', array( 'tick', 'tick', 'tick' ), array( Log_Edit::kind_of( $row( array( 'kind' => 'test' ) ) ), Log_Edit::kind_of( $row( array( 'kind' => 'water_change' ) ) ), Log_Edit::kind_of( $row( array( 'kind' => 'feed' ) ) ) ) );
check_same( 'in short', array( 'Metronidazole 2 g', 'metronidazole', 'copper 2.4', 'note “filter cleaned”', 'water change 25 %' ), array( Log_Edit::text_of( $row( $kinds['dose'] ) ), Log_Edit::text_of( $row( $kinds['tick'] ) ), Log_Edit::text_of( $row( $kinds['copper'] ) ), Log_Edit::text_of( $row( $kinds['note'] ) ), Log_Edit::text_of( $row( array( 'kind' => 'water_change', 'note' => 'water change 25 % #12' ) ) ) ) );
check_same( 'an answer of the last seven days', 'This is an answer from the red box. Take it back on To do, under “Answered lately”.', Log_Edit::why_not( $row( $kinds['answer'] ), '2027-01-03' ) );
check_same( 'an older one', 'This is an answer from the red box, older than 7 days. It stays as it is.', Log_Edit::why_not( $row( $kinds['answer'] ), '2027-01-04' ) );
check_same( 'the first is the one the red box still offers "Take back" for', array( 1, 0 ), array( count( Missed::answers( array( $row( $kinds['answer'] ) ), '2027-01-03' )['lately'] ), count( Missed::answers( array( $row( $kinds['answer'] ) ), '2027-01-04' )['lately'] ) ) );
check_same( 'one taken back', 'This is an answer from the red box, taken back. It stays as it is.', Log_Edit::why_not( $row( array( 'note' => 'Taken back: x' . Missed::marker_off( 5 ) ) ), $t ) );
check_same( 'a removed one', 'This entry was removed. Put it back first, then change it.', Log_Edit::why_not( $row( $kinds['removed'] ), $t ) );
check_same( 'every other kind is corrected here', array( '', '', '', '' ), array_map( static function ( $kind ) use ( $kinds, $row, $t ) {
	return Log_Edit::why_not( $row( $kinds[ $kind ] ), $t );
}, array( 'dose', 'tick', 'copper', 'note' ) ) );

echo "2. Edit: what is written, what is said\n";
$s  = le_week();
$id = le_dose( $s, 5, 'metro', 5.1, 'g', '2026-12-28' );
$s->logs[ $id ]['note'] = 'Metronidazole 5.1 g · 25 mg per gallon, 205 gal';
$was = $s->logs[ $id ];
$r   = le_change( $s, $t, 'log_edit', $id, array( 'amount' => '6', 'unit' => 'g' ) );
check_same( 'another amount: the working is no longer true and goes', array( 'Changed: Metronidazole 5.1 g → 6 g on 12-28-26.', 'Metronidazole 6 g', 6.0 ), array( $r['message'], $s->logs[ $id ]['note'], $s->logs[ $id ]['value'] ) );
check_same( 'its id, water, who and when it was typed stay', array_diff_key( $was, array_flip( array( 'note', 'value' ) ) ), array_diff_key( $s->logs[ $id ], array_flip( array( 'note', 'value' ) ) ) );
$trace = le_last( $s );
check_same( 'the second row: a note in the same water, now, by who pressed', array( 'note', null, 5, '2026-12-30 18:00:00', 8, 'manual' ), array( $trace['kind'], $trace['value'], $trace['building_id'], $trace['logged_at'], $trace['actor_id'], $trace['source'] ) );
check_same( 'it says what it was', array( 'verb' => 'edit', 'of' => $id, 'kind' => 'dose', 'value' => 5.1, 'logged_at' => $was['logged_at'], 'note' => $was['note'] ), Log_Edit::parse_trace( $trace['note'] ) );
check_same( 'and reads as a sentence', 'Changed: Metronidazole 5.1 g on 12-28-26 is now Metronidazole 6 g on 12-28-26', Log_Edit::strip( $trace['note'] ) );
$r = le_change( $s, $t, 'log_edit', $id, array( 'amount' => '4500', 'unit' => 'mg' ) );
check_same( 'in the other unit of a weight', array( true, 'Metronidazole 4500 mg' ), array( $r['ok'], $s->logs[ $id ]['note'] ) );
check_same( 'which reads as its amount, whatever the number column can hold', array( 4500.0, 'mg' ), Log_Edit::amount_of( $s->logs[ $id ], Medications::current() ) );
$r = le_change( $s, $t, 'log_edit', $id, array( 'unit' => 'ml' ) );
check_same( 'not in one it does not convert to', 'Which unit? mg, g, ml, tsp, drops or each.', $r['message'] );
$late = le_late( $s, $t, 'b5', 'med:metro', '2026-12-26', array( 'amount' => '5.1', 'unit' => 'g' ) );
$id   = le_last( $s )['id'];
$r    = le_change( $s, $t, 'log_edit', $id, array( 'amount' => '5', 'day' => '2026-12-28', 'sure' => '' ) );
$r    = $r['ok'] ? $r : le_change( $s, $t, 'log_edit', $id, array( 'amount' => '5', 'day' => '2026-12-28', 'sure' => $r['ask'] ) );
check_same( 'both, of one logged late: that it was stays', array( 'Changed: Metronidazole 5.1 g, 12-26-26 → Metronidazole 5 g, 12-28-26.', 'Metronidazole 5 g · logged late 12-30-26' ), array( substr( $r['message'], 0, strlen( 'Changed: Metronidazole 5.1 g, 12-26-26 → Metronidazole 5 g, 12-28-26.' ) ), $s->logs[ $id ]['note'] ) );
$cu = cu_read( $s, 5, '2026-12-28', 24 );
$r  = le_change( $s, $t, 'log_edit', $cu, array( 'value' => '2.4' ) );
check_same( 'a reading', array( 'Changed: copper 24 → 2.4 on 12-28-26.', 2.4 ), array( $r['message'], $s->logs[ $cu ]['value'] ) );
$note = $s->log_tank( tank_id( $s, 521 ), array( 'kind' => 'note', 'note' => "Filter cleand\nagain", 'logged_at' => '2026-12-28 15:00:00' ) );
$r    = le_change( $s, $t, 'log_edit', $note, array( 'note' => "Filter cleaned\nagain" ) );
check_same( 'a note', array( 'The note is changed.', "Filter cleaned\nagain" ), array( $r['message'], $s->logs[ $note ]['note'] ) );
$r = le_change( $s, $t, 'log_edit', $note, array( 'note' => 'x · missed:skip|b5|a|2026-12-01 · logedit:removed · import:2026-1#14' ) );
check_same( 'typed text never poses as one of the marks', array( 'note', null, '' ), array( Log_Edit::kind_of( $s->logs[ $note ] ), Missed::parse( $s->logs[ $note ]['note'] ), Import::marker_of( $s->logs[ $note ]['note'] ) ) );
$tick = $s->log_building( 5, array( 'kind' => 'water_change', 'note' => 'water change 25 %', 'logged_at' => Store::site_noon_utc( $t ) ) );
$r    = le_change( $s, $t, 'log_edit', $tick, array( 'day' => '2026-12-29' ) );
check_same( 'a tick: its day, its text byte for byte', array( 'Changed: water change 25 %, 12-30-26 → 12-29-26.', 'water change 25 %', Store::site_noon_utc( '2026-12-29' ) ), array( $r['message'], $s->logs[ $tick ]['note'], $s->logs[ $tick ]['logged_at'] ) );
$s->clock = "$t 20:30:00";
le_change( $s, $t, 'log_edit', $tick, array( 'day' => $t ) );
check_same( 'back to today: now, not noon', "$t 20:30:00", $s->logs[ $tick ]['logged_at'] );

echo "3. Edit: refused, asked\n";
$n = count( $s->logs );
check_same( 'nothing different', 'Nothing to change: it says that already.', le_change( $s, $t, 'log_edit', $cu )['message'] );
check_same( 'the same number typed otherwise', 'Nothing to change: it says that already.', le_change( $s, $t, 'log_edit', $cu, array( 'value' => '2.40' ) )['message'] );
check_same( 'an empty note', 'Type the note. To take it away, press Remove.', le_change( $s, $t, 'log_edit', $note, array( 'note' => ' ' ) )['message'] );
check_same( 'an amount', 'How much? An amount above 0 and at most 9999.', le_change( $s, $t, 'log_edit', $id, array( 'amount' => '-1' ) )['message'] );
check_same( 'a reading', 'How much? A reading like 2.4.', le_change( $s, $t, 'log_edit', $cu, array( 'value' => 'x' ) )['message'] );
check_same( 'a day to come', 'That day has not come yet.', le_change( $s, $t, 'log_edit', $cu, array( 'day' => '2026-12-31' ) )['message'] );
check_same( 'further back than 30 days before the day it stands on', 'Pick a day between 11-28-26 and 12-30-26.', le_change( $s, $t, 'log_edit', $cu, array( 'day' => '2026-11-27' ) )['message'] );
check_same( 'no such entry', 'That entry is not in the log.', le_change( $s, $t, 'log_edit', 9999 )['message'] );
check_same( 'one in the log already', 'This entry is in the log already.', le_change( $s, $t, 'log_back', $cu )['message'] );
foreach ( array( 'log_edit', 'log_remove' ) as $act ) {
	$r = le_change( $s, $t, $act, $cu, array( 'sig' => 'aaaaaaaaaaaa', 'day' => '2026-12-27' ) );
	check_same( "$act of an entry changed since the page was drawn", array( 'This entry was changed since this page was opened. Nothing was changed now. Here it is as it stands.', true ), array( $r['message'], $r['reload'] ) );
}
check_same( 'none of these wrote anything', $n, count( $s->logs ) );
check( 'the day it stands on is always one', le_change( $s, '2028-06-01', 'log_edit', $cu, array( 'value' => '2.5' ) )['ok'] );
$s->clock = "$t 18:00:00";
$two = le_dose( $s, 5, 'metro', 5.1, 'g', '2026-12-20' );
$r   = le_change( $s, $t, 'log_edit', $two, array( 'day' => '2026-12-28' ) );
check( 'onto a day that has one already: asked once', ! $r['ok'] && false !== strpos( $r['message'], 'is logged for 12-28-26 in Building 500 already. Press again to keep both.' ), $r['message'] );
check( 'and kept', le_change( $s, $t, 'log_edit', $two, array( 'day' => '2026-12-28', 'sure' => $r['ask'] ) )['ok'] );
$r = le_change( $s, $t, 'log_edit', $two, array( 'amount' => '51' ) );
check_same( 'far from the suggestion', 'That is 10 times the suggested 5.1 g. Press again if it is right.', $r['message'] );

echo "4. Remove and put back\n";
$s    = le_week();
$long = $s->log_tank( tank_id( $s, 521 ), array( 'kind' => 'note', 'note' => 'x' ) );
$text = substr( str_repeat( 'Ä mess · missed:skip|b5|a|2026-12-01 · earlyqt:run|o41|1 | # % ', 40 ), 0, 1999 );
$s->logs[ $long ]['note'] = $text;
$was = $s->logs[ $long ];
$r   = le_change( $s, $t, 'log_remove', $long );
check( 'a removed note of the longest kind', $r['ok'] && Log_Edit::is_removed( $s->logs[ $long ] ), $r['message'] );
check_same( 'counts for nothing', array( 'note', null, null, null ), array( $s->logs[ $long ]['kind'], $s->logs[ $long ]['value'], Missed::parse( $s->logs[ $long ]['note'] ), Early_Qt::parse( $s->logs[ $long ]['note'] ) ) );
$r = le_change( $s, $t, 'log_back', $long );
check_same( 'put back exactly, every byte', $was, $s->logs[ $long ] );
$ids = array(
	'dose'   => le_dose( $s, 5, 'metro', 5.1, 'g', '2026-12-28' ),
	'copper' => cu_read( $s, 5, '2026-12-28', 2.31 ),
	'tick'   => log_on( $s, 5, '2026-12-28', 'water_change', 'water change 25 %' ),
	'feed'   => log_on( $s, 5, '2026-12-28', 'feed', 'feed' ),
);
foreach ( $ids as $kind => $id ) {
	$was = $s->logs[ $id ];
	$out = le_change( $s, $t, 'log_remove', $id );
	$mid = $s->logs[ $id ];
	$in  = le_change( $s, $t, 'log_back', $id );
	check_same( "$kind: removed, and as it was", array( true, true, $was ), array( $out['ok'] && Log_Edit::is_removed( $mid ), $in['ok'], $s->logs[ $id ] ) );
	check( '…the removed one cannot be edited, and says why', 'This entry was removed. Put it back first, then change it.' === Log_Edit::why_not( $mid, $t ) );
}
$id = $ids['dose'];
le_change( $s, $t, 'log_remove', $id );
le_dose( $s, 5, 'metro', 4, 'g', '2026-12-28' );
$r = le_change( $s, $t, 'log_back', $id );
check_same( 'put back beside another', 'Metronidazole 4 g is logged for 12-28-26 in Building 500 already. Press again to keep both.', $r['message'] );
check( 'and kept', le_change( $s, $t, 'log_back', $id, array( 'sure' => $r['ask'] ) )['ok'] );
$lines = Log_Edit::change_lines( $s->entry_changes( array( $id ) ), Medications::current() );
check_same( 'History says it all, the oldest first', array( 'removed', 'put back', 'removed', 'put back' ), array_map( static function ( $line ) {
	return 0 === strpos( $line, 'put back' ) ? 'put back' : explode( ' ', $line )[0];
}, $lines[ $id ] ) );
le_change( $s, $t, 'log_edit', $id, array( 'amount' => '3' ) );
$lines = Log_Edit::change_lines( $s->entry_changes( array( $id ) ), Medications::current() );
check_same( 'and what it was, who and when', 'changed ' . Admin::site_time( "$t 18:00:00" ) . ' by Test Keeper: was 5.1 g on 12-28-26', end( $lines[ $id ] ) );
// Removed, put back, corrected, removed again: it comes back as it was the last time, never as it was the first.
$id = le_dose( $s, 5, 'metro', 5.1, 'g', '2026-12-20' );
le_change( $s, $t, 'log_remove', $id );
le_change( $s, $t, 'log_back', $id );
le_change( $s, $t, 'log_edit', $id, array( 'amount' => '4', 'day' => '2026-12-22' ) );
$was = $s->logs[ $id ];
le_change( $s, $t, 'log_remove', $id );
le_change( $s, $t, 'log_back', $id );
check_same( 'put back a second time: the corrected entry', array( $was, 'Metronidazole 4 g', '2026-12-22' ), array( $s->logs[ $id ], Log_Edit::text_of( $s->logs[ $id ] ), Log_Edit::day_of( $s->logs[ $id ] ) ) );
// From the workbook: the mark stays, so a second import does not bring it back.
$imp = $s->log_building( 5, array( 'kind' => 'copper', 'value' => 2.4, 'note' => 'import:2026-1#14', 'source' => 'import', 'logged_at' => '2026-12-28 15:00:00' ) );
$key = $s->imported_log_keys( '2026-1' );
le_change( $s, $t, 'log_edit', $imp, array( 'value' => '2.2' ) );
check_same( 'an imported row, corrected', $key, $s->imported_log_keys( '2026-1' ) );
le_change( $s, $t, 'log_remove', $imp );
check_same( '… and removed: the import still knows it', array( $key, 'Removed: copper 2.2' ), array( $s->imported_log_keys( '2026-1' ), Import::strip_marker( Log_Edit::strip( $s->logs[ $imp ]['note'] ) ) ) );
$s->log_building( 5, array( 'kind' => 'dose', 'value' => 5, 'note' => 'Metronidazole 5 g · import:2026-1#15', 'source' => 'import', 'logged_at' => '2026-12-26 15:00:00' ) );
$imp = le_last( $s )['id'];
le_change( $s, $t, 'log_edit', $imp, array( 'amount' => '6' ) );
check_same( 'an imported dose keeps its mark with another amount', 'Metronidazole 6 g · import:2026-1#15', $s->logs[ $imp ]['note'] );

echo "5. \"Done late\" that rested on the dose\n";
$s   = le_week( 'With Testaway' ); // Testaway is due on day 5, 12-20, and nobody logged it.
$t   = '2026-12-22';
foreach ( $s->logs as $k => $one ) {
	if ( strcmp( $one['logged_at'], '2026-12-22' ) >= 0 ) {
		unset( $s->logs[ $k ] );
	}
}
$item = null;
foreach ( m( $s, $t )['items'] as $one ) {
	$item = 'b5' === $one['water'] && 'Testaway' === $one['step'] ? $one : $item;
}
$dose = le_dose( $s, 5, 'testaway', 2, 'g', '2026-12-21' );
answer( $s, $t, $item, 'late', array( 'date' => '2026-12-21' ) );
check_same( 'answered: closed', 0, le_red( $s, $t ) );
$n = count( $s->logs );
$r = le_change( $s, $t, 'log_remove', $dose );
check_same( 'the dose removed: the answer goes with it, and the line is open again', array( 1, true ), array( le_red( $s, $t ), false !== strpos( $r['message'], 'The answer “Done late on 12-21-26 (Testaway, due 12-20-26)” rested on it and is taken back.' ) ) );
check_same( 'two rows more: what it was, and the "Taken back"', array( $n + 2, 'Taken back: Done late on 12-21-26 (Testaway, due 12-20-26)' ), array( count( $s->logs ), Missed::strip( le_last( $s )['note'] ) ) );
$s2 = le_week( 'With Testaway' );
$t  = '2026-12-22';
foreach ( $s2->logs as $k => $one ) {
	if ( strcmp( $one['logged_at'], '2026-12-22' ) >= 0 ) {
		unset( $s2->logs[ $k ] );
	}
}
$dose = le_dose( $s2, 5, 'testaway', 2, 'g', '2026-12-21' );
$also = le_dose( $s2, 5, 'testaway', 1, 'g', '2026-12-21' );
answer( $s2, $t, $item, 'late', array( 'date' => '2026-12-21' ) );
le_change( $s2, $t, 'log_edit', $dose, array( 'day' => $t ) );
check_same( 'another dose of it is left there: the answer stands', 0, le_red( $s2, $t ) );
$s2->fail_change = 'also';
$before          = $s2->logs;
$r               = le_change( $s2, $t, 'log_remove', $also );
check_same( 'the "Taken back" cannot be written: nothing is', array( 'It could not be saved. Nothing was changed. Try again.', $before ), array( $r['message'], $s2->logs ) );

echo "6. Copper of the QT start day\n";
$s  = le_week();
$t  = '2026-12-30';
$cu = array_values( array_filter( $s->logs, static function ( $one ) {
	return 5 === $one['building_id'] && 'dose' === $one['kind'] && 0 === strpos( $one['logged_at'], '2026-12-16' );
} ) )[0]['id'];
$open = Log_Edit::history( $s, array( 'remove' => (string) $cu ), $t, $settings )['open'];
check_same( 'the question says what hangs on it', 'Did this never happen? Copper Power 34 ml of 12-16-26, Building 500. It leaves the runs, the bath day and the shelf. It stays here in History and can be put back. This copper started their QT on 12-16-26: without it they read “QT not started” until the red box is answered.', $open['entry']['ask'] );
$r = le_change( $s, $t, 'log_remove', $cu );
check( 'and so it is', false !== strpos( $r['message'], 'These fish read “QT not started” now: the red box asks.' ) && 1 === count( Missed::for_request( $s, $t, $settings, $protocols )['held'] ), $r['message'] );
$r = le_change( $s, $t, 'log_back', $cu );
check( 'put back', false !== strpos( $r['message'], 'Their QT counts as started.' ), $r['message'] );
$other = array_values( array_filter( $s->logs, static function ( $one ) {
	return 5 === $one['building_id'] && 'dose' === $one['kind'] && 0 === strpos( $one['logged_at'], '2026-12-17' ) && 34 === (int) $one['value'];
} ) )[0]['id'];
check( 'copper of any other day: the plain question', false === strpos( Log_Edit::history( $s, array( 'remove' => (string) $other ), $t, $settings )['open']['entry']['ask'], 'started their QT' ) );

echo "7. A temporary tank, also one taken down\n";
$s        = le_week();
$s->clock = '2026-12-20 18:00:00';
$setup    = shelf_temp( $s, 'Drops', 10, '2026-12-20' );
$dose     = $s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'dose', 'value' => 0.01, 'note' => 'Dropaway 0.01 ml', 'logged_at' => '2026-12-22 18:00:00' ) );
check_same( 'before it was set up', 'Pick a day between 12-20-26 and 12-24-26.', le_change( $s, '2026-12-24', 'log_edit', $dose, array( 'day' => '2026-12-19' ) )['message'] );
$s->clock = '2026-12-26 18:00:00';
$s->close_setup( $setup );
check_same( 'after it was taken down', 'Pick a day between 12-20-26 and 12-26-26.', le_change( $s, '2026-12-30', 'log_edit', $dose, array( 'day' => '2026-12-27' ) )['message'] );
$r = le_change( $s, '2026-12-30', 'log_edit', $dose, array( 'day' => '2026-12-21' ) );
check_same( 'its own days: corrected, in its own history', array( 'Changed: Dropaway 0.01 ml, 12-22-26 → 12-21-26.', $setup, $setup ), array( $r['message'], (int) $s->logs[ $dose ]['setup_id'], (int) le_last( $s )['setup_id'] ) );
$ask = Log_Edit::history( $s, array( 'remove' => (string) $dose ), '2026-12-30', $settings )['open'];
check_same( 'the question names the tank that is gone', array( 'TEMP 1 · 901', true ), array( $ask['where'], false !== strpos( $ask['entry']['ask'], 'Dropaway 0.01 ml of 12-21-26, TEMP 1 · 901.' ) ) );
$again = shelf_temp( $s, 'Drops', 10, '2026-12-28' );
le_change( $s, '2026-12-30', 'log_remove', $dose );
check_same( 'a new setup stands in the slot now: the second row is still of the old one', array( $setup, false ), array( (int) le_last( $s )['setup_id'], $setup === $again ) );

echo "8. Two people, and a write that fails\n";
$s  = le_week();
$t  = '2026-12-30';
$id = le_dose( $s, 5, 'metro', 5.1, 'g', '2026-12-28' );
$sig = Log_Edit::sig( $s->logs[ $id ] );
check( 'one changes it', le_change( $s, $t, 'log_edit', $id, array( 'amount' => '5' ) )['ok'] );
$at = $s->logs;
foreach ( array( 'log_edit', 'log_remove', 'log_back' ) as $act ) {
	$r = le_change( $s, $t, $act, $id, array( 'sig' => $sig ) );
	check_same( "the other's $act from the page of before: refused, nothing written", array( false, true, $at ), array( $r['ok'], $r['reload'] ?? false, $s->logs ) );
}
$raw = array( 'act' => 'log_late', 'what' => 'med:metro', 'day' => '2026-12-27', 'water' => 'b5', 'scope' => 'system', 'building' => '5', 'amount' => '5.1', 'unit' => 'g' );
le_post( $s, $t, $raw );
$n = count( $s->logs );
check( 'the same press twice: the second is asked about', ! le_post( $s, $t, $raw )['ok'] && $n === count( $s->logs ) );
foreach ( array( 'trace', 'update' ) as $what ) {
	$s->fail_change = $what;
	$at             = $s->logs;
	$r              = le_change( $s, $t, 'log_edit', $id, array( 'amount' => '4.9' ) );
	check_same( "$what fails: neither row is there", array( 'It could not be saved. Nothing was changed. Try again.', $at ), array( $r['message'], $s->logs ) );
}
$s->fail_change = '';

echo "9. Rights\n";
foreach ( Log_Edit::ACTS as $act ) {
	$raw = array( 'act' => $act, 'id' => (string) $id, 'sig' => Log_Edit::sig( $s->logs[ $id ] ), 'day' => '2026-12-27', 'amount' => '5', 'unit' => 'g', 'what' => 'med:metro', 'scope' => 'system', 'building' => '5' );
	$at  = $s->logs;
	$who = $GLOBALS['fh_current_user'];
	$r   = Admin_Temp::request( $s, $raw + array( 'nonce' => 'wrong' ), $t, $settings );
	$GLOBALS['fh_current_user'] = 3;
	$q   = Admin_Temp::request( $s, $raw + array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ), $t, $settings );
	$GLOBALS['fh_current_user'] = $who;
	check_same( "$act: no nonce, no right, nothing written", array( 403, 403, $at ), array( $r['status'], $q['status'], $s->logs ) );
}
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-front-desk.php' );
check( 'on the phone the one guard comes before every act', false !== strpos( $src, "public function ajax_act() {\n\t\tself::guard();" ) );
foreach ( array( 'class-log-edit.php', 'class-log-edit-view.php' ) as $file ) {
	$code = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents( dirname( __DIR__ ) . '/' . $file ) );
	check( "$file names no shop code, no option and no SQL", ! preg_match( '/\bwc_|WC_|woocommerce|post_meta|wp_update_post|Loss_Stock|Shop_Price|Costing|update_option|\$wpdb|record_event|create_stay/', $code ) );
}

echo "10. The real Store's SQL\n";
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
/** A stand-in $wpdb: one table in memory, what was asked is kept, and a failure can be made. */
class LE_Db {
	public $prefix = 'wp_';
	public $users  = 'wp_users';
	public $insert_id = 0;
	public $asked = array();
	public $rows = array();
	public $fail = '';
	public function __get( $name ) {
		return null;
	}
	public function prepare( $sql, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '/%[ds]/', static function ( $m ) use ( &$args ) {
			$arg = array_shift( $args );
			return '%d' === $m[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
		}, $sql );
	}
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
	public function query( $sql ) {
		$this->asked[] = $sql;
		if ( 'START TRANSACTION' === $sql ) {
			$this->kept = $this->rows;
		} elseif ( 'ROLLBACK' === $sql ) {
			$this->rows = $this->kept;
		}
		return true;
	}
	public function get_row( $sql, $how = null ) {
		$this->asked[] = $sql;
		return preg_match( '/id = (\d+)/', $sql, $m ) ? ( $this->rows[ (int) $m[1] ] ?? null ) : null;
	}
	public function get_results( $sql, $how = null ) {
		$this->asked[] = $sql;
		return array();
	}
	public function get_var( $sql ) {
		$this->asked[] = $sql;
		return null;
	}
	public function insert( $table, $data ) {
		$this->asked[] = "INSERT $table";
		if ( 'insert' === $this->fail ) {
			return false;
		}
		$this->insert_id                = max( array_keys( $this->rows ) ) + 1;
		$this->rows[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $data;
		return 1;
	}
	public function update( $table, $data, $where ) {
		$this->asked[] = "UPDATE $table " . implode( ',', array_keys( $data ) ) . ' WHERE ' . json_encode( $where );
		if ( 'update' === $this->fail ) {
			return false;
		}
		$this->rows[ $where['id'] ] = array_merge( $this->rows[ $where['id'] ], $data );
		return 1;
	}
	public $kept = array();
}
$was_db          = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = $db = new LE_Db();
$tables          = new ReflectionProperty( Store::class, 'tables_exist' );
$tables->setAccessible( true );
$tables->setValue( null, true );
$real        = new Store();
$db->rows[4] = array( 'id' => '4', 'tank_id' => '22', 'building_id' => null, 'setup_id' => '9', 'kind' => 'dose', 'value' => '2.000', 'note' => str_repeat( 'é', 990 ), 'logged_at' => '2026-12-28 18:00:00', 'actor_id' => '3', 'source' => 'manual', 'created_at' => '2026-12-28 18:00:00' );
$sig         = Log_Edit::sig( $db->rows[4] );
$gen         = $real->missed_generation();
$long        = 'Changed: x' . Log_Edit::trace_mark( 'edit', $db->rows[4] );
check_same( 'changed', 'ok', $real->change_entry( 4, $sig, array( 'value' => 3.0, 'id' => 9, 'actor_id' => 1 ), array( 'note' => $long, 'actor_id' => 8, 'source' => 'qr' ) ) );
$table = Store::table( 'tank_logs' );
check_same( 'one transaction: the row locked and read, the second row, the change by its id, nothing else', array( 'START TRANSACTION', "SELECT * FROM $table WHERE id = 4 FOR UPDATE", "INSERT $table", "UPDATE $table value WHERE {\"id\":4}", 'COMMIT' ), $db->asked );
check_same( 'the second row is whole (its note is never cut) and in the entry\'s own setup', array( $long, 22, 9, null, 'qr' ), array( $db->rows[5]['note'], $db->rows[5]['tank_id'], $db->rows[5]['setup_id'], $db->rows[5]['building_id'], $db->rows[5]['source'] ) );
check( 'longer than a typed note may be', strlen( $long ) > 5000 );
check( 'what the missed steps read is read again', $real->missed_generation() > $gen );
check_same( 'the same number read as text is the same entry', $sig, Log_Edit::sig( array( 'id' => 4, 'value' => 2 ) + $db->rows[4] ) );
$at = $db->rows;
check_same( 'changed since: refused, taken back', array( 'stale', 'ROLLBACK', $at ), array( $real->change_entry( 4, $sig, array( 'value' => 1 ), array( 'note' => 'x' ) ), end( $db->asked ), $db->rows ) );
check_same( 'gone', 'gone', $real->change_entry( 77, $sig, array(), array( 'note' => 'x' ) ) );
foreach ( array( 'insert', 'update' ) as $fail ) {
	$db->fail = $fail;
	check_same( "a failed $fail leaves both rows as they were", array( 'failed', $at ), array( $real->change_entry( 4, Log_Edit::sig( $db->rows[4] ), array( 'value' => 1 ), array( 'note' => 'x' ) ), $db->rows ) );
}
$db->fail = '';
check_same( 'the third write fails: all of it is taken back', array( 'failed', $at ), array( $real->change_entry( 4, Log_Edit::sig( $db->rows[4] ), array( 'value' => 1 ), array( 'note' => 'x' ), static function () {
	return false;
} ), $db->rows ) );
$db->asked = array();
$real->log_page( array( 'water' => 'b5', 'what' => 'treat', 'page' => 3, 'per' => 100 ) );
$sql = $db->asked[0];
check( 'a page: that building\'s rows and its tanks\', the kinds, no second rows, 100 and one more, from the 201st', false !== strpos( $sql, '( l.building_id = 5 OR ( l.tank_id > 0 AND t.building_id = 5 ) )' ) && false !== strpos( $sql, "( l.kind IN ('copper','dose','test','water_change') OR ( l.kind = 'note' AND l.note LIKE '% · logedit:removed' ) )" ) && false !== strpos( $sql, 'l.note NOT LIKE' ) && false !== strpos( $sql, 'ORDER BY l.logged_at DESC, l.id DESC LIMIT 101 OFFSET 200' ), $sql );
$real->log_page( array( 'water' => 's12' ) );
check( 'a temporary tank: that setup\'s', false !== strpos( end( $db->asked ), 'l.setup_id = 12' ) );
$real->log_page( array( 'water' => "b5' OR 1=1" ) );
check( 'nothing of the address reaches the query', false === strpos( end( $db->asked ), 'OR 1=1' ) );
$real->entry_changes( array( 9, 4 ) );
check( 'what was changed: only notes after the first of them', false !== strpos( end( $db->asked ), "l.kind = 'note' AND l.id > 4 AND l.note LIKE" ) );
$db->asked = array();
$real->entry_changes( array() );
check_same( 'nothing shown: nothing asked', array(), $db->asked );

// The phone's endpoint, on a page without a tank (the day's list opened by itself).
/** What the phone's endpoint answers (its own Store, on the stand-in database: an empty layout). */
$phone = static function ( array $post ) {
	$_POST = $_REQUEST = $post + array( 'nonce' => wp_create_nonce( \FisHotel\Misc\Sections\Clean_Room\Front_Desk::NONCE ), 'tank' => '0' );
	try {
		( new \FisHotel\Misc\Sections\Clean_Room\Front_Desk() )->ajax_act();
	} catch ( Fh_Test_Json $reply ) {
		$_POST = $_REQUEST = array();
		return array( $reply->status, (string) ( $reply->data['message'] ?? $reply->getMessage() ) );
	}
	$_POST = $_REQUEST = array();
	return null;
};
check_same( 'the day\'s list opened by itself has no tank: an act on a tank says so …', array( 400, 'That tank is not in the layout.' ), $phone( array( 'act' => 'copper', 'value' => '2.4' ) ) );
foreach ( Log_Edit::ACTS as $act ) {
	$r = $phone( array( 'act' => $act, 'id' => '1', 'sig' => 'x', 'what' => 'reading', 'value' => '2.4', 'day' => '2026-12-27', 'scope' => 'system', 'building' => '5', 'water' => 'b5' ) );
	check_same( "… $act is taken there", array( 400, 'log_late' === $act ? 'That building has no tanks.' : 'That entry is not in the log.' ), $r );
}
$GLOBALS['wpdb'] = $was_db;
fh_finish();
