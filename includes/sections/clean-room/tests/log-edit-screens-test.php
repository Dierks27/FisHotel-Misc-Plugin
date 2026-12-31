<?php
/**
 * The screens of 0.46.44: To do at the desk (closed until it is opened,
 * the day offered in the box and on the button, Edit on a done line, the
 * folded line at the foot), the same page byte for byte without the new
 * parts and with no read more, the History tab (a water, older pages, one
 * entry open, a removed one, an answer), the history of a temporary tank,
 * and the words of the page's foot.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/log-edit-screens-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/log-edit-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}
$two = $fname . ' 2';
$one = $fname . ' 1';

/** The History tab, drawn as Admin::render_page() draws it. */
function ls_history( $s, $today, array $get = array() ) {
	global $settings;
	$s->clock     = $s->clock && 0 === strpos( $s->clock, $today ) ? $s->clock : "$today 18:00:00";
	$tables_ok    = true;
	$can_settings = true;
	$flash        = '';
	$events       = array();
	$undone       = array();
	$later        = array();
	$log          = Log_Edit::history( $s, $get, $today, $settings );
	ob_start();
	include Clean_Room::path() . 'views/events.php';
	return (string) ob_get_clean();
}
function ls_all( $dom, $path ) {
	$out = array();
	foreach ( $dom->query( $path ) as $node ) {
		$out[] = $node;
	}
	return $out;
}
function ls_class( $name ) {
	return "contains(concat(' ', normalize-space(@class), ' '), ' $name ')";
}

echo "1. To do at the desk\n";
$s    = le_week();
$t    = '2026-12-30';
$s->clock = "$t 18:00:00";
$html = shelf_page( $s, $t );
$dom  = shelf_dom( $html );
$line = '//li[' . ls_class( 'fh-cr-todo-line' ) . ' and .//span[normalize-space(text())="' . $two . '"]]';
$fold = ls_all( $dom, $line . '//details[' . ls_class( 'fh-cr-late-fold' ) . ']' );
check_same( 'one quiet line under the dose, in each building', 2, count( $fold ) );
check( 'closed', '' === $fold[0]->getAttribute( 'open' ) && ! $fold[0]->hasAttribute( 'open' ) );
$form = $dom->query( './/form', $fold[0] )->item( 0 );
$day  = $dom->query( './/input[@type="date"]', $form )->item( 0 );
check_same( 'a native day box: the day it was due, from 30 days ago to yesterday', array( '2026-12-29', '2026-11-30', '2026-12-29' ), array( $day->getAttribute( 'value' ), $day->getAttribute( 'min' ), $day->getAttribute( 'max' ) ) );
check_same( 'its words', array( 'Done on another day?', 'Day', 'Amount', 'Log dose for 12-29-26' ), array_map( 'shelf_words', array_merge( iterator_to_array( $dom->query( './summary', $fold[0] ) ), iterator_to_array( $dom->query( './/label', $fold[0] ) ), iterator_to_array( $dom->query( './/button', $fold[0] ) ) ) ) );
$box = $dom->query( './/input[@data-med]', $form )->item( 0 );
check_same( 'the amount as the line\'s own box has it', array( '1.9', 'g' ), array( $box->getAttribute( 'value' ), $box->getAttribute( 'data-unit' ) ) );
check( 'Log dose of today stands where it stood', 1 === ls_all( $dom, $line . '//form[' . ls_class( 'fh-cr-amount' ) . ']' )[0]->getElementsByTagName( 'button' )->length );
$foot = ls_all( $dom, '//details[' . ls_class( 'fh-cr-late-fold--foot' ) . ']' );
check_same( 'one folded line at the foot of each block', count( le_list( $s, $t )['blocks'] ), count( $foot ) );
$options = array();
foreach ( $dom->query( './/select[' . ls_class( 'fh-cr-late__what' ) . ']/option', $foot[0] ) as $option ) {
	$options[ $option->getAttribute( 'value' ) ] = $option->getAttribute( 'data-units' );
}
check_same( 'it offers a copper reading first, then every medication in use', array( 'reading', array() ), array( key( $options ), array_diff( array_map( static function ( $med ) {
	return 'med:' . $med['key'];
}, \FisHotel\Misc\Sections\Clean_Room\Medications::active( \FisHotel\Misc\Sections\Clean_Room\Medications::current() ) ), array_keys( $options ) ) ) );
check_same( 'each with the units its amount may be in', 'mg g', $options['med:metro'] );
$read = ls_all( $dom, '//form[' . ls_class( 'fh-cr-reading' ) . ']/following-sibling::details[' . ls_class( 'fh-cr-late-fold' ) . ']' );
check( 'with the reading box', count( $read ) >= 2 && 0 === strpos( shelf_words( $read[0] ), 'Tested on another day?' ) );

