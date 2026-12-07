=== ShivWeb Image Gallery ===
Contributors: shivweb
Tags: lightbox, gallery, image gallery, masonry, carousel
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast lightbox and extra layouts for the core Image and Gallery blocks. No jQuery, no external libraries.

== Description ==

ShivWeb Image Gallery adds a lightbox and new layouts to the Image and Gallery blocks that already come with WordPress. The lightbox works on every Image and Gallery block as soon as you activate the plugin, including galleries saved with older versions of WordPress. Images in classic editor posts and [gallery] shortcodes keep their usual links. It does not add new blocks. If you ever deactivate it, your galleries stay as normal WordPress galleries.

Speed comes first. Layouts are pure CSS, so nothing jumps while the page loads. The lightbox script downloads only when a visitor reaches for an image. Pages without an Image or Gallery block load nothing, apart from a loader of under 1 KB compressed on blog, archive and search pages with more than one page, and on pages with a Query Loop that loads its next pages without a reload, so posts that load later still open in the lightbox.

= Works with your performance plugins =

* Page caching: the plugin output is the same for every visitor, and the page cache clears by itself when you change the plugin settings.
* Minify, combine and delay JavaScript: the settings live in a data block these features do not touch. The loader and the carousel script stay out of delay JavaScript in WP Rocket, LiteSpeed Cache (Guest Mode too), Hummingbird, WP-Optimize, WP Meteor and Cloudflare Rocket Loader, and out of the combined file of Autoptimize and LiteSpeed Cache.
* Remove unused CSS: the lightbox styles load with the lightbox, so these features can never strip them. The carousel buttons are part of the page HTML, so their styles count as used.
* Lazy loading, WebP and CDN plugins: the full size image always comes from the address WordPress stores, never from the image on the page, so placeholders and rewritten image tags do not affect it. The page image only serves as a quick preview while the full size loads, when it holds a real picture.

= The lightbox =

* Arrows, keyboard and swipe to move through a gallery, with an image counter.
* Pinch, double tap, click or trackpad pinch to zoom, then drag to look around.
* Swipe down or tap the background to close. The phone back button closes it too.
* Optional thumbnail strip, slideshow, download button and full screen button.
* Optional shareable link for each image from the media library, so a visitor can send someone straight to one photo.
* Keyboard and screen reader support: every image link and lightbox button has a name; the lightbox opens as a modal dialog, so the page behind it is out of reach, and focus goes back to the image link when it closes; arrow keys move through the gallery and Esc closes it; the image's place in the gallery is announced. Devices set to reduce motion get a fade instead of the zoom.

= Gallery layouts =

* Grid, the WordPress layout, with its own column count for tablets and phones. All column counts live in the Styles tab and work with Responsive styles.
* Masonry: every image in its own shape at the chosen resolution, in reading order, dropped into the shortest column.
* Justified rows: the images of each row share one height and fill the width. Rows start at the row height you set, 60% of it on phones, or up to 40% lower where that lets photos share a row, as in most content columns, and are of similar height. A very wide or very tall image can stand alone, and a short last row keeps the starting height.
* Carousel: swipe, arrows, page dots and optional automatic sliding, with its own slide count for tablets and phones.
* Captions on the image or on a dark bar, or below the image in the grid, shown always, on hover or hidden on hover.
* Zoom or fade on hover.
* Crop focus: pick which part of an image stays visible when a gallery crops it.

Grid, masonry and justified rows are plain CSS. The carousel scrolls with CSS too, so swipe, trackpad and keyboard work without JavaScript. A small script, under 2 KB compressed, shows the arrows and dots and runs the automatic sliding, and only loads on pages with a carousel. Browsers load a few slides past the visible ones early, so they show at once when the carousel moves. With a lazy load plugin that loads each image only when it comes into view, such as WP Rocket, a slide can show empty for a moment as it arrives.

The plugin writes each image's shape from your media library, so the browser places every image before it loads and nothing jumps. A gallery you do not change keeps the exact WordPress look.

= Privacy =

ShivWeb Image Gallery does not collect any data, set cookies or connect to any outside service.

== Frequently Asked Questions ==

= Is the lightbox on straight away? =

Yes. After you activate the plugin, every Image and Gallery block on the site opens in the lightbox, including galleries saved with older versions of WordPress. Images that link to a page or a custom address keep their link. These images are left alone:

* images that open their file in a new tab
* images inserted from a web address instead of the media library
* images whose shorter side is under 150 pixels, such as icons and logos
* images in the header, footer and widget areas

You can still switch the lightbox on for any of them in the Lightbox panel.

= How do I switch the lightbox off for one image or gallery? =

Select the Image or Gallery block, open the Settings tab in the block sidebar and switch off the toggle in the Lightbox panel. A gallery setting applies to all its images, and you can still switch single images on or off.

