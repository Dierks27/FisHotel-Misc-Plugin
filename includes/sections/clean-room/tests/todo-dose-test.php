<?php
/**
 * The desk's To do and a medication dosed TO A LEVEL (0.46.38).
 *
 * Until 0.46.38 a due "Copper Power to 2.0" line at the desk named the
 * medication and no amount: the sum needs today's reading, and the desk had
 * no place to type one. Now
 *   - the line says what the phone's Dose sheet would say for that water,
 *     medication and step (Dose::level_line(), built on Dose::defaults()
 *     and Dose::plan() — never a second sum): "now 1.76 → 2.00: add 34 ml
 *     for 205 gal", "now 2.10: at 2.00 or above, nothing to add", "dosed
 *     since the reading (…): test again before adding more", "test first:
 *     each 0.1 below 2.00 takes 14.2 ml for 205 gal" — or, without gallons,
 *     a rate or for a retired medication, what it said before;
 *   - a block whose water takes a reading has a reading box any day (the
 *     same server code as the phone's copper reading, Front_Desk::log_copper());
 *   - a line with an amount to add has "Log this dose": what the Dose
 *     sheet's Save writes (Front_Desk::save_dose()), the amount worked out
 *     again on the server.
 * Per-gallon and typed lines, and the phone, are what they were.
 *
 * Every number is worked out by hand in the comments; every fish invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/todo-dose-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/dose-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$today     = Replay::date_in_zone( time(), wp_timezone() ); // The acts stamp logs with the real clock.
$settings  = Settings::get();
$protocols = Settings::protocols();
$list      = Medications::from_settings( $settings );
$copper    = Medications::get( 'copper', $list );
$day_start = Store::site_day_bounds( $today )[0]; // 00:00 site time today, in UTC.

// User 8 may run the room; user 9 may not.
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                        = 8;

/** The desk's To do for a store: the list the tab draws, with the desk's dose words. */
function desk( Fake_Store $store ) {
	global $today, $settings, $protocols;
	$room = $store->room( $today, $settings, $protocols );
	return Admin_Temp::desk_doses( $store, Front_Desk::todo_screen( $room['todo'] ), $today, $settings, $protocols );
}

/** A block of the list by its number (building, or a slot's tank). */
function desk_block( array $list, $number ) {
	foreach ( $list['blocks'] as $block ) {
		if ( (int) $block['number'] === (int) $number ) {
			return $block;
		}
	}
	return null;
}

/** label => what the line prints beside its step. */
function details( $block ) {
	$out = array();
	foreach ( (array) ( $block['items'] ?? array() ) as $item ) {
		$out[ $item['label'] ] = Admin_Temp::line_detail( $item );
	}
	return $out;
}

/** One write from the desk's To do, as the page posts it. */
function desk_post( Fake_Store $store, array $raw, $nonce = null ) {
	global $today, $settings;
	return Admin_Temp::request( $store, array_merge( array( 'nonce' => null === $nonce ? wp_create_nonce( Admin::NONCE_AJAX ) : $nonce ), $raw ), $today, $settings );
}

/** A copper reading on a building (the whole system), at a time. */
function reading( Fake_Store $store, $building_id, $value, $at = '' ) {
	return $store->log_building( (int) $building_id, array( 'kind' => 'copper', 'value' => $value, 'logged_at' => '' !== $at ? $at : gmdate( 'Y-m-d H:i:s' ), 'actor_id' => 8, 'source' => 'qr' ) );
}

/**
 * Whether a sentence is exactly $head, a clock time "HH:MM", then $tail —
 * fixed parts compared as text, the time digit by digit (no regular
 * expression over text that is not plain ASCII).
 */
function fixed_with_clock( $text, $head, $tail ) {
	$text = (string) $text;
	if ( strlen( $text ) !== strlen( $head ) + 5 + strlen( $tail ) || 0 !== strpos( $text, $head ) || substr( $text, strlen( $head ) + 5 ) !== $tail ) {
		return false;
	}
	$clock = substr( $text, strlen( $head ), 5 );
	return ctype_digit( substr( $clock, 0, 2 ) ) && ':' === $clock[2] && ctype_digit( substr( $clock, 3, 2 ) );
}

/** The same store twice: a group on day 1 in 521 (Building 500, 205 gal), one on day 2 in 621 (Building 600, 100 gal). */
function two_systems() {
	$store = new Fake_Store();
	fh_checkin( $store, 521, 0, 'Test Tang' );   // Day 1: "Copper Power to 2.0".
	fh_checkin( $store, 621, 1, 'Test Goby' );   // Day 2: "Copper Power to 2.4", the copper test, Metronidazole.
	return $store;
}

/* ------------------------------------------------------------------ */
echo "1. The five cases, by hand, on 205 gal (Building 500) and 100 gal (Building 600)\n";

$s    = two_systems();
$b500 = (int) $s->tank_by_number( 521 )['building_id'];
$b600 = (int) $s->tank_by_number( 621 )['building_id'];

// 0.46.37 printed, for these very lines:
//   Copper Power to 2.0 | Copper Power
//   Copper Power to 2.4 | Copper Power
//   Metronidazole       | suggested 2.5 g for 100 gal   (100 × 25 mg = 2,500 mg = 2.5 g)
$d = desk( $s );
$l500 = details( desk_block( $d, 500 ) );
$l600 = details( desk_block( $d, 600 ) );
// No reading today: 205 × 0.1 × 0.692 = 14.186 → 14.2 ml; 100 × 0.1 × 0.692 = 6.92 → 6.9 ml.
check( 'no reading today (205 gal): "test first: each 0.1 below 2.00 takes 14.2 ml for 205 gal"', 'Copper Power · test first: each 0.1 below 2.00 takes 14.2 ml for 205 gal' === $l500['Copper Power to 2.0'], json_encode( $l500 ) );
check( '…(100 gal): "each 0.1 below 2.40 takes 6.9 ml for 100 gal"', 'Copper Power · test first: each 0.1 below 2.40 takes 6.9 ml for 100 gal' === $l600['Copper Power to 2.4'], json_encode( $l600 ) );
check( 'a per-gallon line is what 0.46.37 printed, to the letter', 'suggested 2.5 g for 100 gal' === $l600['Metronidazole'] && '' === $l600['Copper test'] && '' === $l600['Feed'] && '' === $l500['Feed'], json_encode( $l600 ) );

