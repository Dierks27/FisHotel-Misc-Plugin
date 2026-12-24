<?php
/**
 * The QT runs before the count (0.46.42): the pure parts. The marker and
 * its reader; what a row of presses says — what runs, since when it is
 * known in each water, what a Stop, a change and a take back do to it —;
 * the hidden note of a group and what it does to its events; which lines
 * stand in which water; the member names in an answer; the index and what
 * an absent one costs. And, read from the source: the code of stock,
 * prices, costs, Stats, reservations, the customers' dates and pages never
 * names it, and it never names theirs.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Tie;

/* ------------------------------------------------------------------ */
echo "1. The marker\n";

$set  = array( 'b12' => array( 'tick' => true, 'qt' => '2027-01-04' ), 's40' => array( 'tick' => false, 'qt' => '2027-01-05' ) );
$note = 'QT runs from 01-04-27' . Early_Qt::marker( 'run', 41, 3, '2027-01-02', $set );
check_same( 'a run', 'QT runs from 01-04-27 · earlyqt:run|o41|3|2027-01-02|b12t2027-01-04,s40l2027-01-05', $note );
check_same( 'read back', array( 'verb' => 'run', 'order' => 41, 'gen' => 3, 'received' => '2027-01-02', 'set' => $set, 'of' => 0 ), Early_Qt::parse( $note ) );
check_same( 'the sentence alone', 'QT runs from 01-04-27', Early_Qt::strip( $note ) );
check_same( 'stop and off', array( 'stop', 4, 'off', 5, 4 ), array( Early_Qt::parse( Early_Qt::marker( 'stop', 41, 4 ) )['verb'], Early_Qt::parse( Early_Qt::marker( 'stop', 41, 4 ) )['gen'], Early_Qt::parse( Early_Qt::marker( 'off', 41, 5, '', array(), 4 ) )['verb'], 5, Early_Qt::parse( Early_Qt::marker( 'off', 41, 5, '', array(), 4 ) )['of'] ) );
$broken = array( 'plain note', ' · earlyqt:run|o41|3|2027-01-02', ' · earlyqt:run|o0|3|2027-01-02|b12t2027-01-04', ' · earlyqt:run|o41|3|2027-01-02|b12x2027-01-04', ' · earlyqt:run|o41|3|2027-02-30|b12t2027-01-04', ' · earlyqt:run|o41|3|2027-01-02|b12t2027-13-04', ' · earlyqt:stop|o41', ' · earlyqt:off|o41|5|x', ' · earlyqt:go|o41|5', ' · missed:off|#12' );
check( 'a broken one is an ordinary note, shown as it is', array() === array_filter( array_map( array( Early_Qt::class, 'parse' ), $broken ) ) && $broken === array_map( array( Early_Qt::class, 'strip' ), $broken ) );
check( 'neither this marker nor the missed answers\' reads the other', null === Missed::parse( $note ) && null === Early_Qt::parse( 'x' . Missed::marker_off( 12 ) ) );

/* ------------------------------------------------------------------ */
echo "2. What a row of presses says\n";

