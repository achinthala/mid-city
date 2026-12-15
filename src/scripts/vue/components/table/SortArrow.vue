<template>
    <div
        v-if="sortField == targetSortField"
        class="o-table__sort-arrow"
        v-bind:class="{
            up: sortDirection == 'ASC'
        }"
    >
        <img
            svg-inline
            src="@/images/icons/down-chevron.svg"
        />
    </div>
</template>

<script>
export default {
    props: {
        sortField: String,
        targetSortField: String,
        sortDirection: String,
    },
    data() {

    },
    created() {

    },
    methods: {

    }
}
</script>