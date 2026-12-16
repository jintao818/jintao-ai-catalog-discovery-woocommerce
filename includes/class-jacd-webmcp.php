<?php
/**
 * Frontend WebMCP browser bridge enqueue and configuration.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the lightweight vanilla JS WebMCP bridge on WooCommerce storefronts.
 */
class JACD_Webmcp {

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'jacd-webmcp';

	/**
	 * Register frontend hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_bridge' ) );
	}

	/**
	 * Enqueue the zero-dependency WebMCP bridge script when enabled.
	 *
	 * @return void
	 */
	public function enqueue_bridge() {
		if ( is_admin() ) {
			return;
		}

		if ( ! JACD_Settings::get( 'enable_webmcp', true ) || ! JACD_Settings::get( 'enable_rest_api', true ) ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			JACD_PLUGIN_URL . 'assets/js/jacd-webmcp.js',
			array(),
			JACD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$is_product         = function_exists( 'is_product' ) && is_product();
		$current_product_id = $is_product ? absint( get_queried_object_id() ) : 0;

		$config = array(
			'version'          => JACD_VERSION,
			'restUrl'          => esc_url_raw( rest_url( JACD_Rest_Api::REST_NAMESPACE . '/' ) ),
			'storeName'        => JACD_Llms_Txt::clean_inline_text( get_bloginfo( 'name' ) ),
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'isProductPage'    => $is_product,
			'currentProductId' => $current_product_id,
			'maxPerPage'       => JACD_Rest_Api::MAX_PER_PAGE,
		);

		/**
		 * Filter frontend configuration passed to window.jacdConfig for WebMCP tools.
		 *
		 * @param array<string, mixed> $config Bridge configuration object.
		 */
		$config = apply_filters( 'jacd_webmcp_config', $config );

		$inline = 'window.jacdConfig = ' . wp_json_encode( $config ) . ';';
		wp_add_inline_script( self::SCRIPT_HANDLE, $inline, 'before' );
	}
}
