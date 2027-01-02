/**
 * Clean Room admin JS — the pure client helpers: the input-name
 * renumbering (steps / lines / rates, a template's __i__), the
 * import-fees suggestion that mirrors Settings::suggest_import_fees(),
 * and the percent-of-a-box maths of the order page (a typed percent and
 * box number, the per-box summary and its states, the remembered share
 * of a line, its suggestion, "How full") — run against the same
 * fixtures/box-maths.json the PHP tests read, so the page recalculates
 * exactly what the server does — and the name of an unknown fish
 * (unknownName, and knownName for the unticked "??" box) against
 * fixtures/unknown-names.json, which Identify::unknown_name() reads too.
 *
 * Runs js/clean-room-admin.js without a DOM or jQuery: the file exports
 * its helpers and skips the page code when there is no jQuery.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/clean-room-admin.test.js
 */
'use strict';

var path    = require( 'path' );
var fs      = require( 'fs' );
var helpers = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );
var fixture = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'box-maths.json' ), 'utf8' ) );
var names   = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'unknown-names.json' ), 'utf8' ) );

/**
 * Deep equality: numbers within a hair, everything else strictly.
 */
function same( a, b ) {
	if ( typeof a === 'number' && typeof b === 'number' ) {
		return Math.abs( a - b ) < 1e-9;
	}
	if ( a === null || b === null || typeof a !== 'object' || typeof b !== 'object' ) {
		return a === b;
	}
	if ( Array.isArray( a ) !== Array.isArray( b ) ) {
		return false;
	}
	var ka = Object.keys( a ).sort();
	var kb = Object.keys( b ).sort();
	if ( ka.length !== kb.length ) {
		return false;
	}
	return ka.every( function ( key, i ) {
		return key === kb[ i ] && same( a[ key ], b[ key ] );
	} );
}

var failures = 0;
var checks   = 0;

