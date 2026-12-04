<?php
/**
 * The shop's own words, on the screens the plain-words pass missed.
 *
 * A group of fish has three days, and every screen calls them the same:
 * Received day, Finished QT day, Ready to ship day. Systems → History
 * still said "check-in date", "cleared date" and "own sale date", with
 * the stored code words "manual / order / existing" under the name and
 * the stored type (ARRIVAL, CLEAR …) on the coloured tag.
 *
 *   1. History: the sentence, the tag and where an entry came from are
 *      made when the page is drawn, so entries recorded long ago read
 *      in today's words too (nothing stored is changed).
 *   2. The badge help: ON INVOICE (UNPAID) says what cancelling does now;
 *      "Ready to ship day" is written one way.
 *   3. The phone's Move picker: IN QT is a Spa word — a building of the
 *      Clean Room is never flagged "in QT".
 *   4. "1 group", never "1 groups".
 *   5. No person-facing text of the plugin uses the old words.
 *
 * `php old-words-test.php --left` prints, instead of testing, every
 * person-facing text that still holds a word worth a second look.
 *
 * Invented fish. No WordPress, no WooCommerce, no database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/old-words-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Parser;
use FisHotel\Misc\Sections\Clean_Room\Reserve;

/* ------------------------------------------------------------------ */
/*  Every text a person can read, with its file and line               */
/* ------------------------------------------------------------------ */

/**
 * The texts of one PHP file: quoted strings and the HTML between the
 * PHP tags (comments are left out).
 *
 * @param string $file Path.
 * @return array[] line, text.
 */
function ow_php_texts( $file ) {
	$out = array();
	foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) {
		if ( ! is_array( $token ) ) {
			continue;
		}
		if ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
			$out[] = array( 'line' => (int) $token[2], 'text' => stripslashes( substr( $token[1], 1, -1 ) ) );
		} elseif ( T_ENCAPSED_AND_WHITESPACE === $token[0] ) {
			$out[] = array( 'line' => (int) $token[2], 'text' => $token[1] );
		} elseif ( T_INLINE_HTML === $token[0] ) {
			foreach ( explode( "\n", $token[1] ) as $i => $line ) {
				$line = trim( (string) preg_replace( '/<!--.*?-->/', '', $line ) );
				if ( '' !== $line ) {
					$out[] = array( 'line' => (int) $token[2] + $i, 'text' => $line );
				}
			}
		}
	}
	return $out;
}

/**
 * The texts of one JS file: its quoted strings (comment lines are left
 * out).
 *
 * @param string $file Path.
 * @return array[] line, text.
 */
function ow_js_texts( $file ) {
	$out   = array();
	$block = false;
	foreach ( explode( "\n", (string) file_get_contents( $file ) ) as $i => $line ) {
		$trim = ltrim( $line );
		if ( $block ) {
			$block = false === strpos( $trim, '*/' );
			continue;
		}
		if ( 0 === strpos( $trim, '/*' ) ) {
			$block = false === strpos( $trim, '*/' );
			continue;
		}
		if ( 0 === strpos( $trim, '//' ) || 0 === strpos( $trim, '*' ) ) {
			continue;
		}
		if ( preg_match_all( '/\'((?:\\\\.|[^\'\\\\])*)\'|"((?:\\\\.|[^"\\\\])*)"/', $line, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$out[] = array( 'line' => $i + 1, 'text' => stripslashes( '' !== $hit[1] ? $hit[1] : ( $hit[2] ?? '' ) ) );
			}
		}
	}
	return $out;
}

/**
 * Every text of the plugin a person can read (tests left out).
 *
 * @return array[] file (from the plugin root), line, text.
 */
function ow_texts() {
	$root  = dirname( __DIR__, 4 );
	$out   = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	$paths = array();
	foreach ( $files as $file ) {
		$paths[] = str_replace( '\\', '/', $file->getPathname() );
	}
	sort( $paths );
	foreach ( $paths as $path ) {
		$rel = ltrim( substr( $path, strlen( $root ) ), '/' );
		if ( 0 === strpos( $rel, '.git/' ) || 0 === strpos( $rel, 'tests/' ) || false !== strpos( $rel, '/tests/' ) || false !== strpos( $rel, '/vendor/' ) || false !== strpos( $rel, '.min.' ) ) {
			continue;
		}
		$texts = array();
		if ( '.php' === substr( $rel, -4 ) ) {
			$texts = ow_php_texts( $path );
		} elseif ( '.js' === substr( $rel, -3 ) ) {
			$texts = ow_js_texts( $path );
		}
		foreach ( $texts as $text ) {
			$out[] = array( 'file' => $rel, 'line' => $text['line'], 'text' => $text['text'] );
		}
	}
	return $out;
}

