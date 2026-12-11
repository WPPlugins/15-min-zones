<?php
/**
 * Bootstrap del plugin.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Singleton principal.
 */
class Cobertura_Local_Plugin {

	/**
	 * Instancia.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	public function init() {
		Cobertura_Local_Unserved::init();
		Cobertura_Local_Checker::init();
		Cobertura_Local_Checkout_Map::init();

		if ( is_admin() ) {
			Cobertura_Local_Admin::init();
		}
	}
}
