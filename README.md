# BlogLogistics Markdown for Agents

BlogLogistics Markdown for Agents advertises, validates, live-verifies, and safely edits user-curated Markdown companion files and `llms.txt` for AI agents without generating Markdown or checking the filesystem on public page loads.

## Philosophy

The plugin deliberately keeps editorial control with the site owner. It never generates Markdown or derives machine-readable content automatically from WordPress.

Users create and curate those files themselves. Administrators and Editors can use the optional plain text editor for existing `llms.txt`, `/index.md`, and `/path/index.md` files. The editor saves only the text the authorised user explicitly enters; it does not create missing curated files or convert WordPress content into Markdown. Authors and lower roles cannot access the management screen. The plugin discovers existing files during an authorised scan, records the relationship in protected WordPress post metadata, validates local file health, and advertises eligible files on the corresponding HTML page.

## Agent Connect (optional, since 2.7.0)

The administrator-only **Agent Connect** tab bundles the former standalone Agent Connect plugin as an optional module. It is disabled by default. The original Overview, Pages, Posts, llms.txt and Server & .htaccess workflows remain independent.

- Enable Agent Connect to publish native keyword search, the read-only document API, API Catalog, OpenAPI, Agent Skills, ARD and website-only Poppy discovery.
- Independently enable MCP and WebMCP. MCP uses the existing stateless JSON Streamable HTTP implementation (protocol 2025-11-25, no SSE); WebMCP registers tools only in supporting browsers.
- Optionally respect Markdown discovery exclusions for mapped posts and pages in the agent API, search and tools. Default off preserves the standalone module's explicit llms.txt allowlist policy. Exclusions are not access controls for directly served static files.
- The local content health cards show listed, indexed, missing/unreadable, skipped and limited counts. Public endpoint links let you inspect actual live responses.

Migration from standalone Agent Connect 0.2.1: back up the existing plugins, install 2.7.0 over Markdown for Agents, enable Agent Connect and save its settings, then deactivate the standalone plugin. The bundled module detects the standalone classes and will not register competing routes or scripts while they are loaded. Purge affected page/CDN caches, check the health and discovery endpoints and rerun your readiness scan. Do not delete your standalone backup until verification is complete. If rolling back, disable the bundled module before reactivating the standalone plugin.

The same live llms.txt and physically stored same-origin public Markdown files are read on demand; no editorial files are created, rewritten or embedded. The existing limits of 300 documents, 256 KiB per document, 512 KiB index and 16 MiB total Markdown are retained. Agent Connect reads files directly; server/CDN access restrictions are not inherited. List only files intended for unrestricted anonymous public access. The optional exclusion setting is not a substitute for removing a private document from llms.txt and securing its direct URL. Ordinary HTML page loads do not read the Markdown collection. Content requests still read it in full; caching, rate limiting and a newer MCP protocol implementation are separate future improvements. No authentication or registration services are advertised. Agent Connect requires an origin-root home URL; subdirectory home URLs are not supported by this module. The minimum requirements remain WordPress 7.0 and PHP 8.3.

## Administration appearance

Since 2.8.2, Night View is the default appearance for all Markdown for Agents settings tabs and its text editors. It uses a `#222222` background with accessible text, blue accents and distinct status colours. It does not restyle the public site, other WordPress administration pages or the WordPress post editor. Since 2.8.3, Night View also explicitly styles notification text, links, code and dismissal icons, including standard WordPress and third-party admin notices above the plugin interface.

## DNS for AI Discovery (DNS-AID), since 2.8.0

In **BlogLogistics > Markdown for Agents > Agent Connect**, DNS-AID diagnostics automatically run when the administrator opens the tab without a recent result. Results are cached for six hours; **Check DNS and public index** refreshes them without reloading the page. Checks compare the root and WWW discovery SVCB/HTTPS records against the BlogLogistics deployment pattern, use a validating DNS-over-HTTPS resolver (Cloudflare with Google fallback), report the AD flag for positive discovery answers, and verify the public agents hostname, HTTPS and JSON at `/` and `/index.json`. They also check the local discovery directory and certificate-validation directory presence. Unverified requests are not proof of failure. Public DNS cannot identify the underlying CNAME of a proxied Cloudflare record. The checker does not verify every linked resource or implement a general DNS-AID client.