// Without the new parts, the same page.
$cut = static function ( $html ) {
	$html = preg_replace( '#<details class="fh-cr-late-fold.*?</details>#s', '', $html );
	return preg_replace( '# <a class="fh-cr-log-edit".*?</a>#s', '', $html );
};
/** The stand-in store without what the new parts are drawn from. */
class LS_Before extends Shelf_Store {
	public $hide = false;
	public function room_seen() {
		$seen = parent::room_seen();
		if ( $this->hide && is_array( $seen ) && Log_Edit::class === ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 )[1]['class'] ?? '' ) ) {
			$seen['today'] = ''; // dress() then adds nothing.
		}
		return $seen;
	}
}
$done = static function ( $class ) use ( $t, $fk ) {
	$was = le_week();
	$s   = new $class();
	foreach ( array( 'buildings', 'tanks', 'stays', 'events', 'logs', 'setups' ) as $part ) {
		$s->$part = $was->$part;
	}
	$s->clock = "$t 18:00:00";
	return $s;
};
$new       = $done( 'LS_Before' );
$old       = $done( 'LS_Before' );
$old->hide = true;
$new->logs[900] = $old->logs[900] = array( 'id' => 900, 'tank_id' => 0, 'building_id' => 5, 'setup_id' => null, 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'logged_at' => "$t 14:00:00", 'actor_id' => 8, 'source' => 'manual', 'created_at' => "$t 14:00:00" );
$new->logs[901] = $old->logs[901] = array( 'id' => 901, 'kind' => 'dose', 'value' => 2.0, 'note' => \FisHotel\Misc\Sections\Clean_Room\Protocol::dose_text( $fk, 2, 'g' ) ) + $new->logs[900];
$with    = shelf_page( $new, $t );
$without = shelf_page( $old, $t );
check( 'the parts were there to take out', substr_count( $with, 'fh-cr-late-fold' ) > 4 && 0 === substr_count( $without, 'fh-cr-late-fold' ) && 2 === substr_count( $with, 'fh-cr-log-edit' ) - substr_count( $without, 'fh-cr-log-edit' ) - 1, substr_count( $with, 'fh-cr-log-edit' ) . '' );
check_same( 'the page without them is the page as it was, byte for byte', md5( $without ), md5( $cut( $with ) ) );
check_same( 'and not one read more', array( $old->reads, $old->calls ), array( $new->reads, $new->calls ) );
check( 'nothing stored by drawing it', array_keys( $new->logs ) === array_keys( $old->logs ) );

