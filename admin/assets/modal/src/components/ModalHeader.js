import {useState, useEffect} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import TextField from '../../../design/form-fields/TextField';
import Button from '../../../design/components/Button';
import CloseIcon from '../../../design/icons/CloseIcon';
import BackIcon from '../../../design/icons/BackIcon';
import PreIcon from '../../../design/icons/PreIcon';
import FullScreenIcon from '../../../design/icons/FullScreenIcon';
import FullScreenCloseIcon from '../../../design/icons/FullScreenCloseIcon';

/**
 * "Back to placement #12": the entity type is translated as a whole word, not cut from the slug.
 */
const backLabel = ( {entityType, entityId} ) => {
	const types = {
		/* translators: %d: ad ID */
		ads:        __( 'Back to ad #%d', 'adpresso' ),
		/* translators: %d: group ID */
		groups:     __( 'Back to group #%d', 'adpresso' ),
		/* translators: %d: placement ID */
		placements: __( 'Back to placement #%d', 'adpresso' ),
	};

	return sprintf( types[entityType] || __( 'Back', 'adpresso' ), entityId );
};

const ModalHeader = ( {entityData, onTitleChange, onNavigate, onClose, isPrevDisabled, isNextDisabled, onNavigateBack, previousEntity, onRefresh, setIsFullscreen, isFullscreen, showFullscreen = true} ) => {
	const [title, setTitle] = useState( entityData.title || '' );

	// Effect to update the local title state if the entity changes (e.g., via prev/next navigation)
	useEffect( () => {
		setTitle( entityData.title || '' );
	}, [entityData.title] );

	const handleTitleChange = ( newTitle ) => {
		setTitle( newTitle );
		// Pass the change up to the parent component to mark the form as "dirty"
		onTitleChange( newTitle );
	};

	const titleFieldConfig = {
		id:          'adpresso-modal-title-input',
		label:       '',
		placeholder: __( 'Enter title here', 'adpresso' ),
		type:        'text'
	};

	return (
		<div className="adpresso-modal-header">
			{previousEntity ? (
				<div className="adpresso-modal-navigation adpresso-modal-navigation-back">
					{/* Invisible prev/next buttons give the back button exactly their size. */}
					<span className="adpresso-modal-navigation-back__size" aria-hidden="true" inert="">
						<Button icon={<BackIcon />} className="adpresso-square-btn" tabIndex={-1} />
						<Button icon={<PreIcon />} className="adpresso-square-btn" tabIndex={-1} />
					</span>
					<Button
						onClick={onNavigateBack}
						className="adpresso-btn adpresso-btn-action adpresso-modal-navigation-back__button"
						variant="secondary-invert"
						label={backLabel( previousEntity )}
						title={backLabel( previousEntity )}>
						{__( 'Back', 'adpresso' )}
					</Button>
				</div>
			) : (
				<div className="adpresso-modal-navigation">
					<Button
						icon={<BackIcon />}
						className="adpresso-square-btn adpresso-color-button-secondary-invert"
						label={__( 'Previous Item', 'adpresso' )}
						onClick={() => onNavigate( 'prev' )}
						disabled={isPrevDisabled}
					/>
					<Button
						icon={<PreIcon />}
						className="adpresso-square-btn adpresso-color-button-secondary-invert"
						label={__( 'Next Item', 'adpresso' )}
						onClick={() => onNavigate( 'next' )}
						disabled={isNextDisabled}
					/>
				</div>
			)}

			<div className="adpresso-modal-title">
				<TextField
					field={titleFieldConfig}
					value={title}
					onChange={( fieldId, newTitle ) => handleTitleChange( newTitle )}
				/>
			</div>

			<div className="adpresso-modal-navigation">
				{showFullscreen && (
					<Button
						icon={isFullscreen ? <FullScreenCloseIcon /> : <FullScreenIcon />}
						variant="primary"
						className="adpresso-square-btn adpresso-color-button-secondary-invert"
						label={isFullscreen ? __('Exit fullscreen', 'adpresso') : __('Fullscreen', 'adpresso')}
						onClick={() => setIsFullscreen(v => !v)}
					/>
				)}
				<Button
					icon={<CloseIcon />}
					variant="primary"
					className="adpresso-square-btn adpresso-color-button-secondary-invert"
					label={__( 'Close', 'adpresso' )}
					onClick={onClose}
				/>

				<Button
					icon="update"
					className="adpresso-square-btn adpresso-color-button-secondary-invert adpresso-hide"
					label={__('Refresh Data', 'adpresso')}
					onClick={onRefresh}
					isSecondary
				/>
			</div>
		</div>
	);
};

export default ModalHeader;
