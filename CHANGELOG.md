# Changelog #

## v2.11.3 (December 24, 2026) ##

- Security: Updated DOMPurify to 3.5.0, and updated build tools (websocket-driver, cross-spawn, ws, webpack-dev-middleware, protobufjs, terser, css-what, minimatch) to close Dependabot alerts.
- Tweak: Sites without a paid plan now see a Christmas and New Year offer in wp-admin, with 50% off the first month or year, until January 4.
- Fix: When analytics can't load, Single Video Analytics and the GoDAM Dashboard now show an error card instead of 0 plays or a blank page. A refused API key shows the reason and a button to GoDAM Settings, an outage or a busy service shows "Try again", and every card has a "Contact Support" link.
- Fix: The Views by Location map in analytics now shows India's official border.

## v2.11.2 (December 16, 2026) ##

- Fix: The `[godam_video]` shortcode now reserves the video's own aspect ratio, so the page no longer shifts when the player loads. Portrait and other non-16:9 videos used to get 16:9 space, and a hand-typed `aspectRatio` attribute was ignored. Videos with no stored dimensions keep the 16:9 default.
- Fix: On touch devices, the player's bottom-row controls are easier to tap in every skin. They have bigger hit areas (44x40px), sit clear of the player's edges, and captions sit above the taller control bar. Mouse and trackpad users see no change.
- Fix: The player's settings menu now opens on the first click after picking a speed or quality, stays open while a Speed or Quality submenu is shown, and closes with Escape or a click outside it.
- Fix: Copy buttons now work on sites served over plain HTTP: "Copy GoDAM block" in the Media Editor and the transcript copy buttons in the player, the GoDAM Audio block and the audio editor. "Copied" shows only when the copy worked.
- Fix: Admin screens no longer fail with "Cookie check failed" (403) after a tab has been open for a long time. GoDAM now refreshes the expired security token and retries the request once.
- Fix: A Forms layer saved with a missing or unknown form plugin can now be opened in the Video Editor and switched to a supported form plugin. The error message no longer tells you to activate an add-on for a core layer.
- Fix: On Single Video Analytics, if the video picked for an A/B comparison can't be loaded, the panel shows an error with a "Contact support" link instead of loading forever.

## v2.11.1 (November 27, 2026) ##

- Feat: The Vimeo migration now also replaces Vimeo videos in Elementor's Video widget, WPBakery's Video element and, if you opt in, ACF oEmbed and URL fields. The completion screen shows how many it found and replaced in each place.
- Tweak: A GoDAM video link for a video in your media library now plays in your site's own GoDAM player, including videos that aren't shared publicly. LifterLMS lessons using Advanced Videos keep the embedded player.
- Tweak: The GoDAM Video, Image and Video Gallery blocks now have a border radius setting in Styles > Border & Shadow. The GoDAM Image block also takes a border color, style and width.
- Tweak: Marketo and HubSpot tracking now sends one event per view, when the viewer pauses, leaves the page or reaches the end, carrying how much they watched. GoDAM's own pauses, such as for a form layer, and skipping to the end don't count.
- Fix: The GoDAM Image block now shows the image's current version, with its current size, on the page and in the editor. Before, it could show the local uploads file instead of GoDAM's CDN copy, or an older version after the image was replaced.
- Fix: The Vimeo migration no longer corrupts other blocks on a migrated post, strips iframes from Custom HTML blocks, or links the new block to the attachment page instead of the video file.
- Fix: The bandwidth-exceeded notice no longer says videos may stop being served from the CDN. Videos keep playing.

## v2.11.0 (November 19, 2026) ##

- Feat: GoDAM videos now work with LearnDash Video Progression on lessons and topics. Turn on "Use GoDAM Video" to use a GoDAM Video block or a picked video, or paste a GoDAM video URL into LearnDash's Video URL field. Mark Complete stays locked until the video ends, and the player follows LearnDash's Autostart, Video Resume and controls settings.
- Tweak: The media library now says why a transcode failed and what to do next, in the list view, the grid view's warning tooltip and the attachment details panel. Needs GoDAM Central v2.12.1; files that failed earlier show the generic message.
- Tweak: The GoDAM dashboard and the Media Library show how many days are left in a trial, with a link to upgrade. When a plan has expired, GoDAM offers to renew it instead of showing the signup screens.
- Tweak: A new "Track visitors" setting in GoDAM > Settings > General turns visitor tracking off. It is on by default, and the `godam_visitor_tracking_enabled` filter still overrides it.
- Tweak: GoDAM now suggests privacy-policy text in Settings > Privacy > Policy Guide, and the readme lists what GoDAM stores in the visitor's browser.
- Fix: Fluent Forms and Ninja Forms recorder uploads, likes and comments now work on pages served from a full-page cache.
- Fix: Fluent Forms and Ninja Forms recorder uploads accept only the form's recorder field, and only audio and video files.
- Fix: A `[video]` shortcode for anything other than a `.mov` file rendered empty while GoDAM was active, including LearnDash's self-hosted lesson videos. Such shortcodes now play in WordPress's own player again.
- Fix: Images served from GoDAM's CDN could appear cropped to a square or soft on large and high-DPI screens, because the `srcset` offered square crops for landscape and portrait images and left out the full-size file. The `srcset` now lists only sizes with the image's own shape and includes the full-size file, following WordPress's own rules.

## v2.10.0 (November 17, 2026) ##

