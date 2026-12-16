<?php
/**
 * Store identity and email-safe colors for the emails the plugins send.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Email;

/**
 * Resolves brand data locally from WordPress and WooCommerce settings.
 */
final class EmailBrand {

	/**
	 * Return the best local store-logo URL available.
	 */
	public function logo_url(): string {
		$woo_logo = esc_url_raw( (string) get_option( 'woocommerce_email_header_image', '' ) );

		if ( '' !== $woo_logo ) {
			return $woo_logo;
		}

		$custom_logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		$custom_logo    = $custom_logo_id > 0 ? wp_get_attachment_image_url( $custom_logo_id, 'full' ) : false;

		if ( is_string( $custom_logo ) && '' !== $custom_logo ) {
			return $custom_logo;
		}

		$site_icon = get_site_icon_url( 192 );

		return is_string( $site_icon ) ? esc_url_raw( $site_icon ) : '';
	}

	/**
	 * Return a palette made only of validated hexadecimal colors.
	 *
	 * @param string $mode Palette source.
	 * @return array{primary: string, action: string, background: string, surface: string, text: string, muted: string, border: string, action_text: string}
	 */
	public function palette( string $mode ): array {
		if ( 'site' !== $mode ) {
			return array(
				'primary'     => '#0D6B4F',
				'action'      => '#F45B35',
				'background'  => '#F3F7F5',
				'surface'     => '#FFFFFF',
				'text'        => '#13251F',
				'muted'       => '#5D6B65',
				'border'      => '#D8E4DE',
				'action_text' => '#FFFFFF',
			);
		}

		$primary    = $this->color_option( 'woocommerce_email_base_color', '#6D28D9' );
		$background = $this->color_option( 'woocommerce_email_background_color', '#F5F3FF' );
		$surface    = $this->color_option( 'woocommerce_email_body_background_color', '#FFFFFF' );
		$text       = $this->color_option( 'woocommerce_email_text_color', '#1F1933' );

		return array(
			'primary'     => $primary,
			'action'      => $primary,
			'background'  => $background,
			'surface'     => $surface,
			'text'        => $text,
			'muted'       => $this->color_option( 'woocommerce_email_footer_text_color', '#675F78' ),
			'border'      => '#DDD6FE',
			'action_text' => $this->contrast_text( $primary ),
		);
	}

	/**
	 * Read a WooCommerce color option with a safe fallback.
	 *
	 * @param string $name     WooCommerce option name.
	 * @param string $fallback Valid hexadecimal fallback.
	 */
	private function color_option( string $name, string $fallback ): string {
		$color = sanitize_hex_color( (string) get_option( $name, $fallback ) );

		return is_string( $color ) && '' !== $color ? strtoupper( $color ) : $fallback;
	}

	/**
	 * Select readable black or white button text.
	 *
	 * @param string $hex Valid hexadecimal background.
	 */
	private function contrast_text( string $hex ): string {
		$rgb = sscanf( ltrim( $hex, '#' ), '%02x%02x%02x' );

		if ( ! is_array( $rgb ) || 3 !== count( $rgb ) ) {
			return '#FFFFFF';
		}

		$luminance = ( (int) $rgb[0] * 299 ) + ( (int) $rgb[1] * 587 ) + ( (int) $rgb[2] * 114 );

		return $luminance > 150000 ? '#111111' : '#FFFFFF';
	}
}
