<template>
    <a
        ref="button"
        class="o-btn o-btn--simple"
        :href="cartLink"
        aria-label="cart"
    >
        <img svg-inline src="@/images/icons/cart.svg" />
        <span class="u-hide-mobile-lg-down">Cart</span>
        <span v-if="loggedIn">({{qty}})</span>
    </a>
    <!-- </button> -->
</template>

<script>
    export default {
        props: {
            userIsLoggedIn: {
                type: Boolean,
                default: false,
            },
            initialQty: {
                type: Number,
                default: null,
            },
            shared: Object,
        },
        data() {
            return {
                loggedIn: false,
                qty: 0,
                watchQty: false,
                fadingTimeout: null,
            }
        },
        watch: {
            qty(val, prev) {
                if (!this.loggedIn) return;
                if (val == prev) return;
                this.highlightCartBadge();
            }
        },
        computed: {
            cartLink() {
                return this.loggedIn ? '/cart' : '#';
            }
        },

        created() {
            this.subscribeToEmitter();
            this.loggedIn = this.userIsLoggedIn;
            this.qty = this.initialQty ?? 0;
        },
        mounted() {
            this.watchQty = true;
        },

        methods: {

            subscribeToEmitter() {
                this.emitter.on('logout', () => {
                    this.loggedIn = false;
                });

                this.emitter.on('login', data => {
                    this.qty = data.cartQty ?? this.qty;
                    this.$nextTick(() => {
                        this.loggedIn = true;
                    });
                });

                this.emitter.on('setCartQty', qty => {
                    this.qty = qty;
                });
            },

            highlightCartBadge() {
                const btn = this.$refs.button;
                if (!btn) return;


                btn.classList.remove('fading');
                btn.classList.add('highlight');

                setTimeout(() => {
                    clearTimeout(this.fadingTimeout);
                    btn.classList.remove('highlight');
                    btn.classList.add('fading');

                    this.fadingTimeout = setTimeout(() => {
                        btn.classList.remove('fading');
                    }, 1700);
                }, 120);
            }
        }
    }
</script>