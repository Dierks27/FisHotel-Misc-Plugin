<?php
/**
 * A row of the Fish groups tab (0.46.46).
 *
 *  1. Every button of a group is in sight: the buttons stand on a line of
 *     their own under the group's columns, wrap, and are never wider than
 *     what is in sight. They used to be a last column behind a sideways
 *     scroll nobody saw.
 *  2. Move… asks how many: all of them is the move it always was, fewer
 *     is a split, and it writes the very rows the tank screen's Move
 *     writes. A wrong tank or number, fish held by hand, a group that
 *     changed since the page was loaded: said, nothing written.
 *  3. History's one Undo takes the whole split back.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/fish-groups-row-test.php
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Holds;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

foreach ( array( 'esc_html_e', 'esc_attr_e' ) as $fh_fn ) {
	if ( ! function_exists( $fh_fn ) ) {
		eval( 'function ' . $fh_fn . '( $text, $domain = null ) { echo ' . ( 'esc_html_e' === $fh_fn ? 'esc_html' : 'esc_attr' ) . '( $text ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stubs.
	}
}
function gr_attr( $name, $on, $echo ) {
	$out = $on ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return gr_attr( 'selected', (string) $a === (string) $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return gr_attr( 'checked', (string) $a === (string) $b, $echo );
	}
}
if ( ! function_exists( 'get_edit_post_link' ) ) {
	function get_edit_post_link( $id ) {
		return 'https://example.test/?post=' . (int) $id;
	}
}
if ( ! defined( 'FISHOTEL_MISC_VERSION' ) ) {
	define( 'FISHOTEL_MISC_VERSION', 'test' );
}

$GLOBALS['fh_now'] = '2026-04-20 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$settings          = Settings::get();
$base              = array( 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s' ) );
add_filter( 'fishotel_cleanroom_batch_present', 'gr_true' );
function gr_true() {
	return true;
}

/** A group of $qty in a tank, received 40 days ago. */
function gr_group( Fake_Store $store, $tank, $qty, array $more = array() ) {
	global $today, $settings;
	$t    = $store->tank_by_number( $tank );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array_merge( array( 'species' => 'Test Goby', 'checkin_date' => $date, 'tank_id' => (int) $t['id'], 'supplier' => 'Reef Supply Co' ), $more ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $t['id'], 'event_at' => Store::site_noon_utc( $date ) ), $today, $settings );
	return $id;
}
function gr_stay( Fake_Store $store, $id ) {
	global $today, $settings;
	return $store->stay( $id, $today, $settings );
}
function gr_move( Fake_Store $store, $id, array $raw ) {
	global $today, $settings, $base;
	return Admin::stay_move( $store, gr_stay( $store, $id ), $raw, $base, $today, $settings );
}
/** Every event of a store, without its time and who pressed where. */
function gr_events( Fake_Store $store, array $ids ) {
	$out = array();
	foreach ( $ids as $id ) {
		foreach ( $store->events( $id ) as $e ) {
			$out[] = array( $id, $e['type'], $e['qty'] ?? null, $e['from_tank_id'] ?? null, $e['to_tank_id'] ?? null, (string) ( $e['note'] ?? '' ) );
		}
	}
	return $out;
}
function gr_count( Fake_Store $store ) {
	$n = 0;
	foreach ( range( 1, 12 ) as $id ) {
		$n += count( (array) $store->events( $id ) );
	}
	return $n;
}

/* ------------------------------------------------------------------ */
echo "1. Every button of a group is in sight\n";

