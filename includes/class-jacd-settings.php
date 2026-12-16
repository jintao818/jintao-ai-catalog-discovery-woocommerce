<?php
/**
 * Settings and privacy-friendly AI agent hit counter.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin options and privacy-friendly aggregate AI crawler counters.
 */
class JACD_Settings {

	/**
	 * Main settings option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'jacd_settings';

	/**
	 * Aggregate AI agent visit stats option key.
	 *
	 * @var string
	 */
	const STATS_OPTION_KEY = 'jacd_agent_stats';

	/**
	 * Return default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'enable_llms_txt'      => true,
			'enable_llms_full_txt' => true,
			'enable_webmcp'        => true,
			'enable_rest_api'      => true,
			'enable_bot_tracking'  => true,
			'max_products'         => 100,
			'cache_ttl'            => 3600,
			'excluded_categories'  => array(),
			'store_summary'        => '',
			'policy_shipping'      => '',
			'policy_returns'       => '',
		);
	}

	/**
	 * Retrieve all plugin settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Retrieve a single plugin setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Optional fallback value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$settings = self::get_all();
		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * Sanitize raw settings submitted from admin forms.
	 *
	 * @param array<string, mixed> $raw Raw input array.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$max_products_cap = 10000;
		$max_products     = isset( $raw['max_products'] ) ? absint( $raw['max_products'] ) : 100;
		$max_products     = max( 10, min( $max_products_cap, $max_products ) );

		$cache_ttl = isset( $raw['cache_ttl'] ) ? absint( $raw['cache_ttl'] ) : 3600;
		$cache_ttl = max( 300, min( 86400, $cache_ttl ) );

		$excluded_categories = array();
		if ( ! empty( $raw['excluded_categories'] ) && is_array( $raw['excluded_categories'] ) ) {
			$excluded_categories = array_values(
				array_unique(
					array_filter(
						array_map( 'absint', $raw['excluded_categories'] )
					)
				)
			);
		}

		$sanitized = array(
			'enable_llms_txt'      => ! empty( $raw['enable_llms_txt'] ),
			'enable_llms_full_txt' => ! empty( $raw['enable_llms_full_txt'] ),
			'enable_webmcp'        => ! empty( $raw['enable_webmcp'] ),
			'enable_rest_api'      => ! empty( $raw['enable_rest_api'] ),
			'enable_bot_tracking'  => ! empty( $raw['enable_bot_tracking'] ),
			'max_products'         => $max_products,
			'cache_ttl'            => $cache_ttl,
			'excluded_categories'  => $excluded_categories,
			'store_summary'        => isset( $raw['store_summary'] ) ? sanitize_textarea_field( $raw['store_summary'] ) : '',
			'policy_shipping'      => isset( $raw['policy_shipping'] ) ? sanitize_text_field( $raw['policy_shipping'] ) : '',
			'policy_returns'       => isset( $raw['policy_returns'] ) ? sanitize_text_field( $raw['policy_returns'] ) : '',
		);

		/**
		 * Filter sanitized JACD settings before saving.
		 *
		 * @param array<string, mixed> $sanitized Sanitized settings array.
		 */
		return apply_filters( 'jacd_sanitize_settings', $sanitized );
	}

	/**
	 * Return known AI shopping agents and crawlers tracked by the lightweight counter.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_known_agents() {
		return array(
			'gptbot'            => array(
				'label'    => 'GPTBot (OpenAI)',
				'patterns' => array( 'gptbot' ),
			),
			'oai_searchbot'     => array(
				'label'    => 'OAI-SearchBot (ChatGPT Search)',
				'patterns' => array( 'oai-searchbot' ),
			),
			'chatgpt_user'      => array(
				'label'    => 'ChatGPT-User (Live Shopping Fetch)',
				'patterns' => array( 'chatgpt-user' ),
			),
			'claudebot'         => array(
				'label'    => 'ClaudeBot (Anthropic)',
				'patterns' => array( 'claudebot', 'claude-web', 'anthropic-ai' ),
			),
			'perplexitybot'     => array(
				'label'    => 'PerplexityBot (Perplexity)',
				'patterns' => array( 'perplexitybot', 'perplexity-user' ),
			),
			'google_extended'   => array(
				'label'    => 'Google-Extended (Gemini)',
				'patterns' => array( 'google-extended' ),
			),
			'applebot_extended' => array(
				'label'    => 'Applebot-Extended (Apple Intelligence)',
				'patterns' => array( 'applebot-extended' ),
			),
			'meta_external'     => array(
				'label'    => 'Meta-ExternalAgent (Meta AI)',
				'patterns' => array( 'meta-externalagent', 'meta-externalfetcher' ),
			),
			'webmcp_browser'    => array(
				'label'    => 'Browser WebMCP Agent',
				'patterns' => array(),
			),
		);
	}

	/**
	 * Detect known AI agent from sanitized request headers without reading or storing PII/IPs.
	 *
	 * @return string Agent slug or empty string if unrecognized.
	 */
	public static function detect_agent_from_request() {
		$client_header = isset( $_SERVER['HTTP_X_JACD_CLIENT'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_JACD_CLIENT'] ) ) )
			: '';

		if ( 'webmcp' === $client_header ) {
			return 'webmcp_browser';
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) )
			: '';

		if ( '' === $user_agent ) {
			return '';
		}

		foreach ( self::get_known_agents() as $slug => $meta ) {
			foreach ( $meta['patterns'] as $pattern ) {
				if ( false !== strpos( $user_agent, $pattern ) ) {
					return $slug;
				}
			}
		}

		return '';
	}

	/**
	 * Return normalized aggregate AI visit statistics.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_stats() {
		$defaults = array(
			'total'     => 0,
			'agents'    => array(),
			'surfaces'  => array(
				'llms_txt'      => 0,
				'llms_full_txt' => 0,
				'rest_api'      => 0,
				'webmcp'        => 0,
			),
			'daily'     => array(),
			'last_seen' => '',
		);

		$saved = get_option( self::STATS_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		$stats             = wp_parse_args( $saved, $defaults );
		$stats['agents']   = is_array( $stats['agents'] ) ? $stats['agents'] : array();
		$stats['surfaces'] = wp_parse_args(
			is_array( $stats['surfaces'] ) ? $stats['surfaces'] : array(),
			$defaults['surfaces']
		);
		$stats['daily']    = is_array( $stats['daily'] ) ? $stats['daily'] : array();

		return $stats;
	}

	/**
	 * Record an aggregate hit when a recognized AI agent or WebMCP client accesses an endpoint.
	 *
	 * Stores only aggregate counts and UTC date buckets. Never stores IPs, cookies, or PII.
	 *
	 * @param string $surface        Endpoint surface (llms_txt, llms_full_txt, rest_api, webmcp).
	 * @param string $agent_override Optional explicit agent slug.
	 * @return void
	 */
	public static function record_agent_hit( $surface, $agent_override = '' ) {
		if ( ! self::get( 'enable_bot_tracking', true ) ) {
			return;
		}

		$agent = '' !== $agent_override ? sanitize_key( $agent_override ) : self::detect_agent_from_request();
		if ( '' === $agent ) {
			return;
		}

		$allowed_surfaces = array( 'llms_txt', 'llms_full_txt', 'rest_api', 'webmcp' );
		$surface          = in_array( $surface, $allowed_surfaces, true ) ? $surface : 'rest_api';

		if ( 'webmcp_browser' === $agent && 'rest_api' === $surface ) {
			$surface = 'webmcp';
		}

		$stats          = self::get_stats();
		$stats['total'] = absint( $stats['total'] ) + 1;

		if ( ! isset( $stats['agents'][ $agent ] ) ) {
			$stats['agents'][ $agent ] = 0;
		}
		$stats['agents'][ $agent ] = absint( $stats['agents'][ $agent ] ) + 1;

		$stats['surfaces'][ $surface ] = absint( $stats['surfaces'][ $surface ] ) + 1;

		$today = gmdate( 'Y-m-d' );
		if ( ! isset( $stats['daily'][ $today ] ) ) {
			$stats['daily'][ $today ] = 0;
		}
		$stats['daily'][ $today ] = absint( $stats['daily'][ $today ] ) + 1;

		// Keep a lightweight 14-day rolling daily window.
		if ( count( $stats['daily'] ) > 14 ) {
			ksort( $stats['daily'] );
			$stats['daily'] = array_slice( $stats['daily'], -14, 14, true );
		}

		$stats['last_seen'] = gmdate( 'Y-m-d H:i:s' ) . ' UTC';

		update_option( self::STATS_OPTION_KEY, $stats, false );
	}

	/**
	 * Reset all aggregate AI agent statistics.
	 *
	 * @return void
	 */
	public static function reset_stats() {
		delete_option( self::STATS_OPTION_KEY );
	}
}
