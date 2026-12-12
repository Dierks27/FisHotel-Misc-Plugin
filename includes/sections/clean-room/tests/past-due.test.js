/**
 * ACTION NEEDED on the phone (js/front-desk.js): a group past due
 * (Past_Due on the server, sent as the occupant's pastDue lines) gets the
 * marked row — a dark red bar, as the Board's card — and nothing changes
 * for a group that is not. The tag and the red lines are drawn by
 * occupantNode() / renderOccupant() (past-due-test.php reads them).
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/past-due.test.js
 */
'use strict';

var path    = require( 'path' );
var helpers = require( path.join( __dirname, '..', 'js', 'front-desk.js' ) );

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

var late = { badge: 'in_qt', pastDue: [ 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.' ], pastDueCases: [ 'finish' ] };
check( 'a group past due: the marked row', / is-pastdue(\s|$)/.test( helpers.occupantClass( late ) ), helpers.occupantClass( late ) );
check( 'a group past due and reserved: both marks', / is-reserved/.test( helpers.occupantClass( Object.assign( {}, late, { badge: 'reserved' } ) ) ) && / is-pastdue/.test( helpers.occupantClass( Object.assign( {}, late, { badge: 'reserved' } ) ) ) );
check( 'a group not past due: the plain row, as before', 'fh-fd-occ' === helpers.occupantClass( { badge: 'cleared', pastDue: [] } ) && 'fh-fd-occ' === helpers.occupantClass( { badge: 'ready' } ) );
check( 'the amber "ready date passed" is left out where the red line says it', 'function' === typeof helpers.lateShown && false === helpers.lateShown( { readyInSpa: true, pastDueCases: [ 'ready_spa' ] } ) && true === helpers.lateShown( { readyInSpa: true } ) && false === helpers.lateShown( { readyInSpa: false } ) );

// Short in narrow places (the tank screen's rows), the whole sentence on the group's own screen.
var HEAD = 'Clean Room move was due 11-28-26 — still in the Spa';
var FULL = HEAD + '. Move the fish to a Clean Room tank when they are ready; that records Finished QT.';
check( 'the row: only the short head shows, the whole sentence is its title', 'function' === typeof helpers.pastDueLines && JSON.stringify( [ { text: HEAD, title: FULL } ] ) === JSON.stringify( helpers.pastDueLines( { pastDue: [ FULL ], pastDueShort: [ HEAD ] }, true ) ) );
check( 'the group\'s own screen (one tap on the row): the whole sentence', 'function' === typeof helpers.pastDueLines && JSON.stringify( [ { text: FULL, title: '' } ] ) === JSON.stringify( helpers.pastDueLines( { pastDue: [ FULL ], pastDueShort: [ HEAD ] }, false ) ) );
check( 'a server with no short heads: the whole sentence on the row too', 'function' === typeof helpers.pastDueLines && JSON.stringify( [ { text: FULL, title: '' } ] ) === JSON.stringify( helpers.pastDueLines( { pastDue: [ FULL ] }, true ) ) );
check( 'nothing past due: nothing', 'function' === typeof helpers.pastDueLines && 0 === helpers.pastDueLines( {}, true ).length );
var src = require( 'fs' ).readFileSync( path.join( __dirname, '..', 'js', 'front-desk.js' ), 'utf8' );
check( 'the rows of the tank screen ask for the short head, the group\'s screen for the whole sentence', /function occupantNode[\s\S]*?\.concat\(actionNodes\(o, true\)/.test( src ) && /fh-fd-facts[\s\S]{0,200}\.concat\(actionNodes\(o\)/.test( src ) );

console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
process.exit( failures ? 1 : 0 );
