/**
 * Start QT late (0.46.36) on the phone — the pure helpers of
 * js/front-desk.js: a group's dates in words (waiting · QT starts … ·
 * received …; day 3 · QT started …; a group without one as before), the
 * Today strip ("· waiting for QT"), the waiting line, which groups a QT
 * start moves and what their day becomes (the read-back), and the wiring:
 * the read-back is a screen of its own with a big Confirm and never a
 * countdown, the Arrival sheet posts qt_start, the Dates sheet's QT start.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/qt-start-phone.test.js
 */
'use strict';

var path    = require( 'path' );
var fs      = require( 'fs' );
var phone   = require( path.join( __dirname, '..', 'js', 'front-desk.js' ) );
var src     = fs.readFileSync( path.join( __dirname, '..', 'js', 'front-desk.js' ), 'utf8' );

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

console.log( '1. A group\'s dates' );
var w = phone.datesText( { day: -1, status: 'in_qt', checkinDate: '2026-12-11', qtStart: '2026-12-14', qtOwn: '2026-12-14', qtWaiting: true } );
check( 'waiting: "waiting" · "QT starts 12-14-26" · "Received 12-11-26" (never day 0 or -1; "Received" as everywhere)', 'waiting' === w.day && 'QT starts 12-14-26' === w.qt && 'Received 12-11-26' === w.arrived && '' === w.treatment, w );
var s = phone.datesText( { day: 3, status: 'in_qt', checkinDate: '2026-12-11', qtStart: '2026-12-14', qtOwn: '2026-12-14', qtWaiting: false } );
check( 'started: "day 3" · "QT started 12-14-26"', 'day 3' === s.day && 'QT started 12-14-26' === s.qt && 'Received 12-11-26' === s.arrived, s );
var o = phone.datesText( { day: 12, status: 'in_qt', checkinDate: '2026-11-09', checkinUnknown: false, clearedDate: null } );
check( 'a group without a QT start: as before, no QT words', 'day 12' === o.day && 'Received 11-09-26' === o.arrived && '' === o.qt );

console.log( '2. The Today strip and the waiting line' );
var tk = { occupants: [ { species: 'Blonde Test Tang', qtyLive: 2, qtWaiting: true, qtStart: '2026-12-14' } ], todo: [ { done: false } ] };
check( 'the strip: "Today · 1 to do · waiting for QT"', 'Today · 1 to do · waiting for QT' === phone.stripLine( tk ), phone.stripLine( tk ) );
check( 'a tank without waiting fish: the strip as always', 'Today · 1 to do' === phone.stripLine( { occupants: [ {} ], todo: [ { done: false } ] } ) );
check( 'the waiting line', 'Waiting to start QT: 2 × Blonde Test Tang — QT starts Mon 12-14-26. Fed; nothing is dosed for them yet.' === phone.waitingLine( tk ), phone.waitingLine( tk ) );
check( 'no waiting fish: no line', '' === phone.waitingLine( { occupants: [ { qtyLive: 2 } ] } ) );

console.log( '3. Which groups move, and the read-back' );
var occ = [
	{ stayId: 1, species: 'Blonde Test Tang', qtyLive: 2, status: 'in_qt', checkinDate: '2026-12-14', day: 2, tank: 511 },
	{ stayId: 2, species: 'Test Goby', qtyLive: 4, status: 'in_qt', checkinDate: '2026-11-28', day: 18, tank: 511 },
	{ stayId: 5, species: 'Test Blenny', qtyLive: 2, status: 'in_qt', checkinDate: '2026-12-06', day: 10, tank: 511 },
	{ stayId: 3, species: 'Test Anthias', qtyLive: 1, status: 'cleared', checkinDate: '2026-11-20', day: 26, tank: 511 },
	{ stayId: 4, species: 'Test Wrasse', qtyLive: 1, status: 'in_qt', checkinDate: '2026-12-11', day: -1, qtWaiting: true, tank: 511 }
];
var c = phone.qtCandidates( occ, '2026-12-15', '2026-12-15' );
check( 'today: the 2-day-old group and the waiting one are ticked ("now day 2 → day 1", "now waiting → day 1")', 3 === c.ok.length && '2 × Blonde Test Tang, Tank 511' === c.ok[0].name && 'now day 2 → day 1' === c.ok[0].now && true === c.ok[0].tick && 'now waiting → day 1' === c.ok[2].now && true === c.ok[2].tick, c );
check( '… a group on day 10 is listed but NOT ticked: moving a schedule mid-way takes a tap', 'now day 10 → day 1' === c.ok[1].now && false === c.ok[1].tick );
check( '… not changed: received more than 14 days before, finished QT — each with why', 2 === c.not.length && /more than 14 days ago/.test( c.not[0].why ) && 'finished QT' === c.not[1].why, c.not );
c = phone.qtCandidates( occ, '2026-12-17', '2026-12-15' );
check( 'a day ahead: "now day 2 → waiting"', 'now day 2 → waiting' === c.ok[0].now );
check( 'dayNumber / plusDays / weekdayDate', 1 === phone.dayNumber( '2026-12-15', '2026-12-15' ) && -1 === phone.dayNumber( '2026-12-17', '2026-12-15' ) && '2026-12-16' === phone.plusDays( '2026-12-15', 1 ) && 'Tue 12-15-26' === phone.weekdayDate( '2026-12-15' ) );

