/**
 * Algolia InstantSearch.js — /search page with facets from Algolia index settings.
 * Config: #instantsearch-config (getInstantSearchClientConfig: facetAttributes, searchableFacetAttributes, viewer).
 *
 * CSP: do not pass string templates to InstantSearch widgets (e.g. `resetLabel: '…'`).
 * Those compile via Hogan → `new Function()` and require script-src 'unsafe-eval'.
 * Use function templates that return strings or Vnodes instead.
 *
 * Sorting: Algolia index only — the `sortBy` widget switches replica index names from Craft CP
 * (primary + replicas). URL `sortBy` must be an Algolia index name, not Craft values like mostPopular.
 *
 * Commerce: each hit mounts {@see ProductCard}. Signed-in users see the grid as soon as Algolia
 * returns; price/stock/add-to-cart update after `/api/eclipse/products/price-inventories` (batched),
 * matching ProductSearch incremental loading.
 */
import { createApp, h, reactive } from 'vue';
import axios from 'axios';
import instantsearch from 'instantsearch.js';
import aa from 'search-insights';
import {
  hits,
  pagination,
  hitsPerPage,
  refinementList,
  searchBox,
  stats,
  sortBy,
  clearRefinements,
} from 'instantsearch.js/es/widgets/index.js';
import { connectConfigure } from 'instantsearch.js/es/connectors/index.js';
import { history } from 'instantsearch.js/es/lib/routers/index.js';
import { liteClient as algoliasearch } from 'algoliasearch/lite';
import ProductCard from './vue/components/products/ProductCard.vue';
import { lockBodyScroll, unlockBodyScroll } from 'helpers/lockBodyScroll';
import { normalizeMcQueryForAlgolia } from 'helpers/normalizeMcQuery';

const CARD_IMAGE_SIZES = '(max-width: 1440px) 18vw, 258px';
// MC-88: price/stock is requested in small chunks instead of one big call, because a single
// price-inventories call for 50 products took ~11s (Eclipse mass inquiry is slow for big batches).
// PRICE_API_CHUNK       = product IDs per request (was 50, currently 20).
// PRICE_API_CONCURRENCY = max requests in flight at once (currently 1 = sequential). Raise it to load
// chunks in parallel, but each chunk makes 2 Eclipse calls, so watch ERP load.
const PRICE_API_CHUNK = 20;
const PRICE_API_CONCURRENCY = 1;

function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function facetSlug(attr) {
  return String(attr).replace(/[^a-zA-Z0-9_-]/g, '_');
}

function updateInstantSearchPageHeading(query) {
  const el = document.getElementById('instantsearch-page-search-label');
  if (!el) {
    return;
  }
  const q = query != null ? String(query).trim() : '';
  if (!q) {
    el.hidden = true;
    el.textContent = '';
    return;
  }
  el.hidden = false;
  el.textContent = '';
  el.appendChild(document.createTextNode(' '));
  const span = document.createElement('span');
  span.className = 'subheader';
  span.style.whiteSpace = 'nowrap';
  span.textContent = `(searching "${q}")`;
  el.appendChild(span);
}

/** Algolia / CSV index fields for product image (see ProductFeedExportService `image` column). */
function resolveHitImageUrl(hit) {
  const candidates = [
    hit.image,
    hit.image_url,
    hit.imageUrl,
    hit.image_link,
    hit.imageLink,
    hit.productImage,
    hit.PRODUCT_IMAGE_1,
    hit.SM_MAIN_IMAGE,
  ];
  for (const v of candidates) {
    if (v != null && String(v).trim() !== '') {
      return String(v).trim();
    }
  }
  return '';
}

function branchesFromDom() {
  const el = document.getElementById('data-branch-names');
  if (!el) {
    return {};
  }
  try {
    const storesData = JSON.parse(el.textContent.trim() || '[]') ?? [];
    return storesData.reduce(
      (obj, store) => ({ ...obj, [store.id]: store.title }),
      {}
    );
  } catch {
    return {};
  }
}

/** Live object from main Vue app when present; else viewer JSON from Craft. */
function getShared(config) {
  if (typeof window !== 'undefined' && window.__MIDCITY_VUE_SHARED__) {
    return window.__MIDCITY_VUE_SHARED__;
  }
  const v = (config && config.viewer) || {};
  const branches = branchesFromDom();
  return {
    signedIn: !!v.signedIn,
    csrf: v.csrf || {},
    user: {
      permission_tags: [],
      my_store_label: null,
      my_store_manager: null,
      ...(v.user || {}),
    },
    branches,
  };
}

function buildProductFromAlgoliaHit(hit, imageUrl) {
  const mcRaw =
    hit.productId != null && hit.productId !== ''
      ? hit.productId
      : hit.product_id != null && hit.product_id !== ''
        ? hit.product_id
        : '';
  const mc = mcRaw !== '' ? String(mcRaw) : '';
  let craftId = null;
  if (hit.objectID != null && hit.objectID !== '') {
    const n = Number(hit.objectID);
    craftId = Number.isFinite(n) ? n : null;
  }
  const title = hit.title != null ? String(hit.title) : '';
  const url = hit.url != null && hit.url !== '' ? String(hit.url) : '#';
  const tagIds = Array.isArray(hit.permission_tag_ids)
    ? hit.permission_tag_ids
    : Array.isArray(hit.permission_tags)
      ? hit.permission_tags.map((t) => (t && t.id != null ? t.id : t))
      : [];
  const permissionTags = tagIds
    .map((id) => Number(id))
    .filter((id) => Number.isFinite(id) && id > 0)
    .map((id) => {
      const fromHit =
        Array.isArray(hit.permission_tags) &&
        hit.permission_tags.find((t) => t && Number(t.id) === id);
      return {
        id,
        restrictedMessage:
          (fromHit && fromHit.restrictedMessage) ||
          'Certification is required to purchase this item.',
      };
    });
  const uoms = uomsFromHit(hit);
  return {
    id: craftId,
    product_id: mc,
    title,
    url,
    image: {
      src: imageUrl || '',
      // Empty srcset="" can prevent the browser from loading `src` (esp. mobile Safari).
      srcset: imageUrl || undefined,
      alt: title,
    },
    permission_tags: permissionTags,
    // Prefer Algolia `nonstock` when indexed; hydrate may override from price-inventories.
    nonstock: hitNonstockFlag(hit),
    // From Algolia feed JSON (same shape as ProductSearch `/api/products`)
    uoms: uoms || undefined,
    pricing_uom: uoms?.[0]?.value || undefined,
  };
}

