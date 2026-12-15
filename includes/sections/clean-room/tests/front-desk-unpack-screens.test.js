/**
 * Unpack on the phone (0.46.37) — the screens of js/front-desk-unpack.js,
 * mounted with a stand-in for the Front Desk's kit (no browser): taps
 * and answers go through the page's own handlers.
 *  - "The … did not come" with two or more lines of that fish: "Which
 *    fish?", then the line picked opens "Did not come" — never a bag
 *    sheet (one Yes there stored a fish that never came).
 *  - A bag the server refuses (the read-back question): the read-back is
 *    drawn again with Yes ready at once (it stayed grey until something
 *    else was tapped).
 *  - The once-per-order question comes with Start QT late ticked on the
 *    order's kept day while that day is today or still to come.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/front-desk-unpack-screens.test.js
 */
'use strict';

var path = require( 'path' );
var api  = require( path.join( __dirname, '..', 'js', 'front-desk-unpack.js' ) );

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

/* A node with just what the screens use. */
function node( tag, attrs, children ) {
	var n = {
		tag: tag,
		attrs: attrs || {},
		children: [],
		listeners: {},
		appendChild: function ( c ) {
			if ( null !== c && undefined !== c ) {
				n.children.push( c );
			}
			return c;
		},
		removeChild: function ( c ) {
			n.children.splice( n.children.indexOf( c ), 1 );
		},
		addEventListener: function ( type, fn ) {
			n.listeners[ type ] = fn;
		},
		focus: function () {}
	};
	Object.defineProperty( n, 'firstChild', { get: function () { return n.children[ 0 ] || null; } } );
	( children || [] ).forEach( function ( c ) { n.appendChild( c ); } );
	return n;
}

function walk( n, out ) {
	out = out || [];
	if ( n && 'object' === typeof n ) {
		out.push( n );
		( n.children || [] ).forEach( function ( c ) { walk( c, out ); } );
	}
	return out;
}

function text( n ) {
	if ( 'string' === typeof n ) {
		return n;
	}
	return ( n.attrs && n.attrs.text ? n.attrs.text : '' ) + ( n.children || [] ).map( text ).join( '' );
}

/* The kit: renders into a fresh node each time; post() answers from a queue the test fills. */
function makeKit( today ) {
	var answers = [];
	var kit     = {
		posted: [],
		said: [],
		app: null,
		cfg: { waiting: [], baseUrl: '' },
		state: { view: '', sending: false, screen: { today: today, sizes: [], spaTanks: [ { number: 512, count: 0, empty: true }, { number: 513, count: 0, empty: true } ] } },
		i18n: {},
		qtMaxLate: 14,
		el: node,
		t: function ( k, d ) { return d; },
		fmt: function ( s ) { var a = [].slice.call( arguments, 1 ); return String( s ).replace( /%(\d)\$s/g, function ( m, i ) { return a[ i - 1 ]; } ).replace( '%s', a[ 0 ] ); },
		usDate: function ( v ) { return v ? v.slice( 5, 7 ) + '-' + v.slice( 8 ) + '-' + v.slice( 2, 4 ) : ''; },
		plusDays: function ( v, n ) { var d = new Date( v + 'T12:00:00Z' ); d.setUTCDate( d.getUTCDate() + n ); return d.toISOString().slice( 0, 10 ); },
		button: function ( label, cls, onClick, disabled ) { return node( 'button', { class: 'fh-fd-btn ' + ( cls || '' ), text: label, disabled: !!disabled, on: { click: onClick } } ); },
		header: function ( title ) { return node( 'header', { text: title } ); },
		busy: function () {},
		say: function ( m ) { kit.said.push( m ); },
		sayFailed: function ( err ) { kit.said.push( err && err.message ); },
		answer: function ( fn ) { answers.push( fn ); },
		post: function ( action, fields ) {
			kit.posted.push( { action: action, fields: fields } );
			var fn = answers.shift();
			return fn ? fn( action, fields ) : Promise.reject( new Error( 'no answer' ) );
		}
	};
	return kit;
}

/* Mount the screens: bar() keeps the bar's buttons, render() draws into a fresh node, go() as the kit's. */
function mount( kit ) {
	var shown = [];
	kit.bar    = function ( nodes ) { shown = ( nodes || [] ).filter( Boolean ); };
	kit.render = function () {
		shown   = [];
		kit.app = node( 'div' );
		kit.screens.render( kit.app );
	};
	kit.go      = function ( view ) { kit.state.view = view; kit.render(); };
	kit.screens = api.mount( kit );
	kit.buttons = function () { return shown.concat( walk( kit.app ).filter( function ( n ) { return 'button' === n.tag; } ) ); };
	return kit;
}

