/**
 * Unpack on the phone, days after the fish came in (0.46.38.1) — the
 * pure helpers and the screens of js/front-desk-unpack.js:
 *  - "Received 12-14-26, 4 days ago" (lateNote(), Unpack::late_note()'s
 *    twin) on the list and in every bag's read-back;
 *  - "When did these fish come in?" offers the order's own Received day
 *    first, one tap, up to 14 days back; says when an answer would move it;
 *    comes ticked with the desk's saved Start QT late (a day already over
 *    included);
 *  - a bag sheet opened from a tank's QR code takes that tank;
 *  - "24 inch" is asked as "2 fish · 4 in?" (and "1 fish · 24 in" only when
 *    a size holds it), Yes waits for the tap;
 *  - nextStep(): heard words → the next screen, in one place;
 *  - "What you can say" under Say a bag.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/front-desk-unpack-late.test.js
 */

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
		header: function ( title, sub ) { return node( 'header', { text: title + ( sub ? ' · ' + sub.filter( Boolean ).join( ' · ' ) : '' ) } ); },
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

var fs    = require( 'fs' );
var today = '2026-12-18';

function line( id, no, extra ) {
	return Object.assign( { id: id, no: no, name: 'Purple Test Firefish', sci: '', written: '', code: '', size: '', sizeSlug: '', ordered: 2, expected: 2, typed: true, in: 0, doa: 0, state: 'waiting', notOrdered: false, tank: 0, suggest: 513, groupId: 0, groupSize: '', groupSizeLabel: '', groupQt: '', groupOwnQt: false, groupReceived: '', live: 0, finished: false, desk: false, seen: 's' + id, firstBag: true }, extra || {} );
}

function screen( lines, order ) {
	return {
		order: Object.assign( { id: 7, ref: '2026-98', supplier: 'Reef Supply Co', origin: '', status: 'ordered', closed: false, received: '2026-12-14', saleDate: '', nothingIn: true, dayOk: true, refusal: '', qtStart: '', qtPending: '', yesterday: '2026-12-04', earliest: '2026-12-04', lateNote: 'Received 12-14-26, 4 days ago', qtMax: 14, maxTanks: 6, dosing: {} }, order || {} ),
		lines: lines,
		counts: { in: 0, none: 0, waiting: lines.length, total: lines.length }
	};
}

var us    = function ( v ) { return v ? v.slice( 5, 7 ) + '-' + v.slice( 8 ) + '-' + v.slice( 2, 4 ) : ''; };
var sizes = [ { slug: '2-3', label: '2-3"' }, { slug: '3-4', label: '3-4"' }, { slug: '4-5', label: '4-5"' } ];