**Setup (cPanel example):** Open **Domains > Create A New Domain**. Enter `agents.example.com` (replace `example.com` with your domain). Clear the shared document root option and set the separate document root to `/public_html/agent-discovery/` when the main website uses `public_html`. If cPanel already shows `/public_html/`, enter only `agent-discovery`. Other hosting layouts should use `agent-discovery/` inside the main website document root. The subdomain is **agents**; the folder is **agent-discovery**. Do not create an `agent-discovery.example.com` subdomain. Verify both `https://agents.example.com/` and `https://agents.example.com/index.json`. If your existing setup works, leave it unchanged. Configure HTTPS and `index.json` as its directory index. Keep administrative/configuration files and directory listings inaccessible. The Agent Connect tab provides copyable DNS records for the canonical website hostname and both `_index._agents` names. Add them at your authoritative DNS provider only after the service is working. DNSSEC must be configured with the DNS provider and registrar. DNS-AID is an evolving Internet-Draft; the suggested SVCB records follow the established BlogLogistics pattern rather than claiming universal interoperability. See https://datatracker.ietf.org/doc/draft-mozleywilliams-dawn-dnsaid/ and RFC 9460.

**Optional automatic maintenance** (off by default): enable the checkbox and save. The plugin will maintain `agent-discovery/index.json` on settings saves and approximately hourly through WP-Cron, which must be operational. It creates a missing index only in an existing safe writable directory, preserves manually supplied resources, agents and unknown fields, adds available base resources and the enabled Agent Connect discovery entries, and removes exact known or previously generated module entries when disabled. Existing sitemap entries are preserved; a new sitemap is added only when a local sitemap.xml exists or WordPress core sitemaps are enabled. Custom entries, including edited versions of generated entries, are left alone and should be reviewed manually after changes. The current site name is used when creating a new index; an existing name is preserved. Existing changes are backed up using the plugin's private backup workflow and unchanged files are not rewritten. Invalid JSON, unsafe paths and failed backups are not overwritten. Automatic maintenance requires a single HTTPS origin-root WordPress site, no standalone Agent Connect conflict and filesystem write permission. The plugin does not create the subdomain, directory, certificates, .htaccess rules or DNS records. No Cloudflare credentials are stored. Disabling maintenance or deactivating/uninstalling the plugin leaves the static index in place; review its advertised services manually. Purge any CDN cache after index changes if necessary.

The two content inclusion radio options both use `llms.txt`; the second additionally applies WordPress page/post discovery exclusions. Existing settings are preserved. Neither option modifies files or restricts direct static access.

## Workflow

1. Create a curated `/llms.txt`.
2. Create any Markdown companion files you want, for example `/about-us/index.md`.
3. In WordPress, open **BlogLogistics > Markdown for Agents**.
4. Click **Scan Changes and Refresh Health**. The incremental scan checks file existence, timestamps, and sizes, while reusing previous encoding validation for unchanged files.
5. Use **Force Full Rescan** when every companion should be re-read regardless of its saved scan signature.
6. Use **Run Live Endpoint Verification** to have the authorised user's browser check public HTML/Markdown delivery, Markdown MIME type, and discovery markup. When an initial result fails or is uncertain, one fresh browser retry is used, and a successful retry becomes the current result without a stale-cache warning.
7. Use the **Pages** and **Posts** tabs to review content health separately, apply filters, paginate larger lists with 20/50/100 items per page, edit an existing Markdown file, view the public Markdown file, manage discovery, and verify selected content.
8. Use the **llms.txt** tab for focused validation, local Markdown-reference health, and the optional llms.txt editor.
9. Use **Server & .htaccess** for server compatibility, Markdown MIME delivery, rule repair, and backup management.
10. Purge page/CDN caches after changes that affect discovery markup or cached public file delivery.

