/**
 * Missed steps (0.46.39), step 7 — the phone (js/front-desk.js), run
 * against the stand-in DOM of tests/front-desk-feeding.test.js:
 *
 *   - the day's list: the red box first, with the desk's title, lead,
 *     lines and answers; " · 2 missed" after the count, on the list and
 *     on the picker's Today entry; the answers of the last days grey,
 *     each with Take back; on a day with nothing missed none of it;
 *   - an answer that asks for nothing is sent on the tap; one that asks
 *     for a day, an amount, a reading or a reason opens its boxes in
 *     place (a native date box held to its days, labels a screen reader
 *     reads), says what is missing without sending anything, and sends
 *     the act `missed` with only what it asks for;
 *   - a tank whose water has an open line: the red strip under its
 *     title, which opens the day's list;
 *   - missedPost() and missedHeadline(), the pure helpers.
 *
 * The lines and the answers are the server's (missed-phone-test.php):
 * the page only shows what it is handed. Every fish, name and number
 * below is invented.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/missed-phone.test.js
 */
'use strict';

var path = require( 'path' );
var file = path.join( __dirname, '..', 'js', 'front-desk.js' );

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

/* ------------------------------------------------------------------ */
/*  A stand-in DOM: just what front-desk.js touches                     */
/* ------------------------------------------------------------------ */

function El( tag ) {
	this.tag        = tag;
	this.children   = [];
	this.attrs      = {};
	this.listeners  = {};
	this.className  = '';
	this.style      = { setProperty: function () {} };
	this.value      = '';
	this.hidden     = false;
	this.disabled   = false;
	this.parentNode = null;
	this._text      = '';
}
Object.defineProperty( El.prototype, 'textContent', {
	get: function () {
		if ( '#text' === this.tag || ! this.children.length ) {
			return this._text;
		}
		return this.children.map( function ( c ) { return c.textContent; } ).join( '' );
	},
	set: function ( value ) {
		this.children = [];
		this._text    = String( value );
	}
} );
Object.defineProperty( El.prototype, 'firstChild', { get: function () { return this.children[0] || null; } } );
Object.defineProperty( El.prototype, 'nextSibling', {
	get: function () {
		var all = this.parentNode ? this.parentNode.children : [];
		return all[ all.indexOf( this ) + 1 ] || null;
	}
} );
El.prototype.appendChild = function ( child ) {
	return this.insertBefore( child, null );
};
El.prototype.insertBefore = function ( child, before ) {
	if ( child.parentNode ) {
		child.parentNode.removeChild( child );
	}
	child.parentNode = this;
	var at = before ? this.children.indexOf( before ) : -1;
	if ( at < 0 ) {
		this.children.push( child );
	} else {
		this.children.splice( at, 0, child );
	}
	return child;
};
El.prototype.removeChild = function ( child ) {
	var i = this.children.indexOf( child );
	if ( i >= 0 ) {
		this.children.splice( i, 1 );
		child.parentNode = null;
	}
	return child;
};
El.prototype.setAttribute = function ( key, value ) {
	this.attrs[ key ] = value;
	if ( 'value' === key ) {
		this.value = value;
	}
};
El.prototype.addEventListener = function ( type, fn ) {
	( this.listeners[ type ] = this.listeners[ type ] || [] ).push( fn );
};
El.prototype.focus = function () {};
El.prototype.querySelectorAll = function ( selector ) {
	var cls = String( selector ).replace( /^\./, '' );
	return find( this, function ( n ) { return has( n, cls ); } );
};
El.prototype.getBoundingClientRect = function () {
	return { height: 0 };
};

function has( node, cls ) {
	return -1 !== ( ' ' + node.className + ' ' ).indexOf( ' ' + cls + ' ' );
}

function find( node, test, out ) {
	out = out || [];
	if ( ! node || ! node.children ) {
		return out;
	}
	if ( test( node ) ) {
		out.push( node );
	}
	node.children.forEach( function ( c ) { find( c, test, out ); } );
	return out;
}

