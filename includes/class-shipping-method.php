<?php
/**
 * Método de envío WooCommerce: solo si la dirección cae en la zona.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shipping method.
 */
class Cobertura_Local_Shipping_Method extends WC_Shipping_Method {

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Instance ID.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'cobertura_local';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( '15 Min Zones', '15-min-zones' );
		$this->method_description = __( 'Delivery only when the address is inside one of your zones. If it\'s in several, the cheapest applies. No Google Maps.', '15-min-zones' );
		$this->supports           = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);

		$this->init();
	}

	/**
	 * Init settings.
	 */
	public function init() {
		$this->init_form_fields();
		$this->init_settings();

		$this->title = $this->get_option( 'title', __( 'Local delivery', '15-min-zones' ) );

		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Campos del método.
	 */
	public function init_form_fields() {
		$this->instance_form_fields = array(
			'title' => array(
				'title'       => __( 'Title at checkout', '15-min-zones' ),
				'type'        => 'text',
				'description' => __( 'What the customer sees.', '15-min-zones' ),
				'default'     => __( 'Local delivery', '15-min-zones' ),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Calcula tarifa si hay cobertura (zona más barata si hay solape).
	 *
	 * @param array $package Package.
	 */
	public function calculate_shipping( $package = array() ) {
		if ( Cobertura_Local_Zones_Store::count() < 1 ) {
			return;
		}

		$coords = $this->resolve_package_coordinates( $package );
		if ( null === $coords ) {
			return;
		}

		$subtotal = isset( $package['contents_cost'] ) ? (float) $package['contents_cost'] : 0.0;
		$zone     = Cobertura_Local_Zones_Store::find_cheapest_matching( $coords['lon'], $coords['lat'], $subtotal );
		if ( ! $zone ) {
			return;
		}

		$cost  = Cobertura_Local_Zones_Store::effective_cost( $zone, $subtotal );
		$label = $this->title . ' (' . $zone['name'] . ')';
		$free  = Cobertura_Local_Zones_Store::free_from( $zone );

		if ( null !== $free ) {
			if ( $cost <= 0 ) {
				$label .= ' — ' . __( 'free', '15-min-zones' );
			} else {
				$label .= ' · ' . sprintf(
					/* translators: %s: amount missing to reach free shipping */
					__( 'add %s more for free delivery', '15-min-zones' ),
					Cobertura_Local_Zones_Store::money_plain( $free - $subtotal )
				);
			}
		}

		$this->add_rate(
			array(
				'id'        => $this->get_rate_id(),
				'label'     => $label,
				'cost'      => $cost,
				'package'   => $package,
				'meta_data' => array(
					'cobertura_local_zone' => $zone['id'] ?? '',
				),
			)
		);
	}

	/**
	 * Obtiene lat/lon del paquete (dirección de envío).
	 *
	 * Prioridad: pin de checkout (sesión WC) → geocodificación Nominatim con caché.
	 * Si falla, no ofrece el método (mejor no vender un envío imposible que equivocarse).
	 *
	 * @param array $package Package.
	 * @return array{lat:float,lon:float}|null
	 */
	protected function resolve_package_coordinates( $package ) {
		if ( class_exists( 'Cobertura_Local_Checkout_Map' ) ) {
			$session = Cobertura_Local_Checkout_Map::session_coords();
			if ( $session ) {
				return $session;
			}
		}

		$dest = isset( $package['destination'] ) ? $package['destination'] : array();

		$address_parts = array_filter(
			array(
				$dest['address_1'] ?? '',
				$dest['address_2'] ?? '',
				$dest['postcode'] ?? '',
				$dest['city'] ?? '',
				$dest['state'] ?? '',
				$dest['country'] ?? '',
			)
		);

		if ( empty( $address_parts ) ) {
			return null;
		}

		return Cobertura_Local_Geocoder::geocode( implode( ', ', $address_parts ) );
	}
}
