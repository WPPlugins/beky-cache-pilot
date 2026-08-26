import { useState } from '@wordpress/element';
import { Button, Notice, Spinner, TextControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { getPerformanceAudit } from '../api';
import { Panel } from '../components/Panel';
import { StatGrid } from '../components/StatGrid';
import { useNavigation } from '../context';
import { formatBytes, getAdminUrls, handleSidebarClick } from '../utils';

export function PerformanceAuditTab() {
	const [ scanUrl, setScanUrl ] = useState( '' );
	const [ report, setReport ] = useState( null );
	const [ scanTarget, setScanTarget ] = useState( null );
	const [ scanError, setScanError ] = useState( null );
	const navigation = useNavigation();
	const adminUrls = getAdminUrls();

	const tabUrl = ( tab ) => adminUrls[ tab ] || adminUrls.optimization;

	const runAudit = async ( url, target ) => {
		setScanError( null );
		setScanTarget( target );

		try {
			const result = await getPerformanceAudit( url );
			setReport( result );
		} catch ( error ) {
			setReport( null );
			setScanError(
				error?.message || __( 'Performance audit failed.', 'beky-cache-pilot' )
			);
		} finally {
			setScanTarget( null );
		}
	};

	const hasUrl = scanUrl.trim().length > 0;
	const scanning = scanTarget !== null;
	const summary = report?.summary || {};

	return (
		<div className="beky-cachepilot-tab-layout">
			<Panel
				title={ __( 'Performance audit', 'beky-cache-pilot' ) }
				description={ __(
					'Scan a public URL from the admin. Analysis runs server-side and does not affect visitors.',
					'beky-cache-pilot'
				) }
				className="beky-cachepilot-panel--full"
				headerActions={
					<Button
						variant="primary"
						className="beky-cachepilot-btn"
						disabled={ scanning }
						onClick={ () => runAudit( '', 'home' ) }
					>
						{ scanTarget === 'home' ? (
							<>
								<Spinner />
								{ __( 'Scanning…', 'beky-cache-pilot' ) }
							</>
						) : (
							__( 'Audit home page', 'beky-cache-pilot' )
						) }
					</Button>
				}
			>
				<div className="beky-cachepilot-audit-scan">
					<TextControl
						label={ __( 'Page URL to scan', 'beky-cache-pilot' ) }
						value={ scanUrl }
						onChange={ setScanUrl }
						required
					/>
					<p className="beky-cachepilot-audit-scan__help">
						{ __(
							'Required. Enter the full URL of the page you want to audit.',
							'beky-cache-pilot'
						) }
					</p>
					<div className="beky-cachepilot-audit-scan__actions">
						<Button
							variant="primary"
							className="beky-cachepilot-btn"
							disabled={ scanning || ! hasUrl }
							onClick={ () => {
								const url = scanUrl.trim();
								if ( url ) {
									runAudit( url, 'url' );
								}
							} }
						>
							{ scanTarget === 'url' ? (
								<>
									<Spinner />
									{ __( 'Scanning…', 'beky-cache-pilot' ) }
								</>
							) : (
								__( 'Run audit', 'beky-cache-pilot' )
							) }
						</Button>
					</div>
				</div>

				{ scanError ? (
					<Notice status="error" isDismissible={ false }>
						{ scanError }
					</Notice>
				) : null }

				{ report?.message && ! report.summary?.totalRequests ? (
					<Notice status="warning" isDismissible={ false }>
						{ report.message }
						{ report.fetchError && report.fetchError !== report.message ? (
							<>
								<br />
								<small>{ report.fetchError }</small>
							</>
						) : null }
					</Notice>
				) : null }

				{ report && summary.totalRequests !== undefined ? (
					<div className="beky-cachepilot-audit-results">
						<StatGrid
							className="beky-cachepilot-grid--four"
							items={ [
								{
									label: __( 'Total requests', 'beky-cache-pilot' ),
									value: summary.totalRequests,
									meta: sprintf(
										/* translators: 1: styles, 2: scripts, 3: images */
										__(
											'%1$d CSS · %2$d JS · %3$d images',
											'beky-cache-pilot'
										),
										summary.stylesheetCount || 0,
										summary.scriptCount || 0,
										summary.imageCount || 0
									),
								},
								{
									label: __( 'Page weight', 'beky-cache-pilot' ),
									value: formatBytes( summary.totalWeightBytes ),
									meta: sprintf(
										/* translators: %s: HTML size */
										__( 'HTML %s', 'beky-cache-pilot' ),
										formatBytes( summary.htmlBytes )
									),
								},
								{
									label: __( 'Potential savings', 'beky-cache-pilot' ),
									value: formatBytes( summary.potentialSavingsBytes ),
									tone:
										( summary.potentialSavingsBytes || 0 ) > 0
											? 'warning'
											: 'success',
								},
								{
									label: __( 'Oversized images', 'beky-cache-pilot' ),
									value: report.oversizedCount || 0,
									tone:
										( report.oversizedCount || 0 ) > 0
											? 'danger'
											: 'success',
								},
							] }
						/>

						{ report.recommendations?.length ? (
							<Panel
								title={ __( 'Recommendations', 'beky-cache-pilot' ) }
								description={ __(
									'Actionable steps based on this scan.',
									'beky-cache-pilot'
								) }
								className="beky-cachepilot-panel--full"
							>
								<ul className="beky-cachepilot-audit-recommendations">
									{ report.recommendations.map( ( item ) => (
										<li
											key={ item.id }
											className={ `beky-cachepilot-audit-recommendations__item beky-cachepilot-audit-recommendations__item--${ item.priority }` }
										>
											<div className="beky-cachepilot-audit-recommendations__head">
												<strong>{ item.title }</strong>
												{ item.savingsBytes > 0 ? (
													<span className="beky-cachepilot-audit-recommendations__savings">
														{ formatBytes( item.savingsBytes ) }
													</span>
												) : null }
											</div>
											<p>{ item.description }</p>
											{ item.actionTab && tabUrl( item.actionTab ) ? (
												<a
													className="beky-cachepilot-audit-recommendations__link"
													href={ tabUrl( item.actionTab ) }
													onClick={ ( event ) => {
														if ( navigation?.navigate ) {
															handleSidebarClick(
																event,
																item.actionTab,
																tabUrl( item.actionTab ),
																navigation.navigate
															);
														}
													} }
												>
													{ __(
														'Open related settings',
														'beky-cache-pilot'
													) }
												</a>
											) : null }
										</li>
									) ) }
								</ul>
							</Panel>
						) : null }

						<div className="beky-cachepilot-panels beky-cachepilot-panels--grid">
							<Panel
								title={ __( 'Largest images', 'beky-cache-pilot' ) }
								className="beky-cachepilot-panel--full"
							>
								{ report.largestImages?.length ? (
									<div className="beky-cachepilot-table-wrap">
										<table className="beky-cachepilot-table">
											<thead>
												<tr>
													<th>
														{ __( 'Image', 'beky-cache-pilot' ) }
													</th>
													<th>
														{ __( 'Dimensions', 'beky-cache-pilot' ) }
													</th>
													<th>
														{ __( 'Size', 'beky-cache-pilot' ) }
													</th>
												</tr>
											</thead>
											<tbody>
												{ report.largestImages.map( ( image ) => (
													<tr key={ image.url }>
														<td>
															<a
																href={ image.url }
																target="_blank"
																rel="noreferrer"
																className="beky-cachepilot-table__url"
															>
																{ image.url }
															</a>
														</td>
														<td>
															{ image.width && image.height
																? `${ image.width }×${ image.height }`
																: '—' }
														</td>
														<td>{ formatBytes( image.bytes ) }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									</div>
								) : (
									<p className="beky-cachepilot-muted">
										{ __(
											'No images found in the scanned HTML.',
											'beky-cache-pilot'
										) }
									</p>
								) }
							</Panel>

							<Panel title={ __( 'Oversized images', 'beky-cache-pilot' ) }>
								{ report.oversizedImages?.length ? (
									<div className="beky-cachepilot-table-wrap">
										<table className="beky-cachepilot-table">
											<thead>
												<tr>
													<th>
														{ __( 'Actual', 'beky-cache-pilot' ) }
													</th>
													<th>
														{ __( 'Rendered', 'beky-cache-pilot' ) }
													</th>
													<th>
														{ __( 'Savings', 'beky-cache-pilot' ) }
													</th>
												</tr>
											</thead>
											<tbody>
												{ report.oversizedImages.map( ( image ) => (
													<tr key={ image.url }>
														<td>{ image.actualWidth } px</td>
														<td>{ image.renderedWidth } px</td>
														<td>
															{ formatBytes(
																image.potentialSavingsBytes
															) }
														</td>
													</tr>
												) ) }
											</tbody>
										</table>
									</div>
								) : (
									<p className="beky-cachepilot-muted">
										{ __(
											'No oversized images detected.',
											'beky-cache-pilot'
										) }
									</p>
								) }
							</Panel>

							<Panel
								title={ __(
									'Render-blocking resources',
									'beky-cache-pilot'
								) }
							>
								{ report.renderBlocking?.length ? (
									<ul className="beky-cachepilot-audit-list">
										{ report.renderBlocking.map( ( resource ) => (
											<li key={ resource.url }>
												<span className="beky-cachepilot-audit-list__type">
													{ resource.type }
												</span>
												<a
													href={ resource.url }
													target="_blank"
													rel="noreferrer"
												>
													{ resource.url }
												</a>
												<span className="beky-cachepilot-audit-list__meta">
													{ formatBytes( resource.bytes ) }
												</span>
											</li>
										) ) }
									</ul>
								) : (
									<p className="beky-cachepilot-muted">
										{ __(
											'No obvious render-blocking head resources.',
											'beky-cache-pilot'
										) }
									</p>
								) }
							</Panel>

							<Panel title={ __( 'Third-party scripts', 'beky-cache-pilot' ) }>
								{ report.thirdPartyScripts?.length ? (
									<ul className="beky-cachepilot-audit-list">
										{ report.thirdPartyScripts.map( ( script ) => (
											<li key={ script.url }>
												<span className="beky-cachepilot-audit-list__type">
													{ script.domain }
												</span>
												<a
													href={ script.url }
													target="_blank"
													rel="noreferrer"
												>
													{ script.url }
												</a>
												<span className="beky-cachepilot-audit-list__meta">
													{ formatBytes( script.bytes ) }
												</span>
											</li>
										) ) }
									</ul>
								) : (
									<p className="beky-cachepilot-muted">
										{ __(
											'No third-party scripts detected.',
											'beky-cache-pilot'
										) }
									</p>
								) }
							</Panel>

							<Panel
								title={ __( 'Unused CSS estimate', 'beky-cache-pilot' ) }
								description={ __(
									'Heuristic based on plugin stylesheets without matching page markup.',
									'beky-cache-pilot'
								) }
								className="beky-cachepilot-panel--full"
							>
								<p className="beky-cachepilot-muted">
									{ sprintf(
										/* translators: %s: estimated bytes */
										__(
											'Estimated unused CSS: %s',
											'beky-cache-pilot'
										),
										formatBytes( report.unusedCss?.estimateBytes )
									) }
								</p>
								{ report.unusedCss?.items?.length ? (
									<div className="beky-cachepilot-table-wrap">
										<table className="beky-cachepilot-table">
											<thead>
												<tr>
													<th>
														{ __(
															'Stylesheet',
															'beky-cache-pilot'
														) }
													</th>
													<th>
														{ __( 'Bundle', 'beky-cache-pilot' ) }
													</th>
													<th>
														{ __( 'Estimate', 'beky-cache-pilot' ) }
													</th>
												</tr>
											</thead>
											<tbody>
												{ report.unusedCss.items.map( ( item ) => (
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
														<td>{ item.bundle }</td>
														<td>{ formatBytes( item.bytes ) }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									</div>
								) : null }
							</Panel>
						</div>

						{ report.scannedAt ? (
							<p className="beky-cachepilot-muted beky-cachepilot-audit-meta">
								{ sprintf(
									/* translators: 1: URL, 2: timestamp */
									__( 'Last scan: %1$s at %2$s', 'beky-cache-pilot' ),
									report.scannedUrl,
									new Date( report.scannedAt ).toLocaleString()
								) }
							</p>
						) : null }
					</div>
				) : null }
			</Panel>
		</div>
	);
}