function byClass( node, cls ) {
	return find( node, function ( n ) { return has( n, cls ); } );
}

/* Timers never run here: nothing below waits for one. */
global.setTimeout    = function () { return 0; };
global.setInterval   = function () { return 0; };
global.clearTimeout  = function () {};
global.clearInterval = function () {};

/*
 * Start the app on a fresh page. config: screen, search (the address's
 * query — "?list=1" opens the day's list), stripOpen (whether the Today
 * strip was left open).
 */
function start( config ) {
	var body = new El( 'body' );
	var app  = new El( 'div' );
	var bar  = new El( 'div' );
	var line = new El( 'div' );
	var said = new El( 'span' );

	app.attrs.id   = 'fh-fd-app';
	bar.className  = 'fh-fd-bar';
	line.className = 'fh-fd-status';
	line.attrs.id  = 'fh-fd-status';
	said.className = 'fh-fd-status__said';
	said.attrs.id  = 'fh-fd-said';
	body.appendChild( app );
	body.appendChild( bar );
	bar.appendChild( line );
	line.appendChild( said );

	global.window   = global;
	global.document = {
		createElement: function ( tag ) { return new El( tag ); },
		createTextNode: function ( text ) { var n = new El( '#text' ); n._text = String( text ); return n; },
		getElementById: function ( id ) { return find( body, function ( n ) { return n.attrs.id === id; } )[0] || null; },
		querySelector: function ( selector ) { return find( body, function ( n ) { return '.' + n.className === selector; } )[0] || null; },
		addEventListener: function () {},
		body: body
	};
	global.sessionStorage   = { getItem: function () { return config.stripOpen ? '1' : '0'; }, setItem: function () {} };
	global.scrollTo         = function () {};
	global.pageYOffset      = 0;
	global.location         = { href: '', search: config.search || '', reload: function () {} };
	global.addEventListener = function () {};
	global.fetch            = function ( url, opts ) { posts.push( String( opts && opts.body || '' ) ); return config.answer ? Promise.resolve( { status: 200, json: function () { return Promise.resolve( config.answer ); } } ) : new Promise( function () {} ); };
	delete global.ResizeObserver;
	delete global.SpeechRecognition;
	delete global.webkitSpeechRecognition;
	global.fhFrontDesk = { ajaxUrl: '/ajax', nonce: 'n', screen: config.screen, baseUrl: '#', boardUrl: '#board', view: '', i18n: {} };

	delete require.cache[ require.resolve( file ) ];
	require( file );

	return { app: app, body: body, said: said };
}


var posts = [];

function params( body ) {
	var out = {};
	String( body ).split( '&' ).forEach( function ( pair ) {
		var at = pair.indexOf( '=' );
		if ( at > 0 ) {
			out[ decodeURIComponent( pair.slice( 0, at ).replace( /\+/g, ' ' ) ) ] = decodeURIComponent( pair.slice( at + 1 ).replace( /\+/g, ' ' ) );
		}
	} );
	return out;
}

function click( node ) {
	( node.listeners.click || [] ).forEach( function ( fn ) { fn( { target: node, preventDefault: function () {} } ); } );
}

function type( node, value ) {
	node.value = value;
	( node.listeners.input || [] ).concat( node.listeners.change || [] ).forEach( function ( fn ) { fn( { target: node } ); } );
}

function tags( node, tag ) {
	return find( node, function ( n ) { return tag === n.tag; } );
}

var RUN  = 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds; the doses after it move one day later.';
var TEST = 'Building 500 · No copper reading on 12-05-26.';
var STRIPTEXT = 'Missed in this water: Metronidazole (12-06-26) · copper reading (12-05-26) — answer on To do';

