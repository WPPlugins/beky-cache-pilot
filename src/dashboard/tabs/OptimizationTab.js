import { useState } from '@wordpress/element';
import {
	Button,
	Notice,
	Spinner,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { getOversizedReport } from '../api';
import { Panel } from '../components/Panel';
import { SettingRow } from '../components/SettingRow';
import { useSaveSettings } from '../hooks/useSettings';
import { formatBytes } from '../utils';

export function OptimizationTab( { settings, onSaved } ) {
	const saveSetting = useSaveSettings( onSaved );
	const [ scanUrl, setScanUrl ] = useState( '' );
	const [ report, setReport ] = useState( null );
	const [ scanTarget, setScanTarget ] = useState( null );
	const [ scanError, setScanError ] = useState( null );

	const runScan = async ( url, target ) => {
		setScanError( null );
		setScanTarget( target );

		try {
			const result = await getOversizedReport( url );
			setReport( result );
		} catch ( error ) {
			setReport( null );
			setScanError(
				error?.message ||
					__(
						'Could not scan page for oversized images.',
						'beky-cache-pilot'
					)
			);
		} finally {
			setScanTarget( null );
		}
	};

	const hasUrl = scanUrl.trim().length > 0;
	const scanning = scanTarget !== null;
	const assetsEnabled = !! settings.assets_enabled;
	const pageCacheEnabled = !! settings.full_page_cache_enabled;
	const htmlPipelineEnabled = assetsEnabled || pageCacheEnabled;

	return (
		<div className="beky-cachepilot-tab-layout">
			<div className="beky-cachepilot-panels beky-cachepilot-panels--grid">
				<Panel
					title={ __( 'Safety', 'beky-cache-pilot' ) }
					description={ __(
						'Compatibility guardrails for complex builder stacks.',
						'beky-cache-pilot'
					) }
					className="beky-cachepilot-panel--full"
				>
					<SettingRow
						label={ __( 'Safe mode', 'beky-cache-pilot' ) }
						help={ __(
							'Prefer compatibility over aggressive optimizations.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.safe_mode }
						onChange={ ( value ) => saveSetting( { safe_mode: value } ) }
					/>
					<SettingRow
						label={ __( 'Disable lazy load (global)', 'beky-cache-pilot' ) }
						checked={ !! settings.disable_lazy_load }
						onChange={ ( value ) =>
							saveSetting( { disable_lazy_load: value } )
						}
					/>
				</Panel>

				<Panel
					title={ __( 'Oversized images', 'beky-cache-pilot' ) }
					description={ __(
						'Find images served larger than their display size (GTmetrix “Serve Scaled Images”).',
						'beky-cache-pilot'
					) }
					className="beky-cachepilot-panel--full"
					headerActions={
						<Button
							variant="primary"
							className="beky-cachepilot-btn"
							disabled={ scanning }
							onClick={ () => runScan( '', 'home' ) }
						>
							{ scanTarget === 'home' ? (
								<>
									<Spinner />
									{ __( 'Scanning…', 'beky-cache-pilot' ) }
								</>
							) : (
								__( 'Scan home page', 'beky-cache-pilot' )
							) }
						</Button>
					}
				>
					<div className="beky-cachepilot-oversized-scan">
						<label
							className="beky-cachepilot-oversized-scan__label"
							htmlFor="beky-cachepilot-oversized-scan-url"
						>
							{ __( 'Page URL to scan', 'beky-cache-pilot' ) }
						</label>
						<div className="beky-cachepilot-oversized-scan__row">
							<TextControl
								id="beky-cachepilot-oversized-scan-url"
								label={ __( 'Page URL to scan', 'beky-cache-pilot' ) }
								hideLabelFromVision
								value={ scanUrl }
								onChange={ setScanUrl }
								required
							/>
							<Button
								variant="primary"
								className="beky-cachepilot-btn beky-cachepilot-oversized-scan__button"
								disabled={ scanning || ! hasUrl }
								onClick={ () => {
									const url = scanUrl.trim();
									if ( url ) {
										runScan( url, 'url' );
									}
								} }
							>
								{ scanTarget === 'url' ? (
									<>
										<Spinner />
										{ __( 'Scanning…', 'beky-cache-pilot' ) }
									</>
								) : (
									__(
										'Scan for oversized images',
										'beky-cache-pilot'
									)
								) }
							</Button>
						</div>
						<p className="beky-cachepilot-oversized-scan__help">
							{ __(
								'Required. Enter the full URL of the page you want to scan.',
								'beky-cache-pilot'
							) }
						</p>
					</div>

					{ scanError ? (
						<Notice status="error" isDismissible={ false }>
							{ scanError }
						</Notice>
					) : null }

					{ report ? (
						<div className="beky-cachepilot-oversized-report">
							<p className="beky-cachepilot-muted">
								{ report.oversizedCount > 0
									? sprintf(
											/* translators: 1: count, 2: scanned URL, 3: total savings */
											__(
												'Found %1$d oversized image(s) on %2$s — estimated savings %3$s.',
												'beky-cache-pilot'
											),
											report.oversizedCount,
											report.scannedUrl,
											formatBytes( report.totalPotentialSavingsBytes )
									  )
									: sprintf(
											/* translators: %s: scanned URL */
											__(
												'No oversized images detected on %s.',
												'beky-cache-pilot'
											),
											report.scannedUrl
									  ) }
							</p>
							{ report.message && ! report.items?.length ? (
								<Notice status="warning" isDismissible={ false }>
									{ report.message }
								</Notice>
							) : null }
							{ report.items?.length ? (
								<div className="beky-cachepilot-table-wrap">
									<table className="beky-cachepilot-table">
										<thead>
											<tr>
												<th>
													{ __( 'Image URL', 'beky-cache-pilot' ) }
												</th>
												<th>
													{ __( 'Actual width', 'beky-cache-pilot' ) }
												</th>
												<th>
													{ __( 'Rendered width', 'beky-cache-pilot' ) }
												</th>
												<th>
													{ __(
														'Potential savings',
														'beky-cache-pilot'
													) }
												</th>
											</tr>
										</thead>
										<tbody>
											{ report.items.map( ( item ) => (
												<tr key={ item.url }>
													<td>
														<a
															href={ item.url }
															target="_blank"
															rel="noreferrer"
															className="beky-cachepilot-table__url"
														>
															{ item.url }
														</a>
													</td>
													<td>{ item.actualWidth } px</td>
													<td>{ item.renderedWidth } px</td>
													<td>
														{ formatBytes(
															item.potentialSavingsBytes
														) }
													</td>
												</tr>
											) ) }
										</tbody>
									</table>
								</div>
							) : null }
						</div>
					) : null }
				</Panel>

				<Panel
					title={ __( 'Asset optimization', 'beky-cache-pilot' ) }
					description={ __(
						'Master switch for CSS, JavaScript, and image delivery. Sub-options below require this to be enabled.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __( 'Enable asset optimization', 'beky-cache-pilot' ) }
						checked={ assetsEnabled }
						onChange={ ( value ) =>
							saveSetting( { assets_enabled: value } )
						}
					/>
					<SettingRow
						label={ __( 'CSS minify (inline styles)', 'beky-cache-pilot' ) }
						checked={ !! settings.assets_css_minify }
						onChange={ ( value ) =>
							saveSetting( { assets_css_minify: value } )
						}
						disabled={ ! assetsEnabled }
					/>
					<SettingRow
						label={ __( 'Defer JavaScript (non-jQuery)', 'beky-cache-pilot' ) }
						checked={ !! settings.assets_js_defer }
						onChange={ ( value ) =>
							saveSetting( { assets_js_defer: value } )
						}
						disabled={ ! assetsEnabled }
					/>
					<SettingRow
						label={ __(
							'Explicit defer list only (advanced)',
							'beky-cache-pilot'
						) }
						help={ __(
							'When enabled with filter handles, only listed scripts defer.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_js_delayed }
						onChange={ ( value ) =>
							saveSetting( { assets_js_delayed: value } )
						}
						disabled={ ! assetsEnabled }
					/>
					<SettingRow
						label={ __( 'Lazy-load images', 'beky-cache-pilot' ) }
						checked={ !! settings.assets_lazy_images }
						onChange={ ( value ) =>
							saveSetting( { assets_lazy_images: value } )
						}
						disabled={ ! assetsEnabled }
					/>
					<SettingRow
						label={ __(
							'Responsive images (srcset & sizes)',
							'beky-cache-pilot'
						) }
						help={ __(
							'Serves appropriately scaled images from the media library. Requires asset optimization or full page cache. Skips LCP hero images.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_responsive_images }
						onChange={ ( value ) =>
							saveSetting( { assets_responsive_images: value } )
						}
						disabled={ ! assetsEnabled }
					/>
					<SettingRow
						label={ __( 'Preload critical stylesheet', 'beky-cache-pilot' ) }
						checked={ !! settings.assets_preload_critical }
						onChange={ ( value ) =>
							saveSetting( { assets_preload_critical: value } )
						}
						disabled={ ! assetsEnabled }
					/>
				</Panel>

				<Panel
					title={ __( 'Third-party scripts', 'beky-cache-pilot' ) }
					description={ __(
						'Delay analytics and marketing tags until the visitor interacts with the page.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __( 'Delay third-party scripts', 'beky-cache-pilot' ) }
						help={ __(
							'Requires asset optimization or full page cache. Skipped for logged-in administrators.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_delay_third_party_scripts }
						onChange={ ( value ) =>
							saveSetting( {
								assets_delay_third_party_scripts: value,
							} )
						}
						disabled={ ! htmlPipelineEnabled }
					/>
					<TextareaControl
						label={ __(
							'Additional script handles or URL patterns',
							'beky-cache-pilot'
						) }
						help={ __(
							'Optional. All scripts from other domains are delayed automatically. Add extra handles or URL fragments here when a vendor is proxied through your own domain.',
							'beky-cache-pilot'
						) }
						value={ String( settings.assets_delay_third_party_patterns || '' ) }
						onChange={ ( value ) =>
							saveSetting( {
								assets_delay_third_party_patterns: value,
							} )
						}
						rows={ 8 }
						disabled={ ! htmlPipelineEnabled }
					/>
				</Panel>

				<Panel
					title={ __( 'FCP & Speed Index', 'beky-cache-pilot' ) }
					description={ __(
						'Requires asset optimization or full page cache.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __(
							'FCP / Speed Index (CSS preload & defer)',
							'beky-cache-pilot'
						) }
						help={ __(
							'Preloads Elementor/theme CSS, defers non-critical stylesheets (off in safe mode), and loads Google Fonts asynchronously.',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_fcp_optimization }
						onChange={ ( value ) =>
							saveSetting( { assets_fcp_optimization: value } )
						}
						disabled={ ! htmlPipelineEnabled }
					/>
				</Panel>

				<Panel
					title={ __( 'LCP & TTFB', 'beky-cache-pilot' ) }
					description={ __(
						'Requires asset optimization or full page cache.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __(
							'LCP image preload & fetchpriority',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_lcp_optimization }
						onChange={ ( value ) =>
							saveSetting( { assets_lcp_optimization: value } )
						}
						disabled={ ! htmlPipelineEnabled }
					/>
					<SettingRow
						label={ __( 'Preconnect resource hints', 'beky-cache-pilot' ) }
						checked={ !! settings.assets_resource_hints }
						onChange={ ( value ) =>
							saveSetting( { assets_resource_hints: value } )
						}
						disabled={ ! htmlPipelineEnabled }
					/>
					<SettingRow
						label={ __(
							'Link preload header on cache HIT (TTFB)',
							'beky-cache-pilot'
						) }
						checked={ !! settings.assets_ttfb_link_preload }
						onChange={ ( value ) =>
							saveSetting( { assets_ttfb_link_preload: value } )
						}
						disabled={ ! htmlPipelineEnabled }
					/>
				</Panel>
			</div>
		</div>
	);
}
