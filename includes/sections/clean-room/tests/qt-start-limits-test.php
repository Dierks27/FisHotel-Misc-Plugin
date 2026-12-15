<?php
/**
 * Start QT late (0.46.36), decision 2 in one place: the browser scripts
 * keep the same limits as the server — QT starts at most
 * Replay::QT_START_MAX_LATE days after Received and is planned at most
 * Replay::QT_START_MAX_AHEAD days ahead. The desk's script and the
 * phone's script each name the number once, as a constant, and no other
 * "14" stands in for it. Change the PHP constant and these with it.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-limits-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;

$js = dirname( __DIR__ ) . '/js/';

$admin = (string) file_get_contents( $js . 'clean-room-admin.js' );
$desk  = (string) file_get_contents( $js . 'front-desk.js' );
$phone = (string) file_get_contents( $js . 'front-desk-unpack.js' );

$late  = preg_match( '/var QT_START_MAX_LATE = (\d+);/', $admin, $m ) ? (int) $m[1] : -1;
$ahead = preg_match( '/var QT_START_MAX_AHEAD = (\d+);/', $admin, $m ) ? (int) $m[1] : -1;
check( 'the desk\'s script: QT at most N days after Received, as the server', Replay::QT_START_MAX_LATE === $late, $late );
check( 'the desk\'s script: planned at most N days ahead, as the server', Replay::QT_START_MAX_AHEAD === $ahead, $ahead );
$late = preg_match( '/var QT_START_MAX_LATE = (\d+);/', $desk, $m ) ? (int) $m[1] : -1;
check( 'the phone\'s script: QT at most N days after Received, as the server', Replay::QT_START_MAX_LATE === $late, $late );

// No number typed by hand beside a QT start's window.
check( 'the desk\'s QT window uses the constants only', 0 === preg_match( '/addDays\((?:day|today|w\.min), 1[0-9]\)/', $admin ) );
check( 'the phone\'s QT date boxes use the constant only', 0 === preg_match( '/plusDays\((?:f\.date|o\.checkinDate), [1-9][0-9]\)/', $desk ) );
check( 'the Unpack screen takes the server\'s number (qtMax) or the phone\'s constant', 0 === preg_match( '/qtMax \|\| \d/', $phone ) && false !== strpos( $phone, 'o.qtMax || kit.qtMaxLate' ) );

fh_finish();