( async function () {
	console.log( '1. "Received 12-14-26, 4 days ago" — the twin of Unpack::late_note()' );
	check( '4 days back', 'Received 12-14-26, 4 days ago' === api.lateNote( '2026-12-14', today, us ), api.lateNote( '2026-12-14', today, us ) );
	check( 'today, yesterday, a day still to come, no day: nothing', '' === api.lateNote( today, today, us ) && '' === api.lateNote( '2026-12-17', today, us ) && '' === api.lateNote( '2026-12-20', today, us ) && '' === api.lateNote( '', today, us ) );
	check( 'across a month end: 4 days', 4 === api.daysAgo( '2026-11-28', '2026-12-02' ) && '2026-12-02' === api.addDays( '2026-11-28', 4 ) && '2027-01-01' === api.addDays( '2026-12-18', 14 ) );
	var php = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'class-unpack.php' ), 'utf8' );
	check( 'the same words as the server\'s', -1 !== php.indexOf( "'Received %1$s, %2$d days ago'" ) && /const LATE_NOTE_DAYS = 1;/.test( php ) );

	console.log( '2. "When did these fish come in?": the order\'s own day first' );
	var o = screen( [] ).order;
	check( 'the order\'s Received day (4 days back) comes chosen', '2026-12-14' === api.whenDefaults( o, today ).received );
	var ch = api.whenChoices( o, today );
	check( '…and is the first button, then today', 2 === ch.length && '2026-12-14' === ch[ 0 ].value && true === ch[ 0 ].own && today === ch[ 1 ].value, ch );
	check( 'a Received day older than 14 days: today, the order\'s day not offered', today === api.whenDefaults( Object.assign( {}, o, { received: '2026-12-01' } ), today ).received && 1 === api.whenChoices( Object.assign( {}, o, { received: '2026-12-01' } ), today ).length );
	check( 'a screen drawn before 0.46.38.1 (yesterday only, no earliest): as before', today === api.whenDefaults( { received: '2026-12-14', yesterday: '2026-12-17', qtStart: '' }, today ).received );
	check( 'no Received day on the order: today only', 1 === api.whenChoices( Object.assign( {}, o, { received: '' } ), today ).length );
	var notes = api.whenNotes( o, '2026-12-14', today, us );
	check( 'the order\'s day picked: "Received 12-14-26, 4 days ago. The fish are put in dated that day."', 1 === notes.length && 'Received 12-14-26, 4 days ago. The fish are put in dated that day.' === notes[ 0 ].text && notes[ 0 ].warn, notes );
	notes = api.whenNotes( o, today, today, us );
	check( 'today picked: it says the order\'s Received date would move', 1 === notes.length && 'This changes the order\'s Received date from 12-14-26 to 12-18-26.' === notes[ 0 ].text, notes );
	notes = api.whenNotes( Object.assign( {}, o, { received: '2026-11-30' } ), today, today, us );
	check( 'past 14 days, today picked: said plainly that they become new fish (review S5)', 1 === notes.length && 'Going on makes them new fish: the order\'s Received date moves from 11-30-26 to 12-18-26, and their QT days count from 12-18-26.' === notes[ 0 ].text && notes[ 0 ].warn, notes );
	check( 'no Received day on the order, today picked: nothing to say', 0 === api.whenNotes( Object.assign( {}, o, { received: '' } ), today, today, us ).length );

	check( 'Start QT late on 12-16, Today picked: said under the dates before Go on, whole (review S-b5)', 'QT cannot start before the fish were received (12-18-26). Change the QT day or the day they came in.' === api.qtNote( { received: today, qtLate: true, qtStart: '2026-12-16' }, 14, us ), api.qtNote( { received: today, qtLate: true, qtStart: '2026-12-16' }, 14, us ) );
	check( '…more than 14 days after Received: said too', 'QT can start at most 14 days after the fish were received (12-14-26).' === api.qtNote( { received: '2026-12-14', qtLate: true, qtStart: '2026-12-29' }, 14, us ) );
	check( '…a QT day within the window, or Start QT late not ticked: nothing', '' === api.qtNote( { received: '2026-12-14', qtLate: true, qtStart: '2026-12-16' }, 14, us ) && '' === api.qtNote( { received: today, qtLate: false, qtStart: '2026-12-16' }, 14, us ) );
	var srcWhen = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' );
	check( '…the When screen draws it as a warning line and redraws when the QT day changes', /var qn = qtNote\(w, o\.qtMax \|\| kit\.qtMaxLate, kit\.usDate\);/.test( srcWhen ) && /on: \{ change: function \(e\) \{ w\.qtStart = e\.target\.value; kit\.render\(\); \} \}/.test( srcWhen ) );

	console.log( '3. The desk\'s saved Start QT late comes ticked' );
	var wd = api.whenDefaults( Object.assign( {}, o, { qtPending: '2026-12-16' } ), today );
	check( 'QT start 12-16-26 (already over, after Received): ticked with it', true === wd.qtLate && '2026-12-16' === wd.qtStart, wd );
	wd = api.whenDefaults( Object.assign( {}, o, { qtPending: '2026-12-13' } ), today );
	check( 'a saved day before Received: not ticked', false === wd.qtLate, wd );
	wd = api.whenDefaults( Object.assign( {}, o, { qtPending: '2026-12-30' } ), today );
	check( 'a saved day more than 14 days after Received: not ticked', false === wd.qtLate, wd );
	wd = api.whenDefaults( Object.assign( {}, o, { qtPending: '2026-12-16', qtStart: '2026-12-20' } ), today );
	check( 'a day kept for the order still to come wins (as before)', '2026-12-20' === wd.qtStart, wd );

	console.log( '4. The read-back of a late bag says the day' );
	var ln = line( 1, 1 );
	var d  = api.bagDraft( { intent: 'bag', line_id: 1, qty: 2, inches: 4, size: { slug: '3-4', label: '3-4"', options: [], ask: false }, parts: [ { tank: 521, qty: null } ], heard: 'Confirmed received 2 4 inch Purple Firefish in tank 521' }, ln );
	var rb = api.bagReadback( d, ln, { order: Object.assign( {}, o, { nothingIn: false } ), today: today, usDate: us } );
	var words = rb.lines.map( function ( l ) { return l.text; } );
	check( '"Received 12-14-26, 4 days ago — these fish go in dated 12-14-26." (a warning)', rb.lines.some( function ( l ) { return 'Received 12-14-26, 4 days ago — these fish go in dated 12-14-26.' === l.text && l.warn; } ), words );
	check( '…and nothing else changes: 2 fish · 4 in → size 3-4", 2 into Tank 521, Yes ready', '2 fish · 4 in → size 3-4"' === words[ 0 ] && -1 !== words.indexOf( '2 into Tank 521' ) && '' === rb.error, rb );
	rb = api.bagReadback( d, ln, { order: Object.assign( {}, o, { nothingIn: true } ), today: today, usDate: us, when: { received: today } } );
	check( 'nothing in yet, "Today" answered: no late line', ! rb.lines.some( function ( l ) { return /days ago/.test( l.text ); } ) );
	rb = api.bagReadback( d, ln, { order: Object.assign( {}, o, { received: '2026-12-17' } ), today: today, usDate: us } );
	check( 'received yesterday: no late line (as before)', ! rb.lines.some( function ( l ) { return /days ago/.test( l.text ); } ) );

	console.log( '5. Opened from a tank\'s QR code: that tank' );
	d = api.bagDraft( { intent: 'bag', line_id: 1, qty: 2, parts: [], heard: 'received 2 purple firefish' }, ln, 522 );
	check( 'no tank said: the tank scanned, all live fish', 1 === d.parts.length && 522 === d.parts[ 0 ].tank && 2 === d.parts[ 0 ].qty && true === d.tankHere && false === d.tankAuto, d );
	rb = api.bagReadback( d, ln, { order: o, today: today, usDate: us } );
	check( '…the read-back says so', -1 !== rb.lines.map( function ( l ) { return l.text; } ).indexOf( 'Tank 522 — the tank you scanned. Tap another if not.' ), rb.lines );
	d = api.bagDraft( { intent: 'bag', line_id: 1, qty: 2, parts: [ { tank: 521, qty: null } ] }, ln, 522 );
	check( 'a tank said wins over the tank scanned', 521 === d.parts[ 0 ].tank && false === d.tankHere );
	d = api.bagDraft( { intent: 'bag', line_id: 1, qty: 2, parts: [] }, line( 1, 1, { tank: 521, state: 'in', in: 2, firstBag: false, live: 2 } ), 522 );
	check( 'another bag of a line already in Tank 521, scanned at 522: Tank 522 (the server splits it off)', 522 === d.parts[ 0 ].tank );
	d = api.bagDraft( { intent: 'bag', line_id: 1, qty: 2, parts: [] }, ln );
	check( 'no tank page: the line\'s tank offered, as before', 513 === d.parts[ 0 ].tank && true === d.tankAuto && false === d.tankHere );

	console.log( '6. "24 inch": asked as "2 fish · 4 in?"' );
	var read = { intent: 'bag', line_id: 1, qty: null, inches: 24, size: { inches: 24, slug: '', label: '', options: [], ask: true }, parts: [ { tank: 521, qty: null } ], needs: [ 'split' ], split: { qty: 2, inches: 4, size: { inches: 4, slug: '3-4', label: '3-4"', options: [], ask: false }, whole: null }, heard: 'Confirmed received 24 inch Purple Firefish in tank 521' };
	d  = api.bagDraft( read, ln );
	rb = api.bagReadback( d, ln, { order: o, today: today, usDate: us } );
	check( 'Yes waits: "Tap what you said."', 'Tap what you said.' === rb.error, rb.error );
	check( '…the first line says what was heard, not what would be stored', 'Heard "24 inch"' === rb.lines[ 0 ].text, rb.lines[ 0 ] );
	check( '…one question only: "Did you say 2 fish · 4 in?", no size question for 24 in', rb.lines.some( function ( l ) { return 'Did you say 2 fish · 4 in?' === l.text && l.warn; } ) && ! rb.lines.some( function ( l ) { return /Pick a size/.test( l.text ); } ), rb.lines );
	var srcBag = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' );
	check( '…and the bag sheet draws no size chips while it asks, and puts the taps right under the question', /if \(!d\.split && \(d\.size && \(d\.size\.options \|\| \[\]\)\.length > 1/.test( srcBag ) && /nodes\.splice\(2, 0, el\('div', \{ class: 'fh-fd-row fh-fd-unpack-split' \}/.test( srcBag ) );
	var choices = api.splitChoices( read.split );
	check( 'one tap offered (24 in fits no size)', 1 === choices.length && '2 fish · 4 in' === choices[ 0 ].label, choices );
	api.applySplit( d, choices[ 0 ], ln );
	rb = api.bagReadback( d, ln, { order: o, today: today, usDate: us } );
	check( 'tapped: 2 fish · 4 in → size 3-4", 2 into Tank 521, Yes ready', '' === rb.error && '2 fish · 4 in → size 3-4"' === rb.lines[ 0 ].text && 2 === rb.stored.tanks[ 0 ].qty && '3-4' === rb.stored.size, rb );
	choices = api.splitChoices( Object.assign( {}, read.split, { whole: { qty: 1, inches: 24, slug: '7-up', label: '7"+' } } ) );
	check( 'with a size that holds 24 in: "1 fish · 24 in (7"+)" offered second', 2 === choices.length && '1 fish · 24 in (7"+)' === choices[ 1 ].label );
	d = api.applySplit( api.bagDraft( read, ln ), choices[ 1 ], ln );
	check( '…tapped: 1 fish, 24 in, size 7"+', 1 === d.qty && 24 === d.inches && '7-up' === d.size.slug && 1 === d.parts[ 0 ].qty && null === d.split, d );
	d  = api.bagDraft( read, ln );
	rb = api.bagReadback( d, ln, { order: o, today: today, usDate: us } );
	check( 'before a reading is tapped: no count, no tank, no "of N" — only what was heard and the question (review S4)', ! rb.lines.some( function ( l ) { return /into Tank|First bag|Another bag|That makes|dead on arrival|tank you scanned/.test( l.text ); } ) && 'Did you say 2 fish · 4 in?' === rb.lines[ 1 ].text, rb.lines );
	choices = api.splitChoices( { qty: 2, inches: 4, size: read.split.size, whole: { qty: 3, inches: 24, slug: '7-up', label: '7"+' } } );
	check( '"3 24 inch": the count said is the whole reading\'s count — 3 fish · 24 in (7"+)', 2 === choices.length && '3 fish · 24 in (7"+)' === choices[ 1 ].label && 3 === choices[ 1 ].qty, choices );
	choices = api.splitChoices( { qty: null, inches: null, size: null, whole: { qty: 1, inches: 20, slug: '7-up', label: '7"+' } } );
	check( '"20 inch" (no split): one tap, 1 fish · 20 in (7"+)', 1 === choices.length && '1 fish · 20 in (7"+)' === choices[ 0 ].label, choices );
	check( 'the inch choices end at the server\'s MAX_INCH_CHOICE (8)', 8 === api.INCH_CHOICES[ api.INCH_CHOICES.length - 1 ] && /const MAX_INCH_CHOICE = 8;/.test( fs.readFileSync( require( 'path' ).join( __dirname, '..', 'class-unpack-parser.php' ), 'utf8' ) ) );

	console.log( '7. nextStep(): heard words → the next screen, in one place' );
	var lines = [ ln, line( 2, 2, { name: 'Sample Test Chromis' } ) ];
	check( 'one fish: its bag sheet with the draft (nothing saved)', 'bag' === api.nextStep( { intent: 'bag', line_id: 1, qty: 2, parts: [] }, lines, 521 ).step && 521 === api.nextStep( { intent: 'bag', line_id: 1, qty: 2, parts: [] }, lines, 521 ).draft.parts[ 0 ].tank );
	check( 'did not come: its own read-back', 'notCame' === api.nextStep( { intent: 'not_came', line_id: 2 }, lines ).step && 2 === api.nextStep( { intent: 'not_came', line_id: 2 }, lines ).line.id );
	check( 'no line found: Which fish?', 'which' === api.nextStep( { intent: 'bag', line_id: 0 }, lines ).step );
	check( 'two fish: one bag at a time', 'multi' === api.nextStep( { intent: 'multi' }, lines ).step && /One bag at a time/.test( api.nextStep( { intent: 'multi' }, lines ).say ) );
	check( 'nothing heard', 'empty' === api.nextStep( { intent: 'empty' }, lines ).step );
	var src = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' );
	check( 'the screens use it (read() → nextStep())', /var next = nextStep\(r, /.test( src ) );
	check( 'a spoken yes is still never taken: nextStep() never posts', -1 === /function nextStep[\s\S]*?\n\t\}/.exec( src )[ 0 ].indexOf( 'post' ) );

	console.log( '8. The screens' );
	var kit = mount( makeKit( today ) );
	kit.state.screen.spaTanks = [ { number: 521, count: 0, empty: true }, { number: 522, count: 0, empty: true } ];
	var sc = screen( [ ln, line( 2, 2, { name: 'Sample Test Chromis', typed: false, state: 'none', ordered: 2, expected: 2 } ) ], { qtPending: '2026-12-16' } );
	sc.counts = { in: 0, none: 1, waiting: 1, total: 2 };
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.screens.open( '7' );
	await settle();
	check( 'nothing in yet: the question', 'unpackWhen' === kit.state.view, kit.state.view );
	var chips = walk( kit.app ).filter( function ( n ) { return 'button' === n.tag && /fh-fd-chip/.test( n.attrs.class || '' ); } );
	check( '…first button "12-14-26 (the order\'s Received date)", chosen', '12-14-26 (the order\'s Received date)' === text( chips[ 0 ] ) && /is-on/.test( chips[ 0 ].attrs.class ), chips.map( text ) );
	var all = walk( kit.app ).map( text ).join( ' | ' );
	check( '…"Received 12-14-26, 4 days ago. The fish are put in dated that day."', -1 !== all.indexOf( 'Received 12-14-26, 4 days ago. The fish are put in dated that day.' ), all );
	var date = walk( kit.app ).filter( function ( n ) { return 'input' === n.tag && 'date' === n.attrs.type && 'fh-fd-unpack-day' === n.attrs.id; } )[ 0 ];
	check( '…the date box goes back 14 days', date && '2026-12-04' === date.attrs.min && today === date.attrs.max, date && date.attrs );
	var qt = walk( kit.app ).filter( function ( n ) { return 'input' === n.tag && 'fh-fd-unpack-qt' === n.attrs.id; } )[ 0 ];
	check( '…Start QT late ticked with 12-16-26 (the desk\'s Save)', qt && '2026-12-16' === qt.attrs.value, qt && qt.attrs );
	click( chips[ 1 ] );
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( '"Today" tapped: "This changes the order\'s Received date from 12-14-26 to 12-18-26."', -1 !== all.indexOf( 'This changes the order\'s Received date from 12-14-26 to 12-18-26.' ), all );
	chips = walk( kit.app ).filter( function ( n ) { return 'button' === n.tag && /fh-fd-chip/.test( n.attrs.class || '' ); } );
	click( chips[ 0 ] );
	click( kit.buttons().filter( function ( b ) { return 'Go on' === text( b ); } )[ 0 ] );
	check( 'Go on: the list', 'unpack' === kit.state.view, kit.state.view );
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( '…"Received 12-14-26, 4 days ago — every bag goes in dated 12-14-26." at the top', -1 !== all.indexOf( 'Received 12-14-26, 4 days ago — every bag goes in dated 12-14-26.' ), all );
	check( '…and the header says "QT started 12-16-26" (a day over), never "QT starts"', -1 !== all.indexOf( 'QT started 12-16-26' ) && -1 === all.indexOf( 'QT starts 12-16-26' ), all );
	check( '…and with Start QT late unticked, the header names no QT day (those bags start QT on Received — review S1)', /\(u\.when && o\.nothingIn \? \(u\.when\.qtLate \? ' · ' \+ qtWord\(u\.when\.qtStart, state\.screen\.today\) \+ kit\.usDate\(u\.when\.qtStart\) : ''\)/.test( fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' ) ) );
	check( 'qtWord(): started for today or a day over, starts for a day to come', 'QT started ' === api.qtWord( '2026-12-16', today ) && 'QT started ' === api.qtWord( today, today ) && 'QT starts ' === api.qtWord( '2026-12-20', today ) );
	var help = walk( kit.app ).filter( function ( n ) { return 'details' === n.tag && /fh-fd-say-help/.test( n.attrs.class || '' ); } )[ 0 ];
	check( '…"What you can say", folded, with the owner\'s sentence first', help && 'What you can say' === text( help.children[ 0 ] ) && -1 !== text( help ).indexOf( '"Confirmed received 2 4 inch Purple Firefish in tank 521"' ) && -1 !== text( help ).indexOf( 'Start with Confirmed received, Received, Confirm or Check in.' ), help && text( help ) );
	var php2 = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'class-front-desk.php' ), 'utf8' );
	check( '…its words are translatable (unpack_i18n)', /'whatYouCanSay'\s*=>/.test( php2 ) && /'sayLead'\s*=>/.test( php2 ) && /'sayTankHere'\s*=>/.test( php2 ) );
	var tap = kit.buttons().filter( function ( b ) { return /Purple Test Firefish/.test( text( b ) ); } )[ 0 ];
	click( tap );
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( 'a line tapped: its bag sheet says the day too', 'bag' === kit.state.view && -1 !== all.indexOf( 'Received 12-14-26, 4 days ago — these fish go in dated 12-14-26.' ), all );
	var sent = null;
	kit.answer( function ( action, fields ) { sent = fields; return Promise.resolve( { message: 'ok', unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	click( kit.buttons().filter( function ( b ) { return /fh-fd-btn--yes/.test( b.attrs.class || '' ); } )[ 0 ] );
	await settle();
	check( 'Yes posts the order\'s own day and the QT start 12-16-26 with the first bag', sent && '2026-12-14' === sent.received && '2026-12-16' === sent.qt_start, sent );

	console.log( '9. The tank page: the bag sheet takes the tank scanned' );
	kit = mount( makeKit( today ) );
	kit.state.screen.spaTanks = [ { number: 521, count: 0, empty: true }, { number: 522, count: 0, empty: true } ];
	kit.state.screen.tank = { number: 522, area: 'spa' };
	sc = screen( [ ln ], { nothingIn: false } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ), read: { intent: 'bag', line_id: 1, qty: 2, parts: [], needs: [], heard: 'received 2 purple firefish', split: null } } ); } );
	kit.screens.readText( '7', 'received 2 purple firefish' );
	await settle();
	await settle();
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( 'said without a tank: "2 into Tank 522" and "the tank you scanned"', 'bag' === kit.state.view && -1 !== all.indexOf( '2 into Tank 522' ) && -1 !== all.indexOf( 'Tank 522 — the tank you scanned. Tap another if not.' ), all );
	kit = mount( makeKit( today ) );
	kit.state.screen.tank = { number: 121, area: 'clean' };
	kit.state.screen.spaTanks = [ { number: 521, count: 0, empty: true } ];
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ), read: { intent: 'bag', line_id: 1, qty: 2, parts: [], needs: [], heard: 'received 2 purple firefish', split: null } } ); } );
	kit.screens.readText( '7', 'received 2 purple firefish' );
	await settle();
	await settle();
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( 'a Clean Room tank page is no tank for a bag: the line\'s offered tank, as before', -1 === all.indexOf( 'tank you scanned' ) && -1 !== all.indexOf( 'into Tank 513' ), all );
	var desk = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk.js' ), 'utf8' );
	check( 'the Spa tank screen lists the orders waiting, each linked with its tank', /if \(isSpaTank\(tk\.number\)\) \{\s*unpackRows\(tk\.number\)/.test( desk ) && /function unpackHref\(order, tankNumber\) \{\s*return cfg\.baseUrl \+ \(tankNumber \? '&tank=' \+ parseInt\(tankNumber, 10\) : ''\) \+ '&unpack=' \+ order;/.test( desk ) );
	check( 'the Arrival band and the voice chip carry the tank too (when the order may go in it)', /unpackHref\(w\.id, tankFor\(w\)\)/.test( desk ) && /cfg\.waiting\.length === 1 \? tankFor\(waitingOrder\)/.test( desk ) );

	console.log( '10. Two orders waiting, a tank scanned: never the wrong order by one tap (review M1)' );
	var waiting = [
		{ id: 9, ref: '2026-99', lines: 3, waiting: 3, received: today, buildingId: 6, building: 'Building 600' },
		{ id: 7, ref: '2026-98', lines: 31, waiting: 20, received: '2026-12-14', buildingId: 5, building: 'Building 500' },
		{ id: 8, ref: '2026-97', lines: 2, waiting: 2, received: today, buildingId: 0, building: '' }
	];
	var rows = api.unpackChoices( waiting, 5 );
	check( 'Tank 521 (Building 500): 2026-98 first, then the order with no building, the Building 600 order last', '2026-98,2026-97,2026-99' === rows.map( function ( r ) { return r.order.ref; } ).join( ',' ), rows );
	check( '…the two that may go in this tank carry it; the other does not', true === rows[ 0 ].withTank && true === rows[ 1 ].withTank && false === rows[ 2 ].withTank, rows );
	check( '…the other is marked with its building', '' === rows[ 0 ].note && 'Building 600 — not this tank\'s building' === rows[ 2 ].note, rows );
	rows = api.unpackChoices( waiting, 0 );
	check( 'no tank (the picker): the list as it was, newest first, none marked', '2026-99,2026-98,2026-97' === rows.map( function ( r ) { return r.order.ref; } ).join( ',' ) && rows.every( function ( r ) { return '' === r.note && ! r.withTank; } ), rows );
	rows = api.unpackChoices( waiting, 0, true );
	check( 'a scanned tank with no building (a Spa tank outside the layout\'s buildings, a temporary tank): every order carries it, none marked, as sameBuilding() says', '2026-99,2026-98,2026-97' === rows.map( function ( r ) { return r.order.ref; } ).join( ',' ) && rows.every( function ( r ) { return '' === r.note && r.withTank; } ), rows );
	check( '…the tank screen tells unpackChoices() a tank was scanned', /root\.fhUnpack\.unpackChoices\(list, tankNumber && tank\(\) \? tank\(\)\.buildingId : 0, !!\(tankNumber && tank\(\)\)\)/.test( desk ), '' );
	check( 'the tank screen lists through unpackChoices(); the Arrival band and the voice chip take the tank only through tankFor()', /root\.fhUnpack\.unpackChoices\(list, /.test( desk ) && /href: unpackHref\(o\.id, row\.withTank \? tankNumber : 0\)/.test( desk ) && ( desk.match( /tankFor\(/g ) || [] ).length >= 4 && ! /tank\(\) && isSpaTank\(tank\(\)\.number\) \? tank\(\)\.number : 0/.test( desk ), '' );
	var srcU = fs.readFileSync( require( 'path' ).join( __dirname, '..', 'js', 'front-desk-unpack.js' ), 'utf8' );
	check( 'an order of another building never takes the scanned tank by itself (pageTank())', /if \(tk && u\.screen && u\.screen\.order && !sameBuilding\(state\.screen\.tank\.buildingId, u\.screen\.order\.buildingId\)\) \{\s*return 0;/.test( srcU ) );
	check( 'sameBuilding(): same, or either has none', api.sameBuilding( 5, 5 ) && api.sameBuilding( 0, 6 ) && api.sameBuilding( 5, 0 ) && ! api.sameBuilding( 5, 6 ) );

	kit = mount( makeKit( today ) );
	kit.state.screen.spaTanks = [ { number: 521, count: 0, empty: true, buildingId: 5, label: 'Building 500' }, { number: 611, count: 0, empty: true, buildingId: 6, label: 'Building 600' } ];
	kit.state.screen.tank = { number: 611, area: 'spa', buildingId: 6 };
	sc = screen( [ line( 1, 1 ) ], { nothingIn: false, buildingId: 5, building: 'Building 500' } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ) } ); } );
	kit.answer( function () { return Promise.resolve( { unpack: JSON.parse( JSON.stringify( sc ) ), read: { intent: 'bag', line_id: 1, qty: 2, parts: [], needs: [], heard: 'received 2 purple firefish', split: null } } ); } );
	kit.screens.readText( '7', 'received 2 purple firefish' );
	await settle();
	await settle();
	all = walk( kit.app ).map( text ).join( ' | ' );
	check( 'opened from Tank 611 (Building 600) for an order of Building 500: Tank 611 is not taken — the line\'s offered tank, and the order named', 'bag' === kit.state.view && -1 === all.indexOf( 'tank you scanned' ) && -1 !== all.indexOf( 'into Tank 513' ) && -1 !== all.indexOf( 'Fish order 2026-98 · Received 12-14-26' ), all );

	var lnB = line( 1, 1 );
	d  = api.bagDraft( { intent: 'bag', line_id: 1, qty: 1, parts: [], heard: 'received 1 purple firefish' }, lnB, 521 );
	rb = api.bagReadback( d, lnB, { order: Object.assign( {}, o, { nothingIn: false, received: today, ref: '2026-99', buildingId: 6, building: 'Building 600' } ), today: today, usDate: us, tanks: [ { number: 521, buildingId: 5, label: 'Building 500', empty: true, count: 0 } ] } );
	words = rb.lines.map( function ( l ) { return l.text; } );
	check( 'every bag\'s read-back names the order: "Fish order 2026-99 · Received 12-18-26"', -1 !== words.indexOf( 'Fish order 2026-99 · Received 12-18-26' ), words );
	check( '…and a tank in another building is a warning: "Tank 521 is in Building 500. Fish order 2026-99 is for Building 600."', rb.lines.some( function ( l ) { return 'Tank 521 is in Building 500. Fish order 2026-99 is for Building 600.' === l.text && l.warn; } ), words );
	rb = api.bagReadback( d, lnB, { order: Object.assign( {}, o, { nothingIn: false, buildingId: 5, building: 'Building 500' } ), today: today, usDate: us, tanks: [ { number: 521, buildingId: 5, label: 'Building 500', empty: true, count: 0 } ] } );
	words = rb.lines.map( function ( l ) { return l.text; } );
	check( 'the order\'s own building: no building warning; the order named with its Received day', ! words.some( function ( t ) { return /is for Building/.test( t ); } ) && -1 !== words.indexOf( 'Fish order 2026-98 · Received 12-14-26' ), words );

	var lnIn = line( 1, 1, { tank: 521, state: 'in', in: 2, firstBag: false, live: 2 } );
	d  = api.bagDraft( { intent: 'bag', line_id: 1, qty: 1, parts: [] }, lnIn, 522 );
	rb = api.bagReadback( d, lnIn, { order: Object.assign( {}, o, { nothingIn: false } ), today: today, usDate: us } );
	check( 'a later bag of a line in Tank 521, scanned at 522: a warning that it starts a second group (review should)', rb.lines.some( function ( l ) { return 'Tank 522 — the tank you scanned. This line\'s fish are in Tank 521: this bag starts a group of its own in 522. Tap 521 if not.' === l.text && l.warn; } ), rb.lines );

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( '  FAIL the test itself: ' + ( e && e.stack ) );
	process.exit( 1 );
} );
