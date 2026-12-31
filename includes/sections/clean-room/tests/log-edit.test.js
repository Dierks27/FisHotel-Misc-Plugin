/**
 * A dose or reading on the day it was done, an entry corrected (0.46.44) —
 * the two scripts:
 *   - the desk (js/temp-tanks-admin.js): what "Done on another day?", the
 *     reading box and the folded line post, what a change of an entry
 *     posts, and the button that says the day;
 *   - the phone (js/front-desk.js), run against the stand-in DOM of
 *     tests/missed-phone.test.js: the quiet line under an open dose, its
 *     boxes in place, a question that goes through on the second press,
 *     the foot of a block with today's entries, the sheet "Edit this
 *     entry" with its question before a removal, and an answer that says
 *     the page was out of date.
 *
 * Every word and number of the list is the server's (log-late-test.php,
 * log-edit-test.php). Invented data only.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/log-edit.test.js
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

var tick = function () { return new Promise( function ( done ) { setImmediate( done ); } ); };

/* ------------------------------------------------------------------ */
console.log( '1. The desk: what is posted' );
delete global.window;
var desk = require( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ) );
var at   = { 'data-what': 'line', 'data-scope': 'system', 'data-building': '5', 'data-tank': '0', 'data-water': 'b5', 'data-key': 'testmed 2' };
var attr = function ( name ) { return at[ name ]; };
var us   = function ( ymd ) { return ymd.slice( 5 ) + '-' + ymd.slice( 2, 4 ); };
check( 'a line: its water, its key, the day, each medication with amount and unit', JSON.stringify( { act: 'log_late', what: 'line', scope: 'system', building: '5', tank: '0', water: 'b5', day: '2026-12-29', key: 'testmed 2', amounts: { a: '2', b: '1' }, units: { a: 'g', b: 'ml' } } ) === JSON.stringify( desk.lateFields( attr, { day: '2026-12-29', boxes: [ { med: 'a', value: ' 2 ', unit: 'g' }, { med: 'b', value: '1', unit: 'ml' } ] }, '' ) ) );
at['data-what'] = 'reading';
var got = desk.lateFields( attr, { day: '2026-12-29', boxes: [ { med: '', value: '2.4', unit: '' } ] }, 'abc' );
check( 'a reading: its value; and what was asked about', 'reading' === got.what && '2.4' === got.value && undefined === got.amount && undefined === got.key && 'abc' === got.sure, JSON.stringify( got ) );
at['data-what'] = 'pick';
got = desk.lateFields( attr, { day: '2026-12-29', what: 'med:metro', boxes: [ { value: '5', unit: 'g' } ] }, '' );
check( 'the folded line: what is picked', 'med:metro' === got.what && '5' === got.amount && 'g' === got.unit && undefined === got.value, JSON.stringify( got ) );
got = desk.lateFields( attr, { day: '', what: 'reading', boxes: [ { value: '2', unit: 'g' } ] }, '' );
check( '…a copper reading there has no unit; no day is said as none', '2' === got.value && undefined === got.unit && '' === got.day, JSON.stringify( got ) );
check( 'the foot says it is the foot, a reading box does not', '1' === got.foot );
got = desk.lateFields( attr, { day: '2026-12-29', what: 'step:water, then: more', boxes: [ { value: '2', unit: '' } ] }, '' );
check( '…a line of the schedule: its key, no amount', 'step' === got.what && 'water, then: more' === got.key && undefined === got.amount && undefined === got.value, JSON.stringify( got ) );
at  = { 'data-id': '7', 'data-sig': 'aaaaaaaaaaaa', 'data-from': 'todo', 'data-water': 'b5', 'data-show': '', 'data-lp': '2' };
got = desk.logFields( attr, { day: '2026-12-29', amount: '2', unit: 'g' }, 'log_edit' );
check( 'a change of an entry: which, how the page showed it, its fields, where to go back to', JSON.stringify( { act: 'log_edit', id: '7', sig: 'aaaaaaaaaaaa', from: 'todo', water: 'b5', lp: '2', day: '2026-12-29', amount: '2', unit: 'g' } ) === JSON.stringify( got ), JSON.stringify( got ) );
check( 'the button says the day; with none, a line', 'Log dose for 12-29-26' === desk.lateSay( 'Log dose for %s', '2026-12-29', us ) && 'Log dose for …' === desk.lateSay( 'Log dose for %s', '', us ) );
var src = require( 'fs' ).readFileSync( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ), 'utf8' );
check( 'while a press is saved the block takes no other', -1 !== src.indexOf( "$form.closest('.fh-cr-todo-block').find('button, input, select')" ) );

