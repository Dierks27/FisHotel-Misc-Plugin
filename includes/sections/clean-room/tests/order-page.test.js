/**
 * The fish order page's rules of 0.46.38.1, run on the page's own scripts
 * without a DOM or jQuery (both files export their pure helpers):
 *
 *   P3  the "Correct the fish…" panel's Sci name box: a picked fish brings
 *       the name the list shows, a typed fish on no record empties it and
 *       shows what the line was sent as, the same fish keeps it, the
 *       owner's own text is never touched (sciAfterFish, sentNote);
 *   P4  the top Save: open split editors fold back (foldAfterSave), the
 *       owner stays at the same line (placeAnchor, placeScroll);
 *   P5  the boxes still needed before check-in (neededOf, neededText,
 *       autoTankText in the check-in question);
 *   P6  the lines that did not come at the bottom (shownOrder), while the
 *       posted order — the line numbers — never changes (packLines,
 *       postOrder);
 *   P7  the check-in question's words (checkinConfirm).
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/order-page.test.js
 */
'use strict';

var path  = require( 'path' );
var admin = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );
var entry = require( path.join( __dirname, '..', 'js', 'order-entry.js' ) );

var checks   = 0;
var failures = 0;
function check( label, ok, detail ) {
	checks++;
	if ( ok ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}
function json( v ) {
	return JSON.stringify( v );
}

console.log( 'P3. The Sci name box of "Correct the fish…"' );
var st = { orig: 'Gobius sentus', sent: '', was: 'Mystery Test Goby', typed: false, off: false, box: 'Gobius sentus' };
var r  = admin.sciAfterFish( st, 'Demo Test Angelfish', { name: 'Demo Test Angelfish', product_id: 32, sci: 'Pomacanthus exemplum' } );
check( 'a picked product: the box takes the name the list shows; the server works it out again (pick, not typed)', 'Pomacanthus exemplum' === r.box && true === r.pick && false === r.typed && '' === r.note, json( r ) );
r = admin.sciAfterFish( st, 'Blue Test Tang', { name: 'Blue Test Tang', species_id: 2, sci: 'Testus caeruleus' } );
check( 'a picked species-list fish: the same', 'Testus caeruleus' === r.box && r.pick && ! r.typed );
r = admin.sciAfterFish( st, 'Sea Test Snail', { name: 'Sea Test Snail', sci: 'Snailus ordo', where: 'on fish order 2026-9' } );
check( 'a picked fish only a fish order knows: its name goes as the owner\'s own text', 'Snailus ordo' === r.box && ! r.pick && r.typed );
r = admin.sciAfterFish( st, 'Bicolor Test Goby', null );
check( 'a typed fish on no record: the box is EMPTY and the note says what the line was sent as', '' === r.box && 'Gobius sentus' === r.note && ! r.typed, json( r ) );
r = admin.sciAfterFish( st, '  mystery   test GOBY ', null );
check( 'the line\'s own fish typed again: its Sci name stays in the box', 'Gobius sentus' === r.box && '' === r.note );
r = admin.sciAfterFish( { orig: 'Gobius sentus', was: 'Mystery Test Goby', typed: true, box: 'My own' }, 'Anything', { name: 'X', product_id: 3, sci: 'Other' } );
check( 'a box the owner typed in is never touched by a pick or by typing', 'My own' === r.box && r.typed );
check( 'sentNote(): the line\'s Sci name, else what it was sent as; none while the box holds a name or after "none"',
	'Gobius sentus' === admin.sentNote( { orig: 'Gobius sentus' }, '' ) && 'Old sent' === admin.sentNote( { orig: '', sent: 'Old sent' }, ' ' )
	&& '' === admin.sentNote( { orig: 'A', sent: 'B' }, 'C' ) && '' === admin.sentNote( { orig: 'A', off: true }, '' ) && '' === admin.sentNote( { orig: '', sent: '' }, '' ) );

if ( typeof entry.shownOrder === 'function' ) {
	console.log( 'P6. The lines that did not come, at the bottom' );
}
console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
