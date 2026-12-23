<?php
/**
 * The amount on a dose line of the desk's To do (0.46.40): "Amount:
 * [ 5.1 ] g [Log dose]" on every open line of a medication dosed per
 * gallon.
 *
 * "Log dose" writes the row the phone's Dose sheet writes for the same
 * medication, water and day — so everything that reads doses (the missed
 * steps, "dose N of M", the next due day, the Board, History) reads it the
 * same; Done stays one press and ticks as it always did. An amount of MORE
 * than 1.5 times the suggestion, or a third of it or less, is asked about
 * once; exactly 1.5 times is not.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/shelf-dose-line-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/shelf-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;
use FisHotel\Misc\Sections\Clean_Room\Store;

/* ------------------------------------------------------------------ */
echo "1. Which lines have the box\n";

$s     = shelf_room( 4 );
$line  = shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' );
check_same( 'Metronidazole, 205 gallons: one box, 5.1 g', array( array( 'med' => 'metro', 'name' => '', 'amount' => '5.1', 'unit' => 'g', 'seen' => '' ) ), $line['amounts'] );
$html = shelf_page( $s, d( 4 ) );
$xp   = shelf_dom( $html );
$li   = '//li[contains(@class,"fh-cr-todo-line")][.//*[@class="fh-cr-todo-line__step" and .="Metronidazole"]]';
$form = $xp->query( $li . '//form[contains(@class,"fh-cr-amount")]' );
check( 'the page: one small line, "Amount:", the box filled, the unit, Log dose', 1 === $form->length && 'Amount: g Log dose' === shelf_words( $form->item( 0 ) ) && '5.1' === $xp->query( './/input', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ), $form->length ? shelf_words( $form->item( 0 ) ) : $html );
check( '…the suggestion still readable on the line, Done where it was', false !== strpos( shelf_words( $xp->query( $li )->item( 0 ) ), 'Done Metronidazole suggested 5.1 g for 205 gal' ) && 1 === $xp->query( $li . '/button[contains(@class,"fh-cr-todo-tick")]' )->length );
$s2   = shelf_room( 1, array( 'copper' => false ) );
$xp   = shelf_dom( shelf_page( $s2, d( 1 ) ) );
check( 'the copper product (dosed to a level) gets no box', 1 === $xp->query( '//li[.//*[.="Copper Power to 2.0"]]' )->length && 0 === $xp->query( '//form[contains(@class,"fh-cr-amount")]' )->length );
$s16  = shelf_room( 16 );
$xp   = shelf_dom( shelf_page( $s16, d( 16 ) ) );
check( 'a water change, a test and the feeding get none', 0 === $xp->query( '//form[contains(@class,"fh-cr-amount")]' )->length && 1 === $xp->query( '//li[.//*[contains(.,"Bath, then move")]]//button' )->length );

echo "2. Log dose = the phone's Dose sheet, for the same medication, water and day\n";

