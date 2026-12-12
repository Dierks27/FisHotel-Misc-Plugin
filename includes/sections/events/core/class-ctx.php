<?php
/**
 * What an action is given besides the contest and its state: the time
 * (in the shop's zone), who pressed, and where randomness comes from
 * (random_int on the site, a fixed sequence in tests).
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
	 * Ctx.
	 *
	 * @param \DateTimeImmutable $now Now.
	 * @param string             $who Who.
	 * @param callable           $rng Random whole numbers.
	 */
	public function __construct( \DateTimeImmutable $now, $who, $rng ) {
		$this->now = $now;
		$this->who = (string) $who;
		$this->rng = $rng;
	}

	/**
	 * The live one: the shop clock, the current user, random_int.
	 *
	 * @return Ctx
	 */
	public static function live() {
		return new self( Clock::now(), \FisHotel\Misc\Sections\Events\Store::who(), 'random_int' );
	}
}
