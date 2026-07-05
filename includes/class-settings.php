<?php
/**
 * Settings screen for RJP Blocks.
 *
 * @package Rjp\Blocks
 */

namespace Rjp\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a single option — the OpenWeatherMap API key — via the Settings API
 * and surfaces it under Settings → RJP Blocks.
 */
class Settings {

	public const OPTION_GROUP = 'rjp_blocks';
	public const OPTION_NAME  = 'rjp_blocks_owm_api_key';
	public const PAGE_SLUG    = 'rjp-blocks';

	/**
	 * Wire up hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add the options page under the Settings menu.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'RJP Blocks', 'rjp-blocks' ),
			__( 'RJP Blocks', 'rjp-blocks' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the setting, section and field.
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_api_key' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'rjp_blocks_weather',
			__( 'Weather block', 'rjp-blocks' ),
			array( $this, 'render_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_NAME,
			__( 'OpenWeatherMap API key', 'rjp-blocks' ),
			array( $this, 'render_api_key_field' ),
			self::PAGE_SLUG,
			'rjp_blocks_weather',
			array( 'label_for' => self::OPTION_NAME )
		);
	}

	/**
	 * Sanitize the API key. OWM keys are 32-char hex strings, but we keep this
	 * permissive (alphanumeric) to avoid rejecting future formats — while still
	 * stripping anything that could not belong in a key.
	 *
	 * @param string $value Raw submitted value.
	 * @return string Sanitized key.
	 */
	public function sanitize_api_key( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_replace( '/[^A-Za-z0-9]/', '', $value );
	}

	/**
	 * Section description — explains the keyless fallback.
	 */
	public function render_section_intro(): void {
		echo '<p>' . esc_html__(
			'Leave this empty to run the Weather block with zero configuration: it will use the free, keyless Open-Meteo API. Add an OpenWeatherMap API key here to source data from OpenWeatherMap instead.',
			'rjp-blocks'
		) . '</p>';
	}

	/**
	 * Render the API key input.
	 */
	public function render_api_key_field(): void {
		$value = (string) get_option( self::OPTION_NAME, '' );
		printf(
			'<input type="text" id="%1$s" name="%1$s" value="%2$s" class="regular-text" autocomplete="off" spellcheck="false" />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $value )
		);
		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: %s: OpenWeatherMap API keys URL. */
				__( 'Optional. Get a free key at <a href="%s" target="_blank" rel="noopener noreferrer">openweathermap.org/api</a>. Without a key the block falls back to Open-Meteo.', 'rjp-blocks' ),
				'https://openweathermap.org/api'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p>';
	}

	/**
	 * Render the settings page wrapper.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