/**
 * The texts that hold a pattern, as "file:line: text".
 *
 * @param array[] $texts   ow_texts().
 * @param string  $pattern A regular expression.
 * @return string[]
 */
function ow_hits( array $texts, $pattern ) {
	$out = array();
	foreach ( $texts as $text ) {
		if ( preg_match( $pattern, $text['text'] ) ) {
			$out[] = $text['file'] . ':' . $text['line'] . ': ' . trim( (string) preg_replace( '/\s+/', ' ', $text['text'] ) );
		}
	}
	return $out;
}

$texts = ow_texts();

if ( in_array( '--left', (array) ( $argv ?? array() ), true ) ) {
	// Not a test run: the list for a person to read. Only texts that read as words (a space in them), so the code's own
	// names ('cleared_date', 'fh-cr-release') stay out.
	$sentences = array_values(
		array_filter(
			$texts,
			static function ( $text ) {
				return false !== strpos( trim( $text['text'] ), ' ' ) && ! preg_match( '/^\s*(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|SHOW|WHERE|LEFT JOIN|INNER JOIN|ORDER BY|GROUP BY)\b/', $text['text'] );
			}
		)
	);
	$look      = array(
		'release / released'                  => '/(?<![\w\-.#$>])releas(e|ed|es|ing)\b(?![\-_(])/i',
		'cleared / clear date'                => '/(?<![\w\-.#$>_\'])(cleared|uncleared)\b(?![\-_(\'])/i',
		'check-in / checked in'               => '/\bcheck(ed)?[\s\-]in\b/i',
		'sale date / on sale / for sale date' => '/\bsale[\s\-](ready|date)|\bgoes? on sale\b|\bsale-ready\b/i',
		'arrival / arrived date'              => '/\barrival (date|day)\b/i',
		'batch (a fish order, or a group)'    => '/\bbatch(es)?\b/i',
		'"date" where the screens say "day"'  => '/\b(Received|Finished QT|Ready to ship|ready-to-ship) dates?\b|\bdate unknown\b/i',
		'ready-to-ship (hyphens, small r)'    => '/ready-to-ship|\bready date\b/i',
	);
	foreach ( $look as $name => $pattern ) {
		$hits = ow_hits( $sentences, $pattern );
		echo "\n== " . $name . ': ' . count( $hits ) . "\n";
		foreach ( $hits as $hit ) {
			echo '  ' . ( strlen( $hit ) > 300 ? substr( $hit, 0, 300 ) . '…' : $hit ) . "\n";
		}
	}
	exit( 0 );
}

/* ------------------------------------------------------------------ */
/*  1. History                                                         */
/* ------------------------------------------------------------------ */

// The stored notes are those written since the first version: nothing is rewritten, the words are made on the page.
check_same( 'History: a Finished QT day (stored "cleared:2026-11-27")', 'Finished QT day set to 11-27-26', Admin::event_text( array( 'type' => 'clear', 'note' => 'cleared:2026-11-27' ) ) );
check_same( 'History: an older entry with no day in its note', 'Finished QT', Admin::event_text( array( 'type' => 'clear' ) ) );
check_same( 'History: the Finished QT day taken away (an entry that reverses the first one, so marked "undo")', 'Finished QT day removed (undo)', Admin::event_text( array( 'type' => 'clear', 'qty' => -1, 'note' => 'undo of #4' ) ) );
check_same( 'History: finished QT, the day not known (stored "cleared:unknown")', 'Finished QT (day not recorded)', Admin::event_text( array( 'type' => 'clear', 'note' => 'cleared:unknown' ) ) );
check_same( 'History: a group\'s own Ready to ship day (stored "sale_ready:2026-12-21")', 'Ready to ship day set to 12-21-26', Admin::event_text( array( 'type' => 'note', 'note' => 'sale_ready:2026-12-21' ) ) );
check_same( 'History: … taken away again', 'own Ready to ship day removed (the fish order\'s day applies)', Admin::event_text( array( 'type' => 'note', 'note' => 'sale_ready:' ) ) );
check_same( 'History: the Received day set by hand (stored "checkin:2026-04-01")', 'Received day set to 04-01-26', Admin::event_text( array( 'type' => 'note', 'note' => 'checkin:2026-04-01' ) ) );
check_same( 'History: … put back', 'Received day back to the day it arrived', Admin::event_text( array( 'type' => 'note', 'note' => 'checkin:' ) ) );
$already = array( 'type' => 'arrival', 'qty' => 10, 'to_tank_number' => 311, 'source' => 'existing', 'note' => 'arrived:unknown' );
check_same( 'History: fish added as already here, the day they came not known', '10 added as already here in Tank 311 (Received day unknown)', Admin::event_text( $already ) );
check_same( 'History: what was right stays: an arrival, a loss, a move, a recount, a note', array( '5 received into Tank 521', '2 lost (doa)', 'moved Tank 521 → Tank 121', 'recount: 4', 'note: looking thin' ), array( Admin::event_text( array( 'type' => 'arrival', 'qty' => 5, 'to_tank_number' => 521 ) ), Admin::event_text( array( 'type' => 'loss', 'qty' => 2, 'note' => 'doa' ) ), Admin::event_text( array( 'type' => 'move', 'qty' => null, 'from_tank_number' => 521, 'to_tank_number' => 121 ) ), Admin::event_text( array( 'type' => 'count', 'qty' => 4 ) ), Admin::event_text( array( 'type' => 'note', 'note' => 'looking thin' ) ) ) );

