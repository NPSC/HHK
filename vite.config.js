import { defineConfig } from "vite";

// Builds resources/js/vendor.js (the third-party libraries) into public/build/.
// PHP finds the hashed file names in public/build/.vite/manifest.json through
// HHK\Vite\Vite (see VENDOR_JS / VENDOR_CSS in functions/commonDefines.php).
export default defineConfig({
  publicDir: false,
  base: "./",
  build: {
    manifest: true,
    outDir: "public/build",
    emptyOutDir: true,
    sourcemap: false,
    // Write the libraries' CSS to its own file (VENDOR_CSS) instead of injecting
    // it from the script, so the pages' own stylesheets still override it.
    cssCodeSplit: false,
    // pdfmake, libphonenumber and FullCalendar make this one big file.
    chunkSizeWarningLimit: 6000,
    rollupOptions: {
      input: {
        vendor: "resources/js/vendor.js",
      },
      output: {
        // A classic script, not an ES module: pages' inline scripts use the
        // globals it sets as soon as they run, which a deferred module would break.
        format: "iife",
        // With cssCodeSplit off the CSS is "style.css"; name it after the bundle.
        assetFileNames: (asset) =>
          asset.names.includes("style.css") ? "assets/vendor-[hash][extname]" : "assets/[name]-[hash][extname]",
      },
    },
  },
});
