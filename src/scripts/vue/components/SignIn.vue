<template>
    <!-- User Account Dropdown -->
    <div
        v-if="signedIn"
        style="position: relative; z-index: 10;"
        ref="userMenuModule"
    >
        <button class="o-btn o-btn--simple" @click="toggleUserMenu">
            <img svg-inline src="@/images/icons/user.svg" />
            <span>Hi, {{ shared?.user?.fullName ?? username }}</span>
            <img svg-inline src="@/images/icons/down-chevron.svg" />
        </button>
        <div v-if="userMenuActive" class="o-user-menu o-theme--gray">
            <menu>
                <li><a href="/my-account">My Account</a></li>
                <li @click="signOutClicked">Log Out</li>
            </menu>
        </div>
    </div>
    <!-- Sign In Button -->
    <button v-else class="o-btn o-btn--simple" @click="signInClicked">
        <img svg-inline src="@/images/icons/user.svg" />
        <span class="u-hide-mobile-lg-down">Sign In</span>
    </button>

    <div
        class="c-sign-in o-theme--white"
        v-bind:class="{
            active: menuOpen,
        }"
    >
        <div class="c-sign-in__content">
            <h3 class="u-mb-md u-text-center">{{ titleText }}</h3>

            <div class="c-sign-in__contextContainer">
                <div
                    data-context="sign-in"
                    class="c-sign-in__formContainer"
                    v-bind:class="{
                        showMessage: successMessage?.length > 0,
                        active: !showForgotPassword
                    }"
                >

                    <div
                        class="c-sign-in__form"
                        v-bind:class="{
                            error: errorMessage?.length
                        }"
                    >
                        <input
                            ref="usernameInput"
                            v-model="username"
                            @keyup.enter="signIn"
                            class="o-input u-mb-xxs"
                            type="text"
                            autocomplete="off"
                            placeholder="Username or Email"
                            aria-label="Username or Email"
                            required
                            :disabled="isLoading"
                            :tabindex="tabbable"
                        >
                        <PasswordInput
                            ref="passwordInput"
                            v-model:password="password"
                            @submit="signIn"
                            :disabled="isLoading"
                            :tabindex="tabbable"
                        />
                        <div class="c-sign-in__message">
                            <p class="c-sign-in__error" v-if="errorMessage">{{ errorMessage }}</p>
                            <!-- <p style="font-size: 12px; margin-top: 10px; line-height: 1.2;"><em>**First time logging into the new site? Please click "Forgot Password" to reset!</em></p> -->
                        </div>
                        <div class="c-sign-in__form-options">
                            <button
                                type="button"
                                :tabindex="tabbable"
                                @click="setForgotPasswordState(true)"
                            >Forgot Password</button>
                            
                            <label
                                class="o-checkbox"
                            >
                                <div
                                    class="o-checkbox__box"
                                    :tabindex="tabbable"
                                    @keyup.space="rememberMe = !rememberMe"
                                    @keyup.enter="rememberMe = !rememberMe"
                                    @keydown.space.prevent
                                >
                                    <input
                                        type="checkbox"
                                        name="remember"
                                        value="remember"
                                        v-model="rememberMe"
                                        v-bind:class="{
                                            selected: rememberMe
                                        }"
                                    />
                                    <span>
                                        <img svg-inline src="@/images/icons/check.svg" />
                                    </span>
                                </div>
                                <div class="o-checkbox__label">Remember me for 2 weeks</div>
                            </label>
                        </div>
                        <button
                            class="o-btn o-btn--corners u-mb-sm"
                            @click="signIn"
                            @keyup.enter="signIn"
                            :disabled="isLoading"
                            :tabindex="tabbable"
                        >
                            <Loading v-if="isLoading" size="1em" />
                            <template v-else>Sign In</template>
                        </button>
                    </div>

                    <p class="c-sign-in__success">{{ successMessage }}</p>

                </div>
                <div
                    data-context="forgot-password"
                    class="c-sign-in__formContainer"
                    v-bind:class="{
                        showMessage: passwordResetSentMessage?.length > 0,
                        active: showForgotPassword
                    }"
                >
                    <div
                        class="c-sign-in__form"
                        v-bind:class="{
                            error: passwordResetErrorMessage?.length
                        }"
                    >
                        <p class="u-mb-xs u-text-center">Please enter your email, so we can send you a reset link.</p>
                        <input
                            ref="forgotPasswordUsername"
                            v-model="passwordResetEmail"
                            @keyup.enter="sendPasswordReset"
                            class="o-input"
                            type="email"
                            placeholder="Email"
                            aria-label="Email for password reset"
                            required
                            :disabled="isLoading"
                            :tabindex="tabbable"
                        >
                        <div class="c-sign-in__message">
                            <p class="c-sign-in__error" v-if="passwordResetErrorMessage">{{ passwordResetErrorMessage }}</p>
                        </div>
                        <div class="c-sign-in__form-options u-mt-xs">
                            <button
                                :tabindex="tabbable"
                                @click="setForgotPasswordState(false)"
                            >Cancel</button>
                        </div>
                        <button
                            class="o-btn o-btn--corners u-mb-sm"
                            @click="sendPasswordReset"
                            @keyup.enter="sendPasswordReset"
                            :disabled="isLoading"
                            :tabindex="tabbable"
                        >
                            <Loading v-if="isLoading" size="1em" />
                            <template v-else>Send</template>
                        </button>
                    </div>

                    <p class="c-sign-in__success">{{ passwordResetSentMessage }}</p>

                </div>

            </div>

            <div ref="content" v-show="calloutBox"></div>
        </div>
    </div>
    <div
        class="c-sign-in__pageFilter"
        v-bind:class="{
            active: menuOpen,
        }"
        @click="menuOpen = false"
    ></div>
