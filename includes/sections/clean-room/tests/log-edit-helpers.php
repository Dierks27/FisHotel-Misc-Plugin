<?php
/**
 * What the tests of 0.46.44 share (a dose logged on the day it was done, an
 * entry of the tank log corrected): the owner's schedule stored as Settings
 * stores it, his week of two Spa buildings, and the presses of the desk and
 * the phone. Needs wp-stubs.php first. All days are on the tests' own clock.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;

// Helper, not a test: the CI job runs every tests/*.php with php.
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/shelf-helpers.php'; // Its schedules and three invented medications, the page drawn and read.

// 14 Day CM as the shop runs it: a copper test every 4 days, the first fluke dose on the first Wednesday, the second 6 days after it.
$le_steps = array();
$le_seen  = null;
foreach ( Protocol::templates()['14 Day CM'] as $le_step ) {
	if ( Protocol::is_copper_test( $le_step ) ) {
		$le_step['every'] = 4;
	}
	if ( 'dose' === $le_step['kind'] && Protocol::medication_key( $le_step['label'] ) === $fk ) {
		$le_step['rule'] = null === $le_seen ? array( 'type' => 'weekday', 'weekday' => 3 ) : array( 'type' => 'after', 'days' => 6, 'step' => $le_seen );
		$le_seen         = null === $le_seen ? $le_step['label'] : $le_seen;
	}
	$le_steps[] = $le_step;
}
$le_test = Protocol::normalize( array_merge( $le_steps, array( Protocol::step( 'Testaway', 'dose', 5, 0, null, 'any', '' ) ) ) );
$le_two  = Protocol::normalize( array_merge( $le_steps, array( Protocol::step( 'Testaway + Dropaway', 'dose', 15, 0, null, 'any', '' ), Protocol::step( 'Dropaway + Kanamycin', 'dose', 15, 0, null, 'any', '' ), Protocol::step( 'Carbon out', 'dose', 15, 0, null, 'any', '' ) ) ) );
Settings::save_protocols(
	array(
		'default'   => '14 Day CM',
		'templates' => array_merge( $protocols['templates'], array( '14 Day CM' => Protocol::normalize( $le_steps ), '14 Day CF' => Protocol::templates()['14 Day CF'], 'With Testaway' => $le_test, 'With two' => $le_two ) ),
	)
);
$protocols = Settings::protocols();

/** The building's schedule by its template's name. */
function le_schedule( $s, $bid, $name ) {
	$s->buildings[ $bid ]['schedule'] = $name;
}

function le_dose( $s, $bid, $med, $amount, $unit, $day, $entered = '' ) {
	$entered = '' !== $entered ? $entered : $day;
	return $s->log_building( $bid, array( 'kind' => 'dose', 'value' => $amount, 'note' => Protocol::dose_text( $med, $amount, $unit ), 'logged_at' => Store::site_noon_utc( $day ), 'created_at' => Store::site_noon_utc( $entered ) ) );
}

/**
 * The owner's week: QT start 12-16-26 in both Spa buildings, everything done
 * but the second fluke dose, due 12-29 (the first went in on 12-23).
 */
function le_week( $schedule = '' ) {
	global $fk;
	$s = new Shelf_Store();
	update_option( Missed::OPTION, array( 'since' => '2026-12-01' ) );
	$qt = '2026-12-16';
	foreach ( array( 5 => 521, 6 => 621 ) as $b => $tank ) {
		if ( '' !== $schedule ) {
			le_schedule( $s, $b, $schedule );
		}
		$s->clock = $qt . ' 18:00:00';
		group( $s, $tank, 'Test Goby', 4, $qt );
		for ( $n = 0; $n <= 13; $n++ ) {
			$day      = \FisHotel\Misc\Sections\Clean_Room\Replay::add_days( $qt, $n );
			$s->clock = $day . ' 18:00:00';
			if ( $n < 2 ) {
				cu_dose( $s, $b, $day );
			}
			if ( in_array( $n, array( 1, 5, 9, 13 ), true ) ) {
				cu_read( $s, $b, $day );
			}
			if ( 1 === $n % 2 && $n <= 11 ) {
				metro( $s, $b, $day );
			}
			if ( 7 === $n ) {
				le_dose( $s, $b, $fk, 2, 'g', $day );
			}
		}
	}
	return $s;
}

