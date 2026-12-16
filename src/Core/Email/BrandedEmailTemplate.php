<?php
/**
 * The layout every customer email of the plugins shares.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Email;

/**
 * Renders one fluid column of at most 600 pixels with inline styles only, so
 * it reads the same on a phone and in clients that drop styles.
 */
final class BrandedEmailTemplate {

	/**
	 * Where the credit line links. One place, so a move of the plugin's website is a one-line change.
	 */
	private const CREDIT_URL = 'https://mahmoudgamal.net/products/checkout-lift-for-woocommerce';

	/**
	 * Create the layout.
	 *
	 * @param EmailBrand $brand Store identity and colors.
	 */
	public function __construct( private EmailBrand $brand ) {
	}

	/**
	 * Return the palette for a mode, for callers that build panels in the same colors.
	 *
	 * @param string $mode Palette source: `site` or `conversion`.
	 * @return array{primary: string, action: string, background: string, surface: string, text: string, muted: string, border: string, action_text: string}
	 */
	public function palette( string $mode ): array {
		return $this->brand->palette( $mode );
	}

	/**
	 * Render the complete HTML email.
	 *
	 * @param EmailMessage $message Parts of the email.
	 */
	public function render( EmailMessage $message ): string {
		$colors = $message->colors;

		return sprintf(
			'<!doctype html><html lang="%1$s" dir="%2$s"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background-color:%3$s;font-family:Arial,Tahoma,sans-serif;color:%4$s;"><div style="display:none;max-height:0;overflow:hidden;opacity:0;">%5$s</div><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" dir="%2$s" bgcolor="%3$s" style="background-color:%3$s;"><tr><td align="center" style="padding:20px 10px;"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" dir="%2$s" bgcolor="%6$s" style="max-width:600px;background-color:%6$s;border:1px solid %7$s;border-radius:16px;overflow:hidden;">%8$s<tr><td dir="%2$s" style="padding:28px 22px 8px;text-align:%9$s;"><div style="font-size:14px;font-weight:700;color:%10$s;margin-bottom:10px;">%11$s</div><h1 style="font-size:26px;line-height:1.3;margin:0 0 12px;color:%4$s;">%12$s</h1><p style="font-size:16px;line-height:1.7;margin:0;">%13$s</p>%14$s%15$s<p style="font-size:15px;line-height:1.7;margin:18px 0 0;color:%16$s;">%17$s</p>%18$s</td></tr>%19$s</table></td></tr></table></body></html>',
			esc_attr( get_bloginfo( 'language' ) ),
			esc_attr( is_rtl() ? 'rtl' : 'ltr' ),
			esc_attr( $colors['background'] ),
			esc_attr( $colors['text'] ),
			esc_html( $message->preheader ),
			esc_attr( $colors['surface'] ),
			esc_attr( $colors['border'] ),
			$this->header( $colors ),
			is_rtl() ? 'right' : 'left',
			esc_attr( $colors['primary'] ),
			esc_html( $message->greeting ),
			esc_html( $message->headline ),
			esc_html( $message->lead ),
			$message->panels_html,
			$this->button( $message->link, $message->button, $colors ),
			esc_attr( $colors['muted'] ),
			esc_html( $message->support ),
			$this->reassurance( $message->reassurance, $colors ),
			$this->footer( $message->unsubscribe_url, $message->credit_source, $colors )
		);
	}