/** Rows of presses: [ day, verb, set or press taken back ]. */
function pr_rows( array $presses ) {
	$rows = array();
	foreach ( $presses as $i => $p ) {
		$set = array();
		foreach ( 'run' === $p[1] ? $p[2] : array() as $water => $qt ) {
			$set[ $water ] = array( 'tick' => true, 'qt' => $qt );
		}
		$rows[] = array( 'id' => 10 + $i, 'note' => 'words' . Early_Qt::marker( $p[1], 7, $i + 1, '2027-01-02', $set, 'off' === $p[1] ? $p[2] : 0 ), 'created_at' => $p[0] . ' 18:00:00' );
	}
	return $rows;
}
/** water => "QT start / first known / known". */
function pr_said( array $presses ) {
	$state = Early_Qt::states( pr_rows( $presses ), 'UTC' )[7];
	return $state['run'] ? array_map( static function ( $w ) { return $w['qt'] . ' ' . substr( $w['first'], 5 ) . ' ' . substr( $w['known'], 5 ); }, $state['set'] ) : ( $state['stopped'] ? 'stopped' : 'none' );
}
$start = array( '2027-01-02', 'run', array( 'b6' => '2027-01-04' ) );
check_same( 'a start', array( 'b6' => '2027-01-04 01-02 01-02' ), pr_said( array( $start ) ) );
check_same( 'the day changed on 01-05: known since then on that day', array( 'b6' => '2027-01-06 01-02 01-05' ), pr_said( array( $start, array( '2027-01-05', 'run', array( 'b6' => '2027-01-06' ) ) ) ) );
check_same( 'the same day saved with another building beside it: only the new one is new', array( 'b6' => '2027-01-04 01-02 01-02', 'b5' => '2027-01-04 01-05 01-05' ), pr_said( array( $start, array( '2027-01-05', 'run', array( 'b6' => '2027-01-04', 'b5' => '2027-01-04' ) ) ) ) );
check_same( 'stopped', 'stopped', pr_said( array( $start, array( '2027-01-05', 'stop', 0 ) ) ) );
check_same( 'the Stop taken back the same day: as if it never was', array( 'b6' => '2027-01-04 01-02 01-02' ), pr_said( array( $start, array( '2027-01-05', 'stop', 0 ), array( '2027-01-05', 'off', 2 ) ) ) );
check_same( 'taken back days later: known again from that day (nothing was asked in between)', array( 'b6' => '2027-01-04 01-08 01-08' ), pr_said( array( $start, array( '2027-01-05', 'stop', 0 ), array( '2027-01-08', 'off', 2 ) ) ) );
check_same( 'a change taken back: the day before it, changed again that day', array( 'b6' => '2027-01-04 01-02 01-07' ), pr_said( array( $start, array( '2027-01-05', 'run', array( 'b6' => '2027-01-06' ) ), array( '2027-01-07', 'off', 2 ) ) ) );
check_same( 'the first start taken back: nothing runs', 'none', pr_said( array( $start, array( '2027-01-02', 'off', 1 ) ) ) );
check_same( 'to another building and back days later', array( 'b6' => '2027-01-04 01-09 01-09' ), pr_said( array( $start, array( '2027-01-05', 'run', array( 'b5' => '2027-01-04' ) ), array( '2027-01-09', 'run', array( 'b6' => '2027-01-04' ) ) ) ) );
$rows = pr_rows( array( $start, array( '2027-01-05', 'stop', 0 ) ) );
check_same( 'whatever order the rows come in, and a press written on two waters counts once', 'stopped', Early_Qt::states( array( $rows[1], $rows[0], array( 'id' => 12 ) + $rows[1] ), 'UTC' )[7]['stopped'] ? 'stopped' : '' );
check( 'the site\'s day, not UTC\'s', '2027-01-02' === Early_Qt::states( array( array( 'id' => 1, 'created_at' => '2027-01-03 04:00:00' ) + $rows[0] ), 'America/Chicago' )[7]['set']['b6']['first'] );

/* ------------------------------------------------------------------ */
echo "3. The note of a group\n";

$text = Early_Qt::note_for( 41, 'b12', array( 'first' => '2027-01-02', 'known' => '2027-01-03', 'qt' => '2027-01-04' ) );
check_same( 'written', 'early_qt:o41b12|2027-01-02|2027-01-03|2027-01-04', $text );
check_same( 'read', array( 'member' => 'o41b12', 'order' => 41, 'water' => 'b12', 'first' => '2027-01-02', 'known' => '2027-01-03', 'qt' => '2027-01-04' ), Early_Qt::group_note( $text ) );
check( 'nothing else is one', null === Early_Qt::group_note( 'early_qt:o41b12|2027-01-02' ) && null === Early_Qt::group_note( ' ' . $text ) && null === Early_Qt::group_note( 'qt_start:2027-01-04' ) );
check( 'typed by hand it is a plain note', ' ' . $text === Tie::typed_note( $text ) );
$e = static function ( $id, $stay, $type, $qty, $to, $at, $made, $note = '' ) {
	return array( 'id' => $id, 'stay_id' => $stay, 'type' => $type, 'qty' => $qty, 'from_tank_id' => null, 'to_tank_id' => $to, 'from_setup_id' => null, 'to_setup_id' => null, 'note' => $note, 'event_at' => $at, 'created_at' => $made );
};
$events = array(
	$e( 1, 3, 'arrival', 4, 11, '2027-01-02 18:00:00', '2027-01-10 15:00:00' ),
	$e( 2, 3, 'note', null, null, '2027-01-10 15:00:00', '2027-01-10 15:00:00', 'qt_start:2027-01-04' ),
	$e( 3, 3, 'move', null, 21, '2027-01-02 18:00:00', '2027-01-10 15:00:00' ),
	$e( 4, 3, 'note', null, null, '2027-01-10 15:00:00', '2027-01-10 15:00:00', $text ),
	$e( 5, 3, 'move', null, 22, '2027-01-12 15:00:00', '2027-01-12 15:00:00' ),
	$e( 6, 8, 'arrival', 2, 11, '2027-01-02 18:00:00', '2027-01-10 15:00:00' ),
);
list( $known, $notes ) = Early_Qt::known_events( $events );
check( 'what the check-in wrote was known since 01-02, in the tank its part went to; what came later stays', array( '2027-01-02', '2027-01-02', '2027-01-02', '2027-01-12', '2027-01-10' ) === array_map( static function ( $x ) { return substr( $x['created_at'], 0, 10 ); }, $known ) && 21 === $known[0]['to_tank_id'] && array( 3 ) === array_keys( $notes ) );
$plain = array_values( array_diff_key( $events, array( 3 => 1 ) ) );
check( 'no such note: the events as they are', array( $plain, array() ) === Early_Qt::known_events( $plain ) );
check_same( 'an answer names them', array( 'o41b12' => '2027-01-07', 345 => '2027-01-06' ), Missed::members( 'o41b12,345@2027-01-06,o41,ob12,o0b1', '2027-01-07' ) );

