# Algolia Search Module

## Overview
This module provides a dedicated service for Algolia search integration, separating Algolia functionality from the main ProductsService for better code organization and maintainability.

## Structure

```
modules/algoliasearch/
├── src/
│   ├── AlgoliaSearchModule.php      # Module class
│   └── services/
│       └── AlgoliaSearchService.php  # Main Algolia search service
└── README.md
```

## Usage

### Accessing the Service

```php
$algoliaService = Craft::$app->getModule('algolia-search')?->search;
```

### Available Methods

#### `isAvailable(): bool`
Check if Algolia is available and configured.

#### `getPossibleIndexNames(): array`
Get all possible Algolia index names based on environment.

#### `extractSizeAttributes(string $query): array`
Extract size patterns from search queries.
Returns: `['query' => string, 'sizeValues' => array]`

#### `searchAndLoadProducts(string $indexName, string $query, int $limit, array $select, array $sizeValues = []): array`
Search Algolia and load Product elements from Craft.

#### `getProductIdsAndFacets(string $query, ?array $facetAttributes = null, ?array $sizeValues = null): ?array`
Get product IDs and facets from Algolia search.
Returns: `['ids' => array, 'facets' => array, 'sizeValues' => array]` or `null`

#### `getProductIds(string $query): ?array`
Get product IDs from Algolia search (without loading full products).

#### `searchWithFallback(string $query, int $limit, array $select, array $sizeValues = []): array`
Try searching multiple index names until one succeeds.

## Integration

The module is automatically registered in `config/app.php`:

```php
'modules' => [
    'algolia-search' => \modules\algoliasearch\AlgoliaSearchModule::class,
],
'bootstrap' => [
    'algolia-search',
],
```

## Benefits

1. **Separation of Concerns**: Algolia logic is isolated from product business logic
2. **Maintainability**: Easier to update Algolia integration without touching ProductsService
3. **Reusability**: Algolia service can be used by other modules
4. **Testability**: Easier to test Algolia functionality independently
5. **Flexibility**: Can enable/disable Algolia module without affecting other functionality

## Migration Notes

All Algolia-related methods have been moved from `ProductsService` to `AlgoliaSearchService`:
- `searchAlgoliaAndLoadProducts()` → `searchAndLoadProducts()`
- `getProductIdsAndFacetsFromAlgolia()` → `getProductIdsAndFacets()`
- `getProductIdsFromAlgolia()` → `getProductIds()`
- `extractSizeAttributes()` → `extractSizeAttributes()` (now in AlgoliaSearchService)

The `ProductsService` now uses the AlgoliaSearchService instead of direct Algolia calls.