function check( label, condition, detail ) {
	checks++;
	if ( condition ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

console.log( '1. Exports' );
check( 'helpers are exported for node', helpers && typeof helpers.renumber === 'function' && typeof helpers.suggestImportFees === 'function' );
check( 'helpers are also hung on the global for the browser', globalThis.fhCleanRoomAdmin && globalThis.fhCleanRoomAdmin.helpers.renumber === helpers.renumber );

console.log( 'A step\'s day by a rule (0.46.41): what "days after …" offers' );
( function () {
	var rows = [ { uid: 'a', label: 'Feed' }, { uid: 'b', label: ' First ' }, { uid: 'c', label: '' }, { uid: 'd', label: 'Second' }, { uid: 'e', label: 'Last' } ];
	var same = function ( a, b ) { return JSON.stringify( a ) === JSON.stringify( b ); };
	check( 'the named steps above it, by their place, the followed one chosen', same( { options: [ { value: '0', text: 'Feed' }, { value: '1', text: 'First' } ], value: '1' }, helpers.followOptions( rows, 3, 'b', {} ) ) );
	check( 'a row above taken away: the same step, at its new place', '0' === helpers.followOptions( rows.slice( 1 ), 2, 'b', {} ).value );
	check( 'renamed: still followed', 'Other name' === helpers.followOptions( [ { uid: 'b', label: 'Other name' }, rows[3] ], 1, 'b', {} ).options[0].text );
	check( 'the followed step gone: never another one in its place', same( { options: [ { value: 'gone', text: 'GONE' }, { value: '0', text: 'Feed' } ], value: 'gone' }, helpers.followOptions( [ rows[0], rows[3] ], 1, 'b', { stepGone: 'GONE' } ) ) );
	check( '…its name emptied: the same', 'gone' === helpers.followOptions( rows, 3, 'c', {} ).value );
	check( '…or it is below now: the same', 'gone' === helpers.followOptions( rows, 3, 'e', {} ).value );
	check( 'none chosen yet: "choose a step" first', same( { value: '', text: 'choose a step' }, helpers.followOptions( rows, 1, '', {} ).options[0] ) && '' === helpers.followOptions( rows, 1, '', {} ).value );
	check( 'the first row has nothing to follow; nothing at all does not crash', 1 === helpers.followOptions( rows, 0, '', {} ).options.length && 1 === helpers.followOptions( null, 0, '', null ).options.length );
}() );

console.log( '2. renumber()' );
check( 'steps by default', JSON.stringify( [ 'steps[3][label]', 'steps[3][day]' ] ) === JSON.stringify( helpers.renumber( [ 'steps[7][label]', 'steps[0][day]' ], 3 ) ) );
check( 'lines with the prefix, a template row\'s __i__ included', JSON.stringify( [ 'lines[2][species]', 'lines[2][qty_ordered]' ] ) === JSON.stringify( helpers.renumber( [ 'lines[__i__][species]', 'lines[9][qty_ordered]' ], 2, 'lines' ) ) );
check( 'rates', 'rates[0][per_box]' === helpers.renumber( [ 'rates[5][per_box]' ], 0, 'rates' )[0] );
check( 'other names are left alone', 'order_id' === helpers.renumber( [ 'order_id' ], 4, 'lines' )[0] && 'steps[1][x]' === helpers.renumber( [ 'steps[1][x]' ], 4, 'lines' )[0] );
check( 'no names → empty', JSON.stringify( [] ) === JSON.stringify( helpers.renumber( null, 1 ) ) );

console.log( '3. suggestImportFees()' );
var rates = [
	{ supplier: 'Test Supplier', origin: 'Testland', per_box: '10', reox: '2.5' },
	{ supplier: 'Test Supplier', origin: '', per_box: 7, reox: 1 },
	{ supplier: 'Other Supplier', origin: 'Testland', per_box: 100, reox: 0 }
];
check( 'the exact pair, case-insensitively: 3 × (10 + 2.5) = 37.5', 37.5 === helpers.suggestImportFees( rates, ' test SUPPLIER ', 'testland', '3' ) );
check( 'an unknown origin falls back to the supplier\'s origin-less rate: 2 × 8 = 16', 16 === helpers.suggestImportFees( rates, 'Test Supplier', 'Elsewhere', 2 ) );
check( 'an unknown supplier → null', null === helpers.suggestImportFees( rates, 'Nobody', 'Testland', 2 ) );
check( 'no boxes → null', null === helpers.suggestImportFees( rates, 'Test Supplier', 'Testland', '' ) && null === helpers.suggestImportFees( rates, 'Test Supplier', 'Testland', 0 ) );
check( 'no rates → null', null === helpers.suggestImportFees( [], 'Test Supplier', 'Testland', 2 ) && null === helpers.suggestImportFees( null, 'x', 'y', 1 ) );
check( 'rounded to cents', 0.3 === helpers.suggestImportFees( [ { supplier: 'a', origin: 'b', per_box: 0.1, reox: 0.2 } ], 'a', 'b', 1 ) );
check( 'junk money reads as 0', 4 === helpers.suggestImportFees( [ { supplier: 'a', origin: '', per_box: 'x', reox: 2 } ], 'a', '', 2 ) );

console.log( '4. Percent of a box: what a typed percent and box number read as' );
check( 'the box helpers are exported', [ 'fmt', 'num', 'boxPct', 'boxNo', 'boxState', 'boxSummary', 'boxSummaryRows', 'boxTotalText', 'findShare', 'suggestPct', 'suggestFor', 'suggestText', 'howFull', 'howFullText' ].every( function ( name ) { return typeof helpers[ name ] === 'function'; } ) );
fixture.pct.forEach( function ( row ) {
	check( 'boxPct( ' + JSON.stringify( row[0] ) + ' ) → ' + JSON.stringify( row[1] ), same( row[1], helpers.boxPct( row[0] ) ), JSON.stringify( helpers.boxPct( row[0] ) ) );
} );
check( 'boxPct: a boolean, an object and nothing at all are no percent', null === helpers.boxPct( true ) && null === helpers.boxPct( {} ) && null === helpers.boxPct( undefined ) && null === helpers.boxPct( 'Infinity' ) );
fixture.box_no.forEach( function ( row ) {
	check( 'boxNo( ' + JSON.stringify( row[0] ) + ' ) → ' + JSON.stringify( row[1] ), same( row[1], helpers.boxNo( row[0] ) ), JSON.stringify( helpers.boxNo( row[0] ) ) );
} );
fixture.state.forEach( function ( row ) {
	check( 'boxState( ' + row[0] + ' ) → ' + row[1], row[1] === helpers.boxState( row[0] ) );
} );

console.log( '5. The per-box summary, its chips and its total' );
fixture.summary.forEach( function ( c ) {
	var summary = helpers.boxSummary( c.lines, c.boxes );
	check( 'boxSummary: ' + c.name, same( c.expect, summary ), JSON.stringify( summary ) );
	check( 'boxSummaryRows: ' + c.name, same( c.rows, helpers.boxSummaryRows( summary ) ), JSON.stringify( helpers.boxSummaryRows( summary ) ) );
	check( 'boxTotalText: ' + c.name, c.total === helpers.boxTotalText( summary ), helpers.boxTotalText( summary ) );
} );
check( 'boxSummary: no lines at all, junk rows skipped', same( { boxes: [], unboxed: { pct: 0, lines: 0 }, lines: 0, pct_total: 0, boxes_total: 0, order_boxes: null, missing: 0 }, helpers.boxSummary( null ) ) && 0 === helpers.boxSummary( [ 'junk', null, 7 ], 'x' ).lines );
check( 'boxSummary: a received count that is not a number is no received line', 0 === helpers.boxSummary( [ { box_pct: '25' }, { qty_received: [ 3 ] }, { qty_received: true }, { qty_received: 'x' }, { qty_received: null } ] ).missing && 1 === helpers.boxSummary( [ { box_pct: '25' }, { qty_received: ' 2 ' } ] ).missing );
check( 'boxTotalText: a summary without the count (an older reply) reads as before', 'Boxes by the percents: 0.5 · Boxes field: not set' === helpers.boxTotalText( { lines: 1, pct_total: 50, order_boxes: null } ) );
check( 'the chips and the total take a translated table', 'Kiste 1: 95.5 (voll)' === helpers.boxSummaryRows( { boxes: [ { box_no: 1, pct: 95.5, lines: 1, state: 'full' } ], unboxed: { pct: 0, lines: 0 } }, { box: 'Kiste %1$s: %2$s (%3$s)', full: 'voll' } )[0].text );
check( 'fmt: positional and plain arguments, a literal percent', 'a 2 b 1 100%' === helpers.fmt( 'a %2$d b %1$s 100%%', '1', 2 ) && 'x-y' === helpers.fmt( '%s-%s', 'x', 'y' ) );
check( 'num: no trailing zeros, two decimals at most', '95.5' === helpers.num( 95.5 ) && '100' === helpers.num( 100 ) && '0' === helpers.num( 0 ) && '89.99' === helpers.num( 89.99 ) && '' === helpers.num( null ) );

console.log( '6. Remembered shares: the share of a line, its suggestion, "How full"' );
fixture.suggest.forEach( function ( c ) {
	var suggestion = helpers.suggestFor( fixture.shares, c.line );
	check( 'suggestFor: ' + c.name, same( c.expect, suggestion ), JSON.stringify( suggestion ) );
	if ( c.expect ) {
		check( 'suggestText: ' + c.text, c.text === helpers.suggestText( suggestion ), helpers.suggestText( suggestion ) );
	}
} );
check( 'findShare: the id first, then the name; null when the fish is not remembered', 12.5 === helpers.findShare( fixture.shares, { species_id: 7, species: 'Blue Test Wrasse', size_slug: '2-3' } ).pct_per_fish && 99 === helpers.findShare( fixture.shares, { species: 'blue test wrasse', size_slug: '2-3' } ).pct_per_fish && null === helpers.findShare( fixture.shares, { species: 'Red Test Goby', size_slug: '2-3' } ) && null === helpers.findShare( null, {} ) );
check( 'findShare: a fish kept under its species-list id is found by its name when it is typed — in its own size only, and never by an empty name', 20 === helpers.findShare( fixture.shares, { species: 'orange test dart', size_slug: '3-4' } ).pct_per_fish && null === helpers.findShare( fixture.shares, { species: 'Orange Test Dart', size_slug: '2-3' } ) && null === helpers.findShare( [ { fish_key: 's:9', name_key: '', size_slug: '' } ], { species: '', size_slug: '' } ) );
check( 'suggestPct: no share, or a share worth nothing → null', null === helpers.suggestPct( null, { qty_received: 2 } ) && null === helpers.suggestPct( { pct_per_fish: 0, order_count: 1 }, { qty_received: 2 } ) );
fixture.how_full.forEach( function ( c ) {
	var full = helpers.howFull( c.lines, fixture.shares );
	check( 'howFull: ' + c.name, same( c.expect, full ), JSON.stringify( full ) );
	check( 'howFullText: ' + c.name, c.text === helpers.howFullText( full ), helpers.howFullText( full ) );
} );

console.log( '7. The "??" box of an order line: the name of an unknown fish' );
names.unknown.forEach( function ( c ) {
	check( 'unknownName(' + JSON.stringify( c[0] ) + ') → ' + JSON.stringify( c[1] ), c[1] === helpers.unknownName( c[0] ), helpers.unknownName( c[0] ) );
} );
names.known.forEach( function ( c ) {
	check( 'knownName(' + JSON.stringify( c[0] ) + ') → ' + JSON.stringify( c[1] ), c[1] === helpers.knownName( c[0] ), helpers.knownName( c[0] ) );
} );
check( 'junk is no description; the name fits the column (120)', '??' === helpers.unknownName( [ 'x' ] ) && '??' === helpers.unknownName( true ) && '??' === helpers.unknownName() && 120 === helpers.unknownName( new Array( 301 ).join( 'x' ) ).length );
check( 'ticked then unticked gives the description back', 'small wrasse' === helpers.knownName( helpers.unknownName( 'small wrasse' ) ) && '?? small wrasse' === helpers.unknownName( helpers.unknownName( 'small wrasse' ) ) );

console.log( '8. The Stays tab\'s "Add fish already here"' );
var ep = helpers.existingPost( { tank: '121', area: 'clean', text: ' Test Goby ', qty: '' } );
check( 'a clean tank, nothing else known: Unknown everywhere, one fish, its own action', 'fishotel_cleanroom_existing' === ep.action && 121 === ep.tank && 'Test Goby' === ep.species && 1 === ep.qty && 'unknown' === ep.arrived && 'unknown' === ep.cleared && 'unknown' === ep.supplier && 'unknown' === ep.origin && 0 === ep.product_id, JSON.stringify( ep ) );
ep = helpers.existingPost( { tank: 521, area: 'spa', text: 'Test Goby', picked: { name: 'Test Goby', product_id: 12 }, qty: '4', arrived: '2025-05-01' } );
check( 'a quarantine tank: still in QT; a picked product carried', 'no' === ep.cleared && '2025-05-01' === ep.arrived && 12 === ep.product_id && 4 === ep.qty );
ep = helpers.existingPost( { tank: 521, area: 'spa', text: 'Test Gobyx', picked: { name: 'Test Goby', product_id: 12 } } );
check( 'typing after the pick drops the product', 0 === ep.product_id );
ep = helpers.existingPost( { tank: 122, area: 'clean', text: 'small wrasse', unknown: true, picked: { name: 'small wrasse', product_id: 5 }, cleared: '2025-06-01', supplier: 'Test Supplier' } );
check( 'an unknown fish: "?? small wrasse", no product; a cleared date and a supplier', '?? small wrasse' === ep.species && 1 === ep.unknown && 0 === ep.product_id && '2025-06-01' === ep.cleared && 'Test Supplier' === ep.supplier, JSON.stringify( ep ) );

console.log( '9. The fish search: a fish of a fish order' );
var onOrder = { product_id: null, name: 'Golden Sample Tang', common: '', sci: 'Samplus aureus', match: 'order', alias: '', where: 'on fish order 2026-9' };
check( 'its tag says where it comes from', 'on fish order 2026-9' === helpers.suggestTag( onOrder ) && 'in tank 512' === helpers.suggestTag( { name: 'x', match: 'tank', where: 'in tank 512' } ) );
check( 'the other tags are as they were: a product\'s id, "list", both, a learned name', '#12' === helpers.suggestTag( { product_id: 12, match: 'title' } ) && 'list' === helpers.suggestTag( { product_id: null, match: 'species', species_id: 3 } ) && '#12 · list' === helpers.suggestTag( { product_id: 12, match: 'title', species_id: 3 } ) && 'alias' === helpers.suggestTag( { product_id: null, match: 'alias' } ) && '' === helpers.suggestTag() );
var pick = helpers.linePick( onOrder, '' );
check( 'picked on an order line: the name as it is spelled, NO Species row — an unlisted fish, as a typed name is — and its scientific name', 'Golden Sample Tang' === pick.species && '' === pick.species_id && 'Samplus aureus' === pick.sci_name );
check( '… a scientific name already typed on the line is kept', 'Typed name' === helpers.linePick( onOrder, 'Typed name' ).sci_name && 'Samplus aureus' === helpers.linePick( onOrder, '  ' ).sci_name );
check( 'a Species-list fish still brings its row', 3 === helpers.linePick( { name: 'Green Test Blenny', species_id: 3, sci: '' }, 'kept' ).species_id && 'kept' === helpers.linePick( { name: 'Green Test Blenny', species_id: 3, sci: '' }, 'kept' ).sci_name );
ep = helpers.existingPost( { tank: 521, area: 'spa', text: 'Golden Sample Tang', picked: { name: onOrder.name, product_id: onOrder.product_id || 0 }, qty: '2' } );
var typed = helpers.existingPost( { tank: 521, area: 'spa', text: 'Golden Sample Tang', qty: '2' } );
check( 'picked in "Add fish already here" or in Identify: what a typed, unlisted name posts — the same spelling, no product', JSON.stringify( ep ) === JSON.stringify( typed ) && 'Golden Sample Tang' === ep.species && 0 === ep.product_id && 0 === ep.unknown );

console.log( '10. "Fish with no product yet": what the page posts for one fish' );
var nonces = { page: 'page-nonce', draft: 'draft-nonce', action: 'fishotel_cleanroom_no_product' };
var np = helpers.noProductPost( 'link', { key: 'n:orange test dart', name: 'Orange Test Dart' }, '31', nonces );
check( 'a link: the fish by its key and name, the product, the page\'s own nonce', same( { action: 'fishotel_cleanroom_no_product', op: 'link', nonce: 'page-nonce', key: 'n:orange test dart', name: 'Orange Test Dart', product_id: 31 }, np ), JSON.stringify( np ) );
np = helpers.noProductPost( 'draft', { key: 's:7', name: 'Blue Test Wrasse' }, 0, nonces );
check( 'a draft: under the draft\'s own nonce, and it names no product', same( { action: 'fishotel_cleanroom_no_product', op: 'draft', nonce: 'draft-nonce', key: 's:7', name: 'Blue Test Wrasse' }, np ), JSON.stringify( np ) );
check( 'nothing is posted without a fish, without a product to link, or for a draft by a user who may not make products (no draft nonce)', null === helpers.noProductPost( 'link', { key: '', name: 'x' }, 3, nonces ) && null === helpers.noProductPost( 'link', { key: 's:7' }, 0, nonces ) && null === helpers.noProductPost( 'draft', { key: 's:7' }, 0, { page: 'page-nonce', draft: '' } ) && null === helpers.noProductPost( 'publish', { key: 's:7' }, 3, nonces ) && null === helpers.noProductPost() );

console.log( '11. The search boxes: what "nothing found" says, and how a near spelling is marked' );
var words = { noMatch: 'No match — type the name to use it as an unlisted species.', noProduct: 'No fish product matches.', near: 'similar spelling' };
check( 'the box that links a PRODUCT has its own empty answer — never "type the name to use it as an unlisted species"', words.noProduct === helpers.emptyText( 'products', words ) && words.noMatch === helpers.emptyText( 'suggest', words ) && 'No fish product matches.' === helpers.emptyText( 'products' ) && 'No match.' === helpers.emptyText( 'suggest', {} ) );
check( 'a suggestion\'s tag: its product, "list" for a species row — as before', '#31' === helpers.suggestTag( { product_id: 31, match: 'title' }, words ) && '#31 · list' === helpers.suggestTag( { product_id: 31, species_id: 4, match: 'title' }, words ) && 'list' === helpers.suggestTag( { match: 'species', species_id: 4 }, words ) && 'alias' === helpers.suggestTag( { match: 'alias' }, words ) );
check( '… and one found by a near spelling only says so', '#31 · similar spelling' === helpers.suggestTag( { product_id: 31, match: 'near' }, words ) && 'list · similar spelling' === helpers.suggestTag( { species_id: 4, match: 'near' }, words ) && 'similar spelling' === helpers.suggestTag( { match: 'near' } ) && '' === helpers.suggestTag() );
check( 'a fish of a fish order found by a near spelling: where it comes from, and that the spelling is only similar', 'on fish order 2026-9 · similar spelling' === helpers.suggestTag( { name: 'Golden Sample Tang', match: 'near', where: 'on fish order 2026-9' }, words ) && 'in tank 512 · similar spelling' === helpers.suggestTag( { name: 'x', match: 'near', where: 'in tank 512' } ) && 'on fish order 2026-9' === helpers.suggestTag( onOrder, words ) );

console.log( '12. The Stays tab\'s pop-up calendar: what "Cleared…" and "Sale date…" ask (no date is typed any more)' );
var stayWords = { clearedTitle: 'Finished QT on', clearedHelp: 'The day this group finished QT (moved out of the Spa into a Clean Room tank). "Still in QT" removes the date.', clearedNone: 'Still in QT', saleTitle: 'Ready to ship on', saleHelpBatch: 'Pick this group\'s own Ready to ship day, or use its fish order\'s date (%s).', saleHelpNone: 'Pick this group\'s own Ready to ship day, or "No date" for none — its fish order has no date yet.', saleUseBatch: 'Use the fish order\'s date (%s)', saleNone: 'No date' };
var page = { name: ' Blue Test Tang ', today: '2026-11-27', min: '2000-01-01', max: '2028-11-27' };
function withPage( extra ) {
	var out = {};
	Object.keys( page ).forEach( function ( key ) { out[ key ] = page[ key ]; } );
	Object.keys( extra || {} ).forEach( function ( key ) { out[ key ] = extra[ key ]; } );
	return out;
}
var ask = helpers.stayDateAsk( 'ready', withPage( { value: '2026-12-04', batch: '2026-11-27' } ), stayWords );
check( 'Ready to ship…: named after the group', 'Ready to ship on — Blue Test Tang' === ask.title );
check( '… the helpful sentence stayed, the batch date in it US-style', 'Pick this group\'s own Ready to ship day, or use its fish order\'s date (11-27-26).' === ask.help );
check( '… it opens with the group\'s own date, in the stored form the calendar needs', '2026-12-04' === ask.value );
check( '… the earliest and latest day, stored form', '2000-01-01' === ask.min && '2028-11-27' === ask.max );
check( '… the "no date" button says what an empty answer meant: the batch date, US-style', 'Use the fish order\'s date (11-27-26)' === ask.clear );
ask = helpers.stayDateAsk( 'ready', withPage( { value: '', batch: '2026-11-27' } ), stayWords );
check( '… a group that follows its batch opens empty (a careless Save copies nothing over the batch date)', '' === ask.value && 'Use the fish order\'s date (11-27-26)' === ask.clear );
ask = helpers.stayDateAsk( 'ready', withPage( { value: '2026-12-10', batch: '' } ), stayWords );
check( '… no batch date yet: the sentence says so, the button is "No date", the suggestion is filled in', 'Pick this group\'s own Ready to ship day, or "No date" for none — its fish order has no date yet.' === ask.help && 'No date' === ask.clear && '2026-12-10' === ask.value );
ask = helpers.stayDateAsk( 'clear', withPage( { cleared: '2026-11-20' } ), stayWords );
check( 'Finished QT…: named after the group, with its sentence', 'Finished QT on — Blue Test Tang' === ask.title && stayWords.clearedHelp === ask.help );
check( '… it opens with the group\'s cleared date', '2026-11-20' === ask.value );
check( '… its "no date" button is "Still in QT" — what an empty answer meant', 'Still in QT' === ask.clear );
check( '… the latest day is today (a group is not cleared in the future), the earliest the shop\'s first day — as the server allows', page.min === ask.min && '2026-11-27' === ask.max && page.today === ask.max );
ask = helpers.stayDateAsk( 'clear', withPage( { cleared: '' } ), stayWords );
check( '… a group still in QT opens on today', '2026-11-27' === ask.value );
var said = [ helpers.stayDateAsk( 'ready', withPage( { value: '2026-12-04', batch: '2026-11-27' } ), stayWords ), helpers.stayDateAsk( 'ready', withPage( { batch: '' } ), stayWords ), helpers.stayDateAsk( 'clear', withPage( {} ), stayWords ) ].map( function ( a ) { return a.title + ' ' + a.help + ' ' + a.clear; } ).join( ' ' );
check( 'nothing a person reads says YYYY-MM-DD or carries a year-first date', ! /YYYY|\d{4}-\d{2}-\d{2}|Leave empty/.test( said ), said );
check( 'junk in the page\'s data is not put into the calendar', '' === helpers.stayDateAsk( 'ready', { value: '12-04-26', batch: 'soon', min: 'x', max: 'y' }, stayWords ).value && 'No date' === helpers.stayDateAsk( 'ready', { value: '12-04-26', batch: 'soon' }, stayWords ).clear && '' === helpers.stayDateAsk( 'ready', { min: 'x' }, stayWords ).min );
check( 'without the page\'s words it still speaks plainly', 'Ready to ship on' === helpers.stayDateAsk( 'ready', {} ).title && 'Still in QT' === helpers.stayDateAsk( 'clear', {} ).clear && 'Use the fish order\'s date (11-27-26)' === helpers.stayDateAsk( 'ready', { batch: '2026-11-27' } ).clear );
check( 'any other button has no calendar', null === helpers.stayDateAsk( 'move', {}, stayWords ) );
var adminSource = fs.readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' ).replace( /^\s*(\/\/|\*|\/\*).*$/gm, '' );
check( 'no prompt() asks for a date', ! /prompt\([^\n]*(date|YYYY)/i.test( adminSource ) );
check( 'what Save posts is the date as the calendar gives it (YYYY-MM-DD); the "no date" button posts an empty date, as an empty answer did', adminSource.indexOf( 'fields.date = ymd;' ) !== -1 && adminSource.indexOf( "fields.date = '';" ) !== -1 );
var postSource = adminSource.slice( adminSource.indexOf( 'var stayBusy = false;' ), adminSource.indexOf( "else if (op === 'move')" ) );
check( 'one save at a time: a save on its way makes every row button do nothing until the page reloads', postSource.length > 200 && /function stayPost\(fields, \$status\) \{\s*if \(stayBusy\) \{\s*return;\s*\}\s*stayBusy = true;/.test( postSource ) && /\$\(document\)\.on\('click', '\.fh-cr-act', function \(\) \{\s*if \(stayBusy\) \{\s*return;\s*\}/.test( postSource ) );
check( '… and a refusal or a failed request gives the buttons back', ( postSource.match( /stayBusy = false;/g ) || [] ).length === 3 );

// The Move… box of a Fish groups row (0.46.46): what one press posts, or what is wrong.
( function () {
	var group = { stay: 12, live: 4, tank: 522 };
	var words = { whichTank: 'TANK', sameTank: 'SAME', howManyOf: 'MANY 1 to %d' };
	var move  = function ( typed, of ) { return helpers.moveFields( of || group, typed, words ); };
	check( 'moveFields: two of four, and why; what the box showed goes with it', same( move( { tank: ' 621 ', qty: '2', why: 'bullying' } ), { error: '', field: '', fields: { op: 'move', stay_id: 12, to_tank: 621, reason: 'bullying', seen_live: 4, seen_tank: 522, qty: 2 } } ) );
	check( 'moveFields: all of them, filled in', 4 === move( { tank: '621', qty: '4', why: '' } ).fields.qty );
	check( 'moveFields: no tank, letters, a minus → said, nothing to post, the cursor on the tank', [ '', 'x', '-3', '0', '62 1' ].every( function ( t ) { var r = move( { tank: t, qty: '2' } ); return 'TANK' === r.error && 'tank' === r.field && null === r.fields; } ) );
	check( 'moveFields: the tank it stands in', 'SAME' === move( { tank: '522', qty: '2' } ).error );
	check( 'moveFields: more than there are, none, half a fish, emptied → said, the cursor on the number', [ '5', '0', '1.5', '', 'all' ].every( function ( q ) { var r = move( { tank: '621', qty: q } ); return 'MANY 1 to 4' === r.error && 'qty' === r.field && null === r.fields; } ) );
	check( 'moveFields: a group of one asks and posts no number', same( move( { tank: '621', qty: '', why: '' }, { stay: 7, live: 1, tank: 0 } ).fields, { op: 'move', stay_id: 7, to_tank: 621, reason: '', seen_live: 1, seen_tank: 0 } ) );
	var box = adminSource.slice( adminSource.indexOf( "$move.on('submit'" ), adminSource.indexOf( "$move.on('close'" ) );
	check( 'the box: one press is one move, a key held down sends nothing, and it does not close while a move is on its way', /if \(stayBusy \|\| !moving\) \{\s*return;/.test( box ) && box.indexOf( 'moveBusy(true);' ) < box.indexOf( '$.post(' ) && box.indexOf( 'originalEvent.repeat' ) !== -1 && /\$move\.on\('cancel', function \(e\) \{\s*if \(stayBusy\) \{\s*e\.preventDefault\(\);/.test( box ) );
}() );

// … and the box itself, opened, pressed and closed: the page's own code on a stand-in for the <dialog>.
( function () {
	function page() {
		var at = { on: {}, parts: {}, focus: '', said: [], posts: 0 };
		function part( sel ) {
			var p = at.parts[ sel ] = at.parts[ sel ] || { value: '', words: '', off: false };
			var api = {
				val: function ( v ) { if ( undefined === v ) { return p.value; } p.value = v; return api; },
				text: function ( v ) { p.words = v; return api; },
				prop: function ( k, v ) { if ( 'disabled' === k ) { p.off = v; } return api; },
				attr: function () { return api; }, removeAttr: function () { return api; }, addClass: function () { return api; },
				trigger: function ( what ) { if ( 'focus' === what ) { at.focus = sel; } return api; }
			};
			return api;
		}
		var dialog = { open: false, showModal: function () { dialog.open = true; }, close: function () { if ( dialog.open ) { dialog.open = false; at.on.close(); } } };
		var box    = { 0: dialog, find: part, on: function ( what, sel, fn ) { at.on[ what + ( fn ? ' ' + sel : '' ) ] = fn || sel; return box; } };
		var $      = function ( what ) { return '#fh-cr-move' === what ? box : { attr: function ( k ) { return what.data[ k ]; } }; };
		$.extend   = Object.assign;
		$.post     = function () { at.posts++; var r = { done: function ( fn ) { at.done = fn; return r; }, fail: function ( fn ) { at.fail = fn; return r; } }; return r; };
		var code   = adminSource.slice( adminSource.indexOf( 'var moving = null;' ), adminSource.indexOf( "$(document).on('click', '.fh-cr-act'" ) );
		var run    = new Function( '$', 'root', 'cfg', 'i18n', 'fmt', 'ajaxUrl', 'moveFields', 'failMessage', 'staleReply', 'askNonces', 'notice', 'clearNotice', 'var stayBusy = false;' + code + '; return { open: openMove, busy: function () { return stayBusy; } };' );
		at.api     = run( $, { setTimeout: function () {} }, { nonce: 'n' }, {}, function ( t, v ) { return t.replace( /%[sd]/, v ); }, function () { return '/'; }, helpers.moveFields, function ( res ) { return res.data.message; }, function () { return ''; }, function () {}, function ( cls, msg, stay ) { at.said.push( msg + '|' + stay ); }, function () { at.said = []; } );
		at.dialog  = dialog;
		at.button  = { data: { 'data-tank': '522', 'data-name': 'Test Goby' }, focus: function () { at.focus = 'the button'; } };
		at.press   = function ( tank ) { part( '.fh-cr-move__tank' ).val( tank ); at.on[ 'submit .fh-cr-move__form' ]( { preventDefault: function () {} } ); };
		at.api.open( at.button, 12, 4 );
		return at;
	}
	var refusal = { success: false, data: { message: 'There are 3 now, not 4.', now: { live: 3, tank: 522 }, field: 'qty' } };

	var at = page();
	check( 'the box opens on the tank number, all of them filled in', at.dialog.open && '.fh-cr-move__tank' === at.focus && '4' === at.parts[ '.fh-cr-move__qty' ].value );
	at.dialog.close();
	check( '… closed, the focus is back on the Move… button it was opened from', 'the button' === at.focus );

	at = page();
	at.press( '621' );
	at.done( refusal );
	check( 'a refusal is said in the open box, with the number there is now, and the buttons work', at.dialog.open && 'There are 3 now, not 4.' === at.parts[ '.fh-cr-move__said' ].words && '3' === at.parts[ '.fh-cr-move__qty' ].value && ! at.api.busy() && 0 === at.said.length );

	[ 'done', 'fail' ].forEach( function ( how ) {
		at = page();
		at.press( '621' );
		at.dialog.close(); // Chrome closes it at the third Escape, whatever the page answers.
		var broke = '';
		try { at[ how ]( refusal ); } catch ( e ) { broke = String( e ); }
		check( 'closed by the browser while the move was on its way, then refused (' + how + '): the page says it and it stays, the buttons work again', '' === broke && same( at.said, [ 'There are 3 now, not 4.|true' ] ) && ! at.api.busy() && false === at.parts.button.off, broke );
		at.api.open( at.button, 12, 4 );
		check( '… and Move… opens again', at.dialog.open && 0 === at.said.length && 1 === at.posts );
	} );
}() );

// Bulk edit of the Ready to ship day (the Fish groups tab): what one press posts.
check( 'bulkReadyFields: the ticked ids once each, whole numbers only, and the day as stored', 'function' === typeof helpers.bulkReadyFields && same( helpers.bulkReadyFields( [ '12', 12, '7', 'x', '0', -3, '9' ], '2026-12-08', 'n1' ), { action: 'fishotel_cleanroom_stays_ready', nonce: 'n1', stay_ids: [ 12, 7, 9 ], date: '2026-12-08' } ) );
check( 'bulkReadyFields: no tick or no day → null (nothing is posted)', null === helpers.bulkReadyFields( [], '2026-12-08', 'n1' ) && null === helpers.bulkReadyFields( [ 3 ], '', 'n1' ) && null === helpers.bulkReadyFields( [ 3 ], '12/08/2026', 'n1' ) );
check( 'bulkCountText: "1 ticked" / "3 ticked" / none', '1 ticked' === helpers.bulkCountText( 1, {} ) && '3 ticked' === helpers.bulkCountText( 3, {} ) && '' === helpers.bulkCountText( 0, {} ) );

var manyIds = [];
for ( var mi = 1; mi <= 501; mi++ ) { manyIds.push( mi ); }
check( 'bulkReadyFields: more than the most one press may set (500) → null, Set stays off', null === helpers.bulkReadyFields( manyIds, '2026-12-08', 'n1', 500 ) && null !== helpers.bulkReadyFields( manyIds.slice( 0, 500 ), '2026-12-08', 'n1', 500 ) );
check( 'bulkCountText: over the most, it says so ("501 ticked — at most 500 at a time")', '501 ticked — at most 500 at a time' === helpers.bulkCountText( 501, { tooMany: '%1$d ticked — at most %2$d at a time' }, 500 ) && '500 ticked' === helpers.bulkCountText( 500, {}, 500 ) );

console.log( '' );
// A short note (Board card line, Fish groups row): a click, a tap, Enter or Space opens it, again closes it.
check( 'shortOpen: closed → open, open → closed', 'function' === typeof helpers.shortOpen && true === helpers.shortOpen( 'false' ) && false === helpers.shortOpen( 'true' ) && true === helpers.shortOpen( null ) );

// Fish already in tanks, tied to their order (Tie): the count sentence and the day a check-in uses — the
// same templates and answers as the server (fixtures/tie-counts.json, which tie-order-test.php reads too).
var ties = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'tie-counts.json' ), 'utf8' ) );
ties.cases.forEach( function ( c ) {
	check( 'tieCount ' + c.received + '/' + c.doa + '/' + c.total + '/' + c.groups + ': ' + c.kind, 'function' === typeof helpers.tieCount && c.text === helpers.tieCount( c.received, c.doa, c.total, c.groups, ties.words ) && c.kind === helpers.tieKind( c.received, c.doa, c.total ), helpers.tieCount && helpers.tieCount( c.received, c.doa, c.total, c.groups, ties.words ) );
} );
ties.days.forEach( function ( c ) {
	check( 'checkinDay "' + c.received + '": ' + c.why, 'function' === typeof helpers.checkinDay && same( helpers.checkinDay( c.received, c.today ), { ymd: c.ymd, why: c.why } ) );
} );
var cw  = { confirmCheckinOn: 'on %s', confirmCheckinToday: 'today %s', confirmCheckinFuture: 'today %1$s, not %2$s' };
var usd = function ( ymd ) { return ymd.slice( 5, 7 ) + '-' + ymd.slice( 8, 10 ) + '-' + ymd.slice( 2, 4 ); };
check( 'checkinConfirm: the Received date when filled, today when empty or still to come — as MM-DD-YY', 'function' === typeof helpers.checkinConfirm && 'on 12-01-26' === helpers.checkinConfirm( '2026-12-01', '2026-12-12', cw, usd ) && 'today 12-12-26' === helpers.checkinConfirm( '', '2026-12-12', cw, usd ) && 'today 12-12-26, not 12-20-26' === helpers.checkinConfirm( '2026-12-20', '2026-12-12', cw, usd ) );

// The review and the walk of the tie: a group of another fish picked by hand is said; a group ticked on two
// lines is caught before the question; the guard's button names the lines; a reply the page flashes is not
// alerted too.
var line = { fish: 'test tang', alias: '', product: '12', size: 'm' };
check( 'tieSameFish: the same product, or the same name; a size only differs when both have one', 'function' === typeof helpers.tieSameFish && helpers.tieSameFish( line, { fish: 'test tang', product: '', size: 'm' } ).fish && helpers.tieSameFish( line, { fish: 'other', product: '12', size: '' } ).fish && helpers.tieSameFish( line, { fish: 'other', product: '12', size: '' } ).size && ! helpers.tieSameFish( line, { fish: 'test goby', product: '13', size: 'm' } ).fish && ! helpers.tieSameFish( line, { fish: 'test tang', product: '12', size: 'l' } ).size );
check( 'tieDoubles: the groups ticked on more than one line, with the lines', 'function' === typeof helpers.tieDoubles && same( helpers.tieDoubles( { 7: [ { head: 30 }, { head: 31 } ], 10: [ { head: 30 } ], 11: [ { head: 32 } ] } ), [ { head: 30, lines: [ '7', '10' ] } ] ) && same( helpers.tieDoubles( { 7: [ { head: 30 } ] } ), [] ) );
var gw = { guardNone: 'Nothing else to check in', guardGo: 'Check in %d lines', guardGo1: 'Check in 1 line', guardNamed: '%1$s (%2$s)' };
check( 'guardGoText: names the lines it will check in (up to three)', 'function' === typeof helpers.guardGoText && 'Check in 1 line (line 6 Test Mandarin)' === helpers.guardGoText( [ 'line 6 Test Mandarin' ], gw ) && 'Check in 2 lines (line 6 A; line 7 B)' === helpers.guardGoText( [ 'line 6 A', 'line 7 B' ], gw ) && 'Check in 4 lines' === helpers.guardGoText( [ 'a', 'b', 'c', 'd' ], gw ) && 'Nothing else to check in' === helpers.guardGoText( [], gw ) );
check( 'replyAlert: a reply whose words are flashed onto the reloaded page is not alerted too', 'function' === typeof helpers.replyAlert && '' === helpers.replyAlert( { message: 'x', flashed: true }, 'Saved.' ) && 'x' === helpers.replyAlert( { message: 'x' }, 'Saved.' ) && 'Saved.' === helpers.replyAlert( {}, 'Saved.' ) );

// The proof of 0.46.33: a group of another fish picked by hand got the bold "That fits." (F4), and after a tie the
// page reloaded where it was, its answer out of view at the top (F3).
ties.other.forEach( function ( c ) {
	check( 'tieCount with a ticked group of another fish ' + c.received + '/' + c.doa + '/' + c.total + '/' + c.groups + ': no "That fits."', 'function' === typeof helpers.tieCount && c.text === helpers.tieCount( c.received, c.doa, c.total, c.groups, ties.words, true ) && -1 === c.text.indexOf( 'That fits' ), helpers.tieCount && helpers.tieCount( c.received, c.doa, c.total, c.groups, ties.words, true ) );
} );
check( 'tieCount without that warning still says "That fits."', / That fits\.$/.test( helpers.tieCount( 6, 1, 5, 1, ties.words, false ) ) );
check( 'tieWarned: a line with a ticked row that carries the warning (its "No group … looks like these fish" goes)', 'function' === typeof helpers.tieWarned && true === helpers.tieWarned( [ { warn: '' }, { warn: '#40 is X; line 7 says Y.' } ] ) && false === helpers.tieWarned( [ { warn: '' } ] ) && false === helpers.tieWarned( [] ) );
check( 'reloadAtTop: a reply whose words are flashed reloads at the top of the page, where they are', 'function' === typeof helpers.reloadAtTop && true === helpers.reloadAtTop( { flashed: true } ) && false === helpers.reloadAtTop( { message: 'x' } ) && false === helpers.reloadAtTop( null ) );
var crCss = fs.readFileSync( path.join( __dirname, '..', 'css', 'clean-room-admin.css' ), 'utf8' );
check( 'the hidden note is hidden (.fh-cr-sub is display: block)', /\.fh-cr-tie__note\[hidden\]\s*\{[^}]*display:\s*none/.test( crCss ) );
var crSrc = fs.readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' );
var tieGo = crSrc.slice( crSrc.indexOf( "$order.on('click', '.fh-cr-tie-go'" ), crSrc.indexOf( "$order.on('click', '.fh-cr-tie-undo'" ) );
check( 'the Tie button goes to the top before its reload when the words are flashed', /reloadAtTop\(res\.data\)[\s\S]{0,120}scrollTo\(0, 0\)[\s\S]{0,200}location\.reload\(\)/.test( tieGo ) );

// 0.46.35: the Cost box reads as money — the same cases as Costing::dollars() / cost_in() (fixtures/money.json).
var money = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'money.json' ), 'utf8' ) );
var moneyBad = money.dollars.filter( function ( c ) { return helpers.dollars( c[0] ) !== c[1]; } ).map( function ( c ) { return JSON.stringify( c[0] ) + ' → ' + helpers.dollars( c[0] ); } );
check( 'dollars(): "$12.34", to the nearest cent, as the server writes it (fixtures/money.json)', 0 === moneyBad.length, moneyBad.join( '; ' ) );
var costBad = money.cost_in.filter( function ( c ) {
	var r = helpers.costIn( c[0] );
	return r.state !== c[1] || ( null === c[2] ? null !== r.value : Math.abs( r.value - c[2] ) > 1e-9 );
} ).map( function ( c ) { return JSON.stringify( c[0] ) + ' → ' + JSON.stringify( helpers.costIn( c[0] ) ); } );
check( 'costIn(): the Cost box read back as the server reads it (fixtures/money.json)', 0 === costBad.length, costBad.join( '; ' ) );
var blurSrc = crSrc.slice( crSrc.indexOf( "$order.on('blur', '.fh-cr-input--cost'" ), crSrc.indexOf( "$order.on('blur', '.fh-cr-input--cost'" ) + 600 );
check( 'leaving the Cost box shows the amount as money; a text that is no amount stays as typed', /costIn\(this\.value\)[\s\S]{0,80}state === 'ok'[\s\S]{0,120}dollars\(read\.value\)/.test( blurSrc ) );
check( 'after a Save the boxes show the prices as saved (the reply\'s costs)', /fillFigures\(d\.figures, d\.line_ids, d\.seen, d\.costs\)/.test( crSrc ) && /if \(costs\) \{[\s\S]{0,200}costAfterReply\(/.test( crSrc ) );
var oiSrc = fs.readFileSync( path.join( __dirname, '..', 'js', 'order-import.js' ), 'utf8' );
check( 'the import preview shows a price as money: the Price column and "price $4.56"', /role === 'price' \? money\(value\)/.test( oiSrc ) && /fmt\(t\.priceN, money\(row\.price\)\)/.test( oiSrc ) );
var oeSrc = fs.readFileSync( path.join( __dirname, '..', 'js', 'order-entry.js' ), 'utf8' );
check( 'Enter and Tab still walk from the Cost box (a text box now)', oeSrc.indexOf( "'tr.fh-cr-line input[type=\"number\"], tr.fh-cr-line input.fh-cr-input--cost'" ) !== -1 );

// 0.46.35: the forum thread link — the same rules as Orders::forum_url_in() / notes_address() (fixtures/forum-addresses.json).
var forum = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'forum-addresses.json' ), 'utf8' ) );
var urlBad = forum.urls.filter( function ( c ) { return helpers.forumUrlIn( c[0] ) !== c[1]; } ).map( function ( c ) { return JSON.stringify( c[0] ) + ' → ' + JSON.stringify( helpers.forumUrlIn( c[0] ) ); } );
check( 'forumUrlIn(): what the box takes, as the server reads it', 0 === urlBad.length, urlBad.join( '; ' ) );
var noteBad = forum.notes.filter( function ( c ) {
	var r = helpers.notesAddress( c[0] );
	return r.address !== c[1] || r.rest !== ( null === c[2] ? c[0] : c[2] );
} ).map( function ( c ) { return JSON.stringify( c[0] ) + ' → ' + JSON.stringify( helpers.notesAddress( c[0] ) ); } );
check( 'notesAddress(): the one address in the Notes and the words that stay, as the server reads them', 0 === noteBad.length, noteBad.join( '; ' ) );
var moveSrc = crSrc.slice( crSrc.indexOf( "$order.on('click', '.fh-cr-forum-move'" ), crSrc.indexOf( "$order.on('click', '.fh-cr-forum-move'" ) + 1400 );
check( '"Move this address…" moves it on the page only (nothing is posted), never over a link that is there, and says to Save', moveSrc.length > 100 && /notesAddress\(\$notes\.val\(\)\)/.test( moveSrc ) && /\$link\.val\(moved\.address\)/.test( moveSrc ) && /\$notes\.val\(moved\.rest\)/.test( moveSrc ) && /forumFilled/.test( moveSrc ) && /forumMoved/.test( moveSrc ) && ! /\$\.post|ajax\(/.test( moveSrc ) );

// 0.46.35: typing is never lost quietly — an old page keeps working, a refused request says so, "Leave this page?".
var nCfg = { nonce: 'old', settingsNonce: 'old-s', ajaxUrl: 'u' };
check( 'takeNonces: new nonces replace the stale ones, nothing else changes', true === helpers.takeNonces( nCfg, { nonce: 'new', settingsNonce: 'new-s' } ) && 'new' === nCfg.nonce && 'new-s' === nCfg.settingsNonce && 'u' === nCfg.ajaxUrl );
check( 'takeNonces: the Ready to ship card\'s nonce too (an order page)', true === helpers.takeNonces( nCfg, { saleNonce: 'sale-new' } ) && 'sale-new' === nCfg.saleNonce && 'new' === nCfg.nonce );
check( 'takeNonces: nothing brought, nothing changed', false === helpers.takeNonces( nCfg, undefined ) && false === helpers.takeNonces( nCfg, { nonce: '' } ) && false === helpers.takeNonces( nCfg, 'x' ) && 'new' === nCfg.nonce );
check( 'staleReply: "-1" (an old security key) as a body, a 403 reply or a JSON reply', 'nonce' === helpers.staleReply( '-1' ) && 'nonce' === helpers.staleReply( -1 ) && 'nonce' === helpers.staleReply( { status: 403, responseText: '-1' } ) && 'nonce' === helpers.staleReply( { responseJSON: -1 } ) );
check( 'staleReply: "0" (logged out)', 'login' === helpers.staleReply( '0' ) && 'login' === helpers.staleReply( 0 ) && 'login' === helpers.staleReply( { status: 400, responseText: ' 0 ' } ) && 'login' === helpers.staleReply( { responseJSON: 0 } ) );
check( 'staleReply: anything else is the server\'s own answer', '' === helpers.staleReply( { success: false, data: { message: 'x' } } ) && '' === helpers.staleReply( { responseText: '{"success":false}' } ) && '' === helpers.staleReply( null ) && '' === helpers.staleReply( { responseJSON: { success: false } } ) );
var snapA = helpers.formSnapshot( [ { name: 'supplier', value: '' }, { name: 'notes', value: '' } ] );
var snapB = helpers.formSnapshot( [ { name: 'supplier', value: 'Reef Supply Co' }, { name: 'notes', value: '' } ] );
check( 'formSnapshot: the same fields give the same text; a field typed gives another', snapA === helpers.formSnapshot( [ { name: 'supplier', value: '' }, { name: 'notes', value: null } ] ) && snapA !== snapB );
check( 'unsaved: something typed in the top card or the lines', true === helpers.unsaved( { saved: snapA, now: snapB } ) && false === helpers.unsaved( { saved: snapA, now: snapA } ) );
check( 'unsaved: a Ready to ship day typed and not saved', true === helpers.unsaved( { saved: snapA, now: snapA, saleSaved: '', saleNow: '2026-12-20' } ) && false === helpers.unsaved( { saved: snapA, now: snapA, saleSaved: '2026-12-20', saleNow: '2026-12-20' } ) );
check( 'unsaved: never once a Save, Add lines or Check in succeeded (leaving), and not for the card\'s own Save', false === helpers.unsaved( { saved: snapA, now: snapB, leaving: true } ) && false === helpers.unsaved( { saved: snapA, now: snapA, saleSaved: '', saleNow: '2026-12-20', saleSubmitting: true } ) && true === helpers.unsaved( { saved: snapA, now: snapB, saleSubmitting: true } ) );
var pageSrc = crSrc.slice( crSrc.indexOf( 'var watch = {' ) );
// The question itself (beforeLeave()), run with a stand-in event: it asks only when something typed would be lost.
function fakeLeave() {
	var e = { prevented: false, originalEvent: {} };
	e.preventDefault = function () { e.prevented = true; };
	return e;
}
var leaveTyped = fakeLeave();
var leaveSame = fakeLeave();
var leaveGone = fakeLeave();
var leaveSale = fakeLeave();
check( 'beforeLeave: typing not saved — the browser asks (preventDefault, an empty returnValue)', 'function' === typeof helpers.beforeLeave && '' === helpers.beforeLeave( leaveTyped, { saved: snapA, now: snapB } ) && leaveTyped.prevented && '' === leaveTyped.originalEvent.returnValue );
check( 'beforeLeave: nothing typed, or the page going after a Save / Add lines / Check in — no question', undefined === helpers.beforeLeave( leaveSame, { saved: snapA, now: snapA, saleSaved: '', saleNow: '' } ) && ! leaveSame.prevented && ! ( 'returnValue' in leaveSame.originalEvent ) && undefined === helpers.beforeLeave( leaveGone, { saved: snapA, now: snapB, leaving: true } ) && ! leaveGone.prevented );
check( 'beforeLeave: a Ready to ship day typed and not saved — the browser asks', '' === helpers.beforeLeave( leaveSale, { saved: snapA, now: snapA, saleSaved: '', saleNow: '2027-01-22' } ) && leaveSale.prevented );
check( 'beforeLeave: a Save that never came back (a snapshot of nothing) still asks', '' === helpers.beforeLeave( fakeLeave(), { saved: '', now: snapA } ) );
// The page hands it its real state — the exact line, so a handler that skips the question is caught.
check( 'the page asks through beforeLeave() with the page\'s own state', -1 !== pageSrc.indexOf( "$(root).on('beforeunload.fhCleanRoom', function (e) { return beforeLeave(e, leaveState()); });" ) && -1 !== pageSrc.indexOf( "return { saved: watch.saved, now: snapNow(), saleSaved: watch.saleSaved, saleNow: $saleDate.length ? $saleDate.val() : '', leaving: watch.leaving, saleSubmitting: watch.saleSubmitting, qtTyped: qtTyped() };" ) && 1 === ( pageSrc.match( /beforeunload/g ) || [] ).length );
check( 'what was loaded is the starting point (after the page\'s own scripts ran)', /root\.setTimeout\(function \(\) \{[\s\S]{0,120}markSaved\(\);[\s\S]{0,40}watch\.saleSaved = /.test( pageSrc ) );
// The walk of 0.46.35: typing while a Save was waiting was lost — the Cost box put back to the old price, other
// typing counted as saved. What was posted is what is saved.
check( 'savedAfterReply: nothing typed while the Save waited — the page as the answer left it is saved', 'function' === typeof helpers.savedAfterReply && snapB === helpers.savedAfterReply( snapA, snapA, snapB ) );
check( 'savedAfterReply: typed while the Save waited — nothing counts as saved, so leaving asks', '' === helpers.savedAfterReply( snapA, snapB, snapB ) && true === helpers.unsaved( { saved: helpers.savedAfterReply( snapA, snapB, snapB ), now: snapB } ) );
check( 'costAfterReply: the box as saved ("12.3" → "$12.30") when it was not touched while the Save waited', 'function' === typeof helpers.costAfterReply && '$12.30' === helpers.costAfterReply( '12.3', '12.3', '$12.30' ) );
check( 'costAfterReply: a price typed while the Save waited stays in the box (never put back to the old one)', '31.00' === helpers.costAfterReply( '31.00', '$35.00', '$35.00' ) && '$31.00' === helpers.costAfterReply( '$31.00', '$35.00', '$35.00' ) );
check( 'costAfterReply: an answer without the line\'s text leaves the box as it is', '$5.00' === helpers.costAfterReply( '$5.00', '$5.00', undefined ) );
var saveSrc = crSrc.slice( crSrc.indexOf( 'function saveOrder(done, failed, then)' ), crSrc.indexOf( "$order.on('submit', function (e)" ) );
check( 'the Save takes what it posts before it posts, and marks only that as saved', /var data = \$order\.serializeArray\(\);\s*\/\/[^\n]*\n\s*var posted = formSnapshot\(data\);\s*\$lines\.find\('\.fh-cr-input--cost'\)\.each\(function \(\) \{\s*\$\(this\)\.data\('fhPosted', this\.value\);/.test( saveSrc ) && /var atReply = snapNow\(\);\s*fillFigures\(d\.figures, d\.line_ids, d\.seen, d\.costs\);[\s\S]{0,260}watch\.saved = savedAfterReply\(posted, atReply, snapNow\(\)\);/.test( saveSrc ) && -1 === saveSrc.indexOf( 'markSaved()' ) );
check( 'the answer\'s prices go into the Cost boxes through costAfterReply()', /\$cost\.val\(costAfterReply\(\$cost\.val\(\), \$cost\.data\('fhPosted'\), costs\[i\]\)\);/.test( crSrc ) );
check( 'a new order\'s Save opens it without asking', /watch\.leaving = true; \/\/ Saved: the new order opens\.\s*root\.location\.href = d\.redirect;/.test( crSrc ) );
check( 'a deleted order (the delete confirmed) goes to the list without asking', /op: 'delete', order_id[\s\S]{0,200}watch\.leaving = true; \/\/ Deleted[^\n]*\n\s*root\.location\.href = res\.data\.redirect;/.test( crSrc ) );
check( 'a successful Check in reloads without asking', /watch\.leaving = true; \/\/ Checked in[^\n]*\n\s*root\.location\.reload\(\);/.test( crSrc ) );
check( 'the Ready to ship card\'s own Save is not asked about its own day', /\$\('#fh-cr-sale-form'\)\.on\('submit', function \(\) \{\s*watch\.saleSubmitting = true;/.test( crSrc ) );
check( 'a refused request says so in plain words and asks the heartbeat for a new key at once', /function fail\(res\) \{\s*var stale = staleReply\(res\);[\s\S]{0,300}staleLogin[\s\S]{0,120}staleNonce[\s\S]{0,80}askNonces\(\);/.test( crSrc ) && /connectNow\(\)/.test( crSrc ) );
check( 'Read it and Add lines too (the import\'s own failures)', /function failed\(xhr\) \{\s*var stale = admin\.helpers[\s\S]{0,200}staleReply\(xhr\)[\s\S]{0,600}admin\.askNonces\(\)/.test( oiSrc ) );
check( 'Add lines: let the page go without asking once the lines are saved', /admin\.leaveOk\(\);[^\n]*\n\s*\}\s*root\.location\.href = res\.data\.redirect/.test( oiSrc ) );

console.log( 'The supplier sentence stays on the page' );
var said = typeof helpers.saveReply === 'function' ? helpers.saveReply( { message: 'Fish order saved. 3 groups of this order in the tanks took the supplier Reef Supply Co.', saved: 'Fish order saved.', lasting: true }, 'Saved.' ) : null;
check( 'saveReply(): a lasting reply goes into a notice, whole; beside Save only "Fish order saved."', said && said.lasting === 'Fish order saved. 3 groups of this order in the tanks took the supplier Reef Supply Co.' && said.status === 'Fish order saved.', JSON.stringify( said ) );
said = typeof helpers.saveReply === 'function' ? helpers.saveReply( { message: 'Fish order saved.' }, 'Saved.' ) : null;
check( 'saveReply(): any other Save says its message beside Save, no notice', said && said.status === 'Fish order saved.' && said.lasting === '' );
said = typeof helpers.saveReply === 'function' ? helpers.saveReply( {}, 'Saved.' ) : null;
check( 'saveReply(): no words in the reply → the fallback', said && said.status === 'Saved.' && said.lasting === '' );
check( 'the notice is shown like the page\'s lasting ones (the flash under the tabs), never faded out', /\$\('<div class="fishotel-misc-notice fh-cr-flash fh-cr-flash--save fishotel-misc-notice--success" role="status"><\/div>'\)\s*\.text\(said\.lasting\)\s*\.insertAfter\(\$\('\.fh-cr-wrap \.fh-cr-tabs'\)\.first\(\)\);/.test( saveSrc ) && -1 === saveSrc.indexOf( 'fadeOut' ) );
check( 'a new Save takes the last notice away first', /\$orderStatus\.removeClass\('is-error is-ok'\)\.text\('…'\);\s*\$\('\.fh-cr-flash--save'\)\.remove\(\);/.test( saveSrc ) );

console.log( 'The fish search\'s suggestion list is never cut off (the owner: "Correct the fish…" showed one fish of the list)' );
var adminCss = fs.readFileSync( path.join( __dirname, '..', 'css', 'clean-room-admin.css' ), 'utf8' ).replace( /\/\*[\s\S]*?\*\//g, '' );
var cssRules = [];
adminCss.replace( /([^{}]+)\{([^{}]*)\}/g, function ( all, sel, body ) {
	cssRules.push( { selectors: sel.split( ',' ).map( function ( s ) { return s.trim(); } ), body: body } );
	return all;
} );
function specificity( sel ) {
	var s = sel.replace( /::?[a-z-]+\([^)]*\)/g, ' .x ' ).replace( /::[a-z-]+/g, ' x ' );
	var ids = ( s.match( /#[\w-]+/g ) || [] ).length;
	var cls = ( s.match( /\.[\w-]+|\[[^\]]+\]|:[a-z-]+/g ) || [] ).length;
	var els = ( s.replace( /#[\w-]+|\.[\w-]+|\[[^\]]+\]|:[a-z-]+/g, ' ' ).match( /[a-z][\w-]*/gi ) || [] ).length;
	return ids * 10000 + cls * 100 + els;
}
// Every rule that clips any cell of a table (a selector ending in a bare "td").
var clipping = [];
cssRules.forEach( function ( r ) {
	if ( /overflow\s*:\s*hidden/.test( r.body ) ) {
		r.selectors.forEach( function ( s ) {
			if ( /(^|\s|>)td$/.test( s ) ) {
				clipping.push( s );
			}
		} );
	}
} );
var panelOpen = [];
cssRules.forEach( function ( r ) {
	if ( /overflow\s*:\s*visible/.test( r.body ) ) {
		r.selectors.forEach( function ( s ) {
			if ( /tr\.fh-cr-identify\s*>?\s*td$/.test( s ) ) {
				panelOpen.push( s );
			}
		} );
	}
} );
check( 'the stylesheet still clips the order grid\'s cells (what the next check guards against)', clipping.indexOf( '.fh-cr-order .fh-cr-grid td' ) >= 0, JSON.stringify( clipping ) );
var unbeaten = clipping.filter( function ( c ) {
	return ! panelOpen.some( function ( o ) { return specificity( o ) > specificity( c ); } );
} );
check( 'the "Identify… / Correct the fish…" panel\'s cell is overflow: visible over EVERY rule that clips a table cell — '
	+ 'its fish search\'s list hangs out of that cell over the following lines; clipped, only its first fish shows (0.46.38 on the fish order page)',
	panelOpen.length > 0 && 0 === unbeaten.length, 'not beaten: ' + JSON.stringify( unbeaten ) + ' by ' + JSON.stringify( panelOpen ) );
var upRule = cssRules.filter( function ( r ) { return r.selectors.indexOf( '.fh-cr-suggest.fh-cr-suggest--up' ) >= 0; } )[0];
check( 'a list with no room under its input in the table\'s scrolling wrapper can open above it', upRule && /top\s*:\s*auto/.test( upRule.body ) && /bottom\s*:\s*100%/.test( upRule.body ) );
var place = typeof helpers.suggestPlace === 'function' ? helpers.suggestPlace : function () { return null; };
check( 'suggestPlace(): room under the input → under it, height as the stylesheet says', JSON.stringify( { up: false, maxHeight: null } ) === JSON.stringify( place( 250, 600, 100, 12 ) ) );
check( 'suggestPlace(): the last line of a table (no room under it, room above) → above', JSON.stringify( { up: true, maxHeight: null } ) === JSON.stringify( place( 250, 90, 700, 12 ) ) );
check( 'suggestPlace(): no room either side → the roomier side, the list shortened to fit it (its own padding and gap counted), it scrolls inside', JSON.stringify( { up: true, maxHeight: 125 } ) === JSON.stringify( place( 250, 60, 137, 12 ) ) && JSON.stringify( { up: false, maxHeight: 40 } ) === JSON.stringify( place( 250, 20, 10, 12 ) ) );
check( 'suggestPlace(): a list that just fits stays where it is', JSON.stringify( { up: false, maxHeight: null } ) === JSON.stringify( place( 88, 100, 900, 12 ) ) );
var renderSrc = crSrc.slice( crSrc.indexOf( 'function renderSuggest(' ), crSrc.indexOf( 'function attachSuggest(' ) );
check( 'every suggestion list is placed as it opens (renderSuggest → placeSuggest)', /\$input\.after\(\$list\);\s*placeSuggest\(\$list, \$input\);/.test( renderSrc ) );

console.log( 'The fish order\'s column headings stay in sight while the lines scroll (the owner, 12-18-26: "like an excel sheet")' );
// The stylesheet read with its @media / @container blocks: every rule knows the at-rules around it.
function nestedRules( css ) {
	var out = [];
	var stack = [];
	var buf = '';
	for ( var i = 0; i < css.length; i++ ) {
		var c = css.charAt( i );
		if ( '{' === c ) {
			var pre = buf.trim();
			buf = '';
			if ( '@' === pre.charAt( 0 ) ) {
				stack.push( pre.replace( /\s+/g, ' ' ) );
			} else {
				var end = css.indexOf( '}', i );
				out.push( { selectors: pre.split( ',' ).map( function ( x ) { return x.trim().replace( /\s+/g, ' ' ); } ), body: css.slice( i + 1, end ), at: stack.slice() } );
				i = end;
			}
		} else if ( '}' === c ) {
			stack.pop();
			buf = '';
		} else if ( ';' === c ) {
			buf = '';
		} else {
			buf += c;
		}
	}
	return out;
}
function decl( body, prop ) {
	var m = new RegExp( '(?:^|;|\\s)' + prop + '\\s*:\\s*([^;]+)' ).exec( body );
	return m ? m[1].trim() : null;
}
var nested = nestedRules( adminCss );
var orderView = fs.readFileSync( path.join( __dirname, '..', 'views', 'order.php' ), 'utf8' );
check( 'the lines table sits in its own frame and wrapper (views/order.php): the frame is what the stylesheet measures',
	/<div class="fh-cr-lines-frame"><div class="fh-cr-grid-wrap fh-cr-lines-wrap">\s*<table class="widefat fh-cr-table fh-cr-grid" id="fh-cr-lines"/.test( orderView ) && /<\/table>\s*<\/div><\/div>\s*<template id="fh-cr-line-template">/.test( orderView ) );
var HEAD = '.fh-cr-order .fh-cr-lines-wrap > .fh-cr-grid > thead > tr > th';
var headRules = nested.filter( function ( r ) { return r.selectors.indexOf( HEAD ) >= 0; } );
var stickyRule = headRules.filter( function ( r ) { return 'sticky' === decl( r.body, 'position' ); } )[0];
var listRule = nested.filter( function ( r ) { return r.selectors.indexOf( '.fh-cr-suggest' ) >= 0 && decl( r.body, 'z-index' ); } )[0];
var headZ = stickyRule ? parseInt( decl( stickyRule.body, 'z-index' ), 10 ) : NaN;
var listZ = listRule ? parseInt( decl( listRule.body, 'z-index' ), 10 ) : NaN;
check( 'each heading is position: sticky under WordPress\'s admin bar (its own height variable: 32 px, 46 px on a narrow screen)',
	!! stickyRule && /^var\(--wp-admin--admin-bar--height\b/.test( decl( stickyRule.body, 'top' ) || '' ) );
check( 'the headings are opaque: the table\'s own colour (dark admin\'s raised grey, else the section\'s table colour, else a plain colour) — lines never show through them',
	!! stickyRule && /^var\(--fh-da-raised, var\(--fh-bg-secondary, #[0-9a-f]{6}\)\)$/i.test( decl( stickyRule.body, 'background-color' ) || '' ) );
check( 'one order of layers: page < the headings < an open suggestion list ("Correct the fish…" stays readable over them) < WordPress\'s admin bar and menus (9990 and up)',
	headZ > 0 && headZ < listZ && listZ < 9990, 'headings ' + headZ + ', list ' + listZ );
var stickyAt = nested.filter( function ( r ) { return /position\s*:\s*sticky/.test( r.body ) && r.selectors.some( function ( x ) { return x.indexOf( 'fh-cr-lines' ) >= 0; } ); } );
check( 'printing is unchanged: everything of the frozen headings is screen only',
	stickyAt.length > 0 && nested.every( function ( r ) {
		var ours = r.selectors.some( function ( x ) { return /fh-cr-lines-(frame|wrap)/.test( x ); } );
		return ! ours || r.at.some( function ( a ) { return /^@media screen\b/.test( a ); } );
	} ) );
check( 'on a phone (below 601 px WordPress\'s admin bar is not fixed) the headings stick to the very top',
	headRules.some( function ( r ) { return '0' === decl( r.body, 'top' ) && r.at.join( ' ' ).indexOf( '@media screen and (max-width: 600px)' ) >= 0; } ) );
var frameRule = nested.filter( function ( r ) { return r.selectors.indexOf( '.fh-cr-order .fh-cr-lines-frame' ) >= 0; } )[0];
check( 'the frame is a size container named fh-cr-lines', !! frameRule && /^fh-cr-lines\s*\/\s*inline-size$/.test( decl( frameRule.body, 'container' ) || '' ) );
var windowMode = nested.filter( function ( r ) { return 0 === r.at.filter( function ( a ) { return /^@container/.test( a ); } ).length && r.selectors.indexOf( '.fh-cr-order .fh-cr-lines-frame > .fh-cr-lines-wrap' ) >= 0; } )[0];
check( 'while the table fits, its wrapper is no scroll box (a box that scrolls, even only sideways, would hold the headings inside it) — and that beats the wrappers\' overflow-x: auto',
	!! windowMode && 'visible' === decl( windowMode.body, 'overflow' ) && specificity( '.fh-cr-order .fh-cr-lines-frame > .fh-cr-lines-wrap' ) > specificity( '.fh-cr-grid-wrap' ) );
// Nothing else between a heading and the window may scroll or clip: no rule outside the narrow-box blocks gives the
// order form, the page wrapper, the frame or the lines wrapper an overflow (cells and the panel are not ancestors of a heading).
var clipsAncestor = [];
nested.forEach( function ( r ) {
	var ov = /(^|;|\s)overflow(-x|-y)?\s*:\s*(?!\s|visible)/.test( r.body );
	if ( ! ov ) {
		return;
	}
	r.selectors.forEach( function ( x ) {
		if ( /(\.fh-cr-order|#fh-cr-order|\.fh-cr-wrap|\.fh-cr-lines-frame|\.fh-cr-lines-wrap|#fh-cr-lines|\.fh-cr-grid|thead|> tr)$/.test( x ) && ! /\.fh-cr-grid-wrap$/.test( x ) ) {
			clipsAncestor.push( x );
		}
	} );
} );
check( 'no other rule makes a box around the headings scroll or clip (that would quietly unfreeze them)', 0 === clipsAncestor.length, JSON.stringify( clipsAncestor ) );
// Too narrow for the whole table: one block per view, each threshold = the min-width it gives that table.
var VIEWS = {
	entry: '.fh-cr-order[data-view="entry"]:not([data-more="1"])',
	more: '.fh-cr-order[data-view="entry"][data-more="1"]',
	numbers: '.fh-cr-order[data-view="numbers"]'
};
Object.keys( VIEWS ).forEach( function ( v ) {
	var pre = VIEWS[ v ];
	var inBlock = nested.filter( function ( r ) { return r.at.some( function ( a ) { return /^@container fh-cr-lines \(max-width: \d+\.98px\)$/.test( a ); } ) && r.selectors.some( function ( x ) { return 0 === x.indexOf( pre + ' ' ); } ); } );
	var at = inBlock.length ? inBlock[0].at.filter( function ( a ) { return /^@container/.test( a ); } )[0] : '';
	var limit = at ? parseInt( /max-width: (\d+)\.98px/.exec( at )[1], 10 ) + 1 : 0;
	var same = inBlock.every( function ( r ) { return r.at.indexOf( at ) >= 0; } );
	var box = inBlock.filter( function ( r ) { return r.selectors.indexOf( pre + ' .fh-cr-lines-frame > .fh-cr-lines-wrap' ) >= 0; } )[0];
	var table = inBlock.filter( function ( r ) { return r.selectors.indexOf( pre + ' .fh-cr-lines-wrap > .fh-cr-grid' ) >= 0; } )[0];
	var head = inBlock.filter( function ( r ) { return r.selectors.indexOf( pre + ' .fh-cr-lines-wrap > .fh-cr-grid > thead > tr > th' ) >= 0; } )[0];
	// VERIFY of 12-18-26, MUST 1: a box of its own scrolled the headings out of the window once it reached its end
	// (More columns / Numbers under 1280 px). Too narrow, the table keeps its width and the PAGE scrolls sideways:
	// nothing between a heading and the window scrolls, so the headings stay under the admin bar at every width.
	check( v + ': narrower than ' + limit + ' px the table keeps ' + limit + ' px and the page scrolls sideways — no box of its own (it would take the headings out of the window), the headings still under the admin bar',
		limit > 0 && same && ! box && !! table && limit + 'px' === decl( table.body, 'min-width' ) && ! head
			&& inBlock.every( function ( r ) { return null === decl( r.body, 'overflow' ) && null === decl( r.body, 'overflow-x' ) && null === decl( r.body, 'overflow-y' ) && null === decl( r.body, 'max-height' ); } ),
		JSON.stringify( { at: at, rules: inBlock.length } ) );
	// A min-width this view's table has anywhere else must not exceed the block's threshold (else it spills in the window mode).
	var wider = nested.filter( function ( r ) {
		var mw = decl( r.body, 'min-width' );
		return mw && /px$/.test( mw ) && parseInt( mw, 10 ) > limit && r.selectors.some( function ( x ) { return new RegExp( '^' + pre.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ).replace( ':not\\(\\[data-more="1"\\]\\)', '(:not\\(\\[data-more="1"\\]\\))?' ) + ' \\.fh-cr-grid$' ).test( x ); } );
	} );
	check( v + ': no min-width elsewhere makes this view\'s table wider than ' + limit + ' px', limit > 0 && 0 === wider.length, JSON.stringify( wider.map( function ( r ) { return r.selectors.join( ',' ) + ' ' + decl( r.body, 'min-width' ); } ) ) );
} );
// VERIFY of 12-18-26, MUST 2: the frame is its own formatting context, so a margin on the wrapper inside it no
// longer merged with the next paragraph's (12 px more under the table). The 12 px are the frame's; the wrapper has none.
var frameMargin = nested.filter( function ( r ) { return r.selectors.indexOf( '.fh-cr-order .fh-cr-lines-frame' ) >= 0 && decl( r.body, 'margin' ); } )[0];
check( 'no extra space under the lines table: the frame carries the 12 px margin, the wrapper inside it none (it would not merge with the next paragraph\'s)',
	!! frameMargin && '0 0 12px' === decl( frameMargin.body, 'margin' ) && !! windowMode && '0' === decl( windowMode.body, 'margin-bottom' ) );
var minMore = /\.fh-cr-order\[data-view="entry"\]\[data-more="1"\] \.fh-cr-grid \{\s*min-width: (\d+)px;/.exec( adminCss );
var minNumbers = /\.fh-cr-order\[data-view="numbers"\] \.fh-cr-grid \{\s*min-width: (\d+)px;/.exec( adminCss );
check( 'More columns and Numbers: the width at which the page starts to scroll sideways is exactly the min-width their table already has (1040 / 1020 px)',
	!! minMore && !! minNumbers && adminCss.indexOf( '@container fh-cr-lines (max-width: ' + ( minMore[1] - 1 ) + '.98px)' ) >= 0 && adminCss.indexOf( '@container fh-cr-lines (max-width: ' + ( minNumbers[1] - 1 ) + '.98px)' ) >= 0 );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
