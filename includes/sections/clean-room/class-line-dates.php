<?php
/**
 * Line dates — PURE: the quarantine days of ONE line of a customer's
 * invoice, from the tank group(s) that line itself is in, as a small
 * answer that holds nothing private. The theme prints it beside the line
 * on the invoice page, the cart, the checkout and the order pages, never
 * in an e-mail or the PDF (Line_Dates_Shop is the edge that reads the
 * records; fishotel_cleanroom_order_dates() / _invoice_dates() hand it
 * out).
 *
 * The three days, in the owner's words (and nothing a customer reads says
 * "release"):
 *   Received       the day the group's fish arrived (its check-in day);
 *   Finished QT    the day the group finished quarantine (its cleared
 *                  day) — or, still to come, the PLANNED day: check-in +
 *                  the "Move to the Clean Room" step of the plan the
 *                  group follows (finished_plan(), move_day());
 *   Ready to ship  the day the fish may ship (the group's sale day, the
 *                  Clean Room's "Goes on sale"), judged by the fish page's
 *                  strict rule — or, not reached, the PLANNED day: the
 *                  group's set day (its own or its fish order's), else the
 *                  suggested day (check-in + the Sale-ready days setting).
 * and where the fish came from: the fish order's "Origin" (origin()), only
 * when the owner's setting shows it.
 *
 * WHY a second answer next to Public_Facts: the fish page's answer
 * counts only fish nobody holds — once the customer's own fish are
 * reserved it speaks of OTHER fish of that kind (or of nothing). An
 * invoice line must speak of its own group, held or not.
 *
 *   groups()   which group(s) a line is: its reservation (_fh_stay, all
 *              its fish placed), else the group the invoice was built
 *              from in the Invoices section, else none. Never "the
 *              earliest free group" and never a match by name: that would
 *              be a guess at somebody else's fish.
 *   group()    one group → released / in_quarantine (with the expected
 *              release day when the records can say it) / checked_in, or
 *              nothing. "Released" is the fish page's strict rule
 *              (Public_Facts::judge(), kind R).
 *   combine()  a line over two or more groups is ONE line: every check-in
 *              day, and the latest day (the line ships together).
 *   answer()   the only place a line answer is made: name, state,
 *              checked_in, finished_qt, finished_qt_planned, ready,
 *              ready_planned, origin — nothing else.
 *   pair()     an invoice product's `_fh_invoice_lines` JSON rows with the
 *              Invoices section's lines they were written from.
 *
 * Dates are Y-m-d (the stored form); the theme shows them MM-DD-YY.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Line_Dates
 */
class Line_Dates {

	/**
	 * The three state words of a line.
	 */
	const RELEASED      = 'released';
	const IN_QUARANTINE = 'in_quarantine';
	const CHECKED_IN    = 'checked_in';
	const STATES        = array( self::RELEASED, self::IN_QUARANTINE, self::CHECKED_IN );

	/**
	 * The keys of a line answer, in order — the allow-list. A day and its
	 * planned twin are never both set: finished_qt / ready = the day came
	 * (by the records), finished_qt_planned / ready_planned = the day still
	 * to come. origin = the distinct places the line's fish came from.
	 */
	const ANSWER_KEYS = array( 'name', 'state', 'checked_in', 'finished_qt', 'finished_qt_planned', 'ready', 'ready_planned', 'origin' );

	/**
	 * The answer's own word for "ready to ship" (the inside rule keeps
	 * RELEASED: Public_Facts' kind R; no customer reads it).
	 */
	const READY = 'ready';

	/**
	 * The Clean Room setting "Show where fish came from (origin) to
	 * customers" (Settings, on by default).
	 */
	const ORIGIN_SETTING = 'public_origin';

	/**
	 * The longest origin a customer reads (characters).
	 */
	const ORIGIN_MAX = 40;

	/**
	 * A plan step that moves the fish into the Clean Room: quarantine ends
	 * ("Move to the Clean Room", "Bath, then move into the clean room",
	 * "Move to CR" — any case, any step the owner names that way).
	 */
	const MOVE_STEP = '/\bmov(?:e|es|ed|ing)\b.*\b(?:clean\s*room|CR)\b/i';

	/**
	 * Origins that are a box or a section, not a place: the order import
	 * also fills the "Origin" field from a sheet's "box/section" column
	 * ("BOX NO 3", "Box 12", "Section B", "#7", "12"). Never shown.
	 */
	const ORIGIN_LABEL = '/^(?:(?:box|bx|section|sect|sec)\b|box\s*\/\s*section\b|[\d\s#.\/\-]+$)/i';

