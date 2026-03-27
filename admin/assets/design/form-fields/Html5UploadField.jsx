import {useState, useRef} from '@wordpress/element';
import {__} from '@wordpress/i18n';
import Button from '../components/Button'; // Deine Button Komponente
import '../scss/_html5_upload.scss';

const Html5UploadField = ( {field, value, onChange} ) => {
	const [isUploading, setIsUploading] = useState( false );
	const [errorMsg, setErrorMsg]       = useState( '' );
	const fileInputRef                  = useRef( null );

	// Globale WP Variablen holen
	const restUrl  = window.adpressoAdminData?.restUrl || window.adpresso?.restUrl || '/wp-json/';
	const apiNonce = window.adpressoAdminData?.apiNonce || window.adpresso?.apiNonce || '';

	const handleFileChange = ( event ) => {
		const file = event.target.files[0];
		if ( ! file ) {
			return;
		}

		// Validierung auf ZIP
		if ( file.type !== 'application/zip' && file.type !== 'application/x-zip-compressed' && ! file.name.endsWith( '.zip' ) ) {
			setErrorMsg( __( 'Please upload a valid ZIP file.', 'adpresso' ) );
			// Fehler nach 3 Sekunden ausblenden
			setTimeout( () => setErrorMsg( '' ), 3000 );
			return;
		}

		uploadFile( file );
	};

	const uploadFile = ( file ) => {
		setIsUploading( true );
		setErrorMsg( '' );

		const formData = new FormData();
		formData.append( 'file', file );

		fetch( `${restUrl}wp/v2/media`, {
			method:  'POST',
			headers: {
				'X-WP-Nonce':          apiNonce,
				'Content-Disposition': `attachment; filename="${file.name}"`
			},
			body:    formData
		} )
			.then( response => {
				if ( ! response.ok ) {
					throw new Error( 'Upload failed' );
				}
				return response.json();
			} )
			.then( media => {
				// Wir speichern die URL. Falls du die ID brauchst, nimm media.id
				onChange( field.id, media.source_url );
				// Input resetten
				if ( fileInputRef.current ) {
					fileInputRef.current.value = '';
				}
			} )
			.catch( err => {
				console.error( err );
				setErrorMsg( __( 'Upload failed.', 'adpresso' ) );
			} )
			.finally( () => {
				setIsUploading( false );
			} );
	};

	const getFileName = ( url ) => {
		if ( ! url ) {
			return '';
		}
		return url.split( '/' ).pop();
	};

	return (
		<div className="adpresso-html5-upload-wrapper">
			{/* Hidden Input für HTML5 Upload */}
			<input
				type="file"
				accept=".zip,application/zip,application/x-zip-compressed"
				ref={fileInputRef}
				style={{display: 'none'}}
				onChange={handleFileChange}
			/>

			{/* PREVIEW AREA (Konsistent zu ImageUploadField) */}
			<div className="adpresso-html5-preview">
				{isUploading && <span className="spinner is-active" style={{float: 'none', margin: 'auto'}}></span>}

				{! isUploading && value ? (
					<div className="adpresso-file-display">
						<span className="dashicons dashicons-media-archive adpresso-file-icon"></span>
						<span className="adpresso-file-name">{getFileName( value )}</span>
					</div>
				) : (
					! isUploading && (
						<div className="adpresso-image-placeholder">
							{errorMsg ? <span style={{color: '#d63638'}}>{errorMsg}</span> : __( 'No ZIP file selected', 'adpresso' )}
						</div>
					)
				)}
			</div>

			{/* ACTION BUTTONS (Konsistent zu ImageUploadField) */}
			<div className="adpresso-html5-actions">
				<Button
					variant="primary"
					className="adpresso-btn adpresso-btn-action"
					onClick={() => fileInputRef.current.click()}
					disabled={isUploading}
				>
					{isUploading ? __( 'Uploading...', 'adpresso' ) : __( 'Select ZIP file', 'adpresso' )}
				</Button>

				{value && (
					<Button
						variant="destructive"
						className="adpresso-btn adpresso-btn-action"
						isDestructive // Falls dein Button das braucht
						onClick={() => onChange( field.id, '' )}
						disabled={isUploading}
					>
						{__( 'Remove ZIP', 'adpresso' )}
					</Button>
				)}
			</div>
		</div>
	);
};

export default Html5UploadField;
