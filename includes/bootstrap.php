<?php
/**
 * Arranque del plugin (se carga solo desde la copia activa: gratis o Pro).
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Si esta copia es la Pro, desactiva la gratuita (zonas y ajustes se conservan:
 * son las mismas opciones de WordPress).
 */
function cobertura_local_retire_free_copy() {
	if ( ! is_readable( COBERTURA_LOCAL_PATH . 'includes/pro/class-license-pro.php' ) || ! function_exists( 'deactivate_plugins' ) ) {
		return;
	}
	$self = plugin_basename( COBERTURA_LOCAL_FILE );
	foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
		if ( $plugin !== $self && '/cobertura-local.php' === substr( (string) $plugin, -20 ) ) {
			deactivate_plugins( $plugin, true );
		}
	}
}
add_action( 'admin_init', 'cobertura_local_retire_free_copy' );


/**
 * Carga la lógica Pro si este paquete la incluye.
 *
 * La versión gratuita (WP.org) no trae includes/pro/ (Freemius la elimina
 * gracias a @fs_premium_only), así que aquí no se carga nada.
 */
function cobertura_local_load_pro() {
	$dir = COBERTURA_LOCAL_PATH . 'includes/pro/';
	if ( ! is_readable( $dir . 'class-license-pro.php' ) ) {
		return;
	}
	foreach ( glob( $dir . 'class-*.php' ) as $file ) {
		require_once $file;
	}
}

// Freemius: solo en la versión Pro (la gratuita no lo incluye).
if ( is_readable( COBERTURA_LOCAL_PATH . 'includes/pro/freemius-init.php' ) ) {
	require_once COBERTURA_LOCAL_PATH . 'includes/pro/freemius-init.php';
}

/**
 * Declara compatibilidad HPOS / bloques de checkout.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COBERTURA_LOCAL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', COBERTURA_LOCAL_FILE, true );
		}
	}
);

/**
 * Arranque tras cargar plugins.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( '15 Min Zones needs WooCommerce to be active.', '15-min-zones' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once COBERTURA_LOCAL_PATH . 'includes/class-geo.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-geocoder.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-ors-client.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-license.php';
		cobertura_local_load_pro();
		require_once COBERTURA_LOCAL_PATH . 'includes/class-zones-store.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-unserved.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-checker.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-checkout-map.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-admin.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-plugin.php';

		Cobertura_Local_Plugin::instance()->init();
	}
);

/**
 * Activación: página checker + tabla demanda sin cubrir + seed demo.
 */
register_activation_hook(
	COBERTURA_LOCAL_FILE,
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once COBERTURA_LOCAL_PATH . 'includes/class-geo.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-geocoder.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-license.php';
		cobertura_local_load_pro();
		require_once COBERTURA_LOCAL_PATH . 'includes/class-zones-store.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-unserved.php';
		require_once COBERTURA_LOCAL_PATH . 'includes/class-checker.php';
		Cobertura_Local_Checker::ensure_page();
		Cobertura_Local_Unserved::activate();
		flush_rewrite_rules();
	}
);

/**
 * Registra el método de envío cuando WooCommerce carga métodos.
 */
add_action(
	'woocommerce_shipping_init',
	static function () {
		require_once COBERTURA_LOCAL_PATH . 'includes/class-shipping-method.php';
	}
);

add_filter(
	'woocommerce_shipping_methods',
	static function ( $methods ) {
		$methods['cobertura_local'] = 'Cobertura_Local_Shipping_Method';
		return $methods;
	}
);
