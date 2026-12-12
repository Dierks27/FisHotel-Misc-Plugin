<?php
/**
 * The pure rules of a seeded drawing (ARCHITECTURE §3.2). No database, no
 * hooks, and no copy of the draw: the order is worked out only by
 * lottery-draw/js/draw.js in a browser. PHP fixes what decides the result
 * (the seed, the draw name, the list) before the result exists, and then
 * accepts only an order that is a real rearrangement of exactly those
 * tickets, checking exact strings and positions. Who counts as the same
 * person (capitals, accents typed two ways, odd spaces) is left to the
 * browser; every visitor's page runs the draw again and says so loudly on
 * any difference.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Drawing;

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Record;

defined( 'ABSPATH' ) || exit;

/**
 * Class Seeded
 */
final class Seeded {

	/**
	 * The characters of a seed the site makes: no O / 0, no I / 1, as Draw
	 * Check's newSeed() (a seed read off a forum post cannot be mistyped).
	 *
	 * @var string
	 */
	const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * The one rule that turns seed pieces into the seed, stated on the record.
	 *
	 * @var string
	 */
	const JOIN_RULE = 'Each piece as given, with spaces at its ends removed, joined in the listed order with a dash.';

	/** Most lines a list may have (as Draw Check). */
	const MAX_LINES = 5000;

	/** Most tickets a list may add up to (as Draw Check). */
	const MAX_TICKETS = 10000;

	/** Longest finished seed. */
	const MAX_SEED = 200;

	/**
	 * The seed the site makes at Draw: FH-<shop date>-<5 characters>.
	 *
	 * @param \DateTimeImmutable $now Now.
	 * @param callable           $rng callable( 0, 31 ): int (random_int on the site).
	 * @return string
	 */
	public static function site_seed( \DateTimeImmutable $now, callable $rng ) {
		$block = '';
		for ( $i = 0; $i < 5; $i++ ) {
			$block .= self::ALPHABET[ (int) call_user_func( $rng, 0, 31 ) & 31 ];
		}
		return 'FH-' . $now->setTimezone( Clock::zone() )->format( 'Y-m-d' ) . '-' . $block;
	}

	/**
	 * The seed from its pieces: each trimmed, joined with a dash, in order.
	 *
	 * @param array $pieces [ { from, gave } ] or bare strings.
	 * @return string
	 */
	public static function join_pieces( array $pieces ) {
		$out = array();
		foreach ( $pieces as $p ) {
			$out[] = trim( is_array( $p ) ? (string) ( $p['gave'] ?? '' ) : (string) $p );
		}
		return implode( '-', $out );
	}

