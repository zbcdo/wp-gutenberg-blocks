/**
 * Static save output for the rjp/map block.
 *
 * We render only a data-annotated placeholder; the actual map is instantiated
 * by view.js on the front end. Keeping the map data in `data-*` attributes lets
 * the view script hydrate every instance on the page without inline scripts.
 */
import { useBlockProps } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { latitude, longitude, zoom, markerLabel, height } = attributes;

	const blockProps = useBlockProps.save( { className: 'rjp-map' } );

	return (
		<div { ...blockProps }>
			<div
				className="rjp-map__canvas"
				style={ { height: `${ height }px` } }
				data-lat={ latitude }
				data-lng={ longitude }
				data-zoom={ zoom }
				data-label={ markerLabel }
			/>
		</div>
	);
}
