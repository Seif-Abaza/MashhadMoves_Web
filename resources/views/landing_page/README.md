# Mashhadd | مشهد – Website Project

- `index.html` – the complete site (single file; compressed images and film props are embedded, so it opens offline with no build step). Only Google Fonts load from the web.
- `assets/film-props/` – the 9 film-equipment SVGs (+ PNG versions and preview sheet) used as scroll-driven backgrounds.
- `assets/images/` – your original artwork (logo, banners) and cursor.png (the site pointer, embedded as a 32px copy).
- `assets/video/` – your original intro videos (not used in the page yet).

## Edit
- Store links: search `apps.apple.com` and `play.google.com` in index.html and replace with your real app URLs.
- SEO: edit the `<title>` and `<meta>` tags at the top of index.html (this is what search engines read). The "SEO settings" button in the footer only edits tags in the visitor's browser.
- Palette: CSS variables at the top of the `<style>` block (--hi, --gold, --amber, --bronze, --obs, --char, --smoke).
- Deploy: upload the folder to any static host (Netlify, Vercel, GitHub Pages, cPanel).

## Intro and cursor
- Loading intro: film countdown leader (3-2-1) then logo reveal with a progress bar; it waits for the page to finish loading and can be skipped (Skip button or Esc). Edit timings in the `#intro` script at the end of index.html (800 ms per count, 3200 ms minimum progress).
- Cursor: set in CSS as `cursor:url(data:image/png...) 2 2`. To change it, resize your PNG to 32x32, base64-encode it and replace the data URI.
