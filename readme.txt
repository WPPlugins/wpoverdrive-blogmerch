=== WPOverdrive BlogMerch ===
Contributors: gardenofgrapes
Tags: gutenberg, product cards, product catalog, shoppable content, affiliate links
Requires at least: 6.8
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 0.6.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Save a product once and tag it in any WordPress article.

== Description ==

Build a reusable product library, then type a product mention in a WordPress paragraph to insert an inline tag, text link, compact card, or horizontal card. Manage exact variant links and preview each placement before publishing. The AI writing guide creates a prompt from your active catalog.

== Installation ==

Install and activate WPOverdrive BlogMerch from Plugins > Add Plugin.
Open BlogMerch > Add product to save a product name and its exact HTTPS storefront link.

== Usage ==

In the Product Library, use the Default layout column to preview and save a layout for each product. The free plugin creates inline tags, text links, compact cards, and horizontal cards. Stacked and feature cards appear as previews and are available for new placements through the separately distributed Pro add-on. Existing cards keep their layout.

Type or paste @Product Name in a WordPress paragraph. BlogMerch inserts the product using its saved default layout. When a product has no saved default, BlogMerch inserts an inline tag. Use the full saved name for variants. An ambiguous mention stays as text, and the picker is available for a manual choice. Card layouts place a card below the paragraph and keep the product name in the sentence.

Choosing a different layout affects that placement. Published tags and cards link directly to the storefront. To review existing placements, open the product and select View articles using this product. After changing a product, clear any full-page cache used by your host or cache plugin.

The product library is available to users who can edit other users' posts. Writers who can edit posts or pages can search and tag active products. Archiving a product removes it from the picker and keeps its published placements working. Deactivation preserves the catalog and the saved links and card content.

The “Editor’s pick · BlogMerch” badge links to wpoverdrive.com below recommendations. In the WordPress.org edition, it starts off and site administrators can enable it or turn it off in BlogMerch > Product library. Pro can hide the badge on new placements for individual products in Set default layout.

== External services ==

Select Fetch product details to let BlogMerch contact the exact public HTTPS product URL entered (including its query parameters) and the image host it advertises. Those hosts receive the request and the server IP. The request checks for a title, image, and short description. WordPress fetches the preview image for the editor. On an authorized save, an available image can be imported into the WordPress Media Library. Enter the details manually to skip these requests. The name and product link are the only required fields.

Automatic preview requests need PHP cURL and DOM and require the WordPress server to reach the product site. BlogMerch does not send preview requests when a published article is viewed. Some storefronts do not provide usable previews. Review the source, text, and image rights before publishing.

== AI writing guide ==

Open BlogMerch > AI writing guide to copy a prompt with the current active catalog. It includes exact product mentions, storefront URLs and saved descriptions. Give it to your writing agent along with the article brief. Review any suggested placements before publishing.

Agents can write the exact @ mention in a paragraph. BlogMerch resolves mentions in Gutenberg and when a draft is saved through the WordPress Posts API.

== Screenshots ==

1. The Product Library with storefront links and default layouts.
2. The layout picker with an article preview.
3. A compact product card in a published article.

== Changelog ==

= 0.6.4 =
* Sanitizes form values before saving them for error recovery.
* Restricts archived product lookups to product library managers.
* Uses plugin-specific transient keys for preview caching, rate limits, and save notices.

= 0.6.3 =
* Links only the BlogMerch name in the badge and removes the hover underline.
* Shows the badge switch in Free with a Pro lock.

= 0.6.2 =
* Moves WordPress.org badge consent into the Product Library and removes the separate Settings page.
* Shows one per-product badge switch in Pro when the badge is enabled.

= 0.6.1 =
* Fixes saving inline product tags after pasting a mention in the block editor.

= 0.6.0 =
* Adds the horizontal card layout to Free.
* Adds an optional Editor’s pick badge across all six layouts.

= 0.5.1 =
* Adds a link to the Pro add-on pricing from locked layout previews.

= 0.5.0 =
* Previews all six layouts and creates inline tags, text links, and compact cards in Free.
* Preserves existing cards and product defaults across the edition change.
* Requests explicit permission before fetching storefront metadata.

= 0.4.0 =
* Adds a per-product default layout picker with previews to the Product Library.
* Uses saved defaults for new mentions in Gutenberg and WordPress API drafts.
* Aligns the Recently updated sort control with the search field.

= 0.3.0 =
* Automatically converts product mentions typed or pasted in Gutenberg and in drafts saved through the WordPress API.
* Updates the AI writing guide with the automatic tagging workflow.

= 0.2.0 =
* Adds the AI writing guide and a compact white WordPress menu icon.

= 0.1.0 =
* Adds the product library, product previews, Gutenberg @ tagging, and six display layouts.