// A reading today: 205 × (2.00 − 1.76) × 0.692 = 205 × 0.24 × 0.692 = 34.0464 → 34.0 → "34 ml".
reading( $s, $b500, 1.76 );
// The fixture's own example: 100 × (2.40 − 2.16) × 0.692 = 16.608 → 16.6 ml.
reading( $s, $b600, 2.16 );
$d    = desk( $s );
$l500 = details( desk_block( $d, 500 ) );
$l600 = details( desk_block( $d, 600 ) );
check( 'a reading today: "now 1.76 → 2.00: add 34 ml for 205 gal"', 'Copper Power · now 1.76 → 2.00: add 34 ml for 205 gal' === $l500['Copper Power to 2.0'], json_encode( $l500 ) );
check( '…on 100 gal: "now 2.16 → 2.40: add 16.6 ml for 100 gal" (the fixture\'s 16.6)', 'Copper Power · now 2.16 → 2.40: add 16.6 ml for 100 gal' === $l600['Copper Power to 2.4'], json_encode( $l600 ) );

// The To do line and the phone's Dose sheet for the same water give the same amount: compared, not each against a constant.
$w500  = Dose::waters( $s, $s->tank_by_number( 521 ), $today, $settings, $protocols );
$sheet = Dose::sheet_data( Medications::active( $list ), $w500, $settings, $list );
$df    = Dose::defaults( $copper, $w500['system'], $settings, $list );
$splan = Dose::plan( $copper, array( 'gallons' => $sheet['system']['gallons'], 'now' => $sheet['system']['meds']['copper']['now'], 'target' => $sheet['system']['meds']['copper']['target'] ) );
$item  = null;
foreach ( desk_block( $d, 500 )['items'] as $one ) {
	if ( 'Copper Power to 2.0' === $one['label'] ) {
		$item = $one;
	}
}
check( 'the line\'s amount IS the Dose sheet\'s for that water (sheet_data() / defaults() / plan())', is_array( $item['level'] ) && 'add' === $item['level']['state'] && $splan['amount'] === $item['level']['amount'] && $splan['unit'] === $item['level']['unit'] && $df['now'] === $item['level']['now'] && $df['target'] === $item['level']['target'] && 34.0 === $item['level']['amount'], json_encode( array( $item['level'], $splan, $df ) ) );

// At or above: 2.1 ≥ 2.0, and 2.0 itself.
$t = two_systems();
reading( $t, (int) $t->tank_by_number( 521 )['building_id'], 2.1 );
reading( $t, (int) $t->tank_by_number( 621 )['building_id'], 2.4 );
$d = desk( $t );
check( 'at or above: "now 2.10: at 2.00 or above, nothing to add"', 'Copper Power · now 2.10: at 2.00 or above, nothing to add' === details( desk_block( $d, 500 ) )['Copper Power to 2.0'], json_encode( details( desk_block( $d, 500 ) ) ) );
check( '…exactly at it too (2.40 on 100 gal)', 'Copper Power · now 2.40: at 2.40 or above, nothing to add' === details( desk_block( $d, 600 ) )['Copper Power to 2.4'] );

// Dosed since the reading: the Dose sheet's own rule (a dose of it logged at or after the reading) and its clock ("09:14").
$u   = two_systems();
$ub  = (int) $u->tank_by_number( 521 )['building_id'];
reading( $u, $ub, 1.76, $day_start );
fh_act( $u, 521, array( 'medication' => 'copper', 'amount' => '34', 'unit' => 'ml', 'whole' => 1 ) );
$at  = Dose::site_clock( end( $u->logs )['logged_at'] );
$l   = details( desk_block( desk( $u ), 500 ) );
// Round 2: a dose ticks the line, and a done line says what was logged and no more: "dosed 34 ml at HH:MM".
check( 'a dose logged since the reading (it ticks the line): "dosed 34 ml at HH:MM"', 'Copper Power · dosed 34 ml at ' . $at === $l['Copper Power to 2.0'], json_encode( $l ) );
// A dose of ANOTHER medication since the reading does not count.
$v  = two_systems();
$vb = (int) $v->tank_by_number( 521 )['building_id'];
reading( $v, $vb, 1.76, $day_start );
fh_act( $v, 521, array( 'medication' => 'metro', 'amount' => '5.1', 'unit' => 'g', 'whole' => 1 ) );
check( 'a dose of another medication since the reading does not count', 'Copper Power · now 1.76 → 2.00: add 34 ml for 205 gal' === details( desk_block( desk( $v ), 500 ) )['Copper Power to 2.0'] );
// A dose of copper BEFORE today's reading does not count either.
$w  = two_systems();
$wb = (int) $w->tank_by_number( 521 )['building_id'];
$w->log_building( $wb, array( 'kind' => 'dose', 'value' => 10, 'note' => 'Copper Power 10 ml', 'logged_at' => $day_start ) );
// The reading comes after the dose: now, or a second after midnight when the test runs in midnight's own second.
reading( $w, $wb, 1.76, gmdate( 'Y-m-d H:i:s', max( time(), strtotime( $day_start . ' UTC' ) + 1 ) ) );
// The sum: a dose before the reading does not stand in the reading's way (Dose::level_line() for that water).
$wl = Dose::level_line( $copper, Dose::waters( $w, $w->tank_by_number( 521 ), $today, $settings, $protocols )['system'], 2.0, $settings, $list );
check( 'a copper dose logged before today\'s reading: the reading stands', 'add' === $wl['state'] && 'now 1.76 → 2.00: add 34 ml for 205 gal' === $wl['words'], json_encode( $wl ) );
// Round 2: that dose ticked the line, and a done line says what was logged and no more.
check( '…the desk line, done by that dose, says only "dosed 10 ml at HH:MM"', 'Copper Power · dosed 10 ml at ' . Dose::site_clock( $day_start ) === details( desk_block( desk( $w ), 500 ) )['Copper Power to 2.0'], json_encode( details( desk_block( desk( $w ), 500 ) ) ) );

// Yesterday's reading is not today's; two today: the latest.
$y  = two_systems();
$yb = (int) $y->tank_by_number( 521 )['building_id'];
reading( $y, $yb, 1.76, Store::site_noon_utc( Replay::add_days( $today, -1 ) ) );
check( 'a reading from yesterday is not today\'s: test first', 'Copper Power · test first: each 0.1 below 2.00 takes 14.2 ml for 205 gal' === details( desk_block( desk( $y ), 500 ) )['Copper Power to 2.0'] );
reading( $y, $yb, 1.5, $day_start );
reading( $y, $yb, 1.9 );
// 205 × 0.1 × 0.692 = 14.186 → 14.2 (and 1.9 is today's latest, not 1.5: 205 × 0.5 × 0.692 = 70.93 would be 70.9).
check( 'two readings today: the latest (1.90) — "add 14.2 ml"', 'Copper Power · now 1.90 → 2.00: add 14.2 ml for 205 gal' === details( desk_block( desk( $y ), 500 ) )['Copper Power to 2.0'], json_encode( details( desk_block( desk( $y ), 500 ) ) ) );