	/* ============================================================== */
	/*  A line → its groups                                            */
	/* ============================================================== */

	/**
	 * The group(s) a line is in, with how many of its fish each holds.
	 *
	 *   1. its reservation, cut to the fish the line still has (a refund
	 *      takes fish off the end) — when it places every one of them
	 *      (it wins over a different Invoices link: the owner's
	 *      correction or a hold is the truth);
	 *   2. else the Invoices link (the group the invoice was built from);
	 *   3. else nothing — also for a line with some fish placed and no
	 *      link, and for a line refunded to nothing.
	 *
	 * @param array $line qty (fish now, after refunds), held (stay id => fish), link (stay_id).
	 * @return array<int, int> Stay id => fish.
	 */
	public static function groups( array $line ) {
		$qty = (int) ( $line['qty'] ?? 0 );
		if ( $qty <= 0 ) {
			return array();
		}
		if ( self::held_whole( $line ) ) {
			return Reserve::trim( Reserve::held( $line['held'] ?? array() ), $qty );
		}
		$link = isset( $line['link'] ) && is_array( $line['link'] ) ? (int) ( $line['link']['stay_id'] ?? 0 ) : 0;
		if ( $link > 0 ) {
			return array( $link => $qty );
		}
		return array();
	}

	/**
	 * Whether a line's reservation places every one of its fish (then
	 * groups() is the reservation; else, at most, the Invoices link — a
	 * group the line is only linked to must hold at least the line's fish,
	 * see Line_Dates_Shop).
	 *
	 * @param array $line qty, held.
	 * @return bool
	 */
	public static function held_whole( array $line ) {
		$qty = (int) ( $line['qty'] ?? 0 );
		if ( $qty <= 0 ) {
			return false;
		}
		$held = Reserve::trim( Reserve::held( $line['held'] ?? array() ), $qty );
		return $held && Reserve::total( $held ) === $qty;
	}

	/* ============================================================== */
	/*  One group                                                      */
	/* ============================================================== */

