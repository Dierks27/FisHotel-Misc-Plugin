<?php
/**
 * Kind "Closest guess" — the reader (kinds/closest/class-reader.php), pure:
 *
 *   - one line: the LAST number is the guess, the text before it the name
 *     (trailing commas, colons and dashes dropped)
 *   - units: none or mg = whole milligrams; g / gram / grams up to 3
 *     decimals, turned into mg by string arithmetic (never floats)
 *   - a comma only as a thousands comma; a decimal with no unit refused
 *   - 0 to 1,000,000,000 mg; below 0 refused
 *   - the first guess of each person counts (lower case, spaces collapsed)
 *   - a name that looks like an e-mail address is not read (names are public)
 *   - rank(): closest first, a tie to the earlier line, notes "1,234 mg · 7 mg off"
 *
 * Run from the plugin root:  php includes/sections/events/kinds/closest/tests/reader-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once __DIR__ . '/../class-reader.php';

use FisHotel\Misc\Sections\Events\Kinds\Closest\Reader;

/** One line read: its row and its problems. */
function fh_cg_one( $line ) {
	$r = Reader::read( $line, 'mg' );
	return array(
		'row'      => $r['rows'] ? $r['rows'][0] : null,
		'problems' => $r['problems'],
	);
}

/** Whether a line is read as this name and this many mg, counted, no problem. */
function fh_cg_reads( $line, $name, $mg ) {
	$o = fh_cg_one( $line );
	return $o['row'] && array() === $o['problems'] && $name === $o['row']['name'] && $mg === $o['row']['mg'] && true === $o['row']['counts'];
}

/** Whether a line is refused: not counted, no mg, one problem naming line 1 and the line's text. */
function fh_cg_refused( $line, $why_part = '' ) {
	$o = fh_cg_one( $line );
	if ( ! $o['row'] || 1 !== count( $o['problems'] ) || false !== $o['row']['counts'] || null !== $o['row']['mg'] ) {
		return false;
	}
	$p = $o['problems'][0];
	return 0 === strpos( $p, 'Line 1 was not read: "' ) && false !== strpos( $p, 'Write it as Name, 1234.' ) && ( '' === $why_part || false !== strpos( $p, $why_part ) );
}

