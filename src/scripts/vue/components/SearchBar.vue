<template>
    <form
        action="/search"
        class="c-search-bar"
        ref="container"
        @submit="onSubmit"
    >
        <label for="q" id="searchLabel" class="u-visually-hidden">Search</label>
        <input
            ref="search"
            type="search"
            autocomplete="off"
            class="c-search-bar__input o-input"
            v-bind:class="{
                active: showDropdown
            }"
            placeholder="What products can we help you find?"
            name="q"
            id="q"
            v-model="query"
            @focus="openSearch"
            @keydown.tab="checkFocus"
            @keydown.down.prevent="focusResults"
            @input="typing"
        >
        <button
            ref="submit"
            type="submit"
            aria-label="Search"
            class="c-search-bar__submit"
            :disabled="!hasTypedQuery"
            @keydown.tab="checkFocus"
        >
            <img svg-inline src="@/images/icons/search.svg" />
        </button>

        <div
            class="c-search-bar__dropdown o-theme--gray"
            v-bind:class="{
                active: showDropdown
            }"
        >
            <div>
                <div class="c-search-bar__results-layout" ref="results">
                    <!-- category results -->
                    <div
                        v-if="hasSearchKeyword"
                        class="c-search-bar__results-group"
                        data-results="categories"
                        :data-count="categoryResults?.length + categoryResultsFromProducts?.length"
                    >
                        <strong>Suggested Categories</strong>
                        <ul class="c-search-bar__results">
                            <li v-for="(category, i) in categoryResults" v-bind:key="`cat_result_${i}`" class="c-search-bar__category-result">
                                <a
                                    :href="`${category.url}?q=${specsFromQuery}&searchbar_query`"
                                    tabindex="-1"
                                    @keydown.down.prevent="navigateResults(i, true)"
                                    @keydown.up.prevent="navigateResults(i, false)"
                                    @keydown.tab.prevent="_focusRef('submit')"
                                >
                                    <!-- <span>Search within</span> -->
                                    <div v-html="formatCategoryResult(category)"></div>
                                </a>
                            </li>
                            <li v-for="(category, i) in categoryResultsFromProducts" v-bind:key="`cat_result_prod_${i}`" class="c-search-bar__category-result">
                                <a
                                    :href="`${category.url}?q=${query}`"
                                    tabindex="-1"
                                    @keydown.down.prevent="navigateResults(i, true)"
                                    @keydown.up.prevent="navigateResults(i, false)"
                                    @keydown.tab.prevent="_focusRef('submit')"
                                >
                                    <!-- <span>Search within</span> -->
                                    <div v-html="formatCategoryResult(category)"></div>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <!-- product results -->
                    <div
                        v-if="hasSearchKeyword || loadingProductResults"
                        class="c-search-bar__results-group"
                        data-results="products"
                    >
                        <strong>Suggested Products</strong>
                        <div v-if="loadingProductResults" class="u-text-center u-p-md">
                            <Loading type="ellipse" size="32px" />
                        </div>
                        <ul v-else class="c-search-bar__results">
                            <li v-for="(result, i) in results" v-bind:key="`result_${i}`">
                                <a
                                    :href="result.url"
                                    tabindex="-1"
                                    @keydown.down.prevent="navigateResults(i, true)"
                                    @keydown.up.prevent="navigateResults(i, false)"
                                    @keydown.tab.prevent="_focusRef('submit')"
                                    v-html="formatResult(result)"
                                ></a>
                            </li>
                            <li v-if="!results.length" class="u-text-center u-p-sm">
                                Sorry, we did not find any results. Try simplifying your search or using fewer keywords to expand your results.
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <div
        class="c-search-bar__pageFilter"
        v-bind:class="{
            active: showDropdown
        }"
    ></div>
</template>