	/**
	 * One group's days for a line.
	 *
	 * @param array $stay Hydrated stay (Store::hydrate_stay()): status (effective), checkin_date,
	 *                    cleared_date, sale_ready_date (effective), sale_ready_suggested, qty_live.
	 * @param array $ctx  today, days (Public_Facts::days()), clean (the group is in clean water now),
	 *                    stayed (it stayed in clean water since it was cleared), relaid, cs (its product's
	 *                    Coming Soon moment is ahead), moment_day, window_end, left (this line has left
	 *                    the building), sold_day (the site day this line's fish came out of the group;
	 *                    '' = not known), sale_then (with sold_day: the group's sale day as it stood
	 *                    that day, '' = none; left out = the sale day now), finished_plan (the planned
	 *                    Finished QT day, Line_Dates_Shop: as it stood on the day a left line went).
	 * @return array{state: string, checkin: string, expected: string|null, released: string|null}|null
	 */
	public static function group( array $stay, array $ctx ) {
		$today   = (string) ( $ctx['today'] ?? '' );
		$days    = max( 1, (int) ( $ctx['days'] ?? Public_Facts::DAYS ) );
		$checkin = Public_Facts::is_day( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : '';
		if ( '' === $checkin || ! Public_Facts::is_day( $today ) ) {
			return null;
		}
		$rd   = Public_Facts::is_day( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '';
		$full = Public_Facts::add_days( $checkin, $days );

		$cleared = Public_Facts::is_day( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '';
		$left    = ! empty( $ctx['left'] );
		$sold    = Public_Facts::is_day( $ctx['sold_day'] ?? null ) ? (string) $ctx['sold_day'] : '';
		if ( $left && '' !== $sold && array_key_exists( 'sale_then', $ctx ) ) {
			// The line has left: the sale day as it stood on the day it went ('' = none was set then),
			// never one typed after the fish were gone.
			$rd = Public_Facts::is_day( $ctx['sale_then'] ) ? (string) $ctx['sale_then'] : '';
		}
		$suggested = Public_Facts::is_day( $stay['sale_ready_suggested'] ?? null ) ? (string) $stay['sale_ready_suggested'] : '';
		// The planned days, shown while a day has not come (see days()). Never a day before the fish
		// arrived: a sale day typed before the check-in gives way to the suggested day.
		$set  = '' !== $rd && strcmp( $rd, $checkin ) >= 0 ? $rd : '';
		$plan = array(
			'checkin' => $checkin,
			'cleared' => $cleared,
			'finish'  => Public_Facts::is_day( $ctx['finished_plan'] ?? null ) && strcmp( (string) $ctx['finished_plan'], $checkin ) >= 0 ? (string) $ctx['finished_plan'] : '',
			'ready'   => '' !== $set ? $set : ( '' !== $suggested && strcmp( $suggested, $checkin ) >= 0 ? $suggested : '' ),
		);

		// The line has left and the record of its fish coming out of this group is written: what was
		// true on that day, never what the group does after. "Released" needs the group cleared out of
		// quarantine before the fish went, the sale date on or after that, 28 days after check-in, and
		// on or before the day the fish went.
		if ( $left && '' !== $sold ) {
			if ( self::released_by( $checkin, $cleared, $rd, $full, $sold ) ) {
				return self::days( self::one( self::RELEASED, $checkin, null, $rd ), $plan, $sold );
			}
			return self::days( self::one( self::CHECKED_IN, $checkin ), $plan, $sold );
		}

		// The group is closed or empty and no fish of this line came out of it: the fish died, or the
		// records are wrong. Also for a line that has left (an e-mail sent before the record is written).
		if ( 'closed' === (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
			return null;
		}

		$judged = Public_Facts::judge(
			array(
				'status'          => (string) ( $stay['status'] ?? '' ),
				'checkin_date'    => $checkin,
				'cleared_date'    => $cleared,
				'sale_ready_date' => '' !== $rd ? $rd : null,
				'clean'           => ! empty( $ctx['clean'] ),
				'stayed'          => ! empty( $ctx['stayed'] ),
				'relaid'          => ! empty( $ctx['relaid'] ),
				'named'           => false,
			),
			array(
				'today'      => $today,
				'days'       => $days,
				'cs'         => ! empty( $ctx['cs'] ),
				'moment_day' => (string) ( $ctx['moment_day'] ?? '' ),
				'window_end' => Public_Facts::is_day( $ctx['window_end'] ?? null ) ? (string) $ctx['window_end'] : Public_Facts::add_days( $today, Public_Facts::WINDOW_DAYS ),
			)
		);

		// The line has left but its fish's record is not written yet (WooCommerce sends the "completed"
		// e-mail before the fish are taken out): the fish page's own rule as of the day it went — the
		// ship day the record will carry (left_day()) — and never a day still to come.
		if ( $left ) {
			$went = self::left_day( (string) ( $ctx['delivery'] ?? '' ), $today, $checkin );
			if ( Public_Facts::KIND_R === $judged['kind'] && self::released_by( $checkin, $cleared, $rd, $full, $went ) ) {
				return self::days( self::one( self::RELEASED, $checkin, null, $rd ), $plan, $went );
			}
			return self::days( self::one( self::CHECKED_IN, $checkin ), $plan, $went );
		}

		switch ( $judged['kind'] ) {
			case Public_Facts::KIND_R:
				return self::days( self::one( self::RELEASED, $checkin, null, $rd ), $plan, $today );
			case Public_Facts::KIND_O:
				$m = (string) ( $ctx['moment_day'] ?? '' );
				if ( Public_Facts::is_day( $m ) ) {
					$plan['ready'] = $m; // A Coming Soon fish goes on sale at its moment: the day two could name.
				}
				return self::days( self::one( self::IN_QUARANTINE, $checkin, Public_Facts::is_day( $m ) ? $m : null ), $plan, $today );
			case Public_Facts::KIND_Q:
			case Public_Facts::KIND_P:
				$e = '' !== $rd ? $rd : ( Public_Facts::is_day( $stay['sale_ready_suggested'] ?? null ) ? (string) $stay['sale_ready_suggested'] : '' );
				$e = '' !== $e && strcmp( $e, $full ) >= 0 && strcmp( $e, $today ) >= 0 ? $e : null;
				return self::days( self::one( self::IN_QUARANTINE, $checkin, $e ), $plan, $today );
		}
		return self::days( self::one( self::CHECKED_IN, $checkin ), $plan, $today );
	}

	/**
	 * One group's answer with the three days' extra keys, as true on $on
	 * (today; for a line that left, the day it went):
	 *
	 *   finished          the cleared day, when the group was cleared (on or
	 *                     after its check-in) by $on;
	 *   finished_planned  else the planned day (check-in + the plan's move
	 *                     step, finished_plan()), when a plan applies;
	 *   ready_planned     when not released (the strict rule): the group's
	 *                     set day, else the suggested day (a Coming Soon
	 *                     fish: its moment's day).
	 *
	 * @param array  $one  one().
	 * @param array  $plan checkin, cleared, finish (planned), ready (planned) — '' = none.
	 * @param string $on   Y-m-d.
	 * @return array
	 */
	private static function days( array $one, array $plan, $on ) {
		$cleared = (string) ( $plan['cleared'] ?? '' );
		$reached = '' !== $cleared && strcmp( $cleared, (string) $plan['checkin'] ) >= 0 && strcmp( $cleared, (string) $on ) <= 0;
		$one['finished']         = $reached ? $cleared : null;
		$one['finished_planned'] = ! $reached && '' !== (string) ( $plan['finish'] ?? '' ) ? (string) $plan['finish'] : null;
		$one['ready_planned']    = self::RELEASED !== $one['state'] && '' !== (string) ( $plan['ready'] ?? '' ) ? (string) $plan['ready'] : null;
		return $one;
	}

	/**
	 * The day of a plan's "Move to the Clean Room" step (day 1 = the
	 * check-in day, Replay::day_number()): the first such step by day; 0
	 * when the plan has none (Trifecta, a custom plan without a move).
	 *
	 * @param array $steps Protocol steps.
	 * @return int
	 */
	public static function move_day( array $steps ) {
		$day = 0;
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || ! isset( $step['label'] ) || ! is_scalar( $step['label'] ) || ! preg_match( self::MOVE_STEP, (string) $step['label'] ) ) {
				continue;
			}
			$d = (int) ( $step['day'] ?? 0 );
			if ( $d > 0 && ( 0 === $day || $d < $day ) ) {
				$day = $d;
			}
		}
		return $day;
	}

	/**
	 * The day a plan ends, for a plan with no move step (Trifecta, a plan
	 * of the owner's own): the last day any of its steps runs — a step
	 * done once on its day, a repeated one until its last day. The daily
	 * feeding and a repeat with no last day are left out (they never end);
	 * 0 when nothing is left.
	 *
	 * @param array $steps Protocol steps.
	 * @return int
	 */
	public static function plan_end( array $steps ) {
		$end = 0;
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || 'feed' === (string) ( $step['kind'] ?? '' ) ) {
				continue;
			}
			$day   = (int) ( $step['day'] ?? 0 );
			$every = (int) ( $step['every'] ?? 0 );
			$until = isset( $step['until'] ) && null !== $step['until'] ? (int) $step['until'] : null;
			if ( $every > 0 && null === $until ) {
				continue;
			}
			$last = $every > 0 ? max( $day, (int) $until ) : $day;
			$end  = max( $end, $last );
		}
		return $end;
	}