echo "1. One line: the name and the guess\n";
check( '"Name, 1234" → Name, 1234 mg', fh_cg_reads( 'GobyGal, 1234', 'GobyGal', 1234 ) );
check( '"Name 1,234 mg" → 1234 mg', fh_cg_reads( 'SumpThing 1,234 mg', 'SumpThing', 1234 ) );
check( '"Name: 1.234 g" → 1234 mg', fh_cg_reads( 'Reef Rat: 1.234 g', 'Reef Rat', 1234 ) );
check( '"1.25 g" → 1250 mg', fh_cg_reads( 'Bubbles 1.25 g', 'Bubbles', 1250 ) );
check( '"2 grams" → 2000 mg; "1.5 Grams" → 1500; "3 gram" → 3000', fh_cg_reads( 'A 2 grams', 'A', 2000 ) && fh_cg_reads( 'B 1.5 Grams', 'B', 1500 ) && fh_cg_reads( 'C 3 gram', 'C', 3000 ) );
check( '"1234mg", "1,234MG", "1234 milligrams" → 1234', fh_cg_reads( 'D 1234mg', 'D', 1234 ) && fh_cg_reads( 'E 1,234MG', 'E', 1234 ) && fh_cg_reads( 'F 1234 milligrams', 'F', 1234 ) );
check( '"Smith, J, 1234" → name "Smith, J"', fh_cg_reads( 'Smith, J, 1234', 'Smith, J', 1234 ) );
check( 'the LAST number is the guess: "Reefer2000 1234" → Reefer2000', fh_cg_reads( 'Reefer2000 1234', 'Reefer2000', 1234 ) );
check( 'trailing dashes and colons go from the name: "Tank Boss - 1234", "Tank Boss — 1234", "Tank Boss:1234"', fh_cg_reads( 'Tank Boss - 1234', 'Tank Boss', 1234 ) && fh_cg_reads( 'Tank Boss — 1234', 'Tank Boss', 1234 ) && fh_cg_reads( 'Tank Boss:1234', 'Tank Boss', 1234 ) );
check( 'a dash glued to the name is not a minus: "Bob-1234" → Bob, 1234', fh_cg_reads( 'Bob-1234', 'Bob', 1234 ) );
check( 'a full stop at the end is fine: "Bob 1234." and "Bob 1.234 g."', fh_cg_reads( 'Bob 1234.', 'Bob', 1234 ) && fh_cg_reads( 'Bob 1.234 g.', 'Bob', 1234 ) );
check( 'spaces around and inside the name are tidied', fh_cg_reads( "   Big    Fin \t 1234  ", 'Big Fin', 1234 ) );
check( 'leading zeros: "Bob 0012" → 12', fh_cg_reads( 'Bob 0012', 'Bob', 12 ) );
check( 'grams with trailing zeros beyond 3: "1.2500 g" → 1250 (exact)', fh_cg_reads( 'Bob 1.2500 g', 'Bob', 1250 ) );
check( '0 is a guess; 1,000,000,000 mg is the most', fh_cg_reads( 'Zero 0', 'Zero', 0 ) && fh_cg_reads( 'Top 1,000,000,000', 'Top', 1000000000 ) && fh_cg_reads( 'Top 1000000 g', 'Top', 1000000000 ) );
check( 'a name with markup is cleaned to text', fh_cg_reads( '<b>BoldBo</b>, 1234', 'BoldBo', 1234 ) );
check( 'the row keeps the line number and the raw line', 'GobyGal, 1234' === fh_cg_one( 'GobyGal, 1234' )['row']['raw'] && 1 === fh_cg_one( 'GobyGal, 1234' )['row']['line'] );
check( 'a counted row\'s note is the guess in words', '1,234 mg' === fh_cg_one( 'GobyGal, 1234' )['row']['note'] );

echo "2. Lines that are refused (in words, with the line number)\n";
check( '"1.2345 g" refused (at most 3 decimals)', fh_cg_refused( 'Bob 1.2345 g', '3 decimals' ) );
check( '"1,25" refused (a comma only for thousands)', fh_cg_refused( 'Bob 1,25', 'thousands' ) );
check( '"12,34,567" and "1234,567" refused too', fh_cg_refused( 'Bob 12,34,567', 'thousands' ) && fh_cg_refused( 'Bob 1234,567', 'thousands' ) );
check( '"1.250" with no unit refused as unclear', fh_cg_refused( 'Bob 1.250', 'unclear' ) );
check( '"12.5 mg" refused (milligrams are whole numbers)', fh_cg_refused( 'Bob 12.5 mg', 'whole' ) );
check( 'a negative guess refused: "Bob, -5", "Bob −5"', fh_cg_refused( 'Bob, -5', 'below 0' ) && fh_cg_refused( 'Bob −5', 'below 0' ) );
check( 'over 10^9 mg refused: "1,000,000,001" and "1000000.001 g"', fh_cg_refused( 'Bob 1,000,000,001', '1,000,000,000' ) && fh_cg_refused( 'Bob 1000000.001 g', '1,000,000,000' ) && fh_cg_refused( 'Bob 99999999999999999999999', '1,000,000,000' ) );
check( 'another unit refused: "1234 oz", "1.2 kg"', fh_cg_refused( 'Bob 1234 oz', 'mg or g' ) && fh_cg_refused( 'Bob 1.2 kg', 'mg or g' ) );
check( 'no number: refused', fh_cg_refused( 'Bob thinks it is heavy', 'no number' ) );
check( 'no name: refused', fh_cg_refused( '1234 mg', 'no name' ) && fh_cg_refused( ' - 1234', 'no name' ) );
check( 'words after the number: refused ("write the number last")', fh_cg_refused( 'Bob 1234 (final answer)', 'last' ) && fh_cg_refused( 'Bob 1234 mg I think', 'last' ) );
check( 'two numbers at the end ("Bob 1 234", "Bob, 1, 234") refused, never read as 234', fh_cg_refused( 'Bob 1 234', 'two numbers' ) && fh_cg_refused( 'Bob, 1, 234', 'two numbers' ) );
check( 'a stray point before the number (".5 g") refused, never read as 5 g', fh_cg_refused( 'Bob .5 g', 'unclear' ) );
$fh_o = fh_cg_one( 'reefer@example.test, 1234' );
check( 'a name that looks like an e-mail address is warned and not counted (names are shown to everyone)', $fh_o['row'] && false === $fh_o['row']['counts'] && 1 === count( $fh_o['problems'] ) && false !== strpos( $fh_o['problems'][0], 'e-mail' ) && false !== strpos( $fh_o['problems'][0], 'Line 1' ), json_encode( $fh_o ) );
$fh_o = fh_cg_one( str_repeat( 'x', 200 ) . ' 12,5' );
check( 'a long line is shortened in the sentence', $fh_o['problems'] && strlen( $fh_o['problems'][0] ) < 200 && false !== strpos( $fh_o['problems'][0], '…' ) );
$fh_o = fh_cg_one( 'Bob 1,25' );
check( 'a refused row says why in its note', '' !== $fh_o['row']['note'] && false !== strpos( $fh_o['row']['note'], 'thousands' ) );

