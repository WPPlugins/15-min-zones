<?php
/**
 * Demanda sin cubrir: tabla, logging privacy-first, seed demo, retención 90 días.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Unserved demand store + REST beacon.
 */
class Cobertura_Local_Unserved {

	const TABLE_SUFFIX       = 'cobertura_local_unserved';
	const OPTION_ENABLED     = 'cobertura_local_log_unserved';
	const OPTION_DB_VERSION  = 'cobertura_local_unserved_db_version';
	const DB_VERSION         = '1';
	const RETENTION_DAYS     = 90;
	const ROUND_DECIMALS     = 3;
	const SOURCES            = array( 'checker', 'checkout' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_bootstrap' ) );
		add_action( 'cobertura_local_prune_unserved', array( __CLASS__, 'prune' ) );

		if ( ! wp_next_scheduled( 'cobertura_local_prune_unserved' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cobertura_local_prune_unserved' );
		}
	}

	/**
	 * Admin: upgrade tabla + seed demo si vacío + default opt-in.
	 */
	public static function maybe_bootstrap() {
		self::maybe_upgrade();
		if ( '__unset__' === get_option( self::OPTION_ENABLED, '__unset__' ) ) {
			add_option( self::OPTION_ENABLED, 1, '', false );
		}
		self::since();
		self::maybe_seed_demo();
	}

	/**
	 * Activación / upgrade: crea tabla + seed si vacío.
	 */
	public static function activate() {
		self::maybe_upgrade();
		// Primera vez: ON (demo Local). Si el merchant lo apaga, se respeta.
		if ( '__unset__' === get_option( self::OPTION_ENABLED, '__unset__' ) ) {
			add_option( self::OPTION_ENABLED, 1, '', false );
		}
		self::since();
		self::maybe_seed_demo();
		self::prune();
	}

	/**
	 * Desde cuándo apuntamos búsquedas (timestamp). Se fija la primera vez.
	 * Si ya hay puntos más antiguos (instalaciones previas), manda el más antiguo.
	 *
	 * @return int
	 */
	public static function since() {
		$since = (int) get_option( 'cobertura_local_demand_since', 0 );
		if ( ! $since ) {
			$since = time();
			add_option( 'cobertura_local_demand_since', $since, '', false );
		}
		if ( self::table_exists() ) {
			global $wpdb;
			$table = self::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$first = $wpdb->get_var( "SELECT MIN(created_at) FROM {$table}" );
			if ( $first ) {
				$since = min( $since, (int) strtotime( $first . ' UTC' ) );
			}
		}
		return $since;
	}

	/**
	 * Qué puede esperar la tienda ahora mismo de sus datos.
	 * Umbrales: 14 días y 15 búsquedas para empezar a fiarse.
	 *
	 * @return array{stage:string,days:int,count:int}
	 */
	public static function maturity() {
		$days  = max( 0, (int) floor( ( time() - self::since() ) / DAY_IN_SECONDS ) );
		$count = self::count_all();
		if ( 0 === $count ) {
			$stage = 'empty';
		} elseif ( $days < 14 || $count < 15 ) {
			$stage = 'early';
		} else {
			$stage = 'ready';
		}
		/**
		 * Permite ajustar la etapa (pruebas, capturas, umbrales propios).
		 *
		 * @param array $maturity stage|days|count.
		 */
		return apply_filters(
			'cobertura_local_demand_maturity',
			array(
				'stage' => $stage,
				'days'  => $days,
				'count' => $count,
			)
		);
	}

	/**
	 * ¿Registrar demanda?
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) get_option( self::OPTION_ENABLED, 1 );
	}

	/**
	 * Nombre de tabla.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Crea/actualiza tabla con dbDelta.
	 */
	public static function maybe_upgrade() {
		$installed = (string) get_option( self::OPTION_DB_VERSION, '' );
		if ( self::DB_VERSION === $installed && self::table_exists() ) {
			return;
		}

		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			lat decimal(9,3) NOT NULL,
			lng decimal(9,3) NOT NULL,
			source varchar(20) NOT NULL DEFAULT 'checker',
			day_hash char(16) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY source (source)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
	}

	/**
	 * ¿Existe la tabla?
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return (string) $found === $table;
	}

	/**
	 * Redondea lat/lng (~100 m) y valida.
	 *
	 * @param float $lat Lat.
	 * @param float $lng Lng.
	 * @return array{lat:float,lng:float}|null
	 */
	public static function round_coords( $lat, $lng ) {
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return null;
		}
		return array(
			'lat' => round( $lat, self::ROUND_DECIMALS ),
			'lng' => round( $lng, self::ROUND_DECIMALS ),
		);
	}

