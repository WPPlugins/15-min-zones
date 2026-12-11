<?php
/**
 * Checker de cobertura: shortcode, bloque Gutenberg, REST público.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storefront coverage checker.
 */
class Cobertura_Local_Checker {

	const OPTION_KEY      = 'cobertura_local_checker';
	const PAGE_OPTION_KEY = 'cobertura_local_checker_page_id';
	const REST_NS         = 'cobertura-local/v1';

	/** Colores por defecto de zonas (orden de id). */
	const DEFAULT_ZONE_COLORS = array( '#F0B429', '#3D9B8F', '#E07A5F' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_shortcode( 'cobertura_local_checker', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_ensure_page' ) );
	}

	/**
	 * Ajustes del checker (defaults + opción).
	 *
	 * @return array<string, mixed>
	 */
	public static function settings() {
		$defaults = array(
			'enabled'          => 1,
			'default_lat'      => 40.4168,
			'default_lng'      => -3.7038,
			'default_zoom'     => 12,
			'success_message'  => __( 'Yes, we deliver here: {price} · {eta}', '15-min-zones' ),
			'fail_message'     => __( 'We don\'t deliver here yet', '15-min-zones' ),
			'fail_cta'         => __( 'We\'re expanding soon. In the meantime, tell us your area and we\'ll let you know.', '15-min-zones' ),
			'eta_default'      => '15–20 min',
			'headline'         => __( 'Do we deliver to your street?', '15-min-zones' ),
			'subhead'          => __( 'Search your address, click the map or use your location.', '15-min-zones' ),
			'search_placeholder' => __( 'Street, number, city…', '15-min-zones' ),
		);

		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( $defaults, $stored );
	}

	/**
	 * Guarda ajustes del checker.
	 *
	 * @param array<string, mixed> $raw Datos crudos.
	 * @return array<string, mixed>
	 */
	public static function save_settings( $raw ) {
		$current = self::settings();

		$text = static function ( $key, $fallback ) use ( $raw ) {
			if ( ! array_key_exists( $key, $raw ) || null === $raw[ $key ] ) {
				return $fallback;
			}
			$val = sanitize_text_field( (string) $raw[ $key ] );
			return '' !== $val ? $val : $fallback;
		};

		$out = array(
			'enabled'            => ! empty( $raw['enabled'] ) ? 1 : 0,
			'default_lat'        => ( array_key_exists( 'default_lat', $raw ) && null !== $raw['default_lat'] && '' !== $raw['default_lat'] )
				? (float) $raw['default_lat']
				: (float) $current['default_lat'],
			'default_lng'        => ( array_key_exists( 'default_lng', $raw ) && null !== $raw['default_lng'] && '' !== $raw['default_lng'] )
				? (float) $raw['default_lng']
				: (float) $current['default_lng'],
			'default_zoom'       => ( array_key_exists( 'default_zoom', $raw ) && null !== $raw['default_zoom'] && '' !== $raw['default_zoom'] )
				? max( 3, min( 18, (int) $raw['default_zoom'] ) )
				: (int) $current['default_zoom'],
			'success_message'    => $text( 'success_message', $current['success_message'] ),
			'fail_message'       => $text( 'fail_message', $current['fail_message'] ),
			'fail_cta'           => $text( 'fail_cta', $current['fail_cta'] ),
			'eta_default'        => $text( 'eta_default', $current['eta_default'] ),
			'headline'           => $text( 'headline', $current['headline'] ),
			'subhead'            => $text( 'subhead', $current['subhead'] ),
			'search_placeholder' => $text( 'search_placeholder', $current['search_placeholder'] ),
		);

		update_option( self::OPTION_KEY, $out, false );
		return $out;
	}

	/**
	 * Activación: asegura página.
	 */
	public static function on_activate() {
		self::ensure_page();
	}

	/**
	 * Admin: crea página si falta.
	 */
	public static function maybe_ensure_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		self::ensure_page();
	}