echo "3. A pasted list\n";
$fh_text = "GobyGal, 1234\r\n\r\nSumpThing 1,300 mg\n  gobygal   1240\nReef Rat: 1.2 g\nBob 1,25\nGOBYGAL 1250\n";
$fh_r    = Reader::read( $fh_text, 'mg' );
check( 'blank lines are skipped, line numbers count them (as pasted)', array( 1, 3, 4, 5, 6, 7 ) === array_column( $fh_r['rows'], 'line' ), json_encode( array_column( $fh_r['rows'], 'line' ) ) );
check( 'first guess per person counts (case and spaces do not matter)', array( true, true, false, true, false, false ) === array_column( $fh_r['rows'], 'counts' ), json_encode( array_column( $fh_r['rows'], 'counts' ) ) );
check( 'a second guess is read but noted "not counted (second guess)"', 1240 === $fh_r['rows'][2]['mg'] && false !== strpos( $fh_r['rows'][2]['note'], 'not counted (second guess' ) && false !== strpos( $fh_r['rows'][5]['note'], 'second guess' ) );
check( 'one problem (line 6), with the pinned wording', array( 'Line 6 was not read: "Bob 1,25" — a comma is only for thousands (like 1,234). Write it as Name, 1234.' ) === $fh_r['problems'], json_encode( $fh_r['problems'] ) );
check( 'an unread line does not take the person\'s first guess: "Bob 1,25" then "Bob 1300" counts the second', array( true ) === array_values( array_filter( array_column( Reader::read( "Bob 1,25\nBob 1300", 'mg' )['rows'], 'counts' ) ) ) && 1300 === Reader::read( "Bob 1,25\nBob 1300", 'mg' )['rows'][1]['mg'] );
check( 'an empty list: no rows, no problems', array( 'rows' => array(), 'problems' => array() ) === Reader::read( " \n\n", 'mg' ) );

