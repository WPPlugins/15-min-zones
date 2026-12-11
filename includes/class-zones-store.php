<?php
/**
 * Almacenamiento de zonas (opción WP).
 *
 * Zonas ilimitadas (Free y Pro).
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD de zonas de cobertura.
 */
class Cobertura_Local_Zones_Store {

	const OPTION_KEY = 'cobertura_local_zones';


	/**
	 * Lista de zonas (migración transparente: zone_1 sigue válida).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all() {
		if ( null === self::$memo ) {
			if ( ! self::$hooked ) {
				self::$hooked = true;
				// Si alguien guarda la opción (este u otro código), se vuelve a leer.
				foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
					add_action( $hook . self::OPTION_KEY, array( __CLASS__, 'flush_memo' ) );
				}
			}
			$zones      = get_option( self::OPTION_KEY, array() );
			self::$memo = is_array( $zones ) ? array_values( $zones ) : array();
		}
		return self::$memo;
	}

	/**
	 * Lista leída en esta petición (WordPress deserializa la opción en cada get_option).
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	protected static $memo = null;

	/**
	 * ¿Ya escuchamos los cambios de la opción?
	 *
	 * @var bool
	 */
	protected static $hooked = false;

	/**
	 * Olvida la lista en memoria.
	 */
	public static function flush_memo() {
		self::$memo = null;
	}

	/**
	 * Cuántas zonas hay.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::all() );
	}

	/**
	 * ¿Se puede añadir otra zona bajo el plan actual?
	 *
	 * @return bool
	 */
	public static function can_add() {
		return true;
	}

	/**
	 * Tope mostrado en UI (-1 = ilimitado).
	 *
	 * @return int
	 */
	public static function max_allowed() {
		return -1;
	}

	/**
	 * Obtiene una zona por id.
	 *
	 * @param string $id Id de zona.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		$id = (string) $id;
		foreach ( self::all() as $zone ) {
			if ( isset( $zone['id'] ) && (string) $zone['id'] === $id ) {
				return $zone;
			}
		}
		return null;
	}

	/**
	 * Primera zona (compatibilidad con MVP 0.1).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function primary() {
		$zones = self::all();
		return $zones[0] ?? null;
	}

	/**
	 * Genera un id único tipo zone_N.
	 *
	 * @return string
	 */
	public static function next_id() {
		$used = array();
		foreach ( self::all() as $zone ) {
			if ( ! empty( $zone['id'] ) ) {
				$used[ (string) $zone['id'] ] = true;
			}
		}
		$n = 1;
		while ( isset( $used[ 'zone_' . $n ] ) ) {
			++$n;
		}
		return 'zone_' . $n;
	}

	/**
	 * Normaliza y valida campos de zona.
	 *
	 * @param array<string, mixed> $zone Datos crudos.
	 * @return array<string, mixed>|\WP_Error
	 */
	protected static function sanitize_zone( $zone ) {
		$name = isset( $zone['name'] ) ? sanitize_text_field( $zone['name'] ) : '';
		$cost = isset( $zone['cost'] ) ? wc_format_decimal( $zone['cost'] ) : '0';
		$min  = isset( $zone['min_order'] ) ? wc_format_decimal( $zone['min_order'] ) : '';
		$free = isset( $zone['free_from'] ) ? wc_format_decimal( $zone['free_from'] ) : '';
		$geo  = isset( $zone['geojson'] ) ? $zone['geojson'] : null;

		if ( '' !== $free && (float) $free <= 0 ) {
			$free = '';
		}
		if ( '' !== $min && (float) $min <= 0 ) {
			$min = '';
		}
		if ( '' === $cost || (float) $cost < 0 ) {
			$cost = '0';
		}

		$hf = self::sanitize_hhmm( $zone['hours_from'] ?? '' );
		$ht = self::sanitize_hhmm( $zone['hours_to'] ?? '' );
		if ( ( '' === $hf ) !== ( '' === $ht ) || ( '' !== $hf && $hf === $ht ) ) {
			return new WP_Error( 'cobertura_local_hours', __( 'Enter both delivery hours (from and to) or leave both empty.', '15-min-zones' ) );
		}

		if ( is_string( $geo ) ) {
			$geo = json_decode( wp_unslash( $geo ), true );
		}
		$geo = Cobertura_Local_Geo::sanitize_geojson( $geo );

		if ( empty( $name ) ) {
			return new WP_Error( 'cobertura_local_name', __( 'Give the zone a name.', '15-min-zones' ) );
		}

		if ( empty( $geo ) || ! is_array( $geo ) ) {
			return new WP_Error( 'cobertura_local_geo', __( 'Draw the delivery area on the map or generate a zone by delivery time.', '15-min-zones' ) );
		}

		$id = ! empty( $zone['id'] ) ? sanitize_key( $zone['id'] ) : '';

		$record = array(
			'id'        => $id,
			'name'      => $name,
			'cost'      => $cost,
			'min_order' => $min,
			'free_from' => $free,
			'days'      => self::sanitize_days( $zone['days'] ?? array() ),
			'hours_from' => self::sanitize_hhmm( $zone['hours_from'] ?? '' ),
			'hours_to'   => self::sanitize_hhmm( $zone['hours_to'] ?? '' ),
			'geojson'   => $geo,
			'updated'   => time(),
		);

		$iso = self::sanitize_isochrone_meta( $zone['isochrone'] ?? null );
		if ( $iso ) {
			$record['isochrone'] = $iso;
		}

		return $record;
	}