foreach ( array( '5.1', '7' ) as $amount ) {
	$desk  = shelf_room( 4 );
	$phone = clone $desk;
	$page  = shelf_line( $desk, d( 4 ), 'b5', 'Metronidazole' );
	$res   = press_dose( $desk, d( 4 ), 'b5', $page, array( 'metro' => $amount ) );
	$tank  = Admin_Temp::water_tank( $phone->tanks(), 5 );
	$sheet = Front_Desk::perform( 'dose', array( 'store' => $phone, 'settings' => $settings, 'today' => d( 4 ), 'tank' => $tank, 'base' => array( 'actor_id' => 8, 'source' => 'manual' ) ), array( 'medication' => 'metro', 'amount' => $amount, 'unit' => 'g', 'whole' => '1', 'calc' => '1', 'rate' => '25', 'seen' => '' ) );
	check( "$amount g: saved, and it says what", ! empty( $res['ok'] ) && ( $res['message'] ?? 1 ) === ( $sheet['message'] ?? 2 ), json_encode( array( $res, $sheet ) ) );
	check_same( '…the same row', end( $phone->logs ), end( $desk->logs ) );
	check( '…once', count( $phone->logs ) === count( $desk->logs ) && 'Metronidazole ' . $amount . ' g · 25 mg per gallon, 205 gal' === end( $desk->logs )['note'], end( $desk->logs )['note'] );
	foreach ( array( 4, 5, 6, 7, 8 ) as $day ) {
		check( "…day $day: the room, the missed steps, the runs, the Board, every tank and the phone's screens the same", shelf_everything( $desk, d( $day ) ) === shelf_everything( $phone, d( $day ) ) );
	}
}
$xp = shelf_dom( shelf_page( $desk, d( 4 ) ) );
check( 'the line is done and reads "dosed 7 g at 09:00", no box, no button', 1 === $xp->query( $li . '[contains(@class,"is-done")]' )->length && false !== strpos( shelf_words( $xp->query( $li )->item( 0 ) ), 'Metronidazole dosed 7 g at 09:00' ) && 0 === $xp->query( $li . '//form' )->length && 0 === $xp->query( $li . '//button' )->length, shelf_words( $xp->query( $li )->item( 0 ) ) );
check( '…and what it answered stands on the line after the reload, once', 1 === $xp->query( $li . '//*[contains(@class,"fh-cr-amount__kept") and @role="status"]' )->length && 0 === shelf_dom( shelf_page( $desk, d( 4 ) ) )->query( '//*[contains(@class,"fh-cr-amount__kept")]' )->length );
// The done line is drawn faded: its answer must not fade with it.
$say = static function ( Shelf_Store $s ) use ( $li ) {
	$node = shelf_dom( shelf_page( $s, d( 4 ) ) )->query( $li )->item( 0 );
	return $node ? $node->getAttribute( 'class' ) : '';
};
press_dose( $desk, d( 4 ), 'b5', $page, array( 'metro' => '7' ) ); // A page left open: its yellow answer.
check( 'the line that carries an answer says so (has-said), on that one load', 'fh-cr-todo-line is-done has-said' === $say( $desk ) && 'fh-cr-todo-line is-done' === $say( $desk ), $say( $desk ) );
$css = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( dirname( __DIR__ ) . '/css/temp-tanks-admin.css' ) );
check( '…and then only its other parts are faded', false !== strpos( $css, '.fh-cr-todo-line.is-done.has-said { opacity: 1; }' ) && false !== strpos( $css, '.fh-cr-todo-line.is-done.has-said .fh-cr-todo-check, .fh-cr-todo-line.is-done.has-said .fh-cr-todo-line__body > :not(.fh-cr-amount__kept) { opacity: 0.55; }' ) );
$xp = shelf_dom( shelf_page( $phone, d( 4 ) ) );
check( 'a dose logged on the phone reads the same on the desk', false !== strpos( shelf_words( $xp->query( $li )->item( 0 ) ), 'Metronidazole dosed 7 g at 09:00' ) );

// A rate the list has a name for ("Loading", 40 mg per gallon): the sheet picks that name, so its row says it.
$cq     = Medications::seed()['chloroquine'];
$named  = static function () use ( $cq ) {
	$s = shelf_room( 3 );
	shelf_temp( $s, 'Named', 20, d( 3 ) );
	return $s;
};
$desk2  = $named();
$phone2 = $named();
$page   = shelf_line( $desk2, d( 3 ), 's1', $cq['label'] . ' 40 mg/gal' );
press_dose( $desk2, d( 3 ), 's1', $page, array( $cq['key'] => '0.8' ) );
Front_Desk::perform( 'dose', array( 'store' => $phone2, 'settings' => $settings, 'today' => d( 3 ), 'tank' => $phone2->tank_by_number( 901 ), 'base' => array( 'actor_id' => 8, 'source' => 'manual' ) ), array( 'medication' => $cq['key'], 'amount' => '0.8', 'unit' => 'g', 'whole' => '0', 'calc' => '1', 'rate' => '40', 'dose_label' => 'Loading', 'seen' => '' ) );
check_same( 'a rate with a name on the list: the same row, the name in it', end( $phone2->logs ), end( $desk2->logs ) );
check( '…' . end( $desk2->logs )['note'], false !== strpos( end( $desk2->logs )['note'], 'Loading: 40 mg per gallon, 20 gal' ) );

