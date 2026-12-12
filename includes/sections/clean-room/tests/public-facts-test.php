<?php
/**
 * Public facts (pure) — what a fish page may say about a product's
 * quarantine: the exact keys at every level, nothing private in any
 * value, and the five states from the groups' records (released,
 * observation on a Coming Soon product only, in_quarantine, waiting,
 * mixed), the held fish, the 28-day floor on the SALE date (the cleared
 * date is the move into observation, about day 15), the stock check, the
 * sizes, the name-match group, and the Coming Soon moment and its 14-day
 * window. Then the stored answer read back (Clean_Room::public_facts()):
 * switched off, section off, a variation, an old pass, no query.
 *
 * "Today" is 11-28-26 in the site zone (America/Chicago). Every fish,
 * date and marker string is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/public-facts-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-public-facts.php';

use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Store;

$GLOBALS['fh_tz'] = new DateTimeZone( 'America/Chicago' );

/**
 * A UNIX time from a site-local 'Y-m-d H:i:s'.
 */
function fh_pf_ts( $local ) {
	return ( new DateTimeImmutable( $local, $GLOBALS['fh_tz'] ) )->getTimestamp();
}

/**
 * A hydrated-looking open group, released by default: checked in 10-30-26,
 * moved into observation 11-13-26, sale date 11-27-26, 3 alive. Its
 * private fields carry marker strings.
 */
function fh_pf_group( $id, array $over = array() ) {
	return array_merge(
		array(
			'id'              => $id,
			'product_id'      => 501,
			'species'         => 'Marker Species Moonlit Test Chromis',
			'status'          => 'cleared',
			'qty_arrived'     => 37,
			'qty_live'        => 3,
			'checkin_date'    => '2026-10-30',
			'cleared_date'    => '2026-11-13',
			'sale_ready_date' => '2026-11-27',
			'size_slug'       => null,
			'size_label'      => null,
			'tank_id'         => 2,
			'tank_number'     => 121,
			'tank_path'       => 'MARKER-BUILDING · L2 · Tank 121',
			'supplier'        => 'MARKER-SUPPLIER',
			'order_ref'       => 'MARKER-REF-77',
			'landed_cost'     => 41.37,
			'notes'           => 'MARKER-NOTE staff only',
		),
		$over
	);
}

/**
 * The move that cleared a group: Spa tank 1 → clean tank 2 at noon site time.
 */
