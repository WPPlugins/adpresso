/**
 * AdPresso - Ads Edit JS
 * ========================================
 * Handles the JS logic for the AdPresso Ads Edit page.
 */
document.addEventListener( 'DOMContentLoaded', () => {

	// Re-initialisation when the ad type select changes
	document.addEventListener('adpresso:adTypeFieldsLoaded', (e) => {
		initializeEventHandlers(e.detail.container);
	});

	function initializeEventHandlers(container = document) {
		console.log('AdPresso JS: Initializing event handlers for container:', container);

		const textareaElement = document.querySelector('#adpresso-editor-text textarea');
		const initialContent = textareaElement ? textareaElement.value : '';
		window.adpresso.htmlEditorTabs.init(initialContent);

		// Image upload JS for image ad type
		const buttons = document.querySelectorAll( '.adpresso-image-upload-button' );
		buttons.forEach( button => {
			button.addEventListener( 'click', ( e ) => {
				e.preventDefault();

				const wrapper = e.target.closest( '.adpresso-image-upload-wrapper' );
				const input = wrapper.querySelector( 'input[type="hidden"]' );
				const preview = wrapper.querySelector( '.adpresso-image-preview' );

				const frame = wp.media.frames.file_frame = wp.media( {
					id:       'adpresso_type_image_wp_media',
					title:    'Select Image',
					multiple: false,
					library:  {
						type: 'image'
					},
					button:   {
						text: 'Insert'
					}
				} );

				frame.on( 'select', () => {
					const attachment = frame.state().get( 'selection' ).first().toJSON();
					input.value = attachment.id;
					preview.innerHTML = `<img src="${attachment.sizes.medium.url}" />`;
				} );

				frame.open();
			} );
		} );

		// Delete image dialog, when deleting an ad
		document.querySelectorAll( '.submitdelete' ).forEach( btn => {
			btn.addEventListener( 'click', function ( e ) {
				const imageId = this.dataset.imageId;
				if ( imageId ) {
					const confirmDelete = confirm( 'This ad uses an image. Do you want to delete the image too?' );
					if ( confirmDelete ) {
						// TODO: AJAX request to delete the image
					}
				}
			} );
		} );

		// HTML 5 Ad type
		const uploadButtons = document.querySelectorAll( '.adpresso-html5-upload-btn' );

		uploadButtons.forEach( function ( button ) {
			button.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				const targetId = button.getAttribute( 'data-target' );
				const target = document.getElementById( targetId );
				let status = null;
				if ( button.parentElement ) {
					status = button.parentElement.querySelector( '.adpresso-html5-status' );
				}

				// Create a media uploader instance
				const uploader = wp.media( {
					title:    'Upload ZIP file',
					button:   {text: 'Select ZIP'},
					multiple: false
				} );

				// After selecting a file, handle the upload
				uploader.on( 'select', function () {
					const attachment = uploader.state().get( 'selection' ).first().toJSON();

					// Only allow ZIP files
					if ( !attachment.url.endsWith( '.zip' ) ) {
						alert( 'Please upload a .zip file' );
						return;
					}

					const data = new URLSearchParams();
					data.append( 'action', 'adpresso_extract_html5_zip' );
					data.append( 'zip_url', attachment.url );
					data.append( 'nonce', adpressoApiSettings.nonce_html5 );

					fetch( ajaxurl, {
						method:      'POST',
						credentials: 'same-origin',
						headers:     {
							'Content-Type': 'application/x-www-form-urlencoded'
						},
						body:        data.toString()
					} )
						.then( response => response.json() )
						.then( resp => {
							if ( resp.success ) {
								if ( target ) {
									target.value = resp.data.directory;
								}
								if ( status ) {
									status.textContent = 'ZIP uploaded to: ' + resp.data.directory;
								}
							} else {
								alert( 'Upload failed: ' + resp.data.message );
							}
						} )
						.catch( error => {
							console.error( error );
							alert( 'Upload failed due to a network error.' );
						} );
				} );

				uploader.open();
			} );
		} );
	}



	// Gutenberg/HTML/Rich Content
	window.adpresso = window.adpresso || {};
	window.adpresso.htmlEditorTabs = (function () {
		let currentEditor = 'text';
		// Saves the content of each editor, to detect unsaved changes.
		const editorStates = {
			text:      '',
			classic:   '',
			gutenberg: ''
		};

		let classicEditorInitialized = false;
		let gutenbergEditorInitialized = false;

		/**
		 * Initialisation of the HTML editor tabs.
		 *
		 * @param {string} [initialValue] Optional initial value for the text editor.
		 */
		function init( initialValue ) {
			const editorTypeInput = document.getElementById( 'adpresso-editor-type' );
			if(!editorTypeInput) {
				return;
			}
			editorStates[currentEditor] = initialValue || '';
			const tabs = document.querySelectorAll( '.adpresso-tab' );
			const containers = document.querySelectorAll( '.adpresso-editor-container' );

			tabs.forEach( ( tab ) => {
				tab.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					const newEditor = this.dataset.editor;
					if ( newEditor === currentEditor ) {
						return;
					}

					if ( detectChanges( currentEditor ) && !confirm( 'There are unsaved changes. Do you really want to change the editor?' ) ) {
						e.preventDefault();
						return;
					}

					switchEditor( newEditor, editorTypeInput, tabs, containers );
				} );
			} );

			// Automatically switch to the initial editor if specified.
			const currentVal = editorTypeInput.value;
			if ( currentVal ) {
				const activeTab = document.querySelector( `.adpresso-editor-tab[data-editor="${currentVal}"]` );
				if ( activeTab ) {
					activeTab.click();
				}
			}
		}

		/**
		 * Switches the editor type and updates the UI accordingly.
		 *
		 * @param {string} newEditor
		 * @param {HTMLElement} editorTypeInput
		 * @param {NodeList} tabs
		 * @param {NodeList} containers
		 */
		function switchEditor( newEditor, editorTypeInput, tabs, containers ) {
			editorTypeInput.value = newEditor;
			tabs.forEach( ( t ) => {
				t.classList.toggle( 'active', t.dataset.editor === newEditor );
			} );
			containers.forEach( ( container ) => {
				container.classList.toggle( 'active', container.dataset.editor === newEditor );
			} );

			editorStates[currentEditor] = getCurrentContent( currentEditor );
			currentEditor = newEditor;

			if ( newEditor === 'classic' && !classicEditorInitialized ) {
				initClassicEditor();
				classicEditorInitialized = true;
			}
			if ( newEditor === 'gutenberg' && !gutenbergEditorInitialized ) {
				window.adpresso.initGutenbergEditor();
				gutenbergEditorInitialized = true;
			}
		}

		/**
		 * Compares the current content of the specified editor with the previously saved value.
		 *
		 * @param {string} editor
		 * @returns {boolean} true, when the content has changed, false otherwise.
		 */
		function detectChanges( editor ) {
			const current = getCurrentContent( editor );
			const previous = editorStates[editor] || '';
			return current !== previous;
		}

		/**
		 * Get the current content of the specified editor.
		 *
		 * @param {string} editor
		 * @returns {string} HTML content of the editor.
		 */
		function getCurrentContent( editor ) {
			switch ( editor ) {
				case 'text': {
					const textArea = document.getElementById( 'adpresso-editor-textarea' );
					return textArea ? textArea.value : '';
				}
				case 'classic': {
					return window.tinyMCE && window.tinyMCE.get( 'adpresso-classic-editor-textarea' )
						? window.tinyMCE.get( 'adpresso-classic-editor-textarea' ).getContent()
						: '';
				}
				case 'gutenberg': {
					return wp.blocks && wp.data && wp.data.select && wp.blocks.serialize && wp.data.select( 'core/block-editor' ).getBlocks
						? wp.blocks.serialize( wp.data.select( 'core/block-editor' ).getBlocks() )
						: '';
				}
				default:
					return '';
			}
		}

		/**
		 * Initialises the Classic Editor (TinyMCE) for the Classic Editor tab.
		 */
		function initClassicEditor() {
			const textareaId = 'adpresso-classic-editor-textarea';
			const classicContainer = document.getElementById( 'adpresso-editor-classic' );
			const contentInput = document.getElementById( 'adpresso-classic-content' );
			if ( classicContainer ) {
				const initialContent = contentInput.value || '';
				classicContainer.innerHTML = `<textarea id="${textareaId}" name="adpresso_ad[content_classic]"></textarea>`;
				wp.editor.initialize( textareaId, {
					tinymce:      {
						wpautop: true,
						setup:   function ( editor ) {
							editor.on( 'init', function () {
								editor.setContent( initialContent );
							} );

							editor.on( 'change', function () {
								contentInput.value = editor.getContent();
							} );
						},
						height:  300
					},
					quicktags:    true,
					mediaButtons: true
				} );
			}
		}

		return {
			init,
			getCurrentContent
		};
	})();
} );