	/**
	 * Hash opaco del día (sin PII): no es fecha legible.
	 *
	 * @param int|null $timestamp Unix ts.
	 * @return string
	 */
	public static function day_hash( $timestamp = null ) {
		$ts  = null === $timestamp ? time() : (int) $timestamp;
		$day = gmdate( 'Y-m-d', $ts );
		$raw = $day . '|' . wp_salt( 'auth' ) . '|cobertura_local_unserved';
		return substr( hash( 'sha256', $raw ), 0, 16 );
	}

	/**
	 * Inserta un punto (privacy-first). No guarda dirección ni email.
	 *
	 * @param float  $lat    Lat.
	 * @param float  $lng    Lng.
	 * @param string $source checker|checkout.
	 * @return int|false Insert ID o false.
	 */
	public static function log( $lat, $lng, $source = 'checker' ) {
		if ( ! self::is_enabled() ) {
			return false;
		}

		$coords = self::round_coords( $lat, $lng );
		if ( ! $coords ) {
			return false;
		}

		$source = sanitize_key( (string) $source );
		if ( ! in_array( $source, self::SOURCES, true ) ) {
			$source = 'checker';
		}

		self::maybe_upgrade();
		if ( ! self::table_exists() ) {
			return false;
		}

		// Un punto dentro de alguna zona no es demanda sin cubrir.
		foreach ( Cobertura_Local_Zones_Store::all() as $zone ) {
			if ( Cobertura_Local_Zones_Store::contains( $zone, (float) $lng, (float) $lat ) ) {
				return false;
			}
		}

		// Límite suave por IP: como mucho 200 puntos nuevos por hora (evita llenar el mapa a mano).
		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rate_key = 'cobertura_local_rate_' . md5( $ip );
		$rate     = (int) get_transient( $rate_key );
		if ( $rate >= (int) apply_filters( 'cobertura_local_unserved_hourly_limit', 200 ) ) {
			return false;
		}

		global $wpdb;
		$table    = self::table_name();
		$day_hash = self::day_hash();
		$now      = gmdate( 'Y-m-d H:i:s' );

		// Dedupe: misma celda (~100 m) + fuente + día → no spamear al arrastrar el pin.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE lat = %f AND lng = %f AND source = %s AND day_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix.
				$coords['lat'],
				$coords['lng'],
				$source,
				$day_hash
			)
		);
		if ( $exists ) {
			return (int) $exists;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			$table,
			array(
				'lat'        => $coords['lat'],
				'lng'        => $coords['lng'],
				'source'     => $source,
				'day_hash'   => $day_hash,
				'created_at' => $now,
			),
			array( '%f', '%f', '%s', '%s', '%s' )
		);

		if ( $ok ) {
			set_transient( $rate_key, $rate + 1, HOUR_IN_SECONDS );
		}
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Borra puntos > RETENTION_DAYS.
	 *
	 * @return int Filas borradas.
	 */
	public static function prune() {
		if ( ! self::table_exists() ) {
			return 0;
		}
		global $wpdb;
		$table = self::table_name();
		$days  = (int) self::RETENTION_DAYS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE created_at < (UTC_TIMESTAMP() - INTERVAL %d DAY)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix.
				$days
			)
		);
		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Cuenta total.
	 *
	 * @return int
	 */
	public static function count_all() {
		if ( ! self::table_exists() ) {
			return 0;
		}
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Cuenta del mes calendario actual (UTC).
	 *
	 * @return int
	 */
	public static function count_this_month() {
		if ( ! self::table_exists() ) {
			return 0;
		}
		global $wpdb;
		$table = self::table_name();
		$start = gmdate( 'Y-m-01 00:00:00' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix.
				$start
			)
		);
	}

	/**
	 * Puntos para el heatmap (últimos N días o todos ≤ retención).
	 *
	 * @param int $limit Máximo de filas.
	 * @return array<int, array{lat:float,lng:float,source:string,created_at:string}>
	 */
	public static function get_points( $limit = 2000 ) {
		if ( ! self::table_exists() ) {
			return array();
		}
		global $wpdb;
		$table = self::table_name();
		$limit = max( 1, min( 5000, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT lat, lng, source, created_at FROM {$table} ORDER BY created_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix.
				$limit
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'lat'        => (float) $row['lat'],
				'lng'        => (float) $row['lng'],
				'source'     => (string) $row['source'],
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Datos de DEMO (Madrid) para el heatmap. NUNCA en tiendas reales.
	 *
	 * Solo se insertan si se fuerza ($force, p. ej. desde WOO/data/setup-woo-local.php)
	 * o si el sitio define COBERTURA_LOCAL_DEMO / filtro cobertura_local_seed_demo.
	 * Todos los puntos quedan fuera de las zonas demo (anillo + 15 min bici Sol),
	 * con un foco al este (San Blas / Vicálvaro) para el simulador.
	 *
	 * @param bool $force Insertar aunque no sea sitio demo o ya haya puntos.
	 * @return int Insertados.
	 */
	public static function maybe_seed_demo( $force = false ) {
		$is_demo = (bool) apply_filters( 'cobertura_local_seed_demo', defined( 'COBERTURA_LOCAL_DEMO' ) && COBERTURA_LOCAL_DEMO );
		if ( ! $force && ! $is_demo ) {
			return 0;
		}
		self::maybe_upgrade();
		if ( ! self::table_exists() ) {
			return 0;
		}
		if ( ! $force && self::count_all() > 0 ) {
			return 0;
		}

		$seeds = array(
			// Foco este, justo fuera del anillo: San Blas / Rejas / Vicálvaro.
			array( 40.4420, -3.5850, 'checker' ),
			array( 40.4380, -3.5820, 'checker' ),
			array( 40.4450, -3.5780, 'checkout' ),
			array( 40.4330, -3.5880, 'checker' ),
			array( 40.4290, -3.5830, 'checker' ),
			array( 40.4250, -3.5900, 'checkout' ),
			array( 40.4200, -3.5860, 'checker' ),
			array( 40.4150, -3.5810, 'checker' ),
			array( 40.4100, -3.5880, 'checkout' ),
			array( 40.4480, -3.5900, 'checker' ),
			array( 40.4350, -3.5760, 'checker' ),
			array( 40.4060, -3.5840, 'checker' ),
			array( 40.4400, -3.5920, 'checkout' ),
			array( 40.4230, -3.5770, 'checker' ),
			// Norte, justo fuera: Sanchinarro / Las Tablas norte.
			array( 40.5060, -3.6650, 'checker' ),
			array( 40.5090, -3.6700, 'checkout' ),
			array( 40.5040, -3.6600, 'checker' ),
			// Lejos (no los cubre una bici): Alcobendas, Getafe, Alcorcón, Pozuelo, Coslada, Torrejón, Leganés, Las Rozas.
			array( 40.5400, -3.6400, 'checker' ),
			array( 40.3050, -3.7300, 'checkout' ),
			array( 40.3450, -3.8300, 'checker' ),
			array( 40.4350, -3.8150, 'checker' ),
			array( 40.4250, -3.5300, 'checkout' ),
			array( 40.4550, -3.4800, 'checker' ),
			array( 40.3300, -3.7600, 'checker' ),
			array( 40.4900, -3.8700, 'checker' ),
		);

		$inserted = 0;
		$now_ts   = time();
		global $wpdb;
		$table = self::table_name();

		foreach ( $seeds as $i => $p ) {
			$coords = self::round_coords( $p[0], $p[1] );
			if ( ! $coords ) {
				continue;
			}
			// Dispersa timestamps en los últimos ~28 días.
			$offset = ( $i * 37 + 11 ) % 28;
			$ts     = $now_ts - ( $offset * DAY_IN_SECONDS ) - ( ( $i * 97 ) % 86400 );
			$at     = gmdate( 'Y-m-d H:i:s', $ts );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$ok = $wpdb->insert(
				$table,
				array(
					'lat'        => $coords['lat'],
					'lng'        => $coords['lng'],
					'source'     => $p[2],
					'day_hash'   => self::day_hash( $ts ),
					'created_at' => $at,
				),
				array( '%f', '%f', '%s', '%s', '%s' )
			);
			if ( $ok ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * REST: beacon opcional + lista admin.
	 */
	public static function register_rest() {
		// El plugin registra la demanda desde «Comprobar cobertura» (servidor). Este endpoint
		// público queda apagado salvo que otro código lo pida, para que nadie llene el mapa.
		if ( ! apply_filters( 'cobertura_local_public_unserved_endpoint', false ) ) {
			return;
		}
		register_rest_route(
			Cobertura_Local_Checker::REST_NS,
			'/unserved',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_log' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'lat'    => array(
						'type'     => 'number',
						'required' => true,
					),
					'lng'    => array(
						'type'     => 'number',
						'required' => true,
					),
					'source' => array(
						'type'     => 'string',
						'required' => false,
						'default'  => 'checker',
					),
				),
			)
		);
	}

	/**
	 * POST /unserved — beacon privacy (sin dirección).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_log( $request ) {
		if ( ! self::is_enabled() ) {
			return rest_ensure_response(
				array(
					'logged'  => false,
					'reason'  => 'disabled',
				)
			);
		}

		$id = self::log(
			$request->get_param( 'lat' ),
			$request->get_param( 'lng' ),
			$request->get_param( 'source' )
		);

		return rest_ensure_response(
			array(
				'logged' => (bool) $id,
				'id'     => $id ? $id : null,
			)
		);
	}
}
