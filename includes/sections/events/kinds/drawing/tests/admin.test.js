/**
 * kinds/drawing/js/admin.js — the owner's screen side of a drawing, run
 * with the REAL lottery-draw/js/draw.js + draw-check.js:
 *   - the payload it builds passes a JS port of Seeded::check_finish()'s
 *     rules, for every list in lottery-draw/tests/entry-lists.json and for
 *     6 and 3,000 invented entrants (and an NFC / NFD pair);
 *   - it runs the draw twice and refuses when the two runs differ;
 *   - the read-back (tickets, "Bob, 2", e-mail, one person typed two ways);
 *   - on a page: browser_tickets filled before Save / Draw, the radio for
 *     the seed follows what is typed, the drawing finished by itself once
 *     (never in a loop), and the sentence when the draw script is missing.
 * It also writes fixtures/payloads.json, which seeded-test.php reads so
 * PHP checks real run() output. A stale fixture fails the test; write it
 * again with FHE_WRITE_FIXTURES=1.
 *
 * Run from the plugin root:  node includes/sections/events/kinds/drawing/tests/admin.test.js
 */
'use strict';

var fs     = require( 'fs' );
var path   = require( 'path' );
var DIR    = path.join( __dirname, '..' );
var EVENTS = path.join( DIR, '..', '..' );
var LD     = path.join( EVENTS, '..', 'lottery-draw' );
var check  = require( path.join( LD, 'js', 'draw-check.js' ) );
var admin  = require( path.join( DIR, 'js', 'admin.js' ) );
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

/* The rules of Seeded::check_finish(), ported: '' or a reason. */
function portCheckFinish( commit, p ) {
	if ( ! p || typeof p !== 'object' || ! ( 'order' in p ) || ! ( 'ranked' in p ) ) {
		return 'shape';
	}
	if ( p.seed !== commit.seed || p.drawName !== commit.draw_name || p.entries_text !== commit.entries_text ) {
		return 'stale';
	}
	if ( typeof p.n !== 'number' || p.n !== commit.n ) {
		return 'n';
	}
	var strings = function ( a ) { return Array.isArray( a ) && a.every( function ( v ) { return typeof v === 'string'; } ); };
	if ( ! strings( p.order ) || ! strings( p.ranked ) || ! p.ranked.length ) {
		return 'shape';
	}
	var a = p.order.slice().sort();
	var b = commit.tickets.slice().sort();
	if ( JSON.stringify( a ) !== JSON.stringify( b ) ) {
		return 'not a rearrangement';
	}
	var first = new Map();
	p.order.forEach( function ( n, i ) { if ( ! first.has( n ) ) { first.set( n, i ); } } );
	var seen = new Set();
	var last = -1;
	for ( var i = 0; i < p.ranked.length; i++ ) {
		var n = p.ranked[ i ];
		if ( seen.has( n ) ) { return 'duplicate'; }
		seen.add( n );
		if ( ! first.has( n ) ) { return 'not in order'; }
		if ( first.get( n ) <= last ) { return 'out of order'; }
		last = first.get( n );
	}
	return p.ranked[ 0 ] === p.order[ 0 ] ? '' : 'first';
}

function commitFor( text, seed ) {
	return {
		contest: 'c4',
		seed: seed || 'FH-2031-01-08-K7Q2M',
		draw_name: 'Thank-you draw',
		entries_text: text,
		tickets: admin.ticketsOf( check, text ),
		n: 1
	};
}

console.log( '1. The payload admin.js builds passes the server\'s rules (real draw.js)' );
var lists = JSON.parse( fs.readFileSync( path.join( LD, 'tests', 'entry-lists.json' ), 'utf8' ) ).cases.map( function ( c ) {
	return { label: c.label, text: c.text };
} );
var six = [ 'GobyGal', 'SumpThing x2', 'TangTamer', 'ReefRat', 'Coral Kid x3', 'shrimp_sam' ].join( '\n' );
var big = [];
for ( var i = 1; i <= 3000; i++ ) {
	big.push( 'Reefer' + ( '000' + i ).slice( -4 ) + ( i % 7 === 0 ? ' x2' : '' ) );
}
lists.push( { label: '6 entrants', text: six } );
lists.push( { label: '3,000 entrants', text: big.join( '\n' ) } );
lists.push( { label: 'one person typed two ways (NFC / NFD)', text: 'José\nAnn\nJosé\nBo' } );

