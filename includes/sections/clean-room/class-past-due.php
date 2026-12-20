<?php
/**
 * Past due — ACTION NEEDED on the staff screens (never a customer's): a
 * group is PAST DUE when a planned day has passed without the real event
 * being recorded — above all the day its customers read as planned on
 * their invoice line. Customers read two days (the theme, 1.35.0):
 * Received, and "Finished QT", which is the group's READY TO SHIP day
 * (Line_Dates' ready / ready_planned), never the day the fish moved to a
 * Clean Room tank. Pure: worked out each time a screen is drawn, from the
 * group as it is read; nothing is stored, so it goes away the moment the
 * real day is recorded (moving the fish into a Clean Room tank records
 * Finished QT) or the day is changed.
 *
 * The cases, in this order (reasons()):
 *
 *   finish     (a) still in a Spa tank, not finished QT, after the day its
 *              plan moves it to the Clean Room (Line_Dates_Shop::plan_for():
 *              Received + the "Move to the Clean Room" step of the plan its
 *              tank runs). A staff day only: no customer reads it, and its
 *              words never use the customers' "Finished QT";
 *   finish_after_ready (0.46.39) still in quarantine, and a late medication
 *              run (Missed) moved its planned move to the Clean Room past
 *              the Ready to ship day customers read (set, else suggested),
 *              which is still to come — and the plan alone did not put it
 *              there. Nothing changes by itself: the owner changes the
 *              Ready to ship day, or keeps it;
 *   ready_spa  (b) its Ready to ship day has come while it stands in a Spa
 *              tank — whatever its status: a finished group moved back for
 *              treatment, or one whose Finished QT day was typed while it
 *              stayed, is not ready for its customers either;
 *   (e) "early" is NOT a case any more (0.46.32): a Ready to ship day
 *              earlier than Public_Facts::days() after Received, or before
 *              the Finished QT day, is the owner's choice (some customers
 *              want their fish early). It is a quiet grey note on the group
 *              (notes()), never "action needed": not on the Today page, not
 *              in "N more", not on the board, the rows, the phone or the
 *              counters. What customers read is decided by Public_Facts,
 *              which this class never touches;
 *   suggested  (c) no Ready to ship day set (or one before its Received
 *              day, which the customer pill ignores too), and the
 *              suggested day (Received + the setting's days) has passed.
 *              On the Today page and the To do tab a group on no invoice
 *              and no order is one count line, so old fish never flood it;
 *   record     (d) in a Clean Room tank with no Finished QT day on record
 *              (added as already here, or finished QT on an unknown day)
 *              — it HAS finished QT, the day is missing. On the Today page
 *              these are one line with a count, so old fish never flood it.
 *
 * Never past due: a closed group, a group with no fish left, a group with
 * no Received day (no planned day can be counted from it).
 *
 * "Passed" is strict: on the due day itself nothing is late yet; (b) keeps
 * the rule it always had (from the Ready to ship day on).
 *
 * The staff word "Finished QT" (the badge, the Finished QT… button, case
 * d) is the day the fish moved to a Clean Room tank; the customers' word
 * is the Ready to ship day. The legend says so (words()).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Past_Due
 */
class Past_Due {

	/**
	 * The cases (reasons()).
	 */
	const FINISH             = 'finish';
	const FINISH_AFTER_READY = 'finish_after_ready';
	const READY_SPA          = 'ready_spa';
	const EARLY              = 'early';
	const SUGGESTED          = 'suggested';
	const RECORD             = 'record';
	const CASES              = array( self::FINISH, self::FINISH_AFTER_READY, self::READY_SPA, self::SUGGESTED, self::RECORD );

	/**
	 * The notes (notes()): what the screens show grey beside a group — the
	 * owner's choice, nothing to do.
	 */
	const NOTE_CASES = array( self::EARLY );

	/**
	 * The Today page: the key every line of this rule starts with, and how
	 * many groups get a line of their own before "N more".
	 */
	const TODAY_KEY = 'clean-room-pastdue';
	const TODAY_MAX = 8;

	/**
	 * The longest a Today line may be (the Today section cuts at 160).
	 */
	const LINE_MAX = 160;

	/**
	 * The Fish groups tab's filter values (Admin::filters_from_request()).
	 */
	const FILTER_ALL       = 'all';
	const FILTER_RECORD    = 'record';
	const FILTER_SUGGESTED = 'suggested';

	/* ============================================================== */
	/*  The rule                                                       */
	/* ============================================================== */