// No amount: gallons not known, no rate per 1.0, retired — the line as it was.
$water = $w500['system'];
check( 'level_line(): the water\'s gallons not known → no words', '' === Dose::level_line( $copper, array_merge( $water, array( 'gallons' => 0.0 ) ), 2.0, $settings, $list )['words'] );
check( '…a medication without a rate per 1.0 → no words', '' === Dose::level_line( array_merge( $copper, array( 'rate' => 0 ) ), $water, 2.0, $settings, $list )['words'] );
check( '…a retired one → no words', '' === Dose::level_line( array_merge( $copper, array( 'retired' => true ) ), $water, 2.0, $settings, $list )['words'] );
check( '…a medication dosed per gallon or typed → no words (its line is Todo::dose_text()\'s)', '' === Dose::level_line( Medications::get( 'metro', $list ), $water, null, $settings, $list )['words'] && '' === Dose::level_line( Medications::get( 'salt', $list ), $water, null, $settings, $list )['words'] );
$g = two_systems();
$g->buildings[ (int) $g->tank_by_number( 521 )['building_id'] ]['system_gallons'] = 0;
foreach ( $g->tanks as $tid => $tank ) {
	if ( 500 === (int) $tank['building']['number'] ) {
		$g->tanks[ $tid ]['gallons'] = 0;
	}
}
check( 'a building whose gallons are not known: "Copper Power" alone, as before', 'Copper Power' === details( desk_block( desk( $g ), 500 ) )['Copper Power to 2.0'], json_encode( details( desk_block( desk( $g ), 500 ) ) ) );

// The rounding edges the fixture holds, through the line: 5 gal from 2.16 to 2.40 = 0.83 ml (two decimals below 1).
$bucket = array_merge( $water, array( 'gallons' => 5.0, 'reading' => array( 'value' => 2.16, 'logged_at' => gmdate( 'Y-m-d H:i:s' ), 'at' => '09:00' ), 'doses' => array() ) );
check( 'a 5 gal bucket from 2.16 to 2.40: 0.83 ml (the fixture\'s two decimals below 1)', 'now 2.16 → 2.40: add 0.83 ml for 5 gal' === Dose::level_line( $copper, $bucket, 2.4, $settings, $list )['words'] );
$zero = array_merge( $water, array( 'gallons' => 205.0, 'reading' => array( 'value' => 0, 'logged_at' => gmdate( 'Y-m-d H:i:s' ), 'at' => '09:00' ), 'doses' => array() ) );
check( 'from nothing to 2.0 on 205 gal: 283.7 ml (one decimal, however large)', 'now 0.00 → 2.00: add 283.7 ml for 205 gal' === Dose::level_line( $copper, $zero, 2.0, $settings, $list )['words'] );

// A step that names no level: the Dose sheet's target (the settings' copper target, 2.5).
check( 'a step naming no level takes the Dose sheet\'s target', 2.5 === Dose::level_line( $copper, array_merge( $water, array( 'items' => array() ) ), null, $settings, $list )['target'] );

/* ------------------------------------------------------------------ */
echo "2. The reading box: which blocks have it, and what it logs\n";

$r   = new Fake_Store();
fh_checkin( $r, 521, 4, 'Test Tang' ); // Day 5: no copper step is due today, but the schedule names one on days 1 and 2.
$d   = desk( $r );
$b5  = desk_block( $d, 500 );
$b6  = desk_block( $d, 600 );
check( 'a schedule that names a medication dosed to a level on another day: the block has the reading box', ! empty( $b5['reading']['show'] ) && 'system' === $b5['reading']['scope'] && (int) $r->tank_by_number( 521 )['building_id'] === $b5['reading']['building'], json_encode( $b5['reading'] ?? null ) );
check( '…a quarantine system with no fish (its schedule names copper too) has it', ! empty( $b6['reading']['show'] ) );
check( '…"no reading yet" beside it', 'no reading yet' === $b6['reading']['last'] );
// A Clean Room building: its schedule names no level medication.
$c   = new Fake_Store();
$cid = $c->create_stay( array( 'species' => 'Test Damsel', 'checkin_date' => Replay::add_days( $today, -3 ), 'tank_id' => (int) $c->tank_by_number( 111 )['id'] ) );
$c->record_event( $cid, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $c->tank_by_number( 111 )['id'], 'event_at' => Store::site_noon_utc( Replay::add_days( $today, -3 ) ) ), $today, $settings );
$cb  = desk_block( desk( $c ), 100 );
check( 'a Clean Room system with no level medication and no reading: no box', is_array( $cb ) && empty( $cb['reading']['show'] ), json_encode( $cb['reading'] ?? null ) );
$c->log_tank( (int) $c->tank_by_number( 111 )['id'], array( 'kind' => 'copper', 'value' => 0.4, 'logged_at' => Store::site_noon_utc( Replay::add_days( $today, -13 ) ) ) );
$cb = desk_block( desk( $c ), 100 );
check( '…a reading there 13 days ago: the box', ! empty( $cb['reading']['show'] ) && 0 === strpos( (string) $cb['reading']['last'], 'last 0.4 on ' . \FisHotel\Misc\Dates::us( Replay::add_days( $today, -13 ) ) . ' at ' ), json_encode( $cb['reading'] ?? null ) );
$c2  = new Fake_Store();
$cid = $c2->create_stay( array( 'species' => 'Test Damsel', 'checkin_date' => Replay::add_days( $today, -3 ), 'tank_id' => (int) $c2->tank_by_number( 111 )['id'] ) );
$c2->record_event( $cid, array( 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => (int) $c2->tank_by_number( 111 )['id'], 'event_at' => Store::site_noon_utc( Replay::add_days( $today, -3 ) ) ), $today, $settings );
$c2->log_tank( (int) $c2->tank_by_number( 111 )['id'], array( 'kind' => 'copper', 'value' => 0.4, 'logged_at' => Store::site_noon_utc( Replay::add_days( $today, -15 ) ) ) );
check( '…one 15 days ago: no box', empty( desk_block( desk( $c2 ), 100 )['reading']['show'] ) );

