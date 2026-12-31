<?php
/**
 * The tank log, put right (0.46.44): a dose or a reading logged on the day
 * it was done ("Done on another day?", "Log a dose or reading from an
 * earlier day"), and an entry corrected, removed or put back.
 *
 * How it is stored. The entry itself is changed in place, so every screen
 * that reads the log reads it as it is now and never as it was: a new day,
 * amount or text on the same row; its id, its water, who entered it and
 * when stay. A removed one becomes a note "Removed: …", which counts for
 * nothing. Beside it, in the same transaction, one more note is written in
 * the same water: a sentence, and behind it a mark with everything the
 * entry was (trace_note()), so History can say "changed 12-31-26 by …: was
 * 2 g on 12-30-26" and a removed entry can be put back exactly. No new
 * table, column or option.
 *
 * What never changes here: the medication and the water (remove the entry
 * and log the right one), an answer of the red box (it has its own "Take
 * back"), the record of a fish order not checked in yet.
 *
 * Shop stock, prices and customer texts are not named in this file.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Log_Edit
 */
class Log_Edit {

	/**
	 * Before the hidden part of a removed entry, and of the note that says
	 * what an entry was.
	 *
	 * @var string
	 */
	const MARK = ' · logedit:';

	/**
	 * What a change was.
	 *
	 * @var string[]
	 */
	const VERBS = array( 'edit', 'gone', 'back' );

	/**
	 * The acts, on the desk and on the phone.
	 *
	 * @var string[]
	 */
	const ACTS = array( 'log_late', 'log_edit', 'log_remove', 'log_back' );

	/**
	 * How far back a late dose or reading may go in a building when its fish
	 * do not reach further: as far as the red box looks back.
	 *
	 * @var int
	 */
	const LATE_DAYS = Missed::LOOK_BACK;

	/**
	 * Most entries of today listed under a block.
	 *
	 * @var int
	 */
	const TODAY_ROWS = 10;

	/**
	 * Rows of the tank log on one page of History.
	 *
	 * @var int
	 */
	const PER_PAGE = 100;

	/* ============================================================== */
	/*  An entry, read (pure)                                          */
	/* ============================================================== */

	/**
	 * A short token of an entry as it is: the page that shows it posts it
	 * back, and a change is written only while it still fits.
	 *
	 * @param array $row Log row (id, kind, value, note, logged_at), as read or hydrated.
	 * @return string 12 hex characters.
	 */
	public static function sig( array $row ) {
		$value = isset( $row['value'] ) && is_numeric( $row['value'] ) ? number_format( (float) $row['value'], 3, '.', '' ) : '';
		return substr( sha1( (int) ( $row['id'] ?? 0 ) . '|' . (string) ( $row['kind'] ?? '' ) . '|' . $value . '|' . (string) ( $row['note'] ?? '' ) . '|' . (string) ( $row['logged_at'] ?? '' ) ), 0, 12 );
	}

	/**
	 * A note without the hidden part.
	 *
	 * @param string $note Log note.
	 * @return string
	 */
	public static function strip( $note ) {
		$at = strrpos( (string) $note, self::MARK );
		return false === $at ? (string) $note : rtrim( substr( (string) $note, 0, $at ) );
	}

	/**
	 * Whether an entry is one that was removed.
	 *
	 * @param array $row Log row.
	 * @return bool
	 */
	public static function is_removed( array $row ) {
		$end = self::MARK . 'removed';
		return 'note' === (string) ( $row['kind'] ?? '' ) && substr( (string) ( $row['note'] ?? '' ), -strlen( $end ) ) === $end;
	}

	/**
	 * The hidden part of the note that says what an entry was.
	 *
	 * @param string $verb edit | gone | back.
	 * @param array  $row  The entry as it was.
	 * @return string
	 */
	public static function trace_mark( $verb, array $row ) {
		return self::MARK . implode(
			'|',
			array(
				(string) $verb,
				'#' . (int) $row['id'],
				(string) $row['kind'],
				isset( $row['value'] ) && is_numeric( $row['value'] ) ? number_format( (float) $row['value'], 3, '.', '' ) : '',
				(string) $row['logged_at'],
				rawurlencode( (string) $row['note'] ), // Encoded: no other mark in it can be found by its own reader.
			)
		);
	}

