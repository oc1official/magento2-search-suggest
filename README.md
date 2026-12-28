# Furman_SearchSuggest 1.1.0

Product suggestions while typing in the search box: image, name and price. Works per store view.

Tested on Mage-OS 4.2.0 (based on Magento 2.4.9) with the Luma theme, PHP 8.3 and OpenSearch 2.19. Version 1.0.0 also ran on Magento Open Source 2.4.8-p2. Requires PHP ~8.2, ~8.3 or ~8.4 (see `composer.json`).

---

## What the module does

A panel under the search field shows up to 12 products (6 by default) while the visitor types:

- image, name and price of each product, with the matched beginnings of words underlined,
- a "Temporarily unavailable" label on products that cannot be bought,
- a "See all results" button that sends the search form,
- similar products, with a note, when nothing matches the phrase, and a note when there is nothing at all.

The "See all results" button appears only for exact results.

---

## How it works

- The browser asks `searchsuggest/ajax/index?q=<phrase>` after the minimum length is reached and the request delay has passed.
- The module runs its own OpenSearch/Elasticsearch query on the shop's existing `catalogsearch_fulltext` index of the store view. It adds no index, tables or cron jobs.
- The main query matches the SKU, the name and the general search field of the index. When it finds nothing, a second query looks for similar names (typos, words written together).
- The products are then loaded as a product collection, and the price is rendered with the product list price block. The `catalog_block_product_list_collection` event is not dispatched.
- The native search result page is unchanged. The native quick search box widget is only kept from sending its own requests. It gets them back if the endpoint answers 403 (visitor not allowed) or 404 (module disabled).
- The block is removed from the checkout page (`checkout_index_index`).

---

## Installation

Option A, Composer. Composer installs the package only from a repository that provides it, so register that repository first. Then run:

```bash
composer config repositories.furman-search-suggest vcs https://github.com/oc1official/magento2-search-suggest
composer require furman/module-search-suggest
bin/magento module:enable Furman_SearchSuggest
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy
bin/magento cache:flush
```

Option B, copy the module folder to `app/code/Furman/SearchSuggest`, then run:

```bash
bin/magento module:enable Furman_SearchSuggest
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy
bin/magento cache:flush
```

In production mode, pass your locales to `setup:static-content:deploy`.

**After installation the module is off.** Set **Enabled** to Yes and choose the **Audience**. The default audience is logged-in customers only, so a shop that guests can search has to select **Everyone**.

---

## Configuration

**Stores → Configuration → Furman → Search suggestions**

Every field can be set per Default / Website / Store View. The paths start with `furman_search_suggest/`.

| Field | Default | Allowed values |
|---|---|---|
| General → Enabled | No | Yes, No |
| General → Audience | Logged-in customers only | Everyone, Logged-in customers only |
| General → Number of suggestions | 6 | 1 to 12 |
| General → Minimum query length | 2 | 1 to 5 characters |
| General → Request delay (ms) | 180 | 50 to 1000 |
| General → Out-of-stock products | Show after available | Show after available, Hide, No change |
| Display → Show image | Yes | Yes, No |
| Display → Image ID | `cart_page_product_thumbnail` | an image ID from `etc/view.xml` |
| Display → Show price | Yes | Yes, No |
| Display → Search input selector | `form.minisearch input[name="q"], #search` | a CSS selector |
| Colors → Accent color | empty | `#RRGGBB` or empty |
| Colors → Button background | empty | `#RRGGBB` or empty |
| Colors → Button text color | empty | `#RRGGBB` or empty |
| Cache → Cache lifetime (seconds) | 600 | 0 to 86400; 0 turns the shared cache off |
| Cache → Maximum cached query length | 20 | 0 to 64 characters |

Numbers outside the range are moved to the nearest limit. An empty or non-numeric value means the default. A color in any other format is ignored.

The out-of-stock setting matters only when the catalog shows out-of-stock products.

---

## Multiple stores and languages

- Every setting can differ per website and store view.
- Results come from the index of the current store view. Prices are shown in its currency and for the visitor's customer group.
- Storefront texts and admin labels are translated for the locales `en_US`, `en_GB`, `pl_PL`, `de_DE`, `nl_NL` and `sv_SE`. Magento matches the locale exactly, so `de_AT` or `nl_BE` shows the English texts until you add a file for it.
- To add a language, copy `i18n/en_US.csv` to `app/design/frontend/<Vendor>/<theme>/i18n/<locale>.csv` (or a language pack), translate the second column and flush the cache. Do not edit files under `vendor/`: an update overwrites them. Admin labels need a language pack.

---

## Privacy, prices and caching

- A response is publicly cacheable only for a guest (customer group 0), with **Audience** set to **Everyone**, with at least one product, with a phrase no longer than the maximum cached query length, and with `q` as the only parameter, already in normalized form (lower case, single spaces).
- All other responses, including every response to a logged-in customer, are sent with no-cache headers.
- Cached responses carry the cache tags of their products (`cat_p_<id>`).
- After restricting the audience, disabling the module or changing how suggestions look, flush the full page cache and Varnish. Otherwise responses cached earlier are served until they expire.
- The default audience is logged-in customers, so guests get no suggestions, and no prices from this module, until you allow it.
- The module does not write search phrases to the log. On an error it logs only the exception class, file and line. Web servers, proxies and the search engine can still log requests that contain the phrase.

