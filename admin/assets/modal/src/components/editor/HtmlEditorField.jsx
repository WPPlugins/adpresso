import {useState} from '@wordpress/element';
import {__} from '@wordpress/i18n';
import ButtonGroup from '../../../../design/components/ButtonGroup';
import CodeMirrorEditor from '../editor/CodeMirrorEditor';
import ClassicEditor from '../editor/ClassicEditor';
// import GutenbergEditor from '../editor/GutenbergEditor';
import './GutenbergEditor.scss'; // Eigenes SCSS für das Layout

const HtmlEditorField = ( {field, value, onChange} ) => {
	const [activeEditor, setActiveEditor] = useState( 'text' );

	const editorOptions = [
		{key: 'text', label: __( 'Plain Text', 'adpresso' )},
		{key: 'classic', label: __( 'Classic Editor', 'adpresso' )}
		// { key: 'gutenberg', label: __('Block Editor', 'adpresso') },
	];

	return (
		<div className="adpresso-html-editor-field">
			<ButtonGroup
				options={editorOptions}
				value={activeEditor}
				onChange={setActiveEditor}
			/>
			<div className="adpresso-editor-content-wrapper">
				<div style={{display: activeEditor === 'text' ? 'block' : 'none'}}>
					<CodeMirrorEditor
						value={value}
						onChange={( newValue ) => {
							if ( activeEditor === 'text' ) {
								onChange( field.id, newValue );
							}
						}}
						isActive={activeEditor === 'text'}
					/>
				</div>
				<div style={{display: activeEditor === 'classic' ? 'block' : 'none'}}>
					<ClassicEditor
						value={value}
						onChange={( newValue ) => {
							if ( activeEditor === 'classic' ) {
								onChange( field.id, newValue );
							}
						}}
						isActive={activeEditor === 'classic'}
					/>
				</div>
			</div>
		</div>
	);
};

export default HtmlEditorField;