## Markdown Health Dashboard

The authorised management health snapshot reports:

- published posts and pages checked;
- detected and missing Markdown companions;
- companions that may be stale because the WordPress content was modified after the Markdown file timestamp;
- invalid UTF-8, Unicode replacement characters, common mojibake patterns, and UTF-8 BOM warnings;
- `llms.txt` presence and encoding;
- broken same-site Markdown links referenced by `llms.txt`;
- duplicate `llms.txt` links and a missing recommended H1 heading;
- per-page discovery exclusions;
- live delivery results when live verification has been run;
- Markdown MIME type findings;
- discovery-link verification kept separate from file reachability;
- browser-verified public delivery and discovery results, with one fresh retry when an initial result is uncertain;
- saved live results that may need re-verification after a later scan detects relevant changes.

The stale-file indicator is deliberately labelled **possibly stale**. It compares timestamps rather than semantic content, and deployment tools can change filesystem timestamps.

## Administrator interface

Version 2.4.0 reorganized the plugin into five WordPress-style tabs. Version 2.4.1 refined the Pages and Posts health tables so file presence, public delivery, and HTML discovery are easier to understand. Version 2.4.2 improved Posts-page discovery and severity handling. Version 2.4.3 moved normal live endpoint verification into the administrator's browser. Version 2.4.4 prevents unverified or inconclusive checks from being presented as site-health warnings. Version 2.5.0 adds a plain text editor for existing curated files. Version 2.6.0 adds WordPress-style pagination and per-page controls for larger Pages and Posts libraries:

- **Overview** provides linked Markdown Health Dashboard cards and the main scan/live-verification actions.
- **Pages** shows only WordPress pages in one consolidated health and discovery table.
- **Posts** shows only WordPress posts in the same focused interface.
- **llms.txt** provides dedicated validation, warnings, and stored same-site Markdown-reference results.
- **Server & .htaccess** contains technical server diagnostics, rule management, live server-rule checks, and backup cleanup.
- **Agent Connect** (administrators only) contains optional agent protocols, local content health and endpoint tests.

Pages and Posts can be filtered by **Needs attention**, **Missing**, **Stale**, **Encoding**, **Live delivery**, **Discovery**, or **Disabled**. Version 2.6.0 paginates each filtered list with WordPress-style First, Previous, Next, and Last controls, plus a 20/50/100 items-per-page selector remembered for each administrator. Row actions are focused on the Markdown layer: **Edit Markdown**, **View Markdown**, and **Verify**. WordPress Page/Post editing is intentionally left to the normal WordPress content screens. The plugin preserves the active tab, filter, page number, and per-page choice after administrator actions.

Status presentation is consistent across the interface: **Healthy** is green, **Problem** is red, **Review** is yellow, and **Not applicable** is light grey. Text labels accompany colour so status is not communicated by colour alone.

## Pages and Posts pagination

Version 2.6.0 paginates the Pages and Posts administration tables instead of rendering every matching row at once. Each health filter has its own result count and page set. Administrators can choose 20, 50, or 100 items per page, and the choice is remembered per administrator.

The pagination controls follow familiar WordPress list-table behaviour with First, Previous, Next, and Last navigation. Changing a health filter resets that list to page 1. Scans, live verification, row verification, bulk actions, discovery changes, and Markdown editing return the administrator to the same tab, filter, page number, and per-page setting where practical.

Bulk actions and **Save Discovery Choices** operate only on the rows shown on the current page. This prevents a save on one page of results from changing discovery settings on rows that are not currently displayed.

Only the current page of table rows is rendered into the browser, making large Posts and Pages libraries easier to navigate and reducing the size of the administration page.

## Plain text Markdown editor

