=== Autopotamus ===
Tags: seo, ai, content, keywords, leads
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered plugin that plans, writes and measures toward your target keywords and leads. Writes drafts that wait for your approval, tracks keywords and rankings, and manages adverts. Early development: more modules are still being built.

== Description ==

Autopotamus is in early development. It works with your own accounts and keys, and nothing is published without your approval.

What is built so far:

* Content Generation: AI Writer with an Approval Queue, templates, bulk and scheduled requests, refresh proposals, and images from Pixabay or your own OpenAI account.
* SEO Manager: keyword research and vault, topic map, content calendar, link ideas and orphaned posts, on-page audit, content health, SEO plugin adapters (Yoast SEO, Rank Math, SEOPress), and optional Search Console rank tracking and ranking health.
* Revenue Manager: offers, affiliate network disclosures, advert groups and slots, and your own AdSense code with a policy check.
* AI Settings: your own provider keys (stored encrypted), a provider for each module, usage and cost, and a monthly budget cap.
* Dashboard, Weekly Review and Autopilot with a careful mode.

Planned: Leads, Social Media, a competitor check, and more settings. Autopotamus does not promise rankings, earnings or lead volumes.

== External services ==

Autopotamus uses no hosted service of its own. It makes external calls only when you press a button, and only to a provider you set up yourself. "Test connection" on the Connections screen sends a request to list models. "Generate test text" on the Activity Log screen sends the prompt you typed and the model name you entered to your default provider. Both send your API key in the request header. The providers:

* OpenAI (api.openai.com): sends a request to list models, with your API key in the request header. Terms: https://openai.com/policies/
* Anthropic (api.anthropic.com): sends a request to list models, with your API key in the request header. Terms: https://www.anthropic.com/legal/
* Google Gemini (generativelanguage.googleapis.com): sends a request to list models, with your API key in the request header. Terms: https://policies.google.com/terms
* OpenAI image generation (api.openai.com/v1/images/generations): only when you choose the image source "AI-generated (OpenAI)" and press "Add image" on a draft in the Approval Queue, or write a draft with the image option on. One request is sent with your API key in the request header, the image model name you entered and a prompt built from the draft's title. The picture comes back in the reply and is saved to your Media Library. Terms: https://openai.com/policies/
* Pixabay (pixabay.com): "Test connection" on the Connections screen sends one small search for the word "coffee", with your API key in the web address of the request (Pixabay requires this). When you press "Add image" on a draft in the Approval Queue, one search for the draft's keyword is sent to Pixabay (key in the web address, as Pixabay requires), the result is cached for 24 hours, and one image is downloaded from Pixabay's servers to your Media Library. Nothing is sent about visitors. Terms: https://pixabay.com/service/terms/

* Google Search Console (oauth2.googleapis.com and www.googleapis.com): only when you paste your own service-account key on the SEO Settings screen, enter your property and switch Search Console on. Once a day (and when you press Fetch now) the plugin sends Google a signed sign-in request made from your key, then asks for the search queries your site got in the last 56 days (read-only). It sends no visitor data and no post content. Switch it off or press Disconnect and nothing more is sent; Disconnect also deletes the key and the stored positions. Google's terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy
* Google AdSense (pagead2.googlesyndication.com): only when you paste your own AdSense code into a unit on the AdSense screen and switch AdSense on. The plugin itself sends nothing to Google. The code you saved is printed on your single posts, so your visitors' browsers load Google's script and Google may set cookies, as described in Google's terms. Where the law requires consent (for example in the EEA, UK and Switzerland) you need a consent tool. Terms: https://policies.google.com/terms

No visitor data is sent by this version. The text sent is the prompt you type on the Activity Log screen and, when you press "Suggest keywords" on the Keywords and Topics screen, a short prompt built from your niche, target country, language, audience, main outcome and the seed word you typed. When you press "Generate draft" on the AI Writer screen, two prompts go to your default provider: one built from your Site Profile (niche, country, language, audience, tone, reading level, words to avoid), the keyword and its intent, and one that adds the outline the AI wrote. The reply is saved as a draft in your own database and is never published. Your keyword list stays in your own database. The Activity Log stores no prompts or replies, only which ability ran, the provider, token counts and the estimated cost. AI features do not run until you set a monthly budget. A separate table keeps the before and after text of changes the plugin makes, so you can undo them. It stays in your own database and is deleted after 90 days. Requests that need approval and come from outside the admin screens (REST, MCP or scheduled jobs) are kept in a queue table in your database, with the input they were sent, for 90 days. Keys are stored encrypted in your database and are never shown again. When features that connect to other outside services are added (image APIs, Search Console, Affigato), each one will be off until you opt in and will be listed here with what is sent and where.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.