	/**
	 * The planned Finished QT day of a group: the day of its plan's move
	 * step (else the day its plan ends, plan_end()), counted from the
	 * plan's own day 1 — a temporary tank's setup starts on its own day,
	 * else the check-in day. Never a day before the fish arrived: a setup
	 * that started so long before the check-in that the day would fall
	 * before it is counted from the check-in instead. Null when the plan
	 * gives no day or the check-in is not known.
	 *
	 * @param string $checkin Y-m-d.
	 * @param array  $plan    steps (Protocol steps), start (Y-m-d or '' = the check-in day).
	 * @return string|null Y-m-d.
	 */
	public static function finished_plan( $checkin, array $plan ) {
		if ( ! Public_Facts::is_day( $checkin ) ) {
			return null;
		}
		$steps = (array) ( $plan['steps'] ?? array() );
		$day   = self::move_day( $steps );
		$day   = $day > 0 ? $day : self::plan_end( $steps );
		if ( $day <= 0 ) {
			return null;
		}
		$start = Public_Facts::is_day( $plan['start'] ?? null ) ? (string) $plan['start'] : (string) $checkin;
		$out   = Public_Facts::add_days( $start, $day - 1 );
		return strcmp( $out, (string) $checkin ) >= 0 ? $out : Public_Facts::add_days( (string) $checkin, $day - 1 );
	}

	/**
	 * Whether a group still holds the fish a line was built for: false only
	 * when both name a shop product and they differ (the group was
	 * re-identified as another fish after the line was linked to it) — then
	 * the group says nothing for that line, never another fish's days.
	 *
	 * @param array $line_fish The line's link (product_id: the fish it was built for; 0 = not known).
	 * @param array $stay      Hydrated stay (product_id).
	 * @return bool
	 */
	public static function same_fish( array $line_fish, array $stay ) {
		$want = (int) ( $line_fish['product_id'] ?? 0 );
		$have = (int) ( $stay['product_id'] ?? 0 );
		return $want <= 0 || $have <= 0 || $want === $have;
	}