function click( n ) {
	n.attrs.on.click( { stopPropagation: function () {} } );
}

function settle() {
	return new Promise( function ( resolve ) { setTimeout( resolve, 0 ); } );
}

var today = '2026-12-15';

function line( id, no, extra ) {
	return Object.assign( { id: id, no: no, name: 'Sample Wrasse', sci: '', written: '', code: '', size: '', sizeSlug: '', ordered: 1, expected: 1, typed: false, in: 0, doa: 0, state: 'waiting', notOrdered: false, tank: 0, suggest: 513, groupId: 0, groupSize: '', groupSizeLabel: '', groupQt: '', groupOwnQt: false, groupReceived: '', live: 0, finished: false, desk: false, seen: 's' + id, firstBag: true }, extra || {} );
}

function screen( lines, order ) {
	return {
		order: Object.assign( { id: 7, ref: '2026-90', supplier: 'Reef Supply Co', origin: '', status: 'ordered', closed: false, received: today, saleDate: '', nothingIn: false, dayOk: true, refusal: '', qtStart: '', yesterday: '2026-12-14', qtMax: 14, maxTanks: 6, dosing: {} }, order || {} ),
		lines: lines,
		counts: { in: 0, none: 0, waiting: lines.length, total: lines.length }
	};
}

( async function () {
	console.log( '1. "The sample wrasses did not come" with three lines of that fish' );
	var kit = mount( makeKit( today ) );
	var sc  = screen( [ line( 1, 1 ), line( 2, 2 ), line( 3, 3 ) ] );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.answer( function () {
		return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ), read: { intent: 'not_came', heard: 'the sample wrasses did not come', words: 'sample wrasses', candidates: [ { line_id: 1 }, { line_id: 2 }, { line_id: 3 } ] } } );
	} );
	kit.screens.readText( '7', 'the sample wrasses did not come' );
	await settle();
	await settle();
	check( '"Which fish?" is asked', 'bagWhich' === kit.state.view, kit.state.view );
	var pick = kit.buttons().filter( function ( b ) { return /^3Sample Wrasse/.test( text( b ) ); } )[ 0 ];
	check( '…line 3 is offered', !! pick );
	click( pick );
	check( 'line 3 picked: "Did not come" for line 3 — not a bag sheet', 'bagNotCame' === kit.state.view, kit.state.view );
	var words = walk( kit.app ).map( text ).join( ' | ' );
	check( '…its read-back: "Did not come — 1 ordered, none in."', -1 !== words.indexOf( 'Did not come — 1 ordered, none in.' ) && -1 !== words.indexOf( 'Line 3 · Sample Wrasse' ), words );
	var yes = kit.buttons().filter( function ( b ) { return 'Yes, it did not come' === text( b ); } )[ 0 ];
	kit.answer( function ( action, fields ) { return Promise.resolve( { message: 'ok', unpack: JSON.parse( JSON.stringify( sc ) ), fields: fields } ); } );
	if ( yes ) {
		click( yes );
		await settle();
	}
	var last = kit.posted[ kit.posted.length - 1 ];
	check( '…and Yes posts act not_came for line 3 (no bag)', !! yes && 'not_came' === last.fields.act && 3 === last.fields.line_id, last );

	console.log( '2. A bag the server refuses: Yes is ready again at once' );
	kit = mount( makeKit( today ) );
	sc  = screen( [ line( 1, 1, { name: 'Yellow Test Tang' } ) ] );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ), read: { intent: 'bag', line_id: 1, qty: 1, parts: [ { tank: 512, qty: 1 } ], heard: 'a yellow tang into 512' } } ); } );
	kit.screens.readText( '7', 'a yellow tang into 512' );
	await settle();
	await settle();
	check( 'the bag sheet is open', 'bag' === kit.state.view, kit.state.view );
	var yesBag = function () { return kit.buttons().filter( function ( b ) { return /fh-fd-btn--yes/.test( b.attrs.class || '' ); } )[ 0 ]; };
	check( '…Yes is ready', yesBag() && ! yesBag().attrs.disabled );
	kit.answer( function () {
		var err  = new Error( 'Nothing was saved. This bag would have gone in as 1 fish · size 1-2" · 1 into Tank 512 — not what the phone read back. Look at the bag again, then press Yes.' );
		err.data = { ask: 'readback', unpack: JSON.parse( JSON.stringify( sc ) ) };
		return Promise.reject( err );
	} );
	click( yesBag() );
	await settle();
	await settle();
	check( 'refused: the bag sheet is drawn again with the question', 'bag' === kit.state.view && -1 !== walk( kit.app ).map( text ).join( ' ' ).indexOf( 'Look at the bag again' ), walk( kit.app ).map( text ).join( ' ' ) );
	check( '…and Yes is ready at once (it stayed grey until another tap)', yesBag() && ! yesBag().attrs.disabled, yesBag() && yesBag().attrs );
	check( '…nothing is on its way', false === kit.state.sending );
	kit.answer( function () { return Promise.resolve( { message: 'Line 1 Yellow Test Tang: 1 in Tank 512', unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	click( yesBag() );
	await settle();
	check( '…one tap on it sends the bag again', 'fishotel_cleanroom_act' === kit.posted[ kit.posted.length - 1 ].action && 'unpack' === kit.state.view, kit.posted.length );

	console.log( '3. The once-per-order question: the order\'s kept day comes ticked while it is today or still to come' );
	var wd = api.whenDefaults( { received: '2026-12-14', yesterday: '2026-12-14', qtStart: today }, today );
	check( 'kept day = today, Received yesterday: Start QT late ticked, today', true === wd.qtLate && today === wd.qtStart && '2026-12-14' === wd.received, wd );
	wd = api.whenDefaults( { received: '2026-12-14', yesterday: '2026-12-14', qtStart: '2026-12-16' }, today );
	check( 'kept day still to come: ticked with it', true === wd.qtLate && '2026-12-16' === wd.qtStart, wd );
	wd = api.whenDefaults( { received: '', yesterday: '2026-12-14', qtStart: '2026-12-14' }, today );
	check( 'a day that is over: not ticked', false === wd.qtLate && '' === wd.qtStart && today === wd.received, wd );
	wd = api.whenDefaults( { received: today, yesterday: '2026-12-14', qtStart: today }, today );
	check( 'the kept day is the Received day itself: not late, not ticked', false === wd.qtLate, wd );
	wd = api.whenDefaults( { received: '2026-12-01', yesterday: '2026-12-14', qtStart: '' }, today );
	check( 'a Received day more than a day back: today is offered first, nothing ticked', today === wd.received && false === wd.qtLate, wd );

	console.log( '4. Every bag undone: the once-per-order question is asked again (the old answer is not sent)' );
	kit = mount( makeKit( today ) );
	var empty = screen( [ line( 1, 1, { name: 'Yellow Test Tang' } ) ], { nothingIn: true, received: '' } );
	var inNow = screen( [ line( 1, 1, { name: 'Yellow Test Tang', state: 'in', in: 1, firstBag: false } ) ], { nothingIn: false, received: today } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( empty ) ) } ); } );
	kit.screens.open( '7' );
	await settle();
	check( 'nothing in yet: "When did these fish come in?"', 'unpackWhen' === kit.state.view, kit.state.view );
	click( kit.buttons().filter( function ( b ) { return 'Go on' === text( b ); } )[ 0 ] );
	check( '…answered: the list', 'unpack' === kit.state.view, kit.state.view );
	var tap = kit.buttons().filter( function ( b ) { return /Yellow Test Tang/.test( text( b ) ); } )[ 0 ];
	check( '…the line is offered', !! tap, kit.buttons().map( text ) );
	click( tap );
	check( '…tapped: its bag sheet, Yes ready', 'bag' === kit.state.view && yesBag() && ! yesBag().attrs.disabled, kit.state.view );
	kit.answer( function () { return Promise.resolve( { message: 'Line 1 Yellow Test Tang: 1 in Tank 512', unpack: JSON.parse( JSON.stringify( inNow ) ) } ); } );
	click( yesBag() );
	await settle();
	var sent = kit.posted[ kit.posted.length - 1 ].fields;
	check( '…the first bag carries the answer', 'fishotel_cleanroom_act' === kit.posted[ kit.posted.length - 1 ].action && today === sent.received, sent );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( empty ) ) } ); } );
	kit.screens.afterUndo( 'Undone' );
	await settle();
	check( 'its Undo, nothing in again: the question is asked again, not the old answer sent', 'unpackWhen' === kit.state.view, kit.state.view );

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL the test itself: ' + ( e && e.stack ) );
	process.exit( 1 );
} );
