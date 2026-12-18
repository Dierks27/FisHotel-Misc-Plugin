/**
 * Unpack on the phone (0.46.36) — js/front-desk-unpack.js, the pure
 * helpers and the wiring: a size from inches is the server's answer
 * (fixtures/unpack-sizes.json); a draft from what the server read (one
 * fish when nothing is said, "both dead", a tank without its count takes
 * the rest, no tank said → the line's, marked "chosen by itself"); the
 * read-back's words (the size on the line between two, decision 6, all
 * dead, the numbers that do not add up with the one-tap "the bag held",
 * a tank not in the layout, a Clean Room tank, more than the order said,
 * a line checked in at the desk, a fish not on the order); the list's
 * three folds; what Yes posts (its key, the once-per-order day); the
 * speech errors in plain words; and the wiring — no countdown, three
 * alternatives, "Type a bag" without speech recognition, a spoken "yes"
 * never taken, the key kept across a retry.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/front-desk-unpack.test.js
 */
'use strict';

var path = require( 'path' );
var fs   = require( 'fs' );
var u    = require( path.join( __dirname, '..', 'js', 'front-desk-unpack.js' ) );
var src  = fs.readFileSync( path.join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' );
var desk = fs.readFileSync( path.join( __dirname, '..', 'js', 'front-desk.js' ), 'utf8' );

var checks   = 0;
var failures = 0;
function check( label, ok, detail ) {
	checks++;
	if ( ok ) {
		console.log( '  ok   ' + label );
	} else {
		failures++;
		console.log( '  FAIL ' + label + ( undefined !== detail ? '\n       ' + JSON.stringify( detail ) : '' ) );
	}
}

var lists = {
	shop: [ { slug: 'small', label: 'Small' }, { slug: 'medium', label: 'Medium' }, { slug: 'large', label: 'Large' }, { slug: '1-2', label: '1-2"' }, { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' }, { slug: '4-5', label: '4-5"' }, { slug: '5-6', label: '5-6"' }, { slug: '6-7', label: '6-7"' } ],
	'default': [ { slug: '1-2', label: '1-2"' }, { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' }, { slug: '4-5', label: '4-5"' }, { slug: '5', label: '5"+' } ],
	written: [ { slug: 'a', label: 'under 1"' }, { slug: 'b', label: '1"-2"' }, { slug: 'c', label: '2 - 3 in' }, { slug: 'd', label: '3 to 4 inch' }, { slug: 'e', label: '4-6″' }, { slug: 'f', label: 'over 6"' } ],
	words: [ { slug: 'small', label: 'Small' }, { slug: 'medium', label: 'Medium' }, { slug: 'large', label: 'Large' } ],
	overlap: [ { slug: '2-4', label: '2-4"' }, { slug: '3-5', label: '3-5"' } ]
};

console.log( '1. A size from inches: the server\'s answer' );
var fixture = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'unpack-sizes.json' ), 'utf8' ) );
var differ  = fixture.filter( function ( row ) {
	var mine = u.sizeFor( row.inches, lists[ row.list ] );
	return JSON.stringify( { inches: Number( mine.inches ), slug: mine.slug, label: mine.label, options: mine.options, ask: mine.ask } ) !== JSON.stringify( { inches: Number( row.size.inches ), slug: row.size.slug, label: row.size.label, options: row.size.options, ask: row.size.ask } );
} );
check( 'sizeFor() = Parser::size_for_inches() for ' + fixture.length + ' measures over five lists', 0 === differ.length && fixture.length > 50, differ.slice( 0, 3 ) );

console.log( '2. A draft from what the server read' );
var line7 = { id: 7, no: 7, name: 'Blonde Naso Tang', size: '5-6"', sizeSlug: '5-6', ordered: 3, expected: 3, in: 0, state: 'waiting', tank: 0, suggest: 513, groupId: 0, seen: '0-n-0' };
var d = u.bagDraft( { heard: 'Check in a 6" Blonde naso into Tank 511', qty: 1, inches: 6, size: { slug: '5-6', label: '5-6"', options: [ { slug: '5-6', label: '5-6"' }, { slug: '6-7', label: '6-7"' } ], ask: false }, parts: [ { tank: 511, qty: null } ] }, line7 );
check( 'the owner\'s sentence: 1 fish, 6 in, 5-6", all of it into 511 (not "chosen by itself")', 1 === d.qty && 0 === d.dead && 6 === d.inches && '5-6' === d.size.slug && 511 === d.parts[ 0 ].tank && 1 === d.parts[ 0 ].qty && false === d.tankAuto );
d = u.bagDraft( { qty: null, dead: null, parts: [] }, line7 );
check( 'nothing said: one fish into the tank offered for the line — chosen by itself', 1 === d.qty && 513 === d.parts[ 0 ].tank && true === d.tankAuto );
d = u.bagDraft( { qty: 2, dead_all: true, parts: [] }, line7 );
check( '"both dead": every fish dead, no tank', 2 === d.dead && 0 === d.parts.length );
d = u.bagDraft( { qty: 4, dead: 1, parts: [ { tank: 511, qty: null } ] }, line7 );
check( '"four … one dead 511": 3 into 511', 3 === d.parts[ 0 ].qty );
d = u.bagDraft( { qty: null, dead: null, parts: [ { tank: 511, qty: 2 }, { tank: 521, qty: 2 } ] }, line7 );
check( '"two in 511 and two in 521": no total said → 4', 4 === d.qty );
d = u.bagDraft( { qty: 4, dead: 1, parts: [ { tank: 512, qty: 2 }, { tank: 513, qty: 2 } ] }, line7 );
check( '"four … one dead, two in 512 and two in 513": kept as said (the read-back asks)', 4 === d.qty && 1 === d.dead && 2 === d.parts[ 1 ].qty );

console.log( '3. The read-back' );
var ctx = { order: { ref: '2026-14', nothingIn: false, received: '2026-12-15', maxTanks: 6 }, today: '2026-12-15', tanks: [ { number: 511, empty: true, count: 0 }, { number: 512, empty: false, count: 2 }, { number: 513, empty: true, count: 0 } ], usDate: function ( v ) { return v.slice( 5, 7 ) + '-' + v.slice( 8 ) + '-' + v.slice( 2, 4 ); } };
var rb = u.bagReadback( u.bagDraft( { heard: 'Check in a 6" Blonde naso into Tank 511', qty: 1, inches: 6, size: { slug: '5-6', label: '5-6"', options: [ { slug: '5-6', label: '5-6"' }, { slug: '6-7', label: '6-7"' } ], ask: false }, parts: [ { tank: 511, qty: null } ] }, line7 ), line7, ctx );
var words = rb.lines.map( function ( l ) { return l.text; } );
check( 'the head and the main line: "Line 7 · Blonde Naso Tang (5-6")", "1 fish · 6 in → size 5-6""', 'Line 7 · Blonde Naso Tang (5-6")' === rb.head && '1 fish · 6 in → size 5-6"' === words[ 0 ], words );
check( 'on the line between two sizes: the smaller, said in amber', rb.lines.some( function ( l ) { return l.warn && /on the line between 5-6" and 6-7": the smaller/.test( l.text ); } ) );
check( '"1 into Tank 511", "First bag of this line · 1 of 3 in after this", what was said — and nothing stops Yes', -1 !== words.indexOf( '1 into Tank 511' ) && -1 !== words.indexOf( 'First bag of this line · 1 of 3 in after this' ) && -1 !== words.indexOf( 'You said: "Check in a 6" Blonde naso into Tank 511"' ) && '' === rb.error );
rb = u.bagReadback( { qty: 1, dead: 0, inches: 3, size: { slug: '3-4', label: '3-4"', options: [ { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' } ], ask: false }, parts: [ { tank: 511, qty: 1 } ] }, line7, ctx );
check( 'the bigger size picked by a tap: said so (never "the smaller")', rb.lines.some( function ( l ) { return '3 inches is on the line between 2-3" and 3-4": you picked 3-4".' === l.text; } ), rb.lines );
rb = u.bagReadback( u.bagDraft( { qty: 4, dead: 1, parts: [ { tank: 512, qty: 2 }, { tank: 513, qty: 2 } ] }, line7 ), line7, ctx );
check( 'dead + placed ≠ the bag: Yes stops, the one-tap "the bag held 5"', '1 dead and 4 in tanks makes 5 — the bag held 4. Fix the numbers.' === rb.error && 5 === rb.fix.qty, rb );
rb = u.bagReadback( { qty: 5, dead: 1, parts: [ { tank: 512, qty: 2 }, { tank: 513, qty: 2 } ], size: null, inches: null, heard: '' }, line7, ctx );
check( 'then: "Then 2 into Tank 513", "Tank 512 already holds 2 groups", "That makes 5 — the order said 3"', rb.lines.some( function ( l ) { return 'Then 2 into Tank 513.' === l.text; } ) && rb.lines.some( function ( l ) { return 'Tank 512 already holds 2 groups.' === l.text; } ) && rb.lines.some( function ( l ) { return l.warn && 'That makes 5 — the order said 3.' === l.text; } ) && '' === rb.error, rb );
rb = u.bagReadback( { qty: 2, dead: 2, parts: [], size: null, inches: null }, line7, ctx );
check( 'all dead: "All dead — nothing goes in a tank.", Yes allowed', rb.lines.some( function ( l ) { return /All dead — nothing goes in a tank/.test( l.text ); } ) && '' === rb.error );
rb = u.bagReadback( u.bagDraft( { qty: 1, parts: [], unknown_tanks: [ 999 ] }, line7 ), line7, ctx );
check( 'a tank not in the layout: said, Yes stops', 'Tank 999 is not in the layout. Pick a tank.' === rb.error );
rb = u.bagReadback( u.bagDraft( { qty: 1, parts: [], not_spa: [ 121 ] }, line7 ), line7, ctx );
check( 'a Clean Room tank: said, Yes stops', 'Tank 121 is a Clean Room tank. Bags go into a Spa tank.' === rb.error );
rb = u.bagReadback( { qty: 1, dead: 0, inches: 9, size: { slug: '', label: '', options: [], ask: true }, parts: [ { tank: 511, qty: 1 } ] }, line7, ctx );
check( 'a size no list size holds: asked, Yes stops until one is picked', rb.lines.some( function ( l ) { return l.warn && /no single size on the list holds it/.test( l.text ); } ) && 'Pick a size, or Not measured.' === rb.error );
var inLine = Object.assign( {}, line7, { state: 'in', in: 2, groupId: 40, tank: 513, size: '4-5"', sizeSlug: '4-5' } );
rb = u.bagReadback( { qty: 1, dead: 0, inches: 6, size: { slug: '5-6', label: '5-6"', options: [], ask: false }, parts: [ { tank: 513, qty: 1 } ] }, inLine, ctx );
check( 'decision 6 read back: "Line 7 went in as 4-5" (its first bag). This bag measured 6 in (5-6"). It goes in as 4-5"."', rb.lines.some( function ( l ) { return l.warn && 'Line 7 went in as 4-5" (its first bag). This bag measured 6 in (5-6"). It goes in as 4-5".' === l.text; } ) && rb.lines.some( function ( l ) { return 'Another bag of this line: 3 of 3 in after this.' === l.text; } ), rb );
check( '…its first line says the measurement, never "→ size 5-6"" (0.46.37): "1 fish · 6 in"', '1 fish · 6 in' === rb.lines[ 0 ].text, rb.lines[ 0 ] );
rb = u.bagReadback( { qty: 1, dead: 0, inches: 4.5, size: { slug: '4-5', label: '4-5"', options: [], ask: false }, parts: [ { tank: 513, qty: 1 } ] }, inLine, ctx );
check( 'a later bag measured at its group\'s size: "1 fish · 4.5 in · size 4-5"", nothing more to say', '1 fish · 4.5 in · size 4-5"' === rb.lines[ 0 ].text && ! rb.lines.some( function ( l ) { return /goes in as/.test( l.text ); } ), rb.lines );
rb = u.bagReadback( { qty: 1, dead: 0, inches: null, size: { slug: '5-6', label: '5-6"', options: [], ask: false }, parts: [ { tank: 513, qty: 1 } ] }, inLine, ctx );
check( 'a later bag with another size picked, not measured: "1 fish", then "It goes in as 4-5""', '1 fish' === rb.lines[ 0 ].text && rb.lines.some( function ( l ) { return /It goes in as 4-5"\./.test( l.text ); } ), rb.lines );
rb = u.bagReadback( { qty: 1, dead: 0, parts: [ { tank: 513, qty: 1 } ] }, Object.assign( {}, inLine, { desk: true } ), ctx );
check( 'a line checked in at the desk: "This bag adds to it."', rb.lines.some( function ( l ) { return /checked in at the desk already \(2 in Tank 513\)\. This bag adds to it\./.test( l.text ); } ) );
rb = u.bagReadback( { species: 'Flame Angel', qty: 1, dead: 0, parts: [ { tank: 511, qty: 1 } ] }, null, ctx );
check( 'a fish not on the order: "Flame Angel (not on the order)", "Added as a fish that was not ordered …"', 'Flame Angel (not on the order)' === rb.head && rb.lines.some( function ( l ) { return /Added as a fish that was not ordered/.test( l.text ); } ) );
rb = u.bagReadback( { qty: 1, dead: 0, parts: [ { tank: 511, qty: 1 } ] }, line7, Object.assign( {}, ctx, { order: { ref: '2026-14', nothingIn: true, received: '', maxTanks: 6 } } ) );
check( 'no Received date yet: "it becomes today, 12-15-26"', rb.lines.some( function ( l ) { return 'This order has no Received date yet — it becomes today, 12-15-26.' === l.text; } ) );
var edge = { slug: '2-3', label: '2-3"', options: [ { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' } ], ask: false };
var sized = Object.assign( {}, line7, { size: '3-4"', sizeSlug: '3-4', groupId: 0, state: 'waiting' } );
check( 'decision 4 beside the order: 3 in on a line the desk sized 3-4" keeps 3-4"', '3-4' === u.keepLineSize( edge, sized ).slug && true === u.keepLineSize( edge, sized ).byLine );
check( '…a line sized otherwise, or not sized: the smaller, as before', '2-3' === u.keepLineSize( edge, Object.assign( {}, sized, { sizeSlug: '5-6' } ) ).slug && '2-3' === u.keepLineSize( edge, Object.assign( {}, sized, { sizeSlug: '' } ) ).slug && '2-3' === u.keepLineSize( edge, null ).slug );
rb = u.bagReadback( u.bagDraft( { qty: 1, inches: 3, size: edge, parts: [ { tank: 511, qty: 1 } ] }, sized ), sized, ctx );
check( '…read back: "the size the order says", and no "the order said" note', rb.lines.some( function ( l ) { return '3 inches is on the line between 2-3" and 3-4": the size the order says. The other is a tap away.' === l.text; } ) && ! rb.lines.some( function ( l ) { return /the order said/.test( l.text ); } ) && '1 fish · 3 in → size 3-4"' === rb.lines[ 0 ].text, rb.lines );
rb = u.bagReadback( { qty: 4, dead: 0, parts: [ { tank: 511, qty: 3 }, { tank: 0, qty: 1 } ] }, line7, ctx );
check( '"+ Another tank" just pressed: "Pick the tank for the other fish." — no "the bag held 3" to tap', 'Pick the tank for the other fish.' === rb.error && null === rb.fix, rb );
rb = u.bagReadback( { qty: 4, dead: 0, parts: [ { tank: 511, qty: 0 }, { tank: 512, qty: 4 } ] }, line7, ctx );
check( 'the second tank takes every fish: "Tank 511 gets no fish …" and no Yes (the server refuses a tank with 0)', 'Tank 511 gets no fish. Each tank needs at least 1 — use − on another tank.' === rb.error, rb );
var DOSED = 'Spa 600 is on day 9 of 14 Day CM for 1 other group. These fish are in that water from today; a later QT start only moves their own schedule.';
var dctx = Object.assign( {}, ctx, { order: Object.assign( {}, ctx.order, { dosing: { 611: DOSED, 621: DOSED } } ), tanks: ctx.tanks.concat( [ { number: 611, empty: true, count: 0 }, { number: 621, empty: true, count: 0 } ] ) } );
rb = u.bagReadback( { qty: 2, dead: 0, parts: [ { tank: 611, qty: 1 }, { tank: 621, qty: 1 } ] }, line7, Object.assign( {}, dctx, { qtLate: true } ) );
check( 'decision 3 on the phone: QT starts late into water already dosed — said once, in amber, Yes still allowed', 1 === rb.lines.filter( function ( l ) { return l.warn && DOSED === l.text; } ).length && '' === rb.error, rb.lines );
rb = u.bagReadback( { qty: 2, dead: 0, parts: [ { tank: 611, qty: 2 } ] }, line7, dctx );
check( '…without a late QT start: not said (nothing new for a plain bag)', ! rb.lines.some( function ( l ) { return DOSED === l.text; } ) );
rb = u.bagReadback( { qty: 2, dead: 0, parts: [ { tank: 511, qty: 2 } ] }, line7, Object.assign( {}, dctx, { qtLate: true } ) );
check( '…nor for a tank whose water is not dosed', ! rb.lines.some( function ( l ) { return DOSED === l.text; } ) );
rb = u.bagReadback( { qty: 7, dead: 0, parts: [ 511, 512, 513, 521, 522, 523, 524 ].map( function ( n ) { return { tank: n, qty: 1 }; } ) }, line7, ctx );
check( 'seven tanks: refused', /at most 6 tanks/.test( rb.error ) );

console.log( '4. The list' );
var lines = [ line7, Object.assign( {}, line7, { id: 8, no: 8, name: 'Yellow Test Tang', state: 'in', in: 2, expected: 6, tank: 512 } ), Object.assign( {}, line7, { id: 9, no: 9, name: 'Test Goby', state: 'none', ordered: 4 } ), Object.assign( {}, line7, { id: 10, no: 10, name: 'Test Anthias', state: 'in', in: 5, expected: 5, written: 'Pseudanthias sp.', code: 'AN-12' } ) ];
var g = u.listGroups( lines, '' );
check( 'still to unpack: the waiting line and the short one (grey); in: two; did not come: one', 2 === g.waiting.length && true === g.waiting[ 1 ].short && 2 === g.in.length && 1 === g.none.length );
check( 'the filter finds the supplier\'s wording and the code', 10 === u.listGroups( lines, 'pseudanthias' ).in[ 0 ].id && 10 === u.listGroups( lines, 'an-12' ).in[ 0 ].id && 0 === u.listGroups( lines, 'zzz' ).in.length );
check( 'the rows: "3 ordered", "2 of 6 in (Tank 512)", "6 expected" for a typed count', 'Blonde Naso Tang · 5-6" · 3 ordered' === u.lineText( line7 ) && 'Yellow Test Tang · 5-6" · 2 of 6 in (Tank 512)' === u.lineText( lines[ 1 ] ) && /6 expected$/.test( u.lineText( Object.assign( {}, line7, { typed: true, expected: 6 } ) ) ) );

console.log( '5. What Yes posts' );
var draft = u.bagDraft( { heard: 'a blonde naso into 511', qty: 1, parts: [ { tank: 511, qty: null } ] }, line7 );
draft.key = u.bagKey( function () { return 0.5; } );
var f = u.bagFields( draft, line7, { orderId: 14, when: { received: '2026-12-14', qtLate: true, qtStart: '2026-12-17' } } );
check( 'the act, its key (12 letters and digits), the line, the counts, the tanks as JSON, the seen token, via voice', 'bag' === f.act && /^[A-Za-z0-9]{12}$/.test( f.key ) && 7 === f.line_id && 1 === f.qty && '[{"tank":511,"qty":1}]' === f.parts && '0-n-0' === f.seen && 'voice' === f.via && 14 === f.order_id );
check( 'the once-per-order day and the QT start go with it', '2026-12-14' === f.received && '2026-12-17' === f.qt_start );
check( 'the same draft posts the same key again (a retry is written once)', f.key === u.bagFields( draft, line7, { orderId: 14 } ).key );
check( 'two keys differ', u.bagKey() !== u.bagKey() );

console.log( '6. Speech in plain words, and the wiring' );
check( 'network / not-allowed / no-speech', /needs a connection/.test( u.speechText( 'network', {} ) ) && /did not allow the microphone/.test( u.speechText( 'not-allowed', {} ) ) && /Nothing heard/.test( u.speechText( 'no-speech', {} ) ) );
check( 'a line picked after a miss: the words are learned only on the tap "Remember …"', 'Remember "blond nose" for Blonde Naso Tang' === u.rememberText( 'blond nose', 'Blonde Naso Tang', {} ) );
(function () {
	var src = require( 'fs' ).readFileSync( require( 'path' ).join( __dirname, '../js/front-desk-unpack.js' ), 'utf8' );
	var pick = /function pick\(line\) \{[\s\S]*?\n\t\t\t\}/.exec( src );
	check( '…picking a line posts nothing by itself (no alias act inside pick())', !! pick && -1 === pick[0].indexOf( 'kit.post' ) );
	check( '…and hands the words to the bag sheet before it is drawn (openBag( line, draft, remember ))', !! pick && /openBag\(line, bagDraft\(r, line, pageTank\(\)\), spoken && line \?/.test( pick[0] ) && /function openBag\(line, draft, remember\) \{[\s\S]{0,120}u\.remember = remember \|\| null;/.test( src ) );
}());
check( 'three alternatives on the Unpack screen; the tank screen keeps one', /rec\.maxAlternatives = 3;/.test( src ) && /rec\.maxAlternatives = 1;/.test( desk ) );
check( 'no countdown on a bag (no timer in the Unpack screens)', -1 === src.indexOf( 'setInterval' ) && -1 === src.indexOf( 'confirmIn' ) );
check( 'no speech recognition → "Type a bag"', /voiceApi\(\) \? '🎤  ' \+ t\('sayBag', 'Say a bag'\) : '⌨  ' \+ t\('typeBag', 'Type a bag'\)/.test( src ) );
check( 'a spoken "yes" is never taken: what is heard only ever goes to read(), never to yes()', /u\.voice = \{ heard: texts\[0\] \|\| '' \};\s*read\(texts\);/.test( src ) && ! /onresult[\s\S]{0,400}yes\(/.test( src ) );
check( 'the key is made once per bag sheet, kept across a retry', /u\.draft\.key = u\.draft\.key \|\| bagKey\(\);/.test( src ) );
check( 'no connection: the bag stays on the screen (no view change on a failed write)', /catch\(function \(err\) \{[^}]*?state\.sending = false;\s*if \(onError && err && err\.data\) \{\s*onError\(err\);\s*\}\s*kit\.sayFailed\(err\);/.test( src ) );
check( 'the tank screen: a phrase with inches waits for a tap (no_auto); "Unpack order … instead" while an order waits', /if \(ready && seconds > 0 && !p\.no_auto\)/.test( desk ) && /unpackOrder/.test( desk ) );
check( 'the picker rows and the Arrival band', /function unpackRows\(tankNumber\)/.test( desk ) && /unpackBand/.test( desk ) );

console.log( 'Say a bag only while something is left to unpack' );
check( 'offerSayBag(): shown while a line waits, hidden when nothing is left or bags cannot go in', 'function' === typeof u.offerSayBag && true === u.offerSayBag( true, { waiting: 2 } ) && false === u.offerSayBag( true, { waiting: 0 } ) && false === u.offerSayBag( false, { waiting: 3 } ) && false === u.offerSayBag( true, null ) );
(function () {
	var shortOnly = [ { name: 'Yellow Tang', state: 'in', in: 2, expected: 4 }, { name: 'Test Goby', state: 'in', in: 2, expected: 2 } ];
	var allIn     = [ { name: 'Yellow Tang', state: 'in', in: 4, expected: 4 }, { name: 'Test Goby', state: 'in', in: 2, expected: 2 }, { name: 'Test Wrasse', state: 'none', in: 0, expected: 1 } ];
	check( 'a line in but short, nothing waiting: the list still has it under Still to unpack', 1 === u.listGroups( shortOnly, '' ).waiting.length );
	check( '…so Say a bag stays (offerSayBag( true, { waiting: 0 }, lines ))', true === u.offerSayBag( true, { waiting: 0 }, shortOnly ) );
	check( '…but not when bags cannot go in', false === u.offerSayBag( false, { waiting: 0 }, shortOnly ) );
	check( 'every line in in full (or did not come): Say a bag is gone', false === u.offerSayBag( true, { waiting: 0 }, allIn ) );
	check( 'the header: "1 short" while a short line is left, "nothing left to unpack" only when nothing is', 'function' === typeof u.leftText && '1 short' === u.leftText( { waiting: 0 }, shortOnly ) && 'nothing left to unpack' === u.leftText( { waiting: 0 }, allIn ) && '2 lines to go' === u.leftText( { waiting: 2 }, shortOnly ) && '1 line to go' === u.leftText( { waiting: 1 }, shortOnly ) );
	check( 'the list passes its lines to offerSayBag() and the header uses leftText()', /offerSayBag\(canBag, c, u\.screen\.lines\)/.test( src ) && /leftText\(c, u\.screen\.lines\)/.test( src ) );
}());
check( 'the list draws the Say a bag / Type a bag button and its hint through offerSayBag()', /if \(offerSayBag\(canBag, c, u\.screen\.lines\)\) \{\s*app\.appendChild\(el\('button', \{ type: 'button', class: 'fh-fd-say-bag'[^\n]*\n\s*app\.appendChild\(el\('p', \{ class: 'fh-fd-muted fh-fd-say-like'/.test( src ) );

console.log( '7. What the phone reads back is what is stored (0.46.37)' );
(function () {
	var base = '2026-12-16';
	function day( token ) {
		var m = /^\{D([+-])(\d+)\}$/.exec( token );
		if ( ! m ) {
			return token;
		}
		var t = new Date( base + 'T12:00:00Z' );
		t.setUTCDate( t.getUTCDate() + ( '-' === m[1] ? -1 : 1 ) * parseInt( m[2], 10 ) );
		return t.toISOString().slice( 0, 10 );
	}
	function days( v ) {
		if ( Array.isArray( v ) ) {
			return v.map( days );
		}
		if ( v && 'object' === typeof v ) {
			var o = {};
			Object.keys( v ).forEach( function ( k ) { o[ k ] = days( v[ k ] ); } );
			return o;
		}
		return 'string' === typeof v ? day( v ) : v;
	}
	var cases = days( JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'unpack-readback.json' ), 'utf8' ) ) );
	var us    = function ( v ) { return v.slice( 5, 7 ) + '-' + v.slice( 8 ) + '-' + v.slice( 2, 4 ); };
	check( 'the server\'s states (tests/unpack-readback-test.php): at least 13', cases.length >= 13 );
	cases.forEach( function ( c ) {
		var rb = u.bagReadback( c.draft, c.line, { order: c.order, today: base, tanks: [], when: c.when, usDate: us } );
		check( c.name + ': the read-back\'s stored = what the server stored', JSON.stringify( rb.stored ) === JSON.stringify( c.stored ), { phone: rb.stored, server: c.stored } );
	} );
	var fault = cases.filter( function ( c ) { return 'undone, then a bag at another size' === c.name; } )[ 0 ];
	var rb    = u.bagReadback( fault.draft, fault.line, { order: fault.order, today: base, tanks: [], usDate: us } );
	var words = rb.lines.map( function ( l ) { return l.text; } );
	check( 'the fault, read back: "2 fish · 2.5 in → size 2-3"  (the order said 1-2")", "First bag of this line"', '2 fish · 2.5 in → size 2-3"  (the order said 1-2")' === words[ 0 ] && words.some( function ( l ) { return /^First bag of this line/.test( l ); } ) && '2-3' === rb.stored.size, words );
	check( '…a line taken back is a first bag (isFirstBag), a line with fish in is not', true === u.isFirstBag( fault.line ) && false === u.isFirstBag( { state: 'in' } ) && true === u.isFirstBag( null ) );
	check( '…decision 4 beside the order applies to it again (keepLineSize)', '3-4' === u.keepLineSize( { slug: '2-3', label: '2-3"', options: [ { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' } ], ask: false }, Object.assign( {}, fault.line, { sizeSlug: '3-4' } ) ).slug );
	var later = cases.filter( function ( c ) { return 'short (a later bag)' === c.name; } )[ 0 ];
	words = u.bagReadback( later.draft, later.line, { order: later.order, today: base, tanks: [], usDate: us } ).lines.map( function ( l ) { return l.text; } );
	check( 'a later bag measured otherwise: "It goes in as 2-3"" (its group\'s size)', words.some( function ( l ) { return /went in as 2-3" \(its first bag\)\. This bag measured 3\.5 in \(3-4"\)\. It goes in as 2-3"\./.test( l ); } ), words );
	var edited = Object.assign( {}, later.line, { groupSize: '4-5', groupSizeLabel: '4-5"' } );
	var plain  = u.bagReadback( { qty: 1, dead: 0, parts: [ { tank: 512, qty: 1 } ] }, edited, { order: later.order, today: base, tanks: [], usDate: us } );
	check( 'a group whose size was changed since: a bag with no size says "It goes in as 4-5"" and stores 4-5', plain.lines.some( function ( l ) { return 'It goes in as 4-5" (the size of its group).' === l.text; } ) && '4-5' === plain.stored.size, plain );
	var late = cases.filter( function ( c ) { return 'Start QT late: the first bag' === c.name; } )[ 0 ];
	words = u.bagReadback( late.draft, late.line, { order: late.order, today: base, tanks: [], when: late.when, usDate: us } ).lines.map( function ( l ) { return l.text; } );
	check( 'QT not on the Received day: the read-back names the day ("QT starts 12-17-26 (Received 12-16-26).")', -1 !== words.indexOf( 'QT starts 12-17-26 (Received 12-16-26).' ), words );
	var f = u.bagFields( Object.assign( { key: 'abcdefgh1234' }, fault.draft ), fault.line, { orderId: 1, readback: rb.stored } );
	check( 'Yes posts the read-back with the bag (JSON)', JSON.stringify( rb.stored ) === f.readback );
	check( '…and yes() hands it over; a question takes the order as it is now and draws the read-back again', /readback: rb\.stored/.test( src ) && /if \(err\.data\.unpack\) \{[\s\S]{0,200}take\(err\.data\.unpack\);[\s\S]{0,80}u\.line = line \? \(lineById\(line\.id\) \|\| line\) : null;/.test( src ) );
	check( 'the server hands the order back with every Unpack question (ask)', /\$error\['unpack'\] = Unpack_Bag::screen\(/.test( fs.readFileSync( path.join( __dirname, '..', 'class-front-desk.php' ), 'utf8' ) ) );
	check( '"Did not come" offered on a line taken back too (never on a line checked in at the desk)', /line\.state === 'waiting' && !line\.desk/.test( src ) );
	var counted = cases.filter( function ( c ) { return 'a bag taken back while a count stood, then a measured bag' === c.name; } )[ 0 ];
	check( 'the server says which bag is a first bag (firstBag) and the phone follows it: a waiting line whose group still holds counted fish takes a later bag', counted && false === counted.line.firstBag && 'waiting' === counted.line.state && false === u.isFirstBag( counted.line ) && true === u.isFirstBag( { state: 'in', firstBag: true } ) && false === u.isFirstBag( { state: 'waiting', firstBag: false } ) );
	words = u.bagReadback( counted.draft, counted.line, { order: counted.order, today: base, tanks: [], usDate: us } ).lines.map( function ( l ) { return l.text; } );
	check( '…its read-back says so: "Another bag of this line", the group\'s size, and the fish the count left in it', words.some( function ( l ) { return /^Another bag of this line: 2 of 2 in after this\./.test( l ); } ) && words.some( function ( l ) { return /It goes in as 1-2"\./.test( l ); } ) && -1 !== words.indexOf( 'Its group already holds 1 fish that no bag brought (a count). This bag adds to it.' ), words );
}());

console.log( '8. The words (0.46.37)' );
check( 'the list heading counts a short line as still to unpack (the header says "1 short", the heading "· 1")', /t\('stillToUnpack', 'Still to unpack'\) \+ ' · ' \+ g\.waiting\.length/.test( src ) && 1 === u.listGroups( [ { name: 'Test Goby', state: 'in', in: 2, expected: 4 } ], '' ).waiting.length );

console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
process.exit( failures ? 1 : 0 );
