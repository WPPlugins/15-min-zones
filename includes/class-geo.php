<?php
/**
 * Utilidades geoespaciales simples (point-in-polygon).
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clase de geometría.
 */
class Cobertura_Local_Geo {

	/**
	 * Cleans a decoded GeoJSON area: keeps only FeatureCollection, Feature,
	 * Polygon and MultiPolygon, coordinates as numbers and simple properties.
	 *
	 * @param mixed $geojson Decoded GeoJSON.
	 * @param int   $depth   Recursion guard.
	 * @return array|null Clean GeoJSON, or null if nothing valid is left.
	 */
	public static function sanitize_geojson( $geojson, $depth = 0 ) {
		if ( ! is_array( $geojson ) || $depth > 3 || empty( $geojson['type'] ) || ! is_string( $geojson['type'] ) ) {
			return null;
		}
		$type = $geojson['type'];

		if ( 'FeatureCollection' === $type ) {
			$features = array();
			foreach ( (array) ( $geojson['features'] ?? array() ) as $feature ) {
				$clean = self::sanitize_geojson( $feature, $depth + 1 );
				if ( $clean && 'Feature' === $clean['type'] ) {
					$features[] = $clean;
				}
			}
			return $features ? array(
				'type'     => 'FeatureCollection',
				'features' => $features,
			) : null;
		}

		if ( 'Feature' === $type ) {
			$geometry = self::sanitize_geojson( $geojson['geometry'] ?? null, $depth + 1 );
			if ( ! $geometry || ! in_array( $geometry['type'], array( 'Polygon', 'MultiPolygon' ), true ) ) {
				return null;
			}
			return array(
				'type'       => 'Feature',
				'properties' => self::sanitize_properties( $geojson['properties'] ?? array() ),
				'geometry'   => $geometry,
			);
		}

		if ( 'Polygon' === $type ) {
			$rings = self::sanitize_polygon( $geojson['coordinates'] ?? null );
			return $rings ? array(
				'type'        => 'Polygon',
				'coordinates' => $rings,
			) : null;
		}

		if ( 'MultiPolygon' === $type ) {
			$polygons = array();
			foreach ( (array) ( $geojson['coordinates'] ?? array() ) as $polygon ) {
				$rings = self::sanitize_polygon( $polygon );
				if ( $rings ) {
					$polygons[] = $rings;
				}
			}
			return $polygons ? array(
				'type'        => 'MultiPolygon',
				'coordinates' => $polygons,
			) : null;
		}

		return null;
	}

	/**
	 * Polygon rings as [ [ lon, lat ], ... ] floats; drops invalid rings.
	 *
	 * @param mixed $rings Raw rings.
	 * @return array
	 */
	protected static function sanitize_polygon( $rings ) {
		$out = array();
		if ( ! is_array( $rings ) ) {
			return $out;
		}
		foreach ( $rings as $ring ) {
			if ( ! is_array( $ring ) ) {
				continue;
			}
			$points = array();
			foreach ( $ring as $point ) {
				if ( is_array( $point ) && isset( $point[0], $point[1] ) && is_numeric( $point[0] ) && is_numeric( $point[1] ) ) {
					$lon = (float) $point[0];
					$lat = (float) $point[1];
					if ( $lon >= -180 && $lon <= 180 && $lat >= -90 && $lat <= 90 ) {
						$points[] = array( $lon, $lat );
					}
				}
			}
			if ( count( $points ) >= 4 ) {
				$out[] = $points;
			}
		}
		return $out;
	}

	/**
	 * Feature properties: flat keys with numbers, booleans or plain text only.
	 *
	 * @param mixed $props Raw properties.
	 * @return array
	 */
	protected static function sanitize_properties( $props ) {
		$out = array();
		if ( ! is_array( $props ) ) {
			return $out;
		}
		foreach ( $props as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( is_string( $value ) ) {
				$out[ $key ] = sanitize_text_field( $value );
			}
		}
		return $out;
	}

