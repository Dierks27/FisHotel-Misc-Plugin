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
 *       postOrder), and a Save that moves a row leaves nothing "unsaved"
 *       (formSnapshot);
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
check( 'sentNote(): what it was sent as, else the line\'s Sci name; none while the box holds a name or after "none"',
	'Gobius sentus' === admin.sentNote( { orig: 'Gobius sentus' }, '' ) && 'Old sent' === admin.sentNote( { orig: '', sent: 'Old sent' }, ' ' )
	&& '' === admin.sentNote( { orig: 'A', sent: 'B' }, 'C' ) && '' === admin.sentNote( { orig: 'A', off: true }, '' ) && '' === admin.sentNote( { orig: '', sent: '' }, '' ) );
check( 'sentNote(): a line corrected twice shows the FIRST name it was sent as (what the server keeps), not a name typed in between',
	'First sentus' === admin.sentNote( { orig: 'Later typed', sent: 'First sentus' }, '' ) );

var hidden = fn( admin, 'sciBoxHidden' );
var splitSt = { others: [ 'Blue Test Tang' ], was: 'Blue Test Tang' };
check( 'B2. sciBoxHidden(): a split group picking or typing ANOTHER fish hides the box (its name would be stored nowhere)', true === hidden( splitSt, 'Mystery Test Goby', { name: 'Mystery Test Goby', species_id: 9, sci: 'Gobius exemplum' } ) && true === hidden( splitSt, 'Some Typed Goby', null ), json( hidden( splitSt, 'Mystery Test Goby', { name: 'Mystery Test Goby' } ) ) );
check( 'B2. sciBoxHidden(): the line\'s own fish (any spelling) or nothing typed yet: the box shows', false === hidden( splitSt, ' blue  test TANG ', null ) && false === hidden( splitSt, '', null ) && false === hidden( splitSt, 'x', { name: 'Blue Test Tang' } ) );
check( 'B2. sciBoxHidden(): every other group already that fish (the line follows and stores it): the box shows; one other group not that fish: hidden',
	false === hidden( { others: [ 'Mystery Test Goby', 'mystery test goby' ], was: 'Blue Test Tang' }, 'Mystery Test Goby', null ) && true === hidden( { others: [ 'Mystery Test Goby', 'Blue Test Tang' ], was: 'Blue Test Tang' }, 'Mystery Test Goby', null ) );
