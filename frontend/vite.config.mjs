import { fileURLToPath } from 'node:url'
import { createAppConfig } from '@nextcloud/vite-config'
import { ncVNodesFix } from './nc-vue-fix/plugin.mjs'

export default createAppConfig({
    main: 'src/main.js',
    // Eigener, schlanker Bundle für die öffentliche Share-Ansicht (kein Login,
    // kein Vuex-Store/Sidebar – nur Reader + Passwort-Gate).
    public: 'src/public-main.js',
    // Verwaltungseinstellungen (Content-Filter-Pflege). Eigener Entry, damit die
    // Admin-Oberfläche nicht in jedem Reader-Aufruf mitgeladen wird.
    admin: 'src/admin-main.js',
    // Persönliche Einstellungen (eigener Content-Filter-Override). Eigener
    // Entry aus demselben Grund wie admin.
    personal: 'src/personal-main.js',
}, {
    // Sonst warnt createAppConfig und nimmt den Namen aus package.json.
    appName: 'merlin',
    config: {
        plugins: [ncVNodesFix()],
        // Plattform-Schicht (src/platform/index.js): Nextcloud-Umsetzung.
        // vite.standalone.config.mjs setzt hier ./standalone.js ein.
        resolve: {
            alias: {
                'merlin-platform': fileURLToPath(new URL('./src/platform/nextcloud.js', import.meta.url)),
            },
        },
        // Die Build-Ausgabe (js/, css/) gehört zur Nextcloud-App, nicht zum
        // Frontend-Quellordner: ../nextcloud/js und ../nextcloud/css.
        build: {
            // pdf.js, hls.js und die Sprachdateien von @nextcloud/vue sind
            // große Brocken, die erst bei Bedarf geladen werden.
            chunkSizeWarningLimit: 2000,
            outDir: '../nextcloud',
            emptyOutDir: false,
        },
        // pdf.js-Worker (PdfViewer.vue, Import mit ?worker) landet sonst in
        // assets/, das weder im Tarball (Makefile kopiert nur js/) noch im
        // Repo vorgesehen ist - er gehört zu den Build-Artefakten in js/.
        worker: {
            rollupOptions: {
                output: { entryFileNames: 'js/[name]-[hash].js' },
            },
        },
    },
})