	/**
	 * Read such a note (pure).
	 *
	 * @param string $note Log note.
	 * @return array{verb: string, of: int, kind: string, value: float|null, logged_at: string, note: string}|null
	 */
	public static function parse_trace( $note ) {
		$at = strrpos( (string) $note, self::MARK );
		if ( false === $at ) {
			return null;
		}
		$bits = explode( '|', substr( (string) $note, $at + strlen( self::MARK ) ) );
		if ( 6 !== count( $bits ) || ! in_array( $bits[0], self::VERBS, true ) || 1 !== preg_match( '/^#[1-9]\d*$/', $bits[1] ) || ! in_array( $bits[2], Store::LOG_KINDS, true ) || 1 !== preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $bits[4] ) ) {
			return null;
		}
		return array(
			'verb'      => $bits[0],
			'of'        => (int) substr( $bits[1], 1 ),
			'kind'      => $bits[2],
			'value'     => is_numeric( $bits[3] ) ? (float) $bits[3] : null,
			'logged_at' => $bits[4],
			'note'      => rawurldecode( $bits[5] ),
		);
	}

	/**
	 * What an entry is, for its correction (pure): dose (with an amount),
	 * tick (a line ticked done, a test, a water change, a feeding), copper (a
	 * reading), note (typed) — or one that is not corrected here: answer
	 * (the red box), early (a fish order not checked in yet), removed,
	 * trace.
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	public static function kind_of( array $row ) {
		$kind = (string) ( $row['kind'] ?? 'note' );
		$note = (string) ( $row['note'] ?? '' );
		if ( 'copper' === $kind ) {
			return 'copper';
		}
		if ( 'note' !== $kind ) {
			return 'dose' === $kind && isset( $row['value'] ) && is_numeric( $row['value'] ) ? 'dose' : 'tick';
		}
		if ( self::is_removed( $row ) ) {
			return 'removed';
		}
		if ( null !== self::parse_trace( $note ) ) {
			return 'trace';
		}
		if ( null !== Missed::parse( $note ) ) {
			return 'answer';
		}
		return null !== Early_Qt::parse( $note ) ? 'early' : 'note';
	}

	/**
	 * Why an entry is not corrected or removed here ('' = it is).
	 *
	 * @param array  $row   Log row (created_at, when it is known).
	 * @param string $today Site date.
	 * @return string
	 */
	public static function why_not( array $row, $today ) {
		switch ( self::kind_of( $row ) ) {
			case 'answer':
				$marker = Missed::parse( (string) $row['note'] );
				if ( 'off' === $marker['verb'] ) {
					return __( 'This is an answer from the red box, taken back. It stays as it is.', 'fishotel-misc-plugin' );
				}
				$day = '' !== (string) ( $row['created_at'] ?? '' ) ? Replay::event_date( (string) $row['created_at'], Clean_Room::timezone() ) : (string) $today;
				return strcmp( $day, Replay::add_days( (string) $today, 1 - Missed::ANSWERED_DAYS ) ) >= 0
					? __( 'This is an answer from the red box. Take it back on To do, under “Answered lately”.', 'fishotel-misc-plugin' )
					: __( 'This is an answer from the red box, older than 7 days. It stays as it is.', 'fishotel-misc-plugin' );
			case 'early':
				return __( 'This belongs to a fish order not checked in yet. Change it on the fish order.', 'fishotel-misc-plugin' );
			case 'removed':
				return __( 'This entry was removed. Put it back first, then change it.', 'fishotel-misc-plugin' );
			case 'trace':
				return __( 'This says what was changed. It stays as it is.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * The same in a word or two, beside a row of History.
	 *
	 * @param array  $row   Log row.
	 * @param string $today Site date.
	 * @return string
	 */
	public static function why_short( array $row, $today ) {
		if ( 'early' === self::kind_of( $row ) ) {
			return __( 'change it on the fish order', 'fishotel-misc-plugin' );
		}
		return self::why_not( $row, $today ) === __( 'This is an answer from the red box. Take it back on To do, under “Answered lately”.', 'fishotel-misc-plugin' )
			? __( 'answer · take it back on To do', 'fishotel-misc-plugin' )
			: __( 'answer', 'fishotel-misc-plugin' );
	}

	/**
	 * What a removed entry was, without the word in front.
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	public static function removed_text( array $row ) {
		$text  = self::text_of( $row );
		/* translators: %s: the entry */
		$front = rtrim( sprintf( __( 'Removed: %s', 'fishotel-misc-plugin' ), '' ) );
		return 0 === strpos( $text, $front ) ? ltrim( substr( $text, strlen( $front ) ) ) : $text;
	}

	/**
	 * The amount an entry's dose was logged with: what its text says ("2 g"),
	 * else its number in the medication's own unit.
	 *
	 * @param array $row  Log row.
	 * @param array $meds key => medication.
	 * @return array{0: float, 1: string}|null
	 */
	public static function amount_of( array $row, array $meds ) {
		if ( 'dose' !== self::kind_of( $row ) ) {
			return null;
		}
		$said = Shelf::note_amount( (string) $row['note'] );
		if ( null !== $said ) {
			return $said;
		}
		$med = Medications::get( (string) self::med_of( $row, $meds ), $meds );
		return array( (float) $row['value'], $med ? Shelf::typed_unit( (string) $med['unit'] ) : 'g' );
	}

	/**
	 * The medication an entry of kind dose names ('' = none on the list, or
	 * several).
	 *
	 * @param array $row  Log row.
	 * @param array $meds key => medication.
	 * @return string
	 */
	public static function med_of( array $row, array $meds ) {
		if ( 'dose' !== (string) ( $row['kind'] ?? '' ) ) {
			return '';
		}
		$note = Import::strip_marker( (string) ( $row['note'] ?? '' ) );
		if ( ! isset( $row['value'] ) && Todo::combo( Todo::key_label( $note ) ) ) {
			return '';
		}
		return (string) Medications::key_for( explode( ' · ', $note, 2 )[0], $meds );
	}

	/**
	 * What an entry says, short: "Metronidazole 5.1 g", "copper 2.4", "water
	 * change 25 %", "note “…”".
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	public static function text_of( array $row ) {
		$note = self::plain( (string) ( $row['note'] ?? '' ) );
		$kind = self::kind_of( $row );
		if ( 'copper' === $kind ) {
			return 'copper ' . ( isset( $row['value'] ) && is_numeric( $row['value'] ) ? self::reading( (float) $row['value'] ) : '?' );
		}
		if ( 'dose' === $kind ) {
			return self::cut( explode( ' · ', $note, 2 )[0] );
		}
		if ( 'tick' === $kind ) {
			$label = Todo::key_label( $note );
			/* translators: %s: the step that was ticked */
			return self::cut( '' !== $label ? $label : str_replace( '_', ' ', (string) $row['kind'] ) );
		}
		/* translators: %s: what was typed */
		return 'note' === $kind ? sprintf( __( 'note “%s”', 'fishotel-misc-plugin' ), self::cut( $note ) ) : self::cut( $note );
	}

	/** A reading as History shows it: "2.4". */
	private static function reading( $value ) {
		return Dose::num( (float) $value, 3 );
	}

	/**
	 * A note as a person reads it: no hidden part of any kind — and none that
	 * could be read as one again.
	 *
	 * @param string $note Log note.
	 * @return string
	 */
	public static function plain( $note ) {
		return trim( self::unmarked( Early_Qt::strip( Missed::strip( Import::strip_marker( self::strip( $note ) ) ) ) ) );
	}

	/** A text that no reader can take for one with a hidden part. */
	private static function unmarked( $text ) {
		return str_ireplace( array( 'missed:', 'earlyqt:', 'logedit:', Import::MARKER ), array( 'missed :', 'earlyqt :', 'logedit :', 'import :' ), (string) $text );
	}

	private static function cut( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		return function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > 120 ? mb_substr( $text, 0, 119, 'UTF-8' ) . '…' : $text;
	}

	/**
	 * The site day of an entry.
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	public static function day_of( array $row ) {
		return '' !== (string) ( $row['logged_at'] ?? '' ) ? (string) Replay::event_date( (string) $row['logged_at'], Clean_Room::timezone() ) : '';
	}

	/**
	 * What History says beside a changed entry: "changed 12-31-26 09:20 by
	 * Pat: was 2 g on 12-31-26" — one line per change, the oldest first.
	 *
	 * @param array[] $changes Store::entry_changes().
	 * @param array   $meds    key => medication.
	 * @return array<int, string[]> By the entry's id.
	 */
	public static function change_lines( array $changes, array $meds ) {
		$out = array();
		foreach ( $changes as $change ) {
			$was = self::parse_trace( (string) $change['note'] );
			if ( null === $was ) {
				continue;
			}
			$when = Admin::site_time( (string) $change['logged_at'] );
			$who  = '' !== (string) ( $change['actor_name'] ?? '' ) ? (string) $change['actor_name'] : '—';
			if ( 'gone' === $was['verb'] ) {
				/* translators: 1: date and time, 2: name */
				$line = sprintf( __( 'removed %1$s by %2$s', 'fishotel-misc-plugin' ), $when, $who );
			} elseif ( 'back' === $was['verb'] ) {
				/* translators: 1: date and time, 2: name */
				$line = sprintf( __( 'put back %1$s by %2$s', 'fishotel-misc-plugin' ), $when, $who );
			} else {
				$amount = self::amount_of( $was, $meds );
				$kind   = self::kind_of( $was );
				$text   = null !== $amount ? Dose::num( $amount[0], 2 ) . ' ' . $amount[1] : ( 'copper' === $kind ? self::reading( (float) $was['value'] ) : ( 'note' === $kind ? '“' . self::cut( self::plain( $was['note'] ) ) . '”' : '' ) );
				/* translators: 1: date and time, 2: name, 3: what it said before ("2 g on 12-31-26") */
				$line = sprintf( __( 'changed %1$s by %2$s: was %3$s', 'fishotel-misc-plugin' ), $when, $who, trim( $text . ' ' . sprintf( /* translators: %s: date */ __( 'on %s', 'fishotel-misc-plugin' ), Dates::us( self::day_of( $was ) ) ) ) );
			}
			$out[ $was['of'] ][] = $line;
		}
		return $out;
	}

	/* ============================================================== */
	/*  Which days (pure)                                              */
	/* ============================================================== */

	/**
	 * The first day a dose or reading may be logged on in a water.
	 *
	 * A building: 30 days back, or — when that is earlier — three days before
	 * the first QT start or Received day of the fish in quarantine there,
	 * the ones not checked in yet too (what the missed steps read). A
	 * temporary tank: the day it was set up, or its first treatment day when
	 * that is earlier; before that it was other water. Never more than
	 * Missed::READ_FLOOR days back.
	 *
	 * @param string  $water b<building id> | s<setup id>.
	 * @param string  $today Site date.
	 * @param array[] $tanks Every tank (a slot with its setup).
	 * @param array[] $stays Open groups.
	 * @param array[] $early Early_Qt::stand_ins().
	 * @return string Y-m-d.
	 */
	public static function floor_day( $water, $today, array $tanks, array $stays, array $early = array() ) {
		$floor = Replay::add_days( (string) $today, -Missed::READ_FLOOR );
		if ( 's' === substr( (string) $water, 0, 1 ) ) {
			foreach ( $tanks as $tank ) {
				if ( Missed::tank_water( $tank ) === (string) $water ) {
					return self::setup_floor( (array) $tank['setup'], $floor );
				}
			}
			return (string) $today;
		}
		$from   = Replay::add_days( (string) $today, -self::LATE_DAYS );
		$within = array();
		foreach ( $tanks as $tank ) {
			if ( Missed::tank_water( $tank ) === (string) $water ) {
				$within[ (int) $tank['id'] ] = true;
			}
		}
		$here = Early_Qt::in_water( $early, $water );
		foreach ( $stays as $stay ) {
			if ( isset( $within[ (int) ( $stay['tank_id'] ?? 0 ) ] ) && (int) ( $stay['qty_live'] ?? 0 ) > 0 && 'in_qt' === (string) ( $stay['status'] ?? '' ) ) {
				$here[] = $stay;
			}
		}
		$dated = array_filter(
			$here,
			static function ( $stay ) {
				return Replay::is_date( $stay['qt_start_date'] ?? null ) || Replay::is_date( $stay['checkin_date'] ?? null );
			}
		);
		$read = $dated ? Store::missed_read_from( (string) $today, $dated ) : $from;
		return strcmp( $read, $from ) < 0 ? $read : $from;
	}

	/**
	 * The first day of a temporary tank's water.
	 *
	 * @param array  $setup Setup (created_at, start_date).
	 * @param string $floor Never before this day.
	 * @return string
	 */
	private static function setup_floor( array $setup, $floor ) {
		$first = '' !== (string) ( $setup['created_at'] ?? '' ) ? (string) Replay::event_date( (string) $setup['created_at'], Clean_Room::timezone() ) : '';
		$start = (string) ( $setup['start_date'] ?? '' );
		if ( Replay::is_date( $start ) && ( '' === $first || strcmp( $start, $first ) < 0 ) ) {
			$first = $start;
		}
		return '' === $first || strcmp( $first, (string) $floor ) < 0 ? (string) $floor : $first;
	}

	/**
	 * The days an entry may be moved to: as far back as a late one, and 30
	 * days before the day it stands on; to today — of a temporary tank from
	 * its first day to today, or to the day it was taken down.
	 *
	 * @param array      $row   Log row.
	 * @param string     $first floor_day() of its water ('' = not known: a water that is gone).
	 * @param string     $today Site date.
	 * @param array|null $setup The setup it was logged in (a temporary tank's entry).
	 * @return array{min: string, max: string}
	 */
	public static function edit_days( array $row, $first, $today, $setup = null ) {
		$floor = Replay::add_days( (string) $today, -Missed::READ_FLOOR );
		$own   = self::day_of( $row );
		$max   = (string) $today;
		if ( is_array( $setup ) ) {
			$min    = self::setup_floor( $setup, $floor );
			$closed = '' !== (string) ( $setup['closed_at'] ?? '' ) ? (string) Replay::event_date( (string) $setup['closed_at'], Clean_Room::timezone() ) : '';
			$max    = '' !== $closed && strcmp( $closed, $max ) < 0 ? $closed : $max;
		} else {
			$min = '' !== (string) $first ? (string) $first : Replay::add_days( (string) $today, -self::LATE_DAYS );
			$was = Replay::is_date( $own ) ? Replay::add_days( $own, -self::LATE_DAYS ) : $min;
			$min = strcmp( $was, $min ) < 0 ? $was : $min;
			$min = strcmp( $min, $floor ) < 0 ? $floor : $min;
		}
		return array(
			'min' => $min,
			'max' => $max,
		);
	}

	/**
	 * Why a day is not one of these ('' = it is). The day an entry stands on
	 * already is always one.
	 *
	 * @param string $day   Y-m-d, as posted.
	 * @param array  $range min, max.
	 * @param string $today Site date.
	 * @param string $own   The day it stands on ('' = a new entry).
	 * @return string
	 */
	private static function day_error( $day, array $range, $today, $own = '' ) {
		if ( '' !== $own && $day === $own ) {
			return '';
		}
		if ( Replay::is_date( $day ) && strcmp( $day, (string) $today ) > 0 ) {
			return __( 'That day has not come yet.', 'fishotel-misc-plugin' );
		}
		if ( ! Replay::is_date( $day ) || strcmp( $day, $range['min'] ) < 0 || strcmp( $day, $range['max'] ) > 0 ) {
			return Missed::pick_words( $range['min'], $range['max'] );
		}
		return '';
	}

	/**
	 * The day offered first for a dose line: in a building whose missed steps
	 * are read, the earliest day before today on which a dose of its
	 * medication was due and is not logged (its run's next day, else the open
	 * red line of the step); else yesterday.
	 *
	 * @param array  $missed Missed::room().
	 * @param string $water  Water key.
	 * @param string $label  The line's step.
	 * @param array  $meds   key => medication.
	 * @param string $today  Site date.
	 * @param array  $range  min, max.
	 * @return string
	 */
	public static function first_day( array $missed, $water, $label, array $meds, $today, array $range ) {
		$found = array();
		foreach ( array_keys( Shelf::step_meds( $label, $meds ) ) as $med ) {
			foreach ( (array) ( $missed['waters'][ (string) $water ]['courses'][ $med ]['per_group'] ?? array() ) as $walk ) {
				if ( in_array( (string) ( $walk['state'] ?? '' ), array( 'last_day', 'broken' ), true ) ) {
					$found[] = (string) $walk['next_due'];
				}
			}
		}
		if ( ! $found ) {
			foreach ( Missed::items_of( $missed, $water ) as $item ) {
				if ( Protocol::tick_key( (string) ( $item['step'] ?? '' ) ) === Protocol::tick_key( $label ) ) {
					$found[] = (string) $item['due'];
				}
			}
		}
		return self::earliest( $found, $today, $range );
	}

	/**
	 * The day offered first for a copper reading: the earliest open red "No
	 * copper reading on …" of the water, else yesterday.
	 *
	 * @param array  $missed Missed::room().
	 * @param string $water  Water key.
	 * @param string $today  Site date.
	 * @param array  $range  min, max.
	 * @return string
	 */
	public static function first_reading_day( array $missed, $water, $today, array $range ) {
		$found = array();
		foreach ( Missed::items_of( $missed, $water ) as $item ) {
			if ( 'copper_test' === (string) $item['kind'] ) {
				$found[] = (string) $item['due'];
			}
		}
		return self::earliest( $found, $today, $range );
	}

	private static function earliest( array $days, $today, array $range ) {
		$days = array_filter(
			$days,
			static function ( $day ) use ( $today, $range ) {
				return Replay::is_date( $day ) && strcmp( $day, (string) $today ) < 0 && strcmp( $day, $range['min'] ) >= 0;
			}
		);
		sort( $days );
		return $days ? $days[0] : Replay::add_days( (string) $today, -1 );
	}

	/* ============================================================== */
	/*  What the screens show                                          */
	/* ============================================================== */

	/**
	 * The units an amount of a medication is typed in: the ones its own unit
	 * converts to — every unit for one that is only typed.
	 *
	 * @param array|null $medication The medication (null = not on the list).
	 * @return string[]
	 */
	public static function units_of( $medication ) {
		if ( ! is_array( $medication ) || 'typed' === (string) $medication['mode'] ) {
			return array_values( Medications::UNITS );
		}
		$out = array();
		foreach ( Medications::UNITS as $unit ) {
			if ( Dose::compatible( (string) $medication['unit'], $unit ) ) {
				$out[] = $unit;
			}
		}
		return $out;
	}

	/**
	 * To do with what this file adds, for the desk's page and the phone's
	 * (both draw the same keys): on the list 'late_meds' (what the folded
	 * line offers); on a block 'late' (its water, the days, and the lines of
	 * its schedule step_lines() names) and 'logged' (what was logged in that
	 * water today, for today or an earlier day); on an open dose line 'another' (day,
	 * boxes); on a done line 'entry' (the row that made it done, 0 = several).
	 * Everything comes from the rows the room was just read from
	 * (Store::room_seen()): nothing is read here.
	 *
	 * @param object     $store    Store (or stand-in).
	 * @param array      $list     Front_Desk::todo_screen(), on the desk with desk_doses() on it.
	 * @param array      $missed   Missed::room() of that list (empty = none).
	 * @param string     $today    Site date.
	 * @param array      $settings Settings.
	 * @param bool       $phone    The phone asks on its own sheet before a removal: each entry of today with that question.
	 * @return array The list.
	 */
	public static function dress( $store, array $list, array $missed, $today, array $settings, $phone = false ) {
		$seen = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		if ( ! is_array( $seen ) || (string) $seen['today'] !== (string) $today || empty( $list['blocks'] ) ) {
			return $list;
		}
		$meds  = Medications::from_settings( $settings );
		$early = (array) ( $seen['history']['early'] ?? array() );
		$by_id = self::by_id( (array) $seen['tanks'] );
		$rows  = array();
		$typed = array();
		foreach ( (array) $seen['rows'] as $row ) {
			$rows[ Missed::row_water( $row, $by_id ) ][] = $row;
		}
		foreach ( self::typed_today( (array) ( $seen['history']['logs'] ?? array() ), $today ) as $row ) {
			$typed[ Missed::row_water( $row, $by_id ) ][] = $row;
		}
		$places = array(); // The schedule of each building (a temporary tank has its own).
		foreach ( (array) $seen['buildings'] as $building ) {
			$places[ 'b' . (int) $building['id'] ] = $building;
		}
		$list['late_meds'] = array();
		foreach ( Medications::active( $meds ) as $medication ) {
			$list['late_meds'][] = array(
				'key'   => (string) $medication['key'],
				'label' => (string) $medication['label'],
				'unit'  => Shelf::typed_unit( (string) $medication['unit'] ),
				'units' => self::units_of( $medication ),
			);
		}
		foreach ( $list['blocks'] as $b => $block ) {
			$temp  = 'temp' === (string) ( $block['type'] ?? '' );
			$water = $temp ? 's' . (int) ( $block['setup_id'] ?? 0 ) : 'b' . (int) ( $block['building_id'] ?? 0 );
			$here  = $rows[ $water ] ?? array();
			$place = self::late_place( $water, $temp ? 0 : (int) $block['building_id'], $temp ? (int) $block['number'] : 0, $today, (array) $seen['tanks'], (array) $seen['stays'], $early );
			if ( $place ) {
				$place['reading_day']         = self::first_reading_day( $missed, $water, $today, $place );
				$place['steps']               = array();
				foreach ( self::step_lines( $temp ? (array) ( self::setup_of( (array) $seen['tanks'], $water )['steps'] ?? array() ) : Protocol::steps_for( (array) ( $places[ $water ] ?? array() ) ), $meds ) as $key => $step ) {
					$place['steps'][] = array(
						'key'   => (string) $key,
						'label' => (string) $step['label'],
					);
				}
				$list['blocks'][ $b ]['late'] = $place;
			}
			$logged = self::today_entries( array_merge( $here, $typed[ $water ] ?? array() ), $today, self::floor_day( $water, $today, (array) $seen['tanks'], (array) $seen['stays'], $early ), $temp ? self::setup_of( (array) $seen['tanks'], $water ) : null, $meds, self::water_name( (array) $seen['tanks'], $water ), $phone ? $seen : null, $settings );
			if ( $logged ) {
				$list['blocks'][ $b ]['logged'] = $logged;
			}
			foreach ( (array) ( $block['items'] ?? array() ) as $i => $item ) {
				if ( 'feed' === (string) ( $item['kind'] ?? '' ) ) {
					continue;
				}
				if ( ! empty( $item['done'] ) ) {
					$entry = self::entry_of( $item, $here, $meds );
					if ( null !== $entry ) {
						$list['blocks'][ $b ]['items'][ $i ]['entry'] = $entry;
					}
				} elseif ( $place && 'dose' === (string) $item['kind'] ) {
					$list['blocks'][ $b ]['items'][ $i ]['another'] = self::another( $item, (float) ( $block['gallons'] ?? 0 ), $missed, $water, $meds, $today, $place );
				}
			}
		}
		return $list;
	}

	/**
	 * Where and when a late entry may go: the water and its days — null when
	 * there is no earlier day (a temporary tank set up today).
	 *
	 * @param string  $water    Water key.
	 * @param int     $building Building id (0 = a temporary tank).
	 * @param int     $tank     The temporary tank's number (0 = a building).
	 * @param string  $today    Site date.
	 * @param array[] $tanks    Tanks.
	 * @param array[] $stays    Open groups.
	 * @param array[] $early    Stand-ins.
	 * @return array{water: string, scope: string, building: int, tank: int, min: string, max: string, day: string}|null
	 */
	private static function late_place( $water, $building, $tank, $today, array $tanks, array $stays, array $early ) {
		$min = self::floor_day( $water, $today, $tanks, $stays, $early );
		$max = Replay::add_days( (string) $today, -1 );
		return strcmp( $min, $max ) > 0 ? null : array(
			'water'    => (string) $water,
			'scope'    => (int) $building > 0 ? 'system' : 'tank',
			'building' => (int) $building,
			'tank'     => (int) $tank,
			'min'      => $min,
			'max'      => $max,
			'day'      => $max,
		);
	}

	/**
	 * The same for one tank's page on the phone (its Copper screen): the
	 * water it stands in, with the day a reading is offered for first.
	 *
	 * @param object $store  Store (its room was just read).
	 * @param array  $tank   The tank (with its building, a slot with its setup).
	 * @param array  $missed Missed::room().
	 * @param string $today  Site date.
	 * @return array|null
	 */
	public static function tank_place( $store, array $tank, array $missed, $today ) {
		$seen  = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		$water = Missed::tank_water( $tank );
		if ( ! is_array( $seen ) || (string) $seen['today'] !== (string) $today || '' === $water ) {
			return null;
		}
		$slot  = Layout::is_slot( $tank );
		$place = self::late_place( $water, $slot ? 0 : (int) $tank['building_id'], $slot ? (int) $tank['number'] : 0, $today, (array) $seen['tanks'], (array) $seen['stays'], (array) ( $seen['history']['early'] ?? array() ) );
		if ( $place ) {
			$place['reading_day'] = self::first_reading_day( $missed, $water, $today, $place );
		}
		return $place;
	}

	/**
	 * An open dose line, on another day: the day offered first and one box
	 * per medication it names, filled as the line's own box is; no box when
	 * it names none of the list (then the line itself is ticked for that
	 * day).
	 *
	 * @param array  $item    A To do item.
	 * @param float  $gallons The water.
	 * @param array  $missed  Missed::room().
	 * @param string $water   Water key.
	 * @param array  $meds    key => medication.
	 * @param string $today   Site date.
	 * @param array  $range   min, max.
	 * @return array{day: string, boxes: array[]}
	 */
	private static function another( array $item, $gallons, array $missed, $water, array $meds, $today, array $range ) {
		$label = (string) $item['label'];
		$combo = (bool) Todo::combo( $label );
		$boxes = array();
		foreach ( Shelf::step_meds( $label, $meds ) as $med => $part ) {
			if ( ! empty( $meds[ $med ]['retired'] ) ) {
				continue;
			}
			$box     = 'per_gallon' === (string) $meds[ $med ]['mode'] ? Dose::line_box( $part, $meds[ $med ], (float) $gallons, $meds ) : null;
			$boxes[] = array(
				'med'    => (string) $med,
				'name'   => $combo ? (string) $meds[ $med ]['label'] : '',
				'amount' => null !== $box ? $box['amount'] : '',
				'unit'   => null !== $box ? $box['unit'] : Shelf::typed_unit( (string) $meds[ $med ]['unit'] ),
				'units'  => null !== $box ? array() : self::units_of( $meds[ $med ] ), // Nothing suggested: the unit is chosen too.
			);
		}
		return array(
			'day'   => self::first_day( $missed, $water, $label, $meds, $today, $range ),
			'boxes' => $boxes,
		);
	}

	/**
	 * The entry that made a line done (pure): the latest dose of its
	 * medication today, else the latest reading (a copper test), else its
	 * tick. 0 = several (a line of several medications). Null when none of
	 * today's rows did.
	 *
	 * @param array   $item A done To do item.
	 * @param array[] $rows Today's rows of its water.
	 * @param array   $meds key => medication.
	 * @return int|null
	 */
	public static function entry_of( array $item, array $rows, array $meds ) {
		$label = (string) $item['label'];
		$named = 'dose' === (string) $item['kind'] ? Shelf::step_meds( $label, $meds ) : array();
		$found = array();
		$tick  = null;
		$read  = null;
		$later = static function ( $row, $than ) {
			return null === $than || strcmp( (string) $row['logged_at'], (string) $than['logged_at'] ) >= 0;
		};
		foreach ( $rows as $row ) {
			$kind = self::kind_of( $row );
			if ( 'dose' === $kind ) {
				$med = self::med_of( $row, $meds );
				if ( isset( $named[ $med ] ) && $later( $row, $found[ $med ] ?? null ) ) {
					$found[ $med ] = $row;
				}
			} elseif ( 'copper' === $kind && Protocol::is_copper_test( $item ) && $later( $row, $read ) ) {
				$read = $row;
			} elseif ( 'tick' === $kind && $later( $row, $tick ) && ( Todo::ticked( (string) $item['key'], array( $row ) ) || ( 1 === count( $named ) && isset( $named[ self::med_of( $row, $meds ) ] ) ) ) ) {
				$tick = $row;
			}
		}
		if ( $found ) {
			return Todo::combo( $label ) ? 0 : (int) array_values( $found )[0]['id'];
		}
		$row = null !== $read ? $read : $tick;
		return null !== $row ? (int) $row['id'] : null;
	}

	/**
	 * The rows typed today for an earlier day (pure): what was just logged
	 * late, so one put on the wrong day can be corrected where it was typed.
	 * The workbook's rows are left out: an import of today is no typing.
	 *
	 * @param array[] $logs  The log as the missed steps read it (nothing while no fish is in quarantine).
	 * @param string  $today Site date.
	 * @return array[]
	 */
	private static function typed_today( array $logs, $today ) {
		$out = array();
		foreach ( $logs as $row ) {
			$typed = (string) ( $row['created_at'] ?? '' );
			if ( '' !== $typed && (string) Replay::event_date( $typed, Clean_Room::timezone() ) === (string) $today && strcmp( self::day_of( $row ), (string) $today ) < 0 && '' === Import::marker_of( (string) $row['note'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The lines of a schedule that put a medication in and are no single
	 * choice of the folded line (pure): "25 % water change, then the combo"
	 * (Shelf::redosed()), and a dose line that names something not on the
	 * medication list. Logged as their Done is: ticked, with no amount.
	 *
	 * @param array[] $steps The water's steps.
	 * @param array   $meds  key => medication.
	 * @return array<string, array> Protocol::tick_key() => step.
	 */
	public static function step_lines( array $steps, array $meds ) {
		$meds = array_filter(
			$meds,
			static function ( $medication ) {
				return empty( $medication['retired'] ); // Not in use any more: no choice of the folded line either.
			}
		);
		$out  = array();
		foreach ( $steps as $step ) {
			$label = (string) ( $step['label'] ?? '' );
			$kind  = (string) ( $step['kind'] ?? '' );
			$puts  = 'dose' === $kind ? count( Shelf::step_meds( $label, $meds ) ) < max( 1, count( Todo::combo( $label ) ) ) : (bool) Shelf::redosed( $label, $kind, $steps, $meds );
			if ( '' !== $label && $puts ) {
				$out += array( Protocol::tick_key( $label ) => $step );
			}
		}
		return $out;
	}

	/**
	 * What was logged in a water today, the last typed first, each with what
	 * its correction needs: its time, or its day when it was logged for an
	 * earlier one. No feeding, no answer, no note of a change.
	 *
	 * @param array[]    $rows     Today's rows of the water, and those typed today for an earlier day (typed_today()).
	 * @param string     $today    Site date.
	 * @param string     $first    floor_day() of the water.
	 * @param array|null $setup    A temporary tank's setup.
	 * @param array      $meds     key => medication.
	 * @param string     $where    The water's name.
	 * @param array|null $seen     Store::room_seen() (null = the desk: History asks).
	 * @param array      $settings Settings.
	 * @return array[]
	 */
	private static function today_entries( array $rows, $today, $first, $setup, array $meds, $where, $seen, array $settings ) {
		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return 'feed' !== (string) $row['kind'] && ! in_array( self::kind_of( $row ), array( 'answer', 'early', 'trace' ), true );
			}
		);
		$typed = static function ( $row ) use ( $today ) {
			return self::day_of( $row ) === (string) $today ? (string) $row['logged_at'] : (string) $row['created_at'];
		};
		usort(
			$rows,
			static function ( $a, $b ) use ( $typed ) {
				return strcmp( $typed( $b ), $typed( $a ) ) ?: (int) $b['id'] - (int) $a['id'];
			}
		);
		$out = array();
		foreach ( array_slice( $rows, 0, self::TODAY_ROWS ) as $row ) {
			$entry = self::entry( $row, self::edit_days( $row, $first, $today, $setup ), $meds, $where, $seen, $settings );
			$out[] = $entry['day'] === (string) $today ? $entry : array( 'at' => Dates::us( $entry['day'] ) ) + $entry;
		}
		return $out;
	}

	/**
	 * One entry as a form needs it.
	 *
	 * @param array      $row      Log row.
	 * @param array      $range    edit_days().
	 * @param array      $meds     key => medication.
	 * @param string     $where    The water's name.
	 * @param array|null $seen     Store::room_seen(), for what a removed copper would do (null = not said).
	 * @param array      $settings Settings.
	 * @return array{id: int, sig: string, at: string, text: string, kind: string, day: string, min: string, max: string,
	 *         amount: string, unit: string, units: string[], value: string, note: string, hint: string, ask: string}
	 */
	public static function entry( array $row, array $range, array $meds, $where, $seen, array $settings ) {
		$kind   = self::kind_of( $row );
		$amount = self::amount_of( $row, $meds );
		$med    = self::med_of( $row, $meds );
		$units  = null !== $amount ? self::units_of( Medications::get( $med, $meds ) ) : array();
		if ( null !== $amount && ! in_array( $amount[1], $units, true ) ) {
			$units[] = $amount[1];
		}
		$out = array(
			'id'     => (int) $row['id'],
			'sig'    => self::sig( $row ),
			'at'     => Dose::site_clock( (string) $row['logged_at'] ),
			'text'   => self::text_of( $row ),
			'kind'   => $kind,
			'day'    => self::day_of( $row ),
			'min'    => $range['min'],
			'max'    => $range['max'],
			'amount' => null !== $amount ? Dose::num( $amount[0], 2 ) : '',
			'unit'   => null !== $amount ? $amount[1] : '',
			'units'  => $units,
			'value'  => 'copper' === $kind && isset( $row['value'] ) && is_numeric( $row['value'] ) ? self::reading( (float) $row['value'] ) : '',
			'note'   => 'note' === $kind ? self::typed( (string) $row['note'] ) : '',
			'hint'   => '',
			'ask'    => '',
		);
		if ( 'tick' === $kind && 'dose' === (string) $row['kind'] ) {
			$out['hint'] = __( 'Ticked Done, with no amount. To add one, log the dose for that day on To do: the two count as one dose.', 'fishotel-misc-plugin' );
		}
		if ( 'removed' !== $kind ) {
			/* translators: 1: the entry ("Metronidazole 5.1 g"), 2: date, 3: the water */
			$out['ask'] = sprintf( __( 'Did this never happen? %1$s of %2$s, %3$s. It leaves the runs, the bath day and the shelf. It stays here in History and can be put back.', 'fishotel-misc-plugin' ), $out['text'], Dates::us( $out['day'] ), $where );
			$start      = is_array( $seen ) && ( 'copper' === $kind || 'copper' === $med ) ? self::started_by( $row, $seen, $settings ) : '';
			if ( '' !== $start ) {
				/* translators: %s: date */
				$out['ask'] .= ' ' . sprintf( __( 'This copper started their QT on %s: without it they read “QT not started” until the red box is answered.', 'fishotel-misc-plugin' ), Dates::us( $start ) );
			}
		}
		return $out;
	}

	/** A typed note as it was typed: the workbook's mark is kept out of the box (and on the row). */
	private static function typed( $note ) {
		return Import::strip_marker( (string) $note );
	}

	/**
	 * The QT start of fish that would read "QT not started" without this
	 * copper ('' = none): the room worked out again without it, from what was
	 * read already — only for copper of the day a group's QT started on.
	 *
	 * @param array $row      The entry.
	 * @param array $seen     Store::room_seen().
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function started_by( array $row, array $seen, array $settings ) {
		$day    = self::day_of( $row );
		$by_id  = self::by_id( (array) $seen['tanks'] );
		$water  = Missed::row_water( $row, $by_id );
		$starts = Early_Qt::in_water( (array) ( $seen['history']['early'] ?? array() ), $water );
		foreach ( (array) $seen['stays'] as $stay ) {
			if ( isset( $by_id[ (int) ( $stay['tank_id'] ?? 0 ) ] ) && Missed::tank_water( $by_id[ (int) $stay['tank_id'] ] ) === $water ) {
				$starts[] = $stay;
			}
		}
		$that_day = array_filter(
			$starts,
			static function ( $stay ) use ( $day ) {
				return (string) ( $stay['qt_start_date'] ?? '' ) === $day;
			}
		);
		if ( ! $that_day || empty( $seen['history']['logs'] ) ) {
			return '';
		}
		foreach ( (array) $seen['stays'] as $stay ) {
			$by_id[ (int) ( $stay['tank_id'] ?? 0 ) ]['occupants'][] = $stay;
		}
		$held = static function ( array $logs ) use ( $seen, $by_id, $settings, $water ) {
			$history = (array) $seen['history'];
			$room    = Missed::room(
				array(
					'buildings' => (array) $seen['buildings'],
					'tanks'     => array_values( array_intersect_key( $by_id, self::by_id( (array) $seen['tanks'] ) ) ),
					'protocols' => Settings::protocols(),
					'settings'  => $settings,
					'option'    => (array) ( $history['option'] ?? array() ),
					'logs'      => $logs,
					'events'    => (array) ( $history['events'] ?? array() ),
					'others'    => (array) ( $history['others'] ?? array() ),
					'early'     => (array) ( $history['early'] ?? array() ),
					'today'     => (string) $seen['today'],
				)
			);
			return count( (array) ( $room['waters'][ $water ]['held'] ?? array() ) );
		};
		$logs    = (array) $seen['history']['logs'];
		$without = array_filter(
			$logs,
			static function ( $log ) use ( $row ) {
				return (int) ( $log['id'] ?? 0 ) !== (int) $row['id'];
			}
		);
		return $held( array_values( $without ) ) > $held( $logs ) ? $day : '';
	}

	private static function by_id( array $tanks ) {
		$out = array();
		foreach ( $tanks as $tank ) {
			$out[ (int) $tank['id'] ] = $tank;
		}
		return $out;
	}

	private static function setup_of( array $tanks, $water ) {
		foreach ( $tanks as $tank ) {
			if ( Missed::tank_water( $tank ) === (string) $water && Layout::is_slot( $tank ) ) {
				return (array) $tank['setup'];
			}
		}
		return null;
	}

	/**
	 * A water's name: "Building 500", "TEMP 1 · 901".
	 *
	 * @param array[] $tanks Tanks.
	 * @param string  $water Water key.
	 * @return string
	 */
	public static function water_name( array $tanks, $water ) {
		foreach ( $tanks as $tank ) {
			if ( '' !== (string) $water && Missed::tank_water( $tank ) === (string) $water ) {
				return Layout::is_slot( $tank ) ? Layout::tank_label( $tank ) : Layout::building_label( (array) $tank['building'] );
			}
		}
		return __( 'a water that is gone', 'fishotel-misc-plugin' );
	}

	/** The same, of a temporary tank taken down too: "TEMP 1 · 901". */
	private static function name_in( $store, array $tanks, $water ) {
		foreach ( $tanks as $tank ) {
			if ( Missed::tank_water( $tank ) === (string) $water ) {
				return self::water_name( $tanks, $water );
			}
		}
		$setup = 's' === substr( (string) $water, 0, 1 ) ? $store->setup( (int) substr( (string) $water, 1 ) ) : null;
		return is_array( $setup ) ? Layout::slot_name( (int) $setup['slot'] ) . ' · ' . (int) $setup['tank_number'] : self::water_name( $tanks, $water );
	}

	/* ============================================================== */
	/*  Log it on the day it was done                                  */
	/* ============================================================== */

	/**
	 * The four acts, one at a time: each holds the lock "Log dose" holds
	 * while it checks and writes, so two presses in one instant never both
	 * find the entry as it was.
	 *
	 * @param string $act One of ACTS.
	 * @param array  $ctx store, settings, today, base (actor_id, source). Who may is the caller's: the capability and the nonce.
	 * @param array  $raw The post, unslashed.
	 * @return array message (url) — or error (reload, ask).
	 */
	public static function press( $act, array $ctx, array $raw ) {
		$store = $ctx['store'];
		$lock  = method_exists( $store, 'lock' ) ? $store->lock( Admin_Temp::DOSE_LOCK ) : null;
		if ( false === $lock ) {
			return self::no( __( 'Another press on a dose is being saved. Look at the line, then press again if it is still open.', 'fishotel-misc-plugin' ), true );
		}
		try {
			switch ( (string) $act ) {
				case 'log_late':
					return self::late( $ctx, $raw );
				case 'log_edit':
					return self::edit( $ctx, $raw );
				case 'log_remove':
					return self::remove( $ctx, $raw );
				case 'log_back':
					return self::put_back( $ctx, $raw );
			}
			return self::no( __( 'Unknown action.', 'fishotel-misc-plugin' ) );
		} finally {
			if ( true === $lock ) {
				$store->unlock( Admin_Temp::DOSE_LOCK );
			}
		}
	}

	/**
	 * Where on the desk's page the answer of an act stands besides the top
	 * (Admin_Workbook::flash()): "log" = at the log of the History tab;
	 * "late|<block>|<key>" = in that block of To do, on its line when it is
	 * still there (Log_Edit_View::answer()).
	 *
	 * @param string $act One of ACTS.
	 * @param array  $raw The post, unslashed.
	 * @return string
	 */
	public static function answer_at( $act, array $raw ) {
		if ( 'log_late' === (string) $act ) {
			return 'late|' . Admin_Temp::place_key( $raw ) . ( 'reading' === self::posted( $raw, 'what' ) && empty( $raw['foot'] ) ? '' : '|' . Todo::posted_key( $raw['key'] ?? '' ) );
		}
		$asked = self::asked( $raw );
		return 'log_back' === (string) $act && 'todo' === $asked['from'] && '' !== $asked['water'] ? 'late|' . $asked['water'] . '|' : 'log';
	}

	private static function no( $words, $reload = false ) {
		return array( 'error' => (string) $words ) + ( $reload ? array( 'reload' => true ) : array() );
	}

	/** One posted field as text ('' when it is none). */
	private static function posted( array $raw, $field, $key = null ) {
		$value = $raw[ $field ] ?? '';
		$value = null === $key ? $value : ( is_array( $value ) ? ( $value[ $key ] ?? '' ) : '' );
		return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
	}

	/**
	 * An amount as every dose is checked: number, unit.
	 *
	 * @return array{0: float, 1: string}|string The words of a refusal.
	 */
	private static function posted_amount( $amount, $unit, $units = null ) {
		$number = is_numeric( $amount ) ? round( (float) $amount, 2 ) : 0.0;
		if ( $number <= 0 || $number > Front_Desk::MAX_DOSE ) {
			return __( 'How much? An amount above 0 and at most 9999.', 'fishotel-misc-plugin' );
		}
		if ( ! in_array( $unit, is_array( $units ) ? $units : Medications::UNITS, true ) ) {
			return __( 'Which unit? mg, g, ml, tsp, drops or each.', 'fishotel-misc-plugin' );
		}
		return array( $number, (string) $unit );
	}

	/** A reading as Front_Desk::log_copper() checks it: null = none. */
	private static function posted_reading( $value ) {
		$value = is_numeric( $value ) ? round( (float) $value, 3 ) : null;
		return null === $value || $value < 0 || $value > 99 ? null : $value;
	}

	/**
	 * What is asked once, and gone through when it is asked again unchanged.
	 *
	 * @param string[] $far  "That is 1.8 times the suggested 2 g."
	 * @param string[] $dup  "… is logged for 12-29-26 in Building 500 already."
	 * @param string   $then What a press again does ("Press again to keep both.").
	 * @param string   $what Everything the question is about, and how many such entries stand there.
	 * @param array    $raw  sure.
	 * @return array|null Null = nothing to ask.
	 */
	private static function question( array $far, array $dup, $then, $what, array $raw ) {
		$token = substr( sha1( (string) $what ), 0, 12 );
		if ( ( ! $far && ! $dup ) || self::posted( $raw, 'sure' ) === $token ) {
			return null;
		}
		return array(
			'error' => implode( ' ', array_merge( $far, $dup ) ) . ' ' . ( $far ? __( 'Press again if it is right.', 'fishotel-misc-plugin' ) : $then ),
			'ask'   => $token,
		);
	}

	/**
	 * Every amount a schedule of a water suggests for a medication, else the
	 * medication's own (a loading dose is no slip on the day a step names
	 * it) — far_off() is asked of the nearest.
	 *
	 * @param string $med     Medication key.
	 * @param float  $amount  Typed.
	 * @param string $unit    Its unit.
	 * @param float  $gallons The water.
	 * @param array  $steps   The water's steps.
	 * @param array  $meds    key => medication.
	 * @return string '' = nothing to ask.
	 */
	private static function far_off( $med, $amount, $unit, $gallons, array $steps, array $meds ) {
		if ( ! isset( $meds[ $med ] ) || 'per_gallon' !== (string) $meds[ $med ]['mode'] || $gallons <= 0 ) {
			return '';
		}
		$parts = array();
		foreach ( $steps as $step ) {
			$named = 'dose' === (string) ( $step['kind'] ?? '' ) ? Shelf::step_meds( (string) $step['label'], $meds ) : array();
			if ( isset( $named[ $med ] ) ) {
				$parts[] = $named[ $med ];
			}
		}
		$words = '';
		foreach ( $parts ? array_unique( $parts ) : array( (string) $meds[ $med ]['label'] ) as $part ) {
			$box   = Dose::line_box( $part, $meds[ $med ], (float) $gallons, $meds );
			$typed = null !== $box ? Dose::convert( $amount, $unit, $box['unit'] ) : null;
			if ( null === $box || '' === $box['amount'] || null === $typed ) {
				return '';
			}
			$far = abs( $typed - (float) $box['amount'] ) > 1e-9 ? Admin_Temp::far_off( $typed, $box['exact'], $box['amount'] . ' ' . $box['unit'] ) : '';
			if ( '' === $far ) {
				return '';
			}
			$words = '' !== $words ? $words : $far;
		}
		return $words;
	}

	/**
	 * The water an act is about, read fresh.
	 *
	 * @param array  $ctx   store, settings, today.
	 * @param string $water Water key.
	 * @return array{tanks: array[], stays: array[], early: array[], room: array, logs: array[], gallons: float, steps: array[], name: string}
	 */
	private static function water( array $ctx, $water ) {
		$store   = $ctx['store'];
		$read    = Missed::request( $store, (string) $ctx['today'], (array) $ctx['settings'] );
		$tanks   = $read['tanks'] ? (array) $read['tanks'] : (array) $store->tanks();
		$gallons = 0.0;
		$steps   = array();
		foreach ( $tanks as $tank ) {
			if ( '' === (string) $water || Missed::tank_water( $tank ) !== (string) $water ) {
				continue;
			}
			if ( Layout::is_slot( $tank ) ) {
				$gallons = (float) ( $tank['setup']['gallons'] ?? 0 );
				$steps   = (array) ( $tank['setup']['steps'] ?? array() );
			} else {
				$building = (array) $store->building( (int) $tank['building_id'] );
				$gallons  = (float) Layout::system_gallons( $building, $tanks );
				$steps    = Protocol::steps_for( $building );
			}
			break;
		}
		return array(
			'tanks'   => $tanks,
			'stays'   => is_array( $read['stays'] ) ? $read['stays'] : (array) $store->open_stays( array(), (string) $ctx['today'], (array) $ctx['settings'] ),
			'early'   => (array) $read['early'],
			'room'    => (array) $read['room'],
			'logs'    => (array) $read['logs'],
			'gallons' => $gallons,
			'steps'   => $steps,
			'name'    => self::name_in( $store, $tanks, $water ),
		);
	}

	/**
	 * The rows of a water on a day.
	 *
	 * @return array[]
	 */
	private static function rows_on( $store, array $tanks, $water, $day, $but = 0 ) {
		$by_id = self::by_id( $tanks );
		return array_values(
			array_filter(
				(array) $store->day_logs( $day ),
				static function ( $row ) use ( $by_id, $water, $but ) {
					return (int) $row['id'] !== (int) $but && Missed::row_water( $row, $by_id ) === (string) $water;
				}
			)
		);
	}

	/**
	 * "… is logged for 12-29-26 in Building 500 already." for a dose or a
	 * reading that would stand there twice.
	 *
	 * @param array[] $rows  rows_on().
	 * @param string  $med   Medication key ('' = a copper reading).
	 * @param array   $meds  key => medication.
	 * @param string  $day   Y-m-d.
	 * @param string  $where The water's name.
	 * @return array{words: string, tick: bool, n: int} words '' = none.
	 */
	private static function there( array $rows, $med, array $meds, $day, $where ) {
		$dose = null;
		$tick = null;
		$n    = 0;
		foreach ( $rows as $row ) {
			if ( '' === (string) $med ) {
				if ( 'copper' === (string) $row['kind'] && isset( $row['value'] ) ) {
					$dose = $row;
					$n++;
				}
				continue;
			}
			if ( 'dose' !== (string) $row['kind'] ) {
				continue;
			}
			if ( isset( $row['value'] ) ? self::med_of( $row, $meds ) === (string) $med : isset( Shelf::step_meds( Import::strip_marker( (string) $row['note'] ), $meds )[ $med ] ) ) {
				$n++;
				if ( isset( $row['value'] ) ) {
					$dose = $row;
				} else {
					$tick = $row;
				}
			}
		}
		$words = '';
		if ( null !== $dose ) {
			$words = '' === (string) $med
				/* translators: 1: reading, 2: date, 3: the water */
				? sprintf( __( 'A copper reading of %1$s is logged for %2$s in %3$s already.', 'fishotel-misc-plugin' ), self::reading( (float) $dose['value'] ), Dates::us( $day ), $where )
				/* translators: 1: the dose, 2: date, 3: the water */
				: sprintf( __( '%1$s is logged for %2$s in %3$s already.', 'fishotel-misc-plugin' ), self::text_of( $dose ), Dates::us( $day ), $where );
		} elseif ( null !== $tick ) {
			/* translators: 1: medication, 2: date, 3: the water */
			$words = sprintf( __( '%1$s is ticked done for %2$s in %3$s already.', 'fishotel-misc-plugin' ), (string) $meds[ $med ]['label'], Dates::us( $day ), $where );
		}
		return array(
			'words' => $words,
			'tick'  => null === $dose && null !== $tick,
			'n'     => $n,
		);
	}

	/**
	 * "Done on another day?", "Tested on another day?" and "Log a dose or
	 * reading from an earlier day": the real row on that day, written as the
	 * red box's "It was done on … — log it now" writes it (Missed::late_dose(),
	 * Missed::write_row(): noon of the day, "logged late <today>").
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw scope, building, tank (or late_tank: the phone's page has a tank of its own), water, day, sure and
	 *                   what: 'reading' (value) | 'med:<key>' (amount, unit) | 'line' (key; amounts[med], units[med]) |
	 *                   'step' (key: a line of the schedule, step_lines()).
	 * @return array message — or error (reload, ask).
	 */
	private static function late( array $ctx, array $raw ) {
		$store    = $ctx['store'];
		$settings = (array) $ctx['settings'];
		$today    = (string) $ctx['today'];
		if ( isset( $raw['late_tank'] ) ) {
			$raw['tank'] = $raw['late_tank'];
		}
		$place = Admin_Temp::desk_place( $store, $raw );
		if ( ! empty( $place['error'] ) ) {
			return self::no( $place['error'], true );
		}
		$tank = $place['tank'];
		if ( ! $tank ) {
			return self::no( __( 'That building has no tanks.', 'fishotel-misc-plugin' ) );
		}
		$whole = null !== $place['building'];
		$water = $whole ? 'b' . (int) $place['building']['id'] : 's' . (int) $tank['setup']['id'];
		$day   = Dates::field( self::posted( $raw, 'day' ) );
		if ( '' !== self::posted( $raw, 'water' ) && self::posted( $raw, 'water' ) !== $water ) {
			/* translators: %s: date */
			return self::no( sprintf( __( 'The water of %s is no longer set up: nothing can be logged in it.', 'fishotel-misc-plugin' ), Dates::us( $day ) ), true );
		}
		$here  = self::water( $ctx, $water );
		$range = array(
			'min' => self::floor_day( $water, $today, $here['tanks'], $here['stays'], $here['early'] ),
			'max' => Replay::add_days( $today, -1 ),
		);
		if ( strcmp( $range['min'], $range['max'] ) > 0 ) {
			return self::no( __( 'This tank was set up today: it has no earlier day.', 'fishotel-misc-plugin' ), true );
		}
		$wrong = self::day_error( $day, $range, $today );
		if ( '' !== $wrong ) {
			return self::no( $wrong );
		}

		$meds  = Medications::from_settings( $settings );
		$what  = self::posted( $raw, 'what' );
		$on    = self::rows_on( $store, $here['tanks'], $water, $day );
		$doses = array(); // med => [ amount, unit ]
		$tick  = '';      // A line, or a part of one, whose amount nobody can type here: ticked on that day …
		$kind  = 'dose';  // … as its Done ticks it.
		$value = null;
		if ( 'reading' === $what ) {
			$value = self::posted_reading( self::posted( $raw, 'value' ) );
			if ( null === $value ) {
				return self::no( __( 'How much? A reading like 2.4.', 'fishotel-misc-plugin' ) );
			}
		} elseif ( 'line' === $what ) {
			$key   = Todo::posted_key( $raw['key'] ?? '' );
			$label = '';
			foreach ( (array) Dose::waters( $store, $tank, $today, $settings )[ $whole ? 'system' : 'tank' ]['items'] as $due ) {
				if ( Protocol::tick_key( (string) $due['label'] ) === Todo::key_label( $key ) ) {
					$label = (string) $due['label'];
				}
			}
			if ( '' === $label ) {
				return self::no( __( 'That dose is not due in this water today.', 'fishotel-misc-plugin' ), true );
			}
			$combo = Todo::combo( $label );
			$named = array_filter(
				Shelf::step_meds( $label, $meds ),
				static function ( $med ) use ( $meds ) {
					return empty( $meds[ $med ]['retired'] );
				},
				ARRAY_FILTER_USE_KEY
			);
			foreach ( $named as $med => $part ) {
				$typed = self::posted_amount( self::posted( $raw, 'amounts', $med ), self::posted( $raw, 'units', $med ) );
				if ( is_string( $typed ) ) {
					return self::no( ( $combo ? $meds[ $med ]['label'] . ': ' : '' ) . $typed );
				}
				$doses[ (string) $med ] = $typed;
			}
			if ( ! $named || count( $combo ) > count( $named ) ) {
				$tick = Protocol::tick_key( $label );
				if ( ! $named && Todo::ticked( $tick, $on ) ) {
					/* translators: %s: date */
					return self::no( sprintf( __( 'It is already logged for %s.', 'fishotel-misc-plugin' ), Dates::us( $day ) ) );
				}
			}
		} elseif ( 'step' === $what ) {
			$tick = Todo::posted_key( $raw['key'] ?? '' );
			$step = self::step_lines( $here['steps'], $meds )[ $tick ] ?? null;
			if ( null === $step ) {
				return self::no( __( 'That line is not on the schedule of this water.', 'fishotel-misc-plugin' ), true );
			}
			if ( Todo::ticked( $tick, $on ) ) {
				/* translators: %s: date */
				return self::no( sprintf( __( 'It is already logged for %s.', 'fishotel-misc-plugin' ), Dates::us( $day ) ) );
			}
			$kind = (string) $step['kind'];
		} else {
			$med = 0 === strpos( $what, 'med:' ) ? Medications::clean_key( substr( $what, 4 ) ) : '';
			if ( ! isset( $meds[ $med ] ) || ! empty( $meds[ $med ]['retired'] ) ) {
				return self::no( __( 'Which medication? Pick one.', 'fishotel-misc-plugin' ) );
			}
			$typed = self::posted_amount( self::posted( $raw, 'amount' ), self::posted( $raw, 'unit' ) );
			if ( is_string( $typed ) ) {
				return self::no( $typed );
			}
			$doses[ $med ] = $typed;
		}

		// Asked once: far from the suggestion, or the same one twice for one day.
		$far   = array();
		$dup   = array();
		$then  = '';
		$token = array( $water, $day, $value, $tick );
		foreach ( null !== $value ? array( '' => null ) : $doses as $med => $typed ) {
			$there = self::there( $on, (string) $med, $meds, $day, $here['name'] );
			if ( '' !== $there['words'] ) {
				$dup[] = $there['words'];
				$then  = '' === (string) $med ? __( 'Press again to log another one.', 'fishotel-misc-plugin' ) : ( $there['tick'] ? __( 'Press again to add the amount: the two count as one dose.', 'fishotel-misc-plugin' ) : __( 'Press again to log a second dose of that day.', 'fishotel-misc-plugin' ) );
			}
			$token[] = $med . '=' . ( is_array( $typed ) ? implode( ' ', $typed ) : '' ) . '#' . $there['n'];
			$slip    = is_array( $typed ) ? self::far_off( (string) $med, $typed[0], $typed[1], $here['gallons'], $here['steps'], $meds ) : '';
			if ( '' !== $slip ) {
				$far[] = count( $doses ) > 1 ? $meds[ $med ]['label'] . ': ' . $slip : $slip;
			}
		}
		$ask = self::question( $far, $dup, $then, implode( '|', $token ), $raw );
		if ( null !== $ask ) {
			return $ask;
		}

		$said  = array();
		$tid   = 0;
		$base  = array(
			'actor_id' => (int) ( $ctx['base']['actor_id'] ?? 0 ),
			'source'   => (string) ( $ctx['base']['source'] ?? 'manual' ),
		);
		$write = static function () use ( $store, $here, $water, $day, $today, $value, $doses, $tick, $kind, $base, &$said, &$tid ) {
			if ( null !== $value ) {
				/* translators: %s: date */
				$note   = sprintf( __( 'logged late %s', 'fishotel-misc-plugin' ), Dates::us( $today ) );
				$said[] = 'copper ' . self::reading( $value );
				return false !== Missed::write_row( $store, $here['tanks'], $water, array( 'kind' => 'copper', 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $day ) ), $base );
			}
			foreach ( $doses as $med => $typed ) {
				$said[] = Protocol::dose_text( (string) $med, $typed[0], $typed[1] );
				if ( ! Missed::late_dose( $store, $here['tanks'], $water, (string) $med, $typed[0], $typed[1], $day, $base, $today ) ) {
					return false;
				}
			}
			if ( '' !== $tick ) {
				$said = $said ? $said : array( $tick );
				$tid  = (int) Missed::write_row( $store, $here['tanks'], $water, array( 'kind' => $kind, 'value' => null, 'note' => $tick, 'logged_at' => Store::site_noon_utc( $day ) ), $base );
				return $tid > 0;
			}
			return true;
		};
		if ( ! ( count( $doses ) + ( '' !== $tick ? 1 : 0 ) > 1 ? $store->all_or_none( $write ) : $write() ) ) {
			return self::no( __( 'It could not be saved. Nothing was changed. Try again.', 'fishotel-misc-plugin' ) );
		}
		if ( $tid > 0 ) {
			Shelf_Book::ticked( $store, $tid, $kind, $tick, $whole ? (int) $place['building']['id'] : 0, $whole ? 0 : (int) $tank['id'] );
		}
		$after = self::water( $ctx, $water );
		return array(
			/* translators: 1: date, 2: what, 3: date */
			'message' => self::with( sprintf( __( 'Logged for %1$s: %2$s (entered %3$s).', 'fishotel-misc-plugin' ), Dates::us( $day ), implode( '; ', $said ), Dates::us( $today ) ), self::outcome( $here['room'], $after['room'], $water, $today, array_keys( $doses ), $day ) ),
		);
	}

	/** Two sentences, or one. */
	private static function with( $first, $second ) {
		return trim( $first . ' ' . $second );
	}

	/* ============================================================== */
	/*  Correct, remove, put back                                      */
	/* ============================================================== */

	/**
	 * The entry an act is about, fresh, with its water — or why not.
	 *
	 * @param array $ctx store, settings, today.
	 * @param array $raw id, sig.
	 * @return array{row: array, water: string, here: array}|array{error: string}
	 */
	private static function find( array $ctx, array $raw ) {
		$row = $ctx['store']->log_entry( (int) self::posted( $raw, 'id' ) );
		if ( null === $row ) {
			return self::no( __( 'That entry is not in the log.', 'fishotel-misc-plugin' ), true );
		}
		if ( self::sig( $row ) !== self::posted( $raw, 'sig' ) ) {
			return self::stale();
		}
		$tanks = (array) $ctx['store']->tanks();
		$water = Missed::row_water( $row, self::by_id( $tanks ) );
		return array(
			'row'   => $row,
			'water' => $water,
			'here'  => self::water( $ctx, $water ),
		);
	}

	private static function stale() {
		return self::no( __( 'This entry was changed since this page was opened. Nothing was changed now. Here it is as it stands.', 'fishotel-misc-plugin' ), true );
	}

	/**
	 * Change the day, the amount, the reading or the text of an entry.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw id, sig, day, amount, unit, value, note, sure (and from, page: where the desk goes next).
	 * @return array message, url — or error (reload, ask).
	 */
	private static function edit( array $ctx, array $raw ) {
		$found = self::find( $ctx, $raw );
		if ( isset( $found['error'] ) ) {
			return $found;
		}
		$store = $ctx['store'];
		$today = (string) $ctx['today'];
		$row   = $found['row'];
		$here  = $found['here'];
		$meds  = Medications::from_settings( (array) $ctx['settings'] );
		$why   = self::why_not( $row, $today );
		if ( '' !== $why ) {
			return self::no( $why, true );
		}
		$kind  = self::kind_of( $row );
		$was   = self::day_of( $row );
		$day   = Dates::field( self::posted( $raw, 'day' ) );
		$range = self::row_days( $store, $row, $found['water'], $here, $today );
		$wrong = self::day_error( $day, $range, $today, $was );
		if ( '' !== $wrong ) {
			return self::no( $wrong );
		}

		$set = array();
		$med = self::med_of( $row, $meds );
		$old = self::text_of( $row );
		$far = array();
		$new = '';  // The changed amount or reading, as the answer says it.
		$had = '';
		if ( 'dose' === $kind ) {
			$had_is = self::amount_of( $row, $meds );
			$units  = self::units_of( Medications::get( $med, $meds ) );
			$typed  = self::posted_amount( self::posted( $raw, 'amount' ), self::posted( $raw, 'unit' ), array_merge( $units, array( $had_is[1] ) ) );
			if ( is_string( $typed ) ) {
				return self::no( $typed );
			}
			if ( abs( $typed[0] - $had_is[0] ) > 1e-9 && Dose::num( $typed[0], 2 ) !== Dose::num( $had_is[0], 2 ) || $typed[1] !== $had_is[1] ) {
				$set['value'] = $typed[0];
				$set['note']  = self::note_with( (string) $row['note'], $typed, $med );
				$had          = Dose::num( $had_is[0], 2 ) . ' ' . $had_is[1];
				$new          = Dose::num( $typed[0], 2 ) . ' ' . $typed[1];
				$slip         = self::far_off( $med, $typed[0], $typed[1], $here['gallons'], $here['steps'], $meds );
				$far          = '' !== $slip ? array( $slip ) : array();
			}
		} elseif ( 'copper' === $kind ) {
			$value = self::posted_reading( self::posted( $raw, 'value' ) );
			if ( null === $value ) {
				return self::no( __( 'How much? A reading like 2.4.', 'fishotel-misc-plugin' ) );
			}
			$shown = isset( $row['value'] ) ? self::reading( (float) $row['value'] ) : '?';
			if ( ! isset( $row['value'] ) || ( abs( $value - (float) $row['value'] ) > 0.0005 && self::reading( $value ) !== $shown ) ) {
				$set['value'] = $value;
				$had          = $shown;
				$new          = self::reading( $value );
			}
		} elseif ( 'note' === $kind ) {
			$text = isset( $raw['note'] ) && is_scalar( $raw['note'] ) ? trim( sanitize_textarea_field( (string) $raw['note'] ) ) : '';
			if ( '' === $text ) {
				return self::no( __( 'Type the note. To take it away, press Remove.', 'fishotel-misc-plugin' ) );
			}
			if ( str_replace( "\r\n", "\n", $text ) !== trim( str_replace( "\r\n", "\n", self::typed( (string) $row['note'] ) ) ) ) {
				$marker      = Import::marker_of( (string) $row['note'] );
				$text        = Tie::typed_note( self::unmarked( $text ) );
				$set['note'] = ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 2000, 'UTF-8' ) : substr( $text, 0, 2000 ) ) . ( '' !== $marker ? ' · ' . $marker : '' );
			}
		}
		if ( $day !== $was ) {
			$set['logged_at'] = $day === $today ? (string) $store->stamp() : Store::site_noon_utc( $day );
		}
		if ( ! $set ) {
			return self::no( __( 'Nothing to change: it says that already.', 'fishotel-misc-plugin' ) );
		}

		$there = array(
			'words' => '',
			'n'     => 0,
		);
		if ( $day !== $was && ( 'copper' === $kind || '' !== $med ) ) {
			$there = self::there( self::rows_on( $store, $here['tanks'], $found['water'], $day, (int) $row['id'] ), $med, $meds, $day, $here['name'] );
		}
		$ask = self::question( $far, array_filter( array( $there['words'] ) ), __( 'Press again to keep both.', 'fishotel-misc-plugin' ), implode( '|', array( $row['id'], $day, $new, $there['n'] ) ), $raw );
		if ( null !== $ask ) {
			return $ask;
		}

		$now = array_merge( $row, $set );
		if ( 'note' === $kind && ! isset( $set['logged_at'] ) ) {
			$first = __( 'The note is changed.', 'fishotel-misc-plugin' );
		} elseif ( $day === $was ) {
			/* translators: 1: what ("Metronidazole", "copper"), 2: before ("2 g"), 3: now, 4: date */
			$first = sprintf( __( 'Changed: %1$s %2$s → %3$s on %4$s.', 'fishotel-misc-plugin' ), self::name_of( $row ), $had, $new, Dates::us( $day ) );
		} else {
			/* translators: 1: the entry, 2: the day before, 3: the day now (with the entry as it is now, when that changed too) */
			$first = sprintf( __( 'Changed: %1$s, %2$s → %3$s.', 'fishotel-misc-plugin' ), $old, Dates::us( $was ), ( isset( $set['value'] ) || isset( $set['note'] ) ? self::text_of( $now ) . ', ' : '' ) . Dates::us( $day ) );
		}
		/* translators: 1: the entry, 2: its day, 3: the entry now, 4: its day now */
		$trace = sprintf( __( 'Changed: %1$s on %2$s is now %3$s on %4$s', 'fishotel-misc-plugin' ), $old, Dates::us( $was ), self::text_of( $now ), Dates::us( $day ) );
		return self::write( $ctx, $raw, $found, 'edit', $set, $trace, $first, $day !== $was, $day );
	}

	/**
	 * The entry never happened, or was typed by mistake: it becomes a note
	 * that counts for nothing and can be put back.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw id, sig.
	 * @return array
	 */
	private static function remove( array $ctx, array $raw ) {
		$found = self::find( $ctx, $raw );
		if ( isset( $found['error'] ) ) {
			return $found;
		}
		$row = $found['row'];
		$why = self::why_not( $row, (string) $ctx['today'] );
		if ( '' !== $why ) {
			return self::no( $why, true );
		}
		$marker = Import::marker_of( (string) $row['note'] );
		$text   = self::text_of( $row );
		$set    = array(
			'kind'  => 'note',
			'value' => null,
			// The workbook's mark stays: a second import does not write the entry again.
			/* translators: %s: the entry */
			'note'  => sprintf( __( 'Removed: %s', 'fishotel-misc-plugin' ), $text ) . ( '' !== $marker ? ' · ' . $marker : '' ) . self::MARK . 'removed',
		);
		/* translators: 1: the entry, 2: date */
		$trace = sprintf( __( 'Removed: %1$s of %2$s', 'fishotel-misc-plugin' ), $text, Dates::us( self::day_of( $row ) ) );
		/* translators: 1: the entry, 2: date */
		$first = sprintf( __( 'Removed: %1$s of %2$s. You can put it back in History.', 'fishotel-misc-plugin' ), $text, Dates::us( self::day_of( $row ) ) );
		return self::write( $ctx, $raw, $found, 'gone', $set, $trace, $first, true, '' );
	}

	/**
	 * A removed entry as it was.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw id, sig, sure.
	 * @return array
	 */
	private static function put_back( array $ctx, array $raw ) {
		$found = self::find( $ctx, $raw );
		if ( isset( $found['error'] ) ) {
			return $found;
		}
		$row = $found['row'];
		if ( ! self::is_removed( $row ) ) {
			return self::no( __( 'This entry is in the log already.', 'fishotel-misc-plugin' ), true );
		}
		$was = null;
		foreach ( (array) $ctx['store']->entry_changes( array( (int) $row['id'] ) ) as $change ) {
			$trace = self::parse_trace( (string) $change['note'] );
			$was   = null !== $trace && 'gone' === $trace['verb'] ? $trace : $was; // The last time it was removed.
		}
		if ( null === $was ) {
			return self::no( __( 'It could not be saved. Nothing was changed. Try again.', 'fishotel-misc-plugin' ) );
		}
		$set  = array_intersect_key( $was, array_flip( array( 'kind', 'value', 'note', 'logged_at' ) ) );
		$back = array_merge( $row, $set );
		$meds = Medications::from_settings( (array) $ctx['settings'] );
		$day  = self::day_of( $back );
		$med  = self::med_of( $back, $meds );
		if ( 'copper' === $back['kind'] || '' !== $med ) {
			$there = self::there( self::rows_on( $ctx['store'], $found['here']['tanks'], $found['water'], $day, (int) $row['id'] ), $med, $meds, $day, $found['here']['name'] );
			$ask   = self::question( array(), array_filter( array( $there['words'] ) ), __( 'Press again to keep both.', 'fishotel-misc-plugin' ), implode( '|', array( $row['id'], $day, 'back', $there['n'] ) ), $raw );
			if ( null !== $ask ) {
				return $ask;
			}
		}
		/* translators: 1: the entry, 2: date */
		$trace = sprintf( __( 'Put back: %1$s of %2$s', 'fishotel-misc-plugin' ), self::text_of( $back ), Dates::us( $day ) );
		/* translators: 1: the entry, 2: date */
		$first = sprintf( __( 'Put back: %1$s on %2$s.', 'fishotel-misc-plugin' ), self::text_of( $back ), Dates::us( $day ) );
		return self::write( $ctx, $raw, $found, 'back', $set, $trace, $first, false, $day );
	}

	/**
	 * The entry and its second row written, and the answer.
	 *
	 * @param array  $ctx    store, settings, today, base.
	 * @param array  $raw    The post.
	 * @param array  $found  find().
	 * @param string $verb   edit | gone | back.
	 * @param array  $set    What changes on the row.
	 * @param string $trace  The second row's sentence.
	 * @param string $first  The answer's first sentence.
	 * @param bool   $leaves Whether the entry leaves the day it stood on.
	 * @param string $day    The day it stands on now ('' = removed).
	 * @return array
	 */
	private static function write( array $ctx, array $raw, array $found, $verb, array $set, $trace, $first, $leaves, $day ) {
		$store = $ctx['store'];
		$row   = $found['row'];
		$meds  = Medications::from_settings( (array) $ctx['settings'] );
		$base  = array(
			'actor_id' => (int) ( $ctx['base']['actor_id'] ?? 0 ),
			'source'   => (string) ( $ctx['base']['source'] ?? 'manual' ),
		);
		$rested = $leaves ? self::rested_on( $row, $found['water'], $found['here'], $meds, (string) $ctx['today'] ) : array();
		$also   = ! $rested ? null : static function () use ( $store, $rested, $base ) {
			foreach ( $rested as $answer ) {
				// As the red box's own "Take back" writes it (Missed::answer(), off), where the answer was written.
				if ( false === Missed::write_at( $store, $answer['row'], array( 'kind' => 'note', 'value' => null, 'note' => __( 'Taken back:', 'fishotel-misc-plugin' ) . ' ' . $answer['text'] . Missed::marker_off( (int) $answer['id'] ) ), $base ) ) {
					return false;
				}
			}
			return true;
		};
		$said = $store->change_entry( (int) $row['id'], self::sig( $row ), $set, array( 'note' => $trace . self::trace_mark( $verb, $row ) ) + $base, $also );
		if ( 'stale' === $said ) {
			return self::stale();
		}
		if ( 'gone' === $said ) {
			return self::no( __( 'That entry is not in the log.', 'fishotel-misc-plugin' ), true );
		}
		if ( 'ok' !== $said ) {
			return self::no( __( 'It could not be saved. Nothing was changed. Try again.', 'fishotel-misc-plugin' ) );
		}
		$after = self::water( $ctx, $found['water'] );
		$med   = self::med_of( array_merge( $row, $set ), $meds );
		$words = self::with( $first, self::outcome( $found['here']['room'], $after['room'], $found['water'], (string) $ctx['today'], '' !== $med && ( $leaves || 'back' === $verb ) ? array( $med ) : array(), $day ) );
		foreach ( $rested as $answer ) {
			/* translators: %s: the answer of the red box */
			$words = self::with( $words, sprintf( __( 'The answer “%s” rested on it and is taken back.', 'fishotel-misc-plugin' ), $answer['text'] ) );
		}
		return array(
			'message' => $words,
			'url'     => self::next_url( $raw ),
		);
	}

	/**
	 * The live "Done late, on this day" answers that rest on an entry: given
	 * for a dose of its medication in its water on its day, with no other
	 * dose of it left there that day.
	 *
	 * @return array[] id, text, row (where the answer was written).
	 */
	private static function rested_on( array $row, $water, array $here, array $meds, $today ) {
		$med = self::med_of( $row, $meds );
		$day = self::day_of( $row );
		if ( '' === $med || Medications::is_copper( $meds[ $med ] ) || ! $here['logs'] ) {
			return array();
		}
		$by_id = self::by_id( $here['tanks'] );
		$rows  = array();
		foreach ( $here['logs'] as $log ) {
			$rows[ (int) $log['id'] ] = $log;
			if ( (int) $log['id'] !== (int) $row['id'] && 'dose' === (string) $log['kind'] && Missed::row_water( $log, $by_id ) === (string) $water && self::day_of( $log ) === $day && (string) Protocol::medication_key( (string) $log['note'] ) === $med ) {
				return array(); // Another dose of it is there that day.
			}
		}
		$out = array();
		foreach ( Missed::answers( $here['logs'], $today )['live'] as $answer ) {
			if ( 'late' === $answer['verb'] && $answer['extra'] === $day && $answer['water'] === (string) $water && ! Todo::combo( (string) $answer['subject'] ) && (string) Protocol::medication_key( (string) $answer['subject'] ) === $med && isset( $rows[ (int) $answer['id'] ] ) ) {
				$out[] = array(
					'id'   => (int) $answer['id'],
					'text' => (string) $answer['text'],
					'row'  => $rows[ (int) $answer['id'] ],
				);
			}
		}
		return $out;
	}

	/**
	 * The days an entry may be moved to, read with its water.
	 *
	 * @param object $store Store.
	 * @param array  $row   Hydrated log row.
	 * @param string $water Water key.
	 * @param array  $here  tanks, stays, early.
	 * @param string $today Site date.
	 * @return array{min: string, max: string}
	 */
	public static function row_days( $store, array $row, $water, array $here, $today ) {
		$setup = (int) ( $row['setup_id'] ?? 0 ) > 0 ? $store->setup( (int) $row['setup_id'] ) : null;
		$first = '' !== (string) $water && 'b' === $water[0] ? self::floor_day( $water, $today, $here['tanks'], $here['stays'], $here['early'] ) : '';
		return self::edit_days( $row, $first, $today, is_array( $setup ) ? $setup : null );
	}

	/** "Metronidazole", "copper": an entry's name without its number. */
	private static function name_of( array $row ) {
		if ( 'copper' === (string) $row['kind'] ) {
			return 'copper';
		}
		$text  = self::text_of( $row );
		$words = explode( ' ', $text );
		return null !== Shelf::note_amount( $text ) && count( $words ) > 2 ? implode( ' ', array_slice( $words, 0, -2 ) ) : $text;
	}

	/**
	 * A dose's note with another amount: its name as it was logged; of the
	 * rest only "logged late …" and the workbook's mark stay — the working
	 * ("9.5 mg per gallon, 205 gal") would no longer be true (the second row
	 * keeps the whole note).
	 *
	 * @param string $note  Log note.
	 * @param array  $typed amount, unit.
	 * @param string $med   Medication key ('' = not on the list).
	 * @return string
	 */
	private static function note_with( $note, array $typed, $med ) {
		$plain = Import::strip_marker( $note );
		$parts = explode( ' · ', $plain );
		$words = explode( ' ', $parts[0] );
		$name  = null !== Shelf::note_amount( $parts[0] ) && count( $words ) > 2 ? implode( ' ', array_slice( $words, 0, -2 ) ) : ( '' !== $med ? Protocol::medication_label( $med ) : $parts[0] );
		$out   = trim( $name . ' ' . Dose::num( $typed[0], 2 ) . ' ' . $typed[1] );
		/* translators: %s: date */
		$late  = rtrim( sprintf( __( 'logged late %s', 'fishotel-misc-plugin' ), '' ) );
		foreach ( array_slice( $parts, 1 ) as $part ) {
			if ( 0 === strpos( $part, $late ) ) {
				$out .= ' · ' . $part;
			}
		}
		$marker = Import::marker_of( $note );
		return $out . ( '' !== $marker ? ' · ' . $marker : '' );
	}

	/* ============================================================== */
	/*  What changed by it                                             */
	/* ============================================================== */

	/**
	 * The one sentence after an answer: where these fish stand now (pure) —
	 * the first that is true: held or no longer held for "QT not started";
	 * the bath day moved (with the reason in front when the dose counts for
	 * no run); the dose counts for no run; a red line gone or open
	 * again. '' when nothing of it changed (a temporary tank is never read
	 * for missed steps).
	 *
	 * @param array    $before Missed::room() before.
	 * @param array    $after  Missed::room() after.
	 * @param string   $water  Water key.
	 * @param string   $today  Site date.
	 * @param string[] $meds   Medications of the entry as it stands now.
	 * @param string   $day    The day it stands on now ('' = removed).
	 * @return string
	 */
	public static function outcome( array $before, array $after, $water, $today, array $meds = array(), $day = '' ) {
		$was = (array) ( $before['waters'][ $water ] ?? array() );
		$is  = (array) ( $after['waters'][ $water ] ?? array() );
		if ( ! $was && ! $is ) {
			return '';
		}
		$held_was = (array) ( $was['held'] ?? array() );
		$held_is  = (array) ( $is['held'] ?? array() );
		if ( array_diff( $held_is, $held_was ) ) {
			return __( 'These fish read “QT not started” now: the red box asks.', 'fishotel-misc-plugin' );
		}
		if ( array_diff( $held_was, $held_is ) ) {
			return __( 'Their QT counts as started.', 'fishotel-misc-plugin' );
		}

		// A dose too close to the one before it counts for no run: said with the bath day it moves, or alone.
		$why = '';
		foreach ( '' !== (string) $day ? $meds : array() as $med ) {
			$gap = self::too_close( (array) ( $is['courses'][ $med ] ?? array() ), (string) $day );
			if ( $gap > 0 ) {
				/* translators: %d: days */
				$why = sprintf( _n( 'The run does not count it: its doses are %d day apart or more.', 'The run does not count it: its doses are %d days apart or more.', $gap, 'fishotel-misc-plugin' ), $gap );
				break;
			}
		}

		// The bath day of each group: the moved one, else the planned one (which no dose changes).
		$days = array();
		$back = true;
		foreach ( array_keys( (array) ( $after['moves'] ?? array() ) + (array) ( $before['moves'] ?? array() ) ) as $stay ) {
			$one     = $before['moves'][ $stay ] ?? null;
			$two     = $after['moves'][ $stay ] ?? null;
			$planned = (string) ( null !== $one ? $one['planned'] : $two['planned'] );
			$then    = null !== $one ? (string) $one['now'] : $planned;
			$now     = null !== $two ? (string) $two['now'] : $planned;
			if ( $then !== $now ) {
				$days[ $now ] = true;
				$back         = $back && $now === $planned;
			}
		}
		if ( $days ) {
			ksort( $days );
			$days  = array_keys( $days );
			$shown = array_map( array( Dates::class, 'us' ), $days );
			if ( count( $days ) > 1 ) {
				$last = array_pop( $shown );
				/* translators: 1: dates, 2: the last date */
				return self::with( $why, sprintf( __( 'The baths are now %1$s and %2$s.', 'fishotel-misc-plugin' ), implode( ', ', $shown ), $last ) );
			}
			if ( strcmp( $days[0], (string) $today ) < 0 ) {
				/* translators: %s: date */
				return self::with( $why, sprintf( __( 'The bath was due on %s.', 'fishotel-misc-plugin' ), $shown[0] ) );
			}
			return self::with(
				$why,
				$back
					/* translators: %s: date */
					? sprintf( __( 'The bath is back on %s.', 'fishotel-misc-plugin' ), $shown[0] )
					/* translators: %s: date */
					: sprintf( __( 'The bath moves to %s.', 'fishotel-misc-plugin' ), $shown[0] )
			);
		}
		if ( '' !== $why ) {
			return $why;
		}

		$lines = count( Missed::items_of( $after, $water ) ) - count( Missed::items_of( $before, $water ) );
		if ( 0 === $lines ) {
			return '';
		}
		return $lines < 0 ? __( 'Its red line is gone.', 'fishotel-misc-plugin' ) : __( 'A red line is open again at the top of To do.', 'fishotel-misc-plugin' );
	}

	/**
	 * The rule's days between doses when a dose of that day counts for no
	 * group's run and stands closer than that to one that does; else 0.
	 *
	 * @param array  $course waters[…]['courses'][med].
	 * @param string $day    Y-m-d.
	 * @return int
	 */
	private static function too_close( array $course, $day ) {
		$gap  = (int) ( $course['rule']['gap'] ?? 0 );
		$near = false;
		foreach ( $gap > 0 ? (array) ( $course['per_group'] ?? array() ) : array() as $walk ) {
			foreach ( array_merge( (array) ( $walk['counted'] ?? array() ), (array) ( $walk['extras'] ?? array() ) ) as $dose ) {
				if ( isset( $dose['given'] ) && ! $dose['given'] ) {
					continue;
				}
				if ( $day === (string) $dose['date'] || $day === (string) ( $dose['was'] ?? '' ) ) {
					return 0;
				}
				$near = $near || abs( Courses::apart( (string) $dose['date'], $day ) ) < $gap;
			}
		}
		return $near ? $gap : 0;
	}

	/* ============================================================== */
	/*  History                                                        */
	/* ============================================================== */

	/**
	 * The History tab with a page of the tank log, or one entry open on it.
	 *
	 * @param array $args water, show, lp, edit | remove (an entry's id), from.
	 * @return string
	 */
	public static function history_url( array $args = array() ) {
		return Admin::page_url( 'events', array_filter( $args, 'strlen' ) ) . '#fh-cr-log';
	}

	/**
	 * What the History tab was asked for (pure).
	 *
	 * @param array $get The address (unslashed).
	 * @return array{water: string, show: string, lp: int, edit: int, remove: int, from: string}
	 */
	public static function asked( array $get ) {
		$text = static function ( $key ) use ( $get ) {
			return isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) ? (string) $get[ $key ] : '';
		};
		return array(
			'water'  => 1 === preg_match( '/^[bs][1-9]\d{0,9}$/', $text( 'water' ) ) ? $text( 'water' ) : '',
			'show'   => 'treat' === $text( 'show' ) ? 'treat' : '',
			'lp'     => max( 1, min( 100000, (int) $text( 'lp' ) ) ),
			'edit'   => max( 0, (int) $text( 'edit' ) ),
			'remove' => max( 0, (int) $text( 'remove' ) ),
			'from'   => 'todo' === $text( 'from' ) ? 'todo' : '',
		);
	}

	/** The part of asked() that names a page of the log, as an address has it. */
	private static function page_args( array $asked ) {
		return array(
			'water' => $asked['water'],
			'show'  => $asked['show'],
			'lp'    => $asked['lp'] > 1 ? (string) $asked['lp'] : '',
		);
	}

	/** Where the desk goes after a change: To do when it came from there, else the page of the log it was on. */
	private static function next_url( array $raw ) {
		$asked = self::asked( $raw );
		return 'todo' === $asked['from'] ? Admin_Temp::todo_url() : self::history_url( self::page_args( $asked ) );
	}

	/**
	 * Everything the History tab draws of the tank log.
	 *
	 * @param object $store    Store (or stand-in).
	 * @param array  $get      The address (unslashed).
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{rows: array[], asked: array, waters: array, heading: string, lines: array, newer: string, older: string, args: array, open: array|null}
	 */
	public static function history( $store, array $get, $today, array $settings ) {
		$asked = self::asked( $get );
		$meds  = Medications::from_settings( $settings );
		$page  = $store->log_page(
			array(
				'water' => $asked['water'],
				'what'  => $asked['show'],
				'page'  => $asked['lp'],
				'per'   => self::PER_PAGE,
			)
		);
		$waters = array();
		foreach ( Layout::sort_buildings( (array) $store->buildings() ) as $building ) {
			if ( ! Layout::is_own_water( $building ) ) {
				$waters[ 'b' . (int) $building['id'] ] = Layout::building_label( $building );
			}
		}
		foreach ( (array) $store->tanks() as $tank ) {
			if ( Layout::is_slot( $tank ) && '' !== Missed::tank_water( $tank ) ) {
				$waters[ Missed::tank_water( $tank ) ] = Layout::tank_label( $tank ) . ( '' !== trim( (string) $tank['setup']['name'] ) ? ' · ' . trim( (string) $tank['setup']['name'] ) : '' );
			}
		}
		if ( '' !== $asked['water'] && ! isset( $waters[ $asked['water'] ] ) ) {
			$setup = 's' === $asked['water'][0] ? $store->setup( (int) substr( $asked['water'], 1 ) ) : null;
			if ( $setup ) {
				$waters[ $asked['water'] ] = Layout::slot_name( (int) $setup['slot'] ) . ' · ' . (int) $setup['tank_number'] . ( '' !== trim( (string) $setup['name'] ) ? ' · ' . trim( (string) $setup['name'] ) : '' ) . ' ' . __( '(taken down)', 'fishotel-misc-plugin' );
			}
		}
		/* translators: %d: count */
		$heading = sprintf( __( 'Tank log (latest %d)', 'fishotel-misc-plugin' ), self::PER_PAGE );
		if ( '' !== $asked['water'] || '' !== $asked['show'] || $asked['lp'] > 1 ) {
			$heading = __( 'Tank log', 'fishotel-misc-plugin' ) . ' — ' . implode(
				', ',
				array_filter(
					array(
						'' !== $asked['water'] ? ( $waters[ $asked['water'] ] ?? '?' ) : '',
						'' !== $asked['show'] ? __( 'doses, readings, tests and water changes', 'fishotel-misc-plugin' ) : '',
						/* translators: %d: page number */
						$asked['lp'] > 1 ? sprintf( __( 'page %d', 'fishotel-misc-plugin' ), $asked['lp'] ) : '',
					)
				)
			);
		}
		$args = self::page_args( $asked );
		$out  = array(
			'rows'    => (array) $page['rows'],
			'asked'   => $asked,
			'waters'  => $waters,
			'heading' => $heading,
			'lines'   => $page['rows'] ? self::change_lines( (array) $store->entry_changes( array_column( $page['rows'], 'id' ) ), $meds ) : array(),
			'newer'   => $asked['lp'] > 1 ? self::history_url( array_merge( $args, array( 'lp' => $asked['lp'] > 2 ? (string) ( $asked['lp'] - 1 ) : '' ) ) ) : '',
			'older'   => $page['more'] ? self::history_url( array_merge( $args, array( 'lp' => (string) ( $asked['lp'] + 1 ) ) ) ) : '',
			'args'    => $args,
			'open'    => null,
		);
		$id = $asked['edit'] > 0 ? $asked['edit'] : $asked['remove'];
		if ( $id > 0 ) {
			$row         = $store->log_entry( $id );
			$out['open'] = null === $row
				? array( 'why' => __( 'That entry is not in the log.', 'fishotel-misc-plugin' ) )
				: self::open_entry( $store, $row, $asked, $today, $settings, $meds );
		}
		return $out;
	}

	/**
	 * One entry open on History: its form, or the question before Remove.
	 *
	 * @return array why ('' = it can be changed), verb (edit | remove), entry, where, day_text, from, args.
	 */
	private static function open_entry( $store, array $row, array $asked, $today, array $settings, array $meds ) {
		$water = Missed::row_water( $row, self::by_id( (array) $store->tanks() ) );
		$here  = self::water(
			array(
				'store'    => $store,
				'settings' => $settings,
				'today'    => $today,
			),
			$water
		);
		$seen = null;
		if ( $asked['remove'] > 0 && ( 'copper' === $row['kind'] || 'copper' === self::med_of( $row, $meds ) ) ) {
			$store->room( (string) $today, $settings, Settings::protocols() );
			$seen = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		}
		$where = isset( $row['tank_number'] ) && null !== $row['tank_number'] && 's' !== substr( $water, 0, 1 ) ? Layout::tank_label( array( 'number' => (int) $row['tank_number'] ) ) : $here['name'];
		return array(
			'why'   => self::why_not( $row, $today ),
			'verb'  => $asked['edit'] > 0 ? 'edit' : 'remove',
			'entry' => self::entry( $row, self::row_days( $store, $row, $water, $here, $today ), $meds, $where, $seen, $settings ),
			'where' => $where,
			'from'  => $asked['from'],
		);
	}
}
