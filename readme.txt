=== Autopotamus ===
Tags: seo, ai, content, keywords, leads
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered plugin that plans, writes and measures toward your keywords and leads. Drafts wait for your approval.

== Description ==

Autopotamus is in early development. It works with your own accounts and keys, and nothing is published without your approval unless you switch on publishing by agents or publishing by Autopilot, and set the conditions.

What is built so far:

* Content Generation: AI Writer with an Approval Queue, templates, bulk and scheduled requests, refresh proposals, and images from Pixabay or your own OpenAI or Google Gemini account.
* SEO Manager: keyword research and vault, topic map, content calendar, link ideas and orphaned posts, on-page audit, content health, SEO plugin adapters (Yoast SEO, Rank Math, SEOPress), and optional Search Console rank tracking and ranking health.
* Revenue Manager: offers, affiliate network disclosures, advert groups and slots, and your own AdSense code with a policy check.
* AI Settings: your own provider keys (stored encrypted), an Agent Module screen to set the provider per module, usage and cost, and a monthly budget cap.
* Dashboard, Weekly Review and Autopilot with a careful mode.

Planned: Leads, Social Media, a competitor check, and more settings. Autopotamus does not promise rankings, earnings or lead volumes.

== External services ==

Autopotamus uses no hosted service of its own. It makes external calls only when you press a button, or on the schedule you switch on (Autopilot, bulk and scheduled requests), or when an AI agent you allowed saves a draft and automatic images are on, and only to a provider you set up yourself. "Test connection" on the Agents screen sends a request to list models. "Generate test text" on the Activity Log screen sends the prompt you typed and the model name you entered to your default provider. Both send your API key in the request header. The providers:

* OpenAI (api.openai.com): sends a request to list models, with your API key in the request header. Terms: https://openai.com/policies/
* Anthropic (api.anthropic.com): sends a request to list models, with your API key in the request header. Terms: https://www.anthropic.com/legal/
* Google Gemini (generativelanguage.googleapis.com): sends a request to list models, with your API key in the request header. Terms: https://policies.google.com/terms
* OpenAI image generation (api.openai.com/v1/images/generations): only when you choose the image source "AI-generated (OpenAI)" and press "Add image" on a draft in the Approval Queue, or write a draft with the image option on. One request is sent with your API key in the request header, the image model name (the one shipped with the plugin, or your own) and a prompt built from the draft's title. The picture comes back in the reply and is saved to your Media Library. Terms: https://openai.com/policies/
* Google Gemini image generation (generativelanguage.googleapis.com): only when you choose the image source "AI-generated (Google Gemini)" and press "Add image" on a draft in the Approval Queue, or a draft is created with the image option on. One request is sent with your API key in the request header, the image model name in the address and a prompt built from the draft's title. The picture comes back in the reply and is saved to your Media Library. Terms: https://policies.google.com/terms and https://ai.google.dev/gemini-api/terms
* Pixabay (pixabay.com): "Test connection" on the Agents screen sends one small search for the word "coffee", with your API key in the web address of the request (Pixabay requires this). When you press "Add image" on a draft in the Approval Queue, one search for the draft's keyword is sent to Pixabay (key in the web address, as Pixabay requires), the result is cached for 24 hours, and one image is downloaded from Pixabay's servers to your Media Library. The same happens when a draft is created and "Add an image when a draft is created" is on. Nothing is sent about visitors. Terms: https://pixabay.com/service/terms/

