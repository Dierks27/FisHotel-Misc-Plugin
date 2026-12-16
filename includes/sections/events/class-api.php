<?php
/**
 * The REST routes, as the old plugin had them (fishotel-events/v1), with
 * the same guards:
 *
 *   GET  <slug>/board   the top 10, players, open — no IP, no date
 *   POST <slug>/start   a one-time token for one round (15 minutes), and
 *                       "left" (rounds this address may still start this
 *                       clock hour) and "wait" (whole minutes to the hour
 *                       mark, at least 1); ROUNDS_PER_HOUR (60) an hour
 *                       per internet connection, counted here (429 with
 *                       the minutes to wait)
 *   POST <slug>/submit  the token (used once), the round at least
 *                       min_secs long, a name of 2+ characters, a whole
 *                       score from 0 to max_score; refused while the
 *                       scores are closed. No count of its own: the token
 *                       is the allowance, counted at start, so a round
 *                       that was given one is never refused for the limit
 *   GET  <slug>/wheel   who can still win, the winner, the history
 *   POST <slug>/spin    the owner only (manage_options; the REST nonce)
 *   GET  contest/<cid>/view  a contest's public view (Core\View::build()),
 *                       never cached, 600 an hour per visitor; a contest of
 *                       an event that is not public is a 404 but for the owner
 *
 * The visitor's address (client_address()) is REMOTE_ADDR, or, when that
 * is a private / loopback / reserved address (the web server behind a
 * proxy of the host's own), the right-most public X-Forwarded-For entry.
 *
 * Added where there was a hole: the token is claimed by deleting it and
 * only the request whose delete succeeded may save (two posts of the same
 * round at once used to both pass); a spin holds a database lock, so a
 * double press cannot draw twice.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Api
 */
class Api {

	const NS = 'fishotel-events/v1';

	/**
	 * Rounds a game may start per internet connection in one clock hour.
	 * The owner chose 60 (0.46.36.1); it is counted when a round starts.
	 *
	 * @var int
	 */
	const ROUNDS_PER_HOUR = 60;