	/**
	 * Whether a group's fish that went out on $went had been released:
	 * cleared out of quarantine on or before that day, a sale date on or
	 * after the clearing, at least the 28 days after check-in, and on or
	 * before that day.
	 *
	 * @param string $checkin Y-m-d.
	 * @param string $cleared Y-m-d ('' = never cleared).
	 * @param string $sale    Y-m-d ('' = none).
	 * @param string $full    Check-in + the days.
	 * @param string $went    Y-m-d.
	 * @return bool
	 */
	private static function released_by( $checkin, $cleared, $sale, $full, $went ) {
		return '' !== $cleared && '' !== $sale && Public_Facts::is_day( $went )
			&& strcmp( $cleared, $checkin ) >= 0 && strcmp( $cleared, $went ) <= 0
			&& strcmp( $sale, $cleared ) >= 0 && strcmp( $sale, $full ) >= 0 && strcmp( $sale, $went ) <= 0;
	}

	/**
	 * The day a line's fish leave, as the record Reserve_Shop writes will
	 * say it (Reserve::shipped_at()): the ship day — the day before the
	 * delivery date — when that is today or up to two days back and the
	 * group was checked in before it; else today.
	 *
	 * @param string $delivery The order's delivery date ('' = none).
	 * @param string $today    Site day.
	 * @param string $checkin  The group's check-in day.
	 * @return string Y-m-d.
	 */
	public static function left_day( $delivery, $today, $checkin ) {
		if ( Public_Facts::is_day( $delivery ) && Public_Facts::is_day( $today ) ) {
			$ship = Public_Facts::add_days( (string) $delivery, -1 );
			if ( strcmp( $ship, (string) $today ) <= 0 && strcmp( $ship, Public_Facts::add_days( (string) $today, -2 ) ) >= 0
				&& Public_Facts::is_day( $checkin ) && strcmp( (string) $checkin, $ship ) < 0 ) {
				return $ship;
			}
		}
		return (string) $today;
	}

	/**
	 * One group's answer, key by key.
	 *
	 * @param string      $state    One of STATES.
	 * @param string      $checkin  Y-m-d.
	 * @param string|null $expected Y-m-d (in_quarantine only).
	 * @param string|null $released Y-m-d (released only).
	 * @return array{state: string, checkin: string, expected: string|null, released: string|null}
	 */
	private static function one( $state, $checkin, $expected = null, $released = null ) {
		return array(
			'state'    => $state,
			'checkin'  => $checkin,
			'expected' => self::IN_QUARANTINE === $state && Public_Facts::is_day( $expected ) ? (string) $expected : null,
			'released' => self::RELEASED === $state && Public_Facts::is_day( $released ) ? (string) $released : null,
		);
	}

	/* ============================================================== */
	/*  A line over its groups                                         */
	/* ============================================================== */

	/**
	 * The groups of one line as ONE answer (never one row per group: the
	 * line ships together, so its latest fish governs):
	 *
	 *   - any group with nothing → nothing;
	 *   - checked_in: every distinct check-in day, oldest first;
	 *   - every group released → released on the latest of their days;
	 *   - else, every group not released in quarantine → in quarantine,
	 *     expected the latest of all their days when each one has one
	 *     (else none);
	 *   - else → checked in.
	 *
	 * @param array $groups group() of each (null for a group with nothing).
	 * @return array{state: string, checked_in: string[], expected_release: string|null, released_on: string|null}|null
	 */
	public static function combine( array $groups ) {
		if ( ! $groups ) {
			return null;
		}
		$checkins = array();
		$days     = array();
		$waiting  = array();
		$released = true;
		$extra    = self::combine_days( $groups );
		foreach ( $groups as $g ) {
			if ( ! is_array( $g ) || ! in_array( $g['state'] ?? '', self::STATES, true ) || ! Public_Facts::is_day( $g['checkin'] ?? null ) ) {
				return null;
			}
			$checkins[] = (string) $g['checkin'];
			if ( self::RELEASED === $g['state'] ) {
				if ( ! Public_Facts::is_day( $g['released'] ?? null ) ) {
					return null;
				}
				$days[] = (string) $g['released'];
				continue;
			}
			$released  = false;
			$waiting[] = $g;
		}
		$checkins = array_values( array_unique( $checkins ) );
		sort( $checkins );

		if ( $released ) {
			return array_merge(
				array(
					'state'            => self::RELEASED,
					'checked_in'       => $checkins,
					'expected_release' => null,
					'released_on'      => max( $days ),
				),
				$extra,
				array( 'ready_planned' => null )
			);
		}

		$all_qt = true;
		$dated  = true;
		foreach ( $waiting as $g ) {
			if ( self::IN_QUARANTINE !== $g['state'] ) {
				$all_qt = false;
				break;
			}
			if ( Public_Facts::is_day( $g['expected'] ?? null ) ) {
				$days[] = (string) $g['expected'];
			} else {
				$dated = false;
			}
		}
		if ( $all_qt ) {
			return array_merge(
				array(
					'state'            => self::IN_QUARANTINE,
					'checked_in'       => $checkins,
					'expected_release' => $dated && $days ? max( $days ) : null,
					'released_on'      => null,
				),
				$extra
			);
		}
		return array_merge(
			array(
				'state'            => self::CHECKED_IN,
				'checked_in'       => $checkins,
				'expected_release' => null,
				'released_on'      => null,
			),
			$extra
		);
	}

