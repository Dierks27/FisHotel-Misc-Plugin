<?php
/**
 * The words that a test run of 0.46.36 found unclear (0.46.37): "1 day
 * ago", groups counted as groups in the check-in answer, "lines to go"
 * (never fish), a short line named as short (never "nothing left"), the
 * QT start card's button on an order already in QT, and a refused change
 * on that card: the reason first, once, then how many groups.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/words-0-46-37-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$settings = Settings::get();
$root     = dirname( __DIR__ );

echo "1. \"Received 12-14-26 was 1 day ago\"\n";
$words = Tie::js_words();
check( 'the desk has the words for one day', isset( $words['qtAgo1'] ) && 'Received %s was 1 day ago. If QT started today, tick Start QT late.' === $words['qtAgo1'], $words['qtAgo1'] ?? null );
check( '…and uses them when the Received day was 1 day ago (never "1 days ago")', 1 === preg_match( '/1 === win\.ago \? fmt\(i18n\.qtAgo1/', (string) file_get_contents( $root . '/js/clean-room-admin.js' ) ) );

echo "2. Groups counted as groups in both places\n";
$result = array(
	'created'  => array(
		array( 'tank' => 511, 'splits' => array(), 'qt_event_id' => 1 ),
		array( 'tank' => 611, 'splits' => array( array( 'tank' => 621, 'qty' => 1 ) ), 'qt_event_id' => 2 ),
	),
	'skipped'  => 0,
	'errors'   => array(),
	'qt_start' => '2026-12-16',
	'today'    => '2026-12-15',
);
$text = Orders::check_in_message( $result );
check( '2 lines, one split into one more tank: "3 groups checked in …" and "… for these 3 groups"', 0 === strpos( $text, '3 groups checked in to Tank 511, 611.' ) && false !== strpos( $text, 'for these 3 groups.' ), $text );
check( 'nothing made: the words as before (0.46.38.1: "was already checked in", never read as a tank that already has fish)', 'Nothing to check in: every line with fish was already checked in.' === Orders::check_in_message( array( 'created' => array(), 'skipped' => 0, 'errors' => array() ) ) );

echo "3. Lines to go, a short line\n";
check( '"2 lines to go", "1 line to go" — never "2 to go"', '2 lines to go' === Unpack::left_text( 2 ) && '1 line to go' === Unpack::left_text( 1 ) );
check( 'none waiting, one short: "1 line short"; none at all: "nothing left to unpack"', '1 line short' === Unpack::left_text( 0, 1 ) && 'nothing left to unpack' === Unpack::left_text( 0, 0 ) );
$parts = array( array( 'tank' => 513, 'qty' => 2 ) );
check( 'the last waiting line went in, this line short: "2 of 4 in — 2 still to come", never "nothing left"', 'Line 2 Test Goby: 2 in Tank 513 · 2 of 4 in — 2 still to come' === Unpack::bag_message( 2, 'Test Goby', $parts, 0, 2, 4, 0, 1 ) );
check( '…another line short too: "· 1 line short" after it', 'Line 2 Test Goby: 2 in Tank 513 · 2 of 4 in — 2 still to come · 1 line short' === Unpack::bag_message( 2, 'Test Goby', $parts, 0, 2, 4, 0, 2 ) );
check( 'a full line while another is short: "· 1 line short"', 'Line 1 Yellow Tang: 2 in Tank 513 · 2 of 2 in · 1 line short' === Unpack::bag_message( 1, 'Yellow Tang', $parts, 0, 2, 2, 0, 1 ) );
check( 'lines still waiting: as before, in lines', 'Line 1 Yellow Tang: 2 in Tank 513 · 2 of 2 in · 3 lines to go' === Unpack::bag_message( 1, 'Yellow Tang', $parts, 0, 2, 2, 3, 0 ) );
$done = Unpack::done_text( array( 'ref' => '2026-46', 'received_date' => '2026-12-14' ), array( 'in' => 2, 'none' => 0, 'waiting' => 0, 'total' => 2 ), 0, 1 );
check( 'the order turns received all the same, said without "That was the last line", the short line named', 0 === strpos( $done, 'Fish order 2026-46 is received: 2 lines in, 0 did not come, 0 dead on arrival. Received 12-14-26. 1 line is short: its next bag can still go in.' ), $done );
check( '…with no short line: "That was the last line." as before', 0 === strpos( Unpack::done_text( array( 'ref' => '2026-46', 'received_date' => '2026-12-14' ), array( 'in' => 2, 'none' => 0, 'waiting' => 0, 'total' => 2 ), 0 ), 'That was the last line. Fish order 2026-46 is received:' ) );

// On the store: a short line left, its bag's answer.
$today = Replay::date_in_zone( time(), wp_timezone() );
$store = new Fake_Store( array( 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-46', 'status' => 'ordered', 'received_date' => $today ) ) );
$store->save_order_lines( $id, array( Orders::normalize_line( array( 'species' => 'Yellow Test Tang', 'qty_ordered' => 2, 'unit_price' => 10, 'worth' => 45 ) ), Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$bag   = static function ( $no, $qty, $tank ) use ( $store, $id, $today, $settings ) {
	$line = $store->order( $id )['lines'][ $no - 1 ];
	return Unpack_Bag::put( $store, $id, array( 'key' => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ), 'line_id' => (int) $line['id'], 'qty' => $qty, 'parts' => array( array( 'tank' => $tank, 'qty' => $qty ) ), 'seen' => Unpack::seen_token( $line, 0 ) ), array( 'actor_id' => 5 ), $today, $settings );
};
$a = $bag( 1, 2, 511 );
check( 'the first line in full: "1 line to go"', false !== strpos( $a['message'], '2 of 2 in · 1 line to go.' ), $a['message'] );
$b = $bag( 2, 2, 513 );
check( 'the last line, short: "2 of 4 in — 2 still to come", the order received (when, as before)', false !== strpos( $b['message'], '2 of 4 in — 2 still to come.' ) && false === strpos( $b['message'], 'nothing left' ) && true === $b['received'] && 'received' === $store->order( $id )['status'], $b['message'] );

echo "4. The QT start card's button\n";
$g = static function ( $checkin, $late = '' ) {
	return array( 'status' => 'in_qt', 'qty_live' => 2, 'checkin_date' => $checkin, 'qt_start_date' => '' !== $late ? $late : $checkin, 'qt_start_late' => '' !== $late, 'qt_start_override' => '' !== $late ? $late : null );
};
check( 'fish already in QT (Received before today): "Change QT start"', 'Change QT start' === Qt_Start::card( array( 'received_date' => '2026-12-14' ), array( 1 => $g( '2026-12-14' ) ), '2026-12-15' )['button'] );
check( 'fish that came in today: "Start QT late" (it fits)', 'Start QT late' === Qt_Start::card( array( 'received_date' => '2026-12-15' ), array( 1 => $g( '2026-12-15' ) ), '2026-12-15' )['button'] );
check( 'a late start: "Change"; mixed days: "Set for all"', 'Change' === Qt_Start::card( array( 'received_date' => '2026-12-14' ), array( 1 => $g( '2026-12-14', '2026-12-16' ) ), '2026-12-15' )['button'] && 'Set for all' === Qt_Start::card( array( 'received_date' => '2026-12-14' ), array( 1 => $g( '2026-12-14', '2026-12-16' ), 2 => $g( '2026-12-14' ) ), '2026-12-15' )['button'] );
check( 'the page prints the card\'s button words', false !== strpos( (string) file_get_contents( $root . '/views/order.php' ), "esc_html( (string) ( \$fh_qc['button'] ?? __( 'Start QT late', 'fishotel-misc-plugin' ) ) )" ) );

echo "5. A refused change on the card: the reason first, once, then the count\n";
$stays = array();
$refused = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$stays[ $i ]   = array( 'id' => $i, 'species' => 'Test Fish ' . $i, 'qty_live' => 1, 'tank_number' => 511, 'checkin_date' => '2026-12-11' );
	$refused[ $i ] = 'before';
}
$text = Qt_Start::order_message( array( 'set' => array(), 'same' => array(), 'refused' => $refused, 'stays' => $stays ), '2026-12-10', array( 'received_date' => '2026-12-11' ), '2026-12-15', $settings );
check( '"QT cannot start before the fish were received (12-11-26). 12 groups not changed." — no group named', 'QT cannot start before the fish were received (12-11-26). 12 groups not changed.' === $text, $text );
$text = Qt_Start::order_message( array( 'set' => array(), 'same' => array(), 'refused' => array( 1 => 'finished' ), 'stays' => $stays ), '2026-12-16', array( 'received_date' => '2026-12-11' ), '2026-12-15', $settings );
check( 'finished QT: the reason, then "1 group not changed."', 'These fish finished QT: their QT start is not changed. 1 group not changed.' === $text, $text );

echo "6. A cost reads as money\n";
check( 'Costing::money(): "$20.54", "$1,234.50", "-$5.00", the blank for none', '$20.54' === \FisHotel\Misc\Sections\Clean_Room\Costing::money( 20.54 ) && '$1,234.50' === \FisHotel\Misc\Sections\Clean_Room\Costing::money( 1234.5 ) && '-$5.00' === \FisHotel\Misc\Sections\Clean_Room\Costing::money( -5 ) && '—' === \FisHotel\Misc\Sections\Clean_Room\Costing::money( null ) );
$stays = (string) file_get_contents( $root . '/views/stays.php' );
check( 'Fish groups shows a group\'s cost as money ("$20.54 from a fish order"), its Edit box keeps the plain number', false !== strpos( $stays, "esc_html( Costing::money( \$fh_stay['landed_cost'] ) )" ) && false === strpos( $stays, "esc_html( number_format( (float) \$fh_stay['landed_cost'], 2 ) )" ) && false !== strpos( $stays, "number_format( (float) \$fh_stay['landed_cost'], 2, '.', '' )" ) );

echo "7. Fish groups → Edit → QT start: the server's limits and what empty means\n";
$stays = (string) file_get_contents( $root . '/views/stays.php' );
check( 'the date box: not before Received, at most 14 days after it (and 14 ahead of today), as the server checks', false !== strpos( $stays, 'name="qt_start_date"' ) && 1 === preg_match( '/name="qt_start_date"[\s\S]{0,200}?min="<\?php echo esc_attr\( \$fh_rcv \); \?>" max="<\?php echo esc_attr\( \$fh_qmax \); \?>"/', $stays ) && false !== strpos( $stays, 'min( Replay::add_days( $fh_rcv, Replay::QT_START_MAX_LATE ), Replay::add_days( (string) $today, Replay::QT_START_MAX_AHEAD ) )' ) );
check( '…a hint under it: "Empty = the Received day (12-11-26)."', false !== strpos( $stays, "__( 'Empty = the Received day (%s).', 'fishotel-misc-plugin' ), Dates::us( \$fh_rcv )" ) && isset( Tie::js_words()['qtEmpty'] ) );
check( '…and both follow the Received box typed beside it', 1 === preg_match( "/on\\('change', '\\.fh-cr-fields input\\[name=\"checkin_date\"\\]'[\\s\\S]{0,600}\\\$qt\\.attr\\(\\{ min: day, max:[\\s\\S]{0,200}qtEmpty/", (string) file_get_contents( $root . '/js/clean-room-admin.js' ) ) );

fh_finish();
