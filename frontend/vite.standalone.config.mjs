import { fileURLToPath } from 'node:url'
import { createAppConfig } from '@nextcloud/vite-config'
import { ncVNodesFix } from './nc-vue-fix/plugin.mjs'

// Build der Vue-App für den Standalone-Server (Plan „gemeinsames Repo“,
// Etappe 5): dieselben Quellen wie vite.config.mjs, aber mit
// src/platform/standalone.js als Plattform-Schicht und dem Theme-Shim
// (src/standalone/), Ausgabe nach standalone/public/app/ (js/, css/).
// Reader, öffentliche Share-Ansicht, Verwaltung (Löschfrist,
// Content-Filter) und persönliche Content-Filter.
export default createAppConfig({
    main: 'src/standalone/main.js',
    public: 'src/standalone/public-main.js',
    admin: 'src/standalone/admin-main.js',
    personal: 'src/standalone/personal-main.js',
}, {
    // Sonst warnt createAppConfig und nimmt den Namen aus package.json.
    appName: 'merlin',
    config: {
        plugins: [ncVNodesFix()],
        resolve: {
            alias: {
                'merlin-platform': fileURLToPath(new URL('./src/platform/standalone.js', import.meta.url)),
            },
        },
        build: {
            // pdf.js, hls.js und die Sprachdateien von @nextcloud/vue sind
            // große Brocken, die erst bei Bedarf geladen werden.
            chunkSizeWarningLimit: 2000,
            outDir: '../standalone/public/app',
            emptyOutDir: true,
        },
        worker: {
            rollupOptions: {
                output: { entryFileNames: 'js/[name]-[hash].js' },
            },
        },
    },
})
