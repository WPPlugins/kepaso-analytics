<?php
/**
 * WordPress Admin Interface for Kepaso Analytics.
 *
 * Provides five screens: Dashboard, Placements, Telegram, Reports, and Settings.
 * All form actions enforce manage_options capability and WordPress nonces.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Kepaso_Admin
 */
class Kepaso_Admin {

	/**
	 * Register admin menus, assets, and form handlers.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'admin_post_kepaso_save_placement', array( __CLASS__, 'handle_save_placement' ) );
		add_action( 'admin_post_kepaso_replace_creative', array( __CLASS__, 'handle_replace_creative' ) );
		add_action( 'admin_post_kepaso_save_telegram', array( __CLASS__, 'handle_save_telegram' ) );
		add_action( 'admin_post_kepaso_toggle_status', array( __CLASS__, 'handle_toggle_status' ) );
		add_action( 'admin_post_kepaso_delete_placement', array( __CLASS__, 'handle_delete_placement' ) );
		add_action( 'admin_post_kepaso_save_settings', array( __CLASS__, 'handle_save_settings' ) );
	}

	/**
	 * Register top-level menu and submenus.
	 */
	public static function register_menus() {
		add_menu_page(
			__( 'Kepaso Analytics', 'kepaso-analytics' ),
			__( 'Kepaso Analytics', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-analytics',
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-chart-area',
			26
		);

		add_submenu_page(
			'kepaso-analytics',
			__( 'Dashboard', 'kepaso-analytics' ),
			__( 'Dashboard', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-analytics',
			array( __CLASS__, 'render_dashboard_page' )
		);

		add_submenu_page(
			'kepaso-analytics',
			__( 'Web Placements', 'kepaso-analytics' ),
			__( 'Placements', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-placements',
			array( __CLASS__, 'render_placements_page' )
		);

		add_submenu_page(
			'kepaso-analytics',
			__( 'Telegram Links', 'kepaso-analytics' ),
			__( 'Telegram', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-telegram',
			array( __CLASS__, 'render_telegram_page' )
		);

		add_submenu_page(
			'kepaso-analytics',
			__( 'CSV Reports', 'kepaso-analytics' ),
			__( 'Reports', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-reports',
			array( __CLASS__, 'render_reports_page' )
		);

		add_submenu_page(
			'kepaso-analytics',
			__( 'Settings', 'kepaso-analytics' ),
			__( 'Settings', 'kepaso-analytics' ),
			'manage_options',
			'kepaso-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue styles and scripts strictly on Kepaso Analytics admin pages.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'kepaso' ) ) {
			return;
		}

		wp_enqueue_style(
			'kepaso-admin',
			KEPASO_PLUGIN_URL . 'assets/css/kepaso-admin.css',
			array(),
			KEPASO_VERSION
		);

		$is_dashboard  = ( 'toplevel_page_kepaso-analytics' === $hook_suffix );
		$is_placements = ( false !== strpos( (string) $hook_suffix, 'kepaso-placements' ) );

		if ( $is_placements ) {
			wp_enqueue_media();
		}

		$deps = array();
		if ( $is_dashboard ) {
			wp_enqueue_script(
				'kepaso-world-map',
				KEPASO_PLUGIN_URL . 'assets/js/kepaso-world-map.js',
				array(),
				KEPASO_VERSION,
				true
			);
			$deps[] = 'kepaso-world-map';
		}

		wp_enqueue_script(
			'kepaso-admin',
			KEPASO_PLUGIN_URL . 'assets/js/kepaso-admin.js',
			$deps,
			KEPASO_VERSION,
			true
		);

		$prefs = get_user_meta( get_current_user_id(), 'kepaso_chart_prefs', true );
		if ( ! is_array( $prefs ) ) {
			$prefs = array(
				'chart_style' => 'bar',
				'chart_mode'  => 'timeline',
			);
		}

		$config = array(
			'restUrl'     => esc_url_raw( rest_url( 'kepaso/v1/' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'isDashboard' => $is_dashboard,
			'prefs'       => array(
				'chart_style' => isset( $prefs['chart_style'] ) ? sanitize_key( (string) $prefs['chart_style'] ) : 'bar',
				'chart_mode'  => isset( $prefs['chart_mode'] ) ? sanitize_key( (string) $prefs['chart_mode'] ) : 'timeline',
			),
			'i18n'        => array(
				'copied'       => __( 'Copied!', 'kepaso-analytics' ),
				'copy'         => __( 'Copy', 'kepaso-analytics' ),
				'selectBanner' => __( 'Select Banner Image', 'kepaso-analytics' ),
				'useImage'     => __( 'Use This Image', 'kepaso-analytics' ),
				'noData'       => __( 'No data recorded in this date window yet.', 'kepaso-analytics' ),
				'impressions'  => __( 'Page Impressions', 'kepaso-analytics' ),
				'viewable'     => __( 'Verified Views', 'kepaso-analytics' ),
				'clicks'       => __( 'Valid Clicks', 'kepaso-analytics' ),
			),
		);

		if ( $is_dashboard ) {
			$config['initialData'] = Kepaso_DB::get_analytics( 0, '7d' );
		}

		wp_localize_script( 'kepaso-admin', 'kepasoAdmin', $config );
	}

	/**
	 * Render status notice banner from query string feedback code.
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code after POST redirect.
		$notice = isset( $_GET['kp_notice'] ) ? sanitize_key( wp_unslash( $_GET['kp_notice'] ) ) : '';
		if ( '' === $notice ) {
			return;
		}

		$messages = array(
			'placement_created' => array( 'success', __( 'Web placement created. Copy the 2-line embed snippet below to start tracking.', 'kepaso-analytics' ) ),
			'creative_updated'  => array( 'success', __( 'Active banner creative updated live.', 'kepaso-analytics' ) ),
			'telegram_created'  => array( 'success', __( 'Telegram tracked click link created.', 'kepaso-analytics' ) ),
			'status_updated'    => array( 'success', __( 'Placement status updated.', 'kepaso-analytics' ) ),
			'placement_deleted' => array( 'success', __( 'Placement and associated records deleted.', 'kepaso-analytics' ) ),
			'settings_saved'    => array( 'success', __( 'Settings saved.', 'kepaso-analytics' ) ),
			'error_input'       => array( 'error', __( 'Please complete all required fields with valid http/https URLs.', 'kepaso-analytics' ) ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		$type = $messages[ $notice ][0];
		$text = $messages[ $notice ][1];
		echo '<div class="kp-notice kp-notice-' . esc_attr( $type ) . '">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Render shared top header bar across all five screens.
	 *
	 * @param string $title    Page title.
	 * @param string $subtitle Page subtitle.
	 */
	private static function render_header( $title, $subtitle ) {
		echo '<div class="kp-header">';
		echo '<div>';
		echo '<span class="kp-eyebrow">' . esc_html__( 'Kepaso Analytics', 'kepaso-analytics' ) . '</span>';
		echo '<h1 class="kp-title">' . esc_html( $title ) . '</h1>';
		echo '<p class="kp-subtitle">' . esc_html( $subtitle ) . '</p>';
		echo '</div>';
		echo '<div class="kp-header-meta">';
		echo '<span class="kp-badge">' . esc_html__( 'Cookieless & Local-Only', 'kepaso-analytics' ) . '</span>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Screen 1: Analytics Dashboard.
	 */
	public static function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$placements  = Kepaso_DB::get_placements();
		$today_ymd   = gmdate( 'Y-m-d' );
		$default_s   = gmdate( 'Y-m-d', strtotime( '-29 days UTC' ) );
		?>
		<div class="wrap kp-wrap">
			<?php self::render_header( __( 'Analytics Dashboard', 'kepaso-analytics' ), __( 'Real-time MRC viewability verification, Telegram clicks, device groups, and country reach across your full history.', 'kepaso-analytics' ) ); ?>

			<div class="kp-toolbar">
				<div class="kp-toolbar-group">
					<label for="kp-filter-placement" class="kp-label-inline"><?php esc_html_e( 'Placement:', 'kepaso-analytics' ); ?></label>
					<select id="kp-filter-placement" class="kp-select">
						<option value="0"><?php esc_html_e( 'All Placements (Web & Telegram)', 'kepaso-analytics' ); ?></option>
						<?php foreach ( $placements as $p ) : ?>
							<option value="<?php echo esc_attr( (string) $p->id ); ?>">
								<?php echo esc_html( $p->title . ' (' . strtoupper( (string) $p->channel ) . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="kp-toolbar-group kp-range-controls">
					<div class="kp-segmented" role="group" aria-label="<?php esc_attr_e( 'Date Range', 'kepaso-analytics' ); ?>">
						<button type="button" class="kp-seg-btn is-active" data-kp-range="7d"><?php esc_html_e( '7D', 'kepaso-analytics' ); ?></button>
						<button type="button" class="kp-seg-btn" data-kp-range="14d"><?php esc_html_e( '14D', 'kepaso-analytics' ); ?></button>
						<button type="button" class="kp-seg-btn" data-kp-range="30d"><?php esc_html_e( '30D', 'kepaso-analytics' ); ?></button>
						<button type="button" class="kp-seg-btn" data-kp-range="90d"><?php esc_html_e( '90D', 'kepaso-analytics' ); ?></button>
						<button type="button" class="kp-seg-btn" data-kp-range="365d"><?php esc_html_e( '365D', 'kepaso-analytics' ); ?></button>
						<button type="button" class="kp-seg-btn" data-kp-range="all"><?php esc_html_e( 'All', 'kepaso-analytics' ); ?></button>
					</div>
					<div class="kp-custom-dates">
						<input type="date" id="kp-start-date" class="kp-date-input" value="<?php echo esc_attr( $default_s ); ?>" aria-label="<?php esc_attr_e( 'Start Date', 'kepaso-analytics' ); ?>" />
						<span class="kp-small"><?php esc_html_e( 'to', 'kepaso-analytics' ); ?></span>
						<input type="date" id="kp-end-date" class="kp-date-input" value="<?php echo esc_attr( $today_ymd ); ?>" aria-label="<?php esc_attr_e( 'End Date', 'kepaso-analytics' ); ?>" />
						<button type="button" id="kp-apply-dates" class="button"><?php esc_html_e( 'Apply', 'kepaso-analytics' ); ?></button>
					</div>
				</div>
			</div>

			<div class="kp-kpi-grid" id="kp-kpi-grid">
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Page Impressions', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="loads">0</strong></div>
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Unique Visitors', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="unique_views">0</strong><span class="kp-kpi-sub" data-kpi="frequency">0x freq</span></div>
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Verified Views (MRC)', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="viewable_views">0</strong><span class="kp-kpi-sub" data-kpi="viewability_pct">0% viewability</span></div>
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Valid Clicks', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="valid_clicks">0</strong><span class="kp-kpi-sub" data-kpi="vctr_pct">0% vCTR</span></div>
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Avg Time-in-View', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="avg_view_sec">0s</strong></div>
				<div class="kp-kpi-card"><span class="kp-kpi-label"><?php esc_html_e( 'Filtered Bots', 'kepaso-analytics' ); ?></span><strong class="kp-kpi-val" data-kpi="bot_views">0</strong></div>
			</div>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Performance Trend', 'kepaso-analytics' ); ?></h2>
					<div class="kp-chart-controls">
						<div class="kp-segmented" role="group">
							<button type="button" class="kp-seg-btn" data-kp-mode="timeline"><?php esc_html_e( 'Timeline', 'kepaso-analytics' ); ?></button>
							<button type="button" class="kp-seg-btn" data-kp-mode="hourly"><?php esc_html_e( '24h Peak', 'kepaso-analytics' ); ?></button>
						</div>
						<div class="kp-segmented" role="group">
							<button type="button" class="kp-seg-btn" data-kp-style="bar"><?php esc_html_e( 'Bar', 'kepaso-analytics' ); ?></button>
							<button type="button" class="kp-seg-btn" data-kp-style="line"><?php esc_html_e( 'Line', 'kepaso-analytics' ); ?></button>
							<button type="button" class="kp-seg-btn" data-kp-style="area"><?php esc_html_e( 'Area', 'kepaso-analytics' ); ?></button>
						</div>
					</div>
				</div>
				<div id="kp-trend-chart" class="kp-chart-box"></div>
				<div class="kp-legend">
					<span><i class="kp-dot kp-dot-navy"></i><?php esc_html_e( 'Page Impressions', 'kepaso-analytics' ); ?></span>
					<span><i class="kp-dot kp-dot-sky"></i><?php esc_html_e( 'Verified Views (MRC)', 'kepaso-analytics' ); ?></span>
					<span><i class="kp-dot kp-dot-green"></i><?php esc_html_e( 'Valid Clicks', 'kepaso-analytics' ); ?></span>
				</div>
			</div>

			<div class="kp-grid-2">
				<div class="kp-card">
					<div class="kp-card-head">
						<h2><?php esc_html_e( 'Geographic Coverage (176-Country Map)', 'kepaso-analytics' ); ?></h2>
					</div>
					<div id="kp-world-map" class="kp-map-container"></div>
					<p class="kp-muted-note"><?php esc_html_e( 'Reads local server country headers (such as Cloudflare HTTP_CF_IPCOUNTRY or GEOIP_COUNTRY_CODE) with zero external API requests.', 'kepaso-analytics' ); ?></p>
				</div>

				<div class="kp-card">
					<div class="kp-card-head">
						<h2><?php esc_html_e( 'Campaign Insights', 'kepaso-analytics' ); ?></h2>
					</div>
					<ul id="kp-insights-list" class="kp-insights"></ul>

					<h3 class="kp-subhead"><?php esc_html_e( 'Device Category', 'kepaso-analytics' ); ?></h3>
					<div id="kp-devices-bars" class="kp-bars"></div>

					<h3 class="kp-subhead"><?php esc_html_e( 'Operating System Group', 'kepaso-analytics' ); ?></h3>
					<div id="kp-os-bars" class="kp-bars"></div>
				</div>
			</div>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Top Canonical Referral URLs', 'kepaso-analytics' ); ?></h2>
				</div>
				<div id="kp-referrers-wrap"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Screen 2: Web Banner Placements.
	 */
	public static function render_placements_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$placements = Kepaso_DB::get_placements( 'web' );
		?>
		<div class="wrap kp-wrap">
			<?php self::render_header( __( 'Web Banner Placements', 'kepaso-analytics' ), __( 'Create unlimited banner placements, copy the 2-line universal embed snippet, and swap creatives live.', 'kepaso-analytics' ) ); ?>
			<?php self::render_notice(); ?>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Create New Web Placement', 'kepaso-analytics' ); ?></h2>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kp-form-grid">
					<input type="hidden" name="action" value="kepaso_save_placement" />
					<?php wp_nonce_field( 'kepaso_save_placement' ); ?>

					<div class="kp-field">
						<label for="kp-title"><?php esc_html_e( 'Placement Title *', 'kepaso-analytics' ); ?></label>
						<input type="text" id="kp-title" name="title" required placeholder="<?php esc_attr_e( 'e.g. Homepage Leaderboard', 'kepaso-analytics' ); ?>" />
					</div>

					<div class="kp-field">
						<label for="kp-campaign"><?php esc_html_e( 'Campaign Name', 'kepaso-analytics' ); ?></label>
						<input type="text" id="kp-campaign" name="campaign_name" placeholder="<?php esc_attr_e( 'e.g. Q1 Sponsor', 'kepaso-analytics' ); ?>" />
					</div>

					<div class="kp-field">
						<label for="kp-dest"><?php esc_html_e( 'Destination Click URL *', 'kepaso-analytics' ); ?></label>
						<input type="url" id="kp-dest" name="destination_url" required placeholder="https://example.com/offer" />
					</div>

					<div class="kp-field">
						<label for="kp-alt"><?php esc_html_e( 'Banner Alt Text', 'kepaso-analytics' ); ?></label>
						<input type="text" id="kp-alt" name="alt_text" placeholder="<?php esc_attr_e( 'Sponsor banner description', 'kepaso-analytics' ); ?>" />
					</div>

					<div class="kp-field">
						<label for="kp-desktop-url"><?php esc_html_e( 'Desktop Banner Image URL *', 'kepaso-analytics' ); ?></label>
						<div class="kp-input-action">
							<input type="url" id="kp-desktop-url" name="desktop_url" required placeholder="https://..." />
							<button type="button" class="button kp-media-pick" data-target="#kp-desktop-url"><?php esc_html_e( 'Media Library', 'kepaso-analytics' ); ?></button>
						</div>
					</div>

					<div class="kp-field">
						<label for="kp-mobile-url"><?php esc_html_e( 'Mobile Banner Image URL (Optional)', 'kepaso-analytics' ); ?></label>
						<div class="kp-input-action">
							<input type="url" id="kp-mobile-url" name="mobile_url" placeholder="https://..." />
							<button type="button" class="button kp-media-pick" data-target="#kp-mobile-url"><?php esc_html_e( 'Media Library', 'kepaso-analytics' ); ?></button>
						</div>
					</div>

					<div class="kp-field kp-field-full">
						<button type="submit" class="kp-btn kp-btn-primary"><?php esc_html_e( 'Create Placement', 'kepaso-analytics' ); ?></button>
					</div>
				</form>
			</div>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Your Web Placements', 'kepaso-analytics' ); ?></h2>
				</div>
				<?php if ( empty( $placements ) ) : ?>
					<p class="kp-muted-note"><?php esc_html_e( 'No web placements created yet.', 'kepaso-analytics' ); ?></p>
				<?php else : ?>
					<table class="kp-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Placement', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Status', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( '2-Line Universal Embed Code', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Swap Creative Live', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'kepaso-analytics' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $placements as $p ) : ?>
								<?php
								$slot_url = rest_url( 'kepaso/v1/slot/' . rawurlencode( (string) $p->slug ) );
								$embed    = '<div data-kepaso="' . esc_attr( (string) $p->slug ) . '"></div>' . "\n" . '<script async src="' . esc_url( $slot_url ) . '"></script>';
								$next_st  = ( 'active' === $p->status ) ? 'paused' : 'active';
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $p->title ); ?></strong>
										<?php if ( ! empty( $p->campaign_name ) ) : ?>
											<div class="kp-small"><?php echo esc_html( (string) $p->campaign_name ); ?></div>
										<?php endif; ?>
										<div class="kp-small"><code><?php echo esc_html( (string) $p->slug ); ?></code></div>
									</td>
									<td>
										<span class="kp-status kp-status-<?php echo esc_attr( (string) $p->status ); ?>">
											<?php echo esc_html( ucfirst( (string) $p->status ) ); ?>
										</span>
									</td>
									<td>
										<pre class="kp-code-block" id="kp-embed-<?php echo esc_attr( (string) $p->id ); ?>"><?php echo esc_html( $embed ); ?></pre>
										<button type="button" class="button button-small kp-copy-btn" data-copy-target="#kp-embed-<?php echo esc_attr( (string) $p->id ); ?>"><?php esc_html_e( 'Copy Embed', 'kepaso-analytics' ); ?></button>
									</td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kp-inline-swap">
											<input type="hidden" name="action" value="kepaso_replace_creative" />
											<input type="hidden" name="placement_id" value="<?php echo esc_attr( (string) $p->id ); ?>" />
											<?php wp_nonce_field( 'kepaso_replace_creative_' . (int) $p->id ); ?>
											<input type="url" name="desktop_url" value="<?php echo esc_attr( (string) $p->desktop_url ); ?>" required placeholder="<?php esc_attr_e( 'New Desktop URL', 'kepaso-analytics' ); ?>" />
											<input type="url" name="mobile_url" value="<?php echo esc_attr( (string) $p->mobile_url ); ?>" placeholder="<?php esc_attr_e( 'New Mobile URL (optional)', 'kepaso-analytics' ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Update Banner', 'kepaso-analytics' ); ?></button>
										</form>
									</td>
									<td class="kp-actions-col">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="kepaso_toggle_status" />
											<input type="hidden" name="placement_id" value="<?php echo esc_attr( (string) $p->id ); ?>" />
											<input type="hidden" name="status" value="<?php echo esc_attr( $next_st ); ?>" />
											<input type="hidden" name="redirect_page" value="kepaso-placements" />
											<?php wp_nonce_field( 'kepaso_toggle_status_' . (int) $p->id ); ?>
											<button type="submit" class="button button-small">
												<?php echo 'active' === $p->status ? esc_html__( 'Pause', 'kepaso-analytics' ) : esc_html__( 'Activate', 'kepaso-analytics' ); ?>
											</button>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this placement and all its recorded analytics?', 'kepaso-analytics' ) ); ?>');">
											<input type="hidden" name="action" value="kepaso_delete_placement" />
											<input type="hidden" name="placement_id" value="<?php echo esc_attr( (string) $p->id ); ?>" />
											<input type="hidden" name="redirect_page" value="kepaso-placements" />
											<?php wp_nonce_field( 'kepaso_delete_placement_' . (int) $p->id ); ?>
											<button type="submit" class="button button-small kp-btn-danger"><?php esc_html_e( 'Delete', 'kepaso-analytics' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Screen 3: Telegram Tracked Click Links.
	 */
	public static function render_telegram_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$links = Kepaso_DB::get_placements( 'telegram' );
		?>
		<div class="wrap kp-wrap">
			<?php self::render_header( __( 'Telegram Tracked Links', 'kepaso-analytics' ), __( 'Generate unlimited tracked redirect links for Telegram channel campaigns with automatic preview-bot filtering.', 'kepaso-analytics' ) ); ?>
			<?php self::render_notice(); ?>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Create Tracked Telegram Link', 'kepaso-analytics' ); ?></h2>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kp-form-grid">
					<input type="hidden" name="action" value="kepaso_save_telegram" />
					<?php wp_nonce_field( 'kepaso_save_telegram' ); ?>

					<div class="kp-field">
						<label for="kp-tg-title"><?php esc_html_e( 'Link Title *', 'kepaso-analytics' ); ?></label>
						<input type="text" id="kp-tg-title" name="title" required placeholder="<?php esc_attr_e( 'e.g. Friday Channel Promo', 'kepaso-analytics' ); ?>" />
					</div>

					<div class="kp-field">
						<label for="kp-tg-campaign"><?php esc_html_e( 'Channel / Campaign Label', 'kepaso-analytics' ); ?></label>
						<input type="text" id="kp-tg-campaign" name="campaign_name" placeholder="<?php esc_attr_e( 'e.g. @mychannel', 'kepaso-analytics' ); ?>" />
					</div>

					<div class="kp-field kp-field-full">
						<label for="kp-tg-dest"><?php esc_html_e( 'Destination URL *', 'kepaso-analytics' ); ?></label>
						<input type="url" id="kp-tg-dest" name="destination_url" required placeholder="https://example.com/landing-page" />
					</div>

					<div class="kp-field kp-field-full">
						<button type="submit" class="kp-btn kp-btn-primary"><?php esc_html_e( 'Generate Tracked Link', 'kepaso-analytics' ); ?></button>
					</div>
				</form>
			</div>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Active Telegram Links', 'kepaso-analytics' ); ?></h2>
				</div>
				<?php if ( empty( $links ) ) : ?>
					<p class="kp-muted-note"><?php esc_html_e( 'No Telegram tracked links created yet.', 'kepaso-analytics' ); ?></p>
				<?php else : ?>
					<table class="kp-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Title', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Status', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Tracked Share URL', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Destination', 'kepaso-analytics' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'kepaso-analytics' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $links as $link ) : ?>
								<?php
								$track_url = rest_url( 'kepaso/v1/k/' . rawurlencode( (string) $link->slug ) );
								$next_st   = ( 'active' === $link->status ) ? 'paused' : 'active';
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $link->title ); ?></strong>
										<?php if ( ! empty( $link->campaign_name ) ) : ?>
											<div class="kp-small"><?php echo esc_html( (string) $link->campaign_name ); ?></div>
										<?php endif; ?>
									</td>
									<td>
										<span class="kp-status kp-status-<?php echo esc_attr( (string) $link->status ); ?>">
											<?php echo esc_html( ucfirst( (string) $link->status ) ); ?>
										</span>
									</td>
									<td>
										<code id="kp-tg-url-<?php echo esc_attr( (string) $link->id ); ?>"><?php echo esc_html( $track_url ); ?></code>
										<button type="button" class="button button-small kp-copy-btn" data-copy-target="#kp-tg-url-<?php echo esc_attr( (string) $link->id ); ?>"><?php esc_html_e( 'Copy Link', 'kepaso-analytics' ); ?></button>
									</td>
									<td><a href="<?php echo esc_url( (string) $link->destination_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $link->destination_url ); ?></a></td>
									<td class="kp-actions-col">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="kepaso_toggle_status" />
											<input type="hidden" name="placement_id" value="<?php echo esc_attr( (string) $link->id ); ?>" />
											<input type="hidden" name="status" value="<?php echo esc_attr( $next_st ); ?>" />
											<input type="hidden" name="redirect_page" value="kepaso-telegram" />
											<?php wp_nonce_field( 'kepaso_toggle_status_' . (int) $link->id ); ?>
											<button type="submit" class="button button-small">
												<?php echo 'active' === $link->status ? esc_html__( 'Pause', 'kepaso-analytics' ) : esc_html__( 'Activate', 'kepaso-analytics' ); ?>
											</button>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this tracked link and all its analytics?', 'kepaso-analytics' ) ); ?>');">
											<input type="hidden" name="action" value="kepaso_delete_placement" />
											<input type="hidden" name="placement_id" value="<?php echo esc_attr( (string) $link->id ); ?>" />
											<input type="hidden" name="redirect_page" value="kepaso-telegram" />
											<?php wp_nonce_field( 'kepaso_delete_placement_' . (int) $link->id ); ?>
											<button type="submit" class="button button-small kp-btn-danger"><?php esc_html_e( 'Delete', 'kepaso-analytics' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Screen 4: CSV Reports.
	 */
	public static function render_reports_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$placements = Kepaso_DB::get_placements();
		$today_ymd  = gmdate( 'Y-m-d' );
		$default_s  = gmdate( 'Y-m-d', strtotime( '-29 days UTC' ) );
		?>
		<div class="wrap kp-wrap">
			<?php self::render_header( __( 'CSV Campaign Reports', 'kepaso-analytics' ), __( 'Download RFC-4180 CSV summaries and daily performance timelines for any preset window, All Time, or custom date range.', 'kepaso-analytics' ) ); ?>

			<div class="kp-card">
				<div class="kp-card-head">
					<h2><?php esc_html_e( 'Export Campaign CSV', 'kepaso-analytics' ); ?></h2>
				</div>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kp-form-grid">
					<input type="hidden" name="action" value="kepaso_export_csv" />
					<?php wp_nonce_field( 'kepaso_report_action', '_wpnonce', false ); ?>

					<div class="kp-field">
						<label for="kp-rep-placement"><?php esc_html_e( 'Placement Scope', 'kepaso-analytics' ); ?></label>
						<select id="kp-rep-placement" name="placement_id">
							<option value="0"><?php esc_html_e( 'All Placements', 'kepaso-analytics' ); ?></option>
							<?php foreach ( $placements as $p ) : ?>
								<option value="<?php echo esc_attr( (string) $p->id ); ?>"><?php echo esc_html( (string) $p->title ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="kp-field">
						<label for="kp-rep-range"><?php esc_html_e( 'Date Window', 'kepaso-analytics' ); ?></label>
						<select id="kp-rep-range" name="range">
							<option value="7d"><?php esc_html_e( 'Last 7 Days', 'kepaso-analytics' ); ?></option>
							<option value="14d"><?php esc_html_e( 'Last 14 Days', 'kepaso-analytics' ); ?></option>
							<option value="30d"><?php esc_html_e( 'Last 30 Days', 'kepaso-analytics' ); ?></option>
							<option value="90d"><?php esc_html_e( 'Last 90 Days', 'kepaso-analytics' ); ?></option>
							<option value="365d"><?php esc_html_e( 'Last 365 Days', 'kepaso-analytics' ); ?></option>
							<option value="all"><?php esc_html_e( 'All Time', 'kepaso-analytics' ); ?></option>
							<option value="custom"><?php esc_html_e( 'Custom Date Range', 'kepaso-analytics' ); ?></option>
						</select>
					</div>

					<div class="kp-field">
						<label for="kp-rep-start"><?php esc_html_e( 'Custom Start Date (Optional)', 'kepaso-analytics' ); ?></label>
						<input type="date" id="kp-rep-start" name="start_date" value="<?php echo esc_attr( $default_s ); ?>" />
					</div>

					<div class="kp-field">
						<label for="kp-rep-end"><?php esc_html_e( 'Custom End Date (Optional)', 'kepaso-analytics' ); ?></label>
						<input type="date" id="kp-rep-end" name="end_date" value="<?php echo esc_attr( $today_ymd ); ?>" />
					</div>

					<div class="kp-field kp-field-full">
						<button type="submit" class="kp-btn kp-btn-primary"><?php esc_html_e( 'Download CSV Report', 'kepaso-analytics' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Screen 5: Settings.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = kepaso_get_settings();
		?>
		<div class="wrap kp-wrap">
			<?php self::render_header( __( 'Privacy & Retention Settings', 'kepaso-analytics' ), __( 'Configure automated bot filtering, click deduplication, raw data retention, and uninstall behavior.', 'kepaso-analytics' ) ); ?>
			<?php self::render_notice(); ?>

			<div class="kp-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kp-form-grid">
					<input type="hidden" name="action" value="kepaso_save_settings" />
					<?php wp_nonce_field( 'kepaso_save_settings' ); ?>

					<div class="kp-field">
						<label for="kp-retention"><?php esc_html_e( 'Raw Event Retention (Days, 0 = Keep Forever)', 'kepaso-analytics' ); ?></label>
						<input type="number" id="kp-retention" name="raw_retention_days" min="0" value="<?php echo esc_attr( (string) $settings['raw_retention_days'] ); ?>" />
						<p class="kp-small"><?php esc_html_e( 'Set to 0 to keep raw events indefinitely, or enter 7+ days to roll up older rows into daily_archive automatically.', 'kepaso-analytics' ); ?></p>
					</div>

					<div class="kp-field">
						<label for="kp-dup-sec"><?php esc_html_e( 'Duplicate Click Window (Seconds)', 'kepaso-analytics' ); ?></label>
						<input type="number" id="kp-dup-sec" name="dup_click_window_sec" min="1" max="30" value="<?php echo esc_attr( (string) $settings['dup_click_window_sec'] ); ?>" />
						<p class="kp-small"><?php esc_html_e( 'Prevents accidental double-clicks from inflating click counts.', 'kepaso-analytics' ); ?></p>
					</div>

					<div class="kp-field kp-field-full">
						<label class="kp-checkbox">
							<input type="checkbox" name="bot_filter_enabled" value="1" <?php checked( 1, (int) $settings['bot_filter_enabled'] ); ?> />
							<span><?php esc_html_e( 'Filter known automated crawlers and Telegram link-preview bots from human KPIs', 'kepaso-analytics' ); ?></span>
						</label>
					</div>

					<div class="kp-field kp-field-full">
						<label class="kp-checkbox">
							<input type="checkbox" name="purge_on_uninstall" value="1" <?php checked( 1, (int) $settings['purge_on_uninstall'] ); ?> />
							<span><?php esc_html_e( 'Delete all Kepaso database tables permanently on plugin uninstall', 'kepaso-analytics' ); ?></span>
						</label>
					</div>

					<div class="kp-field kp-field-full">
						<button type="submit" class="kp-btn kp-btn-primary"><?php esc_html_e( 'Save Settings', 'kepaso-analytics' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle new web placement creation.
	 */
	public static function handle_save_placement() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		check_admin_referer( 'kepaso_save_placement' );

		$result = Kepaso_DB::create_placement(
			array(
				'channel'         => 'web',
				'title'           => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'campaign_name'   => isset( $_POST['campaign_name'] ) ? sanitize_text_field( wp_unslash( $_POST['campaign_name'] ) ) : '',
				'destination_url' => isset( $_POST['destination_url'] ) ? esc_url_raw( wp_unslash( $_POST['destination_url'] ), array( 'http', 'https' ) ) : '',
				'desktop_url'     => isset( $_POST['desktop_url'] ) ? esc_url_raw( wp_unslash( $_POST['desktop_url'] ), array( 'http', 'https' ) ) : '',
				'mobile_url'      => isset( $_POST['mobile_url'] ) ? esc_url_raw( wp_unslash( $_POST['mobile_url'] ), array( 'http', 'https' ) ) : '',
				'alt_text'        => isset( $_POST['alt_text'] ) ? sanitize_text_field( wp_unslash( $_POST['alt_text'] ) ) : '',
			)
		);

		$notice = is_wp_error( $result ) ? 'error_input' : 'placement_created';
		wp_safe_redirect( add_query_arg( array( 'page' => 'kepaso-placements', 'kp_notice' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle live creative swap for an existing web placement.
	 */
	public static function handle_replace_creative() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		$placement_id = isset( $_POST['placement_id'] ) ? absint( wp_unslash( $_POST['placement_id'] ) ) : 0;
		check_admin_referer( 'kepaso_replace_creative_' . $placement_id );

		$desktop = isset( $_POST['desktop_url'] ) ? esc_url_raw( wp_unslash( $_POST['desktop_url'] ), array( 'http', 'https' ) ) : '';
		$mobile  = isset( $_POST['mobile_url'] ) ? esc_url_raw( wp_unslash( $_POST['mobile_url'] ), array( 'http', 'https' ) ) : '';
		$result  = Kepaso_DB::replace_creative( $placement_id, $desktop, $mobile );

		$notice = is_wp_error( $result ) ? 'error_input' : 'creative_updated';
		wp_safe_redirect( add_query_arg( array( 'page' => 'kepaso-placements', 'kp_notice' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle new Telegram tracked link creation.
	 */
	public static function handle_save_telegram() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		check_admin_referer( 'kepaso_save_telegram' );

		$result = Kepaso_DB::create_placement(
			array(
				'channel'         => 'telegram',
				'title'           => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'campaign_name'   => isset( $_POST['campaign_name'] ) ? sanitize_text_field( wp_unslash( $_POST['campaign_name'] ) ) : '',
				'destination_url' => isset( $_POST['destination_url'] ) ? esc_url_raw( wp_unslash( $_POST['destination_url'] ), array( 'http', 'https' ) ) : '',
			)
		);

		$notice = is_wp_error( $result ) ? 'error_input' : 'telegram_created';
		wp_safe_redirect( add_query_arg( array( 'page' => 'kepaso-telegram', 'kp_notice' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle active/paused status toggle.
	 */
	public static function handle_toggle_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		$placement_id = isset( $_POST['placement_id'] ) ? absint( wp_unslash( $_POST['placement_id'] ) ) : 0;
		check_admin_referer( 'kepaso_toggle_status_' . $placement_id );

		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		$page   = isset( $_POST['redirect_page'] ) ? sanitize_key( wp_unslash( $_POST['redirect_page'] ) ) : 'kepaso-placements';
		if ( ! in_array( $page, array( 'kepaso-placements', 'kepaso-telegram' ), true ) ) {
			$page = 'kepaso-placements';
		}

		Kepaso_DB::set_placement_status( $placement_id, $status );
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'kp_notice' => 'status_updated' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle placement deletion.
	 */
	public static function handle_delete_placement() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		$placement_id = isset( $_POST['placement_id'] ) ? absint( wp_unslash( $_POST['placement_id'] ) ) : 0;
		check_admin_referer( 'kepaso_delete_placement_' . $placement_id );

		$page = isset( $_POST['redirect_page'] ) ? sanitize_key( wp_unslash( $_POST['redirect_page'] ) ) : 'kepaso-placements';
		if ( ! in_array( $page, array( 'kepaso-placements', 'kepaso-telegram' ), true ) ) {
			$page = 'kepaso-placements';
		}

		Kepaso_DB::delete_placement( $placement_id );
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'kp_notice' => 'placement_deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle settings update.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kepaso-analytics' ) );
		}
		check_admin_referer( 'kepaso_save_settings' );

		$retention_raw = isset( $_POST['raw_retention_days'] ) ? absint( wp_unslash( $_POST['raw_retention_days'] ) ) : 90;
		$retention     = ( 0 === $retention_raw ) ? 0 : max( 7, $retention_raw );
		$dup_sec       = isset( $_POST['dup_click_window_sec'] ) ? absint( wp_unslash( $_POST['dup_click_window_sec'] ) ) : 2;

		$updated = array(
			'raw_retention_days'   => $retention,
			'dup_click_window_sec' => max( 1, min( 30, $dup_sec ) ),
			'bot_filter_enabled'   => ! empty( $_POST['bot_filter_enabled'] ) ? 1 : 0,
			'purge_on_uninstall'   => ! empty( $_POST['purge_on_uninstall'] ) ? 1 : 0,
		);

		update_option( 'kepaso_settings', $updated );
		wp_safe_redirect( add_query_arg( array( 'page' => 'kepaso-settings', 'kp_notice' => 'settings_saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
