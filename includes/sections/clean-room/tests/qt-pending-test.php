<?php
/**
 * The fish order page's Save keeps "Start QT late" (0.46.38).
 *
 * Until 0.46.38 the tick and its day went with "Check in received fish"
 * only: a Save said "Fish order saved." and leaving the page then asked
 * "Leave site? Changes you made may not be saved." — rightly, the choice
 * was not kept. Now a Save posts the control's state whenever the control
 * is on the page and the choice is kept per order until the fish are
 * checked in (Qt_Start::PENDING_OPTION, order id → day, not autoloaded):
 *   - ticked with a day the check-in would take for the Received date
 *     being saved: kept; the page draws the tick from it next time;
 *   - ticked with a day the check-in would refuse, or no day: the order is
 *     saved, the choice is not kept (an older one is forgotten) and the
 *     Save says why, with the check-in's own words;
 *   - unticked: forgotten;
 *   - a Save without the control's fields (an old cached script): nothing.
 * A check-in that created groups forgets it, and so does deleting the
 * order. It does not lapse when its day is over.
 *
 * Every supplier, fish and order here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-pending-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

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
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
function qp_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return qp_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return qp_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return qp_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$received = Replay::add_days( $today, -2 ); // Received two days ago, not checked in yet ("no time to count fish").
$late     = Replay::add_days( $today, 1 );
$GLOBALS['fh_current_user'] = 1;

/** A store with one order of two lines, received and not checked in. */
function qp_store() {
	global $received;
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Test Goby' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-61', 'supplier' => 'Reef Supply Co', 'status' => 'received', 'received_date' => $received ) ) ); // No Spa building and no Tank typed: since 0.46.42 a Save that knows where the fish are also runs their QT (early-qt-order-test.php); without, it keeps the choice as it always did.
	$store->save_order_lines(
		$id,
		array(
			Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) ),
			Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 3, 'qty_received' => 3, 'unit_price' => 4, 'worth' => 20, 'per_box' => 6 ) ),
		)
	);
	return array( $store, $id );
}

/** The order's Save as the page posts it: header, lines — and the Start QT late fields when given. */
function qp_save( Fake_Store $store, $id, array $extra = array(), array $header = array() ) {
	global $today;
	$order = $store->order( $id );
	$lines = array();
	foreach ( $order['lines'] as $line ) {
		$lines[] = array(
			'id'           => (int) $line['id'],
			'species'      => (string) $line['species'],
			'qty_ordered'  => (string) $line['qty_ordered'],
			'qty_received' => (string) $line['qty_received'],
			'unit_price'   => (string) $line['unit_price'],
			'worth'        => (string) $line['worth'],
			'per_box'      => (string) $line['per_box'],
			'tank_id'      => (string) $line['tank_id'],
		);
	}
	$raw = array_merge(
		array(
			'ref'           => (string) $order['ref'],
			'supplier'      => (string) $order['supplier'],
			'status'        => (string) $order['status'],
			'received_date' => (string) $order['received_date'],
			'building_id'   => (string) $order['building_id'],
			'cost_mode'     => (string) $order['cost_mode'],
			'lines'         => $lines,
		),
		$header,
		$extra
	);
	return Admin_Workbook::save_order( $store, $raw, $id, $today );
}

/** The order page, drawn. */
function qp_page( Fake_Store $store, $id ) {
	global $today, $settings;
	$_GET['order'] = (string) $id;
	ob_start();
	Admin_Workbook::render(
		'arrivals',
		array(
			'store'        => $store,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
			'labels_url'   => '',
		)
	);
	unset( $_GET['order'] );
	return (string) ob_get_clean();
}

/** The Start QT late control as drawn: [ticked, day] — null when it is not on the page. */
function qp_control( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$x    = new DOMXPath( $dom );
	$tick = $x->query( '//input[contains(concat(" ", normalize-space(@class), " "), " fh-cr-qtlate-tick ")]' )->item( 0 );
	$date = $x->query( '//input[contains(concat(" ", normalize-space(@class), " "), " fh-cr-qtlate-date ")]' )->item( 0 );
	if ( ! $tick || ! $date ) {
		return null;
	}
	return array( $tick->hasAttribute( 'checked' ), (string) $date->getAttribute( 'value' ) );
}

/* ------------------------------------------------------------------ */
echo "1. The helpers: keep, read, forget; an order that is gone is dropped; a day that is over is not\n";

