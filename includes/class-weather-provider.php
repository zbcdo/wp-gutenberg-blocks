<?php
/**
 * Server-side weather data fetching for the rjp/weather block.
 *
 * @package Rjp\Blocks
 */

namespace Rjp\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches and normalizes current weather (and optional 3-day forecast) from
 * either OpenWeatherMap (when an API key is configured) or the keyless
 * Open-Meteo API. All network responses are cached in a transient.
 *
 * The public entry point, {@see Weather_Provider::get()}, always returns a
 * normalized array shaped like:
 *
 *     array(
 *         'provider' => 'openweathermap'|'open-meteo',
 *         'place'    => (string) resolved place name,
 *         'units'    => 'metric'|'imperial',
 *         'current'  => array( 'temp', 'description', 'icon', 'wind', 'humidity' ),
 *         'forecast' => array( array( 'day', 'min', 'max', 'icon', 'description' ), ... ),
 *     )
 *
 * or a WP_Error on any failure so the render layer can degrade gracefully.
 */
class Weather_Provider {

	/** Transient TTL: 20 minutes. */
	private const CACHE_TTL = 20 * MINUTE_IN_SECONDS;

	/** Negative-cache TTL for failed lookups: 90 seconds. Keeps pages fast
	 * during an API outage (no repeated 8s timeouts per view) while still
	 * retrying quickly once the upstream recovers. */
	private const ERROR_TTL = 90;

	/** Network timeout for outbound requests, in seconds. */
	private const TIMEOUT = 8;

