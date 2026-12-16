<?php
/**
 * Plugin Name: Jintao AI Catalog Discovery for WooCommerce
 * Description: Expose your WooCommerce catalog to AI shopping agents with dynamic /llms.txt, browser WebMCP tools, Abilities API, and read-only JSON endpoints.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 9.8
 * Requires Plugins: woocommerce
 * Author: jintaozhang
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: jintao-ai-catalog-discovery
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JACD_VERSION', '1.0.0' );
define( 'JACD_PLUGIN_FILE', __FILE__ );
define( 'JACD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JACD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JACD_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once JACD_PLUGIN_DIR . 'includes/class-jacd-settings.php';
require_once JACD_PLUGIN_DIR . 'includes/class-jacd-llms-txt.php';
require_once JACD_PLUGIN_DIR . 'includes/class-jacd-rest-api.php';
require_once JACD_PLUGIN_DIR . 'includes/class-jacd-webmcp.php';
require_once JACD_PLUGIN_DIR . 'includes/class-jacd-admin.php';

/**
 * Plugin activation callback: register rewrite rules, flush, and seed default options.
 *
 * @return void
 */
function jacd_activate() {
	if ( false === get_option( JACD_Settings::OPTION_KEY, false ) ) {
		add_option( JACD_Settings::OPTION_KEY, JACD_Settings::get_defaults(), '', false );
	}

	JACD_Llms_Txt::register_rewrite_rules();
	JACD_Llms_Txt::flush_cache();
	flush_rewrite_rules();
}
register_activation_hook( JACD_PLUGIN_FILE, 'jacd_activate' );

/**
 * Plugin deactivation callback: clear transients and flush rewrite rules.
 *
 * @return void
 */
function jacd_deactivate() {
	JACD_Llms_Txt::flush_cache();
	flush_rewrite_rules();
}
register_deactivation_hook( JACD_PLUGIN_FILE, 'jacd_deactivate' );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) and Block compatibility.
 *
 * @return void
 */
function jacd_declare_wc_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', JACD_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', JACD_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'jacd_declare_wc_compatibility' );

/**
 * Render a graceful admin notice when WooCommerce is not active.
 *
 * @return void
 */
