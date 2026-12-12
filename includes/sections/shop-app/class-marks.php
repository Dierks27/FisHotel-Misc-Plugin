<?php
/**
 * Who may change things from the app's Today and Board — one mark per
 * person, "May change things from Today and Board", ticked on the People
 * tab (FisHotel Tools → Shop App → People).
 *
 * Everybody who unlocked the app with a PIN sees the full Today and Board.
 * The mark only decides whether the lines come WITH their links (an
 * order's screen, an invoice, a settings page, any wp-admin page): without
 * it they are words. The app's own screens (the day's list, a tank) are
 * not behind it — every PIN already opens those. A link into wp-admin
 * still needs the phone to be logged in to WordPress as someone allowed to
 * open that page; the mark never logs anybody in.
 *
 * Stored in one option, `fishotel_shopapp_may_change` (not autoloaded):
 * array( 'ids' => int[] ) — the people marked.
 *
 * Until the owner has ticked or unticked anybody (nothing stored), the
 * mark is ON for the owner's own entry and OFF for everybody else. The
 * owner is known ONLY as the one active person whose work is recorded
 * under an account with the administrator role. With none, or with two or
 * more, nobody can tell which is the owner: the mark is OFF for everyone
 * and the People tab asks the owner to tick their own name. Nothing is
 * guessed (not "the first person").
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

namespace FisHotel\Misc\Sections\Shop_App;

defined( 'ABSPATH' ) || exit;

/**
 * Class Marks
 */
class Marks {

	/**
	 * The option holding the marks.
	 */
	const OPTION = 'fishotel_shopapp_may_change';

	/**
	 * The role that makes an account the owner's.
	 */
	const OWNER_ROLE = 'administrator';

	/**
	 * Whether a person may change things from Today and Board.
	 *
	 * @param int $person_id Person id.
	 * @return bool
	 */
	public static function may_change( $person_id ) {
		$person_id = (int) $person_id;
		return $person_id > 0 && in_array( $person_id, self::ids(), true );
	}

	/**
	 * The people marked: what is stored, else the owner (when known).
	 *
	 * @return int[]
	 */
	public static function ids() {
		$stored = self::stored();
		if ( null !== $stored ) {
			return $stored;
		}
		$owner = self::owner_id();
		return $owner > 0 ? array( $owner ) : array();
	}

	/**
	 * What is stored, or null when nothing is (the default applies).
	 *
	 * @return int[]|null
	 */
	public static function stored() {
		$raw = get_option( self::OPTION, null );
		if ( null === $raw || false === $raw ) {
			return null;
		}
		$out = array();
		if ( is_array( $raw ) && isset( $raw['ids'] ) && is_array( $raw['ids'] ) ) {
			foreach ( $raw['ids'] as $id ) {
				if ( is_numeric( $id ) && (int) $id > 0 ) {
					$out[] = (int) $id;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Tick or untick one person. The first time anything is stored, the
	 * default (the owner) is stored with it, so ticking a helper never
	 * takes the mark away from the owner.
	 *
	 * @param int  $person_id Person id.
	 * @param bool $on        Ticked.
	 * @return bool Saved.
	 */
	public static function set( $person_id, $on ) {
		$person_id = (int) $person_id;
		if ( $person_id <= 0 ) {
			return false;
		}
		$ids = self::ids();
		$ids = array_values( array_diff( $ids, array( $person_id ) ) );
		if ( $on ) {
			$ids[] = $person_id;
		}
		update_option( self::OPTION, array( 'ids' => $ids ), false );
		return true;
	}

	/**
	 * The owner's person id: the ONE active person tied to an account with
	 * the administrator role; 0 when none or several.
	 *
	 * @return int
	 */
	public static function owner_id() {
		return self::owner_from( Access::instance()->store()->people() );
	}

	/**
	 * The owner among these people (see owner_id()).
	 *
	 * @param array[] $people People rows (id, user_id, active).
	 * @return int
	 */
	public static function owner_from( array $people ) {
		$found = array();
		foreach ( $people as $person ) {
			if ( empty( $person['active'] ) || (int) ( $person['user_id'] ?? 0 ) <= 0 ) {
				continue;
			}
			$user = get_userdata( (int) $person['user_id'] );
			if ( $user && isset( $user->roles ) && in_array( self::OWNER_ROLE, (array) $user->roles, true ) ) {
				$found[] = (int) $person['id'];
			}
		}
		return 1 === count( $found ) ? $found[0] : 0;
	}

	/**
	 * Whether the People tab should ask the owner to tick their own name:
	 * the owner cannot be known (owner_id() is 0) and no active person tied
	 * to an administrator account holds the mark — whether or not anything
	 * is stored, so saving a helper's entry never makes the question go
	 * away unanswered.
	 *
	 * @return bool
	 */
	public static function owner_unknown() {
		$people = Access::instance()->store()->people();
		if ( 0 !== self::owner_from( $people ) ) {
			return false;
		}
		$marked = self::ids();
		foreach ( $people as $person ) {
			if ( in_array( (int) ( $person['id'] ?? 0 ), $marked, true ) && 0 !== self::owner_from( array( $person ) ) ) {
				return false;
			}
		}
		return true;
	}
}
