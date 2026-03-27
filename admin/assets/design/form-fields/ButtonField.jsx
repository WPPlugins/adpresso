import { Button } from '@wordpress/components';
import FieldControl from '../components/FieldControl';

const ButtonField = ({ field }) => {

	return (
		<FieldControl
			label={field.label}
			help={field.description}
			id={field.id}
		>
			<Button
				variant="secondary"
			>
				{field.text || field.label}
			</Button>
		</FieldControl>
	);
};
export default ButtonField;
