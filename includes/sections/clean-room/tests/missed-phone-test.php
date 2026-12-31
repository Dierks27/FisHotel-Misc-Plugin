<?php
/**
 * Missed steps (0.46.39), step 7: the phone. What the phone is handed is
 * the desk's red box, worked out by the same function: the same lines in
 * the same words, the same answers (Missed::offers()) with their limits,
 * the same fingerprint. The phone's act `missed` writes through the desk's
 * writer (Missed::answer()) and nothing else: the same rows, the same
 * refusals, and a refusal hands back the list as it is now. A tank whose
 * water has an open line carries the red strip's sentence; any other tank,
 * and every tank on a day with nothing missed, carries nothing new.
 *
 * Spa 500 (Building 500, water b5, tanks 511, 512) runs 14 Day CM. A group
 * checked in on 12-01-26 = day 1. The first day judged is 11-01-26. Every
 * fish is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-phone-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 8, 'source' => 'qr' );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$tid = (int) $store->tank_by_number( $tank )['id'];
	$id  = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => $tid ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $tid, 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function log_on( Fake_Store $store, $date, $kind, $note, $value = null, $bid = 5 ) {
	return $store->log_building( $bid, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function perfect( Fake_Store $store, $start, $through, array $skip = array() ) {
	for ( $date = $start; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			log_on( $store, $date, 'copper', '', 2.4 );
		}
		if ( $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( Courses::fluke_key(), 2, 'g' ), 2 );
		}
	}
}

/** The phone's day's list (Front_Desk::todo_screen()) and the desk's room on a day. */
function phone_list( Fake_Store $store, $today ) {
	global $settings, $protocols;
	$room = $store->room( $today, $settings, $protocols );
	return array(
		'room'  => $room,
		'phone' => Front_Desk::todo_screen( $room['todo'], $settings ),
	);
}

/* ------------------------------------------------------------------ */
echo "1. The phone is handed the desk's red box\n";