function fh_pf_move( $day, $from = 1, $to = 2, array $over = array() ) {
	$utc = ( new DateTimeImmutable( $day . ' 12:00:00', $GLOBALS['fh_tz'] ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	return array_merge(
		array(
			'id'           => 0,
			'type'         => 'move',
			'qty'          => null,
			'from_tank_id' => $from,
			'to_tank_id'   => $to,
			'note'         => '',
			'event_at'     => $utc,
		),
		$over
	);
}

/**
 * build() with the defaults of a one-size fish, every group in clean water
 * (unless listed in 'qt'), moved on its cleared date, nothing held, the
 * stock = the free fish.
 */
function fh_pf_build( array $stays, array $opts = array() ) {
	$qt    = (array) ( $opts['qt'] ?? array() );
	$clean = array();
	$moves = array();
	$free  = 0;
	foreach ( $stays as $stay ) {
		if ( ! in_array( $stay['id'], $qt, true ) ) {
			$clean[] = $stay['id'];
		}
		$moves[ $stay['id'] ] = ! empty( $stay['cleared_date'] ) ? array( fh_pf_move( $stay['cleared_date'] ) ) : array();
		$free                += $stay['qty_live'] - (int) ( $opts['counts'][ $stay['id'] ]['qty'] ?? 0 );
	}
	return Public_Facts::build(
		array_merge(
			array(
				'today'     => '2026-11-28',
				'now'       => fh_pf_ts( '2026-11-28 12:00:00' ),
				'tz'        => $GLOBALS['fh_tz'],
				'moment'    => 0,
				'stays'     => $stays,
				'named'     => array(),
				'clean_ids' => $clean,
				'moves'     => $moves,
				'areas'     => array( 1 => 'spa', 2 => 'clean', 3 => 'clean', 4 => 'spa' ),
				'counts'    => array(),
				'reserve'   => true,
				'stock'     => array(
					'all'   => $free,
					'sizes' => array(),
				),
				'size_keys' => array(),
				'days'      => 28,
			),
			array_diff_key( $opts, array( 'qt' => 1 ) )
		)
	);
}

function fh_pf_state( array $built, $key = null ) {
	if ( ! is_array( $built['facts'] ) ) {
		return null;
	}
	return null === $key ? $built['facts']['all']['state'] : ( $built['facts']['sizes'][ $key ]['state'] ?? 'none' );
}

/* ------------------------------------------------------------------ */
echo "26. The exact keys at every level\n";

$built = fh_pf_build( array( fh_pf_group( 1 ) ) );
check_same( 'facts: all, sizes, unsized', array( 'all', 'sizes', 'unsized' ), array_keys( $built['facts'] ) );
check_same( 'an answer: the five keys of 3.3', array( 'state', 'checkin_from', 'checkin_to', 'release_from', 'release_to' ), array_keys( $built['facts']['all'] ) );
$sized = fh_pf_build(
	array( fh_pf_group( 1, array( 'size_slug' => '1-2', 'size_label' => '1–2"' ) ) ),
	array(
		'size_keys' => array( '1-2', '2-3' ),
		'stock'     => array(
			'all'   => 3,
			'sizes' => array( '1-2' => 3 ),
		),
	)
);
check_same( 'a size answer: the same five keys', array( 'state', 'checkin_from', 'checkin_to', 'release_from', 'release_to' ), array_keys( $sized['facts']['sizes']['1-2'] ) );
check_same( 'Public_Facts::answer() is the allow-list', Public_Facts::ANSWER_KEYS, array_keys( Public_Facts::answer( 'released', '2026-10-30', '2026-10-30', '2026-11-27', '2026-11-27' ) ) );
check_same( 'facts() drops a key that is not allowed, and a size key that is not [a-z0-9-]+', array( 'all', 'sizes', 'unsized' ), array_keys( Public_Facts::facts( array( 'state' => 'mixed', 'tank' => 'x' ), array( 'Bad Key' => array( 'state' => 'mixed' ), 'ok-1' => array( 'state' => 'mixed', 'qty_live' => 3 ) ), true ) ) );
$f = Public_Facts::facts( array( 'state' => 'mixed', 'tank' => 'x' ), array( 'Bad Key' => array( 'state' => 'mixed' ), 'ok-1' => array( 'state' => 'mixed', 'qty_live' => 3 ) ), 1 );
check_same( '… only ok-1 kept, with the five keys; unsized is true only for a real true', array( array( 'ok-1' ), Public_Facts::ANSWER_KEYS, false ), array( array_keys( $f['sizes'] ), array_keys( $f['sizes']['ok-1'] ), $f['unsized'] ) );
check_same( 'a dated state without all four dates is not kept dated', array( 'mixed', null ), array( Public_Facts::answer( 'released', '2026-10-30', null, '2026-11-27', '2026-11-27' )['state'], Public_Facts::answer( 'released', '2026-10-30', null, '2026-11-27', '2026-11-27' )['checkin_from'] ) );
check_same( 'dates are dropped on in_quarantine / waiting / mixed', array( 'state' => 'waiting', 'checkin_from' => null, 'checkin_to' => null, 'release_from' => null, 'release_to' => null ), Public_Facts::answer( 'waiting', '2026-10-30', '2026-10-30', '2026-11-27', '2026-11-27' ) );

/* ------------------------------------------------------------------ */
echo "27. No value is a number; no private string anywhere\n";

$walk = static function ( $value ) use ( &$walk ) {
	$out = array();
	if ( is_array( $value ) ) {
		foreach ( $value as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, $walk( $v ) );
		}
		return $out;
	}
	return array( $value );
};
$many = fh_pf_build(
	array(
		fh_pf_group( 1, array( 'size_slug' => '1-2', 'size_label' => '1–2"' ) ),
		fh_pf_group( 2, array( 'size_slug' => '2-3', 'size_label' => '2–3"', 'checkin_date' => '2026-10-20', 'cleared_date' => '2026-11-04', 'sale_ready_date' => '2026-11-20' ) ),
	),
	array(
		'size_keys' => array( '1-2', '2-3' ),
		'stock'     => array(
			'all'   => 6,
			'sizes' => array(
				'1-2' => 3,
				'2-3' => 3,
			),
		),
	)
);
$values = $walk( $many['facts'] );
$nums   = array_filter( $walk( $many['facts'] ), static function ( $v ) { return is_int( $v ) || is_float( $v ); } );
check_same( 'no value is a number', array(), array_values( $nums ) );
$text = json_encode( $many['facts'] );
$bad  = array();
foreach ( array( 'MARKER', 'Tank 121', '121', 'Moonlit', '37', '41.37', 'stay_id', 'qty_live', 'tank', 'supplier', 'reason', 'cleared', 'sale_ready', 'Spa', 'free' ) as $needle ) {
	if ( false !== stripos( $text, $needle ) ) {
		$bad[] = $needle;
	}
}
check_same( 'no tank, number, supplier, order ref, note, species, count, cleared date or reason in the answer', array(), $bad );
check( 'the two sizes are released with their own dates', 'released' === fh_pf_state( $many, '1-2' ) && '2026-11-20' === $many['facts']['sizes']['2-3']['release_to'] && '2026-11-20' === $many['facts']['all']['release_from'] && '2026-11-27' === $many['facts']['all']['release_to'], $text );

/* ------------------------------------------------------------------ */
echo "28. Released\n";

check_same( 'checked in 10-30-26, moved 11-13-26, sale date 11-27-26, stock covered: released with those two days', array( 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ), $built['facts']['all'] );
check( 'the cleared date is not in the answer', false === strpos( json_encode( $built['facts'] ), '2026-11-13' ) );

/* ------------------------------------------------------------------ */
echo "29. Held fish\n";

check_same( 'stock 2, live 3, held 3: not counted — no other group: null', null, fh_pf_build( array( fh_pf_group( 1 ) ), array( 'counts' => array( 1 => array( 'qty' => 3 ) ), 'stock' => array( 'all' => 2 ) ) )['facts'] );
check_same( 'stock 2, live 3, held 2: mixed (1 free fish cannot vouch for 2)', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'counts' => array( 1 => array( 'qty' => 2 ) ), 'stock' => array( 'all' => 2 ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "30. Dates, sale date passed / ahead\n";

$cases = array(
	'a cleared date after today'      => array( 'cleared_date' => '2026-11-30' ),
	'a cleared date before check-in'  => array( 'cleared_date' => '2026-10-29' ),
	'a sale date before cleared date' => array( 'cleared_date' => '2026-11-28', 'sale_ready_date' => '2026-11-27' ),
	'cleared with no date'            => array( 'cleared_date' => null ),
);
foreach ( $cases as $label => $over ) {
	// A sale date before the cleared date is a group that moved AFTER the day customers were told: it shows as in
	// the Spa (waiting: no box), never a box that appears on the move day (section 59).
	$passed = 'a sale date before cleared date' === $label ? 'waiting' : 'mixed';
	check_same( $label . ', sale date passed: ' . $passed, $passed, fh_pf_state( fh_pf_build( array( fh_pf_group( 1, $over ) ) ) ) );
	$ahead = array_merge( $over, array( 'sale_ready_date' => '2026-12-05' ) );
	check_same( $label . ', sale date ahead (12-05-26): waiting', 'waiting', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, $ahead ) ) ) ) );
}
$two = fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'cleared_date' => '2026-10-29' ) ) ) );
check_same( 'one such group beside a good one: mixed, all dates null', array( 'state' => 'mixed', 'checkin_from' => null, 'checkin_to' => null, 'release_from' => null, 'release_to' => null ), $two['facts']['all'] );
check_same( 'the same beside a good one, sale date ahead: waiting', 'waiting', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'cleared_date' => '2026-10-29', 'sale_ready_date' => '2026-12-05' ) ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "31. The floor: the SALE date at least 28 days after check-in\n";

