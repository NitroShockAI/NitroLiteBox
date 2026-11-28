<?php
/**
 * NitroShock promotional banner - NitroShock Image Lightbox copy.
 *
 * Uses a plugin-prefixed function name to avoid fatal "Cannot redeclare"
 * errors when multiple NitroShock plugins are active simultaneously.
 *
 * Usage: require_once NITROLITEBOX_PLUGIN_DIR . 'includes/nitroshock-banner.php';
 *        nitrolitebox_render_nitroshock_banner( NITROLITEBOX_PLUGIN_URL );
 *
 * Styles live in assets/css/admin.css, enqueued on the settings page.
 *
 * @param string $plugin_url Plugin URL with trailing slash (used to locate assets/images/).
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'nitrolitebox_render_nitroshock_banner' ) ) {
	function nitrolitebox_render_nitroshock_banner( $plugin_url = '' ) {
		$logo_url = esc_url( rtrim( $plugin_url, '/' ) . '/assets/images/nitroshock-logo.png' );
		?>
		<div class="nlb-promo-card">
			<div class="nlb-promo-inner">
				<div class="nlb-promo-logo">
					<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php esc_attr_e( 'NitroShock', 'nitroshock-image-lightbox' ); ?>" width="150" height="auto">
				</div>
				<div class="nlb-promo-content">
					<h3 class="nlb-promo-title"><?php esc_html_e( 'More from NitroShock', 'nitroshock-image-lightbox' ); ?></h3>
					<p class="nlb-promo-desc">
						<?php esc_html_e( 'NitroShock builds performance-first WordPress plugins and AI-powered web tools. Browse our free utilities, SEO tools, and premium plugins at nitroshock.ai.', 'nitroshock-image-lightbox' ); ?>
					</p>
					<div class="nlb-promo-links">
						<a href="https://nitroshock.ai/plugins/" target="_blank" rel="noopener" class="nlb-promo-btn nlb-btn-primary"><?php esc_html_e( 'Browse All Plugins', 'nitroshock-image-lightbox' ); ?></a>
						<a href="https://nitroshock.ai/nitrolitebox/" target="_blank" rel="noopener" class="nlb-promo-btn nlb-btn-ghost"><?php echo wp_kses_post( __( 'Visit Plugin Site &rarr;', 'nitroshock-image-lightbox' ) ); ?></a>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