function hitNonstockFlag(hit) {
  const v =
    hit?.nonstock ??
    hit?.isNonStock ??
    hit?.is_nonstock ??
    hit?.nonStock;
  return v === true || v === 1 || v === '1' || v === 'true';
}

/** Parse Algolia `uoms` JSON into ProductSearch `{ label, value: { um, qty, increment } }[]`. */
function uomsFromHit(hit) {
  let raw = hit?.uoms;
  if (typeof raw === 'string' && raw.trim() !== '') {
    try {
      raw = JSON.parse(raw);
    } catch {
      return null;
    }
  }
  if (!Array.isArray(raw) || raw.length === 0) {
    return null;
  }
  const mapped = [];
  for (const row of raw) {
    if (!row || typeof row !== 'object') {
      continue;
    }
    // Already ProductSearch shape
    if (row.value && (row.value.um != null || row.value.unit != null)) {
      const um = String(row.value.um ?? row.value.unit ?? 'ea');
      const qty = Math.max(1, Number(row.value.qty) || 1);
      const increment = Math.max(1, Number(row.value.increment) || 1);
      mapped.push({
        label: row.label != null ? String(row.label) : `${um} (${qty})`,
        value: { um, qty, increment },
      });
      continue;
    }
    // Raw Craft unit row { unit, qty, increment }
    if (row.unit != null || row.um != null) {
      const um = String(row.um ?? row.unit ?? 'ea');
      const qty = Math.max(1, Number(row.qty) || 1);
      const increment = Math.max(1, Number(row.increment) || 1);
      mapped.push({
        label: `${um} (${qty})`,
        value: { um, qty, increment },
      });
    }
  }
  return mapped.length ? mapped : null;
}

async function fetchPriceInventories(productIds, csrfSpread, onChunk) {
  const ids = productIds.filter(Boolean);
  const chunks = [];
  for (let i = 0; i < ids.length; i += PRICE_API_CHUNK) {
    chunks.push(ids.slice(i, i + PRICE_API_CHUNK));
  }
  let next = 0;
  // MC-88: small worker pool. Up to PRICE_API_CONCURRENCY chunks load at a time, and each chunk is
  // reported through onChunk as soon as it returns, so cards fill in progressively instead of
  // waiting for every chunk. A failed chunk reports empty rows so only its cards stop loading.
  async function worker() {
    while (next < chunks.length) {
      const part = chunks[next++];
      let rows = [];
      try {
        const { data } = await axios.get(
          `/api/eclipse/products/price-inventories?productIds=${part.join(',')}`,
          { ...csrfSpread }
        );
        if (Array.isArray(data)) {
          rows = data;
        }
      } catch (err) {
        console.error('[instantsearch-page] price-inventories', err);
      }
      onChunk(rows, part);
    }
  }
  await Promise.all(
    Array.from({ length: Math.min(PRICE_API_CONCURRENCY, chunks.length) }, worker)
  );
}

/**
 * Mount ProductCard with reactive commerce + product so price/stock/nonstock can fill in after Algolia paints
 * (same pattern as ProductSearch: image/title first, then price-inventories).
 */
function mountProductCard(mountEl, opts) {
  const product = reactive({ ...(opts.product || {}) });
  const commerce = reactive({
    priceData: opts.priceData || {},
    stockDetails: opts.stockDetails ?? null,
    isLoading: !!opts.isLoading,
  });
  const emitCartQty = (qty) => {
    // Resolve at emit-time so we pick up emitter after main.min.js init.
    const emitter =
      typeof window !== 'undefined' ? window.__MIDCITY_VUE_EMITTER__ : null;
    if (emitter) {
      emitter.emit('setCartQty', qty);
    }
  };
  const app = createApp({
    render() {
      return h(ProductCard, {
        product,
        stock:
          commerce.stockDetails != null ? commerce.stockDetails.total : undefined,
        stockDetails: commerce.stockDetails,
        priceData: commerce.priceData,
        loggedIn: opts.loggedIn,
        shared: opts.shared,
        isLoading: commerce.isLoading,
        imageSizes: opts.imageSizes || CARD_IMAGE_SIZES,
        tagTheme: null,
        // Same classes as ProductSearch ProductCard (c-product-listing--details only).
        productClass: '',
        // ProductCard emits both kebab/camel depending on call site; listen for both.
        onUpdateCart: emitCartQty,
        'onUpdate-cart': emitCartQty,
      });
    },
  });
  const emitter =
    typeof window !== 'undefined' ? window.__MIDCITY_VUE_EMITTER__ : null;
  if (emitter) {
    app.config.globalProperties.emitter = emitter;
  }
  app.mount(mountEl);
  return { app, commerce, product };
}

/** Minimal facet search result so algoliasearch-helper can build SearchResults when the API fails. */
function emptyAlgoliaSubResult() {
  return {
    hits: [],
    nbHits: 0,
    page: 0,
    nbPages: 0,
    hitsPerPage: 12,
    processingTimeMS: 0,
    exhaustiveNbHits: true,
    query: '',
    params: '',
    facets: {},
  };
}

function countClientSearchRequests(searchMethodParams) {
  if (searchMethodParams == null) {
    return 1;
  }
  if (Array.isArray(searchMethodParams)) {
    return Math.max(1, searchMethodParams.length);
  }
  if (
    typeof searchMethodParams === 'object' &&
    Array.isArray(searchMethodParams.requests)
  ) {
    return Math.max(1, searchMethodParams.requests.length);
  }
  return 1;
}

