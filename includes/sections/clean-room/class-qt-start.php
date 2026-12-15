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
	 * @return array{error: string, event_ids: int[], set: int[], same: int[], refused: array<int, string>, stays: array<int, array>}
	 *               stays: every group read (id => hydrated stay, as before the write).
	 */
	public static function set( $store, array $stay_ids, $typed, array $base, $today, array $settings ) {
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
			$check               = Replay::qt_start_check( $typed, $stay['qt_start_override'] ?? null, (string) $stay['checkin_date'], $today, (string) $stay['status'] );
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
	 *               earlier: bool, mismatch: string, groups_received: string, received: string, count: int}
	 *               state: none | received | late | mixed.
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
			$out['date'] = '' !== $received && strcmp( $received, (string) $today ) < 0 ? (string) $today : ( '' !== $received ? Replay::add_days( $received, 1 ) : (string) $today );
		} elseif ( 1 === count( $by_day ) ) {
			$day          = (string) array_keys( $by_day )[0];
			$out['state'] = 'late';
			$out['date']  = $day;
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
			$out['state'] = 'mixed';
			$parts        = array();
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
		return array(
			'error'     => '',
			'message'   => self::order_message( $done, $typed, $order, $today, $settings ),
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
		$why = array();
		foreach ( $done['refused'] as $id => $reason ) {
			$why[ $reason ][] = self::group_name( $done['stays'][ $id ] );
		}
		foreach ( $why as $reason => $names ) {
			if ( 'finished' === $reason ) {
				/* translators: %s: groups */
				$parts[] = sprintf( __( 'Not changed: %s — finished QT.', 'fishotel-misc-plugin' ), implode( '; ', $names ) );
			} else {
				/* translators: 1: groups, 2: why */
				$parts[] = sprintf( __( 'Not changed: %1$s. %2$s', 'fishotel-misc-plugin' ), implode( '; ', $names ), self::refusal( $reason, (string) ( reset( $done['stays'] )['checkin_date'] ?? '' ) ) );
			}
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
