<?php
/**
 * Start QT late (0.46.36): the writers and the words of a group's QT
 * start — the day treatment began, when it is later than the day the
 * fish arrived (Received). What a QT start means lives in the replay
 * (Replay::qt_start(), the "qt_start:" note); this class writes those
 * notes for every screen that sets one — the check-in at the desk and on
 * the phone (Orders::check_in() 'qt_start'), the fish order's QT start
 * card, "Start QT today" on To do and the phone, a group's own Edit —
 * and says what happened, in the owner's words.
 *
 * Every write is one note event per group (History, Undo, replay) and
 * writes only where the value really changes. Nothing is ever dosed by
 * itself, nothing on the shop changes, and a Ready to ship day already
 * chosen never moves.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Qt_Start
 */
class Qt_Start {

	/**
	 * At most this many groups move with one press on the phone or by
	 * voice (the phone's Undo takes back at most 20 events).
	 *
	 * @var int
	 */
	const MAX_PER_PRESS = 20;

	/**
	 * Option (0.46.37, not autoloaded): the day QT starts that was chosen
	 * for a whole fish order — order id → Y-m-d. Kept so the bags put in
	 * later start QT on it, even when no group of the order has it any
	 * more (one group's "Start QT today" changes that group only). Written
	 * by the phone's "When did these fish come in?" with Start QT late, the
	 * tick beside Check in received fish and the order's QT start card;
	 * read while the day is today or still to come (order_day()) — from
	 * the day after it, a new bag starts QT on its Received day, as
	 * before. Days that are over are dropped at each write. No table, no
	 * column.
	 *
	 * @var string
	 */
	const ORDER_DAYS_OPTION = 'fishotel_cleanroom_order_qt_start';

	/**
	 * The day QT starts that was chosen for a fish order, while it is today
	 * or still to come ('' when none, or once that day is over).
	 *
	 * @param int    $order_id The order.
	 * @param string $today    Site date.
	 * @return string Y-m-d or ''.
	 */
	public static function order_day( $order_id, $today ) {
		$all = get_option( self::ORDER_DAYS_OPTION, array() );
		$day = is_array( $all ) && isset( $all[ (int) $order_id ] ) && is_string( $all[ (int) $order_id ] ) ? $all[ (int) $order_id ] : '';
		return Replay::is_date( $day ) && strcmp( $day, (string) $today ) >= 0 ? $day : '';
	}

	/**
	 * Keep (or, with '', forget) the day QT starts that was chosen for a
	 * fish order. Days that are over (before today) are dropped.
	 *
	 * @param int    $order_id The order.
	 * @param string $day      Y-m-d, or '' to forget.
	 * @param string $today    Site date.
	 */
	public static function keep_order_day( $order_id, $day, $today ) {
		if ( (int) $order_id <= 0 ) {
			return;
		}
		$all  = get_option( self::ORDER_DAYS_OPTION, array() );
		$all  = is_array( $all ) ? $all : array();
		$keep = array();
		foreach ( $all as $id => $kept ) {
			if ( (int) $id > 0 && (int) $id !== (int) $order_id && is_string( $kept ) && Replay::is_date( $kept ) && strcmp( $kept, (string) $today ) >= 0 ) {
				$keep[ (int) $id ] = $kept;
			}
		}
		if ( Replay::is_date( $day ) && strcmp( (string) $day, (string) $today ) >= 0 ) {
			$keep[ (int) $order_id ] = (string) $day;
		}
		if ( $keep === $all ) {
			return;
		}
		if ( $keep ) {
			update_option( self::ORDER_DAYS_OPTION, $keep, false );
		} else {
			delete_option( self::ORDER_DAYS_OPTION );
		}
	}

	/**
	 * Option (0.46.38, not autoloaded): "Start QT late" as the fish order
	 * page's Save left it, before the fish are checked in — order id →
	 * Y-m-d. The page draws the tick from it; "Check in received fish"
	 * still uses what is on the page, and a check-in that made groups
	 * forgets it (so does deleting the order). It does NOT lapse when its
	 * day is over: it is what the person chose, until they change it.
	 * Entries of orders that no longer exist are dropped at each write.
	 *
	 * @var string
	 */
	const PENDING_OPTION = 'fishotel_cleanroom_order_qt_pending';

	/**
	 * The "Start QT late" day a Save kept for a fish order ('' = none).
	 *
	 * @param int $order_id The order.
	 * @return string Y-m-d or ''.
	 */
	public static function pending_day( $order_id ) {
		$all = get_option( self::PENDING_OPTION, array() );
		$day = is_array( $all ) && isset( $all[ (int) $order_id ] ) && is_string( $all[ (int) $order_id ] ) ? $all[ (int) $order_id ] : '';
		return Replay::is_date( $day ) ? $day : '';
	}

	/**
	 * Keep (or, with anything that is no day, forget) the "Start QT late"
	 * day of a fish order. Entries of other orders that $exists says are
	 * gone are dropped.
	 *
	 * @param int           $order_id The order.
	 * @param string        $day      Y-m-d, or '' to forget.
	 * @param callable|null $exists   order id → whether that order still exists (null = keep the others as they are).
	 */
	public static function keep_pending( $order_id, $day, $exists = null ) {
		if ( (int) $order_id <= 0 ) {
			return;
		}
		$all  = get_option( self::PENDING_OPTION, array() );
		$all  = is_array( $all ) ? $all : array();
		$keep = array();
		foreach ( $all as $id => $kept ) {
			if ( (int) $id > 0 && (int) $id !== (int) $order_id && is_string( $kept ) && Replay::is_date( $kept ) && ( ! is_callable( $exists ) || call_user_func( $exists, (int) $id ) ) ) {
				$keep[ (int) $id ] = $kept;
			}
		}
		if ( is_string( $day ) && Replay::is_date( $day ) ) {
			$keep[ (int) $order_id ] = $day;
		}
		if ( $keep === $all ) {
			return;
		}
		if ( $keep ) {
			update_option( self::PENDING_OPTION, $keep, false );
		} else {
			delete_option( self::PENDING_OPTION );
		}
	}

	/**
	 * Forget the "Start QT late" day kept for a fish order.
	 *
	 * @param int $order_id The order.
	 */
	public static function forget_pending( $order_id ) {
		self::keep_pending( $order_id, '' );
	}

