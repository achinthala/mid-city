# Algolia Search Module - Setup Instructions

## Commands to Run After Creating the Module

After creating the Algolia Search module, run the following commands to ensure everything is properly initialized:

### 1. Update Composer Autoloader (REQUIRED)
```bash
composer dump-autoload
```
**Why**: The module namespace needs to be registered in the autoloader so Craft can find the module class. This is **critical** - the module won't work without this step.

**Note**: The `composer.json` file has been updated to include the new module namespace. If you haven't run `composer dump-autoload` yet, you'll get an error like:
```
Class "modules\algoliasearch\AlgoliaSearchModule" does not exist
```

### 2. Clear All Caches
```bash
php craft clear-caches/all
```
**Why**: Clears all Craft caches including template caches, data caches, and asset caches. This ensures the new module routes, templates, and services are recognized.

### 3. Rebuild Project Config (Optional but Recommended)
```bash
php craft project-config/rebuild
```
**Why**: Since we're using Project Config to store settings, this ensures the config is properly synced. This is especially important if you're using project config sync between environments.

### 3. Verify Module is Loaded (Optional)
```bash
php craft help
```
**Why**: This will show all available Craft commands. If the module loaded successfully, you should see the module in the system.

## Quick Setup Checklist

1. ✅ Module files created
2. ✅ Module registered in `config/app.php`
3. ✅ Module added to bootstrap array in `config/app.php`
4. ✅ Module namespace added to `composer.json` autoload
5. ⬜ **Run `composer dump-autoload`** (REQUIRED)
6. ⬜ Run `php craft clear-caches/all`
7. ⬜ Run `php craft project-config/rebuild` (optional)
8. ⬜ Access admin panel at `/admin/algolia-search/settings`

## Verification Steps

### Check Module is Loaded
You can verify the module is loaded by checking:
- **Control Panel**: Look for "Algolia Search" in the main navigation
- **URL**: Navigate to `/admin/algolia-search/settings`
- **PHP**: The module should be available via `Craft::$app->getModule('algolia-search')`

### Test Module Services
You can test if services are accessible:
```php
$module = Craft::$app->getModule('algolia-search');
$searchService = $module->search;
$settingsService = $module->settings;
```

## Troubleshooting

### Module Not Appearing in CP
- **Solution**: Run `composer dump-autoload` first, then `php craft clear-caches/all`
- **Check**: Verify module is in `config/app.php` bootstrap array
- **Check**: Verify module namespace is in `composer.json` autoload section

### "Class does not exist" Error
- **Error**: `Class "modules\algoliasearch\AlgoliaSearchModule" does not exist`
- **Solution**: Run `composer dump-autoload` to regenerate the autoloader
- **Check**: Verify `composer.json` includes `"modules\\algoliasearch\\": "modules/algoliasearch/src/"` in autoload.psr-4

### Settings Page Not Loading
- **Solution**: Clear caches and check template path
- **Check**: Verify `modules/algoliasearch/src/templates/settings/index.twig` exists

### Settings Not Saving
- **Solution**: Run `php craft project-config/rebuild`
- **Check**: Verify Project Config is writable

### Routes Not Working
- **Solution**: Clear caches
- **Check**: Verify controller namespace is correct in module

## Production Deployment

When deploying to production:

1. **Clear caches**:
   ```bash
   php craft clear-caches/all
   ```

2. **Rebuild project config** (if using project config sync):
   ```bash
   php craft project-config/rebuild
   ```

3. **Apply project config** (if syncing from another environment):
   ```bash
   php craft project-config/apply
   ```

## Nightly product feed (Algolia CSV)

The module writes a CSV with one row per product (Craft `objectID`, `productId`, `title`, `url`, `status`, `description`, `keywords`, `modelNumber`, `manufacturer`, `brand`, `searchSize`, `upc`, `image`, `category_id`, `category_label`, `orderCount`, `permission_tag_ids`) for Algolia index imports.

**`image` column:** raw Craft asset URL from the volume (S3/webmedia `/assets/…`). If a product has no featured image, uses the global **productSettings** placeholder asset (same fallback as live ProductSearch). ImagerX transforms are **not** used in the feed (too slow for full-catalog generate). Re-generate + re-import after changing this.