echo "3. Done\n";

$s    = shelf_room( 4 );
$old  = clone $s;
$post = array( 'act' => 'todo_tick', 'scope' => 'system', 'building' => '5', 'tick_tank' => '0', 'key' => 'metronidazole', 'kind' => 'dose', 'label' => 'Metronidazole' );
$a    = shelf_post( $s, d( 4 ), $post + array( 'shown' => array( 'metro' => '5.1 g' ) ) );
$b    = shelf_post( $old, d( 4 ), $post );
check( 'the box not changed: the tick it always was — the row, the answer', $a === $b && end( $s->logs ) === end( $old->logs ) && null === end( $s->logs )['value'] && 'metronidazole' === end( $s->logs )['note'] );
check( '…the line done, with no "dosed"', false === strpos( shelf_words( shelf_dom( shelf_page( $s, d( 4 ) ) )->query( $li )->item( 0 ) ), 'dosed' ) );
// Changed: the script posts todo_amount (shelf-desk.test.js) — the dose is logged, not ticked.

echo "4. The question\n";

$ask = static function ( $amount, $water = 'b6', $med = 'metro' ) {
	$s    = shelf_room( 4, array( 'tank' => 'b6' === $water ? 611 : 521 ) );
	$page = shelf_line( $s, d( 4 ), $water, 'Metronidazole' );
	$n    = count( $s->logs );
	$res  = press_dose( $s, d( 4 ), $water, $page, array( $med => $amount ) );
	return array( $res, count( $s->logs ) - $n, $s, $page );
};
check_same( 'the limit is one named constant', 1.5, Admin_Temp::SLIP_OVER );
// Building 600: 100 gallons, exactly 2.5 g.
foreach ( array( '2.5', '3', '3.75', '1', '0.84' ) as $amount ) {
	list( $res, $n ) = $ask( $amount );
	check( "$amount g for 2.5 g suggested" . ( '3.75' === $amount ? ' (exactly 1.5 times)' : '' ) . ': straight through', ! empty( $res['ok'] ) && 1 === $n && ! isset( $res['ask'] ), json_encode( $res ) );
}
foreach (
	array(
		'3.76' => 'That is a little more than 1.5 times the suggested 2.5 g. Press Log dose again if it is right.',
		'4.5'  => 'That is 1.8 times the suggested 2.5 g. Press Log dose again if it is right.',
		'25'   => 'That is 10 times the suggested 2.5 g. Press Log dose again if it is right.',
		'0.83' => 'That is a third of the suggested 2.5 g, or less. Press Log dose again if it is right.',
		'0.25' => 'That is a third of the suggested 2.5 g, or less. Press Log dose again if it is right.',
	) as $amount => $words
) {
	list( $res, $n, $s, $page ) = $ask( (string) $amount );
	check( "$amount g: asked once, nothing written, no reload", empty( $res['ok'] ) && 0 === $n && $words === $res['message'] && '' !== $res['ask'] && empty( $res['reload'] ), json_encode( $res ) );
	$other = press_dose( $s, d( 4 ), 'b6', $page, array( 'metro' => '50' ), array( 'sure' => $res['ask'] ) );
	$again = press_dose( $s, d( 4 ), 'b6', $page, array( 'metro' => (string) $amount ), array( 'sure' => $res['ask'] ) );
	check( '…another amount than the one asked about is asked about too; the same pressed again is logged', isset( $other['ask'] ) && ! empty( $again['ok'] ) && (float) $amount === end( $s->logs )['value'], json_encode( array( $other, $again ) ) );
}
// Exactly a third is on the asking side (exactly 1.5 times is not): 120 gallons, 3 g.
$third = static function ( $amount ) {
	$s = shelf_room( 4 );
	$s->buildings[5]['system_gallons'] = 120;
	$page = shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' );
	$n    = count( $s->logs );
	$res  = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => $amount ) );
	return array( $page['amounts'][0]['amount'], $res['message'] ?? '', isset( $res['ask'] ), count( $s->logs ) - $n );
};
check_same( '1 g for 3 g suggested, exactly a third: asked about, nothing written', array( '3', 'That is a third of the suggested 3 g, or less. Press Log dose again if it is right.', true, 0 ), $third( '1' ) );
list( $was, , $asked, $n ) = $third( '1.01' );
check( '…1.01 g: straight through', '3' === $was && ! $asked && 1 === $n );
// Building 500: 205 gallons, 5.125 g, shown as 5.1: compared with 5.125.
check( '205 gallons: 7.68 g (1.499 of 5.125) goes through, though it is more than 1.5 of the rounded 5.1', ! empty( $ask( '7.68', 'b5' )[0]['ok'] ) );
check( '…7.69 g asks', isset( $ask( '7.69', 'b5' )[0]['ask'] ) );
check( 'the sentence itself: nothing without a suggestion, nothing between', '' === Admin_Temp::far_off( 5, 0, '' ) && '' === Admin_Temp::far_off( 1.5, 1, '1 g' ) && '' !== Admin_Temp::far_off( 1.51, 1, '1 g' ) && '' === Admin_Temp::far_off( 0.34, 1, '1 g' ) && '' !== Admin_Temp::far_off( 0.33, 1, '1 g' ) );
// 0.005 ml is shown as 0.01: twice as much, and never asked about by itself.
$s    = shelf_room( 3 );
shelf_temp( $s, 'Drops', 5, d( 3 ) );
$page = shelf_line( $s, d( 3 ), 's1', 'Dropaway' );
$res  = press_dose( $s, d( 3 ), 's1', $page, array( 'dropaway' => $page['amounts'][0]['amount'] ) );
check( 'a small dose rounded up for the box (0.005 → 0.01 ml): the box as filled never asks', '0.01' === $page['amounts'][0]['amount'] && ! empty( $res['ok'] ), json_encode( array( $page['amounts'], $res ) ) );
check( '…a temporary tank: the dose is on the tank, for its own setup', (int) end( $s->logs )['tank_id'] === tank_id( $s, 901 ) && 1 === end( $s->logs )['setup_id'] );
// The phone's Dose sheet asks nothing of the kind.
$s   = shelf_room( 4 );
$res = Front_Desk::perform( 'dose', array( 'store' => $s, 'settings' => $settings, 'today' => d( 4 ), 'tank' => $s->tank_by_number( 521 ), 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'medication' => 'metro', 'amount' => '50', 'unit' => 'g', 'whole' => '1', 'calc' => '1', 'rate' => '25', 'seen' => '' ) );
check( 'the phone\'s Dose sheet is as it was: 50 g is saved without a question', empty( $res['error'] ) );

