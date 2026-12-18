=== Media and Safe SVG File Upload Rules ===
Contributors: codecaste
Tags: upload restrictions, media restrictions, file size limit, file type restriction, safe svg
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Media upload restrictions made simple: set file size limits, block file types, limit image resolution and allow safe SVG uploads.

== Description ==

**Media and Safe SVG File Upload Rules** is a media upload restrictions plugin. It lets you set file size limits, restrict file types, limit image resolution and allow SVG uploads safely. You set the rules once, and they are applied everywhere files can come in.

= What you can do =

* **Set one size limit for all files.** For example, nothing larger than 5 MB.
* **Give a file type its own limit.** For example, 2 MB for PNG, 50 MB for MP4 and 10 MB for PDF.
* **Limit image resolution.** Pick a preset such as HD, Full HD, QHD or 4K from a dropdown, or choose Custom to enter your own width and height. For example, no PNG larger than 1920 x 1080 px.
* **Block a file type completely.** Any file with that extension is refused, whatever its size.
* **Allow SVG files safely.** WordPress blocks SVG by default because SVG files can hide harmful code. Turn SVG on and the plugin cleans every SVG before it is saved.
* **Clear error messages.** When a file is refused, the person uploading sees the reason, such as the file being too large, too high-resolution, or its type being blocked.

= Where the rules apply =

Rules cover the Media Library, the block editor, REST API uploads and files WordPress downloads from a URL (sideloading). Uploading a plugin or theme ZIP is not affected.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from **Plugins → Add New**.
2. Activate **Media and Safe SVG File Upload Rules**.
3. Open **Media upload restrictions** in the admin menu.
4. Set the global size limit and add any per-type rules you need.

== Frequently Asked Questions ==

= How do I restrict file uploads in WordPress? =

Open **Media upload restrictions**, set a default size limit, then add an extension rule to give a file type its own size limit, an image resolution limit, or to block it completely.

= Can I restrict media uploads by file type or size? =

Yes. You can set one file size limit for every file, a separate limit for each file type, and block any file type.

= Does this replace WordPress upload limits? =

It works with WordPress and your server limits. The plugin enforces your policy before files are stored. PHP and server limits still apply.

= Will blocking a type remove existing files? =

No. Rules only affect new uploads.

= Are SVG uploads safe? =

SVG is off by default. When you enable it, each SVG is sanitized before storage.

= Can I limit image dimensions? =

Yes. On each image extension rule you can set a maximum width and/or height using presets (HD, Full HD, 4K, and more) or a custom size. Non-image files are not checked for resolution.

== Screenshots ==

1. General settings with global size limit and SVG options.
2. Extension rules list with per-type limits and blocks.
3. Add or edit a rule, including optional maximum image resolution.

== Changelog ==

= 1.0.5 =
* When two or more CodeCaste plugins are active, their admin menus are grouped under one CodeCaste folder.
* Added a Separate Menus switch to show each CodeCaste plugin in its normal sidebar location.
* Tested up to WordPress 7.2.

= 1.0.4 =
* Renamed plugin display name to "Media and Safe SVG File Upload Rules" (removed "by CodeCaste" from the title).
* SVG uploads now respect only the SVG size setting, not the global default size limit.
* Resolution limits apply correctly when a rule has no separate size override.
* SVG parse size follows the configured SVG size limit.

= 1.0.3 =
* Improved plugin tags, short description and help text so the plugin is easier to find.
* Corrected the settings location in the installation steps.
* Added JSON and XML to the extension rules list. These file types are allowed only after you create a rule for them, and are blocked again if you block the rule or delete it.
* Added a "More Plugins" tab with one-click install/activate for Unused Media Usage Audit by CodeCaste.

= 1.0.2 =
* Added optional maximum image resolution per file type (presets or custom width/height).
* Media Library uploads now show the real rejection reason instead of a generic server error.
* Clearer file-size rejection messages.

= 1.0.1 =
* Renamed plugin to "Media and Safe SVG File Upload Rules by CodeCaste" for consistent branding across CodeCaste plugins.

= 1.0.0 =
* First release.
* Default size limit for all files, plus per-file-type limits and blocking.
* Safe SVG uploads with automatic cleaning (off by default).
* Rules apply to the Media Library, REST API and sideloaded files.

== Upgrade Notice ==

= 1.0.5 =
Groups CodeCaste plugin menus and adds a Separate Menus switch.

= 1.0.4 =
Display name updated; SVG size and image resolution handling improved.

= 1.0.3 =
Adds a More Plugins tab.

= 1.0.2 =
Adds optional image resolution limits per file type and clearer Media Library rejection messages.

= 1.0.1 =
Plugin display name updated for consistent CodeCaste branding.

= 1.0.0 =
First release.
