/**
 * Editor UI for the rjp/map block.
 *
 * Renders a live Leaflet map inside the editor canvas. The map is created once
 * on mount and then mutated in place as attributes change — the cleanup on
 * unmount calls map.remove() so repeated edits never leak Leaflet instances.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	RangeControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalNumberControl as NumberControl,
} from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';

import { createMap, updateMap } from './map-core';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	const { latitude, longitude, zoom, markerLabel, height } = attributes;
	const blockProps = useBlockProps( { className: 'rjp-map' } );

	const canvasRef = useRef( null );
	const mapRef = useRef( null );
	const markerRef = useRef( null );

	// Create the map once, tear it down on unmount.
	useEffect( () => {
		if ( ! canvasRef.current || mapRef.current ) {
			return undefined;
		}
		const { map, marker } = createMap( canvasRef.current, {
			lat: latitude,
			lng: longitude,
			zoom,
			label: markerLabel,
			interactive: false, // Static preview; position is set via the Inspector.
		} );
		mapRef.current = map;
		markerRef.current = marker;

		return () => {
			map.remove();
			mapRef.current = null;
			markerRef.current = null;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// Push attribute changes into the existing instance.
	useEffect( () => {
		if ( mapRef.current && markerRef.current ) {
			updateMap( mapRef.current, markerRef.current, {
				lat: latitude,
				lng: longitude,
				zoom,
				label: markerLabel,
			} );
		}
	}, [ latitude, longitude, zoom, markerLabel, height ] );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Map settings', 'rjp-blocks' ) }>
					<NumberControl
						label={ __( 'Latitude', 'rjp-blocks' ) }
						value={ latitude }
						step={ 0.0001 }
						min={ -90 }
						max={ 90 }
						onChange={ ( value ) =>
							setAttributes( {
								latitude: parseFloat( value ) || 0,
							} )
						}
						__next40pxDefaultSize
					/>
					<NumberControl
						label={ __( 'Longitude', 'rjp-blocks' ) }
						value={ longitude }
						step={ 0.0001 }
						min={ -180 }
						max={ 180 }
						onChange={ ( value ) =>
							setAttributes( {
								longitude: parseFloat( value ) || 0,
							} )
						}
						__next40pxDefaultSize
					/>
					<RangeControl
						label={ __( 'Zoom', 'rjp-blocks' ) }
						value={ zoom }
						min={ 1 }
						max={ 19 }
						onChange={ ( value ) =>
							setAttributes( { zoom: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Marker label', 'rjp-blocks' ) }
						help={ __(
							'Shown in a popup when the marker is clicked.',
							'rjp-blocks'
						) }
						value={ markerLabel }
						onChange={ ( value ) =>
							setAttributes( { markerLabel: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<RangeControl
						label={ __( 'Map height (px)', 'rjp-blocks' ) }
						value={ height }
						min={ 150 }
						max={ 800 }
						step={ 10 }
						onChange={ ( value ) =>
							setAttributes( { height: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<div
					ref={ canvasRef }
					className="rjp-map__canvas"
					style={ { height: `${ height }px` } }
				/>
			</div>
		</>
	);
}