	/**
	 * Meta de isócrona (origen, minutos, perfil, fuente).
	 *
	 * @param mixed $raw Meta cruda.
	 * @return array<string, mixed>|null
	 */
	public static function sanitize_isochrone_meta( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( wp_unslash( $raw ), true );
		}
		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return null;
		}

		$origin = array();
		if ( isset( $raw['origin']['lat'], $raw['origin']['lng'] ) ) {
			$origin = array(
				'lat' => (float) $raw['origin']['lat'],
				'lng' => (float) $raw['origin']['lng'],
			);
		} elseif ( isset( $raw['lat'], $raw['lng'] ) ) {
			$origin = array(
				'lat' => (float) $raw['lat'],
				'lng' => (float) $raw['lng'],
			);
		}

		$profile = isset( $raw['profile'] ) ? sanitize_key( $raw['profile'] ) : '';
		$source  = isset( $raw['source'] ) ? sanitize_key( $raw['source'] ) : '';
		if ( ! in_array( $source, array( 'ors', 'approx' ), true ) ) {
			$source = ! empty( $raw['approximate'] ) ? 'approx' : 'ors';
		}

		$out = array(
			'minutes'     => isset( $raw['minutes'] ) ? absint( $raw['minutes'] ) : 0,
			'profile'     => $profile,
			'source'      => $source,
			'approximate' => ! empty( $raw['approximate'] ) || 'approx' === $source,
			'label'       => ! empty( $raw['approximate'] ) || 'approx' === $source
				? __( 'approximate (for testing only)', '15-min-zones' )
				: __( 'Real travel time', '15-min-zones' ),
		);
		if ( ! empty( $raw['label'] ) && is_string( $raw['label'] ) ) {
			$out['label'] = sanitize_text_field( $raw['label'] );
		}
		if ( $origin ) {
			$out['origin'] = $origin;
		}
		return $out;
	}

	/**
	 * Crea o actualiza una zona.
	 *
	 * @param array<string, mixed> $zone Datos (opcional id para editar).
	 * @return array<string, mixed>|\WP_Error Zona guardada o error.
	 */
	public static function save( $zone ) {
		$record = self::sanitize_zone( $zone );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		$zones = self::all();
		$idx   = null;

		if ( $record['id'] ) {
			foreach ( $zones as $i => $existing ) {
				if ( isset( $existing['id'] ) && (string) $existing['id'] === (string) $record['id'] ) {
					$idx = $i;
					break;
				}
			}
			if ( null === $idx ) {
				return new WP_Error( 'cobertura_local_missing', __( 'The zone to edit wasn\'t found.', '15-min-zones' ) );
			}
		} else {
			$record['id'] = self::next_id();
		}

		if ( null === $idx ) {
			$zones[] = $record;
		} else {
			$zones[ $idx ] = $record;
		}

		update_option( self::OPTION_KEY, array_values( $zones ), false );
		return $record;
	}

	/**
	 * Guarda (o sustituye) la zona principal — compatibilidad 0.1.
	 *
	 * @param array<string, mixed> $zone Datos de zona.
	 * @return true|\WP_Error
	 */
	public static function save_primary( $zone ) {
		$zones = self::all();
		if ( ! empty( $zones[0]['id'] ) ) {
			$zone['id'] = $zones[0]['id'];
		} else {
			$zone['id'] = 'zone_1';
		}

		// Si no hay zonas, fuerza create con id zone_1.
		if ( empty( $zones ) ) {
			$record = self::sanitize_zone( $zone );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$record['id'] = 'zone_1';
			update_option( self::OPTION_KEY, array( $record ), false );
			return true;
		}

		$result = self::save( $zone );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Borra una zona por id.
	 *
	 * @param string $id Id.
	 * @return true|\WP_Error
	 */
	public static function delete( $id ) {
		$id    = (string) $id;
		$zones = self::all();
		$out   = array();
		$found = false;
		foreach ( $zones as $zone ) {
			if ( isset( $zone['id'] ) && (string) $zone['id'] === $id ) {
				$found = true;
				continue;
			}
			$out[] = $zone;
		}
		if ( ! $found ) {
			return new WP_Error( 'cobertura_local_missing', __( 'Couldn\'t find that zone.', '15-min-zones' ) );
		}
		update_option( self::OPTION_KEY, $out, false );
		return true;
	}

	/**
	 * Borra todas las zonas.
	 */
	public static function clear() {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Cajas envolventes por zona (se calculan una vez por petición).
	 *
	 * @var array<string, float[]|null>
	 */
	protected static $bounds = array();

	/**
	 * ¿El punto está dentro de la zona? Descarta primero por caja envolvente (rápido).
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @param float                $lon  Longitud.
	 * @param float                $lat  Latitud.
	 * @return bool
	 */
	public static function contains( $zone, $lon, $lat ) {
		if ( empty( $zone['geojson'] ) ) {
			return false;
		}
		$key = (string) ( $zone['id'] ?? '' ) . '|' . (string) ( $zone['updated'] ?? '' );
		if ( '|' === $key ) {
			return Cobertura_Local_Geo::point_in_geojson( $lon, $lat, $zone['geojson'] );
		}
		if ( ! array_key_exists( $key, self::$bounds ) ) {
			self::$bounds[ $key ] = Cobertura_Local_Geo::bounds( $zone['geojson'] );
		}
		$b = self::$bounds[ $key ];
		if ( null === $b || $lon < $b[0] || $lon > $b[2] || $lat < $b[1] || $lat > $b[3] ) {
			return false;
		}
		return Cobertura_Local_Geo::point_in_geojson( $lon, $lat, $zone['geojson'] );
	}

	/**
	 * Entre las zonas que contienen el punto (y cumplen mínimo), elige la más barata.
	 *
	 * Si hay empate de precio, se queda con la primera en el orden guardado.
	 *
	 * @param float $lon      Longitud.
	 * @param float $lat      Latitud.
	 * @param float $subtotal Subtotal del paquete.
	 * @param int   $at       Timestamp para el horario (null = ahora).
	 * @return array<string, mixed>|null
	 */
	public static function find_cheapest_matching( $lon, $lat, $subtotal = 0.0, $at = null ) {
		$best      = null;
		$best_cost = null;

		foreach ( self::all() as $zone ) {
			if ( empty( $zone['geojson'] ) ) {
				continue;
			}
			if ( ! self::contains( $zone, $lon, $lat ) ) {
				continue;
			}
			if ( ! self::is_open( $zone, $at ) ) {
				continue;
			}

			$min = isset( $zone['min_order'] ) && '' !== $zone['min_order'] ? (float) $zone['min_order'] : 0.0;
			if ( $min > 0 && (float) $subtotal < $min ) {
				continue;
			}

			$cost = self::effective_cost( $zone, $subtotal );
			if ( null === $best_cost || $cost < $best_cost ) {
				$best      = $zone;
				$best_cost = $cost;
			}
		}

		return $best;
	}

	/**
	 * Días ISO válidos (1 = lunes … 7 = domingo). Vacío = todos los días.
	 *
	 * @param mixed $raw Días crudos.
	 * @return int[]
	 */
	public static function sanitize_days( $raw ) {
		$days = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw ), static function ( $d ) {
			return $d >= 1 && $d <= 7;
		} ) ) );
		sort( $days );
		return 7 === count( $days ) ? array() : $days;
	}

	/**
	 * Hora «HH:MM» válida o ''.
	 *
	 * @param mixed $raw Hora cruda.
	 * @return string
	 */
	public static function sanitize_hhmm( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $raw, $m ) ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return '';
	}

	/**
	 * ¿Tiene la zona horario (días u horas)?
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return bool
	 */
	public static function has_schedule( $zone ) {
		return ! empty( $zone['days'] ) || ! empty( $zone['hours_from'] );
	}

	/**
	 * ¿Reparte la zona en este momento? (zona horaria de WordPress)
	 *
	 * Franjas que cruzan medianoche (20:00–02:00) cuentan para el día en que empiezan.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @param int|null             $at   Timestamp (null = ahora).
	 * @return bool
	 */
	public static function is_open( $zone, $at = null ) {
		if ( ! self::has_schedule( $zone ) ) {
			return true;
		}
		$dt   = ( new DateTimeImmutable( '@' . ( null === $at ? time() : (int) $at ) ) )->setTimezone( wp_timezone() );
		$day  = (int) $dt->format( 'N' );
		$now  = (int) $dt->format( 'H' ) * 60 + (int) $dt->format( 'i' );
		$days = ! empty( $zone['days'] ) ? array_map( 'intval', (array) $zone['days'] ) : range( 1, 7 );

		if ( empty( $zone['hours_from'] ) || empty( $zone['hours_to'] ) ) {
			return in_array( $day, $days, true );
		}

		list( $fh, $fm ) = array_map( 'intval', explode( ':', $zone['hours_from'] ) );
		list( $th, $tm ) = array_map( 'intval', explode( ':', $zone['hours_to'] ) );
		$from = $fh * 60 + $fm;
		$to   = $th * 60 + $tm;

		if ( $from < $to ) {
			return in_array( $day, $days, true ) && $now >= $from && $now < $to;
		}
		// Cruza medianoche: tramo de hoy desde $from, o madrugada del día siguiente a uno válido.
		$yesterday = 1 === $day ? 7 : $day - 1;
		return ( in_array( $day, $days, true ) && $now >= $from )
			|| ( in_array( $yesterday, $days, true ) && $now < $to );
	}

	/**
	 * Texto del horario: «Reparto: vie y sáb · 20:00–23:30» o ''.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return string
	 */
	public static function schedule_label( $zone ) {
		if ( ! self::has_schedule( $zone ) ) {
			return '';
		}
		$names = array(
			1 => _x( 'Mon', 'weekday in a sentence', '15-min-zones' ),
			2 => _x( 'Tue', 'weekday in a sentence', '15-min-zones' ),
			3 => _x( 'Wed', 'weekday in a sentence', '15-min-zones' ),
			4 => _x( 'Thu', 'weekday in a sentence', '15-min-zones' ),
			5 => _x( 'Fri', 'weekday in a sentence', '15-min-zones' ),
			6 => _x( 'Sat', 'weekday in a sentence', '15-min-zones' ),
			7 => _x( 'Sun', 'weekday in a sentence', '15-min-zones' ),
		);
		$parts = array();
		if ( ! empty( $zone['days'] ) ) {
			$list = array();
			foreach ( (array) $zone['days'] as $d ) {
				if ( isset( $names[ (int) $d ] ) ) {
					$list[] = $names[ (int) $d ];
				}
			}
			$last    = array_pop( $list );
			$parts[] = $list ? implode( ', ', $list ) . ' ' . __( 'and', '15-min-zones' ) . ' ' . $last : $last;
		}
		if ( ! empty( $zone['hours_from'] ) && ! empty( $zone['hours_to'] ) ) {
			$parts[] = $zone['hours_from'] . '–' . $zone['hours_to'];
		}
		return sprintf(
			/* translators: %s: days and hours */
			__( 'Delivery: %s', '15-min-zones' ),
			implode( ' · ', $parts )
		);
	}

	/**
	 * Importe a partir del cual el envío es gratis en la zona (null = no aplica).
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return float|null
	 */
	public static function free_from( $zone ) {
		if ( ! isset( $zone['free_from'] ) || '' === $zone['free_from'] ) {
			return null;
		}
		$v = (float) $zone['free_from'];
		return $v > 0 ? $v : null;
	}

	/**
	 * Coste real del envío para un subtotal (0 si alcanza «gratis desde»).
	 *
	 * @param array<string, mixed> $zone     Zona.
	 * @param float                $subtotal Subtotal del carrito.
	 * @return float
	 */
	public static function effective_cost( $zone, $subtotal = 0.0 ) {
		$free = self::free_from( $zone );
		if ( null !== $free && (float) $subtotal >= $free ) {
			return 0.0;
		}
		return isset( $zone['cost'] ) ? (float) $zone['cost'] : 0.0;
	}

	/**
	 * Precio en texto plano con formato de la tienda («25,00 €»).
	 *
	 * @param float $amount Importe.
	 * @return string
	 */
	public static function money_plain( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		return number_format( (float) $amount, 2, ',', '.' ) . ' €';
	}
}