- **`category_label`** — **all leaf category titles** as a **JSON array** in the CSV cell, e.g. `["Boiler Controls","Water Heater Parts & Accessories"]`. In the Algolia **CSV connector column mapping**, set `category_label` type to **`json`** (not `string` — string stores the whole cell as one facet value). Then add `searchable(category_label)` under **Configuration → Facets** and re-import after `product-feed/generate`.
- **`category_id`** — comma-separated leaf ids for programmatic use (autocomplete, recommend); not used for the Categories sidebar facet.

- **`orderCount`** — orders in the last 3 months (live “Most Popular”). Index as **integer** in Algolia; use a **standard replica** sorted by `orderCount` desc. CP line: `Most Popular|your_products_index_orderCount_desc`.
- **`permission_tag_ids`** — JSON array of Product Certification Tag IDs (e.g. `[]`, `[12]`). Add `filterOnly(permission_tag_ids)` under **attributesForFaceting** so InstantSearch **Hide Restricted Products** can filter.

**Algolia index:** add `searchable(category_label)` to **attributesForFaceting** and configure **Facet display** for `category_label` (not `Categories`). Re-import after regenerating the feed.

**Generate once (writes atomically):**

```bash
php craft algolia-search/product-feed/generate
```

**From Craft admin:** **Algolia Search → Product Feed → Generate product feed**. That queues the same export (Utilities → Queue). Cron/CLI still works for nightly runs.

**Estimated runtime** (~20k products, default `--batchSize=250`):

- ~**3–10 minutes** with raw asset image URLs (current feed behavior)

The command logs start/finish + **actual elapsed time** via Craft (`Algolia product feed generation finished: … elapsed=…`) and prints `Done. N products in Xm Ys.` on stdout (also captured when cron redirects to `storage/logs/algolia-feed.log`).

**Default output file:** `@webroot/feeds/algolia-products-feed.csv`

This uses the **same persist pattern as Imager X** (`web/imager`):

- **Local:** `web/feeds/` is a normal directory (gitignored except `.gitkeep`). No `shared/` folder is required.
- **Production (ServerPilot):** add **`web/feeds`** to the **same shared-directory list** as **`web/imager`**. The release then contains a symlink into shared storage; the CSV survives deploys.

Do **not** put the CSV under `web/assets/` — `gulp build` / asset rsync replaces that tree. `web/imager` survives because it is outside `web/assets`; `web/feeds` is the same.

**Public URL:** `https://your-site.com/feeds/algolia-products-feed.csv`

Update the Algolia connector if it still points at `/assets/feeds/...`.

Nginx serves the file directly. Run `php craft algolia-search/product-feed/generate` on a schedule, then point Algolia Connectors at the HTTPS URL.

One-time on production if the old path still has a CSV:

```bash
mkdir -p web/feeds
if [ -f web/assets/feeds/algolia-products-feed.csv ]; then
  mv web/assets/feeds/algolia-products-feed.csv web/feeds/
fi
```

Then add `web/feeds` to shared dirs (same place you configured `web/imager`).

**Optional flags:**

- `--path=@webroot/feeds/custom.csv` — override destination for a single run (optional; default path is fixed in code).
- `--siteId=2` — site used for URLs and “enabled for site” (default: primary site).
- `--batchSize=250` — query batch size (default 250).

**Example cron (2:15 AM daily):**

```cron
15 2 * * * cd /path/to/project && /usr/bin/php craft algolia-search/product-feed/generate >> /path/to/project/storage/logs/algolia-feed.log 2>&1
```

Use the same PHP binary and project path your web stack uses (Docker: `docker exec … php craft …`). Point Algolia CSV import or Google at the **HTTPS URL** above (after at least one successful `generate` run).

## Additional Notes

- The module is automatically loaded on every request because it's in the `bootstrap` array
- Settings are stored in Project Config, so they're version-controlled
- No database migrations are needed - settings use Project Config
- The module works immediately after cache clearing - no additional setup required
