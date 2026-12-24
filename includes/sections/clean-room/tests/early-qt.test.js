/**
 * The QT runs before the count (0.46.42) — the pages' pure helpers: what
 * the order page's Save posts of "Where these fish are now"
 * (earlyWherePost() of js/clean-room-admin.js), and how the phone's Feed
 * line names fish that have no tank yet (feedText() of js/front-desk.js,
 * the same words as Admin_Temp::feed_text()).
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/early-qt.test.js
 */
'use strict';

var path  = require( 'path' );
var desk  = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );
var phone = require( path.join( __dirname, '..', 'js', 'front-desk.js' ) );

var checks   = 0;
var failures = 0;
function same( label, want, got ) {
	checks++;
	if ( JSON.stringify( want ) === JSON.stringify( got ) ) {
		console.log( '  ok   ' + label );
	} else {
		failures++;
		console.log( '  FAIL ' + label + '\n       ' + JSON.stringify( got ) );
	}
}
function box( id, on, drawn ) {
	return { value: String( id ), checked: on, defaultChecked: drawn };
}

console.log( '1. What Save posts of where the fish are' );
same( 'no boxes on the page: nothing', [], desk.earlyWherePost( [], '3' ) );
same( 'one ticked by hand, one left', [ { name: 'early_where_save', value: '1' }, { name: 'early_where_drawn', value: '5' }, { name: 'early_gen', value: '3' }, { name: 'early_where[]', value: '5' }, { name: 'early_where[]', value: '6' } ], desk.earlyWherePost( [ box( 5, true, true ), box( 6, true, false ) ], '3' ) );
same( 'none ticked is said too', [ { name: 'early_where_save', value: '1' }, { name: 'early_where_drawn', value: '5' }, { name: 'early_gen', value: '0' } ], desk.earlyWherePost( [ box( 5, false, true ) ], undefined ) );

console.log( '2. Feed on the phone' );
var order = [ 'fish order 2027-A1, not checked in yet' ];
same( 'only fish with no tank yet', 'Feed — fish order 2027-A1, not checked in yet', phone.feedText( { label: 'Feed', count: 0, left: 0, early: order } ) );
same( 'beside tanks with fish', 'Feed — 2 tanks with fish and fish order 2027-A1, not checked in yet', phone.feedText( { label: 'Feed', count: 2, left: 2, early: order } ) );
same( 'in tanks their lines name: those are not called tanks with fish', [ 'Feed — fish order 2027-A1, not checked in yet · 1 left', 'Feed — 1 tank with fish and fish order 2027-A1, not checked in yet' ], [ phone.feedText( { label: 'Feed', count: 2, left: 1, uncounted: 2, early: order } ), phone.feedText( { label: 'Feed', count: 3, left: 3, uncounted: 2, early: order } ) ] );
same( 'none of them: as before', 'Feed — 2 tanks with fish · 1 left', phone.feedText( { label: 'Feed', count: 2, left: 1 } ) );

console.log( '3. The question of Check in received fish' );
var words = { confirmCheckinOn: 'Check in on %s?', qtStarts: 'QT starts %s', qtConfirm: '%1$s — until then they are fed and nothing is dosed for them. Received stays %2$s.', earlyConfirm: 'Their QT runs from %1$s. Received stays %2$s.' };
same( 'its QT runs already: never "until then nothing is dosed for them"', 'Check in on 2026-12-24? Their QT runs from Fri 2026-12-25. Received stays 2026-12-24.', desk.checkinConfirm( '2026-12-24', '2026-12-27', words, null, { day: '2026-12-25', runs: true }, '' ) );
same( 'its QT is still to start: as before', 'Check in on 2026-12-24? QT starts Mon 2026-12-28 — until then they are fed and nothing is dosed for them. Received stays 2026-12-24.', desk.checkinConfirm( '2026-12-24', '2026-12-27', words, null, { day: '2026-12-28', runs: false }, '' ) );

console.log( failures ? '\n' + failures + ' of ' + checks + ' checks FAILED' : '\nAll ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