var cases = [];
lists.forEach( function ( l ) {
	var commit = commitFor( l.text );
	if ( ! commit.tickets.length ) {
		console.log( '  (skipped: ' + l.label + ' — no tickets, refused before Draw)' );
		return;
	}
	var built = admin.buildPayload( check, commit );
	ok( 'built: ' + l.label, built && ! built.error && built.payload, built && built.error );
	if ( ! built || ! built.payload ) {
		return;
	}
	var why = portCheckFinish( commit, built.payload );
	ok( '… passes the check: ' + l.label, '' === why, why );
	var sw = JSON.parse( JSON.stringify( built.payload ) );
	if ( sw.ranked.length > 1 ) {
		var t = sw.ranked[ 0 ];
		sw.ranked[ 0 ] = sw.ranked[ 1 ];
		sw.ranked[ 1 ] = t;
		ok( '… the first two swapped: refused', '' !== portCheckFinish( commit, sw ) );
	}
	cases.push( { label: l.label, commit: commit, payload: built.payload } );
} );
var bigCase = cases.filter( function ( c ) { return c.label === '3,000 entrants'; } )[ 0 ];
ok( '3,000 entrants: 3,428 tickets in the order, 3,000 people ranked', bigCase && 3428 === bigCase.payload.order.length && 3000 === bigCase.payload.ranked.length );
var nfd = cases.filter( function ( c ) { return /NFC/.test( c.label ); } )[ 0 ];
ok( 'NFC / NFD: the browser ranks the pair as one person (3 ranked of 4 tickets)', nfd && 4 === nfd.payload.order.length && 3 === nfd.payload.ranked.length );
ok( 'the payload is { seed, drawName, n, entries_text, order, ranked } and nothing else', 'seed,drawName,n,entries_text,order,ranked' === Object.keys( cases[ 0 ].payload ).join( ',' ) );
var again = admin.buildPayload( check, commitFor( six ) );
ok( 'the same commit always gives the same payload', JSON.stringify( again ) === JSON.stringify( admin.buildPayload( check, commitFor( six ) ) ) );
ok( 'another seed gives another order', JSON.stringify( again.payload.order ) !== JSON.stringify( admin.buildPayload( check, commitFor( six, 'FH-2031-01-08-ZZZZZ' ) ).payload.order ) );

console.log( '2. Two runs that differ, or a list the page will not draw: refused' );
var calls = 0;
var flaky = {
	run: function ( input ) {
		calls++;
		var r = check.run( input );
		if ( calls % 2 === 0 ) {
			r.order = r.order.slice().reverse();
		}
		return r;
	}
};
var f = admin.buildPayload( flaky, commitFor( six ) );
ok( 'two runs that differ: no payload, a sentence', ! f.payload && /twice/.test( f.error ), JSON.stringify( f ) );
ok( '… it really ran twice', 2 === calls );
var p = admin.buildPayload( check, commitFor( Array( 5002 ).join( 'x\n' ) ) );
ok( 'a list with a problem (too many lines): no payload', ! p.payload && p.error );
ok( 'no commit: no payload', ! admin.buildPayload( check, null ).payload );

console.log( '3. The read-back' );
var rb = admin.readBack( check, 'GobyGal\nSumpThing x2\nBob, 2\nme@example.test\nJosé\nJosé\ngobygal' );
ok( 'every line with its name and tickets', 7 === rb.rows.length && 'SumpThing' === rb.rows[ 1 ].name && 2 === rb.rows[ 1 ].tickets && 1 === rb.rows[ 0 ].tickets, JSON.stringify( rb.rows ) );
ok( '"Bob, 2": read as Bob with 2 tickets, saved as "Bob x2" (the old wheel\'s way)', /saved as "Bob x2"/.test( rb.rows[ 2 ].warn.join( ' ' ) ) && 'Bob' === rb.rows[ 2 ].name && 2 === rb.rows[ 2 ].tickets, JSON.stringify( rb.rows[ 2 ] ) );
ok( 'an e-mail address: warned (public pages show the list)', /e-mail/.test( rb.rows[ 3 ].warn.join( ' ' ) ) );
ok( 'one person typed two ways: warned, naming the earlier line', /line 5/.test( rb.rows[ 5 ].warn.join( ' ' ) ), JSON.stringify( rb.rows[ 5 ] ) );
ok( 'the same name again: tickets added to the earlier line', /line 1/.test( rb.rows[ 6 ].warn.join( ' ' ) ) );
ok( 'totals: people and tickets as the drawing counts them (the list as saved)', 6 === rb.people && 9 === rb.tickets, rb.people + ' ' + rb.tickets );
ok( 'tickets as the server stores them (names repeated, in order)', JSON.stringify( [ 'Ann', 'Bob', 'Bob' ] ) === JSON.stringify( admin.ticketsOf( check, 'Ann\nBob x2' ) ) );

