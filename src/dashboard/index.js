import { createRoot } from '@wordpress/element';
import { App } from './App';
import { ToastProvider } from './components/ToastProvider';
import './style.scss';

const mountNode = document.getElementById( 'beky-cachepilot-dashboard' );

if ( mountNode ) {
	createRoot( mountNode ).render(
		<ToastProvider>
			<App />
		</ToastProvider>
	);
}