	/**
	 * The Finished QT and planned Ready to ship days of a line over its
	 * groups (the line ships together: its latest fish governs):
	 *
	 *   Finished QT    the latest of every group's day (cleared or
	 *                  planned); reached only when every group was cleared;
	 *                  none when any group has no day at all;
	 *   Ready to ship  (planned) the latest of every group's day (its sale
	 *                  day once ready, else its planned day); none when any
	 *                  group has no day.
	 *
	 * @param array $groups group() of each.
	 * @return array{finished_qt: string|null, finished_qt_planned: string|null, ready_planned: string|null}
	 */
	private static function combine_days( array $groups ) {
		$fin     = array();
		$reached = true;
		$ready   = array();
		foreach ( $groups as $g ) {
			$g    = is_array( $g ) ? $g : array();
			$done = Public_Facts::is_day( $g['finished'] ?? null ) ? (string) $g['finished'] : '';
			$plan = Public_Facts::is_day( $g['finished_planned'] ?? null ) ? (string) $g['finished_planned'] : '';
			$fin[]   = '' !== $done ? $done : $plan;
			$reached = $reached && '' !== $done;
			$r       = self::RELEASED === ( $g['state'] ?? '' ) && Public_Facts::is_day( $g['released'] ?? null ) ? (string) $g['released'] : ( Public_Facts::is_day( $g['ready_planned'] ?? null ) ? (string) $g['ready_planned'] : '' );
			$ready[] = $r;
		}
		$fin_day   = $fin && ! in_array( '', $fin, true ) ? max( $fin ) : null;
		$ready_day = $ready && ! in_array( '', $ready, true ) ? max( $ready ) : null;
		return array(
			'finished_qt'         => null !== $fin_day && $reached ? $fin_day : null,
			'finished_qt_planned' => null !== $fin_day && ! $reached ? $fin_day : null,
			'ready_planned'       => $ready_day,
		);
	}

	/**
	 * A line answer — the only place one is made. Null unless it is
	 * whole: a name, one of the three states, at least one check-in day,
	 * the ready day only once ready. Its keys are ANSWER_KEYS, in order:
	 *
	 *   state                'ready' (the strict rule) | 'in_quarantine' | 'checked_in';
	 *   checked_in           Received: every check-in day, oldest first;
	 *   finished_qt          Finished QT, the day it came — or
	 *   finished_qt_planned  the planned day (never both; none when no plan applies);
	 *   ready                Ready to ship, the day it came (state 'ready') — or
	 *   ready_planned        the planned day;
	 *   origin               where the fish came from (origins()), [] = nothing to say.
	 *
	 * @param string     $name     The line's own name as it stands on the invoice / order.
	 * @param array|null $combined combine().
	 * @param array      $origins  The raw origins of the line's groups (already only when the setting shows them).
	 * @return array|null
	 */
	public static function answer( $name, $combined, array $origins = array() ) {
		$name = self::name( $name );
		if ( '' === $name || ! is_array( $combined ) || ! in_array( $combined['state'] ?? '', self::STATES, true ) ) {
			return null;
		}
		$days = array();
		foreach ( (array) ( $combined['checked_in'] ?? array() ) as $day ) {
			if ( Public_Facts::is_day( $day ) ) {
				$days[] = (string) $day;
			}
		}
		$days = array_values( array_unique( $days ) );
		sort( $days );
		if ( ! $days ) {
			return null;
		}
		$state    = (string) $combined['state'];
		$released = self::RELEASED === $state && Public_Facts::is_day( $combined['released_on'] ?? null ) ? (string) $combined['released_on'] : null;
		if ( self::RELEASED === $state && null === $released ) {
			return null;
		}
		$fin      = Public_Facts::is_day( $combined['finished_qt'] ?? null ) ? (string) $combined['finished_qt'] : null;
		$fin_plan = null === $fin && Public_Facts::is_day( $combined['finished_qt_planned'] ?? null ) ? (string) $combined['finished_qt_planned'] : null;
		$planned  = null;
		if ( null === $released ) {
			// The planned Ready to ship day; an answer from before the three days carries only the
			// expected day the strict rule vouched for.
			$planned = Public_Facts::is_day( $combined['ready_planned'] ?? null ) ? (string) $combined['ready_planned']
				: ( self::IN_QUARANTINE === $state && Public_Facts::is_day( $combined['expected_release'] ?? null ) ? (string) $combined['expected_release'] : null );
		}
		return array(
			'name'                => $name,
			'state'               => self::RELEASED === $state ? self::READY : $state,
			'checked_in'          => $days,
			'finished_qt'         => $fin,
			'finished_qt_planned' => $fin_plan,
			'ready'               => $released,
			'ready_planned'       => $planned,
			'origin'              => self::origins( $origins ),
		);
	}