	/**
	 * What the order page's Save does with "Start QT late" (0.46.38): the
	 * page posts qt_late_save (the control is on the page), qt_late_tick
	 * (1 / 0) and qt_late_day. Ticked with a day the check-in would take
	 * for the Received day being saved (checkin_day(): from Received up to
	 * QT_START_MAX_LATE days after it, not too far ahead): kept. Ticked
	 * with a day it would refuse, or none: not kept, an older one is
	 * forgotten, and the check-in's own reason is given. Unticked:
	 * forgotten — but when the page says which day it was drawn with
	 * (qt_late_drawn) and another day was kept since (another window),
	 * nothing changes: state changed. Without qt_late_save (a page without the control, or a
	 * script from before 0.46.38): nothing.
	 *
	 * @param int           $order_id The order.
	 * @param array         $raw      The Save's post.
	 * @param string        $received The Received day the check-in would use (the one being saved, else today).
	 * @param string        $today    Site date.
	 * @param callable|null $exists   order id → whether that order still exists.
	 * @return array{state: string, day: string, text: string} state kept | not_kept | forgotten | changed | '' (nothing posted);
	 *         text: the sentence the Save adds ('' for none).
	 */
	public static function save_pending( $order_id, array $raw, $received, $today, $exists = null ) {
		$out = array(
			'state' => '',
			'day'   => '',
			'text'  => '',
		);
		if ( (int) $order_id <= 0 || empty( $raw['qt_late_save'] ) || ! is_scalar( $raw['qt_late_save'] ) ) {
			return $out;
		}
		$ticked = isset( $raw['qt_late_tick'] ) && is_scalar( $raw['qt_late_tick'] ) && '1' === (string) $raw['qt_late_tick'];
		if ( ! $ticked ) {
			// Round 2 (0.46.38): the page posts the day it was drawn with (qt_late_drawn, '' = none). An unticked
			// Save forgets only that: a day kept since in another window stays, and this page is reloaded.
			$stored = self::pending_day( $order_id );
			$drawn  = isset( $raw['qt_late_drawn'] ) && is_scalar( $raw['qt_late_drawn'] ) ? trim( (string) $raw['qt_late_drawn'] ) : null;
			if ( null !== $drawn && '' !== $stored && $stored !== $drawn ) {
				$out['state'] = 'changed';
				$out['day']   = $stored;
				/* translators: %s: "QT starts Wed 12-16-26" */
				$out['text'] = sprintf( __( 'Start QT late was changed in another window (%s): this page was reloaded.', 'fishotel-misc-plugin' ), self::starts_words( $stored ) );
				return $out;
			}
			self::keep_pending( $order_id, '', $exists );
			$out['state'] = 'forgotten';
			return $out;
		}
		$typed = isset( $raw['qt_late_day'] ) && is_scalar( $raw['qt_late_day'] ) ? Dates::field( sanitize_text_field( (string) $raw['qt_late_day'] ) ) : '';
		$check = '' === $typed ? array(
			'day'   => '',
			'error' => self::refusal( '' ),
		) : self::checkin_day( $typed, (string) $received, (string) $today );
		if ( '' !== $check['error'] || ! Replay::is_date( $typed ) ) {
			self::keep_pending( $order_id, '', $exists );
			$out['state'] = 'not_kept';
			/* translators: %s: why (the check-in's own words) */
			$out['text'] = sprintf( __( 'Start QT late was not kept: %s', 'fishotel-misc-plugin' ), '' !== $check['error'] ? $check['error'] : self::refusal( '' ) );
			return $out;
		}
		self::keep_pending( $order_id, $typed, $exists );
		$out['state'] = 'kept';
		$out['day']   = $typed;
		/* translators: %s: "QT starts Mon 12-14-26" */
		$out['text'] = sprintf( __( 'Start QT late kept for Check in received fish: %s.', 'fishotel-misc-plugin' ), self::starts_words( $typed ) );
		return $out;
	}

	/**
	 * "QT starts Wed 12-16-26" whatever the day: a choice kept before any
	 * fish are checked in has not started anything yet (0.46.38).
	 *
	 * @param string $ymd The day.
	 * @return string
	 */
	public static function starts_words( $ymd ) {
		/* translators: %s: date */
		return sprintf( __( 'QT starts %s', 'fishotel-misc-plugin' ), self::day_words( $ymd ) );
	}

	/**
	 * Whether the 1.9 column is there: until then nothing is written.
	 *
	 * @return bool
	 */
	public static function ready() {
		return Store::schema_current();
	}

	/**
	 * What a refused write says.
	 *
	 * @return string
	 */
	public static function updating_text() {
		return __( 'Systems is still updating. Try again in a minute.', 'fishotel-misc-plugin' );
	}

	/**
	 * A day as a person plans with it: "Mon 12-14-26" ('' for no date).
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	public static function day_words( $ymd ) {
		if ( ! Replay::is_date( $ymd ) ) {
			return '';
		}
		return gmdate( 'D', (int) strtotime( $ymd . ' 12:00:00 UTC' ) ) . ' ' . Dates::us( $ymd );
	}

	/**
	 * "QT starts 12-14-26" (not come yet) / "QT started 12-14-26" (today or
	 * past).
	 *
	 * @param string $ymd     The QT start.
	 * @param string $today   Site date.
	 * @param bool   $weekday With the weekday in front.
	 * @return string
	 */
	public static function phrase( $ymd, $today, $weekday = false ) {
		$shown = $weekday ? self::day_words( $ymd ) : Dates::us( $ymd );
		if ( strcmp( (string) $ymd, (string) $today ) > 0 ) {
			/* translators: %s: date */
			return sprintf( __( 'QT starts %s', 'fishotel-misc-plugin' ), $shown );
		}
		/* translators: %s: date */
		return sprintf( __( 'QT started %s', 'fishotel-misc-plugin' ), $shown );
	}

	/**
	 * Why a QT start cannot be written, in one sentence.
	 *
	 * @param string $reason  Replay::qt_start_check().
	 * @param string $checkin The Received day.
	 * @return string
	 */
	public static function refusal( $reason, $checkin = '' ) {
		switch ( (string) $reason ) {
			case 'before':
				/* translators: %s: date */
				return sprintf( __( 'QT cannot start before the fish were received (%s).', 'fishotel-misc-plugin' ), Dates::us( $checkin ) );
			case 'late':
				/* translators: %d: days */
				return sprintf( __( 'QT can start at most %d days after the fish were received. Check the date.', 'fishotel-misc-plugin' ), Replay::QT_START_MAX_LATE );
			case 'ahead':
				/* translators: %d: days */
				return sprintf( __( 'A QT start can be planned at most %d days ahead.', 'fishotel-misc-plugin' ), Replay::QT_START_MAX_AHEAD );
			case 'finished':
				return __( 'These fish finished QT: their QT start is not changed.', 'fishotel-misc-plugin' );
			case 'same':
				return __( 'Nothing changed.', 'fishotel-misc-plugin' );
			default:
				return __( 'Pick a date.', 'fishotel-misc-plugin' );
		}
	}

