<?php
/**
 * WooCommerce admin settings screen for JACD.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and processes the WooCommerce -> AI Catalog settings page.
 */
class JACD_Admin {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'jacd-settings';

	/**
	 * Screen hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	protected $page_hook = '';

	/**
	 * LLMs.txt generator instance.
	 *
	 * @var JACD_Llms_Txt
	 */
	protected $llms_txt;

	/**
	 * Constructor.
	 *
	 * @param JACD_Llms_Txt $llms_txt LLMs.txt generator instance.
	 */
	public function __construct( JACD_Llms_Txt $llms_txt ) {
		$this->llms_txt = $llms_txt;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_jacd_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_jacd_flush_cache', array( $this, 'handle_flush_cache' ) );
		add_action( 'admin_post_jacd_reset_stats', array( $this, 'handle_reset_stats' ) );
		add_filter( 'plugin_action_links_' . JACD_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Add Settings shortcut on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		array_unshift(
			$links,
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'jintao-ai-catalog-discovery' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Register submenu page under WooCommerce.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->page_hook = (string) add_submenu_page(
			'woocommerce',
			__( 'AI Catalog — WooCommerce WebMCP & llms.txt', 'jintao-ai-catalog-discovery' ),
			__( 'AI Catalog', 'jintao-ai-catalog-discovery' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin stylesheet strictly on the JACD settings page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'jacd-admin',
			JACD_PLUGIN_URL . 'assets/css/jacd-admin.css',
			array(),
			JACD_VERSION
		);
	}

	/**
	 * Check whether the current user can manage JACD settings.
	 *
	 * @return bool
	 */
	protected function current_user_can_manage() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Store a short-lived admin feedback notice for the current user.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type (success, warning, error, info).
	 * @return void
	 */
	protected function set_flash_notice( $message, $type = 'success' ) {
		$allowed_types = array( 'success', 'warning', 'error', 'info' );
		$type          = in_array( $type, $allowed_types, true ) ? $type : 'success';

		set_transient(
			'jacd_admin_notice_' . absint( get_current_user_id() ),
			array(
				'message' => sanitize_text_field( $message ),
				'type'    => $type,
			),
			30
		);
	}

	/**
	 * Handle settings save form submission.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to modify JACD settings.', 'jintao-ai-catalog-discovery' ), 403 );
		}

		check_admin_referer( 'jacd_save_settings', 'jacd_settings_nonce' );

		$clean_input = array();
		if ( isset( $_POST['jacd'] ) && is_array( $_POST['jacd'] ) ) {
			// Sanitize each submitted field immediately upon reading $_POST.
			$posted = wp_unslash( $_POST['jacd'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean_input['enable_llms_txt']      = ! empty( $posted['enable_llms_txt'] );
			$clean_input['enable_llms_full_txt'] = ! empty( $posted['enable_llms_full_txt'] );
			$clean_input['enable_webmcp']        = ! empty( $posted['enable_webmcp'] );
			$clean_input['enable_rest_api']      = ! empty( $posted['enable_rest_api'] );
			$clean_input['enable_bot_tracking']  = ! empty( $posted['enable_bot_tracking'] );
			$clean_input['max_products']         = isset( $posted['max_products'] ) ? absint( $posted['max_products'] ) : 100;
			$clean_input['cache_ttl']            = isset( $posted['cache_ttl'] ) ? absint( $posted['cache_ttl'] ) : 3600;
			$clean_input['excluded_categories']  = ( isset( $posted['excluded_categories'] ) && is_array( $posted['excluded_categories'] ) )
				? array_map( 'absint', $posted['excluded_categories'] )
				: array();
			$clean_input['store_summary']        = isset( $posted['store_summary'] ) ? sanitize_textarea_field( $posted['store_summary'] ) : '';
			$clean_input['policy_shipping']      = isset( $posted['policy_shipping'] ) ? sanitize_text_field( $posted['policy_shipping'] ) : '';
			$clean_input['policy_returns']       = isset( $posted['policy_returns'] ) ? sanitize_text_field( $posted['policy_returns'] ) : '';
		}

		$sanitized = JACD_Settings::sanitize_settings( $clean_input );
		update_option( JACD_Settings::OPTION_KEY, $sanitized, false );
		JACD_Llms_Txt::flush_cache();

		$this->set_flash_notice(
			__( 'JACD settings saved and llms.txt cache refreshed.', 'jintao-ai-catalog-discovery' ),
			'success'
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'general',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle 1-click Flush Cache action.
	 *
	 * @return void
	 */
	public function handle_flush_cache() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to flush the JACD cache.', 'jintao-ai-catalog-discovery' ), 403 );
		}

		check_admin_referer( 'jacd_flush_cache', 'jacd_flush_nonce' );

		JACD_Llms_Txt::flush_cache();

		$this->set_flash_notice(
			__( 'Cached /llms.txt and /llms-full.txt files have been flushed and will regenerate on next request.', 'jintao-ai-catalog-discovery' ),
			'success'
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'general',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle Reset AI Agent Visit Counter action.
	 *
	 * @return void
	 */
	public function handle_reset_stats() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to reset JACD statistics.', 'jintao-ai-catalog-discovery' ), 403 );
		}

		check_admin_referer( 'jacd_reset_stats', 'jacd_reset_stats_nonce' );

		JACD_Settings::reset_stats();

		$this->set_flash_notice(
			__( 'AI agent visibility counters have been reset.', 'jintao-ai-catalog-discovery' ),
			'success'
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'visibility',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Resolve current admin tab against a strict allowlist.
	 *
	 * @return string
	 */
	protected function get_current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab navigation validated against strict allowlist.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$allowed   = array( 'general', 'visibility' );

		return in_array( $requested, $allowed, true ) ? $requested : 'general';
	}

	/**
	 * Render the JACD admin settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'jintao-ai-catalog-discovery' ), 403 );
		}

		$current_tab = $this->get_current_tab();
		$tabs        = array(
			'general'    => __( 'General & llms.txt', 'jintao-ai-catalog-discovery' ),
			'visibility' => __( 'AI Agent Visibility', 'jintao-ai-catalog-discovery' ),
		);

		$notice_key = 'jacd_admin_notice_' . absint( get_current_user_id() );
		$notice     = get_transient( $notice_key );
		if ( is_array( $notice ) ) {
			delete_transient( $notice_key );
		}

		$base_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap jacd-wrap">
			<div class="jacd-header">
				<div>
					<h1><?php esc_html_e( 'Jintao AI Catalog Discovery for WooCommerce', 'jintao-ai-catalog-discovery' ); ?></h1>
					<p class="jacd-subtitle">
						<?php esc_html_e( 'Expose your published WooCommerce catalog cleanly to AI shopping agents via /llms.txt, browser WebMCP tools, WordPress Abilities API, and read-only JSON endpoints.', 'jintao-ai-catalog-discovery' ); ?>
					</p>
				</div>
				<div class="jacd-version-pill">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: Plugin version number. */
							__( 'v%s · Free', 'jintao-ai-catalog-discovery' ),
							JACD_VERSION
						)
					);
					?>
				</div>
			</div>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper jacd-tabs" aria-label="<?php esc_attr_e( 'JACD Settings Tabs', 'jintao-ai-catalog-discovery' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a
						href="<?php echo esc_url( add_query_arg( 'tab', $slug, $base_url ) ); ?>"
						class="nav-tab <?php echo esc_attr( ( $current_tab === $slug ) ? 'nav-tab-active' : '' ); ?>"
					>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="jacd-tab-panel">
				<?php
				if ( 'visibility' === $current_tab ) {
					$this->render_visibility_tab();
				} else {
					$this->render_general_tab();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Tab 1: General & llms.txt settings + live preview + 1-click Flush Cache.
	 *
	 * @return void
	 */
	protected function render_general_tab() {
		$settings       = JACD_Settings::get_all();
		$llms_url       = JACD_Llms_Txt::get_endpoint_url( false );
		$llms_full_url  = JACD_Llms_Txt::get_endpoint_url( true );
		$rest_info_url  = rest_url( JACD_Rest_Api::REST_NAMESPACE . '/store-info' );
		$summary_cached = JACD_Llms_Txt::is_cached( false );
		$abilities_ok   = function_exists( 'wp_register_ability' );
		$preview_text   = $this->llms_txt->get_markdown( false );

		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $categories ) || ! is_array( $categories ) ) {
			$categories = array();
		}

		$excluded_ids = is_array( $settings['excluded_categories'] ) ? array_map( 'absint', $settings['excluded_categories'] ) : array();
		?>
		<div class="jacd-status-card">
			<div class="jacd-status-grid">
				<div class="jacd-status-item">
					<span class="jacd-status-label"><?php esc_html_e( '/llms.txt Endpoint', 'jintao-ai-catalog-discovery' ); ?></span>
					<span class="jacd-badge <?php echo esc_attr( ! empty( $settings['enable_llms_txt'] ) ? 'jacd-badge-ok' : 'jacd-badge-muted' ); ?>">
						<?php echo ! empty( $settings['enable_llms_txt'] ) ? esc_html__( 'Active', 'jintao-ai-catalog-discovery' ) : esc_html__( 'Disabled', 'jintao-ai-catalog-discovery' ); ?>
					</span>
					<?php if ( ! empty( $settings['enable_llms_txt'] ) ) : ?>
						<a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener noreferrer" class="jacd-inline-link">
							<?php esc_html_e( 'Open /llms.txt', 'jintao-ai-catalog-discovery' ); ?>
						</a>
					<?php endif; ?>
				</div>

				<div class="jacd-status-item">
					<span class="jacd-status-label"><?php esc_html_e( '/llms-full.txt Endpoint', 'jintao-ai-catalog-discovery' ); ?></span>
					<span class="jacd-badge <?php echo esc_attr( ! empty( $settings['enable_llms_full_txt'] ) ? 'jacd-badge-ok' : 'jacd-badge-muted' ); ?>">
						<?php echo ! empty( $settings['enable_llms_full_txt'] ) ? esc_html__( 'Active', 'jintao-ai-catalog-discovery' ) : esc_html__( 'Disabled', 'jintao-ai-catalog-discovery' ); ?>
					</span>
					<?php if ( ! empty( $settings['enable_llms_full_txt'] ) ) : ?>
						<a href="<?php echo esc_url( $llms_full_url ); ?>" target="_blank" rel="noopener noreferrer" class="jacd-inline-link">
							<?php esc_html_e( 'Open /llms-full.txt', 'jintao-ai-catalog-discovery' ); ?>
						</a>
					<?php endif; ?>
				</div>

				<div class="jacd-status-item">
					<span class="jacd-status-label"><?php esc_html_e( 'WebMCP & REST API', 'jintao-ai-catalog-discovery' ); ?></span>
					<span class="jacd-badge <?php echo esc_attr( ( ! empty( $settings['enable_webmcp'] ) && ! empty( $settings['enable_rest_api'] ) ) ? 'jacd-badge-ok' : 'jacd-badge-muted' ); ?>">
						<?php echo ( ! empty( $settings['enable_webmcp'] ) && ! empty( $settings['enable_rest_api'] ) ) ? esc_html__( 'Active', 'jintao-ai-catalog-discovery' ) : esc_html__( 'Partial / Off', 'jintao-ai-catalog-discovery' ); ?>
					</span>
					<?php if ( ! empty( $settings['enable_rest_api'] ) ) : ?>
						<a href="<?php echo esc_url( $rest_info_url ); ?>" target="_blank" rel="noopener noreferrer" class="jacd-inline-link">
							<?php esc_html_e( 'Inspect JSON', 'jintao-ai-catalog-discovery' ); ?>
						</a>
					<?php endif; ?>
				</div>

				<div class="jacd-status-item">
					<span class="jacd-status-label"><?php esc_html_e( 'WP Abilities API', 'jintao-ai-catalog-discovery' ); ?></span>
					<span class="jacd-badge <?php echo esc_attr( $abilities_ok ? 'jacd-badge-ok' : 'jacd-badge-info' ); ?>">
						<?php echo $abilities_ok ? esc_html__( 'Registered', 'jintao-ai-catalog-discovery' ) : esc_html__( 'Ready (WP 6.9+)', 'jintao-ai-catalog-discovery' ); ?>
					</span>
					<span class="jacd-meta-hint">
						<?php echo $summary_cached ? esc_html__( 'Cache: Warm', 'jintao-ai-catalog-discovery' ) : esc_html__( 'Cache: Pending', 'jintao-ai-catalog-discovery' ); ?>
					</span>
				</div>
			</div>

			<div class="jacd-status-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="jacd_flush_cache" />
					<?php wp_nonce_field( 'jacd_flush_cache', 'jacd_flush_nonce' ); ?>
					<button type="submit" class="button button-secondary">
						<?php esc_html_e( 'Flush llms.txt Cache', 'jintao-ai-catalog-discovery' ); ?>
					</button>
				</form>
			</div>
		</div>

		<div class="jacd-layout-two-col">
			<div class="jacd-card">
				<h2><?php esc_html_e( 'Catalog & AI Discovery Settings', 'jintao-ai-catalog-discovery' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="jacd_save_settings" />
					<?php wp_nonce_field( 'jacd_save_settings', 'jacd_settings_nonce' ); ?>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'AI Discovery Endpoints', 'jintao-ai-catalog-discovery' ); ?></th>
								<td>
									<fieldset>
										<label class="jacd-checkbox-row">
											<input type="checkbox" name="jacd[enable_llms_txt]" value="1" <?php checked( ! empty( $settings['enable_llms_txt'] ) ); ?> />
											<span><?php esc_html_e( 'Enable dynamic /llms.txt summary catalog', 'jintao-ai-catalog-discovery' ); ?></span>
										</label>
										<label class="jacd-checkbox-row">
											<input type="checkbox" name="jacd[enable_llms_full_txt]" value="1" <?php checked( ! empty( $settings['enable_llms_full_txt'] ) ); ?> />
											<span><?php esc_html_e( 'Enable extended /llms-full.txt product specifications', 'jintao-ai-catalog-discovery' ); ?></span>
										</label>
										<label class="jacd-checkbox-row">
											<input type="checkbox" name="jacd[enable_webmcp]" value="1" <?php checked( ! empty( $settings['enable_webmcp'] ) ); ?> />
											<span><?php esc_html_e( 'Enable lightweight browser WebMCP frontend bridge (deferred vanilla JS, zero jQuery)', 'jintao-ai-catalog-discovery' ); ?></span>
										</label>
										<label class="jacd-checkbox-row">
											<input type="checkbox" name="jacd[enable_rest_api]" value="1" <?php checked( ! empty( $settings['enable_rest_api'] ) ); ?> />
											<span><?php esc_html_e( 'Enable read-only public REST endpoints (jacd/v1)', 'jintao-ai-catalog-discovery' ); ?></span>
										</label>
										<label class="jacd-checkbox-row">
											<input type="checkbox" name="jacd[enable_bot_tracking]" value="1" <?php checked( ! empty( $settings['enable_bot_tracking'] ) ); ?> />
											<span><?php esc_html_e( 'Enable privacy-friendly AI agent visit counter (no IPs or PII stored)', 'jintao-ai-catalog-discovery' ); ?></span>
										</label>
									</fieldset>
								</td>
							</tr>

							<tr>
								<th scope="row">
									<label for="jacd-max-products"><?php esc_html_e( 'Max Products in llms.txt', 'jintao-ai-catalog-discovery' ); ?></label>
								</th>
								<td>
									<input
										id="jacd-max-products"
										type="number"
										name="jacd[max_products]"
										min="10"
										max="10000"
										step="10"
										value="<?php echo esc_attr( (string) absint( $settings['max_products'] ) ); ?>"
										class="small-text"
									/>
									<p class="description">
										<?php esc_html_e( 'Published, catalog-visible products included in /llms.txt and /llms-full.txt (10–10000).', 'jintao-ai-catalog-discovery' ); ?>
									</p>
								</td>
							</tr>

							<tr>
								<th scope="row">
									<label for="jacd-cache-ttl"><?php esc_html_e( 'Cache Lifetime (seconds)', 'jintao-ai-catalog-discovery' ); ?></label>
								</th>
								<td>
									<input
										id="jacd-cache-ttl"
										type="number"
										name="jacd[cache_ttl]"
										min="300"
										max="86400"
										step="60"
										value="<?php echo esc_attr( (string) absint( $settings['cache_ttl'] ) ); ?>"
										class="small-text"
									/>
									<p class="description">
										<?php esc_html_e( 'Cache automatically invalidates whenever a WooCommerce product or stock status is updated.', 'jintao-ai-catalog-discovery' ); ?>
									</p>
								</td>
							</tr>

							<tr>
								<th scope="row"><?php esc_html_e( 'Exclude Product Categories', 'jintao-ai-catalog-discovery' ); ?></th>
								<td>
									<?php if ( empty( $categories ) ) : ?>
										<p class="description"><?php esc_html_e( 'No WooCommerce product categories found yet.', 'jintao-ai-catalog-discovery' ); ?></p>
									<?php else : ?>
										<div class="jacd-category-box">
											<?php foreach ( $categories as $term ) : ?>
												<label class="jacd-checkbox-row">
													<input
														type="checkbox"
														name="jacd[excluded_categories][]"
														value="<?php echo esc_attr( (string) absint( $term->term_id ) ); ?>"
														<?php checked( in_array( absint( $term->term_id ), $excluded_ids, true ) ); ?>
													/>
													<span>
														<?php
														echo esc_html(
															sprintf(
																/* translators: 1: Category name, 2: Product count. */
																__( '%1$s (%2$d)', 'jintao-ai-catalog-discovery' ),
																$term->name,
																absint( $term->count )
															)
														);
														?>
													</span>
												</label>
											<?php endforeach; ?>
										</div>
										<p class="description">
											<?php esc_html_e( 'Selected categories are excluded from /llms.txt, /llms-full.txt, and jacd/v1 REST responses.', 'jintao-ai-catalog-discovery' ); ?>
										</p>
									<?php endif; ?>
								</td>
							</tr>

							<tr>
								<th scope="row">
									<label for="jacd-store-summary"><?php esc_html_e( 'Store Summary for AI Agents', 'jintao-ai-catalog-discovery' ); ?></label>
								</th>
								<td>
									<textarea id="jacd-store-summary" name="jacd[store_summary]" rows="3" class="large-text"><?php echo esc_textarea( (string) $settings['store_summary'] ); ?></textarea>
									<p class="description">
										<?php esc_html_e( 'Optional concise summary describing what your store sells. Falls back to your WordPress tagline.', 'jintao-ai-catalog-discovery' ); ?>
									</p>
								</td>
							</tr>

							<tr>
								<th scope="row">
									<label for="jacd-policy-shipping"><?php esc_html_e( 'Shipping Policy Note or URL', 'jintao-ai-catalog-discovery' ); ?></label>
								</th>
								<td>
									<input
										id="jacd-policy-shipping"
										type="text"
										name="jacd[policy_shipping]"
										value="<?php echo esc_attr( (string) $settings['policy_shipping'] ); ?>"
										class="regular-text"
										placeholder="<?php esc_attr_e( 'e.g. Free US shipping over $50 · Ships within 2 business days', 'jintao-ai-catalog-discovery' ); ?>"
									/>
								</td>
							</tr>

							<tr>
								<th scope="row">
									<label for="jacd-policy-returns"><?php esc_html_e( 'Returns Policy Note or URL', 'jintao-ai-catalog-discovery' ); ?></label>
								</th>
								<td>
									<input
										id="jacd-policy-returns"
										type="text"
										name="jacd[policy_returns]"
										value="<?php echo esc_attr( (string) $settings['policy_returns'] ); ?>"
										class="regular-text"
										placeholder="<?php esc_attr_e( 'e.g. 30-day hassle-free returns on unworn items', 'jintao-ai-catalog-discovery' ); ?>"
									/>
								</td>
							</tr>
						</tbody>
					</table>

					<?php submit_button( __( 'Save Settings & Refresh Cache', 'jintao-ai-catalog-discovery' ) ); ?>
				</form>
			</div>

			<div class="jacd-card jacd-preview-card">
				<div class="jacd-card-header-row">
					<h2><?php esc_html_e( 'Live /llms.txt Preview', 'jintao-ai-catalog-discovery' ); ?></h2>
					<span class="jacd-meta-hint">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: Character count of generated llms.txt. */
								__( '%s chars', 'jintao-ai-catalog-discovery' ),
								number_format_i18n( strlen( $preview_text ) )
							)
						);
						?>
					</span>
				</div>
				<p class="description">
					<?php esc_html_e( 'Exact plain-text Markdown currently served to AI shopping agents at your /llms.txt endpoint.', 'jintao-ai-catalog-discovery' ); ?>
				</p>
				<textarea
					class="jacd-preview-textarea"
					readonly="readonly"
					rows="24"
					aria-label="<?php esc_attr_e( 'Generated llms.txt preview', 'jintao-ai-catalog-discovery' ); ?>"
				><?php echo esc_textarea( $preview_text ); ?></textarea>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Tab 2: Privacy-friendly AI Agent Visibility dashboard.
	 *
	 * @return void
	 */
	protected function render_visibility_tab() {
		$stats        = JACD_Settings::get_stats();
		$known_agents = JACD_Settings::get_known_agents();
		$tracking_on  = (bool) JACD_Settings::get( 'enable_bot_tracking', true );

		$llms_hits = absint( $stats['surfaces']['llms_txt'] ) + absint( $stats['surfaces']['llms_full_txt'] );
		$rest_hits = absint( $stats['surfaces']['rest_api'] );
		$mcp_hits  = absint( $stats['surfaces']['webmcp'] );
		?>
		<div class="jacd-card">
			<div class="jacd-card-header-row">
				<div>
					<h2><?php esc_html_e( 'AI Agent Visibility Summary', 'jintao-ai-catalog-discovery' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Lightweight aggregate counter for recognized AI crawler user-agents and browser WebMCP requests. Zero IP addresses, cookies, or personal data are stored.', 'jintao-ai-catalog-discovery' ); ?>
					</p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="jacd_reset_stats" />
					<?php wp_nonce_field( 'jacd_reset_stats', 'jacd_reset_stats_nonce' ); ?>
					<button type="submit" class="button button-secondary">
						<?php esc_html_e( 'Reset Counters', 'jintao-ai-catalog-discovery' ); ?>
					</button>
				</form>
			</div>

			<?php if ( ! $tracking_on ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'AI agent visit counting is currently disabled in General & llms.txt settings.', 'jintao-ai-catalog-discovery' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="jacd-kpi-grid">
				<div class="jacd-kpi-box">
					<span class="jacd-kpi-label"><?php esc_html_e( 'Total AI Agent Hits', 'jintao-ai-catalog-discovery' ); ?></span>
					<strong class="jacd-kpi-value"><?php echo esc_html( number_format_i18n( absint( $stats['total'] ) ) ); ?></strong>
				</div>
				<div class="jacd-kpi-box">
					<span class="jacd-kpi-label"><?php esc_html_e( 'llms.txt & llms-full.txt', 'jintao-ai-catalog-discovery' ); ?></span>
					<strong class="jacd-kpi-value"><?php echo esc_html( number_format_i18n( $llms_hits ) ); ?></strong>
				</div>
				<div class="jacd-kpi-box">
					<span class="jacd-kpi-label"><?php esc_html_e( 'Browser WebMCP Calls', 'jintao-ai-catalog-discovery' ); ?></span>
					<strong class="jacd-kpi-value"><?php echo esc_html( number_format_i18n( $mcp_hits ) ); ?></strong>
				</div>
				<div class="jacd-kpi-box">
					<span class="jacd-kpi-label"><?php esc_html_e( 'REST API Queries', 'jintao-ai-catalog-discovery' ); ?></span>
					<strong class="jacd-kpi-value"><?php echo esc_html( number_format_i18n( $rest_hits ) ); ?></strong>
				</div>
			</div>

			<p class="jacd-last-seen">
				<strong><?php esc_html_e( 'Last Detected AI Activity:', 'jintao-ai-catalog-discovery' ); ?></strong>
				<?php
				if ( ! empty( $stats['last_seen'] ) ) {
					echo esc_html( (string) $stats['last_seen'] );
				} else {
					esc_html_e( 'No AI crawler or WebMCP activity recorded yet.', 'jintao-ai-catalog-discovery' );
				}
				?>
			</p>

			<h3><?php esc_html_e( 'Breakdown by Recognized AI Agent', 'jintao-ai-catalog-discovery' ); ?></h3>
			<table class="widefat striped jacd-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'AI Agent / Crawler', 'jintao-ai-catalog-discovery' ); ?></th>
						<th><?php esc_html_e( 'Identifier', 'jintao-ai-catalog-discovery' ); ?></th>
						<th><?php esc_html_e( 'Recorded Hits', 'jintao-ai-catalog-discovery' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $known_agents as $slug => $meta ) : ?>
						<?php $count = isset( $stats['agents'][ $slug ] ) ? absint( $stats['agents'][ $slug ] ) : 0; ?>
						<tr>
							<td><strong><?php echo esc_html( $meta['label'] ); ?></strong></td>
							<td><code><?php echo esc_html( $slug ); ?></code></td>
							<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( ! empty( $stats['daily'] ) ) : ?>
				<h3><?php esc_html_e( 'Recent Daily Activity (UTC)', 'jintao-ai-catalog-discovery' ); ?></h3>
				<?php
				$daily_slice = array_slice( $stats['daily'], -7, 7, true );
				$max_daily   = max( 1, max( array_map( 'absint', $daily_slice ) ) );
				?>
				<table class="widefat striped jacd-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date (UTC)', 'jintao-ai-catalog-discovery' ); ?></th>
							<th><?php esc_html_e( 'Hits', 'jintao-ai-catalog-discovery' ); ?></th>
							<th><?php esc_html_e( 'Relative Volume', 'jintao-ai-catalog-discovery' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_reverse( $daily_slice, true ) as $day => $day_count ) : ?>
							<?php $pct = min( 100, (int) round( ( absint( $day_count ) / $max_daily ) * 100 ) ); ?>
							<tr>
								<td><?php echo esc_html( (string) $day ); ?></td>
								<td><?php echo esc_html( number_format_i18n( absint( $day_count ) ) ); ?></td>
								<td>
									<div class="jacd-bar-track">
										<div class="jacd-bar-fill" style="width: <?php echo esc_attr( (string) $pct ); ?>%;"></div>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

}