- Feat: AI agents such as Claude and Cursor can now use GoDAM through MCP. They can find and organise media, add layers and chapters, place GoDAM blocks on pages, change player settings, start processing and read analytics, as the connected WordPress user and within that user's permissions. Needs WordPress 6.9 or later and the MCP Adapter plugin.
- Tweak: Administrators can turn off the changes an AI agent can make in Settings > Writing > GoDAM and AI agents, or turn MCP off entirely in GoDAM > Settings > General.
- Tweak: When the MCP Adapter plugin is active, GoDAM's admin pages show a dismissible notice on connecting an AI agent.

## v2.9.1 (November 16, 2026) ##

- Fix: Single Video Analytics, a CTA layer's image, Copy block and the WPBakery document cover now load on sites that block the WordPress media REST API for logged-out visitors.
- Fix: A CTA layer's image is no longer removed when it fails to load for a reason other than being deleted.

## v2.9.0 (November 12, 2026) ##

- Feat: Developers can now build their own layer types for GoDAM videos and images with the Layer API: describe the layer in a `layer.json` file and register it from PHP, the video editor and the front end, the way blocks are built. Custom layers appear in the "Add layer" menu and render in the player and the GoDAM Image block.
- Tweak: A layer's front-end script now loads only on pages that show that kind of layer, instead of on every page with a GoDAM video.
- Tweak: GoDAM's own layers (CTA, forms, hotspots, polls and ads) now run on the Layer API. Layers you already added keep working as before.
- Tweak: The old add-on layer hooks (`godam_video_editor_layer_options`, `godam_video_editor_layer_components`, `godam_player_render_layer` and the `window.godamLayer*` globals) are deprecated and will be removed in 2.11.0. They keep working until then, with a deprecation notice.

## v2.8.1 (November 11, 2026) ##

- Fix: Security fixes.

## v2.8.0 (November 10, 2026) ##

- Feat: Videos can now have captions in several languages. In the video editor's Transcription tab, add, edit, replace or remove a caption file for any language and choose which one shows by default. Visitors pick a language from the player's subtitles menu. Needs a paid GoDAM plan.
- Feat: Choose the language for AI transcription, or let GoDAM detect it.
- Feat: With a consent banner that supports the WP Consent API (such as Complianz, Cookiebot, CookieYes or iubenda), GoDAM analytics now waits for the visitor's statistics consent before it stores or sends anything.
- Tweak: The Vimeo migration tab now links straight to the screen in GoDAM Central where you connect your Vimeo account.
- Tweak: Sites running GoDAM for WooCommerce older than 2.3.1 are asked to update it.
- Fix: Pages no longer include the visitor's IP address or the signed-in user's ID for analytics. If you use a page cache, purge it after updating.
- Fix: GoDAM elements no longer cause deprecation notices with WPBakery 9.1.
- Fix: Security fixes.

## v2.7.0 (November 5, 2026) ##

- Feat: Videos can now pause or mute when they scroll out of view, move to another slide, or sit in a closed tab or popup. Turn it on in GoDAM > Settings > Video Player. It is off by default, and each GoDAM Video block, widget or shortcode can override it.
- Feat: Developers can pause all GoDAM videos from their own code, for example when a carousel changes slide.
- Tweak: Authors see analytics only for the videos they can edit.
- Tweak: Time a video plays muted while out of view no longer counts as watched in analytics.
- Fix: Security fixes.

## v2.6.2 (November 4, 2026) ##

- Tweak: Our team now moves your entire video library from Vimeo for free.

## v2.6.1 (November 3, 2026) ##

- Fix: The analytics dashboard now shows correctly on sites with no views yet.

## v2.6.0 (November 2, 2026) ##

- Feat: You can now add a Marketo form as a video layer. Connect your Marketo account under GoDAM > Settings > Integrations, then pick the form from a searchable list of your approved Marketo forms. If Marketo is connected without a Client ID and Secret, enter the form's ID instead.
- Feat: You can now add a HubSpot form as a video layer in the same way. Connect HubSpot under GoDAM > Settings > Integrations and drop a form into a video.
- Feat: When a visitor your Marketo or HubSpot account already recognises watches a GoDAM video, how far they watched is sent back to that tool, so video engagement shows up against your contacts.
- Feat: While video-view tracking is on in GoDAM Central, each site can now stop sending video views to Marketo or HubSpot with "Track video views on this site" under GoDAM > Settings > Integrations. Your other sites are not changed.
- Feat: For Marketo video tracking, GoDAM now adds Marketo's Munchkin tracking code to pages that have a video, unless the page already loads it. Munchkin also records page visits in your Marketo. A site that loads Munchkin itself can turn ours off with the `rtgodam_map_inject_munchkin` filter.
- Tweak: If a Marketo form can't load, the video layer says "This form could not be loaded." with a Continue button. On sites without HTTPS, the video editor warns that Marketo form submissions need HTTPS.
- Fix: The Document, Audio and Video Thumbnail blocks no longer collapse when placed inside a Row or Stack (flex) layout, and the Document card now stacks to fit its column instead of the screen width.
- Fix: Security fixes.

## v2.5.2 (October 29, 2026) ##