console.log( '4. On the owner\'s page' );
function page( state, opts ) {
	opts = opts || {};
	var dom = makeDom( {} );
	var w   = dom.window;
	var d   = dom.document;
	if ( false !== opts.storage ) {
		var store = opts.store || {};
		w.sessionStorage = { getItem: function ( k ) { return k in store ? store[ k ] : null; }, setItem: function ( k, v ) { store[ k ] = String( v ); } };
	}
	if ( false !== opts.check ) {
		dom.load( path.join( LD, 'js', 'draw.js' ) );
		dom.load( path.join( LD, 'js', 'draw-check.js' ) );
	}
	var row = d.createElement( 'div' );
	row.setAttribute( 'data-fhe-contest', 'c4' );
	row.setAttribute( 'data-fhe-kind', 'drawing' );
	row.setAttribute( 'data-fhe-state', JSON.stringify( state ) );
	d.body.appendChild( row );
	function form( todo, fields ) {
		var f = d.createElement( 'form' );
		f.submitted = 0;
		f.submit = function () { f.submitted++; };
		var add = function ( tag, name, value ) {
			var el = d.createElement( tag );
			el.setAttribute( 'name', name );
			el.value = value;
			el.defaultValue = value;
			f.appendChild( el );
			return el;
		};
		add( 'input', 'do', todo );
		add( 'input', 'payload', '' );
		( fields || [] ).forEach( function ( x ) { add( x[ 0 ], x[ 1 ], x[ 2 ] ); } );
		row.appendChild( f );
		return f;
	}
	return { dom: dom, w: w, d: d, row: row, form: form };
}
function submit( pg, f ) {
	var e = new pg.w.Event( 'submit', { bubbles: true, cancelable: true } );
	f.dispatchEvent( e );
	return e;
}

