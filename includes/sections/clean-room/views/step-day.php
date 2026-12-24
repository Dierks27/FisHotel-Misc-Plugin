<?php
/**
 * The Day cell of a schedule editor (0.46.41): how a step's day is given —
 * a day number, the first weekday after QT start, or so many days after a
 * step above it. Settings → Treatment schedules posts the fields by name;
 * a temporary tank's own schedule reads them by data-field. Every control
 * is there, seen and filled in without JavaScript. Where scripts run the
 * style sheet hides the ones the choice does not use (the row's data-when,
 * which the script keeps), and the script keeps the list of steps above in
 * step with the rows.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array|null $fh_step  The step (null = an empty row).
 * @var array      $fh_above Row key => name of every step above it.
 * @var callable   $fh_field field => the attribute that names it, escaped.
 * @var bool       $fh_in_tank Set and true: a temporary tank's own schedule, which counts from its treatment start.
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

$fh_rule = isset( $fh_step['rule'] ) ? (array) $fh_step['rule'] : array();
$fh_when = isset( $fh_rule['type'] ) ? (string) $fh_rule['type'] : 'day';
$fh_ref  = '';
foreach ( $fh_above as $fh_key => $fh_name ) {
	if ( 'after' === $fh_when && Protocol::tick_key( $fh_name ) === Protocol::tick_key( (string) $fh_rule['step'] ) ) {
		$fh_ref = (string) $fh_key; // The nearest one above with that name.
	}
}
?>
<div class="fh-cr-stepday">
	<select class="fh-cr-input fh-cr-stepday__how" <?php echo $fh_field( 'when' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the closure. ?> aria-label="<?php esc_attr_e( 'How the day is given', 'fishotel-misc-plugin' ); ?>">
		<option value="day" <?php selected( $fh_when, 'day' ); ?>><?php esc_html_e( 'Day', 'fishotel-misc-plugin' ); ?></option>
		<option value="weekday" <?php selected( $fh_when, 'weekday' ); ?>><?php esc_html_e( 'Weekday', 'fishotel-misc-plugin' ); ?></option>
		<option value="after" <?php selected( $fh_when, 'after' ); ?>><?php esc_html_e( 'After step', 'fishotel-misc-plugin' ); ?></option>
	</select>
	<span class="fh-cr-stepday__part fh-cr-stepday__part--day">
		<input type="number" class="fh-cr-input fh-cr-input--num" <?php echo $fh_field( 'day' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the closure. ?> min="1" max="<?php echo esc_attr( Protocol::MAX_DAY ); ?>" value="<?php echo esc_attr( $fh_step['day'] ?? 1 ); ?>" aria-label="<?php esc_attr_e( 'Day', 'fishotel-misc-plugin' ); ?>">
	</span>
	<span class="fh-cr-stepday__part fh-cr-stepday__part--weekday">
		<span><?php esc_html_e( 'First', 'fishotel-misc-plugin' ); ?></span>
		<select class="fh-cr-input" <?php echo $fh_field( 'weekday' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the closure. ?> aria-label="<?php esc_attr_e( 'Weekday', 'fishotel-misc-plugin' ); ?>">
			<?php for ( $fh_n = 1; $fh_n <= 7; $fh_n++ ) : ?>
				<option value="<?php echo esc_attr( $fh_n ); ?>" <?php selected( (int) ( $fh_rule['weekday'] ?? 3 ), $fh_n ); ?>><?php echo esc_html( Protocol::weekday_name( $fh_n ) ); ?></option>
			<?php endfor; ?>
		</select>
		<span><?php echo esc_html( empty( $fh_in_tank ) ? __( 'after QT start', 'fishotel-misc-plugin' ) : __( 'after treatment start', 'fishotel-misc-plugin' ) ); ?></span>
	</span>
	<span class="fh-cr-stepday__part fh-cr-stepday__part--after">
		<input type="number" class="fh-cr-input fh-cr-input--num" <?php echo $fh_field( 'after_days' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the closure. ?> min="1" max="<?php echo esc_attr( Protocol::MAX_DAY ); ?>" value="<?php echo esc_attr( $fh_rule['days'] ?? '' ); ?>" aria-label="<?php esc_attr_e( 'How many days after', 'fishotel-misc-plugin' ); ?>">
		<span><?php esc_html_e( 'days after', 'fishotel-misc-plugin' ); ?></span>
		<select class="fh-cr-input fh-cr-stepday__after" <?php echo $fh_field( 'after' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the closure. ?> aria-label="<?php esc_attr_e( 'The step it follows', 'fishotel-misc-plugin' ); ?>">
			<option value=""><?php esc_html_e( 'choose a step', 'fishotel-misc-plugin' ); ?></option>
			<?php foreach ( $fh_above as $fh_key => $fh_name ) : ?>
				<option value="<?php echo esc_attr( $fh_key ); ?>" <?php selected( $fh_ref, (string) $fh_key ); ?>><?php echo esc_html( $fh_name ); ?></option>
			<?php endforeach; ?>
		</select>
	</span>
</div>
