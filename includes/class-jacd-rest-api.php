<?php
/**
 * Read-only public REST API endpoints under namespace jacd/v1 for AI shopping agents.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes strictly public, published WooCommerce product and store metadata via REST API.
 */
class JACD_Rest_Api {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'jacd/v1';

	/**
	 * Maximum items returned per page for rate-safe pagination.
	 *
	 * @var int
	 */
	const MAX_PER_PAGE = 25;

	/**
	 * Maximum allowed page index.
	 *
	 * @var int
	 */
	const MAX_PAGE = 100;

	/**
	 * Register REST API initialization hook.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register public read-only routes under jacd/v1.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ! JACD_Settings::get( 'enable_rest_api', true ) ) {
			return;
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/products/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_search_products' ),
				// Intentionally public read-only catalog search returning strictly published, visible products.
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'         => array(
						'description'       => __( 'Keyword search query across product titles and descriptions.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_search_query' ),
					),
					'category'  => array(
						'description'       => __( 'Product category slug filter.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_slug_param' ),
					),
					'min_price' => array(
						'description'       => __( 'Minimum product price.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'number',
						'validate_callback' => array( __CLASS__, 'validate_non_negative_number' ),
					),
					'max_price' => array(
						'description'       => __( 'Maximum product price.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'number',
						'validate_callback' => array( __CLASS__, 'validate_non_negative_number' ),
					),
					'in_stock'  => array(
						'description'       => __( 'Return only in-stock products when true.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'orderby'   => array(
						'description'       => __( 'Sort order for product results.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'string',
						'default'           => 'date',
						'enum'              => array( 'date', 'price', 'price-desc', 'popularity', 'rating', 'title' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'page'      => array(
						'description'       => __( 'Pagination page number (1-100).', 'jintao-ai-catalog-discovery' ),
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'maximum'           => self::MAX_PAGE,
						'sanitize_callback' => 'absint',
					),
					'per_page'  => array(
						'description'       => __( 'Number of products per page (capped at 25).', 'jintao-ai-catalog-discovery' ),
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => self::MAX_PER_PAGE,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/products/(?P<id>[\d]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_product' ),
				// Intentionally public read-only product lookup returning strictly published, visible products.
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'description'       => __( 'Published WooCommerce product ID.', 'jintao-ai-catalog-discovery' ),
						'type'              => 'integer',
						'required'          => true,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/store-info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_store_info' ),
				// Intentionally public read-only storefront metadata endpoint.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Sanitize search query string and enforce max length.
	 *
	 * @param mixed $value Raw query value.
	 * @return string
	 */
	public static function sanitize_search_query( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$clean  = sanitize_text_field( (string) $value );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) : strlen( $clean );
		if ( $length > 120 ) {
			$clean = function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 120, 'UTF-8' ) : substr( $clean, 0, 120 );
		}
		return trim( $clean );
	}

	/**
	 * Sanitize a slug parameter without passing WP_REST_Request as sanitize_title()'s $fallback_title.
	 *
	 * @param mixed $value Raw slug value.
	 * @return string
	 */
	public static function sanitize_slug_param( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return sanitize_title( (string) $value );
	}

	/**
	 * Validate optional non-negative numeric parameter.
	 *
	 * @param mixed $value Parameter value.
	 * @return bool
	 */
	public static function validate_non_negative_number( $value ) {
		if ( null === $value || '' === $value ) {
			return true;
		}
		return is_numeric( $value ) && (float) $value >= 0;
	}

	/**
	 * REST handler for GET /jacd/v1/products/search.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response
	 */
	public function handle_search_products( WP_REST_Request $request ) {
		JACD_Settings::record_agent_hit( 'rest_api' );

		$params = array(
			'q'         => $request->get_param( 'q' ),
			'category'  => $request->get_param( 'category' ),
			'min_price' => $request->get_param( 'min_price' ),
			'max_price' => $request->get_param( 'max_price' ),
			'in_stock'  => $request->get_param( 'in_stock' ),
			'orderby'   => $request->get_param( 'orderby' ),
			'page'      => $request->get_param( 'page' ),
			'per_page'  => $request->get_param( 'per_page' ),
		);

		$result = self::search_products( $params );

		$response = new WP_REST_Response( $result, 200 );
		$response->header( 'X-WP-Total', (string) $result['pagination']['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pagination']['total_pages'] );

		return $response;
	}

	/**
	 * REST handler for GET /jacd/v1/products/{id}.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_get_product( WP_REST_Request $request ) {
		JACD_Settings::record_agent_hit( 'rest_api' );

		$product_id = absint( $request->get_param( 'id' ) );
		$result     = self::get_product_details( $product_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * REST handler for GET /jacd/v1/store-info.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_get_store_info() {
		JACD_Settings::record_agent_hit( 'rest_api' );

		return new WP_REST_Response( self::get_store_info(), 200 );
	}

	/**
	 * Execute public product search shared by REST API and WordPress Abilities API.
	 *
	 * @param array<string, mixed> $raw_params Search parameters.
	 * @return array<string, mixed>
	 */
	public static function search_products( $raw_params = array() ) {
		$q         = isset( $raw_params['q'] ) ? self::sanitize_search_query( $raw_params['q'] ) : '';
		$category  = isset( $raw_params['category'] ) ? self::sanitize_slug_param( $raw_params['category'] ) : '';
		$in_stock  = ! empty( $raw_params['in_stock'] ) && rest_sanitize_boolean( $raw_params['in_stock'] );
		$orderby   = ( isset( $raw_params['orderby'] ) && is_scalar( $raw_params['orderby'] ) ) ? sanitize_key( (string) $raw_params['orderby'] ) : 'date';
		$page      = isset( $raw_params['page'] ) ? max( 1, min( self::MAX_PAGE, absint( $raw_params['page'] ) ) ) : 1;
		$per_page  = isset( $raw_params['per_page'] ) ? max( 1, min( self::MAX_PER_PAGE, absint( $raw_params['per_page'] ) ) ) : 10;
		$min_price = ( isset( $raw_params['min_price'] ) && '' !== $raw_params['min_price'] && null !== $raw_params['min_price'] && is_numeric( $raw_params['min_price'] ) )
			? max( 0.0, (float) $raw_params['min_price'] )
			: null;
		$max_price = ( isset( $raw_params['max_price'] ) && '' !== $raw_params['max_price'] && null !== $raw_params['max_price'] && is_numeric( $raw_params['max_price'] ) )
			? max( 0.0, (float) $raw_params['max_price'] )
			: null;

		$allowed_orderby = array( 'date', 'price', 'price-desc', 'popularity', 'rating', 'title' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date';
		}

		$excluded_categories = JACD_Settings::get( 'excluded_categories', array() );
		$excluded_categories = is_array( $excluded_categories ) ? array_values( array_filter( array_map( 'absint', $excluded_categories ) ) ) : array();

		$tax_query = array(
			'relation' => 'AND',
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-search' ),
				'operator' => 'NOT IN',
			),
		);

		if ( '' !== $category ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => array( $category ),
			);
		}

		if ( ! empty( $excluded_categories ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $excluded_categories,
				'operator' => 'NOT IN',
			);
		}

		$query_args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'fields'                 => 'ids',
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required to enforce product visibility and store-owner category filtering.
			'tax_query'              => $tax_query,
		);

		if ( '' !== $q ) {
			$query_args['s'] = $q;
		}

		$meta_query = array();
		if ( $in_stock ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => 'instock',
				'compare' => '=',
			);
		}

		if ( null !== $min_price && null !== $max_price && $min_price <= $max_price ) {
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => array( $min_price, $max_price ),
				'compare' => 'BETWEEN',
				'type'    => 'DECIMAL(10,2)',
			);
		} elseif ( null !== $min_price ) {
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => $min_price,
				'compare' => '>=',
				'type'    => 'DECIMAL(10,2)',
			);
		} elseif ( null !== $max_price ) {
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => $max_price,
				'compare' => '<=',
				'type'    => 'DECIMAL(10,2)',
			);
		}

		if ( ! empty( $meta_query ) ) {
			$meta_query['relation'] = 'AND';
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Optional bounded price and stock filters for storefront product search.
			$query_args['meta_query'] = $meta_query;
		}

		switch ( $orderby ) {
			case 'price':
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce _price sort key.
				$query_args['meta_key'] = '_price';
				$query_args['orderby']  = 'meta_value_num';
				$query_args['order']    = 'ASC';
				break;
			case 'price-desc':
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce _price sort key.
				$query_args['meta_key'] = '_price';
				$query_args['orderby']  = 'meta_value_num';
				$query_args['order']    = 'DESC';
				break;
			case 'popularity':
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce total_sales sort key.
				$query_args['meta_key'] = 'total_sales';
				$query_args['orderby']  = 'meta_value_num';
				$query_args['order']    = 'DESC';
				break;
			case 'rating':
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce _wc_average_rating sort key.
				$query_args['meta_key'] = '_wc_average_rating';
				$query_args['orderby']  = 'meta_value_num';
				$query_args['order']    = 'DESC';
				break;
			case 'title':
				$query_args['orderby'] = 'title';
				$query_args['order']   = 'ASC';
				break;
			default:
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'DESC';
				break;
		}

		$query    = new WP_Query( $query_args );
		$products = array();

		if ( function_exists( 'wc_get_product' ) ) {
			foreach ( $query->posts as $product_id ) {
				$product = wc_get_product( absint( $product_id ) );
				if ( ! self::is_product_publicly_accessible( $product, $excluded_categories ) ) {
					continue;
				}
				$products[] = self::serialize_product( $product, false );
			}
		}

		$currency        = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol( $currency ), ENT_QUOTES, 'UTF-8' ) : '$';

		return array(
			'store'      => array(
				'name'            => JACD_Llms_Txt::clean_inline_text( get_bloginfo( 'name' ) ),
				'currency'        => $currency,
				'currency_symbol' => $currency_symbol,
			),
			'query'      => array(
				'q'         => $q,
				'category'  => $category,
				'min_price' => $min_price,
				'max_price' => $max_price,
				'in_stock'  => $in_stock,
				'orderby'   => $orderby,
				'page'      => $page,
				'per_page'  => $per_page,
			),
			'pagination' => array(
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => absint( $query->found_posts ),
				'total_pages' => absint( $query->max_num_pages ),
			),
			'products'   => $products,
		);
	}

	/**
	 * Fetch full public details for a single published WooCommerce product.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_product_details( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error(
				'jacd_product_not_found',
				__( 'Product not found.', 'jintao-ai-catalog-discovery' ),
				array( 'status' => 404 )
			);
		}

		$product             = wc_get_product( $product_id );
		$excluded_categories = JACD_Settings::get( 'excluded_categories', array() );
		$excluded_categories = is_array( $excluded_categories ) ? array_values( array_filter( array_map( 'absint', $excluded_categories ) ) ) : array();

		if ( ! self::is_product_publicly_accessible( $product, $excluded_categories ) ) {
			return new WP_Error(
				'jacd_product_not_found',
				__( 'Product not found.', 'jintao-ai-catalog-discovery' ),
				array( 'status' => 404 )
			);
		}

		return self::serialize_product( $product, true );
	}

	/**
	 * Retrieve public storefront metadata, policies, discovery endpoints, and top categories.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_store_info() {
		$settings        = JACD_Settings::get_all();
		$currency        = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol( $currency ), ENT_QUOTES, 'UTF-8' ) : '$';
		$shop_url        = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$terms_url       = '';

		if ( function_exists( 'wc_terms_and_conditions_page_id' ) ) {
			$terms_id = wc_terms_and_conditions_page_id();
			if ( $terms_id > 0 && 'publish' === get_post_status( $terms_id ) ) {
				$terms_url = (string) get_permalink( $terms_id );
			}
		}

		$excluded_categories = is_array( $settings['excluded_categories'] ) ? array_values( array_filter( array_map( 'absint', $settings['excluded_categories'] ) ) ) : array();
		$categories          = array();
		$fetch_limit         = min( 100, 30 + count( $excluded_categories ) );
		$terms               = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => $fetch_limit,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( in_array( (int) $term->term_id, $excluded_categories, true ) ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$categories[] = array(
					'id'    => absint( $term->term_id ),
					'name'  => JACD_Llms_Txt::clean_inline_text( $term->name, 80 ),
					'slug'  => sanitize_title( $term->slug ),
					'count' => absint( $term->count ),
					'url'   => esc_url_raw( $link ),
				);
				if ( count( $categories ) >= 30 ) {
					break;
				}
			}
		}

		$summary = ! empty( $settings['store_summary'] )
			? JACD_Llms_Txt::clean_inline_text( $settings['store_summary'], 320 )
			: JACD_Llms_Txt::clean_inline_text( get_bloginfo( 'description' ), 320 );

		$payload = array(
			'name'            => JACD_Llms_Txt::clean_inline_text( get_bloginfo( 'name' ) ),
			'description'     => $summary,
			'url'             => esc_url_raw( home_url( '/' ) ),
			'shop_url'        => esc_url_raw( $shop_url ),
			'currency'        => $currency,
			'currency_symbol' => $currency_symbol,
			'language'        => get_bloginfo( 'language' ),
			'platform'        => 'woocommerce',
			'capabilities'    => array(
				'llms_txt'      => ! empty( $settings['enable_llms_txt'] ),
				'llms_full_txt' => ! empty( $settings['enable_llms_full_txt'] ),
				'webmcp'        => ! empty( $settings['enable_webmcp'] ),
				'abilities_api' => function_exists( 'wp_register_ability' ),
			),
			'endpoints'       => array(
				'llms_txt'        => ! empty( $settings['enable_llms_txt'] ) ? esc_url_raw( JACD_Llms_Txt::get_endpoint_url( false ) ) : null,
				'llms_full_txt'   => ! empty( $settings['enable_llms_full_txt'] ) ? esc_url_raw( JACD_Llms_Txt::get_endpoint_url( true ) ) : null,
				'store_info'      => esc_url_raw( rest_url( self::REST_NAMESPACE . '/store-info' ) ),
				'products_search' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/products/search' ) ),
			),
			'policies'        => array(
				'privacy_url' => esc_url_raw( get_privacy_policy_url() ),
				'terms_url'   => esc_url_raw( $terms_url ),
				'shipping'    => JACD_Llms_Txt::clean_inline_text( (string) $settings['policy_shipping'], 260 ),
				'returns'     => JACD_Llms_Txt::clean_inline_text( (string) $settings['policy_returns'], 260 ),
			),
			'categories'      => $categories,
		);

		/**
		 * Filter public store info payload returned by /jacd/v1/store-info.
		 *
		 * @param array<string, mixed> $payload Store metadata payload.
		 */
		return apply_filters( 'jacd_rest_store_info_payload', $payload );
	}

	/**
	 * Verify a product (or variation via its parent) is strictly published, non-password-protected, non-hidden, and not in an excluded category.
	 *
	 * @param mixed           $product             Candidate product object.
	 * @param array<int, int> $excluded_categories Excluded category IDs.
	 * @return bool
	 */
	public static function is_product_publicly_accessible( $product, $excluded_categories = array() ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if ( 'publish' !== $product->get_status() ) {
			return false;
		}

		$product_id = absint( $product->get_id() );
		if ( '' !== (string) get_post_field( 'post_password', $product_id ) || post_password_required( $product_id ) ) {
			return false;
		}

		if ( 'hidden' === $product->get_catalog_visibility() ) {
			return false;
		}

		// Variations (and any child product with a parent ID) inherit parent status, password, visibility, and categories.
		$parent_id = absint( $product->get_parent_id() );
		if ( $product instanceof WC_Product_Variation || $product->is_type( 'variation' ) || $parent_id > 0 ) {
			if ( $parent_id <= 0 || $parent_id === $product_id || ! function_exists( 'wc_get_product' ) ) {
				return false;
			}
			$parent = wc_get_product( $parent_id );
			if ( ! $parent instanceof WC_Product || $parent instanceof WC_Product_Variation || $parent->is_type( 'variation' ) ) {
				return false;
			}
			return self::is_product_publicly_accessible( $parent, $excluded_categories );
		}

		if ( ! empty( $excluded_categories ) ) {
			$product_cat_ids = array_map( 'absint', (array) $product->get_category_ids() );
			$all_cat_ids     = $product_cat_ids;
			if ( function_exists( 'get_ancestors' ) ) {
				foreach ( $product_cat_ids as $cat_id ) {
					$ancestors = get_ancestors( $cat_id, 'product_cat', 'taxonomy' );
					if ( is_array( $ancestors ) && ! empty( $ancestors ) ) {
						$all_cat_ids = array_merge( $all_cat_ids, array_map( 'absint', $ancestors ) );
					}
				}
			}
			if ( ! empty( array_intersect( array_unique( $all_cat_ids ), $excluded_categories ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Resolve effective WooCommerce low stock threshold for a product or variation.
	 *
	 * @param WC_Product $product Product or variation instance.
	 * @return int
	 */
	public static function get_low_stock_threshold( WC_Product $product ) {
		if ( function_exists( 'wc_get_low_stock_amount' ) ) {
			return (int) wc_get_low_stock_amount( $product );
		}

		if ( method_exists( $product, 'get_low_stock_amount' ) ) {
			$amount = $product->get_low_stock_amount();
			if ( '' !== (string) $amount && null !== $amount ) {
				return (int) $amount;
			}
		}

		if ( ( $product instanceof WC_Product_Variation || $product->is_type( 'variation' ) ) && function_exists( 'wc_get_product' ) ) {
			$parent_id = absint( $product->get_parent_id() );
			if ( $parent_id > 0 ) {
				$parent = wc_get_product( $parent_id );
				if ( $parent instanceof WC_Product && method_exists( $parent, 'get_low_stock_amount' ) ) {
					$parent_amount = $parent->get_low_stock_amount();
					if ( '' !== (string) $parent_amount && null !== $parent_amount ) {
						return (int) $parent_amount;
					}
				}
			}
		}

		return absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
	}

	/**
	 * Determine whether exact stock quantity may be exposed under WooCommerce stock display settings.
	 *
	 * @param WC_Product $product Product instance.
	 * @return bool
	 */
	public static function should_expose_stock_quantity( WC_Product $product ) {
		if ( 'yes' !== get_option( 'woocommerce_manage_stock', 'yes' ) ) {
			return false;
		}

		if ( ! $product->managing_stock() ) {
			return false;
		}

		$stock_format = (string) get_option( 'woocommerce_stock_format', '' );
		if ( 'no_amount' === $stock_format ) {
			return false;
		}

		$stock_quantity = $product->get_stock_quantity();
		if ( null === $stock_quantity || '' === (string) $stock_quantity || ! is_numeric( $stock_quantity ) ) {
			return false;
		}

		if ( 'low_amount' === $stock_format ) {
			$low_amount = self::get_low_stock_threshold( $product );
			return (int) $stock_quantity > 0 && (int) $stock_quantity <= $low_amount;
		}

		return '' === $stock_format;
	}

	/**
	 * Return exact stock quantity only when permitted by WooCommerce stock display settings, otherwise null.
	 *
	 * @param WC_Product $product Product or variation instance.
	 * @return int|null
	 */
	public static function get_public_stock_quantity( WC_Product $product ) {
		if ( ! self::should_expose_stock_quantity( $product ) ) {
			return null;
		}

		$stock_quantity = $product->get_stock_quantity();
		return null === $stock_quantity ? null : (int) $stock_quantity;
	}

	/**
	 * Serialize a public WC_Product into a clean typed schema for AI shopping agents.
	 *
	 * @param WC_Product $product Product object.
	 * @param bool       $full    Whether to include full description, attributes, and variations.
	 * @return array<string, mixed>
	 */
	public static function serialize_product( WC_Product $product, $full = false ) {
		$currency       = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$term_source_id = ( ( $product instanceof WC_Product_Variation || $product->is_type( 'variation' ) ) && $product->get_parent_id() > 0 )
			? absint( $product->get_parent_id() )
			: absint( $product->get_id() );
		$categories     = array();
		$cat_terms      = get_the_terms( $term_source_id, 'product_cat' );

		if ( ! is_wp_error( $cat_terms ) && is_array( $cat_terms ) ) {
			foreach ( $cat_terms as $term ) {
				$link         = get_term_link( $term );
				$categories[] = array(
					'id'   => absint( $term->term_id ),
					'name' => JACD_Llms_Txt::clean_inline_text( $term->name, 80 ),
					'slug' => sanitize_title( $term->slug ),
					'url'  => is_wp_error( $link ) ? '' : esc_url_raw( $link ),
				);
			}
		}

		$image_url = '';
		$image_alt = '';
		$image_id  = absint( $product->get_image_id() );
		if ( $image_id > 0 ) {
			$src = wp_get_attachment_image_url( $image_id, 'woocommerce_single' );
			if ( is_string( $src ) ) {
				$image_url = esc_url_raw( $src );
			}
			$image_alt = JACD_Llms_Txt::clean_inline_text( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ), 120 );
		}

		$price_raw         = $product->get_price();
		$regular_price_raw = $product->get_regular_price();
		$sale_price_raw    = $product->get_sale_price();

		$data = array(
			'id'                => absint( $product->get_id() ),
			'name'              => JACD_Llms_Txt::clean_inline_text( $product->get_name(), 160 ),
			'slug'              => sanitize_title( $product->get_slug() ),
			'type'              => sanitize_key( $product->get_type() ),
			'url'               => esc_url_raw( $product->get_permalink() ),
			'sku'               => JACD_Llms_Txt::clean_inline_text( $product->get_sku(), 80 ),
			'currency'          => $currency,
			'price'             => '' !== (string) $price_raw ? (float) $price_raw : null,
			'regular_price'     => '' !== (string) $regular_price_raw ? (float) $regular_price_raw : null,
			'sale_price'        => '' !== (string) $sale_price_raw ? (float) $sale_price_raw : null,
			'price_summary'     => JACD_Llms_Txt::format_price_summary( $product, $currency ),
			'on_sale'           => (bool) $product->is_on_sale(),
			'in_stock'          => (bool) $product->is_in_stock(),
			'stock_status'      => sanitize_key( $product->get_stock_status() ),
			'stock_label'       => JACD_Llms_Txt::format_stock_label( $product->get_stock_status() ),
			'stock_quantity'    => self::get_public_stock_quantity( $product ),
			'categories'        => $categories,
			'image'             => array(
				'url' => $image_url,
				'alt' => $image_alt,
			),
			'short_description' => JACD_Llms_Txt::clean_inline_text( $product->get_short_description(), 260 ),
			'rating'            => array(
				'average' => (float) $product->get_average_rating(),
				'count'   => absint( $product->get_review_count() ),
			),
		);

		if ( $full ) {
			$data['description'] = JACD_Llms_Txt::clean_inline_text( $product->get_description(), 1200 );

			// Public tags.
			$tags      = array();
			$tag_terms = get_the_terms( $term_source_id, 'product_tag' );
			if ( ! is_wp_error( $tag_terms ) && is_array( $tag_terms ) ) {
				foreach ( $tag_terms as $tag ) {
					$tags[] = JACD_Llms_Txt::clean_inline_text( $tag->name, 60 );
				}
			}
			$data['tags'] = $tags;

			// Visible public attributes only.
			$attributes = array();
			foreach ( $product->get_attributes() as $attribute ) {
				if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() ) {
					continue;
				}
				$label = wc_attribute_label( $attribute->get_name(), $product );
				$vals  = $attribute->is_taxonomy()
					? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) )
					: $attribute->get_options();

				if ( is_wp_error( $vals ) || empty( $vals ) ) {
					continue;
				}

				$attributes[] = array(
					'name'    => JACD_Llms_Txt::clean_inline_text( $label, 80 ),
					'options' => array_values( array_map( array( 'JACD_Llms_Txt', 'clean_inline_text' ), $vals ) ),
				);
			}
			$data['attributes'] = $attributes;

			// Up to 25 published, non-password-protected variations for variable products.
			if ( $product->is_type( 'variable' ) && method_exists( $product, 'get_children' ) ) {
				$variation_ids = array_slice( (array) $product->get_children(), 0, self::MAX_PER_PAGE );
				$variations    = array();
				foreach ( $variation_ids as $variation_id ) {
					$variation = wc_get_product( absint( $variation_id ) );
					if ( ! $variation instanceof WC_Product_Variation || 'publish' !== $variation->get_status() ) {
						continue;
					}
					$v_id = absint( $variation->get_id() );
					if ( '' !== (string) get_post_field( 'post_password', $v_id ) || post_password_required( $v_id ) || 'hidden' === $variation->get_catalog_visibility() ) {
						continue;
					}
					$v_price      = $variation->get_price();
					$variations[] = array(
						'id'             => $v_id,
						'sku'            => JACD_Llms_Txt::clean_inline_text( $variation->get_sku(), 80 ),
						'price'          => '' !== (string) $v_price ? (float) $v_price : null,
						'in_stock'       => (bool) $variation->is_in_stock(),
						'stock_status'   => sanitize_key( $variation->get_stock_status() ),
						'stock_quantity' => self::get_public_stock_quantity( $variation ),
						'attributes'     => $variation->get_attributes(),
					);
				}
				$data['variations'] = $variations;
			}
		}

		/**
		 * Filter the public product JSON payload (extensible for Pro price masking or custom metadata).
		 *
		 * @param array<string, mixed> $data    Serialized product data.
		 * @param WC_Product           $product WooCommerce product object.
		 * @param bool                 $full    True for /products/{id} detail requests.
		 */
		return apply_filters( 'jacd_rest_product_payload', $data, $product, $full );
	}
}