function placeInstantSearchSort() {
  const wrap = document.getElementById('instantsearch-sort-wrap');
  const header = document.querySelector('.c-instantsearch__page-header');
  const desktopSlot = document.getElementById('instantsearch-sort-desktop-slot');
  if (!wrap || !header) {
    return;
  }
  if (window.matchMedia('(min-width: 768px)').matches && desktopSlot) {
    desktopSlot.appendChild(wrap);
  } else if (wrap.parentElement !== header) {
    header.appendChild(wrap);
  }
}

function initInstantSearchMobileFilters(search) {
  const page = document.querySelector('.c-instantsearch--page');
  const chips = document.getElementById('instantsearch-mobile-filters');
  const closeBtn = document.getElementById('instantsearch-close-filters');
  const backdrop = document.getElementById('instantsearch-filters-backdrop');
  const panel = document.getElementById('instantsearch-filters-panel');
  const titleEl = document.getElementById('instantsearch-popup-title');
  const catRoot = document.getElementById('instantsearch-craft-categories');
  const filterBar = document.querySelector('.c-instantsearch__mobile-filter-bar');
  const mobileMq = window.matchMedia('(max-width: 767px)');

  const facetSections = () =>
    Array.from(document.querySelectorAll('#instantsearch-facets .c-instantsearch-facet'));

  const closePopup = () => {
    page?.classList.remove('is-facet-popup-open');
    panel?.classList.remove('is-facet-popup-open', 'active');
    backdrop?.classList.remove('active');
    document.body.classList.remove('is-filters-sheet-open');
    facetSections().forEach((facet) => facet.classList.remove('is-popup-active'));
    catRoot?.classList.remove('is-popup-active');
    unlockBodyScroll();
  };

  const expandFacetShowMore = (section) => {
    const btn = section?.querySelector(
      '.ais-RefinementList-showMore, .c-filters-sheet__show-more'
    );
    if (!btn || btn.disabled) {
      return;
    }
    // toggleShowMore flips state on every click — only expand when collapsed.
    if (/show\s+less/i.test(String(btn.textContent || ''))) {
      return;
    }
    btn.click();
  };

  const syncHeaderHeight = () => {
    const header = document.querySelector('.c-header');
    if (!header) {
      return;
    }
    const height = Math.round(header.getBoundingClientRect().height);
    if (height > 0) {
      document.documentElement.style.setProperty('--mc-header-height', `${height}px`);
    }
  };

  const openPopup = (section, label) => {
    if (!mobileMq.matches) {
      return;
    }
    syncHeaderHeight();
    facetSections().forEach((facet) =>
      facet.classList.toggle('is-popup-active', facet === section)
    );
    catRoot?.classList.toggle('is-popup-active', section === catRoot);
    if (titleEl) {
      titleEl.textContent = label;
    }
    page?.classList.add('is-facet-popup-open');
    panel?.classList.add('is-facet-popup-open', 'active');
    backdrop?.classList.add('active');
    document.body.classList.add('is-filters-sheet-open');
    lockBodyScroll();
    // Expand after the sheet is visible — Algolia toggles on each show-more click.
    requestAnimationFrame(() => {
      expandFacetShowMore(section);
    });
  };

  const syncChips = () => {
    if (!chips) {
      return;
    }
    chips.innerHTML = '';

    const addChip = (label, section, selected) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'c-select-popup__btn';
      if (selected) {
        btn.classList.add('selected');
      }
      const text = document.createElement('span');
      text.textContent = label;
      btn.appendChild(text);
      const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      chevron.setAttribute('viewBox', '0 0 8 5');
      chevron.setAttribute('width', '8');
      chevron.setAttribute('height', '5');
      chevron.setAttribute('aria-hidden', 'true');
      chevron.setAttribute('focusable', 'false');
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute(
        'd',
        'M4 4.56c-.14 0-.29-.05-.4-.16L.16.96a.56.56 0 0 1 .8-.8L4 3.21 7.04.16a.56.56 0 1 1 .8.8L4.4 4.4c-.11.11-.25.16-.4.16z'
      );
      chevron.appendChild(path);
      btn.appendChild(chevron);
      btn.addEventListener('click', () => openPopup(section, label));
      chips.appendChild(btn);
    };

    if (catRoot && !catRoot.hidden) {
      addChip('Categories', catRoot, false);
    }

    facetSections().forEach((facet) => {
      const title = facet.querySelector('.c-instantsearch-facet__title');
      const label = (title && title.textContent.trim()) || 'Filter';
      const selected = !!facet.querySelector('.ais-RefinementList-item--selected');
      addChip(label, facet, selected);
    });

    if (filterBar) {
      filterBar.hidden = chips.childElementCount === 0;
    }
  };

  closeBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    closePopup();
  });
  backdrop?.addEventListener('click', () => closePopup());
  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && page?.classList.contains('is-facet-popup-open')) {
      closePopup();
    }
  });

  if (search && typeof search.on === 'function') {
    search.on('render', syncChips);
  }
  syncChips();
}

/**
 * Algolia v5 + InstantSearch rely on `{ results: [...] }` with one entry per sub-request.
 * Rejections or unexpected bodies left some widgets on init-only render (blank hits/stats).
 */
function isBlankAlgoliaQuery(query) {
  return query == null || String(query).trim() === '';
}

/** InstantSearch often sends `{ params: { query } }`; SearchBar uses top-level `query`. */
function getAlgoliaRequestQuery(req) {
  if (!req || typeof req !== 'object') {
    return undefined;
  }
  if (req.query != null && req.query !== '') {
    return req.query;
  }
  if (req.params && typeof req.params === 'object' && req.params.query != null) {
    return req.params.query;
  }
  return req.query;
}

function withAlgoliaRequestQuery(req, nextQuery) {
  if (req.params && typeof req.params === 'object') {
    const next = {
      ...req,
      params: { ...req.params, query: nextQuery },
    };
    if (Object.prototype.hasOwnProperty.call(req, 'query')) {
      next.query = nextQuery;
    }
    return next;
  }
  return { ...req, query: nextQuery };
}