console.log( '4. The wiring' );
check( 'the read-back is a screen of its own ("qtstart") with Cancel and a big Confirm', /case 'qtstart': renderQtStart\(\); break;/.test( src ) && /button\(t\('qtConfirm', 'Confirm'\), 'fh-fd-btn--primary fh-fd-btn--big'/.test( src ) );
var body = src.slice( src.indexOf( 'function renderQtStart()' ), src.indexOf( 'function renderConfirm()' ) );
check( '… with no countdown in it (it moves a schedule: always a tap)', -1 === body.indexOf( 'countdown' ) && -1 === body.indexOf( 'setInterval' ) && -1 === body.indexOf( 'confirmIn' ) );
check( '… it posts act qtstart with the ticked ids and the day', /act: 'qtstart', tank: p\.tank \|\| \(tank\(\) \? tank\(\)\.number : 0\), stay_ids: ids\.join\(','\), date: day/.test( body ) );
check( 'the Arrival sheet posts qt_start only when Start QT late is ticked', /qt_start: f\.qtLate \? \(f\.qtStart \|\| ''\) : ''/.test( src ) );
check( 'the Dates sheet saves a group\'s QT start through the same act', /act: 'qtstart', tank: tk\.number, stay_ids: String\(o\.stayId\), date: f\.qt \|\| ''/.test( src ) );

console.log( '5. Voice' );
check( 'a spoken QT start goes straight to the read-back (never the countdown)', /if \(p\.intent === 'qt_start' && p\.qt_start && p\.qt_start\.day && !\(p\.needs \|\| \[\]\)\.length\) \{[\s\S]{0,200}go\('qtstart', \{ groups: p\.groups \|\| \[\], day: p\.qt_start\.day, tank: p\.tank, via: 'voice'/.test( src ) );
check( '… and the preview of one never counts down', /var ready = !needs\.length && p\.intent !== 'qt_start';/.test( src ) );
check( 'a spoken arrival posts the spoken tank (p.tank), its size, its day and its QT start', /fields\.to_tank = p\.tank \|\| defaultSpaTank\(\);/.test( src ) && /fields\.date = p\.arrived \|\| state\.screen\.today;/.test( src ) && /fields\.size = p\.size\.slug;/.test( src ) && /fields\.qt_start = p\.qt_start\.day;/.test( src ) );
check( 'a size on the line between two: chips to change it; none or two that hold it: asked (no countdown)', /p\.size && p\.size\.options && p\.size\.options\.length > 1 \|\| needs\.indexOf\('size'\) !== -1/.test( src ) );

// The read-back the phone shows for a spoken phrase is the server's own sentence (fixtures/voice-readback.json,
// kept equal to Parser::parse() by voice-readback-test.php): the size heard in inches, the day, the QT start.
var spoken = JSON.parse( fs.readFileSync( path.join( __dirname, 'fixtures', 'voice-readback.json' ), 'utf8' ) );
spoken.forEach( function ( row ) {
	check( 'the phone reads "' + row.said + '" back as the server does: ' + row.summary, phone.previewSentence( row.p ) === row.summary );
} );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
