import {
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { Button, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { configureApiFetch, getDashboard, purgePageCache } from './api';
import { NavigationContext } from './context';
import { LogoMark } from './components/LogoMark';
import { OverviewCards } from './components/OverviewCards';
import { Sidebar } from './components/Sidebar';
import { SystemStatus } from './components/SystemStatus';
import { useToast } from './components/ToastProvider';
import { VALID_TABS } from './constants';
import { AssetUnloadingTab } from './tabs/AssetUnloadingTab';
import { CacheTab } from './tabs/CacheTab';
import { CompatibilityTab } from './tabs/CompatibilityTab';
import { OptimizationTab } from './tabs/OptimizationTab';
import { PerformanceAuditTab } from './tabs/PerformanceAuditTab';
import { PreloadTab } from './tabs/PreloadTab';
import { RefreshDashboardPanel } from './tabs/ToolsTab';
import {
	getInitialTab,
	scrollDashboardIntoView,
	tabFromLocation,
} from './utils';

const TAGLINE = __(
	'Safe WordPress caching for builders and stores',
	'beky-cache-pilot'
);

function TabContent( { tab, payload, onSaved } ) {
	switch ( tab ) {
		case 'optimization':
			return (
				<OptimizationTab settings={ payload.settings } onSaved={ onSaved } />
			);
		case 'asset-unloading':
			return (
				<AssetUnloadingTab
					settings={ payload.settings }
					onSaved={ onSaved }
				/>
			);
		case 'preload':
			return (
				<PreloadTab
					settings={ payload.settings }
					preload={ payload.preload }
					onSaved={ onSaved }
				/>
			);
		case 'compatibility':
			return <CompatibilityTab builders={ payload.builders } />;
		case 'performance-audit':
			return <PerformanceAuditTab settings={ payload.settings } />;
		case 'tools':
			return (
				<div className="beky-cachepilot-tools-layout">
					<SystemStatus system={ payload.system } />
					<RefreshDashboardPanel onReload={ onSaved } />
				</div>
			);
		default:
			return (
				<CacheTab
					settings={ payload.settings }
					cache={ payload.cache }
					onSaved={ onSaved }
				/>
			);
	}
}

export function App() {
	const toast = useToast();
	const [ activeTab, setActiveTab ] = useState( getInitialTab );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ payload, setPayload ] = useState( null );
	const [ purging, setPurging ] = useState( false );
	const [ refreshing, setRefreshing ] = useState( false );
	const hasScrolled = useRef( false );

	const loadDashboard = useCallback( async () => {
		configureApiFetch();
		const data = await getDashboard();
		setPayload( data );
		return data;
	}, [] );

	const reload = useCallback( async () => {
		setLoading( true );
		setError( null );

		try {
			await loadDashboard();
		} catch ( err ) {
			setError(
				err?.message ||
					__( 'Could not load dashboard.', 'beky-cache-pilot' )
			);
		} finally {
			setLoading( false );
		}
	}, [ loadDashboard ] );

	useEffect( () => {
		reload();
	}, [ reload ] );

	useEffect( () => {
		const onPopState = () => {
			const tab = tabFromLocation( window.location.href ) || getInitialTab();
			if ( VALID_TABS.has( tab ) ) {
				setActiveTab( tab );
				scrollDashboardIntoView();
			}
		};

		window.addEventListener( 'popstate', onPopState );
		return () => window.removeEventListener( 'popstate', onPopState );
	}, [] );

	useEffect( () => {
		if ( ! loading && ! hasScrolled.current ) {
			hasScrolled.current = true;
			scrollDashboardIntoView();
		}
	}, [ loading ] );

	const navigate = useCallback(
		( tab, url ) => {
			if ( ! VALID_TABS.has( tab ) || tab === activeTab ) {
				return;
			}

			setActiveTab( tab );
			window.history.pushState( { bekyCachepilotTab: tab }, '', url );
			scrollDashboardIntoView();
		},
		[ activeTab ]
	);

	const refresh = useCallback( async () => {
		setRefreshing( true );
		try {
			await loadDashboard();
			toast.success( __( 'Dashboard refreshed.', 'beky-cache-pilot' ) );
		} catch ( err ) {
			toast.error(
				err?.message || __( 'Refresh failed.', 'beky-cache-pilot' )
			);
		} finally {
			setRefreshing( false );
		}
	}, [ loadDashboard, toast ] );

	const clearCache = useCallback( async () => {
		setPurging( true );
		try {
			await purgePageCache();
			await loadDashboard();
			toast.success( __( 'Page cache cleared.', 'beky-cache-pilot' ) );
		} catch ( err ) {
			toast.error( err?.message || __( 'Purge failed.', 'beky-cache-pilot' ) );
		} finally {
			setPurging( false );
		}
	}, [ loadDashboard, toast ] );

	if ( loading ) {
		return (
			<div className="beky-cachepilot-shell beky-cachepilot-shell--loading">
				<div className="beky-cachepilot-loading">
					<Spinner />
					<p>{ __( 'Loading dashboard…', 'beky-cache-pilot' ) }</p>
				</div>
			</div>
		);
	}

	if ( error || ! payload ) {
		return (
			<div className="beky-cachepilot-shell beky-cachepilot-shell--error">
				<div className="beky-cachepilot-error">
					<h2>{ __( 'Dashboard unavailable', 'beky-cache-pilot' ) }</h2>
					<p>{ error }</p>
					<Button
						variant="primary"
						className="beky-cachepilot-btn"
						onClick={ reload }
					>
						{ __( 'Retry', 'beky-cache-pilot' ) }
					</Button>
				</div>
			</div>
		);
	}

	return (
		<NavigationContext.Provider value={ { navigate } }>
			<div
				className="beky-cachepilot-dashboard-unit"
				id="beky-cachepilot-dashboard-top"
			>
				<header className="beky-cachepilot-page-header">
					<div className="beky-cachepilot-page-header__top">
						<div className="beky-cachepilot-page-header__brand">
							<div
								className="beky-cachepilot-hero__mark"
								aria-hidden="true"
							>
								<LogoMark />
							</div>
							<div className="beky-cachepilot-page-header__titles">
								<h1 className="beky-cachepilot-title">
									{ __( 'Cache Pilot', 'beky-cache-pilot' ) }
									<span className="beky-cachepilot-version">
										v{ payload.system.pluginVersion }
									</span>
								</h1>
								<p className="beky-cachepilot-subtitle">{ TAGLINE }</p>
							</div>
						</div>
						<div className="beky-cachepilot-page-header__actions">
							<Button
								variant="primary"
								className="beky-cachepilot-btn"
								onClick={ refresh }
								disabled={ purging || refreshing }
								isBusy={ refreshing }
							>
								{ refreshing ? (
									<>
										<Spinner />
										{ __( 'Refreshing…', 'beky-cache-pilot' ) }
									</>
								) : (
									__( 'Refresh', 'beky-cache-pilot' )
								) }
							</Button>
							<Button
								variant="primary"
								className="beky-cachepilot-btn"
								onClick={ clearCache }
								disabled={ purging || refreshing }
								isBusy={ purging }
							>
								{ purging ? (
									<>
										<Spinner />
										{ __( 'Clearing…', 'beky-cache-pilot' ) }
									</>
								) : (
									__( 'Clear cache', 'beky-cache-pilot' )
								) }
							</Button>
						</div>
					</div>
					<OverviewCards
						settings={ payload.settings }
						cache={ payload.cache }
						builders={ payload.builders }
					/>
				</header>

				<div className="beky-cachepilot-layout">
					<Sidebar activeTab={ activeTab } />
					<main className="beky-cachepilot-main">
						<div className="beky-cachepilot-main-card">
							<div className="beky-cachepilot-tab-body">
								<TabContent
									tab={ activeTab }
									payload={ payload }
									onSaved={ loadDashboard }
								/>
							</div>
						</div>
					</main>
				</div>
			</div>
		</NavigationContext.Provider>
	);
}
