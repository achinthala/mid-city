<template>
    <div>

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
                    <h2 class="u-text-center u-mb-sm">Forgot Password</h2>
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
        </div>
    </div>
</template>

<script>

import Loading from './Loading';
import PasswordInput from './PasswordInput';
import axios from 'axios';

export default {
    components: {
        Loading,
        PasswordInput,
    },
    props: {
        rememberedUsername: String,
        userData: Object,
        shared: Object,
        active: Boolean,
        redirect: {
            type: String,
            required: false,
            default: null,
        }
    },
    data() {
        return {
            showForgotPassword: false,

            username: "",
            password: "",
            rememberMe: false,

            passwordResetEmail: "",

            errorMessage: null,
            successMessage: null,
            passwordResetSentMessage: null,
            passwordResetErrorMessage: null,
            isLoading: false,
        }
    },
    computed: {
        csrf() {
            return Object.keys(this.shared?.csrf ?? {}).map(key => {
                return {key: key, value: this.shared.csrf[key]};
            })
        }
    },
    created() {
        this.subscribeToEmitter();
    },

    methods: {


        subscribeToEmitter() {

            this.emitter.on('login', () => {
                this.isLoading = false;

                // show success message, then close menu
                this.successMessage = `Logged In as ${this.shared.user.username ?? this.username}`;

                setTimeout(() => {
                    this.$emit('close');
                    this.resetMenu();
                }, 1200);

                this.$forceUpdate();
            });
            this.emitter.on('login-failed', (message) => {
                this.isLoading = false;
                this.errorMessage = message ?? "Default Login Unsuccessful";

                this.$forceUpdate();
            });
        },
        
        setForgotPasswordState(state = true) {
            this.showForgotPassword = state;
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

        signIn() {
            this.errorMessage = null;
            
            // wait for DOM to update
            this.$forceUpdate();
            
            if (!this.validateSignin()) return;

            // set loading
            this.isLoading = true;

            this.emitter.emit('dispatch-login', {
                username: this.username,
                password: this.password,
                rememberMe: this.rememberMe,
            });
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

        resetMenu() {
            setTimeout(() => {
                // this.username = "";
                this.password = "";
                this.successMessage = null;
            }, 700);
        },
    }
}
</script>