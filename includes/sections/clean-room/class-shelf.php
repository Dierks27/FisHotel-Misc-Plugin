<?php
/**
 * On the shelf — PURE (0.46.40): how many copper tests and how much of
 * each medication the owner has left. One set of rules for both:
 *
 *   left = the number last counted by hand + what was added since
 *          − what was used since,
 *
 * worked out fresh every time from the tank log every screen already
 * writes. Nothing here has SQL, a clock or an option of its own: the rows,
 * the time and the stored shape are handed in (Shelf_Book reads and
 * writes them; Shelf_Need looks ahead).
 *
 * COPPER TESTS. One copper reading = one test, wherever it was logged (the
 * desk, the phone, voice, a dose's "Now", a missed test answered "It was
 * done"). The one rule about a reading typed again (same_reading()): the
 * same number in the same water within 10 minutes is one test, also with
 * the dot in another place (24, then 2.4) — a double press or a slip. Any
 * other number is another test: counting one too many reminds early,
 * counting one too few reminds too late.
 *
 * MEDICATIONS. A dose logged with an amount uses that amount. A dose line
 * ticked Done has no amount in the log, so it uses the amount the line
 * suggested when it was ticked, kept in this feature's own option by the
 * log row's id (Shelf_Book::ticked()) — the log row itself stays the tick
 * it always was. In one water on one day a tick and a logged amount of one
 * medication are one dose, and the logged amount wins; two logged doses
 * are two.
 *
 * SINCE THE COUNT. A row is used up after the count when it was entered
 * after it (its id is higher) AND it is not stamped before it: a reading
 * or a dose "logged late" is stamped on the day it was done (noon), so one
 * done before the count is not taken off again — the packet was gone when
 * he counted.
 *
 * The stored option (normalize()):
 *   box    tests in a box (25)
 *   items  'copper_test' or 'med:<medication key>' =>
 *            unit     'test', or the unit the amounts are kept in
 *            qty      the number last counted
 *            at       when, UTC 'Y-m-d H:i:s'
 *            id       the highest tank log id at that moment
 *            hand     the highest log id of the doses with no amount that a "Used some, not logged" settled (0 = none)
 *            added    what was added since, less what was used and not logged
 *            remind   "Remind me at" (null = not set)
 *            ordered  the day "I ordered more" was pressed ('' = not)
 *            rev      counts every change (a press from an older page is refused)
 *            log      the last 20 changes: what (a verb, or 'box' = a new box size), qty, left, at, by (the user's id), who (the name then)
 *   ticks  tank log row id => medication key => [ amount, unit ]; amount null = a dose nobody can tell the amount of
 *          (a step that says only "the combo", redosed()); one of those from before the count is kept when it was
 *          ticked on the count's own day
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shelf
 */
class Shelf {

	/**
	 * The item key of the copper tests, and what a medication's starts with.
	 */
	const TESTS = 'copper_test';
	const MED   = 'med:';

	/**
	 * The defaults of the copper tests: a Hanna HI702-25 box holds 25, and
	 * the reminder comes at 10 left.
	 */
	const BOX    = 25;
	const REMIND = 10;

	/**
	 * The same reading again within so many seconds is the same test.
	 */
	const SAME_SECONDS = 600;

	/**
	 * The changes kept per item.
	 */
	const KEEP = 20;

	/**
	 * The most a count, an amount, a box and a delivery may be.
	 */
	const MAX_TESTS  = 9999;
	const MAX_AMOUNT = 100000;
	const MAX_BOX    = 1000;
	const MAX_BOXES  = 100;

	/**
	 * What a press may do.
	 *
	 * @var string[]
	 */
	const VERBS = array( 'count', 'add', 'used', 'ordered', 'remind' );

	/* ============================================================== */
	/*  The stored shape                                               */
	/* ============================================================== */

	/**
	 * The option in its shape, from whatever is stored.
	 *
	 * @param mixed $raw Stored value.
	 * @return array{box: int, items: array<string, array>, ticks: array<int, array>}
	 */
	public static function normalize( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$box   = isset( $raw['box'] ) && is_numeric( $raw['box'] ) ? (int) $raw['box'] : self::BOX;
		$items = array();
		foreach ( (array) ( $raw['items'] ?? array() ) as $key => $item ) {
			$key = (string) $key;
			if ( ! is_array( $item ) || ( self::TESTS !== $key && '' === self::med_of( $key ) ) || ! isset( $item['qty'] ) || ! is_numeric( $item['qty'] ) || 19 !== strlen( (string) ( $item['at'] ?? '' ) ) ) {
				continue;
			}
			$log = array();
			foreach ( (array) ( $item['log'] ?? array() ) as $entry ) {
				if ( is_array( $entry ) && isset( $entry['what'] ) ) {
					$log[] = array(
						'what' => (string) $entry['what'],
						'qty'  => isset( $entry['qty'] ) && is_numeric( $entry['qty'] ) ? (float) $entry['qty'] : null,
						'left' => isset( $entry['left'] ) && is_numeric( $entry['left'] ) ? (float) $entry['left'] : null,
						'at'   => (string) ( $entry['at'] ?? '' ),
						'by'   => (int) ( $entry['by'] ?? 0 ),
						'who'  => (string) ( $entry['who'] ?? '' ),
					);
				}
			}
			$items[ $key ] = array(
				'unit'    => self::TESTS === $key ? 'test' : (string) ( $item['unit'] ?? '' ),
				'qty'     => (float) $item['qty'],
				'at'      => (string) $item['at'],
				'id'      => (int) ( $item['id'] ?? 0 ),
				'hand'    => (int) ( $item['hand'] ?? 0 ),
				'added'   => (float) ( $item['added'] ?? 0 ),
				'remind'  => isset( $item['remind'] ) && is_numeric( $item['remind'] ) ? max( 0.0, (float) $item['remind'] ) : null,
				'ordered' => Replay::is_date( $item['ordered'] ?? '' ) ? (string) $item['ordered'] : '',
				'rev'     => (int) ( $item['rev'] ?? 1 ),
				'log'     => array_slice( $log, 0, self::KEEP ),
			);
		}
		$ticks = array();
		foreach ( (array) ( $raw['ticks'] ?? array() ) as $id => $amounts ) {
			foreach ( is_array( $amounts ) ? $amounts : array() as $med => $amount ) {
				if ( (int) $id > 0 && is_array( $amount ) && array_key_exists( 0, $amount ) && isset( $amount[1] ) && ( null === $amount[0] || is_numeric( $amount[0] ) ) ) {
					$ticks[ (int) $id ][ (string) $med ] = array( null === $amount[0] ? null : (float) $amount[0], (string) $amount[1] );
				}
			}
		}
		return array(
			'box'   => $box >= 1 && $box <= self::MAX_BOX ? $box : self::BOX,
			'items' => $items,
			'ticks' => $ticks,
		);
	}