echo "5. A line of several medications\n";

$combo = 'Metronidazole + Testaway + Kanamycin';
$temp  = static function () {
	$s = shelf_room( 3 );
	shelf_temp( $s, 'Three', 10, d( 3 ) );
	return $s;
};
$s    = $temp();
$page = shelf_line( $s, d( 3 ), 's1', $combo );
check_same( 'one box per medication whose amount can be told', array( array( 'metro', 'Metronidazole', '0.25', 'g' ), array( 'testaway', 'Testaway', '0.1', 'g' ) ), array_map( static function ( $b ) { return array( $b['med'], $b['name'], $b['amount'], $b['unit'] ); }, $page['amounts'] ) );
$n   = count( $s->logs );
$res = press_dose( $s, d( 3 ), 's1', $page, array( 'metro' => '0.3', 'testaway' => '0.1' ) );
$new = array_slice( $s->logs, $n );
check( 'one press: both logged with their amounts, and the third ticked with the line', ! empty( $res['ok'] ) && array( array( 0.3, 'Metronidazole' ), array( 0.1, 'Testaway' ), array( null, 'metronidaz' ) ) === array_map( static function ( $r ) { return array( $r['value'], null === $r['value'] ? substr( $r['note'], 0, 10 ) : explode( ' ', $r['note'] )[0] ); }, $new ), json_encode( array( $res, $new ) ) );
$line = shelf_line( $s, d( 3 ), 's1', $combo );
check( '…the line is done and says both', ! empty( $line['done'] ) && 'Metronidazole: dosed 0.3 g at 09:00; Testaway: dosed 0.1 g at 09:00' === $line['level']['words'], json_encode( $line ) );
$s   = $temp();
$n   = count( $s->logs );
$res = press_dose( $s, d( 3 ), 's1', $page, array( 'metro' => '0.3', 'testaway' => '0' ) );
check( 'one amount wrong: none is written, and it says whose', 0 === count( $s->logs ) - $n && 'Testaway: How much? An amount above 0 and at most 9999.' === $res['message'], json_encode( $res ) );
$res = press_dose( $s, d( 3 ), 's1', $page, array( 'metro' => '0.5', 'testaway' => '1' ) );
check( 'both far off: one question naming both', 0 === count( $s->logs ) - $n && 'Metronidazole: That is 2 times the suggested 0.25 g. Testaway: That is 10 times the suggested 0.1 g. Press Log dose again if it is right.' === $res['message'], $res['message'] );
$s->fail_after = $s->next_id() + 1; // The second row cannot be written.
$res = press_dose( $s, d( 3 ), 's1', $page, array( 'metro' => '0.3', 'testaway' => '0.1' ) );
check( 'the second row fails in the database: the first is taken out again', empty( $res['ok'] ) && 0 === count( $s->logs ) - $n, json_encode( $res ) );
$s->fail_after = 0;
$s->log_dose( 0, tank_id( $s, 901 ), 'metro', 0.25, 'g', '', 8 );
$line = shelf_line( $s, d( 3 ), 's1', $combo );
check( 'one of them logged on the phone already: its box is gone and the line says what went in', array( 'testaway' ) === array_column( $line['amounts'], 'med' ) && 'Metronidazole: dosed 0.25 g at 09:00' === $line['given'], json_encode( $line['amounts'] ) );
$res = press_dose( $s, d( 3 ), 's1', $page, array( 'metro' => '0.3', 'testaway' => '0.1' ) );
check( '…a page from before that: refused whole, reloaded', empty( $res['ok'] ) && ! empty( $res['reload'] ) && false !== strpos( $res['message'], 'Metronidazole 0.25 g was logged in this water at 09:00' ), json_encode( $res ) );

