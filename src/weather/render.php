<?php
/**
 * Server-side render for the rjp/weather block.
 *
 * Exposed variables:
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner block content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Rjp\Blocks
 */

use Rjp\Blocks\Weather_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$rjp_location = isset( $attributes['location'] ) ? (string) $attributes['location'] : '';
$rjp_units    = isset( $attributes['units'] ) && 'imperial' === $attributes['units'] ? 'imperial' : 'metric';
$rjp_forecast = ! empty( $attributes['showForecast'] );
$rjp_symbol   = 'imperial' === $rjp_units ? '°F' : '°C';

$rjp_data = Weather_Provider::get( $rjp_location, $rjp_units, $rjp_forecast );

$rjp_wrapper = get_block_wrapper_attributes( array( 'class' => 'rjp-weather' ) );

// Graceful degradation: a quiet, styled note instead of a broken block.
if ( is_wp_error( $rjp_data ) ) {
	printf(
		'<div %1$s><p class="rjp-weather__fallback">%2$s</p></div>',
		$rjp_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() is safe.
		esc_html__( 'Weather data is currently unavailable.', 'rjp-blocks' )
	);
	return;
}

$rjp_current = $rjp_data['current'];
?>
<div <?php echo $rjp_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe core helper. ?>>
	<div class="rjp-weather__current">
		<div class="rjp-weather__place">
			<span class="rjp-weather__icon" aria-hidden="true"><?php echo esc_html( $rjp_current['icon'] ); ?></span>
			<span class="rjp-weather__location"><?php echo esc_html( $rjp_data['place'] ); ?></span>
		</div>
		<div class="rjp-weather__temp">
			<?php echo esc_html( $rjp_current['temp'] . $rjp_symbol ); ?>
		</div>
		<div class="rjp-weather__desc"><?php echo esc_html( $rjp_current['description'] ); ?></div>
		<ul class="rjp-weather__meta">
			<?php if ( null !== $rjp_current['humidity'] ) : ?>
				<li>
					<?php
					/* translators: %d: relative humidity percentage. */
					echo esc_html( sprintf( __( 'Humidity %d%%', 'rjp-blocks' ), $rjp_current['humidity'] ) );
					?>
				</li>
			<?php endif; ?>
			<li>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: wind speed, 2: wind speed unit. */
						__( 'Wind %1$s %2$s', 'rjp-blocks' ),
						$rjp_current['wind']['value'],
						$rjp_current['wind']['unit']
					)
				);
				?>
			</li>
		</ul>
	</div>

	<?php if ( ! empty( $rjp_data['forecast'] ) ) : ?>
		<ul class="rjp-weather__forecast">
			<?php foreach ( $rjp_data['forecast'] as $rjp_day ) : ?>
				<li class="rjp-weather__day">
					<span class="rjp-weather__day-name"><?php echo esc_html( $rjp_day['day'] ); ?></span>
					<span class="rjp-weather__day-icon" aria-hidden="true"><?php echo esc_html( $rjp_day['icon'] ); ?></span>
					<span class="rjp-weather__day-temp">
						<?php echo esc_html( $rjp_day['max'] . $rjp_symbol ); ?>
						<span class="rjp-weather__day-min"><?php echo esc_html( $rjp_day['min'] . $rjp_symbol ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
<?php