	/**
	 * The medication key of an item key ('' = the copper tests, or nothing).
	 *
	 * @param string $item Item key.
	 * @return string
	 */
	public static function med_of( $item ) {
		return 0 === strpos( (string) $item, self::MED ) ? (string) substr( (string) $item, strlen( self::MED ) ) : '';
	}

	/* ============================================================== */
	/*  What was used                                                  */
	/* ============================================================== */

	/**
	 * The day of a row on the site's calendar ('' when it has no time).
	 *
	 * @param string $utc UTC 'Y-m-d H:i:s'.
	 * @param mixed  $tz  Site zone.
	 * @return string
	 */
	private static function day_of( $utc, $tz ) {
		return '' !== (string) $utc ? (string) Replay::event_date( (string) $utc, $tz ) : '';
	}

	/**
	 * Whether a row is one of after the count: entered after it (a higher
	 * id) and not stamped before it (see the file's head).
	 *
	 * @param array $row  id, logged_at.
	 * @param array $item A stored item (id, at).
	 * @return bool
	 */
	public static function after_count( array $row, array $item ) {
		return (int) ( $row['id'] ?? 0 ) > (int) $item['id'] && strcmp( (string) ( $row['logged_at'] ?? '' ), (string) $item['at'] ) >= 0;
	}

	/**
	 * A reading's digits without the dot and the zeros round it: 2.4, 2.40,
	 * 24 and 0.24 are all "24".
	 *
	 * @param float $value Reading.
	 * @return string
	 */
	private static function digits( $value ) {
		return trim( str_replace( '.', '', number_format( (float) $value, 3, '.', '' ) ), '0' );
	}

	/**
	 * Whether a reading is another one typed again: the same water, the same
	 * digits (24, then 2.4), at most 10 minutes apart.
	 *
	 * @param array $a value, water, ts.
	 * @param array $b value, water, ts.
	 * @return bool
	 */
	public static function same_reading( array $a, array $b ) {
		return $a['water'] === $b['water'] && abs( (int) $a['ts'] - (int) $b['ts'] ) <= self::SAME_SECONDS && self::digits( $a['value'] ) === self::digits( $b['value'] );
	}

