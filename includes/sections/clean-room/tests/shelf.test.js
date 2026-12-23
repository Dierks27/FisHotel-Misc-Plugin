/**
 * On the shelf (0.46.40), the scripts:
 *
 *   - the phone (js/front-desk.js, on the stand-in DOM of
 *     tests/missed-phone.test.js): nothing at all while nothing is
 *     counted; then the one reminder line on the day's list, under the red
 *     box, "On the shelf" with one line per item at its foot, and "23
 *     tests left" under the Copper screen's box — words of the server,
 *     nothing to press;
 *   - the desk (js/temp-tanks-admin.js): what Log dose, Done and a press
 *     on the panel post, and when Done logs the amount instead of ticking.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/shelf.test.js
 */
'use strict';

var path = require( 'path' );
var fs   = require( 'fs' );
var file = path.join( __dirname, '..', 'js', 'front-desk.js' );
var desk = require( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ) );

var failures = 0;
var checks   = 0;

function check( label, condition, detail ) {
	checks++;
	if ( condition ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( undefined !== detail ? '\n       ' + JSON.stringify( detail ) : '' ) );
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

function screen( shelf, missed ) {
	var list = {
		date: '2026-12-07', left: 3, total: 4, all_done: false, flags: [], fast: null,
		blocks: [ { type: 'system', building_id: 5, number: 500, title: 'Spa · Building 500', gallons: 205, schedule: 'Owner', day_text: 'day 7', tanks: 1, left: 3, items: [], copper: { value: null }, fast: null } ]
	};
	if ( missed ) {
		list.missed = { count: 1, title: 'Missed — each one needs an answer (1)', lead: '', countText: '1 missed', units: [], items: [ { id: 'x', sig: 'y', water: 'b5', kind: 'copper_test', text: 'Building 500 · No copper reading on 12-06-26.', offers: [] } ], answered: [] };
	}
	var tank = {
		id: 18, number: 511, title: 'Tank 511', areaLabel: 'Spa', building: 'Building 500', buildingId: 5, isSpa: true, sizeLabel: '40G', gallons: 40, sharesWith: [ 512 ],
		system: { gallons: 205, label: '', schedule: 'Owner' }, occupants: [], todo: [], fast: null, copper: null, url: '#511'
	};
	var out = { today: '2026-12-07', tablesOk: true, tank: tank, grid: [], spaTanks: [], recent: [], sizes: [], picks: { suppliers: [], origins: [] }, medications: [], todoList: list, temp: null, settings: { voiceEnabled: false, copperFloor: 2.25, copperTarget: 2.5, undoSeconds: 8, undoWindow: 600 } };
	if ( shelf ) {
		out.shelf = shelf;
	}
	return out;
}

var SHELF = {
	title: 'On the shelf',
	red: 'Time to order: copper tests (2 left), <b>Test</b> med (4.1 g left).',
	quiet: 'Ordered: Testaway (5 g left) 12-18-26.',
	items: [ { text: 'Copper tests: 2 left', red: true }, { text: 'Testaway: 5 g left', red: false } ],
	copper_tests: { text: '2 tests left', red: true }
};

console.log( '1. The phone: nothing counted, nothing shown' );
var p = start( { screen: screen( null ), search: '?list=1' } );
check( 'the day list: no line, no part', 0 === byClass( p.app, 'fh-fd-shelf-line' ).length && 0 === byClass( p.app, 'fh-fd-shelf' ).length && byClass( p.app, 'fh-fd-todo-block' ).length > 0 );
var plain = p.app.textContent;

console.log( '2. The phone: the day list' );
p = start( { screen: screen( SHELF ), search: '?list=1' } );
var line = byClass( p.app, 'fh-fd-shelf-line' );
check( 'one line: what to order (strong, red), what is ordered (quiet)', 1 === line.length && SHELF.red + ' ' + SHELF.quiet === line[0].textContent && 1 === tags( line[0], 'strong' ).length && SHELF.red + ' ' === tags( line[0], 'strong' )[0].textContent, line[0] && line[0].textContent );
check( '…text, never markup', 0 === tags( line[0], 'b' ).length );
var part = byClass( p.app, 'fh-fd-shelf' );
check( 'at the foot, "On the shelf": one line per item, the low one red', 1 === part.length && 'On the shelf' === tags( part[0], 'h2' )[0].textContent && 2 === tags( part[0], 'li' ).length && 'is-red' === tags( part[0], 'li' )[0].className && 'Testaway: 5 g left' === tags( part[0], 'li' )[1].textContent );
check( '…nothing to press in it: the numbers are changed on the desk', 0 === tags( part[0], 'button' ).length && 0 === tags( part[0], 'input' ).length );
check( 'the rest of the list as without it', plain === p.app.textContent.replace( line[0].textContent, '' ).replace( part[0].textContent, '' ) );
p = start( { screen: screen( Object.assign( {}, SHELF, { red: '', quiet: '' } ) ), search: '?list=1' } );
check( 'nothing low: no line, the part stays', 0 === byClass( p.app, 'fh-fd-shelf-line' ).length && 1 === byClass( p.app, 'fh-fd-shelf' ).length );
p = start( { screen: screen( SHELF, true ), search: '?list=1' } );
var words = p.app.textContent;
check( 'what was missed in quarantine stays first', words.indexOf( 'Missed —' ) > -1 && words.indexOf( 'Missed —' ) < words.indexOf( 'Time to order' ) );

console.log( '3. The phone: the Copper screen' );
function copper( shelf ) {
	var page   = start( { screen: screen( shelf ) } );
	var button = find( page.body, function ( n ) { return 'button' === n.tag && 0 === n.textContent.indexOf( 'Copper' ); } )[0];
	click( button );
	return page;
}
p = copper( SHELF );
var left = byClass( p.app, 'fh-fd-tests-left' );
check( 'under the box: "2 tests left", red', 1 === left.length && '2 tests left' === left[0].textContent && has( left[0], 'is-red' ) && 1 === tags( p.app, 'input' ).length );
p = copper( null );
check( '…not counted: the screen as it was', 0 === byClass( p.app, 'fh-fd-tests-left' ).length && 1 === tags( p.app, 'input' ).length );

console.log( '4. The desk: what Log dose posts, and when Done logs the amount' );
var attrs = { 'data-scope': 'system', 'data-building': '5', 'data-tank': '0', 'data-key': 'metronidazole', 'data-label': 'Metronidazole' };
function attr( name ) {
	return attrs[ name ];
}
function box( value, more ) {
	return Object.assign( { med: 'metro', value: value, suggested: '5.1', unit: 'g', seen: '' }, more || {} );
}
var post = desk.amountFields( attr, [ box( ' 7 ' ), box( '0.1', { med: 'testaway', suggested: '0.1', seen: '2026-12-04 15:00:00' } ) ], '' );
check( 'the place, the step, every amount, what each suggested and what the page knew', JSON.stringify( { act: 'todo_amount', scope: 'system', building: '5', tank: '0', key: 'metronidazole', label: 'Metronidazole', amounts: { metro: '7', testaway: '0.1' }, shown: { metro: '5.1 g', testaway: '0.1 g' }, seen: { metro: '', testaway: '2026-12-04 15:00:00' } } ) === JSON.stringify( post ), post );
check( '…with the answer to the question only when there was one', undefined === post.sure && 'metro=9' === desk.amountFields( attr, [ box( '9' ) ], 'metro=9' ).sure );
check( '…no suggestion (gallons not known): the unit alone', 'g' === desk.amountFields( attr, [ box( '5', { suggested: '' } ) ], '' ).shown.metro );
[ [ '5.1', false ], [ ' 5.10 ', false ], [ '7', true ], [ '', true ], [ 'abc', true ], [ '5.11', true ] ].forEach( function ( c ) {
	check( 'the box says "' + c[0] + '": Done ' + ( c[1] ? 'logs the amount' : 'ticks, as always' ), c[1] === desk.amountChanged( [ box( c[0] ) ] ) );
} );
check( 'an empty box that suggested nothing: Done ticks', false === desk.amountChanged( [ box( '', { suggested: '' } ) ] ) );
check( 'no box on the line: Done ticks', false === desk.amountChanged( [] ) );
check( 'one of several changed: Done logs them', true === desk.amountChanged( [ box( '5.1' ), box( '0.2', { suggested: '0.1' } ) ] ) );
post = desk.shelfFields( function ( name ) { return { 'data-verb': 'count', 'data-item': '', 'data-rev': '0' }[ name ]; }, { item: 'med:metro', qty: ' 43.2 ', unit: 'g' } );
check( 'a press on the panel: what, which, how much, from which page', JSON.stringify( { act: 'todo_shelf', verb: 'count', item: 'med:metro', rev: '0', qty: '43.2', unit: 'g' } ) === JSON.stringify( post ), post );
var src = fs.readFileSync( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ), 'utf8' );
check( 'Done asks the boxes of its own line first', -1 !== src.indexOf( "if ($amount.length && !$button.hasClass('fh-cr-todo-tank') && amountChanged(boxesOf($amount))) {" ) );
var sayAt = src.indexOf( 'function say($status, ok, message) {' );
check( 'a press that is refused takes the answer of the press before off the page', sayAt > -1 && src.slice( sayAt, src.indexOf( 'function post(' ) ).indexOf( "$('.fh-cr-flash').remove();" ) > -1 );

console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
process.exit( failures ? 1 : 0 );