echo "2. Edit on a done line\n";
$s = le_week();
$s->clock = "$t 18:00:00";
$id  = le_dose( $s, 5, $fk, 2, 'g', $t );
$dom = shelf_dom( shelf_page( $s, $t ) );
$go  = ls_all( $dom, $line . '//a[' . ls_class( 'fh-cr-log-edit' ) . ']' );
check_same( 'a small link to its very row, and back to To do', array( 1, 'Edit', Admin::page_url( 'events', array( 'edit' => (string) $id, 'from' => 'todo' ) ) . '#fh-cr-log' ), array( count( $go ), shelf_words( $go[0] ), $go[0]->getAttribute( 'href' ) ) );
check_same( 'a done feeding has none', 0, count( ls_all( $dom, '//li[' . ls_class( 'fh-cr-todo-line' ) . ' and .//span[starts-with(normalize-space(text()),"Feed")]]//a[' . ls_class( 'fh-cr-log-edit' ) . ']' ) ) );
$s2 = le_week( 'With two' );
$s2->clock = "$t 18:00:00";
le_dose( $s2, 5, 'testaway', 2, 'g', $t );
le_dose( $s2, 5, 'dropaway', 0.2, 'ml', $t );
check_same( 'a line of several medications leads to that water\'s log', 0, le_item( $s2, $t, 'b5', 'Testaway + Dropaway' )['entry'] );
$foot = ls_all( $dom, '//ul[' . ls_class( 'fh-cr-late__today' ) . ']' );
check( 'the folded line lists what is logged today', 1 === count( $foot ) && false !== strpos( shelf_words( $foot[0] ), "$fname 2 g · Edit" ), $foot ? shelf_words( $foot[0] ) : '' );

// Logged late today, for the wrong day: it can be put right where it was typed.
$s3 = le_week();
$s3->clock = "$t 18:00:00";
le_late_line( $s3, $t, 'b5', $two, '2026-12-28' );
$wrong = le_last( $s3 )['id'];
$s3->clock = "$t 18:30:00";
le_dose( $s3, 5, 'testaway', 2, 'g', $t );
$s3->logs[ le_last( $s3 )['id'] ]['logged_at'] = "$t 18:20:00";
log_on( $s3, 5, '2026-12-27', 'copper', 'import:2026-1#77', 2.4 );
$s3->logs[ le_last( $s3 )['id'] ]['created_at'] = "$t 18:25:00";
$seen = array();
foreach ( array( false, true ) as $phone ) {
	$logged = le_block( $s3, $t, 'b5', $phone )['logged'];
	$seen[] = array( array_column( $logged, 'text' ), $logged[1]['id'], $logged[1]['at'], $logged[1]['day'] );
}
$want = array( array( 'Testaway 2 g', "$fname 1.9 g" ), $wrong, '12-28-26', '2026-12-28' );
check_same( 'typed today for an earlier day: listed too, by its day, the last typed first — a row of the workbook is not', array( $want, $want ), $seen );
check_same( 'the other building has none of it', false, isset( le_block( $s3, $t, 'b6' )['logged'] ) );
$item = le_block( $s3, $t, 'b5', true )['logged'][1];
$r    = le_phone( $s3, $t, array( 'act' => 'log_edit', 'id' => (string) $item['id'], 'sig' => $item['sig'], 'day' => '2026-12-29', 'amount' => $item['amount'], 'unit' => $item['unit'] ) );
check_same( 'corrected on the phone', "Changed: $fname 1.9 g, 12-28-26 → 12-29-26. The bath is back on 12-31-26.", $r['message'] ?? $r['error'] );
$s3->clock = '2026-12-31 18:00:00';
check( 'the next day it is the desk\'s', ! isset( le_block( $s3, '2026-12-31', 'b5' )['logged'] ) );

