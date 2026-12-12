/**
 * kinds/drawing/js/public.js — every visitor's own check of a drawing,
 * with the REAL lottery-draw/js/draw.js + draw-check.js: green for a true
 * record (also after Pick another), red naming the difference when one
 * name of the order or of a line is swapped, "Check this draw yourself"
 * as a link that round-trips through Draw Check's readLink() (with the
 * long-link note at 3,000 entrants) or, without the Draw Check page
 * address, Copy buttons; names only as text; nothing for other kinds;
 * a plain sentence when the draw script is missing.
 *
 * Run from the plugin root:  node includes/sections/events/kinds/drawing/tests/public.test.js
 */
'use strict';

var path    = require( 'path' );
var DIR     = path.join( __dirname, '..' );
var EVENTS  = path.join( DIR, '..', '..' );
var LD      = path.join( EVENTS, '..', 'lottery-draw' );
var check   = require( path.join( LD, 'js', 'draw-check.js' ) );
var admin   = require( path.join( DIR, 'js', 'admin.js' ) );
var pub     = require( path.join( DIR, 'js', 'public.js' ) );
var makeDom = require( path.join( EVENTS, 'tests', 'dom-stub.js' ) ).makeDom;

var fails = 0;
var runs  = 0;
function ok( label, cond, detail ) {
	runs++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	fails++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

/* A public view as View::build() gives it, from a real payload. */
function viewFor( text, base ) {
	var commit = {
		seed: 'FH-2031-01-08-K7Q2M',
		draw_name: 'Thank-you draw',
		entries_text: text,
		tickets: admin.ticketsOf( check, text ),
		n: 1
	};
	var p = admin.buildPayload( check, commit ).payload;
	return {
		v: 1,
		phase: 'decided',
		result: {
			decided: '01-08-31 9:03 AM CST',
			winners: [ p.ranked[ 0 ] ],
			lines: [ { n: 1, name: p.ranked[ 0 ], at: '01-08-31 9:03 AM CST', reason: '' } ],
			ranked: p.ranked.map( function ( n ) { return { name: n, note: '' }; } ),
			counts: { people: p.ranked.length, entries: p.order.length },
			label: 'Seeded draw.',
			proof: {
				method: 'seeded',
				seed: commit.seed,
				seed_from: 'site',
				pieces: [],
				seed_how: '',
				seed_link: '',
				seed_set_at: '2031-01-08T15:02:00Z',
				entries_saved_at: '2031-01-08T14:00:00Z',
				started_at: '2031-01-08T15:02:00Z',
				draw_name: commit.draw_name,
				entries_text: text,
				people: p.ranked.length,
				tickets: p.order.length,
				check_base: base === undefined ? 'https://shop.test/draw-check/' : base
			}
		}
	};
}
var list = [ 'GobyGal', 'SumpThing x2', 'TangTamer', '<b>BoldBo</b>', 'ReefRat', 'Coral Kid x3' ].join( '\n' );
function clone( v ) { return JSON.parse( JSON.stringify( v ) ); }

console.log( '1. compare()' );
var view = viewFor( list );
var c    = pub.compare( check, view );
ok( 'a true record: matches', true === c.ok && 0 === c.problems.length, JSON.stringify( c.problems ) );
var bad = clone( view );
var t   = bad.result.ranked[ 2 ].name;
bad.result.ranked[ 2 ].name = bad.result.ranked[ 3 ].name;
bad.result.ranked[ 3 ].name = t;
c = pub.compare( check, bad );
ok( 'one ranked name swapped: does not match, naming the place and both names', false === c.ok && /3/.test( c.problems[ 0 ] ) && c.problems[ 0 ].indexOf( t ) >= 0 && c.problems[ 0 ].indexOf( bad.result.ranked[ 2 ].name ) >= 0, JSON.stringify( c.problems ) );
var bad2 = clone( view );
bad2.result.lines[ 0 ].name = bad2.result.ranked[ 1 ].name;
bad2.result.winners = [ bad2.result.ranked[ 1 ].name ];
c = pub.compare( check, bad2 );
ok( 'a winner line that is not first in the order: does not match', false === c.ok && /winner/i.test( c.problems.join( ' ' ) ), JSON.stringify( c.problems ) );
var bad3 = clone( view );
bad3.result.ranked.pop();
ok( 'one name missing from the order: does not match', false === pub.compare( check, bad3 ).ok );
var after = clone( view );
after.result.lines[ 0 ].reason = 'Did not answer';
after.result.lines.push( { n: 2, name: after.result.ranked[ 1 ].name, at: '01-09-31 10:00 AM CST', reason: '' } );
after.result.winners = [ after.result.ranked[ 1 ].name ];
ok( 'after Pick another (line 2 = the next in the order): matches', true === pub.compare( check, after ).ok );
var after2 = clone( after );
after2.result.lines[ 1 ].name = after2.result.ranked[ 3 ].name;
after2.result.winners = [ after2.result.ranked[ 3 ].name ];
ok( 'a picked-another line that skips someone: does not match', false === pub.compare( check, after2 ).ok );
var bad4 = clone( view );
bad4.result.proof.seed = 'FH-2031-01-08-ZZZZZ';
ok( 'another seed than the one the order came from: does not match', false === pub.compare( check, bad4 ).ok );

console.log( '2. Check this draw yourself' );
var link = pub.checkLinkFor( check, view.result.proof );
var back = check.readLink( link.slice( link.indexOf( '#' ) ) );
ok( 'the link opens the Draw Check page', 0 === link.indexOf( 'https://shop.test/draw-check/#' ) );
ok( 'the link round-trips through readLink(): same seed, draw name, one winner, one win per person', back && back.seed === view.result.proof.seed && back.drawName === 'Thank-you draw' && 1 === back.winners && true === back.onePerPerson );
var rerun = check.run( back );
ok( '… and the Draw Check page gives the same winner and order', JSON.stringify( rerun.winners.concat( rerun.waitlist ) ) === JSON.stringify( view.result.ranked.map( function ( r ) { return r.name; } ) ) );

console.log( '3. On the public page' );
function page( v, opts ) {
	opts = opts || {};
	var dom = makeDom( {} );
	if ( false !== opts.check ) {
		dom.load( path.join( LD, 'js', 'draw.js' ) );
		dom.load( path.join( LD, 'js', 'draw-check.js' ) );
	}
	var d     = dom.document;
	var stage = d.createElement( 'section' );
	stage.setAttribute( 'class', 'fhe-stage' );
	stage.setAttribute( 'data-fhe-view', JSON.stringify( v ) );
	d.body.appendChild( stage );
	var line = d.createElement( 'p' );
	line.setAttribute( 'class', 'fhe-proof-check' );
	var box = d.createElement( 'div' );
	box.setAttribute( 'class', 'fhe-proof-yourself' );
	d.body.appendChild( line );
	d.body.appendChild( box );
	dom.window.navigator.clipboard = { writeText: function ( s ) { dom.copied = s; return Promise.resolve(); } };
	dom.load( path.join( DIR, 'js', 'public.js' ) );
	return { dom: dom, line: line, box: box };
}
( async function () {
	var g = page( view );
	ok( 'green line: checked in your browser', /^Checked in your browser: this winner and this order follow from this seed and this list\./.test( g.line.textContent ) && g.line.classList.contains( 'is-ok' ), g.line.textContent );
	var a = g.dom.elementsByTag( g.box, 'a' );
	ok( 'a "Check this draw yourself" link to the Draw Check page', 1 === a.length && 0 === a[ 0 ].getAttribute( 'href' ).indexOf( 'https://shop.test/draw-check/#seed=' ) && /Check this draw yourself/.test( a[ 0 ].textContent ) );
	ok( 'names only as text (never through innerHTML)', 0 === g.dom.innerHTMLWrites.filter( function ( s ) { return /BoldBo/.test( s ); } ).length );
	var r = page( bad );
	ok( 'red line: does not match, with the difference', /^Does not match:/.test( r.line.textContent ) && r.line.classList.contains( 'is-bad' ) && r.line.textContent.indexOf( t ) >= 0, r.line.textContent );
	ok( 'no inline colour or weight on the check line: only the classes is-ok / is-bad (the look gives them readable colours)', ! g.line.style.color && ! r.line.style.color && ! g.line.style.fontWeight && ! r.line.style.fontWeight, JSON.stringify( [ g.line.style.color, r.line.style.color ] ) );
	var n = page( viewFor( list, '' ) );
	var buttons = n.dom.elementsByTag( n.box, 'button' );
	ok( 'no Draw Check page address: the seed, draw name and list, each with Copy', 3 === buttons.length && n.dom.textNodesWith( n.box, 'Paste these into the FisHotel Draw Check' ) > 0 && n.dom.textNodesWith( n.box, 'FH-2031-01-08-K7Q2M' ) > 0 );
	buttons[ 0 ].click();
	await n.dom.run( 10 );
	ok( '… Copy copies the seed', 'FH-2031-01-08-K7Q2M' === n.dom.copied );
	var bigList = [];
	for ( var i = 1; i <= 3000; i++ ) {
		bigList.push( 'Reefer' + ( '000' + i ).slice( -4 ) );
	}
	var bv = viewFor( bigList.join( '\n' ) );
	var b  = page( bv );
	ok( '3,000 entrants: green', b.line.classList.contains( 'is-ok' ) );
	ok( '… the link is long: "some forums cut it"', b.dom.textNodesWith( b.box, 'some forums cut it' ) > 0 );
	var other = clone( view );
	other.result.proof.method = 'by-hand';
	var o = page( other );
	ok( 'another kind\'s record: nothing painted', '' === o.line.textContent && 0 === o.box.childNodes.length );
	var none = clone( view );
	none.result = null;
	var nn = page( none );
	ok( 'no result yet: nothing painted', '' === nn.line.textContent );
	var m = page( view, { check: false } );
	ok( 'the draw script missing: a plain sentence, no green and no red', /could not check/.test( m.line.textContent ) && ! m.line.classList.contains( 'is-ok' ) && ! m.line.classList.contains( 'is-bad' ), m.line.textContent );

	console.log( '\n' + ( fails ? fails + ' of ' + runs + ' checks FAILED' : 'All ' + runs + ' checks passed' ) );
	process.exit( fails ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL ' + ( e && e.stack ) );
	process.exit( 1 );
} );