// Metro dose 3 (due 12-06) not logged and a copper reading missed on 12-05: on 12-07 two lines in Building 500.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ), 'metro@' . d( 6 ) ) );
$x      = phone_list( $s, d( 7 ) );
$desk   = $x['room']['todo']['missed'];
$phone  = $x['phone']['missed'] ?? null;
check( 'the desk has two open lines on 12-07', 2 === (int) $desk['count'], json_encode( array_column( $desk['items'], 'text' ) ) );
check( 'the phone has the red box', is_array( $phone ) && 2 === (int) $phone['count'] );
check( '…with the desk\'s title and lead, word for word', 'Missed — each one needs an answer (2)' === $phone['title'] && 'Nothing here moves by itself. History keeps every answer.' === $phone['lead'], $phone['title'] ?? '' );
check( '…"2 missed" for the count line', '2 missed' === $phone['countText'] );
check( '…the same lines in the same order and words', array_column( $desk['items'], 'text' ) === array_column( $phone['items'], 'text' ), json_encode( array_column( $phone['items'], 'text' ) ) );
check( '…the same ids and fingerprints the desk posts', array_map( array( Missed::class, 'sig' ), $desk['items'] ) === array_column( $phone['items'], 'sig' ) && array_column( $desk['items'], 'id' ) === array_column( $phone['items'], 'id' ) );
$same = true;
foreach ( $desk['items'] as $i => $item ) {
	$same = $same && Missed::offers( $item, d( 7 ), $settings ) === $phone['items'][ $i ]['offers'];
}
check( '…and the same answers, with the same day limits', $same );
check( '…the units an amount may be in are the Medications units', Medications::UNITS === $phone['units'] );
check( 'the phone is not handed the room\'s working (steps, runs, shifts)', ! isset( $phone['todo_steps'] ) && ! isset( $phone['waters'] ) && ! isset( $phone['shift'] ) );
$run = $phone['items'][0];
check( 'the metro line comes first, red words as on the desk', 0 === strpos( $run['text'], 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds' ), $run['text'] );
check( 'the metro line offers "It was done on 12-06-26 — log it now" (an amount) and "Not done" (a reason), no "Done late"', array( 'done', 'skip' ) === array_column( $run['offers'], 'verb' ) && null !== $run['offers'][0]['amount'] && true === $run['offers'][1]['reason'], json_encode( array_column( $run['offers'], 'verb' ) ) );
$test = $phone['items'][1];
check( 'the copper reading line offers a reading, "Done late" with its days, "Not done"', array( 'done', 'late', 'skip' ) === array_column( $test['offers'], 'verb' ) && true === $test['offers'][0]['value'] && array( 'min' => d( 6 ), 'max' => d( 7 ), 'value' => d( 7 ) ) === $test['offers'][1]['date'], json_encode( $test['offers'] ) );

echo "2. The red strip on a tank whose water has an open line\n";
$screen = Front_Desk::screen_from( $s, 511, $settings, d( 7 ) );
check( 'tank 511 says what was missed in its water', 'Missed in this water: Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To do' === ( $screen['tank']['missed'] ?? '' ), $screen['tank']['missed'] ?? '(none)' );
$other = Front_Desk::screen_from( $s, 512, $settings, d( 7 ) );
check( 'tank 512 (same water, no fish) says the same', ( $screen['tank']['missed'] ?? '' ) === ( $other['tank']['missed'] ?? null ) );
$clean = Front_Desk::screen_from( $s, 121, $settings, d( 7 ) );
check( 'a Clean Room tank carries no strip at all (no new key)', is_array( $clean['tank'] ) && ! array_key_exists( 'missed', $clean['tank'] ) );
check( 'the picker\'s list carries the box too', isset( Front_Desk::screen_from( $s, 0, $settings, d( 7 ) )['todoList']['missed']['items'] ) );

echo "3. The phone's act writes through the desk's writer\n";
$count  = count( $s->logs );
$ctx    = array(
	'store'    => $s,
	'settings' => $settings,
	'today'    => d( 7 ),
	'tank'     => null,
	'base'     => $base,
);
$s->clock = d( 7 ) . ' 20:00:00';
$result   = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'skip', 'id' => $test['id'], 'sig' => $test['sig'], 'reason' => 'kit empty' ) );
check( '"Not done: kit empty" on the copper reading is answered', 'Answered: Copper test of 12-05-26 — not done: kit empty.' === ( $result['message'] ?? '' ), json_encode( $result ) );
$rows = array_values( array_slice( $s->logs, $count, null, true ) );
check( '…one note row on Building 500, with its hidden marker, from the phone (source qr)', 1 === count( $rows ) && 'note' === $rows[0]['kind'] && 5 === (int) $rows[0]['building_id'] && 'qr' === (string) $rows[0]['source'] && null !== Missed::parse( (string) $rows[0]['note'] ), json_encode( $rows ) );
$after = phone_list( $s, d( 7 ) );
check( 'the line is gone from the phone\'s box and the desk\'s', 1 === (int) $after['phone']['missed']['count'] && 1 === (int) $after['room']['todo']['missed']['count'] );
check( '…and stands under "Answered lately" with its day', 1 === count( $after['phone']['missed']['answered'] ) && '12-07-26' === $after['phone']['missed']['answered'][0]['day'] && 0 === strpos( $after['phone']['missed']['answered'][0]['text'], 'Not done: kit empty (Copper test, due 12-05-26)' ), json_encode( $after['phone']['missed']['answered'] ) );
$again = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'skip', 'id' => $test['id'], 'sig' => $test['sig'], 'reason' => 'kit empty' ) );
check( 'the same answer again (a second phone): "no longer open", nothing written', 'That is no longer open — the list was redrawn.' === ( $again['error'] ?? '' ) && count( $s->logs ) === $count + 1, json_encode( $again ) );
$short = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'skip', 'id' => $run['id'], 'sig' => $run['sig'], 'reason' => 'no' ) );
check( 'a reason of two letters: "Why was it not done? A few words."', 'Why was it not done? A few words.' === ( $short['error'] ?? '' ) );
$stale = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'skip', 'id' => $run['id'], 'sig' => 'aaaaaaaaaaaa', 'reason' => 'pump down' ) );
check( 'a page drawn before the line changed: refused', 'That is no longer open — the list was redrawn.' === ( $stale['error'] ?? '' ) );
$back = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'off', 'row' => (string) $after['phone']['missed']['answered'][0]['id'] ) );
check( '"Take back" from the phone: open again', 'Taken back. It is open again.' === ( $back['message'] ?? '' ) && 2 === (int) phone_list( $s, d( 7 ) )['phone']['missed']['count'] );
$logged = Front_Desk::perform( 'missed', $ctx, array( 'verb' => 'done', 'id' => $run['id'], 'sig' => $run['sig'], 'amount' => '5.1', 'unit' => 'g' ) );
check( '"It was done on 12-06-26 — log it now" with 5.1 g: logged for 12-06-26', 0 === strpos( (string) ( $logged['message'] ?? '' ), 'Logged for 12-06-26' ), json_encode( $logged ) );
$last = end( $s->logs );
check( '…a real dose row dated 12-06-26 (noon), noted as logged late', 'dose' === $last['kind'] && Store::site_noon_utc( d( 6 ) ) === $last['logged_at'] && false !== strpos( (string) $last['note'], 'logged late 12-07-26' ), json_encode( $last ) );

$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-front-desk.php' );
check( 'the act needs no tank (its line names its water)', false !== strpos( $src, "array( 'undo', 'alias', self::MISSED_ACT )" ) );
check( 'a refused answer hands back the screen as it is now', false !== strpos( $src, "if ( self::MISSED_ACT === \$act || in_array( \$act, Log_Edit::ACTS, true ) ) {\n\t\t\t\t\$error['screen'] = self::screen_data( \$tankn );" ) );
check( 'the act goes through the one guard (Systems right + nonce) like every phone act', false !== strpos( $src, "public function ajax_act() {\n\t\tself::guard();" ) );

echo "4. A day with nothing missed: the phone gets nothing new\n";
$q = fresh();
group( $q, 511, 'Test Goby', 4, d( 1 ) );
perfect( $q, d( 1 ), d( 7 ) );
$y = phone_list( $q, d( 7 ) );
check( 'no "missed" in the phone\'s list at all', ! array_key_exists( 'missed', $y['phone'] ) );
check( 'no strip on the tank', ! array_key_exists( 'missed', Front_Desk::screen_from( $q, 511, $settings, d( 7 ) )['tank'] ) );
$off            = fresh();
$off->missed_off = true;
group( $off, 511, 'Test Goby', 4, d( 1 ) );
perfect( $off, d( 1 ), d( 7 ) );
$z = Front_Desk::todo_screen( $off->room( d( 7 ), $settings, $protocols )['todo'], $settings );
unset( $y['phone']['text'], $z['text'] );
check( 'the list is the one the store gives without the missed reads (0.46.38\'s), key for key', array_keys( $z ) === array_keys( $y['phone'] ), json_encode( array_diff( array_keys( $y['phone'] ), array_keys( $z ) ) ) );

fh_finish();