/* ------------------------------------------------------------------ */
echo "4. Which fish stand in which water\n";

$s     = new Lines_Store();
$tanks = $s->tanks();
$order = array( 41 => array( 'id' => 41, 'ref' => '2027-A1', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => '2027-01-02' ) );
$line  = static function ( $id, $name, $qty, $tank = null, $more = array() ) use ( $s ) {
	return $more + array( 'id' => $id, 'species' => $name, 'qty_ordered' => $qty, 'qty_received' => null, 'stay_id' => null, 'tank_id' => $tank ? tank_id( $s, $tank ) : null );
};
$state = static function ( array $set ) {
	$out = array();
	foreach ( $set as $water => $tick ) {
		$out[ $water ] = array( 'tick' => $tick, 'qt' => '2027-01-04', 'first' => '2027-01-02', 'known' => '2027-01-02' );
	}
	return array( 41 => array( 'run' => true, 'received' => '2027-01-02', 'set' => $out ) );
};
$who = static function ( array $states, array $lines, $plans = array(), $emptied = array() ) use ( $order, $tanks ) {
	$out = array();
	foreach ( Early_Qt::stand_ins( $states, $order, array( 41 => $lines ), $plans, $emptied, $tanks, '2027-01-06' ) as $one ) {
		$out[ $one['water'] ] = implode( ', ', $one['names'] ) . ' ' . $one['ordered'] . ( $one['loose'] ? ' loose' : '' ) . ( $one['named'] ? ' in ' . implode( ', ', $one['named'] ) : '' );
	}
	return $out;
};
$goby = $line( 88, 'Test Goby', 10 );
$blen = $line( 89, 'Test Blenny', 6, 511 );
check_same( 'one building ticked: every fish named', array( 'b6' => 'Test Goby 10 loose' ), $who( $state( array( 'b6' => true ) ), array( $goby ) ) );
check_same( 'both ticked: the fish with no tank are in one of them, so none is named, nor a part of them', array( 'b5' => ' 0 loose in 511', 'b6' => ' 0 loose' ), $who( $state( array( 'b5' => true, 'b6' => true ) ), array( $goby, $blen ) ) );
check_same( 'a tank on a line: its water only', array( 'b5' => 'Test Blenny 6 in 511', 'b6' => 'Test Goby 10 loose' ), $who( $state( array( 'b5' => false, 'b6' => true ) ), array( $goby, $blen ) ) );
check_same( 'a tank outside the record: where the record says', array( 'b6' => 'Test Blenny 6 loose' ), $who( $state( array( 'b6' => true ) ), array( $blen ) ) );
check_same( 'a Split plan over two buildings: its part in each', array( 'b5' => 'Test Goby 6 in 512', 'b6' => 'Test Goby 4 in 611' ), $who( $state( array( 'b5' => false, 'b6' => false ) ), array( $goby ), array( 88 => array( array( 'qty' => 6, 'tank_id' => tank_id( $s, 512 ) ), array( 'qty' => 4, 'tank_id' => tank_id( $s, 611 ) ) ) ) ) );
check_same( 'counted, or "did not come": not waiting', array( 'b6' => 'Test Goby 10 loose' ), $who( $state( array( 'b6' => true ) ), array( $goby, $line( 90, 'Test Wrasse', 4, null, array( 'stay_id' => 7 ) ), $line( 91, 'Test Dart', 4, null, array( 'qty_received' => 0 ) ) ) ) );
check_same( 'its group emptied by an Undo: waiting again', array( 'b6' => 'Test Wrasse 4 loose' ), $who( $state( array( 'b6' => true ) ), array( $line( 90, 'Test Wrasse', 4, null, array( 'stay_id' => 7 ) ) ), array(), array( 90 => 7 ) ) );
check_same( 'all counted: nobody', array(), $who( $state( array( 'b6' => true ) ), array( $line( 90, 'Test Wrasse', 4, null, array( 'stay_id' => 7 ) ) ) ) );
check_same( 'a building that is gone: nobody there', array(), $who( $state( array( 'b77' => true ) ), array( $goby ) ) );
$one = Early_Qt::stand_ins( $state( array( 'b6' => true ) ), $order, array( 41 => array( $goby ) ), array(), array(), $tanks, '2027-01-06' )[0];
check( 'an id no group has, the QT day a group would have, and no number of fish anywhere in its words', $one['id'] < 0 && 3 === $one['day'] && 0 === preg_match( '/\b\d+ (?:fish|groups?|×)/', implode( ' ', array_filter( Early_Qt::line( $one ), 'is_string' ) ) ) );
check_same( 'before its QT start it waits', array( true, -1 ), array( Early_Qt::on( $one, '2027-01-02' )['qt_waiting'], Early_Qt::on( $one, '2027-01-02' )['day'] ) );

