import '../css/app.css';
import './bootstrap';

import '@fontsource/inter/400.css';
import '@fontsource/inter/500.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
// Arabic: Tajawal (Arabic subset only; Latin text keeps Inter). Tajawal has no 600, so semibold renders at 700.
import '@fontsource/tajawal/arabic-400.css';
import '@fontsource/tajawal/arabic-500.css';
import '@fontsource/tajawal/arabic-700.css';
import '@fontsource/tajawal/arabic-800.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { i18nVue, loadLanguageAsync } from 'laravel-vue-i18n';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Loyalty';
const langFiles = import.meta.glob('../../lang/*.json');

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const initial = props.initialPage.props;

        // Keep <html lang/dir> and the loaded dictionary in step with the server-chosen locale.
        // 'navigate' alone is not enough: Inertia skips it when a visit replaces the current
        // history entry, which is what switching language (a redirect back to the same URL) does.
        const applyLocale = (event) => {
            const { locale, dir } = event.detail.page.props;
            if (!locale) return;
            document.documentElement.lang = locale;
            document.documentElement.dir = dir;
            loadLanguageAsync(locale);
        };
        router.on('navigate', applyLocale);
        router.on('success', applyLocale);

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18nVue, {
                lang: initial.locale,
                fallbackLang: 'en',
                resolve: async (lang) => {
                    const loader = langFiles[`../../lang/${lang}.json`];
                    return loader ? await loader() : {};
                },
            })
            .mount(el);
    },
    progress: {
        color: '#4f46e5',
    },
});
