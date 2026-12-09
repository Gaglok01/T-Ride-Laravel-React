import '../css/app.css';

import axios from 'axios';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { initializeTheme } from './hooks/use-appearance';
import { GoogleMapsProvider } from './providers/GoogleMapsProvider';

const appName = import.meta.env.VITE_APP_NAME || 'T-Ride';

/*
 * T-Ride Web session / CSRF configuration.
 *
 * Laravel issues XSRF-TOKEN + t-ride-session cookies.
 * Every same-origin browser POST must send the XSRF token back through
 * X-XSRF-TOKEN while preserving the session cookie.
 *
 * This applies globally to:
 * - Inertia forms
 * - Customer login / registration
 * - Ride booking
 * - Courier booking
 * - Checkout and future storefront flows
 */
axios.defaults.withCredentials = true;
axios.defaults.withXSRFToken = true;
axios.defaults.xsrfCookieName = 'XSRF-TOKEN';
axios.defaults.xsrfHeaderName = 'X-XSRF-TOKEN';
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common['Accept'] = 'application/json, text/plain, */*';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob('./pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <StrictMode>
                <GoogleMapsProvider>
                    <App {...props} />
                </GoogleMapsProvider>
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
