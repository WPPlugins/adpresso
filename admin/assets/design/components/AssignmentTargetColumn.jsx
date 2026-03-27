import {useState} from '@wordpress/element';
import {Spinner} from '@wordpress/components';
import {__, sprintf} from '@wordpress/i18n';
import './AssignmentTargetColumn.scss';
import EditableLinkedItem from './EditableLinkItem';
import TextInput from './TextInput';
import Checkbox from './Checkbox';

// Eine neue Unter-Komponente für eine einzelne Placement-Karte
const PlacementCard = ( {placement, isAssigned, onAssignmentChange, activeContext} ) => {
	// Lokaler State, um zu steuern, ob der "Ersetzen"-Modus aktiv ist
	const [isReplacing, setIsReplacing] = useState( false );

	const isOccupiedByOther = placement.item_id !== 0 && placement.item_id !== activeContext?.id;
	const isOccupied = placement.item_id !== 0 && placement.id !== activeContext.id && !isAssigned;
	const showReplaceLink = isOccupiedByOther && !isAssigned;
	const isDisabled = showReplaceLink;

	const handleCheckboxChange = ( isChecked ) => {
		const action = isChecked ? 'assign_to_placement' : 'unassign_from_placement';
		onAssignmentChange( {action, placementId: placement.id} );

		// Setze den Ersetzen-Modus zurück, falls der Haken entfernt wird
		if ( !isChecked ) {
			setIsReplacing( false );
		}
	};

	const handleReplaceClick = ( e ) => {
		e.preventDefault();
		// 1. Aktiviere den lokalen "Ersetzen"-Modus.
		setIsReplacing( true );
		// 2. Sende die "Zuweisen"-Aktion an die Elternkomponente.
		// Das führt dazu, dass `isAssigned` beim nächsten Render `true` wird.
		onAssignmentChange( {action: 'assign_to_placement', placementId: placement.id} );
	};


	return (
		<div
			className={`adpresso-card adpresso-card--placement ${isAssigned ? 'is-assigned' : ''} ${isDisabled ? 'is-disabled' : ''} ${showReplaceLink ? 'has-replace' : ''}`}
			role="listitem"
			data-entity-type="placement"
			data-entity-id={placement.id}
		>
			<div className="adpresso-card__checkbox">
				<Checkbox
					checked={isAssigned}
					onChange={handleCheckboxChange}
					disabled={isDisabled}
					variantClass="adpresso-color-accent"
				/>
			</div>


			<span
				className="adpresso-card__type-image"
				aria-hidden="true"
				dangerouslySetInnerHTML={{__html: placement.image}}
			/>

			<div className="adpresso-card__main">
				<span className="adpresso-card__title">{placement.title}</span>
				<span className="adpresso-card__meta">{placement.type_label}</span>

				<div className="adpresso-card__notice" role="note">
					{showReplaceLink && (
						<>
							<span className="dashicons dashicons-info" aria-hidden="true"></span>
							<a
								href="#"
								className="adpresso-card__notice-action"
								onClick={handleReplaceClick}
							>
								{__( 'Replace assigned item', 'adpresso' )}
							</a>
						</>
					)}
					<EditableLinkedItem
						label={__( '', 'adpresso' )}
						buttonText={__( 'Edit', 'adpresso' )}
						entityType="placements"
						entityId={placement.id}
						element="link"
					/>
				</div>
			</div>
		</div>
	);
};

const TargetColumn = ( {placements, activeContext, assignments, onAssignmentChange, isTargetLoading, onSearchChange, searchQuery} ) => {

	if ( !activeContext ) {
		return (
			<div className="adpresso-assignment-target-column is-empty">
				<p className="adpresso-no-items-notice">{__( 'Select an option on the left.', 'adpresso' )}</p>
			</div>
		);
	}

	if ( isTargetLoading ) {
		return (
			<div className="adpresso-assignment-target-column is-loading">
				<Spinner/>
			</div>
		);
	}

	return (
		<section className="adpresso-assignment__column adpresso-assignment__column--target">

			<div className="adpresso-assignment__section adpresso-assignment__section--groups">
				<div className="adpresso-assignment__section-header">
					<div className="adpresso-assignment__search">
						<TextInput
							placeholder={__( 'Search placements', 'adpresso' )}
							value={searchQuery}
							onChange={onSearchChange}
						/>
					</div>
				</div>

				{/* Stage 1: Kein activeContext -> Placeholder */}
				{!activeContext && (
					<div className="adpresso-assignment__placeholder" aria-live="polite">
						{__( 'Select an option on the left', 'adpresso' )}
					</div>
				)}

				{/* Loading */}
				{activeContext && isTargetLoading && (
					<div className="adpresso-assignment__loading" aria-live="polite">
						{__( 'Loading placements…', 'adpresso' )}
					</div>
				)}

				{/* Liste */}
				{activeContext && !isTargetLoading && (
					<>
						<div className="adpresso-assignment__section-body">
							<div className="adpresso-card-list adpresso-card-list--placements" role="list">
								{placements.length === 0 && (
									<p className="adpresso-empty-notice">
										{__( 'No placements available.', 'adpresso' )}
									</p>
								)}

								{placements.map( ( placement ) => (
									<PlacementCard
										key={placement.id}
										placement={placement}
										isAssigned={assignments.placementIds.includes( placement.id )}
										onAssignmentChange={onAssignmentChange}
										activeContext={activeContext}
									/>
								) )}
							</div>
						</div>
						<footer className="adpresso-assignment__section-footer">
							{/*<button type="button" className="adpresso-btn adpresso-color-primary adpresso-btn-action">*/}
							{/*	+ {__( 'Create placement', 'adpresso' )}*/}
							{/*</button>*/}
						</footer>
					</>
				)}
			</div>
		</section>
	);
};

export default TargetColumn;
