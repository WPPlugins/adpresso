import {useState, useEffect} from '@wordpress/element';
import {__} from '@wordpress/i18n';
import TextField from '../../../design/form-fields/TextField';
import Button from '../../../design/components/Button';
import CloseIcon from '../../../design/icons/CloseIcon';
import BackIcon from '../../../design/icons/BackIcon';
import PreIcon from '../../../design/icons/PreIcon';
import FullScreenIcon from '../../../design/icons/FullScreenIcon';
import FullScreenCloseIcon from '../../../design/icons/FullScreenCloseIcon';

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
				<div className="adpresso-modal-navigation-back">
					<Button
						onClick={onNavigateBack}
						className="adpresso-btn adpresso-btn-action"
						variant="secondary-invert">
						{`${__( 'Back to', 'adpresso' )} ${previousEntity.entityType.slice( 0, - 1 )} #${previousEntity.entityId}`}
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