/* ------------------------------------------------------------------ */
echo "5. The index\n";

delete_option( Early_Qt::OPTION );
Early_Qt::keep_index( 41, array( 9, 10 ) );
check( 'kept with every page\'s options, so a site without it asks nothing', array( 41 => array( 9, 10 ) ) === Early_Qt::index() && true === $GLOBALS['fh_autoload'][ Early_Qt::OPTION ] );
Early_Qt::keep_index( 41, array() );
check( 'the last order gone: no option left', ! array_key_exists( Early_Qt::OPTION, $GLOBALS['fh_options'] ) && '' === Early_Qt::stamp( $s ) );
update_option( Early_Qt::OPTION, 'rubbish' );
check( 'rubbish in it: nothing', array() === Early_Qt::index() );
delete_option( Early_Qt::OPTION );

/* ------------------------------------------------------------------ */
echo "6. What never knows of it, and what it never names\n";

$dir  = dirname( __DIR__ ) . '/';
$code = static function ( $file ) {
	$out = '';
	foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) {
		$out .= is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : ( is_array( $token ) ? $token[1] : $token );
	}
	return $out;
};
$quiet = array_merge( glob( $dir . 'class-public-*.php' ), glob( $dir . 'class-line-dates*.php' ), glob( $dir . 'class-reserve*.php' ), glob( $dir . 'class-loss-stock*.php' ), glob( $dir . 'class-stats*.php' ), glob( $dir . 'class-*-past-due.php' ), array_map( static function ( $n ) use ( $dir ) { return $dir . 'class-' . $n . '.php'; }, array( 'past-due', 'costing', 'box-shares', 'shop-price', 'board-lines', 'feeding', 'ship-lines', 'holds', 'workbook', 'import', 'no-product', 'sizes', 'species', 'identify' ) ) );
$names = array();
foreach ( $quiet as $file ) {
	if ( preg_match( '/Early_Qt|early_qt|earlyqt|NOTE_EARLY|\[\s*\'early\'/', $code( $file ) ) ) {
		$names[] = basename( $file );
	}
}
check( count( $quiet ) . ' files of stock, prices, costs, Stats, reservations and the customers\' pages do not name it', count( $quiet ) > 20 && ! $names, implode( ', ', $names ) );
$own = $code( $dir . 'class-early-qt.php' ) . $code( $dir . 'class-early-qt-order.php' );
check( 'it names no shop code and writes no group, line, order, cost or memory but its hidden note', ! preg_match( '/\bwc_|WC_|woocommerce|update_post_meta|wp_update_post|Loss_Stock|Shop_Price|Costing|Splits::(?:remember|forget|keep)|update_order_fields|save_order|update_line|set_line|create_stay|update_stay|insert_order_line|\$wpdb/', $own ) && 1 === substr_count( $own, 'record_event(' ) );
preg_match_all( '/->(log_\w+|\w*(?:save|update|insert|delete|record|set)_\w+)\(/', $own, $writes );
check_same( 'what it writes with', array( 'log_building', 'log_tank', 'record_event' ), array_values( array_unique( array_merge( array(), ...array( ( static function ( $w ) { sort( $w ); return $w; } )( array_unique( $writes[1] ) ) ) ) ) ) );

fh_finish();