$every = array(
	Admin::event_text( array( 'type' => 'clear', 'note' => 'cleared:2026-11-27' ) ),
	Admin::event_text( array( 'type' => 'clear' ) ),
	Admin::event_text( array( 'type' => 'clear', 'qty' => -1 ) ),
	Admin::event_text( array( 'type' => 'clear', 'note' => 'cleared:unknown' ) ),
	Admin::event_text( array( 'type' => 'note', 'note' => 'sale_ready:2026-12-21' ) ),
	Admin::event_text( array( 'type' => 'note', 'note' => 'sale_ready:' ) ),
	Admin::event_text( array( 'type' => 'note', 'note' => 'checkin:2026-04-01' ) ),
	Admin::event_text( array( 'type' => 'note', 'note' => 'checkin:' ) ),
	Admin::event_text( $already ),
);
check( 'History: no sentence says cleared, sale date, check-in or arrival date', ! preg_grep( '/clear|sale date|check-in|arrival/i', $every ), fh_test_export( $every ) );

// The coloured tag: a word, not the stored type.
$tag = method_exists( Admin::class, 'event_tag' );
check( 'History: the tag is made by Admin::event_tag()', $tag );
if ( $tag ) {
	check_same(
		'History: the tags — Received, Moved, Lost, Shipped, Finished QT, Count, Note',
		array( 'Received', 'Moved', 'Lost', 'Shipped', 'Finished QT', 'Count', 'Note' ),
		array(
			Admin::event_tag( array( 'type' => 'arrival', 'qty' => 5 ) ),
			Admin::event_tag( array( 'type' => 'move' ) ),
			Admin::event_tag( array( 'type' => 'loss', 'qty' => 1 ) ),
			Admin::event_tag( array( 'type' => 'sold', 'qty' => 2 ) ),
			Admin::event_tag( array( 'type' => 'clear', 'note' => 'cleared:2026-11-27' ) ),
			Admin::event_tag( array( 'type' => 'count', 'qty' => 4 ) ),
			Admin::event_tag( array( 'type' => 'note', 'note' => 'looking thin' ) ),
		)
	);
	check_same( 'History: a note that sets a day is tagged with that day', array( 'Ready to ship', 'Received' ), array( Admin::event_tag( array( 'type' => 'note', 'note' => 'sale_ready:2026-12-21' ) ), Admin::event_tag( array( 'type' => 'note', 'note' => 'checkin:2026-04-01' ) ) ) );
	check_same( 'History: a fish its order took out keeps "Shipped" / "Back in the tank"', array( 'Shipped', 'Back in the tank' ), array( Admin::event_tag( array( 'type' => 'sold', 'qty' => 2, 'note' => 'order:1234 item:5' ) ), Admin::event_tag( array( 'type' => 'sold', 'qty' => -2, 'note' => 'order:1234 item:5' ) ) ) );
	check_same( 'History: a kind of entry the screen does not know is shown as stored, never blank', 'weighed', Admin::event_tag( array( 'type' => 'weighed' ) ) );
}