---

## Themes

- The default selector fits the search form of the Luma and Blank themes. For a theme with its own search form, set **Search input selector**. The field has to be inside a `<form>`. An invalid selector switches the suggestions off and leaves the native search as it was.
- The stylesheet is loaded when the search field is first used.
- Colors can be set in the admin panel or in the theme's CSS with these variables:

| Variable | Used for |
|---|---|
| `--fss-accent` | underline of the matched text, bar and tint of the selected row |
| `--fss-button-bg` | background of the "See all results" button |
| `--fss-button-text` | text of the button |

A color set in the admin panel overrides the theme's CSS. If `--fss-accent` is not set and the theme defines `--a2-main-color`, that color is the accent. The row tint needs a browser with `color-mix()`; others show a grey highlight.

- The template contains only a `text/x-magento-init` block: no executable inline script and no inline styles. The script does not use `eval`.

---

## Accessibility and keyboard

The field is a `combobox` that controls a `listbox`; the number of results is announced in a polite live region.

| Key | Effect |
|---|---|
| Arrow Up / Arrow Down | moves the selection, wrapping around |
| Enter | opens the selected product or all results; without a selection the form is sent as usual |
| Escape | closes the panel and keeps the typed text |
| Tab | closes the panel |

---

## Limitations

- **Search engine.** OpenSearch or Elasticsearch is required. The query uses the `prefix_search` analyzer and the fields of Magento's own index. A search extension that replaces that index is not supported.
- **Relevance.** The module uses its own query. Search synonyms and the search weights of attributes from the admin panel are not applied, so the suggestions can differ from the result page.
- **Stock order.** The search engine knows the stock status only with Magento's inventory modules (`Magento_InventoryElasticsearch`). Without them the module still sorts or hides out-of-stock products among those found, so **Hide** can show fewer products than the limit.
- **Frontend.** Hyvä and headless storefronts are not supported, because the script uses RequireJS and jQuery.
- **Load.** Phrases that are not cached, for example random ones, reach Magento and the search engine. Consider a rate limit for `/searchsuggest/`.
- **Search terms report.** A click on a suggestion goes straight to the product, so Magento's search terms report counts fewer searches.

---

## Disabling and uninstallation

To switch the suggestions off, set **Enabled** to No and flush the cache. To disable the module:

```bash
bin/magento module:disable Furman_SearchSuggest
bin/magento setup:di:compile
bin/magento cache:flush
```

If you installed it with Composer, also run `composer remove furman/module-search-suggest`.

To remove the saved settings, delete the rows in `core_config_data` whose `path` starts with `furman_search_suggest/`.

---

## Tests

The tests run without Magento and without a server. They need PHPUnit 10 or newer and Node.js:

```bash
sh Test/run.sh
```

If `phpunit` is not on the path, name it: `PHPUNIT=/path/to/phpunit sh Test/run.sh`. Use a standalone PHPUnit, not the one in a Magento installation: that one loads the real Magento classes next to the stubs. To run the parts separately:

```bash
phpunit --bootstrap Test/bootstrap-local.php Test/Unit
node --test Test/js/*.test.js
```

---

## Structure

```
Furman/SearchSuggest/
├── .gitignore
├── registration.php
├── composer.json
├── LICENSE
├── README.md
├── CHANGELOG.md
├── etc/
│   ├── module.xml
│   ├── config.xml                   # default values
│   ├── acl.xml
│   ├── adminhtml/
│   │   └── system.xml               # settings per scope
│   └── frontend/
│       └── routes.xml
├── Block/
│   └── Init.php                     # configuration passed to the script
├── Controller/Ajax/
│   └── Index.php                    # the endpoint and its cache headers
├── Model/
│   ├── Config.php                   # reads and validates the settings
│   ├── AccessPolicy.php             # who gets suggestions
│   ├── CachePolicy.php              # what may be cached publicly
│   ├── PhraseNormalizer.php
│   ├── QueryBuilder.php             # search engine queries
│   ├── ProductFinder.php            # product ids from the index
│   ├── SuggestionProvider.php       # names, links, images and prices
│   └── Config/Source/
│       ├── Audience.php
│       └── StockMode.php
├── view/frontend/
│   ├── layout/
│   ├── templates/init.phtml
│   └── web/
│       ├── css/suggest.css
│       └── js/                      # suggest.js, logic.js
├── Test/
│   ├── run.sh                       # runs all checks
│   ├── bootstrap-local.php          # autoload and minimal Magento stubs for local runs
│   ├── Stubs/
│   ├── Unit/
│   └── js/
└── i18n/
    ├── en_US.csv
    ├── en_GB.csv
    ├── pl_PL.csv
    ├── de_DE.csv
    ├── nl_NL.csv
    └── sv_SE.csv
```

---

## Author

Artur Furmańczyk. Licensed under the MIT License (see `LICENSE`).
