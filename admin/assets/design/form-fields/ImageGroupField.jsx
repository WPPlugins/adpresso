import '../scss/_image_group.scss';
import FieldControl from '../components/FieldControl';
import PremiumBadge from '../partials/premium-badge';

const ImageGroupField = ( {field, value, onChange} ) => {
	const options = field.options || {};

	return (
		<FieldControl id={field.id} label={field.label} premium={field.premium} help={field.description} link={field.link}>
			<div className="adpresso-image-group-container">
				{Object.entries( options ).map( ( [key, option] ) => {
					const isActive = key === value;
					const classNames = `${isActive ? 'is-active' : ''}`;
					let svgHtml = option.image;

					if ( isActive ) {
						svgHtml = svgHtml.replace( 'adpresso-icon-unselected', 'adpresso-icon-selected' );
					}

					return (
						<>
							<button
								key={key}
								type="button"
								className={`adpresso-image-group-item ${isActive ? 'is-active' : ''} ${option.premium ? 'is-premium is-disabled' : ''}`}
								onClick={() => onChange( field.id, key )}
								aria-pressed={isActive}
								title={option.label}
							>
								<span
									className={`adpresso-image-group-item__image`}
									dangerouslySetInnerHTML={{__html: svgHtml}}
								/>
								<span className={`adpresso-image-group-item__label ${isActive ? 'adpresso-badge adpresso-color-active' : ''}`}>{option.label}</span>
								{option.premium && <PremiumBadge/>}
							</button>
						</>
					);
				} )}
			</div>
		</FieldControl>
	);
};

export default ImageGroupField;