/** Browse / facet requests with no keyword must not count as <empty search> in Algolia analytics. */
function disableAnalyticsForEmptyQuery(searchMethodParams) {
  const apply = (req) => {
    if (!req || typeof req !== 'object') {
      return req;
    }
    if (!isBlankAlgoliaQuery(getAlgoliaRequestQuery(req))) {
      return req;
    }
    return { ...req, analytics: false };
  };

  if (Array.isArray(searchMethodParams)) {
    return searchMethodParams.map(apply);
  }
  if (
    searchMethodParams &&
    typeof searchMethodParams === 'object' &&
    Array.isArray(searchMethodParams.requests)
  ) {
    return {
      ...searchMethodParams,
      requests: searchMethodParams.requests.map(apply),
    };
  }
  return searchMethodParams;
}

/** Rewrite canonical MC-number queries (and log near-misses) before they hit Algolia. */
function normalizeMcQueriesForAlgolia(searchMethodParams) {
  const apply = (req) => {
    if (!req || typeof req !== 'object') {
      return req;
    }
    const current = getAlgoliaRequestQuery(req);
    if (current == null || current === '') {
      return req;
    }
    const next = normalizeMcQueryForAlgolia(current);
    if (next === current) {
      return req;
    }
    return withAlgoliaRequestQuery(req, next);
  };

  if (Array.isArray(searchMethodParams)) {
    return searchMethodParams.map(apply);
  }
  if (
    searchMethodParams &&
    typeof searchMethodParams === 'object' &&
    Array.isArray(searchMethodParams.requests)
  ) {
    return {
      ...searchMethodParams,
      requests: searchMethodParams.requests.map(apply),
    };
  }
  return searchMethodParams;
}

function wrapSearchClientForInstantSearch(inner, ui) {
  return {
    ...inner,
    search(searchMethodParams, requestOptions) {
      const params = disableAnalyticsForEmptyQuery(
        normalizeMcQueriesForAlgolia(searchMethodParams)
      );
      const n = countClientSearchRequests(params);
      return inner
        .search(params, requestOptions)
        .then((res) => {
          if (
            !res ||
            typeof res !== 'object' ||
            !Array.isArray(res.results) ||
            res.results.length === 0
          ) {
            const err = new Error(
              'Search returned an unexpected response (missing `results`). Check the Network tab and Algolia keys.'
            );
            console.error('[instantsearch-page]', err.message, res);
            ui.onSoftError(err);
            return {
              results: Array.from({ length: n }, () => emptyAlgoliaSubResult()),
            };
          }
          if (res.results.length !== n) {
            console.warn(
              '[instantsearch-page] results length',
              res.results.length,
              'expected',
              n,
              '— padding'
            );
            const next = res.results.slice(0, n);
            while (next.length < n) {
              next.push(emptyAlgoliaSubResult());
            }
            ui.onSuccess();
            return { ...res, results: next };
          }
          ui.onSuccess();
          return res;
        })
        .catch((err) => {
          console.error('[instantsearch-page] Algolia search failed', err);
          ui.onSoftError(
            err instanceof Error
              ? err
              : new Error(String(err && err.message ? err.message : err))
          );
          return {
            results: Array.from({ length: n }, () => emptyAlgoliaSubResult()),
          };
        });
    },
  };
}

function createSearchUiHelpers() {
  const el = document.getElementById('instantsearch-error');
  return {
    onSuccess() {
      if (!el) {
        return;
      }
      el.hidden = true;
      el.textContent = '';
    },
    onSoftError(err) {
      if (!el || !err) {
        return;
      }
      el.hidden = false;
      el.textContent = err.message || String(err);
    },
  };
}

function extractSearchQueryString(value) {
  if (value == null) {
    return '';
  }
  if (typeof value === 'string') {
    return value.trim();
  }
  if (typeof value === 'object' && typeof value.query === 'string') {
    return value.query.trim();
  }
  return '';
}

/**
 * Live ProductSearch hideRestricted: exclude products that require any certification
 * tag the viewer does not have. Algolia: status:enabled AND NOT permission_tag_ids:X …
 */
function buildInstantSearchFilters(hideRestricted, allTagIds, userTagIds) {
  const parts = ['status:enabled'];
  if (!hideRestricted) {
    return parts.join(' AND ');
  }
  const userSet = new Set(
    (Array.isArray(userTagIds) ? userTagIds : [])
      .map((id) => Number(id))
      .filter((id) => Number.isFinite(id) && id > 0)
  );
  const restricted = (Array.isArray(allTagIds) ? allTagIds : [])
    .map((id) => Number(id))
    .filter((id) => Number.isFinite(id) && id > 0 && !userSet.has(id));
  for (const id of restricted) {
    parts.push(`NOT permission_tag_ids:${id}`);
  }
  return parts.join(' AND ');
}

function readHideRestrictedFromUrl() {
  try {
    return new URLSearchParams(window.location.search).get('hideRestricted') === 'true'
      || new URLSearchParams(window.location.search).get('hideRestricted') === '1';
  } catch (_) {
    return false;
  }
}

function syncHideRestrictedUrl(enabled) {
  try {
    const url = new URL(window.location.href);
    if (enabled) {
      url.searchParams.set('hideRestricted', 'true');
    } else {
      url.searchParams.delete('hideRestricted');
    }
    window.history.replaceState(null, '', url.pathname + url.search + url.hash);
  } catch (_) {
    /* ignore */
  }
}

function readQueryFromIndexUi(indexUi) {
  if (!indexUi || typeof indexUi !== 'object') {
    return '';
  }
  return (
    extractSearchQueryString(indexUi.query) ||
    extractSearchQueryString(indexUi.configure?.query)
  );
}

function resolveIndexUiState(uiState, indices, active, primary) {
  const activeUi = uiState[active] || {};
  const primaryUi = uiState[primary] || {};

  let query =
    readQueryFromIndexUi(activeUi) || readQueryFromIndexUi(primaryUi);
  if (!query) {
    for (const indexName of indices) {
      query = readQueryFromIndexUi(uiState[indexName]);
      if (query) {
        break;
      }
    }
  }

  return { ...primaryUi, ...activeUi, query };
}