echo "2b. Where the answer stands\n";
/** To do drawn after a press, with the answer kept for it. */
$after = static function ( $s, array $raw ) use ( $t ) {
	\FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::take_flash(); // What an earlier press left.
	$r   = le_post( $s, $t, $raw );
	$dom = shelf_dom( shelf_page( $s, $t ) );
	$out = array();
	foreach ( ls_all( $dom, '//section[' . ls_class( 'fh-cr-todo-block' ) . ']' ) as $block ) {
		$kept = $dom->query( './/*[' . ls_class( 'fh-cr-flash' ) . ']', $block );
		$out[ shelf_words( $dom->query( './/h2', $block )->item( 0 ) ) ] = $kept->length ? array( $kept->length, shelf_words( $kept->item( 0 ) ), (string) $kept->item( 0 )->getAttribute( 'class' ) ) : null;
	}
	return array( $r, array_filter( $out ) );
};
$s4   = le_week();
$s4->clock = "$t 18:00:00";
$item = le_item( $s4, $t, 'b6', $two );
$line6 = array( 'act' => 'log_late', 'what' => 'line', 'key' => $item['key'], 'scope' => 'system', 'building' => '6', 'tank' => '0', 'water' => 'b6', 'day' => '2026-12-29', 'amounts' => array( $fk => $item['another']['boxes'][0]['amount'] ), 'units' => array( $fk => 'g' ) );
list( $r, $at ) = $after( $s4, $line6 );
check_same( 'the line it was pressed on is gone: the block of the second building says it, once', array( 'Spa · Building 600' ), array_keys( $at ) );
check( '…the very sentence', 1 === $at['Spa · Building 600'][0] && $r['message'] === $at['Spa · Building 600'][1] && false !== strpos( $at['Spa · Building 600'][2], 'fh-cr-late__kept' ), json_encode( $at ) );
list( $r, $at ) = $after( $s4, array( 'day' => '2026-12-28', 'what' => 'med:metro', 'key' => '', 'foot' => '1', 'amount' => '2.5', 'unit' => 'g', 'amounts' => array(), 'units' => array() ) + $line6 );
check( 'pressed at the foot: there', $r['ok'] && $r['message'] === ( $at['Spa · Building 600'][1] ?? '' ) && 1 === count( $at ), json_encode( array( $r, $at ) ) );
list( $r, $at ) = $after( $s4, array( 'day' => '2026-12-27', 'what' => 'reading', 'key' => '', 'foot' => '1', 'value' => '2.4', 'amounts' => array(), 'units' => array() ) + $line6 );
check( '…a reading too', $r['ok'] && false !== strpos( $at['Spa · Building 600'][2] ?? '', 'fh-cr-late__kept' ), json_encode( $at ) );
list( $r, $at ) = $after( $s4, array( 'day' => '2026-12-26', 'what' => 'reading', 'key' => '', 'value' => '2.4', 'amounts' => array(), 'units' => array() ) + $line6 );
check( 'from the reading box: with the box', $r['ok'] && 1 === ( $at['Spa · Building 600'][0] ?? 0 ) && false !== strpos( $at['Spa · Building 600'][2], 'fh-cr-said-kept' ), json_encode( $at ) );
$gone = le_dose( $s4, 6, 'metro', 5, 'g', $t );
le_change( $s4, $t, 'log_remove', $gone );
$back = ls_all( shelf_dom( shelf_page( $s4, $t ) ), '//button[' . ls_class( 'fh-cr-log-back' ) . ']' );
list( $r, $at ) = $after( $s4, array( 'act' => 'log_back', 'id' => $back[0]->getAttribute( 'data-id' ), 'sig' => $back[0]->getAttribute( 'data-sig' ), 'water' => $back[0]->getAttribute( 'data-water' ), 'from' => 'todo' ) );
check( 'Put back on To do: in its block', $r['ok'] && $r['message'] === ( $at['Spa · Building 600'][1] ?? '' ), json_encode( array( $r, $at ) ) );
$s4->clock = "$t 18:00:00";
$temp = shelf_temp( $s4, 'Drops', 10, '2026-12-28' );
$s4->setups[ $temp ]['created_at'] = '2026-12-28 18:00:00';
list( $r, $at ) = $after( $s4, array( 'act' => 'log_late', 'what' => 'med:testaway', 'foot' => '1', 'scope' => 'tank', 'building' => '0', 'tank' => '901', 'water' => 's' . $temp, 'day' => '2026-12-29', 'amount' => '0.1', 'unit' => 'g' ) );
check( 'a temporary tank: in its own block', $r['ok'] && 1 === count( $at ) && $r['message'] === reset( $at )[1] && false !== strpos( key( $at ), 'TEMP 1' ), json_encode( array( $r, $at ) ) );