- Fix: The "No workspaces yet" screen in onboarding now has Refresh and Back, so you can carry on after creating a workspace without signing in again.
- Fix: The Remove API Key dialog now says what really happens: only this site disconnects, and your GoDAM account and media are not affected.
- Fix: On phones, a video in the lightbox no longer jumps when the browser toolbar shows or hides.
- Fix: The All Media count in the media picker is now right when the picker shows only caption or document files.
- Fix: Global video ads (GoDAM > Settings > Video Ads > Enable Global Video Ads) now play.
- Fix: In the Classic player skin, the mute button on hover previews shows its icon again.
- Fix: Security fixes.

## v2.5.1 (October 26, 2026) ##

- Fix: GoDAM's public video pages, lists and player data no longer show media from draft, private or scheduled posts. Media used on a published page keeps working.
- Fix: GoDAM only deletes, exports and stores media files that are inside the uploads folder.
- Fix: Video embed pages and form entries build the player from checked settings.
- Fix: The form lists in the video editor are available only to users who can upload media, and Jetpack forms in videos show only on published posts.
- Fix: Sending media to GoDAM for transcoding now checks GoDAM's security certificate.
- Fix: Media folder names are no longer shown to site visitors, and a locked folder stays locked everywhere.

## v2.5.0 (October 22, 2026) ##

- Feat: GoDAM can add a video sitemap that lists every page with a GoDAM video, through Yoast SEO, Rank Math, All in One SEO or the WordPress sitemap. Turn it on in GoDAM > Settings > SEO; single videos can be left out.
- Feat: Video chapters are added to the video's search data as key moments, so Google can show links that jump to each chapter.
- Tweak: The video schema GoDAM adds for search engines now uses a video URL Google can index, adds the player's embed link, and leaves out empty fields.
- Tweak: Editors see a warning when a video's title looks like a raw file name.
- Tweak: The WPBakery GoDAM Video element's SEO Settings tab shows the same Video SEO fields as the block editor and Elementor.
- Tweak: The video share popup now shares the page link. The GoDAM Central and Embed links are gone, and the share button shows on every video when sharing is turned on.
- Tweak: GoDAM no longer adds the signed-in viewer's email address to the page or to video analytics.
- Fix: Audio converted to MP3 now shows in the block editor's audio list, including files converted before this update.
- Fix: The Gravity Forms Record field keeps working after an AJAX page change or a failed submit.
- Fix: The WordPress admin menu no longer flashes and jumps when a GoDAM page loads.
- Fix: The form layer preview in the video editor now accepts only a valid form ID.

## v2.4.1 (October 20, 2026) ##

- Fix: The video transcript no longer covers the video. It opens beside the video, or below it on narrow screens, matches the player skin, and can be searched.
- Fix: Transcripts uploaded as .srt files now show captions and the transcript to visitors.
- Fix: In Safari, tall videos in a lightbox are no longer cut off at the bottom.
- Fix: Captions no longer overlap the player controls on narrow screens.

## v2.4.0 (October 16, 2026) ##

- Feat: A GoDAM widget on the WordPress Dashboard shows what needs fixing (API key, storage, bandwidth, failed files), how your videos were watched over the last 30 days, a summary of your media library, and what is ready to stream.
- Feat: The Hotspot layer has a new Button style: each hotspot can show as a text or sticker button, with its own colours and link.
- Tweak: The media preview page can switch between Desktop and Mobile views, for videos, images and audio.
- Fix: Usage tracking now follows the admin's choice.
- Fix: The GoDAM Audio block now accepts .webm audio, such as form recordings, from the GoDAM tab and from uploads.
- Fix: GoDAM stays connected when its servers are slow to respond.

## v2.3.2 (October 12, 2026) ##