delete_option( Qt_Start::PENDING_OPTION );
check( 'nothing kept: ""', '' === Qt_Start::pending_day( 7 ) );
Qt_Start::keep_pending( 7, '2026-12-20' );
Qt_Start::keep_pending( 8, '2026-12-21' );
check( 'kept per order', '2026-12-20' === Qt_Start::pending_day( 7 ) && '2026-12-21' === Qt_Start::pending_day( 8 ) );
check( 'stored as order id → Y-m-d, not autoloaded', array( 7 => '2026-12-20', 8 => '2026-12-21' ) === get_option( Qt_Start::PENDING_OPTION ) && false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/class-qt-start.php' ), 'update_option( self::PENDING_OPTION, $keep, false );' ) && 'fishotel_cleanroom_order_qt_pending' === Qt_Start::PENDING_OPTION );
Qt_Start::keep_pending( 9, '2020-01-02' );
check( 'a day long over is still kept and read (it does not lapse)', '2020-01-02' === Qt_Start::pending_day( 9 ) );
Qt_Start::keep_pending( 7, '' );
check( 'forgotten with ""', '' === Qt_Start::pending_day( 7 ) && '2026-12-21' === Qt_Start::pending_day( 8 ) );
Qt_Start::keep_pending( 8, 'not a day' );
check( 'something that is no day forgets it too', '' === Qt_Start::pending_day( 8 ) );
Qt_Start::keep_pending(
	10,
	'2026-12-22',
	static function ( $id ) {
		return 9 !== (int) $id;
	}
);
check( 'orders that no longer exist are dropped when it is written', array( 10 => '2026-12-22' ) === get_option( Qt_Start::PENDING_OPTION ), json_encode( get_option( Qt_Start::PENDING_OPTION ) ) );
Qt_Start::forget_pending( 10 );
check( 'forget_pending(); the last one gone, the option goes', false === get_option( Qt_Start::PENDING_OPTION, false ) );

/* ------------------------------------------------------------------ */
echo "2. The order's Save keeps, forgets, refuses\n";

list( $s, $o ) = qp_store();
$before = qp_control( qp_page( $s, $o ) );
check( 'the page draws the control unticked to start with (as 0.46.37)', array( false, '' ) === $before, json_encode( $before ) );

$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
check( 'ticked, with a day the check-in would take (Received − 2 … + 14): saved and kept', empty( $r['error'] ) && 'kept' === $r['qt_late'] && $late === Qt_Start::pending_day( $o ), json_encode( $r ) );
check( '…the Save says so', 0 === strpos( $r['message'], 'Fish order saved.' ) && false !== strpos( $r['message'], 'Start QT late kept for Check in received fish: ' . Qt_Start::phrase( $late, $today, true ) . '.' ), json_encode( $r['message'] ) );
check( 'the page drawn again: ticked, that day', array( true, $late ) === qp_control( qp_page( $s, $o ) ), json_encode( qp_control( qp_page( $s, $o ) ) ) );

$r = qp_save( $s, $o );
check( 'a Save without the fields (an old cached script): nothing changes', empty( $r['error'] ) && '' === $r['qt_late'] && $late === Qt_Start::pending_day( $o ) );

$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => Replay::add_days( $received, -1 ) ) );
check( 'ticked with a day before Received: the order is saved, the choice NOT kept (the older one forgotten), the check-in\'s reason said', empty( $r['error'] ) && 'not_kept' === $r['qt_late'] && '' === Qt_Start::pending_day( $o ) && false !== strpos( $r['message'], 'Start QT late was not kept: ' . Qt_Start::refusal( 'before', $received ) ), json_encode( $r ) );
check( '…the rest of the Save went through', 0 === strpos( $r['message'], 'Fish order saved.' ) );
$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => Replay::add_days( $received, 15 ) ) );
check( 'a day more than 14 days after Received: not kept, the check-in\'s words', 'not_kept' === $r['qt_late'] && false !== strpos( $r['message'], Qt_Start::refusal( 'late', $received ) ), json_encode( $r['message'] ) );
$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => '' ) );
check( 'ticked with no day: not kept, "Pick a date."', 'not_kept' === $r['qt_late'] && false !== strpos( $r['message'], 'Start QT late was not kept: Pick a date.' ), json_encode( $r['message'] ) );
$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ), array( 'received_date' => Replay::add_days( $late, 1 ) ) );
check( 'the Received date being SAVED is the one checked (moved after the day): not kept', 'not_kept' === $r['qt_late'] && '' === Qt_Start::pending_day( $o ), json_encode( $r['message'] ) );
qp_save( $s, $o, array(), array( 'received_date' => $received ) );

qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
$r = qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => $late ) );
check( 'unticked: forgotten', 'forgotten' === $r['qt_late'] && '' === Qt_Start::pending_day( $o ) && 'Fish order saved.' === $r['message'], json_encode( $r ) );
check( '…the page draws it as 0.46.37 does', array( false, '' ) === qp_control( qp_page( $s, $o ) ) );

/* ------------------------------------------------------------------ */
echo "3. Check in received fish uses what is on the page; then the choice is forgotten. Delete forgets it.\n";

qp_save( $s, $o, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
$c = Admin_Workbook::checkin_request( $s, $s->order( $o ), array( 'qt_start' => $late ), $today, $settings, 5 );
check( 'the check-in with the day on the page: groups made, QT starts late', empty( $c['error'] ) && 2 === $c['created'], json_encode( $c ) );
check( '…the pending choice is forgotten (the order\'s day is what the groups and the bags use now)', '' === Qt_Start::pending_day( $o ) && $late === Qt_Start::order_day( $o, $today ) );

list( $s2, $o2 ) = qp_store();
qp_save( $s2, $o2, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
$c = Admin_Workbook::checkin_request( $s2, $s2->order( $o2 ), array( 'qt_late_shown' => 1 ), $today, $settings, 5 );
check( 'a check-in with the tick taken off on the page: QT starts on Received; the choice is forgotten all the same', empty( $c['error'] ) && 2 === $c['created'] && '' === Qt_Start::pending_day( $o2 ), json_encode( $c ) );

list( $s3, $o3 ) = qp_store();
qp_save( $s3, $o3, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
$c = Admin_Workbook::checkin_request( $s3, $s3->order( $o3 ), array( 'qt_start' => Replay::add_days( $received, -1 ) ), $today, $settings, 5 );
check( 'a check-in that is refused (nothing created): the choice stays', ! empty( $c['error'] ) && $late === Qt_Start::pending_day( $o3 ), json_encode( $c ) );

$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-admin-workbook.php' );
check( 'Delete forgets it (after the order is deleted)', 1 === preg_match( "/case 'delete':[\\s\\S]{0,1400}Splits::forget\\([^\\n]*\\n\\s*Qt_Start::forget_pending\\( \\\$id \\);/", $src ) );

/* ------------------------------------------------------------------ */
echo "4. The page posts it and follows the answer\n";

$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'Save posts the control\'s state whenever it is on the page', 1 === preg_match( '/var qtPost = qtLatePost\(\$order\.find\(\'\.fh-cr-qtlate-tick\'\)\[0\], \$order\.find\(\'\.fh-cr-qtlate-date\'\)\[0\]\);/', $js ) && false !== strpos( $js, 'data = data.concat(qtPost.fields);' ) );
check( '…after the reply, the tick\'s and the day\'s saved state follow the answer', false !== strpos( $js, 'qtLateAfterSave(d.qt_late, qtPost, $order.find(\'.fh-cr-qtlate-tick\')[0], $order.find(\'.fh-cr-qtlate-date\')[0]);' ) );
check( 'the view still gives the control no name (Save adds its fields itself)', false === strpos( (string) file_get_contents( dirname( __DIR__ ) . '/views/order.php' ), 'name="qt_late' ) );

/* ------------------------------------------------------------------ */
echo "5. Round 2: the words, the warning, two windows, the date box\n";

// F4: "QT starts" in the kept sentence whatever the day — before any fish are checked in nothing has started.
list( $s5, $o5 ) = qp_store();
foreach ( array( 'today' => $today, 'the Received day (past)' => $received ) as $what => $day ) {
	$r = qp_save( $s5, $o5, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $day ) );
	check( 'kept for ' . $what . ': "QT starts ' . Qt_Start::day_words( $day ) . '", never "started"', 'kept' === $r['qt_late'] && false !== strpos( $r['message'], 'Start QT late kept for Check in received fish: QT starts ' . Qt_Start::day_words( $day ) . '.' ) && false === strpos( $r['message'], 'QT started' ), json_encode( $r['message'] ) );
}
// F4: the not-kept part is given on its own, for the page's warning style; "Fish order saved." stays as it is.
$r = qp_save( $s5, $o5, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => Replay::add_days( $received, -1 ) ) );
check( 'not kept: the sentence on its own (qt_late_note), the saved words apart', 'not_kept' === $r['qt_late'] && 'Start QT late was not kept: ' . Qt_Start::refusal( 'before', $received ) === ( $r['qt_late_note'] ?? null ) && 'Fish order saved.' === $r['saved'], json_encode( $r ) );
$r = qp_save( $s5, $o5, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
// Since 0.46.42 a kept day also says what is missing to run the QT before the check-in: that sentence stays on the page.
$note = (string) ( $r['qt_late_note'] ?? '' );
check( '…kept, no water known: the note says which building is still to be ticked, and only that', 0 === strpos( $note, 'Start QT late kept for Check in received fish: QT starts ' . Qt_Start::day_words( $late ) . '.' ) && false !== strpos( $note, 'tick the building they are in' ) && 'Fish order saved.' === $r['saved'], json_encode( $r ) );
$r = qp_save( $s5, $o5, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late, 'then' => 'checkin' ) );
check( '…kept by the Save that goes first for the check-in: no note', 'kept' === $r['qt_late'] && '' === ( $r['qt_late_note'] ?? null ), json_encode( $r ) );

