<?php
/**
 * Settings → "Missed steps in quarantine" (0.46.39): whether the bath and
 * the move to the Clean Room wait for a late medication run, and "Count
 * missed steps from today". Both stored in the missed option
 * (Missed::OPTION), posted by js/clean-room-admin.js to the
 * fishotel_cleanroom_missed action (Settings::missed_request()).
 * Included by views/settings.php after the treatment schedules.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Missed;

$fh_missed_option = Missed::option();
$fh_missed_from   = Missed::fence( $fh_missed_option );
?>
<div class="fishotel-misc-card fh-cr-card fh-cr-card--wide" id="fishotel-cleanroom-missed">
	<div class="fishotel-misc-card-header">
		<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-warning"></span></div>
		<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Missed steps in quarantine', 'fishotel-misc-plugin' ); ?></h2>
	</div>
	<p class="fishotel-misc-card-desc"><?php esc_html_e( 'A step of a quarantine schedule that was due and is not logged shows in red at the top of To do, on the phone, on the Board and on Today, until someone answers it. Feeding never does. How each medication\'s treatment run is counted is set with the medication (Medications, above: Edit).', 'fishotel-misc-plugin' ); ?></p>
	<p class="fh-cr-field fh-cr-missed-finish">
		<input type="checkbox" id="fh-cr-finish-follows" class="fh-cr-finish-follows" name="finish_follows" value="1"<?php echo ! empty( $fh_missed_option['finish_follows'] ) ? ' checked="checked"' : ''; ?>>
		<label for="fh-cr-finish-follows"><?php esc_html_e( 'The bath and the move to the Clean Room wait for late medication runs (same days after the last dose as the schedule plans)', 'fishotel-misc-plugin' ); ?></label>
	</p>
	<p class="fh-cr-actions-row">
		<button type="button" class="button fh-cr-missed-reset"><?php esc_html_e( 'Count missed steps from today', 'fishotel-misc-plugin' ); ?></button>
		<span class="fh-cr-sub fh-cr-sub--inline">
			<span class="fh-cr-missed-from">
			<?php
			echo esc_html(
				'' !== $fh_missed_from
					/* translators: %s: date */
					? sprintf( __( 'Missed steps are counted from %s.', 'fishotel-misc-plugin' ), Dates::us( $fh_missed_from ) )
					: __( 'Missed steps are counted from the first day this version runs.', 'fishotel-misc-plugin' )
			);
			?>
			</span>
			<?php esc_html_e( 'A changed schedule asks from the day it changed; the days before keep the schedule they had.', 'fishotel-misc-plugin' ); ?>
		</span>
	</p>
	<p class="fh-cr-status fh-cr-missed-status" aria-live="polite"></p>
</div>