echo "3. History\n";
$dom  = shelf_dom( ls_history( $s, $t ) );
$rows = ls_all( $dom, '//table[' . ls_class( 'fh-cr-log' ) . ']/tbody/tr' );
check_same( 'as before: the latest 100, everything', array( 'Tank log (latest 100)', count( $s->logs ) ), array( shelf_words( ls_all( $dom, '//div[@id="fh-cr-log"]/h2' )[0] ), count( $rows ) ) );
check( 'each with Edit and Remove', false !== strpos( shelf_words( $rows[0] ), 'Edit · Remove' ) );
check_same( 'no form is open', 0, count( ls_all( $dom, '//form[' . ls_class( 'fh-cr-log-form' ) . ']' ) ) );
le_change( $s, $t, 'log_edit', $id, array( 'day' => '2026-12-29' ) );
$metro = le_dose( $s, 5, 'metro', 5, 'g', $t );
le_change( $s, $t, 'log_remove', $metro );
$dom  = shelf_dom( ls_history( $s, $t ) );
$text = shelf_words( ls_all( $dom, '//table[' . ls_class( 'fh-cr-log' ) . ']' )[0] );
check( 'a changed row says what it was, who and when', false !== strpos( $text, "$fname 2 g · Building 500, whole system (entered 12-30-26) changed " ) && false !== strpos( $text, 'by Test Keeper: was 2 g on 12-30-26' ), $text );
$gone = ls_all( $dom, '//tr[.//s]' );
check( 'a removed one is struck through, with Put back only', 1 === count( $gone ) && false !== strpos( shelf_words( $gone[0] ), 'Metronidazole 5 g' ) && false !== strpos( shelf_words( $gone[0] ), 'Put back' ) && false === strpos( shelf_words( $gone[0] ), 'Edit' ), $gone ? shelf_words( $gone[0] ) : '' );
check( 'no second row, no hidden mark', false === strpos( $text, 'logedit' ) && false === strpos( $text, 'Changed:' ) );
$dom = shelf_dom( ls_history( $s, $t, array( 'water' => 'b6', 'show' => 'treat' ) ) );
check_same( 'one building\'s doses and readings', 'Tank log — Building 600, doses, readings, tests and water changes', shelf_words( ls_all( $dom, '//div[@id="fh-cr-log"]/h2' )[0] ) );
$waters = array_map( static function ( $row ) use ( $dom ) {
	return shelf_words( $dom->query( './td', $row )->item( 1 ) );
}, ls_all( $dom, '//table[' . ls_class( 'fh-cr-log' ) . ']/tbody/tr' ) );
$dom  = shelf_dom( ls_history( $s, $t, array( 'water' => 'b5', 'show' => 'treat' ) ) );
$gone = ls_all( $dom, '//tr[.//s]' );
check( 'a removed dose stands there too, with its Put back: the page has just said it does', 1 === count( $gone ) && false !== strpos( shelf_words( $gone[0] ), 'Metronidazole 5 g' ) && false !== strpos( shelf_words( $gone[0] ), 'Put back' ) );
check_same( 'only its rows', array( 'Building 600' ), array_values( array_unique( $waters ) ) );

// Older pages, and an entry far back.
$many = le_week();
for ( $n = 0; $n < 230; $n++ ) {
	log_on( $many, 5, Replay::add_days( '2026-05-01', $n % 100 ), 'copper', '', 2 + $n / 1000 );
}
$old  = 27;
$all  = count( $many->logs );
$dom  = shelf_dom( ls_history( $many, $t, array( 'water' => 'b5' ) ) );
$next = ls_all( $dom, '//p[' . ls_class( 'fh-cr-log-pages' ) . ']/a' );
check_same( 'Older leads to the next page of that water', array( 1, 'Older →', true ), array( count( $next ), shelf_words( $next[0] ), false !== strpos( $next[0]->getAttribute( 'href' ), 'water=b5&lp=2' ) ) );
$seen = 0;
foreach ( array( 1, 2, 3, 4 ) as $page ) {
	$seen += count( ls_all( shelf_dom( ls_history( $many, $t, array( 'lp' => (string) $page ) ) ), '//table[' . ls_class( 'fh-cr-log' ) . ']/tbody/tr' ) );
}
check_same( 'every row is on one page, none twice', $all, $seen );
$dom = shelf_dom( ls_history( $many, $t, array( 'water' => 'b5', 'lp' => '2' ) ) );
check_same( 'the page says which it is', array( 'Tank log — Building 500, page 2', '← Newer Older →' ), array( shelf_words( ls_all( $dom, '//div[@id="fh-cr-log"]/h2' )[0] ), shelf_words( ls_all( $dom, '//p[' . ls_class( 'fh-cr-log-pages' ) . ']' )[0] ) ) );