- Feat: A guided, hands-on tour of the GoDAM Media Library introduces folders, sub-folders, bookmarks, drag-and-drop and bulk moves. It starts automatically the first time you open the library and can be replayed anytime from the new button next to Manage Media.
- Feat: GoDAM now tells you when it can't reach your site to send back transcoding updates, on admin screens and in GoDAM settings, so videos no longer sit at "Processing" without explanation.
- Fix: Uploads that GoDAM refuses (the file can't be downloaded, isn't a video, is empty or too large, or the licence is inactive, storage is full or the site isn't allowed) are now marked as failed with the reason in the Media Library and on the Tools page, instead of showing no status at all.
- Fix: Security fixes.

## v2.3.1 (October 6, 2026) ##

- Fix: What's New refreshes after every plugin update, so it always shows the current release post.
- Fix: A video's hotspot, call-to-action, form and poll analytics are now stored with the same video ID as its plays, so they stay together in Top Products.
- Fix: Revenue tooltips now say that revenue is after discounts and excludes tax, shipping and fees.
- Fix: Top Products explains why grouped and external products show no add-to-carts or revenue, and shows "-" instead of a misleading 0.0% add-to-cart rate.
- Fix: Video to Cart, Video to Purchase and the funnels now count each day in the store's time zone, matching the Revenue card.
- Fix: Editors and Authors see video analytics only; store data (products, add-to-carts, orders, revenue) needs WooCommerce's report permission.
- Fix: A GoDAM Record field on a Gravity Forms form no longer fails with "Number of files (2) exceeds limit (1)" after moving between pages or fixing a failed submit, on Gravity Forms 2.9.18 and later.
- Fix: Security fixes.

## v2.3.0 (September 24, 2026) ##

- Feat: Revenue Analytics for WooCommerce. See how much order value is credited to each video, split into Direct (added to cart inside the video) and Assisted (clicked the product in a video, image hotspot or Reel Pop, then added it to cart on its product page). Influenced revenue is reported separately and is never added to the headline.
- Feat: Top Products, a new dashboard tab showing per-product views, add-to-cart counts split into in-video and product-page, revenue, and where in your videos each product appeared.
- Feat: Video to Cart and Video to Purchase rates, measured against the people who actually played the video.
- Feat: Two new funnels: Play to Cart to Purchase, and the same funnel broken down by placement.
- Feat: Per-hotspot revenue in layer analytics, showing the revenue from in-video add-to-carts made through each product hotspot.
- Feat: A Google Analytics 4 status widget on the analytics dashboard, showing whether GoDAM for Woo is pushing video-driven add_to_cart and purchase events to your Google Tag Manager dataLayer.
- Tweak: The Revenue and Purchase Funnel cards on the single-video page each have their own date-range picker.
- Tweak: The layer interaction metric is now called "Interaction rate" instead of "Conversion".
- Note: Revenue and product metrics need the GoDAM for Woo add-on 2.2.0 or later.

## v2.2.4 (September 21, 2026) ##

- Chore: Security fixes.

## v2.2.3 (September 16, 2026) ##

- Fix: Resolved content and display issues on the What's New page.

## v2.2.2 (September 15, 2026) ##

- Feat: Organize media into folders in bulk — the media library list view now has a "Move to folder…" bulk action, and each user's folder sidebar remembers its own open/closed state.
- Tweak: The Video Editor's player preview now mirrors the real front-end control bar — skip buttons, volume panel, branding, and appearance settings — and restores skip buttons that were missing on older videos.
- Fix: GoDAM media can now be set as a post's featured image in both the block and classic editors, with the placeholder swapped for the real attachment once it is created.
- Fix: Interactive layers (forms, CTAs, hotspots) no longer trigger while a video is only being previewed on hover.
- Fix: Skip buttons in the video player now always appear with a valid skip duration, and the picture-in-picture control has been removed across all player skins.
- Fix: The GoDAM tab in the media picker now shows a clear error when the API key is missing, invalid, or revoked, instead of spinning forever or showing a misleading "No items found".
- Fix: Long or tall HTML CTA layers no longer overflow their container — they fill it and scroll when needed.
- Fix: Deleting the GoDAM plugin no longer throws a 502 / "Deletion failed" error.

## v2.2.1 (September 8, 2026) ##

- Fix: Authors can now create and rename media folders.
- Fix: Site Icon / favicon no longer 404s on sites using GoDAM CDN offload.
- Fix: Resolved open Dependabot security advisories (npm + Composer).

## v2.2.0 (August 27, 2026) ##

- Feat: The Document block now handles far more than PDFs. You can embed and preview Word, Excel, PowerPoint, OpenDocument, and plain-text files.
- Feat: Added the same document preview support to the Elementor and WPBakery GoDAM Document widgets.
- Feat: Show in lightbox — a new option opens a video in a centered lightbox overlay when its poster is clicked, instead of playing it in place. Available in the GoDAM Video block, the Elementor widget, and the WPBakery element.
- Tweak: The GoDAM media transcoding tool now supports bulk transcoding of all media types supported by GoDAM.
- Fix: Resolved bugs in the GoDAM Media Library module.
- Fix: Fixed the transcription source issue for GoDAM videos.
- Fix: Layer analytics now records a view for each hotspot in its own right, so a hotspot's views, conversion, and "No Action" describe that hotspot rather than the whole layer. This stays correct even as hotspots are added or removed over time.

## v2.1.1 (August 6, 2026) ##

- Fix: GoDAM no longer fills the debug log with `Function _load_textdomain_just_in_time was called incorrectly` on WordPress 6.7 and later. On sites that display errors, the warning could also appear on the page itself, in the admin and on the front end.
- Fix: 34 more pieces of on-screen text can now be translated, covering the video player's transcript, chapters, comments, sharing and sign-in prompts, which no language pack could reach before.
- Tweak: GoDAM no longer contacts the GoDAM service to re-check your API key during front-end page views, REST requests or scheduled tasks. That happens only on the Media Library screen, which is the one place the transcode status column needs it.

## v2.1.0 (July 30, 2026) ##

- Feat: Interactive Image Hotspots — turn any image into an interactive, shoppable visual. The new Image editor lets you add clickable Hotspot layers to any image, then embed it anywhere with the new GoDAM Image block.
- Feat: Viewer Retention Curve — a new analytics graph shows exactly where viewers drop off across a video, replacing the previous per-video heatmap.
- Feat: Placements analytics — see everywhere a video is embedded across your site, with per-video breakdowns.
- Feat: Added an Audio editor for managing audio attachments.
- Feat: Expanded Elementor support with Video, Video Gallery, Audio, and Image blocks and a Document widget.
- Feat: Expanded WPBakery Page Builder support with a Document block, an Image block, and updated GoDAM blocks.
- Feat: Added render-time video SEO schema (JSON-LD) for block templates, template parts, and patterns.
- Tweak: Added a date-range picker to the analytics dashboard, filtering metrics by period.
- Tweak: Made the Video Editor canvas responsive so the video scales to its wrapper width.
- Fix: Security fixes.
- Fix: Resolved video transcript UI/UX issues.
- Fix: Fixed the Elementor Select option colour and the media picker popup in Elementor.
- Chore: Resolved open Dependabot npm security advisories.

## v2.0.0 (July 14, 2026) ##

- Feat: GoDAM 2.0 brings a complete visual redesign across the admin and front end, with refreshed branding, new logos, and updated block icons.
- Feat: Rebuilt the Video Editor with a streamlined layout for managing layers, hotspots, CTAs, and forms.
- Feat: Added a guided onboarding experience, embedded in the plugin and integrated with GoDAM Central.
- Feat: Redesigned the analytics dashboard with a cleaner layout, a Layer Timeline range control, and Top Videos improvements.
- Feat: Redesigned the Video Player, Video Gallery, Audio, and Document blocks.
- Tweak: The admin UI now follows the WordPress admin colour scheme, and the front end follows the configured brand colour.
- Tweak: The Video Layer editor now warns before leaving with unsaved changes.
- Tweak: The WooCommerce integration toggle is disabled when no valid API key is present, as it is a Pro feature.
- Fix: Various QA fixes across blocks, the video editor, and the media gallery.

## v1.13.0 (June 18, 2026) ##

- Feat: Track GoDAM media usage across post content, blocks, shortcodes, Elementor, block widgets, and featured images — recording where each asset is used and notifying GoDAM Central.
- Feat: Automatically backfill media usage for existing content in the background, via the migration runner in Action Scheduler batches, on upgrade.
- Tweak: Authenticate GoDAM Central media-usage logging and retry failed notifications with backoff so transient outages do not lose events.

## v1.12.2 (June 16, 2026) ##

- Tweak: Aligned `[godam_video]` and `[godam_video_gallery]` shortcode attributes with responsive block attributes.
- Tweak: Refactored GoDAM Video and GoDAM Video Gallery widgets for both Elementor and WPBakery.
- Fix: Resolved hotspot layer popup overlapping issues.
- Fix: Added validation to prevent non-video file selections in the GoDAM Video block.
- Fix: Added validation to prevent non-audio file selections in the GoDAM Audio block.
- Fix: Restored vertical spacing for toggle controls in the block inspector across audio, gallery, and player blocks.
- Fix: Resolved style and spacing issues in the video editor.

## v1.12.1 (June 12, 2026) ##

- Fix: Resolved security issues.

## v1.12.0 (June 11, 2026) ##

- Feat: Added Layer Analytics feature to track how viewers interact with video layers (CTAs, hotspots, forms, and more), with per-layer engagement and conversion metrics in the analytics dashboard.

## v1.11.2 (June 8, 2026) ##

- Feat: Added a setting to disable GoDAM's media library features, allowing GoDAM to coexist with another media or DAM plugin without changing the WordPress media library.

## v1.11.1 (June 3, 2026) ##

- Fix: GoDAM Video block aspect ratio for editor and frontend.
- Fix: Silent PHP Linter errors.
- Fix: Broken Admin Notice when WooCommerce is not present on a site in a multisite network.

## v1.11.0 (May 27, 2026) ##

- Tweak: Extended GoDAM analytics scripts to track Reel Pop interactions from GoDAM for Woo.
- Tweak: Added a migration script to sync existing virtual media to GoDAM Central.
- Fix: Improved video selection UX in the handpicked mode of the Video Gallery block.

## v1.10.2 (May 22, 2026) ##

- Feat: Enhanced Type 1 video analytics tracking with viewport detection.
- Fix: Resolved cancelled Type 2 Analytics requests for Gallery iframe.

## v1.10.1 (May 19, 2026) ##

- Fix: Added patch for plugin deployment.

## v1.10.0 (May 19, 2026) ##

- Feat: Added Unique Viewers and Replay Ratio metrics in Analytics.
- Feat: Extended Video SEO schema with Shoppable Video support.

## v1.9.0 (May 8, 2026) ##

- Feat: Introduced WooCommerce integration — first beta release of GoDAM for WooCommerce support.
- Fix: Disabled hover option when autoplay is enabled in the Video block.
- Fix: Resolved Gallery Carousel scroll issue on iOS devices.
- Tweak: Revamped GoDAM blocks to Video, Video Gallery, Audio and Document blocks.

## v1.8.0 (April 29, 2026) ##

- Feat: Enhanced GoDAM Gallery block with improved layouts and controls.
- Feat: Introduced Performance Mode settings for video and gallery blocks.
- Feat: Implemented blur-up thumbnail optimization in Video and Video Gallery blocks.
- Tweak: Replaced gallery item width range input with S/M/L size selector.
- Tweak: Performance improvements for GoDAM blocks.
- Fix: Improved GoDAM Video and Video Gallery Block UX.
- Fix: Added GoDAM Gallery migration support.
- Fix: Removed GoDAM CPT and added migration for existing data.
- Fix: Fixed alignment issues on GoDAM blocks.
- Fix: Addressed security vulnerabilities.

## v1.7.2 (March 20, 2026) ##

- Fix: Fixed video data collection in analytics.
- Fix: Improved image optimization to support all registered image sizes.

## v1.7.1 (March 17, 2026) ##

- Fix: Resolved invalid duration issue for hotspot layer in the video editor.
- Fix: Improved transcoding failure flow for plugin-based transcoding.
- Fix: Reset state in the video editor on load to prevent stale data.
- Fix: Resolved inconsistent transcoding job failure state caused by HTTP authentication.
- Fix: Fixed Analytics overlay message loading and background image rendering.
- Fix: Fixed security issues

## v1.7.0 (February 26, 2026) ##

- Feat: Added GoDAM CDN image support with srcset integration for images uploaded from WordPress.
- Feat: Implemented auto-sync of Video SEO metadata with Media Library media item details.
- Tweak: Improved video player loading performance.
- Tweak: Improved UI/UX of GoDAM plugin pages and components.
- Tweak: Overwrite thumbnails by default and persist selected custom thumbnails.
- Fix: Resolved skip button visibility issue when Skippable option is enabled for Ad Layer.
- Fix: Preserved video aspect ratio consistently across admin and frontend.
- Fix: Improved API Key verification error handling.
- Fix: Fixed mixed content issues for images loaded over HTTP on HTTPS sites.
- Fix: Fixed input validation for the video thumbnail count field.
- Fix: Fixed pagination display for GoDAM videos in the GoDAM tab.
- Fix: Resolved custom and existing thumbnail selection issues for Vimeo videos.
- Fix: Resolved endpoint routing issues on subdomain-based multisite setups.
- Fix: Fixed audio duration display issue in audio preview.
- Fix: Improved video transcript path fetching.
- Fix: Addressed security vulnerabilities.

## v1.6.0 (February 05, 2026) ##

- Feat: Added WPBakery Page Builder integration for GoDAM Video, Audio, and Gallery blocks.
- Feat: Added new Card CTA featuring multiple layout options, responsive design, and image width customization.
- Feat: Added support for custom SVG and image icons for hotspot layers.
- Feat: Extended audio recording capabilities for WPForms, SureForms, and Everest Forms GoDAM Recorder.
- Feat: Added Video Duration Limit option to Gravity Forms Recorder.
- Tweak: Unified URL validation guide messages across CTA, Ads, and Hotspot layers.
- Fix: Improved video SEO with proper HTML content stripping, warning messages for empty descriptions, and video duration metadata storage.
- Fix: Addressed admin pages styling and media library UI issues.
- Fix: Fixed issues with Analytics.
- Fix: Addressed security vulnerabilities.

## v1.5.0 (January 20, 2026) ##

- Feat: Implemented GoDAM virtual attachment support for Image, Audio, and PDF media. This allows users to import a wide range of media directly from GoDAM Central.
- Feat: Added support for the video quality menu on the Desktop Safari browser.
- Tweak: Made the Dashboard and Analytics pages mobile-responsive.
- Tweak: Improved the video player mobile view for different player skins, including Default, Classic, Minimal, Pills, and Bubble.
- Tweak: Improved layer styles for mobile device sizes.
- Tweak: Improved keyboard forward and backward shortcuts for the video player.
- Fix: Resolved interactive form and poll layer submission issues in the GoDAM Gallery block.
- Fix: Constrained hotspot layer points within the video canvas to ensure consistency across devices.
- Fix: Skipped poll label updates on poll submission to improve user experience.
- Fix: Displayed media item metadata (such as transcoded and embed URLs) in the GoDAM tab.
- Fix: Improved real-time aspect ratio updates for the GoDAM Block.
- Fix: Resolved an issue where input was not possible when a form was used in fullscreen mode on Safari with GoDAM Video.
- Fix: Made the video preview page work correctly for all layers.
- Fix: Fixed overlap issues between the GoDAM Video block UI and the engagement modal on mobile screens.
- Fix: Resolved GoDAM block rendering issues when used as a child block of Row, Columns, or Grid blocks.


## v1.4.9 (December 19, 2025) ##

- Feat: Added Free Plan for GoDAM
- Fix: Background scroll issues in full screen on iOS
- Fix: SDK event errors

## v1.4.8 (December 10, 2025) ##

- Feat: Added support for PDF files
- Tweak: Implemented enhancements for Likes & Comments functionality
- Tweak: Integrated further performance improvements, optimized asset loading
- Tweak: Updated “Manage media” button to point directly to the specific folder
- Tweak: Addressed various media library issues and general improvements
- Fix: Full-screen inconsistencies on iOS (SDK)
- Fix: Blank page issue when navigating unsaved video editor pages
- Fix: Media Uploader UI issues
- Fix: Form submission issues in preview
- Fix: Player skin overlap issues
- Fix: Media metadata display on Central

## v1.4.7 (November 26, 2025) ##

- Tweak: Improved GoDAM Video block performance with preload poster functionality
- Fix: Control and scroll on iOS fullscreen
- Fix: GoDAM media tab for WP core blocks
- Fix: Virtual media player and preview template
- Fix: Error handling for Ads layer
- Fix: PHP naming conventions as per WP PCP

## v1.4.6 (November 12, 2025) ##

- Tweak: Added audio recorder support for Ninja Forms with GoDAM Recorder
- Tweak: Added GoDAM Media Tab to Video Ad, CTA background, watermark selectors & more
- Fix: Resolved copy block issue on Safari
- Fix: Improved security measures for HTTP requests
- Fix: Fixed critical Node package vulnerabilities
- Fix: Fixed API key being removed on 5xx server errors
- Fix: Fixed GoDAM Recorder videos visibility in Fluent Forms entry pages
- Fix: Fixed virtual media attachment creation in WP Media Library
- Fix: Made improvements in media selection UI
- Fix: Fixed Elementor widgets not appearing when GoDAM plugin is network activated
- Fix: Fixed fullscreen toggle inconsistencies on iOS
- Fix: Fixed a search issue in the GoDAM media tab

## v1.4.5 (October 22, 2025) ##

- Fix: Optimized API requests

## v1.4.4 (October 16, 2025) ##

- Tweak: Introduced GoDAM Player SDK for developer integrations
- Fix: Fixed the Copy Block feature for .mov videos
- Fix: Fixed network errors for analytics

## v1.4.3 (October 9, 2025) ##

- Tweak: Enhanced Analytics with Google Tag Manager (GTM) event tracking
- Tweak: Improved overall plugin performance
- Tweak: Implemented custom branding for GoDAM Gutenberg Blocks
- Tweak: Updated WordPress role-based access controls
- Fix: Fixed Quality option visibility inconsistencies

## v1.4.2 (September 25, 2025) ##

- Tweak: Allow replacing transcoded MP4 video with the original uploaded video
- Fix: Resolved LifterLMS warnings and applied necessary bug fixes
- Fix: Restored analytics tracking for GoDAM Gallery videos
- Fix: Fixed GoDAM Recorder playback issue when rtMedia plugin is active
- Fix: Addressed Safari browser issue where audio would not play or seek correctly

## v1.4.1 (September 17, 2025) ##

- Tweak: Enhanced Audio Recording support in GoDAM Recorder for Gravity Forms
- Fix: Video player UI bugs and playback quality issues

## v1.4.0 (September 9, 2025) ##

- New: Added integration for LifterLMS
- New: Added Ninja Forms and MetForm layer integration
- New: Added GoDAM Recorder Field for Everest Forms and Ninja Forms
- New: Added Engagements for GoDAM Video and Gallery with Views, Likes, and Comments
- New: Implemented Migration Tools for existing videos and Vimeo videos to GoDAM
- New: Added Speech-to-text functionality using AI transcriptions
- New: Added Custom Thumbnail Upload option for videos
- New: Enabled different Hover-Interactions for videos
- Tweak: Improved compatibility with Elementor
- Tweak: Updated Media Library UI
- Fix: Fixed iOS compatibility
- Fix: Resolved re-transcoding ID preservation to maintain video continuity and prevent data loss

## v1.3.5 (August 26, 2025) ##

- Tweak: Set transcoded videos as public by default and add Org support parameters
- Tweak: Provide HLS URL support for GoDAM Virtual Media

## v1.3.4 (August 11, 2025) ##

- Fix: Video Editor UI issues

## v1.3.3 (August 11, 2025) ##

- Tweak: Improved video player controls and HLS URL handling
- Tweak: Added Video SEO support and duplicate prevention for GoDAM Tab videos
- Tweak: Player-specific video speed and quality settings
- Fix: Resolved share button and JavaScript registration issues

## v1.3.2 (August 6, 2025) ##

- Fix: Resolved PHP Warning on admin pages

## v1.3.1 (August 4, 2025) ##

- Tweak: Added settings for CPT visibility in permalinks
- Tweak: Improved Media Library interface with search and pagination
- Tweak: Improved UI for buttons and modals
- Tweak: Enhanced hover actions for GoDAM Video blocks
- Tweak: Improved mobile responsiveness for settings sidebar navigation
- Fix: iPhone compatibility - HLS URL for Transcoded videos
- Fix: Video SEO data visibility
- Fix: Virtual Media errors in Analytics requests
- Fix: GoDAM Video Player style compatibility with themes
- Fix: Aspect ratio of video container in Form's GoDAM Record submissions

## v1.3.0 (July 22, 2025) ##

- New: Integrated [Everest Forms](https://godam.io/integrations/everest-forms/)
- New: Integrated [Forminator Forms](https://godam.io/integrations/forminator-forms/)
- New: Integrated [Fluent Forms](https://godam.io/integrations/fluent-forms/) and added GoDAM Recorder Field integration
- New: Integrated [SureForms](https://godam.io/integrations/sureforms/) and added GoDAM Recorder Field integration
- New: Added GoDAM Recorder Field integration for [WPForms](https://godam.io/integrations/wp-forms/) to capture video submissions
- New: Implemented theme support for customizable video player appearance
- New: Added Global Ads settings for centralized advertisement management
- New: Implemented automatic autoplay disable when video audio is unmuted for better user experience
- New: Added Bookmarks and Lock functionality for improved Media Library folder organization
- New: Extended free version support to include MOV files and FLV formats (some codecs)
- New: Introduced Background Color for Image CTA Layer Button
- Tweak: Added Custom Post Type support for GoDAM Videos
- Tweak: Redesigned Media Library user interface for improved usability and navigation
- Tweak: Improved Layer Selection interface with tabs and search functionality
- Fix: Resolved overlapping button issues in Video Editor when viewing video content
- Fix: Added comprehensive translations for previously untranslated interface strings
- Fix: Eliminated display of "0" value after removing images in Image CTA Layer
- Fix: Updated Share Button and Share Modal visibility on GoDAM Video block
- Fix: Added validation for empty form selection in form layers

## v1.2.1 (July 11, 2025) ##

- Fix: Resolved thumbnail issue with rtMedia for transcoded videos

## v1.2.0 (July 2, 2025) ##

- Update: Bumped the version to reflect all major features and fixes added in the last release (v1.1.4)
- Fix: Prevented creation of new image attachments for video thumbnails
- Fix: Addressed security vulnerabilities in the transcoding callback process

## v1.1.4 (June 25, 2025) ##

- New: Added [Jetpack Forms Integration](https://godam.io/features/jetpack/) to GoDAM Video Block
- New: Added [Elementor widgets](https://godam.io/features/elementor/) for GoDAM Video, Gallery, and Audio to enable easy media embedding via drag-and-drop
- New: Added Block Overlay feature to GoDAM Video Block with customizable timing
- New: Added "Video Player" settings menu with support to add custom CSS to modify and style the UI of video player globally
- New: Introduced `godam_player_enqueue_styles` hook for registering custom styles for GoDAM video blocks. Read more in [docs](https://godam.io/docs/overview/).
- New: Consolidated video quality selector and playback speed controls into a unified player settings UI
- New: Implemented chapters feature for enhanced video navigation
- Tweak: GoDAM Gallery Modal made more user-friendly and scrollable in fullscreen
- Fix: GoDAM Record field data disappearing after invalid submission
- Fix: Transcoded videos showing as Not Transcoded in DAM Tab
- Fix: Show Transcoding Status for Retranscoding videos
- Fix: Poll layer submission issues

## v1.1.3 (June 6, 2025) ##

- Fix: Implemented a custom endpoint to retrieve and display the list of WPForms on the Video Editor page.
- Fix: Enabled watermarking functionality for users on the Starter plan.
- Fix: Update overlapping Modal Popup UI for GoDAM Gallery.
- Tweak: Reorganized the GoDAM admin menu for improved navigation.
- Tweak: Added a clear guidance message on Analytics pages for cases where videos have been deleted.

## v1.1.2 (June 5, 2025) ##

- New: Added a “Share” button to enable sharing of single video pages in the Central Media Manager.
- New: Introduced the GoDAM Video Gallery block and shortcode for displaying videos on the frontend.
- Enhance: Improved video player UI for better mobile viewing experience.

## v1.1.1 (May 30, 2025) ##

- Fix: Plugin release actions to generate compressed plugin zip file.

## v1.1.0 (May 29, 2025) ##

- New: Central Media Manager – Unified media dashboard with folders, filters, search, and public sharing.
- New: Central Media Selector Tab – New tab to import media from the Central Media Manager directly into the WordPress media library.
- New: Image Upload to Central Media Manager – Upload and organize image files into the central media library.
- New: GoDAM Recorder Field for Gravity Forms – Record webcam or screen video directly within a form submission.
- New: Automatic Video Transcription – AI-generated captions added automatically to uploaded videos.
- New: Built-in Video SEO – Generate video schema with title, description, thumbnail and more for improved search engine discoverability.
- New: Video Optimization at Upload – Auto-compression and resizing of uploaded videos to optimize bandwidth and storage.
- New: WPForms & Contact Form 7 Integration – Add interactive form layers to videos using your preferred form plugins.
- New: [godam_video] Shortcode – Embed a video anywhere using its media ID.
- New: Advanced Video Analytics Dashboard – View plays, watch time, engagement, regional performance, and top-performing videos.
- Tweak: Improved Single Video Analytics Page – Compare videos, view playback metrics, and explore geographical heatmaps.
- Tweak: Video Editor UX – Edit timestamps for interactive video layers.
- Tweak: Keyboard Accessibility – Improved keyboard navigation and accessibility within the GoDAM video player.

## v1.0.8 (May 27, 2025) ##

- Fix: Renamed functions and added checks for function existence to prevent fatal errors caused by other plugin functions.

## v1.0.7 (May 22, 2025) ##

- Fix: Update the POT creation process for translation.
- Fix: Analytics event data for non logged-in users.

## v1.0.6 (May 16, 2025) ##

- Fix: Updated translation files.

## v1.0.5 (May 15, 2025) ##

- Fix: Updated plugin to support translations and localization.
- Tweak: Added compatibility for displaying thumbnails in the rtMedia gallery view.

## v1.0.4 (May 14, 2025) ##

- Fix: Added CDN detection to prevent conflicts with GoDAM’s transcoding.
- Fix: Resolved translation issues across plugin interfaces.
- Tweak: Redesigned the Video Editor interface for a smoother editing experience.
- Tweak: Refreshed the UI of Settings pages for improved usability.
- New: Added support for interactive Polls layer in video editor.
- New: Introduced the new GoDAM Audio Block for displaying audio content from CDN.

## v1.0.3 (April 22, 2025) ##

- Fix: Video player ads related console errors, and add optional chaining to avoid console errors.
- Fix: Addressed an edge case where users couldn't save a new API key if the previous one had expired.
- Fix: Update the settings page links and wordings.
- New: Improve the GoDAM video player UI.
- New: Enabled the watermark feature for users on the Starter plan.

## v1.0.2 (April 15, 2025) ##

- Fix: Enhance accessibility features for the media library

## v1.0.1 (April 14, 2025) ##

- Fix: FAQ formatting for readme.txt.
- Fix: Ad loading logic for third-party and self-hosted ads.
- Fix: Enhance the GoDAM video player's UI for mobile devices.

## v1.0.0 (March 05, 2025) ##

- New: Initial release of GoDAM plugin.
- New: Automatic transcoding for audio and video files.
- New: Adaptive bitrate streaming for smooth playback.
- New: Interactive video layers (CTAs, forms, hotspots, ads).
- New: Customizable video player with branding option.
- New: Cloud storage and CDN integration.
- New: Advanced analytics and engagement tracking.
- New: Enhanced WordPress Media Library for better asset management.
