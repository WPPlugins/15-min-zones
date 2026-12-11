<?php
/**
 * Geocodificación Nominatim con caché (compartida checkout + checker).
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Nominatim helper.
 */
class Cobertura_Local_Geocoder {

	const CACHE_TTL = WEEK_IN_SECONDS;

	/**
	 * ¿Está ya en caché (encontrada o no)? Así no cuenta como búsqueda nueva.
	 *
	 * @param string $query Dirección.
	 * @return bool
	 */
	public static function is_cached( $query ) {
		return false !== get_transient( 'cobertura_local_geo_' . md5( strtolower( trim( (string) $query ) ) ) );
	}

	/**
	 * Geocodifica una dirección libre.
	 *
	 * @param string $query Dirección.
	 * @return array{lat:float,lon:float,label?:string}|null
	 */
	public static function geocode( $query ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return null;
		}

		$cache_key = 'cobertura_local_geo_' . md5( strtolower( $query ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['lat'], $cached['lon'] ) ) {
			return $cached;
		}
		if ( 'miss' === $cached ) {
			return null; // Ya se buscó hace poco y no existe.
		}

		$url = add_query_arg(
			array(
				'q'      => $query,
				'format' => 'json',
				'limit'  => 1,
			),
			'https://nominatim.openstreetmap.org/search'
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 8,
				'headers' => array(
					'User-Agent' => 'CoberturaLocal/' . COBERTURA_LOCAL_VERSION . ' (WooCommerce; contacto local-dev)',
					'Accept'     => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $body ) && empty( $body ) ) {
			set_transient( $cache_key, 'miss', 6 * HOUR_IN_SECONDS ); // No encontrada: no repetir la búsqueda en cada carga.
			return null;
		}
		if ( 200 !== $code || empty( $body[0]['lat'] ) || empty( $body[0]['lon'] ) ) {
			return null;
		}

		$coords = array(
			'lat'   => (float) $body[0]['lat'],
			'lon'   => (float) $body[0]['lon'],
			'label' => isset( $body[0]['display_name'] ) ? (string) $body[0]['display_name'] : $query,
		);

		set_transient( $cache_key, $coords, self::CACHE_TTL );
		return $coords;
	}
}
