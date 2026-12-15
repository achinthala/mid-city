<template>
    <div class="o-page__header u-mb-sm" ref="pageHeader">
        <div class="u-mb-xxs">
            <h1>{{ categoryName }} <template v-if="currentSearch && !searchMessage"><span class="subheader" style="white-space: nowrap;">(searching "{{ currentSearch }}")</span></template></h1>
            <p v-if="titleMessage" class="o-message"><em>{{ titleMessage }}</em></p>
        </div>
        <div class="u-mb-xxs" style="font-size: 14px; justify-self: flex-end">
            Sort By
            <Select
                ref="sortSelector"
                :options="filteredSortOptions"
                :value="productQueryOptions.sortBy"
                @change="updateSort($event)"
            />
        </div>
    </div>
    <div class="o-page__sidebar" ref="sidebar">
        <div class="c-sidebar">
            <div class="o-callout o-callout--sm o-callout--bt o-theme--gray u-hide-tablet-down">
                <div class="o-modules o-modules--xs o-modules--withBorders">
                    <div v-if="loadingFilters" class="u-my-md u-text-center">
                        <Loading size="48px" type="ellipse" />
                    </div>
                    <template v-else>
                        <template v-if="categoryId || showSearchFilters">
                            <div v-for="filterType in filters" v-bind:key="filterType.label" class="o-modules__block">
                                <Dropdown ref="filterDropdown" :title="filterType.label">
                                    <div class="o-checkbox-group u-pt-xs u-pb-xs">
                                        <Checkbox
                                            v-for="option in filterType.options"
                                            v-bind:key="`${filterType.name}_${option.name}`"
                                            v-model:data="filterType.selected"
                                            :name="filterType.name" :value="option.name"
                                            :label="filterOptionLabel(option)"
                                            v-bind:class="{
                                                'u-hide': option.qty == 0 && !filterType.selected.includes(option.name)
                                            }"
                                            @valueChanged="filtersChanged(option.qty != 0)"
                                        />
                                        <p style="font-size: 14px; font-weight: 500;" v-if="!filterType.options.filter(o => (o.qty || filtertype?.selected.includes(o.name))).length">No filter options available</p>
                                    </div>
                                </Dropdown>
                            </div>
                        </template>
                        <template v-else>
                            <div>
                                <h3 class="u-mb-sm">Categories</h3>
                                <ul class="c-sidebar__links u-mb-sm">
                                    <li v-for="productType in productTypes" class="suggested-category">
                                        <a :href="`${productType.url}?q=${searchTerm}`">{{ productType.title }} <span>({{ productType.count }})</span></a>
                                    </li>
                                </ul>
                            </div>
                        </template>

                        <SingleCheckbox v-if="loggedIn" v-model:value="hideRestricted" label="Hide Restricted Products" @valueChanged="filtersChanged(true, true)" />
                    </template>
                </div>
            </div>
            <div class="o-callout o-callout--xs o-callout--bt o-theme--gray u-hide-tablet-up">
                <div v-if="loadingFilters" class="u-text-center">
                    <Loading size="24px" type="ellipse" />
                </div>
                <ProductFiltersMobile
                    v-else-if="categoryId || showSearchFilters"
                    :filters="filters"
                    @filters-changed="filtersChanged"
                />
                <template v-else>
                    <div class="u-py-xxs">
                        <Dropdown ref="mobileProductCategoriesDropdown" title="Categories">
                            <ul class="c-sidebar__links">
                                <li v-for="productType in productTypes" class="suggested-category">
                                    <a :href="`${productType.url}?q=${searchTerm}`">{{ productType.title }} <span>({{ productType.count }})</span></a>
                                </li>
                            </ul>
                        </Dropdown>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="o-page__main">
        <div v-if="categoryId" class="u-mb-xs">
            <div class="u-flex">
                <form
                    class="c-search-bar c-search-bar--small"
                    style="width: 350px"
                    @submit.prevent="submitSearch"
                >
                    <label for="category-search-q" id="categorySearchLabel" class="u-visually-hidden">Search In {{ categoryName }}</label>
                    <input
                        type="search"
                        id="category-search-q"
                        class="c-search-bar__input o-input"
                        :placeholder="`Search within ${categoryName}`"
                        name="q"
                        v-model="searchQuery"
                        :disabled="loadingProducts"
                    >
                    <button
                        type="submit"
                        aria-label="Search"
                        class="c-search-bar__submit"
                        :disabled="loadingProducts"
                    >
                        <img svg-inline src="@/images/icons/search.svg" />
                    </button>
                </form>
                <button class="o-link u-ml-xxs" @click="clearSearch">Reset</button>
            </div>
            <p class="u-mt-xxs" style="font-weight:500;font-size:14px" v-if="searchMessage"><em>{{ searchMessage }}</em></p>
        </div>
        <div v-if="loadingProducts" class="u-my-xl u-text-center">
            <Loading size="48px" type="ellipse" />
        </div>
        <div v-else class="o-modules o-modules--withBorders">
            <div v-if="products.length" class="o-modules__block">
                <div class="o-grid" data-cols="4" style="--grid-item-min-width: 180px">
                    <template v-for="product in products" v-bind:key="product.id">
                        <ProductCard v-if="product.id"
                            :product="product"
                            :stock="productDetails[product.product_id]?.total"
                            :stockDetails="productDetails[product.product_id]"
                            :priceData="productDetails[product.product_id]"
                            :loggedIn="loggedIn"
                            imageSizes="(max-width: 1440px) 18vw, 258px"
                            :shared="this.shared"
                            @updateCart="emitter.emit('setCartQty', $event)"
                            :isLoading="loadingProductData && !productDetails[product.product_id]"
                        />
                    </template>
                </div>
            </div>

            <div v-else class="u-py-lg u-px-sm u-text-center">
                <h4 v-if="errorMessage ">{{ errorMessage  }}</h4>
                <div v-else-if="globalNoResultsMessage" class="c-rte" ref="noResults"></div>
                <h4 v-else>{{ noProductsMessage }}</h4>
            </div>

            <div class="o-modules__block">
                <div>
                    <Pagination v-if="pagination.total > 1"
                        :pagination="pagination"
                        :range="3"
                        :perPageOptions="paginationPageSizes"
                        @selectPage="selectPage($event)"
                        @selectPerPage="selectPerPage($event)"
                    />
                </div>
            </div>

        </div>


    </div>
