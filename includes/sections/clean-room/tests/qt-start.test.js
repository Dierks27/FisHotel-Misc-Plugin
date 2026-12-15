/**
 * Start QT late (0.46.36) on the fish order page — the pure helpers of
 * js/clean-room-admin.js: the days the tick's date may take and what it
 * is filled with (qtWindow), the write check the server makes too
 * (qtCheck — Replay::qt_start_check()), the words beside the date
 * (qtWhen), the check-in question with and without the QT sentence and
 * the dosing warning (checkinConfirm), and the leave-page question for a
 * tick or a QT start day not used yet (unsaved). The wiring is read from
 * the source: the QT start goes with Check in, the card's buttons use the
 * page's own nonce (kept fresh by the heartbeat), the To do button.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/qt-start.test.js
 */
'use strict';

var path    = require( 'path' );
var fs      = require( 'fs' );
var helpers = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );
var src     = fs.readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' );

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
function same( a, b ) {
	return JSON.stringify( a ) === JSON.stringify( b );
}
var usd = function ( ymd ) { return ymd.slice( 5, 7 ) + '-' + ymd.slice( 8, 10 ) + '-' + ymd.slice( 2, 4 ); };

console.log( '1. The tick\'s date' );
check( 'addDays / weekdayOf', '2026-12-14' === helpers.addDays( '2026-12-11', 3 ) && '2027-01-01' === helpers.addDays( '2026-12-31', 1 ) && 'Mon' === helpers.weekdayOf( '2026-12-14' ) && 'Fri' === helpers.weekdayOf( '2026-12-11' ) && '' === helpers.addDays( 'x', 1 ) );
check( 'fish received Friday, checked in Monday: from Friday to Received + 14, filled with today (Monday), 3 days ago', same( helpers.qtWindow( '2026-12-11', '2026-12-14' ), { received: '2026-12-11', min: '2026-12-11', max: '2026-12-25', fill: '2026-12-14', ago: 3 } ), helpers.qtWindow( '2026-12-11', '2026-12-14' ) );
check( 'received today: filled with tomorrow', same( helpers.qtWindow( '2026-12-14', '2026-12-14' ), { received: '2026-12-14', min: '2026-12-14', max: '2026-12-28', fill: '2026-12-15', ago: 0 } ) );
check( 'no Received date: the check-in uses today', '2026-12-14' === helpers.qtWindow( '', '2026-12-14' ).min );
check( 'a Received day long ago: at most 14 days after it (then the tick is refused by its own max)', '2026-11-15' === helpers.qtWindow( '2026-11-01', '2026-12-14' ).max );

console.log( '2. The write check, as the server' );
check( 'before Received → before; Received + 15 → late; Received + 14 → ok; nothing → pick', 'before' === helpers.qtCheck( '2026-12-10', '2026-12-11', '2026-12-14' ) && 'late' === helpers.qtCheck( '2026-12-26', '2026-12-11', '2026-12-14' ) && '' === helpers.qtCheck( '2026-12-25', '2026-12-11', '2026-12-14' ) && 'pick' === helpers.qtCheck( '', '2026-12-11', '2026-12-14' ) );
check( 'the words beside the date', 'Mon — 3 days after Received' === helpers.qtWhen( '2026-12-14', '2026-12-11', {} ) && 'Sat — 1 day after Received' === helpers.qtWhen( '2026-12-12', '2026-12-11', {} ) && '' === helpers.qtWhen( '2026-12-11', '2026-12-11', {} ) );

console.log( '3. The check-in question' );
var cw = { confirmCheckinOn: 'Check in on %s?', confirmCheckinToday: 'today %s', confirmCheckinFuture: 'today %1$s, not %2$s', qtStarts: 'QT starts %s', qtConfirm: '%1$s — until then they are fed and nothing is dosed for them. Received stays %2$s.' };
check( 'without the tick: exactly as before', 'Check in on 12-11-26?' === helpers.checkinConfirm( '2026-12-11', '2026-12-14', cw, usd ) && 'Check in on 12-11-26?' === helpers.checkinConfirm( '2026-12-11', '2026-12-14', cw, usd, null ) );
check( 'with it: one more sentence', 'Check in on 12-11-26? QT starts Mon 12-14-26 — until then they are fed and nothing is dosed for them. Received stays 12-11-26.' === helpers.checkinConfirm( '2026-12-11', '2026-12-14', cw, usd, { day: '2026-12-14' } ), helpers.checkinConfirm( '2026-12-11', '2026-12-14', cw, usd, { day: '2026-12-14' } ) );
check( 'and the dosing warning (decision 3: said, nothing refused)', /Received stays 12-11-26\. Spa 500 is on day 9 of 14 Day CM for 1 other group\.$/.test( helpers.checkinConfirm( '2026-12-11', '2026-12-14', cw, usd, { day: '2026-12-14', dosing: 'Spa 500 is on day 9 of 14 Day CM for 1 other group.' } ) ) );

console.log( '4. The leave-page question' );
check( 'a tick or a QT start day not used yet asks before leaving', true === helpers.unsaved( { saved: 'a', now: 'a', qtTyped: true } ) && false === helpers.unsaved( { saved: 'a', now: 'a', qtTyped: false } ) );
check( '… but never once a Save, Check in or card press succeeded', false === helpers.unsaved( { saved: 'a', now: 'a', qtTyped: true, leaving: true } ) );

console.log( '5. The wiring' );
check( 'the QT start goes with Check in as qt_start, only when ticked', /if \(qt && qt\.day\) \{\s*post\.qt_start = qt\.day;/.test( src ) );
check( 'the card\'s buttons post the page\'s AJAX action with cfg.nonce (the heartbeat keeps it fresh)', /function qtCardPost\(fields, \$btn\) \{[\s\S]{0,200}action: 'fishotel_cleanroom_order', nonce: cfg\.nonce/.test( src ) && /op: 'qt_start', date: day/.test( src ) && /op: 'qt_received', arrived: arrived/.test( src ) && /op: 'qt_finish'/.test( src ) );
check( 'the leave state carries qtTyped', /qtTyped: qtTyped\(\)/.test( src ) );
check( 'To do\'s Start QT today asks, then posts fishotel_cleanroom_qt_today with cfg.nonce', /\.fh-cr-qt-today[\s\S]{0,200}root\.confirm[\s\S]{0,200}action: 'fishotel_cleanroom_qt_today', nonce: cfg\.nonce/.test( src ) );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
