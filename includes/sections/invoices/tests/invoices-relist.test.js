/**
 * The cancel dialog's pure helpers (js/invoices-relist.js): the answer the
 * dialog adds to a WordPress Trash link (so the Trash on the product
 * screen and in the products list carry the choice to the server), what
 * the buttons send, and what the dialog counts. The server decides
 * everything else and checks the nonce and the capability again.
 *
 * Run from the plugin root:  node includes/sections/invoices/tests/invoices-relist.test.js
 */
'use strict';

var path    = require( 'path' );
var helpers = require( path.join( __dirname, '..', 'js', 'invoices-relist.js' ) );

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

function same( label, expected, actual ) {
	check( label, JSON.stringify( expected ) === JSON.stringify( actual ), 'expected ' + JSON.stringify( expected ) + ', got ' + JSON.stringify( actual ) );
}

check( 'the helpers are exported', helpers && typeof helpers.withAnswer === 'function' && typeof helpers.ticked === 'function' && typeof helpers.fishCount === 'function' );

var link = 'https://example.test/wp-admin/post.php?post=1234&action=trash&_wpnonce=abc';
var out  = helpers.withAnswer( link, 'put', [ 21, 23 ], 'n1' );
check( 'the Trash link keeps its own nonce and action', out.indexOf( 'post=1234&action=trash&_wpnonce=abc' ) > -1, out );
check( '… and carries the choice', out.indexOf( 'fh_relist=put' ) > -1, out );
check( '… the ticked lines', out.indexOf( 'fh_relist_lines=21%2C23' ) > -1, out );
check( '… and the invoice\'s nonce', out.indexOf( 'fh_relist_nonce=n1' ) > -1, out );
same( 'leave: no lines', true, helpers.withAnswer( link, 'leave', [ 1 ], 'n1' ).indexOf( 'fh_relist_lines=&' ) > -1 || /fh_relist_lines=($|&)/.test( helpers.withAnswer( link, 'leave', [ 1 ], 'n1' ) ) );
check( 'a link with a #hash keeps it at the end', /#x$/.test( helpers.withAnswer( link + '#x', 'put', [ 1 ], 'n' ) ) );
check( 'a link without a query', helpers.withAnswer( 'https://example.test/a', 'put', [ 1 ], 'n' ).indexOf( '/a?fh_relist=put' ) > -1 );
check( 'an unknown choice is sent as leave', helpers.withAnswer( link, 'drop table', [ 1 ], 'n' ).indexOf( 'fh_relist=leave' ) > -1 );

var rows = [
	{ line_id: 1, back: 1, can_tick: true, ticked: true },
	{ line_id: 2, back: 2, can_tick: true, ticked: false },
	{ line_id: 3, back: 0, can_tick: false, ticked: false }
];
same( 'the ticks by default', [ 1 ], helpers.ticked( rows, null ) );
same( 'what the person ticked, never a line that cannot be ticked', [ 1, 2 ], helpers.ticked( rows, { 1: true, 2: true, 3: true } ) );
same( 'the fish the ticked lines put back', 3, helpers.fishCount( rows, [ 1, 2 ] ) );
same( 'nothing ticked: 0', 0, helpers.fishCount( rows, [] ) );

// A click on a Trash link: what happens (R37, the double click).
check( 'clickAction() and answerFor() are exported', typeof helpers.clickAction === 'function' && typeof helpers.answerFor === 'function' );
if ( typeof helpers.clickAction === 'function' ) {
	same( 'a Trash link of an invoice: the dialog opens', 'ask', helpers.clickAction( 1234, link, false ) );
	same( 'a second click while the dialog is asked for: stopped (never a Trash without the question)', 'block', helpers.clickAction( 1234, link, true ) );
	same( 'not an invoice: WordPress does its own thing', 'pass', helpers.clickAction( 0, link, false ) );
}
// What each button answers (R38: Cancel cancels nothing).
if ( typeof helpers.answerFor === 'function' ) {
	same( 'Cancel: nothing is cancelled', { cancel: true }, helpers.answerFor( 'cancel', rows, { 1: true }, 'n1' ) );
	same( 'Leave: no lines', { choice: 'leave', ids: [], nonce: 'n1' }, helpers.answerFor( 'leave', rows, { 1: true }, 'n1' ) );
	same( 'Put: the ticked lines', { choice: 'put', ids: [ 1 ], nonce: 'n1' }, helpers.answerFor( 'put', rows, { 1: true }, 'n1' ) );
	same( 'anything else: cancel', { cancel: true }, helpers.answerFor( 'drop', rows, {}, 'n1' ) );
}

console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
process.exit( failures ? 1 : 0 );
