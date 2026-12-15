<template>
    <form
        class="c-search-bar c-search-bar--products"
        ref="container"
        @submit.prevent="autocomplete"
    >
        <label for="product-search-bar-q" id="productSearchBarLabel" class="u-visually-hidden">Search</label>
        <input
            ref="search"
            type="search"
            autocomplete="off"
            class="c-search-bar__input o-input"
            v-bind:class="{
                active: dropdownActive
            }"
            :placeholder="placeholder"
            name="q"
            id="product-search-bar-q"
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
                <div ref="results">
                    <!-- product results -->
                    <div class="c-search-bar__results-group" data-results="products">
                        <div v-if="loadingProductResults" class="u-text-center u-p-md">
                            <Loading type="ellipse" size="32px" />
                        </div>
                        <ul v-else class="c-search-bar__results">
                            <li v-for="(result, i) in results" v-bind:key="`result_${i}`">
                                <button
                                    tabindex="-1"
                                    @keydown.down.prevent="navigateResults(i, true)"
                                    @keydown.up.prevent="navigateResults(i, false)"
                                    @keydown.tab.prevent="_focusRef('submit')"
                                    @click.prevent="selectResult(result)"
                                    v-html="formatResult(result)"
                                    :disabled="itemIsDisabled(result)"
                                ></button>
                            </li>
                            <li v-if="searchedQuery?.length && !results?.length" class="u-text-center u-p-sm">
                                Sorry, we did not find any results. Try simplifying your search or using fewer keywords to expand your results.
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
</template>

<script>

    import debounce from 'helpers/debounce';
    import axios from 'axios';
    import Loading from './Loading';

    export default {
        components: {
            Loading,
        },
        props: {
            initialQuery: {
                type: String,
                required: false,
                default: ""
            },
            keepActiveOnSelect: {
                type: Boolean,
                required: false,
                default: false,
            },
            clearQueryOnSelect: {
                type: Boolean,
                required: false,
                default: false,
            },
            placeholder: {
                type: String,
                required: false,
                default: "Search for a product"
            },
            disabledItems: {
                type: Array,
                required: false,
                default: []
            },
            disabledMessage: {
                type: String,
                required: false,
                default: ""
            }
        },
        data() {
            return {
                dropdownActive: false,
                query: "",
                searchedQuery: "",
                debounceTime: 1000,

                results: [],

                loadingProductResults: false,
                searchQueued: false,
                didSubmitForm: false,
            }
        },

        computed: {
            resultLinks() {
                return Array.from(this.$refs.results.querySelectorAll('a'));
            },

            showDropdown() {
                return (this.dropdownActive && this.query && (this.searchedQuery || this.loadingProductResults));
            }
        },

        created() {
            if (this.initialQuery) this.query = this.initialQuery;

            // Create debounced search query
            const debouncedSearch = debounce(() => {
                this.autocomplete();
            }, this.debounceTime);


            this.typing = () => {
                debouncedSearch();
            }
        },

        mounted() {
            // Click outside - close dropdown
            window.addEventListener('click', (e) => {
                if (!this.$refs.container?.contains(e.target)) {
                    this.closeSearch();
                }
            });
        },

        methods: {
            openSearch() {
                this.dropdownActive = true;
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

            async autocomplete() {
                if (this.didSubmitForm) return;

                try {

                    if (!this.query) {
                        // no search query
                        this.searchedQuery = "";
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
                    const results = await this.searchProducts(this.query);

                    this.results = [...results];

                    // don't update this until after finished searching
                    this.searchedQuery = this.query;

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

            async searchProducts(query = null) {
                try {
                    this.loadingProductResults = true;
                    const {data} = await axios.get('/api/search', {
                        params: {
                            q: query
                        }
                    });

                    return data;
                    
                } catch (error) {
                    console.error(error);
                } finally {
                    this.loadingProductResults = false;
                }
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
                    ${this.itemIsDisabled(result) ? `<span>${this.disabledMessage}</span>` : ""}
                `;
            },

            escapeHtml(value) {
                return String(value ?? '')
                    .replaceAll('&', '&amp;')
                    .replaceAll('<', '&lt;')
                    .replaceAll('>', '&gt;')
                    .replaceAll('"', '&quot;')
                    .replaceAll("'", '&#39;');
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

            selectResult(result) {
                if (this.itemIsDisabled(result)) return;

                this.$emit('select', result);

                if (!this.keepActiveOnSelect) this.closeSearch();

                if (this.clearQueryOnSelect) {
                    this.query = "";
                    this.searchedQuery = null;
                    this.results = [];
                }
            },

            itemIsDisabled(result) {
                return this.disabledItems.includes(result.item_id);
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