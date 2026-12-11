<?php
/**
 * Mapa interactivo en checkout: pin de entrega + refresco de envío.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout map (classic + Store API hooks).
 */
class Cobertura_Local_Checkout_Map {

	const SESSION_LAT = 'cobertura_local_lat';
	const SESSION_LNG = 'cobertura_local_lng';
	const META_LAT    = '_cobertura_local_lat';
	const META_LNG    = '_cobertura_local_lng';
	const EXT_NS      = 'cobertura-local';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );

		// Classic: fuera del fragmento #order_review (no se remonta en update_checkout).
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_classic' ), 15 );

		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'capture_posted_coords' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order_coords' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_order_coords' ) );

		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_save_order_coords' ), 10, 2 );
	}

	/**
	 * ¿Hay zonas dibujadas?
	 *
	 * @return bool
	 */
	public static function has_zones() {
		return Cobertura_Local_Zones_Store::count() > 0;
	}

	/**
	 * Coordenadas de sesión (si válidas).
	 *
	 * @return array{lat:float,lon:float}|null
	 */
	public static function session_coords() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return null;
		}
		$lat = WC()->session->get( self::SESSION_LAT );
		$lng = WC()->session->get( self::SESSION_LNG );
		if ( null === $lat || null === $lng || '' === $lat || '' === $lng ) {
			return null;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return null;
		}
		return array(
			'lat' => $lat,
			'lon' => $lng,
		);
	}

	/**
	 * Guarda lat/lng en sesión WC.
	 *
	 * @param float $lat Lat.
	 * @param float $lng Lng.
	 */
	public static function set_session_coords( $lat, $lng ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return;
		}
		WC()->session->set( self::SESSION_LAT, $lat );
		WC()->session->set( self::SESSION_LNG, $lng );
	}

	/**
	 * Limpia coords de sesión.
	 */
	public static function clear_session_coords() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		WC()->session->set( self::SESSION_LAT, null );
		WC()->session->set( self::SESSION_LNG, null );
	}

	/**
	 * Registra Leaflet + checkout (enqueue bajo demanda).
	 */
	public static function register_assets() {
		// Leaflet / fuentes: reutiliza handles del checker si ya registrados.
		if ( ! wp_style_is( 'cobertura-local-leaflet', 'registered' ) ) {
			wp_register_style(
				'cobertura-local-leaflet',
				COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.css',
				array(),
				'1.9.4'
			);
		}
		if ( ! wp_style_is( 'cobertura-local-fonts', 'registered' ) ) {
			wp_register_style(
				'cobertura-local-fonts',
				COBERTURA_LOCAL_URL . 'assets/vendor/overpass/overpass.css',
				array(),
				COBERTURA_LOCAL_VERSION
			);
		}
		if ( ! wp_script_is( 'cobertura-local-leaflet', 'registered' ) ) {
			wp_register_script(
				'cobertura-local-leaflet',
				COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.js',
				array(),
				'1.9.4',
				true
			);
		}

		wp_register_style(
			'cobertura-local-checkout',
			COBERTURA_LOCAL_URL . 'assets/css/checkout.css',
			array( 'cobertura-local-leaflet', 'cobertura-local-fonts' ),
			COBERTURA_LOCAL_VERSION
		);
		wp_register_script(
			'cobertura-local-checkout',
			COBERTURA_LOCAL_URL . 'assets/js/checkout.js',
			array( 'cobertura-local-leaflet', 'jquery' ),
			COBERTURA_LOCAL_VERSION,
			true
		);
	}

	/**
	 * Encola en checkout (clásico o bloques).
	 */
	public static function maybe_enqueue() {
		if ( ! self::should_load() ) {
			return;
		}

		wp_enqueue_style( 'cobertura-local-checkout' );
		wp_enqueue_script( 'cobertura-local-checkout' );

		$cfg = self::front_config();
		wp_add_inline_script(
			'cobertura-local-checkout',
			'window.coberturaLocalCheckout = ' . wp_json_encode( $cfg ) . ';',
			'before'
		);
	}

	/**
	 * ¿Cargar mapa en esta petición?
	 *
	 * @return bool
	 */
	public static function should_load() {
		if ( ! self::has_zones() ) {
			return false;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return false;
		}
		return true;
	}

	/**
	 * Config front.
	 *
	 * @return array<string, mixed>
	 */
	public static function front_config() {
		$s       = Cobertura_Local_Checker::settings();
		$session = self::session_coords();

		return array(
			'restUrl'   => esc_url_raw( rest_url( Cobertura_Local_Checker::REST_NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'zones'     => Cobertura_Local_Checker::public_zones(),
			'center'    => array(
				'lat'  => (float) $s['default_lat'],
				'lng'  => (float) $s['default_lng'],
				'zoom' => (int) $s['default_zoom'],
			),
			'pin'       => $session
				? array(
					'lat' => $session['lat'],
					'lng' => $session['lon'],
				)
				: null,
			'messages'  => array(
				'title'       => __( 'Delivery point', '15-min-zones' ),
				'hint'        => __( 'Drag the pin or click the map to fine-tune. The checkout address updates the point.', '15-min-zones' ),
				'legendTitle' => __( 'Zones', '15-min-zones' ),
				'idle'        => __( 'Enter your address or place the pin on the map.', '15-min-zones' ),
				'checking'    => __( 'Checking delivery…', '15-min-zones' ),
				'covered'     => __( 'Local delivery available: {price} ({zone})', '15-min-zones' ),
				'uncovered'   => __( 'Outside the local delivery area', '15-min-zones' ),
				'error'       => __( 'We couldn\'t locate that address.', '15-min-zones' ),
				'geocoding'   => __( 'Finding it on the map…', '15-min-zones' ),
			),
			'debounceMs' => 700,
			'extNs'      => self::EXT_NS,
			'isBlock'    => self::is_block_checkout(),
		);
	}

	/**
	 * Checkout por bloques (heurística).
	 *
	 * @return bool
	 */
	public static function is_block_checkout() {
		if ( ! function_exists( 'has_block' ) ) {
			return false;
		}
		$page_id = (int) get_option( 'woocommerce_checkout_page_id' );
		if ( $page_id < 1 ) {
			return false;
		}
		return has_block( 'woocommerce/checkout', $page_id );
	}

	/**
	 * Markup clásico (+ contenedor para inyección en bloques vía JS).
	 */
	public static function render_classic() {
		if ( ! self::should_load() ) {
			return;
		}
		// En bloques el formulario clásico no se usa; el JS inyecta el mismo markup.
		if ( self::is_block_checkout() ) {
			return;
		}
		echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapa.
	}

	/**
	 * HTML del widget.
	 *
	 * @return string
	 */
	public static function markup() {
		$session = self::session_coords();
		$lat     = $session ? (string) $session['lat'] : '';
		$lng     = $session ? (string) $session['lon'] : '';

		ob_start();
		?>
		<section class="cl-checkout" id="cobertura-local-checkout-map" data-cl-checkout aria-label="<?php echo esc_attr__( 'Delivery point', '15-min-zones' ); ?>">
			<header class="cl-checkout__head">
				<h3 class="cl-checkout__title"><?php echo esc_html__( 'Delivery point', '15-min-zones' ); ?></h3>
				<p class="cl-checkout__hint"><?php echo esc_html__( 'Drag the pin or click the map to fine-tune. The checkout address updates the point.', '15-min-zones' ); ?></p>
			</header>

			<div class="cl-checkout__stage">
				<div class="cl-checkout__map" role="presentation"></div>
				<aside class="cl-checkout__legend" aria-label="<?php echo esc_attr__( 'Zones', '15-min-zones' ); ?>">
					<span class="cl-checkout__legend-title"><?php echo esc_html__( 'Zones', '15-min-zones' ); ?></span>
					<ul class="cl-checkout__legend-list"></ul>
				</aside>
			</div>

			<p class="cl-checkout__status" data-cl-status aria-live="polite"><?php echo esc_html__( 'Enter your address or place the pin on the map.', '15-min-zones' ); ?></p>

			<input type="hidden" name="cobertura_local_lat" id="cobertura_local_lat" value="<?php echo esc_attr( $lat ); ?>" />
			<input type="hidden" name="cobertura_local_lng" id="cobertura_local_lng" value="<?php echo esc_attr( $lng ); ?>" />
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Captura lat/lng del post_data de update_checkout.
	 *
	 * @param string $post_data Query string.
	 */
	public static function capture_posted_coords( $post_data ) {
		parse_str( (string) $post_data, $data );
		if ( ! is_array( $data ) ) {
			return;
		}

		$has_lat = isset( $data['cobertura_local_lat'] ) && '' !== $data['cobertura_local_lat'];
		$has_lng = isset( $data['cobertura_local_lng'] ) && '' !== $data['cobertura_local_lng'];

		if ( ! $has_lat || ! $has_lng ) {
			return;
		}

		self::set_session_coords( $data['cobertura_local_lat'], $data['cobertura_local_lng'] );

		// Fuerza recálculo de paquetes con las nuevas coords.
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->calculate_shipping();
		}
	}

	/**
	 * Guarda meta en pedido (checkout clásico).
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Posted data.
	 */
	public static function save_order_coords( $order, $data ) {
		$lat = isset( $_POST['cobertura_local_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['cobertura_local_lat'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lng = isset( $_POST['cobertura_local_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['cobertura_local_lng'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ( null === $lat || '' === $lat || null === $lng || '' === $lng ) ) {
			$session = self::session_coords();
			if ( $session ) {
				$lat = $session['lat'];
				$lng = $session['lon'];
			}
		}

		if ( null === $lat || '' === $lat || null === $lng || '' === $lng ) {
			// Sin pin: la misma dirección que ya se buscó para calcular el envío (sale de la caché).
			$found = self::order_address_coords( $order );
			if ( ! $found ) {
				return;
			}
			$lat = $found['lat'];
			$lng = $found['lon'];
		}

		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return;
		}

		$order->update_meta_data( self::META_LAT, $lat );
		$order->update_meta_data( self::META_LNG, $lng );
	}

	/**
	 * Coordenadas de la dirección de envío del pedido (mismo texto que usa el método de envío).
	 *
	 * @param WC_Order $order Pedido.
	 * @return array{lat:float,lon:float}|null
	 */
	public static function order_address_coords( $order ) {
		if ( ! $order instanceof WC_Order || ! class_exists( 'Cobertura_Local_Geocoder' ) ) {
			return null;
		}
		$parts = array_filter(
			array(
				$order->get_shipping_address_1(),
				$order->get_shipping_address_2(),
				$order->get_shipping_postcode(),
				$order->get_shipping_city(),
				$order->get_shipping_state(),
				$order->get_shipping_country(),
			)
		);
		if ( empty( $parts ) ) {
			return null;
		}
		return Cobertura_Local_Geocoder::geocode( implode( ', ', $parts ) );
	}

	/**
	 * Meta en admin (pedido).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_order_coords( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$lat = $order->get_meta( self::META_LAT );
		$lng = $order->get_meta( self::META_LNG );
		if ( '' === $lat || '' === $lng || null === $lat || null === $lng ) {
			return;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		$url = 'https://www.openstreetmap.org/?mlat=' . rawurlencode( (string) $lat ) . '&mlon=' . rawurlencode( (string) $lng ) . '#map=17/' . rawurlencode( (string) $lat ) . '/' . rawurlencode( (string) $lng );
		echo '<p class="cl-admin-order-coords"><strong>' . esc_html__( 'Delivery point (15 Min Zones)', '15-min-zones' ) . ':</strong> ';
		echo esc_html( number_format( $lat, 6, '.', '' ) . ', ' . number_format( $lng, 6, '.', '' ) );
		echo ' — <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View on map', '15-min-zones' ) . '</a></p>';
	}

	/**
	 * Extensiones Store API (bloques).
	 */
	public static function register_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::EXT_NS,
				'callback'  => array( __CLASS__, 'store_api_update_coords' ),
			)
		);

		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => 'checkout',
					'namespace'       => self::EXT_NS,
					'schema_callback' => array( __CLASS__, 'store_api_schema' ),
					'data_callback'   => array( __CLASS__, 'store_api_data' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
	}

	/**
	 * Callback extensionCartUpdate: { lat, lng } | { clear: true }.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	public static function store_api_update_coords( $data ) {
		if ( ! empty( $data['clear'] ) ) {
			self::clear_session_coords();
			return;
		}
		if ( isset( $data['lat'], $data['lng'] ) ) {
			self::set_session_coords( $data['lat'], $data['lng'] );
		}
	}

	/**
	 * Schema extensión checkout.
	 *
	 * @return array<string, mixed>
	 */
	public static function store_api_schema() {
		return array(
			'lat' => array(
				'description' => __( 'Delivery point latitude', '15-min-zones' ),
				'type'        => array( 'number', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'optional'    => true,
			),
			'lng' => array(
				'description' => __( 'Delivery point longitude', '15-min-zones' ),
				'type'        => array( 'number', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'optional'    => true,
			),
		);
	}

	/**
	 * Datos extensión checkout (lectura).
	 *
	 * @return array<string, mixed>
	 */
	public static function store_api_data() {
		$session = self::session_coords();
		return array(
			'lat' => $session ? $session['lat'] : null,
			'lng' => $session ? $session['lon'] : null,
		);
	}

	/**
	 * Guarda coords desde request Store API.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 */
	public static function store_api_save_order_coords( $order, $request ) {
		$ext = $request->get_param( 'extensions' );
		$lat = null;
		$lng = null;

		if ( is_array( $ext ) && isset( $ext[ self::EXT_NS ] ) && is_array( $ext[ self::EXT_NS ] ) ) {
			$lat = $ext[ self::EXT_NS ]['lat'] ?? null;
			$lng = $ext[ self::EXT_NS ]['lng'] ?? null;
		}

		if ( ( null === $lat || '' === $lat || null === $lng || '' === $lng ) ) {
			$session = self::session_coords();
			if ( $session ) {
				$lat = $session['lat'];
				$lng = $session['lon'];
			}
		}

		if ( null === $lat || '' === $lat || null === $lng || '' === $lng ) {
			// Sin pin: la misma dirección que ya se buscó para calcular el envío (sale de la caché).
			$found = self::order_address_coords( $order );
			if ( ! $found ) {
				return;
			}
			$lat = $found['lat'];
			$lng = $found['lon'];
		}

		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return;
		}

		$order->update_meta_data( self::META_LAT, $lat );
		$order->update_meta_data( self::META_LNG, $lng );
	}
}