check_same( 'sale date = check-in + 27: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-31', 'sale_ready_date' => '2026-11-27' ) ) ) ) ) );
check_same( 'sale date = check-in + 28: released', 'released', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-30', 'sale_ready_date' => '2026-11-27' ) ) ) ) ) );
check_same( 'cleared on day 15, sale date on check-in + 28 (the normal record): released', 'released', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-30', 'cleared_date' => '2026-11-13', 'sale_ready_date' => '2026-11-27' ) ) ) ) ) );
check_same( 'cleared on the check-in day: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'cleared_date' => '2026-10-30' ) ) ) ) ) );
check_same( '… with the sale date ahead: waiting', 'waiting', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'cleared_date' => '2026-10-30', 'sale_ready_date' => '2026-12-05' ) ) ) ) ) );
check_same( 'check-in not known: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '' ) ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "32. Moved back\n";

$back = static function ( $sale, $cleared = '2026-11-13' ) {
	$stay = fh_pf_group( 1, array( 'sale_ready_date' => $sale, 'cleared_date' => $cleared ) );
	return Public_Facts::build(
		array(
			'today'     => '2026-11-28',
			'now'       => fh_pf_ts( '2026-11-28 12:00:00' ),
			'tz'        => $GLOBALS['fh_tz'],
			'stays'     => array( $stay ),
			'clean_ids' => array( 1 ),
			'moves'     => array( 1 => array( fh_pf_move( '2026-11-13', 1, 2 ), fh_pf_move( '2026-11-16', 2, 4 ), fh_pf_move( '2026-11-18', 4, 3 ) ) ),
			'areas'     => array( 1 => 'spa', 2 => 'clean', 3 => 'clean', 4 => 'spa' ),
			'reserve'   => true,
			'stock'     => array( 'all' => 3 ),
			'days'      => 28,
		)
	);
};
check_same( 'cleared, to the Spa, back to clean water, sale date passed: mixed', 'mixed', fh_pf_state( $back( '2026-11-27' ) ) );
check_same( '… sale date ahead: waiting', 'waiting', fh_pf_state( $back( '2026-12-05' ) ) );
check_same( 'the same group with a later cleared date typed by hand (11-19-26): judged from that date — released', 'released', fh_pf_state( $back( '2026-11-27', '2026-11-19' ) ) );
check( 'a split of part of the group to the Spa leaves the group where it was', Public_Facts::stayed_clean( '2026-11-13', array( fh_pf_move( '2026-11-13' ), fh_pf_move( '2026-11-15', 2, 4, array( 'qty' => 1, 'note' => 'split to #9' ) ) ), array( 1 => 'spa', 2 => 'clean', 4 => 'spa' ), $GLOBALS['fh_tz'] ) );
check( 'a move between two QT tanks on the cleared day, before the move into clean water, does not count', Public_Facts::stayed_clean( '2026-11-13', array( fh_pf_move( '2026-11-13', 1, 4, array( 'event_at' => '2026-11-13 14:00:00' ) ), fh_pf_move( '2026-11-13', 4, 2, array( 'event_at' => '2026-11-13 20:00:00' ) ) ), array( 1 => 'spa', 2 => 'clean', 4 => 'spa' ), $GLOBALS['fh_tz'] ) );
check( 'a temporary tank: the area the move carries wins', ! Public_Facts::stayed_clean( '2026-11-13', array( fh_pf_move( '2026-11-13' ), fh_pf_move( '2026-11-15', 2, 9, array( 'to_area' => 'spa' ) ) ), array( 1 => 'spa', 2 => 'clean', 9 => 'temp' ), $GLOBALS['fh_tz'] ) );

/* ------------------------------------------------------------------ */
echo "33. In quarantine\n";

check_same( 'every counted group out of clean water: in_quarantine', 'in_quarantine', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2 ) ), array( 'qt' => array( 1, 2 ) ) ) ) );
check_same( '… also with stock above the count', 'in_quarantine', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'qt' => array( 1 ), 'stock' => array( 'all' => 99 ) ) ) ) );
check_same( '… stock not counted', 'in_quarantine', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'qt' => array( 1 ), 'stock' => array( 'all' => null ) ) ) ) );
check_same( '… the status word "cleared"', 'in_quarantine', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'status' => 'cleared' ) ) ), array( 'qt' => array( 1 ) ) ) ) );
check_same( '… a sale date ahead', 'in_quarantine', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'sale_ready_date' => '2026-12-05' ) ) ), array( 'qt' => array( 1 ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "34. Released + Spa, same size\n";

$r_q = fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'checkin_date' => '2026-11-20', 'cleared_date' => null, 'status' => 'in_qt', 'sale_ready_date' => null ) ) ), array( 'qt' => array( 2 ), 'stock' => array( 'all' => 3 ) ) );
check_same( 'the released group\'s free fish cover the stock: released, its dates only', array( 'released', '2026-10-30', '2026-11-27' ), array( fh_pf_state( $r_q ), $r_q['facts']['all']['checkin_to'], $r_q['facts']['all']['release_to'] ) );
check_same( 'they do not: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'checkin_date' => '2026-11-20', 'cleared_date' => null, 'status' => 'in_qt', 'sale_ready_date' => null ) ) ), array( 'qt' => array( 2 ), 'stock' => array( 'all' => 4 ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "35. Stock and the Reserve tick\n";

check_same( 'shop stock 5, free fish 3: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'stock' => array( 'all' => 5 ) ) ) ) );
check_same( 'stock not counted: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'stock' => array( 'all' => null ) ) ) ) );
check_same( 'Reserve off: no released', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'reserve' => false ) ) ) );
$cs_off = fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-05' ) ) ), array( 'reserve' => false, 'moment' => fh_pf_ts( '2026-12-05 09:00:00' ) ) );
check_same( 'Reserve off: no observation', 'waiting', fh_pf_state( $cs_off ) );