	/**
	 * How much of the end of an X-Forwarded-For header is read.
	 *
	 * @var int
	 */
	const FORWARDED_MAX_BYTES = 1000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	/**
	 * The five routes, and the contest view.
	 */
	public static function register() {
		$ev = '/(?P<event>[a-z0-9-]+)';
		register_rest_route( self::NS, $ev . '/board', array( 'methods' => 'GET', 'callback' => array( self::class, 'board' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, $ev . '/start', array( 'methods' => 'POST', 'callback' => array( self::class, 'start' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, $ev . '/submit', array( 'methods' => 'POST', 'callback' => array( self::class, 'submit' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, $ev . '/wheel', array( 'methods' => 'GET', 'callback' => array( self::class, 'wheel' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, $ev . '/spin', array( 'methods' => 'POST', 'callback' => array( self::class, 'spin' ), 'permission_callback' => array( self::class, 'can_spin' ) ) );
		register_rest_route( self::NS, '/contest/(?P<id>c\\d+)/view', array( 'methods' => 'GET', 'callback' => array( self::class, 'contest_view' ), 'permission_callback' => '__return_true' ) );
	}

	/**
	 * Only the owner spins.
	 *
	 * @return bool
	 */
	public static function can_spin() {
		return current_user_can( Events::CAP );
	}

	/**
	 * A response that is never cached.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 * @return \WP_REST_Response
	 */
	private static function fresh( $data, $status = 200 ) {
		$r = new \WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, max-age=0' );
		return $r;
	}

	/**
	 * An error.
	 *
	 * @param string $code   Code.
	 * @param string $msg    Message.
	 * @param int    $status Status.
	 * @return \WP_Error
	 */
	private static function err( $code, $msg, $status = 400 ) {
		return new \WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/**
	 * The event if it is a game.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	private static function game( $slug ) {
		$ev = Catalog::get( (string) $slug );
		return $ev && 'game' === Catalog::type( $ev ) ? $ev : null;
	}

	/**
	 * The visitor's address, hashed (never stored or shown plain).
	 *
	 * @return string
	 */
	public static function ip_hash() {
		return hash_hmac( 'sha256', self::client_address( $_SERVER ), wp_salt( 'auth' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * The visitor's address (pure): REMOTE_ADDR, unless it is a private,
	 * loopback, link-local or reserved address — the web server then sits
	 * behind a proxy of the host's own — and X-Forwarded-For holds a public
	 * address: then the right-most such entry (the one the host's proxy
	 * added). A public REMOTE_ADDR never reads the header: anyone can send
	 * one. Only the last FORWARDED_MAX_BYTES of the header are read, the
	 * entry the cut lands in dropped.
	 *
	 * @param array $server $_SERVER, or a test's.
	 * @return string
	 */
	public static function client_address( array $server ) {
		$remote = isset( $server['REMOTE_ADDR'] ) && is_scalar( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '';
		if ( 'proxy' !== self::address_kind( $remote ) || ! isset( $server['HTTP_X_FORWARDED_FOR'] ) || ! is_string( $server['HTTP_X_FORWARDED_FOR'] ) ) {
			return $remote;
		}
		$xff = $server['HTTP_X_FORWARDED_FOR'];
		if ( strlen( $xff ) > self::FORWARDED_MAX_BYTES ) {
			$xff = substr( $xff, -self::FORWARDED_MAX_BYTES );
			$cut = strpos( $xff, ',' );
			$xff = false === $cut ? '' : substr( $xff, $cut + 1 );
		}
		$parts = explode( ',', $xff );
		for ( $i = count( $parts ) - 1; $i >= 0; $i-- ) {
			$ip = trim( $parts[ $i ], " \t" );
			if ( 'public' === self::address_kind( $ip ) ) {
				return (string) inet_ntop( (string) inet_pton( $ip ) );
			}
		}
		return $remote;
	}

	/**
	 * 'public', 'proxy' (private, loopback, link-local, shared or
	 * reserved: an address a visitor never has) or '' (not an address).
	 * Written out rather than left to filter_var()'s range flags, whose
	 * lists differ between PHP versions; the documentation ranges
	 * (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32) count
	 * as public, as the tests use them for visitors.
	 *
	 * @param string $ip Text.
	 * @return string
	 */
	private static function address_kind( $ip ) {
		if ( '' === $ip || strlen( $ip ) > 45 || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$b = inet_pton( $ip );
		if ( false === $b ) {
			return '';
		}
		if ( 16 === strlen( $b ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $b, 0, 12 ) ) {
			$b = substr( $b, 12 ); // ::ffff:a.b.c.d is an IPv4 address.
		}
		if ( 4 === strlen( $b ) ) {
			$o = array_values( unpack( 'C4', $b ) );
			$proxy = 0 === $o[0] || 10 === $o[0] || 127 === $o[0] || $o[0] >= 224 // 0/8, 10/8, loopback, multicast, 240/4.
				|| ( 100 === $o[0] && $o[1] >= 64 && $o[1] <= 127 )   // 100.64/10, shared.
				|| ( 169 === $o[0] && 254 === $o[1] )                 // Link-local.
				|| ( 172 === $o[0] && $o[1] >= 16 && $o[1] <= 31 )    // 172.16/12.
				|| ( 192 === $o[0] && 168 === $o[1] )                 // 192.168/16.
				|| ( 192 === $o[0] && 0 === $o[1] && 0 === $o[2] );  // 192.0.0/24.
			return $proxy ? 'proxy' : 'public';
		}
		$h     = bin2hex( $b );
		$proxy = str_repeat( '0', 31 ) === substr( $h, 0, 31 )  // :: and ::1.
			|| 'fe8' === substr( $h, 0, 3 ) || 'fe9' === substr( $h, 0, 3 ) || 'fea' === substr( $h, 0, 3 ) || 'feb' === substr( $h, 0, 3 ) // fe80::/10.
			|| 'fc' === substr( $h, 0, 2 ) || 'fd' === substr( $h, 0, 2 )   // fc00::/7.
			|| 'ff' === substr( $h, 0, 2 );                                  // Multicast.
		return $proxy ? 'proxy' : 'public';
	}

	/**
	 * At most $max of one action per visitor in each clock hour: the count
	 * starts again on the hour, however long a page keeps asking (a count
	 * kept an hour from its last call would push its hour forward with
	 * every call; 0.46.36's rate_ok() did, and is gone).
	 *
	 * @param string $what Action.
	 * @param int    $max  Limit.
	 * @return bool
	 */
	public static function rate_ok_hourly( $what, $max ) {
		$k = self::hourly_key( $what, Core\Clock::now()->getTimestamp() );
		$n = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * The counter of one action for this visitor in the clock hour of $ts.
	 *
	 * @param string $what Action.
	 * @param int    $ts   Unix time.
	 * @return string
	 */
	private static function hourly_key( $what, $ts ) {
		return 'fhe_rl_' . $what . '_' . gmdate( 'YmdH', $ts ) . '_' . substr( self::ip_hash(), 0, 32 );
	}

	/**
	 * GET board.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function board( $req ) {
		$slug = (string) $req['event'];
		if ( ! self::game( $slug ) ) {
			return self::err( 'fhe_unknown', 'Unknown event.', 404 );
		}
		return self::fresh( Store::board( $slug ) );
	}

	/**
	 * POST start.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function start( $req ) {
		$slug = (string) $req['event'];
		if ( ! self::game( $slug ) ) {
			return self::err( 'fhe_unknown', 'Unknown event.', 404 );
		}
		if ( ! Store::is_open( $slug ) ) {
			return self::err( 'fhe_closed', 'Scores are closed for this event.', 403 );
		}
		// ROUNDS_PER_HOUR per address in each clock hour, counted here: a round given a token is saved.
		$now  = Core\Clock::now()->getTimestamp();
		$k    = self::hourly_key( 'start', $now );
		$n    = (int) get_transient( $k );
		$wait = max( 1, (int) ceil( ( HOUR_IN_SECONDS - $now % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS ) );
		if ( $n >= self::ROUNDS_PER_HOUR ) {
			return self::err( 'fhe_slow', sprintf( '%d rounds have been played from your internet connection this hour. Scores save again in %d %s.', self::ROUNDS_PER_HOUR, $wait, 1 === $wait ? 'minute' : 'minutes' ), 429 );
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		$tok = wp_generate_password( 32, false, false );
		set_transient( 'fhe_tok_' . $tok, array( 'e' => $slug, 't' => microtime( true ) ), 15 * MINUTE_IN_SECONDS );
		return self::fresh(
			array(
				'token' => $tok,
				'left'  => self::ROUNDS_PER_HOUR - ( $n + 1 ),
				'wait'  => $wait,
			)
		);
	}

	/**
	 * Use a round's token up. Only the request whose delete succeeds wins.
	 *
	 * @param string $tok  Token.
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function claim_token( $tok, $slug ) {
		$info = '' !== $tok ? get_transient( 'fhe_tok_' . $tok ) : false;
		if ( ! is_array( $info ) || ! isset( $info['e'] ) || $info['e'] !== $slug ) {
			return false;
		}
		return (bool) delete_transient( 'fhe_tok_' . $tok );
	}

	/**
	 * POST submit.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function submit( $req ) {
		$slug = (string) $req['event'];
		$ev   = self::game( $slug );
		if ( ! $ev ) {
			return self::err( 'fhe_unknown', 'Unknown event.', 404 );
		}
		if ( ! Store::is_open( $slug ) ) {
			return self::err( 'fhe_closed', 'Scores are closed for this event.', 403 );
		}
		$tok  = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $req->get_param( 'token' ) );
		$info = '' !== $tok ? get_transient( 'fhe_tok_' . $tok ) : false;
		if ( ! self::claim_token( $tok, $slug ) ) {
			return self::err( 'fhe_token', 'This round expired. Play again to post a score.' );
		}

		$elapsed = microtime( true ) - (float) $info['t'];
		if ( $elapsed < (float) ( $ev['min_secs'] ?? 0 ) ) {
			return self::err( 'fhe_fast', 'That round finished too quickly to count.' );
		}

		$name = Wheel::clean_name( $req->get_param( 'name' ) );
		if ( '' === $name || strlen( $name ) < 2 ) {
			return self::err( 'fhe_name', 'Please enter your screen name.' );
		}
		$score = $req->get_param( 'score' );
		if ( ! is_numeric( $score ) ) {
			return self::err( 'fhe_score', 'Invalid score.' );
		}
		$score = (int) $score;
		if ( $score < 0 || $score > (int) ( $ev['max_score'] ?? 0 ) ) {
			return self::err( 'fhe_score', 'That score is not possible.' );
		}

		Store::add_score( $slug, $name, $score, self::ip_hash() );
		$br = Store::best_rank( $slug, $name );
		return self::fresh(
			array(
				'saved' => true,
				'best'  => $br['best'],
				'rank'  => $br['rank'],
				'board' => Store::board( $slug ),
			)
		);
	}

	/**
	 * GET wheel.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function wheel( $req ) {
		$slug = (string) $req['event'];
		$ev   = Catalog::get( $slug );
		if ( ! $ev || 'wheel' !== Catalog::type( $ev ) ) {
			return self::err( 'fhe_unknown', 'Unknown event.', 404 );
		}
		return self::fresh( Wheel::public_view( Store::wheel( $slug ) ) );
	}

	/**
	 * GET contest/<cid>/view: the public view the contest page carries.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function contest_view( $req ) {
		$view = Core\Event_Pages::rest_view( (string) $req['id'] );
		if ( null === $view ) {
			return self::err( 'fhe_unknown', 'Unknown contest.', 404 );
		}
		// A page polls every 10 s (360 an hour): 1,800 an hour lets five pages at one address (a
		// household, a phone carrier) watch the whole hour, and the count starts again on the hour.
		if ( ! self::rate_ok_hourly( 'view', 1800 ) ) {
			return self::err( 'fhe_slow', 'Too many requests. The page tries again by itself in a minute.', 429 );
		}
		return self::fresh( $view );
	}

	/**
	 * POST spin (the owner).
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function spin( $req ) {
		$slug = (string) $req['event'];
		$ev   = Catalog::get( $slug );
		if ( ! $ev || 'wheel' !== Catalog::type( $ev ) ) {
			return self::err( 'fhe_unknown', 'Unknown event.', 404 );
		}
		$r = Store::spin( $slug );
		switch ( $r['error'] ) {
			case '':
				return self::fresh( Wheel::public_view( $r['wheel'] ) );
			case 'fhe_done':
				return self::err( 'fhe_done', 'A winner was already drawn. To draw again, use "Pick another winner" in FisHotel Tools → Events.', 409 );
			case 'fhe_none_left':
				return self::err( 'fhe_none_left', 'Everyone on the wheel has already won. Add entrants in FisHotel Tools → Events.', 409 );
		}
		return self::err( 'fhe_empty', 'Add entrants first in FisHotel Tools → Events.' );
	}
}
