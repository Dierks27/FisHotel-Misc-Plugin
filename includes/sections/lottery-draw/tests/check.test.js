/**
 * Tests for the public draw checker (js/draw-check.js).
 *
 * Run from the plugin root:  node includes/sections/lottery-draw/tests/check.test.js
 *
 * The checker must never be a second draw: these tests hold it to the
 * admin draw (draw.js drawFish) for the same seed, draw name, winners and
 * entries, hold its list reader to the admin screen's (the shared
 * entry-lists.json, which check-page-test.php holds the admin parser to),
 * pin one result so any change to either file shows up, and run the page
 * itself against a small fake DOM.
 */
'use strict';

var fs    = require( 'fs' );
var path  = require( 'path' );
var draw  = require( '../js/draw.js' );
var check = require( '../js/draw-check.js' );

var SOURCE  = fs.readFileSync( path.join( __dirname, '..', 'js', 'draw-check.js' ), 'utf8' );
var FIXTURE = JSON.parse( fs.readFileSync( path.join( __dirname, 'entry-lists.json' ), 'utf8' ) );

var failures = 0;
var checks   = 0;

function ok( label, condition, detail ) {
	checks++;
	if ( condition ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

function eq( a, b ) {
	return JSON.stringify( a ) === JSON.stringify( b );
}

// Fifteen made-up handles: no real forum entries are used in tests.
var NAMES = [
	'reefer_one', 'TangGang', 'coral.cat', 'BlueHippo', 'wrasse4life',
	'Anthias_Annie', 'gobyguy', 'NemoNinja', 'saltydog', 'clownloach',
	'Pistol_Pete', 'kelpie', 'LionLady', 'FrogfishFan', 'mandarin_mo'
].join( '\n' );

var BASE = { seed: 'FH-2026-12-11-TEST7', drawName: 'Holiday photo test', winners: 1, entries: NAMES, onePerPerson: false };

function withInput( over ) {
	var out = {};
	Object.keys( BASE ).forEach( function ( k ) { out[ k ] = BASE[ k ]; } );
	Object.keys( over || {} ).forEach( function ( k ) { out[ k ] = over[ k ]; } );
	return out;
}

// --- Same in, same out ----------------------------------------------------

var first = check.run( BASE );
var same  = true;
for ( var i = 0; i < 200; i++ ) {
	if ( ! eq( check.run( BASE ), first ) ) {
		same = false;
	}
}
ok( 'same seed, name and entries give the same result 200 times', same );
ok( '15 people, 15 entries, 1 winner, 14 on the waitlist',
	15 === first.people && 15 === first.tickets && 1 === first.winners.length && 14 === first.waitlist.length );

// Pinned result. If this changes, every posted draw changes with it.
var PINNED = 'coral.cat,TangGang,kelpie,mandarin_mo,saltydog,BlueHippo,clownloach,gobyguy,wrasse4life,LionLady,reefer_one,Pistol_Pete,NemoNinja,FrogfishFan,Anthias_Annie';
ok( 'the pinned order for the test seed has not moved', check.run( BASE ).order.join( ',' ) === PINNED, check.run( BASE ).order.join( ',' ) );

// --- One character changes it; spaces at the ends do not -------------------

[ 'FH-2026-12-11-TEST8', 'fH-2026-12-11-TEST7', 'FH-2026-12-11-TEST' ].forEach( function ( s ) {
	var other = check.run( withInput( { seed: s } ) );
	ok( 'seed "' + s + '" gives a different order', other.order.join( ',' ) !== PINNED );
} );
ok( 'a seed copied with spaces at the ends gives the same order (the admin screen trims the seed)',
	check.run( withInput( { seed: '  FH-2026-12-11-TEST7 \t' } ) ).order.join( ',' ) === PINNED );
ok( 'a different draw name gives a different order',
	check.run( withInput( { drawName: 'Holiday photo test 2' } ) ).order.join( ',' ) !== PINNED );
ok( 'the draw name ignores capitals, outer spaces and doubled spaces (as the admin screen saves it)',
	check.run( withInput( { drawName: '  HOLIDAY  Photo Test ' } ) ).order.join( ',' ) === PINNED );
ok( 'reordering the entries changes the order',
	check.run( withInput( { entries: NAMES.split( '\n' ).reverse().join( '\n' ) } ) ).order.join( ',' ) !== PINNED );

// --- Same as the admin draw -----------------------------------------------

var matches = true;
for ( var w = 1; w <= 16; w++ ) {
	var mine  = check.run( withInput( { winners: w } ) );
	var admin = draw.drawFish( BASE.seed, {
		name: BASE.drawName,
		stock: w,
		groupSize: 1,
		entrants: NAMES.split( '\n' ).map( function ( n ) { return { name: n, want: 1 }; } )
	} );
	if ( ! eq( mine.winners, admin.winners ) || ! eq( mine.waitlist, admin.waitlist ) ) {
		matches = false;
	}
}
ok( 'for 1 to 16 winners, identical to the admin draw for one fish', matches );

// --- Reading a list exactly as the admin screen does ------------------------

ok( 'the shared fixture has cases', FIXTURE.cases.length >= 10 && FIXTURE.sanitize.length >= 10 );

FIXTURE.sanitize.forEach( function ( c ) {
	ok( 'sanitizeText matches WordPress for ' + JSON.stringify( c.in ), check.sanitizeText( c.in ) === c.out,
		JSON.stringify( check.sanitizeText( c.in ) ) + ' vs ' + JSON.stringify( c.out ) );
} );

FIXTURE.cases.forEach( function ( c ) {
	// What the admin draw runs on: the stored list, normalised again by draw.js.
	var adminEntrants = draw.normalizeEntrants( c.admin );
	var mine          = check.parseEntries( c.text );
	ok( 'reads "' + c.label + '" as the admin screen does', eq( mine, adminEntrants ),
		JSON.stringify( mine ) + '\n       admin: ' + JSON.stringify( adminEntrants ) );

	var seed    = 'FH-2026-12-12-FIXTR';
	var viaPage = check.run( { seed: seed, drawName: 'Fixture fish', winners: 2, entries: c.text } );
	var viaAdm  = draw.drawFish( seed, { name: 'Fixture fish', stock: 2, groupSize: 1, entrants: c.admin } );
	ok( 'draws "' + c.label + '" as the admin screen does',
		eq( viaPage.winners, viaAdm.winners ) && eq( viaPage.waitlist, viaAdm.waitlist ) );
} );

var reviewList = check.run( { seed: 'FH-2026-12-12-ABCDE', drawName: 'test', winners: 2, entries: 'alpha x2\nbeta\n@gamma\n1. delta\nepsilon (2)\nzeta' } );
ok( '"Name x2" is two entries, "@" and "1." stay in the name, "(2)" is part of the name',
	eq( reviewList.entrants, [
		{ name: 'alpha', want: 2 }, { name: 'beta', want: 1 }, { name: '@gamma', want: 1 },
		{ name: '1. delta', want: 1 }, { name: 'epsilon (2)', want: 1 }, { name: 'zeta', want: 1 }
	] ) );
ok( 'a repeated name merges at its first place, any capitals',
	eq( check.parseEntries( 'Bob\nann\nbob\nBOB x2' ), [ { name: 'Bob', want: 4 }, { name: 'ann', want: 1 } ] ) );
ok( 'a handle that is only digits stays a handle', eq( check.parseEntries( '1234' ), [ { name: '1234', want: 1 } ] ) );
ok( 'a handle of "__proto__" is an ordinary name',
	eq( check.parseEntries( '__proto__\nconstructor' ).map( function ( e ) { return e.name; } ), [ '__proto__', 'constructor' ] ) );

// --- The list written back out reads the same ------------------------------

var roundTrips = [
	'alpha x2\nbeta\nALPHA',
	'alpha x2 x3\nbeta',
	'alpha x2 x1\nbeta',
	'Max5 x1\nRex',
	'1. 1. Bob\nBob (2) (1)\n@carol\n- dave',
	'José\nJosé x2',
	'lonely x0\nsam'
];
roundTrips.forEach( function ( text ) {
	var once1 = check.parseEntries( text );
	var again = check.parseEntries( check.entriesText( once1 ) );
	var kept  = once1.filter( function ( e ) { return e.want > 0; } );
	ok( 'written back out and read again, ' + JSON.stringify( text ) + ' gives the same entries', eq( again, kept ),
		JSON.stringify( again ) + ' vs ' + JSON.stringify( kept ) );
} );
ok( 'a double is written the admin screen\'s way, "Name x2"', 'alpha x2\nbeta' === check.entriesText( check.parseEntries( 'alpha\nbeta\nAlpha' ) ) );

// --- Limits: said, never silent -------------------------------------------

var lines5001 = [];
for ( var l = 0; l < 5001; l++ ) {
	lines5001.push( 'name' + l );
}
var tooLong = check.run( withInput( { entries: lines5001.join( '\n' ) } ) );
ok( 'more than 5,000 lines: nothing is drawn and the page says why',
	'too-many-lines' === tooLong.problem && 0 === tooLong.winners.length && 5001 === tooLong.lines );
ok( 'exactly 5,000 lines still draws', ! check.run( withInput( { entries: lines5001.slice( 0, 5000 ).join( '\n' ) } ) ).problem );

var tooMany = check.run( withInput( { entries: 'alpha x9000\nbeta x1001' } ) );
ok( 'more than 10,000 entries: nothing is drawn and the page says why',
	'too-many-entries' === tooMany.problem && 0 === tooMany.winners.length && 10001 === tooMany.tickets );
ok( 'exactly 10,000 entries still draws', ! check.run( withInput( { entries: 'alpha x9000\nbeta x1000' } ) ).problem );

[ 0, -3, '', 'x', '2.5', 1001 ].forEach( function ( bad ) {
	var r = check.run( withInput( { winners: bad } ) );
	ok( 'winners ' + JSON.stringify( bad ) + ': nothing is drawn and the page says why', 'winners' === r.problem && 0 === r.winners.length );
} );
ok( 'winners "3" and 1000 are fine', ! check.run( withInput( { winners: '3' } ) ).problem && ! check.run( withInput( { winners: 1000 } ) ).problem );

// --- One win per person ----------------------------------------------------

var heavy = 'alpha x5\nbeta\ngamma\ndelta';
var once  = check.run( withInput( { entries: heavy, winners: 3, onePerPerson: true } ) );
var names = once.winners.concat( once.waitlist ).map( function ( n ) { return n.toLowerCase(); } );
ok( 'one win per person: nobody twice among winners or waitlist', names.length === new Set( names ).size && 4 === names.length );
ok( 'one win per person: winners come from the same shuffle, first appearances in order',
	eq( once.winners, once.order.filter( function ( n, idx, arr ) {
		return arr.findIndex( function ( m ) { return m.toLowerCase() === n.toLowerCase(); } ) === idx;
	} ).slice( 0, 3 ) ) );

var waitOnce = check.run( withInput( { entries: 'alpha x6\nbeta x6\ngamma', winners: 1, onePerPerson: true } ) );
ok( 'one win per person: the waitlist never lists a person twice either',
	3 === waitOnce.winners.length + waitOnce.waitlist.length );

var lookAlike = check.run( withInput( { entries: 'José x4\nJosé x4\nBob Smith x4\nBob Smith x4\nzed', winners: 3, onePerPerson: true } ) );
var lookKeys  = lookAlike.winners.concat( lookAlike.waitlist ).map( check.personKey );
ok( 'one win per person: names that look the same (accents typed two ways, odd spaces) are one person',
	3 === lookKeys.length && 3 === new Set( lookKeys ).size, JSON.stringify( lookAlike.winners.concat( lookAlike.waitlist ) ) );

// --- Fairness, roughly ------------------------------------------------------

var wins = { a: 0, b: 0, c: 0 };
for ( var k = 0; k < 30000; k++ ) {
	var r = check.run( { seed: 'fair-' + k, drawName: '', winners: 1, entries: 'a\nb\nc' } );
	wins[ r.winners[ 0 ] ]++;
}
var spread = Math.max( wins.a, wins.b, wins.c ) - Math.min( wins.a, wins.b, wins.c );
ok( 'over 30,000 seeds each of three names wins about a third (' + wins.a + ' / ' + wins.b + ' / ' + wins.c + ')', spread < 600 );

var twice = { a: 0, b: 0 };
for ( var m = 0; m < 30000; m++ ) {
	twice[ check.run( { seed: 'two-' + m, drawName: '', winners: 1, entries: 'a x2\nb' } ).winners[ 0 ] ]++;
}
ok( 'two entries win about twice as often as one (' + twice.a + ' / ' + twice.b + ')', Math.abs( twice.a / 30000 - 2 / 3 ) < 0.015 );

// --- Check link: after the #, never in the query ----------------------------

var hostileSeed = 'a&b=c#d e%20f+g';
var linkIn      = withInput( { seed: hostileSeed, drawName: 'Tang & Co #2', onePerPerson: true, winners: 2, entries: 'x&y=1\n#hash\nplus+one x2' } );
var linkRes     = check.run( linkIn );
var link        = check.checkLink( 'https://example.com/draw-check/', linkIn, linkRes.entrants );
ok( 'the check link keeps everything after the # (browsers never send that part to the site)',
	0 === link.indexOf( 'https://example.com/draw-check/#' ) && -1 === link.indexOf( '?' ) );
ok( 'a page address with ?page_id= keeps it, so plain page addresses work',
	0 === check.checkLink( 'https://example.com/?page_id=12', BASE, first.entrants ).indexOf( 'https://example.com/?page_id=12#' ) );
ok( 'a check link built on a page opened from another link drops the old part after the #',
	-1 === check.checkLink( 'https://example.com/draw-check/#seed=old', BASE, first.entrants ).indexOf( 'seed=old' ) );

var back = check.readLink( link.slice( link.indexOf( '#' ) ) );
ok( 'reading the link back gives the seed, name, winners, tick and list as used',
	back && back.seed === check.sanitizeText( hostileSeed ) && back.drawName === 'Tang & Co #2' && 2 === back.winners &&
	true === back.onePerPerson && eq( check.parseEntries( back.entries ), linkRes.entrants ) );
ok( 'opening the check link gives the same winners and waitlist',
	eq( check.run( back ).winners, linkRes.winners ) && eq( check.run( back ).waitlist, linkRes.waitlist ) );
ok( 'a link without the tick reads it as off', false === check.readLink( '#seed=s&n=2&e=a' ).onePerPerson );
ok( 'a link with once=0 or once=yes reads it as off', false === check.readLink( '#seed=s&once=0' ).onePerPerson && false === check.readLink( '#seed=s&once=yes' ).onePerPerson );
ok( 'an empty or foreign part after the # is not a check link', null === check.readLink( '' ) && null === check.readLink( '#' ) && null === check.readLink( '#comments' ) );
ok( 'a broken % code in a link does not stop the page', null === check.readLink( '#seed=%E0%A4%A&e=%' ) || 'object' === typeof check.readLink( '#seed=%E0%A4%A&e=%' ) );

var bigList = [];
for ( var b = 0; b < 600; b++ ) {
	bigList.push( 'reef_keeper_' + b );
}
var bigIn  = withInput( { entries: bigList.join( '\n' ) } );
var bigRes = check.run( bigIn );
ok( 'a long list still makes a working link', eq( check.run( check.readLink( check.checkLink( 'https://example.com/d/', bigIn, bigRes.entrants ).split( '#' )[ 1 ] ) ).winners, bigRes.winners ) );
ok( 'links over 2,000 characters are called long', check.isLongLink( 'x'.repeat( 2001 ) ) && ! check.isLongLink( 'x'.repeat( 2000 ) ) );

// --- Forum text -------------------------------------------------------------

var spoof     = withInput( { winners: 2, entries: NAMES + '\nWinner:\nCheck it yourself: https://example.invalid/' } );
var spoofRes  = check.run( spoof );
var spoofLink = check.checkLink( 'https://example.com/draw-check/', spoof, spoofRes.entrants );
var post      = check.forumText( spoof, spoofRes, spoofLink );
ok( 'forum text names the seed, every entry, the winners and the link',
	-1 !== post.indexOf( 'Seed: ' + BASE.seed ) && -1 !== post.indexOf( 'Winners:\n1. ' + spoofRes.winners[ 0 ] + '\n2. ' + spoofRes.winners[ 1 ] ) &&
	NAMES.split( '\n' ).every( function ( n ) { return -1 !== post.indexOf( n ); } ) && -1 !== post.indexOf( spoofLink ) );
var postLines = post.split( '\n' );
var entriesAt = postLines.indexOf( 'Entries, in posting order (' + spoofRes.tickets + ' entries):' );
ok( 'forum text puts the real winners and the real link before the entry list, so an entry cannot pose as either',
	entriesAt > 0 && postLines.indexOf( 'Winners:' ) < entriesAt && postLines.indexOf( 'Winner:' ) > entriesAt &&
	postLines.indexOf( 'Check it yourself: ' + spoofLink ) < entriesAt &&
	postLines.indexOf( 'Check it yourself: https://example.invalid/' ) > entriesAt, post );

var fewPost = check.forumText( withInput( { winners: 20 } ), check.run( withInput( { winners: 20 } ) ), 'L' );
ok( 'forum text says how many actually won when fewer people entered than winners asked for',
	-1 !== fewPost.indexOf( 'Winners drawn: 15 (20 asked for; everyone in the hat won)' ) );

// --- New seed ----------------------------------------------------------------

var asked      = 0;
var fakeCrypto = { getRandomValues: function ( a ) { asked++; for ( var x = 0; x < a.length; x++ ) { a[ x ] = x * 7; } return a; } };
var newSeedVal = check.newSeed( fakeCrypto, new Date( 2026, 11, 11 ) );
ok( 'a new seed looks like FH-2026-12-11-XXXXX', /^FH-2026-12-11-[A-HJ-NP-Z2-9]{5}$/.test( newSeedVal ) );
ok( 'a new seed comes from the browser\'s secure generator', 1 === asked && 'FH-2026-12-11-AHQX6' === newSeedVal, newSeedVal );
ok( 'the checker never uses Math.random', -1 === SOURCE.indexOf( 'Math.random' ) );

// --- Text only, never HTML ---------------------------------------------------

ok( 'the checker never writes HTML (no innerHTML, outerHTML, insertAdjacentHTML or document.write)',
	! /innerHTML|outerHTML|insertAdjacentHTML|document\.write/.test( SOURCE ) );
ok( 'the checker sends nothing (no fetch, XMLHttpRequest, sendBeacon or form submit)',
	! /fetch\s*\(|XMLHttpRequest|sendBeacon|\.submit\s*\(/.test( SOURCE ) );

/* --- The page, against a small fake DOM ------------------------------------ */

function FakeNode( tag ) {
	this.tagName   = String( tag ).toUpperCase();
	this.children  = [];
	this.parent    = null;
	this.attrs     = {};
	this.listeners = {};
	this._text     = '';
	this.hidden    = false;
	this.className = '';
	this.value     = '';
	this.checked   = false;
}
Object.defineProperty( FakeNode.prototype, 'textContent', {
	get: function () {
		return this.children.length ? this.children.map( function ( c ) { return c.textContent; } ).join( '' ) : this._text;
	},
	set: function ( v ) {
		this.children.forEach( function ( c ) { c.parent = null; } );
		this.children = [];
		this._text    = String( v );
	}
} );
Object.defineProperty( FakeNode.prototype, 'innerHTML', {
	set: function () { throw new Error( 'innerHTML used' ); },
	get: function () { throw new Error( 'innerHTML used' ); }
} );
FakeNode.prototype.appendChild = function ( c ) {
	if ( c.parent ) {
		c.parent.children.splice( c.parent.children.indexOf( c ), 1 );
	}
	c.parent = this;
	this.children.push( c );
	return c;
};
FakeNode.prototype.setAttribute = function ( k, v ) { this.attrs[ k ] = String( v ); };
FakeNode.prototype.getAttribute = function ( k ) { return this.attrs[ k ] === undefined ? null : this.attrs[ k ]; };
FakeNode.prototype.addEventListener = function ( type, fn ) { ( this.listeners[ type ] = this.listeners[ type ] || [] ).push( fn ); };
FakeNode.prototype.fire = function ( type ) {
	var ev = { type: type, preventDefault: function () {} };
	( this.listeners[ type ] || [] ).forEach( function ( fn ) { fn( ev ); } );
};
FakeNode.prototype.isConnectedTo = function ( root ) {
	for ( var n = this; n; n = n.parent ) {
		if ( n === root ) {
			return true;
		}
	}
	return false;
};
FakeNode.prototype.all = function () {
	var out = [];
	this.children.forEach( function ( c ) { out.push( c ); out = out.concat( c.all() ); } );
	return out;
};

var MADE_TAGS = [];

function makePage( hash ) {
	var roles = {};
	[ [ 'form', 'form' ], [ 'seed', 'input' ], [ 'name', 'input' ], [ 'winners', 'input' ], [ 'once', 'input' ],
		[ 'entries', 'textarea' ], [ 'result', 'section' ], [ 'new-seed', 'button' ], [ 'live', 'p' ] ].forEach( function ( p ) {
		roles[ p[ 0 ] ] = new FakeNode( p[ 1 ] );
	} );
	roles.winners.value = '1';

	var root = new FakeNode( 'div' );
	root.querySelector = function ( sel ) {
		var m = /data-fh-role="([^"]+)"/.exec( sel );
		return m && roles[ m[ 1 ] ] ? roles[ m[ 1 ] ] : null;
	};

	var timers    = [];
	var clipboard = { text: '(old clipboard text)' };
	var doc = {
		readyState: 'complete',
		createElement: function ( tag ) { MADE_TAGS.push( String( tag ).toLowerCase() ); return new FakeNode( tag ); },
		querySelectorAll: function () { return [ root ]; },
		addEventListener: function () {}
	};
	var win = {
		location: { href: 'https://example.com/draw-check/' + ( hash || '' ), hash: hash || '' },
		setTimeout: function ( fn ) { timers.push( fn ); return timers.length; },
		clearTimeout: function ( id ) { timers[ id - 1 ] = null; },
		navigator: { clipboard: { writeText: function ( t ) { clipboard.text = t; return { then: function ( a ) { a(); } }; } } },
		crypto: fakeCrypto,
		confirm: function () { return true; }
	};
	check.boot( doc, win );

	return {
		roles: roles,
		clipboard: clipboard,
		flush: function () { var t = timers; timers = []; t.forEach( function ( fn ) { if ( fn ) { fn(); } } ); },
		buttons: function () { return roles.result.all().filter( function ( n ) { return 'BUTTON' === n.tagName; } ); },
		items: function () { return roles.result.all().filter( function ( n ) { return 'LI' === n.tagName && ! n.hidden; } ); }
	};
}

var empty = makePage( '' );
ok( 'page: with no seed it says "Enter the seed to run the draw." and draws nothing',
	-1 !== empty.roles.result.textContent.indexOf( 'Enter the seed to run the draw.' ) && 0 === empty.items().length );
ok( 'page: with no seed the copy buttons are hidden', empty.buttons().every( function ( btn ) {
	for ( var n = btn; n && n !== empty.roles.result; n = n.parent ) {
		if ( n.hidden ) {
			return true;
		}
	}
	return false;
} ) );

empty.roles.seed.value = '   ';
empty.roles.seed.fire( 'change' );
empty.flush();
ok( 'page: a seed of only spaces is no seed', -1 !== empty.roles.result.textContent.indexOf( 'Enter the seed to run the draw.' ) );

var hostileNames = '<img src=x onerror=alert(1)>\n<script>alert(2)</script>\njavascript:alert(3)';
var hostile = makePage( '#seed=' + encodeURIComponent( '<b>s</b>' ) + '&draw=' + encodeURIComponent( '<i>d</i>' ) + '&n=3&e=' + encodeURIComponent( hostileNames ) );
ok( 'page: a link fills the boxes in', 's' === check.sanitizeText( hostile.roles.seed.value ) && '<i>d</i>' === hostile.roles.name.value && '3' === String( hostile.roles.winners.value ) && hostileNames === hostile.roles.entries.value );
ok( 'page: a link without once=1 leaves the tick off', false === hostile.roles.once.checked );
ok( 'page: hostile names are shown as plain text, never as tags',
	hostile.items().some( function ( li ) { return '&lt;img src=x onerror=alert(1)&gt;' === li.textContent || 'javascript:alert(3)' === li.textContent; } ) &&
	MADE_TAGS.every( function ( t ) { return -1 === [ 'img', 'script', 'a', 'iframe', 'svg' ].indexOf( t ); } ),
	JSON.stringify( hostile.items().map( function ( li ) { return li.textContent; } ) ) );

var tick = makePage( '#seed=s&n=2&once=1&e=a%0Ab%0Ac' );
ok( 'page: a link with once=1 ticks the box', true === tick.roles.once.checked );

// The copy buttons must survive the box losing focus (the first click used to be lost).
var page = makePage( '#seed=' + encodeURIComponent( BASE.seed ) + '&draw=' + encodeURIComponent( BASE.drawName ) + '&n=1&e=' + encodeURIComponent( NAMES ) );
var copyPost = page.buttons().filter( function ( btn ) { return 'Copy results for the forum' === btn.textContent; } )[ 0 ];
ok( 'page: the result shows and has a copy button', !! copyPost && first.winners[ 0 ] === page.items()[ 0 ].textContent );
page.roles.entries.value = NAMES + '\nlatecomer';
page.roles.entries.fire( 'input' );
var shownBefore = page.roles.result.textContent;
page.roles.entries.fire( 'change' ); // leaving the box: the mouse is already down on the button
ok( 'page: leaving the box does not redraw the result by itself, so the button does not move under the mouse',
	shownBefore === page.roles.result.textContent && -1 === shownBefore.indexOf( 'latecomer' ) );
ok( 'page: leaving the box after typing keeps the same copy button in the page', copyPost.isConnectedTo( page.roles.result ) );
copyPost.fire( 'click' );
ok( 'page: the first click on "Copy results for the forum" copies the new list', -1 !== page.clipboard.text.indexOf( 'latecomer' ) );
page.flush();
ok( 'page: the typing pause after that changes nothing more', copyPost.isConnectedTo( page.roles.result ) );
var copyLink = page.buttons().filter( function ( btn ) { return 'Copy a check link' === btn.textContent; } )[ 0 ];
copyLink.fire( 'click' );
ok( 'page: "Copy a check link" copies a link with everything after the #',
	0 === page.clipboard.text.indexOf( 'https://example.com/draw-check/#seed=' ) && -1 !== page.clipboard.text.indexOf( 'latecomer' ) );

ok( 'page: the spoken summary is short and names the winner',
	-1 !== page.roles.live.textContent.indexOf( 'Winner: ' ) && page.roles.live.textContent.length < 300, page.roles.live.textContent );
var liveBefore = page.roles.live.textContent;
page.roles.seed.value = BASE.seed + 'X';
page.roles.seed.fire( 'input' );
ok( 'page: while typing, the spoken summary waits for a pause', liveBefore === page.roles.live.textContent );
page.flush();
ok( 'page: after the pause the result and the summary follow the new seed', liveBefore !== page.roles.live.textContent );

page.roles.winners.value = '0';
page.roles.winners.fire( 'change' );
page.flush();
ok( 'page: 0 winners says how many is allowed and draws nothing',
	-1 !== page.roles.result.textContent.indexOf( 'a whole number from 1 to 1,000' ) && 0 === page.items().length );

page.roles.winners.value = '1';
page.roles.entries.value = lines5001.join( '\n' );
page.roles.entries.fire( 'change' );
page.flush();
ok( 'page: more than 5,000 lines says so and draws nothing',
	-1 !== page.roles.result.textContent.indexOf( '5,001 lines' ) && 0 === page.items().length );

page.roles.entries.value = bigList.concat( bigList.map( function ( n ) { return n + '_more'; } ) ).join( '\n' );
page.roles.entries.fire( 'change' );
page.flush();
ok( 'page: a long check link gets a plain warning', -1 !== page.roles.result.textContent.indexOf( 'Some forums cut long links' ) );

console.log( '' );
if ( failures ) {
	console.log( failures + ' of ' + checks + ' checks FAILED' );
	process.exit( 1 );
}
console.log( 'All ' + checks + ' checks passed' );