echo "4. One entry open\n";
$dom  = shelf_dom( ls_history( $s, $t, array( 'edit' => (string) $id, 'from' => 'todo' ) ) );
$form = ls_all( $dom, '//form[' . ls_class( 'fh-cr-log-form' ) . ']' )[0];
$day  = $dom->query( './/input[@name="day"]', $form )->item( 0 );
check_same( 'its day in a native day box, its amount and unit', array( 'date', '2026-12-29', '2026-11-29', $t, '2', array( 'mg', 'g' ) ), array( $day->getAttribute( 'type' ), $day->getAttribute( 'value' ), $day->getAttribute( 'min' ), $day->getAttribute( 'max' ), $dom->query( './/input[@name="amount"]', $form )->item( 0 )->getAttribute( 'value' ), array_map( 'shelf_words', iterator_to_array( $dom->query( './/select[@name="unit"]/option', $form ) ) ) ) );
check( 'Save, Cancel back to To do, and the hint about another medication', false !== strpos( shelf_words( $form ), 'Save Cancel Wrong medication or wrong building? Remove it and log the right one.' ), shelf_words( $form ) );
check_same( 'what the form posts it by', array( 'log_edit', (string) $id, Log_Edit::sig( $s->logs[ $id ] ), 'todo' ), array( $form->getAttribute( 'data-act' ), $form->getAttribute( 'data-id' ), $form->getAttribute( 'data-sig' ), $form->getAttribute( 'data-from' ) ) );
$dom  = shelf_dom( ls_history( $s, $t, array( 'remove' => (string) $id, 'water' => 'b5' ) ) );
$form = ls_all( $dom, '//form[' . ls_class( 'fh-cr-log-form' ) . ']' )[0];
check( 'Remove asks first', false !== strpos( shelf_words( $form ), "Did this never happen? $fname 2 g of 12-29-26, Building 500. It leaves the runs, the bath day and the shelf. It stays here in History and can be put back. Yes, remove it No, keep it" ), shelf_words( $form ) );
$tick = $s->log_building( 5, array( 'kind' => 'dose', 'note' => 'metronidazole', 'logged_at' => "$t 18:00:00" ) );
$dom  = shelf_dom( ls_history( $s, $t, array( 'edit' => (string) $tick ) ) );
$form = ls_all( $dom, '//form[' . ls_class( 'fh-cr-log-form' ) . ']' )[0];
check( 'a ticked Done: only its day, and how to add an amount', 0 === $dom->query( './/input[@name="amount"]', $form )->length && false !== strpos( shelf_words( $form ), 'Ticked Done, with no amount. To add one, log the dose for that day on To do: the two count as one dose.' ) );
$note = $s->log_tank( tank_id( $s, 521 ), array( 'kind' => 'note', 'note' => 'a < b & "c"', 'logged_at' => "$t 18:00:00" ) );
$dom  = shelf_dom( ls_history( $s, $t, array( 'edit' => (string) $note ) ) );
check_same( 'a note: its text', 'a < b & "c"', ls_all( $dom, '//textarea[@name="note"]' )[0]->textContent );
$dom = shelf_dom( ls_history( $s, $t, array( 'edit' => '999999' ) ) );
check( 'none there', false !== strpos( shelf_words( ls_all( $dom, '//section[' . ls_class( 'fh-cr-log-open' ) . ']' )[0] ), 'That entry is not in the log.' ) );
$item = item_of( m( $s, '2026-12-31' ), 'run', 'b6' );
answer( $s, '2026-12-31', $item, 'skip', array( 'reason' => 'no time' ) );
$dom = shelf_dom( ls_history( $s, '2026-12-31', array( 'edit' => (string) le_last( $s )['id'] ) ) );
check( 'an answer: why not, and where', false !== strpos( shelf_words( ls_all( $dom, '//section[' . ls_class( 'fh-cr-log-open' ) . ']' )[0] ), 'This is an answer from the red box. Take it back on To do, under “Answered lately”. Close' ) );
check( '…and in its row, no Edit', false !== strpos( shelf_words( ls_all( $dom, '//table[' . ls_class( 'fh-cr-log' ) . ']/tbody/tr' )[0] ), 'answer · take it back on To do' ) );

