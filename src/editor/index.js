/**
 * Block editor integration for the core Image and Gallery blocks.
 */

import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';

import './attributes';
import './preview';
import './transforms';
import { LightboxPanel } from './lightbox-panel';
import {
	FocalPanel,
	GalleryColumns,
	HideCoreColumns,
	LayoutPanel,
} from './layout-panel';

addFilter(
	'editor.BlockEdit',
	'shivweb-image-gallery/panels',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			const { name, isSelected } = props;

			if (
				! isSelected ||
				( name !== 'core/image' && name !== 'core/gallery' )
			) {
				return <BlockEdit { ...props } />;
			}

			return (
				<>
					<BlockEdit { ...props } />
					<LightboxPanel { ...props } />
					{ name === 'core/gallery' && <LayoutPanel { ...props } /> }
					{ name === 'core/gallery' && (
						<GalleryColumns { ...props } />
					) }
					{ name === 'core/gallery' && <HideCoreColumns /> }
					{ name === 'core/image' && <FocalPanel { ...props } /> }
				</>
			);
		},
		'withShivwebPanels'
	)
);
