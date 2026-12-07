=== Advercio Story Studio ===
Contributors: advercio
Tags: storytelling, longform, templates, hindi, editorial
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Design reusable visual story templates, import AI-generated template packages, and publish documentary and magazine-style stories with first-class Hindi support.

== Description ==

**Pre-release notice (0.1.0):** this version passes its automated PHP and JavaScript tests, and the release package has been installed and exercised on a fresh WordPress 6.8 / PHP 8.2 site. It has not yet been used on a production site; some features (scheduling, drag and drop with a real mouse, updates from GitHub, SEO plugins, themes other than the default) have not been verified. Install it on a staging site first. See DEVELOPMENT_STATUS.md in the source repository.

Advercio Story Studio separates **design** from **content**:

* **Designers** build templates visually in Template Studio: drag-and-drop elements, layers, responsive controls for desktop, tablet and mobile, design tokens, undo/redo, reusable components, and repeatable chapter groups.
* **Editors and reporters** fill those templates in the Story Composer: type or paste content, import Markdown, text or DOCX articles (headings become chapters automatically), pick images with focal points, and publish as normal WordPress posts or pages.

= Highlights =

* 35 editorial elements: full-screen heroes, chapter numbers, pull quotes, galleries, before/after image comparisons, timelines, fact and stat cards, accessible HTML charts, sources, sticky chapter navigation, video, audio and map embeds.
* Six starter templates: Historical Documentary, Investigative Feature, Personality Biography, Photo Essay, Visual Explainer, Special Report.
* Hindi/Devanagari first: Devanagari font stacks per font token, taller line heights for Devanagari text, and automatic language detection on import.
* Template Library with versions, restore, duplicate, archive, favourites, filters, export (ZIP/JSON) and deletion that is blocked while stories use a template.
* Template Import Studio: upload ZIP or JSON, or paste JSON. Every package is validated (PASS / WARNING / ERROR) and previewed at three screen sizes before anything is installed, and conflicts are handled as a copy or a new version.
* AI prompt generator: describe the template you want and copy a complete prompt into any AI assistant. No API key is needed and nothing is sent anywhere by the plugin.
* Stories keep a snapshot of their template version; migration to newer template versions is explicit, previewed and reversible.
* Published stories also save clean HTML into the post content, so they stay readable in feeds, search, SEO plugins and if the plugin is deactivated.
* Roles: Managing Editor, Reporter and Designer (designers cannot publish).
* Updates from GitHub Releases.

= Security =

Template packages are data only: they never execute code. Styles are parsed by type, HTML is filtered by an allow-list, embeds are rebuilt from allow-listed providers, and ZIP files are checked for path traversal, symbolic links, oversized files and zip bombs, with image types verified from file contents. Full details are in SECURITY.md.

= Privacy =

The plugin makes no external requests by itself. Stories that contain video, audio or map embeds load those providers (YouTube in privacy-enhanced mode, Vimeo with Do Not Track). Google Fonts are loaded only if you enable them in Settings. Update checks contact GitHub (can be disabled in Settings).

== Installation ==

1. Upload the `advercio-story-studio` folder (from the release ZIP) to `/wp-content/plugins/`, or use Plugins → Add New → Upload Plugin.
2. Activate the plugin. Starter templates and roles are created automatically.
3. Go to **Story Studio** in the admin menu.

== Frequently Asked Questions ==

= Does deactivating the plugin delete my stories? =

No. Deactivation removes nothing. Uninstalling removes only roles and scheduled tasks, unless you enable "Delete data on uninstall" in Settings. Even then, your posts, pages and media are never deleted.

= Can I use templates made with ChatGPT, Claude or Gemini? =

Yes. Use Import Templates → Generate with AI to build a prompt, then paste the AI's JSON answer into Paste JSON. It is validated like any other package.

= Does it work with my theme? =

Stories render either full-screen (canvas mode, without the theme's header and sidebar) or inside your theme's content area. Story styles are scoped and use zero-specificity base rules to avoid conflicts.

= Does it work with Yoast SEO or Rank Math? =

Yes. The SEO title and description fields are copied to Yoast SEO or Rank Math when they are active. Without an SEO plugin, Story Studio outputs them itself.

== Changelog ==

= 0.1.0 =
* First pre-release. See CHANGELOG.md.

== Upgrade Notice ==

= 0.1.0 =
First pre-release. Test on a staging site before using in production.