	/**
	 * Read the pieces box: one row per piece, "who gave it | what they gave";
	 * "| what they gave" is a piece with no name; a row without "|" is
	 * refused (it would put the giver's name into the seed); blank rows are
	 * skipped; only the first "|" splits.
	 *
	 * @param string $text The box.
	 * @return array{pieces: array, problems: string[]}
	 */
	public static function read_pieces( $text ) {
		$pieces   = array();
		$problems = array();
		$row      = 0;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$row++;
			$at = strpos( $line, '|' );
			if ( false === $at ) {
				/* translators: 1: row number, 2: the row */
				$problems[] = sprintf( __( 'Row %1$d of the seed pieces, %2$s, has no "|". Write each row as who gave it | what they gave, like GobyGal | K7Q2 (or | K7Q2 for a piece with no name).', 'fishotel-misc-plugin' ), $row, self::quote( $line ) );
				continue;
			}
			$from = sanitize_text_field( substr( $line, 0, $at ) );
			$gave = trim( substr( $line, $at + 1 ) );
			if ( '' === $gave ) {
				/* translators: %d: row number */
				$problems[] = sprintf( __( 'Row %d of the seed pieces has nothing after the "|". Type what that member gave, or remove the row.', 'fishotel-misc-plugin' ), $row );
				continue;
			}
			$pieces[] = array(
				'from' => $from,
				'gave' => $gave,
			);
		}
		return array(
			'pieces'   => $pieces,
			'problems' => $problems,
		);
	}

	/**
	 * The pieces as the box shows them.
	 *
	 * @param array $pieces [ { from, gave } ].
	 * @return string
	 */
	public static function pieces_text( array $pieces ) {
		$rows = array();
		foreach ( $pieces as $p ) {
			$from   = is_array( $p ) ? (string) ( $p['from'] ?? '' ) : '';
			$gave   = is_array( $p ) ? (string) ( $p['gave'] ?? '' ) : (string) $p;
			$rows[] = '' === $from ? '| ' . $gave : $from . ' | ' . $gave;
		}
		return implode( "\n", $rows );
	}

	/**
	 * The list read exactly as the Lottery Draw admin screen reads it
	 * (Store::parse_entrants(), twinned with draw-check.js by
	 * lottery-draw/tests/entry-lists.json).
	 *
	 * @param string $text The list.
	 * @return array<int, array{name: string, want: int}>
	 */
	public static function entrants( $text ) {
		if ( ! class_exists( '\FisHotel\Misc\Sections\Lottery_Draw\Store' ) ) {
			require_once dirname( __DIR__, 3 ) . '/lottery-draw/class-store.php';
		}
		return \FisHotel\Misc\Sections\Lottery_Draw\Store::parse_entrants( (string) $text );
	}

	/**
	 * The tickets: each name repeated by its tickets, in order.
	 *
	 * @param array $entrants [ { name, want } ].
	 * @return string[]
	 */
	public static function tickets( array $entrants ) {
		$out = array();
		foreach ( $entrants as $e ) {
			$want = max( 0, (int) ( $e['want'] ?? 0 ) );
			for ( $i = 0; $i < $want; $i++ ) {
				$out[] = (string) $e['name'];
			}
		}
		return $out;
	}

	/**
	 * 5000 → "5,000".
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function num( $n ) {
		return number_format( (int) $n );
	}

	/**
	 * The lines of a list and, for each entrant (by the list's own merge
	 * key), the first line it is on.
	 *
	 * @param string $text The list.
	 * @return array{lines: string[], first: array<string, int>}
	 */
	private static function lines_of( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$first = array();
		foreach ( $lines as $i => $line ) {
			foreach ( self::entrants( $line ) as $e ) {
				$key = self::key( $e['name'] );
				if ( ! isset( $first[ $key ] ) ) {
					$first[ $key ] = $i + 1;
				}
			}
		}
		return array(
			'lines' => $lines,
			'first' => $first,
		);
	}

	/**
	 * The list's own merge key (Store::normalize_entrants()): it decides
	 * tickets, never who may win.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function key( $name ) {
		$name = trim( (string) $name );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * A line as quoted in a sentence (cut when long).
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function quote( $line ) {
		$line = trim( (string) $line );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $line, 'UTF-8' ) > 40 ) {
			$line = mb_substr( $line, 0, 40, 'UTF-8' ) . '…';
		}
		return '“' . $line . '”';
	}

	/**
	 * Every reason the list cannot be drawn, each naming its line. Runs at
	 * Save and again at Draw, before anything is written.
	 *
	 * @param string $entries_text         The list as pasted.
	 * @param array  $entrants             self::entrants( $entries_text ).
	 * @param int    $max_tickets          Most tickets per person (0 = no limit).
	 * @param string $browser_tickets_json The tickets the browser read (JSON), '' when not sent.
	 * @return string[]
	 */
	public static function pre_commit_problems( $entries_text, array $entrants, $max_tickets, $browser_tickets_json ) {
		$out   = array();
		$read  = self::lines_of( $entries_text );
		$lines = $read['lines'];
		if ( count( $lines ) > self::MAX_LINES ) {
			/* translators: 1: lines, 2: most lines */
			$out[] = sprintf( __( 'The list has %1$s lines; a drawing takes at most %2$s.', 'fishotel-misc-plugin' ), self::num( count( $lines ) ), self::num( self::MAX_LINES ) );
			return $out;
		}
		foreach ( $lines as $i => $line ) {
			$t = trim( $line );
			if ( preg_match( '/[^\s@]+@[^\s@]+\.[^\s@]+/u', $t ) ) {
				/* translators: 1: line number, 2: the line */
				$out[] = sprintf( __( 'Line %1$d %2$s looks like an e-mail address. The list is shown to everyone once it is drawn, and kept for good; write the forum name instead.', 'fishotel-misc-plugin' ), $i + 1, self::quote( $line ) );
			}
			if ( preg_match( '/,\s*\d+$/u', $t ) || preg_match( '/\t\s*\d+$/u', rtrim( $line ) ) ) {
				$name = trim( preg_replace( '/(,|\t)\s*\d+$/u', '', $t ) );
				preg_match( '/(\d+)$/', $t, $m );
				/* translators: 1: line number, 2: the line, 3: example */
				$out[] = sprintf( __( 'Line %1$d %2$s: a number after a comma or a tab is read as part of the name. Write two tickets as %3$s.', 'fishotel-misc-plugin' ), $i + 1, self::quote( $line ), $name . ' x' . $m[1] );
			}
		}
		$tickets = self::tickets( $entrants );
		$people  = 0;
		foreach ( $entrants as $e ) {
			if ( (int) $e['want'] > 0 ) {
				$people++;
			}
			$max = (int) $max_tickets;
			if ( $max > 0 && (int) $e['want'] > $max ) {
				$n = $read['first'][ self::key( $e['name'] ) ] ?? 0;
				/* translators: 1: line number, 2: the line, 3: name, 4: tickets, 5: most */
				$out[] = sprintf( __( 'Line %1$d %2$s: %3$s has %4$d tickets; most tickets per person is %5$d.', 'fishotel-misc-plugin' ), $n, self::quote( $lines[ max( 0, $n - 1 ) ] ?? '' ), $e['name'], (int) $e['want'], $max );
			}
		}
		if ( count( $tickets ) > self::MAX_TICKETS ) {
			/* translators: 1: tickets, 2: most */
			$out[] = sprintf( __( 'The list adds up to %1$s tickets; a drawing takes at most %2$s.', 'fishotel-misc-plugin' ), self::num( count( $tickets ) ), self::num( self::MAX_TICKETS ) );
		}
		if ( $people < 2 ) {
			$out[] = __( 'A drawing needs at least 2 people on the list.', 'fishotel-misc-plugin' );
		}
		if ( '' !== (string) $browser_tickets_json ) {
			$b  = json_decode( (string) $browser_tickets_json, true );
			$ok = is_array( $b ) && array_values( $b ) === $b && array() === array_filter(
				$b,
				function ( $v ) {
					return ! is_string( $v );
				}
			);
			if ( ! $ok ) {
				$out[] = __( 'Your browser sent a list this site could not read; nothing was saved. Reload the page and try again.', 'fishotel-misc-plugin' );
			} elseif ( $b !== $tickets ) {
				$at = 0;
				while ( $at < count( $b ) && $at < count( $tickets ) && $b[ $at ] === $tickets[ $at ] ) {
					$at++;
				}
				// Ticket $at → its entrant → the first line of that entrant.
				$line = 0;
				$sum  = 0;
				foreach ( $entrants as $e ) {
					$sum += max( 0, (int) $e['want'] );
					if ( $at < $sum ) {
						$line = $read['first'][ self::key( $e['name'] ) ] ?? 0;
						break;
					}
				}
				$out[] = $line
					/* translators: %d: line number */
					? sprintf( __( 'Line %d reads differently in your browser; nothing was saved. Reload the page and try again.', 'fishotel-misc-plugin' ), $line )
					: __( 'The list reads differently in your browser; nothing was saved. Reload the page and try again.', 'fishotel-misc-plugin' );
			}
		}
		return $out;
	}

	/**
	 * Why Draw cannot use the owner's seed setting: '' or the sentence.
	 *
	 * @param array $settings The contest's settings.
	 * @return string
	 */
	public static function seed_problem( array $settings ) {
		$from = (string) ( $settings['seed_from'] ?? 'site' );
		if ( 'pieces' === $from && '' === (string) ( $settings['seed'] ?? '' ) ) {
			return __( 'The seed pieces are empty. Add them under "Use my own seed", or choose "Let the site make it when I press Draw".', 'fishotel-misc-plugin' );
		}
		if ( 'typed' === $from && '' === (string) ( $settings['seed'] ?? '' ) ) {
			return __( 'No seed is typed. Type it under "Use my own seed", or choose "Let the site make it when I press Draw".', 'fishotel-misc-plugin' );
		}
		return self::site_conflict( $settings );
	}

	/**
	 * Why "the site makes it" cannot be used with these settings: '' or the
	 * sentence. With the site's seed chosen, filled seed pieces or a typed
	 * seed would be dropped without a word while the record says "Made by
	 * the site at the draw" beside the owner's own "how the seed was made"
	 * line, so it is refused at Save and again at Draw. (A how line or a
	 * forum link alone is the owner's own words about a site-made seed and
	 * is shown as typed.)
	 *
	 * @param array $s Settings (seed_from, pieces, typed_seed).
	 * @return string
	 */
	public static function site_conflict( array $s ) {
		if ( 'site' !== (string) ( $s['seed_from'] ?? 'site' ) && '' !== (string) ( $s['seed_from'] ?? 'site' ) ) {
			return '';
		}
		$filled = array();
		foreach ( array(
			'pieces'     => __( 'the seed pieces box', 'fishotel-misc-plugin' ),
			'typed_seed' => __( 'the typed seed box', 'fishotel-misc-plugin' ),
		) as $key => $words ) {
			if ( '' !== trim( is_scalar( $s[ $key ] ?? '' ) ? (string) ( $s[ $key ] ?? '' ) : '' ) ) {
				$filled[] = $words;
			}
		}
		if ( ! $filled ) {
			return '';
		}
		$last = array_pop( $filled );
		$list = $filled ? implode( ', ', $filled ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last : $last;
		/* translators: %s: the filled boxes */
		return sprintf( _n( '"Let the site make it when I press Draw" is chosen, but under "Use my own seed" %s is filled in. It would not be used, and the record would say the site made the seed. Choose "Seed pieces from members" or "One seed I type", or empty that box.', '"Let the site make it when I press Draw" is chosen, but under "Use my own seed" %s are filled in. They would not be used, and the record would say the site made the seed. Choose "Seed pieces from members" or "One seed I type", or empty those boxes.', count( $filled ) + 1, 'fishotel-misc-plugin' ), $list );
	}

	/**
	 * The old wheel's way of giving tickets, "Bob, 2", written the way this
	 * list reads it, "Bob x2" (the Draw Check page reads only the second).
	 * Only a line that ends in a comma and a whole number, with a name before
	 * it, changes; every other line stays exactly as typed.
	 *
	 * @param string $text The list as pasted.
	 * @return array{text: string, changed: array<int, array{line: int, was: string, now: string}>}
	 */
	public static function old_wheel_lines( $text ) {
		$lines   = preg_split( '/\r\n|\r|\n/', (string) $text );
		$changed = array();
		foreach ( $lines as $i => $line ) {
			if ( 1 === preg_match( '/^(.*?)\s*,\s*(\d+)$/u', trim( $line ), $m ) && '' !== trim( $m[1] ) ) {
				$now         = trim( $m[1] ) . ' x' . $m[2];
				$changed[]   = array(
					'line' => $i + 1,
					'was'  => trim( $line ),
					'now'  => $now,
				);
				$lines[ $i ] = $now;
			}
		}
		return array(
			'text'    => implode( "\n", $lines ),
			'changed' => $changed,
		);
	}

	/**
	 * The commit written once at Draw: everything that decides the result.
	 *
	 * @param array              $c        The contest (id, title).
	 * @param array              $settings The contest's settings (Kind::clean()).
	 * @param array              $input    The contest's input (entries_text, entries_saved_at).
	 * @param \DateTimeImmutable $now      Now.
	 * @param string             $who      Who pressed (never public).
	 * @param callable           $rng      Random whole numbers (only for the site's seed).
	 * @return array
	 */
	public static function make_commit( array $c, array $settings, array $input, \DateTimeImmutable $now, $who, callable $rng ) {
		$at   = Clock::utc( $now );
		$from = (string) ( $settings['seed_from'] ?? 'site' );
		if ( 'pieces' === $from ) {
			$pieces = array();
			foreach ( (array) ( $settings['seed_pieces'] ?? array() ) as $p ) {
				$pieces[] = array(
					'from' => (string) ( $p['from'] ?? '' ),
					'gave' => trim( (string) ( $p['gave'] ?? '' ) ),
				);
			}
			$seed   = self::join_pieces( $pieces );
			$set_at = (string) ( $settings['seed_set_at'] ?? '' );
		} elseif ( 'typed' === $from ) {
			$seed   = trim( (string) ( $settings['seed'] ?? ( $settings['typed_seed'] ?? '' ) ) );
			$pieces = array(
				array(
					'from' => '',
					'gave' => $seed,
				),
			);
			$set_at = (string) ( $settings['seed_set_at'] ?? '' );
		} else {
			$from   = 'site';
			$seed   = self::site_seed( $now, $rng );
			$pieces = array();
			$set_at = $at;
		}
		$text     = str_replace( array( "\r\n", "\r" ), "\n", (string) ( $input['entries_text'] ?? '' ) );
		$entrants = self::entrants( $text );
		$people   = 0;
		foreach ( $entrants as $e ) {
			$people += (int) $e['want'] > 0 ? 1 : 0;
		}
		return array(
			'contest'          => (string) ( $c['id'] ?? '' ),
			'seed'             => $seed,
			'seed_from'        => $from,
			'pieces'           => $pieces,
			'seed_how'         => (string) ( $settings['seed_how'] ?? '' ),
			'seed_link'        => (string) ( $settings['seed_link'] ?? '' ),
			'seed_set_at'      => $set_at,
			'draw_name'        => sanitize_text_field( (string) ( $c['title'] ?? '' ) ),
			'entries_text'     => $text,
			'tickets'          => self::tickets( $entrants ),
			'people'           => $people,
			'entries_saved_at' => (string) ( $input['entries_saved_at'] ?? '' ),
			'n'                => 1,
			'once'             => true,
			'started_at'       => $at,
			'who'              => (string) $who,
		);
	}

	/**
	 * Whether a value is a list of strings.
	 *
	 * @param mixed $a Value.
	 * @return bool
	 */
	private static function strings( $a ) {
		if ( ! is_array( $a ) || array_values( $a ) !== $a ) {
			return false;
		}
		foreach ( $a as $v ) {
			if ( ! is_string( $v ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The server's check of the order the browser sent back: '' or the
	 * sentence. (a) seed, draw name, n and list equal the commit exactly;
	 * (b) order is a rearrangement of the commit's tickets (the same names,
	 * as exact strings, the same number of times); (c) ranked has no exact
	 * duplicate, every name in it is in order, ranked[0] is order[0], and
	 * ranked follows the order of first appearance in order.
	 *
	 * @param array $commit  The commit.
	 * @param mixed $payload The decoded payload.
	 * @return string
	 */
	public static function check_finish( array $commit, $payload ) {
		$stale = __( 'The drawing in this page is not the one that was started (another seed, name or list). Nothing was saved; reload the page to finish it.', 'fishotel-misc-plugin' );
		if ( ! is_array( $payload ) || ! array_key_exists( 'order', $payload ) || ! array_key_exists( 'ranked', $payload ) ) {
			return __( 'The page did not send the drawing\'s result. Nothing was saved; reload the page to finish it.', 'fishotel-misc-plugin' );
		}
		foreach ( array(
			'seed'         => 'seed',
			'drawName'     => 'draw_name',
			'entries_text' => 'entries_text',
		) as $pk => $ck ) {
			if ( ! isset( $payload[ $pk ] ) || ! is_string( $payload[ $pk ] ) || (string) ( $commit[ $ck ] ?? '' ) !== $payload[ $pk ] ) {
				return $stale;
			}
		}
		if ( ! isset( $payload['n'] ) || ! is_int( $payload['n'] ) || (int) ( $commit['n'] ?? 1 ) !== $payload['n'] ) {
			return $stale;
		}
		$order  = $payload['order'];
		$ranked = $payload['ranked'];
		if ( ! self::strings( $order ) || ! self::strings( $ranked ) || ! $ranked ) {
			return __( 'The page sent a result in a shape this site cannot read. Nothing was saved; reload the page to finish it.', 'fishotel-misc-plugin' );
		}
		$a = $order;
		$b = array_map( 'strval', (array) ( $commit['tickets'] ?? array() ) );
		sort( $a, SORT_STRING );
		sort( $b, SORT_STRING );
		if ( $a !== $b ) {
			return __( 'The order sent back is not the tickets of this list. Nothing was saved.', 'fishotel-misc-plugin' );
		}
		$first = array();
		foreach ( $order as $i => $name ) {
			if ( ! isset( $first[ $name ] ) ) {
				$first[ $name ] = $i;
			}
		}
		$seen = array();
		$last = -1;
		foreach ( $ranked as $name ) {
			if ( isset( $seen[ $name ] ) ) {
				return __( 'A name is twice in the winners and waiting list. Nothing was saved.', 'fishotel-misc-plugin' );
			}
			$seen[ $name ] = true;
			if ( ! isset( $first[ $name ] ) ) {
				return __( 'A name in the winners and waiting list is not on the list of entries. Nothing was saved.', 'fishotel-misc-plugin' );
			}
			if ( $first[ $name ] <= $last ) {
				return __( 'The winners and waiting list are not in the drawn order. Nothing was saved.', 'fishotel-misc-plugin' );
			}
			$last = $first[ $name ];
		}
		if ( $ranked[0] !== $order[0] ) {
			return __( 'The winner is not the first ticket drawn. Nothing was saved.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * The record from a checked finish: ranked rows { name, note } (note
	 * "2 tickets" for a person with more than one ticket, the read-back's
	 * words, shown on the Lobby Board's key; '' otherwise), counts from the
	 * commit, and the proof copied from the commit without its ticket list
	 * and without who pressed.
	 *
	 * @param array    $commit The commit.
	 * @param string[] $ranked Names, best first (check_finish() passed).
	 * @param string   $at     UTC.
	 * @param string   $by     Who (never public).
	 * @return array
	 */
	public static function record_from( array $commit, array $ranked, $at, $by ) {
		$per = array();
		foreach ( (array) ( $commit['tickets'] ?? array() ) as $t ) {
			$t         = (string) $t;
			$per[ $t ] = ( $per[ $t ] ?? 0 ) + 1;
		}
		$rows = array();
		foreach ( $ranked as $name ) {
			$want   = (int) ( $per[ (string) $name ] ?? 1 );
			$rows[] = array(
				'name' => (string) $name,
				/* translators: %d: tickets */
				'note' => $want > 1 ? sprintf( __( '%d tickets', 'fishotel-misc-plugin' ), $want ) : '',
			);
		}
		$tickets = count( (array) ( $commit['tickets'] ?? array() ) );
		$proof   = array( 'method' => 'seeded' );
		foreach ( $commit as $k => $v ) {
			if ( in_array( $k, array( 'tickets', 'who', 'contest' ), true ) ) {
				continue;
			}
			$proof[ $k ] = $v;
		}
		$proof['tickets'] = $tickets;
		return Record::make(
			(string) ( $commit['contest'] ?? '' ),
			'drawing',
			$rows,
			$proof,
			array(
				'people'  => (int) ( $commit['people'] ?? 0 ),
				'entries' => $tickets,
			),
			$at,
			$by
		);
	}
}