= How do I switch it off for the whole site? =

Go to Settings > ShivWeb Image Gallery and untick Open every image in the lightbox. Then only the blocks you switch on in their Lightbox panel, and images with Enlarge on click switched on, open in the lightbox.

= What happens to images that used Enlarge on click? =

They open in the ShivWeb lightbox, so two lightboxes never open at once. The Enlarge on click option is hidden while the plugin is active, because the Lightbox panel replaces it. If you deactivate the plugin, those images go back to the WordPress lightbox.

= How do I keep the WordPress lightbox on one image? =

Add no-lightbox in the Additional CSS class field under Advanced in the block sidebar. The image keeps the WordPress lightbox if it already used Enlarge on click, or if your theme switches Enlarge on click on for every image. Otherwise it opens no lightbox at all, because the Enlarge on click option is hidden while the plugin is active. On a Gallery block, the class works for every image in that gallery.

= Where is the Columns setting? =

Select the Gallery block and open the Styles tab. Columns is under Layout. It follows the preview at the top of the editor: Desktop sets the normal column count, and Tablet or Mobile sets the count for that screen size. This works with Responsive styles switched on or off. WordPress shows the same setting in the Settings tab, so the plugin hides that copy to keep one place for it. Your columns stay in the block, so they still work if you deactivate the plugin.

= What happens if I deactivate the plugin? =

Your images and galleries stay as normal WordPress blocks. The plugin adds no blocks and no shortcodes, so nothing breaks. One thing to know: if you edit and save a post while the plugin is inactive, the layout and lightbox choices of the galleries in that post are lost. Deleting the plugin also removes its settings from the database.

= Is the automatic carousel accessible? =

It pauses while a visitor hovers over it or moves focus into it, unless they pressed its start button, and has a button to stop it. Devices set to reduce motion never start it on their own.

= Which screen sizes count as tablets and phones? =

The same ones WordPress uses for responsive styles: 480px and 782px by default, or the viewport sizes your theme sets in theme.json.

= Does masonry work in every browser? =

Yes. Chrome, Edge, Safari and Firefox show the same layout and order, with the spacing you set both beside and below every image. Each image's height is rounded to a twentieth of the column width, and the image is cropped by the difference, so it can lose a thin strip at its edges: up to about 4% of a 3:2 photo and 10% of a 4:1 panorama. Firefox fits about 300 portrait or 600 landscape photos in one column; for a longer gallery, use more columns.

= Which caching plugins does it clear automatically? =

WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Speed Optimizer, Cache Enabler, Breeze, Nginx Helper, Hummingbird and WP-Optimize. Only their page cache is cleared. Breeze is the exception: its only clear option also empties its other caches.

= My optimization plugin delays JavaScript. What do I exclude? =

The plugins listed under "Works with your performance plugins" need nothing. For any other delay JavaScript feature, exclude `build/loader.js` and `build/carousel.js` of ShivWeb Image Gallery. If a minify plugin renames those files, also exclude the ids `shivweb-ig-loader-js` and `shivweb-ig-carousel-js-module`, which stay. If it combines scripts into one file, keep those two files out of combining too. Both scripts are small and deferred. Without that, the first tap on an image can open the image file instead of the lightbox, and a carousel shows its arrows only after the first interaction.

= Does the lightbox work on posts loaded by infinite scroll? =

Yes, on blog, archive and search pages and on Query Loop pages, as long as the whole post is loaded. If a script adds only a gallery or an image on its own, those images open as a plain image file instead of the lightbox.

Feeds and the REST API get plain images, with no lightbox links, so a script that loads more posts through the REST API shows them as plain images too. A developer can switch the lightbox on there with the `shivweb_ig_use_lightbox` filter.

== Screenshots ==

1. The lightbox in a gallery, with the image counter, zoom, full screen, download, slideshow and thumbnails.
2. Masonry layout: every image in its own shape, in reading order.
3. Justified rows: the images of each row share one height and fill the width.
4. Carousel with arrows, page dots and automatic sliding.
5. The Lightbox and Layout panels in the Gallery block sidebar.
6. The settings page with the site wide defaults.
7. Columns in the Styles tab, here for tablets with Responsive styles on and the preview set to Tablet.

== Source code ==

The readable source of all JavaScript and CSS is in the src folder of the plugin. To build it, run npm install and then npm run build.

== Changelog ==

= 1.0.0 =
* Initial release.
* Lightbox for the core Image and Gallery blocks, on for every image by default, with gallery navigation, zoom, swipe, captions, thumbnails, slideshow, download, full screen and shareable image links.
* Masonry, justified rows and carousel layouts for the Gallery block, plus caption styles, hover effects and crop focus.
* Lightbox and Layout panels in the block sidebar. Columns for every device live in the Styles tab and work with WordPress responsive styles.
* Settings page with a site wide lightbox switch and defaults.