// Logging it: the phone's own code (Front_Desk::log_copper()), on the whole system.
$p    = new Fake_Store();
$pb   = (int) $p->tank_by_number( 521 )['building_id'];
$n    = count( $p->logs );
$res  = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $pb, 'value' => '1.76' ) );
check( 'Log reading on a day nothing is due: logged, on the building (the whole system), by the desk', true === $res['ok'] && 'Copper 1.76 logged · Building 500, whole system · too low' === $res['message'] && array( 'copper|0|' . $pb . '|1.76|' ) === fh_new_logs( $p, $n ) && 'manual' === end( $p->logs )['source'] && 8 === end( $p->logs )['actor_id'], json_encode( array( $res, fh_new_logs( $p, $n ) ) ) );
$q = new Fake_Store();
Front_Desk::perform( 'copper', array( 'store' => $q, 'settings' => $settings, 'today' => $today, 'tank' => $q->tank_by_number( 521 ), 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'value' => '1.76' ) );
$phone = end( $q->logs );
$mine  = end( $p->logs );
check( 'the row is the phone\'s reading but for where and how: kind, value, note, who', $phone['kind'] === $mine['kind'] && $phone['value'] === $mine['value'] && $phone['note'] === $mine['note'] && $phone['actor_id'] === $mine['actor_id'] && 'qr' === $phone['source'] && 'manual' === $mine['source'] );
check( '…and it is today\'s reading of that water: the Board\'s copper and the Dose sheet read it', 1.76 === Dose::waters( $p, $p->tank_by_number( 522 ), $today, $settings )['system']['reading']['value'] );
check( 'the block says when: "last 1.76 on MM-DD-YY at HH:MM"', 'last 1.76 on ' . \FisHotel\Misc\Dates::us( $today ) . ' at ' . Dose::site_clock( $mine['logged_at'] ) === desk_block( desk( $p ), 500 )['reading']['last'], json_encode( desk_block( desk( $p ), 500 )['reading'] ) );
$n = count( $p->logs );
check( '0 is a reading', true === desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $pb, 'value' => '0' ) )['ok'] && 1 === count( fh_new_logs( $p, $n ) ) );
$n = count( $p->logs );
foreach ( array( '2,4', 'abc', '', '100', '-1' ) as $bad ) {
	$res = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $pb, 'value' => $bad ) );
	check( 'refused as the phone refuses it: "' . $bad . '"', false === $res['ok'] && 400 === $res['status'] && 'How much? A reading like 2.4.' === $res['message'] && $n === count( $p->logs ), json_encode( $res ) );
}
$res = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $pb, 'value' => '2' ), 'nonce-wrong' );
check( 'a wrong nonce: nothing', false === $res['ok'] && 403 === $res['status'] && $n === count( $p->logs ) );
$GLOBALS['fh_current_user'] = 9;
$res = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $pb, 'value' => '2' ) );
$GLOBALS['fh_current_user'] = 8;
check( 'a user without the capability: nothing', false === $res['ok'] && 'Unauthorized.' === $res['message'] && $n === count( $p->logs ) );
$res = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => 999, 'value' => '2' ) );
check( 'a building that is not there: refused', false === $res['ok'] && 'That building is not in the layout.' === $res['message'] && $n === count( $p->logs ), json_encode( $res ) );
$temp = (int) $p->temp_building()['id'];
$res  = desk_post( $p, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $temp, 'value' => '2' ) );
check( 'the temporary tanks\' building is no shared water: refused', false === $res['ok'] && $n === count( $p->logs ), json_encode( $res ) );

