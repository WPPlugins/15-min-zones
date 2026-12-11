<?php
/**
 * Cliente OpenRouteService Isochrones + fallback aproximado (solo demo/debug).
 *
 * Nunca se llama en checkout: solo al generar en admin. El polígono se guarda
 * como GeoJSON de zona y el matching sigue siendo point-in-polygon.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Isochrones ORS / approx.
 */
class Cobertura_Local_ORS_Client {

	const OPTION_KEY          = 'cobertura_local_ors_key';
	const OPTION_ALLOW_APPROX = 'cobertura_local_allow_approx_isochrone';
	const OPTION_LAST_OK      = 'cobertura_local_ors_last_ok';
	const OPTION_STATUS       = 'cobertura_local_ors_status';
	const RATE_TRANSIENT      = 'cobertura_local_ors_rate';
	const RATE_SECONDS        = 3;
	const API_BASE            = 'https://api.heigit.org/openrouteservice/v2/isochrones/';
	const SIGNUP_URL          = 'https://account.heigit.org/signup';

	/**
	 * Perfiles soportados (clave interna → perfil ORS).
	 *
	 * @return array<string, array{ors:string,label:string}>
	 */
	public static function profiles() {
		return array(
			'cycling-regular'  => array(
				'ors'   => 'cycling-regular',
				'label' => __( 'Bike', '15-min-zones' ),
			),
			'cycling-electric' => array(
				'ors'   => 'cycling-electric',
				'label' => __( 'E-bike', '15-min-zones' ),
			),
			'driving-car'      => array(
				'ors'   => 'driving-car',
				'label' => __( 'Van / car', '15-min-zones' ),
			),
		);
	}

	/**
	 * Minutos permitidos en el MVP.
	 *
	 * @return int[]
	 */
	public static function allowed_minutes() {
		return array( 5, 10, 15, 20, 30, 45, 60 );
	}

	/**
	 * Ruta del archivo local de clave (fuera del tracking git).
	 *
	 * Busca `WOO/data/ors-key.local` relativo al plugin (repo) o junto a wp-config.
	 *
	 * @return string[] Candidatos existentes o posibles.
	 */
	public static function local_key_file_candidates() {
		$candidates = array();

		// Plugin en repo: .../WOO/cobertura-local → .../WOO/data/ors-key.local
		$plugin_data = dirname( COBERTURA_LOCAL_PATH ) . '/data/ors-key.local';
		$candidates[] = wp_normalize_path( $plugin_data );

		if ( defined( 'ABSPATH' ) ) {
			$candidates[] = wp_normalize_path( ABSPATH . 'ors-key.local' );
			$candidates[] = wp_normalize_path( dirname( ABSPATH ) . '/ors-key.local' );
		}

		return array_values( array_unique( $candidates ) );
	}

