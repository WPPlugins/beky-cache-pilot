import { createContext, useCallback, useContext, useMemo, useState } from '@wordpress/element';

const ToastContext = createContext( null );
let toastId = 0;

export function useToast() {
	const context = useContext( ToastContext );

	if ( ! context ) {
		throw new Error( 'useToast must be used within ToastProvider' );
	}

	return context;
}

export function ToastProvider( { children } ) {
	const [ toasts, setToasts ] = useState( [] );

	const dismiss = useCallback( ( id ) => {
		setToasts( ( current ) => current.filter( ( toast ) => toast.id !== id ) );
	}, [] );

	const push = useCallback(
		( message, type = 'success' ) => {
			const id = ++toastId;
			setToasts( ( current ) => [ ...current, { id, message, type } ] );
			window.setTimeout( () => dismiss( id ), 4000 );
		},
		[ dismiss ]
	);

	const value = useMemo(
		() => ( {
			success: ( message ) => push( message, 'success' ),
			error: ( message ) => push( message, 'error' ),
		} ),
		[ push ]
	);

	return (
		<ToastContext.Provider value={ value }>
			{ children }
			<div className="beky-cachepilot-toast-container" aria-live="polite">
				{ toasts.map( ( toast ) => (
					<div
						key={ toast.id }
						className={ `beky-cachepilot-toast beky-cachepilot-toast--${ toast.type }` }
						role="status"
					>
						{ toast.message }
					</div>
				) ) }
			</div>
		</ToastContext.Provider>
	);
}
