# GEO and public search readiness

The landing page keeps its distinct visual design. Discovery changes make the actual product easier to identify and summarize without advertising unimplemented features.

- Server-rendered product definition and seven product FAQs, readable without JavaScript.
- Organization, WebSite, WebPage/FAQPage and SoftwareApplication JSON-LD. FAQ markup and visible FAQ answers share one source (`PublicDiscovery::faqs`). No invented reviews, prices, user counts or certifications are included. Fictional preview records remain labelled samples.
- Configured canonical URL, matching Open Graph identity, social preview metadata and descriptive title/description. Request Host and forwarded-host headers do not choose canonical identity.
- Dynamic `/robots.txt` and `/sitemap.xml`. Only the public landing URL is in the production sitemap. Tenant forms, authentication, workspaces, APIs, private calendar links and fictional demos are excluded from discovery rules.
- Account, portal, dashboard, enquiry and admission pages receive `X-Robots-Tag: noindex, nofollow`. Existing server authorization remains the access control.

## Production configuration

Development and staging stay non-indexable by default. The current localhost preview is intentionally not a search listing.

On the production deployment, configure the real public origin, for example:

```dotenv
app.baseURL = 'https://your-real-domain.com/'
EDUVERSE_PUBLIC_URL = 'https://your-real-domain.com/'
EDUVERSE_PUBLIC_INDEXING = true
```

Use the real owned domain in place of the example; this documentation does not register or publish a domain. `EDUVERSE_PUBLIC_URL` is an optional explicit canonical URL and otherwise falls back to the framework's `app.baseURL`. Process environment settings take precedence for the explicit public URL and indexing flag. Keep these values consistent with the deployed HTTPS origin. Query strings, fragments and credentials are rejected in the configured public URL. HTTP origins, IP literals and recognized local/test/internal hostnames stay non-indexable even if the flag is enabled.

Recreate the application when its process environment changes. The Docker build removes the framework's default static `public/robots.txt` so the controller can serve the configured policy. For another deployment method, ensure a static robots file or web-server rule does not shadow the route.

After real deployment, verify the rendered canonical, HTTP 200 landing response, robots rules and sitemap through the public domain. Ensure the CDN/WAF permits legitimate search crawlers, then submit the sitemap in the site's Google Search Console/Bing Webmaster account. These external deployment/account steps have not been performed from the localhost workspace. Search-crawler access and model-training policies are separate decisions; no separate training-bot policy has been introduced here.

## Content maintenance and limitations

Review product answers when subscriptions or capabilities change. Mobile browser support is described separately from native apps; external meeting scheduling is described separately from automatic recording; learner board viewing is described separately from collaborative drawing. The public FAQs do not imply these pending features are available.

GEO is not a special guaranteed ranking mode. Google states that its normal SEO fundamentals apply to AI search and no special AI schema is required. Structured data helps describe the page; it does not guarantee a rich result or an AI citation. Commercial product FAQs should not be represented as guaranteed Google FAQ rich results. No `llms.txt` file, crawler-specific alternate copy or hidden keyword content is required for this implementation.

Sources reviewed on 2026-11-29:

- [Google Search Central: AI features and your website](https://developers.google.com/search/docs/appearance/ai-features)
- [OpenAI: Overview of crawlers](https://developers.openai.com/api/docs/bots)

## Verification

All four GEO tests pass (`tmp/geo-release.log`): explicit indexing guards, JSON-LD/visible FAQ parity, no-JavaScript content, host-header isolation, staging discovery rules, private-page headers and an isolated production-indexing fixture. The production fixture uses a disposable loopback-only container and does not publish or modify the development deployment.

All three public browser scenarios pass (`tmp/geo-browser.log`): homepage/navigation/registration, public demos and automated accessibility with responsive/text-spacing checks. Four unrelated browser scenarios were intentionally skipped in that run. The versioned API contract remains at 255 operations; no API or migration change was required.

A currently published platform product tour adds a server-rendered captioned video, transcript, and VideoObject metadata. Its public /product-tour/{id}/video and /captions routes reject private or withdrawn material. Without approved published media the section and video schema are absent. Local noindex and production-domain activation requirements remain unchanged.

Landing video publication update: the approved 81-second fictional-sample walkthrough is now bundled as public site media and displayed below the hero, with a hero shortcut, captions, transcript, and VideoObject metadata. An active published platform-editor tour replaces this default; withdrawing that override restores the bundled walkthrough. The bundled media is public site content, independent of private workspace posts. Playback/caption/mobile checks and all four GEO checks passed.

Narration update: the bundled landing walkthrough now runs 114.85 seconds with a gentle synthetic English voice (Microsoft Zira), synchronized captions, and the full narration transcript. It covers setup, learning delivery, attendance, forms/admissions, offline fees, role access, platform oversight, and optional learner engagement. No autoplay. Source narration is scripts/product-tour-narration.json; synthesize-product-tour.ps1 and render-voiced-tour.py reproduce the narration/edit locally using the retained silent source.