// Under the name: where the entry came from.
$from = method_exists( Admin::class, 'event_source_label' );
check( 'History: where an entry came from is made by Admin::event_source_label()', $from );
if ( $from ) {
	check_same(
		'History: under the name — by hand, from a fish order, added as already here, on the phone, by voice, from the workbook',
		array( 'by hand', 'from a fish order', 'added as already here', 'on the phone', 'by voice', 'from the workbook' ),
		array_map( array( Admin::class, 'event_source_label' ), array( 'manual', 'order', 'existing', 'qr', 'voice', 'import' ) )
	);
	check_same( 'History: nothing stored, nothing said; anything else as it is stored', array( '', 'robot' ), array( Admin::event_source_label( '' ), Admin::event_source_label( 'robot' ) ) );
}
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/events.php' );
check( 'History: the page prints neither the stored type nor the stored source', false === strpos( $view, "esc_html( \$fh_event['source'] )" ) && false === strpos( $view, "esc_html( \$fh_log['source'] )" ) && false === strpos( $view, ": \$fh_event['type'] )" ) );

// The phone reads a spoken "clear" back in the same words.
$said = Parser::summary( array( 'intent' => 'clear', 'species' => array( 'name' => 'Invented Cardinalfish' ), 'tank' => 521, 'needs' => array() ) );
check_same( 'the phone, a spoken "clear": "… finished QT today"', 'Invented Cardinalfish in Tank 521 finished QT today', $said );

/* ------------------------------------------------------------------ */
/*  2. The badge help                                                  */
/* ------------------------------------------------------------------ */

$help = Reserve::state_words( 'invoiced' )['help'];
check( 'ON INVOICE (UNPAID): the help says you are asked about the fish when the invoice is cancelled', false !== stripos( $help, 'you are asked' ) && false !== stripos( $help, 'cancelled' ), $help );
check( '… and no longer that the stock must be raised by hand afterwards', false === stripos( $help, 'not changed' ) && false === stripos( $help, 'show as ready again' ), $help );
check( '… paid = RESERVED, as before', false !== stripos( $help, 'reserved' ), $help );
check_same( 'a group in the Spa past its day: "Ready to ship day passed, still in the Spa"', 'Ready to ship day passed, still in the Spa', Reserve::late_words()['label'] );
$all_help = array( Reserve::state_words( 'cleared' )['help'], Reserve::state_words( 'ready' )['help'], Reserve::late_words()['help'] );
check( 'the other badges: "Ready to ship day", one spelling', 3 === count( preg_grep( '/Ready to ship day/', $all_help ) ) && ! preg_grep( '/ready-to-ship|ready date/i', $all_help ), fh_test_export( $all_help ) );
check( 'READY says both halves of the rule: the day has come and the fish stand in a Clean Room tank', false !== stripos( Reserve::state_words( 'ready' )['help'], 'Clean Room' ), Reserve::state_words( 'ready' )['help'] );

/* ------------------------------------------------------------------ */
/*  3. The phone's Move picker                                         */
/* ------------------------------------------------------------------ */

/** A tank with one group in it. */
function ow_tank( $id, $number, array $building, array $stay ) {
	return array(
		'id'          => $id,
		'number'      => $number,
		'building_id' => (int) $building['id'],
		'building'    => $building,
		'level'       => 1,
		'sort'        => 0,
		'status'      => 'active',
		'size_label'  => '',
		'in_qt'       => 'in_qt' === $stay['status'] ? 1 : 0, // What the store counts: the group's stored status, whatever the room.
		'occupants'   => array( array_merge( array( 'id' => $id, 'species' => 'Invented Hermit Crab', 'qty_live' => 10, 'reserved' => 0, 'on_invoice' => 0, 'stand_area' => (string) $building['area'] ), $stay ) ),
	);
}

$b300  = array( 'id' => 3, 'number' => 300, 'name' => '', 'area' => 'clean', 'status' => 'active', 'sort' => 0 );
$b500  = array( 'id' => 5, 'number' => 500, 'name' => '', 'area' => 'spa', 'status' => 'active', 'sort' => 0 );
$tanks = array(
	ow_tank( 31, 311, $b300, array( 'status' => 'in_qt' ) ), // Added as already here: no Finished QT day on record, standing in the Clean Room.
	ow_tank( 51, 511, $b500, array( 'status' => 'in_qt' ) ),
	ow_tank( 52, 512, $b500, array( 'status' => 'cleared', 'sale_ready' => true ) ), // Its day typed while it stayed in the Spa.
);
$grid  = Front_Desk::grid( array( $b300, $b500 ), $tanks, 0 );
$in_qt = array();
foreach ( $grid as $area ) {
	foreach ( $area['buildings'] as $building ) {
		$in_qt[ (int) $building['number'] ] = (int) $building['inQt'];
	}
}
check_same( 'Move picker: a Clean Room building is never flagged "in QT" (its group reads FINISHED QT, day not recorded)', 0, $in_qt[300] ?? null );
check_same( 'Move picker: a Spa building counts every group standing in it', 2, $in_qt[500] ?? null );

