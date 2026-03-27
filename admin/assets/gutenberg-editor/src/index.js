/**
 * AdPresso - Gutenberg HTML Editor
 * ========================================
 *
 */

import {createRoot, useState, useEffect} from '@wordpress/element';
import {BlockEditorProvider, BlockList, WritingFlow, ObserveTyping, BlockTools} from '@wordpress/block-editor';
import {parse, serialize} from '@wordpress/blocks';
import {SlotFillProvider, DropZoneProvider} from '@wordpress/components';
import {ShortcutProvider} from '@wordpress/keyboard-shortcuts';
import {__experimentalMainDashboardButton as MainDashboardButton} from '@wordpress/edit-post';

const {registerCoreBlocks} = wp.blockLibrary;
// const {SlotFillProvider, DropZoneProvider} = wp.components;

// CSS-Imports
import '@wordpress/edit-post/build-style/style.css';
import '@wordpress/block-library/build-style/style.css';
import '@wordpress/components/build-style/style.css';

function initGutenbergEditor() {
	const container = document.getElementById( 'adpresso-gutenberg-editor' );
	const contentInput = document.getElementById( 'adpresso-gutenberg-content' );

	if ( !container || !contentInput ) {
		return;
	}

	registerCoreBlocks();

	let initialBlocks;

	try {
		initialBlocks = parse( contentInput.value || '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->', {
			__unstableSkipClientIdCleanup: true // ClientIds behalten
		} );
	} catch ( error ) {
		console.error( 'Fehler beim Parsen des Gutenberg-Inhalts: ', error );
		initialBlocks = parse( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' );
	}

	const App = () => {
		const [blocks, setBlocks] = useState( initialBlocks );

		const debouncedSetContent = useDebounce( () => {
			if ( contentInput ) {
				contentInput.value = serialize( blocks );
			}
		}, 250 );

		useEffect( () => {
			debouncedSetContent();
		}, [blocks, debouncedSetContent] );

		return (
			<ShortcutProvider>
				<SlotFillProvider>
					<DropZoneProvider>
						<BlockEditorProvider
							value={blocks}
							onChange={setBlocks}
							settings={{
								templateLock:                           false,
								__experimentalFeatures:                 true,
								__experimentalCanUserUseUnfilteredHTML: true,
								__experimentalSetIsInserterOpened:      false,
								__experimentalSetIsListViewOpened:      false
							}}
						>
							<MainDashboardButton>Toggle</MainDashboardButton>
							<BlockTools>
								<div className="edit-post-visual-editor">
									<WritingFlow>
										<ObserveTyping>
											<BlockList/>
										</ObserveTyping>
									</WritingFlow>
								</div>
							</BlockTools>
						</BlockEditorProvider>
					</DropZoneProvider>
				</SlotFillProvider>
			</ShortcutProvider>
		);
	};

	createRoot( container ).render( <App/> );
}

window.adpresso = window.adpresso || {};
window.adpresso.initGutenbergEditor = initGutenbergEditor;
