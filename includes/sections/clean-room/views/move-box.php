<?php
/**
 * The Move… box of the Fish groups tab (0.46.46): one box for the tank
 * number, how many (a group of more than one fish) and the optional why.
 * The page's JS (openMove) fills it from the row and posts it; the server
 * (Admin::stay_move()) moves the group, or the part of it asked for.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;

// The words the tank screen gives the same reasons.
$fh_reasons = array(
	'clear_building' => __( 'Clear building', 'fishotel-misc-plugin' ),
	'bullying'       => __( 'Bullying', 'fishotel-misc-plugin' ),
	'pairing'        => __( 'Pairing', 'fishotel-misc-plugin' ),
	'hospital'       => __( 'Hospital', 'fishotel-misc-plugin' ),
	'other'          => __( 'Other', 'fishotel-misc-plugin' ),
);
?>
<dialog id="fh-cr-move" class="fh-cr-move" aria-labelledby="fh-cr-move-title" aria-describedby="fh-cr-move-now">
	<form class="fh-cr-move__form" novalidate autocomplete="off">
		<h2 class="fh-cr-move__title" id="fh-cr-move-title"></h2>
		<p class="fh-cr-move__now" id="fh-cr-move-now"></p>
		<label class="fh-cr-move__field"><span><?php esc_html_e( 'To which tank number?', 'fishotel-misc-plugin' ); ?></span>
			<input type="text" inputmode="numeric" maxlength="6" class="fh-cr-input fh-cr-move__tank" aria-describedby="fh-cr-move-said">
		</label>
		<label class="fh-cr-move__field fh-cr-move__many"><span><?php esc_html_e( 'How many?', 'fishotel-misc-plugin' ); ?> <span class="fh-cr-move__of"></span></span>
			<input type="text" inputmode="numeric" maxlength="6" class="fh-cr-input fh-cr-move__qty" aria-describedby="fh-cr-move-said">
		</label>
		<label class="fh-cr-move__field"><span><?php esc_html_e( 'Why? (optional)', 'fishotel-misc-plugin' ); ?></span>
			<select class="fh-cr-input fh-cr-move__why">
				<option value="">—</option>
				<?php foreach ( Front_Desk::MOVE_REASONS as $fh_reason ) : ?>
					<option value="<?php echo esc_attr( $fh_reason ); ?>"><?php echo esc_html( $fh_reasons[ $fh_reason ] ?? str_replace( '_', ' ', $fh_reason ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<p class="fh-cr-move__said" id="fh-cr-move-said" role="alert"></p>
		<div class="fh-cr-move__buttons">
			<button type="submit" class="button button-primary fh-cr-move__go"><?php esc_html_e( 'Move', 'fishotel-misc-plugin' ); ?></button>
			<button type="button" class="button fh-cr-move__cancel"><?php esc_html_e( 'Cancel', 'fishotel-misc-plugin' ); ?></button>
		</div>
	</form>
</dialog>