// A temporary tank that is its own water has its own box.
$tt = new Fake_Store();
Front_Desk::perform( 'setup', array( 'store' => $tt, 'settings' => $settings, 'today' => $today, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'name' => 'Test Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => $today ) );
$tb = desk_block( desk( $tt ), 901 );
check( 'a temporary tank set up on a schedule that names copper: its own box, for that tank', is_array( $tb ) && ! empty( $tb['reading']['show'] ) && 'tank' === $tb['reading']['scope'] && 901 === $tb['reading']['tank'], json_encode( $tb['reading'] ?? null ) );
// Its own water: 10 × 0.1 × 0.692 = 0.692 → 0.69 ml.
check( '…and its own line: "each 0.1 below 2.00 takes 0.69 ml for 10 gal"', 'Copper Power · test first: each 0.1 below 2.00 takes 0.69 ml for 10 gal' === details( $tb )['Copper Power to 2.0'], json_encode( details( $tb ) ) );
$n   = count( $tt->logs );
$res = desk_post( $tt, array( 'act' => 'todo_reading', 'scope' => 'tank', 'tank' => 901, 'value' => '1.8' ) );
check( '…logged on that tank, for its setup', true === $res['ok'] && 'Copper 1.8 in Tank 901 · too low' === $res['message'] && 1 === count( fh_new_logs( $tt, $n ) ) && (int) $tt->tank_by_number( 901 )['id'] === end( $tt->logs )['tank_id'] && (int) $tt->tank_by_number( 901 )['setup']['id'] === end( $tt->logs )['setup_id'], json_encode( $res ) );
check( '…a rack tank named as a temporary one: refused', false === desk_post( $tt, array( 'act' => 'todo_reading', 'scope' => 'tank', 'tank' => 521, 'value' => '1.8' ) )['ok'] );

/* ------------------------------------------------------------------ */
echo "3. Log this dose: what the Dose sheet's Save writes, worked out on the server\n";

$a  = two_systems();
$ab = (int) $a->tank_by_number( 521 )['building_id'];
desk_post( $a, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $ab, 'value' => '1.76' ) );
$line = null;
foreach ( desk_block( desk( $a ), 500 )['items'] as $one ) {
	if ( 'Copper Power to 2.0' === $one['label'] ) {
		$line = $one;
	}
}
check( 'the line offers it: state add, what the page posts back (the step and what it knew)', 'add' === $line['level']['state'] && '' === $line['level']['seen'], json_encode( $line['level'] ) );
$n   = count( $a->logs );
$res = desk_post( $a, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $ab, 'key' => $line['key'], 'label' => $line['label'], 'seen' => $line['level']['seen'], 'amount' => '999', 'unit' => 'g', 'shown_dose' => '34 ml', 'shown_now' => '1.76', 'shown_target' => '2.00', 'shown_gallons' => '205' ) );
check( 'logged: the dose with its working — 34 ml, never the 999 g posted', true === $res['ok'] && array( 'dose|0|' . $ab . '|34|Copper Power 34 ml · 1.76 → 2.00 ppm, 205 gal' ) === fh_new_logs( $a, $n ) && 'manual' === end( $a->logs )['source'] && 8 === end( $a->logs )['actor_id'], json_encode( array( $res, fh_new_logs( $a, $n ) ) ) );
check( '…the toast is the phone\'s', 'Copper Power 34 ml · Building 500, whole system · 1.76 → 2.00 ppm, 205 gal · copper reading 1.76 was logged already' === $res['message'], json_encode( $res['message'] ) );
// The phone's Save of the same data in a store that is the same.
$ph  = two_systems();
$phb = (int) $ph->tank_by_number( 521 )['building_id'];
desk_post( $ph, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $phb, 'value' => '1.76' ) );
$n2 = count( $ph->logs );
fh_act( $ph, 521, array( 'medication' => 'copper', 'amount' => '34', 'unit' => 'ml', 'whole' => 1, 'calc' => 1, 'now' => '1.76', 'target' => '2', 'seen' => '' ) );
check( 'row for row what the phone\'s Dose sheet Save writes for the same water, step, reading and amount', fh_new_logs( $ph, $n2 ) === fh_new_logs( $a, $n ), json_encode( array( fh_new_logs( $ph, $n2 ), fh_new_logs( $a, $n ) ) ) );
$after = details( desk_block( desk( $a ), 500 ) );
$done  = array_column( desk_block( desk( $a ), 500 )['items'], 'done', 'label' );
check( 'the step is ticked by the dose (as a phone dose ticks it)', true === $done['Copper Power to 2.0'], json_encode( $done ) );
check( '…and the done line says what went in: "dosed 34 ml at HH:MM"', 'Copper Power · dosed 34 ml at ' . Dose::site_clock( end( $a->logs )['logged_at'] ) === $after['Copper Power to 2.0'], json_encode( $after ) );
$n   = count( $a->logs );
$res = desk_post( $a, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $ab, 'key' => $line['key'], 'label' => $line['label'], 'seen' => '' ) );
check( 'the same page pressed again: the phone\'s refusal, nothing written', false === $res['ok'] && fixed_with_clock( $res['message'], 'Copper Power 34 ml was logged in this water at ', ', after this sheet was opened. Check it — saving again logs another dose.' ) && $n === count( $a->logs ), json_encode( $res ) );
$res = desk_post( $a, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $ab, 'key' => $line['key'], 'label' => $line['label'], 'seen' => end( $a->logs )['logged_at'] ) );
check( '…from a page that knows of that dose: refused, test again first', false === $res['ok'] && 'Dosed since the reading — test again before adding more.' === $res['message'] && $n === count( $a->logs ), json_encode( $res ) );
// A dose logged on the phone after the desk page was drawn.
$o  = two_systems();
$ob = (int) $o->tank_by_number( 521 )['building_id'];
desk_post( $o, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $ob, 'value' => '1.76' ) );
fh_act( $o, 522, array( 'medication' => 'copper', 'amount' => '30', 'unit' => 'ml', 'whole' => 1 ) );
$n   = count( $o->logs );
$res = desk_post( $o, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $ob, 'key' => 'copper power to 2.0', 'label' => 'Copper Power to 2.0', 'seen' => '' ) );
check( 'a dose of it logged in that water after the page was drawn: refused with the phone\'s words', false === $res['ok'] && 0 === strpos( $res['message'], 'Copper Power 30 ml was logged in this water at ' ) && $n === count( $o->logs ), json_encode( $res ) );
// Nothing to add, no reading today.
$z  = two_systems();
$zb = (int) $z->tank_by_number( 521 )['building_id'];
$n  = count( $z->logs );
$res = desk_post( $z, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $zb, 'key' => 'copper power to 2.0', 'label' => 'Copper Power to 2.0', 'seen' => '' ) );
check( 'no reading today: refused, nothing written', false === $res['ok'] && 'No reading today in this water — log a reading first.' === $res['message'] && $n === count( $z->logs ), json_encode( $res ) );
reading( $z, $zb, 2.1 );
$n   = count( $z->logs );
$res = desk_post( $z, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $zb, 'key' => 'copper power to 2.0', 'label' => 'Copper Power to 2.0', 'seen' => '' ) );
check( 'at or above: refused, nothing written', false === $res['ok'] && 'Nothing to add: the reading 2.10 is at or above 2.00.' === $res['message'] && $n === count( $z->logs ), json_encode( $res ) );
$res = desk_post( $z, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $zb, 'key' => 'metronidazole', 'label' => 'Metronidazole', 'seen' => '' ) );
check( 'a step that is not a level dose due in that water: refused', false === $res['ok'] && 'That dose is not due in this water today.' === $res['message'] && $n === count( $z->logs ), json_encode( $res ) );
$res = desk_post( $z, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $zb, 'key' => 'copper power to 2.4', 'label' => 'Copper Power to 2.4', 'seen' => '' ) );
check( 'a level step not due there today (day 2\'s, on day 1): refused', false === $res['ok'] && 'That dose is not due in this water today.' === $res['message'] && $n === count( $z->logs ), json_encode( $res ) );
$GLOBALS['fh_current_user'] = 9;
check( 'a user without the capability: nothing', false === desk_post( $a, array( 'act' => 'todo_dose', 'scope' => 'system', 'building' => $ab, 'key' => 'copper power to 2.0', 'label' => 'Copper Power to 2.0', 'seen' => '' ) )['ok'] );
$GLOBALS['fh_current_user'] = 8;
// A temporary tank: its own water, 10 gal. 10 × (2.00 − 1.80) × 0.692 = 1.384 → 1.4 ml.
$res = desk_post( $tt, array( 'act' => 'todo_dose', 'scope' => 'tank', 'tank' => 901, 'key' => 'copper power to 2.0', 'label' => 'Copper Power to 2.0', 'seen' => '', 'shown_dose' => '1.4 ml', 'shown_now' => '1.80', 'shown_target' => '2.00', 'shown_gallons' => '10' ) );
check( 'a temporary tank: the dose on that tank, from its own 10 gallons', true === $res['ok'] && 'dose' === end( $tt->logs )['kind'] && 'Copper Power 1.4 ml · 1.80 → 2.00 ppm, 10 gal' === end( $tt->logs )['note'] && (int) $tt->tank_by_number( 901 )['id'] === end( $tt->logs )['tank_id'], json_encode( array( $res, end( $tt->logs ) ) ) );

/* ------------------------------------------------------------------ */
echo "4. The phone is what it was\n";

$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-front-desk.php' );
check( 'the phone\'s copper reading and dose run the shared methods', 1 === preg_match( '/private static function act_copper\( array \$ctx, array \$raw \) \{\s*return self::log_copper\(/', $src ) && 1 === preg_match( '/private static function act_dose\( array \$ctx, array \$raw \) \{\s*return self::save_dose\( \$ctx, \$raw \);/', $src ) );
check( 'the new desk acts are not phone acts', ! in_array( 'todo_reading', \FisHotel\Misc\Sections\Clean_Room\Temp_Tanks::ACTS, true ) && ! in_array( 'todo_dose', \FisHotel\Misc\Sections\Clean_Room\Temp_Tanks::ACTS, true ) );
$room = two_systems()->room( $today, $settings, $protocols );
$fd   = Front_Desk::todo_screen( $room['todo'] );
check( 'the phone\'s To do items carry no desk words', false === strpos( (string) json_encode( $fd ), '"level"' ) && false === strpos( (string) json_encode( $fd ), 'test first' ) );