function buildInstantSearchRouting(primaryIndex, sortByItems, getSearchQuery) {
  const indices = sortByItems
    .map((item) => String(item.value).trim())
    .filter(Boolean);
  const primary = String(primaryIndex || indices[0] || '').trim();
  if (!primary || indices.length <= 1) {
    return undefined;
  }

  function resolveQuery(uiState, active) {
    const indexUi = resolveIndexUiState(uiState, indices, active, primary);
    let q = readQueryFromIndexUi(indexUi);
    if (!q && typeof getSearchQuery === 'function') {
      q = extractSearchQueryString(getSearchQuery());
    }
    return q;
  }

  return {
    router: history({ cleanUrlOnDispose: false }),
    stateMapping: {
      stateToRoute(uiState) {
        const active = uiState.sortBy || primary;
        const q = resolveQuery(uiState, active);
        const route = {};
        if (q !== '') {
          route.q = q;
        }
        if (active !== primary) {
          route.sortBy = active;
        }
        return route;
      },
      routeToState(routeState) {
        const rs = routeState && typeof routeState === 'object' ? routeState : {};
        let active = rs.sortBy ? String(rs.sortBy).trim() : primary;
        if (!indices.includes(active)) {
          active = primary;
        }

        const q = extractSearchQueryString(rs.q);

        const state = { sortBy: active };
        indices.forEach((indexName) => {
          state[indexName] = { query: q };
        });

        return state;
      },
    },
  };
}