	/**
	 * Lee clave desde archivo local (una línea, sin comillas). Nunca se versiona.
	 *
	 * @return string
	 */
	public static function get_api_key_from_local_file() {
		foreach ( self::local_key_file_candidates() as $path ) {
			if ( ! is_string( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $raw ) {
				continue;
			}
			$line = trim( (string) preg_replace( '/\R.*/', '', $raw ) );
			$line = trim( $line, " \t\"'" );
			if ( '' !== $line && 0 !== strpos( $line, '#' ) ) {
				return $line;
			}
		}
		return '';
	}

	/**
	 * Resuelve la API key: constante → env → archivo local → opción WP.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		if ( defined( 'COBERTURA_LOCAL_ORS_KEY' ) && COBERTURA_LOCAL_ORS_KEY ) {
			return trim( (string) COBERTURA_LOCAL_ORS_KEY );
		}

		foreach ( array( 'ORS_API_KEY', 'COBERTURA_LOCAL_ORS_KEY', 'OPENROUTESERVICE_API_KEY' ) as $env_name ) {
			$env = getenv( $env_name );
			if ( is_string( $env ) && '' !== trim( $env ) ) {
				return trim( $env );
			}
		}

		$from_file = self::get_api_key_from_local_file();
		if ( '' !== $from_file ) {
			return $from_file;
		}

		$key = get_option( self::OPTION_KEY, '' );
		return is_string( $key ) ? trim( $key ) : '';
	}

	/**
	 * Origen de la clave activa (para UI; sin revelar el valor).
	 *
	 * @return string constant|env|file|option|none
	 */
	public static function get_api_key_source() {
		if ( defined( 'COBERTURA_LOCAL_ORS_KEY' ) && COBERTURA_LOCAL_ORS_KEY ) {
			return 'constant';
		}
		foreach ( array( 'ORS_API_KEY', 'COBERTURA_LOCAL_ORS_KEY', 'OPENROUTESERVICE_API_KEY' ) as $env_name ) {
			$env = getenv( $env_name );
			if ( is_string( $env ) && '' !== trim( $env ) ) {
				return 'env';
			}
		}
		if ( '' !== self::get_api_key_from_local_file() ) {
			return 'file';
		}
		$key = get_option( self::OPTION_KEY, '' );
		if ( is_string( $key ) && '' !== trim( $key ) ) {
			return 'option';
		}
		return 'none';
	}

	/**
	 * ¿Hay clave configurada?
	 *
	 * @return bool
	 */
	public static function has_api_key() {
		return '' !== self::get_api_key();
	}

	/**
	 * ¿Se permite isócrona aproximada sin ORS?
	 *
	 * Producción: OFF por defecto. Requiere la opción marcada Y WP_DEBUG
	 * (o WP-CLI para seeds de demo Local). WP_DEBUG solo ya no basta.
	 *
	 * @return bool
	 */
	public static function allow_approx() {
		$opt = (bool) get_option( self::OPTION_ALLOW_APPROX, false );
		if ( ! $opt ) {
			return false;
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			return true;
		}
		// Seeds / verify en Local vía WP-CLI.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		return false;
	}

	/**
	 * Estado de conexión para la UI de Ajustes.
	 *
	 * @return array{code:string,label:string,detail:string}
	 */
	public static function connection_status() {
		if ( ! self::has_api_key() ) {
			return array(
				'code'   => 'no_key',
				'label'  => __( 'No key', '15-min-zones' ),
				'detail' => sprintf(
					/* translators: %s: signup URL */
					__( 'Paste an OpenRouteService key or sign up for free at %s.', '15-min-zones' ),
					self::SIGNUP_URL
				),
			);
		}

		$stored = get_option( self::OPTION_STATUS, array() );
		if ( is_array( $stored ) && ! empty( $stored['code'] ) ) {
			$code = (string) $stored['code'];
			if ( 'ok' === $code ) {
				return array(
					'code'   => 'ok',
					'label'  => __( 'Connected', '15-min-zones' ),
					'detail' => ! empty( $stored['detail'] )
						? (string) $stored['detail']
						: __( 'Last check with OpenRouteService was successful.', '15-min-zones' ),
				);
			}
			if ( 'quota' === $code ) {
				return array(
					'code'   => 'quota',
					'label'  => __( 'Quota error', '15-min-zones' ),
					'detail' => ! empty( $stored['detail'] )
						? (string) $stored['detail']
						: __( 'OpenRouteService quota or rate limit reached.', '15-min-zones' ),
				);
			}
			if ( 'auth' === $code ) {
				return array(
					'code'   => 'auth',
					'label'  => __( 'Invalid key', '15-min-zones' ),
					'detail' => ! empty( $stored['detail'] )
						? (string) $stored['detail']
						: __( 'OpenRouteService rejected the key.', '15-min-zones' ),
				);
			}
			if ( 'error' === $code ) {
				return array(
					'code'   => 'error',
					'label'  => __( 'Network / API error', '15-min-zones' ),
					'detail' => ! empty( $stored['detail'] )
						? (string) $stored['detail']
						: __( 'The last request to OpenRouteService couldn\'t be completed.', '15-min-zones' ),
				);
			}
		}

		return array(
			'code'   => 'ready',
			'label'  => __( 'Key added', '15-min-zones' ),
			'detail' => __( 'Press “Test connection” to verify the key with OpenRouteService.', '15-min-zones' ),
		);
	}

	/**
	 * Guarda estado de conexión (sin secretos).
	 *
	 * @param string $code   ok|quota|auth|error|no_key.
	 * @param string $detail Mensaje corto.
	 */
	protected static function store_status( $code, $detail = '' ) {
		update_option(
			self::OPTION_STATUS,
			array(
				'code'   => sanitize_key( $code ),
				'detail' => sanitize_text_field( $detail ),
				'at'     => time(),
			),
			false
		);
	}

	/**
	 * Cachea parámetros de la última isócrona ORS correcta.
	 *
	 * @param float  $lat     Lat.
	 * @param float  $lng     Lng.
	 * @param int    $minutes Minutos.
	 * @param string $profile Perfil.
	 */
	protected static function cache_last_ok( $lat, $lng, $minutes, $profile ) {
		update_option(
			self::OPTION_LAST_OK,
			array(
				'lat'     => (float) $lat,
				'lng'     => (float) $lng,
				'minutes' => (int) $minutes,
				'profile' => sanitize_key( $profile ),
				'at'      => time(),
			),
			false
		);
	}

	/**
	 * Última petición ORS correcta (params).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get_last_ok() {
		$raw = get_option( self::OPTION_LAST_OK, null );
		return is_array( $raw ) ? $raw : null;
	}

	/**
	 * Prueba la clave con una isócrona mínima (5 min bici desde Sol).
	 * No guarda zona; solo valida HTTP/auth/cuota.
	 *
	 * @return true|\WP_Error
	 */
	public static function test_connection() {
		if ( ! self::has_api_key() ) {
			self::store_status( 'no_key', __( 'No key set.', '15-min-zones' ) );
			return new WP_Error(
				'cobertura_local_no_key',
				__( 'The OpenRouteService key is missing. Sign up for free at openrouteservice.org and paste it in Settings.', '15-min-zones' )
			);
		}

		$limited = self::check_rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// Punto fijo Sol — petición barata solo para validar la clave.
		$result = self::request_ors( 40.4168, -3.7038, 5, 'cycling-regular' );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( 'cobertura_local_ors_auth' === $code ) {
				self::store_status( 'auth', $result->get_error_message() );
			} elseif ( 'cobertura_local_ors_quota' === $code ) {
				self::store_status( 'quota', $result->get_error_message() );
			} else {
				self::store_status( 'error', $result->get_error_message() );
			}
			return $result;
		}

		self::store_status( 'ok', __( 'Connected to OpenRouteService.', '15-min-zones' ) );
		self::cache_last_ok( 40.4168, -3.7038, 5, 'cycling-regular' );
		return true;
	}