	/**
	 * The rows oldest first, without the imported ones, each with its water
	 * (Missed::water_key(): a building and all its tanks are one water, a
	 * temporary tank is its setup's own).
	 *
	 * @param array[] $rows  Tank log rows.
	 * @param array   $by_id Tanks by id.
	 * @param string  $kind  copper | dose.
	 * @param array   $too   Row ids taken as well, whatever their kind (id => anything).
	 * @return array[]
	 */
	private static function rows_of( array $rows, array $by_id, $kind, array $too = array() ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ( $kind !== (string) ( $row['kind'] ?? '' ) && ! isset( $too[ (int) ( $row['id'] ?? 0 ) ] ) ) || 'note' === (string) ( $row['kind'] ?? '' ) || 'import' === (string) ( $row['source'] ?? '' ) ) {
				continue; // A note is never one: an entry removed in History is a note now (0.46.44).
			}
			$row['water'] = Missed::row_water( $row, $by_id );
			if ( '' === $row['water'] ) {
				$row['water'] = 't' . (int) ( $row['tank_id'] ?? 0 ); // A tank gone from the layout: still a test, still a dose.
			}
			$out[] = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$c = strcmp( (string) ( $a['logged_at'] ?? '' ), (string) ( $b['logged_at'] ?? '' ) );
				return 0 !== $c ? $c : (int) $a['id'] - (int) $b['id'];
			}
		);
		return $out;
	}

	/**
	 * The copper readings since the count, each one test or the same one
	 * again. A reading typed again after the count of one typed before it is
	 * the test from before.
	 *
	 * @param array[] $rows  Tank log rows from the day of the count on.
	 * @param array   $by_id Tanks by id.
	 * @param array   $item  The stored item.
	 * @return array{used: float, uses: array[], unknown: int} uses: id, at, water, value, qty (1 or 0), why ('' | same).
	 */
	public static function tests_used( array $rows, array $by_id, array $item ) {
		$tests = array();
		$uses  = array();
		$used  = 0;
		foreach ( self::rows_of( $rows, $by_id, 'copper' ) as $row ) {
			if ( ! isset( $row['value'] ) || ! is_numeric( $row['value'] ) ) {
				continue;
			}
			$one  = array(
				'value' => (float) $row['value'],
				'water' => (string) $row['water'],
				'ts'    => (int) strtotime( (string) $row['logged_at'] . ' UTC' ),
			);
			$same = false;
			foreach ( $tests as $test ) {
				if ( self::same_reading( $one, $test ) ) {
					$same = true;
					break;
				}
			}
			if ( ! $same ) {
				$tests[] = $one;
			}
			if ( ! self::after_count( $row, $item ) ) {
				continue;
			}
			$used  += $same ? 0 : 1;
			$uses[] = array(
				'id'    => (int) $row['id'],
				'at'    => (string) $row['logged_at'],
				'water' => (string) $row['water'],
				'value' => $one['value'],
				'qty'   => $same ? 0.0 : 1.0,
				'why'   => $same ? 'same' : '',
			);
		}
		return array(
			'used'    => (float) $used,
			'uses'    => $uses,
			'unknown' => 0,
		);
	}

	/**
	 * The amount a dose's note names: "Metronidazole 5.1 g · 25 mg per
	 * gallon, 205 gal" → 5.1, "g". Null when it does not end in a number and
	 * a unit.
	 *
	 * @param string $note Log note.
	 * @return array{0: float, 1: string}|null
	 */
	public static function note_amount( $note ) {
		$words = explode( ' ', trim( explode( ' · ', trim( Import::strip_marker( (string) $note ) ), 2 )[0] ) );
		$unit  = (string) array_pop( $words );
		$text  = (string) array_pop( $words );
		return in_array( $unit, Medications::UNITS, true ) && is_numeric( $text ) && (float) $text > 0 ? array( (float) $text, $unit ) : null;
	}

	/**
	 * The medications a step names, by key: each part of "A + B + C", else
	 * the one its label names. A part that is on no list is left out.
	 *
	 * @param string $label Step label, or a tick's note.
	 * @param array  $meds  key => medication.
	 * @return array<string, string> medication key => the part of the label.
	 */
	public static function step_meds( $label, array $meds ) {
		$label = Todo::key_label( $label );
		$parts = Todo::combo( $label );
		$out   = array();
		foreach ( $parts ? $parts : array( $label ) as $part ) {
			$key = Medications::key_for( $part, $meds );
			if ( null !== $key && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = (string) $part;
			}
		}
		return $out;
	}

	/**
	 * The medications a step puts in without a word about how much (pure):
	 * "25 % water change, then the combo" of the Trifecta schedule means the
	 * medications of that schedule's "A + B + C" line (with no such line,
	 * every medication its dose lines name); "Water change, then
	 * Metronidazole" means that one. Never one dosed to a level. Such a dose
	 * is not guessed: the panel says "1 dose with no amount", and what the
	 * quarantines need of it is not told. Empty for every other step: a dose
	 * line that names its medications has its own amounts (step_meds()).
	 *
	 * @param string  $label Step label, or a tick's note.
	 * @param string  $kind  Its kind.
	 * @param array[] $steps The schedule it stands in.
	 * @param array   $meds  key => medication.
	 * @return string[] Medication keys.
	 */
	public static function redosed( $label, $kind, array $steps, array $meds ) {
		if ( ! in_array( (string) $kind, array( 'dose', 'water_change', 'other' ), true ) ) {
			return array();
		}
		$label = Todo::key_label( $label );
		$words = explode( ' ', str_replace( array( ',', '.', ';', ':', '(', ')', '/' ), ' ', strtolower( $label ) ) );
		$found = array_keys( self::step_meds( $label, $meds ) );
		if ( $found ) {
			$found = 'water_change' === (string) $kind && in_array( 'then', $words, true ) ? $found : array();
		} elseif ( array_intersect( array( 'combo', 'combination' ), $words ) ) {
			$all = array();
			foreach ( $steps as $step ) {
				if ( 'dose' !== (string) ( $step['kind'] ?? '' ) ) {
					continue;
				}
				$named = array_keys( self::step_meds( (string) $step['label'], $meds ) );
				$all   = array_merge( $all, $named );
				$found = Todo::combo( (string) $step['label'] ) ? array_merge( $found, $named ) : $found;
			}
			$found = $found ? $found : $all;
		}
		$out = array();
		foreach ( array_unique( array_map( 'strval', $found ) ) as $med ) {
			if ( 'to_level' !== (string) $meds[ $med ]['mode'] ) {
				$out[] = $med;
			}
		}
		return $out;
	}

	/**
	 * The doses of one medication since the count. Per water and day: every
	 * logged amount is a dose; a tick with no logged amount is one dose of
	 * the amount kept for it; a tick beside a logged amount is that same
	 * dose (the earlier of the two says when it went in). A tick whose amount
	 * nobody knows is one to take off by hand, until "Used some, not logged"
	 * was pressed for it (the item's `hand`, press()).
	 *
	 * @param array[] $rows  Tank log rows from the day of the count on.
	 * @param array   $by_id Tanks by id.
	 * @param array   $item  The stored item.
	 * @param string  $med   Medication key.
	 * @param array   $meds  key => medication.
	 * @param array   $ticks The option's ticks.
	 * @param mixed   $tz    Site zone.
	 * @return array{used: float, uses: array[], unknown: int, other: array[]} uses: id, at, water, amount, unit, qty (in the
	 *         item's unit), why ('' | tick | none = no amount known | hand = none, and taken off by hand since | unit = a unit that
	 *         does not convert); unknown = the doses with no amount still to be taken off by hand.
	 */
	public static function doses_used( array $rows, array $by_id, array $item, $med, array $meds, array $ticks, $tz = null ) {
		$med   = (string) $med;
		$days  = array();
		$blind = array(); // Ticks of a step that says no amount and no name, kept as such (redosed()).
		foreach ( $ticks as $id => $amounts ) {
			if ( array_key_exists( $med, $amounts ) && null === $amounts[ $med ][0] ) {
				$blind[ (int) $id ] = true;
			}
		}
		foreach ( self::rows_of( $rows, $by_id, 'dose', $blind ) as $row ) {
			$note = trim( Import::strip_marker( (string) ( $row['note'] ?? '' ) ) );
			$at   = $row['water'] . '|' . self::day_of( (string) $row['logged_at'], $tz );
			if ( isset( $row['value'] ) && is_numeric( $row['value'] ) ) {
				if ( (string) Medications::key_for( $note, $meds ) === $med ) {
					$days[ $at ]['logs'][] = $row;
				}
			} elseif ( isset( $blind[ (int) $row['id'] ] ) || isset( self::step_meds( $note, $meds )[ $med ] ) ) {
				$days[ $at ]['ticks'][] = $row;
			}
		}
		$uses = array();
		foreach ( $days as $day ) {
			$marks = $day['ticks'] ?? array();
			foreach ( $day['logs'] ?? array() as $n => $row ) {
				if ( ! self::after_count( $row, $item ) || ( 0 === $n && $marks && ! self::after_count( $marks[0], $item ) ) ) {
					continue; // Before the count — also a dose ticked before it whose amount was typed after.
				}
				$amount = self::note_amount( (string) $row['note'] );
				$amount = null !== $amount ? $amount : array( (float) $row['value'], (string) $item['unit'] );
				$qty    = Dose::convert( $amount[0], $amount[1], (string) $item['unit'] );
				$uses[] = array(
					'id'     => (int) $row['id'],
					'at'     => (string) $row['logged_at'],
					'water'  => (string) $row['water'],
					'amount' => $amount[0],
					'unit'   => $amount[1],
					'qty'    => null === $qty ? 0.0 : (float) $qty,
					'why'    => null === $qty ? 'unit' : '',
				);
			}
			if ( ! $marks || ! empty( $day['logs'] ) || ! self::after_count( $marks[0], $item ) ) {
				continue;
			}
			$kept = null;
			$hand = false; // Taken off by hand: the marks there were at that press had no amount. Ticked again since, it is the same dose.
			foreach ( $marks as $row ) {
				$hand = $hand || (int) $row['id'] <= (int) ( $item['hand'] ?? 0 );
			}
			foreach ( $marks as $row ) {
				$hand = $hand && ! ( isset( $ticks[ (int) $row['id'] ][ $med ][0] ) && (int) $row['id'] <= (int) $item['hand'] );
			}
			foreach ( $hand ? array() : $marks as $row ) {
				if ( isset( $ticks[ (int) $row['id'] ][ $med ][0] ) ) {
					$kept = $ticks[ (int) $row['id'] ][ $med ];
					break; // Ticked twice (a double press, two tanks' own screens): one dose, the first one's amount.
				}
			}
			$qty = null !== $kept ? Dose::convert( $kept[0], $kept[1], (string) $item['unit'] ) : null;
			if ( null !== $kept && $kept[0] <= 0 ) {
				continue; // The line said there was nothing to add.
			}
			$uses[] = array(
				'id'     => (int) $marks[0]['id'],
				'at'     => (string) $marks[0]['logged_at'],
				'water'  => (string) $marks[0]['water'],
				'amount' => null !== $kept ? $kept[0] : null,
				'unit'   => null !== $kept ? $kept[1] : '',
				'qty'    => null !== $qty ? (float) $qty : 0.0,
				'why'    => null === $kept ? ( $hand ? 'hand' : 'none' ) : ( null === $qty ? 'unit' : 'tick' ),
			);
		}
		usort(
			$uses,
			static function ( $a, $b ) {
				$c = strcmp( $a['at'], $b['at'] );
				return 0 !== $c ? $c : $a['id'] - $b['id'];
			}
		);
		$used    = 0.0;
		$unknown = 0;
		foreach ( $uses as $use ) {
			$used    += $use['qty'];
			$unknown += 'none' === $use['why'] ? 1 : 0;
		}
		return array(
			'used'    => $used,
			'uses'    => $uses,
			'unknown' => $unknown,
		);
	}

	/* ============================================================== */
	/*  How it stands                                                  */
	/* ============================================================== */

	/**
	 * Every counted item as it stands now: the copper tests first, then the
	 * medications in the list's own order. An item whose medication is
	 * retired is left out (its count is kept).
	 *
	 * @param array    $option  normalize().
	 * @param array[]  $rows    Tank log rows (copper and dose, not imported) from the day of the earliest count on.
	 * @param array    $by_id   Tanks by id.
	 * @param array    $meds    key => medication.
	 * @param array    $needs   Shelf_Need::look(): copper_tests (int|null), meds (key => amount in the medication's unit | null),
	 *                          least (key => the part of it that is known).
	 * @param mixed    $tz      Site zone.
	 * @return array[] key, med, name, unit, type_in (the unit its amounts are typed for: the medication's own when that was
	 *         changed since to one the count does not convert to), left (never below 0), raw, over, need, least, remind, low, ordered, red, unknown, uses, item.
	 */
	public static function status( array $option, array $rows, array $by_id, array $meds, array $needs = array(), $tz = null ) {
		$keys = array( self::TESTS );
		foreach ( Medications::active( $meds ) as $key => $medication ) {
			$keys[] = self::MED . $key;
		}
		$out = array();
		foreach ( $keys as $key ) {
			if ( ! isset( $option['items'][ $key ] ) ) {
				continue;
			}
			$item = $option['items'][ $key ];
			$med  = self::med_of( $key );
			$use  = '' === $med ? self::tests_used( $rows, $by_id, $item ) : self::doses_used( $rows, $by_id, $item, $med, $meds, $option['ticks'], $tz );
			$raw  = round( $item['qty'] + $item['added'] - $use['used'], 4 );
			$left = max( 0.0, $raw );
			$need = '' === $med ? ( $needs['copper_tests'] ?? null ) : ( $needs['meds'][ $med ] ?? null );
			$sure = '' === $med ? null : ( $needs['least'][ $med ] ?? null );
			if ( '' !== $med ) {
				$need = null === $need ? null : Dose::convert( (float) $need, (string) $meds[ $med ]['unit'], (string) $item['unit'] );
				$sure = null === $sure ? null : Dose::convert( (float) $sure, (string) $meds[ $med ]['unit'], (string) $item['unit'] );
			}
			$need = null === $need ? null : round( (float) $need, 4 );
			$sure = null === $sure ? null : round( (float) $sure, 4 );
			$out[] = self::judge(
				array(
					'key'     => $key,
					'med'     => $med,
					'name'    => '' === $med ? __( 'Copper tests', 'fishotel-misc-plugin' ) : (string) $meds[ $med ]['label'],
					'unit'    => (string) $item['unit'],
					'type_in' => '' === $med ? 'test' : self::kept_unit( $item, $meds[ $med ] ),
					'left'    => $left,
					'raw'     => $raw,
					'over'    => $raw < 0,
					'need'    => $need,
					'least'   => $sure,
					'remind'  => $item['remind'],
					'ordered' => $item['ordered'],
					'unknown' => (int) $use['unknown'],
					'uses'    => $use['uses'],
					'item'    => $item,
				)
			);
		}
		return $out;
	}

	/**
	 * The unit an item is kept in: the one it was counted in while the
	 * medication's converts to it (mg, g), else the medication's — Settings
	 * changed it, and only a new count can say how much that is.
	 *
	 * @param array $item       The stored item.
	 * @param array $medication The medication.
	 * @return string
	 */
	private static function kept_unit( array $item, array $medication ) {
		return Dose::compatible( $item['unit'], $medication['unit'] ) ? (string) $item['unit'] : (string) $medication['unit'];
	}

	/**
	 * Whether an item is low, and whether it is red. The copper tests are low
	 * at or below "Remind me at" (0 = never) — a need larger than what is left
	 * is said, but reddens nothing. A medication is low when less is left than
	 * the quarantines running now need, or at or below its own "Remind me at"
	 * (blank or 0 = only the need decides). When the whole need cannot be told
	 * (need null: the sentence is left out), less than the part that is known
	 * is low all the same. Low is red until "I ordered more"
	 * is pressed, and red again with nothing left.
	 *
	 * @param array $row left, need, least, remind, med, ordered.
	 * @return array The same with low and red.
	 */
	public static function judge( array $row ) {
		$level      = null !== $row['remind'] ? (float) $row['remind'] : ( '' === $row['med'] ? (float) self::REMIND : 0.0 );
		$row['low'] = $level > 0 && $row['left'] <= $level;
		$need       = $row['need'] ?? ( $row['least'] ?? null );
		if ( '' !== $row['med'] && null !== $need && $row['left'] < $need ) {
			$row['low'] = true;
		}
		$row['red'] = $row['low'] && ( '' === $row['ordered'] || $row['left'] <= 0 );
		return $row;
	}

	/* ============================================================== */
	/*  Words                                                          */
	/* ============================================================== */

	/**
	 * A quantity as it is read: "23" for tests, "43.2 g", "62.5 mg", "3" for
	 * something counted in pieces. A weight reads in grams from 0.1 g up.
	 *
	 * @param float  $qty  Quantity.
	 * @param string $unit test | a unit of the list.
	 * @return string
	 */
	public static function qty( $qty, $unit ) {
		$qty  = max( 0.0, (float) $qty );
		$unit = (string) $unit;
		if ( 'test' === $unit || 'each' === $unit ) {
			return Dose::num( $qty, 2 );
		}
		if ( isset( Dose::MASS[ $unit ] ) ) {
			$mg   = $qty * Dose::MASS[ $unit ];
			$unit = $mg >= Dose::GRAMS_FROM || $mg <= 0 ? 'g' : 'mg';
			$qty  = 'g' === $unit ? $mg / 1000 : $mg;
		}
		return Dose::num( $qty, 2 ) . ' ' . $unit;
	}

	/**
	 * The unit an amount is typed in to start with: grams for a weight, as
	 * the phone's Dose sheet does, else the medication's own.
	 *
	 * @param string $unit Unit.
	 * @return string
	 */
	public static function typed_unit( $unit ) {
		return isset( Dose::MASS[ (string) $unit ] ) ? 'g' : (string) $unit;
	}

	/**
	 * "Copper tests: 23 left." / "0 left — count them again."
	 *
	 * @param array $row status() row.
	 * @return string
	 */
	public static function left_text( array $row ) {
		/* translators: %s: how much ("23", "43.2 g") */
		$text = sprintf( __( '%s left', 'fishotel-misc-plugin' ), self::qty( $row['left'], $row['unit'] ) );
		if ( empty( $row['over'] ) ) {
			return $text;
		}
		return $text . ' — ' . ( '' === $row['med'] ? __( 'count them again', 'fishotel-misc-plugin' ) : __( 'count again', 'fishotel-misc-plugin' ) );
	}

	/**
	 * The small line beside a copper reading box: "23 tests left".
	 *
	 * @param array[] $status status().
	 * @return array{text: string, red: bool}|null Null while the tests are not counted.
	 */
	public static function beside_reading( array $status ) {
		foreach ( $status as $row ) {
			if ( self::TESTS === $row['key'] ) {
				$n    = (int) round( $row['left'] );
				$text = empty( $row['over'] )
					/* translators: %d: tests */
					? sprintf( _n( '%d test left', '%d tests left', $n, 'fishotel-misc-plugin' ), $n )
					: __( '0 tests left — count them again', 'fishotel-misc-plugin' );
				return array(
					'text' => $text,
					'red'  => (bool) $row['low'],
				);
			}
		}
		return null;
	}

	/**
	 * What the quarantines still need of an item ('' when it cannot be told
	 * exactly, or nothing is to come): "The quarantines running now need 6
	 * more tests." and, when that is more than there is, how it compares.
	 * When it cannot be told exactly but the part that is known is already
	 * more than what is left, only that is said, with no number: the row is
	 * red, and this is why.
	 *
	 * @param array $row status() row.
	 * @return string
	 */
	public static function need_text( array $row ) {
		if ( null === $row['need'] && '' !== $row['med'] && $row['left'] < ( $row['least'] ?? 0 ) ) {
			return __( 'The quarantines running now need more than that.', 'fishotel-misc-plugin' );
		}
		if ( null === $row['need'] || $row['need'] <= 0 ) {
			return '';
		}
		if ( '' === $row['med'] ) {
			$n    = (int) $row['need'];
			/* translators: %d: tests */
			$text = sprintf( _n( 'The quarantines running now need %d more test.', 'The quarantines running now need %d more tests.', $n, 'fishotel-misc-plugin' ), $n );
		} else {
			/* translators: %s: amount with unit */
			$text = sprintf( __( 'The quarantines running now need %s more.', 'fishotel-misc-plugin' ), self::qty( $row['need'], $row['unit'] ) );
		}
		if ( $row['left'] < $row['need'] ) {
			/* translators: %s: how much is left */
			$text .= ' ' . sprintf( __( 'That is more than the %s left.', 'fishotel-misc-plugin' ), self::qty( $row['left'], $row['unit'] ) );
		}
		return $text;
	}

	/**
	 * "1 dose with no amount — take it off by hand." ('' when none).
	 *
	 * @param array $row status() row.
	 * @return string
	 */
	public static function unknown_text( array $row ) {
		$n = (int) $row['unknown'];
		if ( $n <= 0 ) {
			return '';
		}
		/* translators: %d: doses */
		return sprintf( _n( '%d dose with no amount — take it off by hand.', '%d doses with no amount — take them off by hand.', $n, 'fishotel-misc-plugin' ), $n );
	}

	/**
	 * The newest dose with no amount a row names, as its log id (0 = none):
	 * what "Used some, not logged" posts, so that it settles what the owner
	 * was shown and nothing that came after.
	 *
	 * @param array $row status() row.
	 * @return int
	 */
	public static function noted( array $row ) {
		$id = 0;
		foreach ( $row['uses'] as $use ) {
			$id = 'none' === $use['why'] ? max( $id, (int) $use['id'] ) : $id;
		}
		return $id;
	}

	/**
	 * The one reminder line in all: what to order (red), and what is ordered
	 * already (quiet). Null when nothing is low.
	 *
	 * @param array[] $status status().
	 * @return array{red: string, quiet: string, count: int}|null
	 */
	public static function line( array $status ) {
		$red   = array();
		$quiet = array();
		foreach ( $status as $row ) {
			if ( empty( $row['low'] ) ) {
				continue;
			}
			$name = '' === $row['med'] ? __( 'copper tests', 'fishotel-misc-plugin' ) : (string) $row['name'];
			/* translators: 1: item, 2: how much */
			$text = sprintf( __( '%1$s (%2$s left)', 'fishotel-misc-plugin' ), $name, self::qty( $row['left'], $row['unit'] ) );
			if ( $row['red'] ) {
				$red[] = $text;
			} else {
				$quiet[] = $text . ' ' . \FisHotel\Misc\Dates::us( (string) $row['ordered'] );
			}
		}
		if ( ! $red && ! $quiet ) {
			return null;
		}
		return array(
			/* translators: %s: items ("copper tests (2 left), Metronidazole (4.1 g left)") */
			'red'   => $red ? sprintf( __( 'Time to order: %s.', 'fishotel-misc-plugin' ), implode( ', ', $red ) ) : '',
			/* translators: %s: items with the day each was ordered */
			'quiet' => $quiet ? sprintf( __( 'Ordered: %s.', 'fishotel-misc-plugin' ), implode( ', ', $quiet ) ) : '',
			'count' => count( $red ),
		);
	}

	/* ============================================================== */
	/*  A press                                                        */
	/* ============================================================== */

	/**
	 * One press on the panel, on the option as it is now. Every number is
	 * checked here; a refusal says what to type and changes nothing.
	 *
	 * @param array  $option normalize().
	 * @param array  $raw    verb, item, qty, unit, boxes, box, rev (the page's revision of the item), noted (with 'used': the
	 *                       newest dose with no amount the page named, noted()).
	 * @param array  $ctx    now (UTC), today (site date), by (user id), who (their name), last_id (the highest log id), meds,
	 *                       row (the item's status() row now, null = not counted yet), gone (with 'count' of a medication: the
	 *                       log ids of the day's ticks that put it in without saying how much, Shelf_Book::blind_ticks()).
	 * @return array{option: array, message: string}|array{error: string, reload?: bool}
	 */
	public static function press( array $option, array $raw, array $ctx ) {
		$text = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
		};
		$verb = $text( 'verb' );
		$key  = $text( 'item' );
		$med  = self::med_of( $key );
		$row  = '' !== $med ? Medications::get( $med, (array) $ctx['meds'] ) : null;
		if ( ! in_array( $verb, self::VERBS, true ) || ( self::TESTS !== $key && ( ! $row || ! empty( $row['retired'] ) ) ) ) {
			return array( 'error' => __( 'That cannot be counted. Pick a medication from the list.', 'fishotel-misc-plugin' ) );
		}
		$tests = self::TESTS === $key;
		$name  = $tests ? __( 'copper tests', 'fishotel-misc-plugin' ) : (string) $row['label'];
		$item  = $option['items'][ $key ] ?? null;
		if ( (string) ( null === $item ? 0 : $item['rev'] ) !== $text( 'rev' ) ) {
			return array(
				'error'  => __( 'This was pressed twice, or the number was changed on another screen. Look at it as it is now, then press again if it is still needed.', 'fishotel-misc-plugin' ),
				'reload' => true,
			);
		}
		if ( null === $item && 'count' !== $verb ) {
			return array( 'error' => __( 'Count it first: type how much is on the shelf.', 'fishotel-misc-plugin' ) );
		}

		$unit = $tests ? 'test' : ( null !== $item ? self::kept_unit( $item, $row ) : (string) $row['unit'] );
		if ( null !== $item && $unit !== $item['unit'] && in_array( $verb, array( 'add', 'used', 'remind' ), true ) ) {
			/* translators: 1: medication, 2: unit */
			return array( 'error' => sprintf( __( '%1$s is measured in %2$s now (Settings). Count it again first.', 'fishotel-misc-plugin' ), $name, $unit ) );
		}
		$left = is_array( $ctx['row'] ?? null ) ? (float) $ctx['row']['left'] : 0.0;
		$raw_left = is_array( $ctx['row'] ?? null ) ? (float) $ctx['row']['raw'] : 0.0;
		$note     = null;
		$box_note = null;

		if ( 'remind' === $verb ) {
			$typed = $text( 'qty' );
			if ( $tests ) {
				$level = self::whole( $typed, 0, self::MAX_TESTS );
				$box   = '' === $text( 'box' ) ? (int) $option['box'] : self::whole( $text( 'box' ), 1, self::MAX_BOX );
				if ( null === $level ) {
					return array( 'error' => __( 'Remind me at how many? A whole number from 0 to 9999 (0 = never).', 'fishotel-misc-plugin' ) );
				}
				if ( null === $box ) {
					return array( 'error' => __( 'How many tests are in a box? A whole number from 1 to 1000.', 'fishotel-misc-plugin' ) );
				}
				$new_box       = $box !== (int) $option['box'];
				$option['box'] = $box;
				$message       = $level > 0
					/* translators: 1: tests, 2: tests in a box */
					? sprintf( __( 'Saved: the reminder comes at %1$d copper tests left. A box holds %2$d.', 'fishotel-misc-plugin' ), $level, $box )
					/* translators: %d: tests in a box */
					: sprintf( __( 'Saved: no reminder for copper tests. A box holds %d.', 'fishotel-misc-plugin' ), $box );
			} else {
				$level = '' === $typed ? 0.0 : self::amount( $typed, $text( 'unit' ), $unit, true );
				if ( null === $level ) {
					return array( 'error' => self::amount_words() );
				}
				$message = $level > 0
					/* translators: 1: medication, 2: amount */
					? sprintf( __( 'Saved: %1$s reminds you at %2$s left, or when the quarantines need more than is left.', 'fishotel-misc-plugin' ), $name, self::qty( $level, $unit ) )
					/* translators: %s: medication */
					: sprintf( __( 'Saved: %s reminds you when the quarantines need more than is left.', 'fishotel-misc-plugin' ), $name );
			}
			$was            = $tests && null === $item['remind'] ? (float) self::REMIND : $item['remind'];
			$item['remind'] = $tests || $level > 0 ? (float) $level : null;
			$note           = array( 'remind', (float) $level, null );
			$box_note       = $tests && $new_box ? array( 'box', (float) $box, null ) : null; // Written down as what it is; with a new level as well, both.
			if ( null !== $box_note && $was === $item['remind'] ) {
				$note     = $box_note;
				$box_note = null;
			}
		} elseif ( 'ordered' === $verb ) {
			$item['ordered'] = (string) $ctx['today'];
			$note            = array( 'ordered', null, null );
			/* translators: 1: item, 2: date */
			$message = sprintf( __( 'Noted: more %1$s ordered %2$s.', 'fishotel-misc-plugin' ), $name, \FisHotel\Misc\Dates::us( (string) $ctx['today'] ) );
		} elseif ( 'count' === $verb ) {
			$qty = $tests ? self::whole( $text( 'qty' ), 0, self::MAX_TESTS ) : self::amount( $text( 'qty' ), $text( 'unit' ), $unit, true );
			if ( null === $qty ) {
				return array( 'error' => $tests ? __( 'How many tests are on the shelf? A whole number from 0 to 9999.', 'fishotel-misc-plugin' ) : self::amount_words() );
			}
			$was  = null === $item ? array(
				'remind'  => $tests ? (float) self::REMIND : null,
				'ordered' => '',
				'rev'     => 0,
				'log'     => array(),
			) : $item;
			if ( null !== $item && $unit !== $item['unit'] ) {
				$was['remind'] = null; // Its reminder was in the old unit.
			}
			$item = array(
				'unit'  => $unit,
				'qty'   => (float) $qty,
				'at'    => (string) $ctx['now'],
				'id'    => (int) $ctx['last_id'],
				'hand'  => 0,
				'added' => 0.0,
			) + $was;
			$note = array( 'count', (float) $qty, (float) $qty );
			foreach ( array_keys( $tests ? array() : $option['ticks'] ) as $id ) {
				unset( $option['ticks'][ $id ][ $med ] ); // From before this count …
			}
			foreach ( (array) ( $ctx['gone'] ?? array() ) as $id ) {
				$option['ticks'][ (int) $id ][ $med ] = array( null, '' ); // … but the day's doses with no amount stay known: not one of them went in after it.
			}
			if ( '' !== $item['ordered'] ) {
				// Counted above the level: the order is here (or not needed any more).
				$now = self::judge(
					array(
						'med'     => $med,
						'left'    => (float) $qty,
						'need'    => is_array( $ctx['row'] ?? null ) ? $ctx['row']['need'] : null,
						'least'   => is_array( $ctx['row'] ?? null ) ? ( $ctx['row']['least'] ?? null ) : null,
						'remind'  => $item['remind'],
						'ordered' => '',
					)
				);
				$item['ordered'] = $now['low'] ? $item['ordered'] : '';
			}
			/* translators: 1: how much, 2: item */
			$message = $tests ? sprintf( _n( 'Counted: %d copper test on the shelf.', 'Counted: %d copper tests on the shelf.', (int) $qty, 'fishotel-misc-plugin' ), (int) $qty ) : sprintf( __( 'Counted: %1$s of %2$s on the shelf.', 'fishotel-misc-plugin' ), self::qty( $qty, $unit ), $name );
		} else {
			if ( $tests && 'add' === $verb ) {
				$boxes = self::whole( $text( 'boxes' ), 1, self::MAX_BOXES );
				if ( null === $boxes ) {
					return array( 'error' => __( 'How many boxes? A whole number from 1 to 100.', 'fishotel-misc-plugin' ) );
				}
				$qty = (float) ( $boxes * (int) $option['box'] );
			} elseif ( $tests ) {
				$qty = 1.0;
			} else {
				$qty = self::amount( $text( 'qty' ), $text( 'unit' ), $unit, false );
				if ( null === $qty ) {
					return array( 'error' => self::amount_words() );
				}
			}
			if ( 'used' === $verb && $qty > $left + 1e-6 ) {
				/* translators: %s: how much */
				return array( 'error' => sprintf( __( 'Only %s left here. Count what is on the shelf and type that instead.', 'fishotel-misc-plugin' ), self::qty( $left, $unit ) ) );
			}
			// More was used than the books had: the shelf was empty, not below empty — what comes in counts from 0.
			$item['added'] = round( $item['added'] + ( $left - $raw_left ) + ( 'add' === $verb ? $qty : -$qty ), 4 );
			$now           = round( $left + ( 'add' === $verb ? $qty : -$qty ), 4 );
			$note          = array( $verb, (float) $qty, $now );
			if ( 'add' === $verb ) {
				$item['ordered'] = '';
			}
			if ( $tests && 'add' === $verb ) {
				/* translators: 1: tests added, 2: tests now */
				$message = sprintf( __( 'Added %1$d copper tests. You now have %2$d.', 'fishotel-misc-plugin' ), (int) $qty, (int) round( $now ) );
			} elseif ( $tests ) {
				/* translators: %d: tests now */
				$message = sprintf( __( 'One copper test taken off. You now have %d.', 'fishotel-misc-plugin' ), (int) round( $now ) );
			} else {
				/* translators: 1: amount, 2: medication, 3: amount now */
				$message = sprintf( 'add' === $verb ? __( 'Added %1$s of %2$s. You now have %3$s.', 'fishotel-misc-plugin' ) : __( 'Taken off: %1$s of %2$s. You now have %3$s.', 'fishotel-misc-plugin' ), self::qty( $qty, $unit ), $name, self::qty( $now, $unit ) );
			}
			if ( 'used' === $verb && ! $tests && is_array( $ctx['row'] ?? null ) ) {
				// The doses with no amount the page named are taken off with this: the panel asks for them no more. One that was
				// ticked elsewhere since that page was drawn is still to do.
				$page    = self::noted( $ctx['row'] );
				$page    = ctype_digit( $text( 'noted' ) ) ? min( $page, (int) $text( 'noted' ) ) : $page;
				$settled = 0;
				foreach ( $ctx['row']['uses'] as $use ) {
					$settled += 'none' === $use['why'] && $use['id'] <= $page ? 1 : 0;
				}
				if ( $settled > 0 ) {
					$item['hand'] = max( (int) ( $item['hand'] ?? 0 ), $page );
					/* translators: %d: doses */
					$message .= ' ' . ( 1 === $settled ? __( 'That settles the dose with no amount: do not log it as well.', 'fishotel-misc-plugin' ) : sprintf( __( 'That settles the %d doses with no amount: if it was for one of them only, take the rest off too. Do not log them as well.', 'fishotel-misc-plugin' ), $settled ) );
				}
			}
		}

		$item['rev'] = (int) $item['rev'] + 1;
		foreach ( array_filter( array( $box_note, $note ) ) as $one ) {
			array_unshift(
				$item['log'],
				array(
					'what' => $one[0],
					'qty'  => $one[1],
					'left' => $one[2],
					'at'   => (string) $ctx['now'],
					'by'   => (int) $ctx['by'],
					'who'  => (string) ( $ctx['who'] ?? '' ),
				)
			);
		}
		$item['log']             = array_slice( $item['log'], 0, self::KEEP );
		$option['items'][ $key ] = $item;
		return array(
			'option'  => self::prune( $option ),
			'message' => $message,
		);
	}

	/**
	 * The option without the amounts of ticks from before their medication's
	 * count: they are never read again. A tick with no amount stays: it says
	 * that such a dose of the count's own day went in before it (press() has
	 * taken out the older ones).
	 *
	 * @param array $option normalize().
	 * @return array
	 */
	public static function prune( array $option ) {
		foreach ( $option['ticks'] as $id => $amounts ) {
			foreach ( array_keys( $amounts ) as $med ) {
				if ( ! isset( $option['items'][ self::MED . $med ] ) || ( null !== $option['ticks'][ $id ][ $med ][0] && (int) $id <= (int) $option['items'][ self::MED . $med ]['id'] ) ) {
					unset( $option['ticks'][ $id ][ $med ] );
				}
			}
			if ( ! $option['ticks'][ $id ] ) {
				unset( $option['ticks'][ $id ] );
			}
		}
		return $option;
	}

	/**
	 * A whole number as typed, within limits — else null.
	 *
	 * @param string $text Typed.
	 * @param int    $min  Least.
	 * @param int    $max  Most.
	 * @return int|null
	 */
	private static function whole( $text, $min, $max ) {
		$text = (string) $text;
		if ( '' === $text || strlen( $text ) > 6 || ! ctype_digit( $text ) || (int) $text < $min || (int) $text > $max ) {
			return null;
		}
		return (int) $text;
	}

	/**
	 * An amount as typed, in the item's unit — else null: a number with at
	 * most two decimals, in the item's unit or one that converts into it.
	 *
	 * @param string $text Typed.
	 * @param string $from The unit typed in ('' = typed_unit()).
	 * @param string $to   The item's unit.
	 * @param bool   $zero Whether 0 is allowed.
	 * @return float|null
	 */
	private static function amount( $text, $from, $to, $zero ) {
		$text = (string) $text;
		if ( strlen( $text ) > 12 || 1 !== preg_match( '/^(?:\d+(?:\.\d{0,2})?|\.\d{1,2})$/D', $text ) ) {
			return null;
		}
		$from = '' === (string) $from ? self::typed_unit( $to ) : (string) $from;
		$qty  = (float) $text;
		if ( $qty > self::MAX_AMOUNT || ( ! $zero && $qty <= 0 ) ) {
			return null;
		}
		$qty = Dose::convert( $qty, $from, (string) $to );
		return null === $qty ? null : round( $qty, 4 );
	}

	/**
	 * What to type for an amount.
	 *
	 * @return string
	 */
	private static function amount_words() {
		/* translators: %d: the most an amount may be */
		return sprintf( __( 'How much? A number up to %d, like 43.2 (at most two decimals), in the medication\'s unit.', 'fishotel-misc-plugin' ), self::MAX_AMOUNT );
	}
}
