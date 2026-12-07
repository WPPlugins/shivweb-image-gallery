# ShivWeb Image Gallery

A fast lightbox and extra gallery layouts for the core Image and Gallery blocks. No jQuery, no external libraries.

## Development

Requirements: Node 20 or newer, PHP 8.2 or newer, Composer.

`package.json` pins `@wordpress/scripts` to 36.0.0, the version every release is built with. npm leaves `package-lock.json` out of the zip, so a rebuild from the zip resolves that version's own dependencies afresh. The coding standards files (`composer.json`, `composer.lock`, `phpcs.xml`, `eslint.config.cjs`) stay in the repository and are left out of the zip, so `composer install`, `composer lint` and `npm run lint:js` work only in a copy of the repository.

```bash
npm install
composer install
npm run build        # production build into build/
npm start            # rebuild on change
npm run lint:js
composer lint        # WordPress coding standards
npm run plugin-zip   # zip for wp.org
```

## Rules this code follows

Speed:

- Nothing loads on a page unless a rendered Image or Gallery block asks for it. The one exception is the loader on blog, archive and search pages with more than one page, and with a Query Loop that loads its next pages without a reload, so posts that arrive later still open in the lightbox.
- At page load only `build/loader.js` runs, kept under 1 KB compressed, plus `build/carousel.js`, under 2 KB, on pages with a carousel.
- The lightbox downloads on hover, touch or focus and opens on click.
- Layouts are CSS only. Image sizes come from attachment metadata, never from reading files.

Caching and optimization plugins:

- Front end output never varies per visitor. No nonces, cookies or REST calls.
- Config lives in one `application/json` block with unescaped slashes, so Delay JS, combine and CDN URL rewriting leave it working.
- No script works out URLs from its own `<script>` tag.
- CSS for anything JavaScript creates ships with the lightbox file, so Remove Unused CSS cannot strip it.
- The full size file always comes from the server provided link, never from `img.src` or `currentSrc`, which lazy load plugins swap for placeholders. The page image serves only as a quick preview, and only when it holds a real picture.
- Never select `figure > img` directly. WebP plugins wrap images in `<picture>`.
- Every lightbox trigger is a real link to the full size image, so clicks still work without JavaScript.

wp.org:

- Everything prefixed: namespace `ShivWeb\ImageGallery`, options and hooks `shivweb_ig_`, handles `shivweb-ig-`, CSS classes and data attributes `swig-`.
- All input sanitized through the schema in `includes/class-settings.php`, all output escaped.
- No external requests, no tracking, no upsell notices.
