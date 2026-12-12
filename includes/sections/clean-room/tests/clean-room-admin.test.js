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

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