$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/todo.php' );
check( 'the view: the reading box with a label, its number box, the button and the last reading', false !== strpos( $view, 'class="fh-cr-reading"' ) && false !== strpos( $view, 'class="fh-cr-input fh-cr-reading__value"' ) && false !== strpos( $view, '<label for="' ) && false !== strpos( $view, 'fh-cr-reading__log' ) && false !== strpos( $view, 'fh-cr-reading__last' ) );
check( '…"Log this dose" only on a line with an amount to add, beside Done', false !== strpos( $view, "'add' === (string) ( \$fh_item['level']['state'] ?? '' )" ) && false !== strpos( $view, 'fh-cr-todo-dose' ) && strpos( $view, 'fh-cr-todo-tick' ) < strpos( $view, 'fh-cr-todo-dose' ) );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/temp-tanks-admin.js' );
check( 'the page posts todo_reading and todo_dose through the To do tick\'s own request (nonce, reload)', 1 === preg_match( "/act: 'todo_reading'/", $js ) && 1 === preg_match( "/act: 'todo_dose'/", $js ) && false === strpos( $js, "amount:" ) );

/* ------------------------------------------------------------------ */
echo "5. Log this dose logs only what its line showed (round 2)\n";

/** A store with Building 500 read at 1.76 from the desk; the page drawn then: its "Copper Power to 2.0" line. */
function drawn_at_176() {
	$st = two_systems();
	$b  = (int) $st->tank_by_number( 521 )['building_id'];
	desk_post( $st, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $b, 'value' => '1.76' ) );
	return array( $st, $b );
}

/** "Log this dose" as the page posts it: the place, the step, what it knew and what its line showed. */
function dose_post( Fake_Store $st, $b, array $shown, $label = 'Copper Power to 2.0', $settings_now = null ) {
	global $today, $settings;
	$raw = array_merge(
		array(
			'nonce'    => wp_create_nonce( Admin::NONCE_AJAX ),
			'act'      => 'todo_dose',
			'scope'    => 'system',
			'building' => $b,
			'key'      => strtolower( $label ),
			'label'    => $label,
			'seen'     => '',
		),
		$shown
	);
	return Admin_Temp::request( $st, $raw, $today, null === $settings_now ? $settings : $settings_now );
}

$shown176 = array( 'shown_dose' => '34 ml', 'shown_now' => '1.76', 'shown_target' => '2.00', 'shown_gallons' => '205' );

// The same numbers: it goes through (the line showed 34 ml, 34 ml is logged).
list( $s5, $b5 ) = drawn_at_176();
$n   = count( $s5->logs );
$res = dose_post( $s5, $b5, $shown176 );
check( 'the same numbers as the line showed: logged, 34 ml', true === $res['ok'] && array( 'dose|0|' . $b5 . '|34|Copper Power 34 ml · 1.76 → 2.00 ppm, 205 gal' ) === fh_new_logs( $s5, $n ), json_encode( array( $res, fh_new_logs( $s5, $n ) ) ) );

// A new reading (the phone, another tab) after the page was drawn: 205 × (2.00 − 1.90) × 0.692 = 14.186 → 14.2 ml.
list( $s5, $b5 ) = drawn_at_176();
reading( $s5, $b5, 1.9 );
$read_at = Dose::site_clock( end( $s5->logs )['logged_at'] );
$n       = count( $s5->logs );
$res     = dose_post( $s5, $b5, $shown176 );
check( 'a reading logged after the page was drawn: refused, nothing written', false === $res['ok'] && $n === count( $s5->logs ), json_encode( array( $res, fh_new_logs( $s5, $n ) ) ) );
check( '…one plain sentence with the new facts', 'The reading is now 1.90 (logged at ' . $read_at . '), so the amount is 14.2 ml, not the 34 ml this page showed. Check it and press again.' === $res['message'], json_encode( $res['message'] ) );
check( '…and the page is told to reload (the new line)', ! empty( $res['reload'] ), json_encode( $res ) );
$line = null;
foreach ( desk_block( desk( $s5 ), 500 )['items'] as $one ) {
	if ( 'Copper Power to 2.0' === $one['label'] ) {
		$line = $one;
	}
}
check( 'the page drawn again says 14.2 ml', 'Copper Power · now 1.90 → 2.00: add 14.2 ml for 205 gal' === Admin_Temp::line_detail( $line ), json_encode( Admin_Temp::line_detail( $line ) ) );
$res = dose_post( $s5, $b5, array( 'shown_dose' => '14.2 ml', 'shown_now' => '1.90', 'shown_target' => '2.00', 'shown_gallons' => '205' ) );
check( '…pressed again from that line: logged 14.2 ml', true === $res['ok'] && array( 'dose|0|' . $b5 . '|14.2|Copper Power 14.2 ml · 1.90 → 2.00 ppm, 205 gal' ) === fh_new_logs( $s5, $n ), json_encode( array( $res, fh_new_logs( $s5, $n ) ) ) );

// The gallons changed: 180 × 0.24 × 0.692 = 29.894 → 29.9 ml.
list( $s5, $b5 ) = drawn_at_176();
$s5->buildings[ $b5 ]['system_gallons'] = 180;
$n   = count( $s5->logs );
$res = dose_post( $s5, $b5, $shown176 );
check( 'the water\'s gallons changed: refused with the new facts, nothing written', false === $res['ok'] && 'The water is now 180 gal, so the amount is 29.9 ml, not the 34 ml this page showed. Check it and press again.' === $res['message'] && $n === count( $s5->logs ) && ! empty( $res['reload'] ), json_encode( $res ) );

// The medication's rate changed: 205 × 0.24 × 0.6 = 29.52 → 29.5 ml.
list( $s5, $b5 ) = drawn_at_176();
$meds5                                     = Medications::from_settings( $settings );
$meds5['copper']['rate']                   = 0.6;
$set5                                      = $settings;
$set5[ Medications::SETTINGS_KEY ]         = array_values( $meds5 );
check( '(the changed rate is read: 0.6)', 0.6 === (float) Medications::get( 'copper', Medications::from_settings( $set5 ) )['rate'] );
$n   = count( $s5->logs );
$res = dose_post( $s5, $b5, $shown176, 'Copper Power to 2.0', $set5 );
check( 'the medication\'s rate changed: refused with the new amount, nothing written', false === $res['ok'] && 'The rate of Copper Power was changed, so the amount is 29.5 ml, not the 34 ml this page showed. Check it and press again.' === $res['message'] && $n === count( $s5->logs ) && ! empty( $res['reload'] ), json_encode( $res ) );