	/**
	 * Genera isócrona: ORS si hay key; si no, approx solo si permitido.
	 *
	 * @param float  $lat     Latitud origen.
	 * @param float  $lng     Longitud origen.
	 * @param int    $minutes Minutos.
	 * @param string $profile Clave de perfil (cycling-regular|cycling-electric|driving-car).
	 * @return array{geojson:array,meta:array}|\WP_Error
	 */
	public static function generate( $lat, $lng, $minutes, $profile ) {
		$lat     = (float) $lat;
		$lng     = (float) $lng;
		$minutes = (int) $minutes;
		$profile = sanitize_key( $profile );

		$profiles = self::profiles();
		if ( ! isset( $profiles[ $profile ] ) ) {
			return new WP_Error(
				'cobertura_local_profile',
				__( 'Invalid travel mode. Choose bike, e-bike or van/car.', '15-min-zones' )
			);
		}

		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return new WP_Error(
				'cobertura_local_origin',
				__( 'Invalid starting point. Click the map to mark it.', '15-min-zones' )
			);
		}

		if ( ! in_array( $minutes, self::allowed_minutes(), true ) ) {
			return new WP_Error(
				'cobertura_local_minutes',
				__( 'Invalid minutes. Use 5, 10, 15, 20, 30, 45 or 60.', '15-min-zones' )
			);
		}

