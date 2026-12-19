<?php
/**
 * Unpack on the phone (0.46.38.1) — the owner's lead words ("Confirmed
 * received", "Received", "Confirm", "Check in"), read by Unpack_Parser in
 * any capitals, with or without "a", "the", "of", "please"; every way a
 * speech engine writes a size (4", 4 inch, 4 inches, 4 in, four inch,
 * 4 and a half inch, 4.5 inch, 4 1/2 inch, 4½ inch); and the trap: "two
 * four inch" heard as "24 inch" — a two-digit size above the phone's
 * largest inch choice is never taken silently and never refused flatly:
 * the split reading (2 fish · 4 in) is offered as a tap.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-voice-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Unpack_Parser;

$sizes = array(
	array( 'slug' => 'small', 'label' => 'Small' ),
	array( 'slug' => '1-2', 'label' => '1-2"' ),
	array( 'slug' => '2-3', 'label' => '2-3"' ),
	array( 'slug' => '3-4', 'label' => '3-4"' ),
	array( 'slug' => '4-5', 'label' => '4-5"' ),
	array( 'slug' => '5-6', 'label' => '5-6"' ),
	array( 'slug' => '6-7', 'label' => '6-7"' ),
);
$lines = array(
	array( 'id' => 1, 'species' => 'Purple Test Firefish', 'sci_name' => '', 'label_name' => 'Purple Firefish', 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 2, 'species' => 'Blonde Naso Tang', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 3, 'species' => 'Yellow Test Tang', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 4, 'species' => 'Six Line Test Wrasse', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 6, 'species' => 'Tank Test Blenny', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
	array( 'id' => 5, 'species' => 'Two Spot Test Goby', 'sci_name' => '', 'label_name' => null, 'notes' => '', 'size_label' => null, 'size_slug' => null, 'species_product_id' => null ),
);
$tanks = array();
foreach ( array( 511, 512, 513, 521, 522, 523 ) as $n ) {
	$tanks[] = array( 'number' => $n, 'area' => 'spa', 'status' => 'active' );
}

function heard( $text ) {
	global $lines, $tanks, $sizes;
	return Unpack_Parser::bag( array( $text ), $lines, $tanks, $sizes );
}

/** line, qty, inches, tanks, needs — as one string to compare. */
function said_as( array $r ) {
	return $r['intent'] . ' line ' . $r['line_id'] . ' qty ' . var_export( $r['qty'], true ) . ' in ' . var_export( $r['inches'], true ) . ' size ' . ( $r['size'] ? $r['size']['slug'] : '-' ) . ' tanks ' . implode( ',', array_map( static function ( $p ) { return $p['tank'] . ':' . var_export( $p['qty'], true ); }, $r['parts'] ) ) . ' needs ' . implode( ',', $r['needs'] );
}