// The schedule edited: day 1 now says "Copper Power to 2.2". 205 × (2.20 − 1.76) × 0.692 = 62.4196 → 62.4 ml.
list( $s5, $b5 ) = drawn_at_176();
$edited = $protocols;
foreach ( $edited['templates'][ $edited['default'] ] as $i => $step ) {
	if ( 'Copper Power to 2.0' === $step['label'] ) {
		$edited['templates'][ $edited['default'] ][ $i ]['label'] = 'Copper Power to 2.2';
	}
}
update_option( \FisHotel\Misc\Sections\Clean_Room\Protocol::OPTION_KEY, $edited );
$n   = count( $s5->logs );
$res = dose_post( $s5, $b5, $shown176 );
delete_option( \FisHotel\Misc\Sections\Clean_Room\Protocol::OPTION_KEY );
check( 'the schedule edited (a new level): refused with the new facts, nothing written', false === $res['ok'] && 'The schedule now says Copper Power to 2.2, so the amount is 62.4 ml, not the 34 ml this page showed. Check it and press again.' === $res['message'] && $n === count( $s5->logs ) && ! empty( $res['reload'] ), json_encode( $res ) );

// A page drawn before this fix posts none of it: refused, reloaded.
list( $s5, $b5 ) = drawn_at_176();
$n   = count( $s5->logs );
$res = dose_post( $s5, $b5, array() );
check( 'a post without what the line showed (a page from before): refused, nothing written', false === $res['ok'] && 'This page is out of date. It was reloaded: check the amount and press again.' === $res['message'] && $n === count( $s5->logs ) && ! empty( $res['reload'] ), json_encode( $res ) );
$part = $shown176;
unset( $part['shown_gallons'] );
$res = dose_post( $s5, $b5, $part );
check( '…one of them missing: the same', false === $res['ok'] && 'This page is out of date. It was reloaded: check the amount and press again.' === $res['message'] && $n === count( $s5->logs ), json_encode( $res ) );
$res = dose_post( $s5, $b5, array_merge( $shown176, array( 'shown_dose' => '999 ml', 'shown_now' => '0.10', 'shown_target' => '9.00', 'shown_gallons' => '1' ) ) );
check( 'posted numbers are only compared, never logged: other numbers are refused', false === $res['ok'] && $n === count( $s5->logs ), json_encode( $res ) );

if ( method_exists( Admin_Temp::class, 'shown_fields' ) ) {
	$level = null;
	list( $s5, $b5 ) = drawn_at_176();
	foreach ( desk_block( desk( $s5 ), 500 )['items'] as $one ) {
		if ( 'Copper Power to 2.0' === $one['label'] ) {
			$level = $one['level'];
		}
	}
	check( 'what the button carries is what its line shows', $shown176 === Admin_Temp::shown_fields( $level ), json_encode( Admin_Temp::shown_fields( $level ) ) );
} else {
	check( 'what the button carries is what its line shows (Admin_Temp::shown_fields())', false );
}
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/todo.php' );
$js   = (string) file_get_contents( dirname( __DIR__ ) . '/js/temp-tanks-admin.js' );
check( 'the view puts them on the button, the page posts them', false !== strpos( $view, 'Admin_Temp::shown_fields(' ) && false !== strpos( $js, 'shown_dose' ) && false !== strpos( $js, 'shown_now' ) && false !== strpos( $js, 'shown_target' ) && false !== strpos( $js, 'shown_gallons' ) );

/* ------------------------------------------------------------------ */
echo "6. A done line says what happened, and no more (round 2)\n";

// Done ticked on a level line, no dose logged.
$k  = two_systems();
$kb = (int) $k->tank_by_number( 521 )['building_id'];
$n  = count( $k->logs );
$res = desk_post( $k, array( 'act' => 'todo_tick', 'scope' => 'system', 'building' => $kb, 'tick_tank' => 0, 'key' => 'copper power to 2.0', 'kind' => 'dose', 'label' => 'Copper Power to 2.0' ) );
check( '(the tick went through, as 0.46.37: one row, no amount)', true === $res['ok'] && 1 === count( fh_new_logs( $k, $n ) ) && null === end( $k->logs )['value'], json_encode( array( $res, fh_new_logs( $k, $n ) ) ) );
$tick_at = Dose::site_clock( end( $k->logs )['logged_at'] );
$l       = details( desk_block( desk( $k ), 500 ) );
check( 'Done with no dose: "ticked done at HH:MM, no dose logged"', 'Copper Power · ticked done at ' . $tick_at . ', no dose logged' === $l['Copper Power to 2.0'], json_encode( $l ) );
check( '…no step key, no "dosed", no "test first" on it', false === strpos( $l['Copper Power to 2.0'], 'copper power to 2.0' ) && false === strpos( $l['Copper Power to 2.0'], 'dosed since' ) && false === strpos( $l['Copper Power to 2.0'], 'test first' ) );
reading( $k, $kb, 1.76 );
$l = details( desk_block( desk( $k ), 500 ) );
check( '…a reading after the tick: still only what happened (no "now … add …")', 'Copper Power · ticked done at ' . $tick_at . ', no dose logged' === $l['Copper Power to 2.0'], json_encode( $l ) );
$kdone = null;
foreach ( desk_block( desk( $k ), 500 )['items'] as $one ) {
	if ( 'Copper Power to 2.0' === $one['label'] ) {
		$kdone = $one;
	}
}
check( '…the line is done and offers no Log this dose (state is not "add")', ! empty( $kdone['done'] ) && 'add' !== (string) ( $kdone['level']['state'] ?? '' ), json_encode( $kdone ) );

// A logged dose, then a newer reading that shows more to add: the line is done all the same.
list( $m, $mb ) = drawn_at_176();
dose_post( $m, $mb, $shown176 );
$dose_at = Dose::site_clock( end( $m->logs )['logged_at'] );
reading( $m, $mb, 1.5 );
$l = details( desk_block( desk( $m ), 500 ) );
check( 'a newer reading after the dose: the done line still says only "dosed 34 ml at HH:MM"', 'Copper Power · dosed 34 ml at ' . $dose_at === $l['Copper Power to 2.0'], json_encode( $l ) );
check( '…the reading box shows the reading', 0 === strpos( (string) desk_block( desk( $m ), 500 )['reading']['last'], 'last 1.5 on ' ) );
// A logged dose and a tick: the dose is what is said.
$m->log_building( $mb, array( 'kind' => 'dose', 'value' => null, 'note' => 'copper power to 2.0', 'logged_at' => gmdate( 'Y-m-d H:i:s' ) ) );
check( 'a dose and a tick on the same line: the dose', 'Copper Power · dosed 34 ml at ' . $dose_at === details( desk_block( desk( $m ), 500 ) )['Copper Power to 2.0'], json_encode( details( desk_block( desk( $m ), 500 ) ) ) );

