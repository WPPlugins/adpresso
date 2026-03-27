import FieldControl from '../components/FieldControl';

const HtmlField = ({ field, value }) => {
	// `value` für 'div'-Typen, `html` für 'html-content'-Typen
	const htmlContent = field.html || value || '';

	return (
		<FieldControl
			label={field.label}
			help={field.description}
			id={field.id}
		>
			<div
				id={field.html_id}
				className={field.html_class}
				dangerouslySetInnerHTML={{ __html: htmlContent }}
			/>
		</FieldControl>
	);
};
export default HtmlField;