echo "4. to_mg() (string arithmetic only)\n";
check( 'to_mg( "1,234", "" ) = 1234; ( "1.234", "g" ) = 1234; ( "0.001", "g" ) = 1; ( "1", "kg" ) = null', 1234 === Reader::to_mg( '1,234', '' ) && 1234 === Reader::to_mg( '1.234', 'g' ) && 1 === Reader::to_mg( '0.001', 'g' ) && null === Reader::to_mg( '1', 'kg' ) );
check( 'no float rounding: "0.29 g" = 290, "4.35 g" = 435 × 10, "1.005 g" = 1005', 290 === Reader::to_mg( '0.29', 'g' ) && 4350 === Reader::to_mg( '4.35', 'g' ) && 1005 === Reader::to_mg( '1.005', 'g' ) );
check( 'refused: "1.2345" g, "1,25", "1.5" (no unit), "12.5" mg, "-5", "abc", ""', null === Reader::to_mg( '1.2345', 'g' ) && null === Reader::to_mg( '1,25', '' ) && null === Reader::to_mg( '1.5', '' ) && null === Reader::to_mg( '12.5', 'mg' ) && null === Reader::to_mg( '-5', '' ) && null === Reader::to_mg( 'abc', '' ) && null === Reader::to_mg( '', '' ) );
check( 'the source has no float functions (round / floatval / (float))', 0 === preg_match( '/\b(round|floatval|floor|ceil)\s*\(|\(float\)|\(double\)/', (string) file_get_contents( __DIR__ . '/../class-reader.php' ) ) );

echo "5. The true value (read_value)\n";
check( '"1234", "1,234 mg", "1.234 g" all read 1234', 1234 === Reader::read_value( '1234' )['mg'] && 1234 === Reader::read_value( ' 1,234 mg ' )['mg'] && 1234 === Reader::read_value( '1.234 g' )['mg'] );
check( '"1.250" refused with a reason; "" refused; "heavy" refused; a name in front refused', null === Reader::read_value( '1.250' )['mg'] && '' !== Reader::read_value( '1.250' )['why'] && null === Reader::read_value( '' )['mg'] && null === Reader::read_value( 'heavy' )['mg'] && null === Reader::read_value( 'Bob 1234' )['mg'] );

echo "6. rank()\n";
$fh_rows = Reader::read( "Aa 1200\nBb 1240\nCc 1231\nDd 1234\nEe 1300\nAa 1234\nFf 1240", 'mg' )['rows'];
$fh_rk   = Reader::rank( $fh_rows, 1234 );
check( 'closest first; only counted guesses', array( 'Dd', 'Cc', 'Bb', 'Ff', 'Aa', 'Ee' ) === array_column( $fh_rk, 'name' ), json_encode( array_column( $fh_rk, 'name' ) ) );
check( 'a guess equal to the truth: "1,234 mg · exactly right"', '1,234 mg · exactly right' === $fh_rk[0]['note'] && 0 === $fh_rk[0]['off'] );
check( 'notes "1,231 mg · 3 mg off"; above and below the same distance tie to the earlier line', '1,231 mg · 3 mg off' === $fh_rk[1]['note'] && 'Bb' === $fh_rk[2]['name'] && 'Ff' === $fh_rk[3]['name'] && 6 === $fh_rk[2]['off'] && 6 === $fh_rk[3]['off'] && 2 === $fh_rk[2]['line'] && 7 === $fh_rk[3]['line'] );
$fh_rk2 = Reader::rank( Reader::read( "Late 1240\nEarly 1228", 'mg' )['rows'], 1234 );
check( 'a tie goes to the earlier line, whatever side of the truth', array( 'Late', 'Early' ) === array_column( $fh_rk2, 'name' ) );
check( 'a big list (3,000 guesses) ranks in one pass, numbers with thousands commas', 3000 === count( Reader::rank( Reader::read( implode( "\n", array_map( function ( $i ) { return 'P' . $i . ', ' . ( 1000 + $i ); }, range( 1, 3000 ) ) ), 'mg' )['rows'], 1234 ) ) && '1,234 mg · 1,000,000 mg off' === Reader::note( 1234, 1000000 ) );

fh_finish();
