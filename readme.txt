=== PearlGrid ===
Contributors: prashant32
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Post cards for WordPress. Create more than one grid, each with its own shortcode.

== Description ==

PearlGrid prints your published posts as cards: featured image when one exists, title, a 20–30 word excerpt taken from the post content, and a Read more link.

Create as many grids as you need. Each grid has its own posts per page, date or random order, pagination, layout, and colors.

After you save, copy that grid's shortcode onto any page, post, or text widget. Each grid has its own shortcode, such as `[pearlgrid id="main"]`.

== Installation ==

1. Upload the `pearlgrid` folder to `/wp-content/plugins/`, or upload the zip in Plugins → Add New → Upload Plugin.
2. Activate PearlGrid.
3. Open PearlGrid in the left admin menu. Create a grid, set the options, and save.
4. Paste that grid's shortcode on the page where it should appear.

== Shortcode ==

`[pearlgrid id="main"]` uses the saved settings for that grid.

`[pearlgrid id="summer-posts" per_page="6" layout="masonry" pagination="numbers"]` locks those values for that grid. `layout` is `justified` or `masonry`. `pagination` is `load_more`, `prev_next`, or `numbers`.

== Changelog ==

= 1.7.2 =
* Listed prashant32 as the plugin contributor.

= 1.7.0 =
* Tested with WordPress 7.2.

= 1.6.6 =
* Plugin Check fixes for escaping, request values, and the tested WordPress version.

= 1.6.5 =
* Each grid can show Posts, Pages, or Media.

= 1.6.4 =
* Creating a grid now keeps the new grid in the list.

= 1.6.3 =
* All Grids lists every grid with its shortcode and an Edit button. The other pages stay closed until you edit a grid.

= 1.6.2 =
* Layout choices are boxes with a sample of Justified and Masonry.

= 1.6.1 =
* The Grids page lists every grid under the create button, without a rename field.

= 1.6.0 =
* Create more than one grid. Each grid has its own shortcode and its own posts, pagination, layout, and colors.

= 1.5.0 =
* Split the dashboard into pages. Each page has its own save button.

= 1.4.0 =
* Added pagination choices: load more, previous and next, or numbers.

= 1.3.0 =
* Added a masonry layout and color options.

= 1.2.0 =
* Renamed the plugin to PearlGrid.

= 1.1.0 =
* Cards wrap with the available width.

= 1.0.0 =
* First release.