	/**
	 * ¿Está el punto (lon, lat) dentro del polígono GeoJSON?
	 *
	 * Acepta Feature, FeatureCollection (primer polígono) o Geometry Polygon/MultiPolygon.
	 *
	 * @param float $lon Longitud.
	 * @param float $lat Latitud.
	 * @param array $geojson GeoJSON decodificado.
	 * @return bool
	 */
	public static function point_in_geojson( $lon, $lat, $geojson ) {
		if ( empty( $geojson ) || ! is_array( $geojson ) ) {
			return false;
		}

		$type = isset( $geojson['type'] ) ? $geojson['type'] : '';

		if ( 'FeatureCollection' === $type && ! empty( $geojson['features'] ) && is_array( $geojson['features'] ) ) {
			foreach ( $geojson['features'] as $feature ) {
				if ( self::point_in_geojson( $lon, $lat, $feature ) ) {
					return true;
				}
			}
			return false;
		}

		if ( 'Feature' === $type && ! empty( $geojson['geometry'] ) ) {
			return self::point_in_geojson( $lon, $lat, $geojson['geometry'] );
		}

		if ( 'Polygon' === $type && ! empty( $geojson['coordinates'][0] ) ) {
			return self::point_in_polygon( $lon, $lat, $geojson['coordinates'] );
		}

		if ( 'MultiPolygon' === $type && ! empty( $geojson['coordinates'] ) && is_array( $geojson['coordinates'] ) ) {
			foreach ( $geojson['coordinates'] as $polygon ) {
				if ( self::point_in_polygon( $lon, $lat, $polygon ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Polígono con agujeros: dentro del anillo exterior y fuera de los interiores.
	 *
	 * @param float $lon     Longitud.
	 * @param float $lat     Latitud.
	 * @param array $polygon Anillos [ exterior, agujero, ... ].
	 * @return bool
	 */
	public static function point_in_polygon( $lon, $lat, $polygon ) {
		if ( empty( $polygon[0] ) || ! is_array( $polygon[0] ) || ! self::point_in_ring( $lon, $lat, $polygon[0] ) ) {
			return false;
		}
		$count = count( $polygon );
		for ( $k = 1; $k < $count; $k++ ) {
			if ( is_array( $polygon[ $k ] ) && self::point_in_ring( $lon, $lat, $polygon[ $k ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Caja que envuelve un GeoJSON: [ minLon, minLat, maxLon, maxLat ] o null.
	 *
	 * @param mixed $geojson GeoJSON decodificado.
	 * @return float[]|null
	 */
	public static function bounds( $geojson ) {
		$box = array( INF, INF, -INF, -INF );
		$walk = static function ( $node ) use ( &$walk, &$box ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node[0], $node[1] ) && is_numeric( $node[0] ) && is_numeric( $node[1] ) ) {
				$x = (float) $node[0];
				$y = (float) $node[1];
				$box = array( min( $box[0], $x ), min( $box[1], $y ), max( $box[2], $x ), max( $box[3], $y ) );
				return;
			}
			foreach ( $node as $child ) {
				$walk( $child );
			}
		};
		if ( is_array( $geojson ) ) {
			foreach ( array( 'coordinates', 'geometry', 'features' ) as $k ) {
				if ( isset( $geojson[ $k ] ) ) {
					$walk( $geojson[ $k ] );
				}
			}
		}
		return is_finite( $box[0] ) ? $box : null;
	}

	/**
	 * Ray casting en un anillo [ [lon,lat], ... ].
	 *
	 * @param float $lon Longitud.
	 * @param float $lat Latitud.
	 * @param array $ring Anillo exterior.
	 * @return bool
	 */
	public static function point_in_ring( $lon, $lat, $ring ) {
		$inside = false;
		$n      = count( $ring );
		if ( $n < 3 ) {
			return false;
		}

		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			$xi = (float) $ring[ $i ][0];
			$yi = (float) $ring[ $i ][1];
			$xj = (float) $ring[ $j ][0];
			$yj = (float) $ring[ $j ][1];

			$intersect = ( ( $yi > $lat ) !== ( $yj > $lat ) )
				&& ( $lon < ( $xj - $xi ) * ( $lat - $yi ) / ( ( $yj - $yi ) ?: 1e-12 ) + $xi );

			if ( $intersect ) {
				$inside = ! $inside;
			}
		}

		return $inside;
	}
}
