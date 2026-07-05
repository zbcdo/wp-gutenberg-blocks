/**
 * Front-end hydration for the rjp/map block.
 *
 * Finds every saved map placeholder and turns it into a live Leaflet map,
 * reading its configuration from the data-* attributes written by save().
 */
import { createMap } from './map-core';

function hydrate( canvas ) {
	// Guard against double-initialization (e.g. if the script runs twice).
	if ( canvas.dataset.rjpMapReady === '1' ) {
		return;
	}
	canvas.dataset.rjpMapReady = '1';

	const lat = parseFloat( canvas.dataset.lat );
	const lng = parseFloat( canvas.dataset.lng );
	if ( Number.isNaN( lat ) || Number.isNaN( lng ) ) {
		return;
	}

	const zoom = parseInt( canvas.dataset.zoom, 10 );
	const label = canvas.dataset.label || '';

	createMap( canvas, {
		lat,
		lng,
		zoom: Number.isNaN( zoom ) ? 13 : zoom,
		label,
	} );
}

function init() {
	document.querySelectorAll( '.rjp-map__canvas' ).forEach( hydrate );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