Version 2.5.0 adds a deliberately simple editor for existing curated files. In version 2.6.1, standard WordPress Administrators and Editors can use it, while Authors and lower roles cannot access the management screen. It is not Gutenberg, TinyMCE, or a Markdown generator. It is a monospaced text area for directly editing the actual `.md` file or root `llms.txt`.

The editor encourages a restrained, AI-readable subset such as:

```markdown
# Main heading
## Section heading
### Subsection heading

**Bold text**
*Italic text*

- Bullet item
- Another item

[Link text](https://example.com/)
```

Safety behaviour includes:

- editing only a scanned same-site Markdown file or the existing root `llms.txt`;
- never accepting an arbitrary filesystem path from the request;
- Editor-or-higher capability and nonce checks;
- a timestamped backup before each successful replacement;
- conflict detection when the file changed after the editor was opened;
- UTF-8 validation, BOM removal, and LF line-ending normalization;
- a same-directory temporary file followed by atomic replacement when supported;
- an incremental local health refresh after saving.

Backup copies are stored outside the public web root when the host permits it. If no external private location is writable, the plugin uses a hard-to-guess directory under `wp-content` with an `index.php`, Apache deny rule, IIS deny rule, and restrictive filesystem permissions as defence in depth. Recognised backups from earlier versions are migrated when possible.

## Incremental scanning

Version 2.3.0 adds incremental validation. Every administrator scan still checks whether expected companion files exist and records their timestamp and size so additions and removals are detected. If a companion's relevant scan signature has not changed, the plugin reuses the previous encoding-validation result instead of reading and validating the full file again.

A **Force Full Rescan** option is available for situations where timestamps cannot be trusted or the administrator wants every companion re-read.

## Apache Markdown MIME handling

Version 2.3.1 adds safe `.htaccess` management for Markdown delivery as well as permalink compatibility. On Apache-compatible servers the plugin checks for these MIME directives:

```apache
<IfModule mod_mime.c>
    AddType text/markdown .md
    AddCharset UTF-8 .md
</IfModule>
```

Equivalent existing directives are detected regardless of surrounding comments or placement, including manually added rules. If the required `AddType` and `AddCharset` directives for `.md` are already present, the plugin does not add another copy, does not move them, and does not create an unnecessary backup.

When either the permalink compatibility rule or the Markdown MIME rule is missing, the plugin creates one timestamped `.htaccess` backup, adds only the missing rule or rules before `# BEGIN WordPress` when available, reads the file back to verify both rules, and can confirm the result with a live Markdown request.

## Live endpoint verification

Live verification is separate from the local scan. Version 2.4.3 runs the normal endpoint checks from the administrator's web browser rather than asking the WordPress origin server to request its own public URLs. This better reflects the request path used by a real browser when Cloudflare, a CDN, page caching, or other edge infrastructure sits in front of WordPress. Version 2.4.4 treats outdated saved results and browser/network request exceptions as Not verified instead of Review, and a successful redirect is recorded without changing a healthy result to yellow.

The verifier checks up to 75 detected Markdown files per run and records:

- WordPress page HTTP status;
- Markdown companion HTTP status;
- whether either canonical endpoint redirected;
- the Markdown `Content-Type` response header;
- whether `text/markdown` is returned;
- whether the expected `rel="alternate"` Markdown link is present on eligible pages;
- whether the expected `rel="describedby"` link to `llms.txt` is present when appropriate;
- whether discovery markup remains absent on pages where discovery is disabled.

The browser first checks the normal public URL anonymously. If the initial HTML or Markdown request fails, if Markdown does not return the preferred MIME type, or if discovery markup does not match the expected state, the browser performs one fresh retry with a unique query string and no-cache request options. **A successful fresh retry wins.** The row is stored as Healthy when the fresh result verifies correctly; the plugin does not create a Review warning merely because the first request saw stale cache state.