<script>

    import debounce from 'helpers/debounce';
    import axios from 'axios';
    import { liteClient as algoliasearch } from 'algoliasearch/lite';
    import {
        normalizeMcQuery,
        normalizeMcQueryForAlgolia,
        logMcCandidate,
    } from 'helpers/normalizeMcQuery';
    import Loading from './Loading';

    export default {
        components: {
            Loading,
        },
        props: {
            suggestedSearchResults: {
                type: Array,
                required: false,
                default: function() {
                    return [];
                }
            },
            categories: {
                type: Object,
                required: false,
                default: function() {
                    return {};
                }
            },
            initialQuery: {
                type: String,
                required: false,
                default: ""
            },
            algoliaSearchBar: {
                type: Object,
                required: false,
                default: null,
            },
        },
        data() {
            return {
                dropdownActive: false,
                query: "",
                searchedQuery: "",
                debounceTime: 1000,

                results: [],
                categoryResults: [],
                suggestedResults: [],
                categoryResultsFromProducts: [],

                loadingProductResults: false,
                searchQueued: false,
                didSubmitForm: false,
            }
        },

        computed: {
            resultLinks() {
                return Array.from(this.$refs.results.querySelectorAll('a'));
            },

            useAlgoliaAutocomplete() {
                const c = this.algoliaSearchBar;
                return Boolean(
                    c &&
                    c.applicationId &&
                    c.apiKey &&
                    c.indexName
                );
            },

            hasSearchKeyword() {
                return this._queryLengthFilter(String(this.query || '').trim());
            },

            hasTypedQuery() {
                return String(this.query || '').trim() !== '';
            },

            showDropdown() {
                return this.dropdownActive && (this.hasSearchKeyword || this.loadingProductResults);
            },
            
            specsFromQuery() {
                // Only use in direct category suggestions - not based on product results
                // TODO - pull out a number/dimension search. Search term itself may not help
                return this.query;
            }
        },

        created() {
            if (this.initialQuery) {
                this.query = this.initialQuery;
            }

            // Create debounced search query
            const debouncedSearch = debounce(() => {
                this.autocomplete();
            }, this.debounceTime);

            this.typing = () => {
                this.categoryResultsFromProducts = [];
                if (!this.hasSearchKeyword) {
                    this.clearSuggestions();
                    return;
                }
                this.categoryResults = this.searchCategories(this.query);
                debouncedSearch();
            }

        },

        mounted() {
            // Click outside - close dropdown
            window.addEventListener('click', (e) => {
                if (!this.$refs.container.contains(e.target)) {
                    this.closeSearch();
                }
            });
        },

        methods: {
            openSearch() {
                this.dropdownActive = true;
                if (!this.hasSearchKeyword) {
                    this.clearSuggestions();
                    return;
                }
                if (this.query != this.searchQueued) {
                    this.categoryResults = this.searchCategories(this.query);
                    this.autocomplete();
                }
            },
            closeSearch() {
                this.dropdownActive = false;
            },
            checkFocus(e) {
                setTimeout(() => {
                    if (!this.$refs.container.contains(document.activeElement)) {
                        this.closeSearch();
                    }
                }, 10)
            },

            clearSuggestions() {
                this.results = [];
                this.categoryResults = [];
                this.categoryResultsFromProducts = [];
                this.searchedQuery = null;
            },

            async autocomplete() {
                if (this.didSubmitForm) return;

                try {

                    if (!this.hasSearchKeyword) {
                        this.clearSuggestions();
                        return;
                    }

                    if (this.query == this.searchedQuery) return;

                    if (!this._queryLengthFilter(this.query)) return;

                    // results already loading - make sure to run again once results are in
                    if (this.loadingProductResults) {
                        this.searchQueued = true;
                        return;
                    }

                    /* ==============================================================
                     * there is a search query and we're not loading a previous one
                     * go ahead with product search
                     * ============================================================== */

                    // searchProducts will handle changing loadingResults status
                    const results = await this.fetchProductSuggestions(this.query);
                    if (!this.hasSearchKeyword) {
                        this.clearSuggestions();
                        return;
                    }
                    this.results = [...results];

                    // don't update this until after finished searching
                    this.searchedQuery = this.query;

                    // add category suggestions from results
                    this.updateCategorySuggestionsFromResults();

                    // if we're waiting for another search, run autocomplete again
                    if (this.searchQueued) {
                        this.searchQueued = false;
                        this.autocomplete();
                    }
                    /* ============================================================== */

                } catch(err) {
                    console.error(err);
                } finally {

                }

            },

            async fetchProductSuggestions(query) {
                if (this.useAlgoliaAutocomplete) {
                    return this.searchProductsWithAlgolia(query);
                }
                return this.searchProductsViaApi(query);
            },

            async searchProductsWithAlgolia(query) {
                try {
                    this.loadingProductResults = true;
                    return await this.searchProductsAlgolia(
                        query == null || query === undefined ? '' : String(query)
                    );
                } catch (error) {
                    console.error(error);
                    return [];
                } finally {
                    this.loadingProductResults = false;
                }
            },

            async searchProductsViaApi(query) {
                try {
                    this.loadingProductResults = true;
                    const { data } = await axios.get('/api/search', {
                        params: { q: query != null ? query : '' },
                    });
                    return Array.isArray(data) ? data : [];
                } catch (error) {
                    console.error(error);
                    return [];
                } finally {
                    this.loadingProductResults = false;
                }
            },

            async searchProductsAlgolia(query) {
                const cfg = this.algoliaSearchBar;
                const q = normalizeMcQueryForAlgolia(
                    query == null ? '' : String(query).trim()
                );
                if (!q) {
                    return [];
                }
                const client = algoliasearch(cfg.applicationId, cfg.apiKey);
                const req = {
                    indexName: cfg.indexName,
                    query: q,
                    hitsPerPage: cfg.hitsPerPage || 10,
                    attributesToRetrieve: [
                        'objectID',
                        'productId',
                        'title',
                        'url',
                        'category_id',
                    ],
                };
                if (cfg.filters) {
                    req.filters = cfg.filters;
                }
                const response = await client.search({ requests: [req] });
                const hits = response?.results?.[0]?.hits ?? [];
                return hits.map((hit) => this.mapAlgoliaHitToResult(hit));
            },

            mapAlgoliaHitToResult(hit) {
                const pid =
                    hit.productId != null && hit.productId !== ''
                        ? hit.productId
                        : hit.objectID;
                const id = pid != null && pid !== '' ? String(pid) : String(hit.objectID ?? '');
                return {
                    title: hit.title || id,
                    id: id,
                    item_id: hit.objectID,
                    url: hit.url || '#',
                    category_id: hit.category_id ?? null,
                };
            },

            searchCategories(_query = "") {
                let query = _query.trim().toLowerCase();
                if (!query) return [];

                let keywords = query.split(" ");
                if (keywords.length == 1) keywords = [];

                let results = [];
                Object.values(this.categories).forEach(cat => {
                    let score = 0;
                    if (cat.title.toLowerCase() == query) {
                        score == 50;
                    } else if (cat.title.toLowerCase().includes(query)) {
                        score += 10;
                    }
                    if (cat.description.toLowerCase().includes(query)) score += 5;

                    keywords.forEach(keyword => {
                        if (cat.title.toLowerCase().includes(keyword)) score += 5;
                        if (cat.description.toLowerCase().includes(keyword)) score += 1;
                    });

                    if (score > 0) {
                        const result = {
                            score: score,
                            ...cat
                        };

                        if (!results.length) {
                            results.push(result);
                        } else if (score > results[0].score) {
                            // first
                            results.unshift(result);
                        } else if (results.length < 2 || score > results[1].score) {
                            // second
                            results.splice(1, 0, result);

                        } else if (results.length < 3 || score > results[2].score) {
                            // third
                            results.splice(2, 0, result);
                        }
                    }

                });
                
                if (results.length > 3 && results[3]?.score == results[4]?.score) {
                    // if we have 4 results and there's no score dropoff from 3 to 4, include 4.
                    return results.slice(0, 4);
                } else {
                    return results.slice(0, 3);
                }

            },

            updateCategorySuggestionsFromResults() {

                if (this.loadingProductResults || this.results?.length < 1) return [];
                
                let categories = [];
                for (let result of this.results) {
                    if (!result || !result.category_id) continue;
                    if (categories.includes(result.category_id)) continue; //ignore duplicates
                    if (this.categoryResults.filter(c => c.id == result.category_id).length) continue; //ignore any from initial suggestions

                    categories.push(result.category_id);
                    if (categories.length + this.categoryResults.length >= 5) break;
                }
                this.categoryResultsFromProducts = categories
                    .map(id => {
                        if (!id || !this.categories[id]) return null;
                        
                        return {
                            id,
                            title: this.categories[id]?.title ?? "",
                            url: this.categories[id]?.url ?? "",
                        };
                    })
                    .filter(cat => cat);
            },

            formatResult(result) {
                if (!result) return '';

                let formattedTitle = this.escapeHtml(result.title);
                let formattedMC = this.escapeHtml(`#${ result.id }`);

                // make any exact match BOLD
                if (this.searchedQuery) {
                    let terms = this.searchedQuery
                        .toLowerCase()
                        .split(" ")
                        .filter((val, index, arr) => arr.indexOf(val) === index); //filter unique values

                    let titleTerms = String(result.title)
                        .split(" ")
                        .map(x => ({
                            term: x,
                            match: false,
                        }));

                    terms.forEach(term => {
                        titleTerms = titleTerms.map(x => ({
                            ...x,
                            match: x.match || x.term.toLowerCase() == term
                        }));
                    });


                    formattedTitle = titleTerms
                        .map(word => word.match ? `<strong>${this.escapeHtml(word.term)}</strong>` : this.escapeHtml(word.term))
                        .join(" ");

                    // remove starting "." or mc to check for product id search
                    let searchQuery = this.searchedQuery;
                    if (searchQuery.startsWith('.')) searchQuery = searchQuery.replace('.', '');
                    if (searchQuery.toLocaleLowerCase().startsWith('mc')) searchQuery = searchQuery.slice(2);
                    
                    if (searchQuery == result.id) {
                        formattedMC = `<strong>${ formattedMC }</strong>`
                    }
                }

                return `
                    ${formattedTitle}
                    <span>${ formattedMC }</span>
                `;
            },
            
            formatCategoryResult(result) {
                if (!result) return '';

                let formattedTitle = this.escapeHtml(result.title);

                // make any exact match BOLD
                if (this.query) {
                    const regEx = new RegExp(this.escapeRegExp(this.query), "ig");

                    formattedTitle = String(result.title).replaceAll(regEx, (a) => `<strong>${this.escapeHtml(a)}</strong>`);
                }

                return formattedTitle;
            },

            escapeHtml(value) {
                return String(value ?? '')
                    .replaceAll('&', '&amp;')
                    .replaceAll('<', '&lt;')
                    .replaceAll('>', '&gt;')
                    .replaceAll('"', '&quot;')
                    .replaceAll("'", '&#39;');
            },

            escapeRegExp(value) {
                return String(value ?? '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            },

            focusResults() {
                this.resultLinks[0].focus();
            },

            navigateResults(index, toNext = true) {
                const newIndex = Math.min(index += (toNext ? 1:-1), this.resultLinks.length - 1);

                if (newIndex < 0) {
                    this._focusRef('search');
                } else {
                    this.resultLinks[newIndex].focus();
                }
            },

            onSubmit(e) {
                if (!this.hasTypedQuery) {
                    e.preventDefault();
                    return;
                }
                const normalized = normalizeMcQuery(this.query);
                if (normalized.rewritten) {
                    this.query = normalized.query;
                } else if (normalized.nearMiss) {
                    logMcCandidate(normalized.original);
                }
                this.didSubmitForm = true;
                this.setTimeout(() => {
                    this.didSubmitForm = false;
                }, 1.5 * this.debounceTime);
            },

            _focusRef(ref) {
                if (this.$refs[ref]?.nodeType) {
                    this.$refs[ref].focus();
                }
            },

            _queryLengthFilter(query) {
                // MC-94: every Algolia autocomplete request is billed, so require at least
                // 3 characters (numbers included) before searching.
                return String(query || '').trim().length >= 3;
            },

        },        
    }

</script>