/** The desk's list with everything on it, as the tab draws it. */
function le_list( $s, $today, $phone = false ) {
	global $settings, $protocols;
	$s->clock = $s->clock && 0 === strpos( $s->clock, $today ) ? $s->clock : $today . ' 18:00:00';
	$room     = $s->room( $today, $settings, $protocols );
	$list     = Admin_Temp::desk_doses( $s, Front_Desk::todo_screen( $room['todo'], $settings ), $today, $settings );
	return Log_Edit::dress( $s, $list, isset( $room['todo']['missed'] ) ? (array) $room['todo']['missed'] : array(), $today, $settings, $phone );
}
function le_block( $s, $today, $water, $phone = false ) {
	foreach ( le_list( $s, $today, $phone )['blocks'] as $block ) {
		if ( $water === ( 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'] ) ) {
			return $block;
		}
	}
	return null;
}
function le_item( $s, $today, $water, $label, $phone = false ) {
	foreach ( (array) le_block( $s, $today, $water, $phone )['items'] as $item ) {
		if ( $label === $item['label'] ) {
			return $item;
		}
	}
	return null;
}

/** A press on the desk at noon of a day (or a time of it), as its forms post it. */
function le_post( $s, $today, array $raw ) {
	if ( ! $s->clock || 0 !== strpos( $s->clock, $today ) ) {
		$s->clock = $today . ' 18:00:00';
	}
	return shelf_post( $s, $today, $raw );
}
/** "Done on another day?" of a line. */
function le_late_line( $s, $today, $water, $label, $day = '', array $more = array() ) {
	$block = le_block( $s, $today, $water );
	$item  = le_item( $s, $today, $water, $label );
	$raw   = array( 'act' => 'log_late', 'what' => 'line', 'key' => $item['key'], 'day' => '' !== $day ? $day : $item['another']['day'], 'amounts' => array(), 'units' => array() ) + array_map( 'strval', array_intersect_key( $block['late'], array_flip( array( 'scope', 'building', 'tank', 'water' ) ) ) );
	foreach ( $item['another']['boxes'] as $box ) {
		$raw['amounts'][ $box['med'] ] = $box['amount'];
		$raw['units'][ $box['med'] ]   = $box['unit'];
	}
	return le_post( $s, $today, array_merge( $raw, $more ) );
}
/** "Log a dose or reading from an earlier day" of a block. */
function le_late( $s, $today, $water, $what, $day, array $more = array() ) {
	$raw = array( 'act' => 'log_late', 'what' => $what, 'day' => $day, 'water' => $water, 'scope' => 'b' === $water[0] ? 'system' : 'tank', 'building' => 'b' === $water[0] ? substr( $water, 1 ) : '0', 'tank' => 's' === $water[0] ? '901' : '0' );
	return le_post( $s, $today, array_merge( $raw, $more ) );
}
/** A change of an entry as it stands now. */
function le_change( $s, $today, $act, $id, array $more = array() ) {
	$row = $s->logs[ $id ] ?? array( 'id' => $id );
	$kind = isset( $s->logs[ $id ] ) ? Log_Edit::kind_of( $row ) : '';
	$raw = array( 'act' => $act, 'id' => (string) $id, 'sig' => Log_Edit::sig( $row ) );
	if ( 'log_edit' === $act && '' !== $kind ) {
		$amount      = Log_Edit::amount_of( $row, \FisHotel\Misc\Sections\Clean_Room\Medications::current() );
		$raw['day']  = Log_Edit::day_of( $row );
		$raw        += null !== $amount ? array( 'amount' => (string) $amount[0], 'unit' => $amount[1] ) : array();
		$raw        += 'copper' === $kind ? array( 'value' => (string) $row['value'] ) : array();
		$raw        += 'note' === $kind ? array( 'note' => (string) $row['note'] ) : array();
	}
	return le_post( $s, $today, array_merge( $raw, $more ) );
}
/** The bath day a group reads now ('' = as planned). */
function le_bath( $s, $today, $stay = 1 ) {
	global $settings, $protocols;
	return (string) ( Missed::for_request( $s, $today, $settings, $protocols )['moves'][ $stay ]['now'] ?? '' );
}
function le_red( $s, $today, $water = 'b5' ) {
	global $settings, $protocols;
	return count( Missed::items_of( Missed::for_request( $s, $today, $settings, $protocols ), $water ) );
}
/** What every screen reads of a building on a day, as one value to compare. */
function le_state( $s, $today, $water = 'b5' ) {
	global $settings, $protocols;
	$s->clock = Store::site_noon_utc( $today );
	$m        = Missed::for_request( $s, $today, $settings, $protocols );
	$block    = null;
	foreach ( $s->room( $today, $settings, $protocols )['todo']['blocks'] as $one ) {
		if ( $water === ( 'temp' === $one['type'] ? 's' . $one['setup_id'] : 'b' . $one['building_id'] ) ) {
			$block = $one;
		}
	}
	$out = array( 'red' => texts( $m ), 'moves' => $m['moves'], 'shift' => $m['shift'], 'held' => $m['held'], 'finished' => $m['finished'], 'todo' => array() );
	foreach ( $block ? $block['items'] : array() as $item ) {
		$out['todo'][] = array( $item['label'], $item['done'], $item['note'], $item['dose'] );
	}
	$out['moved']  = $block['moved'] ?? null;
	$out['copper'] = $block ? array( $block['copper']['value'], $block['copper']['logged_at'], $block['copper']['state'], $block['flag'] ) : null;
	return $out;
}
/** A press on the phone, the act alone (its guard is WordPress's). */
function le_phone( $s, $today, array $raw, $tank = 0 ) {
	global $settings;
	$s->clock = $today . ' 18:00:00';
	return Front_Desk::perform( $raw['act'], array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tank' => $tank ? $s->tank_by_number( $tank ) : null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), $raw );
}
function le_last( $s ) {
	return $s->logs[ max( array_keys( $s->logs ) ) ];
}