// F6: two windows of one order.
list( $s6, $o6 ) = qp_store();
$other = Replay::add_days( $today, 2 );
qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $other ) ); // Window B keeps a day.
Admin_Workbook::take_flash();
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '', 'qt_late_drawn' => '' ) ); // Window A, drawn before it: unticked.
check( 'a window drawn before the other kept a day, Saved unticked: nothing forgotten', $other === Qt_Start::pending_day( $o6 ) && 'changed' === $r['qt_late'], json_encode( $r ) );
check( '…it says so and the page reloads', false !== strpos( $r['message'], 'Start QT late was changed in another window (QT starts ' . Qt_Start::day_words( $other ) . '): this page was reloaded.' ) && true === $r['reload'] && 'Start QT late was changed in another window (QT starts ' . Qt_Start::day_words( $other ) . '): this page was reloaded.' === ( $r['qt_late_note'] ?? null ), json_encode( $r ) );
check( '…and the sentence waits for the reloaded page (a warning)', 'Start QT late was changed in another window (QT starts ' . Qt_Start::day_words( $other ) . '): this page was reloaded.' === Admin_Workbook::take_flash() && false === Admin_Workbook::flash_ok() );
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '', 'qt_late_drawn' => $late ) );
check( 'drawn with ANOTHER day than the one kept now: nothing forgotten either', $other === Qt_Start::pending_day( $o6 ) && 'changed' === $r['qt_late'], json_encode( $r ) );
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '', 'qt_late_drawn' => $other ) );
check( 'drawn with the day kept now, unticked: forgotten', '' === Qt_Start::pending_day( $o6 ) && 'forgotten' === $r['qt_late'] && empty( $r['reload'] ), json_encode( $r ) );
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '', 'qt_late_drawn' => $other ) );
check( 'drawn with a day the other window has forgotten since, unticked: nothing kept, nothing to say', '' === Qt_Start::pending_day( $o6 ) && 'forgotten' === $r['qt_late'] && 'Fish order saved.' === $r['message'], json_encode( $r ) );
qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $other ) );
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late, 'qt_late_drawn' => '' ) );
check( 'a ticked Save always sets its own day', 'kept' === $r['qt_late'] && $late === Qt_Start::pending_day( $o6 ), json_encode( $r ) );
$r = qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '0', 'qt_late_day' => '' ) );
check( 'an unticked Save without the drawn day (a page from before): forgotten, as before', 'forgotten' === $r['qt_late'] && '' === Qt_Start::pending_day( $o6 ), json_encode( $r ) );

// The page carries the day it was drawn with; F3: the day box is not part of the order form's own check.
qp_save( $s6, $o6, array( 'qt_late_save' => '1', 'qt_late_tick' => '1', 'qt_late_day' => $late ) );
$html = qp_page( $s6, $o6 );
$dom  = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
libxml_clear_errors();
$x    = new DOMXPath( $dom );
$tick = $x->query( '//input[contains(concat(" ", normalize-space(@class), " "), " fh-cr-qtlate-tick ")]' )->item( 0 );
check( 'the tick carries the day kept when the page was drawn (data-pending)', $tick && $late === $tick->getAttribute( 'data-pending' ) );
$date = $x->query( '//input[contains(concat(" ", normalize-space(@class), " "), " fh-cr-qtlate-date ")]' )->item( 0 );
$own  = $date ? (string) $date->getAttribute( 'form' ) : '';
check( 'the date box names a form that is not on the page: the order\'s Save never checks it (no browser bubble)', '' !== $own && 0 === $x->query( '//*[@id="' . $own . '"]' )->length && $date && null !== $x->query( 'ancestor::form', $date )->item( 0 ), $date ? $dom->saveHTML( $date ) : 'no date box' );

fh_finish();
