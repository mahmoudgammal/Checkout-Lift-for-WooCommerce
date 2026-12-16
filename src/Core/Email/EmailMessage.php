<?php
/**
 * The parts of one branded email.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Email;

/**
 * Text and links an email fills into the shared layout.
 *
 * Plain text is escaped by the layout. `$panels_html` is markup the caller
 * has already built from escaped parts; it goes between the lead and the button.
 */
final class EmailMessage {

	/**
	 * Collect the parts of one email.
	 *
	 * @param array<string, string> $colors          Palette from EmailBrand::palette().
	 * @param string                $preheader       Hidden preview line.
	 * @param string                $greeting        Line above the headline.
	 * @param string                $headline        Headline.
	 * @param string                $lead            First paragraph.
	 * @param string                $panels_html     Escaped markup shown before the button.
	 * @param string                $link            Where the button goes.
	 * @param string                $button          Button text.
	 * @param string                $support         Paragraph under the button.
	 * @param string[]              $reassurance     Short points under the support paragraph.
	 * @param string                $unsubscribe_url Unsubscribe URL, or empty for none.
	 * @param string                $credit_source   Tracking source of the "Powered by" link, or empty for no credit line.
	 */
	public function __construct(
		public array $colors,
		public string $preheader,
		public string $greeting,
		public string $headline,
		public string $lead,
		public string $panels_html,
		public string $link,
		public string $button,
		public string $support,
		public array $reassurance,
		public string $unsubscribe_url,
		public string $credit_source
	) {
	}
}
