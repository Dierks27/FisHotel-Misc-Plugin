<?php
/**
 * Unpack on the phone (0.46.36) — the bag sentence reader
 * (Unpack_Parser), pure: matched only against the order's own lines; the
 * owner's two sentences; inch marks and inch words are a size, never a
 * count; "two in 511" is never inches; "five eleven" / "5 11" = 511;
 * dead, total and live per tank; codes; two lines of one fish told apart
 * by the size said; a misheard name; a fish not on the order; a tank not
 * in the layout or not a Spa tank; did not come; two fish in one bag;
 * three alternatives choose the best. And the tank screen's parser:
 * inches mean no countdown (no_auto), the old phrases are unchanged.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-parser-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Parser;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Parser;

$sizes = array(
	array( 'slug' => 'small', 'label' => 'Small' ),
	array( 'slug' => 'medium', 'label' => 'Medium' ),
	array( 'slug' => 'large', 'label' => 'Large' ),
	array( 'slug' => '1-2', 'label' => '1-2"' ),
	array( 'slug' => '2-3', 'label' => '2-3"' ),
	array( 'slug' => '3-4', 'label' => '3-4"' ),
	array( 'slug' => '4-5', 'label' => '4-5"' ),
	array( 'slug' => '5-6', 'label' => '5-6"' ),
	array( 'slug' => '6-7', 'label' => '6-7"' ),
);
$lines = array(
	array( 'id' => 7, 'species' => 'Blonde Naso Tang', 'sci_name' => 'Naso elegans', 'label_name' => null, 'notes' => '[code ZX-221]', 'size_label' => '5-6"', 'size_slug' => '5-6', 'species_product_id' => 31 ),
	array( 'id' => 8, 'species' => 'Yellow Test Tang', 'sci_name' => 'Zebrasoma testus', 'label_name' => 'Yellow tang', 'notes' => '', 'size_label' => '2-3"', 'size_slug' => '2-3', 'species_product_id' => 32 ),
	array( 'id' => 9, 'species' => 'Yellow Test Tang', 'sci_name' => 'Zebrasoma testus', 'label_name' => null, 'notes' => '', 'size_label' => '3-4"', 'size_slug' => '3-4', 'species_product_id' => 32 ),
	array( 'id' => 10, 'species' => 'Powder Blue Test Tang', 'sci_name' => '', 'label_name' => null, 'notes' => '[as written: Acanthurus leuco. M]', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 11, 'species' => 'Lyretail Test Anthias', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 12, 'species' => 'Six Line Test Wrasse', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
);
$tanks = array();
foreach ( array( 511, 512, 513, 521, 522, 523, 524, 611, 621 ) as $n ) {
	$tanks[] = array( 'number' => $n, 'area' => 'spa', 'status' => 'active' );
}
foreach ( array( 121, 122 ) as $n ) {
	$tanks[] = array( 'number' => $n, 'area' => 'clean', 'status' => 'active' );
}

function bag_read( $text, $alts = array() ) {
	global $lines, $tanks, $sizes;
	return Unpack_Parser::bag( array_merge( array( $text ), $alts ), $lines, $tanks, $sizes, array( array( 'alias' => 'blond nassau', 'product_id' => 31, 'species' => 'Blonde Naso Tang' ) ) );
}

echo "1. The owner's sentences\n";
$r = bag_read( 'Check in a 6" Blonde naso into Tank 511' );
check( 'typed with an inch mark: line 7, one fish, 6 in, Tank 511, nothing to ask', 7 === $r['line_id'] && 1 === $r['qty'] && 6.0 === $r['inches'] && array( array( 'tank' => 511, 'qty' => null ) ) === $r['parts'] && array() === $r['needs'], json_encode( $r ) );
check( '6 inches is on the line between 5-6" and 6-7": the smaller, the other offered', '5-6' === $r['size']['slug'] && 2 === count( $r['size']['options'] ) && false === $r['size']['ask'] );
foreach ( array( 'check in a 6 inch blonde naso into tank 511', 'check in a six inch blonde naso into tank five eleven', 'blonde naso six inch five eleven', 'check in a 6-inch blonde naso in 511', 'a 6 in blonde naso 5 11', 'check in a six inches blonde naso into tank 511', 'Check in a 6″ Blonde naso into Tank 511', "check in a 6'' blonde naso into tank 511" ) as $said ) {
	$r = bag_read( $said );
	check( '"' . $said . '": the same bag (no count said = null: the phone makes it 1)', 7 === $r['line_id'] && in_array( $r['qty'], array( 1, null ), true ) && 6.0 === $r['inches'] && 1 === count( $r['parts'] ) && 511 === $r['parts'][0]['tank'], json_encode( $r ) );
}
$r = bag_read( 'four yellow tangs, one dead, two in 512 and two in 513' );
check( 'four yellow tangs, one dead, two in 512 and two in 513: 4 said, 1 dead, 2 + 2', 4 === $r['qty'] && 1 === $r['dead'] && array( array( 'tank' => 512, 'qty' => 2 ), array( 'tank' => 513, 'qty' => 2 ) ) === $r['parts'], json_encode( $r ) );
check( '…two lines of yellow tang and no size said: asked, both offered, never guessed', 0 === $r['line_id'] && in_array( 'species', $r['needs'], true ) && 2 <= count( $r['candidates'] ) && array( 8, 9 ) === array_values( array_intersect( array( 8, 9 ), array_column( $r['candidates'], 'line_id' ) ) ) );
$r = bag_read( 'four three and a half inch yellow tangs, one dead, two in 512 and two in 513' );
check( '…the size said picks the line (3.5 in → the 3-4" line)', 4 === $r['qty'] && 9 === $r['line_id'], json_encode( $r ) );
$r = bag_read( 'three yellow tangs two and a half inch two in 511 and one in 512' );
check( '"two and a half inch" is 2.5 in → 2-3", which tells the two yellow tang lines apart', 3 === $r['qty'] && 2.5 === $r['inches'] && '2-3' === $r['size']['slug'] && 8 === $r['line_id'] && array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 512, 'qty' => 1 ) ) === $r['parts'], json_encode( $r ) );

echo "2. Counts, dead and tanks\n";
$r = bag_read( 'four blonde naso one dead 511' );
check( 'four blonde naso one dead 511: 4 in the bag, 1 dead, Tank 511 takes the rest', 7 === $r['line_id'] && 4 === $r['qty'] && 1 === $r['dead'] && array( array( 'tank' => 511, 'qty' => null ) ) === $r['parts'] );
$r = bag_read( 'two in 511 and two in 521 blonde naso' );
check( 'no total said: 2 + 2 alive', null === $r['qty'] && array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 521, 'qty' => 2 ) ) === $r['parts'] && 7 === $r['line_id'] );
$r = bag_read( 'two powder blues both dead' );
check( 'two powder blues both dead: 2, all dead, no tank', 10 === $r['line_id'] && 2 === $r['qty'] && $r['dead_all'] && array() === $r['parts'] );
$r = bag_read( 'one powder blue dead on arrival' );
check( 'dead on arrival', 10 === $r['line_id'] && 1 === $r['qty'] && $r['dead_all'] );
$r = bag_read( 'three anthias 1 DOA two died in 512' );
check( '1 DOA is the dead count (the first one said)', 11 === $r['line_id'] && 3 === $r['qty'] && 1 === $r['dead'] );
$r = bag_read( 'two in 511 blonde naso' );
check( '"two in 511" is two fish into 511, never 2 inches', null === $r['inches'] && array( array( 'tank' => 511, 'qty' => 2 ) ) === $r['parts'] );
$r = bag_read( 'six line wrasse 6 in tank 522' );
check( '"6 in tank 522" is six into 522, never inches; "six line" stays a name', null === $r['inches'] && 12 === $r['line_id'] && array( array( 'tank' => 522, 'qty' => 6 ) ) === $r['parts'], json_encode( $r ) );
$r = bag_read( 'a medium yellow tang' );
check( 'a medium yellow tang: 1, the size Medium (the list has it)', 1 === $r['qty'] && 'medium' === $r['size']['slug'] && array() === $r['parts'] );
$r = bag_read( 'code ZX-221 two 513' );
check( 'code ZX-221 two 513: the line of that code, two into 513', 7 === $r['line_id'] && array( array( 'tank' => 513, 'qty' => 2 ) ) === $r['parts'] && 'zx221' === $r['code'], json_encode( $r ) );
$r = bag_read( 'acanthurus leuco 2 in 511' );
check( 'the supplier\'s own wording ([as written: …]) finds the line', 10 === $r['line_id'] );
$r = bag_read( 'two yellow tang 3.5 inch into 512' );
check( '3.5 inch: the 3-4" yellow tang line', 9 === $r['line_id'] && 3.5 === $r['inches'] );
$r = bag_read( 'three and a half inch yellow tang into 512' );
check( 'three and a half inch: 3.5', 3.5 === $r['inches'] && 9 === $r['line_id'] );

echo "3. Refusals and questions\n";
$r = bag_read( 'a blonde naso into tank 999' );
check( 'a tank that does not exist: named, asked', array( 999 ) === $r['unknown_tanks'] && in_array( 'tank', $r['needs'], true ) && array() === $r['parts'] );
$r = bag_read( 'a blonde naso into tank 121' );
check( 'a Clean Room tank: named, asked', array( 121 ) === $r['not_spa'] && in_array( 'tank', $r['needs'], true ) );
$r = bag_read( 'two flame angels into 511' );
check( 'a fish not on the order: refused plainly (its name kept for "Add it to this order")', 0 === $r['line_id'] && 'Flame Angels' === $r['not_on_order'] && in_array( 'species', $r['needs'], true ), json_encode( $r ) );
$r = bag_read( 'a clown trigger into 522' );
check( 'a fish not on the order that shares no word with a line: not on the order', 0 === $r['line_id'] && 'Clown Trigger' === $r['not_on_order'] );
$r = Unpack_Parser::bag( array( 'a clown trigger into 522' ), array( array( 'id' => 5, 'species' => 'Orange Test Clown', 'notes' => '' ) ), $tanks, $sizes );
check( 'one word shared with a line ("a clown trigger" against Orange Test Clown) is not that line: asked, the line offered', 0 === $r['line_id'] && 'Clown Trigger' === $r['not_on_order'] && 5 === $r['candidates'][0]['line_id'] );
$r = bag_read( 'two six line wrasse into 522' );
check( 'a count said first, then a name with a number word in it', 12 === $r['line_id'] && 2 === $r['qty'] );
$r = bag_read( 'a blonde naso' );
check( 'no size said, no tank said: the bag still reads', 7 === $r['line_id'] && null === $r['size'] && array() === $r['parts'] && 1 === $r['qty'] );
$r = bag_read( 'a nine inch blonde naso' );
check( 'a size no list size holds (9 in): asked, never guessed', 7 === $r['line_id'] && true === $r['size']['ask'] && array() === $r['size']['options'] && in_array( 'size', $r['needs'], true ) );
$r = bag_read( 'a naso and two anthias' );
check( 'two fish in one sentence: one bag at a time', 'multi' === $r['intent'] );
$r = bag_read( 'the powder blues did not come' );
check( 'did not come', 'not_came' === $r['intent'] && 10 === $r['line_id'] );
$r = bag_read( "the anthias didn't come" );
check( "didn't come", 'not_came' === $r['intent'] && 11 === $r['line_id'] );
$r = bag_read( 'no powder blues' );
check( '"no powder blues" = did not come', 'not_came' === $r['intent'] && 10 === $r['line_id'] );
$r = bag_read( '' );
check( 'nothing heard', 'empty' === $r['intent'] && 0 === $r['line_id'] );

echo "4. Misheard names and the three alternatives\n";
$r = bag_read( 'a blond nassau into 511' );
check( 'misheard "blond nassau": the alias learned for the line finds it', 7 === $r['line_id'], json_encode( $r ) );
$r = bag_read( 'a blond naso into 511' );
check( 'misheard "blond naso": close enough to the line\'s name', 7 === $r['line_id'] );
$r = bag_read( 'a blank nose oh into 511', array( 'a blonde naso into 511', 'a bland nasal into 511' ) );
check( 'three alternatives: the one that matches a line best wins', 7 === $r['line_id'] && 'a blonde naso into 511' === $r['heard'] );
$r = bag_read( 'six line wrasse into 522' );
check( 'number words of a name stay with the name when they are the only number', 12 === $r['line_id'] && null === $r['qty'] && 'six line wrasse' === $r['words'], json_encode( $r ) );
$r = bag_read( 'a six line wrasse into 512' );
check( '"a six line wrasse": one fish (never six), the name keeps "six"', 12 === $r['line_id'] && in_array( $r['qty'], array( 1, null ), true ) && 'six line wrasse' === $r['words'] && array( array( 'tank' => 512, 'qty' => null ) ) === $r['parts'], json_encode( $r ) );
$r = bag_read( 'one six line wrasse' );
check( '"one six line wrasse": one fish, the name keeps "six"', 12 === $r['line_id'] && 1 === $r['qty'] && 'six line wrasse' === $r['words'], json_encode( $r ) );
$r = bag_read( 'two six line wrasse into 522' );
check( '"two six line wrasse": two fish', 12 === $r['line_id'] && 2 === $r['qty'], json_encode( $r ) );

echo "4b. Tanks one after another without \"and\"; two sizes in one bag\n";
$r = bag_read( 'three powder blues two in 611 one in 621' );
check( 'three powder blues two in 611 one in 621: 2 + 1, no tank lost', 10 === $r['line_id'] && 3 === $r['qty'] && array( array( 'tank' => 611, 'qty' => 2 ), array( 'tank' => 621, 'qty' => 1 ) ) === $r['parts'], json_encode( $r ) );
$r = bag_read( 'three six line wrasse two in 611 one in 621' );
check( '…also with a number word in the name', 12 === $r['line_id'] && 3 === $r['qty'] && array( array( 'tank' => 611, 'qty' => 2 ), array( 'tank' => 621, 'qty' => 1 ) ) === $r['parts'], json_encode( $r ) );
$r = bag_read( 'blonde naso two in 999 one in 611' );
check( 'a tank not in the layout in that run is still named', array( 999 ) === $r['unknown_tanks'] && array( array( 'tank' => 611, 'qty' => 1 ) ) === $r['parts'], json_encode( $r ) );
$r = bag_read( 'a six inch and a four inch blonde naso' );
check( 'two sizes in one sentence: two fish — one bag at a time', 'multi' === $r['intent'], json_encode( $r ) );
$r = bag_read( 'a six inch blonde naso, six inches, into 511' );
check( 'the same size said twice is one size', 'bag' === $r['intent'] && 6.0 === $r['inches'], json_encode( $r ) );

echo "5. The tank screen's parser\n";
$ctx = array( 'tank' => 521, 'tanks' => array_map( static function ( $t ) { return array( 'number' => $t['number'], 'building' => (int) floor( $t['number'] / 100 ) * 100, 'area' => $t['area'], 'level' => 1, 'position' => 1, 'status' => 'active' ); }, $tanks ), 'species' => array( array( 'product_id' => 31, 'name' => 'Blonde Naso Tang', 'variants' => array( array( 'text' => 'Blonde Naso Tang', 'kind' => 'title' ) ) ) ), 'today' => '2026-12-15', 'sizes' => $sizes );
$p   = Parser::parse( 'Check in a 6" Blonde naso into Tank 511', $ctx );
check( 'the owner\'s sentence on a tank screen: 1 fish, size 5-6", Tank 511 (not the page\'s 521), never counted down', 'arrival' === $p['intent'] && 1 === $p['qty'] && 511 === $p['tank'] && '5-6' === $p['size']['slug'] && true === $p['no_auto'], json_encode( $p ) );
$p = Parser::parse( 'four blonde naso in 511', $ctx );
check( 'an arrival without inches: counted down as before (no no_auto key)', ! isset( $p['no_auto'] ) && 4 === $p['qty'] );

// Sample codes are plainly invented ("ZX-221"): none starts with the prefix the earlier samples used.
$old_prefix = 'N' . 'S';
$code_like = array();
foreach ( array_merge( glob( dirname( __DIR__ ) . '/*.php' ), glob( __DIR__ . '/*.php' ), array( dirname( __DIR__ ) . '/README.md' ) ) as $file ) {
	if ( preg_match( '/\b' . $old_prefix . '-\d{3}\b/', (string) file_get_contents( $file ) ) ) {
		$code_like[] = basename( $file );
	}
}
check( 'sample supplier codes use an invented prefix (ZX-221), never the old prefix', array() === $code_like, implode( ', ', $code_like ) );

fh_finish();