function missed( withItems, withAnswers ) {
	var out = {
		count: withItems ? 2 : 0,
		title: 'Missed — each one needs an answer (2)',
		lead: 'Nothing here moves by itself. History keeps every answer.',
		countText: '2 missed',
		units: [ 'ml', 'g', 'mg', 'tsp' ],
		items: withItems ? [
			{ id: 'b5|course:metro|2026-12-06', sig: 'aaaaaaaaaaaa', water: 'b5', kind: 'run', text: RUN, offers: [
				{ verb: 'done', label: 'It was done on 12-06-26 — log it now', date: null, amount: { med: 'metro', unit: 'g' }, value: false, reason: false },
				{ verb: 'skip', label: 'Not done', date: null, amount: null, value: false, reason: true }
			] },
			{ id: 'b5|copper test|2026-12-05', sig: 'bbbbbbbbbbbb', water: 'b5', kind: 'copper_test', text: TEST, offers: [
				{ verb: 'done', label: 'It was done on 12-05-26 — log it now', date: null, amount: null, value: true, reason: false },
				{ verb: 'late', label: 'Done late, on this day', date: { min: '2026-12-06', max: '2026-12-07', value: '2026-12-07' }, amount: null, value: false, reason: false },
				{ verb: 'skip', label: 'Not done', date: null, amount: null, value: false, reason: true }
			] }
		] : [],
		answered: withAnswers ? [ { id: 77, text: 'Not done: kit empty (Copper test, due 12-04-26)', day: '12-07-26' } ] : []
	};
	return out;
}

function screen( m, stripText ) {
	var list = {
		date: '2026-12-07', left: 3, total: 4, all_done: false, flags: [], fast: null,
		blocks: [ { type: 'system', building_id: 5, number: 500, title: 'Spa · Building 500', gallons: 205, schedule: '14 Day CM', day_text: 'day 7', tanks: 1, left: 3, items: [], copper: { value: null }, fast: null } ]
	};
	if ( m ) {
		list.missed = m;
	}
	var tank = {
		id: 18, number: 511, title: 'Tank 511', areaLabel: 'Spa', building: 'Building 500', buildingId: 5, isSpa: true, sizeLabel: '40G', gallons: 40, sharesWith: [ 512 ],
		system: { gallons: 205, label: '', schedule: '14 Day CM' }, occupants: [], todo: [], fast: null, copper: null, url: '#511'
	};
	if ( stripText ) {
		tank.missed = stripText;
	}
	return {
		today: '2026-12-07', tablesOk: true,
		grid: [ { area: 'spa', label: 'Spa', buildings: [ { id: 5, number: 500, label: 'Building 500', status: 'active', inQt: 1, tanks: [ { id: 18, number: 511, level: 1, sizeLabel: '40G', empty: true, count: 0, current: true, url: '#511' } ] } ] } ],
		spaTanks: [], recent: [], sizes: [], medications: [], todoList: list,
		settings: { autoConfirmSeconds: 4, voiceEnabled: false, undoSeconds: 10, copperFloor: 2.25, copperTarget: 2.5 },
		tank: tank
	};
}

function box( page ) {
	return byClass( page.app, 'fh-fd-missed' )[0] || null;
}

function answerButton( page, line, label ) {
	return byClass( byClass( box( page ), 'fh-fd-missed__item' )[ line ], 'fh-fd-missed__answer' ).filter( function ( b ) { return b.textContent === label; } )[0] || null;
}

