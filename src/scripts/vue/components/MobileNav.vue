<template>
    <div class="c-mobile-nav">
        <div class="c-mobile-nav__hamburger" ref="hamburger">
            <Hamburger
                :active="active"
                @click.prevent="toggleMenu"
                aria-controls="mobile-nav-dropdown"
            />
        </div>

        <div
            id="mobile-nav-dropdown"
            class="c-mobile-nav__dropdown"
            ref="dropdownContainer"
            v-bind:class="{
                'active': active
            }"
        >
            <div
                class="c-mobile-nav__inner o-theme--white"
                ref="dropdownInner"
            >
                <div class="c-mobile-nav__header" ref="menuHeader">
                    <button
                        v-if="true" class="c-mobile-nav__back-btn"
                        @click.prevent="menuBack()"
                        v-bind:class="{
                            active: menuStack.length > 1
                        }"
                        aria-label="menu back"
                        aria-controls="mobile-nav-view-slider"
                    >
                        <img svg-inline src="@/images/icons/down-chevron.svg" tabindex="-1" />
                        <span>{{ navBackLabel }}</span>
                    </button>
                    <h2>{{ navCurrentTitle }}</h2>
                </div>
                <div ref="navViewContainer" class="c-mobile-nav__nav-view-container">

                    <div
                        id="mobile-nav-view-slider"
                        ref="navViewSlider"
                        class="c-mobile-nav__nav-view-slider"
                        v-bind:style="{
                            width: `${100 * menuStack.length}%`,
                            transform: `translateX(${menuViewPosition}px)`
                        }"
                    >
                        <div
                            v-for="(menu, i) in menuStack"
                            class="c-mobile-nav__nav-view"
                            v-bind:class="{
                                active: currentNavViewIndex == i
                            }"
                        >
                            <ul class="c-mobile-nav__nav">
                                <li v-if="menu.url" class="c-mobile-nav__nav-link c-mobile-nav__main-nav-link">
                                    <a :href="menu.url"><span>All {{ menu.title }}</span></a>
                                </li>
                                <li
                                    v-for="link in menu.children"
                                    class="c-mobile-nav__nav-link"
                                >
                                    <a v-if="!link.children" :href="link.url">
                                        <span>{{ link.title }}</span>
                                    </a>
                                    <a v-else @click.prevent="selectSubMenu(link)">
                                        <span>{{ link.title }}</span>
                                        <img v-if="link.children?.length" svg-inline src="@/images/icons/down-chevron.svg" tabindex="-1" />
                                    </a>
                                </li>
                                <li
                                    v-if="i === 0 && shared.signedIn && quickOrderLink && quickOrderLink.url"
                                    class="c-mobile-nav__nav-link c-mobile-nav__nav-link--quick-order"
                                >
                                    <a
                                        :href="quickOrderLink.url"
                                        :target="quickOrderLink.target || '_self'"
                                    >
                                        <span>{{ quickOrderLink.text }}</span>
                                    </a>
                                </li>
                            </ul>
                            <div v-if="menu.isSignInPage" class="u-pt-md">
                                <SignInForm
                                    :userIsLoggedIn="userIsLoggedIn"
                                    :rememberedUsername="rememberedUsername"
                                    :userData="userData"
                                    :shared="shared"
                                    :tabbableElements="active"
                                    :redirect="signInRedirectLink"
                                    :emitter="emitter"
                                    @close="menuBack"
                                />
                            </div>
                            <div v-if="i==0" class="c-mobile-nav__footer">
                                <ul class="c-mobile-nav__nav">
                                    <template v-if="shared.signedIn" >
                                        <li class="c-mobile-nav__nav-link" >
                                            <a href="/my-account">
                                                <span>My Account <span class="u-theme-color-2">({{ shared.user?.username }})</span></span>
                                            </a>
                                        </li>
                                        <li
                                            class="c-mobile-nav__nav-link"
                                        >
                                            <a @click.prevent="signOut">
                                                <img svg-inline src="@/images/icons/user.svg" tabindex="-1" />
                                                <Loading v-if="loggingOut" type="ellipse" size="1.2em" />
                                                <span v-else>Log Out</span>
                                            </a>
                                        </li>
                                    </template>
                                    <li
                                        v-else
                                        class="c-mobile-nav__nav-link"
                                    >
                                        <a @click.prevent="signIn">
                                            <img svg-inline src="@/images/icons/user.svg" tabindex="-1" />
                                            <span>Sign In</span>
                                            <img svg-inline src="@/images/icons/down-chevron.svg" tabindex="-1" />
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div
            ref="pageBlur"
            class="c-mobile-nav__page-blur"
            v-bind:class="{
                'active': active
            }"
        ></div>
    </div>
</template>

<script>
import Hamburger from "./Hamburger";
import Loading from "./Loading";
import SignInForm from "./SignInForm";
import animateProperty from "helpers/animateProperty";
import bezier from 'bezier-easing';

