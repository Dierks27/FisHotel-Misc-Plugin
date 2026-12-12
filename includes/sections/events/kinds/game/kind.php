<?php
/**
 * Kind "Top score in a game": the winner is the best round of one of the
 * site's games, played inside the contest's window.
 *
 *   - Only rounds whose `created` (UTC) is inside [ first day 00:00,
 *     closing time ] (shop time, turned into UTC) ever count, whatever the
 *     board shows (Window).
 *   - The game closes itself once: the first time anything asks whether
 *     the game is open at or after the closing time (the one filter in
 *     Store::is_open()), the site closes it the old way
 *     (Store::close_game()) and keeps the window standings in the
 *     contest's input (auto_close, from core only, inside the contest's
 *     lock). From then on the filter no longer overrides, so Reopen /
 *     Close on the Games tab work as today.
 *   - The owner confirms a line of those standings against the forum
 *     screenshot; another line than the top needs a reason, which shows on
 *     the record. Pick another winner takes the next line.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Game;

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Core;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-window.php';

/**
 * Class Kind
 */
class Kind extends Core\Kind_Base {

	/**
	 * What a visitor may see of the proof.
	 *
	 * @var string[]
	 */
	const PUBLIC_PROOF_KEYS = array( 'method', 'game', 'how', 'window_from', 'window_to', 'top' );

	/**
	 * The how line until the owner writes another.
	 */
	const HOW_DEFAULT = 'Top score, checked against a forum screenshot';

	/**
	 * The longest how line / reason kept.
	 */
	const TEXT_MAX = 200;

	/**
	 * Contests the filter has already tried to close in this request.
	 *
	 * @var array<string, bool>
	 */
	private $tried = array();

	/**
	 * True while the filter itself is closing a game (no second pass inside).
	 *
	 * @var bool
	 */
	private $busy = false;

	/** @inheritDoc */
	public function id() {
		return 'game';
	}

	/** @inheritDoc */
	public function label() {
		return __( 'Top score in a game', 'fishotel-misc-plugin' );
	}

	/** @inheritDoc */
	public function shows() {
		return 'scores';
	}

	/**
	 * The two hooks: the game closes itself, and the Games tab says so.
	 */
	public function boot() {
		add_filter( 'fishotel_events_is_open', array( $this, 'filter_is_open' ), 10, 2 );
		add_filter( 'fishotel_events_game_note', array( $this, 'game_note' ), 10, 2 );
	}

	/**
	 * A new request (tests): the filter may try each contest once more.
	 */
	public function forget_request() {
		$this->tried = array();
	}

	/**
	 * The site's games (not the drawings): slug => title.
	 *
	 * @return array<string, string>
	 */
	public static function games() {
		$out = array();
		foreach ( Catalog::all() as $slug => $ev ) {
			if ( is_array( $ev ) && 'game' === Catalog::type( $ev ) ) {
				$out[ (string) $slug ] = (string) ( $ev['title'] ?? $slug );
			}
		}
		return $out;
	}

	/** @inheritDoc */
	public function fields() {
		$games = self::games();
		return array(
			'game' => array(
				'label'   => __( 'Which game', 'fishotel-misc-plugin' ),
				'type'    => 'select',
				'options' => $games,
				'default' => $games ? (string) array_keys( $games )[0] : '',
				'help'    => __( 'Only rounds played from the first day of the contest up to its closing time count. The game closes by itself at the closing time.', 'fishotel-misc-plugin' ),
			),
			'how'  => array(
				'label'   => __( 'How the winner is checked', 'fishotel-misc-plugin' ),
				'type'    => 'text',
				'default' => self::HOW_DEFAULT,
				'help'    => __( 'One line, shown with the winner.', 'fishotel-misc-plugin' ),
			),
		);
	}

