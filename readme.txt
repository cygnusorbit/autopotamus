=== Autopotamus ===
Tags: seo, ai, content, keywords, leads
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered plugin that plans, writes and measures toward your target keywords and leads. Early development: no features are active yet.

== Description ==

Autopotamus is in early development. This version contains the plugin scaffold, a settings area, a status page and a Connections page where you store your own AI provider keys (encrypted). It does not write content yet.

Planned: keyword targets, AI-assisted articles that wait for your approval, competitor checks, licensed or AI images, and lead capture. Autopotamus does not promise rankings or lead volumes.

== External services ==

Autopotamus uses no hosted service of its own. It makes external calls only when you press a button, and only to a provider you set up yourself. "Test connection" on the Connections screen sends a request to list models. "Generate test text" on the Activity Log screen sends the prompt you typed and the model name you entered to your default provider. Both send your API key in the request header. The providers:

* OpenAI (api.openai.com): sends a request to list models, with your API key in the request header. Terms: https://openai.com/policies/
* Anthropic (api.anthropic.com): sends a request to list models, with your API key in the request header. Terms: https://www.anthropic.com/legal/
* Google Gemini (generativelanguage.googleapis.com): sends a request to list models, with your API key in the request header. Terms: https://policies.google.com/terms
* Pixabay (pixabay.com): "Test connection" on the Connections screen sends one small search for the word "coffee", with your API key in the web address of the request (Pixabay requires this). When you press "Add image" on a draft in the Approval Queue, one search for the draft's keyword is sent to Pixabay (key in the web address, as Pixabay requires), the result is cached for 24 hours, and one image is downloaded from Pixabay's servers to your Media Library. Nothing is sent about visitors. Terms: https://pixabay.com/service/terms/

No visitor data is sent by this version. The text sent is the prompt you type on the Activity Log screen and, when you press "Suggest keywords" on the Keywords and Topics screen, a short prompt built from your niche, target country, language, audience, main outcome and the seed word you typed. When you press "Generate draft" on the AI Writer screen, two prompts go to your default provider: one built from your Site Profile (niche, country, language, audience, tone, reading level, words to avoid), the keyword and its intent, and one that adds the outline the AI wrote. The reply is saved as a draft in your own database and is never published. Your keyword list stays in your own database. The Activity Log stores no prompts or replies, only which ability ran, the provider, token counts and the estimated cost. AI features do not run until you set a monthly budget. A separate table keeps the before and after text of changes the plugin makes, so you can undo them. It stays in your own database and is deleted after 90 days. Requests that need approval and come from outside the admin screens (REST, MCP or scheduled jobs) are kept in a queue table in your database, with the input they were sent, for 90 days. Keys are stored encrypted in your database and are never shown again. When features that connect to other outside services are added (image APIs, Search Console, AdSense, Affigato), each one will be off until you opt in and will be listed here with what is sent and where.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.

== Changelog ==