		if ( self::has_api_key() ) {
			$limited = self::check_rate_limit();
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
			$result = self::request_ors( $lat, $lng, $minutes, $profiles[ $profile ]['ors'] );
			if ( ! is_wp_error( $result ) ) {
				self::store_status( 'ok', __( 'Zone calculated with real travel times.', '15-min-zones' ) );
				self::cache_last_ok( $lat, $lng, $minutes, $profile );
				return $result;
			}

			$code = $result->get_error_code();
			if ( 'cobertura_local_ors_auth' === $code ) {
				self::store_status( 'auth', $result->get_error_message() );
			} elseif ( 'cobertura_local_ors_quota' === $code ) {
				self::store_status( 'quota', $result->get_error_message() );
			} else {
				self::store_status( 'error', $result->get_error_message() );
			}

			// Si ORS falla y approx está permitido, caemos al fallback con aviso en meta.
			if ( ! self::allow_approx() ) {
				return $result;
			}
			$approx = self::build_approx( $lat, $lng, $minutes, $profile );
			if ( is_wp_error( $approx ) ) {
				return $result;
			}
			$approx['meta']['ors_error'] = $result->get_error_message();
			$approx['meta']['fallback']  = true;
			return $approx;
		}

		if ( ! self::allow_approx() ) {
			return new WP_Error(
				'cobertura_local_no_key',
				sprintf(
					/* translators: %s: signup URL */
					__( 'OpenRouteService isn\'t connected. Paste your key in WooCommerce → 15 Min Zones → Settings. It\'s free: %s', '15-min-zones' ),
					self::SIGNUP_URL
				)
			);
		}

