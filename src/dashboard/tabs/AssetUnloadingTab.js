import { useEffect, useMemo, useState } from '@wordpress/element';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextareaControl,
	TextControl,
	Tooltip,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { getAssetInventory, saveSettings } from '../api';
import { Badge } from '../components/Badge';
import { Panel } from '../components/Panel';
import { SettingRow } from '../components/SettingRow';
import { useToast } from '../components/ToastProvider';
import { useSaveSettings } from '../hooks/useSettings';
import { parseMultilineList } from '../utils';

const EXAMPLE_RULE = __(
	'Example rule:\n\nLabel: Blog posts — no cart JS\nMode: Exclude\nHandle patterns:\nwc-cart\nExact handles:\nwc-cart-fragments\nPrimary condition: Singular post',
	'beky-cache-pilot'
);

function conditionLabel( id, options ) {
	const match = options.find( ( option ) => option.value === id );
	return match?.label || id || '—';
}

export function AssetUnloadingTab( { settings, onSaved } ) {
	const toast = useToast();
	const saveSetting = useSaveSettings( onSaved );
	const [ inventory, setInventory ] = useState( null );
	const [ inventoryLoading, setInventoryLoading ] = useState( true );
	const [ inventoryError, setInventoryError ] = useState( null );
	const [ filter, setFilter ] = useState( '' );
	const [ rules, setRules ] = useState(
		Array.isArray( settings.asset_unload_rules )
			? settings.asset_unload_rules
			: []
	);
	const [ editor, setEditor ] = useState( null );

	const disabledPresets = Array.isArray( settings.asset_unload_disabled_presets )
		? settings.asset_unload_disabled_presets
		: [];

	useEffect( () => {
		setRules(
			Array.isArray( settings.asset_unload_rules )
				? settings.asset_unload_rules
				: []
		);
		setEditor( null );
	}, [ settings.asset_unload_rules ] );

	useEffect( () => {
		let active = true;

		( async () => {
			setInventoryLoading( true );
			setInventoryError( null );

			try {
				const data = await getAssetInventory();
				if ( active ) {
					setInventory( data );
				}
			} catch ( error ) {
				if ( active ) {
					setInventoryError(
						error?.message ||
							__(
								'Could not load asset inventory.',
								'beky-cache-pilot'
							)
					);
				}
			} finally {
				if ( active ) {
					setInventoryLoading( false );
				}
			}
		} )();

		return () => {
			active = false;
		};
	}, [] );

	const conditions = inventory?.conditions || [];
	const presets = inventory?.presets || [];
	const conditionOptions = useMemo(
		() => conditions.map( ( item ) => ( { label: item.label, value: item.id } ) ),
		[ conditions ]
	);

	const persistRules = async ( nextRules, message ) => {
		setRules( nextRules );

		try {
			await saveSettings( { asset_unload_rules: nextRules } );
			await onSaved();
			toast.success( message );
		} catch ( error ) {
			toast.error(
				error?.message || __( 'Save failed.', 'beky-cache-pilot' )
			);
		}
	};

	const updateDraft = ( patch ) => {
		setEditor( ( current ) =>
			current ? { ...current, draft: { ...current.draft, ...patch } } : current
		);
	};

	const draft = editor?.draft;

	const filteredInventory = useMemo( () => {
		if ( ! inventory ) {
			return { scripts: [], styles: [] };
		}

		const query = filter.trim().toLowerCase();
		const matches = ( asset ) =>
			! query ||
			asset.handle.toLowerCase().includes( query ) ||
			( asset.src && asset.src.toLowerCase().includes( query ) );

		return {
			scripts: ( inventory.scripts || [] ).filter( matches ),
			styles: ( inventory.styles || [] ).filter( matches ),
		};
	}, [ inventory, filter ] );

	const unloadEnabled = !! settings.asset_unload_enabled;

	return (
		<div className="beky-cachepilot-tab-layout">
			<div className="beky-cachepilot-panels beky-cachepilot-panels--grid">
				<Panel
					title={ __( 'Built-in presets', 'beky-cache-pilot' ) }
					description={ __(
						'Safe defaults for Contact Form 7, WooCommerce, and Elementor. Requires smart asset unloading.',
						'beky-cache-pilot'
					) }
				>
					{ inventoryLoading ? (
						<div className="beky-cachepilot-loading-inline">
							<Spinner />
							<span>
								{ __( 'Checking installed plugins…', 'beky-cache-pilot' ) }
							</span>
						</div>
					) : (
						presets.map( ( preset ) => {
							const enabled = ! disabledPresets.includes( preset.id );
							const available = preset.available === true;

							return (
								<SettingRow
									key={ preset.id }
									label={ preset.label }
									help={ preset.description }
									checked={ enabled }
									onChange={ ( value ) => {
										const next = value
											? disabledPresets.filter(
													( id ) => id !== preset.id
											  )
											: [ ...disabledPresets, preset.id ];
										saveSetting( {
											asset_unload_disabled_presets: next,
										} );
									} }
									disabled={ ! unloadEnabled }
									unavailable={ ! available }
								/>
							);
						} )
					) }
				</Panel>

				<Panel
					title={ __( 'Smart asset unloading', 'beky-cache-pilot' ) }
					description={ __(
						'Master switch for built-in presets and custom unload rules.',
						'beky-cache-pilot'
					) }
				>
					<SettingRow
						label={ __( 'Enable smart asset unloading', 'beky-cache-pilot' ) }
						help={ __(
							'Independent of asset optimization and page cache. Skipped for logged-in administrators by default.',
							'beky-cache-pilot'
						) }
						checked={ unloadEnabled }
						onChange={ ( value ) =>
							saveSetting( { asset_unload_enabled: value } )
						}
					/>
				</Panel>
			</div>

			<Panel
				title={ __( 'Custom rules', 'beky-cache-pilot' ) }
				description={ __(
					'Include = load assets only when conditions match. Exclude = unload assets when conditions match. Requires smart asset unloading.',
					'beky-cache-pilot'
				) }
				className={
					unloadEnabled
						? 'beky-cachepilot-panel--full'
						: 'beky-cachepilot-panel--full is-disabled'
				}
				headerActions={
					<Tooltip text={ EXAMPLE_RULE }>
						<button
							type="button"
							className="beky-cachepilot-info-icon"
							aria-label={ __( 'View example rule', 'beky-cache-pilot' ) }
						>
							<svg
								width="18"
								height="18"
								viewBox="0 0 24 24"
								fill="none"
								aria-hidden="true"
							>
								<circle
									cx="12"
									cy="12"
									r="9"
									stroke="currentColor"
									strokeWidth="2"
								/>
								<path
									d="M12 10v6M12 7h.01"
									stroke="currentColor"
									strokeWidth="2"
									strokeLinecap="round"
								/>
							</svg>
						</button>
					</Tooltip>
				}
			>
				{ rules.length === 0 && ! editor ? (
					<p className="beky-cachepilot-muted">
						{ __( 'No custom rules yet.', 'beky-cache-pilot' ) }
					</p>
				) : null }

				{ rules.length > 0 ? (
					<ul className="beky-cachepilot-rule-lines">
						{ rules.map( ( rule ) => {
							const primaryCondition = rule.conditions?.[ 0 ] || '';
							const modeLabel =
								rule.mode === 'include'
									? __( 'Include', 'beky-cache-pilot' )
									: __( 'Exclude', 'beky-cache-pilot' );

							return (
								<li key={ rule.id } className="beky-cachepilot-rule-line">
									<div className="beky-cachepilot-rule-line__content">
										<div className="beky-cachepilot-rule-line__title">
											<strong>
												{ rule.label ||
													__( 'Untitled rule', 'beky-cache-pilot' ) }
											</strong>
											<Badge
												label={
													rule.enabled
														? __( 'On', 'beky-cache-pilot' )
														: __( 'Off', 'beky-cache-pilot' )
												}
												variant={ rule.enabled ? 'on' : 'off' }
											/>
										</div>
										<span className="beky-cachepilot-rule-line__meta">
											{ modeLabel } ·{ ' ' }
											{ conditionLabel(
												primaryCondition,
												conditionOptions
											) }
										</span>
									</div>
									<div className="beky-cachepilot-rule-line__actions">
										<Button
											variant="secondary"
											disabled={ !! editor || ! unloadEnabled }
											onClick={ () =>
												setEditor( {
													draft: { ...rule },
													isNew: false,
												} )
											}
										>
											{ __( 'Edit', 'beky-cache-pilot' ) }
										</Button>
										<Button
											isDestructive
											variant="secondary"
											disabled={ !! editor || ! unloadEnabled }
											onClick={ async () => {
												const next = rules.filter(
													( item ) => item.id !== rule.id
												);
												await persistRules(
													next,
													__( 'Rule deleted.', 'beky-cache-pilot' )
												);
												if ( editor?.draft?.id === rule.id ) {
													setEditor( null );
												}
											} }
										>
											{ __( 'Delete', 'beky-cache-pilot' ) }
										</Button>
									</div>
								</li>
							);
						} ) }
					</ul>
				) : null }

				{ draft ? (
					<div className="beky-cachepilot-rule-form">
						<h4 className="beky-cachepilot-rule-form__title">
							{ editor.isNew
								? __( 'New custom rule', 'beky-cache-pilot' )
								: __( 'Edit custom rule', 'beky-cache-pilot' ) }
						</h4>
						<SettingRow
							label={ __( 'Rule status', 'beky-cache-pilot' ) }
							help={ __(
								'Turn off to keep the rule saved without applying it.',
								'beky-cache-pilot'
							) }
							checked={ !! draft.enabled }
							onChange={ ( value ) => updateDraft( { enabled: value } ) }
						/>
						<TextControl
							label={ __( 'Rule label', 'beky-cache-pilot' ) }
							value={ draft.label || '' }
							onChange={ ( value ) => updateDraft( { label: value } ) }
						/>
						<SelectControl
							label={ __( 'Mode', 'beky-cache-pilot' ) }
							value={ draft.mode || 'exclude' }
							options={ [
								{
									label: __(
										'Include (load only when matched)',
										'beky-cache-pilot'
									),
									value: 'include',
								},
								{
									label: __(
										'Exclude (unload when matched)',
										'beky-cache-pilot'
									),
									value: 'exclude',
								},
							] }
							onChange={ ( value ) => updateDraft( { mode: value } ) }
						/>
						<TextareaControl
							label={ __( 'Handle patterns', 'beky-cache-pilot' ) }
							help={ __(
								'One per line. Matches any part of the registered handle.',
								'beky-cache-pilot'
							) }
							value={ ( draft.handle_patterns || [] ).join( '\n' ) }
							onChange={ ( value ) =>
								updateDraft( {
									handle_patterns: parseMultilineList( value ),
								} )
							}
							rows={ 3 }
						/>
						<TextareaControl
							label={ __( 'Exact handles', 'beky-cache-pilot' ) }
							value={ ( draft.handles || [] ).join( '\n' ) }
							onChange={ ( value ) =>
								updateDraft( { handles: parseMultilineList( value ) } )
							}
							rows={ 2 }
						/>
						<SelectControl
							label={ __( 'Primary condition', 'beky-cache-pilot' ) }
							value={ draft.conditions?.[ 0 ] || '' }
							options={ [
								{
									label: __( 'Select…', 'beky-cache-pilot' ),
									value: '',
								},
								...conditionOptions,
							] }
							onChange={ ( value ) =>
								updateDraft( { conditions: value ? [ value ] : [] } )
							}
						/>
						<div className="beky-cachepilot-rule-form__actions">
							<Button
								variant="primary"
								className="beky-cachepilot-btn"
								onClick={ async () => {
									if ( ! editor ) {
										return;
									}

									const nextRule = {
										...editor.draft,
										enabled: !! editor.draft.enabled,
									};
									const nextRules = editor.isNew
										? [ ...rules, nextRule ]
										: rules.map( ( item ) =>
												item.id === nextRule.id ? nextRule : item
										  );

									await persistRules(
										nextRules,
										editor.isNew
											? __( 'Rule saved.', 'beky-cache-pilot' )
											: __( 'Rule updated.', 'beky-cache-pilot' )
									);
									setEditor( null );
								} }
							>
								{ editor.isNew
									? __( 'Save rule', 'beky-cache-pilot' )
									: __( 'Update rule', 'beky-cache-pilot' ) }
							</Button>
							<Button variant="secondary" onClick={ () => setEditor( null ) }>
								{ __( 'Cancel', 'beky-cache-pilot' ) }
							</Button>
						</div>
					</div>
				) : null }

				<Button
					variant="primary"
					className="beky-cachepilot-btn"
					disabled={ !! editor || ! unloadEnabled }
					onClick={ () =>
						setEditor( {
							draft: {
								id: `rule_${ Date.now() }`,
								enabled: true,
								label: '',
								mode: 'exclude',
								asset_types: [ 'style', 'script' ],
								handles: [],
								handle_patterns: [],
								conditions: [ 'is_front_page' ],
							},
							isNew: true,
						} )
					}
				>
					{ __( 'Add custom rule', 'beky-cache-pilot' ) }
				</Button>
			</Panel>

			<Panel
				title={ __( 'Registered assets', 'beky-cache-pilot' ) }
				description={ __(
					'All CSS and JS handles discovered from the WordPress asset registry.',
					'beky-cache-pilot'
				) }
				className="beky-cachepilot-panel--full"
			>
				<TextControl
					label={ __( 'Filter handles', 'beky-cache-pilot' ) }
					value={ filter }
					onChange={ setFilter }
				/>

				{ inventoryLoading ? (
					<div className="beky-cachepilot-loading-inline">
						<Spinner />
						<span>
							{ __( 'Scanning registered assets…', 'beky-cache-pilot' ) }
						</span>
					</div>
				) : inventoryError ? (
					<Notice status="error" isDismissible={ false }>
						{ inventoryError }
					</Notice>
				) : (
					<div className="beky-cachepilot-asset-inventory">
						<div className="beky-cachepilot-asset-inventory__col">
							<h3>{ __( 'Scripts', 'beky-cache-pilot' ) }</h3>
							<ul>
								{ filteredInventory.scripts.map( ( asset ) => (
									<li key={ `s-${ asset.handle }` }>
										<code>{ asset.handle }</code>
										{ asset.src ? (
											<span className="beky-cachepilot-muted">
												{ asset.src }
											</span>
										) : null }
									</li>
								) ) }
							</ul>
						</div>
						<div className="beky-cachepilot-asset-inventory__col">
							<h3>{ __( 'Styles', 'beky-cache-pilot' ) }</h3>
							<ul>
								{ filteredInventory.styles.map( ( asset ) => (
									<li key={ `c-${ asset.handle }` }>
										<code>{ asset.handle }</code>
										{ asset.src ? (
											<span className="beky-cachepilot-muted">
												{ asset.src }
											</span>
										) : null }
									</li>
								) ) }
							</ul>
						</div>
					</div>
				) }
			</Panel>
		</div>
	);
}