= 0.0.1 =
* Initial scaffold: plugin header and development environment.
* Foundation: module registry, settings, admin menu and status page.
* Encrypted storage for API keys.
* Connections page for OpenAI, Anthropic and Gemini keys with a Test connection button.
* Abilities registry: every action is registered once and runs through one checked, logged path.
* Activity Log screen and a database table (autopotamus_runs) that records what ran, who started it and how it ended. It stores no prompts, article text, keys or visitor data, and rows older than 90 days are deleted daily.
* Pause all AI switch in Settings.
* Test text generation through your default provider, a monthly budget that stops AI when used up, and cost estimates from the prices you enter.
* Version store and one-click Undo on the Activity Log. Undo is refused if the value was changed again since.
* Approval Queue: medium and high risk requests from REST, MCP or scheduled jobs wait for you to Approve or Reject them.
* REST route autopotamus/v1/run for logged-in administrators (cookie login with the REST nonce).
* Setup Wizard shell: environment check and Connections steps, quick start and advanced paths, progress saved on your site. Other steps are placeholders until their features exist.
* Approval Queue: a new Drafts view lists the AI drafts with a Content Score (0 to 100, an estimate from simple rules; no AI and no external call; each check is listed), filters by status, keyword and minimum score, and Approve, Reject and Return to review buttons. Approve only marks a draft as approved; nothing is published. A draft edited after approval shows as "Edited since approval".
* AI Writer: pick a keyword and create a draft (outline first, then the article). It checks for a similar post first, flags the draft as AI-generated, never publishes, and Undo on the Activity Log moves it to the Trash unless you edited or published it.
* Keywords and Topics: a keyword list with search intent, archive and restore, an optional limit in Settings, and AI keyword suggestions you review before anything is saved.
* Site Profile: the wizard steps Business basics, Goal, Brand voice and Content rules save your answers on your site. Nothing is sent anywhere when you save them.
* Plugin Check clean-up: translators comment placed on the right line, wp_strip_all_tags in the AI Writer, and the filter-bypass flag removed from two post queries.
* Image sources: Connections has a Pixabay key (encrypted, with Save, Test connection and Remove) and an Image source setting.
* Refresh keeps links and images (G2): the AI is told to keep every link and image as written, the refreshed text may contain links and images, and Apply asks for the "Apply anyway" switch only when the proposal dropped a link or image, added one that was not in the post, or the post has items a refresh cannot keep (tables, embeds, code blocks, shortcodes, layout blocks). The review columns now show links and images.
* Weekly email (optional, off by default): a switch on the Weekly Review screen sends a plain-text copy of the Weekly Review once a week, on the day and hour you choose, to the address you enter (or the site admin email). It uses this site's own WordPress mail only; no outside service and no tracking. A week with no changes and nothing under Needs you is skipped. The card shows the next and last email, an email preview and a Send a test email button.
* Refresh polish: the Needs you panel (Dashboard and Weekly Review) lists refresh proposals waiting for review; the shortcode warning counts only registered shortcodes; the AI cost on the Refresh proposals tab shows a dollar sign; cards scroll sideways on narrow screens so table columns are not cut off; Approve and Reject style buttons sit side by side.
* Refresh guard (G1): a refresh keeps only headings, paragraphs, lists, bold, italic and quotes. Content Health now lists what a refresh would remove from each post (links, images, embeds, tables, code blocks, shortcodes, layout blocks), the Refresh proposals tab shows the same warning, and Apply needs the "Apply anyway" switch for such posts. The rule is enforced in the Apply ability, so requests from REST, MCP or cron are refused until the switch is used on that tab.
* Refresh (6B-2 and undo): the Approval Queue has a third tab, Refresh proposals, that shows the old and new text of a post side by side with the Content Score before and after. Apply replaces the title and text of the published post (it stays published, its address does not change) and is refused if the post changed after the proposal was made; Reject discards the proposal. Apply can be undone from the Activity Log until the post is edited again. Nothing is applied without a click.
* Refresh (6B-1, propose step): a Refresh button on each post in Content Health asks your AI provider to rewrite a published post and saves the result as a proposal. It uses AI budget, follows Pause all AI and the monthly budget, and never changes the live post. Reviewing and applying a proposal, and undo, come in the next steps. The proposal is kept in a post meta field that uninstall removes when you chose to delete data.
* Content Health (6A): a read-only screen under Content that scores your published posts with the rule-based Content Score and flags Low score, Stale (not updated for 12 months by default) and Thin (under your minimum words). It never changes a post, uses no AI and makes no external call. Scores are kept in a post meta field that uninstall removes.
* Autopilot Balanced level (5C-2): optional switch, off by default. The daily run then writes the AI draft itself instead of queuing a request, so it spends AI budget without asking first. Same limits as Careful (weekly maximum, Pause all AI, monthly budget, one try a day). It never publishes, approves or rejects, and only Autopilot's own daily call gets this exception.
* Autopilot (5C-1, Careful level): off by default. Once a day at the hour you choose (site time), it adds one article request to the Approval Queue for the oldest active keyword that has no AI draft yet. Nothing is written or charged until you approve the request. Limits: a weekly maximum (default 3), "Pause all AI", a monthly budget that must be set, one try per day. It never publishes. It uses WordPress's own scheduler and makes no extra external call.
* Weekly Review (5B): a screen under Overview for the last 7 days with Needs you, Fixing now and Already fixed. Already fixed lists changes made by the plugin (drafts created, images added, approvals) with an Undo button where undo is possible. It only reads data already on your site. The optional email is not built yet.
* Dashboard (5A): real panels instead of the placeholder: Needs you (requests waiting, drafts to review, drafts edited since approval), This month (estimated AI cost, budget used, AI calls, AI drafts), AI cost per day for 14 days as a chart with a text summary, Setup and health, and Recent activity. It only reads data already on your site; no external or AI call.
* Images 4B-3: Connections has two switches, "Convert images to WebP" (on by default; the original file is kept if the server cannot make WebP) and "Add an image when a draft is created" (off by default). The AI Writer form has an Image choice per run: Use the site setting, Add an image, or No image.
* Images: an "Add image" button on drafts in the Approval Queue fetches one licensed Pixabay image for the draft's keyword into the Media Library as the featured image, with alt text from the picture's tags and the photographer's credit. It can be undone from the Activity Log while the image is still the featured image.
* SEO Adapters: new AI drafts get the focus keyword and a meta description filled in for Yoast SEO, Rank Math or SEOPress when one is active. Existing values are never changed. A switch in the SEO Adapters screen turns it off. Nothing is sent anywhere and no AI is used.

== Upgrade Notice ==

= 0.0.1 =
Initial development version.
