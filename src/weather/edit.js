/**
 * Editor UI for the rjp/weather block.
 *
 * The visible output is produced server-side and previewed with
 * <ServerSideRender>, so the editor and front end stay in sync and there is
 * no duplicated markup logic on the client.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	ToggleControl,
	/* eslint-disable @wordpress/no-unsafe-wp-apis */
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	/* eslint-enable @wordpress/no-unsafe-wp-apis */
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	const { location, units, showForecast } = attributes;
	const blockProps = useBlockProps();

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Weather settings', 'rjp-blocks' ) }>
					<TextControl
						label={ __( 'Location', 'rjp-blocks' ) }
						help={ __(
							'A city as "City,CC" (e.g. "Berlin,DE") or coordinates as "lat,long".',
							'rjp-blocks'
						) }
						value={ location }
						onChange={ ( value ) =>
							setAttributes( { location: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>

					<ToggleGroupControl
						label={ __( 'Units', 'rjp-blocks' ) }
						value={ units }
						isBlock
						onChange={ ( value ) =>
							setAttributes( { units: value } )
						}
						__nextHasNoMarginBottom
					>
						<ToggleGroupControlOption
							value="metric"
							label={ __( 'Metric (°C)', 'rjp-blocks' ) }
						/>
						<ToggleGroupControlOption
							value="imperial"
							label={ __( 'Imperial (°F)', 'rjp-blocks' ) }
						/>
					</ToggleGroupControl>

					<ToggleControl
						label={ __( 'Show 3-day forecast', 'rjp-blocks' ) }
						help={
							showForecast
								? __(
										'Showing today plus the next 3 days.',
										'rjp-blocks'
								  )
								: __( 'Showing today only.', 'rjp-blocks' )
						}
						checked={ showForecast }
						onChange={ ( value ) =>
							setAttributes( { showForecast: value } )
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<ServerSideRender
					block="rjp/weather"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