/* ------------------------------------------------------------------ */
console.log( '1. The pure helpers' );
var H = require( file );
check( 'missedHeadline(): " · 2 missed"', ' · 2 missed' === H.missedHeadline( { missed: missed( true ) } ) );
check( '…nothing missed, or no box: ""', '' === H.missedHeadline( { missed: missed( false, true ) } ) && '' === H.missedHeadline( {} ) && '' === H.missedHeadline( null ) );
var item = missed( true ).items[1];
var got  = H.missedPost( item, item.offers[2], { reason: '  kit empty ' } );
check( '"Not done": the act, the answer, the line, its fingerprint and the reason — nothing else', JSON.stringify( { act: 'missed', verb: 'skip', id: 'b5|copper test|2026-12-05', sig: 'bbbbbbbbbbbb', via: 'qr', reason: 'kit empty' } ) === JSON.stringify( got.fields ), JSON.stringify( got ) );
check( '…a reason of two letters is refused, with the desk\'s words', 'Why was it not done? A few words.' === H.missedPost( item, item.offers[2], { reason: 'no' } ).error );
got = H.missedPost( item, item.offers[1], {} );
check( '"Done late": the day it offers is sent when none is picked', '2026-12-07' === got.fields.date, JSON.stringify( got ) );
check( 'a one-day range is named alone: "Pick 12-07-26." (round 2)', 'Pick 12-07-26.' === H.missedPost( item, { verb: 'late', date: { min: '2026-12-07', max: '2026-12-07', value: '2026-12-07' } }, { date: '2026-12-05' } ).error, H.missedPost( item, { verb: 'late', date: { min: '2026-12-07', max: '2026-12-07', value: '2026-12-07' } }, { date: '2026-12-05' } ).error );
check( '…a day before its first is refused: "Pick a day between 12-06-26 and 12-07-26."', 'Pick a day between 12-06-26 and 12-07-26.' === H.missedPost( item, item.offers[1], { date: '2026-12-05' } ).error, H.missedPost( item, item.offers[1], { date: '2026-12-05' } ).error );
check( '…and a day after today', !! H.missedPost( item, item.offers[1], { date: '2026-12-08' } ).error );
check( 'a reading: needed, 0 to 10', !! H.missedPost( item, item.offers[0], {} ).error && !! H.missedPost( item, item.offers[0], { value: '11' } ).error && '2.31' === H.missedPost( item, item.offers[0], { value: '2.31' } ).fields.value );
var run = missed( true ).items[0];
check( 'an amount: needed, above 0, with its unit', !! H.missedPost( run, run.offers[0], {} ).error && !! H.missedPost( run, run.offers[0], { amount: '0' } ).error && 'g' === H.missedPost( run, run.offers[0], { amount: '5.1' } ).fields.unit );
var optional = { verb: 'qt_on', label: 'x', date: { min: '2026-12-02', max: '2026-12-06', value: '2026-12-06' }, amount: { med: 'copper', unit: 'ml', optional: true }, value: false, reason: false };
check( 'an amount that is only needed when none is logged: left empty, nothing sent for it', undefined === H.missedPost( run, optional, {} ).fields.amount && '34' === H.missedPost( run, optional, { amount: '34' } ).fields.amount );
// Round 3: a line id is unique on the screen — a copper start names its first group — and is posted as it is.
var held = { id: 'b5|copper start|2026-12-01|42', sig: 'cccccccccccc', water: 'b5', kind: 'copper_start', text: 'x', offers: [ { verb: 'qt_today', label: 'x', date: null, amount: null, value: false, reason: false } ] };
check( 'a copper-start line of round 3: its id posted as it is', 'b5|copper start|2026-12-01|42' === H.missedPost( held, held.offers[0], {} ).fields.id && 'qt_today' === H.missedPost( held, held.offers[0], {} ).fields.verb, JSON.stringify( H.missedPost( held, held.offers[0], {} ) ) );

