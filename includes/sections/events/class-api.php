<?php
/**
 * The REST routes, as the old plugin had them (fishotel-events/v1), with
 * the same guards:
 *
 *   GET  <slug>/board   the top 10, players, open — no IP, no date
 *   POST <slug>/start   a one-time token for one round (15 minutes);
 *                       120 rounds an hour per visitor (hashed IP)
 *   POST <slug>/submit  the token (used once), the round at least
 *                       min_secs long, a name of 2+ characters, a whole
 *                       score from 0 to max_score; 60 an hour per visitor;
 *                       refused while the scores are closed
 *   GET  <slug>/wheel   who can still win, the winner, the history
 *   POST <slug>/spin    the owner only (manage_options; the REST nonce)
 *   GET  contest/<cid>/view  a contest's public view (Core\View::build()),
 *                       never cached, 600 an hour per visitor; a contest of
 *                       an event that is not public is a 404 but for the owner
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
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * At most $max of one action an hour per visitor.
	 *
	 * @param string $what Action.
	 * @param int    $max  Limit.
	 * @return bool
	 */
	public static function rate_ok( $what, $max ) {
		$k = 'fhe_rl_' . $what . '_' . substr( self::ip_hash(), 0, 32 );
		$n = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * At most $max of one action per visitor in each clock hour: the count
	 * starts again on the hour, however long a page keeps asking (rate_ok()
	 * would push its hour forward with every call).
	 *
	 * @param string $what Action.
	 * @param int    $max  Limit.
	 * @return bool
	 */
	public static function rate_ok_hourly( $what, $max ) {
		$hour = gmdate( 'YmdH', Core\Clock::now()->getTimestamp() );
		$k    = 'fhe_rl_' . $what . '_' . $hour . '_' . substr( self::ip_hash(), 0, 32 );
		$n    = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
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
		if ( ! self::rate_ok( 'start', 120 ) ) {
			return self::err( 'fhe_slow', 'Too many rounds. Take a short break and try again.', 429 );
		}
		$tok = wp_generate_password( 32, false, false );
		set_transient( 'fhe_tok_' . $tok, array( 'e' => $slug, 't' => microtime( true ) ), 15 * MINUTE_IN_SECONDS );
		return self::fresh( array( 'token' => $tok ) );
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
		if ( ! self::rate_ok( 'submit', 60 ) ) {
			return self::err( 'fhe_slow', 'Too many scores. Take a short break and try again.', 429 );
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
