import { __ } from '@wordpress/i18n';
import { useNavigation } from '../context';
import { TAB_ICONS } from '../constants';
import { getAdminUrls, handleSidebarClick } from '../utils';

export function Sidebar( { activeTab } ) {
	const navigation = useNavigation();
	const urls = getAdminUrls();

	const items = [
		{ tab: 'cache', label: __( 'Cache', 'beky-cache-pilot' ), url: urls.cache },
		{
			tab: 'optimization',
			label: __( 'Optimization', 'beky-cache-pilot' ),
			url: urls.optimization,
		},
		{
			tab: 'asset-unloading',
			label: __( 'Asset Unloading', 'beky-cache-pilot' ),
			url: urls[ 'asset-unloading' ],
		},
		{ tab: 'preload', label: __( 'Preload', 'beky-cache-pilot' ), url: urls.preload },
		{
			tab: 'compatibility',
			label: __( 'Compatibility', 'beky-cache-pilot' ),
			url: urls.compatibility,
		},
		{
			tab: 'performance-audit',
			label: __( 'Performance Audit', 'beky-cache-pilot' ),
			url: urls[ 'performance-audit' ],
		},
		{ tab: 'tools', label: __( 'Tools', 'beky-cache-pilot' ), url: urls.tools },
	];

	return (
		<nav
			className="beky-cachepilot-sidebar"
			aria-label={ __( 'Cache Pilot sections', 'beky-cache-pilot' ) }
		>
			<ul className="beky-cachepilot-sidebar__list">
				{ items.map( ( item ) => {
					if ( ! item.url ) {
						return null;
					}

					const isActive = activeTab === item.tab;

					return (
						<li key={ item.tab }>
							<a
								href={ item.url }
								className={
									'beky-cachepilot-sidebar__item' +
									( isActive ? ' is-active' : '' )
								}
								aria-current={ isActive ? 'page' : undefined }
								onClick={ ( event ) => {
									if ( navigation?.navigate ) {
										handleSidebarClick(
											event,
											item.tab,
											item.url,
											navigation.navigate
										);
									}
								} }
							>
								<span className="beky-cachepilot-sidebar__icon">
									{ TAB_ICONS[ item.tab ] }
								</span>
								<span className="beky-cachepilot-sidebar__label">
									{ item.label }
								</span>
							</a>
						</li>
					);
				} ) }
			</ul>
		</nav>
	);
}
