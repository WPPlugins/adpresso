const AdFallbackIcon = ({width = '26', height = '26', className = ''}) => (
	<svg
		width={width}
		height={height}
		className={className}
		viewBox="0 0 60 60" fill="#fff" stroke="currentColor">
		<path className="ap-ui-icon-color-base" d="M50 60a10 10 0 0 0 10-10V10A10 10 0 0 0 50 0H10A10 10 0 0 0 0 10v40a10 10 0 0 0 10 10h40z"/>
		<g className="ap-ui-icon-color-contrast">
			<path d="M30 40.544a3 3 0 0 1-3-3c0-3.497 1.362-6.785 3.835-9.258l4.18-4.18c1.339-1.339 2.077-3.12 2.077-5.015s-.738-3.675-2.077-5.014a7.1 7.1 0 0 0-10.03 0 7.04 7.04 0 0 0-2.077 5.014 3 3 0 1 1-6 0c0-3.497 1.362-6.785 3.834-9.257 5.105-5.104 13.411-5.104 18.516 0 2.472 2.472 3.834 5.76 3.834 9.257s-1.362 6.785-3.834 9.257l-4.181 4.18A7.05 7.05 0 0 0 33 37.544a3 3 0 0 1-3 3z"/>
			<circle cx="30" cy="51" r="3"/>
		</g>
	</svg>
);

export default AdFallbackIcon;

