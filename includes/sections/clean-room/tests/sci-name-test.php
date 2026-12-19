<?php
/**
 * The Sci name on "Correct the fish…" (0.46.38.1). With invented fish,
 * suppliers and numbers on the in-memory Fake_Store:
 *
 *   - the scientific name a correction gives a line: the one the fish
 *     search shows — the product's own, else the species list's (a product
 *     with no species-list row used to leave it EMPTY); what the panel's Sci name box holds at Save is
 *     stored — typed text as typed (cleaned), a picked fish's name worked
 *     out again by the server, never taken from the post;
 *   - a fish on no record leaves the Sci name empty, and the name the line
 *     had is kept as "sent as" (the first time only, never lost);
 *     "Use it" stores it again, "none" only hides the note;
 *   - the same fish typed again (to set a size) changes no Sci name;
 *     "Still unknown (??)" keeps today's rule;
 *   - the phone and an older page (no box) keep today's rule — with the
 *     product's own name now;
 *   - the count "N sci names to look up", the note on the order page and
 *     the Fish groups tab, and the grid's own Save;
 *   - data from before the update: a Sci name blanked earlier has no
 *     "sent as" — nothing is shown, nothing invented; "as written" and
 *     "arrived labeled" texts stay as they are;
 *   - the schema: 1.10 adds the two columns, the gate waits for them;
 *   - a split group corrected to another fish never writes its line's
 *     Sci name, and its panel has no box.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/sci-name-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fixture-builder.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Identify;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Species;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$base     = array(
	'actor_id' => 7,
	'source'   => 'manual',
	'event_at' => gmdate( 'Y-m-d H:i:s' ),
);

$GLOBALS['fh_user_caps']    = array( Clean_Room::CAPABILITY => array( 7 ) );
$GLOBALS['fh_current_user'] = 7;

/**
 * Products 31 (a species-list fish), 32 (NO species-list row, its own
 * scientific name), 33 (no row, no name); species rows 1 (linked to 31)
 * and 2 (no product).
 */
function fh_sci_store() {
	$store               = new Fake_Store(
		array(
			31 => 'Lined Test Wrasse',
			32 => 'Demo Test Angelfish',
			33 => 'Plain Test Chromis',
		)
	);
	$store->product_meta = array(
		31 => array( '_fh_scientific_name' => 'Testus productus' ),
		32 => array( '_fh_scientific_name' => '  Pomacanthus   exemplum ' ),
	);
	$store->save_species( array( 'name' => 'Lined Test Wrasse', 'sci_name' => 'Testus lineatus', 'per_box' => 20, 'product_id' => 31 ) ); // 1
	$store->save_species( array( 'name' => 'Blue Test Tang', 'sci_name' => 'Testus caeruleus', 'per_box' => 8 ) );                      // 2
	return $store;
}

/** A received order of one line per fish name, through the editor's own save. */
function fh_sci_order( $store, array $lines, $today ) {
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = array_merge( array( 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => '5', 'box_no' => 1, 'box_pct' => '20' ), $line );
	}
	$saved = Admin_Workbook::save_order(
		$store,
		array(
			'ref'             => '',
			'supplier'        => 'Test Supplier One',
			'origin'          => 'Testland',
			'order_date'      => $today,
			'received_date'   => $today,
			'status'          => 'ordered',
			'cost_mode'       => 'box',
			'boxes'           => 1,
			'domestic_flight' => '100',
			'import_fees'     => '100',
			'lines'           => $rows,
		),
		0,
		$today
	);
	if ( ! empty( $saved['error'] ) ) {
		fwrite( STDERR, 'fixture order: ' . $saved['error'] . "\n" );
		exit( 1 );
	}
	return (int) $saved['order_id'];
}

function fh_sci_line( $store, $order_id, $index ) {
	return $store->order( $order_id )['lines'][ $index ];
}

/** "Correct the fish…" on line $index, as the order page posts it. */
function fh_sci_correct( $store, $order_id, $index, array $post, $today, $settings ) {
	$line = fh_sci_line( $store, $order_id, $index );
	return Admin_Workbook::identify_line( $store, $store->order( $order_id ), array_merge( array( 'line_id' => $line['id'] ), $post ), $today, $settings, 7 );
}

