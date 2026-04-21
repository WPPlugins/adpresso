const HeadingField = ( {field} ) => {
	if ( !field.description ) {
		return <h2 className="adpresso-modal-section-subtitle">{field.label}</h2>;
	}

	return (
		<div className="adpresso-field-heading">
			<h2 className="adpresso-modal-section-subtitle">{field.label}</h2>
			<p className="description">{field.description}</p>
		</div>
	);
};
export default HeadingField;