	/**
	 * Crea la página «Comprobar cobertura» con el shortcode si no existe.
	 *
	 * @return int Page ID.
	 */
	public static function ensure_page() {
		$page_id = (int) get_option( self::PAGE_OPTION_KEY, 0 );
		if ( $page_id > 0 ) {
			$post = get_post( $page_id );
			if ( $post && 'trash' !== $post->post_status ) {
				return $page_id;
			}
		}

		$existing = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'name'           => 'comprobar-cobertura',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $existing[0] ) ) {
			update_option( self::PAGE_OPTION_KEY, (int) $existing[0], false );
			return (int) $existing[0];
		}

		$by_title = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'title'          => __( 'Check delivery', '15-min-zones' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $by_title[0] ) ) {
			update_option( self::PAGE_OPTION_KEY, (int) $by_title[0], false );
			return (int) $by_title[0];
		}

		$new_id = wp_insert_post(
			array(
				'post_title'   => __( 'Check delivery', '15-min-zones' ),
				'post_name'    => sanitize_title( __( 'Check delivery', '15-min-zones' ) ),
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '<!-- wp:shortcode -->[cobertura_local_checker]<!-- /wp:shortcode -->',
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		update_option( self::PAGE_OPTION_KEY, (int) $new_id, false );
		return (int) $new_id;
	}

	/**
	 * URL pública de la página checker (si existe).
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) get_option( self::PAGE_OPTION_KEY, 0 );
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Zonas públicas para mapa (sin secretos).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function public_zones() {
		$out = array();
		$i   = 0;
		foreach ( Cobertura_Local_Zones_Store::all() as $zone ) {
			if ( empty( $zone['geojson'] ) ) {
				continue;
			}
			$color = self::DEFAULT_ZONE_COLORS[ $i % count( self::DEFAULT_ZONE_COLORS ) ];
			++$i;

			$eta = self::settings()['eta_default'];
			if ( ! empty( $zone['isochrone']['minutes'] ) ) {
				$m   = (int) $zone['isochrone']['minutes'];
				$eta = sprintf(
					/* translators: %d: minutes */
					__( '%d min', '15-min-zones' ),
					$m
				);
			}

			$out[] = array(
				'id'        => (string) ( $zone['id'] ?? '' ),
				'name'      => (string) ( $zone['name'] ?? '' ),
				'cost'      => isset( $zone['cost'] ) ? (float) $zone['cost'] : 0.0,
				'cost_html' => function_exists( 'wc_price' ) ? wc_price( (float) ( $zone['cost'] ?? 0 ) ) : (string) ( $zone['cost'] ?? '0' ),
				'min_order' => isset( $zone['min_order'] ) && '' !== $zone['min_order'] ? (float) $zone['min_order'] : null,
				'free_from' => Cobertura_Local_Zones_Store::free_from( $zone ),
				'free_note' => self::free_note( $zone ),
				'schedule'  => Cobertura_Local_Zones_Store::schedule_label( $zone ),
				'color'     => $color,
				'eta'       => $eta,
				'geojson'   => $zone['geojson'],
			);
		}
		return $out;
	}

	/**
	 * REST routes.
	 */
	public static function register_rest() {
		register_rest_route(
			self::REST_NS,
			'/zones',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_zones' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NS,
			'/check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_check' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'lat'     => array(
						'type'     => 'number',
						'required' => false,
					),
					'lng'     => array(
						'type'     => 'number',
						'required' => false,
					),
					'address' => array(
						'type'     => 'string',
						'required' => false,
					),
					'source'  => array(
						'type'     => 'string',
						'required' => false,
						'default'  => 'checker',
					),
				),
			)
		);
	}

	/**
	 * GET /zones
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_zones() {
		$s = self::settings();
		return rest_ensure_response(
			array(
				'zones'   => self::public_zones(),
				'center'  => array(
					'lat'  => (float) $s['default_lat'],
					'lng'  => (float) $s['default_lng'],
					'zoom' => (int) $s['default_zoom'],
				),
				'enabled' => ! empty( $s['enabled'] ),
			)
		);
	}

	/**
	 * POST /check — point-in-polygon server-side (sin ORS).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_check( $request ) {
		// El flag «enabled» solo oculta el shortcode/bloque; el endpoint PIP
		// sigue disponible para el mapa de checkout y clientes legítimos.
		$s = self::settings();

		$lat     = $request->get_param( 'lat' );
		$lng     = $request->get_param( 'lng' );
		$address = $request->get_param( 'address' );
		$label   = '';

		$no_coords = null === $lat || null === $lng || '' === $lat || '' === $lng;
		$address   = is_string( $address ) ? trim( mb_substr( $address, 0, 200 ) ) : '';
		if ( $no_coords && '' === $address ) {
			return new WP_Error(
				'cobertura_local_coords',
				__( 'We couldn\'t find that address. Try street, number and city.', '15-min-zones' ),
				array( 'status' => 400 )
			);
		}

		if ( $no_coords ) {
			$coords = Cobertura_Local_Geocoder::geocode( $address );
			if ( ! $coords ) {
				return new WP_Error(
					'cobertura_local_geocode',
					__( 'We couldn\'t find that address. Try street, number and city.', '15-min-zones' ),
					array( 'status' => 404 )
				);
			}
			$lat   = $coords['lat'];
			$lng   = $coords['lon'];
			$label = isset( $coords['label'] ) ? $coords['label'] : (string) $address;
		}

		$lat = (float) $lat;
		$lng = (float) $lng;

		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return new WP_Error(
				'cobertura_local_coords',
				__( 'Invalid coordinates.', '15-min-zones' ),
				array( 'status' => 400 )
			);
		}

		// Solo geografía: el checker no filtra por pedido mínimo.
		$zone = self::find_cheapest_geo_only( $lng, $lat );

		$currency = function_exists( 'get_woocommerce_currency_symbol' )
			? get_woocommerce_currency_symbol()
			: '€';

		if ( ! $zone ) {
			$message = (string) $s['fail_message'];
			$source  = $request->get_param( 'source' );
			$source  = is_string( $source ) && '' !== $source ? $source : 'checker';
			// Opt-in: solo lat/lng redondeados + fuente (sin dirección ni email).
			if ( class_exists( 'Cobertura_Local_Unserved' ) ) {
				Cobertura_Local_Unserved::log( $lat, $lng, $source );
			}
			$response = array(
				'covered' => false,
				'lat'     => $lat,
				'lng'     => $lng,
				'label'   => $label,
				'message' => $message,
				'cta'     => (string) $s['fail_cta'],
				'zone'    => null,
			);
			/**
			 * Respuesta de «Comprobar reparto» cuando la dirección queda fuera.
			 *
			 * @param array  $response Respuesta.
			 * @param float  $lat      Latitud.
			 * @param float  $lng      Longitud.
			 * @param string $label    Dirección encontrada.
			 */
			return rest_ensure_response( apply_filters( 'cobertura_local_check_response', $response, $lat, $lng, $label ) );
		}

		$cost      = isset( $zone['cost'] ) ? (float) $zone['cost'] : 0.0;
		$cost_html = function_exists( 'wc_price' ) ? wc_price( $cost ) : number_format( $cost, 2, ',', '.' ) . ' ' . $currency;
		$eta       = (string) $s['eta_default'];
		if ( ! empty( $zone['isochrone']['minutes'] ) ) {
			$eta = sprintf(
				/* translators: %d: minutes */
				__( '%d min', '15-min-zones' ),
				(int) $zone['isochrone']['minutes']
			);
		}

		// Mensaje storefront: precio en texto plano con el formato de la tienda.
		$price_plain = Cobertura_Local_Zones_Store::money_plain( $cost );
		$message     = str_replace(
			array( '{price}', '{eta}', '{zone}' ),
			array( $price_plain, $eta, (string) ( $zone['name'] ?? '' ) ),
			(string) $s['success_message']
		);

		$color = self::DEFAULT_ZONE_COLORS[0];
		foreach ( Cobertura_Local_Zones_Store::all() as $idx => $z ) {
			if ( isset( $z['id'] ) && (string) $z['id'] === (string) ( $zone['id'] ?? '' ) ) {
				$color = self::DEFAULT_ZONE_COLORS[ $idx % count( self::DEFAULT_ZONE_COLORS ) ];
				break;
			}
		}

		return rest_ensure_response(
			array(
				'covered' => true,
				'lat'     => $lat,
				'lng'     => $lng,
				'label'   => $label,
				'message' => $message,
				'zone'    => array(
					'id'        => (string) ( $zone['id'] ?? '' ),
					'name'      => (string) ( $zone['name'] ?? '' ),
					'cost'      => $cost,
					'cost_html' => $cost_html,
					'eta'       => $eta,
					'color'     => $color,
					'min_order' => isset( $zone['min_order'] ) && '' !== $zone['min_order'] ? (float) $zone['min_order'] : null,
					'free_from' => Cobertura_Local_Zones_Store::free_from( $zone ),
					'free_note' => self::free_note( $zone ),
					'schedule'  => Cobertura_Local_Zones_Store::schedule_label( $zone ),
					'open_now'  => Cobertura_Local_Zones_Store::is_open( $zone ),
				),
			)
		);
	}

	/**
	 * Texto «Envío gratis desde 25,00 €» o '' si la zona no lo tiene.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return string
	 */
	public static function free_note( $zone ) {
		$free = Cobertura_Local_Zones_Store::free_from( $zone );
		if ( null === $free ) {
			return '';
		}
		return sprintf(
			/* translators: %s: amount */
			__( 'Free delivery from %s', '15-min-zones' ),
			Cobertura_Local_Zones_Store::money_plain( $free )
		);
	}

	/**
	 * Match geo sin filtrar por pedido mínimo (para el checker público).
	 *
	 * @param float $lon Lon.
	 * @param float $lat Lat.
	 * @return array<string, mixed>|null
	 */
	protected static function find_cheapest_geo_only( $lon, $lat ) {
		$best      = null;
		$best_cost = null;

		foreach ( Cobertura_Local_Zones_Store::all() as $zone ) {
			if ( empty( $zone['geojson'] ) ) {
				continue;
			}
			if ( ! Cobertura_Local_Zones_Store::contains( $zone, $lon, $lat ) ) {
				continue;
			}
			$cost = isset( $zone['cost'] ) ? (float) $zone['cost'] : 0.0;
			if ( null === $best_cost || $cost < $best_cost ) {
				$best      = $zone;
				$best_cost = $cost;
			}
		}

		return $best;
	}

	/**
	 * Registra assets (enqueue bajo demanda).
	 */
	public static function register_assets() {
		wp_register_style(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.css',
			array(),
			'1.9.4'
		);
		wp_register_style(
			'cobertura-local-fonts',
			COBERTURA_LOCAL_URL . 'assets/vendor/overpass/overpass.css',
			array(),
			COBERTURA_LOCAL_VERSION
		);
		wp_register_style(
			'cobertura-local-checker',
			COBERTURA_LOCAL_URL . 'assets/css/checker.css',
			array( 'cobertura-local-leaflet', 'cobertura-local-fonts' ),
			COBERTURA_LOCAL_VERSION
		);

		wp_register_script(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.js',
			array(),
			'1.9.4',
			true
		);
		wp_register_script(
			'cobertura-local-checker',
			COBERTURA_LOCAL_URL . 'assets/js/checker.js',
			array( 'cobertura-local-leaflet' ),
			COBERTURA_LOCAL_VERSION,
			true
		);
	}

	/**
	 * Config JSON para el front (embebido en el markup; más fiable que localize en shortcodes).
	 *
	 * @param string $instance_id Id DOM.
	 * @return array<string, mixed>
	 */
	public static function front_config( $instance_id = 'cl-checker' ) {
		$s = self::settings();
		return array(
			'restUrl'  => esc_url_raw( rest_url( self::REST_NS ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'instance' => $instance_id,
			'zones'    => self::public_zones(),
			'center'   => array(
				'lat'  => (float) $s['default_lat'],
				'lng'  => (float) $s['default_lng'],
				'zoom' => (int) $s['default_zoom'],
			),
			'messages' => array(
				'success'        => (string) $s['success_message'],
				'fail'           => (string) $s['fail_message'],
				'failCta'        => (string) $s['fail_cta'],
				'etaDefault'     => (string) $s['eta_default'],
				'searching'      => __( 'Searching…', '15-min-zones' ),
				'checking'       => __( 'Checking delivery…', '15-min-zones' ),
				'geoDenied'      => __( 'We couldn\'t use your location. Type the address or click the map.', '15-min-zones' ),
				'geoUnavailable' => __( 'Location isn\'t available in this browser.', '15-min-zones' ),
				'empty'          => __( 'Type an address or click the map.', '15-min-zones' ),
				'error'          => __( 'Something went wrong. Please try again.', '15-min-zones' ),
				'legendTitle'    => __( 'Zones', '15-min-zones' ),
				'useLocation'    => __( 'Use my location', '15-min-zones' ),
				'check'          => __( 'Check', '15-min-zones' ),
				'zoneLabel'      => __( 'Zone', '15-min-zones' ),
			),
			'copy'     => array(
				'headline'    => (string) $s['headline'],
				'subhead'     => (string) $s['subhead'],
				'placeholder' => (string) $s['search_placeholder'],
			),
		);
	}

	/**
	 * Encola assets del checker.
	 */
	public static function enqueue() {
		$s = self::settings();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		wp_enqueue_style( 'cobertura-local-checker' );
		wp_enqueue_script( 'cobertura-local-checker' );
		/**
		 * La página «Comprobar reparto» se está cargando.
		 */
		do_action( 'cobertura_local_checker_enqueued' );
	}

	/**
	 * Shortcode markup.
	 *
	 * @param array<string, string>|string $atts Atributos.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$s = self::settings();
		if ( empty( $s['enabled'] ) ) {
			return '';
		}

		static $n = 0;
		++$n;
		$id = 'cl-checker-' . $n;

		self::enqueue();
		$config = wp_json_encode( self::front_config( $id ) );
		if ( ! $config ) {
			$config = '{}';
		}

		ob_start();
		?>
		<section class="cl-checker" id="<?php echo esc_attr( $id ); ?>" data-cl-checker aria-label="<?php echo esc_attr( (string) $s['headline'] ); ?>">
			<script type="application/json" class="cl-checker__config"><?php echo $config; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode. ?></script>
			<div class="cl-checker__stage">
				<div class="cl-checker__map" role="presentation"></div>
				<div class="cl-checker__veil" aria-hidden="true"></div>

				<div class="cl-checker__chrome">
					<header class="cl-checker__intro">
						<h2 class="cl-checker__headline"><?php echo esc_html( (string) $s['headline'] ); ?></h2>
						<p class="cl-checker__subhead"><?php echo esc_html( (string) $s['subhead'] ); ?></p>
					</header>

					<form class="cl-checker__search" autocomplete="street-address" novalidate>
						<label class="cl-checker__sr" for="<?php echo esc_attr( $id ); ?>-q"><?php echo esc_html__( 'Address', '15-min-zones' ); ?></label>
						<input
							type="search"
							id="<?php echo esc_attr( $id ); ?>-q"
							class="cl-checker__input"
							name="q"
							placeholder="<?php echo esc_attr( (string) $s['search_placeholder'] ); ?>"
							enterkeyhint="search"
						/>
						<button type="submit" class="cl-checker__submit"><?php echo esc_html__( 'Check', '15-min-zones' ); ?></button>
						<button type="button" class="cl-checker__locate" aria-label="<?php echo esc_attr__( 'Use my location', '15-min-zones' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="2"/></svg>
						</button>
					</form>

					<aside class="cl-checker__legend" aria-label="<?php echo esc_attr__( 'Zones', '15-min-zones' ); ?>">
						<span class="cl-checker__legend-title"><?php echo esc_html__( 'Zones', '15-min-zones' ); ?></span>
						<ul class="cl-checker__legend-list"></ul>
					</aside>

					<div class="cl-checker__result" hidden aria-live="polite"></div>
				</div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Bloque Gutenberg dinámico (render = shortcode).
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			'cobertura-local/checker',
			array(
				'api_version'     => 2,
				'title'           => __( 'Check delivery', '15-min-zones' ),
				'description'     => __( 'Interactive map to check whether you deliver to an address.', '15-min-zones' ),
				'category'        => 'woocommerce',
				'icon'            => 'location-alt',
				'keywords'        => array( 'cobertura', 'mapa', 'reparto', 'delivery' ),
				'render_callback' => static function () {
					return Cobertura_Local_Checker::render_shortcode();
				},
				'supports'        => array(
					'html'   => false,
					'align'  => array( 'wide', 'full' ),
				),
			)
		);
	}
}
