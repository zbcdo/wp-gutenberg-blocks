=== RJP Blocks ===
Contributors:      renejp
Tags:              block, weather, map, leaflet, openstreetmap
Requires at least: 6.8
Tested up to:      6.8
Requires PHP:      8.2
Stable tag:        1.0.0
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Two native Gutenberg blocks: a server-rendered Weather widget and a Leaflet-based Map display. No API key required.

== Description ==

RJP Blocks adds two native Gutenberg blocks:

* **Weather Widget** — current weather and an optional 3-day forecast for any
  location. Uses OpenWeatherMap when an API key is configured, otherwise falls
  back to the free, keyless Open-Meteo API. Responses are cached in a transient
  for 20 minutes, so the API is never called on every page load.
* **Map Display** — an interactive Leaflet map with OpenStreetMap tiles and a
  labelled marker. No API key required; Leaflet is bundled with the plugin.

A single setting (Settings → RJP Blocks) holds an optional OpenWeatherMap API
key. Without it, the Weather block still works out of the box.

== Installation ==

1. Run `npm install` and `npm run build` to compile the blocks into `build/`.
2. Copy the plugin folder into `wp-content/plugins/` (or use `npx wp-env start`
   for a ready-made test site).
3. Activate **RJP Blocks** in Plugins.
4. (Optional) Add an OpenWeatherMap API key under Settings → RJP Blocks.

== Frequently Asked Questions ==

= Do I need an API key? =

No. Without a key the Weather block uses the keyless Open-Meteo API, and the
Map block never needs one.

== Changelog ==

= 1.0.0 =
* Initial release: Weather Widget and Map Display blocks.
