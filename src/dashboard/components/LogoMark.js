import { getDashboardConfig } from '../context';

export function LogoMark() {
	const logoUrl = getDashboardConfig().logoUrl;

	if ( logoUrl ) {
		return (
			<img
				className="beky-cachepilot-hero__mark-img"
				src={ logoUrl }
				alt=""
				width={ 48 }
				height={ 48 }
				style={ {
					width: '48px',
					height: '48px',
					maxWidth: '48px',
					maxHeight: '48px',
					objectFit: 'contain',
				} }
			/>
		);
	}

	return <span className="beky-cachepilot-hero__mark-fallback">BC</span>;
}