	/**
	 * Why a group is past due, in the order of CASES: each { case, due
	 * (Y-m-d, '' for record), head (the short words), todo (what to do),
	 * text (the whole sentence the screens show) }. Empty = nothing due.
	 *
	 * @param array       $stay           Hydrated group: status, qty_live, checkin_date, checkin_unknown,
	 *                                    cleared_date, sale_ready_date, sale_ready_suggested, stand_area / area.
	 * @param string      $today          Site day (Y-m-d).
	 * @param string      $finish_planned The planned move to the Clean Room (finish_planned(); '' = no plan gives one).
	 * @param string|null $where          Where its fish stand (clean|spa|''); null = Reserve::where( $stay ).
	 * @param int|null    $days           Kept for the callers of 0.46.31; the early day is a note now (notes()).
	 * @param array       $moved          0.46.39: how far a late medication run moved $finish_planned (shift, days)
	 *                                    and why ("the Metronidazole run started over"); empty = not moved.
	 * @return array[]
	 */
	public static function reasons( array $stay, $today, $finish_planned = '', $where = null, $days = null, array $moved = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- $days kept for callers.
		$today = (string) $today;
		if ( ! Replay::is_date( $today ) || 'closed' === (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
			return array();
		}
		$checkin = Replay::is_date( $stay['checkin_date'] ?? null ) && empty( $stay['checkin_unknown'] ) ? (string) $stay['checkin_date'] : '';
		if ( '' === $checkin ) {
			return array(); // No Received day: no planned day can be counted from it.
		}
		$where   = null === $where ? Reserve::where( $stay ) : (string) $where;
		$status  = (string) ( $stay['status'] ?? 'in_qt' );
		$cleared = Replay::is_date( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '';
		$out     = array();

		// (a) Not finished QT, not in a Clean Room tank, the day its plan moves it to the Clean Room passed — never for
		// a group whose QT has not started (no copper on its QT start day, 0.46.39): "QT not started" is what is said.
		$finish = Replay::is_date( $finish_planned ) && strcmp( (string) $finish_planned, $checkin ) >= 0 ? (string) $finish_planned : '';
		if ( 'clean' !== $where && 'in_qt' === $status && '' === $cleared && '' !== $finish && strcmp( $finish, $today ) < 0 && empty( $stay['qt_held'] ) ) {
			$out[] = self::reason( self::FINISH, $finish );
		}

		// The Ready to ship day customers read (as "Finished QT"): the set day, never one before the Received day.
		$sale = Replay::is_date( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '';
		$set  = '' !== $sale && strcmp( $sale, $checkin ) >= 0 ? $sale : '';

		// 0.46.39: a late medication run moved the move to the Clean Room past the Ready to ship day customers read (set,
		// else suggested), still to come; the plan alone did not put it there. Nothing changes by itself.
		$shift     = (int) ( $moved['shift'] ?? 0 );
		$suggested = Replay::is_date( $stay['sale_ready_suggested'] ?? null ) && strcmp( (string) $stay['sale_ready_suggested'], $checkin ) >= 0 ? (string) $stay['sale_ready_suggested'] : '';
		$read      = '' !== $set ? $set : $suggested;
		$to_come   = '' !== $read && ( '' !== $set ? strcmp( $read, $today ) > 0 : strcmp( $read, $today ) >= 0 );
		if ( $shift > 0 && 'clean' !== $where && 'in_qt' === $status && '' === $cleared && '' !== $finish && $to_come
			&& strcmp( $finish, $read ) > 0 && strcmp( Replay::add_days( $finish, -$shift ), $read ) <= 0 ) {
			$out[] = self::reason( self::FINISH_AFTER_READY, $finish, $read, (string) ( $moved['why'] ?? '' ) );
		}

		// (b) Its Ready to ship day has come while it stands in a Spa tank, whatever its status.
		if ( 'clean' !== $where && '' !== $set && strcmp( $set, $today ) <= 0 ) {
			$out[] = self::reason( self::READY_SPA, $set );
		}

		// (e) A Ready to ship day earlier than the customers' rule counts is the owner's choice: a note (notes()), never here.

		// (c) No Ready to ship day (one before the Received day counts as none, as on the customer pill), the
		// suggested day passed.
		$suggested = Replay::is_date( $stay['sale_ready_suggested'] ?? null ) ? (string) $stay['sale_ready_suggested'] : '';
		if ( '' === $set && '' !== $suggested && strcmp( $suggested, $checkin ) >= 0 && strcmp( $suggested, $today ) < 0 ) {
			$out[] = self::reason( self::SUGGESTED, $suggested );
		}

		// (d) In a Clean Room tank — so it has finished QT — and the day is not on record.
		if ( 'clean' === $where && '' === $cleared ) {
			$out[] = self::reason( self::RECORD, '' );
		}
		return $out;
	}

	/**
	 * One reason in words.
	 *
	 * @param string $case  One of CASES.
	 * @param string $due   Y-m-d ('' for record).
	 * @param string $ready finish_after_ready: the Ready to ship day customers read.
	 * @param string $why   finish_after_ready: why the move moved ('' = not said).
	 * @return array{case: string, due: string, head: string, todo: string, text: string}
	 */
	private static function reason( $case, $due, $ready = '', $why = '' ) {
		$day = '' !== $due ? \FisHotel\Misc\Dates::us( $due ) : '';
		switch ( $case ) {
			case self::FINISH_AFTER_READY:
				/* translators: 1: the moved Clean Room move (12-22-26), 2: the Ready to ship day (12-20-26) */
				$head = sprintf( __( 'Clean Room move now %1$s — after Ready to ship %2$s', 'fishotel-misc-plugin' ), $day, \FisHotel\Misc\Dates::us( $ready ) );
				$todo = __( 'Change the Ready to ship day, or keep it.', 'fishotel-misc-plugin' );
				$text = '' !== $why
					/* translators: 1: the moved Clean Room move, 2: why it moved ("the Metronidazole run started over"), 3: the Ready to ship day */
					? sprintf( __( 'Clean Room move now %1$s (%2$s) — after Ready to ship %3$s, which customers read.', 'fishotel-misc-plugin' ), $day, $why, \FisHotel\Misc\Dates::us( $ready ) ) . ' ' . $todo
					/* translators: 1: the moved Clean Room move, 2: the Ready to ship day */
					: sprintf( __( 'Clean Room move now %1$s — after Ready to ship %2$s, which customers read.', 'fishotel-misc-plugin' ), $day, \FisHotel\Misc\Dates::us( $ready ) ) . ' ' . $todo;
				break;
			case self::FINISH:
				/* translators: %s: the day the quarantine plan moves the fish to the Clean Room (11-28-26) */
				$head = sprintf( __( 'Clean Room move was due %s — still in the Spa', 'fishotel-misc-plugin' ), $day );
				$todo = __( 'Move the fish to a Clean Room tank when they are ready; that records Finished QT.', 'fishotel-misc-plugin' );
				$text = $head . '. ' . $todo;
				break;
			case self::READY_SPA:
				/* translators: %s: the Ready to ship day (12-01-26) */
				$head = sprintf( __( 'Ready to ship was due %s — still in the Spa', 'fishotel-misc-plugin' ), $day );
				$todo = __( 'Move the fish to a Clean Room tank, or change the Ready to ship day.', 'fishotel-misc-plugin' );
				$text = $head . '. ' . $todo;
				break;
			case self::SUGGESTED:
				/* translators: %s: the suggested Ready to ship day (12-01-26) */
				$head = sprintf( __( 'Ready to ship was due %s (suggested)', 'fishotel-misc-plugin' ), $day );
				$todo = __( 'Set the real Ready to ship day.', 'fishotel-misc-plugin' );
				/* translators: %s: the suggested Ready to ship day (12-01-26) */
				$text = sprintf( __( 'Ready to ship was due %s (suggested) — set the real Ready to ship day.', 'fishotel-misc-plugin' ), $day );
				break;
			default:
				$head = __( 'Finished QT day not recorded', 'fishotel-misc-plugin' );
				$todo = __( 'Record the Finished QT day.', 'fishotel-misc-plugin' );
				$text = __( 'In a Clean Room tank with no Finished QT day on record. Record the Finished QT day.', 'fishotel-misc-plugin' );
		}
		return array(
			'case' => (string) $case,
			'due'  => (string) $due,
			'head' => $head,
			'todo' => $todo,
			'text' => $text,
		);
	}

	/* ============================================================== */
	/*  The notes: the owner's choice, shown grey, nothing to do       */
	/* ============================================================== */

	/**
	 * A group's notes: a Ready to ship day earlier than the customers' rule
	 * counts (fewer than Public_Facts::days() after Received, or before the
	 * Finished QT day) on a group in a Clean Room tank that finished QT —
	 * exactly the groups the old "early" case flagged, once that day has
	 * passed. The owner's choice: each { case: early, due (the Ready to ship
	 * day), text, short } is shown grey beside the group, with nothing to
	 * do — the sentence where there is room (the product's Systems box),
	 * the short label with the sentence behind it on the Fish groups row. What
	 * customers read is Public_Facts' alone and does not change with it.
	 *
	 * @param array       $stay  Hydrated group (as reasons()).
	 * @param string      $today Site day (Y-m-d).
	 * @param string|null $where Where its fish stand (clean|spa|''); null = Reserve::where( $stay ).
	 * @param int|null    $days  The customers' rule's days after Received; null = Public_Facts::days().
	 * @return array[]
	 */
	public static function notes( array $stay, $today, $where = null, $days = null ) {
		$today = (string) $today;
		if ( ! Replay::is_date( $today ) || 'closed' === (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
			return array();
		}
		$checkin = Replay::is_date( $stay['checkin_date'] ?? null ) && empty( $stay['checkin_unknown'] ) ? (string) $stay['checkin_date'] : '';
		if ( '' === $checkin ) {
			return array();
		}
		$where   = null === $where ? Reserve::where( $stay ) : (string) $where;
		$cleared = Replay::is_date( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '';
		$sale    = Replay::is_date( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '';
		$set     = '' !== $sale && strcmp( $sale, $checkin ) >= 0 ? $sale : '';
		if ( 'clean' !== $where || 'cleared' !== (string) ( $stay['status'] ?? '' ) || '' === $cleared || strcmp( $cleared, $checkin ) <= 0 || '' === $set || strcmp( $set, $today ) >= 0 ) {
			return array();
		}
		$days = max( 1, null === $days ? Public_Facts::days() : (int) $days );
		$from = Public_Facts::full_base( $stay, $checkin ); // QT start when QT started later (decision 1).
		$full = Public_Facts::add_days( $from, $days );
		if ( strcmp( $set, $full ) < 0 && $from !== $checkin ) {
			/* translators: 1: the Ready to ship day (12-02-26), 2: days (28) */
			$text = sprintf( __( 'Ready to ship %1$s is earlier than %2$d days after QT started (your choice)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $set ), $days );
			$short = __( 'early (your choice)', 'fishotel-misc-plugin' );
		} elseif ( strcmp( $set, $full ) < 0 ) {
			/* translators: 1: the Ready to ship day (12-02-26), 2: days (28) */
			$text = sprintf( __( 'Ready to ship %1$s is earlier than %2$d days after Received (your choice)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $set ), $days );
			$short = __( 'early (your choice)', 'fishotel-misc-plugin' );
		} elseif ( strcmp( $set, $cleared ) < 0 ) {
			/* translators: 1: the Ready to ship day (11-20-26), 2: the Finished QT day (11-25-26) */
			$text = sprintf( __( 'Ready to ship %1$s is before its Finished QT day %2$s (your choice)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $set ), \FisHotel\Misc\Dates::us( $cleared ) );
			$short = __( 'early (your choice)', 'fishotel-misc-plugin' ); // One label for both: as short as the first, so the narrow column never widens.
		} else {
			return array();
		}
		return array(
			array(
				'case'  => self::EARLY,
				'due'   => $set,
				'text'  => $text,
				'short' => $short, // The label where the room is narrow (the Fish groups row); the sentence is its title.
			),
		);
	}

	/**
	 * A group's notes as annotate() left them (none when it was not worked
	 * out for this screen).
	 *
	 * @param array $stay A group.
	 * @return array[]
	 */
	public static function notes_of( array $stay ) {
		$out = array();
		foreach ( (array) ( $stay['ready_notes'] ?? array() ) as $note ) {
			if ( is_array( $note ) && in_array( (string) ( $note['case'] ?? '' ), self::NOTE_CASES, true ) && '' !== (string) ( $note['text'] ?? '' ) ) {
				$out[] = $note;
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  The planned Clean Room day, and every group of a screen        */
	/* ============================================================== */

	/**
	 * What working out the planned Clean Room day needs
	 * (Line_Dates_Shop::plan_ctx()). A staff day: no customer sees it.
	 *
	 * @param array   $protocols Settings::protocols().
	 * @param array[] $tanks     Store::tanks() (slots with their setup).
	 * @param array[] $buildings Store::buildings().
	 * @return array
	 */
	public static function context( array $protocols, array $tanks, array $buildings ) {
		return Line_Dates_Shop::plan_ctx( $protocols, $tanks, $buildings );
	}

	/**
	 * A group's planned Clean Room day where it stands now
	 * (Line_Dates_Shop::plan_for()) — a staff day: customers never see it,
	 * their "Finished QT" is the Ready to ship day. '' when no plan gives one.
	 *
	 * @param array $ctx  context().
	 * @param array $stay Hydrated group (checkin_date, tank_id).
	 * @return string Y-m-d or ''.
	 */
	public static function finish_planned( array $ctx, array $stay ) {
		return (string) Line_Dates_Shop::plan_for( $ctx, $stay, (int) ( $stay['tank_id'] ?? 0 ) );
	}

	/**
	 * Where a group's fish stand: the screen's own word (stand_area, the
	 * room's), else what its tank behaves as (a temporary tank as what it
	 * is set up as), else its building's area (Reserve::where()).
	 *
	 * @param array $ctx  context().
	 * @param array $stay Hydrated group.
	 * @return string clean|spa|''.
	 */
	public static function where_of( array $ctx, array $stay ) {
		if ( '' !== (string) ( $stay['stand_area'] ?? '' ) ) {
			return Reserve::where( $stay );
		}
		$tank = $ctx['tanks'][ (int) ( $stay['tank_id'] ?? 0 ) ] ?? null;
		if ( is_array( $tank ) ) {
			$area = isset( $tank['effective_area'] ) ? (string) $tank['effective_area'] : Temp_Tanks::effective_area( $tank );
			return Reserve::where(
				array(
					'stand_area' => $area,
					'area'       => (string) ( $stay['area'] ?? '' ),
				)
			);
		}
		return Reserve::where( $stay );
	}

	/**
	 * Every group with its reasons (past_due), its notes (ready_notes:
	 * notes()) and its planned Clean Room day (finish_planned), in the same
	 * order and with the same keys.
	 *
	 * @param array[] $stays Hydrated groups.
	 * @param array   $ctx   context().
	 * @param string  $today Site day.
	 * @return array[]
	 */
	public static function annotate( array $stays, array $ctx, $today ) {
		$stays = self::placed( $stays, $ctx ); // Where each group stands, a temporary tank as what it is set up as.
		foreach ( $stays as $i => $stay ) {
			if ( ! is_array( $stay ) ) {
				continue;
			}
			$planned                       = self::finish_planned( $ctx, $stay );
			$where                         = self::where_of( $ctx, $stay );
			$stays[ $i ]['finish_planned'] = $planned;
			$stays[ $i ]['past_due']       = self::reasons(
				$stay,
				$today,
				$planned,
				$where,
				null,
				array(
					'shift' => (int) ( $ctx['shift'][ (int) ( $stay['id'] ?? 0 ) ] ?? 0 ), // A late medication run moved the move (0.46.39).
					'why'   => (string) ( $ctx['shift_why'][ (int) ( $stay['id'] ?? 0 ) ] ?? '' ),
				)
			);
			$stays[ $i ]['ready_notes']    = self::notes( $stay, $today, $where );
		}
		return $stays;
	}

	/**
	 * Every group with where its fish stand written on it (stand_area) —
	 * for the screens that read their groups without the room (the Fish
	 * groups tab, the product's box, a hold by hand, what Requests may
	 * offer): a group in a temporary tank is read as what that tank is set
	 * up as, quarantine or clean, exactly as the Board and the phone read
	 * it. That is what the one "ready" rule asks (Reserve::sellable()). A
	 * group that already says where it stands, or whose tank is not
	 * known, is left as it is.
	 *
	 * @param array[] $stays Hydrated groups (tank_id, area).
	 * @param array   $ctx   context().
	 * @return array[] The same groups, in the same order and with the same keys.
	 */
	public static function placed( array $stays, array $ctx ) {
		foreach ( $stays as $i => $stay ) {
			if ( ! is_array( $stay ) || '' !== (string) ( $stay['stand_area'] ?? '' ) ) {
				continue;
			}
			$tank = $ctx['tanks'][ (int) ( $stay['tank_id'] ?? 0 ) ] ?? null;
			if ( is_array( $tank ) ) {
				$stays[ $i ]['stand_area'] = isset( $tank['effective_area'] ) ? (string) $tank['effective_area'] : (string) Temp_Tanks::effective_area( $tank );
			}
		}
		return $stays;
	}

	/**
	 * placed() with the tanks read here. Should that fail, the groups are
	 * handed back as they were: a group in a temporary tank then has no
	 * known room, and is not counted as ready (the safe side).
	 *
	 * @param object  $store Store (or the tests' stand-in).
	 * @param array[] $stays Hydrated groups.
	 * @return array[]
	 */
	public static function placed_from_store( $store, array $stays ) {
		if ( ! $stays ) {
			return $stays;
		}
		try {
			return self::placed( $stays, self::context( array(), (array) $store->tanks(), (array) $store->buildings() ) );
		} catch ( \Throwable $e ) {
			return $stays;
		}
	}

	/**
	 * annotate() for a screen that read its groups without the room (the
	 * Fish groups tab, the product screen's box): the tanks and buildings
	 * read here. Should that fail, the groups are handed back as they were
	 * (nothing marked) — the screen still draws.
	 *
	 * @param object  $store    Store (or the tests' stand-in).
	 * @param array[] $stays    Hydrated groups.
	 * @param string  $today    Site day.
	 * @return array[]
	 */
	public static function annotate_from_store( $store, array $stays, $today ) {
		if ( ! $stays ) {
			return $stays;
		}
		try {
			$ctx          = self::context( Settings::protocols(), (array) $store->tanks(), (array) $store->buildings() );
			$moves            = Missed::moves_for_request( $store, (string) $today ); // A late medication run moves the move (0.46.39).
			$ctx['shift']     = $moves['shift'];
			$ctx['shift_why'] = $moves['why'];
			$held             = array_flip( (array) ( $moves['held'] ?? array() ) );
			foreach ( $stays as $i => $stay ) {
				if ( is_array( $stay ) && isset( $held[ (int) ( $stay['id'] ?? 0 ) ] ) ) {
					$stays[ $i ]['qt_held'] = true; // QT not started: no Clean Room move is due.
				}
			}
			return self::annotate( $stays, $ctx, $today );
		} catch ( \Throwable $e ) {
			return $stays;
		}
	}

	/* ============================================================== */
	/*  Reading it back                                                */
	/* ============================================================== */

	/**
	 * A group's reasons as annotate() left them (none when it was not
	 * worked out for this screen).
	 *
	 * @param array $stay A group.
	 * @return array[]
	 */
	public static function of( array $stay ) {
		$out = array();
		foreach ( (array) ( $stay['past_due'] ?? array() ) as $reason ) {
			if ( is_array( $reason ) && in_array( (string) ( $reason['case'] ?? '' ), self::CASES, true ) ) {
				$out[] = $reason;
			}
		}
		return $out;
	}

	/**
	 * Whether a group is past due.
	 *
	 * @param array $stay A group.
	 * @return bool
	 */
	public static function is( array $stay ) {
		return (bool) self::of( $stay );
	}

	/**
	 * The cases of a group.
	 *
	 * @param array $stay A group.
	 * @return string[]
	 */
	public static function cases( array $stay ) {
		return array_column( self::of( $stay ), 'case' );
	}

	/**
	 * Whether a group is past due for one case.
	 *
	 * @param array  $stay A group.
	 * @param string $case One of CASES.
	 * @return bool
	 */
	public static function has( array $stay, $case ) {
		return in_array( (string) $case, self::cases( $stay ), true );
	}

	/**
	 * The reasons of several groups shown as one (a Board line): each
	 * sentence once, in the order of CASES.
	 *
	 * @param array[] $stays Groups.
	 * @return array[]
	 */
	public static function of_line( array $stays ) {
		$out = array();
		foreach ( $stays as $stay ) {
			foreach ( is_array( $stay ) ? self::of( $stay ) : array() as $reason ) {
				$out[ $reason['text'] ] = $reason;
			}
		}
		$out   = array_values( $out );
		$order = array_flip( self::CASES );
		usort(
			$out,
			static function ( $x, $y ) use ( $order ) {
				return ( $order[ $x['case'] ] <=> $order[ $y['case'] ] ) ?: strcmp( $x['due'], $y['due'] );
			}
		);
		return $out;
	}

	/**
	 * The tag's word and what it means (the legend, the tag's tooltip).
	 *
	 * @return array{label: string, help: string}
	 */
	public static function words() {
		return array(
			'label' => __( 'action needed', 'fishotel-misc-plugin' ),
			'help'  => __( 'A planned day has passed and the real day is not recorded yet: the day the quarantine plan moves the fish to the Clean Room, or the Ready to ship day — the day customers\' invoices call "Finished QT" (on these screens Finished QT is the day the fish moved to a Clean Room tank). Do what the red line says: move the fish to a Clean Room tank, set or change the Ready to ship day, or record the Finished QT day (Finished QT… and Ready to ship… on the Fish groups tab, or Dates on the phone). It goes away as soon as that is done. Never shown for a closed group, a group with no fish left, or a group with no Received day.', 'fishotel-misc-plugin' ),
		);
	}

	/* ============================================================== */
	/*  The lists: Systems' To do tab and the Today page               */
	/* ============================================================== */

	/**
	 * A group's name as a person reads it: the fish and its size.
	 *
	 * @param array $stay A group.
	 * @return string
	 */
	public static function name( array $stay ) {
		$name = trim( (string) ( $stay['species'] ?? '' ) );
		$size = trim( (string) ( $stay['size_label'] ?? '' ) );
		$name = '' !== $name ? $name : __( 'A fish group', 'fishotel-misc-plugin' );
		$name = function_exists( 'mb_substr' ) && mb_strlen( $name ) > 48 ? mb_substr( $name, 0, 47 ) . '…' : $name;
		return '' !== $size ? $name . ' ' . $size : $name;
	}

	/**
	 * The Fish groups tab at one group's row: its tank's groups, landing on
	 * it.
	 *
	 * @param array $stay A group (id, tank_number).
	 * @return string
	 */
	public static function group_url( array $stay ) {
		$args = array(
			'page' => Clean_Room::MENU_SLUG,
			'tab'  => 'stays',
		);
		if ( (int) ( $stay['tank_number'] ?? 0 ) > 0 ) {
			$args['tank'] = (int) $stay['tank_number'];
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) ) . '#fh-cr-stay-' . (int) ( $stay['id'] ?? 0 );
	}

	/**
	 * The Fish groups tab filtered to the groups past due (every one,
	 * those whose Finished QT day is to be recorded, or those with no
	 * Ready to ship day past their suggested day).
	 *
	 * @param string $which FILTER_ALL, FILTER_RECORD or FILTER_SUGGESTED.
	 * @return string
	 */
	public static function filter_url( $which = self::FILTER_ALL ) {
		return add_query_arg(
			array(
				'page'     => Clean_Room::MENU_SLUG,
				'tab'      => 'stays',
				'past_due' => in_array( $which, array( self::FILTER_RECORD, self::FILTER_SUGGESTED ), true ) ? $which : '1',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * What is past due across the room (the room's tanks with their
	 * occupants, annotated — offline tanks too, as the counter): every group
	 * past due on a planned day (a, b, e, c) with its own entry — the most
	 * overdue first —, but a group whose only reason is (c) and whose fish
	 * are on no invoice and no order (no customer reads its day) counted
	 * in ONE line, as the groups whose Finished QT day is to be recorded
	 * (d). A group that is both is in both.
	 *
	 * @param array[] $tanks Tanks with occupants (Store::room()['tanks']).
	 * @return array{groups: array[], record: int, record_url: string, suggested: int, suggested_url: string, all_url: string}
	 */
	public static function todo_list( array $tanks ) {
		$seen      = array();
		$groups    = array();
		$record    = 0;
		$suggested = 0;
		foreach ( $tanks as $tank ) {
			foreach ( (array) ( is_array( $tank ) ? ( $tank['occupants'] ?? array() ) : array() ) as $stay ) {
				$id = (int) ( $stay['id'] ?? 0 );
				if ( ! is_array( $stay ) || isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				$reasons     = self::of( $stay );
				if ( ! $reasons ) {
					continue;
				}
				if ( self::has( $stay, self::RECORD ) ) {
					$record++;
				}
				$dated = array_values(
					array_filter(
						$reasons,
						static function ( $r ) {
							return self::RECORD !== $r['case'];
						}
					)
				);
				if ( ! $dated ) {
					continue;
				}
				if ( array( self::SUGGESTED ) === array_column( $dated, 'case' ) && ! self::promised( $stay ) ) {
					$suggested++; // Old fish with no Ready to ship day nobody is waiting for: one line, never a flood.
					continue;
				}
				if ( empty( $stay['tank_number'] ) && ! empty( $tank['number'] ) ) {
					$stay['tank_number'] = (int) $tank['number'];
				}
				$groups[] = array(
					'id'      => $id,
					'name'    => self::name( $stay ),
					'tank'    => (int) ( $stay['tank_number'] ?? 0 ),
					'reasons' => $dated,
					'due'     => min( array_column( $dated, 'due' ) ),
					'url'     => self::group_url( $stay ),
				);
			}
		}
		usort(
			$groups,
			static function ( $x, $y ) {
				return strcmp( $x['due'], $y['due'] ) ?: ( $x['id'] <=> $y['id'] );
			}
		);
		return array(
			'groups'        => $groups,
			'record'        => $record,
			'record_url'    => self::filter_url( self::FILTER_RECORD ),
			'suggested'     => $suggested,
			'suggested_url' => self::filter_url( self::FILTER_SUGGESTED ),
			'all_url'       => self::filter_url( self::FILTER_ALL ),
		);
	}

	/**
	 * Whether some of a group's fish are promised to a customer — on an
	 * unpaid invoice, reserved for an order or held by hand — so a
	 * customer reads its days.
	 *
	 * @param array $stay reserved, on_invoice (Reserve::with_counts()).
	 * @return bool
	 */
	public static function promised( array $stay ) {
		return (int) ( $stay['reserved'] ?? 0 ) > 0 || (int) ( $stay['on_invoice'] ?? 0 ) > 0;
	}

	/**
	 * The words of the one line for the groups with no Ready to ship day
	 * past their suggested day, on no invoice and no order.
	 *
	 * @param int $count Groups.
	 * @return string
	 */
	public static function suggested_text( $count ) {
		/* translators: %d: fish groups */
		return sprintf( _n( '%d fish group has no Ready to ship day, and its suggested day has passed', '%d fish groups have no Ready to ship day, and their suggested day has passed', (int) $count, 'fishotel-misc-plugin' ), (int) $count );
	}

	/**
	 * What to do about them.
	 *
	 * @return string
	 */
	public static function suggested_todo() {
		return __( 'Set each one\'s real Ready to ship day: Ready to ship… on the Fish groups tab, or Dates on the phone.', 'fishotel-misc-plugin' );
	}

	/**
	 * The words of the one line for the groups whose Finished QT day is to
	 * be recorded: "2 fish groups in Clean Room tanks have no Finished QT
	 * day recorded".
	 *
	 * @param int $count Groups.
	 * @return string
	 */
	public static function record_text( $count ) {
		/* translators: %d: fish groups */
		return sprintf( _n( '%d fish group in a Clean Room tank has no Finished QT day recorded', '%d fish groups in Clean Room tanks have no Finished QT day recorded', (int) $count, 'fishotel-misc-plugin' ), (int) $count );
	}

	/**
	 * What to do about them.
	 *
	 * @return string
	 */
	public static function record_todo() {
		return __( 'Record each one\'s Finished QT day: Finished QT… on the Fish groups tab, or Dates on the phone.', 'fishotel-misc-plugin' );
	}

	/**
	 * The Today page's lines (its `fishotel_today_lines` filter, under Fish
	 * room, red): one per group past due on a planned day, linked straight
	 * to that group — the most overdue first, up to $max, then "N more" to
	 * the filtered list —, then ONE line for the groups with no Ready to
	 * ship day nobody is waiting for, and ONE line for every group whose
	 * Finished QT day is to be recorded, each with its count. Each line and its detail fit
	 * the Today page (LINE_MAX).
	 *
	 * @param array[] $tanks Tanks with occupants (Store::room()['tanks']).
	 * @param int     $max   Groups with a line of their own.
	 * @return array[] key, group, text, detail, url, count, tone.
	 */
	public static function today_lines( array $tanks, $max = self::TODAY_MAX ) {
		$list  = self::todo_list( $tanks );
		$lines = array();
		$shown = array_slice( $list['groups'], 0, max( 0, (int) $max ) );
		foreach ( $shown as $group ) {
			$lead = (int) $group['tank'] > 0
				/* translators: 1: fish and size, 2: tank number */
				? sprintf( __( 'Action needed: %1$s, tank %2$d:', 'fishotel-misc-plugin' ), $group['name'], (int) $group['tank'] )
				/* translators: %s: fish and size */
				: sprintf( __( 'Action needed: %s:', 'fishotel-misc-plugin' ), $group['name'] );
			$lines[] = array(
				'key'    => self::TODAY_KEY . '-' . (int) $group['id'],
				'group'  => 'fish-room',
				'text'   => self::fit( $lead . ' ', array_column( $group['reasons'], 'head' ), '; ' ),
				'detail' => self::fit( '', array_values( array_unique( array_column( $group['reasons'], 'todo' ) ) ), ' ' ),
				'url'    => $group['url'],
				'count'  => 1,
				'tone'   => 'bad',
				'tank'   => (int) $group['tank'], // The Shop App's Today screen opens this tank (0: none known).
			);
		}
		$more = count( $list['groups'] ) - count( $shown );
		if ( $more > 0 ) {
			$lines[] = array(
				'key'    => self::TODAY_KEY . '-more',
				'group'  => 'fish-room',
				/* translators: %d: fish groups */
				'text'   => sprintf( _n( 'Action needed: %d more fish group past due', 'Action needed: %d more fish groups past due', $more, 'fishotel-misc-plugin' ), $more ),
				'detail' => __( 'Each one says what to do on the Fish groups tab.', 'fishotel-misc-plugin' ),
				'url'    => $list['all_url'],
				'count'  => $more,
				'tone'   => 'bad',
			);
		}
		if ( $list['suggested'] > 0 ) {
			$lines[] = array(
				'key'    => self::TODAY_KEY . '-suggested',
				'group'  => 'fish-room',
				/* translators: %s: "2 fish groups have no Ready to ship day, and their suggested day has passed" */
				'text'   => sprintf( __( 'Action needed: %s', 'fishotel-misc-plugin' ), self::suggested_text( $list['suggested'] ) ),
				'detail' => self::suggested_todo(),
				'url'    => $list['suggested_url'],
				'count'  => $list['suggested'],
				'tone'   => 'bad',
			);
		}
		if ( $list['record'] > 0 ) {
			$lines[] = array(
				'key'    => self::TODAY_KEY . '-record',
				'group'  => 'fish-room',
				/* translators: %s: "2 fish groups in Clean Room tanks have no Finished QT day recorded" */
				'text'   => sprintf( __( 'Action needed: %s', 'fishotel-misc-plugin' ), self::record_text( $list['record'] ) ),
				'detail' => self::record_todo(),
				'url'    => $list['record_url'],
				'count'  => $list['record'],
				'tone'   => 'bad',
			);
		}
		return $lines;
	}

	/**
	 * $lead and as many of $parts as fit in LINE_MAX bytes (at least the
	 * first, cut if it must be).
	 *
	 * @param string   $lead  Text in front.
	 * @param string[] $parts Parts, in order.
	 * @param string   $glue  Between two parts.
	 * @return string
	 */
	private static function fit( $lead, array $parts, $glue ) {
		$out = (string) $lead;
		foreach ( array_values( $parts ) as $i => $part ) {
			$next = $out . ( $i > 0 ? $glue : '' ) . $part;
			if ( $i > 0 && strlen( $next ) > self::LINE_MAX ) {
				break;
			}
			$out = $next;
		}
		if ( strlen( $out ) > self::LINE_MAX ) {
			$out = function_exists( 'mb_strcut' ) ? mb_strcut( $out, 0, self::LINE_MAX - 3, 'UTF-8' ) . '…' : substr( $out, 0, self::LINE_MAX );
		}
		return $out;
	}

	/**
	 * The Today section's lines with this rule's added (pure): every line
	 * already there under this rule's keys is replaced, never doubled.
	 *
	 * @param mixed   $lines What the filter carries so far.
	 * @param array[] $add   today_lines().
	 * @return array[]
	 */
	public static function with_today_lines( $lines, array $add ) {
		$out = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			if ( is_array( $line ) && 0 === strpos( (string) ( $line['key'] ?? '' ), self::TODAY_KEY ) ) {
				continue;
			}
			$out[] = $line;
		}
		foreach ( $add as $line ) {
			$out[] = $line;
		}
		return $out;
	}
}