/* ------------------------------------------------------------------ */
echo "36. Two released groups\n";

$rr = fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'checkin_date' => '2026-10-20', 'cleared_date' => '2026-11-03', 'sale_ready_date' => '2026-11-18' ) ) ) );
check_same( 'different days: _from the earlier, _to the later', array( 'released', '2026-10-20', '2026-10-30', '2026-11-18', '2026-11-27' ), array_values( $rr['facts']['all'] ) );
check_same( 'one with no check-in: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1 ), fh_pf_group( 2, array( 'checkin_date' => '' ) ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "37. Sizes\n";

$s = fh_pf_build(
	array(
		fh_pf_group( 1, array( 'size_slug' => 's', 'size_label' => 'Small', 'qty_live' => 2 ) ),
		fh_pf_group( 2, array( 'size_slug' => 'm', 'size_label' => 'Medium', 'qty_live' => 4 ) ),
	),
	array(
		'size_keys' => array( 's', 'm', 'l' ),
		'stock'     => array(
			'all'   => 6,
			'sizes' => array(
				's' => 6,
				'm' => 6,
				'l' => 6,
			),
		),
	)
);
check_same( 'a size with no group of its own gets no entry', array( 's', 'm' ), array_keys( $s['facts']['sizes'] ) );
check_same( 'stock on the parent, 6; S has 2 free, M has 4: neither is released (each size against its own free fish)', array( 'mixed', 'mixed' ), array( fh_pf_state( $s, 's' ), fh_pf_state( $s, 'm' ) ) );
check_same( '… and the whole product, 6 against 6: released', 'released', fh_pf_state( $s ) );
check( 'a one-size product has no sizes and is never unsized', array() === $built['facts']['sizes'] && false === $built['facts']['unsized'] );

/* ------------------------------------------------------------------ */
echo "38. Unsized\n";

$u = fh_pf_build(
	array( fh_pf_group( 1, array( 'size_slug' => 's' ) ), fh_pf_group( 2, array( 'size_slug' => null ) ), fh_pf_group( 3, array( 'size_slug' => 'xl' ) ) ),
	array( 'size_keys' => array( 's', 'm' ), 'stock' => array( 'all' => 9, 'sizes' => array( 's' => 3 ) ) )
);
check_same( 'a group with no size, or a size no variation has: unsized true; those keys not in sizes', array( true, array( 's' ) ), array( $u['facts']['unsized'], array_keys( $u['facts']['sizes'] ) ) );

/* ------------------------------------------------------------------ */
echo "39. A group with the product's name and no product\n";

$named = static function ( $sale ) {
	return fh_pf_build(
		array( fh_pf_group( 1 ) ),
		array(
			'named'     => array( fh_pf_group( 2, array( 'product_id' => null, 'sale_ready_date' => $sale ) ) ),
			'clean_ids' => array( 1, 2 ),
			'moves'     => array(
				1 => array( fh_pf_move( '2026-11-13' ) ),
				2 => array( fh_pf_move( '2026-11-13' ) ),
			),
			'stock'     => array( 'all' => 6 ), // The shop counts the named group's fish too.
		)
	);
};
check_same( 'in clean water, sale date passed: every answer of the product is mixed', 'mixed', fh_pf_state( $named( '2026-11-27' ) ) );
check_same( 'with its sale date ahead: waiting', 'waiting', fh_pf_state( $named( '2026-12-05' ) ) );

/* ------------------------------------------------------------------ */
echo "40. Closed groups, no group\n";

check_same( 'a closed group is not counted: the product has no counted group — null', null, fh_pf_build( array( fh_pf_group( 1, array( 'status' => 'closed' ) ) ) )['facts'] );
check_same( 'no group at all: null', null, fh_pf_build( array() )['facts'] );
$lots = array();
for ( $i = 1; $i <= 201; $i++ ) {
	$lots[] = fh_pf_group( $i );
}
check_same( 'more than 200 open groups: null', null, fh_pf_build( $lots )['facts'] );

/* ------------------------------------------------------------------ */
echo "51. Coming Soon: observation\n";

$obs_group = fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-05' ) );
$m0900     = fh_pf_ts( '2026-12-05 09:00:00' );
$obs       = fh_pf_build( array( $obs_group ), array( 'moment' => $m0900 ) );
check_same( 'moment 12-05-26 09:00; checked in 11-07-26, moved 11-21-26, sale date 12-05-26: observation', array( 'state' => 'observation', 'checkin_from' => '2026-11-07', 'checkin_to' => '2026-11-07', 'release_from' => '2026-12-05', 'release_to' => '2026-12-05' ), $obs['facts']['all'] );
check_same( 'the same with no Coming Soon: waiting', 'waiting', fh_pf_state( fh_pf_build( array( $obs_group ) ) ) );
check_same( 'observation only on a Coming Soon product: a moment that passed is no Coming Soon', 'waiting', fh_pf_state( fh_pf_build( array( $obs_group ), array( 'moment' => fh_pf_ts( '2026-11-27 09:00:00' ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "52. The 14-day window\n";

$no_sale = fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => null ) );
check_same( 'moment 12-13-26 (15 days ahead): waiting', 'waiting', fh_pf_state( fh_pf_build( array( $no_sale ), array( 'moment' => fh_pf_ts( '2026-12-13 09:00:00' ) ) ) ) );
check_same( 'moment 12-12-26 (14 days): observation', 'observation', fh_pf_state( fh_pf_build( array( $no_sale ), array( 'moment' => fh_pf_ts( '2026-12-12 09:00:00' ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "53. Coming Soon and a group not moved into observation\n";

check_same( 'moment ahead, the group still in a QT tank: in_quarantine', 'in_quarantine', fh_pf_state( fh_pf_build( array( $obs_group ), array( 'moment' => $m0900, 'qt' => array( 1 ) ) ) ) );
check_same( '… with another group in clean water: waiting', 'waiting', fh_pf_state( fh_pf_build( array( $obs_group, fh_pf_group( 2, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-05' ) ) ), array( 'moment' => $m0900, 'qt' => array( 1 ) ) ) ) );
check_same( 'moved into observation but its cleared date unknown, sale date ahead: waiting', 'waiting', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => null, 'sale_ready_date' => '2026-12-05' ) ) ), array( 'moment' => $m0900 ) ) ) );
check_same( 'the same with the sale date passed and no Coming Soon: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-07', 'cleared_date' => null, 'sale_ready_date' => '2026-11-27' ) ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "54. Sale date ahead, short of 28 days\n";

$short = fh_pf_group( 1, array( 'checkin_date' => '2026-11-14', 'cleared_date' => '2026-11-27', 'sale_ready_date' => '2026-12-05' ) );
check_same( 'without Coming Soon: waiting', 'waiting', fh_pf_state( fh_pf_build( array( $short ) ) ) );
check_same( 'with Coming Soon (12-05-26): waiting', 'waiting', fh_pf_state( fh_pf_build( array( $short ), array( 'moment' => $m0900 ) ) ) );

/* ------------------------------------------------------------------ */
echo "55. No sale date, no Coming Soon\n";

check_same( 'checked in 11-09-26 (19 days ago): waiting', 'waiting', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-09', 'cleared_date' => '2026-11-23', 'sale_ready_date' => null ) ) ) ) ) );
check_same( 'checked in 10-31-26 (28 days ago): mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-31', 'cleared_date' => '2026-11-14', 'sale_ready_date' => null ) ) ) ) ) );
check_same( 'check-in unknown: mixed', 'mixed', fh_pf_state( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '', 'sale_ready_date' => null ) ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "56. The moment, not the day\n";

$at = static function ( array $over, $moment, $now = '2026-11-28 12:00:00', $today = '2026-11-28' ) {
	return fh_pf_build( array( fh_pf_group( 1, array_merge( array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21' ), $over ) ) ), array( 'moment' => $moment, 'now' => fh_pf_ts( $now ), 'today' => $today ) );
};
$o = $at( array( 'sale_ready_date' => '2026-12-05' ), $m0900 );
check_same( 'sale date 12-05-26: observation, release 12-05-26', array( 'observation', '2026-12-05' ), array( fh_pf_state( $o ), $o['facts']['all']['release_to'] ) );
check_same( 'sale date 12-06-26: waiting', 'waiting', fh_pf_state( $at( array( 'sale_ready_date' => '2026-12-06' ), $m0900 ) ) );
$o = $at( array( 'sale_ready_date' => null ), $m0900 );
check_same( 'no sale date, check-in 11-07-26: observation, release 12-05-26 (the moment stands in)', array( 'observation', '2026-12-05' ), array( fh_pf_state( $o ), $o['facts']['all']['release_to'] ) );
check_same( 'no sale date, check-in 11-10-26 (the moment < check-in + 28): waiting', 'waiting', fh_pf_state( $at( array( 'sale_ready_date' => null, 'checkin_date' => '2026-11-10', 'cleared_date' => '2026-11-24' ), $m0900 ) ) );
check_same( 'moment 12-20-26: waiting', 'waiting', fh_pf_state( $at( array( 'sale_ready_date' => null ), fh_pf_ts( '2026-12-20 09:00:00' ) ) ) );
$o = $at( array( 'sale_ready_date' => '2026-12-05' ), $m0900, '2026-12-05 08:00:00', '2026-12-05' );
check_same( 'at 12-05-26 08:00 (the moment still ahead, today is the release day): observation', array( 'observation', '2026-12-05' ), array( fh_pf_state( $o ), $o['facts']['all']['release_to'] ) );
$o = $at( array( 'sale_ready_date' => '2026-12-05' ), $m0900, '2026-12-05 09:00:01', '2026-12-05' );
check_same( 're-worked at 09:00:01 (the moment passed): released, release 12-05-26', array( 'released', '2026-11-07', '2026-12-05' ), array( fh_pf_state( $o ), $o['facts']['all']['checkin_from'], $o['facts']['all']['release_to'] ) );

/* ------------------------------------------------------------------ */
echo "57. Released beside not released yet, no Coming Soon\n";

$rp = static function ( $stock ) {
	return fh_pf_build(
		array( fh_pf_group( 1, array( 'qty_live' => 2 ) ), fh_pf_group( 2, array( 'qty_live' => 3, 'checkin_date' => '2026-11-14', 'cleared_date' => '2026-11-27', 'sale_ready_date' => '2026-12-12' ) ) ),
		array( 'stock' => array( 'all' => $stock ) )
	);
};
$one = $rp( 2 );
check_same( 'stock 2: released, the released group\'s dates', array( 'released', '2026-10-30', '2026-11-27' ), array( fh_pf_state( $one ), $one['facts']['all']['checkin_to'], $one['facts']['all']['release_to'] ) );
check_same( 'stock 3: waiting', 'waiting', fh_pf_state( $rp( 3 ) ) );

/* ------------------------------------------------------------------ */
echo "58. Paid orders take the ready group first (the real Reserve code)\n";

$ready_g = array( 'id' => 11, 'qty_live' => 2, 'sale_ready' => true, 'sale_ready_date' => '2026-11-27', 'checkin_date' => '2026-10-30' );
$later_g = array( 'id' => 12, 'qty_live' => 3, 'sale_ready' => false, 'sale_ready_date' => '2026-12-12', 'checkin_date' => '2026-10-20' );
check_same( 'a paid order for 2, a ready clean group (2 free) and a not-yet-ready clean group (3 free, checked in earlier): both fish from the ready one', array( 11 => 2 ), Reserve::assign( 2, array( $later_g, $ready_g ), array() ) );
check_same( 'an order for 3: the ready group\'s 2 first, then 1 from the other', array( 11 => 2, 12 => 1 ), Reserve::assign( 3, array( $later_g, $ready_g ), array() ) );
check_same( '… with 1 of the ready group held already: its 1 free fish first', array( 11 => 1, 12 => 1 ), Reserve::assign( 2, array( $later_g, $ready_g ), array( 11 => array( 'qty' => 1 ) ) ) );

/* ------------------------------------------------------------------ */
echo "3.7. What the product's Clean Room box says\n";

$opts = array( 'on' => true, 'tz' => $GLOBALS['fh_tz'], 'now' => fh_pf_ts( '2026-11-28 12:00:00' ), 'days' => 28 );
check_same( 'released', 'Fish page: real dates (received 10-30-26, ready to ship 11-27-26).', Public_Facts::admin_line( $built, $opts ) );
check_same( 'released, two sizes', 'Fish page: real dates for 1–2" and 2–3".', Public_Facts::admin_line( $many, $opts ) );
check_same( 'observation', 'Fish page: Coming Soon panel says "In Observation", received 11-07-26, countdown ends 12-05-26 9:00 AM.', Public_Facts::admin_line( $obs, $opts ) );
check_same( 'Coming Soon and the sale date on different days', 'Fish page: the usual Coming Soon panel (no "In Observation"), because the Coming Soon countdown ends 12-05-26 but this group\'s Ready to ship day is 12-08-26. Press Coming Soon on the Fish groups tab to move it. Until you do, the shop starts selling it when the countdown ends, before its Ready to ship day.', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-08' ) ) ), array( 'moment' => $m0900 ) ), $opts ) );
check_same( 'buyable, not released, Coming Soon off', 'Fish page: no quarantine box: this fish can be bought but is not ready to ship yet (Ready to ship day 12-08-26). Coming Soon is off.', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-08' ) ) ) ), $opts ) );
$p_size = fh_pf_build(
	array( fh_pf_group( 1, array( 'size_slug' => '1-2', 'size_label' => '1–2"' ) ), fh_pf_group( 2, array( 'size_slug' => '2-3', 'size_label' => '2–3"', 'checkin_date' => '2026-11-20', 'cleared_date' => '2026-11-27', 'sale_ready_date' => '2026-12-20' ) ) ),
	array( 'size_keys' => array( '1-2', '2-3' ), 'stock' => array( 'all' => 6, 'sizes' => array( '1-2' => 3, '2-3' => 3 ) ) )
);
check_same( 'a size not released', 'Fish page: no quarantine box, because 2–3" is not ready to ship yet (Ready to ship day 12-20-26).', Public_Facts::admin_line( $p_size, $opts ) );
check_same( 'short of 28 days', 'Fish page: the usual box (Quarantine Complete, no dates), because the Ready to ship day 11-27-26 is fewer than 28 days after Received (11-02-26).', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-11-02', 'cleared_date' => '2026-11-16', 'sale_ready_date' => '2026-11-27' ) ) ) ), $opts ) );
check_same( 'no sale date, 28 days or more', 'Fish page: the usual box (Quarantine Complete, no dates), because no Ready to ship day is set and the fish were received 28 days ago or more.', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1, array( 'checkin_date' => '2026-10-31', 'cleared_date' => '2026-11-14', 'sale_ready_date' => null ) ) ) ), $opts ) );
check_same( 'every fish in a QT tank', 'Fish page: no quarantine box: its unsold fish are still in QT (a Spa tank).', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'qt' => array( 1 ) ) ), $opts ) );
check_same( 'stock above', 'Fish page: the usual box (Quarantine Complete, no dates), because the shop\'s stock is more than the unsold fish in clean tanks.', Public_Facts::admin_line( fh_pf_build( array( fh_pf_group( 1 ) ), array( 'stock' => array( 'all' => 5 ) ) ), $opts ) );
check_contains( 'switched off: says so, and what it would show', 'is off (Systems → Settings). Switched on: real dates (received 10-30-26, ready to ship 11-27-26).', Public_Facts::admin_line( $built, array_merge( $opts, array( 'on' => false ) ) ) );
check_same( 'switched off, a Coming Soon fish: "as it is today", and "Coming Soon" keeps its capital', 'Fish page: as it is today, because "Show real quarantine dates on fish pages" is off (Systems → Settings). Switched on: Coming Soon panel says "In Observation", received 11-07-26, countdown ends 12-05-26 9:00 AM.', Public_Facts::admin_line( $obs, array_merge( $opts, array( 'on' => false ) ) ) );
$after = fh_pf_build( array( fh_pf_group( 1, array( 'sale_ready_date' => '2026-12-08', 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21' ) ) ), array( 'now' => fh_pf_ts( '2026-12-06 12:00:00' ), 'today' => '2026-12-06', 'moment' => fh_pf_ts( '2026-12-05 09:00:00' ) ) );
check_contains( 'for 14 days after a past moment: "were on different days"', 'The Coming Soon countdown ended 12-05-26 but this group\'s Ready to ship day was 12-08-26.', Public_Facts::admin_line( $after, array_merge( $opts, array( 'now' => fh_pf_ts( '2026-12-06 12:00:00' ), 'past_moment' => fh_pf_ts( '2026-12-05 09:00:00' ) ) ) ) );
check( '… not after 14 days', false === strpos( Public_Facts::admin_line( $after, array_merge( $opts, array( 'now' => fh_pf_ts( '2026-12-20 12:00:00' ), 'past_moment' => fh_pf_ts( '2026-12-05 09:00:00' ) ) ) ), 'were on different days' ) );
check_same( 'the release moment in the owner\'s words', 'Sat 12-05-26 9:00 AM', Public_Facts::moment_words( $m0900, $GLOBALS['fh_tz'] ) );

/* ------------------------------------------------------------------ */
echo "59. The day a group moves into the Clean Room never shows on the fish page\n";

// The owner keeps the Clean Room day to the staff. A fish page that changed ON that day (a box appearing, the
// Coming Soon panel switching to "In Observation", an invoice line's planned day changing) would give the day
// away to anyone who looks every day. What a customer sees, day by day, for a group that moved LATE (after the
// day customers were told) must be the same whatever day it moved.
$pf_seen = static function ( $built ) {
	$facts = $built['facts'];
	if ( ! is_array( $facts ) ) {
		return 'usual box';
	}
	$a = $facts['all'];
	switch ( $a['state'] ) {
		case 'released':
			return 'box ' . $a['checkin_to'] . ' ' . $a['release_to'];
		case 'observation':
			return 'In Observation ' . $a['release_to'];
		case 'mixed':
			return 'usual box';
	}
	return 'no box'; // in_quarantine, waiting: the theme prints no box and no cart pill (FisHotel_QT_Record::plan()).
};
$pf_day = static function ( array $base, $move, $today, $moment = 0 ) {
	$moved = strcmp( $today, $move ) >= 0;
	$g     = fh_pf_group( 1, array_merge( $base, $moved ? array( 'status' => 'cleared', 'cleared_date' => $move ) : array( 'status' => 'in_qt', 'cleared_date' => null ) ) );
	return fh_pf_build( array( $g ), array( 'today' => $today, 'now' => fh_pf_ts( $today . ' 12:00:00' ), 'moment' => $moment, 'qt' => $moved ? array() : array( 1 ) ) );
};
$pf_days = static function ( $from, $to ) {
	$out = array();
	for ( $d = $from; strcmp( $d, $to ) <= 0; $d = Public_Facts::add_days( $d, 1 ) ) {
		$out[] = $d;
	}
	return $out;
};
$pf_walk = static function ( array $base, $move, array $days, $moment = 0 ) use ( $pf_seen, $pf_day ) {
	$out = array();
	foreach ( $days as $t ) {
		$out[ $t ] = $pf_seen( $pf_day( $base, $move, $t, $moment ) );
	}
	return $out;
};

// a. A ready-to-ship day set (11-20-26), the move late.
$late_rd = array( 'checkin_date' => '2026-10-20', 'sale_ready_date' => '2026-11-20' );
$days    = $pf_days( '2026-11-15', '2026-12-04' );
$w22     = $pf_walk( $late_rd, '2026-11-22', $days );
check_same( 'ready day 11-20-26 passed in the Spa, moved 11-22: no box the day before the move AND the day of it', array( 'no box', 'no box' ), array( $w22['2026-11-21'], $w22['2026-11-22'] ) );
check_same( '… moved 11-25 or 11-28 instead: the same page every day', array( $w22, $w22 ), array( $pf_walk( $late_rd, '2026-11-25', $days ), $pf_walk( $late_rd, '2026-11-28', $days ) ) );
$w_on = $pf_walk( $late_rd, '2026-11-12', $days );
check_same( 'control: moved on time (11-12): the box with its dates comes on the ready day itself, a day customers already read', array( 'no box', 'box 2026-10-20 2026-11-20' ), array( $w_on['2026-11-19'], $w_on['2026-11-20'] ) );
$moved = $pf_day( $late_rd, '2026-11-22', '2026-11-28' );
check_same( 'the late move\'s answer: waiting (no box, no cart pill)', 'waiting', fh_pf_state( $moved ) );
check_contains( 'the staff line says why and what to do', 'set a new Ready to ship day on or after 11-22-26', Public_Facts::admin_line( $moved, array( 'on' => true, 'tz' => $GLOBALS['fh_tz'], 'now' => fh_pf_ts( '2026-11-28 12:00:00' ), 'days' => 28 ) ) );

// b. No ready-to-ship day, the move after the 28 days.
$late_no = array( 'checkin_date' => '2026-10-20', 'sale_ready_date' => null );
$w20     = $pf_walk( $late_no, '2026-11-20', $days );
check_same( 'no ready day, 28 days up on 11-17, moved 11-20: no box before or on the move', array( 'no box', 'no box' ), array( $w20['2026-11-19'], $w20['2026-11-20'] ) );
check_same( '… moved 11-24 or 11-27 instead: the same page every day', array( $w20, $w20 ), array( $pf_walk( $late_no, '2026-11-24', $days ), $pf_walk( $late_no, '2026-11-27', $days ) ) );
$w_no = $pf_walk( $late_no, '2026-11-03', $days );
check_same( 'control: no ready day, moved on time (11-03): the usual box from day 28 (11-17), a day worked out from Received', array( 'no box', 'usual box' ), array( $pf_walk( $late_no, '2026-11-03', array( '2026-11-16' ) )['2026-11-16'], $w_no['2026-11-17'] ) );
check_same( 'the edge: moved ON day 28 (11-17) or the day before: the usual box from day 28 — the move day is day 28 itself, a day customers can work out', array( 'usual box', 'no box', 'usual box' ), array( $pf_walk( $late_no, '2026-11-17', array( '2026-11-17' ) )['2026-11-17'], $pf_walk( $late_no, '2026-11-16', array( '2026-11-16' ) )['2026-11-16'], $pf_walk( $late_no, '2026-11-16', array( '2026-11-17' ) )['2026-11-17'] ) );
check_contains( 'the staff line for it', 'set a Ready to ship day on or after 11-24-26', Public_Facts::admin_line( $pf_day( $late_no, '2026-11-24', '2026-11-28' ), array( 'on' => true, 'tz' => $GLOBALS['fh_tz'], 'now' => fh_pf_ts( '2026-11-28 12:00:00' ), 'days' => 28 ) ) );

// c. Coming Soon: the countdown ends 12-10-26 09:00 (its 14-day window opens 11-26).
$m1210 = fh_pf_ts( '2026-12-10 09:00:00' );
$cs    = array( 'checkin_date' => '2026-11-01', 'sale_ready_date' => null );
$cdays = $pf_days( '2026-11-20', '2026-12-09' );
$w27   = $pf_walk( $cs, '2026-11-27', $cdays, $m1210 );
check_same( 'moved 11-27, after the window opened: the panel never switches to "In Observation" (it would on the move day)', array(), array_values( array_filter( $w27, static function ( $v ) { return 0 === strpos( $v, 'In Observation' ); } ) ) );
check_same( '… moved 11-30 or 12-03 instead: the same panel every day', array( $w27, $w27 ), array( $pf_walk( $cs, '2026-11-30', $cdays, $m1210 ), $pf_walk( $cs, '2026-12-03', $cdays, $m1210 ) ) );
$w_cs = $pf_walk( $cs, '2026-11-15', $cdays, $m1210 );
check_same( 'control: moved 11-15 (before the window): "In Observation" from 11-26, the day the 14-day window opens', array( 'no box', 'In Observation 2026-12-10' ), array( $w_cs['2026-11-25'], $w_cs['2026-11-26'] ) );
check_same( 'control: moved on the day the window opens (11-26): "In Observation" that day', 'In Observation 2026-12-10', $pf_walk( $cs, '2026-11-26', array( '2026-11-26' ), $m1210 )['2026-11-26'] );
check_contains( 'the staff line for the late Coming Soon move', 'moved into the Clean Room on 11-27-26, after the 14 days before the countdown ends began', Public_Facts::admin_line( $pf_day( $cs, '2026-11-27', '2026-11-28', $m1210 ), array( 'on' => true, 'tz' => $GLOBALS['fh_tz'], 'now' => fh_pf_ts( '2026-11-28 12:00:00' ), 'days' => 28 ) ) );

// d. The same Coming Soon group on an invoice line (Line_Dates::group()): its Finished QT day must not change on the move day either.
$ld_walk = static function ( $move, array $days ) {
	$out = array();
	foreach ( $days as $t ) {
		$moved = strcmp( $t, $move ) >= 0;
		$one   = \FisHotel\Misc\Sections\Clean_Room\Line_Dates::group(
			array( 'status' => $moved ? 'cleared' : 'in_qt', 'checkin_date' => '2026-11-01', 'cleared_date' => $moved ? $move : null, 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-11-29', 'qty_live' => 2 ),
			array( 'today' => $t, 'days' => 28, 'clean' => $moved, 'stayed' => $moved, 'relaid' => false, 'cs' => true, 'moment_day' => '2026-12-10', 'window_end' => Public_Facts::add_days( $t, 14 ) )
		);
		$out[ $t ] = is_array( $one ) ? ( $one['released'] ?? $one['ready_planned'] ) : null;
	}
	return $out;
};
$l27 = $ld_walk( '2026-11-27', $cdays );
check_same( 'an invoice line of it, moved 11-27: Finished QT 11-29 (planned) before and after the move', array( '2026-11-29', '2026-11-29' ), array( $l27['2026-11-26'], $l27['2026-11-27'] ) );
check_same( '… moved 11-30 or 12-03: the same day every day', array( $l27, $l27 ), array( $ld_walk( '2026-11-30', $cdays ), $ld_walk( '2026-12-03', $cdays ) ) );

/* ------------------------------------------------------------------ */
echo "42. The old facts are unchanged\n";

$old = Store::facts_from_stays( array( array_merge( fh_pf_group( 1 ), array( 'sale_ready' => true, 'day' => 30, 'sale_date_source' => 'own' ) ) ) );
check_same( 'fishotel_cleanroom_product_facts() keeps its shape', array( 'live_total', 'ready_total', 'in_qt', 'cleared', 'next' ), array_keys( $old ) );
check_same( '… its rows too (with "ready": the one rule, day come AND in a Clean Room tank)', array( 'stay_id', 'qty_live', 'checkin_date', 'cleared_date', 'sale_ready_date', 'sale_date_source', 'sale_ready', 'ready', 'day', 'tank' ), array_keys( $old['cleared'][0] ) );

fh_finish();
