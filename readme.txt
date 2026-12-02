=== FFAS Image WebP ===
Contributors: fernandofas2909
Tags: webp, image optimization, media library, thumbnails
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Migrate existing Media Library images to WebP while keeping attachment IDs and updating matching image URLs in WordPress content.

== Description ==

FFAS Image WebP is for administrators moving an established Media Library to WebP after images have already been published. For example, a featured image may be stored by attachment ID while an older post embeds the same JPEG by URL. The bulk converter keeps the featured image linked and replaces matching upload URLs in saved post content, post metadata and options. You can keep the original files on disk during migration.

Conversion runs on your WordPress server. The attachment keeps its ID while its file, generated image sizes and MIME type switch to WebP. Conversion is off until an administrator enables it. No external image service or API key is required.

Use the settings page to add missing dimensions to supported content images, regenerate thumbnails after full-image edits, or ask whether to save an extra copy before editing. The plugin also looks for a featured image or the first content image on supported pages and adds preload and fetch-priority hints for that candidate.

The Base64 encoder accepts local JPEG, PNG, GIF, WebP and SVG attachments up to 5 MB. Select an image to copy its encoded text or a complete data URI.

== Installation ==

1. Install and activate FFAS Image WebP.
2. Open FFAS Image WebP in the dashboard. Select Auto-convert to WebP and save. Keep original image files is selected by default.
3. Upload a test JPEG or PNG and check its attachment URL and generated sizes. GD or a WordPress image editor must support WebP output. TIFF, AVIF and HEIF/HEIC also require upload permission for the format and a decoder on your server.
4. To convert existing attachments, back up your database and uploads folder. Open Media > Library and select Convert all images to WebP. Large libraries may exceed the server's request time limit.
5. Clear any page or CDN caches after bulk conversion and check representative posts. Use FFAS Image WebP > Export / Import to transfer settings as JSON.

== Frequently Asked Questions ==

= How can I verify a migration on a test site? =

Before enabling conversion, upload a JPEG, use it as a featured image and insert its full upload URL into an image block on a test post. Note the attachment ID and URL. Back up the test database and uploads, enable conversion, then run the Media Library bulk action. Reopen the attachment and check that its ID is the same and its URL ends in .webp. View the post and check that both images load and the saved image block points to the WebP file.

= What gets updated during bulk conversion? =

The converter updates the attachment and looks for its old upload URLs in post content, post metadata and options, including supported serialized arrays. Theme files, external sites, CDN caches, custom tables and serialized objects are outside its scope.

= What happens to originals? =

By default the original files stay in uploads. Turning off retention allows the converter to remove source files after conversion. Deleting an attachment also removes its tracked backup files. Restoring a pre-conversion site requires a matching database and uploads backup.

= What if an upload stays in its original format? =

Check the saved conversion setting, uploads directory permissions and server image support. GIFs and existing WebP files are skipped by design. Remote-only media must be available as local files for conversion.

== Changelog ==

= 1.0.1 =
* Documented how bulk migration handles existing image references and how to verify the result on a test site.

= 1.0.0 =
* Initial standalone release.
