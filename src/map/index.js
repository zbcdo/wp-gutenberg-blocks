/**
 * Client-side registration for the rjp/map block.
 *
 * This is a static block: save() writes a data-annotated container that both
 * the front-end view script and the editor hydrate into a live Leaflet map.
 */
import { registerBlockType } from '@wordpress/blocks';

import './style.scss';

import metadata from './block.json';
import Edit from './edit';
import save from './save';

registerBlockType( metadata.name, {
	edit: Edit,
	save,
} );
