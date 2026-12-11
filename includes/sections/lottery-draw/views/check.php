<?php
/**
 * Public draw checker: `[fishotel_draw_check]`.
 *
 * A form and an empty results area. draw-check.js does everything in the
 * visitor's browser with draw.js; nothing is sent to the site and nothing
 * is stored.
 *
 * @package FisHotel\Misc\Sections\Lottery_Draw
 *
 * @var string $instance Unique DOM id for this checker.
 */

namespace FisHotel\Misc\Sections\Lottery_Draw;

defined( 'ABSPATH' ) || exit;
?>
<div class="fh-draw fh-draw-check" id="<?php echo esc_attr( $instance ); ?>" data-fh-draw-check="1">

	<form class="fh-draw-check-form" data-fh-role="form" autocomplete="off">

		<div class="fh-draw-seedbox">
			<label class="fh-draw-seed-label" for="<?php echo esc_attr( $instance ); ?>-seed"><?php esc_html_e( 'Seed', 'fishotel-misc-plugin' ); ?></label>
			<div class="fh-draw-check-seedrow">
				<input type="text" class="fh-draw-check-input fh-draw-seed" id="<?php echo esc_attr( $instance ); ?>-seed" data-fh-role="seed" spellcheck="false" autocapitalize="off" />
				<button type="button" class="fh-draw-check-button" data-fh-role="new-seed"><?php esc_html_e( 'New seed', 'fishotel-misc-plugin' ); ?></button>
			</div>
			<p class="fh-draw-note"><?php esc_html_e( 'Type it exactly as it was posted. One changed character changes every result.', 'fishotel-misc-plugin' ); ?></p>
		</div>

		<p class="fh-draw-check-field">
			<label for="<?php echo esc_attr( $instance ); ?>-name"><?php esc_html_e( 'Draw name', 'fishotel-misc-plugin' ); ?></label>
			<input type="text" class="fh-draw-check-input" id="<?php echo esc_attr( $instance ); ?>-name" data-fh-role="name" />
			<span class="fh-draw-note"><?php esc_html_e( 'Also part of the shuffle, so copy it as posted (capitals do not matter). Leave it empty if the post gave none.', 'fishotel-misc-plugin' ); ?></span>
		</p>

		<p class="fh-draw-check-field fh-draw-check-inline">
			<label for="<?php echo esc_attr( $instance ); ?>-winners"><?php esc_html_e( 'How many winners', 'fishotel-misc-plugin' ); ?></label>
			<input type="number" class="fh-draw-check-input fh-draw-check-number" id="<?php echo esc_attr( $instance ); ?>-winners" data-fh-role="winners" min="1" max="1000" step="1" value="1" inputmode="numeric" />
		</p>

		<p class="fh-draw-check-field fh-draw-check-inline">
			<input type="checkbox" id="<?php echo esc_attr( $instance ); ?>-once" data-fh-role="once" />
			<label for="<?php echo esc_attr( $instance ); ?>-once"><?php esc_html_e( 'Each person can win only once', 'fishotel-misc-plugin' ); ?></label>
		</p>

		<p class="fh-draw-check-field">
			<label for="<?php echo esc_attr( $instance ); ?>-entries"><?php esc_html_e( 'Entries, one per line, in the order they were posted', 'fishotel-misc-plugin' ); ?></label>
			<textarea class="fh-draw-check-input" id="<?php echo esc_attr( $instance ); ?>-entries" data-fh-role="entries" rows="10" spellcheck="false" autocapitalize="off"></textarea>
			<span class="fh-draw-note"><?php esc_html_e( 'A name on two lines, or written as "Name (2)", gets two entries. Numbers, bullets and @ at the start of a line are ignored.', 'fishotel-misc-plugin' ); ?></span>
		</p>

		<noscript><p class="fh-draw-pending"><?php esc_html_e( 'The draw runs in your browser, so it needs JavaScript turned on.', 'fishotel-misc-plugin' ); ?></p></noscript>
	</form>

	<section class="fh-draw-fish" data-fh-role="result" role="status" aria-live="polite"></section>

	<section class="fh-draw-howto">
		<h3><?php esc_html_e( 'How to check a draw', 'fishotel-misc-plugin' ); ?></h3>
		<ol class="fh-draw-steps">
			<li><?php esc_html_e( 'Copy the seed, the draw name, the number of winners and the entry list from the forum post into the boxes above. A check link from the post fills them in for you.', 'fishotel-misc-plugin' ); ?></li>
			<li><?php esc_html_e( 'Your own browser shuffles the entries using only the seed and the draw name. Same seed and same list in, same winners out, on any phone or computer, every time.', 'fishotel-misc-plugin' ); ?></li>
			<li><?php esc_html_e( 'The first entries out are the winners. The rest are the waitlist, in the order they came out.', 'fishotel-misc-plugin' ); ?></li>
			<li><?php esc_html_e( 'If your winners match the posted ones, the draw was not changed. Because the seed is posted before entries close, it cannot have been picked to favour anyone.', 'fishotel-misc-plugin' ); ?></li>
		</ol>
		<p class="fh-draw-note"><?php esc_html_e( 'Nothing you type here is sent to FisHotel or saved. This page runs the same draw code as our group-order draws.', 'fishotel-misc-plugin' ); ?></p>
	</section>
</div>
