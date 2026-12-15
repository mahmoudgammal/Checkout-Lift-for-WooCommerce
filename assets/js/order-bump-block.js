/**
 * Order bump on the Checkout block.
 *
 * The offers come with every cart response, under this plugin's Store API
 * namespace: the bumps this shopper is shown, in the merchant's order, each
 * with its id, whether it is in the cart, and what it says. Ticking or
 * unticking sends the bump's id and yes or no with `extensionCartUpdate`;
 * WooCommerce recalculates and the next cart response redraws the boxes. The
 * product, quantity and price are decided on the server.
 *
 * A variable product comes with the variations a shopper may choose from.
 * The list starts on the one the server names; the choice travels with the
 * answer, and changing it after a yes sends the yes again with the new one.
 * A variation that leaves an attribute open to any value comes with the
 * values the shopper may choose for it, each in a list of its own that
 * travels and resends the same way.
 *
 * The price and image are markup the server already filtered, so they are
 * set as markup; the title and description are text.
 *
 * Once the cart has followed an answer, a screen reader is told that the
 * offer went in or out and what the order's total is now, in words that come
 * with the script's data. Nothing is said when the cart did not follow the
 * answer; WooCommerce shows and announces its own message then.
 *
 * The controls are disabled while an answer is on its way, and a browser
 * takes the focus off a disabled control. When the answer is back, the focus
 * returns to the control the shopper used, unless they moved on meanwhile.
 *
 * @package SimpleCheckoutFieldsEditor
 */

