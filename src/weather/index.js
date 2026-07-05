/**
 * Client-side registration for the rjp/weather block.
 */
import { registerBlockType } from '@wordpress/blocks';

import './style.scss';

import metadata from './block.json';
import Edit from './edit';

registerBlockType( metadata.name, {
	edit: Edit,
	// Dynamic block: markup is produced by render.php, so there is no save().
	save: () => null,
} );