* Google AdSense earnings (oauth2.googleapis.com, accounts.google.com and adsense.googleapis.com): only when you create your own Google OAuth client on the Earnings screen, click Connect and allow read-only access. Once a day (only while Sync every day is on) and when you press Sync now, the plugin trades its stored refresh token for an access token and asks for the daily estimated earnings of the last 31 days and your AdSense account name. It sends no visitor data and no post content. Switch the daily sync off or press Disconnect and nothing more is sent; Disconnect also deletes the client secret and the tokens. Google's terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy
* Google Search Console (oauth2.googleapis.com and www.googleapis.com): only when you paste your own service-account key on the SEO Settings screen, enter your property and switch Search Console on. Once a day (and when you press Fetch now) the plugin sends Google a signed sign-in request made from your key, then asks for the search queries and the page addresses your site got in the last 56 days (read-only). It sends no visitor data and no post content. Switch it off or press Disconnect and nothing more is sent; Disconnect also deletes the key, the stored positions and the stored page figures. Google's terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy
* Google AdSense (pagead2.googlesyndication.com): only when you paste your own AdSense code into a unit on the AdSense screen and switch AdSense on. The plugin itself sends nothing to Google. The code you saved is printed on your single posts, so your visitors' browsers load Google's script and Google may set cookies, as described in Google's terms. Where the law requires consent (for example in the EEA, UK and Switzerland) you need a consent tool. Terms: https://policies.google.com/terms
* Pages you type in Competitor Check (any website): only when you press "Check pages" on SEO Manager, Competitor Check, the plugin requests each address you typed, once, from your server (not from your visitors' browsers), with a plain request that names the plugin and your site address. Requests to private network addresses (other than your own site) are refused. Nothing from your site is sent in the request. The pages' text is read and counted on your site and only the figures and headings are kept, for one hour, for you only. Each website's own terms apply.

No visitor data is sent by this version. The text sent is the prompt you type on the Activity Log screen and, when you press "Suggest keywords" on the Keyword Research screen, a short prompt to the provider set for SEO Manager: the seed word, target country and language if you typed a seed word, otherwise your niche, audience, main outcome, target country and language. When you press "Generate draft" on the AI Writer screen, two prompts go to your default provider: one built from your Site Profile (niche, country, language, audience, tone, reading level, words to avoid), the keyword and its intent, and one that adds the outline the AI wrote. The reply is saved as a draft in your own database and is never published. Your keyword list stays in your own database. The Activity Log stores no prompts or replies, only which ability ran, the provider, token counts and the estimated cost. AI features do not run until you set a monthly budget. A separate table keeps the before and after text of changes the plugin makes, so you can undo them. It stays in your own database and is deleted after 90 days. Requests that need approval and come from outside the admin screens (REST, MCP or scheduled jobs) are kept in a queue table in your database, with the input they were sent, for 90 days. Keys are stored encrypted in your database and are never shown again. When features that connect to other outside services are added (image APIs, Search Console, Affigato), each one will be off until you opt in and will be listed here with what is sent and where.

Lead capture: when you switch on the sign-up form, visitors' email addresses (and a name if you ask for it) are saved in your own WordPress database only. They are sent to no outside service and the plugin sets no tracking cookie. You choose how long they are kept in Leads Settings, and you are responsible for your own privacy notice and email laws.

= SMTP server for campaign email =
When you switch on the SMTP connection in Leads, Sending (SMTP), campaign and test email is handed to the SMTP server you type in (your own mail provider). Autopotamus has no server of its own and sends nothing to us. Without the switch, email goes out through your site's normal WordPress mail. The email addresses of your contacts are sent only to that mail server, only when you click Send.

= Facebook (Meta Graph API) =
If you connect a Facebook Page in Social Media, Accounts, Autopotamus contacts graph.facebook.com (Meta) in two cases only: when you click Test connection, and when a post you approved is due. The Page access token you saved is sent in the request header, together with the Page ID and, for a post, its text and link. Nothing else is sent and nothing is sent on a schedule you did not approve. If you use Connect with Facebook, your browser goes to facebook.com (Meta) to sign in only after you click Connect. After you return, Autopotamus sends the one-time code with your own app ID and app secret to graph.facebook.com, then reads the list of Pages you manage and their Page tokens, which are stored encrypted. Nothing else is sent. Meta's terms and privacy policy apply: https://developers.facebook.com/terms/ and https://www.facebook.com/privacy/policy/

= Instagram (Meta, graph.instagram.com) =
If you connect an Instagram account in Social Media, Accounts, Autopotamus contacts graph.instagram.com (Meta) only when you click Test connection and when a post you approved is due. The access token you saved is sent in the request header; for a post, the caption and the public address of the image are sent. Meta's terms: https://developers.facebook.com/terms/ and Instagram's privacy policy: https://privacycenter.instagram.com/policy
If you use Connect with Instagram, your browser goes to instagram.com to sign in only after you click Connect. After you return, Autopotamus sends the one-time code with your own Instagram app ID and app secret to api.instagram.com and graph.instagram.com, which return a token valid for 60 days and your account name. Once a day, only while such an account exists, Autopotamus asks graph.instagram.com to renew the token before it ends.

= X (api.x.com) =
If you connect an X account in Social Media, Accounts, Autopotamus contacts api.x.com only when you click Test connection and when a post you approved is due. Each request is signed with your four X keys (OAuth 1.0a); only the signature is sent, never the keys. For a post, its text and link are sent. X bills your own developer account for these calls under X's own pricing. If you use Connect with X, your browser goes to x.com to sign in only after you click Connect. After you return, Autopotamus sends the one-time code and a PKCE verifier, with your own OAuth 2.0 client ID and secret, to api.x.com, then asks api.x.com who the account is. X's tokens last 2 hours, so when you test the connection or a post you approved is due, Autopotamus first sends the saved refresh token to api.x.com to get a new one. X's terms: https://x.com/en/tos and privacy policy: https://x.com/en/privacy

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.

== Changelog ==

= 0.1.0 =
* Leads: Custom Fields adds a field in a popup, and every screen now says leads instead of contacts.
* Leads: Import from ZapPopPop follows Form Matching and converts popup dates such as 31/01/2027.
* Leads: Lead Inbox and Contacts are now one set of leads inside the Lists screen. Click a list to see its leads; one popup shows and changes a lead. Old links open Lists.
* Leads: Lists, Tags and Segments show plain rows. Adding, editing and saving a segment open a popup.
* Fixed: a popup drop-down with more than 20 choices, or very long ones, is now kept as a text field so no answer is lost. A choice named 0 is kept.
* Import from ZapPopPop now brings the article, campaign, device and consent wording and time, when ZapPopPop saved them.
* Leads: popup plugins on your site can send sign-ups to your contacts and lists. Form Matching says where each popup field goes. Nothing is sent outside your site.
* Leads: Import from ZapPopPop brings its saved sign-ups into your contacts, lists and tags, after you check the counts.
* Leads Analytics: popup views, sign-ups and sign-up rate from ZapPopPop, and popup views per article. Only counts are stored.
* Competitor Check: add as many competitor pages as you like with the Add competitor button. Your addresses stay filled in after a check.
* Topic Map: State and Action have their own columns, so rows line up.
* One form layout on every screen: switches one per row beside fields, buttons at the bottom right. The Activity Log now shows the log first.
* Date fields match the other fields; amount and currency, and the contact search and list, sit on one row.
* Form buttons now sit at the right, and the Suggest keywords note is above its fields.
* Keyword Vault: each keyword is one row, with its stage under the keyword.
* Keyword Vault is now the right half of Keyword Research, and Add keyword opens in a popup.
* Fixed: keyword suggestions follow your seed word instead of your site niche.
* Fixed: short AI replies could be cut off by a low token limit.
* Image source and the two image switches moved from Agents to Agent Module.
* Fixed: choosing an AI image source stopped the screen with a fatal error.
* Images: Google Gemini can now make featured images with your saved Gemini key. The image model and estimated price are filled in for both Gemini and OpenAI.
* The Connections screen is now called Agents, and "Provider for each Module" is now "Agent Module".
* Connections: each card shows whether its key passed the last connection test, and when.
* Compact forms: fields and switches share rows on every screen, with shorter provider cards.
* Connections: pick a provider from one drop-down to see its card. A saved key shows as dots and its last 4 characters.
* Save and other main form buttons now sit on the right on every Autopotamus screen.
* Connections: the settings card is laid out in even columns, with each explanation under its own field and Save on the same row as the switches.
* Connections: only the API key is needed. The model and its estimated price are filled in from a list shipped with the plugin; both can be changed under Advanced. Gemini thinking tokens are now counted in the cost.
* Connections: one card per provider with its model, prices and key and one Save button, laid out in a grid.
* Autopilot: new switch "Publish drafts that meet your conditions" (off by default, needs Balanced). Publishing uses the same conditions and weekly limit as publishing by agents.
* Publishing conditions: new "Needs a length within your word range", on by default.
* A draft saved by an AI agent now gets an image too when "Add an image when a draft is created" is on.
* MCP and Abilities: new switch "Agent may approve and publish" (off by default). When on, your agent can publish an article it wrote itself, without the Approval Queue, only if it meets your conditions: a weekly limit (7), a lowest Content Score (80), a keyword from your list and no similar post. A draft you edited or unpublished is never published by an agent. Undo on the Activity Log turns a published article back into a draft.
* MCP and Abilities: new action "Save a draft written by an AI agent" (REST and MCP, off for agents until you switch it on). The agent writes the article with its own AI, so no provider key or budget is used. This action only creates a draft. The request waits in the Approval Queue unless you switched on publishing by agents.
* Thai: part of the translation ships with the plugin (menu, Dashboard, Setup Wizard, module overview screens, Modules, Languages, Content Generation, SEO Manager and Leads). Other screens are still in English.

= 0.0.7 =
* Screens: titles and labels stay on one line (table row labels and headers, card titles, tile labels).

= 0.0.6 =
* Approval Queue: each request now says in plain words where it came from (a screen, an outside tool through the REST address, an AI tool, a scheduled job), shows the sender's note if there is one, and earning requests say the source name is typed by the sender and not checked.

= 0.0.5 =
* Earnings, AdSense sync: a Remove the saved client button deletes a saved Google client ID and secret before you connect.
* Earnings: optional automatic AdSense sync on the Earnings screen. Off by default. You use your own Google OAuth client and read-only access; the client secret and the token are stored encrypted; the daily job runs only while Sync every day is on; Disconnect deletes everything it stored. Disclosed under External services.
* Earnings CSV import: an AdSense report file is recognised (source preselected) and the currency is read from a header such as Estimated earnings (USD).
* Earnings: a card on the Earnings screen adds the approved and paid referrals of your Affigato program (read from the Affigato tables on the same site, only when you press the button, nothing is sent outside your site).
* Revenue Manager: other tools can add an earning through the new Add an earning ability (REST and MCP, once you switch it on under Settings, MCP and Abilities). A call from outside waits in the Approval Queue unless Autopilot lets it through.
* Reports: three new CSV downloads (earnings by source, by article, and the full ledger). The Revenue Manager overview and the Dashboard card now show what you earned in the last 30 days.
* Revenue Manager, Earnings: import earnings from a CSV file of any network (AdSense, Amazon, Affigato and others). You match the columns in a second step before anything is added. Rows already imported are skipped, so the same file can be imported twice. The file is read on this site and is not kept.
* Revenue Manager: new Earnings screen. Type in money you earned (date, source, amount, currency, optional article and advert slot). Stored on this site only; nothing is sent anywhere.
* Dashboard: the Revenue Report is built. It shows earnings by source, article and advert slot for 7, 30 or 90 days, with earnings per 1,000 views where views were counted. Each currency is shown on its own and nothing is converted.
* Module menu: the first tab of every module is now called Overview (it was Analytics).
* Module menu: the section names (Create, Setup and so on) are removed; each module column is one flat list of its screens.
* Content Generation menu: the Review section is removed; Approval Queue and History now sit under Create.
* Module menu: each section folds with a chevron; only the section you are in starts open, and you can open as many as you like.
* Settings: the first screen is named Overview, because it is a home page for the other Settings screens and not a report.
* Setup Wizard: every step explains what to do, and the footer says which steps Quick start and Advanced show.
* Setup Wizard: fields fill the card, help text and character counter share one line, the progress bar is full width and the buttons sit at the right.
* Settings: the first screen of the Settings module is an overview. Setup and health explains each row, and every Settings screen has a card with a plain description and an Open button.
* Appearance: every skin and page structure card shows a small drawing of where the module menu sits.
* Appearance: the screen has two tabs, Appearance and Import and Contrast Report. New skin sits at the top right of the Your skins card.
* Appearance: the skin editor is tidier. It opens alone on the screen, colours have plain names in folded groups, a live preview stays beside them and the Save bar stays in view.
* Skins: a third page structure, Top bar (the module menu as one bar across the top, scrolling sideways when it is long), and a starter skin that uses it. The Rail column no longer keeps a minimum width, so it stays slim.
* Skins: a skin can choose a page structure (Classic, Rail, Right column) and two starter skins use them. The skin editor offers the same choice.
* Appearance: the skin editor. Make your own skin: pick every colour for light and dark, the font, corner radius, sidebar and content widths, with a live preview. Copy, delete, export and import skins as JSON.
* Skins: custom skins are kept as data (up to 20) and pass the same checks as a skin folder, including the contrast check. They can be copied, exported and imported as JSON. No code is possible in a skin.
* Skins: every screen is placed by the skin's layout. A screen that is not yet split into blocks is one block, so a skin can still move it.
* Skins: the Dashboard is built from named blocks (setup banner, module cards, period switch, number tiles, chart with Needs you, this month). The chart and Needs you can also be placed on their own.
* Skins: Brand Voice, Appearance, AI Writer and Keyword Vault are built from named blocks that a skin's layout can place. The classic order is unchanged.
* Skins: the page frame (header bar, module column, title and screen) is now drawn from the skin's frame layout. The classic layout looks the same as before.
* Skins: the layout engine (regions, rows, columns and named blocks) from the shared DocuKnow pack format is in the plugin, and a skin can now carry a layout file. Nothing changes on screen yet.
* Spacing: screens are more compact by default (smaller card padding, gaps, paragraph and table spacing). Appearance has a Compact spacing switch, for you only, to go back to roomier spacing.
* Brand Voice and Setup Wizard: suggestion buttons keep a clear on/off look and work with the keyboard; the count and help lines follow your choices.
* Brand Voice and Setup Wizard: every field has a short help line and an example; Tone and Words to avoid have click-to-add suggestions; Reading level explains each choice; text fields show a character count; the Brand Voice list of what the AI receives updates as you type.
* AI Writer and similar forms: the card heading divider runs the full width and the short fields share the row evenly.
* Dashboard: the module cards moved to the top.
* Dashboard: the Setup and health and Recent activity cards are removed (they stay on each module's Analytics screen).
* Buttons: secondary buttons now have a tinted fill and a coloured border so they stand out on white cards.
* Filter forms: the fields stretch to fill the full width of the row.
* Layout: pages, charts and long text fields stretch to the full width of the content column.
* Forms: short fields (drop-downs, numbers) that follow each other now share a row; long fields and help text keep their own line.
* Filter forms (Keyword Vault, On-Page Audit): the drop-downs and fields sit in one row instead of one per line.
* Header: Documentation and Support links at the right of the Autopotamus header; they open in a new tab only when clicked and send nothing.
* Tables: click a column heading to sort the rows on the page; on a phone a table with three or more columns shows as stacked cards with each value labelled.
* AI Settings, Settings: a switch, off by default, "Try another provider if one fails". When on, a failed request goes to your default provider and then to any other provider you saved a key for; only providers you connected are ever contacted.
* Social Media, Accounts: Connect with X (OAuth 2.0 with your own X app; the sign-in renews itself). Connect with Facebook and Connect with Instagram. Save your own Meta app details once (the secret is stored encrypted), click Connect, sign in on Meta's page and come back; Facebook lists your Pages to tick, Instagram connects the account and renews its 60-day token by itself. The paste-a-token forms moved under Advanced. Meta calls are disclosed in External services.
* The logo at the top of the module sidebar is bigger (48px) and sits in the same row as the name, with the version under the name.
* New brand images: the colour logo at the top (top bar and module sidebar header) and the white icon in the WordPress menu.
* The module sidebar is now fixed in place at full height beside the WordPress menu, with the same measures as a settings app sidebar (220px wide, 84px header with a version pill, 40px rows, 32px sub-items, thin scrollbar), and it follows the WordPress menu when that is folded.
* Module screens now have a dark sidebar like a settings app: logo, name and version on top, section labels, an icon in front of every item, and a chevron that opens or closes an item's views without leaving the page. On small screens a Menu button shows the list. The sidebar colours are the new --wee-color-sidebar tokens of the skin engine.
* AI Writer: a Before you write card lists what is missing (keyword, AI provider, monthly budget, word limits) with a button to each screen, an Add a keyword button replaces the grey line, and an Add another keyword link sits next to the keyword list.
* Approval Queue: each draft has a Preview with the whole article, its meta description, focus keyword, excerpt and Content Score checks, and the Approve, Reject and Edit in WordPress buttons. The Drafts and Requests tables have four columns and no longer scroll sideways; a request shows a short summary with Show details.
* Left column of each module in a new style: the module name on top, small section labels (for example Create, Review, Setup), and screens with views (Approval Queue: Requests, Drafts, Refresh proposals) that open under their name. Add-ons can place screens with the filters autopotamus_menu_sections and autopotamus_menu_views.
* Bulk and Schedule: add-ons can raise the queue size, the requests per day and the requests filed per hourly check (Core stays at 50, 10 and 5). Approval Queue > Drafts has a hook for add-on cards.
* Autopilot: after its own Balanced run writes a draft, add-ons are told and may approve that draft (approving never publishes). Core approves nothing itself.
* Autopilot and the Weekly Review email: add-ons can hold a run and give the reason, which the screen then shows. Core itself holds nothing.
* Advert Manager: add-ons can adjust the weight of each advert before one is picked and are told which one was shown. The pick stays the same for a post, slot and time window, so cached pages stay correct.

= 0.0.4 =
* API and Webhooks: new Settings screen. Switch the API on (off by default) and make a key (shown once; only a fingerprint is stored). Other tools send it in a header, never in the address, to read the status or to add a lead (the sender must supply the consent wording). Autopotamus makes no outgoing call for this.
* Smart Placement: runs one test at a time. Add-ons can raise that limit and react when a winner is used.
* Settings, Modules: when an add-on plugin brings modules of its own, they are listed under "Add-on modules" with a Toggle-Slide each, off by default.
* Settings, Modules: Toggle-Slide switches to turn Social Media, Revenue Manager, SEO Manager, Autopilot and Leads on or off. Everything is on by default. Off hides the module's screens and stops its public or scheduled work; nothing is deleted, so switching it on again restores it. Leads keeps its email send queue and unsubscribe page working while off.
* Settings, MCP and Abilities: lists what AI agents could ask Autopotamus to do. Every action is private until you switch it on. An agent connects through the free WordPress MCP Adapter plugin (not installed by Autopotamus) and always acts as the signed-in user, so it can never do more than that user may. Medium and high risk actions wait in the Approval Queue for you. Nothing is sent anywhere by Autopotamus itself.
* SEO Manager, Competitor Check: type competitor page addresses, as many as you like, (and optionally pick one of your own posts) and compare word count, headings, images, links and FAQ markup, with a list of competitor headings your post does not seem to cover. It reads only the pages you type, one request each, when you press the button.
* Revenue Manager, Affigato Offers: if the Affigato plugin is active on the same site, lists its Creatives (banners and text links) and copies the ones you choose into your Offers as Own offers, with the destination address unchanged. Nothing is sent anywhere and Autopotamus works without Affigato.
* Plugin Check clean-up: removed strip_tags() and suppress_filters, sanitised the keyword filter in On-Page Audit, documented the nonce checks on form screens, and shortened the readme short description and upgrade notice to the allowed length.
* Revenue Manager, Advert report: an optional switch in Revenue Settings (OFF by default) counts how often each advert is seen and clicked. A small script on pages that show an advert sends daily totals to your own site only. No cookies, no IP addresses, no personal data and no outside service. The counts show in Advert Manager, Report.
* Revenue Manager, Smart Placement: test two paragraph positions for one slot. Posts are split by post number, so each post always shows one position and page caches stay correct. A winner needs at least 200 views in each position and a clear difference in click rate, and nothing changes until you press Use. It needs the counts above. No outside service.
* Revenue Manager, Monetization Engine: a switch in Revenue Settings (OFF by default, needs the counts) lets each group show adverts with a higher click rate more often. You can enter your own value of one click per network; nothing is read from a network. Nothing is hidden or redirected, every advert keeps at least a quarter of its share, and an advert with under 50 views stays at its normal share while it learns.

= 0.0.3 =
* Social Media, step 8c: Calendar (a month of posts listed by day, with links to review or edit each one), Repurpose (turns one of your published articles into one draft per connected account, written by rules or, if you switch it on, by your own AI provider; it only makes drafts, nothing is sent) and Analytics (waiting, scheduled and failed posts, posts per account, and sign-ups that came through tagged social links).
* Dashboard, step 9a: a 7, 30 or 90 day switch, status chips (AI providers, email sending, Search Console), six number tiles that open their module, an activity chart that follows the period, Needs you now includes failed social posts and email problems, and one card for each module with a line of real numbers.
* Dashboard, step 9b: Reports now has Lead Report (leads by day, article, keyword and source), Article Performance (clicks, impressions and position for each page from your own Search Console, last 28 days against the 28 days before) and Export (CSV of each report; totals only, no email addresses). Revenue Report still waits for a source of earnings data.
* Dashboard, step 9c: every module has its own accent colour (a bar beside the open item in its left column and a coloured top edge on its Dashboard card); the colours are skin tokens with light and dark values, so every skin and dark mode keep working.
* Settings, step 9d-1: Data and Privacy (how long the Activity Log is kept, delete data on uninstall, what is stored with row counts, links to the WordPress personal data tools) and Import and Export (download your settings as a JSON file and load them on another site; keys, passwords, tokens and email addresses are never in the file, and loading never switches on autopilot, the weekly email, adverts, AdSense or the sign-up form).
* Settings, step 9d-2: Debug Log, shown only while WP_DEBUG is on in wp-config.php: the latest 300 problems (failed AI runs, email errors, failed social posts) with a level and a module filter and a Clear log button. Nothing is written while WP_DEBUG is off, nothing leaves your site, and long key-like strings are hidden.
* Settings, step 9d-3: Performance (read-only: the few style rules Autopotamus adds to the public site and when, its scheduled jobs with their next run, and the size of its database tables; it adds no script files to the public site) and Languages (the writing language, the site and admin languages, and whether the plugin's own text is translated).
* Content Generation, step 9d-4: Settings (a default category and an automatic excerpt for new AI drafts, and the switch that fills the focus keyword and meta description of your SEO plugin; drafts stay drafts and posts) and Brand Voice (tone, reading level and words to avoid, with the exact lines the AI receives; the same answers as the Setup Wizard).
* SEO Manager, Keyword Vault stages: every active keyword shows a stage worked out from your site: Researched, Targeted (a post covers it) or Ranking (your Search Console shows impressions for it), with a stage filter. Nothing is stored or sent for this. The unused Settings > Images and Stock Photos placeholder was removed; images live in Content Generation.
* SEO Manager, Redirects: a basic redirect manager. Add up to 200 rules that send an old address on your site to a new address (a page on your site or any http or https address) with a permanent 301 redirect, and delete them. Nothing is stored or sent when a visitor is redirected, and a rule that would send a page to itself or to a rule that sends it back is refused.
* Social Media, step 8b: Instagram (professional account, your own Meta app and Instagram access token) and X (your own X developer app keys, signed requests) accounts, an image address on posts (Instagram needs a public JPEG), text limits per network, and a cost note on the confirm page for X. Every post still needs your click on the confirm page.
* Social Media, step 8a: Settings (default hashtags, approval switch on by default, link tags), Accounts (a Facebook Page, connected with your own Facebook developer app and a Page access token that is stored encrypted and never shown), Posts (Draft, Approval Pending, Scheduled, Published, Failed) and New Post. A post is sent only after you click Approve (or Schedule, when approval is off) on a confirm page that names the Page and shows the exact text. The Calendar, Repurpose and Analytics are not built yet.
* Leads, step 7e: Automations and AI Tools. Automations holds one welcome sequence of up to 5 emails (off by default): people who sign up through your form with the consent switch get the emails after the number of days you set, each one only while they are still subscribed. AI Tools: an Email check (plain rules, no AI, nothing leaves your site) and Write with AI, which asks your own AI provider for a draft that is saved as a Template and never sent; only your topic and your site description are sent to the provider, never contact data.
* Leads, step 7f: Sending (SMTP). Sender details (From name and address, Reply-To, company name and address, unsubscribe wording, batch size and gap), an optional SMTP connection of your own (the password is stored encrypted and never shown), a test email to yourself, and the Send button on a Ready campaign. Each send shows the exact count and needs a confirm switch; only people with the status Subscribed get it; every email carries your company line and an unsubscribe link (also the List-Unsubscribe header) and the unsubscribe page works without a login; Pause, Resume and Cancel; the latest 50 errors are listed. There is no open or click tracking.
* Leads, step 7d: Templates (six ready templates you can install, your own, duplicate, use) and Campaigns (draft, subject, preview, audience of subscribed contacts by all, list, tag or segment with a live count, mark Ready). Nothing can be sent yet: sending arrives with the SMTP step. New table autopotamus_mail.
* Leads, step 7c: Import and Export (CSV file or WordPress Users, checked first and counted before anything is added; you confirm you may contact these people; imported people have no consent time and start as Pending unless you choose Subscribed; CSV export of all contacts) and the WordPress personal-data export and erase tools now include contacts. Nothing is sent and no file is kept.
* Leads, step 7b: Contacts (every person with a subscription status: Subscribed, Pending, Unsubscribed, Bounced, Complained; search, filter by list or tag, add or change a contact, delete), Lists, Tags and Segments (saved filters) and Custom Fields (text, number, date, select, radio). A contact you add yourself starts as Pending and has no consent time. New tables autopotamus_terms and autopotamus_term_map. Nothing is sent.
* Leads, step 7a: Lead Capture (a sign-up form after your posts, or the shortcode [autopotamus_optin]; the consent switch is off until the visitor turns it on, and its exact wording and time are saved with the lead), Lead Inbox (status, notes, source article, keyword, campaign, device), Leads Settings (how long to keep leads) and Leads Analytics. Spam protection uses a hidden field, a minimum time and a limit per visitor. New table autopotamus_leads.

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

= 0.1.0 =
Leads is now one place: your lists, with leads inside. Popup plugins can send sign-ups to your lists. Your data is kept.

= 0.0.7 =
A layout fix: titles and labels no longer wrap onto two lines. No settings change.

= 0.0.6 =
The Approval Queue now shows where each request came from. No settings change.

= 0.0.5 =
Adds the Earnings ledger (manual, CSV, Affigato and an optional AdSense sync), skins with page structures and a skin editor, a flat module menu and compact spacing. The AdSense sync is off until you connect it.

= 0.0.4 =
Adds module switches, Competitor Check, Affigato Offers, MCP and Abilities, an advert report, Smart Placement tests and a Monetization Engine. Counting and the engine are off until you switch them on.

= 0.0.3 =
Adds Leads, Social Media (every post approved by you first), a rebuilt Dashboard, Reports with CSV export, module switches, Redirects and Competitor Check. Anything that sends or posts is off until you switch it on.

= 0.0.2 =
Adds SEO Manager tools (topic map, calendar, link building, optional Search Console), Revenue Manager (offers, adverts, AdSense) and AI Settings. Search Console is off until you connect it.

= 0.0.1 =
Initial development version.