/* ------------------------------------------------------------------ */
console.log( '2. The day\'s list: the red box first' );
posts = [];
var page = start( { screen: screen( missed( true, true ) ), search: '?list=1' } );
var b    = box( page );
check( 'the box is there, first under the heading', b && page.app.children[1] === b, b ? '' : 'no box' );
check( '…a section a screen reader announces, named by its title', b && 'section' === b.tag && 'alert' === b.attrs.role && 'fh-fd-missed-title' === b.attrs['aria-labelledby'] && 'fh-fd-missed' === b.attrs.id );
check( '…the desk\'s title and lead', 'Missed — each one needs an answer (2)' === byClass( b, 'fh-fd-missed__title' )[0].textContent && 'Nothing here moves by itself. History keeps every answer.' === byClass( b, 'fh-fd-missed__lead' )[0].textContent );
check( '…the lines in the server\'s words and order', JSON.stringify( [ RUN, TEST ] ) === JSON.stringify( byClass( b, 'fh-fd-missed__text' ).map( function ( n ) { return n.textContent; } ) ) );
check( '…each with its answers as buttons', JSON.stringify( [ 'It was done on 12-05-26 — log it now', 'Done late, on this day', 'Not done' ] ) === JSON.stringify( byClass( byClass( b, 'fh-fd-missed__item' )[1], 'fh-fd-missed__answer' ).map( function ( n ) { return n.textContent; } ) ) );
check( 'the heading says " · 2 missed" after the count', 0 === page.app.children[0].textContent.indexOf( 'Today3 things left to do · 2 missed · 12-07-26' ), page.app.children[0].textContent );
check( 'the answers of the last days stand below, with Take back', 1 === byClass( b, 'fh-fd-missed__done' ).length && 0 === byClass( b, 'fh-fd-missed__done' )[0].textContent.indexOf( 'Not done: kit empty (Copper test, due 12-04-26) (12-07-26)' ) );
click( byClass( b, 'fh-fd-missed__off' )[0] );
var sent = params( posts[ posts.length - 1 ] );
check( '…Take back sends the act missed, verb off, and the answer\'s row', 'fishotel_cleanroom_act' === sent.action && 'missed' === sent.act && 'off' === sent.verb && '77' === sent.row, JSON.stringify( sent ) );

console.log( '3. An answer that asks for something opens its boxes in place' );
posts = [];
page  = start( { screen: screen( missed( true ) ), search: '?list=1' } );
click( answerButton( page, 1, 'Done late, on this day' ) );
var form = byClass( box( page ), 'fh-fd-missed__form' )[0];
check( 'the boxes open in the line, no request yet', form && 0 === posts.length );
var dateBox = tags( form, 'input' ).filter( function ( n ) { return 'date' === n.attrs.type; } )[0];
check( '…a native date box held to its days, the day it offers filled in', dateBox && '2026-12-06' === dateBox.attrs.min && '2026-12-07' === dateBox.attrs.max && '2026-12-07' === dateBox.value );
check( '…with a label a screen reader reads', dateBox && tags( form, 'label' ).some( function ( l ) { return l.attrs['for'] === dateBox.attrs.id && 'Day' === l.textContent; } ) );
check( '…the group is named by the answer', 'group' === form.attrs.role && 'Done late, on this day' === form.attrs['aria-label'] );
type( dateBox, '2026-12-05' );
click( byClass( form, 'fh-fd-missed__save' )[0] );
check( 'a day out of range: said, nothing sent', 0 === posts.length && 'Pick a day between 12-06-26 and 12-07-26.' === page.said.textContent, page.said.textContent );
type( dateBox, '2026-12-06' );
click( byClass( form, 'fh-fd-missed__save' )[0] );
sent = params( posts[0] || '' );
check( 'a day in range: the act missed with the line, its fingerprint and the day', 'missed' === sent.act && 'late' === sent.verb && 'b5|copper test|2026-12-05' === sent.id && 'bbbbbbbbbbbb' === sent.sig && '2026-12-06' === sent.date && undefined === sent.reason, JSON.stringify( sent ) );

