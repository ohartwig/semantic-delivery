# Semantic Delivery — TYPO3 Extension

[![TYPO3 14](https://img.shields.io/badge/TYPO3-14.x-orange.svg)](https://get.typo3.org/)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-blue.svg)](https://php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

Schema.org enrichment and multi-channel content transformation for TYPO3. Delivers structured content across Website, AI Agent, Voice, and Social Media channels with automated distribution to external platforms.

## Features

- **Schema.org JSON-LD** — Automatic structured data enrichment for TYPO3 content
- **Multi-Channel Transformation** — Optimized output for Website, AI Agent, Voice, and Social Media
- **Platform Distributors** — Distributor classes for LinkedIn, X/Twitter, Instagram, Facebook, Bluesky, Medium and Dev.to (native APIs) and for Ayrshare, Buffer, webhooks and n8n; they post only when the caller passes the credentials (see [Distribution](#distribution))
- **Newsletter Digest** — Weekly digest of the published posts as draft campaigns in Listmonk, per language and optionally per topic (see [Newsletter Digest](#newsletter-digest))
- **Podcast Episode Detection** — Automatic new-episode monitoring with multi-platform job creation
- **Channel Detection** — Middleware-based automatic detection of requesting channel
- **OAuth Token Management** — Encrypted per-platform token storage with refresh support
- **Schema Caching** — Performance-optimized schema generation with TYPO3 caching
- **DDD 4-Layer Architecture** — Strict layer separation enforced by deptrac

## Installation

```bash
composer require koh/semantic-delivery
```

### Requirements

- PHP 8.3+
- TYPO3 14.0

## Architecture

```
Classes/
├── Domain/          # Channel models, schema value objects, contracts
├── Application/     # Transformation services, distribution orchestration
├── Infrastructure/  # Distribution adapters, schema generators, TCA helpers
└── Presentation/    # Controllers, event listeners
```

### Database Tables

| Table | Purpose |
|-------|---------|
| `tx_semanticdelivery_channel_content` | Channel-specific content variants |
| `tx_semanticdelivery_distribution_job` | Distribution job queue |
| `tx_semanticdelivery_schema_cache` | Cached Schema.org data |
| `tx_semanticdelivery_oauth_token` | Encrypted platform OAuth tokens |

### Page Fields

| Field | Type | Description |
|-------|------|-------------|
| `tx_semanticdelivery_schema_type` | Select | Schema.org type override (auto-detect by default, grouped by Article / WebPage / Other family — see [Schema.org Generation](#schemaorg-generation)) |
| `tx_semanticdelivery_channels` | CheckBox | Delivery channels (Website, AI Agent, Voice, Social Media) |

## Schema.org Generation

Each frontend response is enriched with one or more `<script type="application/ld+json">` blocks. Generators are auto-discovered (`semantic_delivery.schema_generator` tag) and ordered by priority — every generator that returns `true` from `canHandle()` contributes one document.

### Generator Priority Order

| Priority | Generator | Output |
|---|---|---|
| 70 | `FaqSchemaGenerator` | `FAQPage` (CType `*faq*` or Q&A patterns) |
| 60 | `ProductSchemaGenerator` / `PackagesGridProductSchemaGenerator` / `ServiceSchemaGenerator` | `Product`, `Service`, `Offer` |
| 55 | `BreadcrumbListSchemaGenerator`, `OrganizationSchemaGenerator`, … | `BreadcrumbList`, `Organization` |
| **50** | **`ArticleSchemaGenerator`** | **Article family** — see resolver |
| **45** | **`WebPageSchemaGenerator`** | **WebPage family** — see resolver |
| 30 | `ContentBlockSchemaMapper` | Site-settings-driven CType → schema mapping |
| 10 | `AutoDetectSchemaGenerator` | Fuzzy fallback (only when resolver did not match) |

### Article / WebPage Family Routing

`Application/Service/SchemaTypeResolverService` is the **single source of truth** for picking a schema type from the Article- or WebPage-family. Both `ArticleSchemaGenerator` (priority 50) and `WebPageSchemaGenerator` (priority 45) delegate their `canHandle()` to the resolver, so a page emits **either** an Article-family **or** a WebPage-family document — never both.

Resolution order (highest priority first):

1. **Manual override** — `pages.tx_semanticdelivery_schema_type`. Article-/WebPage-family values are honoured directly. Other values (e.g. `Product`, `FAQPage`) cause the resolver to return `null` so the dedicated generator owns the page.

2. **Slug heuristic — language-stable index/section patterns only:**

   | Slug pattern | Schema Type |
   |---|---|
   | `/blog` (root) | `CollectionPage` |
   | `/blog/<sub>` | `BlogPosting` |
   | `/news`, `/press`, `/presse` (root) | `CollectionPage` |
   | `/news/<sub>`, `/press/<sub>`, `/presse/<sub>` | `NewsArticle` |
   | `/portfolio`, `/referenz*` (root) | `CollectionPage` |
   | `/portfolio/<sub>`, `/referenz*/<sub>` | `ItemPage` |

   Language-specific patterns (`/kontakt`, `/ueber-uns`, `/about`, `/contact`, `/team`, `/profil`) are **not** auto-detected — for these pages the editor sets the override in the backend (the dropdown shows a description per type).

3. **Hero content block hint** — first matching CType wins:

   | Hero CType | Family | Schema Type |
   |---|---|---|
   | `moselwal_bloghero` | article | `BlogPosting` |
   | `moselwal_pagehero` | article | `Article` |
   | `moselwal_herocard` | article | `Article` |
   | `moselwal_teaser` | article | `NewsArticle` |
   | `moselwal_hero` | webpage | `WebPage` |
   | `moselwal_olehero` | webpage | `AboutPage` |
   | `moselwal_nozzlehero` | webpage | `WebPage` |

4. **Keywords heuristic** (`pages.keywords` substrings):

   | Keyword contains | Schema Type |
   |---|---|
   | `tech`, `technical` | `TechArticle` |
   | `paper`, `study`, `research` | `ScholarlyArticle` |
   | `report` | `Report` |
   | `social` | `SocialMediaPosting` |
   | `blog` | `BlogPosting` |
   | `news`, `press` | `NewsArticle` |
   | `collection`, `index` | `CollectionPage` |

5. **Default** — `Article` for standard pages (`doktype` 1 or 2 with content), otherwise `WebPage`.

The resolver returns `null` (and the dedicated generator takes over) when the page contains FAQ / Service / Product / Podcast / PackagesGrid CTypes, or sits below `/leistungen`, `/impressum`, `/datenschutz`, `/karriere`, `/podcasts`.

### Backend Override Dropdown

The page property dropdown is grouped via `--div--` separators and every option carries a descriptive tooltip rendered by the TYPO3 backend:

```
Auto (detect via Slug / Hero-CB / Keywords)
── Article family ──
  Article, BlogPosting, NewsArticle, TechArticle,
  ScholarlyArticle, Report, SocialMediaPosting
── WebPage family ──
  WebPage, AboutPage, ContactPage, CollectionPage,
  ItemPage, ProfilePage, QAPage
── Other ──
  FAQPage, Product, HowTo, Organization, LocalBusiness
```

The descriptions guide editors on when to pick each type — important for language-specific pages (`/kontakt`, `/ueber-uns`, `/about` …) that the resolver does not auto-detect. Values outside the Article/WebPage families let the dedicated generator (FAQ, Product, Organization, …) own the page.

## Distribution

### Supported Platforms

#### Social Media (short-form)

| Platform | Distributor | Auth Method | Character Limit |
|----------|-------------|-------------|-----------------|
| Bluesky | `BlueskyDistributor` | App Password | 300 graphemes |
| LinkedIn | `LinkedInDistributor` | OAuth 2.0 Access Token | 3,000 chars |
| X/Twitter | `TwitterXDistributor` | Bearer Token (OAuth 2.0) | 280 chars |
| Instagram | `InstagramDistributor` | Page Access Token | 2,200 chars |
| Facebook | `FacebookDistributor` | Page Access Token | 63,000 chars |

#### Blog Platforms (long-form)

| Platform | Distributor | Auth Method | Content Format |
|----------|-------------|-------------|----------------|
| Dev.to | `DevToDistributor` | API Key | Markdown |

Blog distributors include canonical URL attribution back to the original TYPO3 page.

> **Note:** Medium has discontinued issuing new API integration tokens. The MediumDistributor has been removed.

#### Proxy Services

| Platform | Distributor | Auth Method |
|----------|-------------|-------------|
| Ayrshare | `AyrshareDistributor` | API Key |
| Buffer | `BufferDistributor` | Access Token |
| n8n | `N8nDistributor` | Webhook URL |
| Late.dev | `LateDevDistributor` | API Key |
| Generic Webhook | `WebhookDistributor` | Custom URL |

### Credentials are not read from site settings

The distributors take their credentials from the `$options` array of `DistributionService::distribute()` and refuse without them. Nothing in this package maps site settings into that array, and `semantic-delivery:process-jobs` passes none, so a queued job ends `failed` with a "… is required" message until an integration supplies the credentials itself.

Up to 3.2 the site set defined `social` and `blogging` settings subtrees under `semanticDelivery` for platform credentials, and a per-page platform selector read it. Nothing ever passed those values to a distributor, so an installation held long-lived tokens for its public channels in its site configuration for a feature that could not use them (AUD-026-F01). The settings tree, the two unread settings `semanticDelivery.distribution.enabled` / `.defaultDistributor` and the page fields `tx_semanticdelivery_distribution_enabled` / `_platforms` were removed. **Do not put platform credentials into site settings.** If an installation still has them in `config/sites/*/config.yaml`, delete them there, delete the secrets behind them, and revoke the tokens at the platforms.

### CLI Commands

#### Detect new podcast episodes

```bash
# Dry run
vendor/bin/typo3 semantic-delivery:detect-episodes --dry-run

# Create distribution jobs
vendor/bin/typo3 semantic-delivery:detect-episodes

# Auto-publish without review
vendor/bin/typo3 semantic-delivery:detect-episodes --auto-publish
```

> **Cache key v3.0.4+:** the episode detector reads from the `content_blocks_collection_rssfeed` cache with `'rssfeed_' . hash('sha256', $feedUrl)`. This must match the write key in `moselwal/content-blocks-collection`'s `PodcastFeedService::cacheIdentifierFor()` (previously md5 — the mismatch meant the detector found no episodes). Its own `podcast_hash_*` / `podcast_guids_*` keys still use md5, because the detector maintains both sides itself.

#### Process pending jobs

```bash
vendor/bin/typo3 semantic-delivery:process-jobs
```

#### Recommended cron schedule

```cron
*/15 * * * * cd /app && vendor/bin/typo3 semantic-delivery:detect-episodes
*/5  * * * * cd /app && vendor/bin/typo3 semantic-delivery:process-jobs
```

### Backend Module

Available under **Content → Semantic Delivery** (admin access):

- **Preview** — View transformed content per platform before publishing
- **Queue** — Manage pending distribution jobs
- **Log** — Review completed and failed distributions with external URLs

### Adding a New Distributor

New distributors are auto-discovered via dependency injection:

1. Create a class implementing `DistributorInterface` in `Classes/Infrastructure/Distribution/`
2. Optionally create a `TransformerInterface` in `Classes/Infrastructure/Transformer/`

```php
final class MastodonDistributor implements DistributorInterface
{
    public function getIdentifier(): string { return 'mastodon'; }
    public function distribute(ChannelContent $content, string $platform, array $options = []): DistributionResult
    {
        // Call Mastodon API
        return DistributionResult::success($statusId, $statusUrl);
    }
    public function getAvailablePlatforms(): array { return ['mastodon']; }
    public function testConnection(): bool { return true; }
}
```

### OAuth Token Service

For platforms requiring OAuth 2.0 with token refresh:

```php
$oauthService->storeToken(
    platform: 'linkedin',
    siteIdentifier: 'example',
    accessToken: $accessToken,
    refreshToken: $refreshToken,
    expiresAt: time() + 3600,
    scope: 'w_organization_social',
    accountId: '12345678',
    accountName: 'Example Org',
);

$token = $oauthService->getToken('linkedin', 'example');

if ($oauthService->isTokenExpired('linkedin', 'example')) {
    // Refresh token flow
}
```

Tokens are encrypted at rest using AES-256-CBC with the TYPO3 encryption key.

## Newsletter Digest

`semantic-delivery:newsletter-digest` creates the weekly digest of a site as **draft** campaigns in [Listmonk](https://listmonk.app), one per site language that has a list, plus one per [topic](#topic-editions) and language where topics are configured. It never schedules, tests or sends a campaign; that stays a person's decision in Listmonk.

```bash
# What would be created, without any API call (-v also prints the plain-text part)
vendor/bin/typo3 semantic-delivery:newsletter-digest --site=main --dry-run -v

# Create the drafts; on another weekday than the configured one it does nothing
vendor/bin/typo3 semantic-delivery:newsletter-digest --site=main

# Run on any weekday
vendor/bin/typo3 semantic-delivery:newsletter-digest --site=main --force
```

Exit code 0 when the drafts were created or there was nothing to do (digest disabled, another weekday, nothing published, a campaign of that name exists already); 1 on incomplete configuration, a malformed topic, a missing token and every API error.

### What goes in

The pages that koh/structured-content publishes in the llms.txt (visible, publicly reachable, standard doktypes, not hidden from the menu), restricted to posts: leaf pages, no shortcuts, not the root page. A page counts in the window when the date the site shows for it — `lastUpdated`, else `crdate`, never earlier than `starttime` — falls into the last `lookbackDays` days before the run. Another language lists only pages translated into it. A language with nothing published gets no campaign.

### The campaign

| Field | Value |
|---|---|
| Name | `digest-<ISO year>-kw<ISO week, two digits>-<language>`, e.g. `digest-2026-kw48-de` |
| Subject | `Woche 48: <first title>` / `Week 48: <first title>`, or the `subject` setting |
| Body | HTML from `Resources/Private/Templates/Digest/Email.html` (a complete document), plus a plain-text part |
| Links | every link to the site carries `utm_source=newsletter&utm_medium=email&utm_campaign=digest-<year>-kw<week>` |
| Tracking | none by default; with `tracking` the post links go through Listmonk's click count and an open pixel is added (see [Settings](#settings)) |
| Footer | reason for receiving it, `{{ UnsubscribeURL }}`, `{{ MessageURL }}`, sender, imprint and privacy policy |
| Tags | `digest` |

The run looks the name up first and skips a campaign that exists in any status, so running the same week twice creates nothing new. Content is escaped for Listmonk's template engine (`{{` is printed literally), and no tracking tags are used. The configured Listmonk template should contain nothing but `{{ template "content" . }}`.

The copy comes from `Resources/Private/Language/locallang_digest.xlf` (English, German) and can be overridden through `locallangXMLOverride`.

### Topic editions

Next to the general digest a site can send editions by topic: each topic has its own Listmonk list per language and gets its own draft, with only the pages of the window that carry at least one of the topic's categories. Without `topics` nothing changes.

```yaml
# config/sites/<site>/settings.yaml
semanticDelivery:
  digest:
    lists: '0:1, 1:2'
    topics:
      - 'ai | 12, 13 | 0:5:Künstliche Intelligenz | 1:6:Artificial intelligence'
      - 'commerce | 7 | 0:8:E-Commerce | 1:9:E-commerce'
```

One entry per topic, its parts separated by `|`:

1. the key: lower-case letters, digits and single hyphens (`ai`, `e-commerce`); it becomes part of the campaign name, so changing it later breaks the "exists already" check for the running week
2. the `sys_category` uids, comma-separated; exactly these, child categories are not included
3. one part per language, `<languageId>:<listId>:<label>`; the label is everything after the second colon and names the topic in the mail

| Field | Value in a topic edition |
|---|---|
| Name | `digest-<ISO year>-kw<week>-<topic key>-<language>`, e.g. `digest-2026-kw48-ai-de` |
| Subject | `<label>, Woche 48: <first title>` / `<label>, week 48: <first title>`, or the `topicSubject` setting |
| Links | `utm_campaign=digest-<year>-kw<week>-<topic key>` |
| Tags | `digest`, `digest-<topic key>` |
| Copy | the kicker, the intro and the reason line name the topic (`topicKicker`, `topicIntro`, `topicReason` in the language file) |

How it behaves:

- The categories are those of the default-language page (`pages.categories`). A translation is listed in the topics of the page it translates; category relations of its own are ignored.
- `parentPageIds` and `maxItems` apply to every edition; the limit counts the pages of the topic.
- A topic with nothing in the window gets no campaign, a language the topic names no list for gets none either. A language may have topic editions without a general list, and a site may configure topics only.
- A page with categories of two topics appears in both editions, and in the general digest as before.
- A malformed entry is never skipped silently: a real run stops with exit code 1 and names the entry before it creates anything, a dry run prints it as a warning and goes on with the others. A topic that names a language the site does not have is reported as a warning.
- A custom template gets the label as `{topic}` (also `{issue.topic}`); it is empty in the general digest.

### Settings

All below `semanticDelivery.digest`, off by default:

| Setting | Default | Meaning |
|---|---|---|
| `enabled` | `false` | The command creates nothing for the site unless this is on |
| `weekday` | `5` | ISO weekday the digest runs on (1 = Monday) |
| `lookbackDays` | `7` | Length of the window ending at the run |
| `maxItems` | `10` | Items per campaign, newest first |
| `parentPageIds` | `''` | Comma-separated page uids; only pages below them. Empty = the whole site |
| `lists` | `''` | Listmonk list per site language: `"<languageId>:<listId>, ..."`, e.g. `"0:1, 1:2"` |
| `subject` | `''` | Subject pattern of the default language; `subjectEn` etc. for others. Placeholders `{week}`, `{week2}`, `{year}`, `{title}`, `{count}` |
| `topics` | `[]` | List of strings, one per topic: `"<key> \| <categoryUid>, ... \| <languageId>:<listId>:<label> \| ..."` (see [Topic editions](#topic-editions)) |
| `topicSubject` | `''` | Subject pattern of topic editions in the default language; `topicSubjectEn` etc. for others. The placeholders of `subject`, plus `{topic}` |
| `senderIdentity` | `''` | Name and postal address in the footer (required) |
| `imprintPageUid` | `0` | Imprint page, linked in the footer (required) |
| `privacyPageUid` | `0` | Privacy policy page, linked in the footer (required) |
| `templatePath` | `''` | Own Fluid template for the HTML part (`EXT:` path) |
| `listmonk.baseUrl` | `''` | Listmonk URL, e.g. `http://listmonk.example.svc.cluster.local:9000` |
| `listmonk.apiUser` | `''` | Listmonk API user; needs `campaigns:get` and `campaigns:manage` plus access to the lists, should not have `campaigns:send` |
| `listmonk.templateId` | `0` | Listmonk campaign template id |
| `tracking` | `false` | Post links end in `@TrackLink` and the HTML part closes with `{{ TrackView }}`, so Listmonk can count opens and clicks. Footer links and the plain-text part stay direct. Listmonk's privacy settings (`privacy.disable_tracking`, `privacy.individual_tracking`) decide whether a count is kept and whether it names the subscriber; say which in the privacy notice before turning this on |

The API token is not a setting. With `moselwal/secret-resolver` installed it is the secret `listmonk_api_token` (secret broker, `LISTMONK_API_TOKEN_FILE`, or `/run/secrets/listmonk_api_token`); without it, the environment variable `LISTMONK_API_TOKEN`. It is sent as `Authorization: token <apiUser>:<token>` and never logged.

## Configuration Reference

### Site Settings

| Setting | Type | Default | Description |
|---------|------|---------|-------------|
| `semanticDelivery.enabled` | bool | `true` | Master switch |
| `semanticDelivery.schema.enabled` | bool | `true` | JSON-LD generation |
| `semanticDelivery.schema.autoDetect` | bool | `true` | Auto-detect schema types |
| `semanticDelivery.channels.socialMedia.enabled` | bool | `true` | Social media channel |

## Development

```bash
composer install
composer test                    # Unit tests
composer phpstan                 # Static analysis (level 8)
composer deptrac                 # DDD layer enforcement
vendor/bin/php-cs-fixer fix      # Code style (PER-CS3x0)
```

## Dependencies

| Package | Type | Purpose |
|---------|------|---------|
| `koh/content-intelligence` | Optional | Content quality analysis |
| `moselwal/secret-resolver` | Suggested | `%secret()%` syntax for credentials; resolves the Listmonk token of the newsletter digest |
| `koh/dev` | Dev | Shared QA tooling |

## License

MIT — see [LICENSE](LICENSE) for details.