( function () {
	var checkout = window.wc && window.wc.blocksCheckout;
	var element = window.wp && window.wp.element;
	var data = window.wp && window.wp.data;

	if ( ! checkout || ! checkout.registerCheckoutBlock || ! checkout.extensionCartUpdate || ! element || ! data || ! data.useSelect ) {
		return;
	}

	var NAMESPACE = 'checkout-lift-order-bump';
	var el = element.createElement;
	var settings = window.wc.wcSettings;
	var messages = ( settings && settings.getSetting && settings.getSetting( NAMESPACE + '_data', {} ) ) || {};

	function offersOf( cart ) {
		var extension = cart && cart.extensions && cart.extensions[ NAMESPACE ];

		return ( extension && extension.offers ) || [];
	}

	// Tell a screen reader what an answer did, once the cart shows it did.
	function announce( id, wanted ) {
		var speak = window.wp.a11y && window.wp.a11y.speak;
		var prices = window.wc.priceFormat;
		var message = wanted ? messages.added : messages.removed;

		if ( ! speak || ! prices || ! message || ! data.select ) {
			return;
		}

		var cart = data.select( 'wc/store/cart' ).getCartData();
		var accepted = offersOf( cart ).some( function ( offer ) {
			return offer.id === id && offer.accepted;
		} );

		if ( accepted !== wanted || ! cart.totals ) {
			return;
		}

		speak( message.replace( '%s', prices.formatPrice( cart.totals.total_price, prices.getCurrencyFromPriceResponse( cart.totals ) ) ) );
	}

	function markup( className, html ) {
		return el( 'span', { className: className, dangerouslySetInnerHTML: { __html: html } } );
	}

	function OrderBumps() {
		var offers = data.useSelect( function ( select ) {
			return offersOf( select( 'wc/store/cart' ).getCartData() );
		}, [] );

		if ( ! offers.length ) {
			return null;
		}

		return el(
			element.Fragment,
			null,
			offers.map( function ( offer ) {
				return el( OrderBump, { key: offer.id, offer: offer } );
			} )
		);
	}

	function OrderBump( props ) {
		var offer = props.offer;
		var inputId = 'scfe-order-bump-' + offer.id;
		// The answer on its way to the server; null when none is.
		var sending = element.useState( null );
		var sent = sending[ 0 ];
		var setSent = sending[ 1 ];
		// The variation picked on this page; null until the shopper picks one.
		var picking = element.useState( null );
		var picked = picking[ 0 ];
		var setPicked = picking[ 1 ];
		// Values picked on this page for open attributes, by attribute key.
		var pickingValues = element.useState( {} );
		var pickedValues = pickingValues[ 0 ];
		var setPickedValues = pickingValues[ 1 ];
		// The control that had the focus when an answer was sent.
		var returning = element.useRef( null );

		element.useEffect(
			function () {
				var control = returning.current;

				if ( null !== sent || ! control ) {
					return;
				}

				returning.current = null;

				if ( control.isConnected && ( ! document.activeElement || document.activeElement === document.body ) ) {
					control.focus();
				}
			},
			[ sent ]
		);


		var choices = offer.choices || [];
		var variation = null === picked ? offer.selected || 0 : picked;
		var chosen = choices.filter( function ( choice ) {
			return choice.id === variation;
		} )[ 0 ];
		var accepted = null === sent ? !! offer.accepted : sent;

		// The value of each attribute a choice leaves open: the one picked on
		// this page, else the server's for the variation it names, else the first.
		function valuesOf( choice, picks ) {
			var values = {};

			( ( choice && choice.open ) || [] ).forEach( function ( open ) {
				var allowed = open.options.map( function ( option ) {
					return option.value;
				} );
				var server = choice.id === offer.selected && offer.values ? offer.values[ open.key ] : undefined;

				values[ open.key ] = [ picks[ open.key ], server ].filter( function ( value ) {
					return allowed.indexOf( value ) !== -1;
				} )[ 0 ];

				if ( undefined === values[ open.key ] ) {
					values[ open.key ] = allowed[ 0 ];
				}
			} );

			return values;
		}

		function choiceOf( id ) {
			return choices.filter( function ( choice ) {
				return choice.id === id;
			} )[ 0 ];
		}

		var values = valuesOf( chosen, pickedValues );

		function send( control, wanted, variationId, openValues ) {
			var answer = { id: offer.id, accepted: wanted };

			returning.current = document.activeElement === control ? control : null;

			// Only a product with variations has one to name.
			if ( choices.length ) {
				answer.variation = variationId;
			}

			// Only a variation with open attributes has values to name.
			if ( Object.keys( openValues ).length ) {
				answer.attributes = openValues;
			}

			setSent( wanted );
			checkout
				.extensionCartUpdate( { namespace: NAMESPACE, data: answer } )
				.then(
					function () {
						announce( offer.id, wanted );
					},
					// The cart store shows the server's message; the box follows the cart.
					function () {}
				)
				.then( function () {
					setSent( null );
				} );
		}

		function change( event ) {
			send( event.target, !! event.target.checked, variation, values );
		}

		function pick( event ) {
			var id = parseInt( event.target.value, 10 ) || 0;

			setPicked( id );

			if ( accepted ) {
				send( event.target, true, id, valuesOf( choiceOf( id ), pickedValues ) );
			}
		}

		function pickValue( key ) {
			return function ( event ) {
				var picks = Object.assign( {}, pickedValues );

				picks[ key ] = event.target.value;
				setPickedValues( picks );

				if ( accepted ) {
					send( event.target, true, variation, valuesOf( chosen, picks ) );
				}
			};
		}

		return el(
			'div',
			{ className: 'scfe-order-bump scfe-order-bump--block' },
			el(
				'label',
				{ className: 'scfe-order-bump__label', htmlFor: inputId },
				el( 'input', {
					type: 'checkbox',
					id: inputId,
					className: 'scfe-order-bump__input',
					checked: accepted,
					disabled: null !== sent,
					onChange: change,
				} ),
				offer.image ? markup( 'scfe-order-bump__image', offer.image ) : null,
				el(
					'span',
					{ className: 'scfe-order-bump__text' },
					el( 'span', { className: 'scfe-order-bump__title' }, offer.title ),
					markup( 'scfe-order-bump__price', chosen ? chosen.price : offer.price ),
					offer.description ? el( 'span', { className: 'scfe-order-bump__description' }, offer.description ) : null
				)
			),
			choices.length
				? el(
						'select',
						{
							className: 'scfe-order-bump__choice',
							// Named by the offer it belongs to.
							'aria-label': offer.title,
							value: String( variation ),
							disabled: null !== sent,
							onChange: pick,
						},
						choices.map( function ( choice ) {
							return el( 'option', { key: choice.id, value: String( choice.id ) }, choice.label );
						} )
				  )
				: null,
			( ( chosen && chosen.open ) || [] ).map( function ( open ) {
				return el(
					'select',
					{
						key: open.key,
						className: 'scfe-order-bump__choice',
						// Named by the attribute it chooses.
						'aria-label': open.label,
						value: values[ open.key ],
						disabled: null !== sent,
						onChange: pickValue( open.key ),
					},
					open.options.map( function ( option ) {
						return el( 'option', { key: option.value, value: option.value }, option.label );
					} )
				);
			} )
		);
	}

	checkout.registerCheckoutBlock( {
		metadata: {
			name: 'checkout-lift/order-bump',
			// The totals block holds the order summary, one of the places a bump can take.
			parent: [ 'woocommerce/checkout-fields-block', 'woocommerce/checkout-totals-block' ],
		},
		component: OrderBumps,
	} );
} )();