( async function () {
	var pg   = page( { phase: 'closed', input: { entries_text: 'Ann\nBob x2' }, commit: null } );
	var save = pg.form( 'save_entries', [ [ 'textarea', 'entries', 'Ann\nBob x2' ], [ 'input', 'browser_tickets', '' ] ] );
	var draw = pg.form( 'draw', [ [ 'input', 'browser_tickets', '' ] ] );
	var cf   = pg.d.createElement( 'form' );
	var sf   = pg.d.createElement( 'input' );
	sf.setAttribute( 'type', 'radio' ); sf.setAttribute( 'name', 'seed_from' ); sf.setAttribute( 'value', 'site' ); sf.checked = true;
	var pf   = pg.d.createElement( 'input' );
	pf.setAttribute( 'type', 'radio' ); pf.setAttribute( 'name', 'seed_from' ); pf.setAttribute( 'value', 'pieces' ); pf.checked = false;
	var box  = pg.d.createElement( 'textarea' );
	box.setAttribute( 'name', 'pieces' ); box.value = '';
	[ sf, pf, box ].forEach( function ( x ) { cf.appendChild( x ); } );
	pg.d.body.appendChild( cf );
	pg.dom.load( path.join( DIR, 'js', 'admin.js' ) );
	var bt = save.querySelector( '[name="browser_tickets"]' );
	ok( 'Save: browser_tickets filled at once with the list as the browser reads it', JSON.stringify( [ 'Ann', 'Bob', 'Bob' ] ) === bt.value, bt.value );
	save.querySelector( '[name="entries"]' ).value = 'Ann\nBob x2\nCy';
	submit( pg, save );
	ok( '… and again on submit, from what is in the box now', JSON.stringify( [ 'Ann', 'Bob', 'Bob', 'Cy' ] ) === bt.value, bt.value );
	var ent = save.querySelector( '[name="entries"]' );
	ent.value = 'Ann\nBob, 2';
	ent.dispatchEvent( new pg.w.Event( 'input', { bubbles: true } ) );
	await pg.dom.run( 1000 );
	ok( 'typing: a read-back under the box, the hint for "Bob, 2"', pg.dom.textNodesWith( save, 'Bob x2' ) > 0 );
	ok( '… written as text, never as HTML', 0 === pg.dom.innerHTMLWrites.filter( function ( s ) { return /Bob/.test( s ); } ).length );
	submit( pg, draw );
	ok( 'Draw: browser_tickets from the SAVED list (not the unsaved box)', JSON.stringify( [ 'Ann', 'Bob', 'Bob' ] ) === draw.querySelector( '[name="browser_tickets"]' ).value );
	box.value = 'GobyGal | K7Q2';
	box.dispatchEvent( new pg.w.Event( 'input', { bubbles: true } ) );
	ok( 'typing seed pieces ticks "Seed pieces from members"', true === pf.checked && false === sf.checked );

	var commit = commitFor( six );
	var store  = {};
	var pg2    = page( { phase: 'started', input: {}, commit: commit }, { store: store } );
	var fin    = pg2.form( 'finish', [] );
	pg2.dom.load( path.join( DIR, 'js', 'admin.js' ) );
	await pg2.dom.run( 100 );
	var sent = JSON.parse( fin.querySelector( '[name="payload"]' ).value || 'null' );
	ok( 'started: the payload filled and the finish form sent by itself, once', 1 === fin.submitted && sent && '' === portCheckFinish( commit, sent ), fin.submitted + ' ' + JSON.stringify( sent ).slice( 0, 80 ) );
	ok( '… it says what it is doing', pg2.dom.textNodesWith( pg2.row, 'Finishing the drawing' ) > 0 );
	var pg3 = page( { phase: 'started', input: {}, commit: commit }, { store: store } );
	var fin3 = pg3.form( 'finish', [] );
	pg3.dom.load( path.join( DIR, 'js', 'admin.js' ) );
	await pg3.dom.run( 100 );
	ok( 'the same page again (a refused finish came back): not sent by itself again, the button stays', 0 === fin3.submitted );
	var e = submit( pg3, fin3 );
	ok( '… pressing "Finish the drawing" fills the payload and lets it go', ! e.defaultPrevented && '' === portCheckFinish( commit, JSON.parse( fin3.querySelector( '[name="payload"]' ).value ) ) );
	var pg4 = page( { phase: 'started', input: {}, commit: commit }, { storage: false } );
	var fin4 = pg4.form( 'finish', [] );
	pg4.dom.load( path.join( DIR, 'js', 'admin.js' ) );
	await pg4.dom.run( 100 );
	ok( 'no session storage: never sent by itself (a loop is impossible), the button works', 0 === fin4.submitted && pg4.dom.textNodesWith( pg4.row, 'Finish the drawing' ) > 0 );

	var pg5 = page( { phase: 'started', input: {}, commit: commit }, { check: false } );
	var fin5 = pg5.form( 'finish', [] );
	pg5.dom.load( path.join( DIR, 'js', 'admin.js' ) );
	await pg5.dom.run( 100 );
	ok( 'the draw script missing: the sentence, nothing sent', 0 === fin5.submitted && pg5.dom.textNodesWith( pg5.row, 'The draw script did not load, so the drawing cannot finish here. Try another browser or switch off script combining for admin pages.' ) > 0 );
	var e5 = submit( pg5, fin5 );
	ok( '… pressing the button sends no empty payload', e5.defaultPrevented );

	console.log( '5. fixtures/payloads.json (read by seeded-test.php)' );
	var file = path.join( __dirname, 'fixtures', 'payloads.json' );
	var text = JSON.stringify( { about: 'Written by admin.test.js from the real lottery-draw/js/draw.js and draw-check.js; seeded-test.php checks each payload with Seeded::check_finish(). Invented names only. Write it again with FHE_WRITE_FIXTURES=1.', cases: cases } ) + '\n';
	if ( process.env.FHE_WRITE_FIXTURES === '1' || ! fs.existsSync( file ) ) {
		fs.mkdirSync( path.dirname( file ), { recursive: true } );
		fs.writeFileSync( file, text );
		console.log( '  (written)' );
	}
	ok( 'the fixture holds exactly what the browser files give today', fs.readFileSync( file, 'utf8' ) === text, 'stale: run with FHE_WRITE_FIXTURES=1' );

	console.log( '\n' + ( fails ? fails + ' of ' + runs + ' checks FAILED' : 'All ' + runs + ' checks passed' ) );
	process.exit( fails ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL ' + ( e && e.stack ) );
	process.exit( 1 );
} );
