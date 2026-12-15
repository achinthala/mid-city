<template>
    <div
        class="c-image-slider"
        :style="`max-width: ${responsiveCols * 400}px`"
    >
        <div class="c-image-slider__slider">
            <swiper
                :slides-per-view="responsiveCols"
                :slides-per-group="responsiveCols"
                :space-between="settings.spaceBetween"
                @swiper="onSwiper" @slideChange="onSlideChange"
                :navigation="settings.navigation"
            >
                <swiper-slide v-for="(image, i) in images" v-bind:key="i">
                    <img :src="image.url" :alt="image.alt" />
                </swiper-slide>
            </swiper>
        </div>

        <div class="c-image-slider__nav">
            <div class="swiper-navigation">
                <div class="swiper-btn-prev swiper-btn-prev--border">
                    <img svg-inline src="@/images/icons/left-arrow.svg" />
                </div>
                <div class="swiper-btn-next swiper-btn-next--border">
                    <img svg-inline src="@/images/icons/right-arrow.svg" />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { Navigation } from 'swiper';
import { Swiper, SwiperSlide } from 'swiper/vue';

export default {
    props: {
        images: Array
    },
    data() {
        return {
            responsiveCols: 3,
            settings: {
                navigation: {
                    nextEl: '.c-image-slider .swiper-btn-next',
                    prevEl: '.c-image-slider .swiper-btn-prev'
                },
                spaceBetween: 10,
            },
        }
    },
    setup() {
        const onSwiper = (swiper) => {

        };
        const onSlideChange = () => {

        };
        return {
            onSwiper,
            onSlideChange,
            modules: [Navigation]
        };
    },
    created() {
        this._setResponsiveCols();

        window.addEventListener('resize', this._setResponsiveCols, {
            passive: true
        });
    },
    methods: {

        _setResponsiveCols() {
            if (screen.width <= 500) {
                this.responsiveCols = 1;
                return;
            }
            if (screen.width <= 740) {
                this.responsiveCols = Math.min(2, this.images.length);
                return;
            }
            this.responsiveCols = 3;
        }

    },
    components: {
        Swiper,
        SwiperSlide
    }
}
</script>