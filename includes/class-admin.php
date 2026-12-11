<?php
/**
 * Pantalla de administración: listar / editar zonas + isócronas + ajustes ORS.
 *
 * @package CoberturaLocal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Cobertura_Local_Admin {

	/**
	 * Hooks admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_cobertura_local_save_zone', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_cobertura_local_delete_zone', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_cobertura_local_clear_zone', array( __CLASS__, 'handle_clear' ) );
		add_action( 'admin_post_cobertura_local_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_cobertura_local_generate_rings', array( __CLASS__, 'handle_generate_rings' ) );
		add_action( 'admin_post_cobertura_local_snooze_nudge', array( __CLASS__, 'handle_snooze_nudge' ) );
		add_action( 'wp_ajax_cobertura_local_generate_isochrone', array( __CLASS__, 'ajax_generate_isochrone' ) );
		add_action( 'wp_ajax_cobertura_local_test_ors', array( __CLASS__, 'ajax_test_ors' ) );
	}

	/**
	 * Tipografía del panel (Overpass: inspirada en las señales de carretera).
	 */
	const FONTS_URL = COBERTURA_LOCAL_URL . 'assets/vendor/overpass/overpass.css';

	/**
	 * Barra superior común: marca + pestañas.
	 *
	 * @param string $active Vista activa.
	 */
	public static function header( $active ) {
		self::render_header( $active );
	}

	/**
	 * Barra superior (implementación).
	 *
	 * @param string $active Vista activa.
	 */
	protected static function render_header( $active ) {
		if ( in_array( $active, array( 'edit', 'new' ), true ) ) {
			$active = 'list';
		}
		$tabs = array(
			'list'     => __( 'Zones', '15-min-zones' ),
			'rings'    => __( 'Automatic rings', '15-min-zones' ),
			'demand'   => __( 'Demand', '15-min-zones' ),
			'settings' => __( 'Settings', '15-min-zones' ),
		);
		/**
		 * Pestañas extra de la barra (las añaden extensiones).
		 *
		 * @param array<string, string> $tabs Clave de vista => etiqueta.
		 */
		$tabs   = (array) apply_filters( 'cobertura_local_admin_tabs', $tabs );
		$is_pro = Cobertura_Local_License::is_pro();
		?>
		<header class="cl-bar">
			<a class="cl-bar__brand" href="<?php echo esc_url( add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) ) ); ?>">
				<svg class="cl-bar__logo" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
					<circle cx="16" cy="16" r="14" fill="none" stroke="currentColor" stroke-width="2.5" opacity=".35" />
					<circle cx="16" cy="16" r="9" fill="none" stroke="currentColor" stroke-width="2.5" opacity=".65" />
					<circle cx="16" cy="16" r="4" fill="currentColor" />
				</svg>
				<span><?php echo esc_html__( '15 Min Zones', '15-min-zones' ); ?></span>
			</a>
			<nav class="cl-bar__tabs" aria-label="<?php echo esc_attr__( '15 Min Zones sections', '15-min-zones' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<?php $url = 'list' === $key ? add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) ) : add_query_arg( array( 'page' => 'cobertura-local', 'view' => $key ), admin_url( 'admin.php' ) ); ?>
					<a class="cl-bar__tab" href="<?php echo esc_url( $url ); ?>" <?php echo $key === $active ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( $is_pro ) : ?>
				<span class="cl-bar__plan"><?php echo esc_html__( 'Pro', '15-min-zones' ); ?></span>
			<?php else : ?>
				<a class="cl-bar__pro" href="<?php echo esc_url( Cobertura_Local_License::upgrade_url() ); ?>"><?php echo esc_html__( 'Upgrade to Pro', '15-min-zones' ); ?></a>
			<?php endif; ?>
		</header>
		<hr class="wp-header-end" />
		<?php
	}

	/**
	 * Tono de la «señal» de minutos de una zona.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return array{0:string,1:string} Texto y modificador CSS.
	 */
	protected static function zone_sign( $zone ) {
		$mins = isset( $zone['isochrone']['minutes'] ) ? (int) $zone['isochrone']['minutes'] : 0;
		if ( ! $mins ) {
			return array( __( 'Map', '15-min-zones' ), 'drawn' );
		}
		$tier = $mins <= 10 ? 'near' : ( $mins <= 20 ? 'mid' : 'far' );
		return array( sprintf( /* translators: %d: minutes */ __( '%d min', '15-min-zones' ), $mins ), $tier );
	}

	/**
	 * ¿Toca enseñar la invitación a Pro? Solo versión gratis, con datos
	 * suficientes (Unserved::maturity «ready») y si no la han pospuesto.
	 *
	 * @return array{days:int,count:int}|null
	 */
	protected static function nudge_data() {
		if ( Cobertura_Local_License::is_pro() || ! Cobertura_Local_Unserved::is_enabled() ) {
			return null;
		}
		$until = (int) get_user_meta( get_current_user_id(), 'cobertura_local_nudge_until', true );
		if ( $until > time() ) {
			return null;
		}
		$m = Cobertura_Local_Unserved::maturity();
		if ( 'ready' !== $m['stage'] ) {
			return null;
		}
		return array(
			'days'  => $m['days'],
			'count' => $m['count'],
		);
	}

	/**
	 * Invitación a Pro con los datos reales de la tienda (pantalla de zonas).
	 */
	protected static function render_pro_nudge() {
		$data = self::nudge_data();
		if ( ! $data ) {
			return;
		}
		$demand_url = add_query_arg( array( 'page' => 'cobertura-local', 'view' => 'demand' ), admin_url( 'admin.php' ) );
		$snooze_url = wp_nonce_url( admin_url( 'admin-post.php?action=cobertura_local_snooze_nudge' ), 'cobertura_local_snooze_nudge' );
		?>
		<aside class="cl-nudge" aria-labelledby="cl-nudge-title">
			<div class="cl-nudge__figure">
				<span class="cl-nudge__num"><?php echo esc_html( (string) $data['count'] ); ?></span>
				<span class="cl-nudge__lbl"><?php echo esc_html__( 'searches outside your zones', '15-min-zones' ); ?></span>
			</div>
			<div class="cl-nudge__body">
				<h2 id="cl-nudge-title">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: days using the plugin */
							__( '%d days with us, and we already know where customers are looking for you', '15-min-zones' ),
							$data['days']
						)
					);
					?>
				</h2>
				<p><?php echo esc_html__( 'These are customers who wanted to order from you but couldn\'t, because you don\'t deliver to their street. With Pro, the simulator shows how many orders and how much money per month you\'d gain by expanding your zone, and you expand it in 1 click.', '15-min-zones' ); ?></p>
				<p class="cl-nudge__actions">
					<a class="button button-primary" href="<?php echo esc_url( Cobertura_Local_License::upgrade_url() ); ?>"><?php echo esc_html__( 'See how much I\'d gain', '15-min-zones' ); ?></a>
					<a class="button" href="<?php echo esc_url( $demand_url ); ?>"><?php echo esc_html__( 'See where they look for me', '15-min-zones' ); ?></a>
					<a class="cl-nudge__later" href="<?php echo esc_url( $snooze_url ); ?>"><?php echo esc_html__( 'Not now', '15-min-zones' ); ?></a>
				</p>
			</div>
		</aside>
		<?php
	}

	/**
	 * «Ahora no»: oculta la invitación 30 días para este usuario.
	 */
	public static function handle_snooze_nudge() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_snooze_nudge' );
		update_user_meta( get_current_user_id(), 'cobertura_local_nudge_until', time() + 30 * DAY_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Descripción corta de una zona para la tabla.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return string
	 */
	protected static function zone_short_type( $zone ) {
		if ( empty( $zone['isochrone'] ) || ! is_array( $zone['isochrone'] ) ) {
			return __( 'Drawn by hand', '15-min-zones' );
		}
		$prof     = (string) ( $zone['isochrone']['profile'] ?? '' );
		$profiles = Cobertura_Local_ORS_Client::profiles();
		$mode     = isset( $profiles[ $prof ] ) ? $profiles[ $prof ]['label'] : '';
		if ( ! empty( $zone['isochrone']['approximate'] ) ) {
			/* translators: %s: delivery mode */
			return sprintf( __( '%s · approximate, for testing only', '15-min-zones' ), $mode );
		}
		/* translators: %s: delivery mode */
		return sprintf( __( '%s · along real streets', '15-min-zones' ), $mode );
	}

	/**
	 * Menú bajo WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( '15 Min Zones', '15-min-zones' ),
			__( '15 Min Zones', '15-min-zones' ),
			'manage_woocommerce',
			'cobertura-local',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Vista actual: list | edit | new | settings | demand | upgrade.
	 *
	 * @return string
	 */
	protected static function current_view() {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$known = array_merge(
			array( 'list', 'edit', 'new', 'settings', 'demand', 'upgrade', 'rings' ),
			array_keys( (array) apply_filters( 'cobertura_local_admin_tabs', array() ) )
		);
		if ( ! in_array( $view, $known, true ) ) {
			return 'list';
		}
		return $view;
	}

	/**
	 * Assets solo en nuestra página (mapa solo al editar/crear/demanda).
	 *
	 * @param string $hook Hook de pantalla.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_cobertura-local' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'cobertura-local-fonts',
			self::FONTS_URL,
			array(),
			COBERTURA_LOCAL_VERSION
		);
		wp_enqueue_style(
			'cobertura-local-admin',
			COBERTURA_LOCAL_URL . 'assets/css/admin.css',
			array( 'cobertura-local-fonts' ),
			COBERTURA_LOCAL_VERSION
		);

		$view = self::current_view();
		/**
		 * Assets de vistas añadidas por extensiones.
		 *
		 * @param string $view Vista actual.
		 */
		do_action( 'cobertura_local_admin_assets', $view );
		if ( 'demand' === $view ) {
			self::enqueue_demand_assets();
			return;
		}
		if ( 'settings' === $view ) {
			wp_enqueue_script(
				'cobertura-local-admin-settings',
				COBERTURA_LOCAL_URL . 'assets/js/admin-settings.js',
				array(),
				COBERTURA_LOCAL_VERSION,
				true
			);
			wp_localize_script(
				'cobertura-local-admin-settings',
				'CoberturaLocalSettings',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'cobertura_local_test_ors' ),
					'i18n'    => array(
						'testing' => __( 'Testing connection…', '15-min-zones' ),
						'error'   => __( 'Couldn\'t test the connection.', '15-min-zones' ),
					),
				)
			);
			return;
		}
		if ( in_array( $view, array( 'list', 'upgrade' ), true ) ) {
			return;
		}

		$zone    = null;
		$zone_id = isset( $_GET['zone_id'] ) ? sanitize_key( wp_unslash( $_GET['zone_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		if ( 'edit' === $view && $zone_id ) {
			$zone = Cobertura_Local_Zones_Store::get( $zone_id );
		}

		$iso = isset( $zone['isochrone'] ) && is_array( $zone['isochrone'] ) ? $zone['isochrone'] : array();

		wp_enqueue_style(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.css',
			array(),
			'1.9.4'
		);
		wp_enqueue_style(
			'cobertura-local-leaflet-draw',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet-draw/leaflet.draw.css',
			array( 'cobertura-local-leaflet' ),
			'1.0.4'
		);
		wp_enqueue_style(
			'cobertura-local-admin',
			COBERTURA_LOCAL_URL . 'assets/css/admin.css',
			array( 'cobertura-local-leaflet-draw', 'cobertura-local-fonts' ),
			COBERTURA_LOCAL_VERSION
		);

		wp_enqueue_script(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.js',
			array(),
			'1.9.4',
			true
		);
		wp_enqueue_script(
			'cobertura-local-leaflet-draw',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet-draw/leaflet.draw.js',
			array( 'cobertura-local-leaflet' ),
			'1.0.4',
			true
		);
		wp_enqueue_script(
			'cobertura-local-admin',
			COBERTURA_LOCAL_URL . 'assets/js/admin-map.js',
			array( 'cobertura-local-leaflet-draw', 'jquery' ),
			COBERTURA_LOCAL_VERSION,
			true
		);

		wp_localize_script(
			'cobertura-local-admin',
			'CoberturaLocalAdmin',
			array(
				'geojson'     => $zone['geojson'] ?? null,
				'defaultLat'  => isset( $iso['origin']['lat'] ) ? (float) $iso['origin']['lat'] : 40.4168,
				'defaultLng'  => isset( $iso['origin']['lng'] ) ? (float) $iso['origin']['lng'] : -3.7038,
				'defaultZoom' => 12,
				'originLat'   => isset( $iso['origin']['lat'] ) ? (float) $iso['origin']['lat'] : null,
				'originLng'   => isset( $iso['origin']['lng'] ) ? (float) $iso['origin']['lng'] : null,
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'cobertura_local_isochrone' ),
				'hasOrsKey'   => Cobertura_Local_ORS_Client::has_api_key(),
				'allowApprox' => Cobertura_Local_ORS_Client::allow_approx(),
				'i18n'        => array(
					'draw'           => __( 'Draw the area you deliver to, or generate a zone by delivery time below.', '15-min-zones' ),
					'edit'           => __( 'You can edit or delete the area and draw a new one.', '15-min-zones' ),
					'originHint'     => __( 'Click the map to mark where you deliver from.', '15-min-zones' ),
					'generating'     => __( 'Calculating the zone…', '15-min-zones' ),
					'generated'       => __( 'Zone calculated with real travel times. Check it on the map and save.', '15-min-zones' ),
					'generatedApprox' => __( 'Approximate zone (for testing only). For real travel times, connect OpenRouteService in Settings.', '15-min-zones' ),
					'error'           => __( 'Couldn\'t calculate the zone.', '15-min-zones' ),
					'needOrigin'      => __( 'Mark where you deliver from on the map before generating.', '15-min-zones' ),
				),
			)
		);
	}

	/**
	 * AJAX: generar isócrona (ORS o approx).
	 */
	public static function ajax_generate_isochrone() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You don\'t have permission to do this.', '15-min-zones' ) ),
				403
			);
		}
		check_ajax_referer( 'cobertura_local_isochrone', 'nonce' );

		$lat     = isset( $_POST['lat'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['lat'] ) ) : 0;
		$lng     = isset( $_POST['lng'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['lng'] ) ) : 0;
		$minutes = isset( $_POST['minutes'] ) ? absint( wp_unslash( $_POST['minutes'] ) ) : 15;
		$profile = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : 'cycling-regular';

		$result = Cobertura_Local_ORS_Client::generate( $lat, $lng, $minutes, $profile );
		if ( is_wp_error( $result ) ) {
			// Errores ORS (401/429/red) no rompen el admin: JSON de error usable.
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
					'status'  => Cobertura_Local_ORS_Client::connection_status(),
				)
			);
		}

		$approx = ! empty( $result['meta']['approximate'] );
		wp_send_json_success(
			array(
				'geojson'     => $result['geojson'],
				'meta'        => $result['meta'],
				'approximate' => $approx,
				'source'      => $approx ? 'approx' : 'ors',
				'label'       => $approx
					? __( 'approximate (for testing only)', '15-min-zones' )
					: __( 'Real travel time', '15-min-zones' ),
				'message'     => $approx
					? __( 'Approximate zone (for testing only). For real travel times, connect OpenRouteService in Settings.', '15-min-zones' )
					: __( 'Zone calculated with real travel times. Save it to use it at checkout.', '15-min-zones' ),
			)
		);
	}

	/**
	 * AJAX: probar conexión ORS (sin guardar zona).
	 */
	public static function ajax_test_ors() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You don\'t have permission to do this.', '15-min-zones' ) ),
				403
			);
		}
		check_ajax_referer( 'cobertura_local_test_ors', 'nonce' );

		$result = Cobertura_Local_ORS_Client::test_connection();
		$status = Cobertura_Local_ORS_Client::connection_status();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
					'status'  => $status,
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Connected. You can now create zones with real travel times.', '15-min-zones' ),
				'status'  => $status,
			)
		);
	}

	/**
	 * Guarda ajustes ORS.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_save_settings' );

		$key = isset( $_POST['ors_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ors_key'] ) ) : '';
		// No borrar la clave guardada si el campo llega vacío y la clave activa viene de env/archivo.
		$source = Cobertura_Local_ORS_Client::get_api_key_source();
		if ( '' !== $key || ! in_array( $source, array( 'env', 'file', 'constant' ), true ) ) {
			update_option( Cobertura_Local_ORS_Client::OPTION_KEY, $key, false );
		}

		$approx = ! empty( $_POST['allow_approx'] ) ? 1 : 0;
		update_option( Cobertura_Local_ORS_Client::OPTION_ALLOW_APPROX, $approx, false );

		Cobertura_Local_Checker::save_settings(
			array(
				'enabled'            => ! empty( $_POST['checker_enabled'] ),
				'default_lat'        => isset( $_POST['checker_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_lat'] ) ) : null,
				'default_lng'        => isset( $_POST['checker_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_lng'] ) ) : null,
				'default_zoom'       => isset( $_POST['checker_zoom'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_zoom'] ) ) : null,
				'success_message'    => isset( $_POST['checker_success'] ) ? sanitize_textarea_field( wp_unslash( $_POST['checker_success'] ) ) : null,
				'fail_message'       => isset( $_POST['checker_fail'] ) ? sanitize_textarea_field( wp_unslash( $_POST['checker_fail'] ) ) : null,
				'fail_cta'           => isset( $_POST['checker_fail_cta'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_fail_cta'] ) ) : null,
				'eta_default'        => isset( $_POST['checker_eta'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_eta'] ) ) : null,
				'headline'           => isset( $_POST['checker_headline'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_headline'] ) ) : null,
				'subhead'            => isset( $_POST['checker_subhead'] ) ? sanitize_textarea_field( wp_unslash( $_POST['checker_subhead'] ) ) : null,
				'search_placeholder' => isset( $_POST['checker_placeholder'] ) ? sanitize_text_field( wp_unslash( $_POST['checker_placeholder'] ) ) : null,
			)
		);

		update_option(
			Cobertura_Local_Unserved::OPTION_ENABLED,
			! empty( $_POST['log_unserved'] ) ? 1 : 0,
			false
		);

		Cobertura_Local_Checker::ensure_page();
		Cobertura_Local_Unserved::maybe_upgrade();
		Cobertura_Local_Unserved::maybe_seed_demo();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'cobertura-local',
					'view'    => 'settings',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Guarda zona (crear o editar).
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_save_zone' );

		$zone_id = isset( $_POST['zone_id'] ) ? sanitize_key( wp_unslash( $_POST['zone_id'] ) ) : '';

		// Both fields are JSON: decoded, then every value is cleaned field by field.
		$isochrone = null;
		if ( ! empty( $_POST['zone_isochrone'] ) ) {
			$isochrone = Cobertura_Local_Zones_Store::sanitize_isochrone_meta( json_decode( wp_unslash( $_POST['zone_isochrone'] ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_isochrone_meta().
		}
		$geojson = null;
		if ( ! empty( $_POST['zone_geojson'] ) ) {
			$geojson = Cobertura_Local_Geo::sanitize_geojson( json_decode( wp_unslash( $_POST['zone_geojson'] ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_geojson().
		}

		$result = Cobertura_Local_Zones_Store::save(
			array(
				'id'        => $zone_id,
				'name'      => isset( $_POST['zone_name'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_name'] ) ) : '',
				'cost'      => isset( $_POST['zone_cost'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_cost'] ) ) : '0',
				'min_order' => isset( $_POST['zone_min_order'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_min_order'] ) ) : '',
				'free_from' => isset( $_POST['zone_free_from'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_free_from'] ) ) : '',
				'days'       => isset( $_POST['zone_days'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['zone_days'] ) ) : array(),
				'hours_from' => isset( $_POST['zone_hours_from'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_hours_from'] ) ) : '',
				'hours_to'   => isset( $_POST['zone_hours_to'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_hours_to'] ) ) : '',
				'geojson'   => $geojson,
				'isochrone' => $isochrone,
			)
		);

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'page'    => 'cobertura-local',
					'view'    => $zone_id ? 'edit' : 'new',
					'zone_id' => $zone_id,
					'updated' => '0',
					'msg'     => rawurlencode( $result->get_error_message() ),
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'page'    => 'cobertura-local',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Borra una zona.
	 */
	public static function handle_delete() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_delete_zone' );

		$zone_id = isset( $_POST['zone_id'] ) ? sanitize_key( wp_unslash( $_POST['zone_id'] ) ) : '';
		$result  = Cobertura_Local_Zones_Store::delete( $zone_id );

		$redirect = add_query_arg(
			array(
				'page'    => 'cobertura-local',
				'cleared' => is_wp_error( $result ) ? '0' : '1',
				'msg'     => is_wp_error( $result ) ? rawurlencode( $result->get_error_message() ) : '',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Borra todas las zonas (compatibilidad).
	 */
	public static function handle_clear() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_clear_zone' );
		Cobertura_Local_Zones_Store::clear();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'cobertura-local',
					'cleared' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Assets del heatmap de demanda.
	 */
	protected static function enqueue_demand_assets() {
		wp_enqueue_style(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.css',
			array(),
			'1.9.4'
		);
		wp_enqueue_style(
			'cobertura-local-admin',
			COBERTURA_LOCAL_URL . 'assets/css/admin.css',
			array( 'cobertura-local-leaflet', 'cobertura-local-fonts' ),
			COBERTURA_LOCAL_VERSION
		);

		wp_enqueue_script(
			'cobertura-local-leaflet',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet/leaflet.js',
			array(),
			'1.9.4',
			true
		);
		wp_enqueue_script(
			'cobertura-local-leaflet-heat',
			COBERTURA_LOCAL_URL . 'assets/vendor/leaflet-heat/leaflet-heat.js',
			array( 'cobertura-local-leaflet' ),
			'0.2.0',
			true
		);
		wp_enqueue_script(
			'cobertura-local-demand',
			COBERTURA_LOCAL_URL . 'assets/js/admin-demand.js',
			array( 'cobertura-local-leaflet-heat' ),
			COBERTURA_LOCAL_VERSION,
			true
		);

		$s = Cobertura_Local_Checker::settings();
		wp_localize_script(
			'cobertura-local-demand',
			'CoberturaLocalDemand',
			array(
				'points'     => Cobertura_Local_Unserved::get_points( 2000 ),
				'zones'      => Cobertura_Local_Checker::public_zones(),
				'center'     => array(
					'lat'  => (float) $s['default_lat'],
					'lng'  => (float) $s['default_lng'],
					'zoom' => 11,
				),
				'countMonth' => Cobertura_Local_Unserved::count_this_month(),
				'countAll'   => Cobertura_Local_Unserved::count_all(),
				'enabled'    => Cobertura_Local_Unserved::is_enabled(),
				'i18n'       => array(
					'empty' => __( 'No searches outside your zones yet. When someone checks an address you don\'t cover, it shows up here: your map of where to expand.', '15-min-zones' ),
				),
			)
		);

		if ( Cobertura_Local_License::is_pro() ) {
			/**
			 * Assets extra de la pantalla Demanda (Pro: simulador).
			 */
			do_action( 'cobertura_local_demand_assets' );
		}
	}

	/**
	 * Render página.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$view = self::current_view();
		if ( 'settings' === $view ) {
			self::render_settings();
			return;
		}
		if ( 'demand' === $view ) {
			self::render_demand();
			return;
		}
		if ( 'upgrade' === $view ) {
			self::render_upgrade();
			return;
		}
		if ( 'rings' === $view ) {
			self::render_rings();
			return;
		}
		if ( 'new' === $view ) {
			self::render_edit_form( null );
			return;
		}
		if ( 'edit' === $view ) {
			$zone_id = isset( $_GET['zone_id'] ) ? sanitize_key( wp_unslash( $_GET['zone_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
			$zone    = $zone_id ? Cobertura_Local_Zones_Store::get( $zone_id ) : null;
			if ( ! $zone ) {
				echo '<div class="wrap"><div class="notice notice-error"><p>';
				echo esc_html__( 'Zone not found.', '15-min-zones' );
				echo '</p></div></div>';
				return;
			}
			self::render_edit_form( $zone );
			return;
		}
		if ( has_action( 'cobertura_local_render_view_' . $view ) ) {
			/**
			 * Vistas añadidas por extensiones.
			 */
			do_action( 'cobertura_local_render_view_' . $view );
			return;
		}

		self::render_list();
	}

	/**
	 * Página de precios / upgrade (Freemius o placeholder hasta cablear claves).
	 */
	protected static function render_upgrade() {
		$list_url = add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) );
		$is_pro   = Cobertura_Local_License::is_pro();
		$fs_ready = function_exists( 'cobertura_local_fs' ) && cobertura_local_fs();
		?>
		<div class="wrap cobertura-local-wrap cl-admin">
			<?php self::render_header( 'upgrade' ); ?>
			<h1 class="cl-title"><?php echo esc_html__( 'Choose your plan', '15-min-zones' ); ?></h1>

			<p class="cl-lead"><?php echo esc_html__( 'Your zones always keep working, even if you leave Pro one day.', '15-min-zones' ); ?></p>

			<div class="cl-plans">
				<section class="cl-plan">
					<h2><?php echo esc_html__( 'Free', '15-min-zones' ); ?></h2>
					<p class="cl-plan__price">0 €</p>
					<ul>
						<li><?php echo esc_html__( 'Unlimited zones', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( '“Check delivery” page and checkout map', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Zones by real travel time and automatic rings', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Free delivery over an amount, and delivery hours per zone', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Unmet demand map', '15-min-zones' ); ?></li>
					</ul>
					<?php if ( ! $is_pro ) : ?>
						<p class="cl-plan__current"><?php echo esc_html__( 'Your current plan', '15-min-zones' ); ?></p>
					<?php endif; ?>
				</section>
				<section class="cl-plan cl-plan--pro">
					<h2><?php echo esc_html__( 'Pro', '15-min-zones' ); ?></h2>
					<p class="cl-plan__price">
						<?php echo esc_html( sprintf( '%d €', Cobertura_Local_License::PRICE_PRO_YEARLY_EUR ) ); ?>
						<span><?php echo esc_html__( 'per year', '15-min-zones' ); ?></span>
					</p>
					<p class="cl-plan__alt">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: lifetime price EUR */
								__( 'Or €%d for life, one single payment (launch offer).', '15-min-zones' ),
								Cobertura_Local_License::PRICE_LIFETIME_EUR
							)
						);
						?>
					</p>
					<ul>
						<li><?php echo esc_html__( 'Everything in Free', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Waiting list: customers outside your zones leave their email, and we tell them when you get there', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Daily route: the best order to deliver today\'s orders, ready to print or open on the phone', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Delivery slots with a limited number of orders per slot and zone', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Simulator: how much you\'d gain by delivering further', '15-min-zones' ); ?></li>
						<li><?php echo esc_html__( 'Apply the expansion in 1 click', '15-min-zones' ); ?></li>
					</ul>
					<?php if ( $is_pro ) : ?>
						<p class="cl-plan__current"><?php echo esc_html__( 'Your current plan', '15-min-zones' ); ?></p>
					<?php elseif ( $fs_ready ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( Cobertura_Local_License::upgrade_url() ); ?>"><?php echo esc_html__( 'Upgrade to Pro', '15-min-zones' ); ?></a></p>
					<?php else : ?>
						<p class="cl-plan__soon"><?php echo esc_html__( 'Buying Pro isn\'t available on this site yet. Please try again later.', '15-min-zones' ); ?></p>
					<?php endif; ?>
				</section>
			</div>

			<section class="cl-agency" aria-labelledby="cl-agency-title">
				<div>
					<h2 id="cl-agency-title"><?php echo esc_html__( 'Do you build sites for several shops?', '15-min-zones' ); ?></h2>
					<p><?php echo esc_html__( 'A Pro licence covers 1 site. If you manage several, a pack is better value. It includes everything in Pro on every site.', '15-min-zones' ); ?></p>
				</div>
				<ul class="cl-agency__packs">
					<li>
						<span class="cl-agency__name"><?php echo esc_html__( 'Pro 5 sites', '15-min-zones' ); ?></span>
						<span class="cl-agency__price"><?php echo esc_html( sprintf( /* translators: %d: price EUR */ __( '€%d per year', '15-min-zones' ), Cobertura_Local_License::PRICE_PRO_5_SITES_EUR ) ); ?></span>
					</li>
					<li>
						<span class="cl-agency__name"><?php echo esc_html__( 'Agency, unlimited sites', '15-min-zones' ); ?></span>
						<span class="cl-agency__price"><?php echo esc_html( sprintf( /* translators: %d: price EUR */ __( '€%d per year', '15-min-zones' ), Cobertura_Local_License::PRICE_AGENCY_EUR ) ); ?></span>
					</li>
				</ul>
				<?php if ( $fs_ready && ! $is_pro ) : ?>
					<p><a class="button" href="<?php echo esc_url( Cobertura_Local_License::upgrade_url() ); ?>"><?php echo esc_html__( 'See packs', '15-min-zones' ); ?></a></p>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Heatmap de demanda sin cubrir.
	 */
	protected static function render_demand() {
		$list_url     = add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) );
		$settings_url = add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'settings',
			),
			admin_url( 'admin.php' )
		);
		$count_month  = Cobertura_Local_Unserved::count_this_month();
		$count_all    = Cobertura_Local_Unserved::count_all();
		$enabled      = Cobertura_Local_Unserved::is_enabled();
		?>
		<div class="wrap cobertura-local-wrap cobertura-local-demand-wrap cl-admin">
			<?php self::render_header( 'demand' ); ?>
			<h1 class="cl-title"><?php echo esc_html__( 'Unmet demand', '15-min-zones' ); ?></h1>

			<p class="cl-demand__lead">
				<?php echo esc_html__( 'See where customers you can\'t reach yet are looking for you: the orders you\'re losing today. It helps you decide where to expand your delivery. Nothing to set up: it works on its own.', '15-min-zones' ); ?>
			</p>

			<ol class="cl-how" aria-label="<?php echo esc_attr__( 'How it works', '15-min-zones' ); ?>">
				<li>
					<strong><?php echo esc_html__( 'A customer looks up their address', '15-min-zones' ); ?></strong>
					<span><?php echo esc_html__( 'On the “Check delivery” page or on the checkout map.', '15-min-zones' ); ?></span>
				</li>
				<li>
					<strong><?php echo esc_html__( 'If it\'s outside your zones, we note it', '15-min-zones' ); ?></strong>
					<span><?php echo esc_html__( 'Only an approximate point (about 100 m). Never the street, name or email.', '15-min-zones' ); ?></span>
				</li>
				<li>
					<strong><?php echo esc_html__( 'The points add up on the map', '15-min-zones' ); ?></strong>
					<span><?php echo esc_html__( 'The stronger the colour, the more people looked for you there. That\'s the area worth expanding to.', '15-min-zones' ); ?></span>
				</li>
			</ol>

			<?php
			$maturity = Cobertura_Local_Unserved::maturity();
			$m_days   = $maturity['days'];
			$m_count  = $maturity['count'];
			?>
			<div class="cl-expect cl-expect--<?php echo esc_attr( $maturity['stage'] ); ?>" role="status">
				<?php if ( ! $enabled ) : ?>
					<p class="cl-expect__title"><?php echo esc_html__( 'Search tracking is off', '15-min-zones' ); ?></p>
					<p><?php echo esc_html__( 'While it\'s off, this map won\'t fill up.', '15-min-zones' ); ?> <a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Turn it on in Settings', '15-min-zones' ); ?></a></p>
				<?php elseif ( 'empty' === $maturity['stage'] ) : ?>
					<p class="cl-expect__title"><?php echo esc_html__( 'We\'re already tracking. Now it\'s time to wait.', '15-min-zones' ); ?></p>
					<p><?php echo esc_html__( 'Nobody has searched outside your zones yet. That\'s normal at the start. The first points usually arrive within a few days, and the hot spots start to make sense after 2 to 4 weeks. The more visitors your site gets, the faster it fills up.', '15-min-zones' ); ?></p>
				<?php elseif ( 'early' === $maturity['stage'] ) : ?>
					<p class="cl-expect__title">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: searches, 2: days */
								__( 'Still early: %1$d searches in %2$d days', '15-min-zones' ),
								$m_count,
								max( 1, $m_days )
							)
						);
						?>
					</p>
					<p><?php echo esc_html__( 'Treat it as a first hint, not a decision. With 2 to 4 weeks of data you\'ll see whether a hot spot repeats or was just chance.', '15-min-zones' ); ?></p>
				<?php else : ?>
					<p class="cl-expect__title">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: searches, 2: days */
								__( 'Enough data to decide: %1$d searches in %2$d days', '15-min-zones' ),
								$m_count,
								$m_days
							)
						);
						?>
					</p>
					<p><?php echo esc_html__( 'Look at the hot spots that repeat. That\'s where you\'re losing the most customers.', '15-min-zones' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="cl-demand__stats" role="group" aria-label="<?php echo esc_attr__( 'Demand summary', '15-min-zones' ); ?>">
				<div class="cl-demand__stat">
					<span class="cl-demand__stat-value"><?php echo esc_html( (string) $count_month ); ?></span>
					<span class="cl-demand__stat-label"><?php echo esc_html__( 'This month', '15-min-zones' ); ?></span>
				</div>
				<div class="cl-demand__stat">
					<span class="cl-demand__stat-value"><?php echo esc_html( (string) $count_all ); ?></span>
					<span class="cl-demand__stat-label"><?php echo esc_html__( 'Total (90 days)', '15-min-zones' ); ?></span>
				</div>
				<div class="cl-demand__stat cl-demand__stat--flag">
					<span class="cl-demand__stat-value"><?php echo $enabled ? esc_html__( 'On', '15-min-zones' ) : esc_html__( 'Off', '15-min-zones' ); ?></span>
					<span class="cl-demand__stat-label">
						<?php echo esc_html__( 'Tracking searches', '15-min-zones' ); ?> (<a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'change', '15-min-zones' ); ?></a>)
					</span>
				</div>
			</div>

			<div class="cl-demand__stage">
				<div id="cobertura-local-demand-map" class="cl-demand__map" aria-label="<?php echo esc_attr__( 'Unmet demand map', '15-min-zones' ); ?>"></div>
				<div class="cl-heat-legend" aria-hidden="true">
					<span><?php echo esc_html__( 'Few searches', '15-min-zones' ); ?></span>
					<i class="cl-heat-legend__bar"></i>
					<span><?php echo esc_html__( 'Many', '15-min-zones' ); ?></span>
				</div>
				<div class="cl-demand__empty" id="cobertura-local-demand-empty" <?php echo $count_all > 0 ? 'hidden' : ''; ?>>
					<p class="cl-demand__empty-title"><?php echo esc_html__( 'No searches outside your zones yet', '15-min-zones' ); ?></p>
					<p class="cl-demand__empty-copy">
						<?php echo esc_html__( 'The map fills up by itself when someone looks up an address you don\'t deliver to. Come back in a few days.', '15-min-zones' ); ?>
					</p>
				</div>
			</div>

			<?php if ( Cobertura_Local_License::is_pro() && has_action( 'cobertura_local_demand_simulator' ) ) : ?>
				<?php
				/**
				 * Panel del simulador de ampliación (Pro).
				 */
				do_action( 'cobertura_local_demand_simulator' );
				?>
			<?php else : ?>
				<section class="cl-sim cl-sim--teaser">
					<h2 class="cl-sim__title"><?php echo esc_html__( 'Expansion simulator (Pro)', '15-min-zones' ); ?></h2>
					<?php if ( 'ready' === $maturity['stage'] ) : ?>
						<p class="cl-sim__lead">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: searches outside zones */
									__( 'You already have %d searches outside your zones. With Pro you\'d see how many orders and how much money per month you\'d gain by expanding each zone, and expand it in 1 click.', '15-min-zones' ),
									$maturity['count']
								)
							);
							?>
						</p>
					<?php else : ?>
						<p class="cl-sim__lead"><?php echo esc_html__( 'Example: “Expand your zone from 15 to 20 minutes and you\'d cover 38 more searches a month, about €320 in orders.” With Pro you calculate it with your real data and apply the expansion in 1 click.', '15-min-zones' ); ?></p>
					<?php endif; ?>
					<p><a class="button button-primary" href="<?php echo esc_url( Cobertura_Local_License::upgrade_url() ); ?>"><?php echo esc_html__( 'See how much I\'d gain', '15-min-zones' ); ?></a></p>
				</section>
			<?php endif; ?>

			<p class="cl-demand__privacy description">
				<?php echo esc_html__( 'Privacy: we only store the approximate location (about 100 m), the time, and whether it came from “Check delivery” or checkout. Never the street, name or email. It deletes itself after 90 days.', '15-min-zones' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Ajustes: clave ORS + approx.
	 */
	protected static function render_settings() {
		$list_url = add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) );
		$key      = get_option( Cobertura_Local_ORS_Client::OPTION_KEY, '' );
		$approx   = (bool) get_option( Cobertura_Local_ORS_Client::OPTION_ALLOW_APPROX, false );
		$source   = Cobertura_Local_ORS_Client::get_api_key_source();
		$status   = Cobertura_Local_ORS_Client::connection_status();
		$last_ok  = Cobertura_Local_ORS_Client::get_last_ok();
		$checker      = Cobertura_Local_Checker::settings();
		$page_id      = Cobertura_Local_Checker::ensure_page();
		$page_url     = $page_id ? get_permalink( $page_id ) : '';
		$log_unserved = Cobertura_Local_Unserved::is_enabled();
		$demand_url   = add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'demand',
			),
			admin_url( 'admin.php' )
		);
		$status_class = 'cobertura-local-ors-status--' . sanitize_html_class( $status['code'] );
		?>
		<div class="wrap cobertura-local-wrap cl-admin">
			<?php self::render_header( 'settings' ); ?>
			<h1 class="cl-title"><?php echo esc_html__( 'Settings', '15-min-zones' ); ?></h1>

			<?php self::render_notices(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'cobertura_local_save_settings' ); ?>
				<input type="hidden" name="action" value="cobertura_local_save_settings" />

				<h2><?php echo esc_html__( 'OpenRouteService (real travel times)', '15-min-zones' ); ?></h2>
				<p class="description">
					<?php echo esc_html__( 'Calculates your zones along real streets. Only used when you create or expand a zone, never on each order.', '15-min-zones' ); ?>
				</p>
				<div class="cobertura-local-ors-panel" id="cobertura-local-ors-panel">
					<p class="cobertura-local-ors-status <?php echo esc_attr( $status_class ); ?>" id="cobertura-local-ors-status" data-code="<?php echo esc_attr( $status['code'] ); ?>">
						<strong><?php echo esc_html__( 'Status:', '15-min-zones' ); ?></strong>
						<span class="cobertura-local-ors-status__label"><?php echo esc_html( $status['label'] ); ?></span>
						<span class="cobertura-local-ors-status__detail"><?php echo esc_html( $status['detail'] ); ?></span>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="ors_key"><?php echo esc_html__( 'OpenRouteService key', '15-min-zones' ); ?></label></th>
							<td>
								<input name="ors_key" id="ors_key" type="password" class="regular-text" autocomplete="new-password"
									value="<?php echo esc_attr( ( 'option' === $source && is_string( $key ) ) ? $key : '' ); ?>"
									placeholder="<?php echo esc_attr__( 'paste your key here', '15-min-zones' ); ?>" />
								<p class="description">
									<?php
									echo wp_kses_post(
										sprintf(
											/* translators: %s: signup URL */
											__( 'Create a free account at %s, copy the key and paste it here.', '15-min-zones' ),
											'<a href="' . esc_url( Cobertura_Local_ORS_Client::SIGNUP_URL ) . '" target="_blank" rel="noopener noreferrer">account.heigit.org</a>'
										)
									);
									?>
								</p>
								<?php if ( in_array( $source, array( 'constant', 'env', 'file' ), true ) ) : ?>
									<p class="description"><strong>
										<?php
										if ( 'constant' === $source ) {
											echo esc_html__( 'Your site already has a key set up by your developer, so that one is used.', '15-min-zones' );
										} elseif ( 'env' === $source ) {
											echo esc_html__( 'A key is set through an environment variable and takes priority over this field.', '15-min-zones' );
										} else {
											echo esc_html__( 'Your site already has a key set up by your developer, so that one is used.', '15-min-zones' );
										}
										?>
									</strong></p>
								<?php elseif ( 'option' === $source ) : ?>
									<p class="description"><?php echo esc_html__( 'Key saved in the WordPress database.', '15-min-zones' ); ?></p>
								<?php else : ?>
									<p class="description cobertura-local-iso-warn">
										<?php echo esc_html__( 'Not connected yet. Create your free account (30 seconds) and paste the key here: it\'s the only thing missing to use real travel times.', '15-min-zones' ); ?>
									</p>
								<?php endif; ?>
								<p>
									<button type="button" class="button button-secondary" id="cobertura-local-test-ors">
										<?php echo esc_html__( 'Test connection', '15-min-zones' ); ?>
									</button>
									<span id="cobertura-local-test-ors-msg" class="cobertura-local-iso-status" aria-live="polite"></span>
								</p>
								<?php if ( is_array( $last_ok ) && ! empty( $last_ok['at'] ) ) : ?>
									<p class="description">
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: minutes, 2: profile, 3: datetime */
												__( 'Last zone calculated: %1$d min by %2$s, on %3$s', '15-min-zones' ),
												isset( $last_ok['minutes'] ) ? (int) $last_ok['minutes'] : 0,
												strtolower( Cobertura_Local_ORS_Client::profiles()[ $last_ok['profile'] ?? '' ]['label'] ?? (string) ( $last_ok['profile'] ?? '' ) ),
												wp_date( 'j M Y, H:i', (int) $last_ok['at'] )
											)
										);
										?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Approximate zone', '15-min-zones' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="allow_approx" value="1" <?php checked( $approx ); ?> />
									<?php echo esc_html__( 'Allow approximate zones (for developer testing only)', '15-min-zones' ); ?>
								</label>
								<p class="description">
									<?php
									if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $approx ) {
										echo esc_html__( 'On: without OpenRouteService, approximate zones will be created and marked “approximate”.', '15-min-zones' );
									} elseif ( $approx ) {
										echo esc_html__( 'This option only works in development mode. Better connect OpenRouteService.', '15-min-zones' );
									} else {
										echo esc_html__( 'Keep it off in your shop: approximate zones don\'t follow real streets.', '15-min-zones' );
									}
									?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<h2><?php echo esc_html__( 'Check delivery (shop)', '15-min-zones' ); ?></h2>
				<p class="description">
					<?php echo esc_html__( 'The page where customers see if you deliver to them: a map with your zones, a search box and “use my location”. You can also add it to any page with the “Check delivery” block or the [cobertura_local_checker] shortcode.', '15-min-zones' ); ?>
					<?php if ( $page_url ) : ?>
						—
						<a href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View page', '15-min-zones' ); ?></a>
					<?php endif; ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Enable “Check delivery”', '15-min-zones' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="checker_enabled" value="1" <?php checked( ! empty( $checker['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Show the delivery checker in the shop', '15-min-zones' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Map centre', '15-min-zones' ); ?></th>
						<td>
							<label>
								<?php echo esc_html__( 'Latitude', '15-min-zones' ); ?>
								<input name="checker_lat" type="text" class="small-text" value="<?php echo esc_attr( (string) $checker['default_lat'] ); ?>" />
							</label>
							<label>
								<?php echo esc_html__( 'Longitude', '15-min-zones' ); ?>
								<input name="checker_lng" type="text" class="small-text" value="<?php echo esc_attr( (string) $checker['default_lng'] ); ?>" />
							</label>
							<label>
								<?php echo esc_html__( 'Zoom', '15-min-zones' ); ?>
								<input name="checker_zoom" type="number" min="3" max="18" class="small-text" value="<?php echo esc_attr( (string) $checker['default_zoom'] ); ?>" />
							</label>
							<p class="description"><?php echo esc_html__( 'Where the map is centred when the page opens, usually your shop. Zoom 12 shows a city; 14, a neighbourhood.', '15-min-zones' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_headline"><?php echo esc_html__( 'Headline', '15-min-zones' ); ?></label></th>
						<td><input name="checker_headline" id="checker_headline" type="text" class="regular-text" value="<?php echo esc_attr( (string) $checker['headline'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_subhead"><?php echo esc_html__( 'Subtitle', '15-min-zones' ); ?></label></th>
						<td><input name="checker_subhead" id="checker_subhead" type="text" class="large-text" value="<?php echo esc_attr( (string) $checker['subhead'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_success"><?php echo esc_html__( 'Message when you deliver there', '15-min-zones' ); ?></label></th>
						<td>
							<input name="checker_success" id="checker_success" type="text" class="large-text" value="<?php echo esc_attr( (string) $checker['success_message'] ); ?>" />
							<p class="description"><?php echo esc_html__( 'You can use {price} (price), {eta} (minutes) and {zone} (zone name).', '15-min-zones' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_fail"><?php echo esc_html__( 'Message when you don\'t deliver there', '15-min-zones' ); ?></label></th>
						<td><input name="checker_fail" id="checker_fail" type="text" class="large-text" value="<?php echo esc_attr( (string) $checker['fail_message'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_fail_cta"><?php echo esc_html__( 'Help text when you don\'t deliver there', '15-min-zones' ); ?></label></th>
						<td><input name="checker_fail_cta" id="checker_fail_cta" type="text" class="large-text" value="<?php echo esc_attr( (string) $checker['fail_cta'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_eta"><?php echo esc_html__( 'Default delivery time', '15-min-zones' ); ?></label></th>
						<td>
							<input name="checker_eta" id="checker_eta" type="text" class="regular-text" value="<?php echo esc_attr( (string) $checker['eta_default'] ); ?>" />
							<p class="description"><?php echo esc_html__( 'Zones made by delivery time show their own minutes.', '15-min-zones' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="checker_placeholder"><?php echo esc_html__( 'Search box placeholder', '15-min-zones' ); ?></label></th>
						<td><input name="checker_placeholder" id="checker_placeholder" type="text" class="regular-text" value="<?php echo esc_attr( (string) $checker['search_placeholder'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Unmet demand', '15-min-zones' ); ?></h2>
				<p class="description">
					<?php echo esc_html__( 'When someone checks an address or drops the checkout pin outside all your zones, we only store an approximate point for the demand map.', '15-min-zones' ); ?>
					—
					<a href="<?php echo esc_url( $demand_url ); ?>"><?php echo esc_html__( 'Open demand map', '15-min-zones' ); ?></a>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Track unmet demand', '15-min-zones' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="log_unserved" value="1" <?php checked( $log_unserved ); ?> />
								<?php echo esc_html__( 'Store searches outside your zones anonymously (recommended to see where to expand)', '15-min-zones' ); ?>
							</label>
							<p class="description">
								<?php echo esc_html__( 'Stores only the approximate location (about 100 m) and the time. Never the street, name or email. Deleted after 90 days.', '15-min-zones' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', '15-min-zones' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Lista de zonas.
	 */
	protected static function render_list() {
		$zones        = Cobertura_Local_Zones_Store::all();
		$can_add      = Cobertura_Local_Zones_Store::can_add();
		$is_pro       = Cobertura_Local_License::is_pro();
		$max_zones    = Cobertura_Local_Zones_Store::max_allowed();
		$new_url      = add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'new',
			),
			admin_url( 'admin.php' )
		);
		$settings_url = add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'settings',
			),
			admin_url( 'admin.php' )
		);
		$demand_url   = add_query_arg(
			array(
				'page' => 'cobertura-local',
				'view' => 'demand',
			),
			admin_url( 'admin.php' )
		);
		$upgrade_url  = Cobertura_Local_License::upgrade_url();
		?>
		<div class="wrap cobertura-local-wrap cl-admin">
			<?php self::render_header( 'list' ); ?>
			<div class="cl-head">
				<h1 class="cl-title"><?php echo esc_html__( 'Your delivery zones', '15-min-zones' ); ?></h1>
				<?php if ( $can_add && ! empty( $zones ) ) : ?>
					<a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary"><?php echo esc_html__( 'Add zone', '15-min-zones' ); ?></a>
				<?php endif; ?>
			</div>

			<p class="cl-lead">
				<?php echo esc_html__( 'At checkout, only customers inside a zone see local delivery. If an address falls in several zones, the cheapest one applies.', '15-min-zones' ); ?>
			</p>

			<?php self::render_pro_nudge(); ?>

			<?php self::render_notices(); ?>

			<?php if ( empty( $zones ) ) : ?>
			<div class="cl-empty">
				<svg class="cl-empty__art" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
					<circle cx="60" cy="60" r="54" fill="none" stroke="#7466e8" stroke-width="3" stroke-dasharray="6 5" />
					<circle cx="60" cy="60" r="37" fill="none" stroke="#e9a623" stroke-width="3" />
					<circle cx="60" cy="60" r="20" fill="#1f9e8f" fill-opacity=".18" stroke="#1f9e8f" stroke-width="3" />
					<circle cx="60" cy="60" r="5" fill="#16222e" />
				</svg>
				<div>
					<h2><?php echo esc_html__( 'Create your zones in 1 click', '15-min-zones' ); ?></h2>
					<p><?php echo esc_html__( 'We draw 3 rings from your shop: up to 10, 20 and 30 minutes, following real streets. The further away, the more delivery costs. You can change prices and hours afterwards.', '15-min-zones' ); ?></p>
					<p class="cl-empty__actions">
						<a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'cobertura-local', 'view' => 'rings' ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html__( 'Create my zones', '15-min-zones' ); ?></a>
						<a class="button" href="<?php echo esc_url( $new_url ); ?>"><?php echo esc_html__( 'Draw one by hand', '15-min-zones' ); ?></a>
					</p>
				</div>
			</div>
			<?php else : ?>
			<table class="cl-zones">
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html__( 'Zone', '15-min-zones' ); ?></th>
						<th scope="col" class="cl-num"><?php echo esc_html__( 'Delivery', '15-min-zones' ); ?></th>
						<th scope="col" class="cl-num"><?php echo esc_html__( 'Minimum order', '15-min-zones' ); ?></th>
						<th scope="col" class="cl-num"><?php echo esc_html__( 'Free from', '15-min-zones' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Schedule', '15-min-zones' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php echo esc_html__( 'Actions', '15-min-zones' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $zones ) ) : ?>
						<tr>
							<td colspan="6" class="cl-zones__empty">
								<?php echo esc_html__( 'No zones yet.', '15-min-zones' ); ?>
								<a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'cobertura-local', 'view' => 'rings' ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html__( 'Create my zones in 1 click (10 / 20 / 30 min)', '15-min-zones' ); ?></a>
								<?php echo esc_html__( 'or', '15-min-zones' ); ?>
								<a href="<?php echo esc_url( $new_url ); ?>"><?php echo esc_html__( 'draw one by hand', '15-min-zones' ); ?></a>.
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $zones as $zone ) : ?>
							<?php
							$edit_url = add_query_arg(
								array(
									'page'    => 'cobertura-local',
									'view'    => 'edit',
									'zone_id' => $zone['id'],
								),
								admin_url( 'admin.php' )
							);
							$cost_label = isset( $zone['cost'] ) ? wc_price( (float) $zone['cost'] ) : '—';
							$min_label  = ( isset( $zone['min_order'] ) && '' !== $zone['min_order'] )
								? wc_price( (float) $zone['min_order'] )
								: '—';
							$free_from  = Cobertura_Local_Zones_Store::free_from( $zone );
							$free_label = null !== $free_from ? wc_price( $free_from ) : '—';
							$type_label = self::zone_type_label( $zone );
							list( $sign_text, $sign_tone ) = self::zone_sign( $zone );
							?>
							<tr>
								<td>
									<div class="cl-zone">
										<span class="cl-sign cl-sign--<?php echo esc_attr( $sign_tone ); ?>"><?php echo esc_html( $sign_text ); ?></span>
										<span>
											<a class="cl-zone__name" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $zone['name'] ?? '' ); ?></a>
											<span class="cl-zone__type"><?php echo esc_html( self::zone_short_type( $zone ) ); ?></span>
										</span>
									</div>
								</td>
								<td class="cl-num"><?php echo wp_kses_post( $cost_label ); ?></td>
								<td class="cl-num"><?php echo wp_kses_post( $min_label ); ?></td>
								<td class="cl-num"><?php echo wp_kses_post( $free_label ); ?></td>
								<td><?php echo esc_html( Cobertura_Local_Zones_Store::has_schedule( $zone ) ? preg_replace( '/^[^:]+:\s*/u', '', Cobertura_Local_Zones_Store::schedule_label( $zone ) ) : __( 'Every day', '15-min-zones' ) ); ?></td>
								<td class="cl-zones__actions">
									<a class="button" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html__( 'Edit', '15-min-zones' ); ?></a>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cobertura-local-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this zone?', '15-min-zones' ) ); ?>');">
										<?php wp_nonce_field( 'cobertura_local_delete_zone' ); ?>
										<input type="hidden" name="action" value="cobertura_local_delete_zone" />
										<input type="hidden" name="zone_id" value="<?php echo esc_attr( $zone['id'] ?? '' ); ?>" />
										<button type="submit" class="button-link-delete"><?php echo esc_html__( 'Delete', '15-min-zones' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<?php endif; ?>

			<?php if ( ! Cobertura_Local_ORS_Client::has_api_key() ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php echo esc_html__( 'One step left so your zones follow real streets:', '15-min-zones' ); ?>
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'connect OpenRouteService in Settings (it\'s free)', '15-min-zones' ); ?></a>.
				</p></div>
			<?php endif; ?>


			<?php
			$checker_url = Cobertura_Local_Checker::page_url();
			if ( ! $checker_url ) {
				Cobertura_Local_Checker::ensure_page();
				$checker_url = Cobertura_Local_Checker::page_url();
			}
			?>
			<div class="cobertura-local-next cl-next">
				<section>
					<h2><?php echo esc_html__( 'Your “Check delivery” page', '15-min-zones' ); ?></h2>
					<p><?php echo esc_html__( 'Customers type their address and instantly see whether you deliver, how much it costs and how long it takes. Add it to your site menu.', '15-min-zones' ); ?></p>
					<p class="cl-next__actions">
						<?php if ( $checker_url ) : ?>
							<a class="button" href="<?php echo esc_url( $checker_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View the page', '15-min-zones' ); ?></a>
						<?php endif; ?>
						<a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Edit its texts', '15-min-zones' ); ?></a>
					</p>
					<p class="description">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s: shortcode */
								__( 'Want it on another page? Add the “Check delivery” block or paste %s.', '15-min-zones' ),
								'<code>[cobertura_local_checker]</code>'
							)
						);
						?>
					</p>
				</section>
				<section>
					<h2><?php echo esc_html__( 'Turn it on at checkout', '15-min-zones' ); ?></h2>
					<ol>
						<li><?php echo esc_html__( 'Create your zones on this screen.', '15-min-zones' ); ?></li>
						<li>
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: %s: link to shipping settings */
									__( 'Go to %s, open your shipping zone (for example, United Kingdom) and add the “15 Min Zones” method.', '15-min-zones' ),
									'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Shipping', '15-min-zones' ) . '</a>'
								)
							);
							?>
						</li>
						<li><?php echo esc_html__( 'Place a test order with an address inside your zones and another outside.', '15-min-zones' ); ?></li>
					</ol>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Etiqueta de tipo de zona.
	 *
	 * @param array<string, mixed> $zone Zona.
	 * @return string
	 */
	protected static function zone_type_label( $zone ) {
		if ( empty( $zone['isochrone'] ) || ! is_array( $zone['isochrone'] ) ) {
			return __( 'Drawn', '15-min-zones' );
		}
		$iso = $zone['isochrone'];
		$mins = isset( $iso['minutes'] ) ? (int) $iso['minutes'] : 0;
		$prof = isset( $iso['profile'] ) ? (string) $iso['profile'] : '';
		$profiles = Cobertura_Local_ORS_Client::profiles();
		$mode = isset( $profiles[ $prof ] ) ? $profiles[ $prof ]['label'] : $prof;
		$base = $mins
			? sprintf(
				/* translators: 1: minutes, 2: mode */
				__( 'Delivery time: %1$d min %2$s', '15-min-zones' ),
				$mins,
				$mode
			)
			: __( 'Delivery time', '15-min-zones' );
		if ( ! empty( $iso['approximate'] ) ) {
			$base .= ' — ' . __( 'approximate (for testing only)', '15-min-zones' );
		} else {
			$base .= ' — ' . __( 'Real travel time', '15-min-zones' );
		}
		return $base;
	}

	/**
	 * Formulario crear/editar una zona + mapa + isócrona.
	 *
	 * @param array<string, mixed>|null $zone Zona o null si es nueva.
	 */
	protected static function render_edit_form( $zone ) {
		$is_new   = empty( $zone );
		$list_url = add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) );
		$title    = $is_new
			? __( 'Add zone', '15-min-zones' )
			: sprintf(
				/* translators: %s: zone name */
				__( 'Edit zone: %s', '15-min-zones' ),
				$zone['name'] ?? ''
			);

		$iso      = isset( $zone['isochrone'] ) && is_array( $zone['isochrone'] ) ? $zone['isochrone'] : array();
		$iso_lat  = isset( $iso['origin']['lat'] ) ? (string) $iso['origin']['lat'] : '';
		$iso_lng  = isset( $iso['origin']['lng'] ) ? (string) $iso['origin']['lng'] : '';
		$iso_min  = isset( $iso['minutes'] ) ? (int) $iso['minutes'] : 15;
		$iso_prof = isset( $iso['profile'] ) ? (string) $iso['profile'] : 'cycling-regular';
		$iso_json = ! empty( $iso ) ? wp_json_encode( $iso ) : '';
		?>
		<div class="wrap cobertura-local-wrap cl-admin">
			<?php self::render_header( $is_new ? 'new' : 'edit' ); ?>
			<p class="cl-back"><a href="<?php echo esc_url( $list_url ); ?>">&larr; <?php echo esc_html__( 'Your zones', '15-min-zones' ); ?></a></p>
			<h1 class="cl-title"><?php echo esc_html( $is_new ? $title : ( $zone['name'] ?? '' ) ); ?></h1>

			<?php self::render_notices(); ?>

			<div class="cobertura-local-layout">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cobertura-local-form">
					<?php wp_nonce_field( 'cobertura_local_save_zone' ); ?>
					<input type="hidden" name="action" value="cobertura_local_save_zone" />
					<input type="hidden" name="zone_id" value="<?php echo esc_attr( $zone['id'] ?? '' ); ?>" />
					<input type="hidden" name="zone_geojson" id="cobertura-local-geojson" value="" />
					<input type="hidden" name="zone_isochrone" id="cobertura-local-isochrone" value="<?php echo esc_attr( $iso_json ); ?>" />

					<table class="form-table cl-card" role="presentation">
						<tr>
							<th scope="row"><label for="zone_name"><?php echo esc_html__( 'Zone name', '15-min-zones' ); ?></label></th>
							<td>
								<input name="zone_name" id="zone_name" type="text" class="regular-text"
									value="<?php echo esc_attr( $zone['name'] ?? __( 'Local delivery', '15-min-zones' ) ); ?>" required />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="zone_cost"><?php echo esc_html__( 'Delivery price', '15-min-zones' ); ?></label></th>
							<td>
								<input name="zone_cost" id="zone_cost" type="text" class="small-text"
									value="<?php echo esc_attr( $zone['cost'] ?? '4.90' ); ?>" />
								<span class="description"><?php echo esc_html( get_woocommerce_currency_symbol() ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="zone_min_order"><?php echo esc_html__( 'Minimum order (optional)', '15-min-zones' ); ?></label></th>
							<td>
								<input name="zone_min_order" id="zone_min_order" type="text" class="small-text"
									value="<?php echo esc_attr( $zone['min_order'] ?? '' ); ?>" />
								<span class="description"><?php echo esc_html__( 'Leave empty if it doesn\'t apply.', '15-min-zones' ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="zone_free_from"><?php echo esc_html__( 'Free delivery from (optional)', '15-min-zones' ); ?></label></th>
							<td>
								<input name="zone_free_from" id="zone_free_from" type="text" class="small-text"
									value="<?php echo esc_attr( $zone['free_from'] ?? '' ); ?>" />
								<span class="description"><?php echo esc_html__( 'If the cart reaches this amount, delivery in this zone is free. We\'ll tell customers how much they have left.', '15-min-zones' ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Delivery days', '15-min-zones' ); ?></th>
							<td>
								<?php
								$zone_days  = isset( $zone['days'] ) ? array_map( 'intval', (array) $zone['days'] ) : array();
								$day_labels = array(
									1 => __( 'Mon', '15-min-zones' ),
									2 => __( 'Tue', '15-min-zones' ),
									3 => __( 'Wed', '15-min-zones' ),
									4 => __( 'Thu', '15-min-zones' ),
									5 => __( 'Fri', '15-min-zones' ),
									6 => __( 'Sat', '15-min-zones' ),
									7 => __( 'Sun', '15-min-zones' ),
								);
								foreach ( $day_labels as $d => $lbl ) :
									?>
									<label class="cl-day">
										<input type="checkbox" name="zone_days[]" value="<?php echo (int) $d; ?>" <?php checked( empty( $zone_days ) || in_array( $d, $zone_days, true ) ); ?> />
										<?php echo esc_html( $lbl ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php echo esc_html__( 'On days you leave unticked, this zone won\'t appear at checkout.', '15-min-zones' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="zone_hours_from"><?php echo esc_html__( 'Delivery hours (optional)', '15-min-zones' ); ?></label></th>
							<td>
								<?php echo esc_html__( 'from', '15-min-zones' ); ?>
								<input name="zone_hours_from" id="zone_hours_from" type="time" value="<?php echo esc_attr( $zone['hours_from'] ?? '' ); ?>" />
								<?php echo esc_html__( 'to', '15-min-zones' ); ?>
								<input name="zone_hours_to" id="zone_hours_to" type="time" value="<?php echo esc_attr( $zone['hours_to'] ?? '' ); ?>" />
								<p class="description"><?php echo esc_html__( 'Empty = all day. It can cross midnight (e.g. 20:00 to 02:00). Uses your WordPress time zone.', '15-min-zones' ); ?></p>
							</td>
						</tr>
					</table>

					<div id="cobertura-local-map" class="cobertura-local-map" aria-label="<?php echo esc_attr__( 'Delivery zone map', '15-min-zones' ); ?>"></div>
					<p class="description" id="cobertura-local-map-hint"></p>

					<fieldset class="cobertura-local-isochrone-box">
						<legend><?php echo esc_html__( 'By delivery time (“I get there in X minutes”)', '15-min-zones' ); ?></legend>
						<p class="description">
							<?php echo esc_html__( 'Click the map where you deliver from (the starting point fills in by itself). Choose how many minutes and how you deliver, then press Generate zone.', '15-min-zones' ); ?>
						</p>
						<div class="cobertura-local-isochrone-grid">
							<p>
								<label for="iso_lat"><?php echo esc_html__( 'Start: latitude', '15-min-zones' ); ?></label><br />
								<input type="text" id="iso_lat" class="regular-text" value="<?php echo esc_attr( $iso_lat ); ?>" placeholder="40.4168" />
							</p>
							<p>
								<label for="iso_lng"><?php echo esc_html__( 'Start: longitude', '15-min-zones' ); ?></label><br />
								<input type="text" id="iso_lng" class="regular-text" value="<?php echo esc_attr( $iso_lng ); ?>" placeholder="-3.7038" />
							</p>
							<p>
								<label for="iso_minutes"><?php echo esc_html__( 'Up to (minutes)', '15-min-zones' ); ?></label><br />
								<select id="iso_minutes">
									<?php foreach ( Cobertura_Local_ORS_Client::allowed_minutes() as $m ) : ?>
										<option value="<?php echo esc_attr( (string) $m ); ?>" <?php selected( $iso_min, $m ); ?>><?php echo esc_html( (string) $m ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p>
								<label for="iso_profile"><?php echo esc_html__( 'How you deliver', '15-min-zones' ); ?></label><br />
								<select id="iso_profile">
									<?php foreach ( Cobertura_Local_ORS_Client::profiles() as $key => $p ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $iso_prof, $key ); ?>><?php echo esc_html( $p['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						</div>
						<p>
							<button type="button" class="button button-secondary" id="cobertura-local-generate-iso">
								<?php echo esc_html__( 'Generate zone', '15-min-zones' ); ?>
							</button>
							<span id="cobertura-local-iso-status" class="cobertura-local-iso-status" aria-live="polite"></span>
						</p>
						<?php if ( Cobertura_Local_ORS_Client::has_api_key() ) : ?>
							<p class="description">
								<?php echo esc_html__( 'OpenRouteService connected: the zone will follow real streets.', '15-min-zones' ); ?>
							</p>
						<?php else : ?>
							<p class="description cobertura-local-iso-warn">
								<?php
								if ( Cobertura_Local_ORS_Client::allow_approx() ) {
									echo esc_html__( 'Without OpenRouteService, the zone will be approximate (for testing only). Connect it for free in Settings.', '15-min-zones' );
								} else {
									echo esc_html__( 'OpenRouteService isn\'t connected. Go to Settings, paste your key (it\'s free) and press Test connection.', '15-min-zones' );
								}
								?>
							</p>
						<?php endif; ?>
					</fieldset>

					<?php submit_button( $is_new ? __( 'Create zone', '15-min-zones' ) : __( 'Save zone', '15-min-zones' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Anillos sugeridos por defecto (minutos, precio, pedido mínimo, gratis desde).
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function default_rings() {
		return array(
			array( 'minutes' => '10', 'cost' => '2.90', 'min_order' => '', 'free_from' => '30' ),
			array( 'minutes' => '20', 'cost' => '4.90', 'min_order' => '', 'free_from' => '40' ),
			array( 'minutes' => '30', 'cost' => '6.90', 'min_order' => '20', 'free_from' => '' ),
		);
	}

	/**
	 * Dirección de la tienda (Ajustes WooCommerce) como texto para geocodificar.
	 *
	 * @return string
	 */
	public static function store_address() {
		$country = (string) get_option( 'woocommerce_default_country', '' );
		if ( false !== strpos( $country, ':' ) ) {
			$country = strstr( $country, ':', true );
		}
		$parts = array_filter(
			array(
				(string) get_option( 'woocommerce_store_address', '' ),
				(string) get_option( 'woocommerce_store_postcode', '' ),
				(string) get_option( 'woocommerce_store_city', '' ),
				$country,
			)
		);
		return implode( ', ', $parts );
	}

	/**
	 * Crea varias zonas-anillo de una vez (lógica reutilizable / testeable).
	 *
	 * @param string                           $address Dirección de salida.
	 * @param string                           $profile Perfil interno ORS.
	 * @param array<int, array<string, mixed>> $rings   Filas: minutes, cost, min_order, free_from.
	 * @param bool                             $replace Borrar las zonas actuales antes.
	 * @return int|\WP_Error Nº de zonas creadas.
	 */
	public static function create_rings( $address, $profile, $rings, $replace = false ) {
		$rows = array();
		foreach ( (array) $rings as $row ) {
			$m = isset( $row['minutes'] ) ? (int) $row['minutes'] : 0;
			if ( $m > 0 ) {
				$rows[ $m ] = $row;
			}
		}
		ksort( $rows );
		if ( empty( $rows ) ) {
			return new WP_Error( 'cobertura_local_rings_empty', __( 'Choose at least one ring.', '15-min-zones' ) );
		}

		$origin = Cobertura_Local_Geocoder::geocode( $address );
		if ( ! $origin ) {
			return new WP_Error( 'cobertura_local_origin', __( 'We couldn\'t find that address. Try street, number, postcode and city.', '15-min-zones' ) );
		}

		$generated = Cobertura_Local_ORS_Client::generate_rings( $origin['lat'], $origin['lon'], array_keys( $rows ), $profile );
		if ( is_wp_error( $generated ) ) {
			return $generated;
		}

		$profiles = Cobertura_Local_ORS_Client::profiles();
		$mode     = isset( $profiles[ $profile ] ) ? $profiles[ $profile ]['label'] : $profile;

		if ( $replace ) {
			Cobertura_Local_Zones_Store::clear();
		}

		$created = 0;
		foreach ( $rows as $m => $row ) {
			$saved = Cobertura_Local_Zones_Store::save(
				array(
					'name'      => sprintf(
						/* translators: 1: minutes, 2: travel mode */
						__( 'Ring %1$d min · %2$s', '15-min-zones' ),
						$m,
						$mode
					),
					'cost'      => isset( $row['cost'] ) ? (string) $row['cost'] : '0',
					'min_order' => isset( $row['min_order'] ) ? (string) $row['min_order'] : '',
					'free_from' => isset( $row['free_from'] ) ? (string) $row['free_from'] : '',
					'geojson'   => $generated[ $m ]['geojson'],
					'isochrone' => $generated[ $m ]['meta'],
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			++$created;
		}
		return $created;
	}

	/**
	 * POST: generar anillos automáticos.
	 */
	public static function handle_generate_rings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You don\'t have permission to do this.', '15-min-zones' ) );
		}
		check_admin_referer( 'cobertura_local_generate_rings' );

		$address = isset( $_POST['rings_address'] ) ? sanitize_text_field( wp_unslash( $_POST['rings_address'] ) ) : '';
		$profile = isset( $_POST['rings_profile'] ) ? sanitize_key( wp_unslash( $_POST['rings_profile'] ) ) : 'cycling-electric';
		$replace = ! empty( $_POST['rings_replace'] );
		$raw     = isset( $_POST['rings'] ) && is_array( $_POST['rings'] ) ? map_deep( wp_unslash( $_POST['rings'] ), 'sanitize_text_field' ) : array();

		$rings = array();
		foreach ( $raw as $row ) {
			if ( empty( $row['enabled'] ) ) {
				continue;
			}
			$rings[] = array(
				'minutes'   => isset( $row['minutes'] ) ? absint( $row['minutes'] ) : 0,
				'cost'      => isset( $row['cost'] ) ? sanitize_text_field( $row['cost'] ) : '0',
				'min_order' => isset( $row['min_order'] ) ? sanitize_text_field( $row['min_order'] ) : '',
				'free_from' => isset( $row['free_from'] ) ? sanitize_text_field( $row['free_from'] ) : '',
			);
		}

		$result = self::create_rings( $address, $profile, $rings, $replace );

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'page'    => 'cobertura-local',
					'view'    => 'rings',
					'updated' => '0',
					'msg'     => rawurlencode( $result->get_error_message() ),
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'page'  => 'cobertura-local',
					'rings' => (int) $result,
				),
				admin_url( 'admin.php' )
			);
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Pantalla «Anillos automáticos».
	 */
	protected static function render_rings() {
		$list_url = add_query_arg( array( 'page' => 'cobertura-local' ), admin_url( 'admin.php' ) );
		$profiles = Cobertura_Local_ORS_Client::profiles();
		$minutes  = Cobertura_Local_ORS_Client::allowed_minutes();
		$count    = Cobertura_Local_Zones_Store::count();
		$currency = get_woocommerce_currency_symbol();
		?>
		<div class="wrap cobertura-local-wrap cl-admin">
			<?php self::render_header( 'rings' ); ?>
			<h1 class="cl-title"><?php echo esc_html__( 'Automatic rings', '15-min-zones' ); ?></h1>
			<?php self::render_notices(); ?>
			<p class="cl-lead">
				<?php echo esc_html__( 'We create your zones by real travel time from your shop. The further away, the more delivery costs. You can change prices now or later.', '15-min-zones' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'cobertura_local_generate_rings' ); ?>
				<input type="hidden" name="action" value="cobertura_local_generate_rings" />

				<table class="form-table cl-card" role="presentation">
					<tr>
						<th scope="row"><label for="rings_address"><?php echo esc_html__( 'Starting point (your shop)', '15-min-zones' ); ?></label></th>
						<td>
							<input name="rings_address" id="rings_address" type="text" class="regular-text"
								value="<?php echo esc_attr( self::store_address() ); ?>" required />
							<p class="description"><?php echo esc_html__( 'Filled in with your shop address from WooCommerce.', '15-min-zones' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rings_profile"><?php echo esc_html__( 'How you deliver', '15-min-zones' ); ?></label></th>
						<td>
							<select name="rings_profile" id="rings_profile">
								<?php foreach ( $profiles as $key => $p ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, 'cycling-electric' ); ?>><?php echo esc_html( $p['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<table class="cl-zones cl-rings">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Use', '15-min-zones' ); ?></th>
							<th><?php echo esc_html__( 'Up to', '15-min-zones' ); ?></th>
							<th><?php echo esc_html( sprintf( /* translators: %s: currency */ __( 'Delivery price (%s)', '15-min-zones' ), $currency ) ); ?></th>
							<th><?php echo esc_html__( 'Minimum order', '15-min-zones' ); ?></th>
							<th><?php echo esc_html__( 'Free from', '15-min-zones' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( self::default_rings() as $i => $ring ) : ?>
							<tr>
								<td><input type="checkbox" name="rings[<?php echo (int) $i; ?>][enabled]" value="1" checked aria-label="<?php echo esc_attr__( 'Use this ring', '15-min-zones' ); ?>" /> <span class="cl-sign cl-sign--<?php echo esc_attr( array( 'near', 'mid', 'far' )[ min( 2, (int) $i ) ] ); ?>" aria-hidden="true"></span></td>
								<td>
									<select name="rings[<?php echo (int) $i; ?>][minutes]">
										<?php foreach ( $minutes as $m ) : ?>
											<option value="<?php echo (int) $m; ?>" <?php selected( (string) $m, $ring['minutes'] ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes */ __( '%d min', '15-min-zones' ), $m ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td><input type="text" class="small-text" name="rings[<?php echo (int) $i; ?>][cost]" value="<?php echo esc_attr( $ring['cost'] ); ?>" /></td>
								<td><input type="text" class="small-text" name="rings[<?php echo (int) $i; ?>][min_order]" value="<?php echo esc_attr( $ring['min_order'] ); ?>" placeholder="—" /></td>
								<td><input type="text" class="small-text" name="rings[<?php echo (int) $i; ?>][free_from]" value="<?php echo esc_attr( $ring['free_from'] ); ?>" placeholder="—" /></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $count > 0 ) : ?>
					<p>
						<label>
							<input type="checkbox" name="rings_replace" value="1" />
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of zones */
									_n( 'Replace my current zone (%d)', 'Replace my current zones (%d)', $count, '15-min-zones' ),
									$count
								)
							);
							?>
						</label>
					</p>
				<?php endif; ?>

				<?php submit_button( __( 'Create my zones', '15-min-zones' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Avisos de query string.
	 */
	protected static function render_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notices after a redirect.
		if ( isset( $_GET['updated'] ) && '1' === sanitize_key( wp_unslash( $_GET['updated'] ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', '15-min-zones' ) . '</p></div>';
		} elseif ( isset( $_GET['updated'] ) && '0' === sanitize_key( wp_unslash( $_GET['updated'] ) ) && ! empty( $_GET['msg'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) . '</p></div>';
		}
		if ( ! empty( $_GET['rings'] ) ) {
			$n = absint( $_GET['rings'] );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: %d: zones created */
					_n( 'Done! %d zone created by real travel time. Try it on “Check delivery”.', 'Done! %d zones created by real travel time. Try them on “Check delivery”.', $n, '15-min-zones' ),
					$n
				)
			) . '</p></div>';
		}
		if ( ! empty( $_GET['cleared'] ) && '1' === sanitize_key( wp_unslash( $_GET['cleared'] ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Zone deleted.', '15-min-zones' ) . '</p></div>';
		} elseif ( isset( $_GET['cleared'] ) && '0' === sanitize_key( wp_unslash( $_GET['cleared'] ) ) && ! empty( $_GET['msg'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
}