Confirmed non-200 responses and persistent incorrect MIME types remain Problems. A browser/network exception is a Review because an exception does not prove the public endpoint itself is unavailable. `text/plain`, `text/x-markdown`, and `application/markdown` remain usable-but-non-preferred MIME warnings. A missing Content-Type on an otherwise successful HTTP 200 Markdown response is also a Review.

**Live Delivery** and **Discovery** remain separate. Discovery mismatches on an otherwise reachable HTML page are Review findings rather than file-delivery failures. The configured WordPress Posts page is supported even though WordPress exposes it as an `is_home()` archive rather than a singular Page request. Version 2.6.2 uses the published Page identified by the main query first, allowing translated Posts archives to advertise their own curated Markdown companions. The configured Posts page remains the fallback. This requires no multilingual plugin and preserves ordinary single-language Posts-page behaviour, discovery exclusions, and trusted mappings.

All-site verification, single-row **Verify**, and the bulk **Live verify selected** action use the same browser-based verifier. Results are sent back to WordPress through a nonce-protected administrator AJAX action and stored in the health snapshot. None of this verification runs during normal public page loads.

A later local scan does not discard saved live results. When a relevant page/Markdown scan signature or the presence of `llms.txt` changes, the previous live result is retained and marked **Review** until live verification is run again.

## Bulk management

The separate Pages and Posts tables include bulk actions for selected content:

- enable discovery;
- disable discovery;
- force revalidation of selected companions;
- live-verify selected companions.

The individual discovery setting remains available in the WordPress editor, while the Pages and Posts tabs provide per-row controls and bulk actions.

## Server compatibility diagnostics

The plugin reports the detected web-server family, `.htaccess` support, `mod_rewrite` visibility when available, and whether the site's root `.htaccess` can be written.

Apache and LiteSpeed can use the plugin-managed compatibility rule. Nginx and IIS do not use Apache `.htaccess`, so the plugin reports that equivalent server-level configuration is required and does not try to install an Apache rule.

## WordPress permalink compatibility

A physical `/about-us/index.md` companion creates a real `/about-us/` directory. On Apache-compatible servers, that directory can prevent WordPress from receiving the normal `/about-us/` request and can produce a plain `Forbidden` response.

The plugin maintains this rule in the site's root `.htaccess` file:

```apache
# ======================================================================
# Allow WordPress pages to coexist with Markdown companion directories
# Added by the plugin: BlogLogistics Markdown for Agents
# ======================================================================
<IfModule mod_rewrite.c>
    RewriteEngine On

    RewriteCond %{REQUEST_FILENAME} -d
    RewriteCond %{REQUEST_FILENAME}/index.md -f
    RewriteRule ^.+/?$ index.php [L]
</IfModule>
# ======================================================================
```

Before writing anything, the plugin checks for the equivalent three rewrite directives anywhere in the root `.htaccess` file. If they are already present, including a manually added copy with different comments, the plugin leaves `.htaccess` unchanged and does not create another backup. Only when the directives are absent does it insert the managed block immediately before `# BEGIN WordPress`, or at the top of `.htaccess` when that marker is not present.

When a write is required, the existing file is backed up with a timestamped filename. The plugin reads the saved file back to verify the rule and, when possible, performs an end-to-end check of one WordPress page and its Markdown companion.

## .htaccess backup management

Plugin-created backups are listed in the administrator screen. A cleanup action removes older plugin-created backups while always preserving the newest three. The cleanup routine only targets files that match the plugin's timestamped backup naming convention.

The plugin does not remove the compatibility rule or its backups on uninstall because doing so while physical Markdown directories remain could immediately break the corresponding WordPress permalinks.

## Performance

Normal public requests do not scan directories, call `file_exists()`, validate Markdown, probe Markdown URLs, make live-verification requests, or generate Markdown.

The scan stores a matching companion URL in the `bloglogistics_markdown_url` custom field. The front end uses the stored WordPress metadata and outputs discovery markup once when appropriate.

## Licence

GPL-3.0-or-later.