export default {
    components: {
        Hamburger,
        Loading,
        SignInForm,
    },
    props: {
        navMenu: {
            type: Array,
            required: false,
            default: function() {
                return [];
            }
        },
        shared: Object,
        userIsLoggedIn: Boolean,
        rememberedUsername: String,
        userData: Object,
        signInRedirectLink: String,
        quickOrderLink: {
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            active: false,
            menuStack: [],

            menuViewPosition: 0, //transformX in px
            currentNavViewIndex: 0, //current index
            menuSelectionDisabled: false,
            hamburgerDisabled: false,

            loggingOut: false,
            loggingIn: false,

            menuTransitionTime: 300,
        }
    },
    computed: {
        navBackLabel() {
            const lastIndex = this.currentNavViewIndex - 1;
            return this.menuStack[lastIndex]?.title ?? 'Menu';
        },
        navCurrentTitle() {
            const currentNav = this.menuStack[this.currentNavViewIndex];
            return currentNav?.title;
        }
    },
    created() {
        
        this.resetMenu();

        this.subscribeToEmitter();
    },
    mounted() {

        // get menu transition time from CSS
        const compStyles = window.getComputedStyle(this.$refs.dropdownContainer);
        const tDuration = compStyles.transitionDuration?.split('s')[0];
        if (tDuration) {
            this.menuTransitionTime = 1000 * compStyles.transitionDuration?.split('s')[0];
        }

        // listen to escape key
        window.addEventListener('keyup', e => {
            if (e.key === "Escape") {
                if (this.active) this.toggleMenu();
            }
        });

        // watch for click outside
        document.addEventListener('click', e => {
            if (!this.active) return;

            if ( e.target == this.$refs.pageBlur ) {
                this.toggleMenu();
            }
        });

        // resize - set menu position
        window.addEventListener('resize', e => {
            this.setMenuVerticalPosition();
            this.updateMenuPosition(this.currentNavViewIndex, {
                transitionTime: 0
            });
        }, {passive: true});

        // allow everything to render
        this.$nextTick(() => {
            this.setMenuVerticalPosition();
        });

    },
    methods: {

        subscribeToEmitter() {

            this.emitter.on('login', () => {
                this.loggingIn = false;
                this.$forceUpdate();
            });
            this.emitter.on('logout', () => {
                this.loggingOut = false;
                this.$forceUpdate();
            });
            this.emitter.on('logout-failed', () => {
                this.loggingOut = false;
                this.$forceUpdate();
            });
        },
        
        toggleMenu() {
            if (this.hamburgerDisabled) return;

            this.active = !this.active;

            if (this.active) {
                this.resetMenu();
                this.freezeBody();
            } else {
                this.unfreezeBody();
            }
            
            this.hamburgerDisabled = true;
            this.menuSelectionDisabled = true;

            setTimeout(() => {
                this.hamburgerDisabled = false;
                this.menuSelectionDisabled = false;
            }, this.menuTransitionTime);
        },
        setMenuVerticalPosition() {
            const hamburger = this.$refs.hamburger;
            const menuHeader = this.$refs.menuHeader;

            if (!hamburger || !menuHeader) return;

            const top = hamburger.getBoundingClientRect().top + 0.5 * hamburger.clientHeight;
            const height = (window.innerWidth <= 480) ? 24 : menuHeader.clientHeight;

            const paddingTop = Math.max(top - 0.5 * height, 0);
            this.$refs.dropdownContainer.style.setProperty('--mobile-nav-padding-top', (paddingTop.toFixed(1)) + "px");
            // -100 * ((menuStack.length - 1) / menuStack.length)
        },

        resetMenu() {
            this.menuStack = [];
            this.currentNavViewIndex = 0;
            this.selectSubMenu({
                title: 'Menu',
                children: this.navMenu
            }, false);
            this.menuViewPosition = 0;
        },

        async menuBack() {
            if (this.menuSelectionDisabled) return;

            // never remove the top level menu
            if (this.menuStack.length <= 1) return;

            // transition menu
            await this.updateMenuPosition(this.menuStack.length - 2);

            // remove from menu stack
            this.menuStack.pop();
        },

        selectSubMenu({
            title,
            url,
            children,
        } = {}, updateMenuPosition = true) {
            if (this.menuSelectionDisabled) return;

            // add to menu stack
            this.menuStack.push({
                title, url, children
            })

            // transition
            if (updateMenuPosition) {
                this.updateMenuPosition();
            }
        },

        async updateMenuPosition(position = this.menuStack.length - 1, {
            transitionTime = 500
        } = {}) {

            try {
                this.menuSelectionDisabled = true;
        
                this.currentNavViewIndex = position;
                const container = this.$refs.navViewContainer;
                const width = container.clientWidth;
                const finalPosition = -1 * position * width;

                if (!transitionTime) {
                    this.menuViewPosition = finalPosition;
                    return;
                }

                await animateProperty(this.menuViewPosition, finalPosition, transitionTime, (val, progress) => {
                    this.menuViewPosition = val;
                }, bezier(.28,0,.15,1));
                
            } catch (error) {
                
            } finally {
                this.menuSelectionDisabled = false;
            }

        },

        signIn() {
            this.menuStack.push({
                title: "Sign In",
                isSignInPage: true,
            });
            this.updateMenuPosition();
        },

        signOut() {
            this.loggingOut = true;
            this.emitter.emit('dispatch-logout');
        },


        freezeBody() {
            // When the nav is shown, we want a fixed body
            document.body.style.top = `-${window.scrollY}px`;
            document.body.style.position = 'fixed';
        },

        unfreezeBody() {
            // When the nav is hidden, we want to remain at the top of the scroll position
            const scrollY = document.body.style.top;
            document.body.style.position = '';
            document.body.style.top = '';
            window.scrollTo(0, parseInt(scrollY || '0') * -1);
        }
    }
}
</script>