	/** @inheritDoc */
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$games  = self::games();
		$was    = (string) ( $old['game'] ?? '' );
		if ( array_key_exists( 'game', $posted ) ) {
			$game = is_scalar( $posted['game'] ) ? trim( (string) $posted['game'] ) : '';
		} else {
			$game = '' !== $was ? $was : ( $games ? (string) array_keys( $games )[0] : '' );
		}
		if ( ! isset( $games[ $game ] ) ) {
			$errors[] = __( 'Choose one of the site\'s games.', 'fishotel-misc-plugin' );
			$game     = isset( $games[ $was ] ) ? $was : '';
		}
		if ( $locked && '' !== $was && $game !== $was ) {
			$errors[] = __( 'The game can no longer change: the contest has closed or has a winner.', 'fishotel-misc-plugin' );
			$game     = $was;
		}
		if ( array_key_exists( 'how', $posted ) ) {
			$how = Wheel::clean_text( $posted['how'], self::TEXT_MAX );
		} else {
			$how = (string) ( $old['how'] ?? '' );
		}
		return array(
			'settings' => array(
				'game' => $game,
				'how'  => '' !== $how ? $how : self::HOW_DEFAULT,
			),
			'errors'   => $errors,
		);
	}

	/**
	 * The contest's game slug ('' when none is chosen).
	 *
	 * @param array $c The contest.
	 * @return string
	 */
	private static function game_of( array $c ) {
		return is_array( $c['settings'] ?? null ) ? (string) ( $c['settings']['game'] ?? '' ) : '';
	}

	/**
	 * '9:00 PM CST on 01-07-31' for a shop time.
	 *
	 * @param \DateTimeImmutable $t Time.
	 * @return string
	 */
	private static function when_words( \DateTimeImmutable $t ) {
		$parts = explode( ' ', Clock::shown( $t ), 2 );
		return 2 === count( $parts ) ? $parts[1] . ' ' . __( 'on', 'fishotel-misc-plugin' ) . ' ' . $parts[0] : $parts[0];
	}

	/**
	 * Every game contest that names this slug.
	 *
	 * @param string $slug Slug.
	 * @return array[]
	 */
	private static function claims( $slug ) {
		$out = array();
		foreach ( Contest_Store::defs()['contests'] as $c ) {
			if ( is_array( $c ) && 'game' === (string) ( $c['kind'] ?? '' ) && '' !== (string) ( $c['id'] ?? '' ) && (string) $slug === self::game_of( $c ) ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	/**
	 * Store::is_open()'s filter. For a game a contest claims, once the
	 * contest's closing time has passed and the game has not been closed
	 * for it, the answer is closed; the first time in a request it also
	 * closes the game for the contest (auto_close, through core, in the
	 * lock). Otherwise the answer is left as it was.
	 *
	 * @param bool   $open Whether the game takes scores.
	 * @param string $slug Slug.
	 * @return bool
	 */
	public function filter_is_open( $open, $slug ) {
		if ( $this->busy || ! is_string( $slug ) || '' === $slug ) {
			return $open;
		}
		$closed = false;
		try {
			$now = Clock::now();
			foreach ( self::claims( $slug ) as $c ) {
				$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
				$cid    = (string) $c['id'];
				if ( ! $closes || $now < $closes || Contest_Store::exists( Contest_Store::RECORD . $cid ) ) {
					continue;
				}
				$in = Contest_Store::read( Contest_Store::IN . $cid );
				if ( is_array( $in ) && ! empty( $in['auto_closed_at'] ) ) {
					continue;
				}
				$closed = true;
				if ( isset( $this->tried[ $cid ] ) ) {
					continue;
				}
				$this->tried[ $cid ] = true;
				$this->busy          = true;
				try {
					Contest_Store::run_act( $cid, 'auto_close', array(), Ctx::live( 'core' ) );
				} finally {
					$this->busy = false;
				}
			}
		} catch ( \Throwable $e ) {
			// A failed close never takes the game page down; the next request tries again.
			return $closed ? false : $open;
		}
		return $closed ? false : $open;
	}

	/**
	 * The Games tab's line for a game a contest claims.
	 *
	 * @param string $note The line so far.
	 * @param string $slug Slug.
	 * @return string
	 */
	public function game_note( $note, $slug ) {
		$lines = array();
		foreach ( self::claims( (string) $slug ) as $c ) {
			$cid = (string) $c['id'];
			if ( Contest_Store::exists( Contest_Store::RECORD . $cid ) ) {
				continue;
			}
			$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
			if ( ! $closes ) {
				continue;
			}
			$ev   = Contest_Store::event( (string) ( $c['event'] ?? '' ) );
			/* translators: 1: event title, 2: contest number, 3: contest title */
			$who  = sprintf( __( '%1$s, contest %2$d (%3$s)', 'fishotel-misc-plugin' ), $ev ? (string) $ev['title'] : '', (int) ( $c['n'] ?? 0 ), (string) ( $c['title'] ?? '' ) );
			$in   = Contest_Store::read( Contest_Store::IN . $cid );
			$b    = Window::bounds( $c );
			$from = $b && Window::EVER !== $b['from'] ? Window::shown( $b['from'] ) : '';
			if ( is_array( $in ) && ! empty( $in['auto_closed_at'] ) ) {
				/* translators: 1: who, 2: '9:00 PM CST on 01-07-31' */
				$lines[] = sprintf( __( 'Closed by %1$s at %2$s; its standings are kept. Reopen and Close work as usual.', 'fishotel-misc-plugin' ), $who, self::when_words( $closes ) );
			} elseif ( Clock::now() < $closes ) {
				/* translators: 1: who, 2: '9:00 PM CST on 01-07-31' */
				$line = sprintf( __( '%1$s closes this game by itself at %2$s.', 'fishotel-misc-plugin' ), $who, self::when_words( $closes ) );
				if ( '' !== $from ) {
					/* translators: %s: the first time counted */
					$line .= ' ' . sprintf( __( 'Only rounds played from %s count for it.', 'fishotel-misc-plugin' ), $from );
				}
				$lines[] = $line;
			} else {
				/* translators: %s: who */
				$lines[] = sprintf( __( '%s closes this game the next time anyone opens it.', 'fishotel-misc-plugin' ), $who );
			}
		}
		return trim( trim( (string) $note ) . ' ' . implode( ' ', $lines ) );
	}

	/** @inheritDoc */
	public function is_locked( array $state ) {
		if ( ! empty( $state['input']['auto_closed_at'] ) ) {
			return __( 'The game closed for this contest and its standings are kept, so this can no longer change.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * The confirm radio's lines: '1. Name — 900 points, 01-06-31 2:00 PM CST'.
	 *
	 * @param array $standings The kept standings.
	 * @return array<int, string>
	 */
	private static function pick_options( array $standings ) {
		$out = array();
		foreach ( array_values( $standings ) as $i => $r ) {
			$when      = Window::shown( (string) ( $r['at'] ?? '' ) );
			$out[ $i ] = sprintf( '%1$d. %2$s — %3$s', $i + 1, (string) ( $r['name'] ?? '' ), self::points( $r['score'] ?? 0 ) ) . ( '' !== $when ? ', ' . $when : '' );
		}
		return $out;
	}

	/**
	 * '900 points'.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	private static function points( $score ) {
		/* translators: %s: a score */
		return sprintf( _n( '%s point', '%s points', (int) $score, 'fishotel-misc-plugin' ), number_format( (int) $score ) );
	}

	/** @inheritDoc */
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		$phase = (string) ( $state['phase'] ?? '' );
		$in    = is_array( $state['input'] ?? null ) ? $state['input'] : array();
		$game  = self::game_of( $c );
		if ( ! empty( $state['record'] ) ) {
			if ( null === Record::next_candidate( $state['record'] ) ) {
				return array();
			}
			return array(
				array(
					'do'      => 'pick_another',
					'label'   => __( 'Pick another winner', 'fishotel-misc-plugin' ),
					'fields'  => array(
						'reason' => array(
							'label' => __( 'Why the winner is set aside (shown on the page)', 'fishotel-misc-plugin' ),
							'type'  => 'text',
						),
					),
					'confirm' => __( 'Set the winner aside and make the next line of the standings the winner? Both stay on the record for good.', 'fishotel-misc-plugin' ),
				),
			);
		}
		$out = array();
		if ( in_array( $phase, array( 'upcoming', 'open' ), true ) && empty( $in['auto_closed_at'] ) && '' !== $game ) {
			$b      = Window::bounds( $c );
			$before = $b ? Window::before_count( $game, $b['from'] ) : 0;
			if ( $before > 0 ) {
				$since = max( 0, Window::all_count( $game ) - $before );
				if ( $since > 0 ) {
					/* translators: 1: all the scores, 2: the scores of the contest */
					$ask = sprintf( __( 'Clear all %1$s scores of the game, including %2$s played since the contest opened? They are kept in the archive.', 'fishotel-misc-plugin' ), number_format( $before + $since ), number_format( $since ) );
				} else {
					/* translators: %s: how many */
					$ask = sprintf( _n( 'Clear %s score from before the contest? It is kept in the archive.', 'Clear %s scores from before the contest? They are kept in the archive.', $before, 'fishotel-misc-plugin' ), number_format( $before ) );
				}
				$out[] = array(
					'do'      => 'start_fresh',
					'label'   => __( 'Start fresh (clear the scores from before the contest)', 'fishotel-misc-plugin' ),
					'confirm' => $ask,
				);
			}
		}
		if ( 'closed' === $phase ) {
			$standings = is_array( $in['standings'] ?? null ) ? array_values( $in['standings'] ) : array();
			if ( empty( $in['auto_closed_at'] ) ) {
				$out[] = array(
					'do'      => 'close_now',
					'label'   => __( 'Close the game now and keep its standings', 'fishotel-misc-plugin' ),
					'confirm' => __( 'The contest\'s closing time has passed. Close the game now and keep the standings of the contest\'s rounds?', 'fishotel-misc-plugin' ),
					'primary' => true,
				);
			} elseif ( $standings ) {
				$out[] = array(
					'do'      => 'confirm',
					'label'   => __( 'Confirm the winner', 'fishotel-misc-plugin' ),
					'fields'  => array(
						'pick'   => array(
							'label'   => __( 'The winner (the top line, unless the forum screenshot says otherwise)', 'fishotel-misc-plugin' ),
							'type'    => 'radio',
							'options' => self::pick_options( $standings ),
							'default' => '0',
						),
						'reason' => array(
							'label' => __( 'Why not the top line (needed only when you pick another line; shown on the page)', 'fishotel-misc-plugin' ),
							'type'  => 'text',
						),
					),
					'confirm' => __( 'Record the line you picked as the winner? A recorded result is kept for good and shown at once.', 'fishotel-misc-plugin' ),
					'primary' => true,
				);
			}
		}
		return $out;
	}

	/** @inheritDoc */
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		$phase = (string) ( $state['phase'] ?? '' );
		$in    = is_array( $state['input'] ?? null ) ? $state['input'] : array();
		$game  = self::game_of( $c );
		$at    = Clock::utc( $ctx->now );
		switch ( (string) $do ) {
			case 'auto_close':
			case 'close_now':
				if ( 'auto_close' === $do && 'core' !== $ctx->source ) {
					return array( 'error' => __( 'Only the site closes the game by itself, at the contest\'s closing time.', 'fishotel-misc-plugin' ) );
				}
				if ( ! empty( $state['record'] ) ) {
					return array( 'error' => __( 'This contest already has a result.', 'fishotel-misc-plugin' ) );
				}
				if ( ! empty( $in['auto_closed_at'] ) ) {
					return array( 'error' => __( 'The game was already closed for this contest; its standings are kept.', 'fishotel-misc-plugin' ) );
				}
				if ( '' === $game ) {
					return array( 'error' => __( 'Choose the game first.', 'fishotel-misc-plugin' ) );
				}
				$b      = Window::bounds( $c );
				$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
				if ( ! $b || ! $closes ) {
					return array( 'error' => __( 'The contest\'s closing time cannot be read. Correct it first.', 'fishotel-misc-plugin' ) );
				}
				if ( $ctx->now < $closes ) {
					return array( 'error' => __( 'The contest has not closed yet.', 'fishotel-misc-plugin' ) );
				}
				Store::close_game( $game );
				$all                  = Window::standings( $game, $b['from'], $b['to'], 0 );
				$in['auto_closed_at'] = $at;
				$in['standings']      = array_slice( $all, 0, Window::TOP );
				$in['window']         = $b;
				$in['counts']         = array(
					'people'  => count( $all ),
					'entries' => Window::rounds( $game, $b['from'], $b['to'] ),
				);
				return array(
					'input'  => $in,
					'notice' => __( 'The game is closed and the standings of the contest\'s rounds are kept.', 'fishotel-misc-plugin' ),
				);

			case 'start_fresh':
				if ( ! empty( $state['record'] ) || ! empty( $in['auto_closed_at'] ) || ! in_array( $phase, array( 'upcoming', 'open' ), true ) ) {
					return array( 'error' => __( 'Start fresh is only for before the contest closes.', 'fishotel-misc-plugin' ) );
				}
				$b = '' !== $game ? Window::bounds( $c ) : null;
				if ( ! $b || Window::before_count( $game, $b['from'] ) < 1 ) {
					return array( 'error' => __( 'There are no scores from before the contest to clear.', 'fishotel-misc-plugin' ) );
				}
				$cleared = Window::all_count( $game );
				Store::start_over_game( $game );
				$data                  = is_array( $in['data'] ?? null ) ? $in['data'] : array();
				$data['fresh_at']      = $at;
				$data['fresh_cleared'] = $cleared;
				$in['data']            = $data;
				return array(
					'input'  => $in,
					/* translators: %s: how many */
					'notice' => sprintf( __( 'Cleared %s scores; their standings are kept in the archive.', 'fishotel-misc-plugin' ), number_format( $cleared ) ),
				);

			case 'confirm':
				if ( 'screen' !== $ctx->source ) {
					return array( 'error' => __( 'Only the shop confirms the winner; the site does not do it by itself.', 'fishotel-misc-plugin' ) );
				}
				if ( ! empty( $state['record'] ) ) {
					return array( 'error' => __( 'This contest already has a result. To change the winner, use Pick another winner.', 'fishotel-misc-plugin' ) );
				}
				if ( 'closed' !== $phase || empty( $in['auto_closed_at'] ) ) {
					return array( 'error' => __( 'The game has not closed for this contest yet, so there are no standings to confirm.', 'fishotel-misc-plugin' ) );
				}
				$standings = is_array( $in['standings'] ?? null ) ? array_values( $in['standings'] ) : array();
				if ( ! $standings ) {
					return array( 'error' => __( 'Nobody played inside the contest\'s time, so there is no winner to confirm.', 'fishotel-misc-plugin' ) );
				}
				$pick = isset( $input['pick'] ) && is_scalar( $input['pick'] ) ? trim( (string) $input['pick'] ) : '0';
				if ( 1 !== preg_match( '/^\d{1,3}$/', $pick ) || ! isset( $standings[ (int) $pick ] ) ) {
					return array( 'error' => __( 'Pick a line of the standings.', 'fishotel-misc-plugin' ) );
				}
				$pick   = (int) $pick;
				$reason = Wheel::clean_text( $input['reason'] ?? '', self::TEXT_MAX );
				if ( $pick > 0 && '' === $reason ) {
					return array( 'error' => __( 'Say why the top line is not the winner. The reason is shown on the page.', 'fishotel-misc-plugin' ) );
				}
				$ranked = array();
				$top    = array();
				foreach ( $standings as $r ) {
					$row      = array(
						'name'  => (string) ( $r['name'] ?? '' ),
						'score' => (int) ( $r['score'] ?? 0 ),
						'at'    => (string) ( $r['at'] ?? '' ),
					);
					$top[]    = $row;
					$ranked[] = array(
						'name' => $row['name'],
						'note' => self::points( $row['score'] ),
					);
				}
				$win    = is_array( $in['window'] ?? null ) ? $in['window'] : array();
				$counts = is_array( $in['counts'] ?? null ) ? $in['counts'] : array();
				$how    = trim( (string) ( $c['settings']['how'] ?? '' ) );
				$proof  = array(
					'method'      => 'score',
					'game'        => $game,
					'how'         => '' !== $how ? $how : self::HOW_DEFAULT,
					'window_from' => (string) ( $win['from'] ?? '' ),
					'window_to'   => (string) ( $win['to'] ?? '' ),
					'top'         => $top,
				);
				$record = Record::make(
					(string) $c['id'],
					$this->id(),
					$ranked,
					$proof,
					array(
						'people'  => (int) ( $counts['people'] ?? count( $top ) ),
						'entries' => (int) ( $counts['entries'] ?? 0 ),
					),
					$at,
					$ctx->who
				);
				// A line below the top: each line above it stays on the record, set aside with the reason.
				for ( $i = 0; $i < $pick; $i++ ) {
					$r = Record::set_aside( $record, $reason, $at, $ctx->who );
					if ( '' !== $r['error'] ) {
						return array( 'error' => $r['error'] );
					}
					$record = $r['record'];
				}
				return array(
					'record' => $record,
					/* translators: %s: the winner's name */
					'notice' => sprintf( __( 'Recorded %s as the winner.', 'fishotel-misc-plugin' ), $ranked[ $pick ]['name'] ),
				);

			case 'pick_another':
				if ( empty( $state['record'] ) || ! is_array( $state['record'] ) ) {
					return array( 'error' => __( 'There is no result yet. Confirm the winner first.', 'fishotel-misc-plugin' ) );
				}
				$reason = Wheel::clean_text( $input['reason'] ?? '', self::TEXT_MAX );
				if ( '' === $reason ) {
					return array( 'error' => __( 'Say why another winner is picked.', 'fishotel-misc-plugin' ) );
				}
				$was = Record::current_winners( $state['record'] );
				$r   = Record::set_aside( $state['record'], $reason, $at, $ctx->who );
				if ( '' !== $r['error'] ) {
					return array( 'error' => $r['error'] );
				}
				return array(
					'record_update' => $r['record'],
					/* translators: 1: the new winner, 2: the winner set aside */
					'notice'        => sprintf( __( '%1$s is now the winner; %2$s was set aside.', 'fishotel-misc-plugin' ), implode( ', ', Record::current_winners( $r['record'] ) ), implode( ', ', $was ) ),
				);
		}
		return array( 'error' => __( 'This contest cannot do that.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * The Play link, finished-by and first-counted sentences.
	 *
	 * @param array $c The contest.
	 * @return string[]
	 */
	private static function play_lines( array $c ) {
		$out  = array();
		$game = self::game_of( $c );
		if ( '' !== $game && null !== Catalog::get( $game ) && 'game' === Catalog::type( Catalog::get( $game ) ) && class_exists( Pages::class ) ) {
			$out[] = __( 'Play here:', 'fishotel-misc-plugin' ) . ' ' . Pages::play_url( $game );
		}
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		if ( $closes ) {
			/* translators: %s: '9:00 PM CST on 01-07-31' */
			$out[] = sprintf( __( 'Rounds must be finished by %s.', 'fishotel-misc-plugin' ), self::when_words( $closes ) );
		}
		$b = Window::bounds( $c );
		if ( $b && Window::EVER !== $b['from'] ) {
			/* translators: %s: the first time counted */
			$out[] = sprintf( __( 'Only rounds played from %s count.', 'fishotel-misc-plugin' ), Window::shown( $b['from'] ) );
		}
		return $out;
	}

	/** @inheritDoc */
	public function facts( array $c, array $state, $phase ) {
		$out = array();
		$how = trim( (string) ( $c['how_to_enter'] ?? '' ) );
		if ( in_array( $phase, array( 'upcoming', 'open' ), true ) ) {
			if ( '' !== $how ) {
				$out[] = $how;
			}
			return array_merge( $out, self::play_lines( $c ) );
		}
		$b = Window::bounds( $c );
		if ( $b ) {
			$out[] = Window::EVER !== $b['from']
				/* translators: 1: first time counted, 2: last time counted */
				? sprintf( __( 'Only rounds played from %1$s to %2$s count.', 'fishotel-misc-plugin' ), Window::shown( $b['from'] ), Window::shown( $b['to'] ) )
				/* translators: %s: last time counted */
				: sprintf( __( 'Only rounds played up to %s count.', 'fishotel-misc-plugin' ), Window::shown( $b['to'] ) );
		}
		$ann = Clock::at( (string) ( $c['announce_on'] ?? '' ) );
		if ( 'decided' !== $phase && empty( $state['record'] ) && $ann ) {
			/* translators: %s: the day, in words */
			$out[] = sprintf( __( 'Winner announced %s.', 'fishotel-misc-plugin' ), $ann->format( 'l, F j' ) );
		}
		return $out;
	}

	/**
	 * The default record (winner, label, lines with their reasons), then
	 * the window, how many played, the how line and the kept standings.
	 * Every text escaped once.
	 *
	 * @param array $c    The contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view ) {
		$html = parent::record_html( $c, $view );
		if ( '' === $html ) {
			return '';
		}
		$res   = (array) $view['result'];
		$proof = is_array( $res['proof'] ?? null ) ? $res['proof'] : array();
		$extra = '';
		$from  = Window::shown( (string) ( $proof['window_from'] ?? '' ) );
		$to    = Window::shown( (string) ( $proof['window_to'] ?? '' ) );
		if ( '' !== $to ) {
			$extra .= '<p class="fhe-record__proof">' . esc_html(
				'' !== $from
					/* translators: 1: first time counted, 2: last time counted */
					? sprintf( __( 'Only rounds played from %1$s to %2$s counted.', 'fishotel-misc-plugin' ), $from, $to )
					/* translators: %s: last time counted */
					: sprintf( __( 'Only rounds played up to %s counted.', 'fishotel-misc-plugin' ), $to )
			) . '</p>';
		}
		$counts = is_array( $res['counts'] ?? null ) ? $res['counts'] : array();
		if ( ! empty( $counts['people'] ) ) {
			/* translators: 1: players, 2: rounds */
			$extra .= '<p class="fhe-record__proof">' . esc_html( sprintf( __( '%1$s players played %2$s rounds in that time.', 'fishotel-misc-plugin' ), number_format( (int) $counts['people'] ), number_format( (int) ( $counts['entries'] ?? 0 ) ) ) ) . '</p>';
		}
		$how = trim( (string) ( is_scalar( $proof['how'] ?? null ) ? $proof['how'] : '' ) );
		if ( '' !== $how ) {
			$extra .= '<p class="fhe-record__proof">' . esc_html__( 'How the winner was checked:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $how ) . '</p>';
		}
		$top = is_array( $proof['top'] ?? null ) ? $proof['top'] : array();
		$rows = '';
		foreach ( array_values( $top ) as $i => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$rows .= '<tr class="fhe-game__row"><td>' . (int) ( $i + 1 ) . '</td><td>' . esc_html( (string) ( $r['name'] ?? '' ) ) . '</td><td>' . esc_html( number_format( (int) ( $r['score'] ?? 0 ) ) ) . '</td><td>' . esc_html( Window::shown( (string) ( $r['at'] ?? '' ) ) ) . '</td></tr>';
		}
		if ( '' !== $rows ) {
			$extra .= '<div class="fhe-game__scroll" style="overflow-x:auto"><table class="fhe-game__top"><caption>' . esc_html__( 'The standings when the game closed', 'fishotel-misc-plugin' ) . '</caption><thead><tr><th scope="col">#</th><th scope="col">' . esc_html__( 'Player', 'fishotel-misc-plugin' ) . '</th><th scope="col">' . esc_html__( 'Best score', 'fishotel-misc-plugin' ) . '</th><th scope="col">' . esc_html__( 'Played (shop time)', 'fishotel-misc-plugin' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
		}
		if ( '' === $extra ) {
			return $html;
		}
		// The parent's markup ends with its closing </div>: the rest goes inside it.
		return substr( $html, 0, -6 ) . $extra . '</div>';
	}

	/** @inheritDoc */
	public function label_for( array $record ) {
		return __( 'Top score, confirmed by the shop', 'fishotel-misc-plugin' );
	}

	/**
	 * Opening: title and prize, how to enter, the Play link, the closing
	 * rule, the page link. Result: title and prize, the winner with the
	 * score, anyone set aside and why, the top five, the window, the link.
	 *
	 * @param array  $c    The contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when ) {
		$vc    = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
		$title = (string) ( $vc['title'] ?? ( $c['title'] ?? '' ) );
		$prize = (string) ( $vc['prize'] ?? ( $c['prize'] ?? '' ) );
		$lines = array( '' !== $prize ? $title . ' — ' . $prize : $title );
		$r     = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( 'result' !== $when || ! $r ) {
			$how = (string) ( $vc['how_to_enter'] ?? ( $c['how_to_enter'] ?? '' ) );
			if ( '' !== trim( $how ) ) {
				$lines[] = $how;
			}
			$lines   = array_merge( $lines, self::play_lines( $c ) );
			$lines[] = (string) ( $urls['contest'] ?? '' );
			return implode( "\n", array_filter( $lines, 'strlen' ) );
		}
		$notes = array();
		foreach ( (array) ( $r['ranked'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ! isset( $notes[ (string) ( $row['name'] ?? '' ) ] ) ) {
				$notes[ (string) ( $row['name'] ?? '' ) ] = (string) ( $row['note'] ?? '' );
			}
		}
		foreach ( (array) ( $r['winners'] ?? array() ) as $w ) {
			$note    = $notes[ (string) $w ] ?? '';
			$lines[] = __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . $w . ( '' !== $note ? ' (' . $note . ')' : '' );
		}
		foreach ( (array) ( $r['lines'] ?? array() ) as $l ) {
			if ( is_array( $l ) && '' !== trim( (string) ( $l['reason'] ?? '' ) ) ) {
				/* translators: 1: a name, 2: the reason */
				$lines[] = sprintf( __( 'Set aside: %1$s (%2$s)', 'fishotel-misc-plugin' ), (string) $l['name'], (string) $l['reason'] );
			}
		}
		$proof = is_array( $r['proof'] ?? null ) ? $r['proof'] : array();
		$top   = is_array( $proof['top'] ?? null ) ? array_slice( array_values( $proof['top'] ), 0, 5 ) : array();
		if ( $top ) {
			$lines[] = __( 'Top 5:', 'fishotel-misc-plugin' );
			foreach ( $top as $i => $row ) {
				if ( is_array( $row ) ) {
					$lines[] = ( $i + 1 ) . '. ' . (string) ( $row['name'] ?? '' ) . ' — ' . self::points( $row['score'] ?? 0 );
				}
			}
		}
		$from = Window::shown( (string) ( $proof['window_from'] ?? '' ) );
		$to   = Window::shown( (string) ( $proof['window_to'] ?? '' ) );
		if ( '' !== $from && '' !== $to ) {
			/* translators: 1: first time counted, 2: last time counted */
			$lines[] = sprintf( __( 'Only rounds played from %1$s to %2$s counted.', 'fishotel-misc-plugin' ), $from, $to );
		}
		$how = is_scalar( $proof['how'] ?? null ) ? trim( (string) $proof['how'] ) : '';
		if ( '' !== $how ) {
			$lines[] = __( 'How the winner was checked:', 'fishotel-misc-plugin' ) . ' ' . $how;
		}
		$lines[] = (string) ( $urls['contest'] ?? '' );
		return implode( "\n", array_filter( $lines, 'strlen' ) );
	}
}

return new Kind();