posts = [];
page  = start( { screen: screen( missed( true ) ), search: '?list=1' } );
click( answerButton( page, 0, 'Not done' ) );
form = byClass( box( page ), 'fh-fd-missed__form' )[0];
var reasonBox = tags( form, 'input' ).filter( function ( n ) { return 'text' === n.attrs.type; } )[0];
check( '"Not done" opens a reason box (3 to 200 characters, labelled)', reasonBox && '3' === reasonBox.attrs.minlength && '200' === reasonBox.attrs.maxlength && tags( form, 'label' ).some( function ( l ) { return l.attrs['for'] === reasonBox.attrs.id && 'Why it was not done' === l.textContent; } ) );
click( byClass( form, 'fh-fd-missed__save' )[0] );
check( '…no reason: "Why was it not done? A few words.", nothing sent', 0 === posts.length && 'Why was it not done? A few words.' === page.said.textContent, page.said.textContent );
type( reasonBox, 'pump was down' );
click( byClass( form, 'fh-fd-missed__cancel' )[0] );
check( 'Cancel closes the boxes, nothing sent', 0 === byClass( box( page ), 'fh-fd-missed__form' ).length && 0 === posts.length );
click( answerButton( page, 0, 'Not done' ) );
form = byClass( box( page ), 'fh-fd-missed__form' )[0];
reasonBox = tags( form, 'input' ).filter( function ( n ) { return 'text' === n.attrs.type; } )[0];
check( '…opened again, what was typed is still there', reasonBox && 'pump was down' === reasonBox.value );
click( answerButton( page, 0, 'It was done on 12-06-26 — log it now' ) );
form = byClass( box( page ), 'fh-fd-missed__form' )[0];
var amountBox = tags( form, 'input' ).filter( function ( n ) { return 'number' === n.attrs.type; } )[0];
var unitBox   = tags( form, 'select' )[0];
check( 'one answer open at a time: "log it now" opens an amount and its unit (g chosen)', 1 === byClass( box( page ), 'fh-fd-missed__form' ).length && amountBox && unitBox && 'Unit' === unitBox.attrs['aria-label'] && tags( unitBox, 'option' ).some( function ( o ) { return 'g' === o.attrs.value && 'selected' === o.attrs.selected; } ) );
type( amountBox, '5.1' );
click( byClass( form, 'fh-fd-missed__save' )[0] );
sent = params( posts[0] || '' );
check( '…sends the amount and its unit', 'done' === sent.verb && '5.1' === sent.amount && 'g' === sent.unit && 'b5|course:metro|2026-12-06' === sent.id, JSON.stringify( sent ) );

console.log( '4. A tank whose water has an open line' );
page = start( { screen: screen( missed( true ), STRIPTEXT ) } );
var strip = byClass( page.app, 'fh-fd-missed-strip' )[0];
check( 'the red strip under the title, in the server\'s words', strip && page.app.children[1] === strip && STRIPTEXT + ' ▸' === strip.textContent && 'button' === strip.tag );
click( strip );
check( '…a tap opens the day\'s list at the red box', box( page ) && 'fh-fd-missed' === box( page ).attrs.id );
page = start( { screen: screen( null ) } );
check( 'a tank with nothing missed: no strip', 0 === byClass( page.app, 'fh-fd-missed-strip' ).length );

console.log( '5. Nothing missed' );
page = start( { screen: screen( null ), search: '?list=1' } );
check( 'no box, and the heading as before', null === box( page ) && 0 === page.app.children[0].textContent.indexOf( 'Today3 things left to do · 12-07-26' ), page.app.children[0].textContent );
page = start( { screen: screen( missed( false, true ) ), search: '?list=1' } );
b = box( page );
check( 'only answers of the last days: a grey section, not an alert, no title, Take back', b && has( b, 'fh-fd-missed--quiet' ) && undefined === b.attrs.role && 0 === byClass( b, 'fh-fd-missed__title' ).length && 1 === byClass( b, 'fh-fd-missed__off' ).length );
check( '…and the heading as before', 0 === page.app.children[0].textContent.indexOf( 'Today3 things left to do · 12-07-26' ) );