	/**
	 * Return normalized weather data for a location, using the cache when warm.
	 *
	 * @param string $location     "City,CC" or "lat,long".
	 * @param string $units        'metric' or 'imperial'.
	 * @param bool   $with_forecast Whether to include a 3-day forecast.
	 * @return array|\WP_Error
	 */
	public static function get( string $location, string $units, bool $with_forecast ) {
		$location = trim( $location );
		$units    = 'imperial' === $units ? 'imperial' : 'metric';

		if ( '' === $location ) {
			return new \WP_Error( 'rjp_no_location', __( 'No location set.', 'rjp-blocks' ) );
		}

		$api_key  = (string) get_option( Settings::OPTION_NAME, '' );
		$provider = '' !== $api_key ? 'openweathermap' : 'open-meteo';

		$cache_key = 'rjp_weather_' . md5( implode( '|', array( $provider, $location, $units, $with_forecast ? '3d' : 'today' ) ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		// Negative cache: if the last attempt for this configuration failed
		// within ERROR_TTL, skip the network round-trip entirely.
		if ( get_transient( $cache_key . '_err' ) ) {
			return new \WP_Error( 'rjp_upstream_down', __( 'Weather data is temporarily unavailable.', 'rjp-blocks' ) );
		}

		$data = 'openweathermap' === $provider
			? self::fetch_openweathermap( $location, $units, $with_forecast, $api_key )
			: self::fetch_open_meteo( $location, $units, $with_forecast );

		// Only cache successful lookups long-term; failures get a short
		// negative cache so an outage neither hammers the API nor blocks
		// every page view on the request timeout.
		if ( ! is_wp_error( $data ) ) {
			set_transient( $cache_key, $data, self::CACHE_TTL );
		} else {
			set_transient( $cache_key . '_err', 1, self::ERROR_TTL );
		}

		return $data;
	}

	/**
	 * Perform a GET request and decode the JSON body.
	 *
	 * @param string $url Fully-formed request URL.
	 * @return array|\WP_Error Decoded body or error.
	 */
	private static function request( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== (int) $code ) {
			return new \WP_Error( 'rjp_http_error', sprintf( 'Weather API returned HTTP %d.', (int) $code ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'rjp_bad_json', __( 'Weather API returned an unexpected response.', 'rjp-blocks' ) );
		}

		return $body;
	}

	/**
	 * Detect a "lat,long" location string and return [lat, lon] floats, or null.
	 *
	 * @param string $location Location string.
	 * @return array{0:float,1:float}|null
	 */
	private static function parse_coords( string $location ): ?array {
		if ( preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $location, $m ) ) {
			$lat = (float) $m[1];
			$lon = (float) $m[2];
			if ( $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180 ) {
				return array( $lat, $lon );
			}
		}
		return null;
	}

	/* ---------------------------------------------------------------------
	 * OpenWeatherMap
	 * ------------------------------------------------------------------- */

	/**
	 * Fetch and normalize data from OpenWeatherMap.
	 *
	 * @param string $location      Location string.
	 * @param string $units         'metric'|'imperial'.
	 * @param bool   $with_forecast Include forecast.
	 * @param string $api_key       OWM API key.
	 * @return array|\WP_Error
	 */
	private static function fetch_openweathermap( string $location, string $units, bool $with_forecast, string $api_key ) {
		$coords = self::parse_coords( $location );
		$query  = null === $coords
			? array( 'q' => $location )
			: array(
				'lat' => $coords[0],
				'lon' => $coords[1],
			);

		$base = add_query_arg(
			array_merge(
				$query,
				array(
					'units' => $units,
					'appid' => $api_key,
					'lang'  => self::owm_lang(),
				)
			),
			'https://api.openweathermap.org/data/2.5/weather'
		);

		$current = self::request( $base );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( empty( $current['weather'][0] ) || ! isset( $current['main']['temp'] ) ) {
			return new \WP_Error( 'rjp_owm_shape', __( 'Location not found.', 'rjp-blocks' ) );
		}

		$data = array(
			'provider' => 'openweathermap',
			'place'    => isset( $current['name'] ) && '' !== $current['name']
				? (string) $current['name']
				: $location,
			'units'    => $units,
			'current'  => array(
				'temp'        => round( (float) $current['main']['temp'] ),
				'description' => ucfirst( (string) ( $current['weather'][0]['description'] ?? '' ) ),
				'icon'        => self::owm_icon( (string) ( $current['weather'][0]['icon'] ?? '' ) ),
				'wind'        => self::normalize_wind( (float) ( $current['wind']['speed'] ?? 0 ), $units ),
				'humidity'    => isset( $current['main']['humidity'] ) ? (int) $current['main']['humidity'] : null,
			),
			'forecast' => array(),
		);

		if ( $with_forecast ) {
			$data['forecast'] = self::fetch_owm_forecast( $query, $units, $api_key );
		}

		return $data;
	}

	/**
	 * Fetch a 3-day forecast from OWM's 5-day/3-hour endpoint and collapse it
	 * into daily min/max. The free OWM tier has no dedicated daily endpoint,
	 * so we bucket the 3-hourly rows by date and pick a representative icon.
	 *
	 * @param array  $query   Location query args (q or lat/lon).
	 * @param string $units   Units.
	 * @param string $api_key API key.
	 * @return array List of up to 3 day rows (may be empty on failure).
	 */
	private static function fetch_owm_forecast( array $query, string $units, string $api_key ): array {
		$url = add_query_arg(
			array_merge(
				$query,
				array(
					'units' => $units,
					'appid' => $api_key,
					'lang'  => self::owm_lang(),
				)
			),
			'https://api.openweathermap.org/data/2.5/forecast'
		);

		$body = self::request( $url );
		if ( is_wp_error( $body ) || empty( $body['list'] ) ) {
			return array();
		}

		$today = gmdate( 'Y-m-d' );
		$days  = array();
		foreach ( $body['list'] as $row ) {
			if ( empty( $row['dt'] ) ) {
				continue;
			}
			$date = gmdate( 'Y-m-d', (int) $row['dt'] );
			if ( $date <= $today ) {
				continue; // Only future days in the forecast strip.
			}
			$temp = (float) ( $row['main']['temp'] ?? 0 );
			if ( ! isset( $days[ $date ] ) ) {
				$days[ $date ] = array(
					'min'  => $temp,
					'max'  => $temp,
					'noon' => null,
					'icon' => self::owm_icon( (string) ( $row['weather'][0]['icon'] ?? '' ) ),
					'desc' => ucfirst( (string) ( $row['weather'][0]['description'] ?? '' ) ),
				);
			}
			$days[ $date ]['min'] = min( $days[ $date ]['min'], $temp );
			$days[ $date ]['max'] = max( $days[ $date ]['max'], $temp );

			// Prefer the midday reading as the day's representative icon/description.
			$hour = (int) gmdate( 'H', (int) $row['dt'] );
			if ( null === $days[ $date ]['noon'] && $hour >= 12 ) {
				$days[ $date ]['noon'] = true;
				$days[ $date ]['icon'] = self::owm_icon( (string) ( $row['weather'][0]['icon'] ?? '' ) );
				$days[ $date ]['desc'] = ucfirst( (string) ( $row['weather'][0]['description'] ?? '' ) );
			}
		}

		$out = array();
		foreach ( array_slice( $days, 0, 3, true ) as $date => $day ) {
			$out[] = array(
				'day'         => self::day_label( $date ),
				'min'         => round( $day['min'] ),
				'max'         => round( $day['max'] ),
				'icon'        => $day['icon'],
				'description' => $day['desc'],
			);
		}
		return $out;
	}

	/**
	 * Map an OWM icon code (e.g. "01d") to a weather emoji.
	 *
	 * @param string $code OWM icon code.
	 * @return string Emoji.
	 */
	private static function owm_icon( string $code ): string {
		$map = array(
			'01' => '☀️',
			'02' => '🌤️',
			'03' => '☁️',
			'04' => '☁️',
			'09' => '🌧️',
			'10' => '🌦️',
			'11' => '⛈️',
			'13' => '❄️',
			'50' => '🌫️',
		);
		$key = substr( $code, 0, 2 );
		return $map[ $key ] ?? '🌡️';
	}

	/**
	 * OWM `lang` parameter derived from the site locale (first segment).
	 *
	 * @return string
	 */
	private static function owm_lang(): string {
		$locale = strtolower( (string) get_locale() );
		return substr( $locale, 0, 2 ) ?: 'en';
	}

	/* ---------------------------------------------------------------------
	 * Open-Meteo (keyless fallback)
	 * ------------------------------------------------------------------- */

	/**
	 * Fetch and normalize data from Open-Meteo (no API key required).
	 *
	 * @param string $location      Location string.
	 * @param string $units         'metric'|'imperial'.
	 * @param bool   $with_forecast Include forecast.
	 * @return array|\WP_Error
	 */
	private static function fetch_open_meteo( string $location, string $units, bool $with_forecast ) {
		$coords = self::parse_coords( $location );

		if ( null === $coords ) {
			$geo = self::open_meteo_geocode( $location );
			if ( is_wp_error( $geo ) ) {
				return $geo;
			}
			$coords = array( $geo['lat'], $geo['lon'] );
			$place  = $geo['name'];
		} else {
			$place = $location;
		}

		$temp_unit = 'imperial' === $units ? 'fahrenheit' : 'celsius';
		$wind_unit = 'imperial' === $units ? 'mph' : 'kmh';

		$args = array(
			'latitude'        => $coords[0],
			'longitude'       => $coords[1],
			'current'         => 'temperature_2m,relative_humidity_2m,weather_code,wind_speed_10m',
			'temperature_unit' => $temp_unit,
			'wind_speed_unit'  => $wind_unit,
			'timezone'         => 'auto',
		);
		if ( $with_forecast ) {
			$args['daily']         = 'weather_code,temperature_2m_max,temperature_2m_min';
			$args['forecast_days'] = 4; // today + 3.
		}

		$url  = add_query_arg( $args, 'https://api.open-meteo.com/v1/forecast' );
		$body = self::request( $url );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( empty( $body['current'] ) || ! isset( $body['current']['temperature_2m'] ) ) {
			return new \WP_Error( 'rjp_om_shape', __( 'Weather data unavailable for this location.', 'rjp-blocks' ) );
		}

		$cur  = $body['current'];
		$code = (int) ( $cur['weather_code'] ?? 0 );
		$data = array(
			'provider' => 'open-meteo',
			'place'    => $place,
			'units'    => $units,
			'current'  => array(
				'temp'        => round( (float) $cur['temperature_2m'] ),
				'description' => self::wmo_description( $code ),
				'icon'        => self::wmo_icon( $code ),
				'wind'        => array(
					'value' => round( (float) ( $cur['wind_speed_10m'] ?? 0 ) ),
					'unit'  => 'imperial' === $units ? 'mph' : 'km/h',
				),
				'humidity'    => isset( $cur['relative_humidity_2m'] ) ? (int) $cur['relative_humidity_2m'] : null,
			),
			'forecast' => array(),
		);

		if ( $with_forecast && ! empty( $body['daily']['time'] ) ) {
			$daily = $body['daily'];
			$count = count( $daily['time'] );
			for ( $i = 1; $i < $count && count( $data['forecast'] ) < 3; $i++ ) { // Skip index 0 (today).
				$fcode = (int) ( $daily['weather_code'][ $i ] ?? 0 );
				$data['forecast'][] = array(
					'day'         => self::day_label( (string) $daily['time'][ $i ] ),
					'min'         => round( (float) ( $daily['temperature_2m_min'][ $i ] ?? 0 ) ),
					'max'         => round( (float) ( $daily['temperature_2m_max'][ $i ] ?? 0 ) ),
					'icon'        => self::wmo_icon( $fcode ),
					'description' => self::wmo_description( $fcode ),
				);
			}
		}

		return $data;
	}

	/**
	 * Resolve a place name to coordinates via Open-Meteo's free geocoder.
	 *
	 * Accepts "City" or "City,CC"; the country segment is used to disambiguate.
	 *
	 * @param string $location Location string.
	 * @return array{lat:float,lon:float,name:string}|\WP_Error
	 */
	private static function open_meteo_geocode( string $location ) {
		$parts   = array_map( 'trim', explode( ',', $location, 2 ) );
		$name    = $parts[0];
		$country = $parts[1] ?? '';

		$url = add_query_arg(
			array(
				'name'     => rawurlencode( $name ),
				'count'    => 5,
				'language' => 'en',
				'format'   => 'json',
			),
			'https://geocoding-api.open-meteo.com/v1/search'
		);

		$body = self::request( $url );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( empty( $body['results'] ) ) {
			return new \WP_Error( 'rjp_geo_notfound', __( 'Location not found.', 'rjp-blocks' ) );
		}

		$results = $body['results'];
		$match   = $results[0];

		// If a country code was supplied, prefer a matching result.
		if ( '' !== $country ) {
			foreach ( $results as $result ) {
				if ( isset( $result['country_code'] ) && strcasecmp( $result['country_code'], $country ) === 0 ) {
					$match = $result;
					break;
				}
			}
		}

		if ( ! isset( $match['latitude'], $match['longitude'] ) ) {
			return new \WP_Error( 'rjp_geo_shape', __( 'Location not found.', 'rjp-blocks' ) );
		}

		$label = (string) ( $match['name'] ?? $name );
		if ( ! empty( $match['country_code'] ) ) {
			$label .= ', ' . $match['country_code'];
		}

		return array(
			'lat'  => (float) $match['latitude'],
			'lon'  => (float) $match['longitude'],
			'name' => $label,
		);
	}

	/**
	 * WMO weather interpretation code → human description.
	 *
	 * @param int $code WMO code.
	 * @return string
	 */
	private static function wmo_description( int $code ): string {
		$map = array(
			0  => __( 'Clear sky', 'rjp-blocks' ),
			1  => __( 'Mainly clear', 'rjp-blocks' ),
			2  => __( 'Partly cloudy', 'rjp-blocks' ),
			3  => __( 'Overcast', 'rjp-blocks' ),
			45 => __( 'Fog', 'rjp-blocks' ),
			48 => __( 'Depositing rime fog', 'rjp-blocks' ),
			51 => __( 'Light drizzle', 'rjp-blocks' ),
			53 => __( 'Moderate drizzle', 'rjp-blocks' ),
			55 => __( 'Dense drizzle', 'rjp-blocks' ),
			56 => __( 'Light freezing drizzle', 'rjp-blocks' ),
			57 => __( 'Dense freezing drizzle', 'rjp-blocks' ),
			61 => __( 'Slight rain', 'rjp-blocks' ),
			63 => __( 'Moderate rain', 'rjp-blocks' ),
			65 => __( 'Heavy rain', 'rjp-blocks' ),
			66 => __( 'Light freezing rain', 'rjp-blocks' ),
			67 => __( 'Heavy freezing rain', 'rjp-blocks' ),
			71 => __( 'Slight snowfall', 'rjp-blocks' ),
			73 => __( 'Moderate snowfall', 'rjp-blocks' ),
			75 => __( 'Heavy snowfall', 'rjp-blocks' ),
			77 => __( 'Snow grains', 'rjp-blocks' ),
			80 => __( 'Slight rain showers', 'rjp-blocks' ),
			81 => __( 'Moderate rain showers', 'rjp-blocks' ),
			82 => __( 'Violent rain showers', 'rjp-blocks' ),
			85 => __( 'Slight snow showers', 'rjp-blocks' ),
			86 => __( 'Heavy snow showers', 'rjp-blocks' ),
			95 => __( 'Thunderstorm', 'rjp-blocks' ),
			96 => __( 'Thunderstorm with slight hail', 'rjp-blocks' ),
			99 => __( 'Thunderstorm with heavy hail', 'rjp-blocks' ),
		);
		return $map[ $code ] ?? __( 'Unknown', 'rjp-blocks' );
	}

	/**
	 * WMO weather interpretation code → emoji.
	 *
	 * @param int $code WMO code.
	 * @return string
	 */
	private static function wmo_icon( int $code ): string {
		if ( 0 === $code ) {
			return '☀️';
		}
		if ( $code <= 2 ) {
			return '🌤️';
		}
		if ( 3 === $code ) {
			return '☁️';
		}
		if ( $code <= 48 ) {
			return '🌫️';
		}
		if ( $code <= 57 ) {
			return '🌦️';
		}
		if ( $code <= 67 ) {
			return '🌧️';
		}
		if ( $code <= 77 ) {
			return '❄️';
		}
		if ( $code <= 82 ) {
			return '🌧️';
		}
		if ( $code <= 86 ) {
			return '🌨️';
		}
		return '⛈️';
	}

	/* ---------------------------------------------------------------------
	 * Shared helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Normalize OWM wind speed to a display value + unit. OWM reports m/s for
	 * metric and mph for imperial; we surface km/h for metric to match the
	 * Open-Meteo output.
	 *
	 * @param float  $speed Raw speed.
	 * @param string $units Units.
	 * @return array{value:int,unit:string}
	 */
	private static function normalize_wind( float $speed, string $units ): array {
		if ( 'imperial' === $units ) {
			return array(
				'value' => (int) round( $speed ),
				'unit'  => 'mph',
			);
		}
		return array(
			'value' => (int) round( $speed * 3.6 ), // m/s → km/h.
			'unit'  => 'km/h',
		);
	}

	/**
	 * Short weekday label (e.g. "Mon") for a Y-m-d date, localized.
	 *
	 * @param string $date Y-m-d date.
	 * @return string
	 */
	private static function day_label( string $date ): string {
		$ts = strtotime( $date . ' 12:00:00' );
		if ( false === $ts ) {
			return $date;
		}
		return wp_date( 'D', $ts );
	}
}
