<?php
/**
 * To do — what was missed in quarantine (0.46.39): the red box first on
 * the page, drawn only when something is open. Read only here: each line
 * says what was missed and when; the answers come later.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array $missed Missed::room(): items (water, where, kind, text …), count, answered.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;

$fh_missed_by = array();
foreach ( (array) ( $missed['items'] ?? array() ) as $fh_item ) {
	$fh_missed_by[ (string) $fh_item['water'] ][] = $fh_item;
}
?>
<section id="fh-missed" class="fh-cr-missed" role="alert" aria-labelledby="fh-missed-title">
	<h2 id="fh-missed-title" class="fh-cr-missed__title"><?php echo esc_html( sprintf( /* translators: %d: missed steps */ __( 'Missed — each one needs an answer (%d)', 'fishotel-misc-plugin' ), (int) $missed['count'] ) ); ?></h2>
	<p class="fh-cr-missed__lead"><?php esc_html_e( 'Nothing here moves by itself. History keeps every answer.', 'fishotel-misc-plugin' ); ?></p>
	<?php foreach ( $fh_missed_by as $fh_water => $fh_items ) : ?>
		<ul class="fh-cr-missed__list" data-water="<?php echo esc_attr( $fh_water ); ?>">
			<?php foreach ( $fh_items as $fh_item ) : ?>
				<li class="fh-cr-missed__item is-<?php echo esc_attr( str_replace( '_', '-', (string) $fh_item['kind'] ) ); ?>" data-id="<?php echo esc_attr( (string) $fh_item['id'] ); ?>"><?php echo esc_html( (string) $fh_item['text'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
	<?php if ( ! empty( $missed['answered'] ) ) : ?>
		<h3 class="fh-cr-missed__subtitle"><?php esc_html_e( 'Answered lately', 'fishotel-misc-plugin' ); ?></h3>
		<ul class="fh-cr-missed__answered">
			<?php foreach ( (array) $missed['answered'] as $fh_answer ) : ?>
				<li class="fh-cr-missed__done"><?php echo esc_html( (string) $fh_answer['text'] ); ?> <span class="fh-cr-muted">(<?php echo esc_html( Dates::us( (string) $fh_answer['day'] ) ); ?>)</span></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