</template>

<script>
    // import { getLoggedInState, logout as eclipseLogout, storeAuth } from 'eclipse';
    import Loading from './Loading';
    import PasswordInput from './PasswordInput';
    import axios from 'axios';
    import ls from 'local-storage';

    export default {
        props: {
            calloutBox: {
                type: Object,
                default() {
                    return null;
                }
            },
            userIsLoggedIn: {
                type: Boolean,
                default: false,
            },
            userData: Object,
            csrfTokenName: String,
            csrfTokenValue: String,
            rememberedUsername: {
                type: String,
                default: ""
            },
            shared: Object,
        },
        data() {
            return {
                apiBaseURL: `/api/auth`,
                signedIn: false,
                menuOpen: false,
                showSignOutConfirmation: false,

                showForgotPassword: false,

                username: "",
                password: "",
                passwordInputType: "password",
                rememberMe: false,

                passwordResetEmail: "",

                errorMessage: null,
                successMessage: null,
                passwordResetSentMessage: null,
                passwordResetErrorMessage: null,
                isLoading: false,

                userMenuActive: false,
            }
        },
        computed: {
            titleText() {
                return this.showForgotPassword ? 'Forgot Password' : 'Sign In';
            },
            forgotPasswordText() {
                return this.showForgotPassword ? 'Cancel' : 'Forgot Password';
            },
            tabbable() {
                return this.menuOpen ? 0 : -1;
            }
        },
        watch: {
            tabbable() {
                // inner html of vue-content element needs manual updating for tabIndex
                if (this.calloutBox) {
                    this._setManualTabIndex();
                }
            },
            signedIn(val, prev) {
                if (val != prev) {
                    this.shared.signedIn = val;
                }
            }
        },
        created() {
            this.subscribeToEmitter();

            this.signedIn = this.userIsLoggedIn;
            this.username = this.signedIn ? this.userData?.username : this.rememberedUsername;
            this._storeCSRF(this.csrfTokenValue);

            // store user data if present
            if (this.userData) {
                this.shared.user = {
                    ...(this.shared.user ?? {}),
                    ...this.userData
                };
            }

            // Click outside - close user menu
            window.addEventListener('click', (e) => {
                if (!this.$refs.userMenuModule?.contains(e.target)) {
                    this.userMenuActive = false;
                }
            });
        },
        mounted() {
            if (this.calloutBox) {
                this.$refs.content.appendChild(this.calloutBox);
                this._setManualTabIndex();
            }            
        },
        methods: {

            subscribeToEmitter() {
                this.emitter.on('dispatch-login', async ({username, password, rememberMe}) => {
                    if (!username || !password) {
                        this.emitter.emit('login-failed');
                        return;
                    }

                    this.username = username;
                    this.password = password;
                    this.rememberMe = rememberMe;
                
                    const success = await this.signIn();
                    if (!success) {
                        this.emitter.emit('login-failed', this.errorMessage);
                    }

                });

                this.emitter.on('dispatch-logout', async () => {
                    // log out of craft
                    const success = await this.signOutClicked();
                    if (!success) {
                        this.emitter.emit('logout-failed');
                    }
                });
            },

            signInClicked() {

                this.menuOpen = true;
                if (this.rememberedUsername && this.username) {
                    this.$refs.passwordInput.focus();
                } else {
                    this.$refs.usernameInput.focus();
                }
            },
            async signOutClicked() {

                // showSignOutConfirmation = true;
                try {
                    // copy shared user object, since this will be cleared when logging out
                    let prevUser = {...(this.shared?.user ?? {})};
                    
                    await this.craftLogout();
                    this.signedIn = false;
                    this.userMenuActive = false;

                    this.emitter.emit('logout', prevUser);

                    return true;
                } catch(err) {
                    return false;
                } finally {

                }
            },
            async signIn() {
                this.errorMessage = null;
                
                // wait for DOM to update
                this.$forceUpdate();
                                
                if (!this.validateSignin()) return;

                try {
                    // set loading
                    this.isLoading = true;

                    // log in to craft
                    const res = await this.craftLogin();

                    // LOGIN SUCCESSFUL
                    
                    // display user primary store information
                    this.applyMyStore(res.store)

                    // store user data in shared object

                    if (this.shared.user) {
                        Object.keys(res.user).forEach((key) => {
                            this.shared.user[key] = res.user[key];
                        });
                    }

                    // show success message, then close menu
                    this.signedIn = true;
                    this.successMessage = `Logged In as ${this.shared.user.username ?? this.username}`;
                    this.emitter.emit('login', {
                        cartQty: res.cart?.total,
                    });

                    setTimeout(() => {
                        this.resetAndCloseMenu();
                    }, 1200);

                    return true;

                } catch (error) {
                    console.log("ERROR:");
                    console.error(error);
                    // error message - include default message
                    this.errorMessage = error.response?.data?.error ?? "Login Unsuccessful";
                    return false;
                } finally {
                    // turn loading off
                    this.isLoading = false;
                }
            },

            async craftLogin() {

                const url = `${this.apiBaseURL}/login`;

                const params = {
                    ...this.shared.csrf,
                    // withCredentials: true,
                    loginName: this.username,
                    password: this.password,
                    rememberMe: this.rememberMe,
                };

                const {data} = await axios.post(url, params);

                // store new csrf token
                this._storeCSRF(data.csrfTokenValue);

                return data;

            },
            
            async craftLogout() {
                const url = `${this.apiBaseURL}/logout`;
                const res = await axios.post(url, this.shared.csrf);

                // store new csrf token

                this._storeCSRF(res.data.csrfTokenValue);

                // remove my store information
                this.hideMyStore();

                // remove shared user details
                Object.keys(this.shared.user).forEach(key => {
                    this.shared.user[key] = null;
                });
                
                return res;
            },

            validateSignin() {
                if (!this.username) {
                    this.errorMessage = "A username or email is required.";
                    return false;
                }

                if (!this.password) {
                    this.errorMessage = "A password is required.";
                    return false;
                }

                return true;
            },

            applyMyStore(store) {
                if (!store) return;
                
                const labels = document.querySelectorAll('[data-my-store-label]');

                labels.forEach(el => {
                    el.classList.remove('u-hide');

                    const label = el.querySelector('[data-my-store-name]');
                    label.innerText = store?.label;

                    const directionsLink = el.querySelector('[data-my-store-directions]');
                    if (directionsLink) {
                        directionsLink.href = store?.directions;
                    }
                })
            },

            hideMyStore() {
                const labels = document.querySelectorAll('[data-my-store-label]');

                labels.forEach(el => {
                    el.classList.add('u-hide');

                    const label = el.querySelector('[data-my-store-name]');
                    label.innerText = "";

                    const directionsLink = el.querySelector('[data-my-store-directions]');
                    if (directionsLink) {
                        directionsLink.href = "";
                    }
                })
            },

            resetAndCloseMenu() {
                this.menuOpen = false;
                setTimeout(() => {
                    // this.username = "";
                    this.password = "";
                    this.successMessage = null;
                }, 700);
            },

            setForgotPasswordState(state = true) {
                this.showForgotPassword = state;
            },

            async sendPasswordReset() {
                try {
                    this.isLoading = true;
                    this.passwordResetErrorMessage = null;

                    const url = '/actions/users/send-password-reset-email';

                    const params = {
                        ...this.shared.csrf,
                        loginName: this.passwordResetEmail,
                    };

                    const res = await axios.post(url, params, {
                        headers: {
                            Accept: 'application/json'
                        }
                    });

                    this.passwordResetSentMessage = "Password reset email has been sent.";

                    setTimeout(() => {
                        this.showForgotPassword = false;

                        setTimeout(() => {
                            this.passwordResetSentMessage = null;
                        }, 400);
                    }, 1500);

                } catch(error) {
                    console.error(error);
                    this.passwordResetErrorMessage = error?.response?.data?.message ?? "An error occured";
                } finally {
                    this.isLoading = false;
                }
            },

            toggleUserMenu() {
                this.userMenuActive = !this.userMenuActive;
            },

            _setManualTabIndex() {
                const elements = this.$refs.content.querySelectorAll('button, a');
                elements.forEach(el => {
                    el.tabIndex = this.tabbable; 
                });
            },

            _storeCSRF(value) {

                this.shared.csrf = {
                    [this.csrfTokenName]: value,
                };

                // send to other tabs, then clear so we don't continue to expose the data
                ls.set('mid-city-craft-csrf-token', this.shared.csrf);
                ls.clear('mid-city-craft-csrf-token');
            }
        },
        components: {
            PasswordInput,
            Loading,
        },
        
    }
</script>