/* ------------------------------------------------------------------ */
/*  4. One group, two groups                                           */
/* ------------------------------------------------------------------ */

$count = method_exists( Admin::class, 'groups_count_text' );
check( 'Fish groups: the count line is made by Admin::groups_count_text()', $count );
if ( $count ) {
	check_same( 'Fish groups: "1 group in the tanks", never "1 groups"', '1 group in the tanks · earliest Received first', Admin::groups_count_text( array(), 1 ) );
	check_same( 'Fish groups: 0 and 2 groups', array( '0 groups in the tanks · earliest Received first', '2 groups in the tanks · earliest Received first' ), array( Admin::groups_count_text( array(), 0 ), Admin::groups_count_text( array(), 2 ) ) );
	check_same( 'Fish groups: the filter without a day — "Ready to ship day"', array( '1 group in the tanks without a Ready to ship day · earliest Received first', '3 groups in the tanks without a Ready to ship day · earliest Received first' ), array( Admin::groups_count_text( array( 'no_sale' => 1 ), 1 ), Admin::groups_count_text( array( 'no_sale' => 1 ), 3 ) ) );
	$one = array();
	foreach ( array( array( 'past_due' => 'record' ), array( 'past_due' => 'suggested' ), array( 'past_due' => '1' ), array( 'needs_id' => 1 ), array( 'ready' => 1 ), array( 'no_sale' => 1 ), array() ) as $filters ) {
		$one[] = Admin::groups_count_text( $filters, 1 );
	}
	check( 'Fish groups: every filter reads "1 group", and each has its own line', 7 === count( array_unique( $one ) ) && 7 === count( preg_grep( '/^1 group /', $one ) ), fh_test_export( $one ) );
}
check( 'Fish groups: the page asks Admin::groups_count_text()', false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/views/stays.php' ), 'Admin::groups_count_text(' ) );

/* ------------------------------------------------------------------ */
/*  5. No old word in any text a person reads                          */
/* ------------------------------------------------------------------ */

$old = array(
	'"ready-to-ship" (the screens say "Ready to ship day")' => '/ready-to-ship/i',
	'"Ready to ship date" / "ready date"'                  => '/\bready to ship dates?\b|\bready dates?\b/i',
	'"cleared date" / "cleared today"'                     => '/\bcleared (date|today)\b|\bcleared \(date/i',
	'"sale date"'                                          => '/\bsale dates?\b/i',
	'"check-in date"'                                      => '/\bcheck-in dates?\b/i',
	'"arrival date"'                                       => '/\barrival dates?\b/i',
	'"goes on sale" (nothing puts a fish on sale by itself)' => '/\bgoes on sale\b/i',
	'"this batch" (a fish order)'                          => '/\bthis batch\b/i',
);
foreach ( $old as $name => $pattern ) {
	$hits = ow_hits( $texts, $pattern );
	check( 'no text a person reads says ' . $name, ! $hits, count( $hits ) . ' left: ' . implode( ' | ', array_slice( $hits, 0, 6 ) ) );
}
// "release / released": the Coming Soon section still says it (its own wording is a question for the owner, listed by
// --left); nowhere else may a sentence say it.
$released = array_values(
	array_filter(
		ow_hits( $texts, '/(?<![\w\-.#$>])releas(e|ed|es|ing)\b(?![\-_(])/i' ),
		static function ( $hit ) {
			$text = (string) substr( $hit, (int) strpos( $hit, ': ' ) + 2 );
			return false !== strpos( $text, ' ' ) && ! preg_match( '/coming[\s\-]soon/i', $hit ) && false === strpos( $text, 'value="release"' );
		}
	)
);
check( 'no sentence outside Coming Soon says "release" or "released"', ! $released, implode( ' | ', $released ) );
check( 'the search read the plugin (a few thousand texts, the History page among them)', count( $texts ) > 3000 && (bool) ow_hits( $texts, '/Fish group history/' ), (string) count( $texts ) );

fh_finish();
