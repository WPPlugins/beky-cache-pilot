import { createContext, useContext } from '@wordpress/element';

export function getDashboardConfig() {
	return window.bekyCachepilotDashboard || {};
}

export const NavigationContext = createContext( null );

export function useNavigation() {
	return useContext( NavigationContext );
}
