/**
 * The desk's To do, round 2 of 0.46.38 — the pure helpers of
 * js/temp-tanks-admin.js behind "Log this dose" and the answers:
 *   - doseFields(): what the button posts — the place, the step, what the
 *     page knew (seen) and what its line showed (shown_*), which the
 *     server only compares (it works every number out itself);
 *   - answerReloads(): a refusal that says the line is out of date
 *     reloads the page (the server keeps the sentence for the next page);
 *     any other refusal does not.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/todo-dose.test.js
 */
'use strict';

var path  = require( 'path' );
var fs    = require( 'fs' );
var board = require( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ) );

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

console.log( '1. What Log this dose posts' );
var attrs = {
	'data-scope': 'system',
	'data-building': '5',
	'data-tank': '0',
	'data-key': 'copper power to 2.0',
	'data-label': 'Copper Power to 2.0',
	'data-seen': '',
	'data-shown-dose': '34 ml',
	'data-shown-now': '1.76',
	'data-shown-target': '2.00',
	'data-shown-gallons': '205'
};
var fields = 'function' === typeof board.doseFields ? board.doseFields( function ( name ) { return attrs[ name ]; } ) : null;
check( 'the place, the step, what the page knew and what its line showed', !! fields && 'todo_dose' === fields.act && 'system' === fields.scope && '5' === fields.building && 'Copper Power to 2.0' === fields.label && '' === fields.seen && '34 ml' === fields.shown_dose && '1.76' === fields.shown_now && '2.00' === fields.shown_target && '205' === fields.shown_gallons, fields );
check( '…no amount or unit of its own to be logged', !! fields && undefined === fields.amount && undefined === fields.unit && undefined === fields.now && undefined === fields.target );
var none = 'function' === typeof board.doseFields ? board.doseFields( function () { return undefined; } ) : null;
check( 'a button without them posts them empty (the server then refuses: out of date)', !! none && '' === none.shown_dose && '' === none.shown_gallons && 'system' === none.scope && '0' === none.building, none );

console.log( '2. Which answers reload' );
var reloads = 'function' === typeof board.answerReloads ? board.answerReloads : function () { return null; };
check( 'a refusal that says reload (as the failed request has it): reloads', true === reloads( { responseJSON: { success: false, data: { message: 'The reading is now 1.90 …', reload: true } } } ) );
check( '…as a body too', true === reloads( { success: false, data: { message: 'x', reload: true } } ) );
check( 'a refusal that does not (a reading "abc"): stays, the sentence shown at once', false === reloads( { responseJSON: { success: false, data: { message: 'How much? A reading like 2.4.', reload: false } } } ) && false === reloads( { responseJSON: { success: false, data: { message: 'x' } } } ) && false === reloads( undefined ) );

console.log( '3. The page uses them' );
var src = fs.readFileSync( path.join( __dirname, '..', 'js', 'temp-tanks-admin.js' ), 'utf8' );
check( 'the button posts doseFields() of its own attributes', -1 !== src.indexOf( 'post(doseFields(function (name) { return $button.attr(name); }), blockStatus($button)' ) );
check( 'the answer shows at the top of the tab and beside the block', -1 !== src.indexOf( "return $('.fh-cr-todo-status').add($block.find('.fh-cr-said'));" ) );
check( 'a refusal that reloads reloads (done and fail)', 2 <= src.split( 'if (answerReloads(res)) {' ).length - 1 );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