	/**
	 * A group named for a person: "2 × Blonde Test Tang, Tank 511".
	 *
	 * @param array $stay Hydrated stay.
	 * @return string
	 */
	public static function group_name( array $stay ) {
		$name = (int) ( $stay['qty_live'] ?? 0 ) . ' × ' . ( '' !== (string) ( $stay['species'] ?? '' ) ? (string) $stay['species'] : __( 'fish', 'fishotel-misc-plugin' ) );
		if ( ! empty( $stay['tank_number'] ) ) {
			/* translators: %d: tank number */
			$name .= ', ' . sprintf( __( 'Tank %d', 'fishotel-misc-plugin' ), (int) $stay['tank_number'] );
		}
		return $name;
	}

	/**
	 * The words the order page and To do need (Admin's script config).
	 *
	 * @return array<string, string>
	 */
	public static function js_words() {
		return array(
			/* translators: 1: date, 2: date */
			'earlyChange'     => __( 'The QT has run since %1$s. Change it to %2$s? The days already gone are judged on the new day.', 'fishotel-misc-plugin' ),
			/* translators: 1: "Mon 01-04-27", 2: date */
			'earlyConfirm'    => __( 'Their QT runs from %1$s. Received stays %2$s.', 'fishotel-misc-plugin' ),
			'earlyRuns'       => __( 'The QT of this order is running. Press Stop on the QT row to stop it.', 'fishotel-misc-plugin' ),
			'earlyReceived'   => __( 'Type the Received date and Save first.', 'fishotel-misc-plugin' ),
			'earlyNotIn'      => __( 'Saved, but nothing was checked in.', 'fishotel-misc-plugin' ),
			/* translators: 1: QT starts …, 2: date */
			'qtConfirm'       => __( '%1$s — until then they are fed and nothing is dosed for them. Received stays %2$s.', 'fishotel-misc-plugin' ),
			/* translators: 1: weekday, 2: days */
			'qtAfter'         => __( '%1$s — %2$d days after Received', 'fishotel-misc-plugin' ),
			/* translators: %s: weekday */
			'qtAfter1'        => __( '%s — 1 day after Received', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'qtStarts'        => __( 'QT starts %s', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'qtBefore'        => __( 'QT cannot start before the fish were received (%s).', 'fishotel-misc-plugin' ),
			'qtLate'          => self::refusal( 'late' ),
			/* translators: %s: date */
			'qtLike'          => __( 'Like this order\'s other groups (QT starts %s).', 'fishotel-misc-plugin' ),
			/* translators: 1: date, 2: days */
			'qtAgo'           => __( 'Received %1$s was %2$d days ago. If QT started today, tick Start QT late.', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'qtAgo1'          => __( 'Received %s was 1 day ago. If QT started today, tick Start QT late.', 'fishotel-misc-plugin' ),
			'qtTodayDone'     => __( 'Saved.', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'qtEmpty'         => __( 'Empty = the Received day (%s).', 'fishotel-misc-plugin' ),
			'qtPick'          => __( 'Pick the day QT starts, or untick Start QT late.', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'qtSetConfirm'    => __( 'Set the QT start of this order\'s groups to %s? Their schedule counts from that day; Received stays as it is. Ready to ship days already set do not move.', 'fishotel-misc-plugin' ),
			'qtSameConfirm'   => __( 'Take the QT start of this order\'s groups back to their Received day? Their schedule then counts from the Received day — every step moves to it. (To take back "Received day was earlier?", undo its entries on the History tab instead: this would not.)', 'fishotel-misc-plugin' ),
			/* translators: 1: date, 2: date */
			'qtEarlierConfirm' => __( 'Set the Received day of this order and its groups to %1$s? %2$s stays the day QT started.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The sentence the check-in question adds when the order's Spa building
	 * is already being dosed (pure; decision 3 of 0.46.36: warn only —
	 * nothing is refused, nothing ticked for the owner): "Spa 500 is on
	 * day 9 of 14 Day CM for 1 other group. These fish are in that water
	 * from today; a later QT start only moves their own schedule."
	 * Fish received on an earlier day (a late check-in, a bag confirmed days
	 * after Received — 0.46.38.1): "These fish have been in that water since
	 * 12-14-26; …". The order page, the phone's bag read-back and the desk's
	 * Arrival all say it through here.
	 *
	 * @param string $label    The building ("Spa 500").
	 * @param string $schedule Its treatment schedule.
	 * @param int[]  $days     The day numbers of the groups being dosed there.
	 * @param string $since    The fish's Received day (Y-m-d); '' or today = from today.
	 * @param string $today    Site date.
	 * @return string '' when no group there is on day 1 or later.
	 */
	public static function dosing_sentence( $label, $schedule, array $days, $since = '', $today = '' ) {
		$days = array_values( array_filter( array_map( 'intval', $days ), static function ( $d ) {
			return $d >= 1;
		} ) );
		if ( ! $days ) {
			return '';
		}
		$n    = count( $days );
		$text = Todo::days_text( $days );
		$on   = '' !== (string) $schedule ? sprintf( /* translators: 1: day(s), 2: schedule */ __( '%1$s of %2$s', 'fishotel-misc-plugin' ), $text, (string) $schedule ) : $text;
		/* translators: 1: building, 2: "day 9 of 14 Day CM", 3: groups */
		$head = sprintf( _n( '%1$s is on %2$s for %3$d other group.', '%1$s is on %2$s for %3$d other groups.', $n, 'fishotel-misc-plugin' ), (string) $label, $on, $n );
		if ( Replay::is_date( $since ) && Replay::is_date( $today ) && (string) $since < (string) $today ) {
			/* translators: %s: the fish's Received day */
			return $head . ' ' . sprintf( __( 'These fish have been in that water since %s; a later QT start only moves their own schedule.', 'fishotel-misc-plugin' ), Dates::us( (string) $since ) );
		}
		return $head . ' ' . __( 'These fish are in that water from today; a later QT start only moves their own schedule.', 'fishotel-misc-plugin' );
	}

	/**
	 * The dosing sentence for one tank's building (decision 3: warn only),
	 * the groups in $exclude left out: '' when no other group there is on
	 * day 1 or later, or the tank has no building (a temporary slot keeps
	 * its own clock and is not warned about here).
	 *
	 * @param object $store    Store.
	 * @param array  $tank     Tank row (building_id).
	 * @param int[]  $exclude  Stay ids not to count (the fish just put in).
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param string $since    The fish's Received day ('' = today).
	 * @return string
	 */
	public static function dosing_for_tank( $store, array $tank, array $exclude, $today, array $settings, $since = '' ) {
		return self::building_dosing( $store, (int) ( $tank['building_id'] ?? 0 ), $exclude, $today, $settings, Settings::protocols(), $since );
	}

	/**
	 * The QT start notes a later QT start note of the same group replaced
	 * (its Undo included): their Undo would only write again a day that
	 * was already taken back or changed, so History offers the Undo of a
	 * group's latest QT start note only (pure).
	 *
	 * @param array[] $events Events (stay_id, id, type, note), any order.
	 * @return int[]
	 */
	public static function superseded_ids( array $events ) {
		$latest = array();
		foreach ( $events as $event ) {
			if ( 'note' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_QT_START ) ) {
				$stay = (int) ( $event['stay_id'] ?? 0 );
				$latest[ $stay ] = max( $latest[ $stay ] ?? 0, (int) ( $event['id'] ?? 0 ) );
			}
		}
		$out = array();
		foreach ( $events as $event ) {
			if ( 'note' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_QT_START ) && (int) ( $event['id'] ?? 0 ) < $latest[ (int) ( $event['stay_id'] ?? 0 ) ] ) {
				$out[] = (int) $event['id'];
			}
		}
		return $out;
	}

	/**
	 * The dosing sentence of one building (decision 3: warn only), the
	 * groups in $exclude left out; '' for a building that is not a Spa
	 * building on its own water, or where no other group is on day 1 or
	 * later.
	 *
	 * @param object  $store     Store.
	 * @param int     $bid       Building id.
	 * @param int[]   $exclude   Stay ids not to count.
	 * @param string  $today     Site date.
	 * @param array   $settings  Settings.
	 * @param array   $protocols Settings::protocols().
	 * @param string  $since     The fish's Received day ('' = today).
	 * @return string
	 */
	public static function building_dosing( $store, $bid, array $exclude, $today, array $settings, array $protocols, $since = '' ) {
		$building = (int) $bid > 0 ? $store->building( (int) $bid ) : null;
		if ( ! $building || ! empty( $building['own_water'] ) || 'spa' !== (string) ( $building['area'] ?? 'spa' ) ) {
			return '';
		}
		$skip = array_flip( array_map( 'intval', $exclude ) );
		$days = array();
		foreach ( (array) $store->open_stays( array( 'building_id' => (int) $bid ), $today, $settings ) as $stay ) {
			if ( isset( $skip[ (int) $stay['id'] ] ) || 'in_qt' !== (string) ( $stay['status'] ?? '' ) || ! empty( $stay['qt_waiting'] ) || null === ( $stay['day'] ?? null ) ) {
				continue;
			}
			$days[] = (int) $stay['day'];
		}
		return self::dosing_sentence( Layout::area_label( 'spa' ) . ' ' . (int) $building['number'], Protocol::template_for( $building, $protocols ), $days, (string) $since, (string) $today );
	}

	/**
	 * What the order page needs for Start QT late (the tick beside Check in
	 * received fish) and the QT start card.
	 *
	 * @param object  $store     Store.
	 * @param array   $order     The order.
	 * @param array[] $groups    Its open groups (hydrated).
	 * @param string  $today     Site date.
	 * @param array   $settings  Settings.
	 * @param array   $protocols Settings::protocols().
	 * @return array card (card()), other (the QT start the order's groups already have, ''), dosing (dosing_sentence()),
	 *               pending (pending_day(): Start QT late as a Save kept it, '').
	 */
	public static function order_panel( $store, array $order, array $groups, $today, array $settings, array $protocols ) {
		$open = array();
		foreach ( $groups as $stay ) {
			if ( 'closed' !== (string) ( $stay['status'] ?? '' ) && (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$open[ (int) $stay['id'] ] = $stay;
			}
		}
		$other = self::other_day( $open, (int) ( $order['id'] ?? 0 ), $today );
		// Every building these fish go into (0.46.37): the order's own, and the buildings of the tanks
		// its lines still to check in name — the tank typed on a line and every tank of its Split plan —
		// as the phone's read-back names the building of each tank a bag goes into.
		$bids = array();
		if ( (int) ( $order['building_id'] ?? 0 ) > 0 ) {
			$bids[] = (int) $order['building_id'];
		}
		// A line whose group an Undo emptied is checked in again too (Orders::emptied_lines()).
		$emptied = Orders::emptied_lines( $store, (array) ( $order['lines'] ?? array() ), $today, $settings );
		$waiting = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			if ( ( empty( $line['stay_id'] ) || isset( $emptied[ (int) ( $line['id'] ?? 0 ) ] ) ) && (int) ( $line['id'] ?? 0 ) > 0 ) {
				$waiting[ (int) $line['id'] ] = $line;
			}
		}
		$plans    = $waiting ? Splits::plans( array_keys( $waiting ) ) : array();
		$tank_ids = array();
		foreach ( $waiting as $line_id => $line ) {
			if ( (int) ( $line['tank_id'] ?? 0 ) > 0 ) {
				$tank_ids[] = (int) $line['tank_id'];
			}
			foreach ( isset( $plans[ $line_id ] ) && is_array( $plans[ $line_id ] ) ? $plans[ $line_id ] : array() as $part ) {
				if ( (int) ( $part['tank_id'] ?? 0 ) > 0 ) {
					$tank_ids[] = (int) $part['tank_id'];
				}
			}
		}
		$others = array();
		foreach ( array_unique( $tank_ids ) as $tank_id ) {
			$tank = $store->tank( (int) $tank_id );
			if ( $tank && (int) ( $tank['building_id'] ?? 0 ) > 0 && ! in_array( (int) $tank['building_id'], $bids, true ) && ! in_array( (int) $tank['building_id'], $others, true ) ) {
				$others[] = (int) $tank['building_id'];
			}
		}
		sort( $others );
		$bids = array_merge( $bids, $others );
		$sentences = array();
		foreach ( $bids as $bid ) {
			$text = self::building_dosing( $store, $bid, array_keys( $open ), $today, $settings, $protocols, (string) ( $order['received_date'] ?? '' ) );
			if ( '' !== $text ) {
				$sentences[] = $text;
			}
		}
		$dosing = implode( ' ', $sentences );
		return array(
			'card'    => self::card( $order, $open, $today ),
			'other'   => $other,
			'dosing'  => $dosing,
			// "Start QT late" as a Save of the order page left it (0.46.38): the tick is drawn from it.
			'pending' => self::pending_day( (int) ( $order['id'] ?? 0 ) ),
		);
	}

	/**
	 * The QT start an order's groups already have: of the first one that
	 * starts late, else the day chosen for the order ('' = none).
	 *
	 * @param array[] $open     Its groups with fish in a tank.
	 * @param int     $order_id The order.
	 * @param string  $today    Site date.
	 * @return string Y-m-d or ''.
	 */
	public static function other_day( array $open, $order_id, $today ) {
		foreach ( $open as $stay ) {
			if ( ! empty( $stay['qt_start_late'] ) ) {
				return (string) $stay['qt_start_date'];
			}
		}
		return self::order_day( $order_id, $today ); // The day chosen for the order, today or still to come.
	}

	/**
	 * Why a group's own QT start is not used, for staff (grey): "QT start
	 * 12-10-26 is before Received 12-11-26 — counted from Received."
	 *
	 * @param array $stay Hydrated stay (qt_start_ignored, qt_start_override, checkin_date, cleared_date).
	 * @return string
	 */
	public static function ignored_text( array $stay ) {
		$own = Dates::us( (string) ( $stay['qt_start_override'] ?? '' ) );
		if ( Replay::QT_IGNORED_BEFORE === (string) ( $stay['qt_start_ignored'] ?? '' ) ) {
			/* translators: 1: date, 2: date */
			return sprintf( __( 'QT start %1$s is before Received %2$s — counted from Received.', 'fishotel-misc-plugin' ), $own, Dates::us( (string) ( $stay['checkin_date'] ?? '' ) ) );
		}
		if ( Replay::QT_IGNORED_AFTER === (string) ( $stay['qt_start_ignored'] ?? '' ) ) {
			/* translators: 1: date, 2: date */
			return sprintf( __( 'QT start %1$s is after Finished QT %2$s — counted from Received.', 'fishotel-misc-plugin' ), $own, Dates::us( (string) ( $stay['cleared_date'] ?? '' ) ) );
		}
		return '';
	}

	/**
	 * Set (or, with '' or the Received day, take back) the QT start of
	 * some groups: one note per group whose value really changes, each
	 * checked first (Replay::qt_start_check()). Groups refused or already
	 * on that day are named, never written.
	 *
	 * @param object $store    Store or stand-in.
	 * @param int[]  $stay_ids Groups.
	 * @param string $typed    The day (Y-m-d; '' = back to the Received day).
	 * @param array  $base     actor_id, source (manual|qr|voice|order).
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param bool   $any_late Only the answer to a QT that never started (Missed::answer(), 0.46.39): the
	 *                         day may be any number of days after Received (the fish were held all along).
	 *                         Every other caller keeps the QT_START_MAX_LATE limit.
	 * @return array{error: string, event_ids: int[], set: int[], same: int[], refused: array<int, string>, stays: array<int, array>}
	 *               stays: every group read (id => hydrated stay, as before the write).
	 */
	public static function set( $store, array $stay_ids, $typed, array $base, $today, array $settings, $any_late = false ) {
		$out = array(
			'error'     => '',
			'event_ids' => array(),
			'set'       => array(),
			'same'      => array(),
			'refused'   => array(),
			'stays'     => array(),
		);
		if ( ! self::ready() ) {
			$out['error'] = self::updating_text();
			return $out;
		}
		$typed = trim( (string) $typed );
		foreach ( array_values( array_unique( array_map( 'intval', $stay_ids ) ) ) as $id ) {
			$stay = $id > 0 ? $store->stay( $id, $today, $settings ) : null;
			if ( ! $stay ) {
				continue;
			}
			$out['stays'][ $id ] = $stay;
			$check               = Replay::qt_start_check( $typed, $stay['qt_start_override'] ?? null, (string) $stay['checkin_date'], $today, (string) $stay['status'], $any_late ? null : Replay::QT_START_MAX_LATE );
			if ( 'same' === $check ) {
				$out['same'][] = $id;
				continue;
			}
			if ( 'ok' !== $check ) {
				$out['refused'][ $id ] = $check;
				continue;
			}
			$written = $store->record_event(
				$id,
				array_merge(
					$base,
					array(
						'type' => 'note',
						'note' => Replay::NOTE_QT_START . Replay::qt_start_value( $typed, (string) $stay['checkin_date'] ),
					)
				),
				$today,
				$settings
			);
			if ( $written ) {
				$out['event_ids'][] = (int) $written['event_id'];
				$out['set'][]       = $id;
			}
		}
		return $out;
	}

	/**
	 * The answer of "Start QT today" (pure): "QT started today for 6 groups
	 * (24 fish). Received stays 12-11-26." — and the groups not changed.
	 *
	 * @param array $done set().
	 * @return string
	 */
	public static function today_message( array $done ) {
		$n        = count( $done['set'] );
		$fish     = 0;
		$received = array();
		foreach ( $done['set'] as $id ) {
			$fish                                                         += (int) ( $done['stays'][ $id ]['qty_live'] ?? 0 );
			$received[ (string) ( $done['stays'][ $id ]['checkin_date'] ?? '' ) ] = true;
		}
		$parts = array();
		if ( $n > 0 ) {
			/* translators: 1: groups, 2: fish */
			$parts[] = sprintf( _n( 'QT started today for %1$d group (%2$d fish).', 'QT started today for %1$d groups (%2$d fish).', $n, 'fishotel-misc-plugin' ), $n, $fish );
			$days    = array_keys( $received );
			/* translators: %s: date */
			$parts[] = 1 === count( $days ) && Replay::is_date( $days[0] ) ? sprintf( __( 'Received stays %s.', 'fishotel-misc-plugin' ), Dates::us( $days[0] ) ) : __( 'Received stays as it was.', 'fishotel-misc-plugin' );
		} elseif ( ! $done['refused'] ) {
			$parts[] = __( 'Nothing changed: these groups already start QT today.', 'fishotel-misc-plugin' );
		}
		foreach ( $done['refused'] as $id => $reason ) {
			/* translators: 1: group, 2: why */
			$parts[] = sprintf( __( 'Not changed: %1$s. %2$s', 'fishotel-misc-plugin' ), self::group_name( $done['stays'][ $id ] ), self::refusal( $reason, (string) ( $done['stays'][ $id ]['checkin_date'] ?? '' ) ) );
		}
		return implode( ' ', $parts );
	}

	/**
	 * The phone's answer (pure): one group — "Blonde Test Tang: QT starts
	 * Mon 12-14-26"; several on today — today_message(); several on
	 * another day — "QT starts Mon 12-14-26 for 6 groups."
	 *
	 * @param array  $done  set().
	 * @param string $date  The day ('' = the Received day).
	 * @param string $today Site date.
	 * @return string
	 */
	public static function phone_message( array $done, $date, $today ) {
		$n = count( $done['set'] );
		if ( 0 === $n ) {
			return '' === (string) $date ? __( 'Nothing changed: these groups already start QT on their Received day.', 'fishotel-misc-plugin' ) : sprintf( /* translators: %s: date */ __( 'Nothing changed: these groups already start QT on %s.', 'fishotel-misc-plugin' ), Dates::us( $date ) );
		}
		if ( 1 === $n && ! $done['refused'] ) {
			$stay = $done['stays'][ $done['set'][0] ];
			return (string) $stay['species'] . ': ' . ( '' === (string) $date ? __( 'QT start back to the Received day', 'fishotel-misc-plugin' ) : self::phrase( $date, $today, true ) );
		}
		if ( (string) $date === (string) $today ) {
			return self::today_message( $done );
		}
		$text = '' === (string) $date
			/* translators: %d: groups */
			? sprintf( _n( 'QT start back to the Received day for %d group.', 'QT start back to the Received day for %d groups.', $n, 'fishotel-misc-plugin' ), $n )
			/* translators: 1: QT starts …, 2: groups */
			: sprintf( _n( '%1$s for %2$d group.', '%1$s for %2$d groups.', $n, 'fishotel-misc-plugin' ), self::phrase( $date, $today, true ), $n );
		foreach ( $done['refused'] as $id => $reason ) {
			/* translators: 1: group, 2: why */
			$text .= ' ' . sprintf( __( 'Not changed: %1$s. %2$s', 'fishotel-misc-plugin' ), self::group_name( $done['stays'][ $id ] ), self::refusal( $reason, (string) ( $done['stays'][ $id ]['checkin_date'] ?? '' ) ) );
		}
		return $text;
	}

	/**
	 * The open groups of a fish order: its lines' own groups, the groups
	 * split off them and the groups tied to them (every group whose order
	 * line is one of the order's), oldest first.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $order    The order with its lines.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array<int, array> id => hydrated stay.
	 */
	public static function order_groups( $store, array $order, $today, array $settings ) {
		$out = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			if ( (int) ( $line['id'] ?? 0 ) <= 0 ) {
				continue;
			}
			foreach ( (array) $store->stays_for_line( (int) $line['id'], $today, $settings ) as $stay ) {
				if ( 'closed' !== (string) ( $stay['status'] ?? '' ) && (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
					$out[ (int) $stay['id'] ] = $stay;
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * What the fish order's QT start card shows (pure).
	 *
	 * @param array   $order  The order (received_date).
	 * @param array[] $groups order_groups().
	 * @param string  $today  Site date.
	 * @return array{show: bool, state: string, text: string, date: string, min: string, max: string,
	 *               earlier: bool, mismatch: string, groups_received: string, received: string, count: int,
	 *               button: string}
	 *               state: none | received | late | mixed; button: the Change button's words — "Start QT
	 *               late" only while the fish came in today (not in QT for a day yet), "Change QT start"
	 *               once they are, "Change" after a late start, "Set for all" for mixed days (0.46.37).
	 */
	public static function card( array $order, array $groups, $today ) {
		$received = Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '';
		$out      = array(
			'show'            => (bool) $groups,
			'state'           => 'none',
			'text'            => '',
			'date'            => '',
			'min'             => $received,
			'max'             => '' !== $received ? Replay::add_days( $received, Replay::QT_START_MAX_LATE ) : '',
			'earlier'         => false,
			'mismatch'        => '',
			'groups_received' => '',
			'received'        => $received,
			'count'           => count( $groups ),
			'button'          => __( 'Start QT late', 'fishotel-misc-plugin' ),
		);
		if ( ! $groups ) {
			return $out;
		}
		$by_day  = array();
		$own     = false;
		$checkin = array();
		$in_qt   = 0;
		foreach ( $groups as $stay ) {
			if ( 'in_qt' === (string) ( $stay['status'] ?? '' ) ) {
				$in_qt++;
			}
			$day                = (string) ( $stay['qt_start_date'] ?? '' );
			$late               = ! empty( $stay['qt_start_late'] );
			$key                = $late ? $day : '';
			$by_day[ $key ][]   = $stay;
			$own                = $own || Replay::is_date( $stay['qt_start_override'] ?? null );
			$checkin[ (string) ( $stay['checkin_date'] ?? '' ) ] = true;
		}
		ksort( $by_day );
		$n = count( $groups );
		if ( 1 === count( $by_day ) && isset( $by_day[''] ) ) {
			$out['state'] = 'received';
			/* translators: %s: date */
			$out['text'] = '' !== $received ? sprintf( __( 'QT started on the Received day (%s).', 'fishotel-misc-plugin' ), Dates::us( $received ) ) : __( 'QT started on the Received day.', 'fishotel-misc-plugin' );
			if ( count( $checkin ) > 1 ) {
				$out['text'] = __( 'QT started on each group\'s Received day.', 'fishotel-misc-plugin' ); // The groups were received on different days.
			}
			if ( count( $checkin ) > 1 || '' === $received || strcmp( $received, (string) $today ) < 0 ) {
				$out['button'] = __( 'Change QT start', 'fishotel-misc-plugin' ); // These fish are in QT already.
			}
			$out['date'] = '' !== $received && strcmp( $received, (string) $today ) < 0 ? (string) $today : ( '' !== $received ? Replay::add_days( $received, 1 ) : (string) $today );
		} elseif ( 1 === count( $by_day ) ) {
			$day          = (string) array_keys( $by_day )[0];
			$out['state']  = 'late';
			$out['date']   = $day;
			$out['button'] = __( 'Change', 'fishotel-misc-plugin' );
			if ( '' === $received ) {
				$out['text'] = self::phrase( $day, $today, true ) . '.';
			} else {
				$gap   = (int) Replay::day_number( $received, $day ) - 1;
				/* translators: %d: days */
				$later = sprintf( _n( '%d day later', '%d days later', $gap, 'fishotel-misc-plugin' ), $gap );
				/* translators: 1: Received day, 2: QT started …, 3: N days later, 4: groups */
				$out['text'] = sprintf( _n( 'Received %1$s. %2$s, %3$s. %4$d group.', 'Received %1$s. %2$s, %3$s. %4$d groups.', $n, 'fishotel-misc-plugin' ), self::day_words( $received ), self::phrase( $day, $today, true ), $later, $n );
			}
		} else {
			$out['state']  = 'mixed';
			$out['button'] = __( 'Set for all', 'fishotel-misc-plugin' );
			$parts         = array();
			foreach ( $by_day as $day => $list ) {
				if ( '' === $day ) {
					$tanks = array();
					foreach ( $list as $stay ) {
						if ( ! empty( $stay['tank_number'] ) ) {
							$tanks[ (int) $stay['tank_number'] ] = true;
						}
					}
					ksort( $tanks );
					/* translators: 1: groups, 2: tank numbers */
					$parts[] = sprintf( _n( '%1$d group on its Received day (Tank %2$s)', '%1$d groups on their Received day (Tank %2$s)', count( $list ), 'fishotel-misc-plugin' ), count( $list ), implode( ', ', array_keys( $tanks ) ) );
				} else {
					/* translators: 1: groups, 2: date */
					$parts[] = sprintf( _n( '%1$d group %2$s', '%1$d groups %2$s', count( $list ), 'fishotel-misc-plugin' ), count( $list ), self::day_words( $day ) );
				}
				$out['date'] = '' !== $day ? (string) $day : $out['date'];
			}
			/* translators: %s: the groups by QT start */
			$out['text'] = sprintf( __( 'QT start: %s.', 'fishotel-misc-plugin' ), implode( ', ', $parts ) );
		}
		// "Received day was earlier?": only while no group has a QT start of its own.
		$out['earlier'] = ! $own && '' !== $received && $in_qt > 0;
		// A cut-off "Received day was earlier?": every group says one Received day, the order another.
		if ( 1 === count( $checkin ) ) {
			$day = (string) array_keys( $checkin )[0];
			if ( Replay::is_date( $day ) && '' !== $received && $day !== $received && $own ) {
				$out['mismatch']        = sprintf( /* translators: 1: date, 2: date */ __( 'The groups say Received %1$s; this order says %2$s.', 'fishotel-misc-plugin' ), Dates::us( $day ), Dates::us( $received ) );
				$out['groups_received'] = $day;
			}
		}
		return $out;
	}

	/**
	 * The order card's Start QT late / Change / Set for all / Same as
	 * Received: one note per open group of the order in QT whose value
	 * really changes ('' = back to the Received day).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $order    The order with its lines.
	 * @param string $typed    The day ('' = the Received day).
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{error: string, message: string, event_ids: int[]}
	 */
	public static function set_for_order( $store, array $order, $typed, array $base, $today, array $settings ) {
		$typed = trim( (string) $typed );
		if ( '' !== $typed && ! Replay::is_date( $typed ) ) {
			return array(
				'error'     => self::refusal( 'invalid' ),
				'message'   => '',
				'event_ids' => array(),
			);
		}
		$groups = self::order_groups( $store, $order, $today, $settings );
		if ( ! $groups ) {
			return array(
				'error'     => __( 'This fish order has no fish in tanks yet: tick Start QT late beside Check in received fish.', 'fishotel-misc-plugin' ),
				'message'   => '',
				'event_ids' => array(),
			);
		}
		$base = array_merge( array( 'source' => 'order' ), $base );
		$done = self::set( $store, array_keys( $groups ), $typed, $base, $today, $settings );
		if ( '' !== $done['error'] ) {
			return array(
				'error'     => $done['error'],
				'message'   => '',
				'event_ids' => array(),
			);
		}
		$message = self::order_message( $done, $typed, $order, $today, $settings );
		if ( ! $done['set'] && ! $done['same'] && $done['refused'] ) {
			// Every group refused the day (before Received, too late, finished): nothing written — said as a refusal.
			return array(
				'error'     => $message,
				'message'   => '',
				'event_ids' => array(),
			);
		}
		self::keep_order_day( (int) ( $order['id'] ?? 0 ), $typed, $today ); // The bags put in later start on it too.
		if ( Early_Qt::running( $store, (int) ( $order['id'] ?? 0 ) ) ) {
			// Some of its fish are not checked in yet and their QT runs (0.46.42): their day changes with the order's.
			$early    = Early_Qt_Order::set_day( $store, (int) $order['id'], $typed, null, $base, $today, $settings );
			/* translators: %s: "fish order 2027-A1 (not checked in yet)" */
			$message .= ' ' . ( '' !== $early['error'] ? $early['error'] : sprintf( __( 'The same for the fish of %s.', 'fishotel-misc-plugin' ), Early_Qt::short_text( array( 'batch_order_ref' => (string) $order['ref'] ) ) ) );
		}
		return array(
			'error'     => '',
			'message'   => $message,
			'event_ids' => $done['event_ids'],
		);
	}

	/**
	 * The answer of an order card press (pure).
	 *
	 * @param array  $done     set().
	 * @param string $typed    The day ('' = the Received day).
	 * @param array  $order    The order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return string
	 */
	public static function order_message( array $done, $typed, array $order, $today, array $settings ) {
		$parts = array();
		$n     = count( $done['set'] );
		if ( 0 === $n && ! $done['refused'] ) {
			if ( '' === (string) $typed ) {
				return __( 'Nothing changed: these groups already start QT on their Received day.', 'fishotel-misc-plugin' );
			}
			/* translators: %s: date */
			return sprintf( __( 'Nothing changed: these groups already start QT on %s.', 'fishotel-misc-plugin' ), Dates::us( $typed ) );
		}
		if ( $n > 0 ) {
			if ( '' === (string) $typed ) {
				/* translators: %d: groups */
				$parts[] = sprintf( _n( 'QT start back to the Received day for %d group.', 'QT start back to the Received day for %d groups.', $n, 'fishotel-misc-plugin' ), $n );
			} else {
				/* translators: 1: date, 2: groups */
				$parts[] = sprintf( _n( 'QT start set to %1$s for %2$d group.', 'QT start set to %1$s for %2$d groups.', $n, 'fishotel-misc-plugin' ), Dates::us( $typed ), $n );
			}
			$first = '';
			foreach ( $done['set'] as $id ) {
				$stay = $done['stays'][ $id ];
				$day  = '' !== (string) $typed ? Replay::qt_start( (string) $stay['checkin_date'], $typed, $stay['cleared_date'] ?? null )['date'] : (string) $stay['checkin_date'];
				if ( Replay::is_date( $day ) && ( '' === $first || strcmp( $day, $first ) < 0 ) ) {
					$first = $day;
				}
			}
			if ( '' !== $first ) {
				/* translators: %s: date */
				$parts[] = sprintf( __( 'The suggested Ready to ship day is now %s. Ready to ship days already set did not move.', 'fishotel-misc-plugin' ), Dates::us( Replay::suggested_sale_date( $first, (int) ( $settings['sale_ready_days'] ?? Replay::DEFAULT_SALE_READY_DAYS ) ) ) );
			}
		}
		// The reason first, once, then how many groups (0.46.37) — never every group's name before it.
		$why = array();
		foreach ( $done['refused'] as $id => $reason ) {
			$why[ $reason ][] = $id;
		}
		foreach ( $why as $reason => $ids ) {
			$n = count( $ids );
			/* translators: %d: groups */
			$parts[] = self::refusal( $reason, (string) ( $done['stays'][ $ids[0] ]['checkin_date'] ?? '' ) ) . ' ' . sprintf( _n( '%d group not changed.', '%d groups not changed.', $n, 'fishotel-misc-plugin' ), $n );
		}
		return implode( ' ', $parts );
	}

	/**
	 * "Received day was earlier?" — the order whose Received day was typed
	 * as the day QT started: for each open group received on the order's
	 * day, first "qt_start:<that day>" (its QT start stays), then
	 * "checkin:<the day they arrived>"; then, last, the order's Received
	 * day. Under the lock every check-in and tie takes. A run cut off after
	 * any single write leaves every day number as it was; Finish (finish())
	 * writes the order's day afterwards.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $order    The order (read again here).
	 * @param string $arrived  The day the fish really arrived.
	 * @param array  $base     actor_id.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{error: string, message: string, event_ids: int[]}
	 */
	public static function received_earlier( $store, array $order, $arrived, array $base, $today, array $settings ) {
		$fail = static function ( $text ) {
			return array(
				'error'     => (string) $text,
				'message'   => '',
				'event_ids' => array(),
			);
		};
		if ( ! self::ready() ) {
			return $fail( self::updating_text() );
		}
		$lock = $store->lock( Tie::LOCK );
		if ( false === $lock ) {
			return $fail( Tie::busy_text() );
		}
		try {
			$current  = $store->order( (int) $order['id'] );
			$current  = $current ? $current : $order;
			$received = Replay::is_date( $current['received_date'] ?? null ) ? (string) $current['received_date'] : '';
			$arrived  = trim( (string) $arrived );
			if ( '' === $received ) {
				return $fail( __( 'This fish order has no Received day yet.', 'fishotel-misc-plugin' ) );
			}
			if ( ! Replay::is_date( $arrived ) ) {
				return $fail( self::refusal( 'invalid' ) );
			}
			if ( strcmp( $arrived, $received ) >= 0 ) {
				/* translators: %s: date */
				return $fail( sprintf( __( 'Pick a day before %s.', 'fishotel-misc-plugin' ), Dates::us( $received ) ) );
			}
			if ( strcmp( $received, Replay::add_days( $arrived, Replay::QT_START_MAX_LATE ) ) > 0 ) {
				return $fail( self::refusal( 'late' ) );
			}
			$groups = self::order_groups( $store, $current, $today, $settings );
			foreach ( $groups as $stay ) {
				if ( Replay::is_date( $stay['qt_start_override'] ?? null ) ) {
					return $fail( __( 'Some groups of this order already have their own QT start: change it on this card instead.', 'fishotel-misc-plugin' ) );
				}
			}
			$base  = array_merge( array( 'source' => 'order' ), $base );
			$ids   = array();
			$moved = 0;
			$other = array();
			foreach ( $groups as $id => $stay ) {
				if ( (string) $stay['checkin_date'] !== $received || 'in_qt' !== (string) $stay['status'] ) {
					$other[] = self::group_name( $stay );
					continue;
				}
				$first = $store->record_event( (int) $id, array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $received ) ), $today, $settings );
				if ( ! $first ) {
					continue;
				}
				$ids[]  = (int) $first['event_id'];
				$second = $store->record_event( (int) $id, array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $arrived ) ), $today, $settings );
				if ( $second ) {
					$ids[] = (int) $second['event_id'];
					$moved++;
				}
			}
			if ( 0 === $moved ) {
				return $fail( __( 'No group of this order was received on its Received day: nothing changed.', 'fishotel-misc-plugin' ) );
			}
			$store->update_order_fields( (int) $current['id'], array( 'received_date' => $arrived ) );
		} finally {
			if ( true === $lock ) {
				$store->unlock( Tie::LOCK );
			}
		}
		/* translators: 1: date, 2: groups, 3: date */
		$text = sprintf( _n( 'Received day set to %1$s for %2$d group and this order; QT start stays %3$s.', 'Received day set to %1$s for %2$d groups and this order; QT start stays %3$s.', $moved, 'fishotel-misc-plugin' ), Dates::us( $arrived ), $moved, Dates::us( $received ) );
		$text .= ' ' . __( 'If the Notes say when they arrived, you can take that out now.', 'fishotel-misc-plugin' );
		if ( $other ) {
			/* translators: %s: groups */
			$text .= ' ' . sprintf( __( 'Not changed (another Received day, or finished QT): %s.', 'fishotel-misc-plugin' ), implode( '; ', $other ) );
		}
		return array(
			'error'     => '',
			'message'   => $text,
			'event_ids' => $ids,
		);
	}

	/**
	 * Finish a cut-off "Received day was earlier?": the order's Received
	 * day becomes the one its groups say (only when card() saw them all
	 * agree and differ from the order).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $order    The order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{error: string, message: string, event_ids: int[]}
	 */
	public static function finish( $store, array $order, $today, array $settings ) {
		$card = self::card( $order, self::order_groups( $store, $order, $today, $settings ), $today );
		if ( '' === $card['groups_received'] ) {
			return array(
				'error'     => __( 'Nothing to finish.', 'fishotel-misc-plugin' ),
				'message'   => '',
				'event_ids' => array(),
			);
		}
		$store->update_order_fields( (int) $order['id'], array( 'received_date' => $card['groups_received'] ) );
		return array(
			'error'     => '',
			/* translators: %s: date */
			'message'   => sprintf( __( 'This order\'s Received day is now %s, like its groups.', 'fishotel-misc-plugin' ), Dates::us( $card['groups_received'] ) ),
			'event_ids' => array(),
		);
	}

	/**
	 * The sentence a check-in with a later QT start adds (pure): "QT starts
	 * Mon 12-14-26 for these 6 groups."
	 *
	 * @param string $day   The QT start.
	 * @param int    $n     Groups.
	 * @param string $today Site date.
	 * @return string
	 */
	public static function checkin_sentence( $day, $n, $today ) {
		/* translators: 1: QT starts …, 2: groups */
		return sprintf( _n( '%1$s for this group.', '%1$s for these %2$d groups.', (int) $n, 'fishotel-misc-plugin' ), self::phrase( $day, $today, true ), (int) $n );
	}

	/**
	 * The check-in's QT start as posted, checked against the Received day
	 * the check-in will use (pure): '' (none — QT starts on Received), the
	 * day, or a refusal.
	 *
	 * @param mixed  $typed    Posted.
	 * @param string $received The Received day the check-in uses.
	 * @param string $today    Site date.
	 * @return array{day: string, error: string}
	 */
	public static function checkin_day( $typed, $received, $today ) {
		$typed = is_scalar( $typed ) ? trim( (string) $typed ) : '';
		if ( '' === $typed ) {
			return array(
				'day'   => '',
				'error' => '',
			);
		}
		$check = Replay::qt_start_check( $typed, null, (string) $received, $today, 'in_qt' );
		if ( 'same' === $check ) {
			return array(
				'day'   => '',
				'error' => '',
			);
		}
		if ( 'ok' !== $check ) {
			return array(
				'day'   => '',
				'error' => self::refusal( $check, (string) $received ),
			);
		}
		return array(
			'day'   => $typed,
			'error' => '',
		);
	}
}