echo "1. The scientific name on record: the product's own, else the species list's (as the search shows)\n";
$store = fh_sci_store();
check( 'record_sci(): a species-list fish whose product names none → the list\'s name', 'Testus caeruleus' === Identify::record_sci( $store, $store->species_by_name( 'Blue Test Tang' ), 0 ) );
check( 'record_sci(): a product with no species-list row → the product\'s own, cleaned', 'Pomacanthus exemplum' === Identify::record_sci( $store, null, 32 ) );
check( 'record_sci(): a product that names none → "" (on record, no name); no record at all → null', '' === Identify::record_sci( $store, null, 33 ) && null === Identify::record_sci( $store, null, 0 ) );
$fish = Identify::fish_from( $store, array( 'species' => 'Demo Test Angelfish', 'product_id' => 32 ), $settings, array() );
check( 'fish_from(): a picked product with no species-list row brings the product\'s scientific name (it used to bring none)', 'Pomacanthus exemplum' === $fish['sci_name'] && 32 === $fish['product_id'] && null === $fish['species_id'], json_encode( $fish ) );

echo "2. The panel's Sci name box\n";
$store    = fh_sci_store();
$order_id = fh_sci_order(
	$store,
	array(
		array( 'species' => 'Lined Testus', 'sci_name' => 'Wrongus sentus' ),     // 0: corrected to a picked product with no row
		array( 'species' => 'Mystery Test Goby', 'sci_name' => 'Gobius sentus' ), // 1: corrected to a fish on no record
		array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus caeruleus' ), // 2: the same fish again, for a size
		array( 'species' => 'Yellowish fish', 'sci_name' => 'Flavus sentus' ),    // 3: typed sci of the owner's own
		array( 'species' => 'Odd Test Fish', 'sci_name' => 'Oddus sentus' ),      // 4: still unknown
	),
	$today
);
// 0: picked "Demo Test Angelfish" (product 32, no species row). The page sends what the list showed; a forged post must not win.
$r    = fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Demo Test Angelfish', 'product_id' => 32, 'sci_name' => 'Forged name', 'sci_typed' => '0', 'sci_pick' => '1' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 0 );
check( 'a picked product with no species-list row: the line takes the product\'s Sci name — the server\'s, never the posted one', empty( $r['error'] ) && 'Pomacanthus exemplum' === $line['sci_name'] && 'Demo Test Angelfish' === $line['species'], json_encode( array( $r, $line['sci_name'] ) ) );
check( '…and no "sent as" is kept (a Sci name was saved)', null === $line['sci_sent_as'] && '' === Identify::sent_as( $line ) );

// 1: a fish on no record, box left empty → the Sci name is empty and the old one is kept as "sent as".
$r    = fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Bicolor Test Goby', 'product_id' => 0, 'sci_name' => '', 'sci_typed' => '0' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 1 );
check( 'a fish on no record: the Sci name is empty and the old one is kept as "sent as"', empty( $r['error'] ) && '' === $line['sci_name'] && 'Gobius sentus' === $line['sci_sent_as'] && 'Gobius sentus' === Identify::sent_as( $line ), json_encode( $line ) );
check( 'the count: one sci name to look up, this line', array( (int) $line['id'] ) === Identify::sci_to_look_up( $store->order( $order_id )['lines'] ) );
// A second correction to yet another unknown fish never overwrites the first "sent as".
fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Tricolor Test Goby', 'sci_name' => 'Middle name', 'sci_typed' => '1' ), $today, $settings );
fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Quadcolor Test Goby', 'sci_name' => '', 'sci_typed' => '0' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 1 );
check( '"sent as" is set once: a later wipe keeps the first name, never lost', '' === $line['sci_sent_as'] ? false : 'Gobius sentus' === $line['sci_sent_as'] && '' === $line['sci_name'], json_encode( $line ) );
// "Use it": the page puts the name back in the box and sends it as typed.
fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Quadcolor Test Goby', 'sci_name' => 'Gobius sentus', 'sci_typed' => '1' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 1 );
check( '"Use it" stores the name it was sent as; the note and the count go', 'Gobius sentus' === $line['sci_name'] && '' === Identify::sent_as( $line ) && array() === Identify::sci_to_look_up( $store->order( $order_id )['lines'] ) );