		return self::build_approx( $lat, $lng, $minutes, $profile );
	}

	/**
	 * Genera varios anillos (p. ej. 10/20/30 min) desde un origen.
	 *
	 * Con clave ORS: una sola petición. Sin clave: aproximados si están permitidos.
	 *
	 * @param float  $lat          Latitud origen.
	 * @param float  $lng          Longitud origen.
	 * @param int[]  $minutes_list Minutos de cada anillo.
	 * @param string $profile      Perfil interno.
	 * @return array<int, array{geojson:array,meta:array}>|\WP_Error Indexado por minutos.
	 */
	public static function generate_rings( $lat, $lng, $minutes_list, $profile ) {
		$lat          = (float) $lat;
		$lng          = (float) $lng;
		$profile      = sanitize_key( $profile );
		$minutes_list = array_values( array_unique( array_map( 'intval', (array) $minutes_list ) ) );
		sort( $minutes_list );

		$profiles = self::profiles();
		if ( ! isset( $profiles[ $profile ] ) ) {
			return new WP_Error( 'cobertura_local_profile', __( 'Invalid travel mode. Choose bike, e-bike or van/car.', '15-min-zones' ) );
		}
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ( 0.0 === $lat && 0.0 === $lng ) ) {
			return new WP_Error( 'cobertura_local_origin', __( 'We couldn\'t find the starting point. Check your shop address.', '15-min-zones' ) );
		}
		if ( empty( $minutes_list ) ) {
			return new WP_Error( 'cobertura_local_minutes', __( 'Choose at least one ring.', '15-min-zones' ) );
		}
		foreach ( $minutes_list as $m ) {
			if ( ! in_array( $m, self::allowed_minutes(), true ) ) {
				return new WP_Error( 'cobertura_local_minutes', __( 'Invalid minutes. Use 5, 10, 15, 20, 30, 45 or 60.', '15-min-zones' ) );
			}
		}

		$approx_all = static function () use ( $lat, $lng, $minutes_list, $profile ) {
			$out = array();
			foreach ( $minutes_list as $m ) {
				$r = Cobertura_Local_ORS_Client::build_approx( $lat, $lng, $m, $profile );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$out[ $m ] = $r;
			}
			return $out;
		};

		if ( self::has_api_key() ) {
			$limited = self::check_rate_limit();
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
			$result = self::request_ors_many( $lat, $lng, $minutes_list, $profiles[ $profile ]['ors'] );
			if ( ! is_wp_error( $result ) ) {
				self::store_status( 'ok', __( 'Zone calculated with real travel times.', '15-min-zones' ) );
				self::cache_last_ok( $lat, $lng, max( $minutes_list ), $profile );
				return $result;
			}
			$code = $result->get_error_code();
			if ( 'cobertura_local_ors_auth' === $code ) {
				self::store_status( 'auth', $result->get_error_message() );
			} elseif ( 'cobertura_local_ors_quota' === $code ) {
				self::store_status( 'quota', $result->get_error_message() );
			} else {
				self::store_status( 'error', $result->get_error_message() );
			}
			return self::allow_approx() ? $approx_all() : $result;
		}

		if ( ! self::allow_approx() ) {
			return new WP_Error(
				'cobertura_local_no_key',
				sprintf(
					/* translators: %s: signup URL */
					__( 'To generate real rings you need the free OpenRouteService key. Add it in Settings. Free sign-up: %s', '15-min-zones' ),
					self::SIGNUP_URL
				)
			);
		}
		return $approx_all();
	}

	/**
	 * Rate-limit simple por usuario/IP (admin).
	 *
	 * @return true|\WP_Error
	 */
	protected static function check_rate_limit() {
		$user = get_current_user_id();
		$key  = self::RATE_TRANSIENT . '_' . ( $user ? $user : md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'cli' ) );
		if ( get_transient( $key ) ) {
			return new WP_Error(
				'cobertura_local_rate',
				__( 'Too many requests in a row. Wait a few seconds and try again (OpenRouteService limit).', '15-min-zones' )
			);
		}
		set_transient( $key, 1, self::RATE_SECONDS );
		return true;
	}

	/**
	 * Llama a ORS Isochrones.
	 *
	 * @param float  $lat         Lat.
	 * @param float  $lng         Lng.
	 * @param int    $minutes     Minutos.
	 * @param string $ors_profile Perfil ORS en URL.
	 * @return array{geojson:array,meta:array}|\WP_Error
	 */
	protected static function request_ors( $lat, $lng, $minutes, $ors_profile ) {
		$many = self::request_ors_many( $lat, $lng, array( (int) $minutes ), $ors_profile );
		if ( is_wp_error( $many ) ) {
			return $many;
		}
		return $many[ (int) $minutes ];
	}

	/**
	 * Llama a ORS Isochrones con varios rangos en UNA petición (anillos).
	 *
	 * @param float  $lat         Lat.
	 * @param float  $lng         Lng.
	 * @param int[]  $minutes     Lista de minutos.
	 * @param string $ors_profile Perfil ORS en URL.
	 * @return array<int, array{geojson:array,meta:array}>|\WP_Error Indexado por minutos.
	 */
	protected static function request_ors_many( $lat, $lng, $minutes_list, $ors_profile ) {
		$minutes_list = array_values( array_unique( array_map( 'intval', (array) $minutes_list ) ) );
		sort( $minutes_list );
		$url  = self::API_BASE . rawurlencode( $ors_profile );
		$body = wp_json_encode(
			array(
				'locations'     => array( array( $lng, $lat ) ),
				'range'         => array_map(
					static function ( $m ) {
						return $m * 60;
					},
					$minutes_list
				),
				'range_type'    => 'time',
				'location_type' => 'start',
				'smoothing'     => 0.3,
				'attributes'    => array( 'area' ),
			)
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization' => self::get_api_key(),
					'Content-Type'  => 'application/json; charset=utf-8',
					'Accept'        => 'application/json, application/geo+json, application/gpx+xml, img/png; charset=utf-8',
					'User-Agent'    => 'CoberturaLocal/' . COBERTURA_LOCAL_VERSION . ' (WooCommerce; isochrones)',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'cobertura_local_ors_http',
				sprintf(
					/* translators: %s: error message */
					__( 'Couldn\'t reach OpenRouteService (network): %s. Check the connection and try again.', '15-min-zones' ),
					$response->get_error_message()
				)
			);
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw      = wp_remote_retrieve_body( $response );
		$decoded  = json_decode( $raw, true );
		$features = is_array( $decoded ) && ! empty( $decoded['features'] ) ? $decoded['features'] : array();

		if ( 401 === $code || 403 === $code ) {
			return new WP_Error(
				'cobertura_local_ors_auth',
				__( 'OpenRouteService key rejected (401/403). Check the key in Settings or generate a new one at openrouteservice.org.', '15-min-zones' )
			);
		}

		if ( 429 === $code ) {
			return new WP_Error(
				'cobertura_local_ors_quota',
				__( 'OpenRouteService quota used up or rate limit reached (429). Wait a while or upgrade the free plan. Everything else keeps working; no zone was saved.', '15-min-zones' )
			);
		}

		if ( $code < 200 || $code >= 300 || empty( $features[0]['geometry'] ) ) {
			$msg = '';
			if ( is_array( $decoded ) ) {
				if ( ! empty( $decoded['error']['message'] ) ) {
					$msg = (string) $decoded['error']['message'];
				} elseif ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
					$msg = $decoded['error'];
				}
			}
			return new WP_Error(
				'cobertura_local_ors_fail',
				$msg
					? sprintf(
						/* translators: 1: HTTP code, 2: API message */
						__( 'OpenRouteService failed (HTTP %1$d): %2$s', '15-min-zones' ),
						$code,
						$msg
					)
					: sprintf(
						/* translators: %d: HTTP code */
						__( 'OpenRouteService didn\'t return a valid zone (error %d). Try again in a minute.', '15-min-zones' ),
						$code
					)
			);
		}

		$label = $ors_profile;
		foreach ( self::profiles() as $internal => $p ) {
			if ( $p['ors'] === $ors_profile ) {
				$label = $p['label'];
				break;
			}
		}

		// ORS devuelve un feature por rango; properties.value = segundos.
		$by_seconds = array();
		foreach ( $features as $i => $feature ) {
			if ( empty( $feature['geometry'] ) ) {
				continue;
			}
			$secs = isset( $feature['properties']['value'] )
				? (int) round( (float) $feature['properties']['value'] )
				: ( isset( $minutes_list[ $i ] ) ? $minutes_list[ $i ] * 60 : 0 );
			$by_seconds[ $secs ] = $feature['geometry'];
		}

		$out = array();
		foreach ( $minutes_list as $minutes ) {
			if ( empty( $by_seconds[ $minutes * 60 ] ) ) {
				return new WP_Error(
					'cobertura_local_ors_fail',
					sprintf(
						/* translators: %d: minutes */
						__( 'OpenRouteService didn\'t return the %d min ring.', '15-min-zones' ),
						$minutes
					)
				);
			}
			$out[ $minutes ] = self::ors_result( $lat, $lng, $minutes, $ors_profile, $label, $by_seconds[ $minutes * 60 ] );
		}
		return $out;
	}

	/**
	 * Empaqueta una geometría ORS en el formato de zona (geojson + meta).
	 *
	 * @param float  $lat         Lat.
	 * @param float  $lng         Lng.
	 * @param int    $minutes     Minutos.
	 * @param string $ors_profile Perfil ORS.
	 * @param string $label       Etiqueta del modo.
	 * @param array  $geometry    Geometría GeoJSON.
	 * @return array{geojson:array,meta:array}
	 */
	protected static function ors_result( $lat, $lng, $minutes, $ors_profile, $label, $geometry ) {
		$geojson = array(
			'type'       => 'Feature',
			'properties' => array(
				'name'        => sprintf(
					/* translators: 1: minutes, 2: mode label */
					__( '%1$d min · %2$s', '15-min-zones' ),
					$minutes,
					$label
				),
				'source'      => 'ors',
				'profile'     => $ors_profile,
				'minutes'     => $minutes,
				'origin'      => array(
					'lat' => $lat,
					'lng' => $lng,
				),
				'approximate' => false,
				'label'       => __( 'Real travel time', '15-min-zones' ),
			),
			'geometry'   => $geometry,
		);

		return array(
			'geojson' => $geojson,
			'meta'    => array(
				'origin'      => array(
					'lat' => $lat,
					'lng' => $lng,
				),
				'minutes'     => $minutes,
				'profile'     => $ors_profile,
				'source'      => 'ors',
				'approximate' => false,
				'label'       => __( 'Real travel time', '15-min-zones' ),
			),
		);
	}

	/**
	 * Isócrona aproximada: círculo irregular tipo estrella (solo demo/debug).
	 *
	 * Radios orientativos urbanos ES: bici ~12 km/h, e-bike ~18, coche ~28.
	 *
	 * @param float  $lat     Lat.
	 * @param float  $lng     Lng.
	 * @param int    $minutes Minutos.
	 * @param string $profile Perfil interno.
	 * @return array{geojson:array,meta:array}|\WP_Error
	 */
	public static function build_approx( $lat, $lng, $minutes, $profile ) {
		$speeds_kmh = array(
			'cycling-regular'  => 12.0,
			'cycling-electric' => 18.0,
			'driving-car'      => 28.0,
		);
		$speed     = isset( $speeds_kmh[ $profile ] ) ? $speeds_kmh[ $profile ] : 12.0;
		$radius_km = ( $speed * $minutes ) / 60.0;
		// Tope suave para no dibujar media ciudad en demo.
		$radius_km = max( 0.4, min( $radius_km, 25.0 ) );

		// Más vértices + armónicos asimétricos → menos “círculo perfecto” en demos.
		$points = 72;
		$ring   = array();
		$seed   = (int) round( ( $lat * 10000 ) + ( $lng * 10000 ) + ( $minutes * 17 ) );
		$phase  = ( $seed % 360 ) * M_PI / 180.0;

		for ( $i = 0; $i < $points; $i++ ) {
			$angle = ( 2 * M_PI * $i ) / $points;
			$noise = ( ( ( $seed * ( $i + 3 ) * 13 ) % 1000 ) / 1000.0 ) - 0.5;
			// Corredores “viarios”: lóbulos largos + dentado fino.
			$wobble = 0.72
				+ 0.14 * sin( 2 * $angle + $phase )
				+ 0.10 * cos( 3 * $angle - $phase * 0.7 )
				+ 0.07 * sin( 5 * $angle + 0.9 )
				+ 0.05 * cos( 8 * $angle + ( $seed % 5 ) )
				+ 0.04 * sin( 11 * $angle )
				+ 0.06 * $noise;
			$r      = $radius_km * max( 0.55, min( 1.15, $wobble ) );
			$ring[] = self::destination_point( $lat, $lng, $angle, $r );
		}
		$ring[] = $ring[0];

		$profiles = self::profiles();
		$label    = isset( $profiles[ $profile ] ) ? $profiles[ $profile ]['label'] : $profile;
		$name     = sprintf(
			/* translators: 1: minutes, 2: mode label */
			__( '%1$d min %2$s (approximate, demo only)', '15-min-zones' ),
			$minutes,
			$label
		);

		$geojson = array(
			'type'       => 'Feature',
			'properties' => array(
				'name'        => $name,
				'source'      => 'approx',
				'profile'     => $profile,
				'minutes'     => $minutes,
				'origin'      => array(
					'lat' => $lat,
					'lng' => $lng,
				),
				'approximate' => true,
				'label'       => __( 'approximate (for testing only)', '15-min-zones' ),
			),
			'geometry'   => array(
				'type'        => 'Polygon',
				'coordinates' => array( $ring ),
			),
		);

		return array(
			'geojson' => $geojson,
			'meta'    => array(
				'origin'      => array(
					'lat' => $lat,
					'lng' => $lng,
				),
				'minutes'     => $minutes,
				'profile'     => $profile,
				'source'      => 'approx',
				'approximate' => true,
				'label'       => __( 'approximate (for testing only)', '15-min-zones' ),
			),
		);
	}

	/**
	 * Punto a distancia (km) y rumbo (radianes desde norte, sentido horario→este).
	 * Coordenadas GeoJSON: [lng, lat].
	 *
	 * @param float $lat          Lat origen.
	 * @param float $lng          Lng origen.
	 * @param float $bearing_rad  Rumbo desde este? Usamos ángulo matemático desde este (0=E).
	 * @param float $distance_km  Distancia km.
	 * @return array{0:float,1:float} [lng, lat]
	 */
	protected static function destination_point( $lat, $lng, $bearing_rad, $distance_km ) {
		// bearing_rad 0 = este (ángulo polar estándar del bucle).
		$earth = 6371.0;
		$lat1  = deg2rad( $lat );
		$lng1  = deg2rad( $lng );
		// Convertir ángulo matemático (desde este) a rumbo geodésico (desde norte).
		$brng = ( M_PI / 2 ) - $bearing_rad;
		$ang  = $distance_km / $earth;

		$lat2 = asin( sin( $lat1 ) * cos( $ang ) + cos( $lat1 ) * sin( $ang ) * cos( $brng ) );
		$lng2 = $lng1 + atan2(
			sin( $brng ) * sin( $ang ) * cos( $lat1 ),
			cos( $ang ) - sin( $lat1 ) * sin( $lat2 )
		);

		return array( rad2deg( $lng2 ), rad2deg( $lat2 ) );
	}
}
