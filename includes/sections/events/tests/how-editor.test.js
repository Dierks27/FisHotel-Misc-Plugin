/**
 * How to enter on the owner's Contest details screen, as the PHP really
 * prints it (tests/fixtures/how-screen.php), with the real
 * core/js/event-admin.js and a stand-in for WordPress's editor:
 *   - once the editor is there, the plain box of the same field is turned
 *     off (a box that is off is not posted: without this, the server reads
 *     the plain box first and every word typed in the editor is lost)
 *   - the box gets is-rich (the plain box and its help line hide)
 *   - the label names the editor
 *   - the counter says how many letters, and past the most how many too
 *     many, in the sentences the server printed
 *   - a pasted page's big headings, table cells and quotes are made small
 *     headings and paragraphs before the editor reads the paste (else the
 *     editor drops those tags and their words run together)
 *   - a user who switched the visual editor off keeps the plain box on
 *
 * Run from the plugin root:  node includes/sections/events/tests/how-editor.test.js
 */
'use strict';

var path  = require( 'path' );
var child = require( 'child_process' );
var dom   = require( './dom-stub.js' );
var JS    = path.join( __dirname, '..', 'core', 'js', 'event-admin.js' );

var checks   = 0;
var failures = 0;
function ok( label, cond, detail ) {
	checks++;
	if ( cond ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? ' — ' + detail : '' ) );
}

var made = child.spawnSync( 'php', [ path.join( __dirname, 'fixtures', 'how-screen.php' ) ], { encoding: 'utf8', maxBuffer: 32 << 20 } );
if ( made.status !== 0 ) {
	console.log( 'FAIL the screen could not be made: ' + made.stderr + made.stdout );
	process.exit( 1 );
}
var F = JSON.parse( made.stdout );

/** The screen with the script run; `editor` stands for WordPress's editor (already started, as after its init). */
function screen( html, withEditor ) {
	var p = dom.makeDom( {} );
	p.html( html );
	p.window.document = p.document;
	var ed = null;
	if ( withEditor ) {
		// The editor's writing area: what the script reads of it (the stand-in page has no real one).
		var area  = p.document.getElementById( F.id );
		var attrs = {};
		var body  = {
			innerHTML: area ? area.value : '',
			setAttribute: function ( k, v ) { attrs[ k ] = String( v ); },
			getAttribute: function ( k ) { return Object.prototype.hasOwnProperty.call( attrs, k ) ? attrs[ k ] : null; }
		};
		ed = {
			id: F.id,
			handlers: {},
			on: function ( names, fn ) {
				names.split( ' ' ).forEach( function ( n ) {
					( ed.handlers[ n ] = ed.handlers[ n ] || [] ).push( fn );
				} );
			},
			fire: function ( n ) {
				( ed.handlers[ n ] || [] ).forEach( function ( fn ) {
					fn();
				} );
			},
			getBody: function () {
				return body;
			}
		};
		p.window.tinymce = { get: function ( id ) { return id === F.id ? ed : null; } };
	}
	p.eval( 'var document = window.document;' );
	p.load( JS );
	return { p: p, ed: ed };
}

console.log( '1. With the editor' );
var s     = screen( F.editor, true );
var doc   = s.p.document;
var plain = doc.querySelector( '[data-fhe-how-plain]' );
var box   = doc.querySelector( '[data-fhe-how]' );
var count = doc.querySelector( '[data-fhe-how-count]' );
var label = doc.querySelector( '[data-fhe-how-label]' );
ok( 'the plain box is turned off (not posted)', plain && plain.disabled === true );
ok( 'the box is marked is-rich (the plain box and its help hide)', box && / is-rich\b/.test( ' ' + box.className ) );
ok( 'the label names the editor', label && label.getAttribute( 'for' ) === F.id, label && label.getAttribute( 'for' ) );
ok( 'the editor\'s writing area is named "How to enter" for a screen reader', s.ed.getBody().getAttribute( 'aria-label' ) === 'How to enter' );
ok( 'the counter: the letters of the text, in the server\'s sentence', count && count.textContent === '35 of 5,000 letters.', count && count.textContent );
s.ed.getBody().innerHTML = '<p>' + new Array( 5101 ).join( 'a' ) + ' </p>';
s.ed.fire( 'input' );
ok( 'past the most: how many too many, before Save is pressed', count.textContent === '5,100 of 5,000 letters: 100 too many. Shorten it before you press Save, or the save is refused (nothing is lost: the text stays in the box).' && / is-over\b/.test( ' ' + count.className ), count.textContent );
s.ed.getBody().innerHTML = '<p>a   b</p>';
s.ed.fire( 'keyup' );
ok( 'no-break spaces count as one blank, as on the server', count.textContent === '3 of 5,000 letters.' && ! / is-over\b/.test( ' ' + count.className ), count.textContent );

var paste = { content: '<h1 class="x">Big Contest Rules</h1><h2>Who can play</h2><table><tr><td>Prize</td><TD>Value</TD></tr></table><blockquote>Quote</blockquote><div>Div</div><header-x>keep</header-x><h3>Small</h3>' };
s.ed.fire2 = function ( n, e ) { ( s.ed.handlers[ n ] || [] ).forEach( function ( fn ) { fn( e ); } ); };
s.ed.fire2( 'PastePreProcess', paste );
ok( 'a pasted page: h1 / h2 become small headings, table cells, quotes and boxes paragraphs; other tags and attributes left to the editor', paste.content === '<h3 class="x">Big Contest Rules</h3><h3>Who can play</h3><table><tr><p>Prize</p><p>Value</p></tr></table><p>Quote</p><p>Div</p><header-x>keep</header-x><h3>Small</h3>', paste.content );

console.log( '2. The visual editor switched off' );
var q  = screen( F.plain, false );
var qp = q.p.document.querySelector( '[data-fhe-how-plain]' );
ok( 'the plain box stays on and is posted', qp && qp.disabled !== true );
ok( 'no is-rich: its plain help line shows', ! / is-rich\b/.test( ' ' + q.p.document.querySelector( '[data-fhe-how]' ).className ) && !! q.p.document.querySelector( '.fhe-how__help-plain' ) && ! q.p.document.querySelector( '.fhe-how__help-rich' ) );

console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
process.exit( failures ? 1 : 0 );