	/**
	 * An origin as a customer reads it: plain words (a script's or a
	 * style's text dropped with it, tags dropped, entities decoded, spaces
	 * folded, no control characters), cut at a word with "…" to at most
	 * ORIGIN_MAX characters (short()); '' for nothing, for anything not a
	 * word, and for a box or section label (ORIGIN_LABEL: no place).
	 *
	 * @param mixed $raw The fish order's "Origin" field.
	 * @return string
	 */
	public static function origin( $raw ) {
		$text = self::origin_text( $raw );
		return '' === $text || self::is_label( $text ) ? '' : self::short( $text, self::ORIGIN_MAX );
	}

	/**
	 * An origin's plain words, whole (what origin() starts from; the
	 * Settings tab names the values it hides by these).
	 *
	 * @param mixed $raw The fish order's "Origin" field.
	 * @return string
	 */
	public static function origin_text( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$text = (string) preg_replace( '~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', $raw );
		$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', $text ) );
	}

	/**
	 * Whether an origin's words are a box or section label, not a place.
	 *
	 * @param string $text origin_text().
	 * @return bool
	 */
	public static function is_label( $text ) {
		return 1 === preg_match( self::ORIGIN_LABEL, trim( (string) $text ) );
	}

	/**
	 * Words cut to at most $max characters: whole when they fit; else cut
	 * at the last space in the second half, trailing joints dropped, and
	 * "…" added (the theme cuts the same way, so it never cuts again).
	 *
	 * @param string $text Words.
	 * @param int    $max  Characters.
	 * @return string
	 */
	public static function short( $text, $max ) {
		$text = (string) $text;
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len <= $max ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) : substr( $text, 0, $max - 1 );
		$sp  = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ', 0, 'UTF-8' ) : strrpos( $cut, ' ' );
		if ( false !== $sp && $sp >= (int) floor( $max / 2 ) ) {
			$cut = function_exists( 'mb_substr' ) ? mb_substr( $cut, 0, $sp, 'UTF-8' ) : substr( $cut, 0, $sp );
		}
		return rtrim( (string) $cut, " ,;:&/-" ) . "\u{2026}";
	}

	/**
	 * Distinct origins (letter case aside), cleaned, in the order given;
	 * blanks dropped.
	 *
	 * @param array $raws Raw origins.
	 * @return string[]
	 */
	public static function origins( array $raws ) {
		$out = array();
		foreach ( $raws as $raw ) {
			$one = self::origin( $raw );
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $one, 'UTF-8' ) : strtolower( $one );
			if ( '' !== $one && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = $one;
			}
		}
		return array_values( $out );
	}

	/**
	 * A line's name as the theme reads it: tags dropped, entities
	 * decoded, spaces folded.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function name( $name ) {
		if ( ! is_scalar( $name ) || is_bool( $name ) ) {
			return '';
		}
		$text = html_entity_decode( strip_tags( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The ref of an order line → its key in the order's answer: "<item>"
	 * for a fish line of its own, "<item>:<n>" for a fish of an invoice
	 * kept as one line ('' for anything else).
	 *
	 * @param string $ref The line's ref (Lost Fish Orders::lines()).
	 * @return string
	 */
	public static function key( $ref ) {
		if ( ! preg_match( '/^i:(\d+)(?::(\d+))?$/', (string) $ref, $m ) || (int) $m[1] <= 0 ) {
			return '';
		}
		return (string) (int) $m[1] . ( isset( $m[2] ) && '' !== $m[2] ? ':' . (int) $m[2] : '' );
	}

	/* ============================================================== */
	/*  An invoice product: JSON rows ↔ the Invoices lines             */
	/* ============================================================== */

	/**
	 * The fish rows of an `_fh_invoice_lines` JSON as the theme reads them
	 * (FisHotel_Invoice_Lines::raw_fish_rows()): raw index (the row's place
	 * in the list, every row counted) => its name as stored. A row is a
	 * fish when its kind says so, or, with no known kind, when it is not a
	 * credit (a negative price, a name starting "Credit"); a row with no
	 * name is no line.
	 *
	 * @param mixed $json The meta (JSON string or decoded).
	 * @return array<int, string>
	 */
	public static function raw_fish( $json ) {
		if ( is_string( $json ) && '' !== trim( $json ) ) {
			$json = json_decode( $json, true );
		}
		if ( ! is_array( $json ) ) {
			return array();
		}
		$out = array();
		foreach ( array_values( $json ) as $n => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'] ) || ! is_scalar( $row['name'] ) || is_bool( $row['name'] ) || '' === self::name( $row['name'] ) ) {
				continue;
			}
			$kind = isset( $row['kind'] ) && is_string( $row['kind'] ) ? strtolower( trim( $row['kind'] ) ) : '';
			if ( ! in_array( $kind, array( 'fish', 'credit', 'note' ), true ) ) {
				$price = isset( $row['price'] ) && is_numeric( $row['price'] ) ? (float) $row['price'] : null;
				$kind  = ( null !== $price && $price < 0 ) || preg_match( '/^credit\b/iu', self::name( $row['name'] ) ) ? 'credit' : 'fish';
			}
			if ( 'fish' === $kind ) {
				$out[ (int) $n ] = (string) $row['name'];
			}
		}
		return $out;
	}

	/**
	 * A bought invoice's fish rows matched with its order's fish lines:
	 * the k-th fish row is the k-th fish line (the theme writes the order's
	 * lines from the rows, in order), kept only when the names agree; when
	 * the two do not have as many fish, none is (never a guess).
	 *
	 * @param array<int, string> $rows  raw_fish() of the invoice.
	 * @param array<int, array>  $lines The order's fish lines of this invoice, in order: { key, name }.
	 * @return array<int, string> Raw index => the order's key.
	 */
	public static function match_order( array $rows, array $lines ) {
		$lines = array_values( $lines );
		if ( ! $rows || count( $rows ) !== count( $lines ) ) {
			return array();
		}
		$out = array();
		$k   = 0;
		foreach ( $rows as $n => $name ) {
			$line = $lines[ $k++ ];
			if ( is_array( $line ) && '' !== (string) ( $line['key'] ?? '' ) && '' !== self::name( $name ) && self::name( $name ) === self::name( $line['name'] ?? '' ) ) {
				$out[ (int) $n ] = (string) $line['key'];
			}
		}
		return $out;
	}

	/**
	 * The `_fh_invoice_lines` JSON rows of an invoice built in the
	 * Invoices section, each paired with the line it was written from:
	 * that section writes one row per line, in order, skipping a line
	 * that is no array or has no name (Lines::theme_rows()) — a discount
	 * is a row too. A pair is kept only for a fish row of a fish line
	 * whose name is the row's (entities decoded); when the two lists do
	 * not have the same length, none is (the JSON was not written from
	 * these lines).
	 *
	 * @param mixed   $json  The meta (JSON string or decoded).
	 * @param array[] $lines fishotel_invoices_lines_for_product() (contract lines: kind, name, qty, stay_id, id).
	 * @return array<int, array{name: string, line: array}> Raw JSON index => the row's name as stored (what
	 *         the theme reads) and the line.
	 */
	public static function pair( $json, array $lines ) {
		if ( is_string( $json ) && '' !== trim( $json ) ) {
			$json = json_decode( $json, true );
		}
		if ( ! is_array( $json ) || ! $json ) {
			return array();
		}
		$rows = array_values( $json );
		$kept = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && '' !== trim( (string) ( $line['name'] ?? '' ) ) ) {
				$kept[] = $line;
			}
		}
		if ( count( $kept ) !== count( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $index => $row ) {
			$line = $kept[ $index ];
			if ( ! is_array( $row ) || 'fish' !== (string) ( $row['kind'] ?? 'fish' ) || 'fish' !== (string) ( $line['kind'] ?? '' ) || (int) ( $line['id'] ?? 0 ) <= 0 ) {
				continue;
			}
			$raw = isset( $row['name'] ) && is_scalar( $row['name'] ) ? (string) $row['name'] : '';
			if ( '' === $raw || htmlspecialchars_decode( $raw, ENT_NOQUOTES ) !== trim( (string) $line['name'] ) ) {
				continue;
			}
			$out[ $index ] = array(
				'name' => $raw,
				'line' => $line,
			);
		}
		return $out;
	}
}