function init() {
  const cfgNode = document.getElementById('instantsearch-config');
  if (!cfgNode) {
    return;
  }

  let config;
  try {
    config = JSON.parse(cfgNode.textContent || '{}');
  } catch (_) {
    return;
  }

  if (!config.applicationId || !config.apiKey || !config.indexName) {
    return;
  }

  const sortByItems = Array.isArray(config.sortByItems)
    ? config.sortByItems.filter(
        (x) =>
          x &&
          x.label &&
          x.value != null &&
          String(x.value).trim() !== ''
      )
    : [];
  const primaryIndex = String(
    (sortByItems[0] && sortByItems[0].value) || config.indexName || ''
  ).trim();

  if (!primaryIndex) {
    return;
  }

  const { applicationId, apiKey, initialQuery } = config;
  const urlQuery =
    initialQuery != null && String(initialQuery).trim() !== ''
      ? normalizeMcQueryForAlgolia(String(initialQuery).trim())
      : '';
  const facetAttributes = Array.isArray(config.facetAttributes)
    ? config.facetAttributes
    : [];
  const categoryPreferredLayout = !!config.instantSearchCategoryPreferredLayout;
  const searchableFacetAttributes = new Set(
    (Array.isArray(config.searchableFacetAttributes)
      ? config.searchableFacetAttributes
      : []
    )
      .map((a) => String(a).trim())
      .filter(Boolean)
  );

  const ui = createSearchUiHelpers();
  const searchClient = wrapSearchClientForInstantSearch(
    algoliasearch(applicationId, apiKey),
    ui
  );

  const searchQueryRef = { value: urlQuery };
  const routing = buildInstantSearchRouting(
    primaryIndex,
    sortByItems,
    () => searchQueryRef.value
  );

  const instantSearchOptions = {
    indexName: primaryIndex,
    searchClient,
    routing,
    // Bundle search-insights so staging CSP (Sherlock) does not block the CDN script
    // InstantSearch would otherwise inject from jsDelivr when the index returns queryID.
    insights: {
      insightsClient: aa,
    },
  };
  if (!routing && urlQuery) {
    instantSearchOptions.initialUiState = {
      [primaryIndex]: { query: urlQuery },
    };
  }
  const search = instantsearch(instantSearchOptions);

  search.on('error', (err) => {
    const e = err && err.error ? err.error : err;
    ui.onSoftError(e instanceof Error ? e : new Error(String(e)));
  });

  let hitsSnapshot = [];
  const cardApps = [];
  let hydrateGeneration = 0;
  let hydrateTimer = null;

  function unmountCardApps() {
    while (cardApps.length) {
      const entry = cardApps.pop();
      try {
        entry.app.unmount();
      } catch (_) {
        /* ignore */
      }
    }
  }

  function scheduleHydrate() {
    clearTimeout(hydrateTimer);
    hydrateTimer = setTimeout(() => {
      runHydrate();
    }, 60);
  }

  function runHydrate() {
    const gen = ++hydrateGeneration;
    unmountCardApps();

    const hitsList = hitsSnapshot;
    const shared = getShared(config);
    const loggedIn = !!shared.signedIn;

    const mounts = document.querySelectorAll(
      '#instantsearch-hits .js-instantsearch-product-card-mount'
    );
    if (hitsList.length === 0 || mounts.length === 0) {
      return;
    }

    const n = Math.min(hitsList.length, mounts.length);

    if (!loggedIn) {
      for (let i = 0; i < n; i++) {
        const hit = hitsList[i];
        const el = mounts[i];
        el.innerHTML = '';
        const imgUrl = resolveHitImageUrl(hit);
        const product = buildProductFromAlgoliaHit(hit, imgUrl);
        cardApps.push(
          mountProductCard(el, {
            product,
            shared,
            loggedIn: false,
            priceData: {},
            stockDetails: null,
            isLoading: false,
          })
        );
      }
      return;
    }

    const mcList = [];
    for (let i = 0; i < n; i++) {
      const hit = hitsList[i];
      const p = buildProductFromAlgoliaHit(hit, resolveHitImageUrl(hit));
      if (p.product_id) {
        mcList.push(p.product_id);
      }
    }
    const uniqueMc = [...new Set(mcList)];

    // 1) Paint products immediately; commerce row shows "Loading price" while stocking loads.
    for (let i = 0; i < n; i++) {
      const hit = hitsList[i];
      const el = mounts[i];
      el.innerHTML = '';
      const imgUrl = resolveHitImageUrl(hit);
      const product = buildProductFromAlgoliaHit(hit, imgUrl);
      const needsPrice = !!product.product_id;
      cardApps.push(
        mountProductCard(el, {
          product,
          shared,
          loggedIn: true,
          priceData: {},
          stockDetails: null,
          isLoading: needsPrice,
        })
      );
    }

    if (!uniqueMc.length) {
      for (const entry of cardApps) {
        entry.commerce.isLoading = false;
      }
      return;
    }

    const myGen = gen;
    // MC-88: apply each chunk as it arrives so prices/stock appear in waves instead of one long wait.
    // Only cards whose product_id is in this chunk are updated; the rest keep showing "Loading price".
    fetchPriceInventories(uniqueMc, { ...shared.csrf }, (rows, chunkIds) => {
      if (myGen !== hydrateGeneration) {
        return;
      }
      const inChunk = new Set(chunkIds.map(String));
      const byMc = {};
      rows.forEach((row) => {
        if (row && row.productId != null) {
          byMc[String(row.productId)] = row;
        }
      });
      for (let i = 0; i < n; i++) {
        const entry = cardApps[i];
        if (!entry) {
          continue;
        }
        const hit = hitsList[i];
        const product = buildProductFromAlgoliaHit(hit, resolveHitImageUrl(hit));
        if (!product.product_id || !inChunk.has(String(product.product_id))) {
          continue;
        }
        const details = byMc[String(product.product_id)];
        const hasDetails = details != null;
        entry.commerce.priceData = hasDetails ? details : {};
        entry.commerce.stockDetails = hasDetails ? details : null;
        // Craft nonstock from price-inventories — drives "No Longer Available" / View Alternates
        if (entry.product && hasDetails && details.nonstock != null) {
          entry.product.nonstock = !!details.nonstock;
        }
        // Craft uoms — listing uses [0] for /ft vs /ea and qty increment (before Algolia reindex too)
        if (entry.product && hasDetails && Array.isArray(details.uoms) && details.uoms.length) {
          entry.product.uoms = details.uoms;
          entry.product.pricing_uom = details.uoms[0]?.value || entry.product.pricing_uom;
        }
        entry.commerce.isLoading = false;
      }
    }).catch((err) => {
      console.error('[instantsearch-page] price-inventories', err);
      if (myGen !== hydrateGeneration) {
        return;
      }
      for (const entry of cardApps) {
        entry.commerce.isLoading = false;
      }
    });
  }

  const emitter = typeof window !== 'undefined' && window.__MIDCITY_VUE_EMITTER__;
  if (emitter) {
    emitter.on('login', scheduleHydrate);
    emitter.on('logout', scheduleHydrate);
  }

  const widgets = [];

  const sharedForFilters = getShared(config);
  const allPermissionTagIds = Array.isArray(config.allPermissionTagIds)
    ? config.allPermissionTagIds
    : [];
  const userPermissionTagIds = Array.isArray(sharedForFilters.user?.permission_tags)
    ? sharedForFilters.user.permission_tags
    : [];
  const hideRestrictedCheckbox = document.getElementById(
    'instantsearch-hide-restricted'
  );
  let hideRestrictedEnabled = !!(
    hideRestrictedCheckbox &&
    (hideRestrictedCheckbox.checked || readHideRestrictedFromUrl())
  );
  if (hideRestrictedCheckbox && hideRestrictedEnabled) {
    hideRestrictedCheckbox.checked = true;
  }

  const configureSearchParameters = {
    // MC-88: default results per page is 60 (was 12). The old 12 limit existed because search used to be
    // slow; customers were already switching to 60 manually. Keep in sync with the `default: true`
    // option in the hitsPerPage widget below.
    hitsPerPage: 60,
    relevancyStrictness: 0,
    filters: buildInstantSearchFilters(
      hideRestrictedEnabled,
      allPermissionTagIds,
      userPermissionTagIds
    ),
  };

  /** @type {null | ((params: object) => void)} */
  let refineConfigure = null;
  const virtualConfigure = connectConfigure((renderOptions, isFirstRender) => {
    if (isFirstRender) {
      refineConfigure = renderOptions.refine;
    }
  });
  widgets.push(
    virtualConfigure({
      searchParameters: configureSearchParameters,
    })
  );

  function applyHideRestrictedFilters(enabled) {
    hideRestrictedEnabled = !!enabled;
    const nextShared = getShared(config);
    const nextUserTags = Array.isArray(nextShared.user?.permission_tags)
      ? nextShared.user.permission_tags
      : [];
    const nextFilters = buildInstantSearchFilters(
      hideRestrictedEnabled,
      allPermissionTagIds,
      nextUserTags
    );
    configureSearchParameters.filters = nextFilters;
    if (typeof refineConfigure === 'function') {
      refineConfigure({
        hitsPerPage: configureSearchParameters.hitsPerPage,
        relevancyStrictness: configureSearchParameters.relevancyStrictness,
        filters: nextFilters,
      });
    } else if (search.helper) {
      search.helper.setQueryParameter('filters', nextFilters).search();
    }
    syncHideRestrictedUrl(hideRestrictedEnabled);
  }

  if (hideRestrictedCheckbox) {
    hideRestrictedCheckbox.addEventListener('change', () => {
      applyHideRestrictedFilters(hideRestrictedCheckbox.checked);
    });
  }

  // Refresh filters after login/logout when permission tags may change
  if (emitter) {
    emitter.on('login', () => {
      if (hideRestrictedCheckbox && hideRestrictedCheckbox.checked) {
        applyHideRestrictedFilters(true);
      }
    });
    emitter.on('logout', () => {
      if (hideRestrictedCheckbox) {
        hideRestrictedCheckbox.checked = false;
      }
      applyHideRestrictedFilters(false);
    });
  }

  widgets.push(
    searchBox({
      container: '#instantsearch-search-box',
      placeholder: 'Search within results',
      searchAsYouType: false,
      showSubmit: true,
      showReset: false,
      queryHook(query, searchFn) {
        // Same MC rewrite as the search-client wrap; also updates InstantSearch UI state
        // so ais-SearchBox-input shows the bare number (matches global SearchBar submit).
        searchFn(normalizeMcQueryForAlgolia(query));
      },
    })
  );

  if (sortByItems.length > 1) {
    const sortWrap = document.getElementById('instantsearch-sort-wrap');
    if (sortWrap) {
      sortWrap.hidden = false;
    }
    widgets.push(
      sortBy({
        container: '#instantsearch-sort-by',
        items: sortByItems,
      })
    );
  }

  widgets.push(
    clearRefinements({
      container: '#instantsearch-clear-refinements',
      // Must be a function, not a string — string templates use Hogan → new Function() → CSP EvalError without 'unsafe-eval'
      templates: {
        resetLabel() {
          return 'Clear filters';
        },
      },
    })
  );

  const craftCategoriesRoot = document.getElementById(
    'instantsearch-craft-categories'
  );
  const craftCategoriesList = document.getElementById(
    'instantsearch-craft-categories-list'
  );
  const craftCategoriesEmpty = document.getElementById(
    'instantsearch-craft-categories-empty'
  );
  const craftCategoriesLoading = document.getElementById(
    'instantsearch-craft-categories-loading'
  );
  const craftCategoriesContent = document.getElementById(
    'instantsearch-craft-categories-content'
  );
  let craftCategoriesQueryKey = null;
  let craftCategoriesRequestId = 0;

  function isCategoryFacetAttribute(attr) {
    return (
      attr === 'category_label' ||
      attr === 'category' ||
      attr === 'categories' ||
      attr === 'productType'
    );
  }

  function setCraftCategoriesLoading(isLoading) {
    if (craftCategoriesLoading) {
      craftCategoriesLoading.hidden = !isLoading;
      craftCategoriesLoading.setAttribute('aria-busy', isLoading ? 'true' : 'false');
    }
    if (craftCategoriesContent) {
      craftCategoriesContent.hidden = !!isLoading;
    }
  }

  function renderCraftCategoryLinks(productTypes, query) {
    if (!craftCategoriesList) {
      return;
    }
    craftCategoriesList.innerHTML = '';
    const q = query != null ? String(query).trim() : '';
    const items = Array.isArray(productTypes) ? productTypes : [];
    const sorted = items
      .filter((pt) => pt && pt.url && pt.title)
      .slice()
      .sort((a, b) =>
        String(a.title).toLowerCase().localeCompare(String(b.title).toLowerCase())
      );

    if (craftCategoriesEmpty) {
      craftCategoriesEmpty.hidden = sorted.length > 0;
    }

    sorted.forEach((pt) => {
      const li = document.createElement('li');
      li.className = 'suggested-category';
      const a = document.createElement('a');
      try {
        const url = new URL(String(pt.url), window.location.origin);
        if (q) {
          url.searchParams.set('q', q);
        } else {
          url.searchParams.delete('q');
        }
        a.href = url.pathname + url.search + url.hash;
      } catch (_) {
        a.href = q
          ? `${String(pt.url)}${String(pt.url).includes('?') ? '&' : '?'}q=${encodeURIComponent(q)}`
          : String(pt.url);
      }
      a.appendChild(document.createTextNode(`${String(pt.title)} `));
      if (pt.count != null && pt.count !== '') {
        const count = document.createElement('span');
        count.textContent = `(${pt.count})`;
        a.appendChild(count);
      }
      li.appendChild(a);
      craftCategoriesList.appendChild(li);
    });
  }

  async function refreshCraftCategories(query) {
    if (!categoryPreferredLayout || !craftCategoriesRoot) {
      return;
    }
    const q = query != null ? String(query).trim() : '';
    const key = q;
    if (key === craftCategoriesQueryKey) {
      return;
    }
    craftCategoriesQueryKey = key;
    const reqId = ++craftCategoriesRequestId;
    craftCategoriesRoot.hidden = false;
    setCraftCategoriesLoading(true);

    // API requires q when productType=all (same as ProductSearch on /search)
    if (!q) {
      if (reqId !== craftCategoriesRequestId) {
        return;
      }
      renderCraftCategoryLinks([], '');
      setCraftCategoriesLoading(false);
      return;
    }

    try {
      // Same source as live ProductSearch Categories list on /search
      const params = new URLSearchParams({
        productType: 'all',
        q,
        perPage: '1',
        filters: '_product_type',
        sortBy: 'closestMatch',
      });
      const shared = getShared(config);
      const { data } = await axios.get(`/api/products?${params.toString()}`, {
        ...(shared.csrf || {}),
      });
      if (reqId !== craftCategoriesRequestId) {
        return;
      }
      renderCraftCategoryLinks(data?.product_types || [], q);
    } catch (err) {
      console.error('[instantsearch-page] craft categories', err);
      if (reqId !== craftCategoriesRequestId) {
        return;
      }
      renderCraftCategoryLinks([], q);
    } finally {
      if (reqId === craftCategoriesRequestId) {
        setCraftCategoriesLoading(false);
      }
    }
  }

  if (categoryPreferredLayout && craftCategoriesRoot) {
    craftCategoriesRoot.hidden = false;
    setCraftCategoriesLoading(true);
    refreshCraftCategories(urlQuery);
  }

  const facetsRoot = document.getElementById('instantsearch-facets');
  if (facetsRoot && facetAttributes.length) {
    facetAttributes.forEach((facet) => {
      if (!facet || !facet.attribute) {
        return;
      }
      const attr = String(facet.attribute).trim();
      if (!attr) {
        return;
      }
      // Preferred layout: Categories are Craft links (redirect), not an Algolia facet.
      if (categoryPreferredLayout && isCategoryFacetAttribute(attr)) {
        return;
      }
      const wrap = document.createElement('div');
      wrap.className = 'c-instantsearch-facet';
      wrap.dataset.facet = facetSlug(attr);

      const title = document.createElement('h3');
      title.className = 'c-instantsearch-facet__title';
      title.textContent = facet.label || attr;

      const body = document.createElement('div');
      body.className = 'c-instantsearch-facet__body';

      wrap.appendChild(title);
      wrap.appendChild(body);
      facetsRoot.appendChild(wrap);

      const refinementOpts = {
        container: body,
        attribute: attr,
        limit: 12,
        showMore: true,
        showMoreLimit: 200,
        cssClasses: {
          list: 'c-filters-sheet__list o-checkbox-group',
          item: 'c-filters-sheet__item',
          label: 'c-filters-sheet__option o-checkbox',
          checkbox: 'c-filters-sheet__checkbox',
          count: 'c-filters-sheet__count',
          showMore: 'c-filters-sheet__show-more',
        },
        templates: {
          item(data) {
            const css = data.cssClasses || {};
            const checked = data.isRefined ? ' checked' : '';
            const selected = data.isRefined ? ' selected' : '';
            const count = data.count != null ? data.count : '';
            return (
              `<label class="o-checkbox ${escapeHtml(css.label || '')}">` +
              `<div class="o-checkbox__box">` +
              `<input type="checkbox" class="${escapeHtml(css.checkbox || '')}${selected}" value="${escapeHtml(data.value)}"${checked} />` +
              `<span><svg viewBox="0 0 8 6" width="8" height="6" aria-hidden="true" focusable="false"><path d="M3 4L1 2L0 3L3 6L8 1L7 0L3 4Z" fill="#fff"/></svg></span>` +
              `</div>` +
              `<div class="o-checkbox__label">${escapeHtml(data.label)} (${escapeHtml(String(count))})</div>` +
              `</label>`
            );
          },
        },
      };
      if (searchableFacetAttributes.has(attr)) {
        refinementOpts.searchable = true;
        refinementOpts.searchablePlaceholder = `Search ${facet.label || attr}`;
      }
      widgets.push(refinementList(refinementOpts));
    });
  }

  widgets.push(
    hits({
      container: '#instantsearch-hits',
      transformItems(items) {
        // Do not drop disabled hits here — that shrinks the page (e.g. 12 → 10).
        // Exclude disabled via Algolia filters: status:enabled.
        const mapped = items.map((hit, i) => ({
          ...hit,
          objectID:
            hit.objectID != null && hit.objectID !== ''
              ? hit.objectID
              : hit.objectId != null && hit.objectId !== ''
                ? hit.objectId
                : `row-${hit.productId != null ? hit.productId : i}`,
        }));
        hitsSnapshot = mapped;
        return mapped;
      },
      templates: {
        item() {
          return `
            <article class="c-instantsearch-hit">
              <div class="js-instantsearch-product-card-mount"></div>
            </article>
          `;
        },
        empty(results) {
          const q = escapeHtml(results.query || '');
          return `<p class="c-instantsearch-hit__empty ais-Hits-item">No results for “${q}”.</p>`;
        },
      },
    }),
    // Range text: "1 - 12 of 3,867 items" (same as Pagination.vue itemCount)
    stats({
      container: '#instantsearch-pagination-range',
      templates: {
        text(props) {
          const total = Number(props.nbHits) || 0;
          const perPage = Number(props.hitsPerPage) || 12;
          const page = Number(props.page) || 0; // Algolia is 0-indexed
          if (total === 0) {
            return '0 items';
          }
          const startIndex = perPage * page + 1;
          if (startIndex > total) {
            return `No results for page ${page + 1}`;
          }
          const endIndex = Math.min(total, startIndex - 1 + perPage);
          return `${startIndex} - ${endIndex} of ${total.toLocaleString()} items`;
        },
      },
    }),
    // MC-88: 60 is the default selected option (was 12). Options stay 12 / 30 / 60.
    hitsPerPage({
      container: '#instantsearch-hits-per-page',
      items: [
        { label: '12', value: 12 },
        { label: '30', value: 30 },
        { label: '60', value: 60, default: true },
      ],
    }),
    pagination({
      container: '#instantsearch-pagination',
      padding: 3,
      showFirst: true,
      showPrevious: true,
      showNext: true,
      showLast: true,
      templates: {
        first() {
          return 'First';
        },
        previous() {
          return 'Prev';
        },
        next() {
          return 'Next';
        },
        last() {
          return 'Last';
        },
      },
    })
  );

  search.addWidgets(widgets);
  search.start();

  placeInstantSearchSort();
  const sortMq = window.matchMedia('(min-width: 768px)');
  if (typeof sortMq.addEventListener === 'function') {
    sortMq.addEventListener('change', placeInstantSearchSort);
  } else if (typeof sortMq.addListener === 'function') {
    sortMq.addListener(placeInstantSearchSort);
  }
  initInstantSearchMobileFilters(search);

  // Match ProductSearch: only show Pagination when total items > 1
  const paginationRoot = document.querySelector('.c-instantsearch-pagination');
  if (paginationRoot) {
    search.on('render', () => {
      const results = search.helper && search.helper.lastResults;
      const total = results ? Number(results.nbHits) || 0 : 0;
      paginationRoot.hidden = total <= 1;
    });
  }

  const resetQueryBtn = document.getElementById('instantsearch-reset-query');
  if (resetQueryBtn) {
    resetQueryBtn.addEventListener('click', (e) => {
      e.preventDefault();
      if (!search.helper) {
        return;
      }
      search.helper.setQuery('').search();
    });
  }

  search.on('render', () => {
    const helper = search.helper;
    const q =
      extractSearchQueryString(helper?.state?.query) ||
      extractSearchQueryString(helper?.getQuery?.());
    searchQueryRef.value = q;
    updateInstantSearchPageHeading(q);
    if (categoryPreferredLayout) {
      refreshCraftCategories(q);
    }
    scheduleHydrate();
  });
}

// Defer when `interactive`: main.min.js must expose __MIDCITY_VUE_SHARED__ on DOMContentLoaded first.
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  setTimeout(init, 0);
}
