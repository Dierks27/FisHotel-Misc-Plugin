/**
 * The fish order page's Save and "Start QT late" (0.46.38) — the pure
 * helpers of js/clean-room-admin.js: what a Save posts for the control
 * (qtLatePost), whether the control holds typing that is not kept
 * (qtLateTyped — what qtTyped() reads for the tick and its day), and how
 * the tick's and the day's saved state follow the Save's answer
 * (qtLateAfterSave). The controls are plain objects with what a browser's
 * checkbox and date input have: checked / defaultChecked, value /
 * defaultValue.
 *
 * After a Save that kept the choice, leaving does not ask; after one that
 * did not keep it (a day the check-in would refuse), it still asks; after
 * one that forgot it (unticked), it does not. The QT start card's fields
 * keep their own rule.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/qt-pending.test.js
 */
'use strict';

var path    = require( 'path' );
var helpers = require( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ) );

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

/** A tick and its day as a browser has them after the page was drawn (unticked, no day). */
function control( ticked, day ) {
	return {
		tick: { checked: !! ticked, defaultChecked: !! ticked },
		date: { value: day || '', defaultValue: day || '' }
	};
}
/** Would leaving ask? unsaved() with the page's form saved and only the control looked at. */
function asks( c ) {
	return helpers.unsaved( { saved: 'a', now: 'a', qtTyped: helpers.qtLateTyped( c.tick, c.date ) } );
}

console.log( '1. What Save posts' );
check( 'no control on the page (a new order, nothing to check in): nothing', same( helpers.qtLatePost( undefined, undefined ).fields, [] ) );
var c = control( false, '' );
c.tick.checked = true;
c.date.value   = '2026-12-17';
var post = helpers.qtLatePost( c.tick, c.date );
check( 'ticked with a day: the three fields', same( post.fields, [ { name: 'qt_late_save', value: '1' }, { name: 'qt_late_tick', value: '1' }, { name: 'qt_late_day', value: '2026-12-17' } ] ), post );
check( '…and what was posted is remembered for the answer', true === post.ticked && '2026-12-17' === post.day );
var off = helpers.qtLatePost( { checked: false }, { value: '2026-12-17' } );
check( 'unticked: posted as unticked', same( off.fields, [ { name: 'qt_late_save', value: '1' }, { name: 'qt_late_tick', value: '0' }, { name: 'qt_late_day', value: '' } ] ), off );

console.log( '2. Leaving after the Save' );
check( 'ticked and not saved yet: leaving asks (as in 0.46.37)', true === asks( c ) );
helpers.qtLateAfterSave( 'kept', post, c.tick, c.date );
check( 'after a Save that KEPT it: leaving does not ask', false === asks( c ) && true === c.tick.defaultChecked && '2026-12-17' === c.date.defaultValue, c );
c.date.value = '2026-12-18';
check( '…a day changed after that asks again', true === asks( c ) );

var bad = control( false, '' );
bad.tick.checked = true;
bad.date.value   = '2026-11-01';
var badPost = helpers.qtLatePost( bad.tick, bad.date );
helpers.qtLateAfterSave( 'not_kept', badPost, bad.tick, bad.date );
check( 'after a Save that did NOT keep it: leaving still asks', true === asks( bad ) && false === bad.tick.defaultChecked, bad );

var was = control( true, '2026-12-17' ); // Drawn from a kept choice.
was.tick.checked = false;
check( 'unticked a kept choice, not saved: leaving asks', true === asks( was ) );
helpers.qtLateAfterSave( 'forgotten', helpers.qtLatePost( was.tick, was.date ), was.tick, was.date );
check( 'after a Save that forgot it (unticked): leaving does not ask', false === asks( was ) && false === was.tick.defaultChecked, was );

var raced = control( false, '' );
raced.tick.checked = true;
raced.date.value   = '2026-12-17';
var racedPost = helpers.qtLatePost( raced.tick, raced.date );
raced.date.value = '2026-12-19'; // Typed while the Save was on its way.
helpers.qtLateAfterSave( 'kept', racedPost, raced.tick, raced.date );
check( 'a day typed while the Save was on its way is not called saved', true === asks( raced ) && '2026-12-17' === raced.date.defaultValue );

var old = control( false, '' );
old.tick.checked = true;
old.date.value   = '2026-12-17';
helpers.qtLateAfterSave( undefined, helpers.qtLatePost( old.tick, old.date ), old.tick, old.date );
check( 'an answer that says nothing about it (a server without it): nothing changes, leaving asks', true === asks( old ) );

console.log( '3. The rule as it was' );
check( 'qtLateTyped(): unticked as drawn is no typing; ticked as drawn with its day is none either', false === helpers.qtLateTyped( { checked: false, defaultChecked: false }, { value: '', defaultValue: '' } ) && false === helpers.qtLateTyped( { checked: true, defaultChecked: true }, { value: '2026-12-17', defaultValue: '2026-12-17' } ) );
check( '…a day filled in by ticking (drawn unticked) counts through the tick', true === helpers.qtLateTyped( { checked: true, defaultChecked: false }, { value: '2026-12-17', defaultValue: '' } ) );
check( '…no control: none', false === helpers.qtLateTyped( undefined, undefined ) );
var src = require( 'fs' ).readFileSync( path.join( __dirname, '..', 'js', 'clean-room-admin.js' ), 'utf8' );
check( 'the QT start card\'s own fields keep their rule (any day typed and not used asks)', /\$\('#fh-cr-qt-date, #fh-cr-qt-arrived'\)\.each\(function \(\) \{\s*typed = typed \|\| String\(this\.value \|\| ''\) !== String\(this\.defaultValue \|\| ''\);/.test( src ) );
check( 'qtTyped() reads the tick through qtLateTyped()', /var typed = qtLateTyped\(\$order\.find\('\.fh-cr-qtlate-tick'\)\[0\], \$order\.find\('\.fh-cr-qtlate-date'\)\[0\]\);/.test( src ) );

console.log( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