// 2: the same fish again, only to set a size: its Sci name is not touched (even with the box sent empty).
$r    = fh_sci_correct( $store, $order_id, 2, array( 'species' => 'blue  test tang', 'sci_name' => 'Testus caeruleus', 'sci_typed' => '0', 'size' => '' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 2 );
check( 'the same fish typed again changes no Sci name', 'Testus caeruleus' === $line['sci_name'] && null === $line['sci_sent_as'] && empty( $r['error'] ), json_encode( $r ) );

// 3: the owner's own text in the box is stored as typed, cleaned.
fh_sci_correct( $store, $order_id, 3, array( 'species' => 'Golden Test Wrasse', 'sci_name' => "  Halichoeres   <b>auratus</b> ", 'sci_typed' => '1' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 3 );
check( 'a typed Sci name is stored as typed, cleaned (spaces, no tags)', 'Halichoeres auratus' === $line['sci_name'], $line['sci_name'] );
// …and a typed Sci name alone (same fish, nothing else changed) is saved too.
$r    = fh_sci_correct( $store, $order_id, 3, array( 'species' => 'Golden Test Wrasse', 'sci_name' => 'Halichoeres chrysus', 'sci_typed' => '1' ), $today, $settings );
check( 'the Sci name box alone is a change: saved, no event', 'Halichoeres chrysus' === fh_sci_line( $store, $order_id, 3 )['sci_name'] && ! empty( $r['changed'] ) );

// 4: Still unknown (??) keeps today's rule (no scientific name); the old one is kept but not counted.
fh_sci_correct( $store, $order_id, 4, array( 'species' => 'eel-like', 'unknown' => '1', 'sci_name' => 'Ignored', 'sci_typed' => '1' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 4 );
check( '"Still unknown (??)": no Sci name, as before; not counted as one to look up', '' === $line['sci_name'] && true === $line['needs_id'] && '' === Identify::sent_as( $line ) && ! in_array( (int) $line['id'], Identify::sci_to_look_up( $store->order( $order_id )['lines'] ), true ) );

echo "3. \"none\", and the grid's own Save\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Mystery Test Goby', 'sci_name' => 'Gobius sentus' ), array( 'species' => 'Second Test Goby', 'sci_name' => 'Gobius alter' ) ), $today );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Bicolor Test Goby', 'sci_name' => '', 'sci_typed' => '0' ), $today, $settings );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Bicolor Test Goby', 'sci_name' => '', 'sci_typed' => '0', 'sci_sent_off' => '1' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 0 );
check( '"none" in the panel: the note goes, what it was sent as is still kept', '' === Identify::sent_as( $line ) && 'Gobius sentus' === $line['sci_sent_as'] && true === $line['sci_sent_off'] );
// The grid: a Sci name emptied by hand keeps the old one as "sent as"; "none" under it is posted with Save.
$rows = array();
foreach ( $store->order( $order_id )['lines'] as $l ) {
	$rows[] = array( 'id' => $l['id'], 'seen' => Identify::seen( $l ), 'species' => $l['species'], 'sci_name' => $l['sci_name'], 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => '5', 'box_no' => 1, 'box_pct' => '20' );
}
$rows[1]['sci_name'] = '';
$order               = $store->order( $order_id );
$saved               = Admin_Workbook::save_order( $store, array( 'ref' => $order['ref'], 'supplier' => $order['supplier'], 'status' => 'ordered', 'received_date' => $today, 'cost_mode' => 'box', 'boxes' => 1, 'lines' => $rows ), $order_id, $today );
$line                = fh_sci_line( $store, $order_id, 1 );
check( 'the grid\'s Save: a Sci name emptied by hand is kept as "sent as" (and counted)', empty( $saved['error'] ) && '' === $line['sci_name'] && 'Gobius alter' === $line['sci_sent_as'] && 'Gobius alter' === Identify::sent_as( $line ), json_encode( $saved['error'] ?? '' ) );
check( '…and the line dismissed in the panel stays dismissed through the grid\'s Save', true === fh_sci_line( $store, $order_id, 0 )['sci_sent_off'] && 'Gobius sentus' === fh_sci_line( $store, $order_id, 0 )['sci_sent_as'] );
$rows[1]['sci_sent_off'] = '1';
Admin_Workbook::save_order( $store, array( 'ref' => $order['ref'], 'supplier' => $order['supplier'], 'status' => 'ordered', 'received_date' => $today, 'cost_mode' => 'box', 'boxes' => 1, 'lines' => $rows ), $order_id, $today );
check( '"none" under the grid\'s note is kept by Save', '' === Identify::sent_as( fh_sci_line( $store, $order_id, 1 ) ) && 'Gobius alter' === fh_sci_line( $store, $order_id, 1 )['sci_sent_as'] );

echo "4. Without the box: the phone and an older page keep today's rule\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Lined Testus', 'sci_name' => 'Wrongus sentus' ), array( 'species' => 'Other Testus', 'sci_name' => 'Alter sentus' ), array( 'species' => 'Blue Test Tang', 'sci_name' => 'My own name' ) ), $today );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Demo Test Angelfish', 'product_id' => 32 ), $today, $settings );
check( 'no box posted, a product with no species-list row: its own Sci name (it was emptied before)', 'Pomacanthus exemplum' === fh_sci_line( $store, $order_id, 0 )['sci_name'] );
fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Unheard Test Fish' ), $today, $settings );
check( 'no box posted, a fish on no record: emptied as before — and the old name is kept as "sent as"', '' === fh_sci_line( $store, $order_id, 1 )['sci_name'] && 'Alter sentus' === fh_sci_line( $store, $order_id, 1 )['sci_sent_as'] );
fh_sci_correct( $store, $order_id, 2, array( 'species' => 'Blue Test Tang' ), $today, $settings );
check( 'no box posted, the species-list fish typed again: its list name, as before', 'Testus caeruleus' === fh_sci_line( $store, $order_id, 2 )['sci_name'] );

echo "5. The Fish groups tab: a group's Sci name is its line's\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Mystery Test Goby', 'sci_name' => 'Gobius sentus' ) ), $today );
$out      = Orders::check_in( $store, $store->order( $order_id ), $today, $settings, array( 'actor_id' => 7 ) );
$stay_id  = (int) $out['created'][0]['stay_id'];
$r        = Admin::identify_stay( $store, $store->stay( $stay_id, $today, $settings ), array( 'species' => 'Bicolor Test Goby', 'sci_name' => '', 'sci_typed' => '0' ), $base, $today, $settings );
$stay     = $store->stay( $stay_id, $today, $settings );
$sci      = Identify::stay_sci( $stay );
check( 'Correct fish… on a group: its line follows, the Sci name is empty and "sent as" is kept', ! empty( $r['ok'] ) && '' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && 'Gobius sentus' === $sci['sent'] && true === $sci['box'], json_encode( array( $r, $sci ) ) );
$r = Admin::identify_stay( $store, $stay, array( 'species' => 'Bicolor Test Goby', 'sci_name' => 'Gobius sentus', 'sci_typed' => '1' ), $base, $today, $settings );
check( '"Use it" on the Fish groups tab writes the line\'s Sci name (the fish itself unchanged)', ! empty( $r['ok'] ) && 'Gobius sentus' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && '' === Identify::stay_sci( $store->stay( $stay_id, $today, $settings ) )['sent'], json_encode( $r ) );
check( 'stay_sci(): a group from no order line has no box and no note', array( 'sci' => '', 'sent' => '', 'box' => false ) === Identify::stay_sci( array( 'species' => 'x', 'line_sci_sent_as' => 'y' ) ) );

echo "6. Data from before the update\n";
$old = array( 'id' => 5, 'species' => 'Blanked Test Fish', 'sci_name' => '', 'notes' => '[code AB-1] as written: Blankus', 'label_name' => 'Old Label' );
check( 'a Sci name blanked before 0.46.38.1 has no "sent as": nothing is shown, nothing invented, not counted', '' === Identify::sent_as( $old ) && array() === Identify::sci_to_look_up( array( $old ) ) );
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Blanked Test Fish', 'sci_name' => '', 'notes' => 'as written: Blankus olden' ) ), $today );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Unheard Test Fish', 'sci_name' => '', 'sci_typed' => '0' ), $today, $settings );
$line = fh_sci_line( $store, $order_id, 0 );
check( '…and correcting it later keeps no invented "sent as"; the notes and what the label said stay', null === $line['sci_sent_as'] && 'as written: Blankus olden' === $line['notes'] && 'Blanked Test Fish' === $line['label_name'], json_encode( $line ) );

echo "7. The page\n";
$src = (string) file_get_contents( dirname( __DIR__ ) . '/views/order.php' );
check( 'the order page shows the amber count beside "?? N to identify", linked to the first line', false !== strpos( $src, 'sci_to_look_up' ) && false !== strpos( $src, "'%d sci names to look up'" ) && false !== strpos( $src, 'href="#fh-cr-sci-' ) );
check( 'the line\'s note: "sent as: …", Use it, none (a field Save posts)', false !== strpos( $src, "'sent as: %s'" ) && false !== strpos( $src, 'fh-cr-sent-use' ) && false !== strpos( $src, "\$name( 'sci_sent_off' )" ) );
$panel = (string) file_get_contents( dirname( __DIR__ ) . '/views/identify-panel.php' );
check( 'the panel has a Sci name box with its note, Use it and none', false !== strpos( $panel, 'fh-cr-identify-sci' ) && false !== strpos( $panel, 'fh-cr-identify-sent-use' ) && false !== strpos( $panel, 'fh-cr-identify-sent-off' ) );
$stays = (string) file_get_contents( dirname( __DIR__ ) . '/views/stays.php' );
check( 'the Fish groups tab sends the group\'s Sci name to the panel and shows the note', false !== strpos( $stays, 'Identify::stay_sci' ) && false !== strpos( $stays, 'data-sci-box' ) );

echo "8. The schema\n";
$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wp_' );
$sql             = implode( "\n", Store::schema() );
check( 'schema 1.10: fh_order_lines.sci_sent_as VARCHAR(120) NULL and sci_sent_off TINYINT(1) NOT NULL DEFAULT 0', version_compare( Store::DB_VERSION, '1.10', '>=' ) && false !== strpos( $sql, "sci_sent_as VARCHAR(120) NULL,\n" ) && false !== strpos( $sql, 'sci_sent_off TINYINT(1) NOT NULL DEFAULT 0,' ) );
check( 'the gate waits for both columns', in_array( 'sci_sent_as', Store::REQUIRED_COLUMNS['order_lines'], true ) && in_array( 'sci_sent_off', Store::REQUIRED_COLUMNS['order_lines'], true ) );
$hyd = Store::hydrate_line( array( 'id' => 1, 'sci_sent_as' => ' Gobius ', 'sci_sent_off' => '1' ) );
check( 'hydrate_line() carries both', ' Gobius ' === $hyd['sci_sent_as'] && true === $hyd['sci_sent_off'] && null === Store::hydrate_line( array( 'sci_sent_as' => '' ) )['sci_sent_as'] );

echo "9. A split group that is another fish now never writes its line's Sci name\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus caeruleus', 'qty_received' => 4, 'qty_ordered' => 4 ) ), $today );
$out      = Orders::check_in( $store, $store->order( $order_id ), $today, $settings, array( 'actor_id' => 7 ) );
$s1       = (int) $out['created'][0]['stay_id'];
$split    = $store->split_stay( $store->stay( $s1, $today, $settings ), 2, $store->tank_by_number( 522 ), array( 'actor_id' => 7, 'source' => 'manual' ), $today, $settings, '' );
$s2       = (int) $split['stay_id'];
$r        = Admin::identify_stay( $store, $store->stay( $s2, $today, $settings ), array( 'species' => 'Mystery Test Goby', 'sci_name' => '', 'sci_typed' => '0' ), $base, $today, $settings );
check( 'the second group corrected to another fish: the line stays the tang (part), its Sci name kept', 'part' === $r['result']['line'] && 'Testus caeruleus' === fh_sci_line( $store, $order_id, 0 )['sci_name'], json_encode( $r ) );
$goby = $store->stay( $s2, $today, $settings );
check( 'stay_sci(): the goby group has no box and no note (its line names another fish)', array( 'sci' => '', 'sent' => '', 'box' => false ) === Identify::stay_sci( $goby ), json_encode( Identify::stay_sci( $goby ) ) );
check( 'stay_sci(): the tang group still has its line\'s box and name', array( 'sci' => 'Testus caeruleus', 'sent' => '', 'box' => true ) === Identify::stay_sci( $store->stay( $s1, $today, $settings ) ) );
$r = Admin::identify_stay( $store, $goby, array( 'species' => 'Mystery Test Goby', 'sci_name' => 'Testus caeruleus', 'sci_typed' => '0' ), $base, $today, $settings );
check( 'an untouched Save on the goby group (an old page posting a box) changes nothing on the tang line', 'Testus caeruleus' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && null === fh_sci_line( $store, $order_id, 0 )['sci_sent_as'] && empty( $r['result']['changed'] ), json_encode( array( $r, fh_sci_line( $store, $order_id, 0 ) ) ) );
Admin::identify_stay( $store, $store->stay( $s2, $today, $settings ), array( 'species' => 'Mystery Test Goby', 'sci_name' => 'Gobius typed', 'sci_typed' => '1' ), $base, $today, $settings );
check( 'a Sci name typed on the goby group never lands on the tang line or the tang group', 'Testus caeruleus' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && 'Testus caeruleus' === Identify::stay_sci( $store->stay( $s1, $today, $settings ) )['sci'] );
$r = Admin::identify_stay( $store, $store->stay( $s1, $today, $settings ), array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus corrected', 'sci_typed' => '1' ), $base, $today, $settings );
check( 'the tang group (the line\'s own fish) still writes its line\'s Sci name', 'Testus corrected' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && ! empty( $r['result']['changed'] ), json_encode( $r ) );

echo "9a. A split group's panel hides its Sci name box when its name would be stored nowhere (0.46.38.1 leftover)\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus caeruleus', 'qty_received' => 6, 'qty_ordered' => 6 ) ), $today );
$out      = Orders::check_in( $store, $store->order( $order_id ), $today, $settings, array( 'actor_id' => 7 ) );
$u1       = (int) $out['created'][0]['stay_id'];
$line_id  = (int) fh_sci_line( $store, $order_id, 0 )['id'];
$groups   = $store->line_groups( array( $line_id ) );
check( 'one group of its line: no other groups (a correction moves the line too, the box\'s name is stored)', array() === Identify::stay_others( $store->stay( $u1, $today, $settings ), $groups[ $line_id ] ?? array() ) && 1 === count( $groups[ $line_id ] ?? array() ) );
$split    = $store->split_stay( $store->stay( $u1, $today, $settings ), 2, $store->tank_by_number( 522 ), array( 'actor_id' => 7, 'source' => 'manual' ), $today, $settings, '' );
$u2       = (int) $split['stay_id'];
$split    = $store->split_stay( $store->stay( $u1, $today, $settings ), 2, $store->tank_by_number( 523 ), array( 'actor_id' => 7, 'source' => 'manual' ), $today, $settings, '' );
$u3       = (int) $split['stay_id'];
$groups   = $store->line_groups( array( $line_id, 0, $line_id ) );
check( 'line_groups(): every group of the line, oldest first, in one read', array( $u1, $u2, $u3 ) === array_column( $groups[ $line_id ] ?? array(), 'id' ), json_encode( $groups ) );
check( 'stay_others(): the fish of the OTHER groups', array( 'Blue Test Tang', 'Blue Test Tang' ) === Identify::stay_others( $store->stay( $u2, $today, $settings ), $groups[ $line_id ] ) );
$r = Admin::identify_stay( $store, $store->stay( $u2, $today, $settings ), array( 'species' => 'Nowhere Test Goby' ), $base, $today, $settings );
check( 'the panel\'s rule is the server\'s: another fish while the others are still the tang → the group changes alone ("part")', 'part' === $r['result']['line'] );
$groups = $store->line_groups( array( $line_id ) );
check( 'the goby part: no box (as before), so no others either', array() === Identify::stay_others( $store->stay( $u2, $today, $settings ), $groups[ $line_id ] ) );
check( 'the other tang part sees a tang and a goby', array( 'Blue Test Tang', 'Nowhere Test Goby' ) === Identify::stay_others( $store->stay( $u3, $today, $settings ), $groups[ $line_id ] ) );
Admin::identify_stay( $store, $store->stay( $u3, $today, $settings ), array( 'species' => 'Nowhere Test Goby' ), $base, $today, $settings );
$groups = $store->line_groups( array( $line_id ) );
check( 'the last tang part sees two gobies: picking the goby moves the line (its box is stored), anything else does not', array( 'Nowhere Test Goby', 'Nowhere Test Goby' ) === Identify::stay_others( $store->stay( $u1, $today, $settings ), $groups[ $line_id ] ) );
$r = Admin::identify_stay( $store, $store->stay( $u1, $today, $settings ), array( 'species' => 'Nowhere Test Goby', 'sci_name' => 'Gobius boxed', 'sci_typed' => '1' ), $base, $today, $settings );
check( '…and the server agrees: the last part made the goby, the line follows and stores the box', 'followed' === $r['result']['line'] && 'Gobius boxed' === fh_sci_line( $store, $order_id, 0 )['sci_name'], json_encode( array( $r['result']['line'], fh_sci_line( $store, $order_id, 0 )['sci_name'] ) ) );
check( 'stay_others(): an unknown group is its "??" name; a group from no order line has none', array( '?? Odd Fish' ) === Identify::stay_others( array( 'id' => 1, 'order_line_id' => 4, 'species' => 'Blue Test Tang', 'line_species' => 'Blue Test Tang' ), array( array( 'id' => 2, 'species' => 'Odd Fish', 'needs_id' => true ) ) ) && array() === Identify::stay_others( array( 'id' => 9, 'species' => 'x' ), array( array( 'id' => 8, 'species' => 'x', 'needs_id' => false ) ) ) );
$stays_view = (string) file_get_contents( dirname( __DIR__ ) . '/views/stays.php' );
check( 'the Fish groups tab hands the panel the other groups (data-sci-others), from one read of the lines\' groups', false !== strpos( $stays_view, 'data-sci-others="<?php echo esc_attr( (string) wp_json_encode( Identify::stay_others( $fh_stay, $fh_line_groups[' ) && false !== strpos( $stays_view, 'use ( $today, $sizes, $fh_states, $fh_line_groups )' ) && false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/class-admin.php' ), '$store->line_groups( array_column(' ) );

echo "9b. A split group of another fish corrected BACK to its line's fish keeps the line's own Sci name (0.46.38.1 leftover)\n";
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus owners', 'qty_received' => 4, 'qty_ordered' => 4 ) ), $today );
$out      = Orders::check_in( $store, $store->order( $order_id ), $today, $settings, array( 'actor_id' => 7 ) );
$t1       = (int) $out['created'][0]['stay_id'];
$split    = $store->split_stay( $store->stay( $t1, $today, $settings ), 2, $store->tank_by_number( 522 ), array( 'actor_id' => 7, 'source' => 'manual' ), $today, $settings, '' );
$t2       = (int) $split['stay_id'];
Admin::identify_stay( $store, $store->stay( $t2, $today, $settings ), array( 'species' => 'Nowhere Test Goby' ), $base, $today, $settings );
check( 'the split group made a goby (no box): the line is still the tang with its own typed Sci name', 'Testus owners' === fh_sci_line( $store, $order_id, 0 )['sci_name'] && false === Identify::stay_sci( $store->stay( $t2, $today, $settings ) )['box'] );
$r = Admin::identify_stay( $store, $store->stay( $t2, $today, $settings ), array( 'species' => 'Blue Test Tang' ), $base, $today, $settings );
$line = fh_sci_line( $store, $order_id, 0 );
check( '…corrected back to the tang (its panel has no box): the line follows and KEEPS "Testus owners" (the species list\'s "Testus caeruleus" never overwrites it), no "sent as"', 'followed' === $r['result']['line'] && 'Blue Test Tang' === $line['species'] && 'Testus owners' === $line['sci_name'] && null === $line['sci_sent_as'], json_encode( array( $r['result']['line'], $line['sci_name'], $line['sci_sent_as'] ) ) );
check( '…and both groups show the line\'s name again', 'Testus owners' === Identify::stay_sci( $store->stay( $t2, $today, $settings ) )['sci'] && 'Testus owners' === Identify::stay_sci( $store->stay( $t1, $today, $settings ) )['sci'] );
$store    = fh_sci_store();
$order_id = fh_sci_order( $store, array( array( 'species' => 'Blue Test Tang', 'sci_name' => 'Testus owners' ) ), $today );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Blue Test Tang' ), $today, $settings );
check( 'unchanged elsewhere: the line itself corrected to its own fish without a box (the phone, an older page) still takes the list name, as before', 'Testus caeruleus' === fh_sci_line( $store, $order_id, 0 )['sci_name'] );

echo "10. What the list shows is what is stored (the product's own first, as the list)\n";
$store    = fh_sci_store();
$listed   = Species::merge_candidates( array( array( 'product_id' => 31, 'name' => 'Lined Test Wrasse', 'common' => '', 'sci' => 'Testus productus' ) ), array( array( 'id' => 1, 'name' => 'Lined Test Wrasse', 'sci_name' => 'Testus lineatus', 'product_id' => 31 ) ) );
$folded   = Store::fold_species_rows( array( array( 'product_id' => 31, 'name' => 'Lined Test Wrasse', 'sci' => 'Testus productus' ) ), array( $store->species_by_name( 'Lined Test Wrasse' ) ) );
check( 'the list shows the product\'s own name when both have one', 'Testus productus' === $listed[0]['sci'] && 'Testus productus' === $folded[0]['sci'] );
check( 'record_sci() gives the same one', 'Testus productus' === Identify::record_sci( $store, $store->species_by_name( 'Lined Test Wrasse' ), 31 ) );
$order_id = fh_sci_order( $store, array( array( 'species' => 'Old Test Fish', 'sci_name' => 'Oldus' ), array( 'species' => 'Older Test Fish', 'sci_name' => 'Olderus' ), array( 'species' => 'Oldest Test Fish', 'sci_name' => 'Oldestus' ) ), $today );
fh_sci_correct( $store, $order_id, 0, array( 'species' => 'Lined Test Wrasse', 'product_id' => 31, 'sci_name' => 'Testus productus', 'sci_typed' => '0', 'sci_pick' => '1' ), $today, $settings );
check( 'picked with both names set: the line stores the name the box showed', 'Testus productus' === fh_sci_line( $store, $order_id, 0 )['sci_name'], json_encode( fh_sci_line( $store, $order_id, 0 ) ) );
// A species-list row the search shows on its own (its product's title did not match): the list shows the ROW's name.
fh_sci_correct( $store, $order_id, 1, array( 'species' => 'Lined Test Wrasse', 'product_id' => 31, 'sci_name' => 'Testus lineatus', 'sci_typed' => '0', 'sci_pick' => '1' ), $today, $settings );
check( 'picked as the species-list row (it showed the row\'s name): that one is stored', 'Testus lineatus' === fh_sci_line( $store, $order_id, 1 )['sci_name'], json_encode( fh_sci_line( $store, $order_id, 1 ) ) );
fh_sci_correct( $store, $order_id, 2, array( 'species' => 'Lined Test Wrasse', 'product_id' => 31, 'sci_name' => 'Forged name', 'sci_typed' => '0', 'sci_pick' => '1' ), $today, $settings );
check( 'a posted name that is on no record for a pick is never stored: the list\'s own rule', 'Testus productus' === fh_sci_line( $store, $order_id, 2 )['sci_name'] );

echo "11. A long name is cut by whole letters\n";
$long = str_repeat( 'a', 119 ) . "\u{00e9}tus";
$cut  = Identify::clean_sci( $long );
check( 'clean_sci(): at most 120 letters, never half a letter (the database would refuse the whole line)', 120 === mb_strlen( $cut, 'UTF-8' ) && mb_check_encoding( $cut, 'UTF-8' ) && "\u{00e9}" === mb_substr( $cut, -1, 1, 'UTF-8' ) );
check( 'Store::cut_chars(): the same for what the line stores', mb_check_encoding( Store::cut_chars( $long, 120 ), 'UTF-8' ) && 120 === mb_strlen( Store::cut_chars( $long, 120 ), 'UTF-8' ) && 'abc' === Store::cut_chars( 'abc', 120 ) );

fh_finish();