</template>

<script>
import Checkbox from '../Checkbox.vue';
import Dropdown from '../Dropdown.vue';
import Loading from '../Loading';
import Pagination from '../Pagination';
import ProductCard from './ProductCard';
import Select from '../Select';
import SingleCheckbox from '../SingleCheckbox.vue';
import ProductFiltersMobile from './ProductFiltersMobile.vue';
import axios from 'axios';
import debounce from 'helpers/debounce';
import { userHasProductRestrictions } from 'helpers/products';

export default ({
    props: {
        shared: Object,
        searchTerm: String,
        allCategories: Boolean,
        categoryId: Number,
        categoryName: {
            type: String,
            default: "Category"
        },
        productSearchParams: {
            type: Array,
            default: () => {
                return [];
            }
        },
        globalNoResultsMessage: String
    },
    data() {
        return {
            isMounted: false,
            loggedIn: false,
            apiBaseURL: `/api`,

            filters: [...this.productSearchParams].map(filter => ({
                ...filter,
                options: [],
                selected: []
            })),
            showSearchFilters: false, //used for generic search with no categories
            productTypes: [],
            ignoreFilterChanges: false,
            hideRestricted: false,

            productQueryOptions: {
                page: 1,
                // MC-88: default is 60 per page on search results and category/PLP pages (was 12).
                // The size dropdown still offers paginationPageSizes (12 / 30 / 60). Note: the URL only
                // omits ?perPage when it equals paginationPageSizes[0] (12), so 60 now appears in the URL.
                perPage: 60,
                sortBy: "closestMatch",
            },

            products: [],
            productDetails: {},
            loadingFilters: false,
            loadingProducts: false,
            loadingProductData: false,
            filtersDidLoad: false,
            lastProductQuery: 0,
            searchQuery: '',
            currentSearch: '',

            didSwitchToClosestMatch: false,

            paginationPageSizes: [12, 30, 60],
            pagination: {
                current: 1,
                total: 1,
            },
            initialOpenFilters: [],

            sortOptions: [
                { value: 'closestMatch', label: 'Closest Match' },
                { value: 'mostPopular', label: 'Most Popular' },
                { value: 'title', label: 'Title' },
                { value: 'productId', label: 'MC#' },
                // { value: 'price', label: 'Price' },
                // { value: 'availability', label: 'Availability' },
            ],

            noProductsMessage: "Sorry, we did not find any results. Try broadening your search to find more results.",
            searchMessage: "",
            errorMessage: null,
            watchSortByChange: false,
        }
    },
    computed: {
        productSearchQuery() {
            // all spec queries must begin with an underscore
            const queries = this.filters.reduce((arr, next) => ([
                ...arr,
                `_${next.name}=${this._urlEncodeArray(next.selected)}` //url encode commas
            ]), []);
            if (this.searchTerm) {
                queries.push(`q=${this.searchTerm}`)
            } else if (this.searchQuery) {
                queries.push(`q=${this.searchQuery}`)
            }
            if (this.hideRestricted) queries.push('hideRestricted=true');
            return queries.join("&");
        },
        productIds() {
            return this.products.map(prod => prod.product_id);
        },
        blankProductIds() {
            return this.productIds.filter(id => !Boolean(this.productDetails[id]));
        },
        filteredSortOptions() {
            // console.log("search query: " + this.searchQuery);
            // console.log("current search: " + this.currentSearch);
            return this.sortOptions.filter(x => {
                if (x.value == 'closestMatch' && !this.searchQuery && !this.currentSearch && !this.searchTerm) return false;
                if (!this.loggedIn && ['price', 'availability'].includes(x.value)) return false;
                return true;
            });
        },

        titleMessage() {
            if (!this.loggedIn) return null;

            if (userHasProductRestrictions(this.shared?.user)) return "Displaying results from your custom product inventory";

            return null;
        }
    },
    async created() {
        this.loggedIn = this.shared.signedIn;
        this.subscribeToEmitter();

        this.getFiltersFromUrl();
        this.syncSortByToValidOption();
        if (this.searchQuery) this.didSwitchToClosestMatch = true;

        // if (!this.searchTerm && !this.searchQuery && this.productQueryOptions.sortBy == 'closestMatch') {
        //     this.productQueryOptions.sortBy = 'mostPopular';
        // }

        await this.getProducts();

        const debouncedProductSearch = debounce(() => {
            this.getProducts();
        }, 500);
        this._filtersChanged = (validation = true, forceFilterCount = false) => {
            if (!validation) return;
            if (this.loadingFilters) return;
            this.productQueryOptions.page = 1;
            this.updateUrl();
            // if we have fewer than 2 filters, there is never a need to refresh filter count
            debouncedProductSearch(this.filters.length > 1 || forceFilterCount);
        }
    },
    mounted() {
        this.isMounted = true;

        this.syncSortByToValidOption();
        const selectedSortOption = this.filteredSortOptions.find(
            (o) => o.value == this.productQueryOptions.sortBy
        );

        if (selectedSortOption) {
            this.$refs.sortSelector.selectOption(selectedSortOption);
        }
        
        this.$nextTick(() => {
            this.watchSortByChange = true;
        });

    },
    methods: {
        submitSearch() {
            if (this.loadingProducts) return;
            this.currentSearch = this.searchQuery;

            // reset page number to 1
            this.productQueryOptions.page = 1;

            // don't allow "closest match" if there is no search
            this.watchSortByChange = false;
            if (!this.currentSearch && this.productQueryOptions.sortBy == 'closestMatch') {
                this.$refs.sortSelector.selectOption(this.filteredSortOptions[0]);
            }

            if (this.currentSearch && !this.didSwitchToClosestMatch) {
                // first time we search, change sort by to closest match
                let closestMatchOption = this.filteredSortOptions.find(x => x.value == 'closestMatch');
                if (closestMatchOption) this.$refs.sortSelector.selectOption(closestMatchOption);
                this.didSwitchToClosestMatch = true;
            }
            this.watchSortByChange = true;

            this.updateUrl();
            this.getProducts();
        },

        clearSearch() {
            if (this.loadingProducts) return;
            this.searchQuery = '';
            this.submitSearch();
        },

        parseCategorySearch(value) {
            let newValue = value
                .split(" ")
                .filter(word => !this.categoryName.toLowerCase().includes(word.toLowerCase()))
                .join(" ");

            return newValue;
        },

        productSearchURL({
            page = 1,
            perPage = this.paginationPageSizes[0],
            sortBy = "closestMatch"
        } = {}, withFilterCounts = true) {
            let url = `${this.apiBaseURL}/products?productType=${this.allCategories ? 'all' : this.categoryId}&${this.productSearchQuery}&perPage=${perPage}`;

            if (withFilterCounts) {
                const filters = (!!this.categoryId || this.filtersDidLoad) ? this.filters.map(filter => filter.name) : ['_product_type'];
                url += `&filters=${filters}`;
            }

            if (page > 1) {
                url += `&page=${page}`;
            }
            if (sortBy) {
                url += `&sortBy=${sortBy}`;
            }

            if (this.categoryId) {
                url += '&removeQueryIfNoResults';
            }

            return url;
        },
        subscribeToEmitter() {
            this.emitter.on('logout', (prevUser) => {
                this.loggedIn = false;
                this.productDetails = {};
                this.hideRestricted = false;

                // if the currently selected option is dependant on data that is only available to a logged in user,
                // change the sort-by selector to the first available value
                if (!this.filteredSortOptions.find(x => x.value == this.productQueryOptions.sortBy)) {
                    this.$refs.sortSelector.selectOption(this.filteredSortOptions[0]);
                }

                // if the previous user had product restrictions, refresh search

                if (userHasProductRestrictions(prevUser)) {
                    this.submitSearch();
                }

            });

            this.emitter.on('login', data => {
                this.loggedIn = true;

                if (userHasProductRestrictions(this.shared?.user)) {
                    this.submitSearch();
                }

                this.loadProductDataIncrementally();
            });
        },

        setFilters(data) {
            if (data) {
                this.filters = this.filters.map(filter => ({
                    ...filter,
                    options: data[filter.name] ?? filter.options,
                }));
            }
        },

        filtersChanged() {
            if (!this._filtersChanged) return;

            this._filtersChanged.apply(null, arguments);
        },

        async getProducts(withFilterCounts = true) {
            this.errorMessage = null;
            // if we're not checking filter counts, the search has not changed.
            if (withFilterCounts) this.searchMessage = null;
            const queryId = Date.now();

            try {
                if (!this.filtersDidLoad) this.loadingFilters = true;

                this.lastProductQuery = queryId;
                this.loadingProducts = true;

                const { data } = await axios.get(this.productSearchURL(this.productQueryOptions, withFilterCounts),);

                if (!data) {
                    throw new Error(`No data received from product query`);
                }
                
                if (!this.filtersDidLoad) {
                    if (data.hasOwnProperty('product_types')) this.productTypes = data.product_types.sort((a, b) => a.title?.toLowerCase().localeCompare(b.title?.toLowerCase()));
                    if (this.productTypes?.length == 1) this.showSearchFilters = true;

                    // inital product query - load filters from data
                    if (!this.categoryId && data.filter_types) {

                        this.filters = data.filter_types
                            .filter(f => !!f.name)
                            .map(f => ({
                                label: f.label ?? f.name,
                                name: f.name, 
                                options: [],
                                selected: []
                            }));
                        this.filtersDidLoad = true;
                    }
                    if (withFilterCounts) this.setFilters(data.filter_counts);

                    // load initial filter settings
                    this.loadingFilters = false;
                    this.$nextTick(() => {
                        this.openInitialFilters();
                    });

                    this.filtersDidLoad = true;
                } else if (this.lastProductQuery == queryId && withFilterCounts) {
                    this.updateFilterCounts(data.filter_counts);
                }

                if (this.lastProductQuery == queryId) {
                    this.products = data.products?.items;
                    this.pagination = { ...data.products };

                    if (this.currentSearch && withFilterCounts && data.hasOwnProperty('searchedTerm') && !data.searchedTerm) {
                        this.searchMessage = `No results found for "${this.currentSearch}" in category "${this.categoryName}". Showing all products in this category.`;
                        this.resetSearchSort();
                    }
                }

            } catch (error) {
                console.error(error);
                if (error.response?.data?.code == 400) {
                    this.errorMessage = error.response?.data?.message ?? null;
                }
            } finally {
                if (this.lastProductQuery > queryId) return;

                this.loadingProducts = false;
                this.loadingFilters = false;
                this.loadProductDataIncrementally();


                this.$nextTick(() => {
                    if (!!this.$refs.noResults && !!this.globalNoResultsMessage) {
                        this.$refs.noResults.innerHTML = "";
                        this.$refs.noResults.appendChild(this.globalNoResultsMessage);
                    }
                });
            }
        },

        async loadProductDataIncrementally() {
            if (!this.loggedIn) return;

            // MC-88: product IDs per /price-inventories request (was 8, now 20). The default page size is
            // now 60, so 8 per request meant 8 sequential calls; 20 means 3. Batches still load one after
            // another (each waits for the previous), and each batch updates its cards as it returns.
            // Matches PRICE_API_CHUNK in instantsearch-page.js.
            const batchSize = 20;

            let ids = this.blankProductIds.slice(0, batchSize);
            const success = await this.getProductData(ids);

            if (success && this.blankProductIds.length) {
                this.loadProductDataIncrementally();
            }
        },

        async getProductData(productIds) {
            let success = true;
            try {
                if (!productIds.length) return;

                this.loadingProductData = true;

                const { data } = await axios.get(`/api/eclipse/products/price-inventories?productIds=${productIds.join(",")}`, {
                    ...this.shared.csrf
                });

                if (data) {
                    data.forEach(product => {
                        this.productDetails[product.productId] = { ...product };
                    });
                    this.$forceUpdate();
                } else {
                    // log message about needing to log in?
                }
            } catch (error) {
                success = false;
            } finally {
                this.loadingProductData = false;
                return success;
            }
        },

        // storeData(productId, data) {
        //     this.productDetails[productId] = {
        //         ...data
        //     };
        // },

        async selectPage(page) {
            this.productQueryOptions.page = page;
            this.updateUrl();

            this.scrollToTop();

            await this.getProducts(false);
        },

        async selectPerPage(qty) {
            this.productQueryOptions.perPage = qty;
            this.productQueryOptions.page = 1;
            this.updateUrl();

            this.scrollToTop();

            await this.getProducts(false);
        },

        scrollToTop() {            
            this.$refs.pageHeader?.scrollIntoView({
                behavior: "smooth"
            });
        },

        updateUrl() {
            // set query strings from filters
            const selectedFilterTypes = this.filters.filter(type => type.selected.length);
            const queryStrings = selectedFilterTypes.map(filter => {
                return `${filter.name}=${this._urlEncodeArray(filter.selected)
                    }`;
            });

            // set query strings from query options
            if (this.searchQuery) {
                queryStrings.push(`q=${this.searchQuery}`);
            } else if (this.searchTerm) {
                queryStrings.push(`q=${this.searchTerm}`)
            }
            if (this.hideRestricted) {
                queryStrings.push(`hideRestricted=true`);
            }
            if (this.productQueryOptions.page > 1) {
                queryStrings.push(`page=${this.productQueryOptions.page}`);
            }
            if (this.productQueryOptions.perPage != this.paginationPageSizes[0]) {
                queryStrings.push(`perPage=${this.productQueryOptions.perPage}`);
            }
            if (this.productQueryOptions.sortBy) {
                queryStrings.push(`sortBy=${this.productQueryOptions.sortBy}`);
            }

            const query = queryStrings.length ? ('?' + queryStrings.join("&")) : '';

            window.history.replaceState(null, '', window.location.origin + window.location.pathname + query);
        },

        /** When sortBy is e.g. closestMatch but that option is hidden (browse with no q), align to first allowed option. */
        syncSortByToValidOption() {
            const opts = this.filteredSortOptions;
            if (!opts.length) {
                return;
            }
            if (!opts.some((o) => o.value === this.productQueryOptions.sortBy)) {
                this.productQueryOptions.sortBy = opts[0].value;
            }
        },

        getFiltersFromUrl() {
            const params = new URLSearchParams(window.location.search);

            let changed = false;
            let mustUpdateUrl = false;
            for (const key of params.keys()) {
                const value = params.get(key);

                if ( key == 'q') {
                    // copy q into search query for category search. If not category search, we're using the searchTerm prop
                    if (!this.categoryId) continue;
                    // parse search query from category name
                    let filteredValue = this.parseCategorySearch(value);
                    this.searchQuery = filteredValue;
                    this.currentSearch = filteredValue;
                } else if (key == 'page') {
                    // pagination page
                    if (value > 1) {
                        this.productQueryOptions.page = Number(value);
                        changed = true;
                    }

                } else if (key == 'perPage') {
                    // pagination size
                    if (this.paginationPageSizes.includes(Number(value)) && value != this.productQueryOptions.perPage) {
                        this.productQueryOptions.perPage = Number(value);
                        changed = true;
                    }

                } else if (key == 'sortBy') {
                    // Use full sortOptions list: filteredSortOptions is not stable until q/searchTerm are parsed.
                    if (this.sortOptions.find((o) => o.value == value)) {
                        this.productQueryOptions.sortBy = value;
                        changed = true;
                    }
                } else if (key == 'hideRestricted') {
                    if (value && this.loggedIn) {
                        this.hideRestricted = Boolean(value);
                        changed = true;
                    } else {
                        mustUpdateUrl = true;
                    }
                } else if (key == 'searchbar_query') {

                } else if (key) {
                    // filters

                    // look for matching filter
                    const filterIndex = this.filters.findIndex(filter => filter.name == key);
                    if (filterIndex >= 0) {

                        // matching filter found. Get values from URL
                        const values = this._urlDecodeArray(value);

                        // select those values in the matching filter
                        this.filters[filterIndex].selected = values;

                        if (values.length) {
                            // filters changed, and filter should open to reveal selected options
                            changed = true;
                            // initial filters cannot open until component is mounted and filters are loaded.
                            // store in data
                            this.initialOpenFilters.push(filterIndex);
                        }

                    } else {
                        // could not find matching filter. Remove from URL
                        mustUpdateUrl = true;
                    }

                }
            }

            if (mustUpdateUrl) {
                this.updateUrl();
            }

            return changed;
        },

        openInitialFilters() {
            // should only run after component is mounted and filters are loaded
            this.initialOpenFilters.forEach(index => {
                this.$refs.filterDropdown[index].open();
            });
        },

        updateSort(option) {
            this.productQueryOptions.sortBy = option.value;
            this.productQueryOptions.page = 1;

            // if search query doesn't match, submit this change as well
            if (this.searchQuery != this.currentSearch) return this.submitSearch();

            this.updateUrl();

            if (this.watchSortByChange) {
                this.getProducts(false);
            }
        },

        filterOptionLabel(option) {
            return `${option.name} (${option.qty})`;
        },

        updateFilterCounts(data) {
            this.ignoreFilterChanges = true;
            this.setFilters(data);

            this.$forceUpdate();
            this.$nextTick(() => {
                this.ignoreFilterChanges = false;
            })
        },

        resetSearchSort() {
            // this.currentSearch = "";
            // this.searchQuery = "";

            this.watchSortByChange = false;
            if (this.productQueryOptions.sortBy == 'closestMatch') {
                this.$refs.sortSelector.selectOption(this.filteredSortOptions[0]);
            }
            this.watchSortByChange = true;
        },

        _urlEncodeArray(arr) {
            // replace commas, then join by comma
            return arr.map(str => str.toString().replaceAll(',', '\\,')).join(',');
        },

        _urlDecodeArray(str) {
            // replace %2C as commas, explode by ','
            return str.replaceAll('\\,', '%2C').split(',').map(str => str.replace('%2C', ','));
        }
    },
    components: {
        Checkbox,
        Dropdown,
        ProductCard,
        Loading,
        Pagination,
        ProductFiltersMobile,
        Select,
        SingleCheckbox,
    }
})
</script>