== Changelog ==

= 0.0.2 =
* Skins, step 1: the admin colours, sizes and fonts now come from a small skin engine, with Mint as the built-in skin, instead of a fixed file. A skin is a folder with two JSON files and no code. Nothing looks different yet; the skin screen follows.
* Skins, step 2: the skin now also defines six chart colours per mode, success, warning, danger and info colours, a wider content width and table colours, all checked for contrast and for readability with colour-blind vision. Nothing uses them yet.
* Skins, step 3: a new Settings > Appearance screen. Choose the skin for the whole site and switch dark mode on or off for yourself (a Toggle-Slide switch). The admin screens now follow your dark mode choice, and in dark mode the titles and headings are readable on their own dark background.
* Skins, step 4: the Pro add-on can now add its own skins. A skin can no longer take the id of a skin that is already installed.
* Menu reorganised into modules: the WordPress menu lists Dashboard, Overview, Content and Settings; each opens on an Analytics tab and shows a left column of its screens. Screen addresses are unchanged.
* Fixed: the Dashboard was printed twice, and Toggle-Slide switches lost their track after the Content Health restyle.
* Remaining screens restyled: Weekly Review, Autopilot, Keywords and Topics, AI Writer, Settings, Connections (key state as a badge), SEO Adapters, Status, Setup Wizard and Appearance now use the shared panel headers; the SEO Adapters table uses the plugin's own table style.
* Activity Log restyled: the log is a card with a header and count, the time stays on one line and the status is a coloured badge.
* Menu rebuilt into nine modules: Dashboard, Content Generation, Social Media, Revenue Manager, SEO Manager, Autopilot, Leads, AI Settings and Settings. Dashboard has two tabs, Dashboard and Reports; Reports replaces Overview and holds Weekly Review and Activity Log. Autopilot is its own module. Keywords and Topics, Content Health and SEO Adapters moved into SEO Manager, and Connections moved into AI Settings. Every planned tab is listed, and a tab that is not built yet says so. Screen addresses are unchanged except the old Overview module address.
* SEO Manager, step 2: Keyword Research (add keywords and ask for suggestions, with a country and language for the request), Keyword Vault (search, intent and status filters), On-Page Audit (pick a post and a keyword and get a score with a list of checks; it only reads the saved post text, no AI and no outside call), SEO Settings (keyword limit, moved from Settings, and the audit's smallest word count) and a SEO Analytics tab with counts and the newest keywords.
* AI Settings, step 3: Provider for each Module (Content Generation and SEO Manager can use their own provider; if it has no readable key or incomplete settings, the default provider is used), Budget and Limits (a monthly cap for each module on top of the overall budget), Usage and Cost (calls, tokens and cost by provider and by action, and the latest calls, read from your own Activity Log), Settings (how long to wait for a provider, and what each action sends), an Analytics tab, and a Get an API key link on each provider card. The link only opens the provider's own page when you click it; this plugin sends nothing there.
* Content Generation, step 4a: Templates (save up to 20 sets of extra instructions and pick one in AI Writer; the text is added to the outline and article prompts that go to your provider) and History (every AI Writer and Refresh run with status, provider, tokens and cost, read from your own Activity Log).
* Content Generation, step 4b: Bulk and Schedule (pick up to 50 active keywords, a template, a start time and how many per day; when a slot is due, an hourly check files one AI Writer request in the Approval Queue. Nothing is written or sent to your provider until you approve a request, and the check skips while "Pause all AI" is on or the monthly budget is not set or used up).
* Content Generation, step 4c: AI images. A new image source, AI-generated (OpenAI), makes one landscape featured image for a draft with your OpenAI key, a GPT image model you name and the price per image you enter. The cost counts in your monthly budget and the Content Generation cap. Images tab shows the image setup. The article title is sent to OpenAI when an image is made.
* Revenue Manager, step 5a: Offers (a library of affiliate links, your own offers and lead magnets, with Archive and Restore), Affiliate Networks (Amazon Associates with its required disclosure sentence, and Other network; a switch each), Settings (default disclosure text) and Analytics (counts only). Nothing shows on your public pages yet and no outside service is called.
* Revenue Manager, step 5b: Advert Manager (Groups of offers with a weight each, Slots that place a group after paragraph N, at the end of a post or by the shortcode [autopotamus_advert slot="ID"]). A switch in Revenue Settings turns adverts on for your public pages and is OFF by default; a limit sets the most adverts on one page. Adverts are plain HTML with no script or cookie. An affiliate advert is labelled "Advert", shows its network's disclosure, uses rel="sponsored nofollow" and only shows when its network is switched on. The offer shown changes every 6 hours and is the same for every visitor in that period. Links are never hidden or redirected and no prices are shown.
* Revenue Manager, step 5c: AdSense. Paste the code AdSense gives you into a unit (checked on save: only Google hosts and only the AdSense script and ins tag are accepted) and place it after paragraph N, at the end of a post or by the shortcode [autopotamus_adsense unit="ID"]. The code is printed exactly as saved and is never changed, hidden or refreshed. A switch in Revenue Settings turns AdSense on and is OFF by default; other switches control the label "Advertisement" and hiding units from logged-in editors (on by default). A Policy check tab lists the AdSense rules, including consent for visitors in the EEA, UK and Switzerland. There is no account connection and no earnings data yet.
* Revenue Manager, step 5d: the Analytics tab shows a Setup progress card with seven checks (offer, network, group, slot, adverts on, AdSense unit, AdSense on), each linking to its screen. Revenue Settings has headings for Adverts and AdSense. Earnings stay "Not enough data" until link tracking exists.
* SEO Manager, step 6a: Topic Map. Your active keywords (up to 200) are grouped into clusters by shared words, with no AI and nothing sent anywhere. Each keyword shows as Covered (a post has it in the title, or AI Writer made a draft for it) or Gap, and a gap has a "Write it" button that opens AI Writer with that keyword chosen.
* SEO Manager, step 6b: Content Calendar. Plan a publish date for any active keyword (up to 200 plans). The list is grouped by month and shows each plan as Idea, Draft or Published (Overdue when the date has passed and there is no post), with a "Write it" button that opens AI Writer with the keyword chosen. Nothing is written or published automatically.
* SEO Manager, step 6c: Link Building. Two read-only lists over your published posts (up to 500): Link ideas (a post's text already holds the topic of another post but does not link to it; posts that nobody links to come first) and Orphaned posts (no other post links to them). No AI is used and nothing is sent or changed. Outreach drafts are not built yet.
* SEO Manager, step 6d (part 1): Search Console connection on SEO Settings. Off by default. You use your own Google service account (read-only), paste its key (stored encrypted, never shown again) and your property, and switch it on; a daily job and a Fetch now button read your search queries and keep position, clicks, impressions and CTR for each active keyword. Disconnect deletes the key and the stored data. The Rank Tracker and Ranking Health screens follow in the next patch.
* SEO Manager, step 6d (part 2): Rank Tracker (position, change against the 28 days before, clicks, impressions and CTR for each active keyword) and Ranking Health (Striking distance: positions 8 to 20; Low CTR on page one; Slipping). Both read the data already stored from your Search Console and make no outside call. A keyword shows "No data yet" until Google has impressions for its exact words.
* Approval Queue Requests: the time stays on one line and long previews are boxed and scroll.
* Approval Queue restyled: panel headers on Requests, Drafts and Refresh proposals (the proposal title links to the post), the Content Score and Status cells stay on one line, and the Drafts filters form a toolbar.
* Content Health restyled: panel headers, flags as coloured badges, the flag filter as pills (the same pills now style the filter rows on the Approval Queue and Keywords and Topics), and the two limits side by side.
* Dashboard, step 1: panels have a header with a divider, and AI cost per day sits beside Needs you.
* Tables, step 1: digits line up in every table, and number columns (the Words column in the Approval Queue Drafts view first) are right-aligned.
* Charts, step 1: the AI cost per day chart on the Dashboard has a value axis, grid lines, date labels and a legend, and uses the skin's chart colour.
* Layout, step 4: the Dashboard shows a setup banner with one main button until the Setup Wizard is done.
* Layout, step 3: screens with their own tabs (the Approval Queue first) show the tabs as a card on the left and the open tab beside it.
* Layout, step 2: buttons, form fields, links, notices, badges and tables on every screen now take their colours and sizes from the skin, so a skin and dark mode change them too.
* Layout, step 1: every screen now starts with a header bar on a tinted page, and the screens are plain rows in the WordPress Autopotamus menu, with the groups as small section labels. The in-page sidebar, its mobile drawer and its open and closed memory are gone.
* Skins, step 5: a contrast check. A skin whose text, link or chart colours are too hard to read, in light or in dark, is not loaded, and Settings > Appearance says why. The built-in skin's dark error text was a little too dim and is now brighter. The Appearance screen has a contrast report.
* Version 0.0.2: readme description updated to list what is built.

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

= 0.0.2 =
Adds SEO Manager tools (topic map, calendar, link building, optional Search Console), Revenue Manager (offers, adverts, AdSense) and AI Settings. Search Console is off until you connect it.

= 0.0.1 =
Initial development version.