echo "6. A page left open, a double press\n";

$s    = shelf_room( 4 );
$page = shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' );
$one  = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '7' ) );
$n    = count( $s->logs );
$two  = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '7' ) );
check( 'pressed twice: one dose; the second says it was logged, and reloads', ! empty( $one['ok'] ) && empty( $two['ok'] ) && ! empty( $two['reload'] ) && count( $s->logs ) === $n && 'Metronidazole 7 g was logged in this water at 09:00, after this page was opened. Nothing was logged now.' === $two['message'], json_encode( $two ) );
$s = shelf_room( 4 );
$n = count( $s->logs );
$s->lock( Admin_Temp::DOSE_LOCK );
$two = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '7' ) );
check( 'in the same instant (the other press still saving): refused, reloaded, nothing written', empty( $two['ok'] ) && ! empty( $two['reload'] ) && count( $s->logs ) === $n, json_encode( $two ) );
$s->unlock( Admin_Temp::DOSE_LOCK );
Front_Desk::perform( 'dose', array( 'store' => $s, 'settings' => $settings, 'today' => d( 4 ), 'tank' => $s->tank_by_number( 512 ), 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'medication' => 'metro', 'amount' => '5.1', 'unit' => 'g', 'whole' => '1', 'calc' => '1', 'rate' => '25', 'seen' => '' ) );
$n   = count( $s->logs );
$res = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '7' ) );
check( 'dosed on the phone meanwhile: refused, reloaded', empty( $res['ok'] ) && ! empty( $res['reload'] ) && count( $s->logs ) === $n );
$s = shelf_room( 4 );
$s->log_building( 5, array( 'kind' => 'dose', 'note' => 'metronidazole' ) );
$n   = count( $s->logs );
$res = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '7' ) );
check( 'ticked done on the phone meanwhile: refused, reloaded', empty( $res['ok'] ) && ! empty( $res['reload'] ) && count( $s->logs ) === $n && false !== strpos( $res['message'], 'Metronidazole was ticked done at 09:00' ), json_encode( $res ) );
$s = shelf_room( 4 );
$s->buildings[5]['system_gallons'] = 180;
$n   = count( $s->logs );
$res = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => '5.1' ) );
check( 'the gallons changed since the page was drawn: refused with both amounts, reloaded', empty( $res['ok'] ) && ! empty( $res['reload'] ) && count( $s->logs ) === $n && 'The suggested amount of Metronidazole is 4.5 g now, not the 5.1 g this page showed. You had 5.1 g in the box; nothing was logged. Check it and press again.' === $res['message'], json_encode( $res ) );