/* ------------------------------------------------------------------ */
echo "7. The answer is kept across the reload, at the top and beside its block (round 2)\n";

\FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::take_flash(); // Nothing left over.
list( $f, $fb ) = drawn_at_176();
$flash = \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::take_flash();
$at    = method_exists( \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::class, 'flash_at' ) ? \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::flash_at() : null;
check( 'Log reading: its answer is kept for the next page, done (green), for that building\'s block', 'Copper 1.76 logged · Building 500, whole system · too low' === $flash && true === \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::flash_ok() && 'b' . $fb === $at, json_encode( array( $flash, $at ) ) );
reading( $f, $fb, 1.9 );
dose_post( $f, $fb, $shown176 );
$flash = \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::take_flash();
$at    = method_exists( \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::class, 'flash_at' ) ? \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::flash_at() : null;
check( 'a refused dose that reloads: the sentence kept, not green, for that block', 0 === strpos( $flash, 'The reading is now 1.90' ) && false === \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::flash_ok() && 'b' . $fb === $at, json_encode( array( $flash, $at ) ) );
$res   = desk_post( $f, array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => $fb, 'value' => 'abc' ) );
$flash = \FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::take_flash();
check( 'a refusal that does not reload: nothing kept (the page shows it at once, beside the block)', false === $res['ok'] && empty( $res['reload'] ) && '' === $flash, json_encode( array( $res, $flash ) ) );
check( 'the view: the answer beside its block, read out (role status / alert), in the notice style', false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/class-admin-temp.php' ), "'at'   => Admin_Workbook::flash_at()," ) && false !== strpos( $view, 'role="<?php echo esc_attr( $fh_said_ok ? \'status\' : \'alert\' ); ?>"' ) && false !== strpos( $view, 'fh-cr-said' ) );
check( 'the page: an answer that says reload reloads; the block\'s own line shows it', false !== strpos( $js, 'reload' ) && false !== strpos( $js, '.fh-cr-said' ) );


// What WordPress has and the stubs do not: enough to draw the tab here.
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		$out = (string) $a === (string) $b ? ' checked="checked"' : '';
		if ( $echo ) {
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		}
		return $out;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		$out = (string) $a === (string) $b ? ' selected="selected"' : '';
		if ( $echo ) {
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		}
		return $out;
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		$out = (string) $a === (string) $b ? ' disabled="disabled"' : '';
		if ( $echo ) {
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		}
		return $out;
	}
}

// The tab drawn after the reload: the answer at the top and beside Building 500's reading row, read out.
/** The To do tab as the desk draws it. */
function desk_page( Fake_Store $st ) {
	global $today, $settings;
	ob_start();
	Admin_Temp::render_todo(
		array(
			'store'        => $st,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
		)
	);
	return (string) ob_get_clean();
}
list( $g7, $g7b ) = drawn_at_176();
reading( $g7, $g7b, 1.9 );
dose_post( $g7, $g7b, $shown176 );
$html = desk_page( $g7 );
$dom  = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
libxml_clear_errors();
$xp    = new DOMXPath( $dom );
$kept  = $xp->query( '//section[contains(@class,"fh-cr-todo-block")][.//form[@data-building="' . $g7b . '"]]//div[contains(@class,"fh-cr-said-kept")]' );
$top   = $xp->query( '//div[contains(@class,"fh-cr-flash") and not(contains(@class,"fh-cr-said-kept"))]' );
$other = $xp->query( '//div[contains(@class,"fh-cr-said-kept")]' );
check( 'after the reload: the refusal beside Building 500\'s reading row, as an alert, in the warning style', 1 === $kept->length && 'alert' === $kept->item( 0 )->getAttribute( 'role' ) && false !== strpos( $kept->item( 0 )->getAttribute( 'class' ), 'fishotel-misc-notice--warning' ) && 0 === strpos( trim( $kept->item( 0 )->textContent ), 'The reading is now 1.90' ), $html );
check( '…and once at the top of the tab; nowhere else', 1 === $top->length && 0 === strpos( trim( $top->item( 0 )->textContent ), 'The reading is now 1.90' ) && 1 === $other->length );
$btn = $xp->query( '//button[contains(@class,"fh-cr-todo-dose")]' )->item( 0 );
check( '…the new line\'s button carries what it shows: 14.2 ml, 1.90, 2.00, 205', $btn && '14.2 ml' === $btn->getAttribute( 'data-shown-dose' ) && '1.90' === $btn->getAttribute( 'data-shown-now' ) && '2.00' === $btn->getAttribute( 'data-shown-target' ) && '205' === $btn->getAttribute( 'data-shown-gallons' ), $btn ? $dom->saveHTML( $btn ) : 'no button' );
$again = desk_page( $g7 );
check( 'drawn once more: the answer is gone (shown once)', false === strpos( $again, 'fh-cr-said-kept' ) && false === strpos( $again, 'The reading is now 1.90' ) );
// Any other notice (a hold, a Pull today correction: no place) is printed once, at the top only.
\FisHotel\Misc\Sections\Clean_Room\Admin_Workbook::flash( 'That hold is no longer there.' );
$html = desk_page( $g7 );
check( 'a notice with no place (a hold): once, at the top only', 1 === substr_count( $html, 'That hold is no longer there.' ) && false === strpos( $html, 'fh-cr-said-kept' ) );
dose_post( $g7, $g7b, array( 'shown_dose' => '14.2 ml', 'shown_now' => '1.90', 'shown_target' => '2.00', 'shown_gallons' => '205' ) );
$html = desk_page( $g7 );
$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
$xp   = new DOMXPath( $dom );
$kept = $xp->query( '//div[contains(@class,"fh-cr-said-kept")]' );
check( 'a logged dose: its answer beside the block, as a status, in the success style', 1 === $kept->length && 'status' === $kept->item( 0 )->getAttribute( 'role' ) && false !== strpos( $kept->item( 0 )->getAttribute( 'class' ), 'fishotel-misc-notice--success' ) && 0 === strpos( trim( $kept->item( 0 )->textContent ), 'Copper Power 14.2 ml' ), $html );

fh_finish();
