<?php
/**
 * The public view of a contest: the one thing pages, the REST answer,
 * reveal styles, themes and forum text are given (ARCHITECTURE §1.2).
 * Nothing in it can choose or change a winner, and nothing private is in
 * it: `result` is null until the record row exists (so in `started` there
 * is no seed and no list), proof keeps only the kind's PUBLIC_PROOF_KEYS,
 * and by / who / set_aside_by / ip / ip_hash / email are dropped at any
 * depth. Names are plain text: PHP escapes them once where it prints them;
 * JS uses textContent.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class View
 */
final class View {

	/**
	 * Keys never in a view, at any depth.
	 *
	 * @var string[]
	 */
	const PRIVATE_KEYS = array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' );

	/**
	 * The keys of one seed piece in a drawing's commit and proof:
	 * [ { from: the member who gave it ('' for a typed seed), gave: what
	 * they gave } ]. Never 'who' — that key is private at any depth, and
	 * the givers' names are shown on the record.
	 *
	 * @var string[]
	 */
	const PIECE_KEYS = array( 'from', 'gave' );

	/**
	 * Drop PRIVATE_KEYS at any depth.
	 *
	 * @param mixed $a Value.
	 * @return mixed
	 */
	public static function strip( $a ) {
		if ( ! is_array( $a ) ) {
			return $a;
		}
		foreach ( $a as $k => $v ) {
			if ( is_string( $k ) && in_array( $k, self::PRIVATE_KEYS, true ) ) {
				unset( $a[ $k ] );
				continue;
			}
			$a[ $k ] = self::strip( $v );
		}
		return $a;
	}

	/**
	 * Whether pretty links are on.
	 *
	 * @return bool
	 */
	private static function pretty() {
		return (bool) get_option( 'permalink_structure' );
	}

	/**
	 * An event's page ('' for no event). Pages::event_url() when it exists.
	 *
	 * @param array|null $event Event.
	 * @return string
	 */
	public static function event_url( $event ) {
		$short = is_array( $event ) ? (string) ( $event['short'] ?? '' ) : '';
		if ( '' === $short ) {
			return '';
		}
		if ( method_exists( '\FisHotel\Misc\Sections\Events\Pages', 'event_url' ) ) {
			return (string) \FisHotel\Misc\Sections\Events\Pages::event_url( $short );
		}
		return self::pretty() ? home_url( '/giveaways/' . $short . '/' ) : add_query_arg( 'fhe_giveaways', $short, home_url( '/' ) );
	}

	/**
	 * A contest's page ('' without its event). Pages::contest_url() when it exists.
	 *
	 * @param array|null $event Event.
	 * @param array      $c     Contest.
	 * @return string
	 */
	public static function contest_url( $event, array $c ) {
		$es = is_array( $event ) ? (string) ( $event['short'] ?? '' ) : '';
		$cs = (string) ( $c['short'] ?? '' );
		if ( '' === $es || '' === $cs ) {
			return '';
		}
		if ( method_exists( '\FisHotel\Misc\Sections\Events\Pages', 'contest_url' ) ) {
			return (string) \FisHotel\Misc\Sections\Events\Pages::contest_url( $es, $cs );
		}
		if ( self::pretty() ) {
			return home_url( '/giveaways/' . $es . '/' . $cs . '/' );
		}
		return add_query_arg(
			array(
				'fhe_giveaways' => $es,
				'fhe_contest'   => $cs,
			),
			home_url( '/' )
		);
	}

	/**
	 * A stored UTC time as people read it ('' when it is not one).
	 *
	 * @param string $utc UTC.
	 * @return string
	 */
	private static function shown_utc( $utc ) {
		$t = Clock::from_utc( $utc );
		return $t ? Clock::shown( $t ) : '';
	}