	/**
	 * Return the store name for customer-facing copy.
	 */
	public function site_name(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The store's logo, or its name, centred at the top.
	 *
	 * @param array<string, string> $colors Email colors.
	 */
	private function header( array $colors ): string {
		$logo  = $this->brand->logo_url();
		$brand = '' !== $logo
			? sprintf( '<img src="%1$s" width="160" alt="%2$s" style="display:inline-block;max-width:160px;max-height:60px;width:auto;height:auto;border:0;">', esc_url( $logo ), esc_attr( $this->site_name() ) )
			: sprintf( '<strong style="font-size:20px;color:%1$s;">%2$s</strong>', esc_attr( $colors['primary'] ), esc_html( $this->site_name() ) );

		return sprintf( '<tr><td align="center" style="padding:20px 22px;border-bottom:1px solid %1$s;">%2$s</td></tr>', esc_attr( $colors['border'] ), $brand );
	}

	/**
	 * The full-width button.
	 *
	 * @param string                $link   Where the button goes.
	 * @param string                $label  Button text.
	 * @param array<string, string> $colors Email colors.
	 */
	private function button( string $link, string $label, array $colors ): string {
		return sprintf(
			'<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0 0;"><tr><td align="center" bgcolor="%1$s" style="background-color:%1$s;border-radius:10px;"><a href="%2$s" style="display:block;padding:16px 20px;background-color:%1$s;border:1px solid %1$s;border-radius:10px;color:%3$s;text-decoration:none;font-size:17px;font-weight:700;text-align:center;">%4$s</a></td></tr></table>',
			esc_attr( $colors['action'] ),
			esc_url( $link ),
			esc_attr( $colors['action_text'] ),
			esc_html( $label )
		);
	}

	/**
	 * Short points under the button, each with a check mark.
	 *
	 * @param string[]              $points Points.
	 * @param array<string, string> $colors Email colors.
	 */
	private function reassurance( array $points, array $colors ): string {
		$rows = '';

		foreach ( $points as $point ) {
			$rows .= sprintf(
				'<tr><td width="22" style="padding:4px 0;vertical-align:top;color:%1$s;font-weight:700;">&#10003;</td><td style="padding:4px 0;font-size:13px;line-height:1.6;color:%2$s;">%3$s</td></tr>',
				esc_attr( $colors['primary'] ),
				esc_attr( $colors['muted'] ),
				esc_html( $point )
			);
		}

		return sprintf( '<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0 20px;border-top:1px solid %1$s;padding-top:12px;">%2$s</table>', esc_attr( $colors['border'] ), $rows );
	}

	/**
	 * Store name, privacy and unsubscribe links, and the plugin credit when the email has one.
	 *
	 * @param string                $unsubscribe_url Unsubscribe URL, or empty for none.
	 * @param string                $credit_source   Tracking source of the credit link, or empty for none.
	 * @param array<string, string> $colors          Email colors.
	 */
	private function footer( string $unsubscribe_url, string $credit_source, array $colors ): string {
		$privacy_url = get_privacy_policy_url();
		$links       = esc_html( $this->site_name() );

		if ( '' !== $privacy_url ) {
			$links .= ' &middot; ' . sprintf( '<a href="%1$s" style="color:%2$s;">%3$s</a>', esc_url( $privacy_url ), esc_attr( $colors['muted'] ), esc_html__( 'Privacy policy', 'checkout-lift-for-woocommerce' ) );
		}

		if ( '' !== $unsubscribe_url ) {
			$links .= ' &middot; ' . sprintf( '<a href="%1$s" style="color:%2$s;">%3$s</a>', esc_url( $unsubscribe_url ), esc_attr( $colors['muted'] ), esc_html__( 'Unsubscribe', 'checkout-lift-for-woocommerce' ) );
		}

		return sprintf(
			'<tr><td bgcolor="%1$s" style="padding:18px 22px;background-color:%1$s;color:%2$s;font-size:12px;line-height:1.7;text-align:center;">%3$s%4$s</td></tr>',
			esc_attr( $colors['background'] ),
			esc_attr( $colors['muted'] ),
			$links,
			$this->credit( $credit_source, $colors )
		);
	}

	/**
	 * The "Powered by Checkout Lift" line, only when the email asks for it.
	 *
	 * @param string                $source Tracking source of the link, or empty for none.
	 * @param array<string, string> $colors Email colors.
	 */
	private function credit( string $source, array $colors ): string {
		if ( '' === $source ) {
			return '';
		}

		$tracking = array(
			'utm_source'   => $source,
			'utm_medium'   => 'email',
			'utm_campaign' => 'powered-by',
		);
		$link     = sprintf( '<a href="%1$s" style="color:%2$s;">Checkout Lift</a>', esc_url( add_query_arg( $tracking, self::CREDIT_URL ) ), esc_attr( $colors['muted'] ) );

		return sprintf(
			'<div style="margin-top:8px;font-size:11px;">%s</div>',
			/* translators: %s: the plugin name, linked to its website. */
			sprintf( esc_html__( 'Powered by %s', 'checkout-lift-for-woocommerce' ), $link )
		);
	}
}
