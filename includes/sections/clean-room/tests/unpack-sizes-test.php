<?php
/**
 * Unpack on the phone (0.46.36) — a measured fish → a size, from
 * whatever inch sizes the shop's list holds (never a list in the code):
 * Parser::size_for_inches() over the shop's own list (words and inches),
 * the tidy-up's default list (1-2" … 4-5", 5"+), labels written other
 * ways (1"-2", 3-4 in, 5 to 6 inch, under 1", over 6"), a words-only list
 * (nothing: ask) and a list where two sizes hold one number (ask). On the
 * line between two sizes: the smaller (decision 4), the other offered.
 * The answers are kept in fixtures/unpack-sizes.json, which
 * front-desk-unpack.test.js checks the phone's twin (sizeFor) against
 * (FH_FIXTURE_WRITE=1 writes them again).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-sizes-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Parser;
use FisHotel\Misc\Sections\Clean_Room\Sizes_Tidy;

$lists = array(
	'shop'    => array( array( 'slug' => 'small', 'label' => 'Small' ), array( 'slug' => 'medium', 'label' => 'Medium' ), array( 'slug' => 'large', 'label' => 'Large' ), array( 'slug' => '1-2', 'label' => '1-2"' ), array( 'slug' => '2-3', 'label' => '2-3"' ), array( 'slug' => '3-4', 'label' => '3-4"' ), array( 'slug' => '4-5', 'label' => '4-5"' ), array( 'slug' => '5-6', 'label' => '5-6"' ), array( 'slug' => '6-7', 'label' => '6-7"' ) ),
	'default' => array( array( 'slug' => '1-2', 'label' => '1-2"' ), array( 'slug' => '2-3', 'label' => '2-3"' ), array( 'slug' => '3-4', 'label' => '3-4"' ), array( 'slug' => '4-5', 'label' => '4-5"' ), array( 'slug' => '5', 'label' => '5"+' ) ),
	'written' => array( array( 'slug' => 'a', 'label' => 'under 1"' ), array( 'slug' => 'b', 'label' => '1"-2"' ), array( 'slug' => 'c', 'label' => '2 - 3 in' ), array( 'slug' => 'd', 'label' => '3 to 4 inch' ), array( 'slug' => 'e', 'label' => '4-6″' ), array( 'slug' => 'f', 'label' => 'over 6"' ) ),
	'words'   => array( array( 'slug' => 'small', 'label' => 'Small' ), array( 'slug' => 'medium', 'label' => 'Medium' ), array( 'slug' => 'large', 'label' => 'Large' ) ),
	'overlap' => array( array( 'slug' => '2-4', 'label' => '2-4"' ), array( 'slug' => '3-5', 'label' => '3-5"' ) ),
);
$inches = array( 0.5, 1, 1.5, 2, 2.5, 3, 3.5, 4, 5, 6, 6.5, 7, 9 );
$got    = array();
foreach ( $lists as $name => $sizes ) {
	foreach ( $inches as $in ) {
		$got[] = array(
			'list'   => $name,
			'inches' => $in,
			'size'   => Parser::size_for_inches( $in, $sizes ),
		);
	}
}
$answer = static function ( $list, $in ) use ( $got ) {
	foreach ( $got as $row ) {
		if ( $row['list'] === $list && (float) $row['inches'] === (float) $in ) {
			return $row['size'];
		}
	}
	return null;
};

check( 'the shop\'s list: 2.5 in → 2-3"', '2-3' === $answer( 'shop', 2.5 )['slug'] && false === $answer( 'shop', 2.5 )['ask'] );
check( 'the shop\'s list: 6 in is on the line → 5-6", 6-7" offered', '5-6' === $answer( 'shop', 6 )['slug'] && array( '5-6', '6-7' ) === array_column( $answer( 'shop', 6 )['options'], 'slug' ) );
check( 'the shop\'s list: 9 in → no size holds it: ask', true === $answer( 'shop', 9 )['ask'] && array() === $answer( 'shop', 9 )['options'] );
check( 'the shop\'s list: 0.5 in → below every size: ask', true === $answer( 'shop', 0.5 )['ask'] );
check( 'the default list: 6 in → 5"+; 3 in → 2-3" (the smaller); 5 in → 4-5" (the smaller)', '5' === $answer( 'default', 6 )['slug'] && '2-3' === $answer( 'default', 3 )['slug'] && '4-5' === $answer( 'default', 5 )['slug'] );
check( 'labels written other ways: 1.5 → 1"-2", 2.5 → "2 - 3 in", 3.5 → "3 to 4 inch", 5 → 4-6″, 7 → over 6", 0.5 → under 1"', 'b' === $answer( 'written', 1.5 )['slug'] && 'c' === $answer( 'written', 2.5 )['slug'] && 'd' === $answer( 'written', 3.5 )['slug'] && 'e' === $answer( 'written', 5 )['slug'] && 'f' === $answer( 'written', 7 )['slug'] && 'a' === $answer( 'written', 0.5 )['slug'] );
check( 'a words-only list: nothing holds inches — ask, nothing offered', true === $answer( 'words', 3 )['ask'] && array() === $answer( 'words', 3 )['options'] );
check( 'two sizes that overlap (2-4", 3-5"), 3.5 in: not a line — ask, both offered', true === $answer( 'overlap', 3.5 )['ask'] && 2 === count( $answer( 'overlap', 3.5 )['options'] ) );
require_once dirname( __DIR__ ) . '/class-sizes-tidy.php';
check( 'the "default" list here is the inch part of the tidy-up\'s default list', array( '1-2"', '2-3"', '3-4"', '4-5"', '5"+' ) === array_slice( Sizes_Tidy::DEFAULT_LIST, 0, 5 ) );

$file = __DIR__ . '/fixtures/unpack-sizes.json';
$json = json_encode( $got, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
if ( getenv( 'FH_FIXTURE_WRITE' ) ) {
	file_put_contents( $file, $json . "\n" );
	echo "written\n";
	exit( 0 );
}
check( 'the fixture is the server\'s answer today', json_decode( $json, true ) === json_decode( (string) file_get_contents( $file ), true ) );
fh_finish();