console.log( '6. Not checked for missed steps (0.46.39.1): one line per fish order and reason' );
var LINE45 = 'Fish order TEST-C · 45 groups · put in on 12-18-26 (dated 12-09-26) into Building 500, where fish order TEST-A was already in quarantine (QT start 12-11-26)';
var LINE1  = 'Test Damsel · came into Building 500 on 12-16-26, where Test Goby was already in quarantine (QT start 12-10-26)';
var FISH   = [ 'Test Angel × 9 groups', 'Test Blenny × 9 groups', 'Test Chromis × 9 groups', 'Test Damsel × 9 groups', 'Test Wrasse × 9 groups' ];
var scr    = screen( null );
scr.todoList.not_checked_text = 'Not checked for missed steps: ' + LINE45 + '; ' + LINE1 + '. Count their doses by hand.';
scr.todoList.not_checked = { head: 'Not checked for missed steps:', lines: [ { text: LINE45, more: 'Show the 45 groups', fish: FISH }, { text: LINE1, more: '', fish: [ 'Test Damsel' ] } ], foot: 'Count their doses by hand.' };
page = start( { screen: scr, search: '?list=1' } );
var nc = byClass( page.app, 'fh-fd-missed-unchecked' );
check( 'one quiet block, not a red box', 1 === nc.length && 'div' === nc[0].tag && null === box( page ) && undefined === nc[0].attrs.role );
var lis = nc.length ? byClass( nc[0], 'fh-fd-missed-unchecked__lines' )[0].children : [];
check( '…its opening words, then one line per fish order and reason (two lines for 46 groups)', 'Not checked for missed steps:' === byClass( nc[0], 'fh-fd-missed-unchecked__head' )[0].textContent && 2 === lis.length && 0 === lis[0].textContent.indexOf( LINE45 ) && LINE1 === lis[1].textContent, lis.map( function ( l ) { return l.textContent; } ).join( ' | ' ) );
var det = tags( nc[0], 'details' );
check( '…under the line of 45 groups a native details, closed, "Show the 45 groups"', 1 === det.length && det[0].parentNode === lis[0] && undefined === det[0].attrs.open && ! det[0].open && 'Show the 45 groups' === tags( det[0], 'summary' )[0].textContent );
check( '…the fish by name with how many groups', JSON.stringify( FISH ) === JSON.stringify( tags( tags( det[0], 'ul' )[0], 'li' ).map( function ( n ) { return n.textContent; } ) ) );
check( '…"Count their doses by hand." once, at the end', 1 === byClass( nc[0], 'fh-fd-missed-unchecked__foot' ).length && 'Count their doses by hand.' === nc[0].children[ nc[0].children.length - 1 ].textContent && 1 === nc[0].textContent.split( 'Count their doses by hand.' ).length - 1 );
check( '…the long text is not printed beside it', -1 === page.app.textContent.indexOf( 'Count their doses by hand.Not checked' ) && 1 === page.app.textContent.split( 'Not checked for missed steps:' ).length - 1 );
scr = screen( null );
scr.todoList.not_checked = { head: 'Not checked for missed steps:', lines: [ { text: 'Fish order <b>X</b> · <script>y</script>', more: 'Show the 2 groups', fish: [ '<i>Test</i> × 2 groups' ] } ], foot: 'Count their doses by hand.' };
page = start( { screen: scr, search: '?list=1' } );
nc   = byClass( page.app, 'fh-fd-missed-unchecked' );
check( 'words are text, never markup', nc.length && 0 === tags( nc[0], 'b' ).length + tags( nc[0], 'script' ).length + tags( nc[0], 'i' ).length && -1 !== nc[0].textContent.indexOf( '<script>y</script>' ) );
scr = screen( null );
scr.todoList.not_checked_text = 'Not checked for missed steps: ' + LINE1 + '. Count their doses by hand.';
page = start( { screen: scr, search: '?list=1' } );
nc   = byClass( page.app, 'fh-fd-missed-unchecked' );
check( 'a list with only the text key (an older server): one paragraph, as before', 1 === nc.length && 'p' === nc[0].tag && scr.todoList.not_checked_text === nc[0].textContent );
page = start( { screen: screen( null ), search: '?list=1' } );
check( 'nobody listed: no block', 0 === byClass( page.app, 'fh-fd-missed-unchecked' ).length );

console.log( '' );
console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
