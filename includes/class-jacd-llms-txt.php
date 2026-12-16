<?php
/**
 * Dynamic and transient-cached /llms.txt and /llms-full.txt generator for WooCommerce.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers rewrite endpoints and generates structured Markdown catalogs for AI shopping agents.
 */
class JACD_Llms_Txt {

	/**
	 * Query variable used to route /llms.txt and /llms-full.txt requests.
	 *
	 * @var string
	 */
	const QUERY_VAR = 'jacd_llms';

	/**
	 * Transient key for /llms.txt.
	 *
	 * @var string
	 */
	const TRANSIENT_SUMMARY = 'jacd_llms_txt_summary';

	/**
	 * Transient key for /llms-full.txt.
	 *
	 * @var string
	 */
	const TRANSIENT_FULL = 'jacd_llms_txt_full';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_endpoint' ), 1 );
		add_action( 'wp_head', array( $this, 'render_discovery_links' ), 5 );

		// Automatic cache invalidation when catalog or settings change.
		add_action( 'woocommerce_new_product', array( __CLASS__, 'flush_cache' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'flush_cache' ) );
		add_action( 'woocommerce_delete_product', array( __CLASS__, 'flush_cache' ) );
		add_action( 'woocommerce_trash_product', array( __CLASS__, 'flush_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'flush_cache' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'flush_cache' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'flush_cache' ) );
		add_action( 'delete_product_cat', array( __CLASS__, 'flush_cache' ) );
		add_action( 'update_option_' . JACD_Settings::OPTION_KEY, array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Register clean rewrite rules for /llms.txt and /llms-full.txt.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QUERY_VAR . '=summary', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?' . self::QUERY_VAR . '=full', 'top' );
	}

	/**
	 * Whitelist custom query variable.
	 *
	 * @param array<int, string> $vars Registered query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Get the public URL for /llms.txt or /llms-full.txt respecting permalink structure.
	 *
	 * @param bool $is_full Whether to return the /llms-full.txt URL.
	 * @return string
	 */
	public static function get_endpoint_url( $is_full = false ) {
		$permalink_structure = get_option( 'permalink_structure', '' );
		if ( ! empty( $permalink_structure ) ) {
			return home_url( $is_full ? '/llms-full.txt' : '/llms.txt' );
		}

		return add_query_arg( self::QUERY_VAR, $is_full ? 'full' : 'summary', home_url( '/' ) );
	}

	/**
	 * Output machine-readable discovery <link> tags in the storefront head.
	 *
	 * @return void
	 */
	public function render_discovery_links() {
		if ( is_admin() ) {
			return;
		}

		if ( JACD_Settings::get( 'enable_llms_txt', true ) ) {
			echo '<link rel="alternate" type="text/plain" title="llms.txt" href="' . esc_url( self::get_endpoint_url( false ) ) . '" />' . "\n";
		}

		if ( JACD_Settings::get( 'enable_llms_full_txt', true ) ) {
			echo '<link rel="alternate" type="text/plain" title="llms-full.txt" href="' . esc_url( self::get_endpoint_url( true ) ) . '" />' . "\n";
		}
	}

	/**
	 * Intercept /llms.txt and /llms-full.txt requests and serve cached Markdown.
	 *
	 * @return void
	 */
	public function maybe_render_endpoint() {
		$mode = get_query_var( self::QUERY_VAR );
		if ( 'summary' !== $mode && 'full' !== $mode ) {
			return;
		}

		$is_full = ( 'full' === $mode );

		if ( $is_full && ! JACD_Settings::get( 'enable_llms_full_txt', true ) ) {
			return;
		}

		if ( ! $is_full && ! JACD_Settings::get( 'enable_llms_txt', true ) ) {
			return;
		}

		JACD_Settings::record_agent_hit( $is_full ? 'llms_full_txt' : 'llms_txt' );

		$output = $this->get_markdown( $is_full );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: public, max-age=300' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text Markdown response with text/plain and nosniff headers.
		echo $output;
		exit;
	}

	/**
	 * Check whether the specified endpoint currently has a warm transient cache.
	 *
	 * @param bool $is_full Whether to check /llms-full.txt cache.
	 * @return bool
	 */
	public static function is_cached( $is_full = false ) {
		$key = $is_full ? self::TRANSIENT_FULL : self::TRANSIENT_SUMMARY;
		return false !== get_transient( $key );
	}

	/**
	 * Flush both /llms.txt and /llms-full.txt transients.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( self::TRANSIENT_SUMMARY );
		delete_transient( self::TRANSIENT_FULL );

		/**
		 * Fires after JACD flushes its llms.txt transient caches.
		 */
		do_action( 'jacd_llms_cache_flushed' );
	}

	/**
	 * Retrieve cached or freshly generated Markdown for /llms.txt or /llms-full.txt.
	 *
	 * @param bool $is_full      Whether to render full catalog details.
	 * @param bool $bypass_cache Whether to force regeneration without reading cache.
	 * @return string
	 */
	public function get_markdown( $is_full = false, $bypass_cache = false ) {
		$transient_key = $is_full ? self::TRANSIENT_FULL : self::TRANSIENT_SUMMARY;

		if ( ! $bypass_cache ) {
			$cached = get_transient( $transient_key );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$markdown = $this->build_markdown( $is_full );
		$ttl      = absint( JACD_Settings::get( 'cache_ttl', 3600 ) );
		$ttl      = max( 300, min( 86400, $ttl ) );

		set_transient( $transient_key, $markdown, $ttl );

		return $markdown;
	}

	/**
	 * Build structured Markdown output following the llms.txt specification.
	 *
	 * @param bool $is_full Whether to generate /llms-full.txt extended output.
	 * @return string
	 */
	protected function build_markdown( $is_full = false ) {
		$settings = JACD_Settings::get_all();
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';

		$store_name    = self::clean_inline_text( get_bloginfo( 'name' ) );
		$store_summary = ! empty( $settings['store_summary'] )
			? self::clean_inline_text( $settings['store_summary'], 320 )
			: self::clean_inline_text( get_bloginfo( 'description' ), 320 );

		if ( '' === $store_summary ) {
			$store_summary = sprintf(
				/* translators: 1: Store name, 2: Store currency code. */
				__( 'Official WooCommerce storefront for %1$s. Prices are listed in %2$s.', 'jintao-ai-catalog-discovery' ),
				$store_name,
				$currency
			);
		}

		$lines   = array();
		$lines[] = '# ' . $store_name;
		$lines[] = '';
		$lines[] = '> ' . $store_summary;
		$lines[] = '';

		// Store metadata & AI discovery links.
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );

		$lines[] = '- Store URL: ' . esc_url_raw( home_url( '/' ) );
		if ( ! empty( $shop_url ) ) {
			$lines[] = '- Shop Catalog: ' . esc_url_raw( $shop_url );
		}
		$lines[] = '- Currency: ' . sanitize_text_field( $currency );

		if ( ! $is_full && ! empty( $settings['enable_llms_full_txt'] ) ) {
			$lines[] = '- Full Product Catalog (Extended): ' . esc_url_raw( self::get_endpoint_url( true ) );
		}

		if ( ! empty( $settings['enable_rest_api'] ) ) {
			$lines[] = '- Structured JSON Store Info: ' . esc_url_raw( rest_url( 'jacd/v1/store-info' ) );
			$lines[] = '- Structured JSON Product Search: ' . esc_url_raw( rest_url( 'jacd/v1/products/search' ) );
		}

		if ( ! empty( $settings['enable_webmcp'] ) ) {
			$lines[] = '- Browser WebMCP Tools: Enabled (jacd_search_products, jacd_get_product_details, jacd_get_store_info)';
		}

		$lines[] = '';

		// Store Policies & Key Pages.
		$policy_lines = $this->build_policy_lines( $settings );
		if ( ! empty( $policy_lines ) ) {
			$lines[] = '## Store Policies & Key Pages';
			$lines[] = '';
			$lines   = array_merge( $lines, $policy_lines );
			$lines[] = '';
		}

		// Public Categories.
		$excluded_categories = is_array( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : array();
		$category_lines      = $this->build_category_lines( $excluded_categories );
		if ( ! empty( $category_lines ) ) {
			$lines[] = '## Product Categories';
			$lines[] = '';
			$lines   = array_merge( $lines, $category_lines );
			$lines[] = '';
		}

		// Product Catalog.
		$max_products = absint( $settings['max_products'] );
		/**
		 * Filter the maximum number of products rendered in /llms.txt and /llms-full.txt.
		 *
		 * @param int  $max_products Configured product limit.
		 * @param bool $is_full      True when rendering /llms-full.txt.
		 */
		$max_products = absint( apply_filters( 'jacd_llms_txt_max_products', $max_products, $is_full ) );
		$max_products = max( 1, $max_products );

		$products = $this->query_public_products( $max_products, $excluded_categories );

		$lines[] = '## Products';
		$lines[] = '';

		if ( empty( $products ) ) {
			$lines[] = 'No published catalog products are currently available.';
		} else {
			foreach ( $products as $product ) {
				$entry = $is_full
					? $this->format_full_product_entry( $product, $currency )
					: $this->format_summary_product_line( $product, $currency );

				/**
				 * Filter the rendered Markdown line or block for an individual product.
				 *
				 * @param string     $entry   Rendered Markdown string.
				 * @param WC_Product $product WooCommerce product object.
				 * @param bool       $is_full True when rendering /llms-full.txt.
				 */
				$entry = apply_filters( 'jacd_llms_txt_product_line', $entry, $product, $is_full );

				if ( is_string( $entry ) && '' !== trim( $entry ) ) {
					$lines[] = $entry;
					if ( $is_full ) {
						$lines[] = '';
					}
				}
			}
		}

		$markdown = implode( "\n", $lines ) . "\n";

		/**
		 * Filter the final generated Markdown for /llms.txt or /llms-full.txt.
		 *
		 * @param string $markdown Full Markdown output.
		 * @param bool   $is_full  True when rendering /llms-full.txt.
		 */
		return (string) apply_filters( 'jacd_llms_txt_content', $markdown, $is_full );
	}

	/**
	 * Build policy & storefront navigation links.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, string>
	 */
	protected function build_policy_lines( $settings ) {
		$lines = array();

		if ( function_exists( 'wc_get_cart_url' ) ) {
			$cart_url = wc_get_cart_url();
			if ( ! empty( $cart_url ) ) {
				$lines[] = '- [Shopping Cart](' . esc_url_raw( $cart_url ) . ')';
			}
		}

		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = wc_get_checkout_url();
			if ( ! empty( $checkout_url ) ) {
				$lines[] = '- [Checkout](' . esc_url_raw( $checkout_url ) . ')';
			}
		}

		$privacy_url = get_privacy_policy_url();
		if ( ! empty( $privacy_url ) ) {
			$lines[] = '- [Privacy Policy](' . esc_url_raw( $privacy_url ) . ')';
		}

		if ( function_exists( 'wc_terms_and_conditions_page_id' ) ) {
			$terms_id = wc_terms_and_conditions_page_id();
			if ( $terms_id > 0 && 'publish' === get_post_status( $terms_id ) ) {
				$terms_url = get_permalink( $terms_id );
				if ( ! empty( $terms_url ) ) {
					$lines[] = '- [Terms & Conditions](' . esc_url_raw( $terms_url ) . ')';
				}
			}
		}

		if ( ! empty( $settings['policy_shipping'] ) ) {
			$lines[] = '- Shipping Policy: ' . self::clean_inline_text( $settings['policy_shipping'], 260 );
		}

		if ( ! empty( $settings['policy_returns'] ) ) {
			$lines[] = '- Returns & Refunds: ' . self::clean_inline_text( $settings['policy_returns'], 260 );
		}

		return $lines;
	}

	/**
	 * Build Markdown links for top public product categories.
	 *
	 * @param array<int, int> $excluded_categories Excluded category term IDs.
	 * @return array<int, string>
	 */
	protected function build_category_lines( $excluded_categories ) {
		$excluded_ids = array_values( array_filter( array_map( 'absint', (array) $excluded_categories ) ) );
		$fetch_limit  = min( 100, 30 + count( $excluded_ids ) );

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => $fetch_limit,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$lines = array();
		foreach ( $terms as $term ) {
			if ( in_array( (int) $term->term_id, $excluded_ids, true ) ) {
				continue;
			}

			$term_link = get_term_link( $term );
			if ( is_wp_error( $term_link ) ) {
				continue;
			}

			$line = '- [' . self::clean_inline_text( $term->name ) . '](' . esc_url_raw( $term_link ) . '): ' . absint( $term->count ) . ' products';
			if ( ! empty( $term->description ) ) {
				$line .= ' — ' . self::clean_inline_text( $term->description, 140 );
			}
			$lines[] = $line;

			if ( count( $lines ) >= 30 ) {
				break;
			}
		}

		return $lines;
	}

	/**
	 * Query published, visible, non-excluded WooCommerce products.
	 *
	 * @param int             $limit               Maximum number of products.
	 * @param array<int, int> $excluded_categories Category IDs to exclude.
	 * @return array<int, WC_Product>
	 */
	protected function query_public_products( $limit, $excluded_categories ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$tax_query = array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-catalog' ),
				'operator' => 'NOT IN',
			),
		);

