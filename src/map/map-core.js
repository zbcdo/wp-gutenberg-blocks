/**
 * Shared Leaflet setup for the rjp/map block.
 *
 * Leaflet and its CSS are bundled from the npm dependency (see package.json),
 * never loaded from a CDN. Webpack rewrites the default marker-image URLs —
 * which Leaflet normally derives from its own script path and which break under
 * a bundler — to the hashed asset URLs emitted into build/.
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions( {
	iconRetinaUrl: markerIcon2x,
	iconUrl: markerIcon,
	shadowUrl: markerShadow,
} );

export const TILE_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

// Required by the OpenStreetMap tile usage policy.
export const OSM_ATTRIBUTION =
	'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

/**
 * Create a Leaflet map on the given element and return the instance plus its
 * marker so callers can update them without tearing the map down.
 *
 * @param {HTMLElement} el                  Target container.
 * @param {Object}      options             Map options.
 * @param {number}      options.lat         Latitude.
 * @param {number}      options.lng         Longitude.
 * @param {number}      options.zoom        Zoom level.
 * @param {string}      options.label       Optional marker popup label.
 * @param {boolean}     options.interactive Pass false to render a static
 *                                          preview (no drag/zoom) — used in
 *                                          the editor, where position is set
 *                                          via the Inspector and Gutenberg's
 *                                          own mouse handling can swallow the
 *                                          mouseup Leaflet needs to end a drag.
 * @return {{map: L.Map, marker: L.Marker}} The map and marker.
 */
export function createMap( el, options ) {
	const { lat, lng, zoom, label, interactive = true } = options;
	const map = L.map( el, {
		scrollWheelZoom: false,
		dragging: interactive,
		touchZoom: interactive,
		doubleClickZoom: interactive,
		boxZoom: interactive,
		keyboard: interactive,
		tapHold: interactive,
	} ).setView( [ lat, lng ], zoom );

	L.tileLayer( TILE_URL, {
		attribution: OSM_ATTRIBUTION,
		maxZoom: 19,
	} ).addTo( map );

	const marker = L.marker( [ lat, lng ] ).addTo( map );
	if ( label ) {
		marker.bindPopup( labelNode( label ) );
	}

	return { map, marker };
}

/**
 * Wrap a user-supplied label in a text node so Leaflet's popup — which treats
 * string content as HTML — can never interpret it as markup.
 *
 * @param {string} label Raw label text.
 * @return {HTMLElement} Span containing the label as plain text.
 */
function labelNode( label ) {
	const span = document.createElement( 'span' );
	span.textContent = label;
	return span;
}

/**
 * Reflect changed attributes onto an existing map/marker instance instead of
 * recreating them — this is what keeps the editor preview from leaking maps.
 *
 * @param {L.Map}    map     Existing map.
 * @param {L.Marker} marker  Existing marker.
 * @param {Object}   options Same shape as {@link createMap}'s options.
 */
export function updateMap( map, marker, options ) {
	const { lat, lng, zoom, label } = options;
	map.setView( [ lat, lng ], zoom );
	marker.setLatLng( [ lat, lng ] );

	if ( label ) {
		marker.bindPopup( labelNode( label ) );
	} else {
		marker.unbindPopup();
	}

	// The container may have been resized (e.g. height change); recompute.
	map.invalidateSize();
}
