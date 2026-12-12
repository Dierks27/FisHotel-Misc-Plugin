<?php
/**
 * What an action is given besides the contest and its state: the time
 * (in the shop's zone), who pressed, where randomness comes from
 * (random_int on the site, a fixed sequence in tests), and who asked:
 * 'screen' (the owner pressed a button; the default) or 'core' (the site
 * itself, e.g. a game closing at its time). A kind refuses an action that
 * only the site may run when $ctx->source is not 'core'.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Ctx
 */
final class Ctx {

	/**
	 * Now, in wp_timezone().
	 *
	 * @var \DateTimeImmutable
	 */
	public $now;

	/**
	 * Who pressed (display name; never public).
	 *
	 * @var string
	 */
	public $who;

	/**
	 * callable( int $min, int $max ): int.
	 *
	 * @var callable
	 */
	public $rng;

	/**
	 * Who asked: 'screen' (the owner's screen) or 'core' (the site itself).
	 *
	 * @var string
	 */
	public $source = 'screen';

	/**
	 * Ctx.
	 *
	 * @param \DateTimeImmutable $now    Now.
	 * @param string             $who    Who.
	 * @param callable           $rng    Random whole numbers.
	 * @param string             $source 'screen' (default) or 'core'; anything else is 'screen'.
	 */
	public function __construct( \DateTimeImmutable $now, $who, $rng, $source = 'screen' ) {
		$this->now    = $now;
		$this->who    = (string) $who;
		$this->rng    = $rng;
		$this->source = 'core' === $source ? 'core' : 'screen';
	}

	/**
	 * The live one: the shop clock, the current user, random_int.
	 *
	 * @param string $source 'screen' (the owner's screen, default) or 'core' (the site itself).
	 * @return Ctx
	 */
	public static function live( $source = 'screen' ) {
		return new self( Clock::now(), \FisHotel\Misc\Sections\Events\Store::who(), 'random_int', $source );
	}
}