function jacd_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p>
			<?php
			esc_html_e(
				'Jintao AI Catalog Discovery requires WooCommerce to be installed and activated in order to publish Abilities API tools, WebMCP tools, JSON endpoints, and /llms.txt.',
				'jintao-ai-catalog-discovery'
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Register the JACD category with the WordPress Abilities API (WP 6.9+ / plugin).
 *
 * @return void
 */
function jacd_register_ability_category() {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}

	wp_register_ability_category(
		'jacd',
		array(
			'label'       => __( 'Jintao AI Catalog Discovery', 'jintao-ai-catalog-discovery' ),
			'description' => __( 'Read-only WooCommerce storefront discovery and product search abilities for AI shopping agents.', 'jintao-ai-catalog-discovery' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'jacd_register_ability_category' );

/**
 * Register read-only WooCommerce catalog abilities when WordPress Abilities API is available.
 *
 * @return void
 */
function jacd_register_abilities() {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	if ( ! JACD_Settings::get( 'enable_rest_api', true ) ) {
		return;
	}

	wp_register_ability(
		'jacd/search-products',
		array(
			'label'               => __( 'Search WooCommerce Products', 'jintao-ai-catalog-discovery' ),
			'description'         => __( 'Search published, visible WooCommerce products by keyword, category slug, price range, or stock availability.', 'jintao-ai-catalog-discovery' ),
			'category'            => 'jacd',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'q'         => array(
						'type'        => 'string',
						'description' => __( 'Keyword search query.', 'jintao-ai-catalog-discovery' ),
					),
					'category'  => array(
						'type'        => 'string',
						'description' => __( 'Product category slug.', 'jintao-ai-catalog-discovery' ),
					),
					'min_price' => array(
						'type'        => 'number',
						'minimum'     => 0,
						'description' => __( 'Minimum price filter.', 'jintao-ai-catalog-discovery' ),
					),
					'max_price' => array(
						'type'        => 'number',
						'minimum'     => 0,
						'description' => __( 'Maximum price filter.', 'jintao-ai-catalog-discovery' ),
					),
					'in_stock'  => array(
						'type'        => 'boolean',
						'description' => __( 'Return only in-stock items when true.', 'jintao-ai-catalog-discovery' ),
					),
					'page'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => JACD_Rest_Api::MAX_PAGE,
						'description' => __( 'Pagination page number.', 'jintao-ai-catalog-discovery' ),
					),
					'per_page'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => JACD_Rest_Api::MAX_PER_PAGE,
						'description' => __( 'Items per page (max 25).', 'jintao-ai-catalog-discovery' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'store'      => array( 'type' => 'object' ),
					'pagination' => array( 'type' => 'object' ),
					'products'   => array( 'type' => 'array' ),
				),
			),
			// Public read-only published storefront catalog search.
			'permission_callback' => '__return_true',
			'execute_callback'    => function ( $input ) {
				$params = is_array( $input ) ? $input : array();
				return JACD_Rest_Api::search_products( $params );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'jacd/get-product-details',
		array(
			'label'               => __( 'Get WooCommerce Product Details', 'jintao-ai-catalog-discovery' ),
			'description'         => __( 'Retrieve full public pricing, stock status, attributes, and variations for a published WooCommerce product by ID.', 'jintao-ai-catalog-discovery' ),
			'category'            => 'jacd',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'product_id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Published WooCommerce product ID.', 'jintao-ai-catalog-discovery' ),
					),
				),
				'required'   => array( 'product_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'           => array( 'type' => 'integer' ),
					'name'         => array( 'type' => 'string' ),
					'url'          => array( 'type' => 'string' ),
					'price'        => array( 'type' => array( 'number', 'null' ) ),
					'stock_status' => array( 'type' => 'string' ),
				),
			),
			// Public read-only published product details.
			'permission_callback' => '__return_true',
			'execute_callback'    => function ( $input ) {
				$product_id = ( is_array( $input ) && isset( $input['product_id'] ) ) ? absint( $input['product_id'] ) : 0;
				return JACD_Rest_Api::get_product_details( $product_id );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'jacd/get-store-info',
		array(
			'label'               => __( 'Get WooCommerce Store Information', 'jintao-ai-catalog-discovery' ),
			'description'         => __( 'Retrieve public storefront metadata, currency, policies, categories, and llms.txt discovery URLs.', 'jintao-ai-catalog-discovery' ),
			'category'            => 'jacd',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'name'       => array( 'type' => 'string' ),
					'url'        => array( 'type' => 'string' ),
					'currency'   => array( 'type' => 'string' ),
					'endpoints'  => array( 'type' => 'object' ),
					'categories' => array( 'type' => 'array' ),
				),
			),
			// Public read-only storefront metadata.
			'permission_callback' => '__return_true',
			'execute_callback'    => function () {
				return JACD_Rest_Api::get_store_info();
			},
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'jacd_register_abilities' );

/**
 * Main plugin bootstrap executed after all plugins load.
 *
 * @return void
 */
function jacd_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'jacd_missing_woocommerce_notice' );
		return;
	}

	$llms_txt = new JACD_Llms_Txt();
	$llms_txt->init();

	$rest_api = new JACD_Rest_Api();
	$rest_api->init();

	$webmcp = new JACD_Webmcp();
	$webmcp->init();

	if ( is_admin() ) {
		$admin = new JACD_Admin( $llms_txt );
		$admin->init();
	}

	/**
	 * Fires after JACD core services have been initialized.
	 */
	do_action( 'jacd_loaded' );
}
add_action( 'plugins_loaded', 'jacd_bootstrap', 20 );