/* ------------------------------------------------------------------ */
console.log( '2. The phone' );
var LATE = { water: 'b5', scope: 'system', building: 5, tank: 0, min: '2026-11-30', max: '2026-12-29', day: '2026-12-29', reading_day: '2026-12-25', steps: [ { key: 'water, then: more', label: 'Water, then: more' } ] };
function entry( more ) {
	return Object.assign( { id: 41, sig: 'bbbbbbbbbbbb', at: '09:14', text: 'Testmed 2 g', kind: 'dose', day: '2026-12-30', min: '2026-11-30', max: '2026-12-30', amount: '2', unit: 'g', units: [ 'mg', 'g' ], value: '', note: '', hint: '', ask: 'Did this never happen? Testmed 2 g of 12-30-26, Building 500.' }, more || {} );
}
function screen( more ) {
	var block = {
		type: 'system', building_id: 5, number: 500, title: 'Spa · Building 500', gallons: 205, schedule: '14 Day CM', day_text: 'day 15', tanks: 1, left: 1, copper: { value: null }, fast: null,
		items: [ { key: 'testmed 2', label: 'Testmed 2', kind: 'dose', done: false, scope: 'system', building_id: 5, tank: 0, dose: '', medication: '', note: 'Dose 2 of 2', for: '', another: { day: '2026-12-29', boxes: [ { med: 'testmed', name: '', amount: '1.9', unit: 'g', units: [] } ] } } ],
		late: LATE, logged: [ entry() ]
	};
	var list = { date: '2026-12-30', left: 1, total: 1, all_done: false, flags: [], fast: null, blocks: [ Object.assign( block, more || {} ) ], late_meds: [ { key: 'metro', label: 'Metronidazole', unit: 'g', units: [ 'mg', 'g' ] } ] };
	var tank = {
		id: 18, number: 511, title: 'Tank 511', areaLabel: 'Spa', building: 'Building 500', buildingId: 5, isSpa: true, sizeLabel: '40G', gallons: 40, sharesWith: [ 512 ],
		system: { gallons: 205, label: '', schedule: '14 Day CM' }, occupants: [], todo: [], fast: null, copper: null, url: '#511', late: LATE
	};
	return { today: '2026-12-30', tablesOk: true, grid: [], spaTanks: [], recent: [], sizes: [], medications: [], todoList: list, settings: { autoConfirmSeconds: 4, voiceEnabled: false, undoSeconds: 10, copperFloor: 2.25, copperTarget: 2.5 }, tank: tank };
}
function button( node, words ) {
	return tags( node, 'button' ).filter( function ( b ) { return 0 === b.textContent.indexOf( words ); } )[0] || null;
}
function byId( page, id ) {
	return find( page.body, function ( n ) { return n.attrs.id === id; } )[0] || null;
}
var last = function () { return params( posts[ posts.length - 1 ] ); };