check( 'B2. sciBoxHidden(): one group alone (no others), or a line\'s panel: never hidden', false === hidden( { others: [], was: 'Blue Test Tang' }, 'Mystery Test Goby', null ) && false === hidden( { was: 'A' }, 'B', null ) );
var fs        = require( 'fs' );
var entrySrc  = fs.readFileSync( path.join( __dirname, '..', 'js', 'order-entry.js' ), 'utf8' );
var adminSrc  = fs.readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' );
var cssSrc    = fs.readFileSync( path.join( __dirname, '..', 'css', 'clean-room-admin.css' ), 'utf8' ).replace( /\/\*[\s\S]*?\*\//g, '' );
function fn( obj, name ) {
	return typeof obj[ name ] === 'function' ? obj[ name ] : function () { return { missing: name }; };
}
// The body of the page's handler that starts with `start` (up to the next top-level handler).
function slice( src, start, end ) {
	var i = src.indexOf( start );
	return i < 0 ? '' : src.slice( i, end ? src.indexOf( end, i + start.length ) : i + 4000 );
}

console.log( 'P4. The top Save tidies the page and keeps the owner at the same line' );
var fold = fn( entry, 'foldAfterSave' );
check( 'foldAfterSave(): every open split editor folds back to its summary after a successful Save',
	'[0,1,3]' === json( fold( [ {}, { offer: false }, { offer: true }, {} ] ) ), json( fold( [ {}, { offer: false }, { offer: true }, {} ] ) ) );
check( 'foldAfterSave(): an offer never used is a proposal and is drawn again as on a reload — it stays', '[]' === json( fold( [ { offer: true } ] ) ) );
var anchor = fn( entry, 'placeAnchor' );
var rects  = [ { top: -300, bottom: -250 }, { top: -250, bottom: 20 }, { top: 20, bottom: 70 }, { top: 70, bottom: 120 }, { top: 900, bottom: 950 } ];
check( 'placeAnchor(): the line of the field the owner is in, when it is in sight', 3 === anchor( rects, 3, 75, 800 ) );
check( 'placeAnchor(): a field out of sight (or none) → the first line below the frozen headings', 2 === anchor( rects, 4, 60, 800 ) && 2 === anchor( rects, -1, 60, 800 ) );
check( 'placeAnchor(): no line → -1', -1 === anchor( [], -1, 75, 800 ) );
var movedRects = rects.map( function ( r, i ) { return { top: r.top, bottom: r.bottom, moved: 3 === i }; } );
check( 'placeAnchor(): a line this Save moves to "Did not come" (or back) is never the anchor — the lines he looks at stay put', 2 === anchor( movedRects, 3, 60, 800 ) );
var saved = slice( entrySrc, "$order.on('fhcr:saved'", '/* "Correct the fish…" reloads the page' );
check( 'after a successful Save (fhcr:saved) the page folds the editors, puts the lines in place, marks the needed boxes, redraws the amber sci count, then scrolls back by the anchor line\'s move and focuses the same field without scrolling',
	/foldAfterSave\(/.test( saved ) && /reorder\(planned\);\s*refreshNeeded\(\);\s*refreshSciCount\(\);\s*keepPlace\(anchor\);/.test( saved ) && /preventScroll: true/.test( saved ) );
check( 'sciLookText(): the amber count\'s words, singular and plural; none at 0',
	'1 sci name to look up' === entry.sciLookText( 1, {} ) && '2 sci names to look up' === entry.sciLookText( 2, {} ) && '' === entry.sciLookText( 0, {} ) );
var sciCount = slice( entrySrc, 'function refreshSciCount()', '$order.on(\'click\', \'.fh-cr-needed-count\'' );
check( 'the amber count after a Save counts the lines whose "sent as" note still shows, links to the first, hides at 0; its link opens Entry first (the Sci boxes are not on Numbers)',
	/\.fh-cr-sent'\);[\s\S]*?!\$note\.prop\('hidden'\)/.test( sciCount ) && /\$count\.attr\('href', '#' \+ first\)/.test( sciCount ) && /prop\('hidden', n === 0\)/.test( sciCount ) && /data-view'\) !== 'entry'\) \{\s*setView\('entry'\);/.test( sciCount )
	&& /\.fh-cr-sci-count\[hidden\]/.test( cssSrc ) );
var saveSrc = slice( adminSrc, 'function saveOrder(', '$order.on(\'submit\'' );
var okAt    = saveSrc.indexOf( "$order.trigger('fhcr:saved'" );
check( 'only a successful Save tidies: fhcr:saved is triggered after the reply was read, never in the refused / failed branches',
	okAt > saveSrc.indexOf( 'fillFigures(d.figures' ) && okAt > 0 && saveSrc.lastIndexOf( 'fhcr:saved' ) === okAt + "$order.trigger('".length && okAt > saveSrc.indexOf( 'if (!res || !res.success)' ) );
check( '"Correct the fish…" reloads the page: it remembers the line first, and the page opens at that line again (its own scroll, not the browser\'s)',
	/cfg\.rememberPlace\(target\.line\);[\s\S]{0,240}root\.location\.reload\(\)/.test( adminSrc ) && /history\.scrollRestoration = 'manual'/.test( entrySrc ) && /PLACE_KEY/.test( entrySrc ) );

console.log( 'P5. The boxes still needed before check-in' );
var need = fn( entry, 'neededOf' );
check( 'live fish, Tank "auto", Size "—": both needed', '{"tank":true,"size":true}' === json( need( { received: '6', doa: '1', tank: '', size: '' } ) ) );
check( 'filled: nothing needed', '{"tank":false,"size":false}' === json( need( { received: '6', doa: '1', tank: '12', size: 'm' } ) ) );
check( 'a split line counts as having a tank', '{"tank":false,"size":true}' === json( need( { received: '6', doa: '0', tank: '', split: true, size: '' } ) ) );
check( 'nothing received, nothing typed, every fish dead, or checked in: nothing needed',
	[ { received: '0', doa: '0' }, { received: '', doa: '' }, { received: '4', doa: '4' }, { received: '4', doa: '0', linked: true } ].every( function ( r ) { return '{"tank":false,"size":false}' === json( need( r ) ); } ) );
var nt = fn( entry, 'neededText' );
check( 'neededText(): "3 lines still need a tank or a size", "1 line …", nothing for 0',
	'3 lines still need a tank or a size' === nt( 3, {} ) && '1 line still needs a tank or a size' === nt( 1, {} ) && '' === nt( 0, {} ) );
var auto = fn( admin, 'autoTankText' );
check( 'autoTankText(): the check-in question names the lines left on "auto"',
	'Lines 4, 9: no tank chosen — the site picks one.' === auto( [ 4, 9 ], {} ) && 'Line 4: no tank chosen — the site picks one.' === auto( [ 4 ], {} ) && '' === auto( [], {} ) );
var q = typeof admin.checkinConfirm === 'function' ? admin.checkinConfirm( '2026-12-16', '2026-12-16', { confirmCheckinOn: 'Check in on %s?' }, null, null, 'Lines 4, 9: no tank chosen — the site picks one.' ) : '';
check( 'the question ends with that sentence (and is unchanged without one)', /\n\nLines 4, 9: no tank chosen — the site picks one\.$/.test( q ) && 'Check in on 2026-12-16?' === admin.checkinConfirm( '2026-12-16', '2026-12-16', { confirmCheckinOn: 'Check in on %s?' }, null, null, '' ), json( q ) );
var neededCss = /\.fh-cr-order \.fh-cr-grid select\.is-needed\s*\{([^}]*)\}/.exec( cssSrc );
check( 'the faint red tone is laid over the box\'s own colour (dark and light) and is not colour alone: a title and screen-reader words "needed before check-in"',
	!! neededCss && /box-shadow:\s*inset 0 0 0 999px rgba\(220, 50, 50, 0\.1\d\)/.test( neededCss[1] ) && /title: t\.needed/.test( entrySrc ) && /aria-describedby/.test( entrySrc ) && /screen-reader-text/.test( entrySrc ) );
check( 'it follows every keystroke and pick (input / change on the line and its split rows)', /\$order\.on\('input change', 'tr\.fh-cr-line input, tr\.fh-cr-line select, tr\.fh-cr-split-row input, tr\.fh-cr-split-row select', function \(\) \{\s*refreshNeeded\(\);/.test( entrySrc ) );

console.log( 'P6. The lines that did not come, at the bottom' );
var shown = fn( entry, 'shownOrder' );
var rowsIn = [
	{ key: '0', at: 0, received: '3' }, { key: '1', at: 1, received: '0' }, { key: '2', at: 2, received: '5' },
	{ key: '3', at: 3, received: ' 0 ' }, { key: '4', at: 4, received: '' }, { key: '5', at: 5, received: '2' }
];
check( 'once any line has fish, the lines with Received 0 go to the bottom in their own order; an empty Received stays',
	'{"came":["0","2","4","5"],"gone":["1","3"]}' === json( shown( rowsIn ) ), json( shown( rowsIn ) ) );
check( 'nothing received yet: no divider, no reordering', '{"came":["0","1","2"],"gone":[]}' === json( shown( [ { key: '0', at: 0, received: '0' }, { key: '1', at: 1, received: '' }, { key: '2', at: 2, received: '0' } ] ) ) );
check( 'shown in line order whatever order the rows come in', '{"came":["0","2"],"gone":["1"]}' === json( shown( [ { key: '2', at: 2, received: '1' }, { key: '1', at: 1, received: '0' }, { key: '0', at: 0, received: '4' } ] ) ) );
var post = fn( admin, 'postOrder' );
check( 'postOrder(): the rows in LINE order (their numbers), a new line ("__i__") after them — never where a row is shown',
	'[2,0,3,1]' === json( post( [ { key: '3' }, { key: '__i__' }, { key: '0' }, { key: '10' } ] ) ), json( post( [ { key: '3' }, { key: '__i__' }, { key: '0' }, { key: '10' } ] ) ) );
var packed = typeof admin.packLines === 'function' ? admin.packLines( [ { name: 'lines[2][species]', value: 'C' }, { name: 'lines[0][species]', value: 'A' }, { name: 'x', value: '1' }, { name: 'lines[1][species]', value: 'B' } ] ) : [];
var linesJson = packed.filter( function ( f ) { return 'lines_json' === f.name; } )[0];
check( 'what a Save posts is in line order even when the rows are shown in another (the numbers never move)',
	!! linesJson && '["A","B","C"]' === json( JSON.parse( linesJson.value ).map( function ( r ) { return r.species; } ) ), linesJson ? linesJson.value : 'none' );
var reorderCalls = entrySrc.match( /\breorder\([a-z]*\);/g ) || [];
check( 'the rows move only when the page loads and after a successful Save — never while he types (reorder() is called twice: on load and in fhcr:saved)',
	2 === reorderCalls.length && /\$order\.on\('fhcr:saved'[\s\S]*?reorder\(planned\);/.test( entrySrc ) && /\n\t\treorder\(\);\n/.test( entrySrc ), 'calls: ' + json( reorderCalls ) );
check( 'the line numbers in the page are renumbered by line order, not by where a row is shown (renumberLines → lineRows → postOrder)',
	/function renumberLines\(\) \{\s*lineRows\(\)\.each/.test( adminSrc ) && /function fillFigures\([^)]*\) \{[\s\S]{0,80}lineRows\(\)\.each/.test( adminSrc ) );
check( 'Add line puts the new line above "Did not come"', /\$row\.insertBefore\(\$gone\)/.test( adminSrc ) );
check( 'the divider and its dimmed lines: an ordinary row (it scrolls under the frozen headings), dimmed, still focusable at full strength',
	/tr\.fh-cr-gone-head > td\s*\{/.test( cssSrc ) && ! /tr\.fh-cr-gone-head[^{]*\{[^}]*position:\s*sticky/.test( cssSrc ) && /tr\.fh-cr-line\.is-gone \.fh-cr-input:focus\s*\{\s*opacity: 1;/.test( cssSrc ) );
// A Save that moves a row to or from "Did not come" leaves nothing unsaved: "Leave site?" never asks after it (review M3).
var shownBefore = [ { name: 'supplier', value: 'Test Supplier One' }, { name: 'lines[0][species]', value: 'A' }, { name: 'lines[0][qty_received]', value: '2' }, { name: 'lines[1][species]', value: 'B' }, { name: 'lines[1][qty_received]', value: '0' }, { name: 'lines[2][species]', value: 'C' }, { name: 'lines[2][qty_received]', value: '3' }, { name: 'tags[]', value: 'x' }, { name: 'tags[]', value: 'y' } ];
var shownAfter  = [ shownBefore[0], shownBefore[1], shownBefore[2], shownBefore[5], shownBefore[6], shownBefore[3], shownBefore[4], shownBefore[7], shownBefore[8] ];
check( 'formSnapshot(): the same fields shown in another row order are the same snapshot (a moved row is no typing)',
	admin.formSnapshot( shownBefore ) === admin.formSnapshot( shownAfter ) && admin.unsaved( { saved: admin.formSnapshot( shownBefore ), now: admin.formSnapshot( shownAfter ) } ) === false );
check( 'formSnapshot(): a value typed still differs, and fields of one name keep their own order',
	admin.formSnapshot( shownBefore ) !== admin.formSnapshot( shownAfter.map( function ( f ) { return 'lines[1][qty_received]' === f.name ? { name: f.name, value: '1' } : f; } ) )
	&& admin.formSnapshot( shownBefore ) !== admin.formSnapshot( shownBefore.slice( 0, 7 ).concat( [ shownBefore[8], shownBefore[7] ] ) ) );
var tidyAt  = saveSrc.indexOf( "$order.trigger('fhcr:saved'" );
var markAt  = saveSrc.indexOf( 'watch.saved = savedAfterReply(posted, atReply, snapNow());', tidyAt );
check( 'the Save marks the page saved again AFTER the tidy (fhcr:saved), before done(), with the same "typed while waiting" rule',
	tidyAt > 0 && markAt > tidyAt && markAt < saveSrc.indexOf( 'if (done)', tidyAt ) );

var panelSrc = fs.readFileSync( path.join( __dirname, '..', 'views', 'identify-panel.php' ), 'utf8' );
check( 'B2. the panel hides the box and shows its short note while hidden, and a hidden box posts no Sci name',
	/st\.hidden = sciBoxHidden\(/.test( adminSrc ) && /\.fh-cr-identify__sci-box'\)\.prop\('hidden', st\.hidden\)/.test( adminSrc ) && /\.fh-cr-identify__sci-none'\)\.prop\('hidden', !st\.hidden\)/.test( adminSrc )
	&& /if \(sci && !sci\.hidden\) \{[^\n]*\n\s*\/\/ What the Sci name box holds is what is stored[^\n]*\n\s*fields\.sci_name =/.test( adminSrc )
	&& /class="fh-cr-identify__sci-box"/.test( panelSrc ) && /class="fh-cr-sub fh-cr-identify__sci-none" hidden/.test( panelSrc ) && /others: sciOthers\(\$btn\.attr\('data-sci-others'\)\)/.test( adminSrc ) );

console.log( 'B1. A Save that did not go through stays said (0.46.38.1 leftover)' );
var failedText = fn( admin, 'saveFailedText' );
check( 'saveFailedText(): "Not saved." and what the server said, beside the Save button',
	'Not saved. That tank is not in the layout.' === failedText( 'That tank is not in the layout.', { notSaved: 'Not saved.' } ), json( failedText( 'That tank is not in the layout.', { notSaved: 'Not saved.' } ) ) );
check( 'saveFailedText(): no message → "Not saved."; a message that already says nothing was saved is kept as it is',
	'Not saved.' === failedText( '', {} ) && 'Nothing was saved: you are logged out.' === failedText( 'Nothing was saved: you are logged out.', { notSaved: 'Not saved.' } ) );
var saveFn = slice( adminSrc, 'function saveOrder(', '$order.on(\'submit\'' );
check( 'a failed Save no longer empties the status beside the Save button (it used to say nothing there)',
	'' !== saveFn && ! /\$orderStatus\.addClass\('is-error'\)\.text\(''\)/.test( saveFn ) && 2 === ( saveFn.match( /saveFailed\(res, \$near\);/g ) || [] ).length, saveFn.slice( 0, 80 ) );
var failedFn = slice( adminSrc, 'function saveFailed(', 'function clearSaveFailed(' );
check( 'saveFailed(): the status says it in red and stays (no delay, no fade), the line\'s cell where he was says it too, the top notice still comes',
	/\$orderStatus\.removeClass\('is-ok'\)\.addClass\('is-error'\)\.text\(text\)/.test( failedFn ) && ! /delay\(|fadeOut|setTimeout/.test( failedFn ) && /fh-cr-save-failed-near/.test( failedFn ) && /fail\(res\);/.test( failedFn ) );
check( 'it goes at the next Save or the next thing typed — never by a timer',
	/clearSaveFailed\(\);\s*\$orderStatus\.removeClass\('is-error is-ok'\)\.text\('…'\);/.test( saveFn ) && /\$order\.on\('input', function \(\) \{\s*if \(\$orderStatus\.hasClass\('is-error'\)[\s\S]{0,80}clearSaveFailed\(\);/.test( adminSrc ) );
check( 'a successful Save is as before: green "Fish order saved." text',
	/\$orderStatus\.addClass\('is-ok'\)\.text\(said\.status\);/.test( saveFn ) );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
