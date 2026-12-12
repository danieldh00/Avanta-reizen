import { createApp } from 'vue';
import App from './App.vue';
import { installErrorReporting } from './error-reporting';
import { router } from './router';

const app = createApp(App).use(router);
installErrorReporting(app, router);
app.mount('#app');