( async function () {
	var page = start( { screen: screen(), search: '?list=1' } );
	var line = byClass( page.app, 'fh-fd-todo-line' )[0];
	check( 'an open dose line has the quiet line under it, closed', !! button( line, 'Done on another day? ▸' ) && 0 === tags( line, 'input' ).length );
	click( button( line, 'Done on another day?' ) );
	line = byClass( page.app, 'fh-fd-todo-line' )[0];
	var day = tags( line, 'input' )[0];
	check( 'opened in place: a native day box with its days, the amount, and the button says the day', 'date' === day.attrs.type && '2026-12-29' === day.value && '2026-11-30' === day.attrs.min && '2026-12-29' === day.attrs.max && '1.9' === tags( line, 'input' )[1].value && !! button( line, 'Log dose for 12-29-26' ), line.textContent );
	type( day, '2026-12-28' );
	check( 'another day: the button follows', !! button( line, 'Log dose for 12-28-26' ) );
	type( tags( line, 'input' )[1], '2' );
	var config = { screen: screen(), search: '?list=1', answer: { success: false, data: { message: 'Testmed 2 g is logged for 12-28-26 in Building 500 already. Press again to log a second dose of that day.', ask: 'cafecafecafe', screen: screen() } } };
	page = start( config );
	click( button( page.app, 'Done on another day?' ) );
	type( tags( page.app, 'input' )[0], '2026-12-28' );
	type( tags( page.app, 'input' )[1], '2' );
	click( button( page.app, 'Log dose for 12-28-26' ) );
	await tick();
	check( 'what is posted: the act, the water, the day, the medication — never the page\'s own tank as the place', 'log_late' === last().act && 'line' === last().what && 'b5' === last().water && '5' === last().building && '0' === last().late_tank && '511' === last().tank && '2026-12-28' === last().day && 'testmed 2' === last().key && '2' === last()['amounts[testmed]'] && 'g' === last()['units[testmed]'] && undefined === last().sure, JSON.stringify( last() ) );
	check( 'a long answer is on more than one line, so its end is read', has( byClass( page.body, 'fh-fd-status' )[0], 'is-long' ) && has( byClass( page.body, 'fh-fd-status' )[0], 'is-error' ) );
	check( 'a question: said, what was typed stays', -1 !== page.said.textContent.indexOf( 'is logged for 12-28-26' ) && '2' === tags( page.app, 'input' )[1].value );
	config.answer = { success: true, data: { message: 'Logged for 12-28-26: Testmed 2 g (entered 12-30-26).', screen: screen() } };
	click( button( page.app, 'Log dose for 12-28-26' ) );
	await tick();
	check( 'the same press again says it was asked', 'cafecafecafe' === last().sure );
	check( 'the answer too', has( byClass( page.body, 'fh-fd-status' )[0], 'is-long' ) && has( byClass( page.body, 'fh-fd-status' )[0], 'is-ok' ) );
	check( 'saved: closed, forgotten, and the answer said', 0 === tags( byClass( page.app, 'fh-fd-todo-line' )[0], 'input' ).length && -1 !== page.said.textContent.indexOf( 'Logged for 12-28-26' ) );
	click( button( page.app, 'Done on another day?' ) );
	check( '…opened again it is as the list offers it', '2026-12-29' === tags( page.app, 'input' )[0].value && '1.9' === tags( page.app, 'input' )[1].value );

	// The foot of a block.
	page = start( { screen: screen(), search: '?list=1' } );
	check( 'the foot is closed: no entry shown', !! button( page.app, 'Log a dose or reading from an earlier day ▸' ) && -1 === page.app.textContent.indexOf( 'Logged in this water today' ) );
	click( button( page.app, 'Log a dose or reading from an earlier day' ) );
	var foot = byClass( page.app, 'fh-fd-late--foot' )[0];
	check( 'open: what, day, how much, today\'s entries', -1 !== foot.textContent.indexOf( 'Copper reading' ) && !! button( foot, 'Log it for 12-29-26' ) && -1 !== foot.textContent.indexOf( '09:14  Testmed 2 g' ), foot.textContent );
	check( 'a copper reading has no unit', 1 === tags( foot, 'select' ).length );
	type( tags( foot, 'select' )[0], 'med:metro' );
	foot = byClass( page.app, 'fh-fd-late--foot' )[0];
	check( 'a medication has its own', 2 === tags( foot, 'select' ).length );
	type( tags( foot, 'input' )[1], '5.1' );
	click( button( foot, 'Log it for 12-29-26' ) );
	check( 'posted as that medication', 'med:metro' === last().what && '5.1' === last().amount && 'g' === last().unit, JSON.stringify( last() ) );

	type( tags( byClass( page.app, 'fh-fd-late--foot' )[0], 'select' )[0], 'step:water, then: more' );
	foot = byClass( page.app, 'fh-fd-late--foot' )[0];
	check( 'a line of the schedule: a day, no amount', 1 === tags( foot, 'input' ).length && 1 === tags( foot, 'select' ).length );
	page = start( { screen: screen(), search: '?list=1' } );
	click( button( page.app, 'Log a dose or reading from an earlier day' ) );
	type( tags( byClass( page.app, 'fh-fd-late--foot' )[0], 'select' )[0], 'step:water, then: more' );
	click( button( page.app, 'Log it for 12-29-26' ) );
	check( 'posted by its key', 'step' === last().what && 'water, then: more' === last().key && undefined === last().amount, JSON.stringify( last() ) );

	// An entry of today.
	config = { screen: screen(), search: '?list=1', answer: { success: false, data: { message: 'This entry was changed since this page was opened. Nothing was changed now. Here it is as it stands.', reload: true, screen: screen( { logged: [ entry( { amount: '3', text: 'Testmed 3 g', sig: 'cccccccccccc' } ) ] } ) } } };
	page   = start( config );
	click( button( page.app, 'Log a dose or reading from an earlier day' ) );
	click( button( page.app, 'Edit' ) );
	check( 'its sheet: day, amount, unit, and no removal by one tap', -1 !== page.app.textContent.indexOf( 'Edit this entry' ) && '2026-12-30' === byId( page, 'fh-fd-entry-day' ).value && '2' === byId( page, 'fh-fd-entry-amount' ).value && !! button( page.app, 'It never happened — remove' ) );
	type( byId( page, 'fh-fd-entry-day' ), '2026-12-29' );
	click( button( page.body, 'Save' ) );
	await tick();
	check( 'posted with how the page showed it', 'log_edit' === last().act && '41' === last().id && 'bbbbbbbbbbbb' === last().sig && '2026-12-29' === last().day && '2' === last().amount && 'g' === last().unit, JSON.stringify( last() ) );
	check( 'changed by somebody else since: said, and the sheet shows it as it stands', '3' === byId( page, 'fh-fd-entry-amount' ).value && '2026-12-30' === byId( page, 'fh-fd-entry-day' ).value && -1 !== page.said.textContent.indexOf( 'Here it is as it stands' ) );
	click( button( page.app, 'It never happened — remove' ) );
	check( 'the question first', -1 !== page.app.textContent.indexOf( 'Did this never happen? Testmed 2 g of 12-30-26, Building 500.' ) );
	var before = posts.length;
	click( button( page.body, 'No, keep it' ) );
	check( 'No: nothing is posted, the sheet again', before === posts.length && -1 !== page.app.textContent.indexOf( 'Edit this entry' ) );
	click( button( page.app, 'It never happened — remove' ) );
	config.answer = { success: true, data: { message: 'Removed: Testmed 3 g of 12-30-26. You can put it back in History.', screen: screen( { logged: [ entry( { kind: 'removed', text: 'Removed: Testmed 3 g', sig: 'dddddddddddd' } ) ] } ) } };
	click( button( page.body, 'Yes, remove it' ) );
	await tick();
	check( 'Yes: removed by the entry as it stands now, back on the list', 'log_remove' === last().act && 'cccccccccccc' === last().sig && -1 !== page.app.textContent.indexOf( 'Spa · Building 500' ), JSON.stringify( last() ) );
	click( button( page.app, 'Log a dose or reading from an earlier day' ) );
	check( 'a removed one: Put back, no Edit', !! button( page.app, 'Put back' ) && ! button( page.app, 'Edit' ) );
	click( button( page.app, 'Put back' ) );
	check( 'posted', 'log_back' === last().act && 'dddddddddddd' === last().sig, JSON.stringify( last() ) );

	// The Copper screen, a block with nothing of it, an older server.
	page = start( { screen: screen() } );
	click( button( page.body, 'Copper' ) );
	check( 'the Copper screen has it too, closed', !! button( page.app, 'Tested on another day? ▸' ) );
	click( button( page.app, 'Tested on another day?' ) );
	check( 'the day whose reading is missing first', !! button( page.app, 'Log reading for 12-25-26' ), page.app.textContent );
	var none = screen( { late: undefined, logged: undefined } );
	delete none.todoList.blocks[0].items[0].another;
	delete none.tank.late;
	page = start( { screen: none, search: '?list=1' } );
	check( 'a list without the new keys: no new line at all', 0 === byClass( page.app, 'fh-fd-late' ).length );

	console.log( '' );
	console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
	process.exit( failures ? 1 : 0 );
}() ).catch( function ( err ) {
	console.log( err );
	process.exit( 1 );
} );
