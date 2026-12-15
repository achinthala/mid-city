# Algolia Search Module - Admin Configuration

## Overview
The Algolia Search module now includes a comprehensive admin configuration panel that allows administrators to control Algolia search behavior without modifying code.

## Accessing Settings

1. **Via Control Panel Navigation**: Click "Algolia Search" in the main CP navigation
2. **Direct URL**: `/admin/algolia-search/settings`

## Configuration Options

### Enable Algolia Search
- **Type**: Toggle (Lightswitch)
- **Default**: Enabled
- **Description**: When enabled, search will use Algolia. When disabled, only Craft CMS search will be used.
- **Use Case**: Temporarily disable Algolia for maintenance or troubleshooting

### Enable Craft CMS Fallback
- **Type**: Toggle (Lightswitch)
- **Default**: Enabled
- **Description**: When enabled, if Algolia search fails or returns no results, the system will automatically fall back to Craft CMS search.
- **Use Case**: Ensure search always works even if Algolia is unavailable

### Index Prefix
- **Type**: Text Field
- **Default**: `midcity_asgard_dcw`
- **Description**: The prefix used to generate Algolia index names automatically.
- **Pattern**: `{prefix}_{env}_{appId}_{section}`
- **Example**: With prefix `midcity_asgard_dcw`, environment `dev`, and app ID `a4zbktkljl`, generates: `midcity_asgard_dcw_dev_a4zbktkljl_pages`

### Use Custom Index Names Only
- **Type**: Toggle (Lightswitch)
- **Default**: Disabled
- **Description**: When enabled, only the custom index names below will be used. When disabled, custom names will be tried first, then auto-generated names.
- **Use Case**: When you have specific index names and don't want to try auto-generated ones

### Custom Index Names
- **Type**: Editable Table
- **Default**: Empty
- **Description**: Add custom Algolia index names to try. One per row. These will be tried in order before auto-generated index names (unless "Use Custom Index Names Only" is enabled).
- **Use Case**: 
  - Add known working index names
  - Test different index configurations
  - Override auto-generated names

## Index Name Resolution Order

The system tries index names in this order:

1. **Custom Index Names** (if provided)
2. **Auto-generated Names**:
   - `{prefix}_{env}_{appId}_pages`
   - `{prefix}_{env}_{appId}_products`
3. **Fallback Names**:
   - `{env}_section_products`
   - `site_section_products`

**Note**: If "Use Custom Index Names Only" is enabled, only custom names will be tried.

The **header search** autocomplete (Vue `SearchBar`) uses the same browser credentials when **`ALGOLIA_SEARCH_API_KEY`** is set: it queries Algolia directly with **`suggestedProductsLimit`** as `hitsPerPage` (no pagination). If the env var is unset, it keeps using **`GET /api/search`**.

## InstantSearch.js (search page)

The `/search` template loads **Algolia InstantSearch.js** (`/assets/js/instantsearch-page.min.js`) when:

- Trendyminds **Algolia** is configured and the **algolia-search** module reports Algolia as available, and  
- **`ALGOLIA_SEARCH_API_KEY`** is set in the environment to a **search-only** API key (Algolia Dashboard → API Keys — restrict to **search**, never use an **Admin** key in the browser).

The `/search` InstantSearch UI and header SearchBar autocomplete always send Algolia `filters: status:enabled` (hardcoded). Ensure `status` is filterable on the products index (`filterOnly(status)` or equivalent). Disabled feed rows are ignored. If **`ALGOLIA_SEARCH_API_KEY`** is unset, InstantSearch is skipped and the existing Vue / API flow is unchanged.

**Hide Restricted Products (InstantSearch):** the product feed includes `permission_tag_ids` (JSON array of Craft Product Certification Tag IDs). After re-import, add `filterOnly(permission_tag_ids)` (or faceting) under **Configuration → Facets**. Logged-in users get a sidebar checkbox; when checked, InstantSearch adds `NOT permission_tag_ids:<id>` for every certification tag the account does **not** have (same rule as live ProductSearch / Craft `userPermissions()`).

**Content-Security-Policy:** If the Sherlock plugin (or another layer) sets `connect-src`, you must allow Algolia search endpoints (e.g. `https://*.algolia.net` and `https://*.algolianet.com` on `connect-src`). Otherwise the browser blocks API calls and InstantSearch shows `RetryError: Unreachable hosts`.

## Settings Storage

Settings are stored in Craft's Project Config, which means:
- ✅ Settings are version controlled (if using project config sync)
- ✅ Settings are environment-specific
- ✅ Settings persist across deployments
- ✅ Settings can be synced between environments

## Permissions

Currently, only administrators can access and modify settings. The settings page requires admin privileges.

## Technical Details

### Settings Model
- **Location**: `modules/algoliasearch/src/models/Settings.php`
- **Storage**: Project Config (`algoliasearch.settings`)

### Settings Service
- **Location**: `modules/algoliasearch/src/services/SettingsService.php`
- **Methods**:
  - `getSettings()`: Retrieve current settings
  - `saveSettings()`: Save new settings
  - `registerProjectConfigHandlers()`: Register config event handlers

### Controller
- **Location**: `modules/algoliasearch/src/controllers/SettingsController.php`
- **Actions**:
  - `actionIndex()`: Display settings page
  - `actionSave()`: Save settings

### Template
- **Location**: `modules/algoliasearch/src/templates/settings/index.twig`
- **Extends**: `_layouts/cp.twig`

## Integration with Search Service

The `AlgoliaSearchService` automatically checks these settings:
- `isAvailable()`: Checks if Algolia is enabled
- `isFallbackEnabled()`: Checks if fallback is enabled
- `getPossibleIndexNames()`: Uses settings to generate index names

## Example Use Cases

### Scenario 1: Disable Algolia Temporarily
1. Go to Algolia Search settings
2. Toggle "Enable Algolia Search" to OFF
3. Save
4. All searches will now use Craft CMS search only

### Scenario 2: Add Custom Index Name
1. Go to Algolia Search settings
2. Click "Add an index name" in the Custom Index Names table
3. Enter: `my_custom_index_name`
4. Save
5. The system will try this index name first

### Scenario 3: Use Only Custom Index Names
1. Add your custom index names
2. Enable "Use Custom Index Names Only"
3. Save
4. Only your custom names will be tried (no auto-generated names)

### Scenario 4: Disable Fallback
1. Go to Algolia Search settings
2. Toggle "Enable Craft CMS Fallback" to OFF
3. Save
4. If Algolia fails, search will return empty results (no fallback)

## Troubleshooting

### Settings Not Saving
- Ensure you have admin privileges
- Check Craft logs for errors
- Verify project config is writable

### Index Names Not Working
- Check the index names in Algolia dashboard
- Verify the index prefix matches your Algolia setup
- Try adding the exact index name to Custom Index Names
- Check Craft logs for Algolia errors

### Fallback Not Working
- Ensure "Enable Craft CMS Fallback" is enabled
- Check that Craft search is working independently
- Review search logs for errors