echo "5. The history of a temporary tank, the words of the foot\n";
$s->clock = '2026-12-31 18:00:00';
$setup    = shelf_temp( $s, 'Drops', 10, '2026-12-28' );
$s->close_setup( $setup );
ob_start();
Admin_Temp::render_history( array( 'store' => $s, 'today' => '2026-12-31', 'tables_ok' => true, 'can_settings' => true ), $setup );
$page = (string) ob_get_clean();
check( 'a tank taken down has a way to its entries', false !== strpos( $page, 'water=s' . $setup ) && false !== strpos( $page, 'Correct an entry' ) );
$dom = shelf_dom( ls_history( $s, '2026-12-31', array( 'water' => 's' . $setup ) ) );
check_same( 'which the list then names', 'Tank log — TEMP 1 · 901 · Hospital (taken down)', shelf_words( ls_all( $dom, '//div[@id="fh-cr-log"]/h2' )[0] ) );
$html = ls_history( $s, '2026-12-31' );
check( 'the foot says what is true now', false === strpos( $html, 'Nothing is ever edited' ) && false === strpos( $html, 'A dose has no undo' ) && false !== strpos( html_entity_decode( $html, ENT_QUOTES ), 'Nothing is lost: an entry of the tank log can be changed, removed and put back, and what it was, who changed it and when stays beside it.' ) );
foreach ( array( 'class-log-edit.php', 'class-log-edit-view.php', 'views/log-entry.php', 'views/events.php' ) as $file ) {
	$code = (string) file_get_contents( Clean_Room::path() . $file );
	check( "$file: every day a person picks is a native day box", 0 === preg_match( '/type="text"[^>]*(?:day|date)/', $code ) && false === stripos( $code, substr( $fname, 0, 5 ) ) );
}
// The phone's page is drawn on the front, where wp-admin's classes are not loaded: nothing it draws with may name one.
$drawn = array( 'dress', 'typed_today', 'step_lines', 'late_place', 'tank_place', 'another', 'entry_of', 'today_entries', 'entry', 'typed', 'started_by', 'by_id', 'setup_of', 'water_name', 'floor_day', 'setup_floor', 'edit_days', 'first_day', 'first_reading_day', 'earliest', 'units_of', 'kind_of', 'text_of', 'plain', 'unmarked', 'cut', 'reading', 'amount_of', 'med_of', 'day_of', 'sig', 'strip', 'is_removed', 'parse_trace' );
$file  = file( Clean_Room::path() . 'class-log-edit.php' );
$named = array();
foreach ( $drawn as $name ) {
	$method = new ReflectionMethod( Log_Edit::class, $name );
	$body   = implode( '', array_slice( $file, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
	if ( preg_match( '/\bAdmin(?:_\w+)?::/', $body ) ) {
		$named[] = $name;
	}
	preg_match_all( '/self::(\w+)\(/', $body, $calls );
	$named = array_merge( $named, array_diff( $calls[1], $drawn ) );
}
check_same( 'the phone draws with no class of wp-admin', array(), array_values( array_unique( $named ) ) );
fh_finish();
