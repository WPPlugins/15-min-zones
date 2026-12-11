<?php
/**
 * Licencia / freemium. Zonas ilimitadas en Free y Pro (norma 5 WP.org:
 * nada de límites de uso en el código gratuito). Pro = funciones aparte
 * (simulador, lista de espera, ruta del día, franjas con plazas).
 *
 * La comprobación Pro vive en includes/pro/ (solo versión Pro; Freemius la
 * quita del ZIP gratuito). Este archivo sí va en la Free: límites + textos.
 *
 * Precio propuesto (MVP 0.8 «tal cual está»):
 * - Free: hasta 3 zonas
 * - Pro: 49 €/año (1 sitio)
 * - Lifetime: 149 € oferta de lanzamiento (primeros 100); después 199 € o se retira
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gate de licencia y límites freemium.
 */
class Cobertura_Local_License {


	/**
	 * Precio Pro anual (EUR) — copy UI / docs.
	 */
	const PRICE_PRO_YEARLY_EUR = 49;

	/**
	 * Precio lifetime (EUR) — copy UI / docs.
	 */
	const PRICE_LIFETIME_EUR = 149;

	/**
	 * Pro para 5 webs (€/año).
	 */
	const PRICE_PRO_5_SITES_EUR = 99;

	/**
	 * Agencia, webs ilimitadas (€/año).
	 */
	const PRICE_AGENCY_EUR = 199;

	/**
	 * ¿Tiene Pro activo?
	 *
	 * La versión gratuita (WP.org) no incluye `includes/pro/`, así que aquí
	 * siempre devuelve false: no hay código de desbloqueo en la Free.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return class_exists( 'Cobertura_Local_License_Pro' ) && Cobertura_Local_License_Pro::is_pro();
	}

	/**
	 * ¿Este paquete es la versión Pro (incluye includes/pro/)?
	 *
	 * @return bool
	 */
	public static function is_pro_build() {
		return class_exists( 'Cobertura_Local_License_Pro' );
	}

	/**
	 * Máximo de zonas permitidas (-1 = ilimitado).
	 *
	 * @return int
	 */
	public static function max_zones() {
		return -1;
	}

	/**
	 * ¿Se puede añadir otra zona?
	 *
	 * @return bool
	 */
	public static function can_add_zone() {
		return true;
	}

	/**
	 * Texto corto del plan actual.
	 *
	 * @return string
	 */
	public static function plan_label() {
		return self::is_pro()
			? __( 'Pro', '15-min-zones' )
			: __( 'Free', '15-min-zones' );
	}

	/**
	 * URL de upgrade (Freemius pricing si existe; si no, ancla a docs locales).
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		if ( function_exists( 'cobertura_local_fs' ) ) {
			$fs = cobertura_local_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
				$url = $fs->get_upgrade_url();
				if ( is_string( $url ) && $url ) {
					return $url;
				}
			}
			if ( is_object( $fs ) && method_exists( $fs, 'pricing_url' ) ) {
				$url = $fs->pricing_url();
				if ( is_string( $url ) && $url ) {
					return $url;
				}
			}
		}

		/**
		 * URL de pricing / checkout cuando Freemius aún no está configurado.
		 *
		 * @param string $url Default vacío.
		 */
		$url = (string) apply_filters( 'cobertura_local_upgrade_url', '' );
		if ( $url ) {
			return $url;
		}

		return add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'upgrade',
			),
			admin_url( 'admin.php' )
		);
	}


	/**
	 * Resumen de precios para UI admin.
	 *
	 * @return string HTML escapado por el caller con esc_html / wp_kses.
	 */
	public static function pricing_blurb() {
		return sprintf(
			/* translators: 1: yearly EUR, 2: lifetime EUR */
			__( 'Free: unlimited zones. Pro: €%1$d/year (1 site) or €%2$d for life (launch offer), with the waiting list, the daily route, delivery slots and the expansion simulator.', '15-min-zones' ),
			self::PRICE_PRO_YEARLY_EUR,
			self::PRICE_LIFETIME_EUR
		);
	}
}
