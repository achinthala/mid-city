<template>
    <div v-if="showBlock" class="c-algolia-recommend-root">
        <section
            v-for="(block, blockIdx) in blocks"
            :key="`rec_${blockIdx}_${block.model}`"
            class="c-algolia-recommend u-mb-md"
            :data-recommend-model="block.model"
        >
            <h2 class="u-mb-sm">{{ block.title }}</h2>
            <div class="c-algolia-recommend__track" role="list">
                <a
                    v-for="(item, i) in block.recommendations"
                    :key="`rec_${block.model}_${item.url}_${i}`"
                    :href="item.url"
                    class="c-algolia-recommend__card"
                    role="listitem"
                >
                    <div v-if="item.image" class="c-algolia-recommend__img-wrap">
                        <img :src="item.image" :alt="item.title" loading="lazy" />
                    </div>
                    <div v-else class="c-algolia-recommend__img-wrap c-algolia-recommend__img-wrap--empty">
                        <span class="u-text-sm u-theme-color-2">No image</span>
                    </div>
                    <h3 class="c-algolia-recommend__title">{{ item.title }}</h3>
                    <span class="c-algolia-recommend__mc">MC#: {{ item.id }}</span>
                </a>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'ProductRecommendations',
    props: {
        /** Craft entry id — same as Algolia objectID for this catalog. */
        seedObjectId: {
            type: [Number, String],
            required: true,
        },
        /** Fallback heading when `modelUsed` is missing (legacy API response without `blocks`). */
        sectionTitle: {
            type: String,
            default: 'related-products',
        },
        shared: Object,
    },
    data() {
        return {
            blocks: [],
            loading: true,
        };
    },
    computed: {
        showBlock() {
            return !this.loading && this.blocks.length > 0;
        },
    },
    async mounted() {
        const id = this.seedObjectId;
        if (id === null || id === '' || id === undefined) {
            this.loading = false;
            return;
        }
        try {
            const { data } = await axios.get('/api/recommendations', {
                params: { objectID: String(id) },
                ...(this.shared?.csrf ? this.shared.csrf : {}),
            });
            const blocksRaw = data?.blocks;
            if (Array.isArray(blocksRaw) && blocksRaw.length > 0) {
                this.blocks = blocksRaw.filter(
                    (b) => b && Array.isArray(b.recommendations) && b.recommendations.length > 0,
                );
            } else {
                const rec = data?.recommendations;
                if (Array.isArray(rec) && rec.length > 0) {
                    this.blocks = [
                        {
                            model: data?.modelUsed || 'related-products',
                            title:
                                data?.modelTitle ??
                                data?.modelUsed ??
                                this.sectionTitle,
                            recommendations: rec,
                        },
                    ];
                } else {
                    this.blocks = [];
                }
            }
        } catch (e) {
            this.blocks = [];
        } finally {
            this.loading = false;
        }
    },
};
</script>

<style scoped>
.c-algolia-recommend__track {
    display: flex;
    gap: 16px;
    overflow-x: auto;
    padding-bottom: 8px;
    scroll-snap-type: x mandatory;
    -webkit-overflow-scrolling: touch;
}
.c-algolia-recommend__card {
    flex: 0 0 min(220px, 75vw);
    scroll-snap-align: start;
    display: block;
    text-decoration: none;
    color: inherit;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 6px;
    padding: 12px;
    background: #fff;
}
.c-algolia-recommend__card:hover .c-algolia-recommend__title {
    text-decoration: underline;
}
.c-algolia-recommend__img-wrap {
    aspect-ratio: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 10px;
    background: #f5f5f5;
    border-radius: 4px;
    overflow: hidden;
}
.c-algolia-recommend__img-wrap--empty {
    min-height: 120px;
}
.c-algolia-recommend__img-wrap img {
    max-width: 100%;
    max-height: 140px;
    object-fit: contain;
}
.c-algolia-recommend__title {
    font-size: 14px;
    line-height: 1.3;
    font-weight: 600;
    margin: 0 0 6px;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.c-algolia-recommend__mc {
    font-size: 12px;
    color: #555;
}
</style>
