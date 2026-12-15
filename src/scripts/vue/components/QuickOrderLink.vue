<template>
    <a
        v-if="loggedIn && quickOrderLink?.url"
        :href="quickOrderLink.url"
        class="c-header-main__quick-order"
        :target="quickOrderLink.target || '_self'"
    >{{ quickOrderLink.text }}</a>
</template>

<script>
    export default {
        props: {
            quickOrderLink: {
                type: Object,
                default: null,
            },
            userIsLoggedIn: {
                type: Boolean,
                default: false,
            },
            shared: Object,
        },
        data() {
            return {
                loggedIn: false,
            };
        },
        created() {
            this.loggedIn = this.userIsLoggedIn || this.shared?.signedIn || false;
            this.emitter.on('login', () => {
                this.loggedIn = true;
            });
            this.emitter.on('logout', () => {
                this.loggedIn = false;
            });
        },
    };
</script>
