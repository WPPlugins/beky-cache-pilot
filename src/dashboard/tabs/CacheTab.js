import { useState } from '@wordpress/element';
import { Button, Spinner, TextControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { purgePageCache, warmPageCache } from '../api';
import { Panel } from '../components/Panel';
import { SettingRow } from '../components/SettingRow';
import { StatGrid } from '../components/StatGrid';
import { useToast } from '../components/ToastProvider';
import { useSaveSettings } from '../hooks/useSettings';

export function CacheTab( { settings, cache, onSaved } ) {
	const toast = useToast();
	const saveSetting = useSaveSettings( onSaved );
	const [ saving, setSaving ] = useState( false );
	const [ purging, setPurging ] = useState( false );
	const [ warming, setWarming ] = useState( false );

	const persist = async ( patch ) => {
		setSaving( true );
		try {
			await saveSetting( patch );
		} finally {
			setSaving( false );
		}
	};

	const sizeMb = ( Number( cache.total_bytes || 0 ) / 1048576 ).toFixed( 2 );

	return (
		<div className="beky-cachepilot-tab-layout">
			<StatGrid
				className="beky-cachepilot-grid--four"
				items={ [
					{
						label: __( 'Cached HTML files', 'beky-cache-pilot' ),
						value: cache.file_count ?? 0,
						tone: Number( cache.file_count ) > 0 ? 'success' : 'default',
					},
					{
						label: __( 'Approx. size (MB)', 'beky-cache-pilot' ),
						value: sizeMb,
						meta: __( 'On-disk cache footprint', 'beky-cache-pilot' ),
					},
					{
						label: __( 'Storage writable', 'beky-cache-pilot' ),
						value: cache.writable
							? __( 'Yes', 'beky-cache-pilot' )
							: __( 'No', 'beky-cache-pilot' ),
						tone: cache.writable ? 'success' : 'danger',
					},
					{
						label: __( 'Cache location', 'beky-cache-pilot' ),
						value: cache.storage_source || '—',
						meta: String( cache.root || '' ),
					},
				] }
			/>

			<div className="beky-cachepilot-panels beky-cachepilot-panels--grid">
				<Panel
					title={ __( 'Full page cache', 'beky-cache-pilot' ) }
					description={ __(
						'Generate and serve static HTML for eligible front-end requests. Cart, checkout, and previews always bypass the cache.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __( 'Enable full page cache', 'beky-cache-pilot' ) }
						help={ __(
							'Cached pages skip PHP theme rendering on HIT, reducing TTFB and server load.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.full_page_cache_enabled }
						onChange={ ( value ) =>
							persist( { full_page_cache_enabled: value } )
						}
						disabled={ saving }
					/>
					<div className="beky-cachepilot-field-stack">
						<SettingRow
							label={ __(
								'Serve cache to logged-in users',
								'beky-cache-pilot'
							) }
							help={ __(
								'When enabled, logged-in visitors can receive cache HITs. The admin bar is injected dynamically and is not stored in cache files.',
								'beky-cache-pilot'
							) }
							checked={ !! settings.full_page_cache_serve_logged_in }
							onChange={ ( value ) =>
								persist( { full_page_cache_serve_logged_in: value } )
							}
							disabled={ saving || ! settings.full_page_cache_enabled }
						/>
						<TextControl
							label={ __( 'Cache lifetime (seconds)', 'beky-cache-pilot' ) }
							type="number"
							min={ 60 }
							value={ String(
								settings.full_page_cache_lifetime ?? 3600
							) }
							onChange={ ( value ) =>
								persist( {
									full_page_cache_lifetime: parseInt( value, 10 ) || 60,
								} )
							}
							disabled={ saving }
						/>
						<TextControl
							label={ __(
								'Excluded query parameters (comma-separated)',
								'beky-cache-pilot'
							) }
							help={ __(
								'Requests with these query vars bypass the cache.',
								'beky-cache-pilot'
							) }
							value={ String(
								settings.full_page_cache_excluded_query_vars ?? ''
							) }
							onChange={ ( value ) =>
								persist( {
									full_page_cache_excluded_query_vars: value,
								} )
							}
							disabled={ saving }
						/>
					</div>
				</Panel>

				<Panel
					title={ __( 'Cache warming', 'beky-cache-pilot' ) }
					description={ __(
						'Pre-generate cache files for key URLs and warm pages after content updates.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __( 'Enable cache warming', 'beky-cache-pilot' ) }
						help={ __(
							'Periodically pre-generates cache files for key public URLs.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.full_page_cache_warming_enabled }
						onChange={ ( value ) =>
							persist( { full_page_cache_warming_enabled: value } )
						}
						disabled={ saving }
					/>
					<div className="beky-cachepilot-field-stack">
						<SettingRow
							label={ __(
								'Warm cache after content updates',
								'beky-cache-pilot'
							) }
							help={ __(
								'After a published page is saved, purge its cache and request a fresh copy.',
								'beky-cache-pilot'
							) }
							checked={ !! settings.full_page_cache_warm_on_publish }
							onChange={ ( value ) =>
								persist( { full_page_cache_warm_on_publish: value } )
							}
							disabled={ saving }
						/>
					</div>
					<div className="beky-cachepilot-button-row beky-cachepilot-button-row--stacked">
						<Button
							variant="primary"
							className="beky-cachepilot-btn"
							isBusy={ warming }
							disabled={ ! settings.full_page_cache_enabled }
							onClick={ async () => {
								setWarming( true );
								try {
									const result = await warmPageCache();
									await onSaved();
									toast.success(
										sprintf(
											/* translators: 1: warmed count, 2: failed count */
											__(
												'Cache warming finished. %1$d page(s) warmed, %2$d failed.',
												'beky-cache-pilot'
											),
											result.warmed ?? 0,
											result.failed ?? 0
										)
									);
								} catch ( error ) {
									toast.error(
										error?.message ||
											__(
												'Cache warming failed.',
												'beky-cache-pilot'
											)
									);
								} finally {
									setWarming( false );
								}
							} }
						>
							{ warming ? (
								<Spinner />
							) : (
								__( 'Warm cache now', 'beky-cache-pilot' )
							) }
						</Button>
						<Button
							variant="primary"
							className="beky-cachepilot-btn"
							isBusy={ purging }
							onClick={ async () => {
								setPurging( true );
								try {
									await purgePageCache();
									await onSaved();
									toast.success(
										__( 'Page cache cleared.', 'beky-cache-pilot' )
									);
								} catch ( error ) {
									toast.error(
										error?.message ||
											__( 'Purge failed.', 'beky-cache-pilot' )
									);
								} finally {
									setPurging( false );
								}
							} }
						>
							{ purging ? (
								<Spinner />
							) : (
								__( 'Clear page cache', 'beky-cache-pilot' )
							) }
						</Button>
					</div>
				</Panel>
			</div>
		</div>
	);
}