echo "1. The owner's sentences\n";
$want = 'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ';
foreach ( array(
	'Confirmed received 2 4 inch Purple Firefish in tank 521',
	'confirmed received 2 4 inch purple firefish in tank 521',
	'CONFIRMED RECEIVED 2 4 INCH PURPLE FIREFISH IN TANK 521',
	'Received 2 four inch purple firefish into tank 521',
	'Please confirm the 2 of the 4 inch Purple Firefish in tank 521',
	'Confirmed received two four inch purple firefish in tank five twenty one',
	'Confirmed, received 2 4" Purple Firefish in tank 521.',
	'Confirm received 2 4 inches Purple Firefish into tank 521',
	'Confirmed received 2 4 in Purple Firefish in tank 521',
) as $said ) {
	check( '"' . $said . '": 2 fish, 4 in, Purple Firefish, Tank 521', $want === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}
check( '"Confirm 1 six inch blonde naso tank 511": 1 fish, 6 in, Blonde Naso, Tank 511', 'bag line 2 qty 1 in 6.0 size 5-6 tanks 511:NULL needs ' === said_as( heard( 'Confirm 1 six inch blonde naso tank 511' ) ), said_as( heard( 'Confirm 1 six inch blonde naso tank 511' ) ) );
check( '"Check in a 6 inch Blonde naso into Tank 511" (unchanged)', 'bag line 2 qty 1 in 6.0 size 5-6 tanks 511:NULL needs ' === said_as( heard( 'Check in a 6 inch Blonde naso into Tank 511' ) ), said_as( heard( 'Check in a 6 inch Blonde naso into Tank 511' ) ) );
check( '"the yellow test tang did not come" (unchanged)', 'not_came' === heard( 'the yellow test tang did not come' )['intent'] && 3 === heard( 'the yellow test tang did not come' )['line_id'] );
check( '"confirmed the yellow test tang did not come": still did not come', 'not_came' === heard( 'confirmed the yellow test tang did not come' )['intent'] && 3 === heard( 'confirmed the yellow test tang did not come' )['line_id'] );
check( 'the lead words are no part of a fish name', 'purple firefish' === heard( 'Confirmed received 2 4 inch Purple Firefish in tank 521' )['words'] && 'blonde naso' === heard( 'Confirm 1 six inch blonde naso tank 511' )['words'], heard( 'Confirm 1 six inch blonde naso tank 511' )['words'] );
check( 'a lead word scores the line as well as no lead word', heard( 'Confirmed received 2 4 inch Purple Firefish in tank 521' )['score'] === heard( '2 4 inch Purple Firefish in tank 521' )['score'] );

echo "2. A size, every way it is written\n";
foreach ( array(
	'4"'                => 4.0,
	'4 inch'            => 4.0,
	'4 inches'          => 4.0,
	'4 in'              => 4.0,
	'four inch'         => 4.0,
	'4-inch'            => 4.0,
	'4 and a half inch' => 4.5,
	'four and a half inch' => 4.5,
	'4.5 inch'          => 4.5,
	'4 1/2 inch'        => 4.5,
	'4 1/2"'            => 4.5,
	'4-1/2 inch'        => 4.5,
	'4½ inch'           => 4.5,
	'4 ½ inch'          => 4.5,
) as $size => $inches ) {
	$r = heard( 'Received 2 ' . $size . ' Purple Firefish in tank 521' );
	check( '"' . $size . '" = ' . $inches . ' in, 2 fish', $inches === $r['inches'] && 2 === $r['qty'] && 1 === $r['line_id'] && array() === $r['needs'], said_as( $r ) );
}
$r = heard( 'Received a 4 1/2 inch blonde naso tank 511' );
check( '"a 4 1/2 inch": 1 fish, 4.5 in (the 1 and the 2 are no count, no tank)', 1 === $r['qty'] && 4.5 === $r['inches'] && 2 === $r['line_id'] && array( 511 ) === array_column( $r['parts'], 'tank' ), said_as( $r ) );
$r = heard( 'six line test wrasse 6 in tank 522' );
check( '"6 in tank 522" is still six into 522, and "six line" a name (unchanged)', null === $r['inches'] && 4 === $r['line_id'] && array( array( 'tank' => 522, 'qty' => 6 ) ) === $r['parts'], said_as( $r ) );
$r = heard( 'received a six inch blonde naso tank 511' );
check( '"6 inch is a size, never 6 fish" (unchanged)', 1 === $r['qty'] && 6.0 === $r['inches'], said_as( $r ) );

echo "3. The trap: \"two four inch\" heard as \"24 inch\"\n";
check( 'the phone\'s largest inch choice is 8 (Unpack_Parser::MAX_INCH_CHOICE)', 8 === Unpack_Parser::MAX_INCH_CHOICE );
foreach ( array( 'Confirmed received 24 inch Purple Firefish in tank 521', 'Confirmed received 24" purple firefish tank 521', 'received twenty four inch purple firefish in tank 521', 'received twenty-four inch purple firefish in tank 521', 'received 24 inches purple firefish tank 521', 'received 24-inch purple firefish tank 521' ) as $said ) {
	$r = heard( $said );
	check( '"' . $said . '": never taken — asked, the split reading 2 fish · 4 in offered', in_array( 'split', $r['needs'], true ) && is_array( $r['split'] ) && 2 === $r['split']['qty'] && 4.0 === $r['split']['inches'] && '3-4' === $r['split']['size']['slug'] && 1 === $r['line_id'] && array( 521 ) === array_column( $r['parts'], 'tank' ), wp_json_encode( $r ) );
}
$r = heard( 'Confirmed received 24 inch Purple Firefish in tank 521' );
check( '…24 in is no size on the list: offered only as the split (whole: none)', null === $r['split']['whole'], wp_json_encode( $r['split'] ) );
$big = array_merge( $sizes, array( array( 'slug' => '7-up', 'label' => '7"+' ) ) );
$r2  = Unpack_Parser::bag( array( 'received 24 inch purple firefish tank 521' ), $lines, $tanks, $big );
check( 'a list with a size that holds 24 in ("7"+"): still asked, both offered — 2 fish · 4 in, or 1 fish · 24 in (7"+)', in_array( 'split', $r2['needs'], true ) && 2 === $r2['split']['qty'] && array( 'qty' => 1, 'inches' => 24.0, 'slug' => '7-up', 'label' => '7"+' ) === $r2['split']['whole'], wp_json_encode( $r2['split'] ) );
foreach ( array( 'received 12 inch purple firefish tank 521' => array( 1, 2.0 ), 'received 36 inch purple firefish tank 521' => array( 3, 6.0 ), 'received 99 inch purple firefish tank 521' => array( 9, 9.0 ) ) as $said => $split ) {
	$r = heard( $said );
	check( '"' . $said . '": offered as ' . $split[0] . ' fish · ' . $split[1] . ' in', $split[0] === $r['split']['qty'] && $split[1] === $r['split']['inches'], wp_json_encode( $r['split'] ) );
}
foreach ( array( 'received 20 inch purple firefish tank 521', 'received 10 inch purple firefish tank 521' ) as $said ) {
	$r = heard( $said );
	check( '"' . $said . '": no split (0 inches is no size) — the size is asked, never taken', null === $r['split'] && in_array( 'size', $r['needs'], true ), wp_json_encode( $r ) );
}
foreach ( array( 'received 3 24 inch purple firefish tank 521' => 3, 'received a 24 inch purple firefish tank 521' => 1, 'received 1 24 inch purple firefish tank 521' => 1 ) as $said => $count ) {
	$r = heard( $said );
	check( '"' . $said . '": a count said just before is part of the doubt — still asked, 2 fish · 4 in offered (no size holds 24 in)', in_array( 'split', $r['needs'], true ) && 2 === $r['split']['qty'] && 4.0 === $r['split']['inches'] && null === $r['split']['whole'] && ! in_array( 'size', $r['needs'], true ), wp_json_encode( $r ) );
}
foreach ( array( 'received 8 inch purple firefish tank 521', 'received 7 inch purple firefish tank 521', 'received 2 6 inch purple firefish tank 521' ) as $said ) {
	check( '"' . $said . '": a size within the choices: no split', null === heard( $said )['split'] );
}
check( 'every reading carries split (null when none)', array_key_exists( 'split', heard( '' ) ) && null === heard( 'a blonde naso' )['split'] );

echo "3b. Every other shape of a size above the inch choices: asked, never taken (0.46.38.1 review)\n";
foreach ( array(
	'received 24 in purple firefish in tank 521'          => array( 2, 4.0 ),
	'Received 24 in purple firefish tank 521'             => array( 2, 4.0 ),
	'received 24 and a half inch purple firefish tank 521' => array( 2, 4.5 ),
	'received 24.5 inch purple firefish tank 521'         => array( 2, 4.5 ),
	'received 24 1/2 inch purple firefish tank 521'       => array( 2, 4.5 ),
) as $said => $split ) {
	foreach ( array( 'short list' => $sizes, 'a list with 7"+' => $big ) as $which => $list ) {
		$r = Unpack_Parser::bag( array( $said ), $lines, $tanks, $list );
		check( '"' . $said . '" (' . $which . '): asked, ' . $split[0] . ' fish · ' . $split[1] . ' in offered', in_array( 'split', $r['needs'], true ) && $split[0] === $r['split']['qty'] && $split[1] === $r['split']['inches'] && 1 === $r['line_id'], wp_json_encode( $r ) );
	}
}
foreach ( array( 'received a 24 inch purple firefish tank 521' => 1, 'received 1 24 inch purple firefish tank 521' => 1, 'received 2 twenty four inch purple firefish tank 521' => 2, 'received 3 24 inch purple firefish tank 521' => 3 ) as $said => $count ) {
	$r = Unpack_Parser::bag( array( $said ), $lines, $tanks, $big );
	check( '"' . $said . '" with 7"+ on the list: asked — 2 fish · 4 in, or ' . $count . ' fish · 24 in (7"+)', in_array( 'split', $r['needs'], true ) && 2 === $r['split']['qty'] && 4.0 === $r['split']['inches'] && array( 'qty' => $count, 'inches' => 24.0, 'slug' => '7-up', 'label' => '7"+' ) === $r['split']['whole'], wp_json_encode( $r['split'] ) );
}
foreach ( array( 'received 20 inch purple firefish tank 521', 'received 245 inch purple firefish tank 521', 'received 10 inch purple firefish tank 521' ) as $said ) {
	$r = Unpack_Parser::bag( array( $said ), $lines, $tanks, $big );
	check( '"' . $said . '" with 7"+ on the list: no split, yet asked — only 1 fish · ' . $r['inches'] . ' in (7"+) offered', in_array( 'split', $r['needs'], true ) && null === $r['split']['qty'] && is_array( $r['split']['whole'] ) && 1 === $r['split']['whole']['qty'], wp_json_encode( $r ) );
	$r = heard( $said );
	check( '"' . $said . '" with no size holding it: the size is asked', null === $r['split'] && in_array( 'size', $r['needs'], true ), wp_json_encode( $r ) );
}
foreach ( array( 'received 2 for inch purple firefish tank 521', 'received two for inch purple firefish tank 521', 'received 2 fore inch purple firefish tank 521' ) as $said ) {
	$r = heard( $said );
	check( '"' . $said . '": "for" before inch is four — 2 fish · 4 in', 2 === $r['qty'] && 4.0 === $r['inches'] && 1 === $r['line_id'] && array() === $r['needs'], said_as( $r ) );
}
foreach ( array( 'received 3 to inch purple firefish tank 521', 'received 3 too inch purple firefish tank 521' ) as $said ) {
	$r = heard( $said );
	check( '"' . $said . '": "to" before inch is two — 3 fish · 2 in', 3 === $r['qty'] && 2.0 === $r['inches'] && array() === $r['needs'], said_as( $r ) );
}
foreach ( array( 'received 8 inch purple firefish tank 521', 'received 8.5 inch purple firefish tank 521', 'received 9 inch purple firefish tank 521' ) as $said ) {
	$r = Unpack_Parser::bag( array( $said ), $lines, $tanks, $big );
	check( '"' . $said . '" (one digit) with 7"+ on the list: taken as said, no question', null === $r['split'] && array() === $r['needs'], wp_json_encode( $r ) );
}

echo "3c. \"N in\" before a fish name that starts with a number word: a size, never a lost number (0.46.38.1 review)\n";
foreach ( array(
	'Received 3 4 in six line test wrasse into tank 512'           => 'bag line 4 qty 3 in 4.0 size 3-4 tanks 512:NULL needs ',
	'Check in a 4 in six line test wrasse into tank 512'           => 'bag line 4 qty 1 in 4.0 size 3-4 tanks 512:NULL needs ',
	'Confirmed received a five in six line test wrasse into tank 521' => 'bag line 4 qty 1 in 5.0 size 4-5 tanks 521:NULL needs ',
	'Received 2 4 in two spot test goby tank 511'                  => 'bag line 5 qty 2 in 4.0 size 3-4 tanks 511:NULL needs ',
	'received 2 4 in two spot test goby in tank 511'               => 'bag line 5 qty 2 in 4.0 size 3-4 tanks 511:NULL needs ',
	'Received 2 four in six line test wrasse tank 512'             => 'bag line 4 qty 2 in 4.0 size 3-4 tanks 512:NULL needs ',
	'Received 3 4 inch six line test wrasse into tank 512'         => 'bag line 4 qty 3 in 4.0 size 3-4 tanks 512:NULL needs ',
	'six line test wrasse 6 in tank 522'                           => 'bag line 4 qty NULL in NULL size - tanks 522:6 needs ',
	'two six line test wrasse in 512'                              => 'bag line 4 qty 2 in NULL size - tanks 512:NULL needs ',
	'four yellow test tangs one dead two in 512 and two in 513'    => 'bag line 3 qty 4 in NULL size - tanks 512:2,513:2 needs ',
	'blonde naso tang 2 in five eleven'                            => 'bag line 2 qty NULL in NULL size - tanks 511:2 needs ',
	'Received 3 4 in tank test blenny into tank 522'               => 'bag line 6 qty 3 in 4.0 size 3-4 tanks 522:NULL needs ',
	'Check in a 5 in tank test blenny in 512'                      => 'bag line 6 qty 1 in 5.0 size 4-5 tanks 512:NULL needs ',
	'tank test blenny 2 in tank 512'                               => 'bag line 6 qty NULL in NULL size - tanks 512:2 needs ',
	'received 2 tank test blenny in tank five twelve'              => 'bag line 6 qty 2 in NULL size - tanks 512:NULL needs ',
) as $said => $want ) {
	check( '"' . $said . '"', $want === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}

echo "3d. \"N in\" before a place word is a tank, never inches; \"in\" is inches only before a fish on the order (0.46.38.1 review)\n";
foreach ( array( 'spa', 'SPA', 'QT', 'quarantine', 'system', 'bin', 'number', 'thank' ) as $place ) {
	$said = 'Received 2 purple firefish 2 in ' . $place . ' 521';
	// Spa and QT name the tank as "tank" does (0.46.38.1): the 2 said before it are that tank's, as in "2 in 521".
	$tank = in_array( strtolower( $place ), array( 'spa', 'qt' ), true ) ? '521:2' : '521:NULL';
	check( '"' . $said . '": 2 fish, no size, Tank 521', 'bag line 1 qty 2 in NULL size - tanks ' . $tank . ' needs ' === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}
foreach ( array(
	'Received 1 in spa 521 yellow test tang'                     => 'bag line 3 qty NULL in NULL size - tanks 521:1 needs ',
	'Received 3 yellow test tang 2 in spa 521 and 1 in spa 522'  => 'bag line 3 qty 3 in NULL size - tanks 521:2,522:1 needs ',
	'Received 4 yellow test tang 2 in QT 521 and 2 in qt 522'    => 'bag line 3 qty 4 in NULL size - tanks 521:2,522:2 needs ',
	'Received 4 yellow test tang 2 in the spa 521 and 2 into spa 522' => 'bag line 3 qty 4 in NULL size - tanks 521:2,522:2 needs ',
	'Received 3 in six line test wrasse'                          => 'bag line 4 qty 3 in NULL size - tanks  needs ',
	'Received 2 4 in purple firefish into tank 521'               => 'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ',
	'Received 2 4 in purple firefish in spa 521'                  => 'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ',
	'Received a 4 in yellow test tang in QT 512'                  => 'bag line 3 qty 1 in 4.0 size 3-4 tanks 512:NULL needs ',
) as $said => $want ) {
	check( '"' . $said . '"', $want === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}
$r = heard( 'Received 2 in spa 521 4 inch yellow test tang' );
check( '"Received 2 in spa 521 4 inch yellow test tang": one bag of 2 at 4 in, never "one bag at a time" (the 2 are Tank 521\'s, as in "2 in 521")', 'bag' === $r['intent'] && ( 2 === $r['qty'] || ( null === $r['qty'] && array( array( 'tank' => 521, 'qty' => 2 ) ) === $r['parts'] ) ) && 4.0 === $r['inches'] && 3 === $r['line_id'], said_as( $r ) );

foreach ( array(
	'received 2 for in purple firefish tank 521'  => 'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ',
	'received two fore in purple firefish in 521' => 'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ',
	'received 3 to in purple firefish tank 521'   => 'bag line 1 qty 3 in 2.0 size 1-2 tanks 521:NULL needs ',
	'received 2 ate inch purple firefish tank 521' => 'bag line 1 qty 2 in 8.0 size  tanks 521:NULL needs size',
	'received 2 ate in purple firefish tank 521'  => 'bag line 1 qty 2 in 8.0 size  tanks 521:NULL needs size',
	'received 2 purple firefish 2 to in spa 521'  => 'bag line 1 qty 2 in NULL size - tanks 521:NULL needs ',
) as $said => $want ) {
	check( '"' . $said . '": a sound-alike before "in" / "inch" is the number', $want === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}

echo "3e. \"the\" / \"of\" between the size and the name (0.46.38.1, the review's leftovers)\n";
foreach ( array(
	'Check in a 4 in the six line test wrasse'  => 'bag line 4 qty 1 in 4.0 size 3-4 tanks  needs ',
	'Received a 4 in the purple firefish'       => 'bag line 1 qty 1 in 4.0 size 3-4 tanks  needs ',
	'Received 2 4 in the purple firefish'       => 'bag line 1 qty 2 in 4.0 size 3-4 tanks  needs ',
	'Received 3 4 in of the purple firefish'    => 'bag line 1 qty 3 in 4.0 size 3-4 tanks  needs ',
	'Received 2 in the six line test wrasse'    => 'bag line 4 qty 2 in NULL size - tanks  needs ',
	'Received 2 in the 521'                     => 'bag line 0 qty NULL in NULL size - tanks 521:2 needs species',
) as $said => $want ) {
	check( '"' . $said . '"', $want === said_as( heard( $said ) ), said_as( heard( $said ) ) );
}
$r = heard( 'Received 24 in the purple firefish' );
check( '"Received 24 in the purple firefish": asked as "2 fish · 4 in", never 24 fish', in_array( 'split', $r['needs'], true ) && 2 === $r['split']['qty'] && 4.0 === (float) $r['split']['inches'], said_as( $r ) );

echo "4. Three alternatives: the reading with nothing to ask wins\n";
$r = Unpack_Parser::bag( array( 'confirmed received 24 inch purple firefish in tank 521', 'confirmed received 2 4 inch purple firefish in tank 521' ), $lines, $tanks, $sizes );
check( '"24 inch" first, "2 4 inch" second: the second is taken (nothing to ask)', 2 === $r['qty'] && 4.0 === $r['inches'] && null === $r['split'], said_as( $r ) );

echo "5. The sentences under \"What you can say\" read as they say\n";
$js = (string) file_get_contents( __DIR__ . '/../js/front-desk-unpack.js' );
preg_match( '/var SAY_EXAMPLES = \[([^\]]*)\]/', $js, $m );
preg_match_all( "/'([^']+)'/", $m[1] ?? '', $said );
$owner = array(
	array( 'id' => 1, 'species' => 'Purple Firefish', 'notes' => '' ),
	array( 'id' => 2, 'species' => 'Blonde Naso Tang', 'notes' => '' ),
	array( 'id' => 3, 'species' => 'Yellow Tang', 'notes' => '' ),
	array( 'id' => 4, 'species' => 'Sample Chromis', 'notes' => '' ),
);
$want = array(
	'bag line 1 qty 2 in 4.0 size 3-4 tanks 521:NULL needs ',
	'bag line 3 qty 3 in 4.0 size 3-4 tanks 522:NULL needs ',
	'bag line 3 qty 4 in NULL size - tanks 512:2,513:2 needs ',
	'not_came line 4 qty NULL in NULL size - tanks  needs ',
);
check( 'four sentences', 4 === count( $said[1] ), wp_json_encode( $said[1] ) );
foreach ( $said[1] as $i => $sentence ) {
	$r = Unpack_Parser::bag( array( $sentence ), $owner, $tanks, $sizes );
	check( '"' . $sentence . '"', ( $want[ $i ] ?? '' ) === said_as( $r ), said_as( $r ) );
}
check( '…the one with "one dead": 1 of the 3 dead', 1 === Unpack_Parser::bag( array( $said[1][1] ?? '' ), $owner, $tanks, $sizes )['dead'] );

fh_finish();
