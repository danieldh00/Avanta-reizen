import { createApp } from 'vue';
import App from './App.vue';
import { installErrorReporting } from './error-reporting';
import { router } from './router';
import { registerServiceWorker } from './service-worker';

const app = createApp(App).use(router);
installErrorReporting(app, router);
app.mount('#app');

// Keep the app shell on this device after the first visit (public/sw.js); production build only.
if (import.meta.env.PROD) void registerServiceWorker(navigator.serviceWorker, window.location.pathname);