echo "7. What is refused\n";

foreach ( array( '', '0', '-3', 'abc', '10000', '1,5' ) as $amount ) {
	$s   = shelf_room( 4 );
	$n   = count( $s->logs );
	$res = press_dose( $s, d( 4 ), 'b5', $page, array( 'metro' => $amount ) );
	check( "an amount of \"$amount\": a plain sentence, nothing written", 'How much? An amount above 0 and at most 9999.' === $res['message'] && count( $s->logs ) === $n, json_encode( $res ) );
}
$s   = shelf_room( 5 );
$res = press_dose( $s, d( 5 ), 'b5', $page, array( 'metro' => '5.1' ) );
check( 'not due today (day 5): refused, reloaded', empty( $res['ok'] ) && ! empty( $res['reload'] ) && 'That dose is not due in this water today.' === $res['message'] );
$s   = shelf_room( 4 );
$raw = shelf_dose_post( 'b5', $page, array( 'metro' => '5.1' ) );
$n   = count( $s->logs );
$bad = Admin_Temp::request( $s, array_merge( $raw, array( 'nonce' => 'no' ) ), d( 4 ), $settings );
$GLOBALS['fh_current_user'] = 9;
$who = Admin_Temp::request( $s, array_merge( $raw, array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ) ), d( 4 ), $settings );
$GLOBALS['fh_current_user'] = 8;
check( 'without the nonce, or without the capability: 403, nothing written', 403 === $bad['status'] && 403 === $who['status'] && count( $s->logs ) === $n );
$res = shelf_post( $s, d( 4 ), array_merge( $raw, array( 'amounts' => 'x' ) ) );
check( 'a post without amounts: out of date, nothing written', empty( $res['ok'] ) && ! empty( $res['reload'] ) && count( $s->logs ) === $n );
$res = shelf_post( $s, d( 4 ), array_merge( $raw, array( 'amounts' => array( 'metro' => '5.1' ), 'key' => 'copper test' ) ) );
check( 'a line that is no dose: refused', empty( $res['ok'] ) && count( $s->logs ) === $n );

fh_finish();