	/**
	 * The public view.
	 *
	 * @param array              $c     Contest.
	 * @param array|null         $event Its event.
	 * @param array              $state Contest_Store::state() (input, commit, record, phase).
	 * @param \DateTimeImmutable $now   Now.
	 * @return array
	 */
	public static function build( array $c, $event, array $state, \DateTimeImmutable $now ) {
		$kinds  = Registry::kinds();
		$k      = isset( $kinds[ (string) ( $c['kind'] ?? '' ) ] ) ? $kinds[ (string) $c['kind'] ] : null;
		$state  = array_merge(
			array(
				'input'  => array(),
				'commit' => null,
				'record' => null,
				'phase'  => '',
			),
			$state
		);
		$phase  = '' !== (string) $state['phase'] ? (string) $state['phase'] : Contest_Store::phase( $c, $state, $now );
		$record = is_array( $state['record'] ) ? $state['record'] : null;
		$shows  = $k ? $k->shows() : 'names';
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		$ann    = Clock::at( (string) ( $c['announce_on'] ?? '' ) );
		if ( $ann && ! $record && $ann->format( 'Y-m-d' ) < $now->setTimezone( Clock::zone() )->format( 'Y-m-d' ) ) {
			// The announce day has passed with no winner yet: "to be announced soon", never a day gone by.
			$ann = null;
		}

		$facts = array();
		if ( $k ) {
			try {
				foreach ( (array) $k->facts( $c, $state, $phase ) as $f ) {
					$facts[] = (string) $f;
				}
			} catch ( \Throwable $e ) {
				$facts = array();
				Registry::fault( (string) $c['kind'], 'facts' );
			}
		}
		// Before the record, a fact that holds the seed is left out, whatever the kind wrote.
		$seed = is_array( $state['commit'] ) ? (string) ( $state['commit']['seed'] ?? '' ) : '';
		if ( ! $record && strlen( $seed ) >= 4 ) {
			$facts = array_values(
				array_filter(
					$facts,
					function ( $f ) use ( $seed ) {
						return false === strpos( $f, $seed );
					}
				)
			);
		}

		$result = null;
		if ( $record ) {
			$lines = array();
			foreach ( (array) $record['lines'] as $l ) {
				$lines[] = array(
					'n'      => (int) $l['n'],
					'name'   => (string) $l['name'],
					'at'     => self::shown_utc( (string) $l['at'] ),
					'reason' => (string) $l['reason'],
				);
			}
			$ranked = array();
			foreach ( (array) $record['ranked'] as $row ) {
				$ranked[] = array(
					'name' => (string) $row['name'],
					'note' => (string) $row['note'],
				);
			}
			$proof = is_array( $record['proof'] ) ? $record['proof'] : array();
			$label = '';
			$shown = Kind_Base::keep( $proof, Kind_Base::PUBLIC_PROOF_KEYS );
			if ( $k ) {
				try {
					$label = (string) $k->label_for( $record );
				} catch ( \Throwable $e ) {
					$label = '';
					Registry::fault( (string) $c['kind'], 'label_for' );
				}
				try {
					$shown = (array) $k->public_proof( $proof );
				} catch ( \Throwable $e ) {
					$shown = Kind_Base::keep( $proof, array( 'method' ) );
					Registry::fault( (string) $c['kind'], 'public_proof' );
				}
			}
			$result = array(
				'decided' => self::shown_utc( (string) $record['decided_at'] ),
				'winners' => Record::current_winners( $record ),
				'lines'   => $lines,
				'ranked'  => $ranked,
				'counts'  => array(
					'people'  => (int) ( $record['counts']['people'] ?? 0 ),
					'entries' => (int) ( $record['counts']['entries'] ?? 0 ),
				),
				'label'   => $label,
				'proof'   => $shown,
			);
		}

		$view = array(
			'v'       => 1,
			'contest' => array(
				'id'           => (string) ( $c['id'] ?? '' ),
				'n'            => (int) ( $c['n'] ?? 0 ),
				'title'        => (string) ( $c['title'] ?? '' ),
				'prize'        => (string) ( $c['prize'] ?? '' ),
				'url'          => self::contest_url( $event, $c ),
				'closes'       => $closes ? Clock::shown( $closes ) : '',
				'announce'     => $ann ? $ann->format( 'l, F j' ) : '',
				'how_to_enter' => (string) ( $c['how_to_enter'] ?? '' ),
				'kind_label'   => $k ? (string) $k->label() : '',
			),
			'event'   => is_array( $event ) ? array(
				'title' => (string) ( $event['title'] ?? '' ),
				'url'   => self::event_url( $event ),
				'theme' => Registry::theme_for( $event ),
			) : null,
			'phase'   => $phase,
			'style'   => Registry::style_for( $c, $shows ),
			'shows'   => $shows,
			'facts'   => $facts,
			'result'  => $result,
		);
		return self::strip( $view );
	}
}