$store = new Fake_Store( array( 41 => 'Test Goby' ) );
$g1    = gr_group( $store, 522, 4, array( 'product_id' => 41, 'notes' => 'an invented note' ) );
$g2    = gr_group( $store, 121, 1, array( 'species' => '?? small yellow one', 'needs_id' => 1 ) );
$g3    = gr_group( $store, 122, 2 );
$store->record_event( $g1, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $today, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
$store->record_event( $g3, array( 'type' => 'sold', 'qty' => 2, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );

$tab            = 'stays';
$can_settings   = false;
$tables_ok      = true;
$filters        = Admin::filters_from_request( array() );
$stays          = $store->open_stays( $filters, $today, $settings );
$closed_stays   = $store->closed_stays( $today, $settings );
$show_closed    = true;
$csv_url        = 'https://example.test/csv';
$xlsx_url       = '';
$flash          = '';
$sizes          = array();
$fish_tanks     = array();
$picks          = array( 'suppliers' => array(), 'origins' => array() );
$product_states = array( $g1 => 'linked' );
$stock_notes    = array();
ob_start();
include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php';
$html = (string) ob_get_clean();

$doc = new DOMDocument();
libxml_use_internal_errors( true );
$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
libxml_clear_errors();
$x     = new DOMXPath( $doc );
$table = $x->query( '//table[contains(@class,"fh-cr-stays-table--open")]' )->item( 0 );
check( 'the open groups have their table', null !== $table );
check_same( 'nine columns with a name; no nameless last column of buttons', array( 9, 0 ), array( $x->query( './thead//th[normalize-space()]', $table )->length, $x->query( './thead//th[not(normalize-space())]', $table )->length ) );
check_same( 'a group is a tbody of its own', count( $stays ), $x->query( './tbody', $table )->length );

$words = static function ( $id ) use ( $x ) {
	$out = array();
	foreach ( $x->query( '//tr[@id="fh-cr-stay-' . $id . '"]/following-sibling::tr[1]//button' ) as $b ) {
		$out[] = trim( $b->textContent );
	}
	return $out;
};
check_same( 'every button, in the order they always had, on the line right under the group', array( 'Lost', 'Shipped', 'Count', 'Finished QT…', 'Ready to ship…', 'Move…', 'Coming Soon', 'Correct fish…', 'Edit' ), $words( $g1 ) );
check_same( '… a fish to identify: Identify…, and no Coming Soon without a product', array( 'Lost', 'Shipped', 'Count', 'Finished QT…', 'Ready to ship…', 'Move…', 'Identify…', 'Edit' ), $words( $g2 ) );
foreach ( array( $g1, $g2 ) as $id ) {
	$row  = $x->query( '//tr[@id="fh-cr-stay-' . $id . '"]' )->item( 0 );
	$acts = $x->query( './following-sibling::tr[1]', $row )->item( 0 );
	$edit = $x->query( './following-sibling::tr[2]', $row )->item( 0 );
	check_same( "group $id: nine cells, none of them buttons", array( 9, 0 ), array( $x->query( './td', $row )->length, $x->query( './/button[contains(@class,"button")]', $row )->length ) );
	check_same( "group $id: the button line names its group itself (the script reads its own row), one cell across the table", array( 'fh-cr-stay-acts', (string) $id, $row->getAttribute( 'data-live' ), 1, '9' ), array( $acts->getAttribute( 'class' ), $acts->getAttribute( 'data-stay' ), $acts->getAttribute( 'data-live' ), $x->query( './td', $acts )->length, $x->query( './td', $acts )->item( 0 )->getAttribute( 'colspan' ) ) );
	check_same( "group $id: the fields Edit opens come after it, closed", array( 'fh-cr-fields', (string) $id, '9', true ), array( $edit->getAttribute( 'class' ), $edit->getAttribute( 'data-stay' ), $x->query( './td', $edit )->item( 0 )->getAttribute( 'colspan' ), $edit->hasAttribute( 'hidden' ) ) );
}
check_same( 'a screen reader hears whose buttons they are', 'Test Goby', $x->query( '//tr[@id="fh-cr-stay-' . $g1 . '"]/following-sibling::tr[1]//div[@role="group"]' )->item( 0 )->getAttribute( 'aria-label' ) );
check_same( 'a closed group: one row, no buttons', array( 1, 0 ), array( $x->query( '//table[not(contains(@class,"--open"))]//tr[@id="fh-cr-stay-' . $g3 . '"]' )->length, $x->query( '//table[not(contains(@class,"--open"))]//button' )->length ) );

$css  = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
$rule = static function ( $selector ) use ( $css ) {
	return 1 === preg_match( '/^' . preg_quote( $selector, '/' ) . ' \{(.*?)^\}/ms', $css, $m ) ? $m[1] : '';
};
check( 'the line of buttons wraps', false !== strpos( $rule( '.fh-cr-stay-acts__row' ), 'flex-wrap: wrap;' ) && false === strpos( $rule( '.fh-cr-stay-acts__row' ), 'nowrap' ) );
check( '… is never wider than what is in sight, and stays there when the columns scroll', false !== strpos( $rule( '.fh-cr-stays-wrap' ), 'container-type: inline-size;' ) && false !== strpos( $rule( '.fh-cr-stay-acts__row' ), 'max-width: calc(100cqi - 20px);' ) && false !== strpos( $rule( '.fh-cr-stay-acts__row' ), 'position: sticky;' ) );
check( 'long words without a space break instead of pushing the table wide', false !== strpos( $css, ".fh-cr-stays-table tr[id] > td:nth-child(1),\n.fh-cr-stays-table tr[id] > td:nth-child(9) {\n\toverflow-wrap: anywhere;" ) );
check( 'the headings break into two lines', false !== strpos( $rule( '.fh-cr-stays-table th' ), 'white-space: normal;' ) );
$rows = preg_replace( '#/\*.*?\*/#s', '', $css );
$wide = array();
preg_match_all( '/([^{}]*)\{([^{}]*)\}/', $rows, $all, PREG_SET_ORDER );
foreach ( $all as $one ) {
	// The table itself: no width, no min-width. Its headings: no nowrap.
	if ( preg_match( '/\.fh-cr-stays-table(--open)?\s*(,|$)/', trim( $one[1] ) ) && preg_match( '/(min-width|[^-]width)\s*:/', ' ' . $one[2] ) ) {
		$wide[] = trim( $one[1] );
	}
	if ( preg_match( '/\.fh-cr-stays-table[^,]*\bth\b/', $one[1] ) && false !== strpos( $one[2], 'nowrap' ) ) {
		$wide[] = trim( $one[1] );
	}
}
check_same( '… and nothing gives the table a width of its own', array(), $wide );
check( 'a long "reserved" or invoice tag, ON INVOICE (UNPAID) and the words under Received wrap: one group never makes every row wider than the page', 1 === preg_match( '/^@media \(min-width: 901px\) \{\n\t\.fh-cr-stays-table \.fh-cr-sub\.fh-cr-reserved,\n\t\.fh-cr-stays-table \.fh-cr-sub\.fh-cr-oninvoice \{\n\t\twidth: fit-content;\n\t\}\n\n\t\.fh-cr-stays-table \.fh-cr-badge--invoiced,\n\t\.fh-cr-stays-table \.fh-cr-date \.fh-cr-sub \{\n\t\twhite-space: normal;\n\t\}\n\}/m', $css ) );
check( 'the past-due bar and the line of a linked row go round the buttons too', false !== strpos( $css, '.fh-cr-stays-table tr.is-pastdue + .fh-cr-stay-acts > td {' ) && false !== strpos( $css, '.fh-cr-stays-table--open tr:target + .fh-cr-stay-acts > td {' ) );

/* ------------------------------------------------------------------ */
echo "2. The Move box\n";

$box = $x->query( '//dialog[@id="fh-cr-move"]' );
check_same( 'one box for the page: which tank, how many, why', array( 1, 1, 1, 1 ), array( $box->length, $x->query( './/input[contains(@class,"fh-cr-move__tank")]', $box->item( 0 ) )->length, $x->query( './/input[contains(@class,"fh-cr-move__qty")]', $box->item( 0 ) )->length, $x->query( './/select[contains(@class,"fh-cr-move__why")]', $box->item( 0 ) )->length ) );
$whys = array();
foreach ( $x->query( './/option', $box->item( 0 ) ) as $o ) {
	$whys[] = $o->getAttribute( 'value' );
}
check_same( 'the reasons are the tank screen\'s own, none first', array_merge( array( '' ), Front_Desk::MOVE_REASONS ), $whys );
check( 'it says what is wrong to a screen reader', 1 === $x->query( './/p[@id="fh-cr-move-said"][@role="alert"]', $box->item( 0 ) )->length );
$move = $x->query( '//tr[@id="fh-cr-stay-' . $g1 . '"]/following-sibling::tr[1]//button[@data-op="move"]' )->item( 0 );
check_same( 'the button brings the tank and the name', array( '522', 'Test Goby', 'dialog' ), array( $move->getAttribute( 'data-tank' ), $move->getAttribute( 'data-name' ), $move->getAttribute( 'aria-haspopup' ) ) );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'no question of the browser about a tank or a reason is left', false === strpos( $js, 'prompt(i18n.whichTank' ) && false === strpos( $js, 'whyMove' ) );

/* ------------------------------------------------------------------ */
echo "3. A part of the group: the tank screen's own split\n";

foreach ( array( 'in the Spa' => array( 522, 621 ), 'into the Clean Room' => array( 522, 121 ), 'in the Clean Room' => array( 121, 122 ) ) as $case => $tanks ) {
	$desk  = new Fake_Store( array( 41 => 'Test Goby' ) );
	$phone = new Fake_Store( array( 41 => 'Test Goby' ) );
	foreach ( array( $desk, $phone ) as $s ) {
		gr_group( $s, $tanks[0], 4 );
	}
	$d = gr_move( $desk, 1, array( 'to_tank' => (string) $tanks[1], 'qty' => '1', 'reason' => 'bullying', 'seen_live' => '4', 'seen_tank' => (string) $tanks[0] ) );
	$p = Front_Desk::perform( 'move', array( 'store' => $phone, 'settings' => $settings, 'today' => $today, 'tank' => $phone->tank_by_number( $tanks[0] ), 'base' => array( 'actor_id' => 1, 'source' => 'qr' ) ), array( 'stay_id' => 1, 'to_tank' => $tanks[1], 'qty' => 1, 'reason' => 'bullying' ) );
	check( "$case: both moved one", $d['ok'] && empty( $p['error'] ), $d['error'] . ( $p['error'] ?? '' ) );
	check_same( "$case: the same rows as the tank screen writes", gr_events( $phone, array( 1, 2 ) ), gr_events( $desk, array( 1, 2 ) ) );
	check_same( "$case: 3 stay, 1 stands in the other tank", array( 3, $tanks[0], 1, $tanks[1] ), array( gr_stay( $desk, 1 )['qty_live'], gr_stay( $desk, 1 )['tank_number'], gr_stay( $desk, 2 )['qty_live'], gr_stay( $desk, 2 )['tank_number'] ) );
	check_contains( "$case: says what moved and how many stayed", sprintf( '1 × Test Goby moved to Tank %d. 3 stay in Tank %d.', $tanks[1], $tanks[0] ), $d['message'] );
	check_same( "$case: out of quarantine is said only when the move did it", 'into the Clean Room' === $case, false !== strpos( $d['message'], 'out of quarantine' ) );
}

/* ------------------------------------------------------------------ */
echo "4. All of them: the move it always was\n";

$store = new Fake_Store( array( 41 => 'Test Goby' ) );
$all   = gr_group( $store, 522, 4 );
$was   = gr_count( $store );
$r     = gr_move( $store, $all, array( 'to_tank' => '621', 'qty' => '4', 'seen_live' => '4', 'seen_tank' => '522' ) );
check_same( 'one row, the group itself stands there, no second group', array( true, 'All 4 × Test Goby moved to Tank 621.', 1, 621, 4, null ), array( $r['ok'], $r['message'], gr_count( $store ) - $was, gr_stay( $store, $all )['tank_number'], gr_stay( $store, $all )['qty_live'], $store->stay( $all + 1, $today, $settings ) ) );
$last = $store->last_event();
check_same( '… a whole move (no number on it)', array( 'move', null ), array( $last['type'], $last['qty'] ?? null ) );
$r = gr_move( $store, $all, array( 'to_tank' => '522', 'reason' => 'clear building' ) );
check_same( 'a page from before the update sends no number: the whole group, its typed reason kept', array( true, 522, 'clear_building' ), array( $r['ok'], gr_stay( $store, $all )['tank_number'], $store->last_event()['note'] ) );
$one = gr_group( $store, 522, 1 );
check_same( 'a group of one', 'Test Goby moved to Tank 621.', gr_move( $store, $one, array( 'to_tank' => '621', 'seen_live' => '1', 'seen_tank' => '522' ) )['message'] );

/* ------------------------------------------------------------------ */
echo "5. Said, and nothing written\n";

$store = new Fake_Store( array( 41 => 'Test Goby' ) );
$g     = gr_group( $store, 522, 4 );
$seen  = array( 'seen_live' => '4', 'seen_tank' => '522' );
$was   = gr_count( $store );
foreach (
	array(
		'a tank that is not there'           => array( array( 'to_tank' => '9999', 'qty' => '2' ), 'not in the layout', '' ),
		'no tank'                            => array( array( 'to_tank' => '', 'qty' => '2' ), 'Which tank?', '' ),
		'its own tank'                       => array( array( 'to_tank' => '522', 'qty' => '2' ), 'already in that tank', '' ),
		'more than there are'                => array( array( 'to_tank' => '621', 'qty' => '5' ), 'How many? 1 to 4.', 'qty' ),
		'none'                               => array( array( 'to_tank' => '621', 'qty' => '0' ), 'How many? 1 to 4.', 'qty' ),
		'fewer than none'                    => array( array( 'to_tank' => '621', 'qty' => '-2' ), 'How many? 1 to 4.', 'qty' ),
		'half a fish'                        => array( array( 'to_tank' => '621', 'qty' => '1.5' ), 'How many? 1 to 4.', 'qty' ),
		'a number emptied is never "all"'    => array( array( 'to_tank' => '621', 'qty' => '' ), 'How many? 1 to 4.', 'qty' ),
		'a page that showed 6 (two were lost since)' => array( array( 'to_tank' => '621', 'qty' => '4', 'seen_live' => '6' ), 'there are 4 now, not 6', 'qty' ),
		'a page that showed another tank'    => array( array( 'to_tank' => '621', 'qty' => '2', 'seen_tank' => '511' ), 'these fish are in Tank 522 now', '' ),
	) as $case => $want
) {
	$r = gr_move( $store, $g, $want[0] + $seen );
	check( "$case: “{$want[1]}”", ! $r['ok'] && false !== strpos( $r['error'], $want[1] ) && $want[2] === $r['field'], json_encode( $r, JSON_UNESCAPED_UNICODE ) );
	check_same( '… nothing written; the box is told what is there', array( 0, array( 'live' => 4, 'tank' => 522 ) ), array( gr_count( $store ) - $was, $r['now'] ) );
}
$first  = gr_move( $store, $g, array( 'to_tank' => '621', 'qty' => '2' ) + $seen );
$was    = gr_count( $store );
$second = gr_move( $store, $g, array( 'to_tank' => '621', 'qty' => '2' ) + $seen );
check_same( 'the same press again: written once', array( true, false, 0, 2 ), array( $first['ok'], $second['ok'], gr_count( $store ) - $was, gr_stay( $store, $g )['qty_live'] ) );
$store->lock( 'move-' . $g );
$r = gr_move( $store, $g, array( 'to_tank' => '621', 'qty' => '1' ) );
check( 'two presses in the same instant: the second is told so, nothing written', ! $r['ok'] && false !== strpos( $r['error'], 'being moved right now' ) && gr_count( $store ) === $was );
$store->unlock( 'move-' . $g );
check( '… and the group is free again after every answer', gr_move( $store, $g, array( 'to_tank' => '621', 'qty' => '1' ) )['ok'] );

/* ------------------------------------------------------------------ */
echo "6. Fish held by hand: the tank screen's rule and words\n";

$GLOBALS['fh_current_user'] = 1;
$store                      = new Fake_Store();
$held                       = gr_group( $store, 121, 4, array( 'product_id' => 501 ) );
$store->record_event( $held, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . Replay::add_days( $today, -10 ), 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
$ctx   = array( 'store' => $store, 'settings' => $settings, 'today' => $today, 'tank' => $store->tank_by_number( 121 ), 'base' => array( 'actor_id' => 1, 'source' => 'qr' ) );
$r     = Front_Desk::perform( 'hold', $ctx, array( 'stay_id' => $held, 'qty' => 3, 'who' => 'Pat Example' ) );
$fresh = static function () {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
};
$fresh();
check( 'three of four held', empty( $r['error'] ), (string) ( $r['error'] ?? '' ) );
$was   = gr_count( $store );
$desk  = gr_move( $store, $held, array( 'to_tank' => '122', 'qty' => '2' ) );
$phone = Front_Desk::perform( 'move', $ctx, array( 'stay_id' => $held, 'to_tank' => 122, 'qty' => 2 ) );
check( 'two may not go', ! $desk['ok'] && false !== strpos( $desk['error'], 'held by hand for Pat Example: move at most 1' ), $desk['error'] );
check_same( '… the tank screen says the same; nothing written', array( $phone['error'] ?? '', 0 ), array( $desk['error'], gr_count( $store ) - $was ) );
$fresh();
check( 'the one free fish goes', gr_move( $store, $held, array( 'to_tank' => '122', 'qty' => '1' ) )['ok'] );
$fresh();
check( 'and the whole rest goes, its hold with it', gr_move( $store, $held, array( 'to_tank' => '123', 'qty' => '3' ) )['ok'] && 123 === (int) gr_stay( $store, $held )['tank_number'] );

/* ------------------------------------------------------------------ */
echo "7. One Undo in History\n";

update_option( Holds::OPTION, array() ); // Another store: no hold of section 6.
$fresh();

$undo = static function ( Fake_Store $store, $id ) use ( $base, $today, $settings ) {
	$row = array();
	foreach ( (array) $store->events( $id ) as $e ) {
		if ( 'move' === $e['type'] ) {
			$row = $e;
		}
	}
	return Admin::stay_undo( $store, gr_stay( $store, $id ), $row, $base, $today, $settings );
};
$store = new Fake_Store( array( 41 => 'Test Goby' ) );
$g     = gr_group( $store, 522, 4 );
gr_move( $store, $g, array( 'to_tank' => '621', 'qty' => '3' ) );
$r = $undo( $store, $g );
check_same( 'the whole split is back: 4 in 522, none in the other group', array( '', 4, 522, 0 ), array( $r['error'], gr_stay( $store, $g )['qty_live'], gr_stay( $store, $g )['tank_number'], gr_stay( $store, $g + 1 )['qty_live'] ) );
check_contains( '… and says so', '3 × Test Goby back from Tank 621 to the group in Tank 522.', $r['message'] );

$none = $store->create_stay( array( 'species' => 'Test Goby', 'checkin_date' => Replay::add_days( $today, -40 ), 'tank_id' => null ) );
$store->record_event( $none, array( 'type' => 'arrival', 'qty' => 4, 'event_at' => Store::site_noon_utc( Replay::add_days( $today, -40 ) ) ), $today, $settings );
$r = gr_move( $store, $none, array( 'to_tank' => '621', 'qty' => '1', 'seen_live' => '4', 'seen_tank' => '0' ) );
check_same( 'a group that stands in no tank can be split too', array( true, '1 × Test Goby moved to Tank 621. 3 stay.' ), array( $r['ok'], $r['message'] ) );
$r = $undo( $store, $none );
check_same( '… its Undo names no Tank 0', array( '', 4, false ), array( $r['error'], gr_stay( $store, $none )['qty_live'], strpos( $r['message'], 'Tank 0' ) ) );

fh_finish();
