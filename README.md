# YSRTech_UrlStoreCodes

OpenMage stores that show the store code in their URLs ("Add Store Code to Urls") need store
codes that are unique across the whole installation, so two websites cannot both use `/en/`
and `/fr/`. This module separates the code shown in URLs from the store view's internal code:

| Store view field | What it does |
|---|---|
| **URL Store Code** | The code shown in URLs, e.g. `fr`. Unique within the website only. Empty: the store view code (unchanged behaviour). |
| **Leave Code out of URLs** | No code in this store view's URLs (one store view per website), e.g. a website with one language. |
| **Former URL Code** | Codes the store view used before, comma separated. Their URLs answer with a permanent redirect (301) to the same page with the current code. |

The fields are in **System → Manage Stores → (store view)**.

## How it works

- Store codes stay as they are internally: configuration, cookies, `?___store=`, the API, cron
  and the admin are unchanged.
- Links: every URL OpenMage builds for a store view carries its URL code (or none).
- Requests, for the website the request runs for (`MAGE_RUN_CODE` / `MAGE_RUN_TYPE`):
  - `/<url code>/…` is served by that store view;
  - `/<former url code>/…` redirects (301) to `/<url code>/…`;
  - `/<internal code>/…` redirects (301) to `/<url code>/…` when the store view has another URL code;
  - `/…` without a code is served by the store view that leaves its code out, if there is one;
    otherwise it redirects (301) to the website's default store view (`/` → `/en/`,
    `/checkout/cart/` → `/en/checkout/cart/`), so old links without a code keep working and the
    home page has one address.
  - `/<another website's store code>/…`: on a domain bound to its website (`MAGE_RUN_CODE` set by
    the web server or `index.php`), it redirects (301) to the same path on this website's default
    store view, because such a domain only serves its own website. Without `MAGE_RUN_CODE`,
    OpenMage switches to the other website's store view, as before.
- Only GET/HEAD requests are redirected; other requests are served directly by the store view
  they would be redirected to.
- Nothing changes while "Add Store Code to Urls" is off.

## Validation when saving a store view

Codes are lower-case letters, digits, `-` and `_`; they cannot be a storefront or admin front
name, a direct-access name or one of the shop's folders/scripts (`media`, `skin`, `checkout`,
`customer`, `api`, …); a URL code or former code cannot be used twice within a website; only one
store view per website can leave its code out.

## Install

    composer require ysrtech/url-store-codes

(with this repository under "repositories"), then flush the cache. The install script adds
`url_code`, `url_code_omit` and `former_url_codes` to `core_store`.

## Files at the root of the domain

Some files belong at the root of every domain, whatever the store code: `robots.txt`,
`sitemap.xml`, `.well-known/...`, API paths. Patterns may contain `/`; `*` matches any rest of
the path (`api/*`). A module lists them in its config.xml as shell patterns, and requests for
them are neither redirected nor rewritten:

```xml
<global>
    <ysrtech_urlstorecodes>
        <root_paths>
            <robots>robots.txt</robots>
            <sitemap>sitemap*.xml</sitemap>
        </root_paths>
    </ysrtech_urlstorecodes>
</global>
```

OpenMage then serves them with the website's default store view.

## Redirects of URL rewrites

OpenMage's redirects for changed URL keys ("Create Permanent Redirect for URLs if URL Key
Changed") and custom URL rewrites put the internal store code in the target
(`/ss_fr/new-key.html`). The module rewrites `core/url_rewrite_request` so they go straight
to the store view's URL (`/fr/new-key.html`, or no code for a store view without one).
