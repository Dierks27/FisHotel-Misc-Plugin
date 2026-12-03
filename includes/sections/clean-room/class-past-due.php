<?php
/**
 * Past due — ACTION NEEDED on the staff screens (never a customer's): a
 * group is PAST DUE when a day its customers can see as PLANNED on their
 * invoice line (Line_Dates: Received · Finished QT · Ready to ship) has
 * passed without the real event being recorded. Pure: worked out each
 * time a screen is drawn, from the group as it is read; nothing is
 * stored, so it goes away the moment the real day is recorded (moving the
 * fish into a Clean Room tank records Finished QT) or the day is changed.
 *
 * The cases, in this order (reasons()):
 *
 *   finish     (a) still in a Spa tank (not finished QT) after its planned
 *              Finished QT day — the very day the customer's pill shows
 *              as planned (Line_Dates_Shop::plan_for(): Received + the
 *              "Move to the Clean Room" step of the plan its tank runs);
 *   ready_spa  (b) its Ready to ship day has come while it is still in a
 *              Spa tank (Reserve::late_in_spa(): what the screens called
 *              "ready date passed, still in QT");
 *   suggested  (c) no Ready to ship day set (or one before its Received
 *              day, which the customer pill ignores too), and the
 *              suggested day (Received + the setting's days) has passed;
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
	const FINISH    = 'finish';
	const READY_SPA = 'ready_spa';
	const SUGGESTED = 'suggested';
	const RECORD    = 'record';
	const CASES     = array( self::FINISH, self::READY_SPA, self::SUGGESTED, self::RECORD );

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
	const FILTER_ALL    = 'all';
	const FILTER_RECORD = 'record';

	/* ============================================================== */
	/*  The rule                                                       */
	/* ============================================================== */

	/**
	 * Why a group is past due, in the order of CASES: each { case, due
	 * (Y-m-d, '' for record), head (the short words), todo (what to do),
	 * text (the whole sentence the screens show) }. Empty = nothing due.
	 *
	 * @param array       $stay           Hydrated group: status, qty_live, checkin_date, checkin_unknown,
	 *                                    cleared_date, sale_ready_date, sale_ready_suggested, ready_in_spa,
	 *                                    stand_area / area.
	 * @param string      $today          Site day (Y-m-d).
	 * @param string      $finish_planned The planned Finished QT day (finish_planned(); '' = no plan gives one).
	 * @param string|null $where          Where its fish stand (clean|spa|''); null = Reserve::where( $stay ).
	 * @return array[]
	 */
	public static function reasons( array $stay, $today, $finish_planned = '', $where = null ) {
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

		// (a) Not finished QT, not in a Clean Room tank, its planned Finished QT day passed.
		$finish = Replay::is_date( $finish_planned ) && strcmp( (string) $finish_planned, $checkin ) >= 0 ? (string) $finish_planned : '';
		if ( 'clean' !== $where && 'in_qt' === $status && '' === $cleared && '' !== $finish && strcmp( $finish, $today ) < 0 ) {
			$out[] = self::reason( self::FINISH, $finish );
		}

		// (b) Its Ready to ship day has come while it still stands in a Spa tank.
		$sale = Replay::is_date( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '';
		if ( ! empty( $stay['ready_in_spa'] ) && 'clean' !== $where && '' !== $sale ) {
			$out[] = self::reason( self::READY_SPA, $sale );
		}

		// (c) No Ready to ship day (one before the Received day counts as none, as on the customer pill), the
		// suggested day passed.
		$set       = '' !== $sale && strcmp( $sale, $checkin ) >= 0 ? $sale : '';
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
	 * @param string $case One of CASES.
	 * @param string $due  Y-m-d ('' for record).
	 * @return array{case: string, due: string, head: string, todo: string, text: string}
	 */
	private static function reason( $case, $due ) {
		$day = '' !== $due ? \FisHotel\Misc\Dates::us( $due ) : '';
		switch ( $case ) {
			case self::FINISH:
				/* translators: %s: the planned Finished QT day (11-28-26) */
				$head = sprintf( __( 'Finished QT was due %s — still in the Spa', 'fishotel-misc-plugin' ), $day );
				$todo = __( 'Move the fish to a Clean Room tank, or record the real Finished QT day.', 'fishotel-misc-plugin' );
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
	/*  The planned Finished QT day, and every group of a screen       */
	/* ============================================================== */

	/**
	 * What working out the planned Finished QT day needs: the customer
	 * pill's own context (Line_Dates_Shop::plan_ctx()).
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
	 * A group's planned Finished QT day where it stands now — the day its
	 * customer's Finished QT pill shows as planned (one function for both:
	 * Line_Dates_Shop::plan_for()). '' when no plan gives one.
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
	 * Every group with its reasons (past_due) and its planned Finished QT
	 * day (finish_planned), in the same order and with the same keys.
	 *
	 * @param array[] $stays Hydrated groups.
	 * @param array   $ctx   context().
	 * @param string  $today Site day.
	 * @return array[]
	 */
	public static function annotate( array $stays, array $ctx, $today ) {
		foreach ( $stays as $i => $stay ) {
			if ( ! is_array( $stay ) ) {
				continue;
			}
			$planned                     = self::finish_planned( $ctx, $stay );
			$stays[ $i ]['finish_planned'] = $planned;
			$stays[ $i ]['past_due']       = self::reasons( $stay, $today, $planned, self::where_of( $ctx, $stay ) );
		}
		return $stays;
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
			$ctx = self::context( Settings::protocols(), (array) $store->tanks(), (array) $store->buildings() );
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
			'help'  => __( 'A day customers see as planned on their invoice has passed, and the real day is not recorded yet. Do what the red line says: move the fish to a Clean Room tank, or record or change the day (Finished QT… and Ready to ship… on the Fish groups tab, or Dates on the phone). It goes away as soon as the real day is recorded or the day is changed. Never shown for a closed group, a group with no fish left, or a group with no Received day.', 'fishotel-misc-plugin' ),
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
	 * The Fish groups tab filtered to the groups past due (every one, or
	 * those whose Finished QT day is to be recorded).
	 *
	 * @param string $which FILTER_ALL or FILTER_RECORD.
	 * @return string
	 */
	public static function filter_url( $which = self::FILTER_ALL ) {
		return add_query_arg(
			array(
				'page'     => Clean_Room::MENU_SLUG,
				'tab'      => 'stays',
				'past_due' => self::FILTER_RECORD === $which ? self::FILTER_RECORD : '1',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * What is past due across the room (the room's tanks with their
	 * occupants, annotated): every group past due on a planned day (a, b,
	 * c) with its own entry — the most overdue first —, and the groups whose
	 * Finished QT day is to be recorded (d) as one count. A group that is
	 * both is in both.
	 *
	 * @param array[] $tanks Tanks with occupants (Store::room()['tanks']).
	 * @return array{groups: array[], record: int, record_url: string, all_url: string}
	 */
	public static function todo_list( array $tanks ) {
		$seen   = array();
		$groups = array();
		$record = 0;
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
			'groups'     => $groups,
			'record'     => $record,
			'record_url' => self::filter_url( self::FILTER_RECORD ),
			'all_url'    => self::filter_url( self::FILTER_ALL ),
		);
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
	 * the filtered list —, then ONE line for every group whose Finished QT
	 * day is to be recorded, with its count. Each line and its detail fit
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
