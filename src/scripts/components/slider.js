import Swiper from 'swiper/bundle';

const options = {

    default: {
        direction: 'horizontal',
        loop: true,
        slidesPerView: 1,
        pagination: {
            el: '.swiper-pagination',
            clickable: true,
        },
        navigation: {
            nextEl: '.swiper-btn-next',
            prevEl: '.swiper-btn-prev',
        },
    },

    simple: {
        direction: 'horizontal',
        speed: 500,
        effect: 'fade',
        keyboard: {
            enabled: true,
        },
        loop: true,
        slidesPerView: 1,
        grabCursor: false,
        pagination: {
            el: '.swiper-pagination',
            clickable: true,
        },
        navigation: {
            nextEl: '.swiper-btn-next',
            prevEl: '.swiper-btn-prev',
        },
    },

    navBelow: {
        direction: 'horizontal',
        speed: 500,
        keyboard: {
            enabled: true,
        },
        loop: false,
        slidesPerView: 1,
        spaceBetween: 20,
        grabCursor: true,
        navigation: {
            nextEl: '.swiper-btn-next',
            prevEl: '.swiper-btn-prev',
        },

        // Responsive breakpoints
        breakpoints: {
            // when window width is >= 320px
            380: {
                slidesPerView: 1.25,
                spaceBetween: 20
            },
            // when window width is >= 480px
            600: {
                slidesPerView: 1.67,
                spaceBetween: 30
            },
            // when window width is >= 640px
            800: {
                slidesPerView: 2.2,
                spaceBetween: 30
            },
            // when window width is >= 640px
            980: {
                slidesPerView: 2.5,
                spaceBetween: 30
            }
        }
    },

    locations: {
        direction: 'horizontal',
        // speed: 500,
        keyboard: {
            enabled: true,
        },
        loop: false,
        slidesPerView: 1.2,
        spaceBetween: 20,
        navigation: {
            nextEl: '.swiper-btn-next',
            prevEl: '.swiper-btn-prev',
        },

        // Responsive breakpoints
        breakpoints: {
            // when window width is >= 320px
            400: {
                slidesPerView: 1.4,
            },
            480: {
                slidesPerView: 1.7,
            },
            600: {
                slidesPerView: 2,
            },
            680: {
                slidesPerView: 2.2,
            },
            800: {
                slidesPerView: 2.5,
            },
            1140: {
                slidesPerView: 3,
            }
        }

    }
};

export default function () {

    const sliders = document.querySelectorAll('.swiper');

    sliders.forEach(root => {
        const type = root.dataset.sliderType;
        const swiper = new Slider(root, options[type] ?? options.default);
    })
}

class Slider {
    constructor(root, options) {
        if (!root) return;

        //set vars
        this.root = root;
        this.options = options;

        //initialize
        this.init();
    }

    init() {
        const swiperOptions = {
            // modules: [Navigation, Pagination],
            ...this.options,
        };

        if (this.root.dataset.autoplay) swiperOptions.autoplay = {
            delay: 5000
        }

        const swiper = new Swiper(this.root, swiperOptions);
    }
}