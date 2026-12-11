<?php
/**
 * Plugin Name:       15 Min Zones – Travel-Time Delivery Zones for WooCommerce
 * Plugin URI:        https://15minzones.com
 * Description:       Local delivery zones for WooCommerce by real travel time (bike, e-bike, van). Coverage checker, checkout map, free-shipping thresholds, delivery schedules and unserved-demand heatmap. No Google Maps.
 * Version:           0.16.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            15 Min Zones
 * License:           GPL-2.0-or-later
 * Text Domain:       15-min-zones
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @fs_premium_only /includes/pro/, /assets/js/pro/, /assets/css/pro/
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

// Gratis y Pro son el mismo plugin: si ya hay una copia cargada, esta se aparta.
if ( defined( 'COBERTURA_LOCAL_FILE' ) ) {
	return;
}

define( 'COBERTURA_LOCAL_VERSION', '0.16.3' );
define( 'COBERTURA_LOCAL_FILE', __FILE__ );
define( 'COBERTURA_LOCAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'COBERTURA_LOCAL_URL', plugin_dir_url( __FILE__ ) );

require_once COBERTURA_LOCAL_PATH . 'includes/bootstrap.php';
