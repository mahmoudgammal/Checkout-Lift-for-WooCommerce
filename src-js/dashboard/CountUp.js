/**
 * A figure that counts up to its value when it appears or changes.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';

const DURATION = 800;

function moves() {
	return 'function' === typeof window.matchMedia && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
}

/**
 * The figure. People who ask for less motion, and screen readers, get the
 * final value at once.
 *
 * @param {Object}   props          Props.
 * @param {number}   props.value    Final value.
 * @param {Function} [props.format] Number to shown text.
 * @return {JSX.Element} Figure.
 */
export default function CountUp( { value, format = ( number ) => String( Math.round( number ) ) } ) {
	const [ shown, setShown ] = useState( moves() ? 0 : value );

	useEffect( () => {
		if ( ! moves() ) {
			setShown( value );
			return undefined;
		}

		const start = window.performance.now();
		let frame = 0;
		const step = ( now ) => {
			const progress = Math.min( 1, ( now - start ) / DURATION );

			setShown( 1 === progress ? value : value * ( 1 - ( 1 - progress ) ** 3 ) );

			if ( progress < 1 ) {
				frame = window.requestAnimationFrame( step );
			}
		};

		frame = window.requestAnimationFrame( step );

		return () => window.cancelAnimationFrame( frame );
	}, [ value ] );

	if ( shown === value ) {
		return <>{ format( value ) }</>;
	}

	return <><span aria-hidden="true">{ format( shown ) }</span><span className="screen-reader-text">{ format( value ) }</span></>;
}
