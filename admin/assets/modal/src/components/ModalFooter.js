import Button from '../../../design/components/Button';
import ButtonGroup from '../../../design/components/ButtonGroup';
import {__} from '@wordpress/i18n';
import PremiumBadge from '../../../design/partials/premium-badge';

const {isPro} = window.adpressoAdminData || {};

const ModalFooter = ( {entityData, onSave, onDelete, onStatusChange, onClone, isDirty, isSaving, isNewItem} ) => {
	const premium = isPro;
	const disabled = !isPro;
	const {status} = entityData;
	const saveLabel = isSaving
		? __( 'Saving...', 'adpresso' )
		: status === 'trash'
			? __( 'Trash', 'adpresso' )
			: status === 'draft'
				? __( 'Save as draft', 'adpresso' )
				: status === 'pending'
					? __( 'Save as pending', 'adpresso' )
					: isNewItem && status === 'publish'
						? __( 'Publish', 'adpresso' )
						: __( 'Save', 'adpresso' );
	const saveVariant = (status === 'trash') ? 'destructive' : 'primary';
	const statusOptions = [
		...(!isNewItem
			? [{key: 'trash', label: __( 'Trash', 'adpresso' ), isDestructive: true}]
			: []),
		{key: 'draft', label: __( 'Draft', 'adpresso' )},
		{key: 'pending', label: __( 'Pending Review', 'adpresso' )},
		{key: 'publish', label: __( 'Published', 'adpresso' )}
	];

	const handleStatusAction = ( newStatus ) => {
		onStatusChange( newStatus );
	};

	const variant = !premium ? 'premium' : 'secondary-invert';
	const button = <Button variant={variant} onClick={onClone} disabled={disabled} className="adpresso-btn adpresso-btn-action">
		{__( 'Clone', 'adpresso' )}
	</Button>;

	return (
		<div className="adpresso-modal-footer">
			<div className="adpresso-footer-left">
				{!premium ? (
					<>
						{button}
						<PremiumBadge/>
					</>
				) : (
					button
				)
				}
			</div>
			<div className="adpresso-footer-center">
				<ButtonGroup
					options={statusOptions}
					value={status}
					onChange={handleStatusAction}
				/>
			</div>
			<div className="adpresso-footer-right">
				<Button
					className="adpresso-btn adpresso-color-accent adpresso-btn-action"
					variant={saveVariant}
					onClick={onSave}
					disabled={!isDirty || isSaving}
				>
					{saveLabel}
				</Button>
			</div>
		</div>
	);
};

export default ModalFooter;