		if ( ! empty( $excluded_categories ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $excluded_categories,
				'operator' => 'NOT IN',
			);
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $limit,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Result is cached in a transient; excludes hidden products and owner-excluded categories.
				'tax_query'              => $tax_query,
			)
		);

		$excluded_ids = array_values( array_filter( array_map( 'absint', (array) $excluded_categories ) ) );
		$products     = array();
		foreach ( $query->posts as $product_id ) {
			$product = wc_get_product( absint( $product_id ) );
			if ( ! JACD_Rest_Api::is_product_publicly_accessible( $product, $excluded_ids ) ) {
				continue;
			}
			$products[] = $product;
		}

		return $products;
	}

	/**
	 * Format a single-line product entry for /llms.txt.
	 *
	 * @param WC_Product $product  Product instance.
	 * @param string     $currency Store currency code.
	 * @return string
	 */
	protected function format_summary_product_line( WC_Product $product, $currency ) {
		$name        = self::clean_inline_text( $product->get_name(), 120 );
		$url         = esc_url_raw( $product->get_permalink() );
		$price_label = self::format_price_summary( $product, $currency );
		$stock_label = self::format_stock_label( $product->get_stock_status() );
		$categories  = self::get_product_category_names( $product->get_id() );

		$meta_parts = array();
		if ( '' !== $price_label ) {
			$meta_parts[] = $price_label;
		}
		$meta_parts[] = $stock_label;
		if ( ! empty( $categories ) ) {
			$meta_parts[] = 'Categories: ' . implode( ', ', $categories );
		}

		$desc_source = '' !== $product->get_short_description() ? $product->get_short_description() : $product->get_description();
		$desc        = self::clean_inline_text( $desc_source, 160 );

		$line = '- [' . $name . '](' . $url . '): ' . implode( ' | ', $meta_parts );
		if ( '' !== $desc ) {
			$line .= ' — ' . $desc;
		}

		return $line;
	}

	/**
	 * Format a rich multi-line product entry for /llms-full.txt.
	 *
	 * @param WC_Product $product  Product instance.
	 * @param string     $currency Store currency code.
	 * @return string
	 */
	protected function format_full_product_entry( WC_Product $product, $currency ) {
		$name        = self::clean_inline_text( $product->get_name(), 160 );
		$url         = esc_url_raw( $product->get_permalink() );
		$sku         = self::clean_inline_text( $product->get_sku(), 80 );
		$price_label = self::format_price_summary( $product, $currency );
		$stock_label = self::format_stock_label( $product->get_stock_status() );
		$categories  = self::get_product_category_names( $product->get_id() );

		$block   = array();
		$block[] = '### ' . $name;
		$block[] = '- URL: ' . $url;
		$block[] = '- Product ID: ' . absint( $product->get_id() );

		if ( '' !== $sku ) {
			$block[] = '- SKU: ' . $sku;
		}
		if ( '' !== $price_label ) {
			$block[] = '- Price: ' . $price_label;
		}
		$block[] = '- Stock Status: ' . $stock_label;

		if ( ! empty( $categories ) ) {
			$block[] = '- Categories: ' . implode( ', ', $categories );
		}

		$attribute_summary = $this->format_visible_attributes( $product );
		if ( '' !== $attribute_summary ) {
			$block[] = '- Attributes: ' . $attribute_summary;
		}

		$review_count = absint( $product->get_review_count() );
		if ( $review_count > 0 ) {
			$block[] = '- Rating: ' . $product->get_average_rating() . '/5 (' . $review_count . ' reviews)';
		}

		$short_desc = self::clean_inline_text( $product->get_short_description(), 260 );
		$long_desc  = self::clean_inline_text( $product->get_description(), 480 );

		if ( '' !== $short_desc ) {
			$block[] = '- Summary: ' . $short_desc;
		}
		if ( '' !== $long_desc && $long_desc !== $short_desc ) {
			$block[] = '- Details: ' . $long_desc;
		}

		return implode( "\n", $block );
	}

	/**
	 * Build a clean price label for simple, on-sale, and variable products.
	 *
	 * @param WC_Product $product  Product instance.
	 * @param string     $currency Store currency code.
	 * @return string
	 */
	public static function format_price_summary( WC_Product $product, $currency ) {
		if ( $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_price' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( '' !== (string) $min && '' !== (string) $max ) {
				if ( $min === $max ) {
					return $currency . ' ' . wc_format_decimal( $min, wc_get_price_decimals() );
				}
				return $currency . ' ' . wc_format_decimal( $min, wc_get_price_decimals() ) . ' - ' . wc_format_decimal( $max, wc_get_price_decimals() );
			}
		}

		$price = $product->get_price();
		if ( '' === (string) $price ) {
			return '';
		}

		$formatted = $currency . ' ' . wc_format_decimal( $price, wc_get_price_decimals() );
		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			$formatted .= ' (Regular: ' . $currency . ' ' . wc_format_decimal( $product->get_regular_price(), wc_get_price_decimals() ) . ')';
		}

		return $formatted;
	}

	/**
	 * Convert stock status slug into human-readable label.
	 *
	 * @param string $status WooCommerce stock status slug.
	 * @return string
	 */
	public static function format_stock_label( $status ) {
		switch ( $status ) {
			case 'instock':
				return 'In Stock';
			case 'outofstock':
				return 'Out of Stock';
			case 'onbackorder':
				return 'On Backorder';
			default:
				return 'Check Availability';
		}
	}

	/**
	 * Retrieve public category names for a product ID.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, string>
	 */
	public static function get_product_category_names( $product_id ) {
		$terms = get_the_terms( absint( $product_id ), 'product_cat' );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$names = array();
		foreach ( $terms as $term ) {
			$names[] = self::clean_inline_text( $term->name, 60 );
		}

		return $names;
	}

	/**
	 * Format public visible product attributes into a concise inline summary.
	 *
	 * @param WC_Product $product Product instance.
	 * @return string
	 */
	protected function format_visible_attributes( WC_Product $product ) {
		$attributes = $product->get_attributes();
		if ( empty( $attributes ) ) {
			return '';
		}

		$parts = array();
		foreach ( $attributes as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() ) {
				continue;
			}

			$label = wc_attribute_label( $attribute->get_name(), $product );
			if ( $attribute->is_taxonomy() ) {
				$values = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );
			} else {
				$values = $attribute->get_options();
			}

			if ( empty( $values ) || is_wp_error( $values ) ) {
				continue;
			}

			$clean_values = array_map( array( __CLASS__, 'clean_inline_text' ), $values );
			$parts[]      = self::clean_inline_text( $label ) . ': ' . implode( ', ', $clean_values );
		}

		return implode( ' | ', $parts );
	}

	/**
	 * Strip HTML/shortcodes, normalize whitespace, and safely truncate plain text for Markdown lines.
	 *
	 * @param string $text       Raw text.
	 * @param int    $max_length Maximum character length (0 for unlimited).
	 * @return string
	 */
	public static function clean_inline_text( $text, $max_length = 0 ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		$text = strip_shortcodes( $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = wp_strip_all_tags( $text );
		$replaced = preg_replace( '/\s+/u', ' ', $text );
		$text     = trim( is_string( $replaced ) ? $replaced : $text );

		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $max_length > 0 && $length > $max_length ) {
			$text = function_exists( 'mb_substr' )
				? rtrim( mb_substr( $text, 0, $max_length - 1, 'UTF-8' ) ) . '…'
				: rtrim( substr( $text, 0, $max_length - 3 ) ) . '...';
		}

		return $text;
	}
}
