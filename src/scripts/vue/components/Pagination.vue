<template>
    <div class="c-pagination">
        <div class="c-pagination__details">
            <div>
                {{ itemCount }}
                <Loading v-if="lazyLoadingTotal" size="1em" type="ellipse" />
            </div>
            <div class="c-pagination__perPageSelect" v-if="!this.hidePerPageOptions">
                <select
                    name="perPage"
                    v-model="pagination.perPage"
                    @change="selectPerPage($event)"
                >
                    <option
                        v-for="qty in perPageOptions"
                        v-bind:key="qty"
                        :value="qty"
                    >{{ qty }}</option>
                </select>
                <!-- <Select
                    :options="perPageOptions.map(option => ({value: option, label: option}))"
                /> -->
                Items per page
            </div>
        </div>
        <div class="c-pagination__links">
            <template
                v-if="links.length > 1"
                v-for="(link, i) in links"
                v-bind:key="x"
            >
                <div
                    v-if="link.spacer"
                    class="c-pagination__spacer"
                >
                    {{ link.label }}
                </div>
    
                <div
                    v-else-if="isCurrent(link)"
                    class="c-pagination__currentLink"
                >
                    {{ link.label ?? link.pageNumber }}
                </div>
    
                <button
                    v-else
                    class="c-pagination__link"
                    @click="selectPage(link)"
                >
                    {{ link.label ?? link.pageNumber }}
                </button>
    
            </template>
        </div>
    </div>

</template>

<script>

import Select from './Select';
import Loading from './Loading';

export default {
    props: {
        pagination: Object,
        range: {
            type: Number,
            default: null,
        },
        perPageOptions: {
            type: Array,
            required: false,
            default: function() {
                return [12, 30, 60];
            }
        },
        hidePerPageOptions: {
            type: Boolean,
            required: false,
            default: false,
        },
        lazyLoadingTotal: {
            type: Boolean,
            required: false,
            default: false,
        }
    },

    data() {
        return {
        }
    }, 
    
    computed: {
        currentPage() {
            return Number(this.pagination.currentPage ?? 1);
        },
        totalPages() {
            return Number(this.pagination.totalPages ?? 1);
        },
        perPage() {
            return Number(this.pagination.perPage ?? this.perPageOptions[0]);
        },
        itemCount() {
            const startIndex = this.pagination.perPage * (this.pagination.currentPage - 1) + 1;
            const endIndex = startIndex - 1 + (this.pagination.items?.length ?? 1);
            const total = parseInt(this.pagination.total);

            if (startIndex > total) {
                return `No results for page ${this.pagination?.currentPage ?? 'N/A'}`;
            }

            return `${startIndex} - ${endIndex} of ${isNaN(total) ? '--' : total.toLocaleString()}${this.lazyLoadingTotal ? "+" : ""} items`;
        },
        links() {
            const range = this.range ?? this.totalPages;
            const startIndex = Math.min(Math.max(1, Number(this.currentPage) - range), this.totalPages);
            const endIndex = Math.min(Math.max(1, Number(this.currentPage) + range), this.totalPages);

            if (startIndex > endIndex) throw new Error('Start and end indeces are incompatable')

            let rangeLinks = [];
            for( let i = startIndex; i <= endIndex; i++) {
                rangeLinks.push({
                    pageNumber: i,
                })
            }

            if (startIndex > 1) rangeLinks.unshift({
                spacer: true,
                label: "···"
            });
            if (endIndex < this.totalPages) rangeLinks.push({
                spacer: true,
                label: "···"
            });

            let links = [
                ...(
                    this.currentPage > 1 ? [
                        {
                            label: 'First',
                            pageNumber: 1,
                        },
                        {
                            label: 'Prev',
                            pageNumber: this.currentPage - 1,
                        }
                    ] : []
                ),

                ...rangeLinks,

                ...(
                    this.currentPage < this.totalPages ? [
                        {
                            label: 'Next',
                            pageNumber: this.currentPage + 1,
                        },
                        {
                            label: 'Last',
                            pageNumber: this.totalPages,
                        }
                    ] : []
                )
            ];

            return links;
        }
    },

    created() {

    },

    methods: {
        selectPage(link) {
            if (this.isCurrent(link)) return;

            this.$emit("selectPage", link.pageNumber);
        },
        selectPerPage(option) {
            const value = option.target.value;
            this.$emit("selectPerPage", value);
        },

        isCurrent(link) {
            return link.pageNumber == this.currentPage;
        },

    },
    components: {
        Select,
        Loading,
    }
}

</script>